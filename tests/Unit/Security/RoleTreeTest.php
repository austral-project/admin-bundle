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

namespace Austral\AdminBundle\Tests\Unit\Security;

use Austral\AdminBundle\Module\ModuleRegistry;
use Austral\AdminBundle\Security\RoleTree;
use Austral\AdminBundle\Tests\Unit\ModuleDefinitions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Austral Role Tree Test.
 *
 * The name of a role (unique in the database): the names of the ancestors and of the module, then the action. Two
 * children with the same name under two parents have two names.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
#[CoversClass(RoleTree::class)]
final class RoleTreeTest extends TestCase
{
  /**
   * names
   *
   * @return iterable<string, array{string, string, string}>
   */
  public static function names(): iterable
  {
    yield 'root' => ['email', 'list', 'Email - list'];
    yield 'child' => ['email/templates', 'list', 'Email / Templates - list'];
    yield 'grandchild' => ['email/templates/layouts', 'list', 'Email / Templates / Layouts - list'];
    yield 'action of a grandchild' => ['email/templates/layouts', 'refresh', 'Email / Templates / Layouts - refresh'];
    yield 'without name: the key' => ['newsletter', 'list', 'newsletter - list'];
    yield 'same name under another parent' => ['newsletter/templates', 'list', 'newsletter / Templates - list'];
  }

  /**
   * testTheNameOfTheRole
   *
   * @param string $path
   * @param string $action
   * @param string $name
   *
   * @return void
   */
  #[DataProvider('names')]
  public function testTheNameOfTheRole(string $path, string $action, string $name): void
  {
    $registry = self::registry();

    self::assertSame($name, new RoleTree($registry)->name($registry->get($path), $action));
  }

  /**
   * testTheRolesHaveTheNamesOfTheAncestors
   *
   * @return void
   */
  public function testTheRolesHaveTheNamesOfTheAncestors(): void
  {
    self::assertSame([
      'ROLE_EMAIL' => 'Email - list',
      'ROLE_EMAIL_TEMPLATES' => 'Email / Templates - list',
      'ROLE_EMAIL_TEMPLATES_LAYOUTS' => 'Email / Templates / Layouts - list',
      'ROLE_EMAIL_TEMPLATES_LAYOUTS_REFRESH' => 'Email / Templates / Layouts - refresh',
      'ROLE_NEWSLETTER' => 'newsletter - list',
      'ROLE_NEWSLETTER_TEMPLATES' => 'newsletter / Templates - list',
    ], new RoleTree(self::registry())->roles(), 'Depth first, in navigation order.');
  }

  /**
   * testTheDeclaredRolesFollowTheActionsOfTheirModule
   *
   * @return void
   */
  public function testTheDeclaredRolesFollowTheActionsOfTheirModule(): void
  {
    $tree = new RoleTree(new ModuleRegistry([
      'shop' => ModuleDefinitions::raw('shop', ['name' => 'Shop', 'children' => ['shop/orders'], 'roles' => ['ROLE_SHOP_VIP' => 'vip-access', 'ROLE_SHOP_ORDERS' => 'orders'], 'navigation' => ['enabled' => true, 'position' => 1]]),
      'shop/orders' => ModuleDefinitions::raw('shop/orders', ['name' => 'Orders', 'roles' => ['ROLE_SHOP_VIP' => 'vip']]),
    ]));

    self::assertSame([
      'ROLE_SHOP' => 'Shop - list',
      'ROLE_SHOP_VIP' => 'Shop - vip-access',
      'ROLE_SHOP_ORDERS' => 'Shop / Orders - list',
    ], $tree->roles(), 'The role of an action of another module, or declared twice, is given once.');
    self::assertSame([
      ['ROLE_SHOP' => 'list', 'ROLE_SHOP_VIP' => 'vip-access'],
      ['ROLE_SHOP_ORDERS' => 'list'],
    ], array_column($tree->modules(), 'roles'), 'The switches of the form of the groups.');
  }

  /**
   * testTheNamesOfTheRolesAreUnique
   *
   * @return void
   */
  public function testTheNamesOfTheRolesAreUnique(): void
  {
    $names = new RoleTree(self::registry())->roles();

    self::assertSame(array_values(array_unique($names)), array_values($names), 'Two modules "Templates": two names.');
  }

  /**
   * registry
   *
   * Email > Templates > Layouts (a page module with an action) and newsletter (without name) > Templates.
   *
   * @return ModuleRegistry
   */
  private static function registry(): ModuleRegistry
  {
    return new ModuleRegistry([
      'email' => ModuleDefinitions::raw('email', ['name' => 'Email', 'children' => ['email/templates'], 'navigation' => ['enabled' => true, 'position' => 1]]),
      'email/templates' => ModuleDefinitions::raw('email/templates', ['name' => 'Templates', 'children' => ['email/templates/layouts']]),
      'email/templates/layouts' => ModuleDefinitions::raw('email/templates/layouts', ['name' => 'Layouts', 'admin' => 'App\\Admin\\ToolAdmin', 'actions' => ['index' => 'index', 'refresh' => 'refresh']]),
      'newsletter' => ModuleDefinitions::raw('newsletter', ['children' => ['newsletter/templates'], 'navigation' => ['enabled' => true, 'position' => 2]]),
      'newsletter/templates' => ModuleDefinitions::raw('newsletter/templates', ['name' => 'Templates']),
    ]);
  }
}
