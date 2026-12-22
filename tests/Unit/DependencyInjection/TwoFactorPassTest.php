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
use Austral\AdminBundle\DependencyInjection\Compiler\TwoFactorPass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Scheb\TwoFactorBundle\SchebTwoFactorBundle;
use Symfony\Bundle\SecurityBundle\DependencyInjection\SecurityExtension;
use Symfony\Bundle\SecurityBundle\SecurityBundle;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;

final class TwoFactorPassTest extends TestCase
{
  /**
   * testEnabledWithTheBundleAndTheFirewall
   *
   * @return void
   */
  public function testEnabledWithTheBundleAndTheFirewall(): void
  {
    $this->expectNotToPerformAssertions();
    new TwoFactorPass()->process($this->container(true, true, true));
  }

  /**
   * testEnabledWithoutTheBundle
   *
   * @return void
   */
  public function testEnabledWithoutTheBundle(): void
  {
    $this->expectException(InvalidConfigurationException::class);
    $this->expectExceptionMessage('enable Scheb\TwoFactorBundle\SchebTwoFactorBundle in config/bundles.php');
    new TwoFactorPass()->process($this->container(true, false, false));
  }

  /**
   * testEnabledWithoutTheTwoFactorOfTheFirewall
   *
   * @return void
   */
  public function testEnabledWithoutTheTwoFactorOfTheFirewall(): void
  {
    $this->expectException(InvalidConfigurationException::class);
    $this->expectExceptionMessage('add "two_factor" (auth_form_path: austral_admin_security_two_factor, check_path: austral_admin_security_two_factor_check) to the firewall "austral_admin"');
    new TwoFactorPass()->process($this->container(true, true, false));
  }

  /**
   * testAnotherFirewallThatOpensTheAdminNeedsTheCodeToo
   *
   * @return void
   */
  public function testAnotherFirewallThatOpensTheAdminNeedsTheCodeToo(): void
  {
    $this->expectException(InvalidConfigurationException::class);
    $this->expectExceptionMessage('the firewall "website" shares the context "shared" of the firewall "austral_admin" and logs in without two-factor code');
    new TwoFactorPass()->process($this->firewall('shared', ['context' => 'shared', 'http_basic' => null, 'remember_me' => ['secret' => 'test']]));
  }

  /**
   * testTheContextOfTheAdminIsItsNameByDefault
   *
   * @return void
   */
  public function testTheContextOfTheAdminIsItsNameByDefault(): void
  {
    $this->expectException(InvalidConfigurationException::class);
    $this->expectExceptionMessage('shares the context "austral_admin"');
    new TwoFactorPass()->process($this->firewall(null, ['context' => 'austral_admin', 'http_basic' => null]));
  }

  /**
   * otherFirewalls
   *
   * @return iterable<string, array{array<string, mixed>}>
   */
  public static function otherFirewalls(): iterable
  {
    yield 'its own context' => [['http_basic' => null]];
    yield 'another context' => [['context' => 'website', 'http_basic' => null]];
    yield 'no authenticator' => [['context' => 'shared']];
    yield 'stateless' => [['stateless' => true, 'context' => 'shared', 'http_basic' => null]];
    yield 'without security' => [['security' => false]];
    yield 'remember me only' => [['context' => 'shared', 'remember_me' => ['secret' => 'test']]];
    yield 'with the code too' => [['context' => 'shared', 'http_basic' => null, 'two_factor' => null]];
  }

  /**
   * testAFirewallThatDoesNotOpenTheAdmin
   *
   * @param array<string, mixed> $firewall
   *
   * @return void
   */
  #[DataProvider('otherFirewalls')]
  public function testAFirewallThatDoesNotOpenTheAdmin(array $firewall): void
  {
    $container = $this->firewall('shared', $firewall);
    new TwoFactorPass()->process($container);

    self::assertSame(['website', AustralAdminBundle::FIREWALL], $container->getParameter('security.firewalls'), 'Accepted.');
  }

