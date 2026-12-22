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
 * A root user removes the two-factor authentication of another user.
 */
final class TwoFactorResetTest extends TwoFactorWebTestCase
{
  /**
   * {@inheritDoc}
   */
  protected static function editorRoles(): array
  {
    return ['ROLE_PAGES', 'ROLE_SECURITY', 'ROLE_SECURITY_ADMIN_USERS', 'ROLE_SECURITY_ADMIN_USERS_EDIT'];
  }

  /**
   * testRootRemovesTheTwoFactorAuthenticationOfAUser
   *
   * @return void
   */
  public function testRootRemovesTheTwoFactorAuthenticationOfAUser(): void
  {
    $this->enableTotp('admin');
    $this->login('root');

    $this->client->request('GET', $this->url('admin'));
    self::assertResponseStatusCodeSame(405);
    $this->client->request('POST', $this->url('admin'));
    self::assertResponseStatusCodeSame(403, 'Without the CSRF token.');
    self::assertSame('totp', $this->findUser('admin')->getTwoFactorMethod());

    $this->client->request('POST', $this->url('admin'), ['_token' => $this->csrfToken()]);
    self::assertResponseRedirects();
    $admin = $this->findUser('admin');
    self::assertNull($admin->getTwoFactorMethod());
    self::assertNull($admin->getTwoFactorSecret());
    self::assertSame([], $admin->getTwoFactorRecoveryCodes());

    $this->newBrowser();
    $this->submitPassword('admin');
    $this->assertLoggedIn();
  }

  /**
   * testTheOtherUsersAreRefused
   *
   * @param string $username
   *
   * @return void
   */
  #[DataProvider('otherUsers')]
  public function testTheOtherUsersAreRefused(string $username): void
  {
    $this->enableTotp('root');
    $this->enableTotp($username);
    $this->login($username);
    $token = $this->csrfToken();

    foreach (['root', $username] as $target)
    {
      $this->client->request('POST', $this->url($target), ['_token' => $token]);
      self::assertResponseStatusCodeSame(403);
      self::assertSame('totp', $this->findUser($target)->getTwoFactorMethod());
    }
  }

  /**
   * otherUsers
   *
   * @return iterable<string, array{string}>
   */
  public static function otherUsers(): iterable
  {
    yield 'an administrator' => ['admin'];
    yield 'an editor of the users' => ['editor'];
  }

  /**
   * testRootDoesNotRemoveHisOwn
   *
   * @return void
   */
  public function testRootDoesNotRemoveHisOwn(): void
  {
    $this->enableTotp('root');
    $this->login('root');

    $this->client->request('POST', $this->url('root'), ['_token' => $this->csrfToken()]);
    self::assertResponseStatusCodeSame(403, 'His own needs his password, in his account.');
    self::assertSame('totp', $this->findUser('root')->getTwoFactorMethod());
  }

  /**
   * testAnUnknownUserIsNotFound
   *
   * @return void
   */
  public function testAnUnknownUserIsNotFound(): void
  {
    $this->login('root');
    $this->client->request('POST', '/austral-admin/two-factor/unknown/reset', ['_token' => $this->csrfToken()]);
    self::assertResponseStatusCodeSame(404);
  }

  /**
   * testTheRedirectionStaysOnTheSite
   *
   * @return void
   */
  public function testTheRedirectionStaysOnTheSite(): void
  {
    $this->login('root');
    $token = $this->csrfToken();

    $this->client->request('POST', $this->url('admin'), ['_token' => $token], [], ['HTTP_REFERER' => 'http://localhost/austral-admin/pages']);
    self::assertResponseRedirects('/austral-admin/pages');
    $this->client->request('POST', $this->url('admin'), ['_token' => $token], [], ['HTTP_REFERER' => 'http://localhost.example.com/']);
    self::assertResponseRedirects('/austral-admin/');
  }

  /**
   * url
   *
   * @param string $username
   *
   * @return string
   */
  private function url(string $username): string
  {
    return "/austral-admin/two-factor/{$this->findUser($username)->getId()}/reset";
  }
}
