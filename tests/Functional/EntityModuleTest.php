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
use Austral\AdminBundle\Tests\Fixtures\Entity\Page;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

/**
 * The actions of an entity module, as root: list, form, delete, duplicate, toggle, sort, truncate, export.
 */
final class EntityModuleTest extends AdminWebTestCase
{
  protected function setUp(): void
  {
    parent::setUp();
    $this->login('root');
  }

  public function testListShowsTheEntitiesOfTheModuleByPage(): void
  {
    $this->page('Alpha', position: 1);
    $this->page('Beta', position: 2);
    $this->page('Gamma', position: 3);
    $this->page('Hidden', 'secret', 0);

    $crawler = $this->client->request('GET', '/austral-admin/pages');
    self::assertResponseIsSuccessful();
    $rows = $crawler->filter('tbody tr');
    self::assertCount(2, $rows, 'Two entities by page (PageAdmin::setPerPage).');
    self::assertStringContainsString('Alpha', $rows->eq(0)->text());
    self::assertStringContainsString('Beta', $rows->eq(1)->text());
    self::assertStringNotContainsString('Hidden', $crawler->filter('main')->text(), 'The restriction of configureQuery() applies to the list.');
    self::assertCount(1, $crawler->filter('a[href*="page=2"]'), 'The pagination with the URLs of the list.');

    $crawler = $this->client->request('GET', '/austral-admin/pages?page=2');
    self::assertCount(1, $crawler->filter('tbody tr'));
    self::assertStringContainsString('Gamma', $crawler->filter('tbody')->text());

    $crawler = $this->client->request('GET', '/austral-admin/pages?page=99');
    self::assertResponseIsSuccessful();
    self::assertStringContainsString('Gamma', $crawler->filter('tbody')->text(), 'A page after the last one shows the last one.');
  }

  public function testListFilters(): void
  {
    $this->page('Alpha');
    $this->page('Beta');

    $crawler = $this->client->request('GET', '/austral-admin/pages?filters[default][search]=alp');
    self::assertResponseIsSuccessful();
    self::assertCount(1, $crawler->filter('tbody tr'));
    self::assertStringContainsString('Alpha', $crawler->filter('tbody')->text());
  }

  public function testListRendersThePostActionsWithAConfirmationAsButtonsOfTheConfirmationModal(): void
  {
    $this->page('Alpha');
    $crawler = $this->client->request('GET', '/austral-admin/pages');

    // One form for all the rows: the form of the confirmation modal, with the CSRF token of the admin, sent by ReloadTrigger
    self::assertCount(1, $crawler->filter('#modal-confirm form[data-confirm-form][method="post"][data-reload-trigger] input[name="_token"]'));
    self::assertNull($crawler->filter('#modal-confirm form[data-confirm-form]')->attr('action'), 'The action is written by confirm.js at the opening.');
    self::assertCount(1, $crawler->filter('#modal-confirm form[data-confirm-form] button[type="submit"][data-confirm-yes]'));
    // The rows: a button that fills the modal, no form
    $delete = $crawler->filter('button[type="button"][data-confirm-url$="/delete"]');
    self::assertCount(1, $delete);
    self::assertNotSame('', (string) $delete->attr('data-confirm'), 'The question of the modal.');
    self::assertNotSame('', (string) $delete->attr('data-confirm-yes'));
    self::assertNotSame('', (string) $delete->attr('data-confirm-no'));
    self::assertSame('tertiary', $delete->attr('data-confirm-color'), 'The confirm button of the modal in the danger color for a deletion.');
    self::assertSame('The element is deleted for good, this cannot be undone.', $delete->attr('data-confirm-text'), 'The text after the question, translated.');
    $duplicate = $crawler->filter('button[type="button"][data-confirm-url$="/duplicate"]');
    self::assertCount(1, $duplicate);
    self::assertNull($duplicate->attr('data-confirm-color'), 'The color of the template for a duplication.');
    $truncate = $crawler->filter('button[type="button"][data-confirm-url="/austral-admin/pages/delete-all"]');
    self::assertCount(1, $truncate);
    self::assertSame('tertiary', $truncate->attr('data-confirm-color'));
    self::assertSame('Delete all the elements of this list?', $truncate->attr('data-confirm'));
    self::assertSame('All the elements of the list are deleted for good, this cannot be undone.', $truncate->attr('data-confirm-text'));
    self::assertSame('Are you sure you want to duplicate this item?', $duplicate->attr('data-confirm-text'), 'The text after the question of a duplication (confirm.duplicate_text).');
    self::assertCount(0, $crawler->filter('form[action$="/delete"], form[action$="/duplicate"], form[action="/austral-admin/pages/delete-all"]'), 'No form of a POST action with a confirmation in the page.');
    self::assertCount(0, $crawler->filter('a[href$="/delete"]'), 'No link changes data.');
    self::assertCount(1, $crawler->filter('a[href="/austral-admin/pages/new"]'));
    self::assertCount(3, $crawler->filter('a[href^="/austral-admin/pages/export."]'));
  }

