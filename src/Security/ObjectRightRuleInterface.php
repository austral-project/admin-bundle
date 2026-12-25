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

use Austral\AdminBundle\Event\QueryAdminEvent;
use Austral\AdminBundle\Module\Module;
use Austral\AdminBundle\Module\ModuleAction;
use Doctrine\ORM\QueryBuilder;

/**
 * Austral Object Right Rule Interface.
 *
 * A rule of the rights by object, for the modules with the option "objectRights": it says which entities of a module a
 * user sees, and what he does with them. Asked by ObjectAccess, only for a user without the role
 * "_ALL_OBJECTS" of the module (a root user has it). Service tagged "austral.admin.object_right" (automatic for the
 * classes of the application).
 *
 * A rule is a veto: every rule must accept, and a rule never gives a right that the roles of the user do not give. It is
 * not a voter of Symfony: with its default strategy (affirmative), one granted vote wins over the denied ones, a voter
 * cannot refuse.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
interface ObjectRightRuleInterface
{
  /**
   * restrict
   * Restricts a query of the module to the entities of the user (andWhere() only: the other conditions are kept). Name
   * the aliases and the parameters so that they are unique in the query. An entity outside the restriction does not exist
   * for the user: not in the list nor the export, 404 for its form and its actions.
   *
   * @param Module       $module
   * @param QueryBuilder $queryBuilder
   * @param string       $rootAlias    Alias of the entities of the module
   * @param string       $context      One of the QueryAdminEvent::CONTEXT_ constants
   *
   * @return void
   *
   * @see QueryAdminEvent
   */
  public function restrict(Module $module, QueryBuilder $queryBuilder, string $rootAlias, string $context): void;

  /**
   * isGranted
   *
   * @param Module $module
   * @param string $action An action of ModuleAction or an extra action of the module; ModuleAction::LIST: the user sees
   *                       the entity
   * @param object $object
   *
   * @return bool False to refuse the action on the entity
   *
   * @see ModuleAction
   */
  public function isGranted(Module $module, string $action, object $object): bool;
}
