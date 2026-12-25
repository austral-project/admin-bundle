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
use Austral\AdminBundle\Event\BatchAdminEvent;
use Austral\AdminBundle\Event\ListAdminEvent;
use Austral\AdminBundle\Event\ObjectAdminEvent;
use Austral\AdminBundle\Event\QueryAdminEvent;
use Austral\AdminBundle\Page\BatchAction;
use Austral\AdminBundle\Page\BatchActions;
use Austral\AdminBundle\Tests\Fixtures\Admin\PageAdmin;
use Austral\AdminBundle\Tests\Fixtures\Admin\TreeAdmin;
use Austral\AdminBundle\Tests\Fixtures\Entity\Page;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The actions on the entities selected in a list: enabled for every module, except "articles". The editor may list and
 * change the pages, not delete them.
 */
final class BatchActionsTest extends ObjectActionsWebTestCase
{
  private const string URL = '/austral-admin/pages/batch';

  /**
   * {@inheritDoc}
   */
  protected static function adminConfig(): array
  {
    return [
      'batch_actions' => true,
      'modules' => [
        'articles' => ['batchActions' => false],
        'confirmed' => [
          'class' => PageAdmin::class,
          'entity_manager' => 'test.entity_manager.page',
          'batchConfirm' => ['change.isPublished' => [false], 'change.status' => true, 'send' => true, 'archive' => false],
        ],
        'tree' => ['name' => 'Tree', 'class' => TreeAdmin::class, 'entity_manager' => 'test.entity_manager.page', 'navigation' => ['position' => 30]],
      ],
    ];
  }

  /**
   * {@inheritDoc}
   */
  protected static function editorRoles(): array
  {
    return ['ROLE_PAGES', 'ROLE_PAGES_CHANGE'];
  }

  /**
   * testTheListHasTheSelectionAndTheActions
   *
   * @return void
   */
  public function testTheListHasTheSelectionAndTheActions(): void
  {
    $alpha = $this->page('Alpha', position: 1);
    $beta = $this->page('Beta', position: 2);
    $this->login('root');
    $crawler = $this->client->request('GET', '/austral-admin/pages');

    self::assertResponseIsSuccessful();
    $form = $crawler->filter('form#austral-admin-batch[method="post"][data-reload-trigger]');
    self::assertSame(self::URL, $form->attr('action'));
    self::assertCount(1, $form->filter('input[name="_token"]'));
    self::assertCount(1, $form->filter('input[name="action"]'));
    self::assertCount(1, $form->filter('input[name="value"]'));

    $checkboxes = $crawler->filter('tbody input[type="checkbox"][name="ids[]"][form="austral-admin-batch"]');
    self::assertSame([$alpha->getId(), $beta->getId()], $checkboxes->each(static fn ($checkbox): ?string => $checkbox->attr('value')));
    self::assertSame('Select Alpha', $checkboxes->first()->attr('aria-label'));
    self::assertCount(2, $crawler->filter('tbody [data-reload-trigger-ignore] input[name="ids[]"]'), 'A click on a checkbox does not open the row.');
    self::assertCount(1, $crawler->filter('thead th:first-child input[type="checkbox"][data-batch-all][aria-label="Select all"]'), 'The first column, before the handles of the order.');
    self::assertCount(1, $crawler->filter('tbody[data-sortable]'), 'The list can still be sorted.');

    $bar = $crawler->filter('[data-batch="#austral-admin-batch"]');
    self::assertNotNull($bar->attr('hidden'), 'Hidden while nothing is selected.');
    self::assertSame('Actions on the selection', $bar->attr('aria-label'));
    self::assertSame((string) BatchActions::MAX_OBJECTS, $bar->attr('data-batch-max'));
    self::assertCount(1, $crawler->filter('[role="status"][data-batch-status]'));
    $delete = $bar->filter('button[type="button"][data-batch-action="delete"]');
    self::assertSame('Delete the selected elements?', $delete->attr('data-batch-confirm'));
    self::assertSame('The selected elements are deleted for good, this cannot be undone.', $delete->attr('data-batch-confirm-text'));
    self::assertSame('tertiary', $delete->attr('data-batch-confirm-color'));
    self::assertSame(['1', '0'], $bar->filter('[data-batch-action="change.isPublished"]')->each(static fn ($choice): ?string => $choice->attr('data-batch-value')));
    self::assertSame(['draft', 'online'], $bar->filter('[data-batch-action="change.status"]')->each(static fn ($choice): ?string => $choice->attr('data-batch-value')));
    self::assertCount(0, $bar->filter('[data-batch-action="change.display"]'), 'A column displayed only has no action.');
  }

