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

namespace Austral\AdminBundle\Tests\Functional;

use Austral\AdminBundle\Event\AdminEvents;
use Austral\AdminBundle\Event\DeleteAdminEvent;
use Austral\AdminBundle\Event\DeleteMessagesEvent;
use Austral\AdminBundle\Event\ObjectAdminEvent;
use Austral\AdminBundle\Page\ActionResponder;
use Austral\AdminBundle\Tests\Fixtures\Entity\Page;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * The deletion of the entities (delete, delete all, batch) and its events: a listener does the deletion its own way,
 * refuses it, or changes the texts of the confirmation. The pages "Kept…" are refused by refuseTheKeptPages().
 */
final class DeletionTest extends ObjectActionsWebTestCase
{
  private const string TRUNCATE = '/austral-admin/pages/delete-all';
  private const string BATCH = '/austral-admin/pages/batch';

  /**
   * {@inheritDoc}
   */
  protected static function adminConfig(): array
  {
    return ['batch_actions' => true];
  }

  /**
   * {@inheritDoc}
   */
  protected function setUp(): void
  {
    parent::setUp();
    $this->login('root');
  }

  /**
   * testTheEventsOfADeletion
   *
   * @return void
   */
  public function testTheEventsOfADeletion(): void
  {
    $page = $this->page('Alpha');
    $id = $page->getId();
    $events = $this->recordTheEvents();

    $this->send("/austral-admin/pages/{$id}/delete", server: self::JSON);
    self::assertResponseIsSuccessful();
    self::assertSame(['status' => 'deleted', 'id' => $id], $this->json());
    self::assertSame([
      ['delete_before', 'Alpha', null, 1],
      ['delete', 'Alpha', null, 1],
      ['delete_after', 'Alpha', 'deleted', 0],
    ], $events->getArrayCopy(), 'After: the entity is no longer in the database.');
    self::assertSame(['success' => ['flash.deleted']], $this->flashes());
  }

  /**
   * testTheOtherEventsHaveNoDeletion
   *
   * @return void
   */
  public function testTheOtherEventsHaveNoDeletion(): void
  {
    $page = $this->page('Alpha');
    $deletions = [];
    $listener = static function (ObjectAdminEvent $event) use (&$deletions): void {
      $deletions[] = $event->getDeletion();
    };
    $this->listen(AdminEvents::DUPLICATE, $listener);
    $this->listen(AdminEvents::TOGGLE, $listener);

    $this->send("/austral-admin/pages/{$page->getId()}/duplicate");
    $this->send("/austral-admin/pages/{$page->getId()}/toggle/isPublished?value=1");
    self::assertSame([null, null], $deletions);
  }

  /**
   * testAListenerDoesTheDeletionItsOwnWay
   *
   * @return void
   */
  public function testAListenerDoesTheDeletionItsOwnWay(): void
  {
    $page = $this->page('Alpha');
    $beta = $this->page('Beta');
    $this->listen(AdminEvents::DELETE, static function (DeleteAdminEvent $event): void {
      $object = $event->getObject();
      \assert($object instanceof Page);
      $object->setCategory('trash');
      $event->replace('trashed');
      $event->getModule()->getEntityManager()->update($object);
    });
    $events = $this->recordTheEvents();

    $this->send("/austral-admin/pages/{$page->getId()}/delete", server: self::JSON);
    self::assertSame(['status' => 'trashed', 'id' => $page->getId()], $this->json());
    self::assertSame([['delete_before', 'Alpha', null, 2], ['delete_after', 'Alpha', 'trashed', 2]], $events->getArrayCopy(), 'The next listeners of the deletion are not called.');
    self::assertSame('trash', $this->reload($page)?->getCategory(), 'The entity is kept.');

    $this->send(self::BATCH, ['action' => 'delete', 'ids' => [$beta->getId()]]);
    self::assertSame(['success' => ['1 element is deleted.']], $this->flashes());
    self::assertSame('trash', $this->reload($beta)?->getCategory());

    $events->exchangeArray([]);
    $this->send(self::TRUNCATE, server: self::JSON);
    self::assertSame(['status' => 'truncated', 'count' => 2], $this->json());
    self::assertSame(['Alpha', 'Beta'], $this->names());
    self::assertSame(['trashed', 'trashed'], array_values(array_filter(array_column($events->getArrayCopy(), 2))));
  }

