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

/**
 * An Admin with the options of the batch actions and of the rights by object in its attributes.
 */
#[AsAdminModule(key: 'with-options', entityManager: 'app.entity_manager.page', batchActions: true, objectRights: true)]
#[AsAdminModule(key: 'without-options', entityManager: 'app.entity_manager.page', batchActions: false, objectRights: false)]
#[AsAdminModule(key: 'by-default', entityManager: 'app.entity_manager.page')]
final class OptionsAdmin extends Admin
{
}
