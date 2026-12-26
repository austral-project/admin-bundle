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

namespace Austral\AdminBundle\Tests\Unit\Attribute;

use Austral\AdminBundle\Attribute\AsAdminModule;
use PHPUnit\Framework\TestCase;

final class AsAdminModuleTest extends TestCase
{
  public function testTheKeyComesFromTheClassName(): void
  {
    self::assertSame('category', new AsAdminModule()->getKey('App\Admin\CategoryAdmin'));
    self::assertSame('product-category', new AsAdminModule()->getKey('App\Admin\ProductCategoryAdmin'));
    self::assertSame('news', new AsAdminModule()->getKey('News'));
    self::assertSame('custom', new AsAdminModule(key: 'custom')->getKey('App\Admin\CategoryAdmin'));
  }

  public function testOnlyTheValuesSetAreInTheConfiguration(): void
  {
    self::assertSame(['enabled' => true, 'class' => 'app.admin'], new AsAdminModule()->toConfig('app.admin'));
    self::assertSame(
      ['enabled' => true, 'class' => 'app.admin', 'entity_manager' => 'em', 'sortable' => 'rank', 'truncate' => true, 'downloadFormats' => ['csv']],
      new AsAdminModule(entityManager: 'em', sortable: 'rank', truncate: true, downloadFormats: ['csv'])->toConfig('app.admin'),
    );
    self::assertSame(
      ['enabled' => true, 'class' => 'app.admin', 'navigation' => ['position' => 5], 'tile' => ['enabled' => false]],
      new AsAdminModule(navigation: ['position' => 5], tile: ['enabled' => false])->toConfig('app.admin'),
    );
    self::assertSame(
      ['enabled' => true, 'class' => 'app.admin', 'roles' => ['ROLE_SHOP_PRICES' => 'prices']],
      new AsAdminModule(roles: ['ROLE_SHOP_PRICES' => 'prices'])->toConfig('app.admin'),
    );
  }

  /**
   * testTheOptionsDisabledAreInTheConfiguration
   *
   * @return void
   */
  public function testTheOptionsDisabledAreInTheConfiguration(): void
  {
    self::assertSame(['enabled' => true, 'class' => 'app.admin', 'batchActions' => false, 'objectRights' => true], new AsAdminModule(batchActions: false, objectRights: true)->toConfig('app.admin'), 'false replaces the default value of austral_admin, null keeps it.');
    self::assertSame(['enabled' => true, 'class' => 'app.admin', 'objectRights' => true, 'objectRightsSharing' => true], new AsAdminModule(objectRights: true, objectRightsSharing: true)->toConfig('app.admin'));
    self::assertSame(['enabled' => true, 'class' => 'app.admin', 'batchConfirm' => ['change.status' => ['draft']]], new AsAdminModule(batchConfirm: ['change.status' => ['draft']])->toConfig('app.admin'));
  }
}
