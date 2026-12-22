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

use Austral\AdminBundle\Tests\Fixtures\Entity\Page;
use Austral\AdminBundle\Tests\Fixtures\MailCollector;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;
use Symfony\Component\DomCrawler\Form;

/**
 * Second step of the login: the code of the method of the user, or a recovery code.
 */
final class TwoFactorLoginTest extends TwoFactorWebTestCase
{
  /**
   * testAUserWithoutMethodLogsInWithHisPassword
   *
   * @return void
   */
  public function testAUserWithoutMethodLogsInWithHisPassword(): void
  {
    $this->submitPassword('admin');
    $this->assertLoggedIn();
    self::assertSame([], $this->sentCodes());
  }

  /**
   * users
   * A root user has all the rights: he needs the code as the others.
   *
   * @return iterable<string, array{string}>
   */
  public static function users(): iterable
  {
    yield 'root' => ['root'];
    yield 'admin' => ['admin'];
  }

  /**
   * testNothingIsOpenBeforeTheCode
   *
   * @param string $username
   *
   * @return void
   */
  #[DataProvider('users')]
  public function testNothingIsOpenBeforeTheCode(string $username): void
  {
    $page = $this->page('Alpha');
    $userId = $this->findUser('editor')->getId();
    $this->enableTotp('editor');
    $this->enableTotp($username);
    $this->submitPassword($username);

    foreach ([
      '/austral-admin/',
      '/austral-admin/me',
      self::URL_ACCOUNT,
      '/austral-admin/pages',
      '/austral-admin/pages/new',
      "/austral-admin/pages/{$page->getId()}/edit",
      '/austral-admin/pages/export.csv',
      '/austral-admin/security/admin-users',
      "/austral-admin/security/admin-users/{$userId}/edit",
    ] as $url)
    {
      $this->client->request('GET', $url);
      self::assertResponseRedirects(self::URL_CODE, null, $url);
    }
    foreach ([
      '/austral-admin/me/theme' => ['interfaceTheme' => 'dark'],
      "/austral-admin/pages/{$page->getId()}/delete" => [],
      "/austral-admin/two-factor/{$userId}/reset" => [],
      self::URL_ACCOUNT => ['two_factor_choose' => ['operation' => 'disable', 'currentPassword' => 'secret']],
    ] as $url => $values)
    {
      $this->client->request('POST', $url, $values);
      self::assertResponseRedirects(self::URL_CODE, null, $url);
    }

    self::assertInstanceOf(Page::class, $this->reload($page));
    self::assertSame('totp', $this->findUser('editor')->getTwoFactorMethod());
    self::assertSame('totp', $this->findUser($username)->getTwoFactorMethod());
    self::assertNotSame('dark', $this->findUser($username)->getInterfaceTheme());
  }

  /**
   * testLoginWithACodeOfTheApplication
   *
   * @param string $username
   *
   * @return void
   */
  #[DataProvider('users')]
  public function testLoginWithACodeOfTheApplication(string $username): void
  {
    [$secret] = $this->enableTotp($username);
    $this->submitPassword($username);

    $this->submitCode($this->wrongTotp($secret));
    self::assertResponseRedirects(self::URL_CODE);
    $crawler = $this->client->followRedirect();
    self::assertStringContainsString('This code is not valid', $crawler->filter('[role="alert"]')->text());
    $this->assertCodeIsAsked('After a wrong code.');

    $code = $this->totp($secret);
    $this->submitCode($code);
    self::assertResponseRedirects('/austral-admin/');
    $this->assertLoggedIn();

    $this->newBrowser();
    $this->submitPassword($username);
    $this->submitCode($code);
    $this->assertCodeIsAsked('A code is used once.');
    $this->clock->sleep(30);
    $this->submitCode($this->totp($secret));
    $this->assertLoggedIn('The next code.');
  }

