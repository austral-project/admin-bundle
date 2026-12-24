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

use Austral\AdminBundle\Tests\Fixtures\Entity\Role;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Dashboard, container module, configuration page, command austral:admin:roles.
 */
final class PagesTest extends AdminWebTestCase
{
  public function testTheDashboardShowsTheModulesOfTheUser(): void
  {
    $this->login('root');
    $crawler = $this->client->request('GET', '/austral-admin/');

    self::assertResponseIsSuccessful();
    $tiles = $crawler->filter('.austral-admin-dashboard-block--modules a')->each(static fn ($link): string => (string) $link->attr('href'));
    // The modules of the test application, by tile position (articles: -1), then in navigation order (the bridges of
    // other bundles can add theirs).
    $tiles = array_values(array_intersect($tiles, ['/austral-admin/pages', '/austral-admin/articles', '/austral-admin/library', '/austral-admin/agenda', '/austral-admin/report', '/austral-admin/status-configuration']));
    self::assertSame(['/austral-admin/articles', '/austral-admin/pages', '/austral-admin/library', '/austral-admin/report', '/austral-admin/status-configuration'], $tiles, 'The tile of the agenda is disabled (tile.enabled).');
    self::assertCount(1, $crawler->filter('#austral-admin-header a[href="/austral-admin/agenda"]'), 'The agenda stays in the navigation.');
  }

  public function testTheDashboardShowsTheValuesOfTheBundles(): void
  {
    $this->login('root');
    $crawler = $this->client->request('GET', '/austral-admin/');

    self::assertResponseIsSuccessful();
    $grid = $crawler->filter('.austral-admin-dashboard-grid');
    self::assertCount(1, $grid);
    self::assertSame(['tile tile--color-5 tile--authors', 'tile tile--color-4 tile--books'], $grid->filter('.austral-admin-dashboard-block--tiles li')->each(static fn ($tile): string => (string) $tile->attr('class')), 'By position.');
    self::assertSame('0', $grid->filter('.tile--authors .tile-info .tile-value')->text(), 'Without url: a tile of information.');
    self::assertSame('/austral-admin/library/books', $grid->filter('.tile--books a')->attr('href'));
    self::assertSame('Books <b>', $grid->filter('.tile--books .tile-title')->text(), 'Escaped.');

    $statuses = $grid->filter('.austral-admin-dashboard-block--statuses');
    self::assertStringContainsString('HTTPS', $statuses->text(), 'The status of the admin.');
    self::assertSame('No', $statuses->filter('.status-error')->text(), 'The test client is not on HTTPS.');

    $action = $grid->filter('.austral-admin-dashboard-block--actions.austral-admin-dashboard-block--full a.austral-admin-dashboard-action--page');
    self::assertSame('/austral-admin/pages/create', $action->attr('href'));
    self::assertSame('Add a page', $action->filter('.entitled')->text());
    self::assertCount(1, $action->filter('.picto'));

    $sections = $crawler->filter('main .austral-admin-dashboard-grid, main .austral-admin-dashboard-block--modules')->each(static fn ($section): string => (string) $section->attr('class'));
    self::assertStringContainsString('austral-admin-dashboard-grid', $sections[0], 'The tiles of the modules under the values.');
  }

  public function testAContainerModuleShowsItsChildren(): void
  {
    $this->login('root');
    $crawler = $this->client->request('GET', '/austral-admin/library');

    self::assertResponseIsSuccessful();
    $tiles = $crawler->filter('main a[href^="/austral-admin/library/"]')->each(static fn ($link): string => (string) $link->attr('href'));
    self::assertSame(['/austral-admin/library/authors', '/austral-admin/library/books'], $tiles);
  }

