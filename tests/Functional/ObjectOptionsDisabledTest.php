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

use Austral\AdminBundle\Module\ModuleDefinition;
use Austral\AdminBundle\Module\ModuleRegistry;
use Austral\AdminBundle\Security\ModuleRoles;
use Symfony\Component\Routing\RouterInterface;

/**
 * The batch actions and the rights by object are disabled by default: no route, no column, no role, and the rules of the
 * application are not asked (Fixtures/Security/PageObjectRight). RoutesWithoutHostTest has all the routes.
 */
final class ObjectOptionsDisabledTest extends ObjectActionsWebTestCase
{
  /**
   * {@inheritDoc}
   */
  protected static function editorRoles(): array
  {
    return ['ROLE_PAGES', 'ROLE_PAGES_EDIT', 'ROLE_PAGES_DELETE'];
  }

  /**
   * testNoRouteAndNoRole
   *
   * @return void
   */
  public function testNoRouteAndNoRole(): void
  {
    $router = static::getContainer()->get('router');
    self::assertInstanceOf(RouterInterface::class, $router);
    self::assertSame([], array_filter($router->getRouteCollection()->all(), static fn ($route): bool => str_contains($route->getPath(), '/batch')));

    $registry = static::getContainer()->get(ModuleRegistry::class);
    self::assertInstanceOf(ModuleRegistry::class, $registry);
    $modules = $registry->all();
    self::assertNotSame([], $modules);
    foreach ($modules as $definition)
    {
      self::assertInstanceOf(ModuleDefinition::class, $definition);
      self::assertFalse($definition->isBatchEnabled(), $definition->getPath());
      self::assertFalse($definition->isObjectRightsEnabled(), $definition->getPath());
      self::assertSame([], preg_grep('/_(BATCH|ALL_OBJECTS)$/', array_keys(ModuleRoles::roles($definition))), $definition->getPath());
    }
  }

  /**
   * testNoSelectionAndNoRestriction
   *
   * @return void
   */
  public function testNoSelectionAndNoRestriction(): void
  {
    $other = $this->page('Other');
    $locked = $this->page('Locked');
    $this->login('editor');

    $crawler = $this->client->request('GET', '/austral-admin/pages');
    self::assertResponseIsSuccessful();
    self::assertCount(2, $crawler->filter('tbody tr'));
    self::assertCount(2, $crawler->filter('tbody [data-confirm-url$="/delete"]'));
    self::assertCount(0, $crawler->filter('input[name="ids[]"], [data-batch-all], [data-batch], #austral-admin-batch'));
    self::assertCount(1, $crawler->filter('form#austral-admin-sort'), 'The right to edit is enough to sort.');

    $this->send('/austral-admin/pages/batch', ['action' => 'delete', 'ids' => [$other->getId()]]);
    self::assertResponseStatusCodeSame(404);
    $this->client->request('GET', "/austral-admin/pages/{$other->getId()}/edit");
    self::assertResponseIsSuccessful();
    $this->send("/austral-admin/pages/{$locked->getId()}/delete");
    self::assertResponseRedirects('/austral-admin/pages');
    self::assertSame(['Other'], $this->names());
  }
}
