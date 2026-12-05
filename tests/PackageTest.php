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
use Austral\DesignBundle\AustralDesignBundle;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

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
