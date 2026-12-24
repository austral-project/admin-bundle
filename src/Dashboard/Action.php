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
 * Austral Dashboard Action.
 *
 * A shortcut of the dashboard (DashboardEvent::addAction()), a button of the block "actions" (Austral:Button of
 * design-bundle), as the actions of 3.1: "Add a page", "Add a user". Add it only when the user is granted the action.
 *
 *   $event->addAction(new Action('page', 'dashboard.actions.page', $url, 'austral-picto/file-text'));
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class Action
{
  /**
   * Action constructor
   *
   * @param string                $keyname    Its key, unique in the dashboard
   * @param string                $entitled   Translation key (domain austral)
   * @param string                $url        The link
   * @param string|null           $picto      Picto of the design system (austral-picto/<name>)
   * @param array<string, scalar> $parameters Parameters of the translation
   * @param int                   $position   The smallest first
   */
  public function __construct(
    private string $keyname,
    private string $entitled,
    private string $url,
    private ?string $picto = null,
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
   * getUrl
   *
   * @return string
   */
  public function getUrl(): string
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
