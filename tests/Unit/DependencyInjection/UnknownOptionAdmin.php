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

namespace Austral\AdminBundle\Tests\Unit\DependencyInjection;

use Austral\AdminBundle\Admin\Admin;
use Austral\AdminBundle\Attribute\AsAdminModule;
use Austral\AdminBundle\Event\PageAdminEvent;

/**
 * Austral Unknown Option Admin fixture.
 *
 * A module declared by an attribute whose extra action has an unknown key: refused by the Configuration.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
#[AsAdminModule(key: 'unknowns', entityManager: 'app.entity_manager.page', extendActions: [
  'preview' => ['method' => 'preview', 'color' => 'primary'],
])]
final class UnknownOptionAdmin extends Admin
{
  /**
   * preview
   *
   * @param PageAdminEvent $event
   *
   * @return void
   */
  public function preview(PageAdminEvent $event): void
  {
  }
}
