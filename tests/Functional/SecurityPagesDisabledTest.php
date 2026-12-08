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

/**
 * austral_admin.security.login_link and password_reset false: the firewall keeps its login_link, the pages are
 * not there.
 */
final class SecurityPagesDisabledTest extends AdminWebTestCase
{
  /**
   * @return array<string, mixed>
   */
  protected static function adminConfig(): array
  {
    return ['security' => ['login_link' => false, 'password_reset' => false]];
  }

  public function testNoLinkOnTheLoginPage(): void
  {
    $crawler = $this->client->request('GET', '/austral-admin/login');
    self::assertResponseIsSuccessful();
    self::assertCount(0, $crawler->filter('a[href="/austral-admin/login/link"]'));
    self::assertCount(0, $crawler->filter('a[href="/austral-admin/password/forgot"]'));
  }

  public function testThePagesAreNotFound(): void
  {
    foreach (['/austral-admin/login/link', '/austral-admin/login/link/check', '/austral-admin/password/forgot'] as $url)
    {
      $this->client->request('GET', $url);
      self::assertResponseStatusCodeSame(404, $url);
    }
  }
}
