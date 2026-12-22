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

use Austral\AdminBundle\Tests\Fixtures\Entity\User;
use Austral\AdminBundle\Tests\Fixtures\MailCollector;
use Austral\SecurityBundle\TwoFactor\TwoFactorManager;
use OTPHP\TOTP;
use Symfony\Component\BrowserKit\Cookie;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;

/**
 * The test application with the two-factor authentication, at a frozen time ($clock).
 */
abstract class TwoFactorWebTestCase extends AdminWebTestCase
{
  use ClockSensitiveTrait;

  protected const string URL_CODE = '/austral-admin/login/2fa';
  protected const string URL_ACCOUNT = '/austral-admin/me';
  protected const string URL_FIELDSET = self::URL_ACCOUNT.'#austral-two-factor';

  /**
   * @var MockClock
   */
  protected MockClock $clock;

  /**
   * {@inheritDoc}
   */
  protected static function adminConfig(): array
  {
    return ['security' => ['two_factor' => true]];
  }

  /**
   * {@inheritDoc}
   */
  protected function setUp(): void
  {
    $clock = self::mockTime();
    self::assertInstanceOf(MockClock::class, $clock);
    $this->clock = $clock;
    parent::setUp();
  }

  /**
   * twoFactor
   *
   * @return TwoFactorManager
   */
  protected function twoFactor(): TwoFactorManager
  {
    /* @var TwoFactorManager */
    return static::getContainer()->get('austral.security.two_factor');
  }

  /**
   * sentCodes
   *
   * @return list<string>
   */
  protected function sentCodes(): array
  {
    $collector = static::getContainer()->get(MailCollector::class);
    self::assertInstanceOf(MailCollector::class, $collector);

    return $collector->twoFactorCodes;
  }

  /**
   * lastSentCode
   * At the login, the page of the code sends it: open it before.
   *
   * @return string
   */
  protected function lastSentCode(): string
  {
    $codes = $this->sentCodes();
    self::assertNotSame([], $codes, 'No code sent.');

    return $codes[array_key_last($codes)];
  }

  /**
   * loginCode
   *
   * @return string The code sent by the page of the second step
   */
  protected function loginCode(): string
  {
    $this->client->request('GET', self::URL_CODE);
    self::assertResponseIsSuccessful();

    return $this->lastSentCode();
  }

  /**
   * enableTotp
   * With the previous code of the application: the current one can still be used.
   *
   * @param string $username
   *
   * @return array{string, list<string>} Secret and recovery codes
   */
  protected function enableTotp(string $username): array
  {
    $user = $this->findUser($username);
    $secret = $this->twoFactor()->startTotp($user)->secret;

    return [$secret, $this->twoFactor()->confirm($user, TwoFactorManager::METHOD_TOTP, $this->totp($secret, -30))];
  }

  /**
   * enableEmail
   *
   * @param string $username
   *
   * @return void
   */
  protected function enableEmail(string $username): void
  {
    $user = $this->findUser($username);
    $this->twoFactor()->startEmail($user);
    $this->twoFactor()->confirm($user, TwoFactorManager::METHOD_EMAIL, $this->lastSentCode());
  }

  /**
   * updateUser
   * Two-factor columns written in the database, as a user of another configuration (the entity has no setter).
   *
   * @param string                $username
   * @param array<string, string> $values   By field
   *
   * @return void
   */
  protected function updateUser(string $username, array $values): void
  {
    $query = $this->doctrine()->createQueryBuilder()->update(User::class, 'user')->where('user.username = :username')->setParameter('username', $username);
    foreach ($values as $field => $value)
    {
      $query->set("user.{$field}", ":{$field}")->setParameter($field, $value);
    }
    $query->getQuery()->execute();
    $this->doctrine()->clear();
  }

  /**
   * totp
   *
   * @param string $secret
   * @param int    $offset
   *
   * @return string
   */
  protected function totp(string $secret, int $offset = 0): string
  {
    self::assertNotSame('', $secret);

    return TOTP::createFromSecret($secret, Clock::get())->at(max(0, $this->clock->now()->getTimestamp() + $offset));
  }

