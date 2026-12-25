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

use Austral\AdminBundle\Module\Module;
use Austral\AdminBundle\Module\ModuleAction;
use Austral\AdminBundle\Security\ModuleAccess;
use Austral\AdminBundle\Security\ObjectAccess;
use Austral\AdminBundle\Security\ObjectRightRuleInterface;
use Austral\AdminBundle\Tests\Unit\ModuleDefinitions;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * The rules of the rights by object: every rule must accept, a user who sees all the objects has none, no rule at all
 * refuses everything.
 */
#[CoversClass(ObjectAccess::class)]
final class ObjectAccessTest extends TestCase
{
  /**
   * testEveryRuleMustAccept
   *
   * @return void
   */
  public function testEveryRuleMustAccept(): void
  {
    $object = new \stdClass();

    self::assertTrue($this->module([true, true])->isGranted('edit', $object));
    self::assertFalse($this->module([true, false])->isGranted('edit', $object));
    self::assertFalse($this->module([false, true])->isGranted('edit', $object));
    self::assertTrue($this->module([false])->isGranted('edit'), 'Without an entity: the role only.');
    self::assertFalse($this->module([true])->isGranted('delete', $object), 'The rules never give a right that the role refuses.');
  }

  /**
   * testNoRuleRefusesEverything
   *
   * @return void
   */
  public function testNoRuleRefusesEverything(): void
  {
    self::assertFalse($this->module([])->isGranted('edit', new \stdClass()));
    self::assertSame('1 = 0', $this->restriction([]));

    $access = $this->access(['ROLE_PAGES', 'ROLE_PAGES_EDIT']);
    self::assertFalse(new Module(ModuleDefinitions::entity('pages', ['object_rights' => true]), $access)->isGranted('edit', new \stdClass()), 'A module without ObjectAccess.');
  }

  /**
   * testTheRulesAreNotAskedWithoutTheOptionNorWithAllTheObjects
   *
   * @return void
   */
  public function testTheRulesAreNotAskedWithoutTheOptionNorWithAllTheObjects(): void
  {
    self::assertTrue($this->module([false], enabled: false)->isGranted('edit', new \stdClass()));
    self::assertTrue($this->module([false], ['ROLE_PAGES_ALL_OBJECTS'])->isGranted('edit', new \stdClass()));
    self::assertSame('', $this->restriction([false], enabled: false));
    self::assertSame('', $this->restriction([false], ['ROLE_PAGES_ALL_OBJECTS']));
  }

  /**
   * testEveryRuleRestrictsTheQuery
   *
   * @return void
   */
  public function testEveryRuleRestrictsTheQuery(): void
  {
    self::assertSame('root.rule0 = true AND root.rule1 = true', $this->restriction([true, true]));
  }

  /**
   * testTheRulesReceiveTheNameOfTheAction
   *
   * @return void
   */
  public function testTheRulesReceiveTheNameOfTheAction(): void
  {
    $actions = new \ArrayObject();
    $this->module([true], ['ROLE_PAGES_CHANGE'], actions: $actions)->isGranted('change', new \stdClass());

    self::assertSame([ModuleAction::TOGGLE], $actions->getArrayCopy(), 'The names of the 3.1 are replaced.');
  }

  /**
   * restriction
   *
   * @param list<bool>   $rules
   * @param list<string> $roles
   * @param bool         $enabled
   *
   * @return string The condition added to the query
   */
  private function restriction(array $rules, array $roles = [], bool $enabled = true): string
  {
    $queryBuilder = new QueryBuilder($this->createStub(EntityManagerInterface::class));
    $this->objectAccess($rules)->restrict($this->module($rules, $roles, $enabled), $queryBuilder, 'root', 'list');

    return (string) $queryBuilder->getDQLPart('where');
  }

  /**
   * module
   *
   * @param list<bool>                     $rules   The answers of the rules
   * @param list<string>                   $roles   Roles of the user, with those to list and edit
   * @param bool                           $enabled
   * @param \ArrayObject<int, string>|null $actions The actions asked to the rules
   *
   * @return Module
   */
  private function module(array $rules, array $roles = [], bool $enabled = true, ?\ArrayObject $actions = null): Module
  {
    return new Module(ModuleDefinitions::entity('pages', ['object_rights' => $enabled]), $this->access(['ROLE_PAGES', 'ROLE_PAGES_EDIT', ...$roles]), objectAccess: $this->objectAccess($rules, $actions));
  }

  /**
   * access
   *
   * @param list<string> $roles
   *
   * @return ModuleAccess
   */
  private function access(array $roles): ModuleAccess
  {
    $checker = $this->createStub(AuthorizationCheckerInterface::class);
    $checker->method('isGranted')->willReturnCallback(static fn (mixed $role): bool => \in_array($role, $roles, true));

    return new ModuleAccess($checker);
  }

  /**
   * objectAccess
   *
   * @param list<bool>                     $rules
   * @param \ArrayObject<int, string>|null $actions
   *
   * @return ObjectAccess
   */
  private function objectAccess(array $rules, ?\ArrayObject $actions = null): ObjectAccess
  {
    $services = [];
    foreach ($rules as $index => $granted)
    {
      $rule = $this->createStub(ObjectRightRuleInterface::class);
      $rule->method('isGranted')->willReturnCallback(static function (Module $module, string $action) use ($granted, $actions): bool {
        $actions?->append($action);

        return $granted;
      });
      $rule->method('restrict')->willReturnCallback(static function (Module $module, QueryBuilder $queryBuilder, string $rootAlias) use ($index): void {
        $queryBuilder->andWhere("{$rootAlias}.rule{$index} = true");
      });
      $services[] = $rule;
    }

    return new ObjectAccess($services);
  }
}
