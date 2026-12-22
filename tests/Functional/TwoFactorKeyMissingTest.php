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

use PHPUnit\Framework\Attributes\DataProvider;

/**
 * austral_security.two_factor.encryption_key missing: the pages tell it, without error 500. The kernel writes the
 * critical messages of the log on the output of the tests.
 */
final class TwoFactorKeyMissingTest extends TwoFactorWebTestCase
{
  /**
   * {@inheritDoc}
   */
  protected static function twoFactorConfig(): array
  {
    return ['encryption_key' => null];
  }

  /**
   * methods
   *
   * @return iterable<string, array{string}>
   */
  public static function methods(): iterable
  {
    yield 'totp' => ['totp'];
    yield 'email' => ['email'];
  }

  /**
   * testAMethodIsNotEnabled
   *
   * @param string $method
   *
   * @return void
   */
  #[DataProvider('methods')]
  public function testAMethodIsNotEnabled(string $method): void
  {
    $this->login('admin');
    $this->submitChoice($method);
    self::assertResponseRedirects(self::URL_FIELDSET);

    $text = $this->client->followRedirect()->text();
    self::assertResponseIsSuccessful();
    self::assertStringContainsString('The two-factor authentication is not available', $text);
    self::assertStringNotContainsString('encryption_key', $text);
    self::assertNull($this->findUser('admin')->getTwoFactorMethod());
  }

  /**
   * testTheCodeIsStillAskedAtTheLogin
   *
   * @param string $method
   *
   * @return void
   */
  #[DataProvider('methods')]
  public function testTheCodeIsStillAskedAtTheLogin(string $method): void
  {
    $this->updateUser('admin', ['twoFactorMethod' => $method, 'twoFactorSecret' => 'encrypted']);
    $this->submitPassword('admin');

    foreach (['123456', '2222-2222-2222'] as $code)
    {
      $this->submitCode($code);
      self::assertResponseRedirects(self::URL_CODE);
      self::assertCount(1, $this->client->followRedirect()->filter('[role="alert"]'));
      $this->assertCodeIsAsked('Never opened because of the configuration.');
    }
  }
}
