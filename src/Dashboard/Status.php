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
 * Austral Dashboard Status.
 *
 * A setting of the site shown on the dashboard (DashboardEvent::addStatus()), a line of the block "statuses"
 * (Austral:Details of design-bundle): its title, its description and "Yes" or "No", as the values on / off of 3.1.
 *
 *   $event->addStatus(new Status('https', 'dashboard.statuses.https.entitled', $request->isSecure(), 'dashboard.statuses.https.description'));
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class Status
{
  /**
   * Status constructor
   *
   * @param string      $keyname     Its key, unique in the dashboard
   * @param string      $entitled    Translation key (domain austral)
   * @param bool        $enabled     The setting is enabled
   * @param string|null $description Translation key (domain austral)
   * @param int         $position    The smallest first
   */
  public function __construct(
    private string $keyname,
    private string $entitled,
    private bool $enabled,
    private ?string $description = null,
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
   * isEnabled
   *
   * @return bool
   */
  public function isEnabled(): bool
  {
    return $this->enabled;
  }

  /**
   * getDescription
   *
   * @return string|null
   */
  public function getDescription(): ?string
  {
    return $this->description;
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
