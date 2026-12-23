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

use Austral\AdminBundle\Tests\Fixtures\Entity\Group;
use Austral\AdminBundle\Tests\Fixtures\Entity\Role;
use Austral\SecurityBundle\Entity\Interfaces\UserInterface;

/**
 * The editor has the roles ROLE_PAGES (list) and ROLE_PAGES_CHANGE (toggle) only: the roles of the 3.1.
 */
final class RightsTest extends AdminWebTestCase
{
  protected static function editorRoles(): array
  {
    return ['ROLE_PAGES', 'ROLE_PAGES_CHANGE'];
  }

  public function testAnonymousGoesToTheLogin(): void
  {
    $this->client->request('GET', '/austral-admin/pages');
    self::assertResponseRedirects('/austral-admin/login');
  }

  public function testAUserWithoutAdminAccessIsDenied(): void
  {
    $this->client->loginUser($this->user('member', 'user'), 'austral_admin');
    $this->client->request('GET', '/austral-admin/');
    self::assertResponseStatusCodeSame(403);
  }

  public function testTheEditorSeesOnlyTheGrantedActions(): void
  {
    $page = $this->page('Alpha');
    $this->login('editor');

    $crawler = $this->client->request('GET', '/austral-admin/pages');
    self::assertResponseIsSuccessful();
    self::assertCount(0, $crawler->filter('a[href="/austral-admin/pages/new"]'));
    self::assertCount(0, $crawler->filter('form[action$="/delete"], [data-confirm-url$="/delete"]'));
    self::assertCount(0, $crawler->filter('a[href$="/edit"]'));
    self::assertCount(1, $crawler->filter('form[action*="/toggle/isPublished"]'), 'ROLE_PAGES_CHANGE gives the switches.');
    self::assertNull($crawler->filter('tbody tr')->first()->attr('data-url'), 'No edit link on the row.');
    self::assertCount(0, $crawler->filter('tbody[data-sortable], .austral-list-sort-handle, form#austral-admin-sort'), 'Sorting needs the right to edit.');

    $token = $this->csrfToken();
    $this->client->request('GET', '/austral-admin/pages/new');
    self::assertResponseStatusCodeSame(403);
    $this->client->request('GET', "/austral-admin/pages/{$page->getId()}/edit");
    self::assertResponseStatusCodeSame(403);
    $this->client->request('POST', "/austral-admin/pages/{$page->getId()}/delete", ['_token' => $token]);
    self::assertResponseStatusCodeSame(403);
    $this->client->request('GET', '/austral-admin/pages/export.csv');
    self::assertResponseStatusCodeSame(403);
    $this->client->request('POST', "/austral-admin/pages/{$page->getId()}/toggle/isPublished?value=1", ['_token' => $token]);
    self::assertResponseRedirects();
    self::assertTrue($this->reload($page)?->getIsPublished());
  }

  public function testTheEditorDoesNotOpenTheOtherModules(): void
  {
    $this->login('editor');

    $crawler = $this->client->request('GET', '/austral-admin/');
    self::assertResponseIsSuccessful();
    $navigation = $crawler->filter('#austral-admin-header')->text();
    self::assertStringContainsString('pages', $crawler->filter('#austral-admin-header a[href="/austral-admin/pages"]')->attr('href') ?? '');
    self::assertCount(0, $crawler->filter('#austral-admin-header a[href="/austral-admin/articles"]'));
    self::assertCount(0, $crawler->filter('#austral-admin-header a[href="/austral-admin/library"]'));
    self::assertNotSame('', $navigation);

    foreach (['/austral-admin/articles', '/austral-admin/articles/news', '/austral-admin/library', '/austral-admin/library/books', '/austral-admin/report', '/austral-admin/status-configuration'] as $url)
    {
      $this->client->request('GET', $url);
      self::assertResponseStatusCodeSame(403, $url);
    }
  }

  public function testAContainerWithOneGrantedChildGoesToIt(): void
  {
    $user = $this->user('librarian', UserInterface::USER_TYPE_ADMIN);
    $group = new Group();
    $group->setName('Librarians')->setKeyname('librarians');
    $role = new Role();
    $role->setRole('ROLE_LIBRARY_BOOKS')->setName('ROLE_LIBRARY_BOOKS');
    $this->doctrine()->persist($role);
    $group->addRole($role);
    $this->doctrine()->persist($group);
    $user->addGroup($group);
    $this->doctrine()->flush();
    $this->login('librarian');

    $this->client->request('GET', '/austral-admin/library');
    self::assertResponseRedirects('/austral-admin/library/books', 302, 'One child granted out of two: the container opens it.');
    $this->client->request('GET', '/austral-admin/library/authors');
    self::assertResponseStatusCodeSame(403);
  }

  public function testMyAccountNeedsNoRole(): void
  {
    $this->login('editor');
    $crawler = $this->client->request('GET', '/austral-admin/me');
    self::assertResponseIsSuccessful('Every user of the admin has his account.');
    $editor = $this->findUser('editor');
    self::assertSame('editor', $crawler->filter('[name="form[username]"]')->attr('value'));
    $this->client->request('GET', '/austral-admin/account');
    self::assertResponseStatusCodeSame(403, 'The routes of the module need its roles.');
    $this->client->request('GET', "/austral-admin/account/{$editor->getId()}/edit");
    self::assertResponseStatusCodeSame(403);
  }

  public function testRootOpensEverything(): void
  {
    $this->login('root');

    foreach (['/austral-admin/', '/austral-admin/pages', '/austral-admin/articles', '/austral-admin/library', '/austral-admin/library/books', '/austral-admin/report', '/austral-admin/status-configuration', '/austral-admin/me'] as $url)
    {
      $this->client->request('GET', $url);
      self::assertResponseIsSuccessful($url);
    }
  }
}
