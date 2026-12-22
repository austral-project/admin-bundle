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
use Austral\AdminBundle\Event\FilterAdminEvent;
use Austral\AdminBundle\Event\ListAdminEvent;
use Austral\FilterBundle\Filter\SearchFilter;
use Austral\ListBundle\Column\ValueColumn;

/**
 * Admin of the module "sections", added by the tests that need it (ListFiltersTest): two sections with a label, "news"
 * and "archive"; the default group of filters (the section "news", without its own group) and the group "archive".
 */
class SectionsFilterAdmin extends Admin
{
  public const string NEWS = 'News';
  public const string ARCHIVE = 'Archive';

  /**
   * {@inheritDoc}
   */
  public function configureListMapper(ListAdminEvent $event): void
  {
    $event->getMapper()->add(new ValueColumn('name'));
    $event->addSection('news', self::NEWS);
    $event->addSection('archive', self::ARCHIVE);
  }

  /**
   * {@inheritDoc}
   */
  public function configureFilterMapper(FilterAdminEvent $event): void
  {
    $event->getMapper()->filter()->add(new SearchFilter('search', ['properties' => ['name']]));
    $event->getMapper()->filter('archive')->add(new SearchFilter('search', ['properties' => ['name']]));
  }
}