  /**
   * testTheConfirmationsOfTheModule
   *
   * @return void
   */
  public function testTheConfirmationsOfTheModule(): void
  {
    $this->page('Alpha');
    $this->listen(AdminEvents::LIST_CONFIGURE, static function (ListAdminEvent $event): void {
      foreach (['send' => null, 'archive' => 'confirm.archive'] as $name => $confirm)
      {
        $event->addBatchAction(new BatchAction($name, ['granted' => true, 'confirm' => $confirm, 'handler' => static fn (): null => null]));
      }
    });
    $this->login('root');
    $questions = [];
    foreach (['pages', 'confirmed'] as $module)
    {
      $crawler = $this->client->request('GET', "/austral-admin/{$module}");
      self::assertResponseIsSuccessful();
      foreach ($crawler->filter('[data-batch-action]') as $button)
      {
        \assert($button instanceof \DOMElement);
        $questions[$module][trim($button->getAttribute('data-batch-action').' '.$button->getAttribute('data-batch-value'))] = $button->getAttribute('data-batch-confirm');
      }
    }

    $change = 'Change the selected elements?';
    $delete = 'Delete the selected elements?';
    self::assertSame(array_keys($questions['pages']), array_keys($questions['confirmed']), 'The order of the actions does not change.');
    self::assertSame('', $questions['pages']['send']);
    self::assertSame('confirm.archive', $questions['pages']['archive']);
    self::assertSame('', $questions['pages']['change.isPublished 0']);
    self::assertSame('', $questions['pages']['change.status draft']);
    self::assertSame([
      'send' => 'Do this action on the selected elements?',
      'archive' => '',
      'change.isPublished 1' => '',
      'change.isPublished 0' => $change,
      'change.status draft' => $change,
      'change.status online' => $change,
      'delete' => $delete,
    ], $questions['confirmed']);
  }

  /**
   * testTheListInTheLayoutListHasTheSelection
   *
   * @return void
   */
  public function testTheListInTheLayoutListHasTheSelection(): void
  {
    $parent = $this->page('Parent', TreeAdmin::CATEGORY);
    $child = $this->page('Child', 'Parent');
    $this->login('root');
    $crawler = $this->client->request('GET', '/austral-admin/tree');

    self::assertResponseIsSuccessful();
    self::assertSame([$parent->getId(), $child->getId()], $crawler->filter('main input[name="ids[]"]')->each(static fn ($checkbox): ?string => $checkbox->attr('value')));
    $all = $crawler->filter('main input[data-batch-all]');
    self::assertCount(1, $all);
    self::assertSame('Select all', trim($crawler->filter('label[for="'.$all->attr('id').'"]')->text()));
  }

  /**
   * testAnEntityInTwoSections
   *
   * @return void
   */
  public function testAnEntityInTwoSections(): void
  {
    $this->listen(AdminEvents::LIST_CONFIGURE, static function (ListAdminEvent $event): void {
      $event->addSection('first', 'First');
      $event->addSection('second', 'Second');
    });
    $page = $this->page('Alpha');
    $this->login('root');
    $crawler = $this->client->request('GET', '/austral-admin/pages');

    self::assertResponseIsSuccessful();
    self::assertSame([$page->getId(), $page->getId()], $crawler->filter('input[name="ids[]"]')->each(static fn ($checkbox): ?string => $checkbox->attr('value')));
    $ids = $crawler->filter('input[name="ids[]"], input[data-batch-all]')->each(static fn ($checkbox): string => (string) $checkbox->attr('id'));
    self::assertCount(4, $ids);
    self::assertSame($ids, array_values(array_unique($ids)), 'An id is unique in the page.');
    self::assertCount(1, $crawler->filter('[data-batch]'), 'One selection for all the sections.');
  }

