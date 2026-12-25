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
use Austral\AdminBundle\Module\ModuleRegistry;
use Austral\AdminBundle\Page\BatchAction;
use Austral\AdminBundle\Security\ModuleRoles;
use Austral\AdminBundle\Tests\Fixtures\Admin\TreeAdmin;
use Austral\AdminBundle\Tests\Fixtures\Entity\Page;
use Austral\ListBundle\Column\SwitchColumn;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The rights by object with the rule of the tests (Fixtures/Security/PageObjectRight): "Other…" is outside the queries
 * (404), "Locked…" is seen and refuses every action (403), "Kept…" is not deleted. The editor has every right on the
 * pages except ROLE_PAGES_ALL_OBJECTS, the supervisor has it too. The option is disabled on "articles".
 */
final class ObjectRightsTest extends ObjectActionsWebTestCase
{
  private const array ROLES = ['ROLE_PAGES', 'ROLE_PAGES_CREATE', 'ROLE_PAGES_EDIT', 'ROLE_PAGES_DUPLICATE', 'ROLE_PAGES_DELETE', 'ROLE_PAGES_TRUNCATE', 'ROLE_PAGES_CHANGE', 'ROLE_PAGES_DOWNLOAD', 'ROLE_PAGES_PUBLISH', 'ROLE_ARTICLES', 'ROLE_ARTICLES_EDIT', 'ROLE_TREE'];

  /**
   * {@inheritDoc}
   */
  protected static function adminConfig(): array
  {
    return [
      'object_rights' => true,
      'batch_actions' => true,
      'modules' => [
        'articles' => ['objectRights' => false],
        'tree' => ['name' => 'Tree', 'class' => TreeAdmin::class, 'entity_manager' => 'test.entity_manager.page', 'navigation' => ['position' => 30]],
      ],
    ];
  }

  /**
   * {@inheritDoc}
   */
  protected static function editorRoles(): array
  {
    return self::ROLES;
  }

  /**
   * testTheRoleOfAllTheObjects
   *
   * @return void
   */
  public function testTheRoleOfAllTheObjects(): void
  {
    $registry = static::getContainer()->get(ModuleRegistry::class);
    self::assertInstanceOf(ModuleRegistry::class, $registry);

    self::assertSame('all-objects', ModuleRoles::roles($registry->get('pages'))['ROLE_PAGES_ALL_OBJECTS'] ?? null);
    self::assertArrayNotHasKey('ROLE_ARTICLES_ALL_OBJECTS', ModuleRoles::roles($registry->get('articles')));
    self::assertArrayNotHasKey('ROLE_LIBRARY_ALL_OBJECTS', ModuleRoles::roles($registry->get('library')), 'A container has no entity.');
    self::assertArrayNotHasKey('ROLE_REPORT_ALL_OBJECTS', ModuleRoles::roles($registry->get('report')), 'Neither has a page.');
  }

  /**
   * testTheListAndTheExport
   *
   * @return void
   */
  public function testTheListAndTheExport(): void
  {
    $this->page('Alpha', position: 1);
    $this->page('Other', position: 2);
    $this->page('Locked', position: 3);
    $this->page('Kept', position: 4);

    $this->login('editor');
    self::assertSame(['Alpha', 'Locked', 'Kept'], $this->listed());
    $csv = $this->export();
    self::assertStringContainsString('Locked', $csv);
    self::assertStringNotContainsString('Other', $csv);

    foreach (['supervisor', 'root'] as $username)
    {
      $this->loginAs($username);
      self::assertSame(['Alpha', 'Other', 'Locked', 'Kept'], $this->listed(), $username);
      self::assertStringContainsString('Other', $this->export(), $username);
    }
  }