  /**
   * testThePageOfTheCode
   *
   * @return void
   */
  public function testThePageOfTheCode(): void
  {
    $this->enableTotp('admin');
    $this->submitPassword('admin');
    $crawler = $this->client->request('GET', self::URL_CODE);

    self::assertResponseIsSuccessful();
    self::assertCount(1, $crawler->filter('input[name="_auth_code"][autocomplete="one-time-code"]'));
    self::assertCount(1, $crawler->filter('label[for="two-factor-code"]'));
    self::assertCount(1, $crawler->filter('input[type="checkbox"][name="_trusted"]'));
    self::assertCount(0, $crawler->filter('#two-factor-resend'), 'No code to send again.');
    self::assertCount(0, $crawler->filter('[style]'), 'No style attribute (Content Security Policy).');

    self::assertCount(1, $crawler->filter('a[href="/austral-admin/logout"]'));
    $this->client->request('GET', '/austral-admin/logout');
    self::assertResponseRedirects('/austral-admin/login');
    $this->client->request('GET', self::URL_CODE);
    self::assertResponseRedirects('/austral-admin/login', null, 'No login in progress.');
  }

  /**
   * testTheCodeNeedsItsCsrfToken
   *
   * @return void
   */
  public function testTheCodeNeedsItsCsrfToken(): void
  {
    [$secret] = $this->enableTotp('admin');
    $this->submitPassword('admin');

    foreach ([[], ['_csrf_token' => 'wrong']] as $token)
    {
      $this->client->request('POST', self::URL_CODE.'/check', ['_auth_code' => $this->totp($secret)] + $token);
      $this->assertCodeIsAsked();
    }
    $this->submitCode($this->totp($secret));
    $this->assertLoggedIn('The code was not used.');
  }

  /**
   * testLoginWithARecoveryCode
   *
   * @return void
   */
  public function testLoginWithARecoveryCode(): void
  {
    [, $codes] = $this->enableTotp('admin');
    $this->submitPassword('admin');
    $this->submitCode(strtolower($codes[0]));
    $this->assertLoggedIn();
    self::assertCount(9, $this->findUser('admin')->getTwoFactorRecoveryCodes());

    $this->newBrowser();
    $this->submitPassword('admin');
    $this->submitCode($codes[0]);
    $this->assertCodeIsAsked('Used once.');
    $this->submitCode($codes[1]);
    $this->assertLoggedIn();
    self::assertCount(8, $this->findUser('admin')->getTwoFactorRecoveryCodes());
  }

  /**
   * testTheAttemptsAreLimitedAcrossTheSessions
   *
   * @return void
   */
  public function testTheAttemptsAreLimitedAcrossTheSessions(): void
  {
    [$secret, $codes] = $this->enableTotp('admin');
    for ($i = 0; $i < 5; ++$i)
    {
      $this->newBrowser();
      $this->submitPassword('admin');
      $this->submitCode($this->wrongTotp($secret));
      $this->assertCodeIsAsked();
    }

    $this->newBrowser();
    $this->submitPassword('admin');
    foreach ([$this->totp($secret), $codes[0]] as $code)
    {
      $this->submitCode($code);
      self::assertStringContainsString('15 minutes', $this->client->followRedirect()->filter('[role="alert"]')->text());
      $this->assertCodeIsAsked('Even with a valid code.');
    }

    $this->clock->sleep(900);
    $this->submitPassword('admin');
    $this->submitCode($this->totp($secret));
    $this->assertLoggedIn('After the interval.');
    self::assertCount(10, $this->findUser('admin')->getTwoFactorRecoveryCodes(), 'The recovery code was not used.');
  }

  /**
   * testLoginWithACodeByEmail
   *
   * @return void
   */
  public function testLoginWithACodeByEmail(): void
  {
    $this->enableEmail('admin');
    self::assertCount(1, $this->sentCodes());
    $this->submitPassword('admin');
    $this->client->request('GET', self::URL_CODE);
    $this->client->request('GET', self::URL_CODE);
    self::assertCount(2, $this->sentCodes(), 'Sent once by the login, whatever the number of pages.');

    $code = $this->lastSentCode();
    $this->submitCode($code);
    $this->assertLoggedIn();

    $this->newBrowser();
    $this->submitPassword('admin');
    if ($code !== $this->loginCode())
    {
      $this->submitCode($code);
      $this->assertCodeIsAsked('Used once.');
    }
  }

