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

namespace Austral\AdminBundle\Tests\Unit\Module;

use Austral\AdminBundle\Exception\VariantNotFoundException;
use Austral\AdminBundle\Module\ModuleFactory;
use Austral\AdminBundle\Module\ModuleRegistry;
use Austral\AdminBundle\Security\ModuleAccess;
use Austral\AdminBundle\Tests\Fixtures\Admin\PageAdmin;
use Austral\AdminBundle\Tests\Fixtures\Variant\AgendaVariantProvider;
use Austral\AdminBundle\Tests\Fixtures\Variant\CategoryVariantProvider;
use Austral\AdminBundle\Tests\Unit\ModuleDefinitions;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

final class ModuleFactoryTest extends TestCase
{
  protected function setUp(): void
  {
    AgendaVariantProvider::$modules = [];
  }

  protected function tearDown(): void
  {
    AgendaVariantProvider::$modules = [];
  }

  private function factory(): ModuleFactory
  {
    $registry = new ModuleRegistry([
      'articles' => ModuleDefinitions::raw('articles', ['admin' => PageAdmin::class, 'variant_providers' => [CategoryVariantProvider::class, CategoryVariantProvider::class]]),
      'agenda' => ModuleDefinitions::raw('agenda', ['admin' => PageAdmin::class, 'variant_providers' => [AgendaVariantProvider::class]]),
      'plain' => ModuleDefinitions::raw('plain', ['admin' => PageAdmin::class]),
    ]);

    return new ModuleFactory(
      $registry,
      new ModuleAccess($this->createStub(AuthorizationCheckerInterface::class)),
      new ServiceLocator([PageAdmin::class => static fn (): PageAdmin => new PageAdmin()]),
      new ServiceLocator([]),
      new ServiceLocator([
        CategoryVariantProvider::class => static fn (): CategoryVariantProvider => new CategoryVariantProvider(),
        AgendaVariantProvider::class => static fn (): AgendaVariantProvider => new AgendaVariantProvider(),
      ]),
    );
  }

  public function testTheVariantsOfTheUrlAreChecked(): void
  {
    $module = $this->factory()->create('articles', ['news', 'events']);

    self::assertSame(['news', 'events'], $module->getVariantKeys());
    self::assertTrue($module->hasAllVariants());
    self::assertInstanceOf(PageAdmin::class, $module->getAdmin());
    self::assertSame(['news', 'events'], array_map(static fn ($variant): string => $variant->key, $this->factory()->variants($this->factory()->create('articles'))));
    self::assertSame([], $this->factory()->variants($module), 'No level after the last one.');
  }

  /**
   * The menu gets the variants of a NavigationVariantProviderInterface only, from a module without Admin.
   */
  public function testTheVariantsOfTheNavigation(): void
  {
    $factory = $this->factory();
    $registry = $factory->getRegistry();

    $keys = array_map(static fn ($variant): string => $variant->key, $factory->navigationVariants($registry->get('agenda')));
    self::assertSame(['site-a', 'site-b'], $keys);
    self::assertCount(1, AgendaVariantProvider::$modules);
    self::assertFalse(AgendaVariantProvider::$modules[0]->hasAdmin(), 'No service of the module is created.');
    self::assertSame([], $factory->navigationVariants($registry->get('articles')), 'Not a provider of the navigation.');
    self::assertSame([], $factory->navigationVariants($registry->get('plain')), 'No variant.');
  }

  public function testAnUnknownVariantFails(): void
  {
    $this->expectException(VariantNotFoundException::class);
    $this->factory()->create('articles', ['news', 'unknown']);
  }

  public function testTooManyVariantsFail(): void
  {
    $this->expectException(VariantNotFoundException::class);
    $this->factory()->create('articles', ['news', 'news', 'news']);
  }
}
