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

namespace Austral\AdminBundle\Tests\Unit\Event;

use Austral\AdminBundle\Event\DeleteAdminEvent;
use Austral\AdminBundle\Module\Module;
use Austral\AdminBundle\Security\ModuleAccess;
use Austral\AdminBundle\Tests\Unit\ModuleDefinitions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * The answer of a listener to the deletion of an entity: nothing (it is removed), replaced or refused.
 */
#[CoversClass(DeleteAdminEvent::class)]
final class DeleteAdminEventTest extends TestCase
{
  /**
   * testWithoutAnswer
   *
   * @return void
   */
  public function testWithoutAnswer(): void
  {
    $object = new \stdClass();
    $event = $this->event($object);

    self::assertSame($object, $event->getObject());
    self::assertNull($event->getStatus());
    self::assertNull($event->getMessage());
    self::assertFalse($event->isPropagationStopped());
  }

  /**
   * testADeletionReplaced
   *
   * @return void
   */
  public function testADeletionReplaced(): void
  {
    $event = $this->event(new \stdClass());
    $event->replace('trashed');

    self::assertSame('trashed', $event->getStatus());
    self::assertNull($event->getMessage());
    self::assertTrue($event->isPropagationStopped());
  }

  /**
   * testADeletionReplacedNeedsAStatus
   *
   * @return void
   */
  public function testADeletionReplacedNeedsAStatus(): void
  {
    $this->expectException(\InvalidArgumentException::class);
    $this->event(new \stdClass())->replace('');
  }

  /**
   * testADeletionRefused
   *
   * @return void
   */
  public function testADeletionRefused(): void
  {
    $event = $this->event(new \stdClass());
    $event->refuse('flash.used', ['%count%' => 2]);

    self::assertSame('flash.used', $event->getMessage());
    self::assertSame(['%count%' => 2], $event->getParameters());
    self::assertNull($event->getStatus());
    self::assertTrue($event->isPropagationStopped());
  }

  /**
   * event
   *
   * @param object $object
   *
   * @return DeleteAdminEvent
   */
  private function event(object $object): DeleteAdminEvent
  {
    return new DeleteAdminEvent(new Module(ModuleDefinitions::entity(), new ModuleAccess($this->createStub(AuthorizationCheckerInterface::class))), new Request(), $object);
  }
}