  /**
   * testACodeByEmailExpires
   *
   * @return void
   */
  public function testACodeByEmailExpires(): void
  {
    $this->enableEmail('admin');
    $this->submitPassword('admin');
    $code = $this->loginCode();

    $this->clock->sleep(599);
    $this->newBrowser();
    $this->submitPassword('admin');
    $this->clock->sleep(1);
    if ($code !== $this->loginCode())
    {
      $this->submitCode($code);
      $this->assertCodeIsAsked('Expired, then replaced.');
    }
    $this->submitCode($this->lastSentCode());
    $this->assertLoggedIn();
  }

  /**
   * testTheSecondStepExpires
   *
   * @return void
   */
  public function testTheSecondStepExpires(): void
  {
    [$secret] = $this->enableTotp('admin');
    $this->submitPassword('admin');
    $this->clock->sleep(3600);

    $this->client->request('GET', self::URL_CODE);
    self::assertResponseRedirects('/austral-admin/login', null, 'The password again.');
    $this->client->request('GET', '/austral-admin/');
    self::assertResponseRedirects('/austral-admin/login');
    $this->submitPassword('admin');
    $this->submitCode($this->totp($secret));
    $this->assertLoggedIn();
  }

  /**
   * testACodeIsSentAgainAfterAMinute
   *
   * @return void
   */
  public function testACodeIsSentAgainAfterAMinute(): void
  {
    $this->enableEmail('admin');
    $this->submitPassword('admin');
    $crawler = $this->client->request('GET', self::URL_CODE);
    self::assertCount(1, $crawler->filter('button[type="submit"][form="two-factor-resend"]'));

    $this->client->submit($crawler->filter('#two-factor-resend')->form());
    self::assertResponseRedirects(self::URL_CODE);
    self::assertStringContainsString('still valid', $this->client->followRedirect()->text());
    self::assertCount(2, $this->sentCodes());

    $this->clock->sleep(60);
    $this->client->submit($this->client->getCrawler()->filter('#two-factor-resend')->form());
    self::assertStringContainsString('A new code was sent', $this->client->followRedirect()->text());
    self::assertCount(3, $this->sentCodes());
    $this->submitCode($this->lastSentCode());
    $this->assertLoggedIn();
  }

  /**
   * testSendingACodeAgainNeedsItsCsrfTokenAndALoginInProgress
   *
   * @return void
   */
  public function testSendingACodeAgainNeedsItsCsrfTokenAndALoginInProgress(): void
  {
    $this->client->request('POST', self::URL_CODE.'/resend');
    self::assertResponseRedirects('/austral-admin/login');

    $this->enableEmail('admin');
    $this->submitPassword('admin');
    $this->loginCode();
    $this->clock->sleep(60);
    $this->client->request('POST', self::URL_CODE.'/resend');
    self::assertResponseStatusCodeSame(403);
    self::assertCount(2, $this->sentCodes());
  }

  /**
   * testATrustedDeviceDoesNotAskForTheCode
   *
   * @return void
   */
  public function testATrustedDeviceDoesNotAskForTheCode(): void
  {
    [$secret] = $this->enableTotp('admin');
    $this->enableTotp('editor');
    $this->submitPassword('admin');
    $this->submitCode($this->totp($secret), true);
    $this->assertLoggedIn();
    $cookie = $this->client->getCookieJar()->get('trusted_device');
    self::assertNotNull($cookie);
    self::assertTrue($cookie->isHttpOnly());

    $this->endSession();
    $this->submitPassword('editor');
    $this->assertCodeIsAsked('The device of another user.');
    $this->endSession();
    $this->submitPassword('admin');
    $this->assertLoggedIn();
  }

