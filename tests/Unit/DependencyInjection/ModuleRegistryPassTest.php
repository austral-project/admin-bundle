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

namespace Austral\AdminBundle\Tests\Unit\DependencyInjection;

use Austral\AdminBundle\DependencyInjection\AustralAdminExtension;
use Austral\AdminBundle\DependencyInjection\Compiler\ModuleRegistryPass;
use Austral\AdminBundle\DependencyInjection\Configuration;
use Austral\AdminBundle\Module\ModuleDefinition;
use Austral\AdminBundle\Module\ModuleFactory;
use Austral\AdminBundle\Module\ModuleRegistry;
use Austral\AdminBundle\Routing\AdminRouteLoader;
use Austral\AdminBundle\Tests\Fixtures\Admin\PageAdmin;
use Austral\AdminBundle\Tests\Fixtures\Entity\Page;
use Austral\AdminBundle\Tests\Fixtures\Security\PageObjectRight;
use Austral\AdminBundle\Tests\Fixtures\Variant\CategoryVariantProvider;
use Austral\EntityBundle\EntityManager\EntityManager;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Exception\InvalidArgumentException;

final class ModuleRegistryPassTest extends TestCase
{
  /**
   * @param array<string, mixed> ...$modules The "modules" of each configuration, the application last
   */
  private static function container(array ...$modules): ContainerBuilder
  {
    $container = new ContainerBuilder();
    // As the extension: each configuration checked, then given as it is
    new Processor()->processConfiguration(new Configuration(), array_map(static fn (array $config): array => ['modules' => $config], $modules));
    $container->setParameter(AustralAdminExtension::PARAMETER_MODULES, array_values($modules));
    $container->setParameter('app.page.class', Page::class);
    $container->register(ModuleRegistry::class, ModuleRegistry::class);
    $container->register(ModuleFactory::class, ModuleFactory::class);
    $container->register('app.entity_manager.page', EntityManager::class)->setArgument('$class', '%app.page.class%');
    $container->register('app.entity_manager.unknown', EntityManager::class);
    $container->register(PageAdmin::class, PageAdmin::class)->addTag(AustralAdminExtension::TAG_ADMIN);
    $container->register(CategoryVariantProvider::class, CategoryVariantProvider::class)->addTag(AustralAdminExtension::TAG_VARIANT_PROVIDER);

    return $container;
  }

  /**
   * @return array<string, array<string, mixed>>
   */
  private static function definitions(ContainerBuilder $container): array
  {
    new ModuleRegistryPass()->process($container);

    /* @var array<string, array<string, mixed>> */
    return $container->getDefinition(ModuleRegistry::class)->getArgument('$rawDefinitions');
  }

  public function testTheDefinitionsAreNormalized(): void
  {
    $definitions = self::definitions(self::container([
      'articles' => ['class' => PageAdmin::class, 'entity_manager' => 'app.entity_manager.page', 'sortable' => true, 'disabledActions' => ['change', 'download'], 'downloadFormats' => ['CSV', 'csv']],
      'website' => ['children' => [
        'pages' => ['route' => 'web-pages', 'class' => PageAdmin::class, 'entity_manager' => 'app.entity_manager.unknown', 'entity' => Page::class, 'sortable' => 'rank'],
        'off' => ['enabled' => false, 'children' => ['child' => []]],
      ]],
    ]));

    self::assertSame(['articles', 'website', 'website/web-pages'], array_keys($definitions));
    self::assertSame(Page::class, $definitions['articles']['entity'], 'The class of the entity manager, its parameter resolved.');
    self::assertSame('position', $definitions['articles']['sortable']);
    self::assertSame(['toggle', 'export'], $definitions['articles']['disabled_actions'], 'The names of the 3.1 are replaced.');
    self::assertSame(['csv'], $definitions['articles']['download_formats']);
    self::assertSame([CategoryVariantProvider::class], $definitions['articles']['variant_providers'], 'CategoryVariantProvider supports the key "articles".');
    self::assertSame(['website/web-pages'], $definitions['website']['children']);
    self::assertSame('rank', $definitions['website/web-pages']['sortable']);
    self::assertSame([], $definitions['website/web-pages']['variant_providers']);
  }

