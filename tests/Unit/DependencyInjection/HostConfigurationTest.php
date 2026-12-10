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

use Austral\AdminBundle\DependencyInjection\AustralAdminExtension;
use Austral\AdminBundle\DependencyInjection\Configuration;
use Austral\AdminBundle\Routing\AdminRouteLoader;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * The host of the admin (austral_admin.host), the path "/" and their parameters.
 */
final class HostConfigurationTest extends TestCase
{
  /**
   * @param list<array<string, mixed>> $configs
   *
   * @return array<string, mixed>
   */
  private static function process(array $configs): array
  {
    return new Processor()->processConfiguration(new Configuration(), $configs);
  }

  /**
   * prepend() then load(), as the kernel does.
   *
   * @param array<string, mixed> $config
   */
  private static function container(array $config): ContainerBuilder
  {
    $container = new ContainerBuilder();
    $container->setParameter('kernel.project_dir', sys_get_temp_dir());
    $container->setParameter('kernel.environment', 'test');
    $container->setParameter('kernel.debug', false);
    $container->setParameter('kernel.bundles', []);
    $container->prependExtensionConfig('austral_admin', $config);
    $extension = new AustralAdminExtension();
    $extension->prepend($container);
    $extension->load($container->getExtensionConfig('austral_admin'), $container);

    return $container;
  }

  public function testNoHostByDefault(): void
  {
    $config = self::process([]);

    self::assertNull($config['host']);
    self::assertSame('/austral-admin', $config['path']);
  }

  public function testTheHostIsANameInLowerCase(): void
  {
    self::assertSame('admin.example.com', self::process([['host' => ' Admin.Example.COM ']])['host']);
    self::assertSame('localhost', self::process([['host' => 'localhost']])['host']);
    self::assertSame('admin-2.my-site.co.uk', self::process([['host' => 'admin-2.my-site.co.uk']])['host']);
  }

  /**
   * @return iterable<string, array{mixed}>
   */
  public static function invalidHosts(): iterable
  {
    yield 'empty' => [''];
    yield 'scheme' => ['https://admin.example.com'];
    yield 'port' => ['admin.example.com:8080'];
    yield 'path' => ['admin.example.com/admin'];
    yield 'placeholder' => ['admin.{domain}'];
    yield 'regular expression' => ['admin\.example\.com'];
    yield 'wildcard' => ['*.example.com'];
    yield 'empty label' => ['admin..example.com'];
    yield 'trailing dot' => ['admin.example.com.'];
    yield 'hyphen at the start of a label' => ['-admin.example.com'];
    yield 'space' => ['admin example.com'];
    yield 'user information' => ['user@admin.example.com'];
    yield 'IPv6' => ['[::1]'];
    yield 'label of 64 characters' => [str_repeat('a', 64).'.example.com'];
    yield 'not a string' => [['admin.example.com']];
  }

  #[DataProvider('invalidHosts')]
  public function testAnInvalidHostIsRefused(mixed $host): void
  {
    $this->expectException(InvalidConfigurationException::class);
    self::process([['host' => $host]]);
  }

  public function testTheMessageOfAnInvalidHost(): void
  {
    $this->expectException(InvalidConfigurationException::class);
    $this->expectExceptionMessage('The host of the admin must be a host name without scheme, port, path or placeholder (admin.example.com)');
    self::process([['host' => 'https://admin.example.com/']]);
  }

  /**
   * @return iterable<string, array{string}>
   */
  public static function rootPaths(): iterable
  {
    yield 'slash' => ['/'];
    yield 'slashes' => ['//'];
  }

  #[DataProvider('rootPaths')]
  public function testThePathOfTheRootNeedsAHost(string $path): void
  {
    $this->expectException(InvalidConfigurationException::class);
    $this->expectExceptionMessage('The path of the admin "austral_admin.path" can only be "/" when the admin has its own host ("austral_admin.host").');
    self::process([['path' => $path]]);
  }

  public function testThePathOfTheRootWithAHost(): void
  {
    $config = self::process([['host' => 'admin.example.com', 'path' => '/']]);

    self::assertSame('/', $config['path']);
    self::assertSame('admin.example.com', $config['host']);
  }

  public function testTheNormalizedPath(): void
  {
    self::assertSame('/austral-admin', Configuration::normalizePath('/austral-admin'));
    self::assertSame('/austral-admin', Configuration::normalizePath('austral-admin/'));
    self::assertSame('/admin/panel', Configuration::normalizePath('/admin/panel/'));
    self::assertSame('', Configuration::normalizePath('/'));
  }

  public function testTheParametersWithoutHost(): void
  {
    $container = self::container([]);

    self::assertSame('/austral-admin', $container->getParameter('austral_admin.path'));
    self::assertSame('', $container->getParameter('austral_admin.host'), 'Empty: every host, usable in a string of security.yaml or of a route.');
    self::assertNull($container->getDefinition(AdminRouteLoader::class)->getArgument('$host'));
  }

  public function testTheParametersWithAHostAndThePathOfTheRoot(): void
  {
    $container = self::container(['host' => 'Admin.Example.com', 'path' => '/']);

    self::assertSame('', $container->getParameter('austral_admin.path'), 'Empty: "^%austral_admin.path%/login" stays a valid pattern.');
    self::assertSame('admin.example.com', $container->getParameter('austral_admin.host'));
    self::assertSame('admin.example.com', $container->getDefinition(AdminRouteLoader::class)->getArgument('$host'));
    self::assertSame('', $container->getDefinition(AdminRouteLoader::class)->getArgument('$path'));
  }

  public function testThePrependSetsTheParametersForSecurity(): void
  {
    $container = new ContainerBuilder();
    $container->setParameter('admin_host', 'admin.example.com');
    $container->prependExtensionConfig('austral_admin', ['host' => '%admin_host%', 'path' => '/back-office/']);
    new AustralAdminExtension()->prepend($container);

    self::assertSame('/back-office', $container->getParameter('austral_admin.path'));
    self::assertSame('admin.example.com', $container->getParameter('austral_admin.host'));
  }
}
