<?php

/*
 * This file is part of the Austral Admin Bundle package.
 *
 * (c) Austral <support@austral.dev>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Austral\AdminBundle\Page;

use Austral\AdminBundle\Routing\AdminRouteLoader;
use Austral\AdminBundle\Routing\AdminUrlGenerator;
use Austral\AdminBundle\Security\CsrfGuard;
use Austral\FormBundle\Field\ChoiceField;
use Austral\FormBundle\Field\PasswordField;
use Austral\FormBundle\Field\TemplateField;
use Austral\FormBundle\Field\TextField;
use Austral\FormBundle\Form\Type\AustralFormType;
use Austral\FormBundle\Handler\FormHandler;
use Austral\FormBundle\Handler\FormResult;
use Austral\FormBundle\Mapper\FormMapper;
use Austral\FormBundle\Mapper\FormMapperFactory;
use Austral\SecurityBundle\Entity\Interfaces\UserInterface;
use Austral\SecurityBundle\EntityManager\Interfaces\UserEntityManagerInterface;
use Austral\SecurityBundle\Exception\InvalidTwoFactorCodeException;
use Austral\SecurityBundle\Exception\TooManyTwoFactorAttemptsException;
use Austral\SecurityBundle\Exception\TwoFactorKeyException;
use Austral\SecurityBundle\TwoFactor\TwoFactorManager;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Psr\Log\LoggerInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Core\Validator\Constraints\UserPassword;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Austral Two Factor Page.
 *
 * Fieldset "Two-factor authentication" of my account (AccountPage), for the user of the session, in two steps:
 *  1. what he wants to do (an application, the codes by email, new recovery codes, disable), with his current password;
 *  2. for a new method, its first code: the QR code of the application, or the code just sent by email.
 * The second step is open in this session only, for SETUP_LIFETIME seconds after the password. The recovery codes are in
 * the response of the form, in a modal, the only time they are shown.
 *
 * The fieldset is in the form of the account and a form is never in a form: its fields belong to the form FORM_ID of
 * the page by their attribute "form".
 *
 * reset() removes the two-factor authentication of another user, for a root user (page of the user, security-bundle).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class TwoFactorPage
{
  /**
   * Id of the block in the page: its anchor.
   */
  public const string ID = 'austral-two-factor';
  public const string FORM_ID = 'austral-two-factor-form';
  public const string RECOVERY_CODES_ID = 'austral-two-factor-recovery-codes';
  public const string FORM_NAME = 'two_factor';
  public const string TEMPLATE_SETUP = '@AustralAdmin/account/_two-factor-setup.html.twig';
  public const string TEMPLATE_STATUS = '@AustralAdmin/account/_two-factor-status.html.twig';
  public const string TEMPLATE_SUBMIT = '@AustralAdmin/account/_two-factor-submit.html.twig';

  /**
   * Query parameter that goes back to the first step.
   */
  public const string RESTART_PARAMETER = 'two_factor_restart';

  public const string OPERATION_RECOVERY_CODES = 'recovery_codes';
  public const string OPERATION_DISABLE = 'disable';

  /**
   * Session: the method to confirm and the end of the second step.
   */
  private const string SESSION_KEY = 'austral_admin.two_factor_setup';
  private const int SETUP_LIFETIME = 600;
  private const int QR_CODE_SIZE = 240;

  /**
   * TwoFactorPage constructor
   *
   * @param TokenStorageInterface      $tokenStorage
   * @param UserEntityManagerInterface $users
   * @param TwoFactorManager           $twoFactor
   * @param FormMapperFactory          $mapperFactory
   * @param FormFactoryInterface       $formFactory
   * @param FormHandler                $formHandler
   * @param AdminUrlGenerator          $urls
   * @param CsrfGuard                  $csrf
   * @param TranslatorInterface        $translator
   * @param LoggerInterface|null       $logger
   */
  public function __construct(
    private readonly TokenStorageInterface $tokenStorage,
    private readonly UserEntityManagerInterface $users,
    private readonly TwoFactorManager $twoFactor,
    private readonly FormMapperFactory $mapperFactory,
    private readonly FormFactoryInterface $formFactory,
    private readonly FormHandler $formHandler,
    private readonly AdminUrlGenerator $urls,
    private readonly CsrfGuard $csrf,
    private readonly TranslatorInterface $translator,
    private readonly ?LoggerInterface $logger = null,
  ) {
  }

  /**
   * handle
   *
   * @param Request $request
   *
   * @return Response|array{form: FormView, invalid: bool, recovery_codes: list<string>} Variables of the fieldset
   */
  public function handle(Request $request): Response|array
  {
    $user = $this->user();
    if ($request->query->has(self::RESTART_PARAMETER))
    {
      $request->getSession()->remove(self::SESSION_KEY);
    }
    $method = $this->pendingMethod($request);
    try
    {
      return null === $method ? $this->choose($request, $user) : $this->confirm($request, $user, $method);
    }
    catch (TwoFactorKeyException $exception)
    {
      $this->logger?->critical('The two-factor authentication cannot be changed: '.$exception->getMessage());
      $request->getSession()->remove(self::SESSION_KEY);
      FormPage::flash($request, 'error', 'two_factor.errors.key');

      return $this->redirect();
    }
  }

  /**
   * reset
   *
   * @param Request $request
   * @param string  $id      Id of the user
   *
   * @return Response
   *
   * @throws AccessDeniedException when the user of the session is not root, or for his own account
   * @throws NotFoundHttpException
   */
  public function reset(Request $request, string $id): Response
  {
    $current = $this->user();
    $this->csrf->check($request);
    if (!$current->isSuperAdmin() || (string) $current->getId() === $id)
    {
      throw new AccessDeniedException('Only a root user removes the two-factor authentication of another user.');
    }
    $user = $this->users->retrieveUserById($id) ?? throw new NotFoundHttpException('The user does not exist.');
    $this->twoFactor->reset($user);
    FormPage::flash($request, 'success', 'two_factor.flash.reset');

    return new RedirectResponse($this->urls->back($request));
  }

  /**
   * choose
   * First step: the operation and the current password.
   *
   * @param Request       $request
   * @param UserInterface $user
   *
   * @return Response|array{form: FormView, invalid: bool, recovery_codes: list<string>}
   */
  private function choose(Request $request, UserInterface $user): Response|array
  {
    $form = $this->chooseForm($user);
    $response = null;
    $result = $this->formHandler->process($form, $request, function (FormInterface $form) use ($request, $user, &$response): void {
      $response = $this->apply($request, $user, (string) $form->get('operation')->getData());
    });

    return $response ?? $this->view($form, FormResult::STATUS_INVALID === $result->getStatus());
  }

  /**
   * chooseForm
   *
   * @param UserInterface $user
   * @param bool          $recoveryCodes The recovery codes are in the page: a button opens their modal again
   *
   * @return FormInterface<mixed>
   */
  private function chooseForm(UserInterface $user, bool $recoveryCodes = false): FormInterface
  {
    return $this->form('choose', function (FormMapper $mapper) use ($user, $recoveryCodes): void {
      $mapper->addFieldset('two_factor', 'two_factor.title')
        ->add(TemplateField::create('status', self::TEMPLATE_STATUS, [], [
          'method' => $user->getTwoFactorMethod(),
          'enabled_at' => $user->getTwoFactorEnabledAt(),
          'recovery_codes' => \count($user->getTwoFactorRecoveryCodes()),
          'required' => $this->twoFactor->isRequired($user),
          'modal' => $recoveryCodes ? self::RECOVERY_CODES_ID : null,
        ]))
        ->add(ChoiceField::create('operation', $this->operations($user), ['required' => true, 'constraints' => [new NotBlank()]]))
        ->add(PasswordField::create('currentPassword', [
          'repeat' => false,
          'required' => true,
          'auto_constraints' => false,
          'constraints' => [new UserPassword(message: $this->translator->trans('errors.currentPassword.invalid', [], ListConfigurator::TRANSLATION_DOMAIN))],
          'attr' => ['autocomplete' => 'current-password'],
        ]))
        ->add($this->submit(null === $user->getTwoFactorMethod() ? 'enable' : 'apply'));
    });
  }

  /**
   * apply
   * The operation chosen in the first step.
   *
   * @param Request       $request
   * @param UserInterface $user
   * @param string        $operation
   *
   * @return Response|array{form: FormView, invalid: bool, recovery_codes: list<string>}
   */
  private function apply(Request $request, UserInterface $user, string $operation): Response|array
  {
    $request->getSession()->remove(self::SESSION_KEY);
    if (self::OPERATION_RECOVERY_CODES === $operation)
    {
      return $this->recoveryCodes($user, $this->twoFactor->regenerateRecoveryCodes($user));
    }
    if (self::OPERATION_DISABLE === $operation)
    {
      $this->twoFactor->disable($user);
      FormPage::flash($request, 'success', 'two_factor.flash.disabled');

      return $this->redirect();
    }
    if (TwoFactorManager::METHOD_EMAIL === $operation)
    {
      $this->twoFactor->startEmail($user);
    }
    else
    {
      $this->twoFactor->startTotp($user);
    }
    $request->getSession()->set(self::SESSION_KEY, ['method' => $operation, 'expires' => time() + self::SETUP_LIFETIME]);

    return $this->redirect();
  }

  /**
   * confirm
   * Second step: the first code of the new method.
   *
   * @param Request       $request
   * @param UserInterface $user
   * @param string        $method
   *
   * @return array{form: FormView, invalid: bool, recovery_codes: list<string>}
   */
  private function confirm(Request $request, UserInterface $user, string $method): array
  {
    $form = $this->form('confirm', function (FormMapper $mapper) use ($user, $method): void {
      $setup = TwoFactorManager::METHOD_TOTP === $method ? $this->twoFactor->getPendingTotp($user) : null;
      $mapper->addFieldset('two_factor', 'two_factor.title')
        ->add(TemplateField::create('setup', self::TEMPLATE_SETUP, [], [
          'email' => $user->getEmail(),
          'secret' => null !== $setup ? trim(chunk_split($setup->secret, 4, ' ')) : null,
          'qr_code' => null !== $setup ? $this->qrCode($setup->uri) : null,
          'restart_url' => $this->urls->route(AdminRouteLoader::ROUTE_ACCOUNT, [self::RESTART_PARAMETER => 1, '_fragment' => self::ID]),
        ]))
        ->add(TextField::create('code', [
          'required' => true,
          'constraints' => [new NotBlank()],
          'attr' => ['autocomplete' => 'one-time-code', 'inputmode' => 'numeric', 'autofocus' => 'autofocus'],
        ]))
        ->add($this->submit('confirm'));
    });
    $codes = null;
    $result = $this->formHandler->process($form, $request, function (FormInterface $form) use ($request, $user, $method, &$codes): void {
      try
      {
        $codes = $this->twoFactor->confirm($user, $method, (string) $form->get('code')->getData());
        $request->getSession()->remove(self::SESSION_KEY);
      }
      catch (InvalidTwoFactorCodeException)
      {
        $form->get('code')->addError(new FormError($this->translator->trans('two_factor.errors.invalid', [], ListConfigurator::TRANSLATION_DOMAIN)));
      }
      catch (TooManyTwoFactorAttemptsException $exception)
      {
        $form->get('code')->addError(new FormError($this->translator->trans('two_factor.errors.attempts', ['%minutes%' => (int) ceil($exception->getInterval() / 60)], ListConfigurator::TRANSLATION_DOMAIN)));
      }
    });

    return null !== $codes ? $this->recoveryCodes($user, $codes) : $this->view($form, FormResult::STATUS_NOT_SUBMITTED !== $result->getStatus());
  }

  /**
   * operations
   *
   * @param UserInterface $user
   *
   * @return array<string, string> Label => operation
   */
  private function operations(UserInterface $user): array
  {
    $operations = [];
    foreach ($this->twoFactor->getMethods() as $method)
    {
      $operations["two_factor.operations.{$method}"] = $method;
    }
    if (null !== $user->getTwoFactorMethod())
    {
      $operations['two_factor.operations.recovery_codes'] = self::OPERATION_RECOVERY_CODES;
      if (!$this->twoFactor->isRequired($user))
      {
        $operations['two_factor.operations.disable'] = self::OPERATION_DISABLE;
      }
    }

    return $operations;
  }

  /**
   * pendingMethod
   *
   * @param Request $request
   *
   * @return string|null The method to confirm, null in the first step
   */
  private function pendingMethod(Request $request): ?string
  {
    $setup = $request->getSession()->get(self::SESSION_KEY);
    $method = \is_array($setup) && ($setup['expires'] ?? 0) > time() ? $setup['method'] ?? null : null;

    return \is_string($method) && \in_array($method, $this->twoFactor->getMethods(), true) ? $method : null;
  }

  /**
   * form
   *
   * @param string                     $step
   * @param \Closure(FormMapper): void $configure
   *
   * @return FormInterface<mixed>
   */
  private function form(string $step, \Closure $configure): FormInterface
  {
    $mapper = $this->mapperFactory->create(self::FORM_NAME.'_'.$step, null, null, static function (FormMapper $mapper) use ($configure): void {
      $mapper->setTranslationDomain(ListConfigurator::TRANSLATION_DOMAIN);
      $configure($mapper);
    });

    return $this->formFactory->createNamed($mapper->getName(), AustralFormType::class, null, ['mapper' => $mapper]);
  }

  /**
   * submit
   * The button of the step: it belongs to the form FORM_ID.
   *
   * @param string $label
   *
   * @return TemplateField
   */
  private function submit(string $label): TemplateField
  {
    return TemplateField::create('submit', self::TEMPLATE_SUBMIT, [], ['form_id' => self::FORM_ID, 'label' => "two_factor.actions.{$label}"]);
  }

  /**
   * view
   *
   * @param FormInterface<mixed> $form
   * @param bool                 $invalid
   * @param list<string>         $recoveryCodes
   *
   * @return array{form: FormView, invalid: bool, recovery_codes: list<string>}
   */
  private function view(FormInterface $form, bool $invalid, array $recoveryCodes = []): array
  {
    $view = $form->createView();
    $this->attach($view);

    return ['form' => $view, 'invalid' => $invalid, 'recovery_codes' => $recoveryCodes];
  }

  /**
   * attach
   * The inputs belong to the form FORM_ID, not to the form of the account around them.
   *
   * @param FormView $view
   *
   * @return void
   */
  private function attach(FormView $view): void
  {
    foreach ($view->children as $child)
    {
      if ([] === $child->children)
      {
        $child->vars['attr']['form'] = self::FORM_ID;
      }
      $this->attach($child);
    }
  }

  /**
   * recoveryCodes
   *
   * @param UserInterface $user
   * @param list<string>  $codes
   *
   * @return array{form: FormView, invalid: bool, recovery_codes: list<string>}
   */
  private function recoveryCodes(UserInterface $user, array $codes): array
  {
    return $this->view($this->chooseForm($user, true), false, $codes);
  }

  /**
   * redirect
   *
   * @return RedirectResponse
   */
  private function redirect(): RedirectResponse
  {
    return new RedirectResponse($this->urls->route(AdminRouteLoader::ROUTE_ACCOUNT, ['_fragment' => self::ID]));
  }

  /**
   * qrCode
   *
   * @param string $content
   *
   * @return string Image as a data URI (img-src data: of the Content Security Policy of http-bundle)
   */
  private function qrCode(#[\SensitiveParameter] string $content): string
  {
    $writer = new Writer(new ImageRenderer(new RendererStyle(self::QR_CODE_SIZE), new SvgImageBackEnd()));

    return 'data:image/svg+xml;base64,'.base64_encode($writer->writeString($content));
  }

  /**
   * user
   * The Austral user of the session.
   *
   * @return UserInterface
   *
   * @throws AccessDeniedException without an Austral user
   */
  private function user(): UserInterface
  {
    $user = $this->tokenStorage->getToken()?->getUser();
    if (!$user instanceof UserInterface)
    {
      throw new AccessDeniedException('The two-factor authentication needs an Austral user.');
    }

    return $user;
  }
}
