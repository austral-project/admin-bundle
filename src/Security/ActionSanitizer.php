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

namespace Austral\AdminBundle\Security;

use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Austral Action Sanitizer.
 *
 * The rules of the templates of the admin for the actions (headband of the form, list), used by the Twig function
 * austral_admin_is_local_url() and the filter austral_admin_action_attr:
 * - isLocalUrl(): a form carrying the CSRF token of the admin (POST action) or a confirmation by URL is only
 *   rendered for a URL of the site: a relative path starting with a single "/", or an absolute http(s) URL with the
 *   scheme, the host and the port of the main request. A URL with a control character or a space is refused (the
 *   browsers remove a tab, a line feed or a carriage return, "/\t/evil.com" would become "//evil.com").
 * - attributes(): the attributes of an action that a template renders: class, id, title, aria-*, data-* except
 *   data-confirm*, data-method, data-url and data-reload-trigger* (the template sets them itself). Any other
 *   attribute (form*, on*, href, target, rel, style…) is removed.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class ActionSanitizer
{
  /**
   * @param RequestStack $requestStack
   */
  public function __construct(private readonly RequestStack $requestStack)
  {
  }

  /**
   * isLocalUrl
   *
   * True for a URL of the site: a path starting with a single "/" (not "//" or "/\"), or an absolute http(s) URL
   * whose scheme, host and port are those of the main request (case insensitive). False for anything else, and for
   * any URL with a control character or a space.
   *
   * @param mixed $url
   *
   * @return bool
   */
  public function isLocalUrl(mixed $url): bool
  {
    if (!\is_string($url) || '' === $url || 1 === preg_match('/[\x00-\x20\x7F]/', $url))
    {
      return false;
    }
    if ('/' === $url[0])
    {
      return 1 !== preg_match('{^/[/\\\\]}', $url);
    }
    if (1 !== preg_match('{^(https?)://([^/?#]*)(?:[/?#]|$)}i', $url, $matches))
    {
      return false;
    }
    $request = $this->requestStack->getMainRequest();
    if (null === $request)
    {
      return false;
    }
    $scheme = strtolower($matches[1]);
    // host or host:port, the host can be an IPv6 address in brackets; no user information ("@") or backslash
    if (1 !== preg_match('{^(\[[0-9a-f:.]+\]|[^:@\\\\\[\]]+)(?::(\d{1,5}))?$}i', $matches[2], $authority))
    {
      return false;
    }
    $port = isset($authority[2]) ? (int) $authority[2] : ('https' === $scheme ? 443 : 80);

    return $scheme === strtolower($request->getScheme())
      && strtolower($authority[1]) === strtolower($request->getHost())
      && $port === (int) $request->getPort();
  }

  /**
   * attributes
   *
   * The attributes of an action that may be rendered (allow list), with their names in lower case; a value that is
   * not a scalar, null or a Stringable is removed.
   *
   * @param array<mixed> $attr
   *
   * @return array<string, scalar|\Stringable|null>
   */
  public function attributes(array $attr): array
  {
    $allowed = [];
    foreach ($attr as $name => $value)
    {
      $name = strtolower((string) $name);
      if (1 !== preg_match('{^(?:class|id|title|aria-[a-z0-9_.:-]+|data-[a-z0-9_.:-]+)$}', $name)
        || 1 === preg_match('{^data-(?:confirm|reload-trigger)|^data-(?:method|url)$}', $name)
        || (null !== $value && !\is_scalar($value) && !$value instanceof \Stringable))
      {
        continue;
      }
      $allowed[$name] = $value;
    }

    return $allowed;
  }
}
