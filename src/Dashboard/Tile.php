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

namespace Austral\AdminBundle\Dashboard;

/**
 * Austral Dashboard Tile.
 *
 * A value of the dashboard (DashboardEvent::addTile()), a tile of the block "tiles" (Austral:Tiles of design-bundle):
 * its value big above its title, a link to the module when the user can open it, a tile of information otherwise.
 *
 *   $event->addTile(new Tile('urls-published', 'dashboard.tiles.urls.published.entitled', $count, $url, 'link', 4, ['count' => $count]));
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class Tile
{
  /**
   * Tile constructor
   *
   * @param string                $keyname    Its key (class tile--<keyname>), unique in the dashboard
   * @param string                $entitled   Translation key (domain austral)
   * @param int|string|null       $value      Shown big above the title
   * @param string|null           $url        The link, null for a tile of information
   * @param string|null           $picto      Picto of the tile (an illustration such as "link", or a picto of the design system)
   * @param int|null              $color      Color 1 to 6, its position by default
   * @param array<string, scalar> $parameters Parameters of the translation (e.g. count)
   * @param int                   $position   The smallest first
   */
  public function __construct(
    private string $keyname,
    private string $entitled,
    private int|string|null $value = null,
    private ?string $url = null,
    private ?string $picto = null,
    private ?int $color = null,
    private array $parameters = [],
    private int $position = 100,
  ) {
  }

  /**
   * getKeyname
   *
   * @return string
   */
  public function getKeyname(): string
  {
    return $this->keyname;
  }

  /**
   * getEntitled
   *
   * @return string
   */
  public function getEntitled(): string
  {
    return $this->entitled;
  }

  /**
   * getValue
   *
   * @return int|string|null
   */
  public function getValue(): int|string|null
  {
    return $this->value;
  }

  /**
   * getUrl
   *
   * @return string|null
   */
  public function getUrl(): ?string
  {
    return $this->url;
  }

  /**
   * getPicto
   *
   * @return string|null
   */
  public function getPicto(): ?string
  {
    return $this->picto;
  }

  /**
   * getColor
   *
   * @return int|null
   */
  public function getColor(): ?int
  {
    return $this->color;
  }

  /**
   * getParameters
   *
   * @return array<string, scalar>
   */
  public function getParameters(): array
  {
    return $this->parameters;
  }

  /**
   * getPosition
   *
   * @return int
   */
  public function getPosition(): int
  {
    return $this->position;
  }
}
