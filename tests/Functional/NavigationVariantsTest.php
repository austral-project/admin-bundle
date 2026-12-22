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

use Austral\AdminBundle\Tests\Fixtures\Variant\AgendaVariantProvider;

/**
 * The variants of a NavigationVariantProviderInterface (the module "agenda", as the domains) in the menu of the admin:
 * one item by variant under the module, the item of the variant of the page current; not for the other providers
 * (the categories of "articles") nor with one variant only.
 */
final class NavigationVariantsTest extends AdminWebTestCase
{
  protected function setUp(): void
  {
    parent::setUp();
    $this->login('root');
  }

  protected function tearDown(): void
  {
    AgendaVariantProvider::$sites = ['site-a' => 'Site A', 'site-b' => 'Site B'];
    AgendaVariantProvider::$modules = [];
    parent::tearDown();
  }

  public function testTheVariantsAreInTheSubMenuOfTheModule(): void
  {
    $crawler = $this->client->request('GET', '/austral-admin/pages');
    self::assertResponseIsSuccessful();
    $navigation = $crawler->filter('#austral-admin-header');

    $links = $navigation->filter('#sub-menu-agenda a')->each(static fn ($link): string => (string) $link->attr('href'));
    self::assertSame(['/austral-admin/agenda/site-a', '/austral-admin/agenda/site-b'], $links);
    self::assertStringContainsString('Site B', $navigation->filter('#sub-menu-agenda')->text());
    self::assertCount(0, $navigation->filter('#sub-menu-articles'), 'The categories are not in the menu.');
    self::assertCount(0, $navigation->filter('#sub-menu-agenda.open'), 'Closed on another module.');
    foreach (AgendaVariantProvider::$modules as $module)
    {
      self::assertFalse($module->hasAdmin(), 'The menu creates no Admin.');
    }
  }

  public function testTheVariantOfThePageIsCurrent(): void
  {
    $crawler = $this->client->request('GET', '/austral-admin/agenda/site-b');
    self::assertResponseIsSuccessful();
    $navigation = $crawler->filter('#austral-admin-header');

    self::assertSame(['/austral-admin/agenda/site-b'], $navigation->filter('a[aria-current="page"]')->each(static fn ($link): string => (string) $link->attr('href')));
    self::assertCount(1, $navigation->filter('li.is-open > .item a[href="/austral-admin/agenda"]'), 'The module is open.');
    self::assertCount(1, $navigation->filter('#sub-menu-agenda.open'));
  }

  public function testNoSubMenuWithOneVariant(): void
  {
    AgendaVariantProvider::$sites = ['site-a' => 'Site A'];

    $crawler = $this->client->request('GET', '/austral-admin/pages');
    self::assertResponseIsSuccessful();

    self::assertCount(0, $crawler->filter('#austral-admin-header #sub-menu-agenda'));
    self::assertCount(1, $crawler->filter('#austral-admin-header a[href="/austral-admin/agenda"]'));
  }
}
