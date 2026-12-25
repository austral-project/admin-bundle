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

namespace Austral\AdminBundle\Page;

use Austral\AdminBundle\Event\AdminEventDispatcher;
use Austral\AdminBundle\Event\AdminEvents;
use Austral\AdminBundle\Event\DeleteMessagesEvent;
use Austral\AdminBundle\Event\FilterAdminEvent;
use Austral\AdminBundle\Event\ListAdminEvent;
use Austral\AdminBundle\Module\Module;
use Austral\AdminBundle\Module\ModuleAction;
use Austral\AdminBundle\Routing\AdminUrlGenerator;
use Austral\AdminBundle\Security\ModuleAccess;
use Austral\Contracts\Action\Action;
use Austral\FilterBundle\Mapper\FilterMapper;
use Austral\FilterBundle\Mapper\FilterMapperFactory;
use Austral\ListBundle\Column\ChoicesColumn;
use Austral\ListBundle\Column\Column;
use Austral\ListBundle\Column\SwitchColumn;
use Austral\ListBundle\Column\TemplateColumn;
use Austral\ListBundle\Column\ValueColumn;
use Austral\ListBundle\Mapper\ListMapper;
use Austral\ListBundle\Mapper\ListMapperFactory;
use Symfony\Component\HttpFoundation\Request;

