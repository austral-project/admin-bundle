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

namespace Austral\AdminBundle\Controller;

use Austral\AdminBundle\AustralAdminBundle;
use Austral\AdminBundle\Page\FormPage;
use Austral\AdminBundle\Page\TwoFactorLoginPage;
use Austral\AdminBundle\Routing\AdminRouteLoader;
use Austral\AdminBundle\Routing\AdminUrlGenerator;
use Austral\AdminBundle\Security\CsrfGuard;
use Austral\AdminBundle\View\AdminView;
use Austral\FormBundle\Field\PasswordField;
use Austral\SecurityBundle\Entity\Interfaces\UserInterface;
use Austral\SecurityBundle\Exception\InvalidPasswordResetTokenException;
use Austral\SecurityBundle\LoginLink\LoginLinkRequester;
use Austral\SecurityBundle\Password\PasswordResetManager;
use Austral\SecurityBundle\TwoFactor\TwoFactorManager;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;
use Twig\Environment;

/**
 * Austral Security Controller.
 *
 * The pages of the firewall of the admin: login, login link (with a confirmation page, check_post_only),
 * two-factor code, password forgotten and reset. The answers do not tell whether an account exists. Like every route of
 * the admin, they go through the AdminHttpEvent (language, compression, template parameters), without module.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class SecurityController extends AbstractAdminController
{
  public const string TOKEN_LOGIN_LINK = 'austral_admin_login_link';
  public const string TOKEN_PASSWORD_FORGOT = 'austral_admin_password_forgot';
  public const string TOKEN_PASSWORD_RESET = 'austral_admin_password_reset';

  /**
   * __construct
   *
   * @param RouterInterface               $router
   * @param Environment                   $twig
   * @param AuthenticationUtils           $authenticationUtils
   * @param AuthorizationCheckerInterface $authorizationChecker
   * @param LoginLinkRequester            $loginLinkRequester
   * @param PasswordResetManager          $passwordResetManager
   * @param CsrfGuard                     $csrf
   * @param AdminUrlGenerator             $urls
   * @param bool                          $passwordResetEnabled
   * @param bool                          $loginLinkEnabled     austral_admin.security.login_link
   * @param string                        $passwordPattern      Regular expression of a new password
   * @param TwoFactorLoginPage|null       $twoFactorLoginPage   austral_admin.security.two_factor
   * @param TwoFactorManager|null         $twoFactor            austral_admin.security.two_factor
   *
   * @return void
   */
  public function __construct(
    RouterInterface $router,
    Environment $twig,
    private readonly AuthenticationUtils $authenticationUtils,
    private readonly AuthorizationCheckerInterface $authorizationChecker,
    private readonly LoginLinkRequester $loginLinkRequester,
    private readonly PasswordResetManager $passwordResetManager,
    private readonly CsrfGuard $csrf,
    private readonly AdminUrlGenerator $urls,
    private readonly bool $passwordResetEnabled = false,
    private readonly bool $loginLinkEnabled = false,
    private readonly string $passwordPattern = PasswordField::MATCH_DEFAULT,
    private readonly ?TwoFactorLoginPage $twoFactorLoginPage = null,
    private readonly ?TwoFactorManager $twoFactor = null,
  ) {
    parent::__construct($router, $twig);
  }

  /**
   * login
   * The form is checked by form_login of the firewall (check_path: this route).
   *
   * @param Request $request
   *
   * @return Response
   */
  public function login(Request $request): Response
  {
    if ($this->authorizationChecker->isGranted(UserInterface::ROLE_ADMIN_ACCESS))
    {
      return new RedirectResponse($this->urls->route(AdminRouteLoader::ROUTE_INDEX));
    }

    return $this->renderPage(new AdminView('login', '@AustralAdmin/security/login.html.twig', [
      'last_username' => $this->authenticationUtils->getLastUsername(),
      'error' => $this->authenticationUtils->getLastAuthenticationError(),
      'login_link' => $this->loginLinkEnabled,
      'password_reset' => $this->passwordResetEnabled,
    ]));
  }

  /**
   * logout
   *
   * @return never
   *
   * @throws \LogicException always: the firewall handles the logout before this controller
   */
  public function logout(): never
  {
    throw new \LogicException('The logout of the admin is handled by the firewall: set "logout.path: austral_admin_security_logout" in security.yaml.');
  }

  /**
   * loginLink
   *
   * @param Request $request
   *
   * @return Response
   *
   * @throws NotFoundHttpException when the login link is not enabled
   */
  public function loginLink(Request $request): Response
  {
    if (!$this->loginLinkEnabled)
    {
      throw new NotFoundHttpException('The login link is not enabled.');
    }
    $sent = false;
    if ($request->isMethod('POST'))
    {
      $this->csrf->check($request, self::TOKEN_LOGIN_LINK);
      $login = $request->request->get('login');
      if (\is_string($login) && '' !== trim($login))
      {
        $this->loginLinkRequester->request(AustralAdminBundle::FIREWALL, $login, $request);
      }
      $sent = true;
    }

    return $this->renderPage(new AdminView('login_link', '@AustralAdmin/security/login-link.html.twig', [
      'sent' => $sent,
      'token_id' => self::TOKEN_LOGIN_LINK,
    ]));
  }

  /**
   * loginLinkCheck
   * Confirmation page of a login link: the firewall (check_post_only) logs in on the POST of this page, a mail
   * scanner opening the link does not use it up.
   *
   * @param Request $request
   *
   * @return Response
   *
   * @throws NotFoundHttpException when the login link is not enabled
   */
  public function loginLinkCheck(Request $request): Response
  {
    if (!$this->loginLinkEnabled)
    {
      throw new NotFoundHttpException('The login link is not enabled.');
    }
    $response = $this->renderPage(new AdminView('login_link_check', '@AustralAdmin/security/login-link-check.html.twig', [
      'parameters' => array_filter([
        'user' => $request->query->get('user'),
        'expires' => $request->query->get('expires'),
        'hash' => $request->query->get('hash'),
      ], static fn (mixed $value): bool => \is_string($value) && '' !== $value),
    ]));
    $response->headers->set('Referrer-Policy', 'no-referrer');

    return $response;
  }

  /**
   * passwordForgot
   *
   * @param Request $request
   *
   * @return Response
   *
   * @throws NotFoundHttpException when the password reset is not enabled
   */
  public function passwordForgot(Request $request): Response
  {
    if (!$this->passwordResetEnabled)
    {
      throw new NotFoundHttpException('The password reset is not enabled.');
    }
    $sent = false;
    if ($request->isMethod('POST'))
    {
      $this->csrf->check($request, self::TOKEN_PASSWORD_FORGOT);
      $login = $request->request->get('login');
      if (\is_string($login) && '' !== trim($login))
      {
        $this->passwordResetManager->request($login, fn (string $token): string => $this->urls->route(AdminRouteLoader::ROUTE_PASSWORD_RESET, ['token' => $token], UrlGeneratorInterface::ABSOLUTE_URL));
      }
      $sent = true;
    }

    return $this->renderPage(new AdminView('password_forgot', '@AustralAdmin/security/password-forgot.html.twig', [
      'sent' => $sent,
      'token_id' => self::TOKEN_PASSWORD_FORGOT,
    ]));
  }

  /**
   * passwordReset
   *
   * @param Request $request
   * @param string  $token
   *
   * @return Response
   *
   * @throws NotFoundHttpException when the password reset is not enabled
   */
  public function passwordReset(Request $request, string $token): Response
  {
    if (!$this->passwordResetEnabled)
    {
      throw new NotFoundHttpException('The password reset is not enabled.');
    }
    $user = $this->passwordResetManager->verify($token);
    $valid = null !== $user;
    $errors = [];
    if ($valid && $request->isMethod('POST'))
    {
      $this->csrf->check($request, self::TOKEN_PASSWORD_RESET);
      $password = $request->request->get('password');
      $confirmation = $request->request->get('password_confirmation');
      if (!\is_string($password) || '' === $password || !preg_match($this->passwordPattern, $password))
      {
        $errors[] = 'errors.plainPassword.regex';
      }
      elseif ($password !== $confirmation)
      {
        $errors[] = 'errors.plainPassword.repeat';
      }
      else
      {
        try
        {
          $user = $this->passwordResetManager->reset($token, $password);
          if ($request->request->has('forget_trusted_devices'))
          {
            $this->twoFactor?->forgetTrustedDevices($user);
          }
          FormPage::flash($request, 'success', 'flash.password_reset');

          return new RedirectResponse($this->urls->route(AdminRouteLoader::ROUTE_LOGIN));
        }
        catch (InvalidPasswordResetTokenException)
        {
          $valid = false;
        }
      }
    }

    $response = $this->renderPage(new AdminView('password_reset', '@AustralAdmin/security/password-reset.html.twig', [
      'valid' => $valid,
      'errors' => $errors,
      'token' => $token,
      'token_id' => self::TOKEN_PASSWORD_RESET,
      'forget_trusted_devices' => null !== $this->twoFactor && null !== $user?->getTwoFactorMethod(),
    ], $valid ? ($errors ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK) : Response::HTTP_NOT_FOUND));
    $response->headers->set('Referrer-Policy', 'no-referrer');

    return $response;
  }

  /**
   * twoFactor
   * Second step of the login: the code is checked by two_factor of the firewall (check_path: ROUTE_TWO_FACTOR_CHECK).
   *
   * @return Response
   */
  public function twoFactor(): Response
  {
    return $this->renderPage($this->twoFactorLoginPage()->build());
  }

  /**
   * twoFactorCheck
   *
   * @return never
   *
   * @throws \LogicException when the two-factor authentication is enabled: the firewall checks the code before this
   *                         controller
   */
  public function twoFactorCheck(): never
  {
    $this->twoFactorLoginPage();

    throw new \LogicException('The two-factor code of the admin is checked by the firewall: set "two_factor.check_path: austral_admin_security_two_factor_check" in security.yaml.');
  }

  /**
   * twoFactorResend
   *
   * @param Request $request
   *
   * @return Response
   */
  public function twoFactorResend(Request $request): Response
  {
    return $this->twoFactorLoginPage()->resend($request);
  }

  /**
   * twoFactorLoginPage
   *
   * @return TwoFactorLoginPage
   *
   * @throws NotFoundHttpException when the two-factor authentication is not enabled
   */
  private function twoFactorLoginPage(): TwoFactorLoginPage
  {
    return $this->twoFactorLoginPage ?? throw new NotFoundHttpException('The two-factor authentication is not enabled.');
  }
}