  /**
   * testTheExportHasNoCheckbox
   *
   * @return void
   */
  public function testTheExportHasNoCheckbox(): void
  {
    $page = $this->page('Alpha');
    $this->login('root');
    $this->client->request('GET', '/austral-admin/pages/export.csv');

    self::assertResponseIsSuccessful();
    $csv = $this->client->getInternalResponse()->getContent();
    self::assertStringContainsString('Alpha', $csv);
    self::assertStringNotContainsString('Select all', $csv);
    self::assertStringNotContainsString((string) $page->getId(), $csv);
  }

  /**
   * testTheNamesAreEscaped
   *
   * @return void
   */
  public function testTheNamesAreEscaped(): void
  {
    $name = '"><script>alert(1)</script>';
    $this->page($name);
    $this->login('root');
    $crawler = $this->client->request('GET', '/austral-admin/pages');

    self::assertSame("Select {$name}", $crawler->filter('tbody input[name="ids[]"]')->attr('aria-label'));
    self::assertStringNotContainsString('<script>alert(1)', (string) $this->client->getResponse()->getContent());
  }

  /**
   * testABatchNeedsAPostWithTheCsrfToken
   *
   * @return void
   */
  public function testABatchNeedsAPostWithTheCsrfToken(): void
  {
    $page = $this->page('Alpha');
    $this->login('root');

    $this->client->request('GET', self::URL);
    self::assertResponseStatusCodeSame(405);
    $this->client->request('POST', self::URL, ['action' => 'delete', 'ids' => [$page->getId()]]);
    self::assertResponseStatusCodeSame(403);
    $this->client->request('POST', self::URL, ['_token' => 'invalid', 'action' => 'delete', 'ids' => [$page->getId()]]);
    self::assertResponseStatusCodeSame(403);
    self::assertSame(['Alpha'], $this->names());
  }

  /**
   * testAModuleWithoutTheOption
   *
   * @return void
   */
  public function testAModuleWithoutTheOption(): void
  {
    $page = $this->page('Alpha');
    $this->login('root');

    $crawler = $this->client->request('GET', '/austral-admin/articles/news');
    self::assertResponseIsSuccessful();
    self::assertCount(1, $crawler->filter('tbody tr'));
    self::assertCount(0, $crawler->filter('input[name="ids[]"], [data-batch-all], [data-batch], #austral-admin-batch'));
    $this->send('/austral-admin/articles/news/batch', ['action' => 'delete', 'ids' => [$page->getId()]]);
    self::assertResponseStatusCodeSame(404);
    self::assertSame(['Alpha'], $this->names());
  }

  /**
   * testTheDeletionOfTheSelection
   *
   * @return void
   */
  public function testTheDeletionOfTheSelection(): void
  {
    $alpha = $this->page('Alpha');
    $beta = $this->page('Beta');
    $this->page('Gamma');
    $this->login('root');
    $this->client->request('GET', '/austral-admin/pages?page=1');

    $this->send(self::URL, ['action' => 'delete', 'ids' => [$alpha->getId(), $beta->getId(), $alpha->getId()]]);
    self::assertResponseRedirects('/austral-admin/pages?page=1', 302, 'Back to the last URL of the list.');
    self::assertSame(['Gamma'], $this->names());
    self::assertSame(['success' => ['2 elements are deleted.']], $this->flashes(), 'An id given twice is counted once.');
  }

  /**
   * testTheEntitiesOutsideTheModuleAreSkipped
   *
   * @return void
   */
  public function testTheEntitiesOutsideTheModuleAreSkipped(): void
  {
    $alpha = $this->page('Alpha');
    $secret = $this->page('Hidden', 'secret');
    $this->login('root');

    $this->send(self::URL, ['action' => 'delete', 'ids' => [$alpha->getId(), $secret->getId()]]);
    self::assertSame(['Hidden'], $this->names());
    self::assertSame([
      'success' => ['1 element is deleted.'],
      'warning' => ['1 element is left unchanged: it no longer exists, or you cannot do this action on it.'],
    ], $this->flashes());

    $this->send(self::URL, ['action' => 'delete', 'ids' => [$secret->getId(), 'unknown']], self::JSON);
    self::assertResponseIsSuccessful();
    self::assertSame(['status' => 'processed', 'action' => 'delete', 'count' => 0, 'skipped' => 2], $this->json());
    self::assertSame(['warning' => ['2 elements are left unchanged: they no longer exist, or you cannot do this action on them.']], $this->flashes(), 'Nothing done: no message of success.');
    self::assertSame(['Hidden'], $this->names());
  }