  /**
   * testARefusedDeletion
   *
   * @return void
   */
  public function testARefusedDeletion(): void
  {
    $page = $this->page('Kept <b>page</b>');
    $this->refuseTheKeptPages();
    $events = $this->recordTheEvents();

    $this->send("/austral-admin/pages/{$page->getId()}/delete", server: self::JSON);
    self::assertResponseStatusCodeSame(409);
    self::assertSame(['status' => 'refused', 'id' => $page->getId(), 'message' => 'Kept <b>page</b> is used.'], $this->json());
    self::assertSame([['delete_before', 'Kept <b>page</b>', null, 1]], $events->getArrayCopy(), 'No event after a refused deletion.');

    $this->send("/austral-admin/pages/{$page->getId()}/delete");
    self::assertResponseRedirects('/austral-admin/pages');
    self::assertSame(['error' => ['Kept <b>page</b> is used.']], $this->flashes());
    $crawler = $this->client->followRedirect();
    self::assertStringContainsString('Kept <b>page</b> is used.', $crawler->filter('body')->text(), 'The message is shown…');
    self::assertStringNotContainsString('Kept <b>page</b>', (string) $this->client->getResponse()->getContent(), '… escaped.');
    self::assertNotNull($this->reload($page));
  }

  /**
   * testARefusalDoesNotStopTheDeletionOfAll
   *
   * @return void
   */
  public function testARefusalDoesNotStopTheDeletionOfAll(): void
  {
    foreach (['Alpha', 'Kept 1', 'Beta', 'Kept 2'] as $name)
    {
      $this->page($name);
    }
    $this->refuseTheKeptPages();

    $this->send(self::TRUNCATE);
    self::assertResponseRedirects('/austral-admin/pages');
    self::assertSame(['Kept 1', 'Kept 2'], $this->names());
    $flashes = $this->flashes();
    self::assertSame(['success', 'warning'], array_keys($flashes));
    self::assertSame(['2 elements are deleted.'], $flashes['success'], 'Not the message of a list deleted entirely.');
    self::assertStringStartsWith('2 elements are left unchanged. Kept', $flashes['warning'][0]);
    self::assertStringContainsString('Kept 1 is used.', $flashes['warning'][0]);
    self::assertStringContainsString('Kept 2 is used.', $flashes['warning'][0]);

    $this->send(self::TRUNCATE, server: self::JSON);
    $json = $this->json();
    sort($json['reasons']);
    self::assertSame(['status' => 'truncated', 'count' => 0, 'refused' => 2, 'reasons' => ['Kept 1 is used.', 'Kept 2 is used.']], $json);
    self::assertSame(['warning'], array_keys($this->flashes()), 'Nothing deleted: no message of success.');
  }

  /**
   * testARefusalDoesNotStopTheBatch
   *
   * @return void
   */
  public function testARefusalDoesNotStopTheBatch(): void
  {
    $ids = array_map(fn (string $name): string => $this->page($name)->getId(), ['Alpha', 'Kept', 'Beta']);
    $this->refuseTheKeptPages();

    $this->send(self::BATCH, ['action' => 'delete', 'ids' => $ids]);
    self::assertSame(['Kept'], $this->names());
    self::assertSame([
      'success' => ['2 elements are deleted.'],
      'warning' => ['1 element is left unchanged. Kept is used.'],
    ], $this->flashes());
  }

  /**
   * testTheReasonsOfTheRefusals
   * Each reason once, the first ones only.
   *
   * @return void
   */
  public function testTheReasonsOfTheRefusals(): void
  {
    $reasons = ['Kept 1' => 'One', 'Kept 2' => 'One', 'Kept 3' => 'Two', 'Kept 4' => 'Three', 'Kept 5' => 'Four'];
    $ids = array_map(fn (string $name): string => $this->page($name)->getId(), array_keys($reasons));
    $this->listen(AdminEvents::DELETE, static function (DeleteAdminEvent $event) use ($reasons): void {
      $event->refuse($reasons[(string) $event->getObject()]);
    });

    foreach ([[self::BATCH, ['action' => 'delete', 'ids' => $ids], 'skipped'], [self::TRUNCATE, [], 'refused']] as [$url, $parameters, $count])
    {
      $this->send($url, $parameters, self::JSON);
      $json = $this->json();
      self::assertSame([0, 5], [$json['count'], $json[$count]]);
      self::assertCount(ActionResponder::MAX_REASONS, $json['reasons']);
      self::assertSame($json['reasons'], array_values(array_unique($json['reasons'])));
      self::assertSame([], array_diff($json['reasons'], $reasons));
      self::assertSame(['warning' => ['5 elements are left unchanged. '.implode(' ', $json['reasons'])]], $this->flashes());
    }
  }

