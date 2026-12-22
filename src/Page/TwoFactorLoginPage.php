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

use Austral\AdminBundle\AustralAdminBundle;
use Austral\AdminBundle\Routing\AdminRouteLoader;
use Austral\AdminBundle\Routing\AdminUrlGenerator;
use Austral\AdminBundle\Security\CsrfGuard;
use Austral\AdminBundle\View\AdminView;
use Austral\SecurityBundle\Entity\Interfaces\UserInterface;
use Austral\SecurityBundle\Exception\TwoFactorKeyException;
use Austral\SecurityBundle\TwoFactor\TwoFactorManager;
use Psr\Log\LoggerInterface;
use Scheb\TwoFactorBundle\Security\Authentication\Token\TwoFactorTokenInterface;
use Scheb\TwoFactorBundle\Security\TwoFactor\TwoFactorFirewallContext;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;

/**
 * Austral Two Factor Login Page.
 *
 * The second step of the login of the admin, between the password (or the login link) and the admin: the code of the
 * application, the code sent by email or a recovery code. The code is checked by the firewall ("two_factor", check_path:
 * AdminRouteLoader::ROUTE_TWO_FACTOR_CHECK). Called by SecurityController.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class TwoFactorLoginPage
{
  public const string TEMPLATE = '@AustralAdmin/security/two-factor.html.twig';
  public const string TOKEN_RESEND = 'austral_admin_two_factor_resend';

  /**
   * TwoFactorLoginPage constructor
   *
   * @param TokenStorageInterface    $tokenStorage
   * @param AuthenticationUtils      $authenticationUtils
   * @param TwoFactorFirewallContext $firewallContext
   * @param TwoFactorManager         $twoFactor
   * @param CsrfGuard                $csrf
   * @param AdminUrlGenerator        $urls
   * @param bool                     $trustedDevice       The trusted devices are enabled (scheb_two_factor)
   * @param LoggerInterface|null     $logger
   */
  public function __construct(
    private readonly TokenStorageInterface $tokenStorage,
    private readonly AuthenticationUtils $authenticationUtils,
    private readonly TwoFactorFirewallContext $firewallContext,
    private readonly TwoFactorManager $twoFactor,
    private readonly CsrfGuard $csrf,
    private readonly AdminUrlGenerator $urls,
    private readonly bool $trustedDevice = true,
    private readonly ?LoggerInterface $logger = null,
  ) {
  }

  /**
   * build
   *
   * @return AdminView
   */
  public function build(): AdminView
  {
    $user = $this->user();
    $config = $this->firewallContext->getFirewallConfig(AustralAdminBundle::FIREWALL);

    return new AdminView('two_factor', self::TEMPLATE, [
      'method' => $user->getTwoFactorMethod(),
      'error' => $this->authenticationUtils->getLastAuthenticationError(),
      'code_parameter' => $config->getAuthCodeParameterName(),
      'trusted_parameter' => $this->trustedDevice ? $config->getTrustedParameterName() : null,
      'csrf_parameter' => $config->getCsrfParameterName(),
      'csrf_token_id' => $config->getCsrfTokenId(),
      'resend_token_id' => self::TOKEN_RESEND,
    ]);
  }

  /**
   * resend
   * Sends a new code by email, unless the previous one was sent too recently.
   *
   * @param Request $request
   *
   * @return Response
   */
  public function resend(Request $request): Response
  {
    $user = $this->user();
    $this->csrf->check($request, self::TOKEN_RESEND);
    if (TwoFactorManager::METHOD_EMAIL === $user->getTwoFactorMethod())
    {
      try
      {
        $sent = $this->twoFactor->sendEmailCode($user);
        FormPage::flash($request, $sent ? 'success' : 'error', $sent ? 'two_factor.flash.sent' : 'two_factor.flash.too_soon');
      }
      catch (TwoFactorKeyException $exception)
      {
        $this->logger?->critical('The two-factor code cannot be sent: '.$exception->getMessage());
        FormPage::flash($request, 'error', 'two_factor.errors.key');
      }
    }

    return new RedirectResponse($this->urls->route(AdminRouteLoader::ROUTE_TWO_FACTOR));
  }

  /**
   * user
   * The user who gave his password and not his code yet.
   *
   * @return UserInterface
   *
   * @throws AccessDeniedException outside of the second step of the login
   */
  private function user(): UserInterface
  {
    $token = $this->tokenStorage->getToken();
    $user = $token instanceof TwoFactorTokenInterface ? $token->getUser() : null;
    if (!$user instanceof UserInterface)
    {
      throw new AccessDeniedException('No two-factor authentication in progress.');
    }

    return $user;
  }
}