  public function testListAndFiltersUseTheThemesOfTheDesignSystem(): void
  {
    $this->page('Alpha');
    $crawler = $this->client->request('GET', '/austral-admin/pages');

    self::assertCount(1, $crawler->filter('a[href="/austral-admin/pages/new"]'), 'The action of the list, once.');
    self::assertCount(1, $crawler->filter('button[type="button"][data-confirm-url$="/delete"]'), 'A POST row action with a confirmation: a button that opens the confirmation modal.');
    self::assertCount(0, $crawler->filter('tbody button[id]'), 'No id generated on the buttons of the rows.');
    self::assertCount(1, $crawler->filter('tbody a[href$="/edit"]'), 'The edition of the row.');
    self::assertCount(1, $crawler->filter('input[name="filters[default][search]"]'), 'The field of the filter.');
    self::assertCount(1, $crawler->filter('h1'), 'The title of the list.');
  }

  public function testListRendersTheChoicesInASelectStatusSentInPost(): void
  {
    $page = $this->page('Alpha');
    $id = $page->getId();
    $crawler = $this->client->request('GET', '/austral-admin/pages');

    $select = $crawler->filter('tbody [data-select-status]');
    self::assertCount(1, $select, 'The column "status" with its URL: a menu of the choices; the column "display" without URL: none.');
    $toggle = $select->filter('button[type="button"][data-select-status-toggle][aria-haspopup="menu"]');
    self::assertCount(1, $toggle);
    self::assertSame('false', $toggle->attr('aria-expanded'));
    self::assertCount(1, $crawler->filter('[id="'.$toggle->attr('aria-controls').'"][role="menu"]'), 'The button controls the menu.');

    $online = $select->filter('form[method="post"][action="/austral-admin/pages/'.$id.'/toggle/status?value=online"][data-reload-trigger]');
    self::assertCount(1, $online, 'A choice: a form sent in POST by ReloadTrigger.');
    self::assertSame('false', $online->filter('button[type="submit"][role="menuitemradio"]')->attr('aria-checked'));
    $current = $select->filter('[role="menuitemradio"][aria-checked="true"]');
    self::assertCount(1, $current, 'The current value (draft) checked.');
    self::assertSame('true', $current->attr('aria-disabled'));
    self::assertCount(0, $select->filter('form[action$="value=draft"]'), 'No form for the current value.');
    self::assertCount(0, $crawler->filter('tbody a[href*="/toggle/"]'), 'No link changes data.');

    $this->client->submit($online->form());
    self::assertTrue($this->client->getResponse()->isRedirection(), 'With the CSRF token of the admin.');
    self::assertSame('online', $this->reload($page)?->getStatus());
  }

