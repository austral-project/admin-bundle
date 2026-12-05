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
use Austral\AdminBundle\DependencyInjection\Compiler\ModuleRegistryPass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpKernel\Bundle\BundleInterface;

/**
 * The bundle can be loaded, registers its compiler pass, and its path is the root of the package (modern
 * structure): Symfony looks there for templates/ (Twig namespace @AustralAdmin) and translations/.
 */
final class BundleTest extends TestCase
{
  public function testBundleCanBeInstantiated(): void
  {
    self::assertInstanceOf(BundleInterface::class, new AustralAdminBundle());
  }

  public function testTheBundleRegistersTheModulePass(): void
  {
    $container = new ContainerBuilder();
    new AustralAdminBundle()->build($container);

    $passes = array_filter($container->getCompilerPassConfig()->getPasses(), static fn (object $pass): bool => $pass instanceof ModuleRegistryPass);
    self::assertCount(1, $passes);
  }

  public function testThePathIsTheRootOfThePackage(): void
  {
    self::assertSame(\dirname(__DIR__), new AustralAdminBundle()->getPath());
  }

  /**
   * @return iterable<string, array{string}>
   */
  public static function resourceFolders(): iterable
  {
    foreach (['assets', 'config', 'templates', 'translations'] as $folder)
    {
      yield $folder => [$folder];
    }
  }

  #[DataProvider('resourceFolders')]
  public function testTheResourcesAreAtTheRootOfThePackage(string $folder): void
  {
    self::assertDirectoryExists(new AustralAdminBundle()->getPath().'/'.$folder);
  }

  /**
   * @return iterable<string, array{string}>
   */
  public static function configurationFiles(): iterable
  {
    foreach (['config/services.yaml', 'config/austral_admin.yaml'] as $file)
    {
      yield $file => [$file];
    }
  }

  #[DataProvider('configurationFiles')]
  public function testTheConfigurationFilesAreAtTheRootOfThePackage(string $file): void
  {
    self::assertFileExists(new AustralAdminBundle()->getPath().'/'.$file);
  }

  public function testNoResourceIsLeftInTheOldStructure(): void
  {
    self::assertDirectoryDoesNotExist(\dirname(__DIR__).'/src/Resources');
  }
}
