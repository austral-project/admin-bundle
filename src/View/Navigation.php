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

namespace Austral\AdminBundle\View;

use Austral\AdminBundle\Module\ModuleAction;
use Austral\AdminBundle\Module\ModuleDefinition;
use Austral\AdminBundle\Module\ModuleRegistry;
use Austral\AdminBundle\Routing\AdminRouteLoader;
use Austral\AdminBundle\Routing\AdminUrlGenerator;
use Austral\AdminBundle\Security\ModuleAccess;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Austral Navigation.
 *
 * The menu of the admin: the modules in navigation that the user can open, by position, built when a template
 * asks for it (austral_admin_navigation()), once by request.
 *
 * Two states of an item: "current", the item of the page (the module of the page, or its nearest module in the
 * navigation when the module of the page is not in it); "open", its sub menu is open (a child is current or open,
 * or the item is current and has children). The parents of the current item are open, not current.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @phpstan-type NavigationItem array{keyname: string, path: string, entitled: string, picto: ?string, picto_tile: ?string, url: string, current: bool, open: bool, children: list<mixed>}
 */
final class Navigation implements ResetInterface
{
  public const TYPE_NAVIGATION = 'navigation';
  public const TYPE_TILE = 'tile';

  /**
   * @var list<array<string, mixed>>|null
   */
  private ?array $items = null;

  /**
   * @param ModuleRegistry    $registry
   * @param ModuleAccess      $access
   * @param AdminUrlGenerator $urls
   * @param RequestStack      $requestStack
   */
  public function __construct(
    private readonly ModuleRegistry $registry,
    private readonly ModuleAccess $access,
    private readonly AdminUrlGenerator $urls,
    private readonly RequestStack $requestStack,
  ) {
  }

  /**
   * @return list<array<string, mixed>> The dashboard, then the modules
   */
  public function build(): array
  {
    if (null === $this->items)
    {
      $current = $this->requestStack->getMainRequest()?->attributes->get(AdminRouteLoader::ATTRIBUTE_MODULE);
      $this->items = [[
        'keyname' => 'dashboard',
        'path' => '',
        'entitled' => 'breadcrumb.dashboard',
        'picto' => 'austral-picto/home',
        'picto_tile' => null,
        'url' => $this->urls->route(AdminRouteLoader::ROUTE_INDEX),
        'current' => AdminRouteLoader::ROUTE_INDEX === $this->requestStack->getMainRequest()?->attributes->get('_route'),
        'open' => false,
        'children' => [],
      ], ...$this->items($this->registry->roots(), \is_string($current) ? $current : null)];
    }

    return $this->items;
  }

  /**
   * @return void
   */
  public function reset(): void
  {
    $this->items = null;
  }

  /**
   * Children of a module that the user can open (tiles of a container module).
   *
   * @param ModuleDefinition $definition
   * @param string           $typeList
   *
   * @return list<array<string, mixed>>
   */
  public function children(ModuleDefinition $definition, string $typeList = self::TYPE_NAVIGATION): array
  {
    return $this->items($this->registry->children($definition), null, $typeList);
  }

  /**
   * @param list<ModuleDefinition> $definitions
   * @param string|null            $current
   * @param string                 $typeList
   *
   * @return list<array<string, mixed>>
   */
  private function items(array $definitions, ?string $current, string $typeList = self::TYPE_NAVIGATION): array
  {
    $items = [];
    foreach ($definitions as $definition)
    {
      if ((self::TYPE_NAVIGATION === $typeList && !$definition->isNavigationEnabled()) || (self::TYPE_TILE === $typeList && !$definition->isTileEnabled()) || !$this->access->isGranted($definition, ModuleAction::LIST))
      {
        continue;
      }
      $children = self::TYPE_NAVIGATION === $typeList ? $this->items($this->registry->children($definition), $current) : [];
      $path = $definition->getPath();
      $inside = null !== $current && ($current === $path || str_starts_with($current, $path.'/'));
      $childInside = [] !== array_filter($children, static fn (array $child): bool => true === $child['current'] || true === $child['open']);
      $isCurrent = $inside && !$childInside;
      $items[] = [
        'keyname' => $definition->getKey(),
        'path' => $path,
        'entitled' => "pages.names.{$definition->getTranslationKey()}.plural",
        'picto' => $definition->getPicto(),
        'picto_tile' => $definition->getPictoTile(),
        'url' => $this->urls->definition($definition),
        'current' => $isCurrent,
        'open' => $childInside || ($isCurrent && [] !== $children),
        'children' => $children,
      ];
    }

    return $items;
  }
}
