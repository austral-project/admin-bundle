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

use Austral\AdminBundle\Module\ModuleDefinition;
use Austral\AdminBundle\Module\ModuleRegistry;

/**
 * Austral Role Tree.
 *
 * The roles of the modules, in the order of the navigation, for the form of the groups and the command
 * austral:admin:roles: those of their actions, then those they declare ("roles").
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class RoleTree
{
  /**
   * @param ModuleRegistry $registry
   */
  public function __construct(private readonly ModuleRegistry $registry)
  {
  }

  /**
   * @return list<array{definition: ModuleDefinition, depth: int, roles: array<string, string>}> Depth first, role => action (or name of a declared role)
   */
  public function modules(): array
  {
    $modules = [];
    $walk = function (array $definitions, int $depth) use (&$walk, &$modules): void {
      /** @var ModuleDefinition $definition */
      foreach ($definitions as $definition)
      {
        $modules[] = ['definition' => $definition, 'depth' => $depth, 'roles' => ModuleRoles::roles($definition)];
        $walk($this->registry->children($definition), $depth + 1);
      }
    };
    $walk($this->registry->roots(), 0);

    // A declared role that is already the one of an action, or declared by another module, is given once
    $known = array_merge(...array_column($modules, 'roles'));
    foreach ($modules as $index => $module)
    {
      foreach (array_diff_key($module['definition']->getRoles(), $known) as $role => $name)
      {
        $modules[$index]['roles'][$role] = $name;
        $known[$role] = $name;
      }
    }

    return $modules;
  }

  /**
   * @return array<string, string> Role => name ("<ancestor names / module name> - <action>")
   */
  public function roles(): array
  {
    $roles = [];
    foreach ($this->modules() as $module)
    {
      foreach ($module['roles'] as $role => $action)
      {
        $roles[$role] ??= $this->name($module['definition'], $action);
      }
    }

    return $roles;
  }

  /**
   * Name of the role (unique column, the duplicates are refused by austral:admin:roles): the names of the
   * ancestors and of the module, then the action ("Email - list", "Email / Templates - list").
   *
   * @param ModuleDefinition $definition
   * @param string           $action
   *
   * @return string Name of the role, saved in the database
   */
  public function name(ModuleDefinition $definition, string $action): string
  {
    $names = array_map(static fn (ModuleDefinition $ancestor): string => $ancestor->getName(), $this->registry->ancestors($definition));
    $names[] = $definition->getName();

    return implode(' / ', $names)." - {$action}";
  }
}
