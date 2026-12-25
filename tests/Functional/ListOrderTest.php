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
use Austral\AdminBundle\Event\QueryAdminEvent;
use Austral\AdminBundle\Module\Module;
use Austral\AdminBundle\Module\ModuleFactory;
use Austral\AdminBundle\Page\ListPage;
use Austral\AdminBundle\Security\ModuleAccess;
use Austral\AdminBundle\Tests\Fixtures\Entity\Page;
use Austral\AdminBundle\Tests\Unit\ModuleDefinitions;
use Austral\EntityBundle\EntityManager\EntityManagerORMInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\QueryBuilder;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * The order of a list ends with the identifier of the entity (ListPage::defaultOrder()): the entities of the same rank
 * keep their place, none is on two pages. The queries that cannot be sorted by it are kept as they are.
 */
final class ListOrderTest extends AdminWebTestCase
{
  public function testTheEntitiesOfTheSameRankAreSortedByTheirIdentifier(): void
  {
    foreach (['c', 'b', 'a'] as $id)
    {
      $this->doctrine()->persist(new Page($id)->setId($id));
      $this->doctrine()->flush();
    }
    $this->login('root');

    self::assertSame(['a', 'b'], $this->ids($this->client->request('GET', '/austral-admin/pages')), 'Sortable module, every position is 0.');
    self::assertSame(['c'], $this->ids($this->client->request('GET', '/austral-admin/pages?page=2')));

    $dispatcher = static::getContainer()->get('event_dispatcher');
    self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);
    $dispatcher->addListener(AdminEvents::QUERY, static function (QueryAdminEvent $event): void {
      $event->getQueryBuilder()->orderBy('root.category', 'DESC');
    });
    self::assertSame(['a', 'b'], $this->ids($this->client->request('GET', '/austral-admin/pages')), 'The order of the project, then the identifier.');
  }

  /**
   * @return iterable<string, array{\Closure(QueryBuilder): mixed, string}>
   */
  public static function queries(): iterable
  {
    yield 'no order' => [static fn (QueryBuilder $query) => $query, 'root.position ASC, root.id ASC'];
    yield 'order of the project' => [static fn (QueryBuilder $query) => $query->orderBy('root.name', 'DESC'), 'root.name DESC, root.id ASC'];
    yield 'already sorted by the identifier' => [static fn (QueryBuilder $query) => $query->orderBy('root.name')->addOrderBy('root.id', 'DESC'), 'root.name ASC, root.id DESC'];
    yield 'identifier in one string' => [static fn (QueryBuilder $query) => $query->orderBy('root.name, root.id', 'DESC'), 'root.name, root.id DESC'];
    yield 'identifier of another entity' => [static fn (QueryBuilder $query) => $query->orderBy('groot.id'), 'groot.id ASC, root.id ASC'];
    yield 'distinct()' => [static fn (QueryBuilder $query) => $query->distinct()->orderBy('root.name'), 'root.name ASC'];
    yield 'DISTINCT in the select' => [static fn (QueryBuilder $query) => $query->select('DISTINCT root')->orderBy('root.name'), 'root.name ASC'];
    yield 'groupBy()' => [static fn (QueryBuilder $query) => $query->groupBy('root.category')->orderBy('root.category'), 'root.category ASC'];
  }

  /**
   * @param \Closure(QueryBuilder): mixed $change
   * @param string                        $expected
   */
  #[DataProvider('queries')]
  public function testTheIdentifierIsAddedOnceWhenTheQueryAllowsIt(\Closure $change, string $expected): void
  {
    $factory = static::getContainer()->get('austral.admin.module_factory');
    self::assertInstanceOf(ModuleFactory::class, $factory);
    $queryBuilder = $this->doctrine()->getRepository(Page::class)->createQueryBuilder('root');
    $change($queryBuilder);

    ListPage::defaultOrder($queryBuilder, $factory->create('pages'));

    self::assertSame($expected, implode(', ', $queryBuilder->getDQLPart('orderBy')));
  }

  public function testACompositeIdentifierIsNotAdded(): void
  {
    $metadata = new ClassMetadata(Page::class);
    $metadata->mapField(['fieldName' => 'name', 'type' => 'string', 'id' => true]);
    $metadata->mapField(['fieldName' => 'category', 'type' => 'string', 'id' => true]);
    $entityManager = $this->createStub(EntityManagerORMInterface::class);
    $entityManager->method('getClassMetadata')->willReturn($metadata);
    $module = new Module(ModuleDefinitions::entity(), new ModuleAccess($this->createStub(AuthorizationCheckerInterface::class)), entityManager: $entityManager);
    $queryBuilder = $this->doctrine()->getRepository(Page::class)->createQueryBuilder('root');

    ListPage::defaultOrder($queryBuilder, $module);

    self::assertSame([], $queryBuilder->getDQLPart('orderBy'));
  }

  /**
   * @param Crawler $crawler
   *
   * @return list<string|null> The identifiers of the rows
   */
  private function ids(Crawler $crawler): array
  {
    self::assertResponseIsSuccessful();

    return $crawler->filter('[data-sortable-id]')->each(static fn (Crawler $handle): ?string => $handle->attr('data-sortable-id'));
  }
}
