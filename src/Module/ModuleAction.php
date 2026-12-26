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

namespace Austral\AdminBundle\Module;

/**
 * Austral Module Action.
 *
 * Names of the actions of a module. "list" is the access to the module: the list of an entity module, the index
 * of a page module, the tiles of a container module.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class ModuleAction
{
  public const string LIST = 'list';
  public const string CREATE = 'create';
  public const string EDIT = 'edit';

  /**
   * The short form of an entity, opened from the website (component Austral:QuickEdit); the right of the edition (role
   * "_EDIT").
   */
  public const string QUICK_EDIT = 'quick-edit';
  public const string DUPLICATE = 'duplicate';
  public const string DELETE = 'delete';
  public const string TRUNCATE = 'truncate';
  public const string TOGGLE = 'toggle';
  public const string SORT = 'sort';
  public const string EXPORT = 'export';

  /**
   * Creates the translation of an entity in a language of the content (POST), from its reference translation; the
   * right of the edition (role "_EDIT").
   */
  public const string TRANSLATE = 'translate';

  /**
   * Action on the entities selected in the list (POST), on a module with the option "batchActions": the role of the
   * module, then the right of the action itself (delete, toggle...) for each entity.
   */
  public const string BATCH = 'batch';

  /**
   * Not a page: the right to see and to change every entity of a module with the option "objectRights" (role
   * "_ALL_OBJECTS"); without it, the rules of the rights by object apply (ObjectAccess).
   */
  public const string ALL_OBJECTS = 'all-objects';

  /**
   * Actions of an entity module.
   */
  public const array ENTITY = [
    self::LIST,
    self::CREATE,
    self::EDIT,
    self::QUICK_EDIT,
    self::DUPLICATE,
    self::DELETE,
    self::TRUNCATE,
    self::TOGGLE,
    self::SORT,
    self::EXPORT,
    self::TRANSLATE,
    self::BATCH,
    self::ALL_OBJECTS,
  ];

  /**
   * Actions whose URL can end with the language of the content (always for "translate").
   */
  public const array WITH_LANGUAGE = [
    self::LIST,
    self::CREATE,
    self::EDIT,
    self::QUICK_EDIT,
    self::DUPLICATE,
    self::DELETE,
    self::TRANSLATE,
    self::BATCH,
  ];

  /**
   * Names of the 3.1 accepted in "disabledActions"; an action of the project cannot have one of them
   * (ModuleRegistryPass).
   */
  public const array ALIASES = [
    'change' => self::TOGGLE,
    'download' => self::EXPORT,
    'sortable' => self::SORT,
  ];

  /**
   * Suffix of the role of an action (the role of the module followed by "_<suffix>"), null for the role of the
   * module. The suffixes of the 3.1 are kept: the roles saved in the database stay valid.
   */
  public const array ROLE_SUFFIXES = [
    self::LIST => null,
    self::CREATE => 'CREATE',
    self::EDIT => 'EDIT',
    self::QUICK_EDIT => 'EDIT',
    self::DUPLICATE => 'DUPLICATE',
    self::DELETE => 'DELETE',
    self::TRUNCATE => 'TRUNCATE',
    self::TOGGLE => 'CHANGE',
    self::SORT => 'EDIT',
    self::EXPORT => 'DOWNLOAD',
    self::TRANSLATE => 'EDIT',
    self::BATCH => null,
    self::ALL_OBJECTS => 'ALL_OBJECTS',
  ];

  /**
   * @param string $action
   *
   * @return string The name of the action, the 3.1 names replaced
   */
  public static function normalize(string $action): string
  {
    $action = strtolower($action);

    return self::ALIASES[$action] ?? $action;
  }
}
