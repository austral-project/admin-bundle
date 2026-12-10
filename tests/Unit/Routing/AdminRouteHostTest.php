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

namespace Austral\AdminBundle\Tests\Unit\Routing;

use Austral\AdminBundle\Module\ModuleRegistry;
use Austral\AdminBundle\Routing\AdminRouteLoader;
use Austral\AdminBundle\Tests\Unit\ModuleDefinitions;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\Exception\ResourceNotFoundException;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\Matcher\UrlMatcher;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\RouteCollection;

/**
 * The host of the admin (austral_admin.host) on the routes of AdminRouteLoader.
 */
final class AdminRouteHostTest extends TestCase
{
  private ModuleRegistry $registry;

  protected function setUp(): void
  {
    $this->registry = new ModuleRegistry([
      'pages' => ModuleDefinitions::raw('pages', ['admin' => 'a', 'entity_manager' => 'em', 'extend_actions' => ['publish' => 'publish']]),
      'articles' => ModuleDefinitions::raw('articles', ['admin' => 'a', 'entity_manager' => 'em', 'variant_providers' => ['domain']]),
      'tools' => ModuleDefinitions::raw('tools', ['admin' => 'a', 'actions' => ['index' => 'index', 'refresh' => 'refresh']]),
    ]);
  }

  /**
   * @param list<string> $languages
   */
  private function routes(string $path, ?string $host, array $languages = []): RouteCollection
  {
    return new AdminRouteLoader($this->registry, $path, $languages, 'hash', null, $host)->load('.', AdminRouteLoader::TYPE);
  }

  /**
   * @return iterable<string, array{string|null}>
   */
  public static function noHost(): iterable
  {
    yield 'null' => [null];
    yield 'empty' => [''];
  }

  #[DataProvider('noHost')]
  public function testWithoutHostTheRoutesHaveNoHost(?string $host): void
  {
    $routes = $this->routes('/austral-admin', $host);

    self::assertEquals($this->routes('/austral-admin', null), $routes);
    self::assertGreaterThan(10, $routes->count());
    foreach ($routes as $name => $route)
    {
      self::assertSame('', $route->getHost(), $name);
    }
  }

  public function testAHostIsAddedToEveryRouteAndNothingElseChanges(): void
  {
    $without = $this->routes('/austral-admin', null, ['en', 'fr']);
    $with = $this->routes('/austral-admin', 'admin.example.com', ['en', 'fr']);

    self::assertSame(array_keys($without->all()), array_keys($with->all()));
    foreach ($with as $name => $route)
    {
      self::assertSame('admin.example.com', $route->getHost(), $name);
      $original = $without->get($name);
      self::assertNotNull($original, $name);
      $expected = clone $original;
      $expected->setHost('admin.example.com');
      self::assertEquals($expected, $route, $name);
    }
  }

  public function testTheAdminAtTheRootOfItsHost(): void
  {
    $routes = $this->routes('/', 'admin.example.com');
    $paths = array_map(static fn ($route): string => $route->getPath(), $routes->all());

    self::assertSame('/', $paths[AdminRouteLoader::ROUTE_INDEX]);
    self::assertSame('/login', $paths[AdminRouteLoader::ROUTE_LOGIN]);
    self::assertSame('/login/link/check', $paths[AdminRouteLoader::ROUTE_LOGIN_LINK_CHECK]);
    self::assertSame('/password/reset/{token}', $paths[AdminRouteLoader::ROUTE_PASSWORD_RESET]);
    self::assertSame('/me', $paths[AdminRouteLoader::ROUTE_ACCOUNT]);
    self::assertSame('/pages', $paths['austral_admin.module.pages.list']);
    self::assertSame('/pages/{id}/edit', $paths['austral_admin.module.pages.edit']);
    self::assertSame('/articles/{variant0}', $paths['austral_admin.module.articles.list']);
    self::assertSame('/tools/refresh', $paths['austral_admin.module.tools.refresh']);
    foreach ($paths as $name => $path)
    {
      self::assertStringStartsNotWith('//', $path, $name);
    }
  }

  public function testTheRoutesOnlyMatchTheHostOfTheAdmin(): void
  {
    $routes = $this->routes('/', 'admin.example.com');

    $matcher = new UrlMatcher($routes, new RequestContext(host: 'admin.example.com'));
    self::assertSame(AdminRouteLoader::ROUTE_INDEX, $matcher->match('/')['_route']);
    self::assertSame('austral_admin.module.pages.list', $matcher->match('/pages')['_route']);
    self::assertSame(AdminRouteLoader::ROUTE_INDEX, new UrlMatcher($routes, new RequestContext(host: 'ADMIN.Example.com'))->match('/')['_route'], 'The host is not case sensitive.');

    $this->expectException(ResourceNotFoundException::class);
    new UrlMatcher($routes, new RequestContext(host: 'www.example.com'))->match('/pages');
  }

  public function testTheUrlsAreGeneratedOnTheHostOfTheAdmin(): void
  {
    $routes = $this->routes('/', 'admin.example.com');

    $front = new UrlGenerator($routes, new RequestContext(host: 'www.example.com', scheme: 'https'));
    self::assertSame('//admin.example.com/pages', $front->generate('austral_admin.module.pages.list'), 'From another host, a path becomes a network path.');
    self::assertSame('https://admin.example.com/pages', $front->generate('austral_admin.module.pages.list', [], UrlGeneratorInterface::ABSOLUTE_URL));
    self::assertSame('https://admin.example.com/password/reset/abc123', $front->generate(AdminRouteLoader::ROUTE_PASSWORD_RESET, ['token' => 'abc123'], UrlGeneratorInterface::ABSOLUTE_URL));

    $admin = new UrlGenerator($routes, new RequestContext(host: 'admin.example.com', scheme: 'https'));
    self::assertSame('/pages', $admin->generate('austral_admin.module.pages.list'), 'On the host of the admin, the URL stays a path.');
    self::assertSame('https://admin.example.com/login', $admin->generate(AdminRouteLoader::ROUTE_LOGIN, [], UrlGeneratorInterface::ABSOLUTE_URL));
  }
}
