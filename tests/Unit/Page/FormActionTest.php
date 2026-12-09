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

use Austral\AdminBundle\Page\FormAction;
use Austral\Contracts\Action\Action;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\OptionsResolver\Exception\InvalidOptionsException;

/**
 * Austral Form Action Test.
 *
 * An action of the page of the form: an Action of austral/contracts with the option "method" (get or post).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
#[CoversClass(FormAction::class)]
final class FormActionTest extends TestCase
{
  /**
   * testAGetLinkByDefault
   *
   * @return void
   */
  public function testAGetLinkByDefault(): void
  {
    $action = new FormAction('preview', ['url' => '/preview/1', 'picto' => 'austral-picto/eye', 'target' => '_blank', 'is_internal' => false]);

    self::assertInstanceOf(Action::class, $action);
    self::assertSame(FormAction::METHOD_GET, $action->getOptions()['method']);
    $view = $action->buildView();
    self::assertNotNull($view);
    self::assertSame('get', $view['method']);
    self::assertSame('/preview/1', $view['url']);
    self::assertSame('a', $view['tag']);
    self::assertSame('austral-picto/eye', $view['picto']);
    self::assertSame('_blank', $view['target']);
    self::assertFalse($view['is_internal']);
  }

  /**
   * testAPostAction
   *
   * @return void
   */
  public function testAPostAction(): void
  {
    $view = new FormAction('delete', ['url' => '/delete/1', 'method' => FormAction::METHOD_POST])->buildView();

    self::assertNotNull($view);
    self::assertSame('post', $view['method']);
    self::assertSame('delete', $view['name']);
    self::assertSame('actions.delete', $view['label']);
  }

  /**
   * testTheViewOfTheItem
   *
   * @return void
   */
  public function testTheViewOfTheItem(): void
  {
    $action = new FormAction('duplicate', [
      'url' => static fn (\ArrayObject $item): string => '/duplicate/'.$item['id'],
      'method' => FormAction::METHOD_POST,
    ]);

    $view = $action->buildView(new \ArrayObject(['id' => 7]));
    self::assertNotNull($view);
    self::assertSame('/duplicate/7', $view['url']);
    self::assertSame('post', $view['method']);
  }

  /**
   * testNoViewWhenNotGranted
   *
   * @return void
   */
  public function testNoViewWhenNotGranted(): void
  {
    self::assertNull(new FormAction('delete', ['granted' => false, 'method' => FormAction::METHOD_POST])->buildView());
  }

  /**
   * testAnInvalidMethodIsRefused
   *
   * @return void
   */
  public function testAnInvalidMethodIsRefused(): void
  {
    $this->expectException(InvalidOptionsException::class);
    new FormAction('delete', ['method' => 'delete']);
  }

  /**
   * testTheMethodIsLowercase
   *
   * @return void
   */
  public function testTheMethodIsLowercase(): void
  {
    $this->expectException(InvalidOptionsException::class);
    new FormAction('delete', ['method' => 'POST']);
  }
}
