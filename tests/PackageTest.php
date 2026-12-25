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

namespace Austral\AdminBundle\Tests;

use Austral\AdminBundle\AustralAdminBundle;
use Austral\AdminBundle\DependencyInjection\Configuration;
use Austral\DesignBundle\AustralDesignBundle;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Processor;

/**
 * The npm package @austral/admin installs the libraries of the design system: the same versions as the
 * peerDependencies of @austral/design (a project that builds the admin gets these ones, e.g. SunEditor 3).
 */
final class PackageTest extends TestCase
{
  /**
   * @return iterable<string, array{string, string}>
   */
  public static function peerDependenciesOfTheDesignSystem(): iterable
  {
    foreach (self::json(new AustralDesignBundle()->getPath().'/package.json')['peerDependencies'] ?? [] as $name => $version)
    {
      yield $name => [$name, $version];
    }
  }

  #[DataProvider('peerDependenciesOfTheDesignSystem')]
  public function testTheAdminInstallsTheVersionOfTheDesignSystem(string $name, string $version): void
  {
    $dependencies = self::json(new AustralAdminBundle()->getPath().'/package.json')['dependencies'] ?? [];

    self::assertSame($version, $dependencies[$name] ?? null, "{$name} of @austral/admin: the version of the peerDependencies of @austral/design.");
  }

  public function testTheTwigFunctionsOfTheLayoutComeWithTheBundle(): void
  {
    $path = new AustralAdminBundle()->getPath();

    self::assertStringContainsString('austral_entity_file_', (string) file_get_contents($path.'/templates/layout.html.twig'));
    self::assertArrayHasKey('austral/entity-file-bundle', self::json($path.'/composer.json')['require'] ?? []);
  }

  /**
   * The options named in the texts of the configuration page exist: no other bundle is named, each one is read by the
   * configuration tree of this bundle.
   */
  #[TestWith(['fr'])]
  #[TestWith(['en'])]
  public function testTheTextsNameExistingOptions(string $language): void
  {
    $configuration = new Processor()->processConfiguration(new Configuration(), []);
    preg_match_all('/austral_\w+(?:\.\w+)+/', (string) file_get_contents(new AustralAdminBundle()->getPath()."/translations/austral.{$language}.yaml"), $matches);

    self::assertNotSame([], $matches[0]);
    foreach ($matches[0] as $option)
    {
      $keys = explode('.', $option);
      self::assertSame('austral_admin', array_shift($keys), $option);
      $node = $configuration;
      foreach ($keys as $key)
      {
        self::assertIsArray($node, $option);
        self::assertArrayHasKey($key, $node, $option);
        $node = $node[$key];
      }
    }
  }

  /**
   * @param string $path
   *
   * @return array<string, mixed>
   */
  private static function json(string $path): array
  {
    $data = json_decode((string) file_get_contents($path), true, 512, \JSON_THROW_ON_ERROR);

    return \is_array($data) ? $data : [];
  }
}
