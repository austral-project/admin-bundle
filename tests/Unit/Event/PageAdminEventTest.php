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

use Austral\AdminBundle\Event\PageAdminEvent;
use Austral\AdminBundle\Module\Module;
use Austral\AdminBundle\Security\ModuleAccess;
use Austral\AdminBundle\Tests\Unit\ModuleDefinitions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * The event of a page action: its template, its variables, its response, and the status code of its template (200,
 * or the one given: 422 for a form with errors).
 */
#[CoversClass(PageAdminEvent::class)]
final class PageAdminEventTest extends TestCase
{
  public function testTheStatusIs200ByDefault(): void
  {
    $event = $this->event();

    self::assertSame(Response::HTTP_OK, $event->getStatus());
    self::assertNull($event->getTemplate());
    self::assertNull($event->getResponse());
    self::assertSame('index', $event->getAction());
    self::assertNull($event->getObject());
  }

  public function testTheStatusGiven(): void
  {
    $event = $this->event();

    self::assertSame($event, $event->setStatus(Response::HTTP_UNPROCESSABLE_ENTITY));
    self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $event->getStatus());

    $event->setStatus(Response::HTTP_OK);
    self::assertSame(Response::HTTP_OK, $event->getStatus());
  }

  /**
   * The status does not change the template nor the variables.
   */
  public function testTheStatusWithATemplate(): void
  {
    $event = $this->event();

    $event->setTemplate('@App/page.html.twig')->addVars(['content' => 'Page'])->setStatus(Response::HTTP_UNPROCESSABLE_ENTITY);

    self::assertSame('@App/page.html.twig', $event->getTemplate());
    self::assertSame(['content' => 'Page'], $event->getVars());
    self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $event->getStatus());
  }

  private function event(): PageAdminEvent
  {
    $module = new Module(ModuleDefinitions::page(), new ModuleAccess($this->createStub(AuthorizationCheckerInterface::class)));

    return new PageAdminEvent($module, new Request(), 'index');
  }
}
