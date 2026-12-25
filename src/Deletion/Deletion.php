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

namespace Austral\AdminBundle\Deletion;

/**
 * Austral Deletion.
 *
 * Result of the deletion of an entity by ObjectDeleter: its status (DELETED, or the one given by a listener to
 * DeleteAdminEvent::replace(), e.g. "trashed"), or null when it is refused, with the message of the listener.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class Deletion
{
  /**
   * Status of an entity removed from the database.
   */
  public const string DELETED = 'deleted';

  /**
   * Message of a refusal without its own message (translation key, domain austral).
   */
  public const string MESSAGE_REFUSED = 'flash.delete_refused';

  /**
   * Deletion constructor
   *
   * @param object               $object
   * @param string|null          $status     Null when the deletion is refused
   * @param string               $message    Translation key of the refusal (domain austral)
   * @param array<string, mixed> $parameters Parameters of the translation
   */
  public function __construct(
    public object $object,
    public ?string $status = self::DELETED,
    public string $message = self::MESSAGE_REFUSED,
    public array $parameters = [],
  ) {
  }

  /**
   * isRefused
   *
   * @return bool True when nothing was deleted
   */
  public function isRefused(): bool
  {
    return null === $this->status;
  }

  /**
   * getReason
   *
   * @return string|null The message of a refusal, null when it has only the default one (it explains nothing)
   */
  public function getReason(): ?string
  {
    return $this->isRefused() && self::MESSAGE_REFUSED !== $this->message ? $this->message : null;
  }
}
