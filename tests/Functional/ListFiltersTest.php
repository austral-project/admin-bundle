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

use Austral\AdminBundle\Tests\Fixtures\Admin\SectionsFilterAdmin;
use Austral\AdminBundle\Tests\Fixtures\Admin\TreeAdmin;

/**
 * The filters of a list in a column on the right (Austral:Aside docked #austral-admin-filters), as the column of a
 * form: one form by group, rendered once (no modal); in the bar of a section, its active values and the button that
 * opens the column below 1440px. Several groups: a collapsible card by group, the default group first. No filter: no
 * column.
 */
final class ListFiltersTest extends AdminWebTestCase
{
  /**
   * @return array<string, mixed>
   */
  protected static function adminConfig(): array
  {
    $module = static fn (string $name, string $class, int $position): array => [
      'name' => $name,
      'class' => $class,
      'entity_manager' => 'test.entity_manager.page',
      'navigation' => ['position' => $position],
    ];

    return ['modules' => [
      'sections' => $module('Sections', SectionsFilterAdmin::class, 33),
      'tree' => $module('Tree', TreeAdmin::class, 34),
    ]];
  }

  protected function setUp(): void
  {
    parent::setUp();
    $this->login('root');
  }

  public function testTheFiltersOfTheListAreInADockedColumn(): void
  {
    $this->page('Alpha');

    $crawler = $this->client->request('GET', '/austral-admin/pages');
    self::assertResponseIsSuccessful();

    $aside = $crawler->filter('.austral-admin-list > section#austral-admin-filters[data-aside]');
    self::assertCount(1, $aside, 'The column, next to the sections.');
    self::assertSame('aside-container right docked austral-admin-list-aside', $aside->attr('class'));
    self::assertNull($aside->attr('role'), 'A column of the page: aside.js gives the role dialog below 1440px.');
    self::assertCount(1, $crawler->filter('.austral-admin-list > .austral-admin-list-main .austral-admin-section'));

    $form = $aside->filter('form.austral-filter-form');
    self::assertCount(1, $form, 'One group: its form directly in the column.');
    self::assertSame('get', strtolower((string) $form->attr('method')));
    self::assertCount(1, $form->filter('input[name="filters[default][search]"]'));
    self::assertCount(0, $aside->filter('.card-area'), 'One group: no card.');
    self::assertCount(0, $aside->filter('.austral-filter-title'), 'The title of the column only.');
    self::assertCount(1, $crawler->filter('form.austral-filter-form'), 'The form is rendered once.');
    self::assertCount(0, $crawler->filter('.austral-filter-modal'), 'No modal of the filters.');

    $open = $crawler->filter('.austral-admin-section-bar button.austral-admin-filters-open');
    self::assertCount(1, $open);
    self::assertSame('#austral-admin-filters', $open->attr('data-aside-container'));
    self::assertCount(0, $crawler->filter('.austral-admin-section-bar .austral-filter-active'), 'No active value.');
  }

  public function testTheActiveValuesAreInTheBarOfTheSection(): void
  {
    $this->page('Alpha');
    $this->page('Beta');

    $crawler = $this->client->request('GET', '/austral-admin/pages?filters[default][search]=alp');
    self::assertResponseIsSuccessful();

    self::assertCount(1, $crawler->filter('tbody tr'));
    self::assertCount(1, $crawler->filter('.austral-admin-section-bar .austral-filter-active .austral-filter-active-item'));
    self::assertStringContainsString('(1)', $crawler->filter('.austral-admin-section-bar button.austral-admin-filters-open')->text(), 'The number of active values.');
    self::assertCount(1, $crawler->filter('#austral-admin-filters .austral-filter-clear'), 'A value: the group can be cleared.');
  }

  public function testSeveralGroupsAreCardsDefaultFirst(): void
  {
    $this->page('Alpha');

    $crawler = $this->client->request('GET', '/austral-admin/sections?filters[archive][search]=alp');
    self::assertResponseIsSuccessful();

    $cards = $crawler->filter('#austral-admin-filters .card-area.austral-admin-filters-group');
    self::assertCount(2, $cards);
    self::assertSame(['austral-admin-filters-default', 'austral-admin-filters-archive'], $cards->each(static fn ($card): ?string => $card->attr('id')));
    self::assertStringContainsString('is-open', (string) $cards->eq(0)->attr('class'), 'The default group is open.');
    self::assertStringContainsString('is-open', (string) $cards->eq(1)->attr('class'), 'A group with a value is open.');
    self::assertSame(SectionsFilterAdmin::ARCHIVE, trim($cards->eq(1)->filter('.card-title')->text()), 'The label of its section.');
    self::assertCount(1, $cards->eq(0)->filter('form input[name="filters[default][search]"]'));
    self::assertCount(1, $cards->eq(1)->filter('form input[name="filters[archive][search]"]'));
    self::assertCount(1, $cards->eq(0)->filter('form input[type="hidden"][name="filters[archive][search]"][value="alp"]'), 'The form of a group keeps the values of the other groups.');
    self::assertCount(2, $crawler->filter('.austral-admin-section-bar button.austral-admin-filters-open'), 'A button by section with filters.');
  }

  public function testAGroupWithoutValueIsClosed(): void
  {
    $crawler = $this->client->request('GET', '/austral-admin/sections');
    self::assertResponseIsSuccessful();

    self::assertStringNotContainsString('is-open', (string) $crawler->filter('#austral-admin-filters-archive')->attr('class'));
  }

  public function testTheExportGetsTheFiltersOfTheList(): void
  {
    $this->page('Alpha');
    $this->page('Beta');

    $crawler = $this->client->request('GET', '/austral-admin/pages?page=1&filters[default][search]=alp&filters[archive][search]=bet');
    self::assertResponseIsSuccessful();
    $url = (string) $crawler->filter('a[href*="export.csv"]')->attr('href');
    parse_str((string) parse_url($url, \PHP_URL_QUERY), $query);
    self::assertSame(['filters' => ['default' => ['search' => 'alp']]], $query, 'The group read by the export, without the page.');

    $this->client->request('GET', $url);
    self::assertResponseIsSuccessful();
    $csv = $this->client->getInternalResponse()->getContent();
    self::assertStringContainsString('Alpha', $csv);
    self::assertStringNotContainsString('Beta', $csv);
  }

  public function testTheExportWithoutFilterHasNoParameter(): void
  {
    foreach (['', '?page=1', '?filters=x', '?filters[default]=x'] as $query)
    {
      $crawler = $this->client->request('GET', '/austral-admin/pages'.$query);
      self::assertResponseIsSuccessful($query);
      self::assertSame('/austral-admin/pages/export.csv', $crawler->filter('a[href*="export.csv"]')->attr('href'));
    }
  }

  public function testWithoutFiltersNoColumn(): void
  {
    $crawler = $this->client->request('GET', '/austral-admin/tree');
    self::assertResponseIsSuccessful();

    self::assertCount(0, $crawler->filter('#austral-admin-filters'));
    self::assertCount(0, $crawler->filter('.austral-admin-filters-open'));
    self::assertCount(1, $crawler->filter('.austral-admin-list > .austral-admin-list-main .austral-admin-section'), 'The list in full width.');
  }
}
