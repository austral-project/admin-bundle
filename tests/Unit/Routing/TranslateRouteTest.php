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

use Austral\AdminBundle\Controller\AdminController;
use Austral\AdminBundle\Module\ModuleAction;
use Austral\AdminBundle\Module\ModuleRegistry;
use Austral\AdminBundle\Routing\AdminRouteLoader;
use Austral\AdminBundle\Security\ModuleAccess;
use Austral\AdminBundle\Security\ModuleRoles;
use Austral\AdminBundle\Tests\Unit\ModuleDefinitions;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\Exception\ResourceNotFoundException;
use Symfony\Component\Routing\Matcher\UrlMatcher;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\RouteCollection;

/**
 * The action "translate" of an entity module: a POST route ending with a required language of the content, only
 * with languages of the content, available with the edition and granted by its role.
 */
final class TranslateRouteTest extends TestCase
{
  private ModuleRegistry $registry;

  protected function setUp(): void
  {
    $this->registry = new ModuleRegistry([
      'pages' => ModuleDefinitions::raw('pages', ['admin' => 'a', 'entity_manager' => 'em']),
      'archives' => ModuleDefinitions::raw('archives', ['admin' => 'a', 'entity_manager' => 'em', 'disabled_actions' => ['edit']]),
    ]);
  }

  public function testTheRouteEndsWithARequiredLanguageOfTheContent(): void
  {
    $routes = $this->routes(['fr', 'en']);
    $route = $routes->get('austral_admin.module.pages.translate');

    self::assertNotNull($route);
    self::assertSame('/admin/pages/{id}/translate/{language}', $route->getPath());
    self::assertSame(['POST'], $route->getMethods());
    self::assertSame(AdminController::class.'::translate', $route->getDefault('_controller'));
    self::assertSame(ModuleAction::TRANSLATE, $route->getDefault(AdminRouteLoader::ATTRIBUTE_ACTION));
    self::assertFalse($route->hasDefault('language'), 'The language is required.');

    $matcher = new UrlMatcher($routes, new RequestContext(method: 'POST'));
    self::assertSame('en', $matcher->match('/admin/pages/12/translate/en')['language']);
    foreach (['/admin/pages/12/translate', '/admin/pages/12/translate/de'] as $path)
    {
      try
      {
        $matcher->match($path);
        self::fail("{$path} must not match a route.");
      }
      catch (ResourceNotFoundException)
      {
        $this->addToAssertionCount(1);
      }
    }
  }

  public function testNoRouteWithoutLanguagesOfTheContentOrWithoutTheEdition(): void
  {
    self::assertNull($this->routes()->get('austral_admin.module.pages.translate'), 'No languages of the content.');
    self::assertNull($this->routes(['fr', 'en'])->get('austral_admin.module.archives.translate'), 'The edition is disabled.');
  }

  public function testTheRightIsTheOneOfTheEdition(): void
  {
    $definition = $this->registry->get('pages');

    self::assertTrue(ModuleAccess::isAvailable($definition, ModuleAction::TRANSLATE));
    self::assertFalse(ModuleAccess::isAvailable($this->registry->get('archives'), ModuleAction::TRANSLATE));
    self::assertSame('ROLE_PAGES_EDIT', ModuleRoles::role($definition, ModuleAction::TRANSLATE));
    self::assertSame(ModuleAction::EDIT, ModuleRoles::roles($definition)['ROLE_PAGES_EDIT'], 'No new role: the role of the edition.');
  }

  /**
   * @param list<string> $languages
   */
  private function routes(array $languages = []): RouteCollection
  {
    return new AdminRouteLoader($this->registry, '/admin/', $languages, 'hash')->load('.', AdminRouteLoader::TYPE);
  }
}
