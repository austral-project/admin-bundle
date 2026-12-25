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
use Austral\AdminBundle\Event\FilterAdminEvent;
use Austral\AdminBundle\Event\ListAdminEvent;
use Austral\AdminBundle\Module\Module;
use Austral\AdminBundle\Module\ModuleAction;
use Austral\AdminBundle\Routing\AdminUrlGenerator;
use Austral\Contracts\Action\Action;
use Austral\FilterBundle\Mapper\FilterMapper;
use Austral\FilterBundle\Mapper\FilterMapperFactory;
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
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class ListConfigurator
{
  public const string TRANSLATION_DOMAIN = 'austral';
  public const string SORT_COLUMN = 'sort';
  public const string SORT_FORM_ID = 'austral-admin-sort';

  /**
   * Query parameter of the filters of the list, read again by the export.
   */
  public const string FILTER_PARAMETER = 'filters';

  /**
   * @param ListMapperFactory    $listMapperFactory
   * @param FilterMapperFactory  $filterMapperFactory
   * @param AdminEventDispatcher $dispatcher
   * @param AdminUrlGenerator    $urls
   * @param int                  $perPage
   */
  public function __construct(
    private readonly ListMapperFactory $listMapperFactory,
    private readonly FilterMapperFactory $filterMapperFactory,
    private readonly AdminEventDispatcher $dispatcher,
    private readonly AdminUrlGenerator $urls,
    private readonly int $perPage = 30,
  ) {
  }

  /**
   * @param Module  $module
   * @param Request $request
   * @param bool    $sortable The page of the list: the handles of a sortable module (not for the export nor the toggle)
   *
   * @return ListAdminEvent The event holds the mapper, the sections and the number by page
   */
  public function configureList(Module $module, Request $request, bool $sortable = false): ListAdminEvent
  {
    $event = null;
    $this->listMapperFactory->create($this->name('list', $module), ['translation_domain' => self::TRANSLATION_DOMAIN], function (ListMapper $mapper) use ($module, $request, $sortable, &$event): void {
      $this->addDefaultActions($mapper, $module, $request);
      $event = $this->dispatcher->dispatch(new ListAdminEvent($module, $request, $mapper, $this->urls, $this->perPage), AdminEvents::LIST_CONFIGURE);
      if (!$mapper->getColumns())
      {
        $mapper->add(new ValueColumn('name', ['getter' => static fn (object $item): string => self::label($item)]));
      }
      if ($sortable)
      {
        $this->addSort($mapper, $module);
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
      $columns = $mapper->getColumns();
      foreach (array_keys($columns) as $name)
      {
        $mapper->remove($name);
      }
      $mapper->add(new TemplateColumn(self::SORT_COLUMN, [
        'label' => 'list.sort.entitled',
        'property_path' => $identifier,
        'template' => '@AustralAdmin/list/sort-handle.html.twig',
        'class' => 'austral-list-sort',
        'header_class' => 'austral-list-sort',
      ]));
      foreach ($columns as $column)
      {
        $mapper->add($column);
      }
    }
    $bodyAttr = $mapper->getOption('body_attr');
    $mapper->setOptions(['body_attr' => (\is_array($bodyAttr) ? $bodyAttr : []) + [
      'data-sortable' => '',
      'data-sortable-handle' => '.austral-list-sort-handle',
      'data-sortable-form' => '#'.self::SORT_FORM_ID,
    ]]);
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
   * @param ListMapper $mapper
   * @param Module     $module
   * @param Request    $request
   *
   * @return void
   */
  private function addDefaultActions(ListMapper $mapper, Module $module, Request $request): void
  {
    $urls = $this->urls;
    // A POST confirmed in the modal; $color: the color of its confirm button (tertiary: the danger color), $text: the
    // translation key of the text after the question (translated by the list theme, as the question)
    $post = static fn (string $confirm, ?string $color = null, ?string $text = null): array => ['data-method' => 'post', 'data-confirm' => $confirm]
      + (null !== $color ? ['data-confirm-color' => $color] : [])
      + (null !== $text ? ['data-confirm-text' => $text] : []);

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
        'attr' => $post('confirm.truncate', 'tertiary', 'confirm.truncate_text'),
        'color' => 'tertiary',
      ]));
    }

    if ($module->isGranted(ModuleAction::EDIT))
    {
      $mapper->setRowUrl(static fn (object $item): string => $urls->object($module, ModuleAction::EDIT, $item));
      $mapper->addRowAction(new Action(ModuleAction::EDIT, [
        'url' => static fn (object $item): string => $urls->object($module, ModuleAction::EDIT, $item),
        'picto' => 'austral-picto/edit',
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
        ] + ($options['post'] ? ['attr' => null !== $options['confirm'] ? $post($options['confirm']) : ['data-method' => 'post']] : [])));
      }
    }
    if ($module->isGranted(ModuleAction::DUPLICATE))
    {
      $mapper->addRowAction(new Action(ModuleAction::DUPLICATE, [
        'url' => static fn (object $item): string => $urls->object($module, ModuleAction::DUPLICATE, $item),
        'picto' => 'austral-picto/copy',
        'attr' => $post('confirm.duplicate', null, 'confirm.duplicate_text'),
      ]));
    }
    if ($module->isGranted(ModuleAction::DELETE))
    {
      $mapper->addRowAction(new Action(ModuleAction::DELETE, [
        'url' => static fn (object $item): string => $urls->object($module, ModuleAction::DELETE, $item),
        'picto' => 'austral-picto/trash',
        'attr' => $post('confirm.delete', 'tertiary', 'confirm.delete_text'),
        'color' => 'tertiary',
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