  public function testCreate(): void
  {
    $crawler = $this->client->request('GET', '/austral-admin/pages/new');
    self::assertResponseIsSuccessful();
    self::assertCount(1, $crawler->filter('form[name="form"] input[name="form[name]"]'), 'The fields of the form.');
    $breadcrumb = $crawler->filter('.breadcrumb-container');
    self::assertStringEndsWith('New', trim($breadcrumb->text()), 'The last level of the breadcrumb: the creation.');
    self::assertCount(1, $breadcrumb->filter('a[href="/austral-admin/pages"]'), 'The module before it, a link to the list.');

    $form = $crawler->filter('form[name="form"]')->form([
      'form[name]' => 'Created',
      'form[category]' => 'news',
    ]);
    $this->client->submit($form);
    self::assertResponseRedirects();
    $page = $this->doctrine()->getRepository(Page::class)->findOneBy(['name' => 'Created']);
    self::assertInstanceOf(Page::class, $page);
    self::assertSame("/austral-admin/pages/{$page->getId()}/edit", $this->client->getResponse()->headers->get('Location'));
  }

  public function testCreateWithErrorsIsUnprocessable(): void
  {
    $crawler = $this->client->request('GET', '/austral-admin/pages/new');
    $form = $crawler->filter('form[name="form"]')->form(['form[name]' => '']);
    $this->client->submit($form);

    self::assertResponseStatusCodeSame(422);
    self::assertSame(0, $this->doctrine()->getRepository(Page::class)->count([]));
  }

  public function testEditAndGoBackToTheList(): void
  {
    $page = $this->page('Alpha');
    $this->client->request('GET', '/austral-admin/pages?page=1');
    $crawler = $this->client->request('GET', "/austral-admin/pages/{$page->getId()}/edit");
    self::assertResponseIsSuccessful();

    self::assertCount(1, $crawler->filter('h1'), 'The title of the form.');
    // The buttons are in the headband, out of the form: they send it by their attribute form
    $form = $crawler->selectButton('Save and go back to the list')->form(['form[name]' => 'Renamed']);
    self::assertSame('form', $form->getName());
    $this->client->submit($form);

    self::assertResponseRedirects('/austral-admin/pages?page=1', 302, 'Back to the last URL of the list.');
    self::assertSame('Renamed', $this->reload($page)?->getName());
  }

  public function testAnEntityOutsideTheRestrictionsIsNotFound(): void
  {
    $secret = $this->page('Hidden', 'secret');
    $token = $this->csrfToken();

    $this->client->request('GET', "/austral-admin/pages/{$secret->getId()}/edit");
    self::assertResponseStatusCodeSame(404);
    $this->client->request('POST', "/austral-admin/pages/{$secret->getId()}/delete", ['_token' => $token]);
    self::assertResponseStatusCodeSame(404);
    $this->client->request('POST', "/austral-admin/pages/{$secret->getId()}/toggle/isPublished?value=1", ['_token' => $token]);
    self::assertResponseStatusCodeSame(404);
    self::assertNotNull($this->reload($secret));
  }

  public function testDeleteNeedsAPostWithTheCsrfToken(): void
  {
    $page = $this->page('Alpha');

    $this->client->request('GET', "/austral-admin/pages/{$page->getId()}/delete");
    self::assertResponseStatusCodeSame(405);
    $this->client->request('POST', "/austral-admin/pages/{$page->getId()}/delete");
    self::assertResponseStatusCodeSame(403);
    $this->client->request('POST', "/austral-admin/pages/{$page->getId()}/delete", ['_token' => 'invalid']);
    self::assertResponseStatusCodeSame(403);
    self::assertNotNull($this->reload($page));

    $this->client->request('POST', "/austral-admin/pages/{$page->getId()}/delete", ['_token' => $this->csrfToken()]);
    self::assertResponseRedirects('/austral-admin/pages');
    self::assertNull($this->reload($page));
  }

