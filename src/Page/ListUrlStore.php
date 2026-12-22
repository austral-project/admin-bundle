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

namespace Austral\AdminBundle\Page;

use Austral\AdminBundle\Module\Module;
use Austral\AdminBundle\Routing\AdminUrlGenerator;
use Symfony\Component\HttpFoundation\Request;

/**
 * Austral List Url Store.
 *
 * The last URL of the list of a module (page, filters), kept in the session: the form and the actions go back to
 * it. An action sent from the list of another module (e.g. the status of a URL changed from the list of the pages)
 * gives the URL to go back to in the query parameter "_back" (BACK_PARAMETER), a path of this site only.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class ListUrlStore
{
  private const string SESSION_PREFIX = 'austral_admin.list_url.';

  /**
   * Query parameter of the URL to go back to after an action, a path of this site.
   */
  public const string BACK_PARAMETER = '_back';

  /**
   * @param AdminUrlGenerator $urls
   */
  public function __construct(private readonly AdminUrlGenerator $urls)
  {
  }

  /**
   * @param Module  $module
   * @param Request $request
   *
   * @return void
   */
  public function save(Module $module, Request $request): void
  {
    if ($request->hasSession())
    {
      $request->getSession()->set($this->key($module), $request->getRequestUri());
    }
  }

  /**
   * @param Module  $module
   * @param Request $request
   *
   * @return string The last URL of the list, the list without parameters otherwise
   */
  public function get(Module $module, Request $request): string
  {
    $url = $request->hasSession() ? $request->getSession()->get($this->key($module)) : null;

    return $this->isLocal($url) ? $url : $this->urls->module($module);
  }

  /**
   * back
   * The URL to go back to after an action: the path given in the query parameter "_back" (a path of this site only:
   * no other site), else the last URL of the list of the module.
   *
   * @param Module  $module
   * @param Request $request
   *
   * @return string
   */
  public function back(Module $module, Request $request): string
  {
    $back = $request->query->get(self::BACK_PARAMETER);

    return $this->isLocal($back) ? $back : $this->get($module, $request);
  }

  /**
   * A path of this site: "//host" and "/\host" are other sites for a browser.
   *
   * @param mixed $url
   *
   * @return bool
   *
   * @phpstan-assert-if-true string $url
   */
  private function isLocal(mixed $url): bool
  {
    return \is_string($url) && 1 === preg_match('#^/(?![/\\\\])#', $url);
  }

  /**
   * @param Module $module
   *
   * @return string
   */
  private function key(Module $module): string
  {
    return self::SESSION_PREFIX.implode('/', [$module->getPath(), ...$module->getVariantKeys()]).'@'.($module->getLanguage() ?? '');
  }
}
