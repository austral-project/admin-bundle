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

namespace Austral\AdminBundle\Listener;

use Austral\AdminBundle\AustralAdminBundle;
use Austral\AdminBundle\Page\TwoFactorPage;
use Austral\AdminBundle\Routing\AdminRouteLoader;
use Austral\AdminBundle\Routing\AdminUrlGenerator;
use Austral\SecurityBundle\Entity\Interfaces\UserInterface;
use Austral\SecurityBundle\TwoFactor\TwoFactorManager;
use Scheb\TwoFactorBundle\Security\Authentication\Token\TwoFactorTokenInterface;
use Symfony\Bundle\SecurityBundle\Security\FirewallMap;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

/**
 * Austral Two Factor Setup Listener.
 *
 * A user whose role needs the two-factor authentication (austral_security.two_factor.required_roles) and who has not
 * enabled it yet reaches only my account, where he enables it, and the logout: every other request of the firewall of
 * the admin, the routes of the other bundles included, is redirected to my account.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class TwoFactorSetupListener
{
  /**
   * Routes left open to these users: my account, the theme of the account menu, the logout.
   */
  private const array ROUTES = [AdminRouteLoader::ROUTE_ACCOUNT, AdminRouteLoader::ROUTE_ACCOUNT_THEME, AdminRouteLoader::ROUTE_LOGOUT];

  /**
   * TwoFactorSetupListener constructor
   *
   * @param FirewallMap           $firewallMap
   * @param TokenStorageInterface $tokenStorage
   * @param TwoFactorManager      $twoFactor
   * @param AdminUrlGenerator     $urls
   */
  public function __construct(
    private readonly FirewallMap $firewallMap,
    private readonly TokenStorageInterface $tokenStorage,
    private readonly TwoFactorManager $twoFactor,
    private readonly AdminUrlGenerator $urls,
  ) {
  }

  /**
   * onKernelRequest
   * After the firewall (priority 8), before the other listeners of the admin.
   *
   * @param RequestEvent $event
   *
   * @return void
   */
  public function onKernelRequest(RequestEvent $event): void
  {
    $request = $event->getRequest();
    if (!$event->isMainRequest() || AustralAdminBundle::FIREWALL !== $this->firewallMap->getFirewallConfig($request)?->getName())
    {
      return;
    }
    if (\in_array($request->attributes->get('_route'), self::ROUTES, true))
    {
      return;
    }
    $token = $this->tokenStorage->getToken();
    $user = $token?->getUser();
    if ($token instanceof TwoFactorTokenInterface || !$user instanceof UserInterface || !$this->twoFactor->isSetupRequired($user))
    {
      return;
    }
    $event->setResponse(new RedirectResponse($this->urls->route(AdminRouteLoader::ROUTE_ACCOUNT, ['_fragment' => TwoFactorPage::ID])));
  }
}