  /**
   * testTheRememberMeCookiesOfTheAdminHaveTheirOwnSecret
   * Symfony does not sign the firewall: with the same secret, the cookie of the website would open the admin.
   *
   * @return void
   */
  public function testTheRememberMeCookiesOfTheAdminHaveTheirOwnSecret(): void
  {
    $rememberMe = ['remember_me' => ['secret' => 'test', 'signature_properties' => ['password', 'trustedTokenVersion']]];
    $container = $this->firewall(null, ['http_basic' => null] + $rememberMe, $rememberMe);
    self::assertSame('test', $this->rememberMeSecret($container, AustralAdminBundle::FIREWALL));

    new TwoFactorPass()->process($container);

    self::assertNotSame('test', $this->rememberMeSecret($container, AustralAdminBundle::FIREWALL));
    self::assertStringStartsWith('test', $this->rememberMeSecret($container, AustralAdminBundle::FIREWALL), 'Made from the secret of the firewall.');
    self::assertSame('test', $this->rememberMeSecret($container, 'website'), 'The other firewalls keep theirs.');
  }

  /**
   * testRememberMeIsUnchangedWithoutTwoFactor
   *
   * @return void
   */
  public function testRememberMeIsUnchangedWithoutTwoFactor(): void
  {
    $container = $this->firewall(null, ['http_basic' => null], ['remember_me' => ['secret' => 'test', 'signature_properties' => ['password']]]);
    $container->setParameter(TwoFactorPass::PARAMETER, false);

    new TwoFactorPass()->process($container);

    self::assertSame('test', $this->rememberMeSecret($container, AustralAdminBundle::FIREWALL));
  }

  /**
   * rememberMeWithoutVersion
   *
   * @return iterable<string, array{array<string, mixed>}>
   */
  public static function rememberMeWithoutVersion(): iterable
  {
    yield 'other properties' => [['secret' => 'test', 'signature_properties' => ['password', 'isActive']]];
    yield 'the default properties' => [['secret' => 'test']];
    yield 'a token provider' => [['secret' => 'test', 'token_provider' => 'app.tokens']];
  }

  /**
   * testRememberMeNeedsTheVersionOfTheTwoFactorAuthentication
   *
   * @param array<string, mixed> $rememberMe
   *
   * @return void
   */
  #[DataProvider('rememberMeWithoutVersion')]
  public function testRememberMeNeedsTheVersionOfTheTwoFactorAuthentication(array $rememberMe): void
  {
    $container = $this->firewall(null, ['http_basic' => null], ['remember_me' => $rememberMe]);

    $this->expectException(InvalidConfigurationException::class);
    $this->expectExceptionMessage('add "trustedTokenVersion" to "remember_me.signature_properties" of the firewall "austral_admin"');
    new TwoFactorPass()->process($container);
  }

  /**
   * unsignedRememberMe
   *
   * @return iterable<string, array{array<string, mixed>}>
   */
  public static function unsignedRememberMe(): iterable
  {
    yield 'token provider' => [['secret' => 'test', 'token_provider' => 'app.tokens', 'signature_properties' => ['trustedTokenVersion']]];
    yield 'service' => [['secret' => 'test', 'service' => 'app.remember_me']];
  }

  /**
   * testTheUnsignedCookiesAreNotSharedWithAFirewallWithoutCode
   *
   * @param array<string, mixed> $rememberMe
   *
   * @return void
   */
  #[DataProvider('unsignedRememberMe')]
  public function testTheUnsignedCookiesAreNotSharedWithAFirewallWithoutCode(array $rememberMe): void
  {
    $container = $this->firewall(null, ['http_basic' => null, 'remember_me' => $rememberMe], ['remember_me' => $rememberMe]);

    $this->expectException(InvalidConfigurationException::class);
    $this->expectExceptionMessage('the "remember_me" cookies of the firewalls "austral_admin" and "website" are not signed');
    new TwoFactorPass()->process($container);
  }

