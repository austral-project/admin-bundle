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

namespace Austral\AdminBundle\Tests\Unit\Event;

use Austral\AdminBundle\Dashboard\Action;
use Austral\AdminBundle\Dashboard\Status;
use Austral\AdminBundle\Dashboard\Tile;
use Austral\AdminBundle\Event\DashboardEvent;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

/**
 * The values of the dashboard: by position then in the order they were added, the same keyname replaces a value.
 */
#[CoversClass(DashboardEvent::class)]
#[CoversClass(Tile::class)]
#[CoversClass(Status::class)]
#[CoversClass(Action::class)]
final class DashboardEventTest extends TestCase
{
  public function testTheValuesAreSortedByPosition(): void
  {
    $event = new DashboardEvent(new Request());
    $event->addTile(new Tile('b', 'B', position: 20))
      ->addTile(new Tile('c', 'C', position: 10))
      ->addTile(new Tile('a', 'A', position: 20))
      ->addStatus(new Status('index', 'Index', true, position: 2))
      ->addStatus(new Status('https', 'HTTPS', false, position: 1))
      ->addAction(new Action('user', 'Add a user', '/users/create'))
      ->addAction(new Action('page', 'Add a page', '/pages/create', position: 1));

    self::assertSame(['c', 'b', 'a'], array_map(static fn (Tile $tile): string => $tile->getKeyname(), $event->getTiles()), 'The same position: the order they were added.');
    self::assertSame(['https', 'index'], array_map(static fn (Status $status): string => $status->getKeyname(), $event->getStatuses()));
    self::assertSame(['page', 'user'], array_map(static fn (Action $action): string => $action->getKeyname(), $event->getActions()));
  }

  public function testTheSameKeynameReplacesAValue(): void
  {
    $event = new DashboardEvent(new Request());
    $event->addStatus(new Status('https', 'HTTPS', false))
      ->addStatus(new Status('https', 'HTTPS', true, 'dashboard.statuses.https.description'));

    self::assertCount(1, $event->getStatuses());
    self::assertTrue($event->getStatuses()[0]->isEnabled());
    self::assertSame('dashboard.statuses.https.description', $event->getStatuses()[0]->getDescription());
  }

  public function testTheDefaultsOfTheValues(): void
  {
    $tile = new Tile('urls', 'dashboard.tiles.urls');
    self::assertNull($tile->getValue());
    self::assertNull($tile->getUrl(), 'A tile of information by default.');
    self::assertNull($tile->getPicto());
    self::assertNull($tile->getColor(), 'The color of its position.');
    self::assertSame([], $tile->getParameters());
    self::assertSame(100, $tile->getPosition());

    $action = new Action('page', 'Add a page', '/pages/create');
    self::assertNull($action->getPicto());
    self::assertSame([], $action->getParameters());
    self::assertSame(100, $action->getPosition());
  }

  public function testNoValueByDefault(): void
  {
    $event = new DashboardEvent(new Request());

    self::assertSame([], $event->getTiles());
    self::assertSame([], $event->getStatuses());
    self::assertSame([], $event->getActions());
  }
}