  /**
   * testTheRolesOfTheModules
   *
   * @return void
   */
  public function testTheRolesOfTheModules(): void
  {
    $definitions = self::definitions(self::container(
      ['website' => ['roles' => ['ROLE_WEBSITE_PREVIEW' => 'preview', 'ROLE_WEBSITE_DRAFTS' => 'drafts']]],
      ['website' => ['roles' => ['ROLE_WEBSITE_DRAFTS' => false]], 'articles' => []],
    ));

    self::assertSame(['ROLE_WEBSITE_PREVIEW' => 'preview'], $definitions['website']['roles'], 'false removes the role of a bundle.');
    self::assertSame([], $definitions['articles']['roles']);
  }

  public function testAnAdminClassThatIsNotAServiceIsRegistered(): void
  {
    $container = self::container(['tools' => ['class' => ToolAdmin::class, 'actions' => ['index' => 'index']]]);
    self::definitions($container);

    self::assertTrue($container->getDefinition(ToolAdmin::class)->hasTag(AustralAdminExtension::TAG_ADMIN));
  }

  public function testTheRoutesHashChangesWithTheModules(): void
  {
    $first = self::container(['pages' => ['class' => PageAdmin::class, 'entity_manager' => 'app.entity_manager.page']]);
    $second = self::container(['pages' => ['class' => PageAdmin::class, 'entity_manager' => 'app.entity_manager.page', 'truncate' => true]]);
    self::definitions($first);
    self::definitions($second);

    self::assertNotSame($first->getParameter(ModuleRegistryPass::PARAMETER_ROUTES_HASH), $second->getParameter(ModuleRegistryPass::PARAMETER_ROUTES_HASH));
  }

  /**
   * @return iterable<string, array{array<string, mixed>, string}>
   */
  public static function errors(): iterable
  {
    yield 'unknown entity manager' => [['pages' => ['class' => PageAdmin::class, 'entity_manager' => 'missing']], 'is not a service'];
    yield 'entity module without class' => [['pages' => ['entity_manager' => 'app.entity_manager.page']], 'needs an Admin class'];
    yield 'unknown class' => [['pages' => ['class' => 'App\\Missing', 'entity_manager' => 'app.entity_manager.page']], 'neither a service nor a class'];
    yield 'not an Admin' => [['pages' => ['class' => \ArrayObject::class, 'entity_manager' => 'app.entity_manager.page']], 'must extend'];
    yield 'invalid route' => [['pages' => ['route' => 'a/b']], 'must contain only'];
    yield 'same path' => [['pages' => [], 'other' => ['route' => 'pages']], 'Two admin modules'];
    yield 'page without index' => [['tools' => ['class' => ToolAdmin::class, 'actions' => ['refresh' => 'refresh']]], 'needs an action "index"'];
    yield 'reserved action' => [['pages' => ['class' => PageAdmin::class, 'entity_manager' => 'app.entity_manager.page', 'extendActions' => ['edit' => 'edit']]], 'not a valid name'];
    foreach (['change', 'download', 'sortable'] as $alias)
    {
      yield "extra action with the 3.1 name {$alias}" => [['pages' => ['class' => PageAdmin::class, 'entity_manager' => 'app.entity_manager.page', 'extendActions' => [$alias => 'publish']]], "The action \"{$alias}\" of the admin module \"pages\" is not a valid name"];
      yield "action of a page with the 3.1 name {$alias}" => [['tools' => ['class' => ToolAdmin::class, 'actions' => ['index' => 'index', $alias => 'refresh']]], "The action \"{$alias}\" of the admin module \"tools\" is not a valid name"];
    }
    foreach (AdminRouteLoader::reservedSegments() as $segment)
    {
      yield "route of the admin {$segment}" => [['pages' => ['route' => $segment]], "cannot have the route \"{$segment}\""];
    }
    yield 'key used by a page of the admin' => [['me' => []], 'cannot have the route "me"'];
    yield 'unknown format' => [['pages' => ['class' => PageAdmin::class, 'entity_manager' => 'app.entity_manager.page', 'downloadFormats' => ['pdf']]], 'is unknown'];
    yield 'all the objects disabled' => [['pages' => ['class' => PageAdmin::class, 'entity_manager' => 'app.entity_manager.page', 'disabledActions' => ['all-objects']]], 'cannot be disabled'];
    yield 'sharing without rights by object' => [['pages' => ['class' => PageAdmin::class, 'entity_manager' => 'app.entity_manager.page', 'objectRightsSharing' => true]], 'needs "objectRights"'];
    yield 'rights by object without rule' => [['pages' => ['class' => PageAdmin::class, 'entity_manager' => 'app.entity_manager.page', 'objectRights' => true]], 'on the admin modules "pages" ("objectRights", or "austral_admin.object_rights") without any rule'];
    yield 'list disabled' => [['pages' => ['class' => PageAdmin::class, 'entity_manager' => 'app.entity_manager.page', 'disabledActions' => ['list']]], 'cannot be disabled'];
  }

