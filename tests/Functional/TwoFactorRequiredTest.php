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

use Austral\SecurityBundle\Entity\Interfaces\UserInterface;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * austral_security.two_factor.required_roles: the users of the admin must enable a method.
 */
final class TwoFactorRequiredTest extends TwoFactorWebTestCase
{
  /**
   * {@inheritDoc}
   */
  protected static function twoFactorConfig(): array
  {
    return ['required_roles' => [UserInterface::ROLE_ADMIN_ACCESS]];
  }

  /**
   * users
   *
   * @return iterable<string, array{string}>
   */
  public static function users(): iterable
  {
    yield 'root, with the role hierarchy' => ['root'];
    yield 'admin' => ['admin'];
  }

  /**
   * testAUserWithoutMethodOnlyEnablesOne
   *
   * @param string $username
   *
   * @return void
   */
  #[DataProvider('users')]
  public function testAUserWithoutMethodOnlyEnablesOne(string $username): void
  {
    $this->submitPassword($username);
    foreach (['/austral-admin/', '/austral-admin/pages', '/austral-admin/security/admin-users'] as $url)
    {
      $this->client->request('GET', $url);
      self::assertResponseRedirects(self::URL_FIELDSET, null, $url);
    }
    $page = $this->page('Alpha');
    $this->client->request('POST', "/austral-admin/pages/{$page->getId()}/delete");
    self::assertResponseRedirects(self::URL_FIELDSET);
    self::assertNotNull($this->reload($page));

    $crawler = $this->client->request('GET', self::URL_ACCOUNT);
    self::assertResponseIsSuccessful();
    self::assertStringContainsString('Your account needs the two-factor authentication', $crawler->text());
    self::assertGreaterThan(0, $crawler->filter('a[href="/austral-admin/logout"]')->count());

    $this->submitChoice('email');
    $this->submitConfirmation($this->lastSentCode());
    self::assertResponseIsSuccessful();
    $this->assertLoggedIn('Once a method is enabled.');
  }

  /**
   * testTheUserLogsOut
   *
   * @return void
   */
  public function testTheUserLogsOut(): void
  {
    $this->submitPassword('admin');
    $this->client->request('GET', '/austral-admin/logout');
    self::assertResponseRedirects('/austral-admin/login');
    $this->client->request('GET', '/austral-admin/login');
    self::assertResponseIsSuccessful();
  }

  /**
   * testThePagesBeforeTheLoginStayOpen
   *
   * @return void
   */
  public function testThePagesBeforeTheLoginStayOpen(): void
  {
    $this->client->request('GET', '/austral-admin/login/link');
    self::assertResponseIsSuccessful();
    $this->login('admin');
    $this->client->request('GET', '/austral-admin/');
    self::assertResponseRedirects(self::URL_FIELDSET, null, 'Whatever the first step of the login.');
  }

  /**
   * testTheUserDoesNotDisableIt
   *
   * @return void
   */
  public function testTheUserDoesNotDisableIt(): void
  {
    $this->enableTotp('admin');
    $this->login('admin');
    $crawler = $this->client->request('GET', self::URL_ACCOUNT);
    self::assertResponseIsSuccessful();
    self::assertCount(0, $crawler->filter('[name="two_factor_choose[operation]"][value="disable"], [name="two_factor_choose[operation]"] option[value="disable"]'));

    $values = $crawler->filter('form[name="two_factor_choose"]')->form()->getPhpValues();
    $values['two_factor_choose']['operation'] = 'disable';
    $values['two_factor_choose']['currentPassword'] = 'secret';
    $this->client->request('POST', self::URL_ACCOUNT, $values);
    self::assertResponseStatusCodeSame(422, 'Not a choice of the field.');
    self::assertSame('totp', $this->findUser('admin')->getTwoFactorMethod());
  }

  /**
   * testTheCodeIsAskedBeforeAnything
   *
   * @return void
   */
  public function testTheCodeIsAskedBeforeAnything(): void
  {
    $this->enableTotp('admin');
    $this->submitPassword('admin');
    $this->assertCodeIsAsked();
  }
}
