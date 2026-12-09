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

namespace Austral\AdminBundle\Tests\Unit\Security;

use Austral\AdminBundle\Security\ActionSanitizer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Austral Action Sanitizer Test.
 *
 * The URL of the site (a form with the CSRF token of the admin is only rendered for it) and the allow list of the
 * attributes of an action.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
#[CoversClass(ActionSanitizer::class)]
final class ActionSanitizerTest extends TestCase
{
  /**
   * localUrls
   *
   * @return iterable<string, array{mixed, bool}>
   */
  public static function localUrls(): iterable
  {
    yield 'path' => ['/austral-admin/pages/1/send', true];
    yield 'root' => ['/', true];
    yield 'encoded slash: a path of the site' => ['/%2F/x', true];
    yield 'query' => ['/x?next=//evil.com', true];
    yield 'same scheme, host and port' => ['https://site.test/austral-admin/x', true];
    yield 'without path' => ['https://site.test', true];
    yield 'upper case' => ['HTTPS://SITE.TEST/austral-admin/x', true];
    yield 'default port written' => ['https://site.test:443/x', true];
    yield 'tab' => ["/\t/evil.com", false];
    yield 'line feed' => ["/\n/evil.com", false];
    yield 'carriage return' => ["/\r/evil.com", false];
    yield 'tab in the scheme' => ["ht\ttps://site.test/x", false];
    yield 'NUL' => ["/x\x00", false];
    yield 'DEL' => ["/x\x7F", false];
    yield 'space at the start' => [' /x', false];
    yield 'space at the start of an absolute URL' => [' https://site.test/x', false];
    yield 'protocol relative' => ['//evil.com/x', false];
    yield 'slash backslash' => ['/\\evil.com/x', false];
    yield 'backslash slash' => ['\\/evil.com/x', false];
    yield 'backslash backslash' => ['\\\\evil.com/x', false];
    yield 'relative without slash' => ['x/y', false];
    yield 'another host' => ['https://evil.com/x', false];
    yield 'host as a prefix' => ['https://site.test.evil.com/x', false];
    yield 'user information' => ['https://site.test@evil.com/x', false];
    yield 'user information on the site' => ['https://evil.com@site.test/x', false];
    yield 'backslash in the authority' => ['https://evil.com\\@site.test/x', false];
    yield 'another port' => ['https://site.test:8443/x', false];
    yield 'another scheme' => ['http://site.test/x', false];
    yield 'javascript' => ['javascript:alert(1)', false];
    yield 'javascript in upper case' => ['JAVASCRIPT:alert(1)', false];
    yield 'data' => ['data:text/html,x', false];
    yield 'empty' => ['', false];
    yield 'null' => [null, false];
    yield 'not a string' => [42, false];
  }

  /**
   * testTheUrlOfTheSite
   *
   * @param mixed $url
   * @param bool  $local
   *
   * @return void
   */
  #[DataProvider('localUrls')]
  public function testTheUrlOfTheSite(mixed $url, bool $local): void
  {
    self::assertSame($local, self::sanitizer('https://site.test/austral-admin/pages')->isLocalUrl($url));
  }

  /**
   * testThePortOfTheRequest
   *
   * @return void
   */
  public function testThePortOfTheRequest(): void
  {
    $sanitizer = self::sanitizer('http://Site.Test:8080/austral-admin/pages');

    self::assertTrue($sanitizer->isLocalUrl('http://site.test:8080/x'));
    self::assertFalse($sanitizer->isLocalUrl('http://site.test/x'), 'Another port (80).');
    self::assertFalse($sanitizer->isLocalUrl('http://site.test:80/x'));
  }

  /**
   * testTheMainRequest
   *
   * @return void
   */
  public function testTheMainRequest(): void
  {
    $requestStack = new RequestStack();
    $requestStack->push(Request::create('https://site.test/austral-admin/pages'));
    $requestStack->push(Request::create('https://sub.site.test/_fragment'));
    $sanitizer = new ActionSanitizer($requestStack);

    self::assertTrue($sanitizer->isLocalUrl('https://site.test/x'));
    self::assertFalse($sanitizer->isLocalUrl('https://sub.site.test/x'), 'The host of the main request, not of a sub request.');
  }

  /**
   * testWithoutRequestOnlyAPathIsOfTheSite
   *
   * @return void
   */
  public function testWithoutRequestOnlyAPathIsOfTheSite(): void
  {
    $sanitizer = new ActionSanitizer(new RequestStack());

    self::assertTrue($sanitizer->isLocalUrl('/x'));
    self::assertFalse($sanitizer->isLocalUrl('https://site.test/x'));
  }

  /**
   * testTheAllowListOfTheAttributes
   *
   * @return void
   */
  public function testTheAllowListOfTheAttributes(): void
  {
    $attributes = self::sanitizer('https://site.test/')->attributes([
      'class' => 'custom',
      'id' => 'my-action',
      'title' => 'Title',
      'aria-describedby' => 'help',
      'data-id' => '7',
      'data-keyboard-shortcut' => 'ctrl+s',
      'DATA-Flag' => true,
      'data-empty' => null,
      'data-confirm' => 'confirm.delete',
      'data-confirm-text' => 'confirm.text',
      'data-confirm-url' => '//evil.com',
      'DATA-CONFIRM-color' => 'tertiary',
      'data-method' => 'post',
      'Data-Method' => 'post',
      'data-url' => '//evil.com',
      'data-reload-trigger' => '',
      'data-reload-trigger-options' => '{}',
      'data-array' => ['a'],
      'onclick' => 'alert(1)',
      'ONCLICK' => 'alert(1)',
      'href' => '//evil.com',
      'target' => '_blank',
      'rel' => 'opener',
      'style' => 'display:none',
      'form' => 'other',
      'formaction' => '//evil.com',
      'formmethod' => 'post',
      'type' => 'submit',
      'name' => 'x',
      'aria label' => 'x',
      'data-x"y' => 'x',
      'data-' => 'x',
      0 => 'x',
    ]);

    self::assertSame([
      'class' => 'custom',
      'id' => 'my-action',
      'title' => 'Title',
      'aria-describedby' => 'help',
      'data-id' => '7',
      'data-keyboard-shortcut' => 'ctrl+s',
      'data-flag' => true,
      'data-empty' => null,
    ], $attributes);
  }

  /**
   * sanitizer
   *
   * @param string $requestUrl URL of the main request
   *
   * @return ActionSanitizer
   */
  private static function sanitizer(string $requestUrl): ActionSanitizer
  {
    $requestStack = new RequestStack();
    $requestStack->push(Request::create($requestUrl));

    return new ActionSanitizer($requestStack);
  }
}