  public function testTheSharingOfTheObjects(): void
  {
    $entity = ['class' => PageAdmin::class, 'entity_manager' => 'app.entity_manager.page', 'objectRights' => true];
    $container = self::container(['shared' => $entity + ['objectRightsSharing' => true], 'closed' => $entity]);
    $container->register(PageObjectRight::class, PageObjectRight::class)->addTag(AustralAdminExtension::TAG_OBJECT_RIGHT);
    $definitions = self::definitions($container);

    self::assertTrue(ModuleDefinition::fromArray($definitions['shared'])->isObjectRightsSharingEnabled());
    self::assertFalse(ModuleDefinition::fromArray($definitions['closed'])->isObjectRightsSharingEnabled());
  }

  /**
   * @param array<string, mixed> $modules
   */
  #[DataProvider('errors')]
  public function testAMistakeFailsAtTheCompilation(array $modules, string $message): void
  {
    $this->expectException(\InvalidArgumentException::class);
    $this->expectExceptionMessage($message);
    self::definitions(self::container($modules));
  }

  public function testARouteOfTheAdminIsAllowedUnderAnotherModule(): void
  {
    $definitions = self::definitions(self::container(['website' => ['children' => ['login' => []]], 'me' => ['enabled' => false], 'password' => ['route' => 'passwords']]));

    self::assertSame(['website', 'website/login', 'passwords'], array_keys($definitions));
  }

  public function testTheModulesOfTheAttributes(): void
  {
    $container = self::container(['catalog' => ['name' => 'Catalog']]);
    $container->register(CategoryAdmin::class, CategoryAdmin::class)->addTag(AustralAdminExtension::TAG_ADMIN);
    $definitions = self::definitions($container);

    self::assertSame(['catalog', 'catalog/category', 'tags'], array_keys($definitions));
    self::assertSame(CategoryAdmin::class, $definitions['catalog/category']['admin']);
    self::assertSame('category', $definitions['catalog/category']['key'], 'The key from the class name.');
    self::assertSame('position', $definitions['catalog/category']['sortable']);
    self::assertSame(Page::class, $definitions['catalog/category']['entity']);
    self::assertSame(['catalog/category'], $definitions['catalog']['children']);
    self::assertSame(['csv'], $definitions['tags']['download_formats'], 'The attribute is repeatable.');
    self::assertSame(['publish' => 'publish'], $definitions['tags']['extend_actions']);
  }

  /**
   * @return iterable<string, array{list<class-string>}>
   */
  public static function classOrders(): iterable
  {
    yield 'parent first' => [[ShopAdmin::class, ShelfAdmin::class, BoxAdmin::class]];
    yield 'child first' => [[BoxAdmin::class, ShelfAdmin::class, ShopAdmin::class]];
    yield 'parent in the middle' => [[ShelfAdmin::class, ShopAdmin::class, BoxAdmin::class]];
  }

  /**
   * @param list<class-string> $classes
   */
  #[DataProvider('classOrders')]
  public function testTheOrderOfTheClassesChangesNothing(array $classes): void
  {
    $container = self::container([]);
    foreach ($classes as $class)
    {
      $container->register($class, $class)->addTag(AustralAdminExtension::TAG_ADMIN);
    }
    $definitions = self::definitions($container);

    self::assertSame(['shop', 'shop/shelf', 'shop/shelf/box'], array_keys($definitions));
    self::assertSame(['Shop', 'Shelf', 'Box'], array_column($definitions, 'name'));
    self::assertSame(['shop/shelf'], $definitions['shop']['children']);
    self::assertSame(['shop/shelf/box'], $definitions['shop/shelf']['children']);
  }