  /**
   * testTheUnsignedCookiesThatDoNotOpenTheAdmin
   *
   * @param array<string, mixed> $rememberMe
   *
   * @return void
   */
  #[DataProvider('unsignedRememberMe')]
  public function testTheUnsignedCookiesThatDoNotOpenTheAdmin(array $rememberMe): void
  {
    foreach ([
      ['http_basic' => null],
      ['http_basic' => null, 'remember_me' => ['secret' => 'test']],
      ['http_basic' => null, 'two_factor' => null, 'remember_me' => $rememberMe],
    ] as $website)
    {
      $container = $this->firewall(null, $website, ['remember_me' => $rememberMe]);
      new TwoFactorPass()->process($container);
      self::assertTrue($container->hasDefinition('security.authenticator.remember_me_handler.'.AustralAdminBundle::FIREWALL), 'Accepted.');
    }
  }

  /**
   * testDisabledTheBundleAndTheFirewallDoNotMatter
   *
   * @return void
   */
  public function testDisabledTheBundleAndTheFirewallDoNotMatter(): void
  {
    $this->expectNotToPerformAssertions();
    new TwoFactorPass()->process($this->container(false, false, false));
    new TwoFactorPass()->process($this->container(null, false, false));
  }

  /**
   * testTheBundleRegistersThePass
   *
   * @return void
   */
  public function testTheBundleRegistersThePass(): void
  {
    $container = new ContainerBuilder();
    new AustralAdminBundle()->build($container);

    $passes = array_filter($container->getCompilerPassConfig()->getPasses(), static fn (object $pass): bool => $pass instanceof TwoFactorPass);
    self::assertCount(1, $passes);
  }

  /**
   * container
   *
   * @param bool|null $twoFactor
   * @param bool      $bundle
   * @param bool      $firewall
   *
   * @return ContainerBuilder
   */
  private function container(?bool $twoFactor, bool $bundle, bool $firewall): ContainerBuilder
  {
    $container = new ContainerBuilder();
    if (null !== $twoFactor)
    {
      $container->setParameter(TwoFactorPass::PARAMETER, $twoFactor);
    }
    if ($bundle)
    {
      $container->register('austral.security.two_factor', \stdClass::class);
    }
    if ($firewall)
    {
      $container->register('security.authenticator.two_factor.'.AustralAdminBundle::FIREWALL, \stdClass::class);
    }

    return $container;
  }

  /**
   * firewall
   * The admin and another firewall, made by SecurityBundle.
   *
   * @param string|null          $context Of the firewall of the admin
   * @param array<string, mixed> $website The other firewall
   * @param array<string, mixed> $admin   Added to the firewall of the admin
   *
   * @return ContainerBuilder
   */
  private function firewall(?string $context, array $website, array $admin = []): ContainerBuilder
  {
    $container = $this->container(true, true, false);
    $container->setParameter('kernel.debug', false);
    $bundle = new SecurityBundle();
    $extension = $bundle->getContainerExtension();
    self::assertInstanceOf(SecurityExtension::class, $extension);
    $container->registerExtension($extension);
    $bundle->build($container);
    new SchebTwoFactorBundle()->build($container);
    $extension->load([[
      'providers' => ['users' => ['memory' => null]],
      'firewalls' => [
        'website' => ['pattern' => '^/website'] + $website,
        AustralAdminBundle::FIREWALL => ['form_login' => null, 'two_factor' => null] + (null !== $context ? ['context' => $context] : []) + $admin,
      ],
    ]], $container);

    return $container;
  }

  /**
   * rememberMeSecret
   *
   * @param ContainerBuilder $container
   * @param string           $firewall
   *
   * @return string
   */
  private function rememberMeSecret(ContainerBuilder $container, string $firewall): string
  {
    $secret = $container->getDefinition("security.authenticator.remember_me_signature_hasher.{$firewall}")->getArguments()['index_2'] ?? null;
    self::assertIsString($secret);

    return $secret;
  }
}