  /**
   * wrongTotp
   *
   * @param string $secret
   *
   * @return string A code that is none of those accepted now
   */
  protected function wrongTotp(string $secret): string
  {
    $valid = [$this->totp($secret, -30), $this->totp($secret), $this->totp($secret, 30)];

    return array_values(array_diff(['000000', '000001', '000002', '000003'], $valid))[0];
  }

  /**
   * submitPassword
   * First step of the login, with the form.
   *
   * @param string $username
   * @param bool   $remember
   * @param string $password
   *
   * @return void
   */
  protected function submitPassword(string $username, bool $remember = false, string $password = 'secret'): void
  {
    $form = $this->client->request('GET', '/austral-admin/login')->filter('form')->form(['_username' => $username, '_password' => $password]);
    if ($remember)
    {
      $field = $form['_remember_me'];
      self::assertInstanceOf(ChoiceFormField::class, $field);
      $field->tick();
    }
    $this->client->submit($form);
    self::assertResponseRedirects();
  }

  /**
   * submitCode
   * Second step of the login, with the form.
   *
   * @param string $code
   * @param bool   $trusted
   *
   * @return void
   */
  protected function submitCode(string $code, bool $trusted = false): void
  {
    $crawler = $this->client->request('GET', self::URL_CODE);
    self::assertResponseIsSuccessful();
    $form = $crawler->filter('form[action="'.self::URL_CODE.'/check"]')->form(['_auth_code' => $code]);
    if ($trusted)
    {
      $field = $form['_trusted'];
      self::assertInstanceOf(ChoiceFormField::class, $field);
      $field->tick();
    }
    $this->client->submit($form);
    self::assertResponseRedirects();
  }

  /**
   * submitChoice
   * The form of the account that starts an operation, with the current password.
   *
   * @param string $operation
   * @param string $password
   *
   * @return void
   */
  protected function submitChoice(string $operation, string $password = 'secret'): void
  {
    $this->client->submit($this->client->request('GET', self::URL_ACCOUNT.'?two_factor_restart=1')->filter('form[name="two_factor_choose"]')->form([
      'two_factor_choose[operation]' => $operation,
      'two_factor_choose[currentPassword]' => $password,
    ]));
  }

  /**
   * submitConfirmation
   *
   * @param string $code
   *
   * @return Crawler
   */
  protected function submitConfirmation(string $code): Crawler
  {
    return $this->client->submit($this->client->request('GET', self::URL_ACCOUNT)->filter('form[name="two_factor_confirm"]')->form(['two_factor_confirm[code]' => $code]));
  }

  /**
   * endSession
   *
   * @return void
   */
  protected function endSession(): void
  {
    $this->client->getCookieJar()->expire('MOCKSESSID');
  }

  /**
   * useCookies
   *
   * @param array<Cookie> $cookies Of another browser
   *
   * @return void
   */
  protected function useCookies(array $cookies): void
  {
    $this->newBrowser();
    foreach ($cookies as $cookie)
    {
      $this->client->getCookieJar()->set($cookie);
    }
  }

  /**
   * newBrowser
   *
   * @return void
   */
  protected function newBrowser(): void
  {
    $this->client->getCookieJar()->clear();
  }

  /**
   * assertLoggedIn
   *
   * @param string $message
   *
   * @return void
   */
  protected function assertLoggedIn(string $message = ''): void
  {
    $this->client->request('GET', '/austral-admin/');
    self::assertResponseIsSuccessful($message);
  }

  /**
   * assertCodeIsAsked
   *
   * @param string $message
   *
   * @return void
   */
  protected function assertCodeIsAsked(string $message = ''): void
  {
    $this->client->request('GET', '/austral-admin/');
    self::assertResponseRedirects(self::URL_CODE, null, $message);
  }
}
