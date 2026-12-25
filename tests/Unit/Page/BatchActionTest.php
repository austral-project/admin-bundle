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

namespace Austral\AdminBundle\Tests\Unit\Page;

use Austral\AdminBundle\Page\BatchAction;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\OptionsResolver\Exception\InvalidOptionsException;
use Symfony\Component\OptionsResolver\Exception\MissingOptionsException;

/**
 * An action on the entities selected in a list: an Action of austral/contracts with a handler, choices and a
 * confirmation.
 */
#[CoversClass(BatchAction::class)]
final class BatchActionTest extends TestCase
{
  /**
   * testTheHandlerAndTheRightAreRequired
   * Without the right, the action would be granted to every user who sees the list.
   *
   * @param string $option
   *
   * @return void
   */
  #[TestWith(['handler'])]
  #[TestWith(['granted'])]
  public function testTheHandlerAndTheRightAreRequired(string $option): void
  {
    $this->expectException(MissingOptionsException::class);
    $this->expectExceptionMessage("\"{$option}\"");
    new BatchAction('archive', array_diff_key(['granted' => true, 'handler' => $this->handler()], [$option => true]));
  }

  /**
   * testAnActionWithoutChoices
   *
   * @return void
   */
  public function testAnActionWithoutChoices(): void
  {
    $action = new BatchAction('archive', ['granted' => true, 'handler' => $this->handler(), 'confirm' => 'confirm.archive', 'confirm_parameters' => ['%days%' => 30]]);

    self::assertFalse($action->hasChoices());
    $view = $action->buildView();
    self::assertNotNull($view);
    self::assertSame('archive', $view['name']);
    self::assertSame('confirm.archive', $view['confirm']);
    self::assertNull($view['confirm_text']);
    self::assertSame(['%days%' => 30], $view['confirm_parameters']);
    self::assertSame([], $view['choices']);
  }

  /**
   * testTheChoices
   *
   * @return void
   */
  public function testTheChoices(): void
  {
    $action = new BatchAction('status', ['granted' => true, 'handler' => $this->handler(), 'choices' => ['draft' => 'Draft', 1 => ['label' => 'Online', 'picto' => 'austral-picto/check', 'confirm' => false]]]);

    self::assertTrue($action->hasChoices());
    self::assertTrue($action->hasChoice('draft'));
    self::assertTrue($action->hasChoice('1'));
    self::assertFalse($action->hasChoice('Draft'), 'The value, not the label.');
    self::assertSame([
      ['value' => 'draft', 'label' => 'Draft', 'picto' => null, 'confirm' => true],
      ['value' => '1', 'label' => 'Online', 'picto' => 'austral-picto/check', 'confirm' => false],
    ], $action->buildView()['choices'] ?? null);
  }

  /**
   * @return iterable<string, array{bool|list<string>, string|null, list<bool>}>
   */
  public static function confirmations(): iterable
  {
    yield 'always' => [true, 'confirm.batch', [true, true]];
    yield 'never' => [false, null, [true, false]];
    yield 'no value' => [[], null, [true, false]];
    yield 'one value' => [['1'], 'confirm.batch', [false, true]];
    yield 'unknown value' => [['other'], 'confirm.batch', [false, false]];
  }

  /**
   * testWithConfirm
   *
   * @param bool|list<string> $confirm
   * @param string|null       $question
   * @param list<bool>        $choices
   *
   * @return void
   */
  #[DataProvider('confirmations')]
  public function testWithConfirm(bool|array $confirm, ?string $question, array $choices): void
  {
    $action = new BatchAction('status', ['granted' => true, 'handler' => $this->handler(), 'choices' => ['draft' => 'Draft', 1 => ['label' => 'Online', 'confirm' => false]]]);
    $view = $action->withConfirm($confirm)->buildView();

    self::assertSame($question, $view['confirm'] ?? null);
    self::assertSame($choices, array_column($view['choices'] ?? [], 'confirm'));
    self::assertNull($action->getOptions()['confirm'], 'The action itself does not change.');
  }

  /**
   * testWithConfirmKeepsTheQuestion
   *
   * @return void
   */
  public function testWithConfirmKeepsTheQuestion(): void
  {
    $action = new BatchAction('archive', ['granted' => true, 'handler' => $this->handler(), 'confirm' => 'confirm.archive']);

    self::assertSame('confirm.archive', $action->withConfirm(true)->getOptions()['confirm']);
    self::assertNull($action->withConfirm(false)->getOptions()['confirm']);
  }

  /**
   * @return iterable<string, array{mixed}>
   */
  public static function invalidChoices(): iterable
  {
    yield 'without label' => [['picto' => 'austral-picto/check']];
    yield 'label that is not a text' => [['label' => 1]];
    yield 'number' => [1];
  }

  /**
   * testAChoiceNeedsALabel
   *
   * @param mixed $choice
   *
   * @return void
   */
  #[DataProvider('invalidChoices')]
  public function testAChoiceNeedsALabel(mixed $choice): void
  {
    $this->expectException(InvalidOptionsException::class);
    $this->expectExceptionMessage('The choice "draft" of the batch action "status"');
    new BatchAction('status', ['granted' => true, 'handler' => $this->handler(), 'choices' => ['draft' => $choice]]);
  }

  /**
   * testAnActionNotGrantedHasNoView
   *
   * @return void
   */
  public function testAnActionNotGrantedHasNoView(): void
  {
    self::assertNull(new BatchAction('archive', ['granted' => false, 'handler' => $this->handler()])->buildView());
  }

  /**
   * handler
   *
   * @return \Closure
   */
  private function handler(): \Closure
  {
    return static function (): void {
    };
  }
}
