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
 * Austral Preview Admin fixture.
 *
 * A module declared by an attribute with its extra actions in the short and the long form (a POST action with its
 * confirmation).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
#[AsAdminModule(key: 'previews', entityManager: 'app.entity_manager.page', extendActions: [
  'publish' => 'publish',
  'preview' => ['method' => 'preview', 'picto' => 'austral-picto/eye', 'target' => '_blank'],
  'resend' => ['method' => 'publish', 'picto' => 'austral-picto/send', 'post' => true, 'confirm' => 'confirm.resend'],
])]
final class PreviewAdmin extends Admin
{
  /**
   * publish
   *
   * @param PageAdminEvent $event
   *
   * @return void
   */
  public function publish(PageAdminEvent $event): void
  {
  }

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
