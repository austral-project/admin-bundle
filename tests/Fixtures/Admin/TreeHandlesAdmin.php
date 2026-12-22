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

namespace Austral\AdminBundle\Tests\Fixtures\Admin;

use Austral\AdminBundle\Event\ListAdminEvent;
use Austral\AdminBundle\Page\ListConfigurator;
use Austral\ListBundle\Column\TemplateColumn;

/**
 * Admin of the sortable module "branches" (ListTreeTest): the tree of TreeAdmin with its own column of the handles
 * (ListConfigurator::SORT_COLUMN, last) and its own attributes of the sortable lists (body_attr).
 */
final class TreeHandlesAdmin extends TreeAdmin
{
  public const string GROUP = 'branches';
  public const string HANDLE = '.tree-handle';
  public const string FORM_VALUES = '{"parent":""}';

  /**
   * {@inheritDoc}
   */
  public function configureListMapper(ListAdminEvent $event): void
  {
    parent::configureListMapper($event);
    $event->getMapper()
      ->add(new TemplateColumn(ListConfigurator::SORT_COLUMN, [
        'label' => false,
        'property_path' => 'id',
        'template' => '@AustralAdmin/list/sort-handle.html.twig',
        'class' => 'tree-handle',
      ]))
      ->setOptions(['body_attr' => [
        'data-sortable-group' => self::GROUP,
        'data-sortable-handle' => self::HANDLE,
        'data-sortable-form-values' => self::FORM_VALUES,
      ]]);
  }
}
