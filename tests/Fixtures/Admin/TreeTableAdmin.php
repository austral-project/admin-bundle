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
use Austral\ListBundle\Mapper\ListMapper;

/**
 * Admin of the sortable module "treetable" (ListTreeTest): the tree of TreeAdmin in a table, not sortable (a tree is
 * not sorted by the flat list of the ids of a table).
 */
final class TreeTableAdmin extends TreeAdmin
{
  /**
   * {@inheritDoc}
   */
  public function configureListMapper(ListAdminEvent $event): void
  {
    parent::configureListMapper($event);
    $event->getMapper()->setLayout(ListMapper::LAYOUT_TABLE);
  }
}
