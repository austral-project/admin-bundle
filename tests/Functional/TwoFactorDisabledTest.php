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

use Austral\AdminBundle\Listener\TwoFactorSetupListener;
use Austral\AdminBundle\Page\TwoFactorLoginPage;
use Austral\AdminBundle\Page\TwoFactorPage;
use Austral\SecurityBundle\TwoFactor\TwoFactorManager;

/**
 * Without SchebTwoFactorBundle and with austral_admin.security.two_factor false (default): the admin has no trace of
 * the two-factor authentication.
 */
final class TwoFactorDisabledTest extends AdminWebTestCase
{
  /**
   * testNoService
   *
   * @return void
   */
  public function testNoService(): void
  {
    foreach (['austral.security.two_factor', TwoFactorManager::class, TwoFactorPage::class, TwoFactorLoginPage::class, TwoFactorSetupListener::class] as $id)
    {
      self::assertFalse(static::getContainer()->has($id), $id);
    }
  }

  /**
   * testNoScreen
   *
   * @return void
   */
  public function testNoScreen(): void
  {
    foreach (['/austral-admin/login/2fa' => 'GET', '/austral-admin/login/2fa/check' => 'POST', '/austral-admin/login/2fa/resend' => 'POST'] as $url => $method)
    {
      $this->client->request($method, $url);
      self::assertResponseStatusCodeSame(404, $url);
    }

    $this->client->submit($this->client->request('GET', '/austral-admin/login')->filter('form')->form(['_username' => 'root', '_password' => 'secret']));
    self::assertResponseRedirects('/austral-admin/');
    $crawler = $this->client->request('GET', '/austral-admin/me');
    self::assertResponseIsSuccessful();
    self::assertCount(0, $crawler->filter('#austral-two-factor, #austral-two-factor-form'));

    $admin = $this->findUser('admin');
    $crawler = $this->client->request('GET', "/austral-admin/security/admin-users/{$admin->getId()}/edit");
    self::assertResponseIsSuccessful();
    self::assertCount(0, $crawler->filter('form[action*="two-factor"]'));
    $this->client->request('POST', "/austral-admin/two-factor/{$admin->getId()}/reset", ['_token' => $this->csrfToken()]);
    self::assertResponseStatusCodeSame(404);
  }
}