  public function testTheYamlWinsOverTheAttributes(): void
  {
    $bundle = ['catalog' => ['name' => 'Catalog', 'children' => ['category' => ['name' => 'From a bundle']]]];
    $application = ['catalog' => ['children' => ['category' => ['downloadFormats' => ['json']]]], 'tags' => ['enabled' => false]];
    $container = self::container($bundle, $application);
    $container->register(CategoryAdmin::class, CategoryAdmin::class)->addTag(AustralAdminExtension::TAG_ADMIN);
    $definitions = self::definitions($container);

    self::assertSame('From a bundle', $definitions['catalog/category']['name']);
    self::assertSame(['json'], $definitions['catalog/category']['download_formats']);
    self::assertSame(CategoryAdmin::class, $definitions['catalog/category']['admin'], 'The values not given in YAML stay.');
    self::assertArrayNotHasKey('tags', $definitions);
  }

  public function testTheParentOfAnAttributeMustBeAModule(): void
  {
    $container = self::container([]);
    $container->register(CategoryAdmin::class, CategoryAdmin::class)->addTag(AustralAdminExtension::TAG_ADMIN);

    $this->expectException(InvalidArgumentException::class);
    $this->expectExceptionMessage('The parent "catalog" of the module "catalog/category"');
    self::definitions($container);
  }

  public function testAModuleIsDeclaredByOneAttribute(): void
  {
    $container = self::container(['catalog' => []]);
    $container->register(CategoryAdmin::class, CategoryAdmin::class)->addTag(AustralAdminExtension::TAG_ADMIN);
    $container->register(OtherTagsAdmin::class, OtherTagsAdmin::class)->addTag(AustralAdminExtension::TAG_ADMIN);

    $this->expectException(InvalidArgumentException::class);
    $this->expectExceptionMessage('Two attributes AsAdminModule declare the module "tags"');
    self::definitions($container);
  }

  public function testTheFactoryReceivesItsLocators(): void
  {
    $container = self::container(['pages' => ['class' => PageAdmin::class, 'entity_manager' => 'app.entity_manager.page']]);
    self::definitions($container);
    $factory = $container->getDefinition(ModuleFactory::class);

    foreach (['$admins', '$entityManagers', '$variantProviders'] as $argument)
    {
      self::assertNotNull($factory->getArgument($argument));
    }
    self::assertInstanceOf(Definition::class, $container->getDefinition(PageAdmin::class));
  }

  /**
   * testTheOptionsOfTheExtraActions
   *
   * @return void
   */
  public function testTheOptionsOfTheExtraActions(): void
  {
    $definitions = self::definitions(self::container(['pages' => ['class' => PageAdmin::class, 'entity_manager' => 'app.entity_manager.page', 'extendActions' => [
      'publish' => 'publish',
      'preview' => ['method' => 'publish', 'picto' => 'austral-picto/eye', 'target' => '_blank'],
      'website' => ['method' => 'publish', 'is_internal' => false],
      'forced' => ['method' => 'publish', 'target' => '_blank', 'is_internal' => true],
      'Named' => ['method' => 'publish', 'target' => '_top'],
      'resend' => ['method' => 'publish', 'post' => true, 'confirm' => 'confirm.resend'],
      'touch' => ['method' => 'publish', 'post' => true],
    ]]]));

    self::assertSame(['publish' => 'publish', 'preview' => 'publish', 'website' => 'publish', 'forced' => 'publish', 'named' => 'publish', 'resend' => 'publish', 'touch' => 'publish'], $definitions['pages']['extend_actions'], 'Name => method, unchanged by the long form.');
    self::assertSame([
      'publish' => ['picto' => null, 'target' => null, 'is_internal' => true, 'post' => false, 'confirm' => null],
      'preview' => ['picto' => 'austral-picto/eye', 'target' => '_blank', 'is_internal' => false, 'post' => false, 'confirm' => null],
      'website' => ['picto' => null, 'target' => null, 'is_internal' => false, 'post' => false, 'confirm' => null],
      'forced' => ['picto' => null, 'target' => '_blank', 'is_internal' => false, 'post' => false, 'confirm' => null],
      'named' => ['picto' => null, 'target' => '_top', 'is_internal' => true, 'post' => false, 'confirm' => null],
      'resend' => ['picto' => null, 'target' => null, 'is_internal' => true, 'post' => true, 'confirm' => 'confirm.resend'],
      'touch' => ['picto' => null, 'target' => null, 'is_internal' => true, 'post' => true, 'confirm' => null],
    ], $definitions['pages']['extend_action_options'], 'Target _blank: never internal.');
  }