  /**
   * testTheTrustedDevicesAreForgottenWithTheMethod
   *
   * @return void
   */
  public function testTheTrustedDevicesAreForgottenWithTheMethod(): void
  {
    [$secret] = $this->enableTotp('admin');
    $this->submitPassword('admin');
    $this->submitCode($this->totp($secret), true);
    $this->assertLoggedIn();

    $this->enableEmail('admin');
    $this->endSession();
    $this->submitPassword('admin');
    $this->assertCodeIsAsked('Another method.');

    $this->submitCode($this->loginCode(), true);
    $this->assertLoggedIn();
    $this->twoFactor()->reset($this->findUser('admin'));
    $this->enableTotp('admin');
    $this->endSession();
    $this->submitPassword('admin');
    $this->assertCodeIsAsked('Removed, then enabled again.');
  }

  /**
   * testTheTrustedDevicesAreForgottenFromMyAccountWhenAsked
   *
   * @return void
   */
  public function testTheTrustedDevicesAreForgottenFromMyAccountWhenAsked(): void
  {
    [$secret] = $this->enableTotp('admin');
    $this->submitPassword('admin');
    $this->submitCode($this->totp($secret), true);

    $this->submitNewPassword('Abcdefg1', 'secret', false);
    $this->endSession();
    $this->submitPassword('admin', false, 'Abcdefg1');
    $this->assertLoggedIn('A new password keeps the trusted devices.');

    $this->submitNewPassword('Abcdefg2', 'Abcdefg1', true);
    $this->assertLoggedIn('The session that forgets the devices stays open.');
    $this->endSession();
    $this->submitPassword('admin', false, 'Abcdefg2');
    $this->assertCodeIsAsked('The devices are forgotten.');
  }

  /**
   * testTheTrustedDevicesAreForgottenWithThePasswordResetWhenAsked
   *
   * @return void
   */
  public function testTheTrustedDevicesAreForgottenWithThePasswordResetWhenAsked(): void
  {
    [$secret] = $this->enableTotp('admin');
    $this->submitPassword('admin');
    $this->submitCode($this->totp($secret), true);
    $this->endSession();

    $this->submitPasswordReset('Abcdefg1', false);
    $this->submitPassword('admin', false, 'Abcdefg1');
    $this->assertLoggedIn('A password reset keeps the trusted devices.');
    $this->endSession();

    $this->clock->sleep(120);
    $this->submitPasswordReset('Abcdefg2', true);
    $this->submitPassword('admin', false, 'Abcdefg2');
    $this->assertCodeIsAsked('The devices are forgotten.');
  }

  /**
   * testTheBoxIsOnlyForAUserWithAMethod
   *
   * @return void
   */
  public function testTheBoxIsOnlyForAUserWithAMethod(): void
  {
    $this->login('admin');
    self::assertCount(0, $this->client->request('GET', '/austral-admin/me')->filter('[name="form[forgetTrustedDevices]"]'));
    $this->endSession();
    self::assertCount(0, $this->passwordResetPage()->filter('[name="forget_trusted_devices"]'));
  }

  /**
   * submitNewPassword
   *
   * @param string $password
   * @param string $current
   * @param bool   $forget
   *
   * @return void
   */
  private function submitNewPassword(string $password, string $current, bool $forget): void
  {
    $form = $this->client->request('GET', '/austral-admin/me')->filter('#austral-admin-form')->form([
      'form[plainPassword][first]' => $password,
      'form[plainPassword][second]' => $password,
      'form[currentPassword]' => $current,
    ]);
    $this->tick($form, 'form[forgetTrustedDevices]', $forget);
    $this->client->submit($form);
    self::assertResponseRedirects();
  }

  /**
   * submitPasswordReset
   *
   * @param string $password
   * @param bool   $forget
   *
   * @return void
   */
  private function submitPasswordReset(string $password, bool $forget): void
  {
    $form = $this->passwordResetPage()->filter('form')->form(['password' => $password, 'password_confirmation' => $password]);
    $this->tick($form, 'forget_trusted_devices', $forget);
    $this->client->submit($form);
    self::assertResponseRedirects('/austral-admin/login');
  }

