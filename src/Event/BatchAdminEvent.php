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
use Austral\AdminBundle\Page\BatchAction;
use Symfony\Component\HttpFoundation\Request;

/**
 * Austral Batch Admin Event.
 *
 * An action on the entities selected in the list of a module. Given to the handler of the action (option "handler" of
 * BatchAction) by chunks of entities, all granted: the handler changes them, the entity manager of the module is
 * flushed after it; refuse() leaves an entity out (counted as skipped in the message, with its reason). Then dispatched once
 * (AdminEvents::BATCH) with all the entities processed, when there is at least one; also when a
 * chunk fails, for the entities of the chunks already saved.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class BatchAdminEvent extends AdminEvent
{
  /**
   * The reasons given to refuse().
   *
   * @var list<array{message: string, parameters: array<string, mixed>}>
   */
  private array $reasons = [];

  /**
   * __construct
   *
   * @param Module       $module
   * @param Request      $request
   * @param BatchAction  $action
   * @param list<object> $objects
   * @param string|null  $value   Key of the choice (option "choices" of the action)
   * @param int          $skipped Entities asked and not processed (AdminEvents::BATCH)
   */
  public function __construct(
    Module $module,
    Request $request,
    private readonly BatchAction $action,
    private array $objects,
    private readonly ?string $value = null,
    private readonly int $skipped = 0,
  ) {
    parent::__construct($module, $request);
  }

  /**
   * getAction
   *
   * @return BatchAction
   */
  public function getAction(): BatchAction
  {
    return $this->action;
  }

  /**
   * getObjects
   *
   * @return list<object> The entities, without the refused ones
   */
  public function getObjects(): array
  {
    return $this->objects;
  }

  /**
   * getValue
   *
   * @return string|null
   */
  public function getValue(): ?string
  {
    return $this->value;
  }

  /**
   * getSkipped
   *
   * @return int Entities asked and not processed (unknown, not granted, refused), known once the action is done
   */
  public function getSkipped(): int
  {
    return $this->skipped;
  }

  /**
   * refuse
   * Called by the handler: the entity is not processed. The first distinct reasons are shown to the user.
   *
   * @param object               $object
   * @param string|null          $message    Translation key of the reason (domain austral)
   * @param array<string, mixed> $parameters Parameters of the translation
   *
   * @return void
   */
  public function refuse(object $object, ?string $message = null, array $parameters = []): void
  {
    if (null !== $message)
    {
      $this->reasons[] = ['message' => $message, 'parameters' => $parameters];
    }
    $this->objects = array_values(array_filter($this->objects, static fn (object $item): bool => $item !== $object));
  }

  /**
   * getReasons
   *
   * @return list<array{message: string, parameters: array<string, mixed>}> The reasons given to refuse()
   */
  public function getReasons(): array
  {
    return $this->reasons;
  }
}