  /**
   * testTheButtonsOfTheRows
   *
   * @return void
   */
  public function testTheButtonsOfTheRows(): void
  {
    $locked = $this->page('Locked', position: 1);
    $kept = $this->page('Kept', position: 2);
    $this->login('editor');
    $crawler = $this->client->request('GET', '/austral-admin/pages');

    $rows = $crawler->filter('tbody tr');
    self::assertCount(2, $rows);
    self::assertCount(0, $rows->eq(0)->filter("[href*=\"{$locked->getId()}\"], [data-confirm-url], form, [data-url]"), 'Seen only.');
    self::assertNull($rows->eq(0)->attr('data-url'));
    self::assertCount(1, $rows->eq(1)->filter("a[href=\"/austral-admin/pages/{$kept->getId()}/edit\"]"));
    self::assertCount(1, $rows->eq(1)->filter('[data-confirm-url$="/duplicate"]'));
    self::assertCount(0, $rows->eq(1)->filter('[data-confirm-url$="/delete"]'));
    self::assertCount(1, $rows->eq(1)->filter('form[action*="/toggle/isPublished"]'));

    $crawler = $this->client->request('GET', "/austral-admin/pages/{$kept->getId()}/edit");
    self::assertResponseIsSuccessful();
    self::assertCount(0, $crawler->filter('form[action$="/delete"]'), 'The form neither.');
    self::assertCount(1, $crawler->filter('form[action$="/duplicate"], [data-confirm-url$="/duplicate"]'));
  }

  /**
   * @return iterable<string, array{string, string}>
   */
  public static function actions(): iterable
  {
    yield 'edit' => ['GET', 'edit'];
    yield 'save' => ['POST', 'edit'];
    yield 'delete' => ['POST', 'delete'];
    yield 'duplicate' => ['POST', 'duplicate'];
    yield 'toggle' => ['POST', 'toggle/isPublished?value=1'];
    yield 'extra action' => ['GET', 'publish'];
    yield 'extra action in POST' => ['POST', 'publish'];
  }

  /**
   * testAnActionOnOneEntity
   *
   * @param string $method
   * @param string $action
   *
   * @return void
   */
  #[DataProvider('actions')]
  public function testAnActionOnOneEntity(string $method, string $action): void
  {
    $other = $this->page('Other');
    $locked = $this->page('Locked');
    $this->login('editor');
    $token = $this->csrfToken();

    $this->client->request($method, "/austral-admin/pages/{$other->getId()}/{$action}", ['_token' => $token]);
    self::assertResponseStatusCodeSame(404, 'The entity of somebody else does not exist.');
    $this->client->request($method, "/austral-admin/pages/{$locked->getId()}/{$action}", ['_token' => $token]);
    self::assertResponseStatusCodeSame(403, 'Seen, the action is refused by the rule.');
    self::assertSame(['Locked', 'Other'], $this->names());
    self::assertFalse($this->reload($locked)?->getIsPublished());

    foreach (['supervisor', 'root'] as $username)
    {
      $this->loginAs($username);
      $page = $this->page('Other');
      $this->client->request($method, "/austral-admin/pages/{$page->getId()}/{$action}", ['_token' => $this->csrfToken()]);
      self::assertLessThan(400, $this->client->getResponse()->getStatusCode(), "{$username}: no rule.");
    }
  }

  /**
   * testTheSortNeedsAllTheObjects
   *
   * @return void
   */
  public function testTheSortNeedsAllTheObjects(): void
  {
    $alpha = $this->page('Alpha', position: 1);
    $other = $this->page('Other', position: 2);
    $order = ['ids' => [$other->getId(), $alpha->getId()]];

    $this->login('editor');
    $crawler = $this->client->request('GET', '/austral-admin/pages');
    self::assertCount(0, $crawler->filter('#austral-admin-sort, tbody[data-sortable], .austral-list-sort-handle'));
    $this->send('/austral-admin/pages/sort', $order);
    self::assertResponseStatusCodeSame(403);
    self::assertSame(1, $this->reload($alpha)?->getPosition());

    $this->loginAs('supervisor');
    $crawler = $this->client->request('GET', '/austral-admin/pages');
    self::assertCount(1, $crawler->filter('#austral-admin-sort'));
    $this->send('/austral-admin/pages/sort', $order, self::JSON);
    self::assertResponseIsSuccessful();
    self::assertSame(2, $this->reload($alpha)?->getPosition());
  }