  public function testDuplicate(): void
  {
    $page = $this->page('Alpha');
    $this->client->request('POST', "/austral-admin/pages/{$page->getId()}/duplicate", ['_token' => $this->csrfToken()]);

    self::assertResponseRedirects();
    $copy = $this->doctrine()->getRepository(Page::class)->findOneBy(['name' => 'Alpha (copy)']);
    self::assertInstanceOf(Page::class, $copy, 'The copy is changed by the event of PageAdmin.');
    self::assertNotSame($page->getId(), $copy->getId());
    self::assertSame("/austral-admin/pages/{$copy->getId()}/edit", $this->client->getResponse()->headers->get('Location'));
  }

  public function testToggleChangesADeclaredColumnToOneOfItsValues(): void
  {
    $page = $this->page('Alpha');
    $token = $this->csrfToken();

    $this->client->request('POST', "/austral-admin/pages/{$page->getId()}/toggle/isPublished?value=1", ['_token' => $token]);
    self::assertResponseRedirects('/austral-admin/pages');
    self::assertTrue($this->reload($page)?->getIsPublished());

    $this->client->request('POST', "/austral-admin/pages/{$page->getId()}/toggle/status?value=online", ['_token' => $token], [], ['HTTP_ACCEPT' => 'application/json']);
    self::assertResponseIsSuccessful();
    self::assertSame(['status' => 'changed', 'id' => $page->getId(), 'field' => 'status', 'value' => 'online'], json_decode((string) $this->client->getResponse()->getContent(), true));
    self::assertSame(Page::STATUS_ONLINE, $this->reload($page)?->getStatus());
  }

  public function testToggleRefusesTheOtherColumnsAndValues(): void
  {
    $page = $this->page('Alpha');
    $token = $this->csrfToken();
    $id = $page->getId();

    $this->client->request('POST', "/austral-admin/pages/{$id}/toggle/status?value=deleted", ['_token' => $token]);
    self::assertResponseStatusCodeSame(400, 'Not a value of the column.');
    $this->client->request('POST', "/austral-admin/pages/{$id}/toggle/isPublished?value=2", ['_token' => $token]);
    self::assertResponseStatusCodeSame(400, 'Not a value of the switch.');
    $this->client->request('POST', "/austral-admin/pages/{$id}/toggle/category?value=secret", ['_token' => $token]);
    self::assertResponseStatusCodeSame(400, 'Not a switch or choices column.');
    $this->client->request('POST', "/austral-admin/pages/{$id}/toggle/display?value=online", ['_token' => $token]);
    self::assertResponseStatusCodeSame(400, 'A choices column without url is displayed only.');
    $this->client->request('POST', "/austral-admin/pages/{$id}/toggle/name?value=x", ['_token' => $token]);
    self::assertResponseStatusCodeSame(400, 'Not a column.');
    $this->client->request('POST', "/austral-admin/pages/{$id}/toggle/isPublished?value=1");
    self::assertResponseStatusCodeSame(403, 'No CSRF token.');

    $page = $this->reload($page);
    self::assertInstanceOf(Page::class, $page);
    self::assertSame('news', $page->getCategory());
    self::assertSame(Page::STATUS_DRAFT, $page->getStatus());
    self::assertFalse($page->getIsPublished());
  }

