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

namespace Austral\AdminBundle\Tests\Fixtures\Variant;

use Austral\AdminBundle\Module\Module;
use Austral\AdminBundle\Module\ModuleDefinition;
use Austral\AdminBundle\Tests\Fixtures\Entity\Page;
use Austral\AdminBundle\Variant\ModuleVariant;
use Austral\AdminBundle\Variant\NavigationVariantProviderInterface;

/**
 * Variants of the test module "agenda", shown in the menu of the admin (as the domains of domain-bundle).
 */
final class AgendaVariantProvider implements NavigationVariantProviderInterface
{
  /**
   * Variants given: a test may keep one only.
   *
   * @var array<string, string>
   */
  public static array $sites = ['site-a' => 'Site A', 'site-b' => 'Site B'];

  /**
   * Modules given to variants() (none created by the menu has an Admin).
   *
   * @var list<Module>
   */
  public static array $modules = [];

  public static function supports(ModuleDefinition $definition): bool
  {
    return Page::class === $definition->getEntityClass() && 'agenda' === $definition->getKey();
  }

  public function variants(Module $module, array $parents): iterable
  {
    self::$modules[] = $module;
    foreach (self::$sites as $key => $name)
    {
      yield new ModuleVariant($key, $name);
    }
  }
}
