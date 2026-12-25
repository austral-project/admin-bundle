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

/**
 * Austral Delete Messages Event.
 *
 * Texts of the deletion of the entities of a module: the questions of the confirmations (row and actions of the list,
 * selection of the list, modal of the form) and the messages once it is done. A bundle that replaces the deletion
 * (DeleteAdminEvent::replace()) gives its own texts here. Every text is a translation key of the domain austral, with the
 * parameters of setParameters().
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class DeleteMessagesEvent extends AdminEvent
{
  /**
   * @var string
   */
  private string $question = 'confirm.delete';

  /**
   * @var string
   */
  private string $text = 'confirm.delete_text';

  /**
   * @var string
   */
  private string $flash = 'flash.deleted';

  /**
   * @var string
   */
  private string $truncateQuestion = 'confirm.truncate';

  /**
   * @var string
   */
  private string $truncateText = 'confirm.truncate_text';

  /**
   * @var string
   */
  private string $truncateFlash = 'flash.truncated';

  /**
   * @var string
   */
  private string $batchQuestion = 'confirm.batch_delete';

  /**
   * @var string
   */
  private string $batchText = 'confirm.batch_delete_text';

  /**
   * @var string
   */
  private string $batchFlash = 'flash.batch_deleted';

  /**
   * @var array<string, mixed>
   */
  private array $parameters = [];

  /**
   * getQuestion
   *
   * @return string Question of the confirmation of the deletion of an entity
   */
  public function getQuestion(): string
  {
    return $this->question;
  }

  /**
   * setQuestion
   *
   * @param string $question
   *
   * @return self
   */
  public function setQuestion(string $question): self
  {
    $this->question = $question;

    return $this;
  }

  /**
   * getText
   *
   * @return string Text after this question
   */
  public function getText(): string
  {
    return $this->text;
  }

  /**
   * setText
   *
   * @param string $text
   *
   * @return self
   */
  public function setText(string $text): self
  {
    $this->text = $text;

    return $this;
  }

  /**
   * getFlash
   *
   * @return string Message once the entity is deleted
   */
  public function getFlash(): string
  {
    return $this->flash;
  }

  /**
   * setFlash
   *
   * @param string $flash
   *
   * @return self
   */
  public function setFlash(string $flash): self
  {
    $this->flash = $flash;

    return $this;
  }

  /**
   * getTruncateQuestion
   *
   * @return string Question of the confirmation of the action "delete all"
   */
  public function getTruncateQuestion(): string
  {
    return $this->truncateQuestion;
  }

  /**
   * setTruncateQuestion
   *
   * @param string $truncateQuestion
   *
   * @return self
   */
  public function setTruncateQuestion(string $truncateQuestion): self
  {
    $this->truncateQuestion = $truncateQuestion;

    return $this;
  }

  /**
   * getTruncateText
   *
   * @return string Text after this question
   */
  public function getTruncateText(): string
  {
    return $this->truncateText;
  }

  /**
   * setTruncateText
   *
   * @param string $truncateText
   *
   * @return self
   */
  public function setTruncateText(string $truncateText): self
  {
    $this->truncateText = $truncateText;

    return $this;
  }

  /**
   * getTruncateFlash
   *
   * @return string Message once all the entities are deleted
   */
  public function getTruncateFlash(): string
  {
    return $this->truncateFlash;
  }

  /**
   * setTruncateFlash
   *
   * @param string $truncateFlash
   *
   * @return self
   */
  public function setTruncateFlash(string $truncateFlash): self
  {
    $this->truncateFlash = $truncateFlash;

    return $this;
  }

  /**
   * getBatchQuestion
   *
   * @return string Question of the confirmation of the deletion of the entities selected
   */
  public function getBatchQuestion(): string
  {
    return $this->batchQuestion;
  }

  /**
   * setBatchQuestion
   *
   * @param string $batchQuestion
   *
   * @return self
   */
  public function setBatchQuestion(string $batchQuestion): self
  {
    $this->batchQuestion = $batchQuestion;

    return $this;
  }

  /**
   * getBatchText
   *
   * @return string Text after this question
   */
  public function getBatchText(): string
  {
    return $this->batchText;
  }

  /**
   * setBatchText
   *
   * @param string $batchText
   *
   * @return self
   */
  public function setBatchText(string $batchText): self
  {
    $this->batchText = $batchText;

    return $this;
  }

  /**
   * getBatchFlash
   *
   * @return string Message with the number deleted (parameter %count%): once the entities selected are
   *                deleted, or when "delete all" leaves some of them
   */
  public function getBatchFlash(): string
  {
    return $this->batchFlash;
  }

  /**
   * setBatchFlash
   *
   * @param string $batchFlash
   *
   * @return self
   */
  public function setBatchFlash(string $batchFlash): self
  {
    $this->batchFlash = $batchFlash;

    return $this;
  }

  /**
   * getParameters
   *
   * @return array<string, mixed> Parameters of the translations, the same for every text
   */
  public function getParameters(): array
  {
    return $this->parameters;
  }

  /**
   * setParameters
   *
   * @param array<string, mixed> $parameters e.g. ['%days%' => 30]
   *
   * @return self
   */
  public function setParameters(array $parameters): self
  {
    $this->parameters = $parameters;

    return $this;
  }
}
