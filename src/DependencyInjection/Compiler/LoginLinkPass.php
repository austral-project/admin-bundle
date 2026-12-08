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

namespace Austral\AdminBundle\DependencyInjection\Compiler;

use Austral\AdminBundle\AustralAdminBundle;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Austral Login Link Pass.
 *
 * "austral_admin.security.login_link: true" needs "login_link" in the firewall of the admin (security.yaml):
 * the container does not compile without it, instead of a page that cannot send a link.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class LoginLinkPass implements CompilerPassInterface
{
  public const string PARAMETER = 'austral_admin.security.login_link';

  /**
   * @param ContainerBuilder $container
   *
   * @return void
   *
   * @throws InvalidConfigurationException when the login link is enabled and the firewall has no login_link
   */
  public function process(ContainerBuilder $container): void
  {
    if (!$container->hasParameter(self::PARAMETER) || true !== $container->getParameter(self::PARAMETER))
    {
      return;
    }
    $firewall = AustralAdminBundle::FIREWALL;
    if (!$container->hasDefinition("security.authenticator.login_link_handler.{$firewall}"))
    {
      throw new InvalidConfigurationException(\sprintf('"austral_admin.security.login_link" is true: add "login_link" (check_route: austral_admin_security_login_link_check) to the firewall "%s" in security.yaml.', $firewall));
    }
  }
}