  /**
   * testAnUnknownTargetFailsAtTheCompilation
   *
   * @return void
   */
  public function testAnUnknownTargetFailsAtTheCompilation(): void
  {
    $this->expectException(InvalidConfigurationException::class);
    $this->expectExceptionMessage('Permissible values');
    self::definitions(self::container(['pages' => ['class' => PageAdmin::class, 'entity_manager' => 'app.entity_manager.page', 'extendActions' => ['preview' => ['method' => 'publish', 'target' => 'austral']]]]));
  }

  /**
   * testAnActionOfAPageModuleIsAMethodName
   * The Configuration refuses the long form for the actions of a page module; the pass refuses it too (a definition
   * that did not go through the Configuration).
   *
   * @return void
   */
  public function testAnActionOfAPageModuleIsAMethodName(): void
  {
    $actions = new \ReflectionMethod(ModuleRegistryPass::class, 'actions');
    self::assertSame(['publish' => 'publish', 'preview' => 'preview'], $actions->invoke(new ModuleRegistryPass(), ['publish' => 'publish', 'preview' => ['method' => 'preview']], 'pages', false), 'An extra action: the long form gives its method.');

    $this->expectException(InvalidArgumentException::class);
    $this->expectExceptionMessage('The action "index" of the admin module "tools" needs a method name.');
    $actions->invoke(new ModuleRegistryPass(), ['index' => ['method' => 'index', 'picto' => 'austral-picto/eye']], 'tools', true);
  }

  /**
   * testTheLongFormOfAnAttributeIsCheckedByTheConfiguration
   *
   * @return void
   */
  public function testTheLongFormOfAnAttributeIsCheckedByTheConfiguration(): void
  {
    $container = self::container([]);
    $container->register(UnknownOptionAdmin::class, UnknownOptionAdmin::class)->addTag(AustralAdminExtension::TAG_ADMIN);

    $this->expectException(InvalidConfigurationException::class);
    $this->expectExceptionMessage('Unrecognized option "color"');
    self::definitions($container);
  }

  /**
   * testAPageModuleHasNoExtraAction
   *
   * @return void
   */
  public function testAPageModuleHasNoExtraAction(): void
  {
    $definitions = self::definitions(self::container(['tools' => ['class' => ToolAdmin::class, 'actions' => ['index' => 'index'], 'extendActions' => ['preview' => ['method' => 'index', 'target' => '_blank']]]]));

    self::assertSame([], $definitions['tools']['extend_actions']);
    self::assertSame([], $definitions['tools']['extend_action_options']);
  }

  /**
   * testTheLongFormNeedsAMethod
   *
   * @return void
   */
  public function testTheLongFormNeedsAMethod(): void
  {
    $this->expectException(InvalidArgumentException::class);
    $this->expectExceptionMessage('needs a method name');
    self::definitions(self::container(['pages' => ['class' => PageAdmin::class, 'entity_manager' => 'app.entity_manager.page', 'extendActions' => ['preview' => ['picto' => 'austral-picto/eye']]]]));
  }

