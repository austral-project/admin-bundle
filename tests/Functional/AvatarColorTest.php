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

use Austral\SecurityBundle\Entity\User as BaseUser;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The color of the user is written in a <style> of the layout: a hexadecimal color only, any other value gives the color by
 * default and never reaches the page (CSS injection).
 */
final class AvatarColorTest extends AdminWebTestCase
{
  /**
   * testAHexadecimalColor
   *
   * @return void
   */
  public function testAHexadecimalColor(): void
  {
    $this->findUser('admin')->setAvatarColor('#1c9152');
    $this->doctrine()->flush();
    $this->login('admin');

    $crawler = $this->client->request('GET', '/austral-admin/');

    self::assertResponseIsSuccessful();
    self::assertStringContainsString('--color-user: #1c9152;', implode("\n", $crawler->filter('head style')->each(static fn ($style): string => $style->text())));
  }

  /**
   * Values saved without the setter of the user (before its check, or by SQL).
   *
   * @return iterable<string, array{string}>
   */
  public static function invalidColors(): iterable
  {
    yield 'end of the rule' => ['red;} body{background:url(https://evil.test/x)}'];
    yield 'end of the style' => ['#abc</style><script>alert(1)</script>'];
    yield 'name of a color' => ['red'];
  }

  /**
   * testAnotherValueIsNotWritten
   *
   * @param string $color
   *
   * @return void
   */
  #[DataProvider('invalidColors')]
  public function testAnotherValueIsNotWritten(string $color): void
  {
    $admin = $this->findUser('admin');
    new \ReflectionProperty(BaseUser::class, 'avatarColor')->setValue($admin, $color);
    $this->doctrine()->flush();
    $this->login('admin');

    $crawler = $this->client->request('GET', '/austral-admin/');

    self::assertResponseIsSuccessful();
    $styles = implode("\n", $crawler->filter('head style')->each(static fn ($style): string => $style->text()));
    self::assertStringContainsString('--color-user: #6FA8DC;', $styles, 'The color by default.');
    self::assertStringNotContainsString("--color-user: {$color}", $styles);
    $content = (string) $this->client->getInternalResponse()->getContent();
    self::assertStringNotContainsString('evil.test', $content);
    self::assertStringNotContainsString('alert(1)', $content);
  }
}