  /**
   * passwordResetPage
   *
   * @return Crawler The page of the last reset link of "admin"
   */
  private function passwordResetPage(): Crawler
  {
    $this->client->submit($this->client->request('GET', '/austral-admin/password/forgot')->filter('form')->form(['login' => 'admin']));
    $collector = static::getContainer()->get(MailCollector::class);
    self::assertInstanceOf(MailCollector::class, $collector);
    $urls = $collector->passwordResetUrls;
    self::assertNotSame([], $urls);
    $crawler = $this->client->request('GET', $urls[array_key_last($urls)]);
    self::assertResponseIsSuccessful();

    return $crawler;
  }

  /**
   * tick
   *
   * @param Form   $form
   * @param string $name
   * @param bool   $checked
   *
   * @return void
   */
  private function tick(Form $form, string $name, bool $checked): void
  {
    $field = $form[$name];
    self::assertInstanceOf(ChoiceFormField::class, $field);
    self::assertNull($field->getValue(), 'Not checked by default.');
    if ($checked)
    {
      $field->tick();
    }
  }

  /**
   * testTheDeviceIsTrustedOnlyWhenItIsAsked
   *
   * @return void
   */
  public function testTheDeviceIsTrustedOnlyWhenItIsAsked(): void
  {
    [$secret] = $this->enableTotp('admin');
    $this->submitPassword('admin');
    $this->submitCode($this->totp($secret));

    $this->assertLoggedIn();
    self::assertNull($this->client->getCookieJar()->get('trusted_device'));
  }

  /**
   * testASecretThatCannotBeDecryptedIsAnErrorOfThePage
   *
   * @return void
   */
  public function testASecretThatCannotBeDecryptedIsAnErrorOfThePage(): void
  {
    [$secret] = $this->enableTotp('admin');
    $this->updateUser('admin', ['twoFactorSecret' => base64_encode(str_repeat('a', 80))]);
    $this->submitPassword('admin');

    $this->submitCode($this->totp($secret));
    self::assertResponseRedirects(self::URL_CODE);
    $alert = $this->client->followRedirect()->filter('[role="alert"]');
    self::assertCount(1, $alert);
    self::assertStringNotContainsString('encryption_key', $alert->text());
    $this->assertCodeIsAsked();
  }

  /**
   * testRememberMeWaitsForTheCode
   *
   * @return void
   */
  public function testRememberMeWaitsForTheCode(): void
  {
    [$secret] = $this->enableTotp('admin');
    $this->submitPassword('admin', true);
    self::assertNull($this->client->getCookieJar()->get('REMEMBERME'), 'The password alone is not remembered.');

    $this->submitCode($this->totp($secret));
    self::assertNotNull($this->client->getCookieJar()->get('REMEMBERME'));
    $this->endSession();
    $this->assertLoggedIn('Remembered after the two steps.');

    $this->enableEmail('admin');
    $this->endSession();
    $this->client->request('GET', '/austral-admin/');
    self::assertResponseRedirects('/austral-admin/login', null, 'Forgotten with the previous method.');
  }

  /**
   * testABrowserRememberedBeforeTheActivationIsForgotten
   *
   * @return void
   */
  public function testABrowserRememberedBeforeTheActivationIsForgotten(): void
  {
    $this->submitPassword('admin', true);
    self::assertNotNull($this->client->getCookieJar()->get('REMEMBERME'));

    $this->enableTotp('admin');
    $this->endSession();
    $this->client->request('GET', '/austral-admin/');
    self::assertResponseRedirects('/austral-admin/login');
  }

  /**
   * testALoginLinkNeedsTheCode
   *
   * @param string $username
   *
   * @return void
   */
  #[DataProvider('users')]
  public function testALoginLinkNeedsTheCode(string $username): void
  {
    [$secret] = $this->enableTotp($username);
    $this->client->submit($this->client->request('GET', '/austral-admin/login/link')->filter('form')->form(['login' => $username]));
    $collector = static::getContainer()->get(MailCollector::class);
    self::assertInstanceOf(MailCollector::class, $collector);
    self::assertCount(1, $collector->loginLinkUrls);

    $this->client->submit($this->client->request('GET', $collector->loginLinkUrls[0])->filter('form')->form());
    $this->assertCodeIsAsked();
    $this->submitCode($this->totp($secret));
    $this->assertLoggedIn();
  }
}
