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

use Austral\AdminBundle\Tests\Fixtures\Admin\TreeAdmin;
use Austral\AdminBundle\Tests\Fixtures\Admin\TreeHandlesAdmin;
use Austral\AdminBundle\Tests\Fixtures\Admin\TreeTableAdmin;
use Symfony\Component\DomCrawler\Crawler;

/**
 * A sortable module whose list has children: sortable level by level in the layout list (handles of the admin or of
 * the Admin, attributes of the sortable lists of the Admin kept), not in a table; the title and the number of elements
 * of a section.
 */
final class ListTreeTest extends AdminWebTestCase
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
      'sortable' => true,
      'navigation' => ['position' => $position],
    ];

    return ['modules' => [
      'tree' => $module('Tree', TreeAdmin::class, 30),
      'branches' => $module('Branches', TreeHandlesAdmin::class, 31),
      'treetable' => $module('Tree table', TreeTableAdmin::class, 32),
    ]];
  }

  protected function setUp(): void
  {
    parent::setUp();
    $this->login('root');
  }

  public function testATreeInTheLayoutListHasTheHandlesOfTheAdminAtEachLevel(): void
  {
    $alpha = $this->page('Alpha', TreeAdmin::CATEGORY, 1);
    $beta = $this->page('Beta', TreeAdmin::CATEGORY, 2);
    $first = $this->page('First', 'Alpha', 1);
    $second = $this->page('Second', 'Alpha', 2);

    $crawler = $this->client->request('GET', '/austral-admin/tree');
    self::assertResponseIsSuccessful();
    $root = $crawler->filter('main ol.austral-list-items[data-sortable]');
    self::assertCount(1, $root, 'The rows of the first level are sortable (body_attr of list-bundle).');
    self::assertSame('.austral-list-sort-handle', $root->attr('data-sortable-handle'));
    self::assertSame('#austral-admin-sort', $root->attr('data-sortable-form'));
    self::assertSame(
      [$alpha->getId(), $beta->getId()],
      $crawler->filter('main li.austral-list-row--depth-0 > .austral-list-row-content')->each(self::firstHandle(...)),
      'The column of the handles is the first one of each row.',
    );
    self::assertSame(
      [$first->getId(), $second->getId()],
      $crawler->filter('main li.austral-list-row--depth-1 > .austral-list-row-content')->each(self::firstHandle(...)),
      'The children have their handles too.',
    );
    self::assertCount(1, $crawler->filter('form#austral-admin-sort[method="post"][action="/austral-admin/tree/sort"][data-reload-trigger]'));
  }

  public function testTheSortOfTheChildrenOfAPageKeepsThePlacesOfTheOtherPages(): void
  {
    $alpha = $this->page('Alpha', TreeAdmin::CATEGORY, 1);
    $first = $this->page('First', 'Alpha', 2);
    $second = $this->page('Second', 'Alpha', 3);
    $beta = $this->page('Beta', TreeAdmin::CATEGORY, 4);

    // The ids of one level: the siblings, swapped
    $this->client->request('POST', '/austral-admin/tree/sort', ['_token' => $this->csrfToken(), 'ids' => [$second->getId(), $first->getId()]], [], ['HTTP_X-Requested-With' => 'XMLHttpRequest']);
    self::assertResponseIsSuccessful();
    self::assertSame(
      ['Alpha' => 1, 'Second' => 2, 'First' => 3, 'Beta' => 4],
      [
        'Alpha' => $this->reload($alpha)?->getPosition(),
        'Second' => $this->reload($second)?->getPosition(),
        'First' => $this->reload($first)?->getPosition(),
        'Beta' => $this->reload($beta)?->getPosition(),
      ],
    );
  }

  public function testTheColumnOfTheHandlesAndTheSortableAttributesOfTheAdminAreKept(): void
  {
    $alpha = $this->page('Alpha', TreeAdmin::CATEGORY, 1);
    $this->page('First', 'Alpha', 1);

    $crawler = $this->client->request('GET', '/austral-admin/branches');
    self::assertResponseIsSuccessful();
    $root = $crawler->filter('main ol.austral-list-items[data-sortable]');
    self::assertCount(1, $root, 'The attributes of the admin are added to the ones of the Admin.');
    self::assertSame(TreeHandlesAdmin::GROUP, $root->attr('data-sortable-group'));
    self::assertSame(TreeHandlesAdmin::FORM_VALUES, $root->attr('data-sortable-form-values'));
    self::assertSame(TreeHandlesAdmin::HANDLE, $root->attr('data-sortable-handle'), 'An attribute given by the Admin is not replaced.');
    self::assertSame('#austral-admin-sort', $root->attr('data-sortable-form'));

    $cells = $crawler->filter('main li.austral-list-row--depth-0 > .austral-list-row-content')->first()->filter('.austral-list-cell');
    self::assertCount(2, $cells, 'No column of the handles is added: the name and the column of the Admin.');
    self::assertStringContainsString('Alpha', $cells->first()->text(), 'The column of the Admin keeps its place (the last one).');
    $handleCell = $cells->last();
    self::assertStringContainsString('tree-handle', (string) $handleCell->attr('class'));
    self::assertSame($alpha->getId(), $handleCell->filter('.austral-list-sort-handle')->attr('data-sortable-id'));
  }

  public function testATreeInATableIsNotSortable(): void
  {
    $this->page('Alpha', TreeAdmin::CATEGORY, 1);
    $this->page('First', 'Alpha', 1);

    $crawler = $this->client->request('GET', '/austral-admin/treetable');
    self::assertResponseIsSuccessful();
    self::assertStringContainsString('First', $crawler->filter('main tbody')->text(), 'The children are rendered.');
    self::assertCount(0, $crawler->filter('main [data-sortable]'), 'A tree is not sorted by the flat list of the ids of a table.');
    self::assertCount(0, $crawler->filter('main .austral-list-sort-handle'));
  }

  public function testTheLabelOfASectionIsATitleAboveItsNumberOfElements(): void
  {
    $this->page('Alpha', TreeAdmin::CATEGORY, 1);
    $this->page('Beta', TreeAdmin::CATEGORY, 2);

    $crawler = $this->client->request('GET', '/austral-admin/tree');
    self::assertResponseIsSuccessful();
    $heading = $crawler->filter('section.austral-admin-section--default .austral-admin-section-heading');
    self::assertCount(1, $heading);
    $title = $heading->children()->first();
    self::assertStringContainsString('austral-admin-section-title', (string) $title->attr('class'), 'The title (Austral:Title) first.');
    self::assertSame(TreeAdmin::SECTION_LABEL, trim($title->filter('h2.title')->text()));
    $count = $heading->children()->last();
    self::assertStringContainsString('austral-admin-count', (string) $count->attr('class'), 'The number of elements below it.');
    self::assertSame('2 entities', trim($count->text()));
  }

  public function testASectionWithoutALabelHasItsNumberOfElementsOnly(): void
  {
    $this->page('Alpha');

    $crawler = $this->client->request('GET', '/austral-admin/pages');
    self::assertResponseIsSuccessful();
    $heading = $crawler->filter('section.austral-admin-section--default .austral-admin-section-heading');
    self::assertCount(1, $heading);
    self::assertCount(0, $heading->filter('h2'), 'No title without a label.');
    self::assertSame('1 entity', trim($heading->filter('.austral-admin-count')->text()));
  }

  /**
   * The id of the handle of the first cell of a row.
   *
   * @param Crawler $content The content of a row (div.austral-list-row-content)
   *
   * @return string
   */
  private static function firstHandle(Crawler $content): string
  {
    return (string) $content->filter('.austral-list-cell')->first()->filter('.austral-list-sort-handle')->attr('data-sortable-id');
  }
}
