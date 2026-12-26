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
use Austral\AdminBundle\Event\FormAdminEvent;
use Austral\AdminBundle\Event\ListAdminEvent;
use Austral\FormBundle\Field\TextField;
use Austral\ListBundle\Column\ValueColumn;

/**
 * Admin of the module "posts" of the translated entity Post: a field of the entity (name) and the translated fields
 * (title, content).
 */
class PostAdmin extends Admin
{
  public function configureListMapper(ListAdminEvent $event): void
  {
    $event->getMapper()->add(new ValueColumn('name'));
  }

  public function configureFormMapper(FormAdminEvent $event): void
  {
    $event->getMapper()->addFieldset('general')
      ->add(TextField::create('name'))
      ->add(TextField::create('title', ['required' => true]))
      ->add(TextField::create('content'));
  }

  public function configureQuickFormMapper(FormAdminEvent $event): void
  {
    $event->getMapper()->addFieldset('general')->add(TextField::create('title', ['required' => true]));
  }
}