  public function testTheListOfASortableModuleHasHandlesAndTheFormOfTheNewOrder(): void
  {
    $alpha = $this->page('Alpha', position: 1);
    $beta = $this->page('Beta', position: 2);

    $crawler = $this->client->request('GET', '/austral-admin/pages');
    self::assertResponseIsSuccessful();
    $tbody = $crawler->filter('tbody[data-sortable]');
    self::assertCount(1, $tbody, 'The rows are sortable (body_attr of list-bundle, component sortable of design-bundle).');
    self::assertSame('.austral-list-sort-handle', $tbody->attr('data-sortable-handle'));
    self::assertSame('#austral-admin-sort', $tbody->attr('data-sortable-form'));
    self::assertStringContainsString('austral-list-sort', (string) $crawler->filter('thead th')->first()->attr('class'), 'The column of the handles is the first one.');
    self::assertSame('Order', trim($crawler->filter('thead th')->first()->text()));
    self::assertSame(
      [(string) $alpha->getId(), (string) $beta->getId()],
      $crawler->filter('tbody .austral-list-sort-handle[data-reload-trigger-ignore]')->each(static fn ($handle): string => (string) $handle->attr('data-sortable-id')),
      'A handle by row, with the id of its entity.',
    );
    $form = $crawler->filter('form#austral-admin-sort[method="post"][action="/austral-admin/pages/sort"][data-reload-trigger]');
    self::assertCount(1, $form, 'The form of the new order, sent by the component sortable.');
    self::assertCount(1, $form->filter('input[name="_token"]'));

    $this->client->request('GET', '/austral-admin/pages/export.csv');
    self::assertResponseIsSuccessful();
    self::assertStringNotContainsString('Order', (string) $this->client->getInternalResponse()->getContent(), 'No column of the handles in the export.');
  }

  public function testSortGivesThePositionsAgainInTheNewOrder(): void
  {
    $a = $this->page('A', position: 10);
    $b = $this->page('B', position: 20);
    $c = $this->page('C', position: 30);
    $secret = $this->page('S', 'secret', 40);

    $this->client->request('POST', '/austral-admin/pages/sort', ['_token' => $this->csrfToken(), 'ids' => [$c->getId(), $a->getId(), $b->getId()]], [], ['HTTP_X-Requested-With' => 'XMLHttpRequest']);
    self::assertResponseIsSuccessful();
    self::assertSame(1, $this->reload($c)?->getPosition(), 'Renumbered 1, 2, 3 in the new order.');
    self::assertSame(2, $this->reload($a)?->getPosition());
    self::assertSame(3, $this->reload($b)?->getPosition());

    $this->client->request('POST', '/austral-admin/pages/sort', ['_token' => $this->csrfToken(), 'ids' => [$secret->getId(), $a->getId()]]);
    self::assertResponseStatusCodeSame(400, 'An entity outside the module cannot be sorted.');
    self::assertSame(40, $this->reload($secret)?->getPosition());
  }

  public function testSortMakesEqualPositionsDistinct(): void
  {
    // Created with the default position and never sorted: the same position
    $a = $this->page('A', position: 1);
    $b = $this->page('B', position: 1);
    $c = $this->page('C', position: 1);

    $this->client->request('POST', '/austral-admin/pages/sort', ['_token' => $this->csrfToken(), 'ids' => [$c->getId(), $a->getId(), $b->getId()]], [], ['HTTP_X-Requested-With' => 'XMLHttpRequest']);
    self::assertResponseIsSuccessful();
    self::assertSame(1, $this->reload($c)?->getPosition());
    self::assertSame(2, $this->reload($a)?->getPosition());
    self::assertSame(3, $this->reload($b)?->getPosition());
  }

  public function testSortOfAPartKeepsItsPlaceAndRenumbersEverything(): void
  {
    $a = $this->page('A', position: 1);
    $b = $this->page('B', position: 2);
    $c = $this->page('C', position: 2);
    $d = $this->page('D', position: 7);

    // The rows of one page: B and C, swapped
    $this->client->request('POST', '/austral-admin/pages/sort', ['_token' => $this->csrfToken(), 'ids' => [$c->getId(), $b->getId()]], [], ['HTTP_X-Requested-With' => 'XMLHttpRequest']);
    self::assertResponseIsSuccessful();
    self::assertSame(
      ['A' => 1, 'C' => 2, 'B' => 3, 'D' => 4],
      ['A' => $this->reload($a)?->getPosition(), 'C' => $this->reload($c)?->getPosition(), 'B' => $this->reload($b)?->getPosition(), 'D' => $this->reload($d)?->getPosition()],
      'C and B take the places of B and C, every position is distinct and follows the previous one.',
    );
  }

