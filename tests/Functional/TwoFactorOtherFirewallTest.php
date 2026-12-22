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

use Austral\AdminBundle\Tests\Fixtures\AdminKernel;
use Symfony\Component\HttpKernel\KernelInterface;

/**
 * Another firewall of the application, with the same users, the same secret and the same "remember_me", but without
 * two-factor code.
 */
final class TwoFactorOtherFirewallTest extends TwoFactorWebTestCase
{
  /**
   * {@inheritDoc}
   */
  protected static function createKernel(array $options = []): KernelInterface
  {
    return new AdminKernel('test', false, static::adminConfig(), static::httpConfig(), static::twoFactorConfig(), true);
  }

  /**
   * testItsRememberMeCookieDoesNotOpenTheAdmin
   *
   * @return void
   */
  public function testItsRememberMeCookieDoesNotOpenTheAdmin(): void
  {
    $this->enableTotp('admin');
    $this->client->request('POST', '/website/login', ['_username' => 'admin', '_password' => 'secret']);
    self::assertResponseRedirects();
    self::assertNotNull($this->client->getCookieJar()->get('REMEMBERME'), 'Logged in and remembered with the password only.');

    $this->client->request('GET', '/austral-admin/');
    self::assertResponseRedirects('/austral-admin/login');
    $this->endSession();
    $this->client->request('GET', '/austral-admin/');
    self::assertResponseRedirects('/austral-admin/login');
  }

  /**
   * testTheAdminStillRemembersItsUsers
   *
   * @return void
   */
  public function testTheAdminStillRemembersItsUsers(): void
  {
    [$secret] = $this->enableTotp('admin');
    $this->submitPassword('admin', true);
    $this->submitCode($this->totp($secret));
    $this->endSession();

    $this->assertLoggedIn();
  }
}
