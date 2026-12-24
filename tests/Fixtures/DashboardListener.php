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

namespace Austral\AdminBundle\Tests\Fixtures;

use Austral\AdminBundle\Dashboard\Action;
use Austral\AdminBundle\Dashboard\Tile;
use Austral\AdminBundle\Event\DashboardEvent;

/**
 * Values of the dashboard of the test application, as the bundles add theirs: a tile with a link and a tile of
 * information, an action.
 */
final class DashboardListener
{
  /**
   * dashboard
   *
   * @param DashboardEvent $event
   *
   * @return void
   */
  public function dashboard(DashboardEvent $event): void
  {
    $event->addTile(new Tile('books', 'Books <b>', 12, '/austral-admin/library/books', 'book', 4, [], 20))
      ->addTile(new Tile('authors', 'Authors', 0, null, 'user', 5, [], 10))
      ->addAction(new Action('page', 'Add a page', '/austral-admin/pages/create', 'austral-picto/file-text'));
  }
}