  /**
   * testTheBatchActions
   *
   * @return void
   */
  public function testTheBatchActions(): void
  {
    $ids = [];
    foreach (['Alpha', 'Other', 'Locked', 'Kept'] as $name)
    {
      $ids[$name] = $this->page($name)->getId();
    }
    $this->login('editor');

    $this->send('/austral-admin/pages/batch', ['action' => 'change.status', 'value' => 'online', 'ids' => array_values($ids)], self::JSON);
    self::assertSame(['status' => 'processed', 'action' => 'change.status', 'count' => 2, 'skipped' => 2], $this->json());
    $online = array_map(static fn (Page $page): string => $page->getName(), $this->doctrine()->getRepository(Page::class)->findBy(['status' => 'online'], ['name' => 'ASC']));
    self::assertSame(['Alpha', 'Kept'], $online);

    $this->send('/austral-admin/pages/batch', ['action' => 'delete', 'ids' => array_values($ids)], self::JSON);
    self::assertSame(['status' => 'processed', 'action' => 'delete', 'count' => 1, 'skipped' => 3], $this->json());
    self::assertSame(['Kept', 'Locked', 'Other'], $this->names());

    $this->loginAs('supervisor');
    $this->send('/austral-admin/pages/batch', ['action' => 'delete', 'ids' => array_values($ids)], self::JSON);
    self::assertSame(3, $this->json()['count']);
    self::assertSame([], $this->names());
  }

  /**
   * testTheRulesApplyToTheActionsOfAnAdmin
   * A batch action and a column granted by the Admin for every entity: the rules still refuse.
   *
   * @return void
   */
  public function testTheRulesApplyToTheActionsOfAnAdmin(): void
  {
    $this->listen(AdminEvents::LIST_CONFIGURE, static function (ListAdminEvent $event): void {
      $event->addBatchAction(new BatchAction('archive', ['granted' => true, 'handler' => static function (BatchAdminEvent $event): void {
        foreach ($event->getObjects() as $page)
        {
          \assert($page instanceof Page);
          $page->setCategory('archive');
        }
      }]));
      $event->getMapper()->add(new SwitchColumn('flag', ['property_path' => 'isPublished', 'granted' => static fn (): bool => true] + $event->toggle('flag')));
    });
    $alpha = $this->page('Alpha');
    $locked = $this->page('Locked');
    $this->login('editor');

    $this->send('/austral-admin/pages/batch', ['action' => 'archive', 'ids' => [$alpha->getId(), $locked->getId()]], self::JSON);
    self::assertSame(['status' => 'processed', 'action' => 'archive', 'count' => 1, 'skipped' => 1], $this->json());
    self::assertSame('archive', $this->reload($alpha)?->getCategory());
    self::assertSame('news', $this->reload($locked)?->getCategory());

    $this->send("/austral-admin/pages/{$alpha->getId()}/toggle/flag?value=1");
    self::assertResponseRedirects();
    $this->send("/austral-admin/pages/{$locked->getId()}/toggle/flag?value=1");
    self::assertResponseStatusCodeSame(403);
    self::assertFalse($this->reload($locked)?->getIsPublished());
  }

  /**
   * testTheDeletionOfAll
   *
   * @return void
   */
  public function testTheDeletionOfAll(): void
  {
    foreach (['Alpha', 'Beta', 'Other', 'Locked', 'Kept'] as $name)
    {
      $this->page($name);
    }
    $this->login('editor');

    $this->send('/austral-admin/pages/delete-all', server: self::JSON);
    self::assertSame(['status' => 'truncated', 'count' => 2, 'refused' => 2], $this->json(), 'The entities of the others are not counted.');
    self::assertSame(['Kept', 'Locked', 'Other'], $this->names());
  }

