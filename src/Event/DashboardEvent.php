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

namespace Austral\AdminBundle\Event;

use Austral\AdminBundle\Dashboard\Action;
use Austral\AdminBundle\Dashboard\Status;
use Austral\AdminBundle\Dashboard\Tile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * Austral Dashboard Event.
 *
 * Content of the dashboard (AdminEvents::DASHBOARD), as in 3.1: the bundles add their values to the three blocks of the
 * admin, the tiles (addTile(): a number, e.g. the URLs, the domains), the statuses (addStatus(): a setting enabled or
 * not, e.g. HTTPS, index) and the actions (addAction(): a shortcut, e.g. "Add a page"), each by its keyname (the same
 * keyname replaces it) and its position. A content that is none of them is a block (addBlock(): a template and its
 * variables, e.g. an alert), shown under them; the admin adds the tiles of the modules ("modules", position 1000).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class DashboardEvent extends Event
{
  /**
   * @var array<string, array{name: string, template: string, vars: array<string, mixed>, position: int}>
   */
  private array $blocks = [];

  /**
   * @var array<string, Tile>
   */
  private array $tiles = [];

  /**
   * @var array<string, Status>
   */
  private array $statuses = [];

  /**
   * @var array<string, Action>
   */
  private array $actions = [];

  /**
   * @param Request $request
   */
  public function __construct(private readonly Request $request)
  {
  }

  /**
   * @return Request
   */
  public function getRequest(): Request
  {
    return $this->request;
  }

  /**
   * addTile
   *
   * @param Tile $tile
   *
   * @return self
   */
  public function addTile(Tile $tile): self
  {
    $this->tiles[$tile->getKeyname()] = $tile;

    return $this;
  }

  /**
   * addStatus
   *
   * @param Status $status
   *
   * @return self
   */
  public function addStatus(Status $status): self
  {
    $this->statuses[$status->getKeyname()] = $status;

    return $this;
  }

  /**
   * addAction
   *
   * @param Action $action
   *
   * @return self
   */
  public function addAction(Action $action): self
  {
    $this->actions[$action->getKeyname()] = $action;

    return $this;
  }

  /**
   * getTiles
   *
   * @return list<Tile> By position, then in the order they were added
   */
  public function getTiles(): array
  {
    return self::sorted($this->tiles);
  }

  /**
   * getStatuses
   *
   * @return list<Status> By position, then in the order they were added
   */
  public function getStatuses(): array
  {
    return self::sorted($this->statuses);
  }

  /**
   * getActions
   *
   * @return list<Action> By position, then in the order they were added
   */
  public function getActions(): array
  {
    return self::sorted($this->actions);
  }

  /**
   * addBlock
   *
   * @param string               $name
   * @param string               $template
   * @param array<string, mixed> $vars
   * @param int                  $position The smallest first
   *
   * @return self
   */
  public function addBlock(string $name, string $template, array $vars = [], int $position = 100): self
  {
    $this->blocks[$name] = ['name' => $name, 'template' => $template, 'vars' => $vars, 'position' => $position];

    return $this;
  }

  /**
   * removeBlock
   *
   * @param string $name
   *
   * @return self
   */
  public function removeBlock(string $name): self
  {
    unset($this->blocks[$name]);

    return $this;
  }

  /**
   * hasBlock
   *
   * @param string $name
   *
   * @return bool
   */
  public function hasBlock(string $name): bool
  {
    return isset($this->blocks[$name]);
  }

  /**
   * getBlocks
   *
   * @return list<array{name: string, template: string, vars: array<string, mixed>, position: int}> By position
   */
  public function getBlocks(): array
  {
    $blocks = array_values($this->blocks);
    $order = array_flip(array_keys($this->blocks));
    usort($blocks, static fn (array $a, array $b): int => [$a['position'], $order[$a['name']]] <=> [$b['position'], $order[$b['name']]]);

    return $blocks;
  }

  /**
   * sorted
   * The values by position, then in the order they were added.
   *
   * @template T of Tile|Status|Action
   *
   * @param array<string, T> $values
   *
   * @return list<T>
   */
  public static function sorted(array $values): array
  {
    $order = array_flip(array_keys($values));
    $sorted = array_values($values);
    usort($sorted, static fn (Tile|Status|Action $a, Tile|Status|Action $b): int => [$a->getPosition(), $order[$a->getKeyname()]] <=> [$b->getPosition(), $order[$b->getKeyname()]]);

    return $sorted;
  }
}
