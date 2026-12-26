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

namespace Austral\AdminBundle\Attribute;

/**
 * Austral As Admin Module.
 *
 * Declares a module on its Admin class, instead of an entry of "austral_admin.modules":
 *
 *   #[AsAdminModule(key: 'categories', entityManager: 'app.entity_manager.category', parent: 'catalog')]
 *   final class CategoryAdmin extends Admin
 *
 * The values are the keys of the YAML configuration and go through the same checks. The YAML wins: the modules
 * of the bundles and of config/packages/austral_admin.yaml change or disable a module of an attribute
 * (catalog: { children: { categories: { enabled: false } } }). The class is a service tagged "austral.admin"
 * (automatic for the Admin classes of the application); the attribute can be repeated (one class, several modules).
 *
 * The long form of an extra action is checked by the Configuration, as in YAML (an unknown key or a wrong type
 * fails at the compilation of the container):
 *
 *   extendActions: [
 *     'preview' => ['method' => 'preview', 'picto' => 'austral-picto/eye', 'target' => '_blank'],
 *     'send' => ['method' => 'send', 'picto' => 'austral-picto/send', 'post' => true, 'confirm' => 'confirm.send'],
 *   ]
 *
 * method: the method of the Admin; picto; target (null, _self, _blank, _parent, _top; _blank: never internal);
 * is_internal (false: not loaded by the ReloadTrigger module); post (a button sending a form in POST with the CSRF
 * token of the admin, without target); confirm (translation key of the question of the confirmation, post only).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
#[\Attribute(\Attribute::TARGET_CLASS | \Attribute::IS_REPEATABLE)]
final class AsAdminModule
{
  /**
   * @param string|null                                $key                 Key of the module, from the class name by default (CategoryAdmin: category)
   * @param string|null                                $parent              Keys of the parent module joined by "/" (security, catalog/products), it must be defined
   * @param string|null                                $entityManager       Service id of the entity manager (entity module)
   * @param array<string, string>                      $actions             Page module: action => method ("index" required)
   * @param array<string, string|array<string, mixed>> $extendActions       Entity module: action on an entity => method, or { method, picto, target, is_internal, post, confirm }
   * @param list<string>                               $disabledActions
   * @param list<string>                               $downloadFormats
   * @param array{enabled?: bool, position?: int}      $navigation
   * @param bool|string                                $sortable            true (field "position") or the position field
   * @param array{enabled?: bool, position?: int}      $tile                Tile of the module on the dashboard and in its container
   * @param array<string, string|false>                $roles               Other roles of the module, which are not those of an action: role => name
   * @param bool|null                                  $batchActions        Actions on the entities selected in the list, null for austral_admin.batch_actions
   * @param bool|null                                  $objectRights        Rights by object, null for austral_admin.object_rights
   * @param array<string, bool|list<scalar>>           $batchConfirm        Batch action => true, false or the values to confirm (change.status: [archived])
   * @param bool                                       $objectRightsSharing The owner of an object shares it with his groups (with $objectRights)
   */
  public function __construct(
    public readonly ?string $key = null,
    public readonly ?string $parent = null,
    public readonly ?string $name = null,
    public readonly ?string $entityManager = null,
    public readonly ?string $entity = null,
    public readonly ?string $route = null,
    public readonly ?string $picto = null,
    public readonly ?string $pictoTile = null,
    public readonly ?string $translate = null,
    public readonly bool|string $sortable = false,
    public readonly bool $truncate = false,
    public readonly array $actions = [],
    public readonly array $extendActions = [],
    public readonly array $disabledActions = [],
    public readonly array $downloadFormats = [],
    public readonly array $navigation = [],
    public readonly ?string $securityKey = null,
    public readonly bool $enabled = true,
    public readonly array $tile = [],
    public readonly array $roles = [],
    public readonly ?bool $batchActions = null,
    public readonly ?bool $objectRights = null,
    public readonly array $batchConfirm = [],
    public readonly bool $objectRightsSharing = false,
  ) {
  }

  /**
   * @param string $class Class of the Admin
   *
   * @return string The key of the module
   */
  public function getKey(string $class): string
  {
    if (null !== $this->key)
    {
      return $this->key;
    }
    $name = (string) preg_replace('/Admin$/', '', substr(strrchr('\\'.$class, '\\') ?: $class, 1));

    return strtolower((string) preg_replace('/(?<!^)[A-Z]/', '-$0', '' !== $name ? $name : 'admin'));
  }

  /**
   * @param string $serviceId Service id of the Admin, its "class" in the configuration
   *
   * @return array<string, mixed> The module as an entry of "austral_admin.modules" (only the values set)
   */
  public function toConfig(string $serviceId): array
  {
    $config = [
      'enabled' => $this->enabled,
      'class' => $serviceId,
      'name' => $this->name,
      'entity_manager' => $this->entityManager,
      'entity' => $this->entity,
      'route' => $this->route,
      'picto' => $this->picto,
      'pictoTile' => $this->pictoTile,
      'translate' => $this->translate,
      'security_key' => $this->securityKey,
      'batchActions' => $this->batchActions,
      'objectRights' => $this->objectRights,
    ];
    $config = array_filter($config, static fn (mixed $value): bool => null !== $value);
    if (false !== $this->sortable)
    {
      $config['sortable'] = $this->sortable;
    }
    if ($this->truncate)
    {
      $config['truncate'] = true;
    }
    if ($this->objectRightsSharing)
    {
      $config['objectRightsSharing'] = true;
    }
    foreach (['actions', 'extendActions', 'disabledActions', 'downloadFormats', 'navigation', 'tile', 'roles', 'batchConfirm'] as $key)
    {
      if ([] !== $this->{$key})
      {
        $config[$key] = $this->{$key};
      }
    }

    return $config;
  }
}