  /**
   * testTheCreationAndTheDuplication
   *
   * @return void
   */
  public function testTheCreationAndTheDuplication(): void
  {
    $kept = $this->page('Kept');
    $this->login('editor');

    $crawler = $this->client->request('GET', '/austral-admin/pages/new');
    self::assertResponseIsSuccessful();
    $this->client->submit($crawler->filter('form[name="form"]')->form(['form[name]' => 'Other created']));
    self::assertResponseRedirects('/austral-admin/pages', 302, 'The user cannot edit the entity created: back to the list.');

    $this->send("/austral-admin/pages/{$kept->getId()}/duplicate");
    self::assertResponseRedirects();
    self::assertStringEndsWith('/edit', (string) $this->client->getResponse()->headers->get('Location'));
    self::assertSame(['Kept', 'Kept (copy)', 'Other created'], $this->names());
  }

  /**
   * testTheChildrenOfATree
   *
   * @return void
   */
  public function testTheChildrenOfATree(): void
  {
    $this->page('Parent', TreeAdmin::CATEGORY);
    $this->page('Child', 'Parent');
    $this->page('Other child', 'Parent');

    $this->login('editor');
    $text = $this->client->request('GET', '/austral-admin/tree')->filter('main')->text();
    self::assertResponseIsSuccessful();
    self::assertStringContainsString('Child', $text);
    self::assertStringNotContainsString('Other child', $text, 'The children do not come from the restricted query.');

    $this->login('root');
    self::assertStringContainsString('Other child', $this->client->request('GET', '/austral-admin/tree')->filter('main')->text());
  }

  /**
   * testAModuleWithoutTheOption
   *
   * @return void
   */
  public function testAModuleWithoutTheOption(): void
  {
    $other = $this->page('Other');
    $this->login('editor');

    $crawler = $this->client->request('GET', '/austral-admin/articles/news');
    self::assertStringContainsString('Other', $crawler->filter('tbody')->text());
    $this->client->request('GET', "/austral-admin/articles/news/{$other->getId()}/edit");
    self::assertResponseIsSuccessful();
  }

  /**
   * testMyAccountNeedsNoRightByObject
   * The rule of the tests refuses the users: "my account" leaves the default value of the option out.
   *
   * @return void
   */
  public function testMyAccountNeedsNoRightByObject(): void
  {
    $this->login('editor');
    $crawler = $this->client->request('GET', '/austral-admin/me');
    self::assertResponseIsSuccessful();
    $this->client->submit($crawler->filter('form[name="form"]')->form(['form[firstname]' => 'Jane']));
    self::assertResponseRedirects();
    $this->doctrine()->clear();
    self::assertSame('Jane', $this->findUser('editor')->getFirstname());
  }

  /**
   * loginAs
   * The supervisor: the editor with the role that sees all the objects.
   *
   * @param string $username "supervisor" or an existing user
   *
   * @return void
   */
  private function loginAs(string $username): void
  {
    if ('supervisor' === $username)
    {
      $this->userWithRoles($username, [...self::ROLES, 'ROLE_PAGES_ALL_OBJECTS']);
    }
    $this->login($username);
  }

  /**
   * listed
   *
   * @return list<string> The names of the pages of the list (two by page)
   */
  private function listed(): array
  {
    $names = [];
    foreach ([1, 2] as $page)
    {
      $rows = $this->client->request('GET', "/austral-admin/pages?page={$page}")->filter('tbody tr');
      self::assertResponseIsSuccessful();
      foreach ($rows as $row)
      {
        self::assertSame(1, preg_match('/Alpha|Other|Locked|Kept/', $row->textContent, $match));
        $names[] = $match[0];
      }
    }

    return $names;
  }

  /**
   * export
   *
   * @return string
   */
  private function export(): string
  {
    $this->client->request('GET', '/austral-admin/pages/export.csv');
    self::assertResponseIsSuccessful();

    return $this->client->getInternalResponse()->getContent();
  }
}
