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

namespace Austral\AdminBundle\DependencyInjection\Compiler;

use Austral\AdminBundle\Admin\Admin;
use Austral\AdminBundle\Attribute\AsAdminModule;
use Austral\AdminBundle\DependencyInjection\AustralAdminExtension;
use Austral\AdminBundle\DependencyInjection\Configuration;
use Austral\AdminBundle\Export\Exporter;
use Austral\AdminBundle\Module\ModuleAction;
use Austral\AdminBundle\Module\ModuleDefinition;
use Austral\AdminBundle\Module\ModuleFactory;
use Austral\AdminBundle\Module\ModuleRegistry;
use Austral\AdminBundle\Page\AccountPage;
use Austral\AdminBundle\Routing\AdminRouteLoader;
use Austral\AdminBundle\Routing\AdminUrlGenerator;
use Austral\AdminBundle\Security\ObjectRightRuleInterface;
use Austral\AdminBundle\Variant\ModuleVariantProviderInterface;
use Austral\ListBundle\Column\ChoicesColumn;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\Compiler\PriorityTaggedServiceTrait;
use Symfony\Component\DependencyInjection\Compiler\ServiceLocatorTagPass;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Exception\InvalidArgumentException;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Austral Module Registry Pass.
 *
 * Reads "austral_admin.modules" and the attributes AsAdminModule once, at the compilation of the container: the definitions are checked (Admin
 * services, entity managers, actions, formats), their variant providers chosen, and the registry and the service
 * locators of the module factory are built. A mistake in the configuration fails here, not on a request.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class ModuleRegistryPass implements CompilerPassInterface
{
  use PriorityTaggedServiceTrait;

  public const string PARAMETER_ROUTES_HASH = 'austral_admin.routes_hash';

  /**
   * Defaults of the options "batchActions" and "objectRights" of the entity modules.
   */
  public const string PARAMETER_BATCH_ACTIONS = 'austral_admin.batch_actions';
  public const string PARAMETER_OBJECT_RIGHTS = 'austral_admin.object_rights';

  private const string SEGMENT = '/^[A-Za-z0-9][A-Za-z0-9_-]*$/';

  /**
   * @param ContainerBuilder $container
   *
   * @return void
   */
  public function process(ContainerBuilder $container): void
  {
    if (!$container->hasDefinition(ModuleRegistry::class))
    {
      return;
    }
    $configs = $container->hasParameter(AustralAdminExtension::PARAMETER_MODULES) ? $container->getParameter(AustralAdminExtension::PARAMETER_MODULES) : [];
    $container->getParameterBag()->remove(AustralAdminExtension::PARAMETER_MODULES);
    $modules = $this->modules($container, \is_array($configs) ? array_values(array_filter($configs, 'is_array')) : []);

    $definitions = [];
    foreach ($modules as $key => $module)
    {
      if (\is_array($module))
      {
        $this->collect($container, (string) $key, $module, null, $definitions);
      }
    }

    $this->checkObjectRights($container, $definitions);

    $providers = array_map('strval', $this->findAndSortTaggedServices(AustralAdminExtension::TAG_VARIANT_PROVIDER, $container));
    $admins = [];
    $entityManagers = [];
    $variantProviders = [];
    foreach ($definitions as $path => $definition)
    {
      if (null !== $definition['admin'])
      {
        $admins[$definition['admin']] = new Reference($definition['admin']);
      }
      if (null !== $definition['entity_manager'])
      {
        $entityManagers[$definition['entity_manager']] = new Reference($definition['entity_manager']);
        $value = ModuleDefinition::fromArray($definition);
        foreach ($providers as $provider)
        {
          /** @var class-string<ModuleVariantProviderInterface> $class */
          $class = $this->serviceClass($container, $provider);
          if ($class::supports($value))
          {
            $definitions[$path]['variant_providers'][] = $provider;
            $variantProviders[$provider] = new Reference($provider);
          }
        }
      }
    }

    $container->getDefinition(ModuleRegistry::class)->setArgument('$rawDefinitions', $definitions);
    // The routes are built from the modules, the path and the host: their cache is refreshed when they change.
    $container->setParameter(self::PARAMETER_ROUTES_HASH, hash('xxh128', serialize([
      $definitions,
      $container->hasParameter('austral_admin.path') ? $container->getParameter('austral_admin.path') : null,
      $container->hasParameter('austral_admin.host') ? $container->getParameter('austral_admin.host') : null,
      $container->hasParameter('austral_admin.languages.content') ? $container->getParameter('austral_admin.languages.content') : null,
    ])));
    $container->getDefinition(ModuleFactory::class)
      ->setArgument('$admins', ServiceLocatorTagPass::register($container, $admins))
      ->setArgument('$entityManagers', ServiceLocatorTagPass::register($container, $entityManagers))
      ->setArgument('$variantProviders', ServiceLocatorTagPass::register($container, $variantProviders));
  }

  /**
   * The modules of the attributes AsAdminModule first, then the configurations (bundles, application): the YAML
   * wins.
   *
   * @param ContainerBuilder              $container
   * @param list<array<array-key, mixed>> $configs   The "modules" of each configuration of austral_admin
   *
   * @return array<array-key, mixed>
   */
  private function modules(ContainerBuilder $container, array $configs): array
  {
    $declared = [];
    $collectPaths = static function (array $modules, string $prefix) use (&$collectPaths, &$declared): void {
      foreach ($modules as $key => $module)
      {
        $declared[$prefix.$key] = true;
        if (\is_array($module) && \is_array($module['children'] ?? null))
        {
          $collectPaths($module['children'], $prefix.$key.'/');
        }
      }
    };
    foreach ($configs as $config)
    {
      $collectPaths($config, '');
    }

    $attributeModules = [];
    $parents = [];
    foreach (array_keys($container->findTaggedServiceIds(AustralAdminExtension::TAG_ADMIN)) as $id)
    {
      $class = $this->serviceClass($container, (string) $id);
      $reflection = $container->getReflectionClass($class);
      foreach ($reflection?->getAttributes(AsAdminModule::class) ?? [] as $attribute)
      {
        $module = $attribute->newInstance();
        $keys = null !== $module->parent ? [...explode('/', trim($module->parent, '/')), $module->getKey($class)] : [$module->getKey($class)];
        $keyPath = implode('/', $keys);
        if (isset($parents[$keyPath]))
        {
          throw new InvalidArgumentException(\sprintf('Two attributes AsAdminModule declare the module "%s" (%s and %s).', $keyPath, $parents[$keyPath]['class'], $class));
        }
        $parents[$keyPath] = ['class' => $class, 'parent' => $module->parent];
        $declared[$keyPath] = true;

        $node = &$attributeModules;
        foreach (\array_slice($keys, 0, -1) as $key)
        {
          $node[$key] ??= [];
          $node[$key]['children'] ??= [];
          $node = &$node[$key]['children'];
        }
        // The classes of its children may have been read before
        $node[end($keys)] = $module->toConfig((string) $id) + ($node[end($keys)] ?? []);
        unset($node);
      }
    }
    foreach ($parents as $keyPath => ['class' => $class, 'parent' => $parent])
    {
      if (null !== $parent && !isset($declared[trim($parent, '/')]))
      {
        throw new InvalidArgumentException(\sprintf('The parent "%s" of the module "%s" (attribute AsAdminModule of %s) is not a module: give the keys of a module defined in YAML or by another attribute.', $parent, $keyPath, $class));
      }
    }

    $configuration = new Processor()->processConfiguration(new Configuration(), array_map(static fn (array $modules): array => ['modules' => $modules], [$attributeModules, ...$configs]));

    return $configuration['modules'];
  }

  /**
   * @param ContainerBuilder                    $container
   * @param string                              $key
   * @param array<string, mixed>                $module
   * @param string|null                         $parent
   * @param array<string, array<string, mixed>> $definitions
   *
   * @return void
   */
  private function collect(ContainerBuilder $container, string $key, array $module, ?string $parent, array &$definitions): void
  {
    if (false === ($module['enabled'] ?? true))
    {
      return;
    }
    $route = $module['route'] ?? $key;
    if (!\is_string($route) || !preg_match(self::SEGMENT, $route))
    {
      throw new InvalidArgumentException(\sprintf('The route "%s" of the admin module "%s" must contain only letters, digits, "_" and "-".', \is_string($route) ? $route : get_debug_type($route), $key));
    }
    if (null === $parent && \in_array($route, AdminRouteLoader::reservedSegments(), true))
    {
      throw new InvalidArgumentException(\sprintf('The admin module "%s" cannot have the route "%s", used by the pages of the admin (%s): give it another "route".', $key, $route, implode(', ', AdminRouteLoader::reservedSegments())));
    }
    $path = null !== $parent ? "{$parent}/{$route}" : $route;
    if (isset($definitions[$path]))
    {
      throw new InvalidArgumentException(\sprintf('Two admin modules have the path "%s" (key "%s").', $path, $key));
    }

    $admin = $this->string($module['class'] ?? null);
    if (null !== $admin)
    {
      $this->registerAdmin($container, $admin, $path);
    }
    $entityManager = $this->string($module['entity_manager'] ?? null);
    if (null !== $entityManager && !$container->has($entityManager))
    {
      throw new InvalidArgumentException(\sprintf('The entity manager "%s" of the admin module "%s" is not a service.', $entityManager, $path));
    }
    if (null !== $entityManager && null === $admin)
    {
      throw new InvalidArgumentException(\sprintf('The admin module "%s" has an entity manager and no "class": an entity module needs an Admin class.', $path));
    }

    $sortable = $module['sortable'] ?? false;
    $sortable = match (true)
    {
      true === $sortable, '1' === $sortable, 'true' === $sortable => 'position',
      \is_string($sortable) && '' !== $sortable && 'false' !== $sortable && '0' !== $sortable => $sortable,
      default => null,
    };

    $definition = [
      'key' => $key,
      'path' => $path,
      'route' => $route,
      'parent' => $parent,
      'name' => $this->string($module['name'] ?? null) ?? $key,
      'picto' => $this->string($module['picto'] ?? null),
      'picto_tile' => $this->string($module['pictoTile'] ?? null),
      'admin' => $admin,
      'entity_manager' => $entityManager,
      'entity' => $this->string($module['entity'] ?? null) ?? (null !== $entityManager ? $this->entityClass($container, $entityManager) : null),
      'navigation' => [
        'enabled' => (bool) ($module['navigation']['enabled'] ?? true),
        'position' => (int) ($module['navigation']['position'] ?? 0),
      ],
      'tile' => [
        'enabled' => (bool) ($module['tile']['enabled'] ?? true),
        'position' => (int) ($module['tile']['position'] ?? 0),
      ],
      'translate' => $this->string($module['translate'] ?? null),
      'sortable' => null !== $entityManager ? $sortable : null,
      'truncate' => null !== $entityManager && (bool) ($module['truncate'] ?? false),
      'batch_actions' => null !== $entityManager && (bool) ($module['batchActions'] ?? $this->enabledByDefault($container, self::PARAMETER_BATCH_ACTIONS)),
      'batch_confirm' => null !== $entityManager ? $this->batchConfirm($module['batchConfirm'] ?? []) : [],
      // My account is the form of the user of the session: its module takes the rights by object only when it asks for them
      'object_rights' => null !== $entityManager && (bool) ($module['objectRights'] ?? (AccountPage::MODULE !== $path && $this->enabledByDefault($container, self::PARAMETER_OBJECT_RIGHTS))),
      'object_rights_sharing' => (bool) ($module['objectRightsSharing'] ?? false),
      'actions' => null === $entityManager && null !== $admin ? $this->actions($module['actions'] ?? [], $path, true) : [],
      'extend_actions' => null !== $entityManager ? $this->actions($module['extendActions'] ?? [], $path, false) : [],
      'extend_action_options' => null !== $entityManager ? $this->extendActionOptions($module['extendActions'] ?? []) : [],
      'disabled_actions' => $this->disabledActions($module['disabledActions'] ?? [], $path),
      'download_formats' => null !== $entityManager ? $this->formats($module['downloadFormats'] ?? [], $path) : [],
      'security_key' => $this->string($module['security_key'] ?? null) ?? $path,
      'roles' => array_filter($module['roles'] ?? [], 'is_string'),
      'children' => [],
      'variant_providers' => [],
    ];
    if (null !== $definition['admin'] && null === $entityManager && !isset($definition['actions'][ModuleDefinition::PAGE_INDEX]))
    {
      throw new InvalidArgumentException(\sprintf('The page module "%s" needs an action "index" (method of its Admin).', $path));
    }
    $definitions[$path] = $definition;
    if (null !== $parent)
    {
      $definitions[$parent]['children'][] = $path;
    }

    foreach (\is_array($module['children'] ?? null) ? $module['children'] : [] as $childKey => $child)
    {
      if (\is_array($child))
      {
        $this->collect($container, (string) $childKey, $child, $path, $definitions);
      }
    }
  }

  /**
   * batchConfirm
   *
   * @param mixed $actions Option "batchConfirm" of a module
   *
   * @return array<string, bool|list<string>> The values as the keys of the choices ("1" for true, "0" for false)
   */
  private function batchConfirm(mixed $actions): array
  {
    $confirm = [];
    foreach (\is_array($actions) ? $actions : [] as $name => $values)
    {
      $confirm[(string) $name] = \is_array($values) ? array_values(array_map(static fn (mixed $value): string => (string) ChoicesColumn::choiceKey($value), $values)) : (bool) $values;
    }

    return $confirm;
  }

  /**
   * enabledByDefault
   *
   * @param ContainerBuilder $container
   * @param string           $parameter PARAMETER_BATCH_ACTIONS or PARAMETER_OBJECT_RIGHTS
   *
   * @return bool Default value of the option for the entity modules
   */
  private function enabledByDefault(ContainerBuilder $container, string $parameter): bool
  {
    return $container->hasParameter($parameter) && true === $container->getParameter($parameter);
  }

  /**
   * checkObjectRights
   * The rights by object need a rule: without it, the option would hide every entity of the module. The sharing needs the
   * rights by object.
   *
   * @param ContainerBuilder                    $container
   * @param array<string, array<string, mixed>> $definitions
   *
   * @return void
   *
   * @throws InvalidArgumentException when a module has rights by object and no rule is registered, or the sharing without them
   */
  private function checkObjectRights(ContainerBuilder $container, array $definitions): void
  {
    $paths = array_keys(array_filter($definitions, static fn (array $definition): bool => $definition['object_rights']));
    if ($paths && !$container->findTaggedServiceIds(AustralAdminExtension::TAG_OBJECT_RIGHT))
    {
      throw new InvalidArgumentException(\sprintf('The rights by object are enabled on the admin modules "%s" ("objectRights", or "austral_admin.object_rights") without any rule: register a service tagged "%s" that implements %s (austral/security-bundle gives one), or disable them.', implode('", "', $paths), AustralAdminExtension::TAG_OBJECT_RIGHT, ObjectRightRuleInterface::class));
    }
    $sharing = array_keys(array_filter($definitions, static fn (array $definition): bool => $definition['object_rights_sharing'] && !$definition['object_rights']));
    if ($sharing)
    {
      throw new InvalidArgumentException(\sprintf('The option "objectRightsSharing" of the admin modules "%s" needs "objectRights".', implode('", "', $sharing)));
    }
  }

  /**
   * The Admin is a service tagged "austral.admin"; a class that is not a service is registered (without
   * arguments).
   *
   * @param ContainerBuilder $container
   * @param string           $id
   * @param string           $path
   *
   * @return void
   */
  private function registerAdmin(ContainerBuilder $container, string $id, string $path): void
  {
    if (!$container->has($id))
    {
      if (!class_exists($id))
      {
        throw new InvalidArgumentException(\sprintf('The Admin "%s" of the admin module "%s" is neither a service nor a class.', $id, $path));
      }
      $container->setDefinition($id, new Definition($id))->addTag(AustralAdminExtension::TAG_ADMIN);
    }
    $class = $this->serviceClass($container, $id);
    if (!is_a($class, Admin::class, true))
    {
      throw new InvalidArgumentException(\sprintf('The Admin "%s" of the admin module "%s" must extend %s.', $id, $path, Admin::class));
    }
  }

  /**
   * @param ContainerBuilder $container
   * @param string           $id
   *
   * @return class-string
   */
  private function serviceClass(ContainerBuilder $container, string $id): string
  {
    $definition = $container->findDefinition($id);
    $class = $container->getParameterBag()->resolveValue($definition->getClass() ?? $id);
    if (!\is_string($class) || !class_exists($class))
    {
      throw new InvalidArgumentException(\sprintf('The class of the service "%s" cannot be found.', $id));
    }

    return $class;
  }

  /**
   * The entity class given to the entity manager ("$class" argument), null when unknown.
   *
   * @param ContainerBuilder $container
   * @param string           $id
   *
   * @return string|null
   */
  private function entityClass(ContainerBuilder $container, string $id): ?string
  {
    $arguments = $container->findDefinition($id)->getArguments();
    $class = $arguments['$class'] ?? $arguments[2] ?? null;
    $class = \is_string($class) ? $container->getParameterBag()->resolveValue($class) : null;

    return \is_string($class) && '' !== $class ? $class : null;
  }

  /**
   * actions
   * The actions name => method; an extra action given in the long form ({ method, picto, target, is_internal,
   * post, confirm }) gives its method. The long form is only for the extra actions of an entity module: an action of
   * a page module is a method name.
   *
   * @param mixed  $actions
   * @param string $path
   * @param bool   $page
   *
   * @return array<string, string>
   */
  private function actions(mixed $actions, string $path, bool $page): array
  {
    $normalized = [];
    foreach (\is_array($actions) ? $actions : [] as $name => $method)
    {
      $method = \is_array($method) && !$page ? ($method['method'] ?? null) : $method;
      $name = strtolower((string) $name);
      if (!preg_match('/^[a-z][a-z0-9_-]*$/', $name) || \in_array($name, ModuleAction::ENTITY, true) || isset(ModuleAction::ALIASES[$name]) || str_starts_with($name, AdminUrlGenerator::VARIANTS_ROUTE) || (!$page && ModuleDefinition::PAGE_INDEX === $name))
      {
        throw new InvalidArgumentException(\sprintf('The action "%s" of the admin module "%s" is not a valid name (lowercase letters, digits, "_", "-"; not a name of the admin: %s).', $name, $path, implode(', ', [...ModuleAction::ENTITY, ...array_keys(ModuleAction::ALIASES)])));
      }
      if (!\is_string($method) || '' === $method)
      {
        throw new InvalidArgumentException(\sprintf('The action "%s" of the admin module "%s" needs a method name.', $name, $path));
      }
      $normalized[$name] = $method;
    }

    return $normalized;
  }

  /**
   * extendActionOptions
   * Options of the buttons of the extra actions (rows of the list, page of the form), by action; the short form
   * "name: method" gives the defaults. A target "_blank" makes the action external (is_internal false). post: a
   * button sending a form in POST with the CSRF token (no target, checked by the Configuration); confirm: the
   * translation key of the question of the confirmation modal (post only). Called after actions(), which checks the
   * names.
   *
   * @param mixed $actions
   *
   * @return array<string, array{picto: string|null, target: string|null, is_internal: bool, post: bool, confirm: string|null}>
   */
  private function extendActionOptions(mixed $actions): array
  {
    $options = [];
    foreach (\is_array($actions) ? $actions : [] as $name => $action)
    {
      $action = \is_array($action) ? $action : [];
      $target = $this->string($action['target'] ?? null);
      $options[strtolower((string) $name)] = [
        'picto' => $this->string($action['picto'] ?? null),
        'target' => $target,
        'is_internal' => '_blank' !== $target && (bool) ($action['is_internal'] ?? true),
        'post' => (bool) ($action['post'] ?? false),
        'confirm' => $this->string($action['confirm'] ?? null),
      ];
    }

    return $options;
  }

  /**
   * @param mixed  $actions
   * @param string $path
   *
   * @return list<string>
   */
  private function disabledActions(mixed $actions, string $path): array
  {
    $normalized = [];
    foreach (\is_array($actions) ? $actions : [] as $action)
    {
      $action = ModuleAction::normalize((string) $action);
      if (ModuleAction::LIST === $action)
      {
        throw new InvalidArgumentException(\sprintf('The action "list" of the admin module "%s" cannot be disabled: disable the module ("enabled: false").', $path));
      }
      if (ModuleAction::ALL_OBJECTS === $action)
      {
        throw new InvalidArgumentException(\sprintf('The action "%s" of the admin module "%s" cannot be disabled: nobody would see all its entities, disable the rights by object ("objectRights: false").', $action, $path));
      }
      $normalized[] = $action;
    }

    return array_values(array_unique($normalized));
  }

  /**
   * @param mixed  $formats
   * @param string $path
   *
   * @return list<string>
   */
  private function formats(mixed $formats, string $path): array
  {
    $normalized = [];
    foreach (\is_array($formats) ? $formats : [] as $format)
    {
      $format = strtolower((string) $format);
      if (!\in_array($format, Exporter::FORMATS, true))
      {
        throw new InvalidArgumentException(\sprintf('The export format "%s" of the admin module "%s" is unknown: %s.', $format, $path, implode(', ', Exporter::FORMATS)));
      }
      if ('xlsx' === $format && !class_exists(Spreadsheet::class))
      {
        throw new InvalidArgumentException(\sprintf('The export format "xlsx" of the admin module "%s" needs phpoffice/phpspreadsheet: composer require phpoffice/phpspreadsheet.', $path));
      }
      $normalized[] = $format;
    }

    return array_values(array_unique($normalized));
  }

  /**
   * @param mixed $value
   *
   * @return string|null
   */
  private function string(mixed $value): ?string
  {
    return \is_string($value) && '' !== $value ? $value : null;
  }
}