  /**
   * testADeletionDeniedByAListener
   * An AccessDeniedException of a listener: 403 for one entity or for all of them, an entity left out in a batch.
   *
   * @return void
   */
  public function testADeletionDeniedByAListener(): void
  {
    $alpha = $this->page('Alpha');
    $denied = $this->page('Denied');
    $this->listen(AdminEvents::DELETE_BEFORE, static function (ObjectAdminEvent $event): void {
      if ('Denied' === (string) $event->getObject())
      {
        throw new AccessDeniedException();
      }
    });

    $this->send("/austral-admin/pages/{$denied->getId()}/delete");
    self::assertResponseStatusCodeSame(403);
    $this->send(self::TRUNCATE);
    self::assertResponseStatusCodeSame(403);
    self::assertSame(['Alpha', 'Denied'], $this->names(), 'Nothing is deleted.');

    $this->send(self::BATCH, ['action' => 'delete', 'ids' => [$alpha->getId(), $denied->getId()]], self::JSON);
    self::assertSame(['status' => 'processed', 'action' => 'delete', 'count' => 1, 'skipped' => 1], $this->json());
    self::assertSame(['Denied'], $this->names());
  }

  /**
   * testTheTextsOfTheDeletion
   *
   * @return void
   */
  public function testTheTextsOfTheDeletion(): void
  {
    $page = $this->page('Alpha');
    $this->page('Beta');
    $this->listen(AdminEvents::DELETE_MESSAGES, static function (DeleteMessagesEvent $event): void {
      $event->setQuestion('Trash it %days%?')->setText('Kept %days% days.')->setFlash('Trashed %days%')
        ->setTruncateQuestion('Trash all %days%?')->setTruncateText('All kept %days% days.')->setTruncateFlash('All trashed %days%')
        ->setBatchQuestion('Trash them %days%?')->setBatchText('Them kept %days% days.')->setBatchFlash('%count% trashed %days%')
        ->setParameters(['%days%' => '<b>30</b>']);
    });

    $crawler = $this->client->request('GET', '/austral-admin/pages');
    $delete = $crawler->filter('tbody [data-confirm-url$="/delete"]')->first();
    self::assertSame(['Trash it <b>30</b>?', 'Kept <b>30</b> days.'], [$delete->attr('data-confirm'), $delete->attr('data-confirm-text')]);
    $truncate = $crawler->filter('[data-confirm-url="'.self::TRUNCATE.'"]');
    self::assertSame(['Trash all <b>30</b>?', 'All kept <b>30</b> days.'], [$truncate->attr('data-confirm'), $truncate->attr('data-confirm-text')]);
    $batch = $crawler->filter('[data-batch-action="delete"]');
    self::assertSame(['Trash them <b>30</b>?', 'Them kept <b>30</b> days.'], [$batch->attr('data-batch-confirm'), $batch->attr('data-batch-confirm-text')]);

    $crawler = $this->client->request('GET', "/austral-admin/pages/{$page->getId()}/edit");
    $modal = $crawler->filter('form[action$="/delete"]')->text();
    self::assertStringContainsString('Trash it <b>30</b>?', $modal, 'The modal of the form.');
    self::assertStringContainsString('Kept <b>30</b> days.', $modal);
    self::assertStringNotContainsString('<b>30</b>', (string) $this->client->getResponse()->getContent());

    $this->send("/austral-admin/pages/{$page->getId()}/delete");
    self::assertSame(['success' => ['Trashed <b>30</b>']], $this->flashes());
    $this->send(self::BATCH, ['action' => 'delete', 'ids' => [$this->page('Gamma')->getId()]]);
    self::assertSame(['success' => ['1 trashed <b>30</b>']], $this->flashes());
    $this->send(self::TRUNCATE);
    self::assertSame(['success' => ['All trashed <b>30</b>']], $this->flashes());
  }

  /**
   * recordTheEvents
   *
   * @return \ArrayObject<int, array{string, string, string|null, int}> Event, page, deletion and number of pages in the
   *                                                                    database at that time
   */
  private function recordTheEvents(): \ArrayObject
  {
    /** @var \ArrayObject<int, array{string, string, string|null, int}> $events */
    $events = new \ArrayObject();
    foreach (['delete_before' => AdminEvents::DELETE_BEFORE, 'delete' => AdminEvents::DELETE, 'delete_after' => AdminEvents::DELETE_AFTER] as $name => $event)
    {
      $this->listen($event, function (ObjectAdminEvent|DeleteAdminEvent $event) use ($events, $name): void {
        $events->append([$name, (string) $event->getObject(), $event instanceof ObjectAdminEvent ? $event->getDeletion() : null, $this->doctrine()->getRepository(Page::class)->count([])]);
      });
    }

    return $events;
  }

  /**
   * refuseTheKeptPages
   *
   * @return void
   */
  private function refuseTheKeptPages(): void
  {
    $this->listen(AdminEvents::DELETE, static function (DeleteAdminEvent $event): void {
      if (str_starts_with((string) $event->getObject(), 'Kept'))
      {
        $event->refuse('%name% is used.', ['%name%' => (string) $event->getObject()]);
      }
    });
  }
}
