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
use Austral\HttpBundle\DependencyInjection\AustralHttpExtension;
use Austral\HttpBundle\DependencyInjection\Configuration as HttpConfiguration;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * The directives of the Content Security Policy of the admin given to http-bundle by prepend(): the style attributes
 * of SunEditor allowed (style-src-attr), a directive of the application replaces them.
 */
final class ContentSecurityPolicyPrependTest extends TestCase
{
  private static function container(bool $withHttp): ContainerBuilder
  {
    $container = new ContainerBuilder();
    $container->setParameter('kernel.project_dir', sys_get_temp_dir());
    $container->setParameter('kernel.environment', 'test');
    $container->setParameter('kernel.debug', false);
    $container->setParameter('kernel.bundles', []);
    if ($withHttp)
    {
      $container->registerExtension(new AustralHttpExtension());
    }
    new AustralAdminExtension()->prepend($container);

    return $container;
  }

  public function testTheDirectivesOfTheAdminAreGivenToHttpBundle(): void
  {
    $configs = self::container(true)->getExtensionConfig('austral_http');

    self::assertSame([['content_security_policy' => ['admin' => ['directives' => ['style-src-attr' => ["'unsafe-inline'"]]]]]], $configs);
  }

  public function testNothingWithoutHttpBundle(): void
  {
    self::assertSame([], self::container(false)->getExtensionConfig('austral_http'));
  }

  public function testTheDirectivesAreMergedWithTheConfigurationOfTheApplication(): void
  {
    $prepended = self::container(true)->getExtensionConfig('austral_http');
    $application = ['content_security_policy' => ['admin' => ['report_only' => false, 'directives' => ['img-src' => ["'self'", 'blob:']]]]];

    $config = new Processor()->processConfiguration(new HttpConfiguration(), [...$prepended, $application]);
    $admin = $config['content_security_policy']['admin'] ?? null;

    self::assertIsArray($admin);
    self::assertFalse($admin['report_only'] ?? null);
    self::assertSame(["'unsafe-inline'"], $admin['directives']['style-src-attr'] ?? null);
    self::assertSame(["'self'", 'blob:'], $admin['directives']['img-src'] ?? null);
  }

  public function testADirectiveOfTheApplicationReplacesTheOneOfTheAdmin(): void
  {
    $prepended = self::container(true)->getExtensionConfig('austral_http');
    $application = ['content_security_policy' => ['admin' => ['directives' => ['style-src-attr' => ["'self'"]]]]];

    $config = new Processor()->processConfiguration(new HttpConfiguration(), [...$prepended, $application]);

    self::assertSame(["'self'"], $config['content_security_policy']['admin']['directives']['style-src-attr'] ?? null);
  }
}