/**
 * Austral List Configurator.
 *
 * The list mapper of an entity module, with the default actions, configured by AdminEvents::LIST_CONFIGURE, and
 * its filter mapper, configured by AdminEvents::FILTER_CONFIGURE. Used by the list, the export and the toggle:
 * the toggle action accepts only the columns of this list.
 *
 * An action with the attribute data-method="post" is rendered by the admin list theme as a form with the CSRF
 * token of the admin.
 *
 * A sortable module (option sortable) whose user can sort gets a first column with the handle of each row and a
 * sortable list (body_attr of list-bundle, component sortable of design-bundle): after a move, the new order is sent by
 * the form #austral-admin-sort of the list page (POST + CSRF to the action sort, by the ReloadTrigger module).
 * A list with children is sortable in the layout list only (each <ol> of children is a sortable list of siblings), and
 * an Admin may give its own column "sort" (SORT_COLUMN) with the handles: it is kept as is.
 *
 * With the option "batchActions" of the module and at least one action granted (ListAdminEvent::getBatchActions()), the
 * page of the list gets a first column with a checkbox by row (BATCH_COLUMN), and one for all of them in its header.
 *
 * With the option "objectRights" (rights by object), the actions and the link of a row, and the children of an entity, are
 * those granted for the entity (Module::isGranted() with the entity).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class ListConfigurator
{
  public const string TRANSLATION_DOMAIN = 'austral';
  public const string SORT_COLUMN = 'sort';
  public const string SORT_FORM_ID = 'austral-admin-sort';
  public const string BATCH_COLUMN = 'austral_batch';
  public const string BATCH_FORM_ID = 'austral-admin-batch';

  /**
   * Query parameter of the filters of the list, read again by the export.
   */
  public const string FILTER_PARAMETER = 'filters';

  /**
   * @param ListMapperFactory    $listMapperFactory
   * @param FilterMapperFactory  $filterMapperFactory
   * @param AdminEventDispatcher $dispatcher
   * @param AdminUrlGenerator    $urls
   * @param BatchActionFactory   $batchActions
   * @param int                  $perPage
   */
  public function __construct(
    private readonly ListMapperFactory $listMapperFactory,
    private readonly FilterMapperFactory $filterMapperFactory,
    private readonly AdminEventDispatcher $dispatcher,
    private readonly AdminUrlGenerator $urls,
    private readonly BatchActionFactory $batchActions,
    private readonly int $perPage = 30,
  ) {
  }

  /**
   * @param Module  $module
   * @param Request $request
   * @param bool    $page    The page of the list: the handles of a sortable module, the checkboxes of the batch actions (not
   *                         for the export nor the toggle)
   *
   * @return ListAdminEvent The event holds the mapper, the sections and the number by page
   */
  public function configureList(Module $module, Request $request, bool $page = false): ListAdminEvent
  {
    $event = null;
    $this->listMapperFactory->create($this->name('list', $module), ['translation_domain' => self::TRANSLATION_DOMAIN], function (ListMapper $mapper) use ($module, $request, $page, &$event): void {
      $messages = $this->dispatcher->dispatch(new DeleteMessagesEvent($module, $request), AdminEvents::DELETE_MESSAGES);
      $this->addDefaultActions($mapper, $module, $request, $messages);
      $event = new ListAdminEvent($module, $request, $mapper, $this->urls, $this->perPage);
      $batch = $module->isGranted(ModuleAction::BATCH);
      if ($batch && ModuleAccess::isAvailable($module->getDefinition(), ModuleAction::DELETE))
      {
        $event->addBatchAction($this->batchActions->delete($module, $messages));
      }
      $this->dispatcher->dispatch($event, AdminEvents::LIST_CONFIGURE);
      if (!$mapper->getColumns())
      {
        $mapper->add(new ValueColumn('name', ['getter' => static fn (object $item): string => self::label($item)]));
      }
      if ($batch)
      {
        $this->addBatchChanges($event, $module);
        $this->confirmBatchActions($event, $module);
      }
      $this->restrictChildren($mapper, $module);
      if ($page)
      {
        $this->addSort($mapper, $module);
        $this->addBatch($event);
      }
    });

    /* @var ListAdminEvent $event */
    return $event;
  }

  /**
   * @param Module            $module
   * @param Request           $request
   * @param list<ListSection> $sections
   *
   * @return FilterMapper
   */
  public function configureFilters(Module $module, Request $request, array $sections): FilterMapper
  {
    return $this->filterMapperFactory->create($this->name('filter', $module), [
      'translation_domain' => self::TRANSLATION_DOMAIN,
      'parameter' => self::FILTER_PARAMETER,
      'reset_parameters' => array_map(static fn (ListSection $section): string => $section->getPageParameter(), $sections),
    ], function (FilterMapper $mapper) use ($module, $request): void {
      $this->dispatcher->dispatch(new FilterAdminEvent($module, $request, $mapper), AdminEvents::FILTER_CONFIGURE);
    });
  }

  /**
   * @param object $item
   *
   * @return string
   */
  public static function label(object $item): string
  {
    return $item instanceof \Stringable ? (string) $item : $item::class;
  }

  /**
   * The column of the handles, first, and the sortable rows, when the module is sortable and the user can sort.
   *
   * A list with children: in the layout list only, whose rows are sorted level by level (the ids of the siblings, by
   * the action sort); never for a table (a tree is not sorted by a flat list of ids). A column SORT_COLUMN already
   * given by the Admin (its own handles) is kept as is. The attributes of body_attr given by the Admin are kept (e.g.
   * data-sortable-group, data-sortable-form-values, data-sortable-confirm), the ones of the admin are added when missing.
   *
   * @param ListMapper $mapper
   * @param Module     $module
   *
   * @return void
   */
  private function addSort(ListMapper $mapper, Module $module): void
  {
    if (null === $module->getDefinition()->getSortableField() || !$module->isGranted(ModuleAction::SORT))
    {
      return;
    }
    if (null !== $mapper->getOption('children') && ListMapper::LAYOUT_LIST !== $mapper->getLayout())
    {
      return;
    }
    if (!$mapper->has(self::SORT_COLUMN))
    {
      $identifier = $module->getEntityManager()->getClassMetadata()?->getSingleIdentifierFieldName() ?? 'id';
      $this->prepend($mapper, new TemplateColumn(self::SORT_COLUMN, [
        'label' => 'list.sort.entitled',
        'property_path' => $identifier,
        'template' => '@AustralAdmin/list/sort-handle.html.twig',
        'class' => 'austral-list-sort',
        'header_class' => 'austral-list-sort',
      ]));
    }
    $bodyAttr = $mapper->getOption('body_attr');
    $mapper->setOptions(['body_attr' => (\is_array($bodyAttr) ? $bodyAttr : []) + [
      'data-sortable' => '',
      'data-sortable-handle' => '.austral-list-sort-handle',
      'data-sortable-form' => '#'.self::SORT_FORM_ID,
    ]]);
  }

  /**
   * addBatchChanges
   * The batch action that changes the value of each column changed by the action toggle of the module
   * (ListAdminEvent::toggle()), unless the Admin or a listener removed it or gave its own.
   *
   * @param ListAdminEvent $event
   * @param Module         $module
   *
   * @return void
   */
  private function addBatchChanges(ListAdminEvent $event, Module $module): void
  {
    foreach ($event->getMapper()->getVisibleColumns() as $column)
    {
      if ((!$column instanceof SwitchColumn && !$column instanceof ChoicesColumn) || !$event->isToggle($column))
      {
        continue;
      }
      $name = BatchActionFactory::CHANGE_PREFIX.$column->getName();
      if (!isset($event->getBatchActions()[$name]) && !$event->isBatchActionRemoved($name))
      {
        $event->addBatchAction($this->batchActions->change($module, $column));
      }
    }
  }

  /**
   * confirmBatchActions
   * The confirmations given by the option "batchConfirm" of the module, for the actions of the admin and those added. The order
   * of the actions does not change.
   *
   * @param ListAdminEvent $event
   * @param Module         $module
   *
   * @return void
   */
  private function confirmBatchActions(ListAdminEvent $event, Module $module): void
  {
    $confirm = $module->getDefinition()->getBatchConfirm();
    if (!$confirm)
    {
      return;
    }
    foreach ($event->getBatchActions() as $name => $action)
    {
      $event->addBatchAction(isset($confirm[$name]) ? $action->withConfirm($confirm[$name]) : $action);
    }
  }

  /**
   * addBatch
   * The column of the checkboxes, first (before the handles), when an action of the selection is granted. A click on its
   * cell does not open the row (data-reload-trigger-ignore).
   *
   * @param ListAdminEvent $event
   *
   * @return void
   */
  private function addBatch(ListAdminEvent $event): void
  {
    if (!$event->getModule()->isGranted(ModuleAction::BATCH) || !array_filter($event->getBatchActions(), static fn (BatchAction $action): bool => $action->isGranted()))
    {
      return;
    }
    $this->prepend($event->getMapper(), new TemplateColumn(self::BATCH_COLUMN, [
      'label' => 'list.batch.select_all',
      'getter' => static fn (object $item): array => ['id' => AdminUrlGenerator::id($item), 'label' => self::label($item)],
      'template' => '@AustralAdmin/list/batch-checkbox.html.twig',
      'class' => 'austral-list-batch',
      'header_class' => 'austral-list-batch',
      'attr' => ['data-reload-trigger-ignore' => ''],
    ]));
  }

  /**
   * restrictChildren
   * The children of an entity (a tree) are not read by the query of the module: with rights by object, those that the user
   * does not see are left out.
   *
   * @param ListMapper $mapper
   * @param Module     $module
   *
   * @return void
   */
  private function restrictChildren(ListMapper $mapper, Module $module): void
  {
    $children = $mapper->getOption('children');
    if (!\is_callable($children) || !$module->getDefinition()->isObjectRightsEnabled())
    {
      return;
    }
    $mapper->setOptions(['children' => static function (mixed $item) use ($children, $module): iterable {
      foreach ($children($item) ?? [] as $child)
      {
        if (!\is_object($child) || $module->isGranted(ModuleAction::LIST, $child))
        {
          yield $child;
        }
      }
    }]);
  }

  /**
   * prepend
   * Adds a column before the others.
   *
   * @param ListMapper $mapper
   * @param Column     $column
   *
   * @return void
   */
  private function prepend(ListMapper $mapper, Column $column): void
  {
    $columns = $mapper->getColumns();
    foreach (array_keys($columns) as $name)
    {
      $mapper->remove($name);
    }
    foreach ([$column, ...array_values($columns)] as $added)
    {
      $mapper->add($added);
    }
  }

  /**
   * @param string $type
   * @param Module $module
   *
   * @return string Name of a mapper: a DOM id prefix
   */
  private function name(string $type, Module $module): string
  {
    return $type.'-'.str_replace('/', '-', $module->getPath());
  }

  /**
   * granted
   * The option "granted" of an action of the rows, already granted for the module: true, or with rights by object the
   * answer for the entity.
   *
   * @param Module $module
   * @param string $action
   *
   * @return \Closure(object|array<array-key, mixed>|null): bool
   */
  private function granted(Module $module, string $action): \Closure
  {
    $byObject = $module->getDefinition()->isObjectRightsEnabled();

    return static fn (object|array|null $item = null): bool => !$byObject || $module->isGranted($action, \is_object($item) ? $item : null);
  }

  /**
   * @param ListMapper          $mapper
   * @param Module              $module
   * @param Request             $request
   * @param DeleteMessagesEvent $messages Texts of the confirmations of the deletions
   *
   * @return void
   */
  private function addDefaultActions(ListMapper $mapper, Module $module, Request $request, DeleteMessagesEvent $messages): void
  {
    $urls = $this->urls;
    // A POST confirmed in the modal; $color: the color of its confirm button (tertiary: the danger color), $text: the
    // translation key of the text after the question (translated by the list theme, as the question, with $parameters)
    $post = static fn (string $confirm, ?string $color = null, ?string $text = null, array $parameters = []): array => ['data-method' => 'post', 'data-confirm' => $confirm]
      + (null !== $color ? ['data-confirm-color' => $color] : [])
      + (null !== $text ? ['data-confirm-text' => $text] : [])
      + ($parameters ? ['data-confirm-parameters' => $parameters] : []);

    if ($module->isGranted(ModuleAction::CREATE))
    {
      $mapper->addAction(new Action(ModuleAction::CREATE, ['url' => $urls->module($module, ModuleAction::CREATE), 'picto' => 'austral-picto/plus']));
    }
    foreach ($module->getDefinition()->getDownloadFormats() as $format)
    {
      if ($module->isGranted(ModuleAction::EXPORT))
      {
        $mapper->addAction(new Action("export_{$format}", [
          'label' => 'actions.export',
          'label_parameters' => ['%format%' => strtoupper($format)],
          'url' => $urls->module($module, ModuleAction::EXPORT, ['format' => $format] + $this->exportFilters($request)),
          'picto' => 'austral-picto/download',
          'is_internal' => false,
          'target' => '_blank',
        ]));
      }
    }
    if ($module->isGranted(ModuleAction::TRUNCATE))
    {
      $mapper->addAction(new Action(ModuleAction::TRUNCATE, [
        'url' => $urls->module($module, ModuleAction::TRUNCATE),
        'picto' => 'austral-picto/trash',
        'attr' => $post($messages->getTruncateQuestion(), 'tertiary', $messages->getTruncateText(), $messages->getParameters()),
        'color' => 'tertiary',
      ]));
    }

    if ($module->isGranted(ModuleAction::EDIT))
    {
      $granted = $this->granted($module, ModuleAction::EDIT);
      $mapper->setRowUrl(static fn (object $item): ?string => $granted($item) ? $urls->object($module, ModuleAction::EDIT, $item) : null);
      $mapper->addRowAction(new Action(ModuleAction::EDIT, [
        'url' => static fn (object $item): string => $urls->object($module, ModuleAction::EDIT, $item),
        'picto' => 'austral-picto/edit',
        'granted' => $granted,
      ]));
    }
    // The extra actions with the options of their configuration (picto, target, is_internal); post: a form with
    // the CSRF token (data-method="post"), confirm: the question of the confirmation modal, as duplicate and delete
    $extendActionOptions = $module->getDefinition()->getExtendActionOptions();
    foreach (array_keys($module->getDefinition()->getExtendActions()) as $action)
    {
      if ($module->isGranted($action))
      {
        $options = $extendActionOptions[$action] ?? ['picto' => null, 'target' => null, 'is_internal' => true, 'post' => false, 'confirm' => null];
        $mapper->addRowAction(new Action($action, [
          'url' => static fn (object $item): string => $urls->object($module, $action, $item),
          'picto' => $options['picto'],
          'target' => $options['target'],
          'is_internal' => $options['is_internal'],
          'granted' => $this->granted($module, $action),
        ] + ($options['post'] ? ['attr' => null !== $options['confirm'] ? $post($options['confirm']) : ['data-method' => 'post']] : [])));
      }
    }
    if ($module->isGranted(ModuleAction::DUPLICATE))
    {
      $mapper->addRowAction(new Action(ModuleAction::DUPLICATE, [
        'url' => static fn (object $item): string => $urls->object($module, ModuleAction::DUPLICATE, $item),
        'picto' => 'austral-picto/copy',
        'attr' => $post('confirm.duplicate', null, 'confirm.duplicate_text'),
        'granted' => $this->granted($module, ModuleAction::DUPLICATE),
      ]));
    }
    if ($module->isGranted(ModuleAction::DELETE))
    {
      $mapper->addRowAction(new Action(ModuleAction::DELETE, [
        'url' => static fn (object $item): string => $urls->object($module, ModuleAction::DELETE, $item),
        'picto' => 'austral-picto/trash',
        'attr' => $post($messages->getQuestion(), 'tertiary', $messages->getText(), $messages->getParameters()),
        'color' => 'tertiary',
        'granted' => $this->granted($module, ModuleAction::DELETE),
      ]));
    }
  }

  /**
   * The values of the filters of the list for the URL of the export: the group "default", the only one applied by
   * Exporter, which gives the entities of every section together.
   *
   * @param Request $request
   *
   * @return array<string, array<string, mixed>>
   */
  private function exportFilters(Request $request): array
  {
    $filters = $request->query->all()[self::FILTER_PARAMETER] ?? null;
    $values = \is_array($filters) ? ($filters[FilterMapper::DEFAULT_GROUP] ?? null) : null;

    return \is_array($values) && $values ? [self::FILTER_PARAMETER => [FilterMapper::DEFAULT_GROUP => $values]] : [];
  }
}