  /**
   * testTheChangeOfAValue
   *
   * @return void
   */
  public function testTheChangeOfAValue(): void
  {
    $alpha = $this->page('Alpha');
    $beta = $this->page('Beta');
    $other = $this->page('Gamma');
    $toggled = [];
    $this->listen(AdminEvents::TOGGLE, static function (ObjectAdminEvent $event) use (&$toggled): void {
      $page = $event->getObject();
      \assert($page instanceof Page);
      $toggled[$page->getName()] = [$event->getField(), $event->getValue()];
    });
    $this->login('editor');

    $this->send(self::URL, ['action' => 'change.status', 'value' => 'online', 'ids' => [$alpha->getId(), $beta->getId()]]);
    self::assertResponseRedirects('/austral-admin/pages');
    self::assertSame(['success' => ['2 elements are processed.']], $this->flashes());
    ksort($toggled);
    self::assertSame(['Alpha' => ['status', 'online'], 'Beta' => ['status', 'online']], $toggled, 'The event of the action toggle, for each entity.');
    self::assertSame(Page::STATUS_ONLINE, $this->reload($alpha)?->getStatus());
    self::assertSame(Page::STATUS_ONLINE, $this->reload($beta)?->getStatus());
    self::assertSame(Page::STATUS_DRAFT, $this->reload($other)?->getStatus());

    $this->send(self::URL, ['action' => 'change.isPublished', 'value' => '1', 'ids' => [$alpha->getId()]]);
    self::assertTrue($this->reload($alpha)?->getIsPublished());
    $this->send(self::URL, ['action' => 'change.isPublished', 'value' => '0', 'ids' => [$alpha->getId()]]);
    self::assertFalse($this->reload($alpha)?->getIsPublished());
  }

  /**
   * @return iterable<string, array{array<string, mixed>}>
   */
  public static function badRequests(): iterable
  {
    yield 'no action' => [[]];
    yield 'unknown action' => [['action' => 'unknown']];
    yield 'action that is a list' => [['action' => ['delete']]];
    yield 'column displayed only' => [['action' => 'change.display', 'value' => 'online']];
    yield 'column that is not a value' => [['action' => 'change.category', 'value' => 'secret']];
    yield 'no value' => [['action' => 'change.status']];
    yield 'unknown value' => [['action' => 'change.status', 'value' => 'deleted']];
    yield 'value that is a list' => [['action' => 'change.status', 'value' => ['online']]];
    yield 'no id' => [['action' => 'delete', 'ids' => []]];
    yield 'empty ids' => [['action' => 'delete', 'ids' => ['', ['nested']]]];
    yield 'ids that are not a list' => [['action' => 'delete', 'ids' => 'all']];
  }

  /**
   * testABadRequestChangesNothing
   *
   * @param array<string, mixed> $parameters
   *
   * @return void
   */
  #[DataProvider('badRequests')]
  public function testABadRequestChangesNothing(array $parameters): void
  {
    $page = $this->page('Alpha');
    $this->login('root');
    $this->send(self::URL, $parameters + ['ids' => [$page->getId()]]);

    self::assertResponseStatusCodeSame(400);
    $page = $this->reload($page);
    self::assertNotNull($page);
    self::assertSame(Page::STATUS_DRAFT, $page->getStatus());
    self::assertSame('news', $page->getCategory());
  }

  /**
   * testTheNumberOfEntitiesIsLimited
   *
   * @return void
   */
  public function testTheNumberOfEntitiesIsLimited(): void
  {
    $page = $this->page('Alpha');
    $this->login('root');
    $ids = array_map(static fn (int $id): string => "unknown-{$id}", range(1, BatchActions::MAX_OBJECTS));

    $this->send(self::URL, ['action' => 'delete', 'ids' => [$page->getId(), ...$ids]]);
    self::assertResponseStatusCodeSame(400);
    self::assertSame(['Alpha'], $this->names());

    $this->send(self::URL, ['action' => 'delete', 'ids' => $ids]);
    self::assertResponseRedirects('/austral-admin/pages', 302, 'The maximum itself is accepted.');
  }