  /**
   * testTheExtraActionsOfAnAttribute
   *
   * @return void
   */
  public function testTheExtraActionsOfAnAttribute(): void
  {
    $container = self::container([]);
    $container->register(PreviewAdmin::class, PreviewAdmin::class)->addTag(AustralAdminExtension::TAG_ADMIN);
    $definitions = self::definitions($container);

    self::assertSame(['publish' => 'publish', 'preview' => 'preview', 'resend' => 'publish'], $definitions['previews']['extend_actions']);
    self::assertSame([
      'publish' => ['picto' => null, 'target' => null, 'is_internal' => true, 'post' => false, 'confirm' => null],
      'preview' => ['picto' => 'austral-picto/eye', 'target' => '_blank', 'is_internal' => false, 'post' => false, 'confirm' => null],
      'resend' => ['picto' => 'austral-picto/send', 'target' => null, 'is_internal' => true, 'post' => true, 'confirm' => 'confirm.resend'],
    ], $definitions['previews']['extend_action_options']);
  }

  /**
   * @return iterable<string, array{bool, list<string>}>
   */
  public static function defaultsOfTheObjects(): iterable
  {
    yield 'disabled' => [false, ['with-options', 'enabled']];
    yield 'enabled' => [true, ['with-options', 'by-default', 'enabled', 'inherited']];
  }

  /**
   * testTheBatchActionsAndTheRightsByObject
   * The option of the module (YAML or attribute), else the default value of austral_admin; the entity modules only.
   *
   * @param bool         $default
   * @param list<string> $expected The modules with the options
   *
   * @return void
   */
  #[DataProvider('defaultsOfTheObjects')]
  public function testTheBatchActionsAndTheRightsByObject(bool $default, array $expected): void
  {
    $entity = ['class' => PageAdmin::class, 'entity_manager' => 'app.entity_manager.page'];
    $options = static fn (?bool $value): array => ['batchActions' => $value, 'objectRights' => $value];
    $container = self::container([
      'enabled' => $entity + $options(true),
      'disabled' => $entity + $options(false),
      'inherited' => $entity + $options(null),
      'container' => $options(true),
      'tools' => ['class' => ToolAdmin::class, 'actions' => ['index' => 'index']] + $options(true),
    ]);
    $container->register(OptionsAdmin::class, OptionsAdmin::class)->addTag(AustralAdminExtension::TAG_ADMIN);
    $container->register(PageObjectRight::class, PageObjectRight::class)->addTag(AustralAdminExtension::TAG_OBJECT_RIGHT);
    $container->setParameter(ModuleRegistryPass::PARAMETER_BATCH_ACTIONS, $default);
    $container->setParameter(ModuleRegistryPass::PARAMETER_OBJECT_RIGHTS, $default);
    $definitions = self::definitions($container);

    self::assertSame($expected, array_keys(array_filter($definitions, static fn (array $definition): bool => $definition['batch_actions'])));
    self::assertSame($expected, array_keys(array_filter($definitions, static fn (array $definition): bool => $definition['object_rights'])));
  }

  /**
   * testTheConfirmationsOfTheBatchActions
   *
   * @return void
   */
  public function testTheConfirmationsOfTheBatchActions(): void
  {
    $definitions = self::definitions(self::container([
      'pages' => ['class' => PageAdmin::class, 'entity_manager' => 'app.entity_manager.page', 'batchConfirm' => ['change.enabled' => [false], 'change.level' => [2, 'high'], 'send' => true]],
      'container' => ['batchConfirm' => ['send' => true]],
    ]));

    self::assertSame(['change.enabled' => ['0'], 'change.level' => ['2', 'high'], 'send' => true], $definitions['pages']['batch_confirm']);
    self::assertSame([], $definitions['container']['batch_confirm'], 'The entity modules only.');
  }

  /**
   * testMyAccountDoesNotTakeTheDefaultRightsByObject
   *
   * @return void
   */
  public function testMyAccountDoesNotTakeTheDefaultRightsByObject(): void
  {
    $entity = ['class' => PageAdmin::class, 'entity_manager' => 'app.entity_manager.page'];
    foreach ([[$entity, false], [$entity + ['objectRights' => true], true]] as [$module, $enabled])
    {
      $container = self::container(['account' => $module]);
      $container->register(PageObjectRight::class, PageObjectRight::class)->addTag(AustralAdminExtension::TAG_OBJECT_RIGHT);
      $container->setParameter(ModuleRegistryPass::PARAMETER_OBJECT_RIGHTS, true);
      self::assertSame($enabled, self::definitions($container)['account']['object_rights']);
    }
  }
}