  public function testTruncateDeletesTheEntitiesOfTheModuleOnly(): void
  {
    for ($i = 0; $i < 5; ++$i)
    {
      $this->page("Page {$i}");
    }
    $secret = $this->page('Hidden', 'secret');

    $this->client->request('POST', '/austral-admin/pages/delete-all', ['_token' => $this->csrfToken()]);
    self::assertResponseRedirects('/austral-admin/pages');
    self::assertSame(1, $this->doctrine()->getRepository(Page::class)->count([]));
    self::assertNotNull($this->reload($secret));
  }

  public function testTruncateDoesNotDeleteTheEntitiesCreatedMeanwhile(): void
  {
    $this->page('Page');
    $created = 0;
    $dispatcher = static::getContainer()->get('event_dispatcher');
    self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);
    $dispatcher->addListener(AdminEvents::DELETE_AFTER, function () use (&$created): void {
      // The limit stops the test when the action never ends
      if ($created < 10)
      {
        $this->page('Created '.++$created);
      }
    });

    $this->client->request('POST', '/austral-admin/pages/delete-all', ['_token' => $this->csrfToken()]);
    self::assertResponseRedirects('/austral-admin/pages');
    self::assertSame(1, $created, 'The entity created by the deletion is not deleted in turn.');
    self::assertSame(1, $this->doctrine()->getRepository(Page::class)->count([]));
  }

  public function testExportCsvAndJson(): void
  {
    $this->page('Alpha', position: 1);
    $this->page('=HYPERLINK("http://evil")', position: 2);
    $this->page('Hidden', 'secret');

    $this->client->request('GET', '/austral-admin/pages/export.csv');
    self::assertResponseIsSuccessful();
    self::assertStringStartsWith('text/csv', (string) $this->client->getResponse()->headers->get('Content-Type'));
    self::assertStringContainsString('attachment; filename=pages-', (string) $this->client->getResponse()->headers->get('Content-Disposition'));
    $csv = $this->client->getInternalResponse()->getContent();
    $lines = array_values(array_filter(explode("\n", substr($csv, 3))));
    self::assertCount(3, $lines, 'Header and the two entities of the module, without pagination.');
    self::assertStringContainsString('Alpha', $lines[1]);
    self::assertStringContainsString("'=HYPERLINK", $lines[2], 'A formula is neutralized.');
    self::assertStringNotContainsString('Hidden', $csv);

    $this->client->request('GET', '/austral-admin/pages/export.json');
    self::assertResponseIsSuccessful();
    $json = json_decode($this->client->getInternalResponse()->getContent(), true);
    self::assertIsArray($json);
    self::assertCount(2, $json);
    self::assertSame('Alpha', $json[0]['name']);
    self::assertSame('news', $json[0]['category']);

    $this->client->request('GET', '/austral-admin/pages/export.xlsx');
    self::assertResponseIsSuccessful();
    self::assertStringStartsWith('PK', $this->client->getInternalResponse()->getContent());

    $this->client->request('GET', '/austral-admin/pages/export.pdf');
    self::assertResponseStatusCodeSame(404);
  }

  public function testExtraAction(): void
  {
    $page = $this->page('Alpha');

    $this->client->request('GET', "/austral-admin/pages/{$page->getId()}/publish");
    self::assertResponseRedirects('/austral-admin/pages', 302, 'Without response nor template, back to the list.');
    $this->client->request('POST', "/austral-admin/pages/{$page->getId()}/publish");
    self::assertResponseStatusCodeSame(403, 'A POST needs the CSRF token.');
    $this->client->request('POST', "/austral-admin/pages/{$page->getId()}/publish", ['_token' => $this->csrfToken()]);
    self::assertResponseRedirects('/published');
    self::assertTrue($this->reload($page)?->getIsPublished());
  }
}
