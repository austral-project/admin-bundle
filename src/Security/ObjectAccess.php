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

namespace Austral\AdminBundle\Security;

use Austral\AdminBundle\Module\Module;
use Austral\AdminBundle\Module\ModuleAction;
use Doctrine\ORM\QueryBuilder;

/**
 * Austral Object Access.
 *
 * Rights by object of the modules with the option "objectRights": the rules (ObjectRightRuleInterface) apply to a user who
 * has not the role "_ALL_OBJECTS" of the module (ModuleAction::ALL_OBJECTS). They restrict every query of the module
 * (EntityQuery::queryBuilder()) and refuse an action on an entity (Module::isGranted() with the entity).
 *
 * Without rule, nothing is granted: a restricted user sees no entity (ModuleRegistryPass already refuses a module with
 * the option and no rule).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class ObjectAccess
{
  /**
   * __construct
   *
   * @param iterable<ObjectRightRuleInterface> $rules
   */
  public function __construct(private readonly iterable $rules)
  {
  }

  /**
   * isRestricted
   *
   * @param Module $module
   *
   * @return bool True when the rules apply to the user: rights by object enabled, without the role "_ALL_OBJECTS"
   */
  public function isRestricted(Module $module): bool
  {
    return $module->getDefinition()->isObjectRightsEnabled() && !$module->isGranted(ModuleAction::ALL_OBJECTS);
  }

  /**
   * restrict
   * Restricts a query of the module to the entities of the user, nothing for a user who sees them all.
   *
   * @param Module       $module
   * @param QueryBuilder $queryBuilder
   * @param string       $rootAlias
   * @param string       $context      One of the QueryAdminEvent::CONTEXT_ constants
   *
   * @return void
   */
  public function restrict(Module $module, QueryBuilder $queryBuilder, string $rootAlias, string $context): void
  {
    if (!$this->isRestricted($module))
    {
      return;
    }
    $restricted = false;
    foreach ($this->rules as $rule)
    {
      $rule->restrict($module, $queryBuilder, $rootAlias, $context);
      $restricted = true;
    }
    if (!$restricted)
    {
      $queryBuilder->andWhere('1 = 0');
    }
  }

  /**
   * isGranted
   * The rules only, not the roles: use Module::isGranted() with the entity.
   *
   * @param Module $module
   * @param string $action
   * @param object $object
   *
   * @return bool True when every rule accepts the action on the entity, or for a user who sees them all
   */
  public function isGranted(Module $module, string $action, object $object): bool
  {
    if (!$this->isRestricted($module))
    {
      return true;
    }
    $action = ModuleAction::normalize($action);
    $granted = false;
    foreach ($this->rules as $rule)
    {
      if (!$rule->isGranted($module, $action, $object))
      {
        return false;
      }
      $granted = true;
    }

    return $granted;
  }
}