  /**
   * testTheRightsOfTheActions
   *
   * @return void
   */
  public function testTheRightsOfTheActions(): void
  {
    $page = $this->page('Alpha');
    $this->login('editor');
    $crawler = $this->client->request('GET', '/austral-admin/pages');
    self::assertCount(0, $crawler->filter('[data-batch-action="delete"]'));
    self::assertCount(2, $crawler->filter('[data-batch-action="change.status"]'));
    $this->send(self::URL, ['action' => 'delete', 'ids' => [$page->getId()]]);
    self::assertResponseStatusCodeSame(403);

    $this->userWithRoles('reader', ['ROLE_PAGES']);
    $this->login('reader');
    $crawler = $this->client->request('GET', '/austral-admin/pages');
    self::assertCount(1, $crawler->filter('tbody tr'));
    self::assertCount(0, $crawler->filter('input[name="ids[]"], [data-batch-all], [data-batch], #austral-admin-batch'), 'No action: no selection.');
    $this->send(self::URL, ['action' => 'change.status', 'value' => 'online', 'ids' => [$page->getId()]]);
    self::assertResponseStatusCodeSame(403);

    $this->login('admin');
    $this->send(self::URL, ['action' => 'delete', 'ids' => [$page->getId()]]);
    self::assertResponseStatusCodeSame(403, 'Without the right to list the module.');
    self::assertSame(Page::STATUS_DRAFT, $this->reload($page)?->getStatus());
  }

  /**
   * testACustomActionByChunks
   *
   * @return void
   */
  public function testACustomActionByChunks(): void
  {
    $ids = [];
    for ($i = 0; $i <= BatchActions::CHUNK; ++$i)
    {
      $page = new Page("Page {$i}");
      $this->doctrine()->persist($page);
      $ids[] = $page->getId();
    }
    $this->doctrine()->flush();
    $chunks = [];
    $queries = 0;
    $batches = [];
    $this->listen(AdminEvents::LIST_CONFIGURE, static function (ListAdminEvent $event) use (&$chunks): void {
      $event->addBatchAction(new BatchAction('archive', ['label' => 'Archive', 'granted' => true, 'handler' => static function (BatchAdminEvent $event) use (&$chunks): void {
        $chunks[] = \count($event->getObjects());
        foreach ($event->getObjects() as $page)
        {
          \assert($page instanceof Page);
          $page->setCategory('archive');
        }
      }]));
    });
    $this->listen(AdminEvents::QUERY, static function (QueryAdminEvent $event) use (&$queries): void {
      $queries += QueryAdminEvent::CONTEXT_BATCH === $event->getContext() ? 1 : 0;
    });
    $this->listen(AdminEvents::BATCH, static function (BatchAdminEvent $event) use (&$batches): void {
      $batches[] = [$event->getAction()->getName(), \count($event->getObjects()), $event->getValue(), $event->getSkipped()];
    });
    $this->login('root');

    $this->send(self::URL, ['action' => 'archive', 'ids' => [...$ids, 'unknown']], self::JSON);
    self::assertResponseIsSuccessful();
    self::assertSame(['status' => 'processed', 'action' => 'archive', 'count' => BatchActions::CHUNK + 1, 'skipped' => 1], $this->json());
    self::assertSame([BatchActions::CHUNK, 1], $chunks);
    self::assertSame(2, $queries);
    self::assertSame([['archive', BatchActions::CHUNK + 1, null, 1]], $batches, 'One event for the whole action, after it.');
    self::assertSame(BatchActions::CHUNK + 1, $this->doctrine()->getRepository(Page::class)->count(['category' => 'archive']), 'Saved without a flush in the handler.');
  }

  /**
   * testAFailedChunkAnnouncesTheSavedOnes
   *
   * @return void
   */
  public function testAFailedChunkAnnouncesTheSavedOnes(): void
  {
    $ids = [];
    for ($i = 0; $i <= BatchActions::CHUNK; ++$i)
    {
      $page = new Page("Page {$i}");
      $this->doctrine()->persist($page);
      $ids[] = $page->getId();
    }
    $this->doctrine()->flush();
    $batches = [];
    $this->listen(AdminEvents::LIST_CONFIGURE, static function (ListAdminEvent $event): void {
      $event->addBatchAction(new BatchAction('archive', ['granted' => true, 'handler' => static function (BatchAdminEvent $event): void {
        if (1 === \count($event->getObjects()))
        {
          throw new \RuntimeException('The second chunk fails.');
        }
        foreach ($event->getObjects() as $page)
        {
          \assert($page instanceof Page);
          $page->setCategory('archive');
        }
      }]));
    });
    $this->listen(AdminEvents::BATCH, static function (BatchAdminEvent $event) use (&$batches): void {
      $batches[] = [\count($event->getObjects()), $event->getSkipped()];
    });
    $this->login('root');

    $this->send(self::URL, ['action' => 'archive', 'ids' => $ids], self::JSON);
    self::assertResponseStatusCodeSame(500);
    self::assertSame([[BatchActions::CHUNK, 1]], $batches);
    self::assertSame(BatchActions::CHUNK, $this->doctrine()->getRepository(Page::class)->count(['category' => 'archive']));
  }

