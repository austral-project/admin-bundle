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

use Symfony\Component\Routing\RouterInterface;

/**
 * Non-regression: without austral_admin.host, the routes of the test application are those of the admin before
 * the option (Fixtures/routes-without-host.json, made with the code before the option). A change of the routes on
 * purpose updates this file.
 */
final class RoutesWithoutHostTest extends AdminWebTestCase
{
  public function testTheRoutesAreUnchangedWithoutHost(): void
  {
    $router = static::getContainer()->get('router');
    self::assertInstanceOf(RouterInterface::class, $router);
    $routes = [];
    foreach ($router->getRouteCollection()->all() as $name => $route)
    {
      $routes[$name] = [
        'path' => $route->getPath(),
        'host' => $route->getHost(),
        'methods' => $route->getMethods(),
        'schemes' => $route->getSchemes(),
        'defaults' => $route->getDefaults(),
        'requirements' => $route->getRequirements(),
        'condition' => $route->getCondition(),
      ];
    }
    ksort($routes);
    $expected = json_decode((string) file_get_contents(\dirname(__DIR__).'/Fixtures/routes-without-host.json'), true, flags: \JSON_THROW_ON_ERROR);

    self::assertSame($expected, $routes);
  }
}
