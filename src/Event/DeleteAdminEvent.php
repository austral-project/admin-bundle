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

use Austral\AdminBundle\Module\Module;
use Symfony\Component\HttpFoundation\Request;

/**
 * Austral Delete Admin Event.
 *
 * The deletion of an entity of a module (actions delete, truncate and batch), before it is done. A listener can:
 *  - refuse() it: nothing is deleted, the message is shown to the user;
 *  - replace() it: the listener did it its own way (e.g. moved the entity to a trash) and saved its changes, the entity
 *    is not removed.
 * Otherwise the entity is removed. Both stop the propagation: a listener that refuses has a higher priority than the one
 * that replaces the deletion.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class DeleteAdminEvent extends AdminEvent
{
  /**
   * @var string|null
   */
  private ?string $status = null;

  /**
   * @var string|null
   */
  private ?string $message = null;

  /**
   * @var array<string, mixed>
   */
  private array $parameters = [];

  /**
   * __construct
   *
   * @param Module  $module
   * @param Request $request
   * @param object  $object
   */
  public function __construct(Module $module, Request $request, private readonly object $object)
  {
    parent::__construct($module, $request);
  }

  /**
   * getObject
   *
   * @return object
   */
  public function getObject(): object
  {
    return $this->object;
  }

  /**
   * replace
   * The deletion is done by the listener: the entity is not removed.
   *
   * @param string $status What was done, e.g. "trashed" (ObjectAdminEvent::getDeletion() of AdminEvents::DELETE_AFTER)
   *
   * @return void
   *
   * @throws \InvalidArgumentException when the status is empty
   */
  public function replace(string $status): void
  {
    if ('' === $status)
    {
      throw new \InvalidArgumentException('The status of a replaced deletion cannot be empty.');
    }
    $this->status = $status;
    $this->stopPropagation();
  }

  /**
   * refuse
   * Nothing is deleted.
   *
   * @param string               $message    Translation key of the reason (domain austral)
   * @param array<string, mixed> $parameters Parameters of the translation
   *
   * @return void
   */
  public function refuse(string $message, array $parameters = []): void
  {
    $this->message = $message;
    $this->parameters = $parameters;
    $this->stopPropagation();
  }

  /**
   * getStatus
   *
   * @return string|null The status given to replace(), null when the entity is to be removed
   */
  public function getStatus(): ?string
  {
    return $this->status;
  }

  /**
   * getMessage
   *
   * @return string|null The message given to refuse(), null when the deletion is not refused
   */
  public function getMessage(): ?string
  {
    return $this->message;
  }

  /**
   * getParameters
   *
   * @return array<string, mixed> Parameters of the message
   */
  public function getParameters(): array
  {
    return $this->parameters;
  }
}
