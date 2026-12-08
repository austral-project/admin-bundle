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

namespace Austral\AdminBundle\Tests\Unit\DependencyInjection;

use Austral\AdminBundle\AustralAdminBundle;
use Austral\AdminBundle\DependencyInjection\Compiler\LoginLinkPass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;

final class LoginLinkPassTest extends TestCase
{
  private static function container(?bool $loginLink, bool $firewallLoginLink): ContainerBuilder
  {
    $container = new ContainerBuilder();
    if (null !== $loginLink)
    {
      $container->setParameter(LoginLinkPass::PARAMETER, $loginLink);
    }
    if ($firewallLoginLink)
    {
      $container->register('security.authenticator.login_link_handler.'.AustralAdminBundle::FIREWALL, \stdClass::class);
    }

    return $container;
  }

  public function testEnabledWithTheLoginLinkOfTheFirewall(): void
  {
    $this->expectNotToPerformAssertions();
    new LoginLinkPass()->process(self::container(true, true));
  }

  public function testEnabledWithoutTheLoginLinkOfTheFirewall(): void
  {
    $this->expectException(InvalidConfigurationException::class);
    $this->expectExceptionMessage('add "login_link" (check_route: austral_admin_security_login_link_check) to the firewall "austral_admin"');
    new LoginLinkPass()->process(self::container(true, false));
  }

  public function testDisabledTheFirewallDoesNotMatter(): void
  {
    $this->expectNotToPerformAssertions();
    new LoginLinkPass()->process(self::container(false, false));
    new LoginLinkPass()->process(self::container(null, false));
  }

  public function testTheBundleRegistersThePass(): void
  {
    $container = new ContainerBuilder();
    new AustralAdminBundle()->build($container);

    $passes = array_filter($container->getCompilerPassConfig()->getPasses(), static fn (object $pass): bool => $pass instanceof LoginLinkPass);
    self::assertCount(1, $passes);
  }
}
