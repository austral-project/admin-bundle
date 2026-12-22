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

use Austral\AdminBundle\Module\ModuleFactory;
use Austral\AdminBundle\Routing\AdminRouteLoader;
use Austral\AdminBundle\Routing\AdminUrlGenerator;
use Austral\AdminBundle\Security\CsrfGuard;
use Austral\AdminBundle\View\AdminView;
use Austral\SecurityBundle\Entity\Interfaces\UserInterface;
use Austral\SecurityBundle\EntityManager\Interfaces\UserEntityManagerInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * Austral Account Page.
 *
 * "My account" (/me): the form of the module "account" (AccountAdmin of security-bundle) with the user of the
 * session, rendered by FormPage as any form of a module. Every user of the admin reaches it, without a role of the
 * module: the roles of the module only guard its own routes. The fields are changed as for any module (its Admin
 * class, AdminEvents::FORM_CONFIGURE). Called by AdminHandler::account().
 *
 * With austral_admin.security.two_factor, the fieldset of the two-factor authentication (TwoFactorPage) is under the
 * fieldsets of the form (TEMPLATE_TWO_FACTOR); its forms are sent to this page too.
 *
 * The theme of the interface is also changed from the account menu (switcher of the header, POST to
 * /me/theme with the CSRF token of the admin): AdminHandler::accountTheme().
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class AccountPage
{
  public const string MODULE = 'account';

  public const string TITLE = 'account.title';

  public const string TEMPLATE_TWO_FACTOR = '@AustralAdmin/account/two-factor.html.twig';

  /**
   * Field of the theme of the interface (switcher of the account menu).
   *
   * @var string
   */
  public const string THEME_FIELD = 'interfaceTheme';

  /**
   * Themes of the interface accepted from the account menu.
   *
   * @var list<string>
   */
  public const array THEMES = [
    UserInterface::USER_INTERFACE_AUTO,
    UserInterface::USER_INTERFACE_LIGHT,
    UserInterface::USER_INTERFACE_DARK,
  ];

  /**
   * __construct
   *
   * @param TokenStorageInterface      $tokenStorage
   * @param UserEntityManagerInterface $users
   * @param FormPage                   $formPage
   * @param ModuleFactory              $moduleFactory
   * @param AdminUrlGenerator          $urls
   * @param CsrfGuard                  $csrf
   * @param TwoFactorPage|null         $twoFactorPage austral_admin.security.two_factor
   *
   * @return void
   */
  public function __construct(
    private readonly TokenStorageInterface $tokenStorage,
    private readonly UserEntityManagerInterface $users,
    private readonly FormPage $formPage,
    private readonly ModuleFactory $moduleFactory,
    private readonly AdminUrlGenerator $urls,
    private readonly CsrfGuard $csrf,
    private readonly ?TwoFactorPage $twoFactorPage = null,
  ) {
  }

  /**
   * handle
   * Saves the form and redirects to my account, else the page of the form.
   *
   * @param Request $request
   *
   * @return Response|AdminView
   *
   * @throws \LogicException without the module "account" (the Admin bridge of security-bundle)
   */
  public function handle(Request $request): Response|AdminView
  {
    $user = $this->user();
    if (!$this->moduleFactory->getRegistry()->has(self::MODULE))
    {
      throw new \LogicException(\sprintf('My account needs the admin module "%s" (the Admin bridge of austral/security-bundle).', self::MODULE));
    }

    $twoFactor = $this->twoFactorPage?->handle($request);
    if ($twoFactor instanceof Response)
    {
      return $twoFactor;
    }

    $module = $this->moduleFactory->create(self::MODULE);
    $result = $this->formPage->handle($module, $request, (string) $user->getId(), [
      'url' => $this->urls->route(AdminRouteLoader::ROUTE_ACCOUNT),
      'cancel_url' => $this->urls->route(AdminRouteLoader::ROUTE_INDEX),
    ]);
    if ($result instanceof Response)
    {
      return $result;
    }
    if (Response::HTTP_UNPROCESSABLE_ENTITY === $result->status)
    {
      // The user of the session must not keep the values refused by the form.
      $this->users->refresh($user);
    }

    return new AdminView('account', null !== $twoFactor ? self::TEMPLATE_TWO_FACTOR : $result->template, [
      'module' => $module,
      'heading' => self::TITLE,
      'languages' => false,
      'two_factor' => $twoFactor,
    ] + $result->vars, $twoFactor['invalid'] ?? false ? Response::HTTP_UNPROCESSABLE_ENTITY : $result->status, self::TITLE, true);
  }

  /**
   * saveInterfaceTheme
   * Saves the theme of the interface of the user of the session (auto, light or dark), sent by the switcher of the
   * account menu. A request of the script of the admin (X-Requested-With) gets an empty response, any other one is
   * redirected to the page it comes from when it is a page of the site, otherwise to the dashboard.
   *
   * @param Request $request
   *
   * @return Response
   *
   * @throws BadRequestHttpException with an unknown theme
   */
  public function saveInterfaceTheme(Request $request): Response
  {
    $user = $this->user();
    $this->csrf->check($request);
    $theme = $request->request->get(self::THEME_FIELD);
    if (!\is_string($theme) || !\in_array($theme, self::THEMES, true))
    {
      throw new BadRequestHttpException('Unknown theme of the interface.');
    }
    $user->setInterfaceTheme($theme);
    $this->users->updateUser($user);

    if ($request->isXmlHttpRequest())
    {
      return new Response(null, Response::HTTP_NO_CONTENT);
    }

    return new RedirectResponse($this->urls->back($request));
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
      throw new AccessDeniedException('My account needs an Austral user.');
    }

    return $user;
  }
}