  /**
   * testACustomActionRefusesEntities
   * By its option "granted" (before the handler) and by its handler.
   *
   * @return void
   */
  public function testACustomActionRefusesEntities(): void
  {
    $handled = [];
    $batches = [];
    $this->listen(AdminEvents::LIST_CONFIGURE, static function (ListAdminEvent $event) use (&$handled): void {
      $event->addBatchAction(new BatchAction('send', [
        'choices' => ['mail' => 'By email', 'sms' => 'By SMS'],
        'flash' => '%count% sent by %sender%',
        'flash_parameters' => ['%sender%' => 'root'],
        'granted' => static fn (?object $page = null): bool => !$page instanceof Page || 'Denied' !== $page->getName(),
        'handler' => static function (BatchAdminEvent $event) use (&$handled): void {
          foreach ($event->getObjects() as $page)
          {
            \assert($page instanceof Page);
            $handled[] = $page->getName().' '.$event->getValue();
            if ('Refused' === $page->getName())
            {
              $event->refuse($page, '%name% has no phone.', ['%name%' => $page->getName()]);
            }
          }
        },
      ]));
      $event->addBatchAction(new BatchAction('forbidden', ['granted' => false, 'handler' => static fn (): null => null]));
    });
    $this->listen(AdminEvents::BATCH, static function (BatchAdminEvent $event) use (&$batches): void {
      $batches[] = [array_map('strval', $event->getObjects()), $event->getValue(), $event->getSkipped()];
    });
    $ids = array_map(fn (string $name): string => $this->page($name)->getId(), ['Alpha', 'Denied', 'Refused']);
    $this->login('root');
    $crawler = $this->client->request('GET', '/austral-admin/pages');
    self::assertSame(['mail', 'sms'], $crawler->filter('[data-batch-action="send"]')->each(static fn ($choice): ?string => $choice->attr('data-batch-value')));
    self::assertCount(0, $crawler->filter('[data-batch-action="forbidden"]'));

    $this->send(self::URL, ['action' => 'send', 'value' => 'sms', 'ids' => $ids]);
    self::assertResponseRedirects('/austral-admin/pages');
    sort($handled);
    self::assertSame(['Alpha sms', 'Refused sms'], $handled);
    self::assertSame([[['Alpha'], 'sms', 2]], $batches);
    self::assertSame([
      'success' => ['1 sent by root'],
      'warning' => ['2 elements are left unchanged. Refused has no phone.'],
    ], $this->flashes());

    $this->send(self::URL, ['action' => 'forbidden', 'ids' => $ids]);
    self::assertResponseStatusCodeSame(403);
  }

  /**
   * testTheActionsOfTheAdminCanBeRemoved
   *
   * @return void
   */
  public function testTheActionsOfTheAdminCanBeRemoved(): void
  {
    $this->listen(AdminEvents::LIST_CONFIGURE, static function (ListAdminEvent $event): void {
      $event->removeBatchAction('delete')->removeBatchAction('change.status');
    });
    $page = $this->page('Alpha');
    $this->login('root');

    $crawler = $this->client->request('GET', '/austral-admin/pages');
    self::assertCount(0, $crawler->filter('[data-batch-action="delete"], [data-batch-action="change.status"]'));
    self::assertCount(2, $crawler->filter('[data-batch-action="change.isPublished"]'));
    $this->send(self::URL, ['action' => 'delete', 'ids' => [$page->getId()]]);
    self::assertResponseStatusCodeSame(400);
    $this->send(self::URL, ['action' => 'change.status', 'value' => 'online', 'ids' => [$page->getId()]]);
    self::assertResponseStatusCodeSame(400);
    self::assertSame(Page::STATUS_DRAFT, $this->reload($page)?->getStatus());
  }
}
