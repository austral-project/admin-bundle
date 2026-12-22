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

namespace Austral\AdminBundle\Tests\Fixtures\Admin;

use Austral\AdminBundle\Admin\Admin;
use Austral\AdminBundle\Event\ListAdminEvent;
use Austral\AdminBundle\Event\QueryAdminEvent;
use Austral\AdminBundle\Tests\Fixtures\Entity\Page;
use Austral\ListBundle\Column\ValueColumn;
use Austral\ListBundle\Mapper\ListMapper;

/**
 * Admin of the sortable module "tree", added by the tests that need it (ListTreeTest): a list in the layout list
 * whose rows are the pages of the category "tree", their children the pages whose category is the name of their parent,
 * in a section with a label.
 */
class TreeAdmin extends Admin
{
  public const string CATEGORY = 'tree';
  public const string SECTION_LABEL = 'Tree of the pages';

  /**
   * {@inheritDoc}
   */
  public function configureQuery(QueryAdminEvent $event): void
  {
    // The roots only in the list: the children are rendered by the option children (every page for the sort)
    if (QueryAdminEvent::CONTEXT_LIST === $event->getContext())
    {
      $event->getQueryBuilder()->andWhere($event->getRootAlias().'.category = :tree')->setParameter('tree', self::CATEGORY);
    }
  }

  /**
   * {@inheritDoc}
   */
  public function configureListMapper(ListAdminEvent $event): void
  {
    $repository = $event->getModule()->getEntityManager()->getDoctrineEntityManager()->getRepository(Page::class);
    $event->getMapper()
      ->setLayout(ListMapper::LAYOUT_LIST)
      ->children(static fn (mixed $page): array => $page instanceof Page ? $repository->findBy(['category' => $page->getName()], ['position' => 'ASC', 'id' => 'ASC']) : [])
      ->add(new ValueColumn('name'));
    $event->addSection('default', self::SECTION_LABEL);
  }
}