  public function testTheNavigationSeparatesTheCurrentItemAndTheOpenOnes(): void
  {
    $this->login('root');
    $crawler = $this->client->request('GET', '/austral-admin/library/books');
    self::assertResponseIsSuccessful();
    $navigation = $crawler->filter('#austral-admin-header');

    self::assertSame(['/austral-admin/library/books'], $navigation->filter('a[aria-current="page"]')->each(static fn ($link): string => (string) $link->attr('href')));
    self::assertCount(1, $navigation->filter('li.is-open > .item a[href="/austral-admin/library"]'), 'The parent is open.');
    self::assertCount(0, $navigation->filter('li.is-current > .item a[href="/austral-admin/library"]'), 'The parent is not current.');
    self::assertCount(1, $navigation->filter('#sub-menu-library.open'));

    $crawler = $this->client->request('GET', '/austral-admin/library');
    $navigation = $crawler->filter('#austral-admin-header');
    self::assertSame(['/austral-admin/library'], $navigation->filter('a[aria-current="page"]')->each(static fn ($link): string => (string) $link->attr('href')));
    self::assertCount(1, $navigation->filter('#sub-menu-library.open'), 'A current module opens its sub menu.');

    $crawler = $this->client->request('GET', '/austral-admin/pages');
    $navigation = $crawler->filter('#austral-admin-header');
    self::assertSame(['/austral-admin/pages'], $navigation->filter('a[aria-current="page"]')->each(static fn ($link): string => (string) $link->attr('href')));
    self::assertCount(0, $navigation->filter('li.is-open'));
  }

  public function testAModuleDeclaredByAnAttribute(): void
  {
    $this->login('root');
    $crawler = $this->client->request('GET', '/austral-admin/report');

    self::assertResponseIsSuccessful();
    self::assertStringContainsString('Report of the day', $crawler->filter('main')->text());
  }

  public function testTheConfigurationPage(): void
  {
    $this->login('root');
    $crawler = $this->client->request('GET', '/austral-admin/status-configuration');

    self::assertResponseIsSuccessful();
    self::assertCount(1, $crawler->filter('.austral-admin-configuration-category .status-area.status-error'), 'No HTTPS in the tests.');
    self::assertGreaterThan(0, $crawler->filter('.austral-admin-configuration-category .details-area')->count(), 'A card by group (Austral:Details).');
    self::assertStringContainsString('HTTPS', $crawler->filter('main')->text());
  }

  public function testTheRolesCommandCreatesTheMissingRoles(): void
  {
    $application = new Application(self::$kernel ?? throw new \LogicException('No kernel.'));
    $tester = new CommandTester($application->find('austral:admin:roles'));

    $tester->execute(['--dry-run' => true]);
    self::assertStringContainsString('ROLE_LIBRARY_BOOKS_EDIT', $tester->getDisplay());
    self::assertNull($this->doctrine()->getRepository(Role::class)->findOneBy(['role' => 'ROLE_LIBRARY_BOOKS_EDIT']));

    $tester->execute([]);
    $tester->assertCommandIsSuccessful();
    $this->doctrine()->clear();
    $role = $this->doctrine()->getRepository(Role::class)->findOneBy(['role' => 'ROLE_LIBRARY_BOOKS_EDIT']);
    self::assertSame('Library / books - edit', $role?->getName(), 'The names of the ancestors: unique in the database.');
    self::assertNotNull($this->doctrine()->getRepository(Role::class)->findOneBy(['role' => 'ROLE_LIBRARY']), 'A container has its role.');
    self::assertNotNull($this->doctrine()->getRepository(Role::class)->findOneBy(['role' => 'ROLE_STATUS_CONFIGURATION']));
    self::assertNotNull($this->doctrine()->getRepository(Role::class)->findOneBy(['role' => 'ROLE_PAGES_PUBLISH']), 'Extra actions have a role.');
    self::assertNull($this->doctrine()->getRepository(Role::class)->findOneBy(['role' => 'ROLE_ARTICLES_DUPLICATE']), 'Disabled actions have none.');

    $tester->execute([]);
    self::assertStringContainsString('All the roles of the modules exist.', $tester->getDisplay());
  }
}
