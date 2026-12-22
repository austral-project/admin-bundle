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
use Symfony\Component\DomCrawler\Crawler;

/**
 * My account: the user enables, changes or disables his two-factor authentication.
 */
final class TwoFactorAccountTest extends TwoFactorWebTestCase
{
  /**
   * testTheFieldsetIsInMyAccount
   *
   * @return void
   */
  public function testTheFieldsetIsInMyAccount(): void
  {
    $this->login('admin');
    $crawler = $this->client->request('GET', self::URL_ACCOUNT);
    self::assertResponseIsSuccessful();
    self::assertStringContainsString('no-store', (string) $this->client->getResponse()->headers->get('Cache-Control'));
    self::assertSame(['totp', 'email'], $this->operations($crawler), 'Nothing to disable.');
    self::assertCount(1, $crawler->filter('#form #austral-two-factor input[type="password"][name="two_factor_choose[currentPassword]"]'));
    self::assertCount(0, $crawler->filter('form form'), 'A form is never in a form.');
    $inputs = $crawler->filter('[name^="two_factor_choose["]');
    self::assertGreaterThan(3, $inputs->count());
    self::assertCount($inputs->count(), $inputs->filter('[form="austral-two-factor-form"]'), 'Not the fields of the account.');
    self::assertCount(1, $crawler->filter('button[type="submit"][form="austral-two-factor-form"]'));
  }

  /**
   * testTheAccountIsSavedWithoutTheTwoFactorFields
   *
   * @return void
   */
  public function testTheAccountIsSavedWithoutTheTwoFactorFields(): void
  {
    $this->login('admin');
    $form = $this->client->request('GET', self::URL_ACCOUNT)->filter('#austral-admin-form')->form(['form[firstname]' => 'Ada']);
    self::assertArrayNotHasKey('two_factor_choose', $form->getPhpValues());
    $this->client->submit($form);
    self::assertResponseRedirects(self::URL_ACCOUNT);
    self::assertSame('Ada', $this->findUser('admin')->getFirstname());

    $this->submitChoice('totp');
    self::assertSame('Ada', $this->findUser('admin')->getFirstname(), 'The account is not sent with the two-factor form.');
  }

  /**
   * testAnApplicationIsEnabled
   *
   * @return void
   */
  public function testAnApplicationIsEnabled(): void
  {
    $this->login('admin');
    $this->submitChoice('totp');
    self::assertResponseRedirects(self::URL_FIELDSET);
    $crawler = $this->client->followRedirect();

    $secret = $this->twoFactor()->getPendingTotp($this->findUser('admin'))->secret ?? '';
    self::assertStringContainsString(trim(chunk_split($secret, 4, ' ')), $crawler->text(), 'The key to type in the application.');
    self::assertCount(1, $crawler->filter('img[alt][src^="data:image/svg+xml;base64,"]'), 'The QR code.');
    self::assertCount(1, $crawler->filter('input[name="two_factor_confirm[code]"][autocomplete="one-time-code"]'));
    self::assertNull($this->findUser('admin')->getTwoFactorMethod(), 'Not enabled yet.');

    $this->submitConfirmation($this->wrongTotp($secret));
    self::assertResponseStatusCodeSame(422);
    self::assertStringContainsString('This code is not valid', $this->client->getCrawler()->text());
    self::assertNull($this->findUser('admin')->getTwoFactorMethod());

    $crawler = $this->submitConfirmation($this->totp($secret));
    self::assertResponseIsSuccessful();
    self::assertStringContainsString('no-store', (string) $this->client->getResponse()->headers->get('Cache-Control'));
    self::assertSame('totp', $this->findUser('admin')->getTwoFactorMethod());
    $codes = $this->recoveryCodes($crawler);
    self::assertCount(10, $codes);
    $modal = $crawler->filter('#austral-two-factor-recovery-codes[role="dialog"]');
    self::assertCount(1, $modal);
    self::assertTrue(json_decode((string) $modal->attr('data-modal'), true)['open'] ?? false, 'Open with the page.');
    self::assertCount(1, $crawler->filter('#austral-two-factor [data-modal-open="austral-two-factor-recovery-codes"]'), 'Opened again after it is closed.');
    self::assertSame(['totp', 'email', 'recovery_codes', 'disable'], $this->operations($crawler));
    $this->assertLoggedIn('Still logged in.');

    $crawler = $this->client->request('GET', self::URL_ACCOUNT);
    self::assertStringNotContainsString($codes[0], $crawler->text(), 'Shown once.');
    self::assertSame(['totp', 'email', 'recovery_codes', 'disable'], $this->operations($crawler));

    $this->newBrowser();
    $this->submitPassword('admin');
    $this->submitCode($codes[0]);
    $this->assertLoggedIn('With a code of the page.');
  }

  /**
   * testTheEmailReplacesTheApplication
   *
   * @return void
   */
  public function testTheEmailReplacesTheApplication(): void
  {
    [$secret] = $this->enableTotp('admin');
    $this->login('admin');
    $this->submitChoice('email');
    self::assertStringContainsString('admin@austral.dev', $this->client->followRedirect()->text());
    self::assertSame('totp', $this->findUser('admin')->getTwoFactorMethod(), 'The application works until the code is confirmed.');

    $this->submitConfirmation($this->lastSentCode());
    self::assertResponseIsSuccessful();
    $admin = $this->findUser('admin');
    self::assertSame('email', $admin->getTwoFactorMethod());
    self::assertNull($admin->getTwoFactorSecret(), 'One method at a time.');

    $this->newBrowser();
    $this->submitPassword('admin');
    if ($this->totp($secret) !== $this->loginCode())
    {
      $this->submitCode($this->totp($secret));
      $this->assertCodeIsAsked('The application is forgotten.');
    }
    $this->submitCode($this->lastSentCode());
    $this->assertLoggedIn();
  }

  /**
   * testTheApplicationReplacesTheEmail
   *
   * @return void
   */
  public function testTheApplicationReplacesTheEmail(): void
  {
    $this->enableEmail('admin');
    $this->login('admin');
    $this->submitChoice('totp');
    $secret = $this->twoFactor()->getPendingTotp($this->findUser('admin'))->secret ?? '';
    $this->submitConfirmation($this->totp($secret, -30));
    self::assertResponseIsSuccessful();
    self::assertSame('totp', $this->findUser('admin')->getTwoFactorMethod());

    $this->newBrowser();
    $this->submitPassword('admin');
    $this->submitCode($this->totp($secret));
    self::assertCount(1, $this->sentCodes(), 'No code by email any more.');
    $this->assertLoggedIn();
  }

  /**
   * testTheTwoMethodsAreNotStartedTogether
   * The radio buttons of Symfony keep one value of a list.
   *
   * @return void
   */
  public function testTheTwoMethodsAreNotStartedTogether(): void
  {
    $this->login('admin');
    $values = $this->client->request('GET', self::URL_ACCOUNT)->filter('form[name="two_factor_choose"]')->form()->getPhpValues();
    $values['two_factor_choose']['operation'] = ['totp', 'email'];
    $values['two_factor_choose']['currentPassword'] = 'secret';

    $this->client->request('POST', self::URL_ACCOUNT, $values);
    $started = array_filter([null !== $this->findUser('admin')->getTwoFactorPendingSecret(), [] !== $this->sentCodes()]);
    self::assertLessThanOrEqual(1, \count($started));
    self::assertNull($this->findUser('admin')->getTwoFactorMethod());
  }

  /**
   * operationsOfTheForm
   *
   * @return iterable<string, array{string}>
   */
  public static function operationsOfTheForm(): iterable
  {
    foreach (['totp', 'email', 'recovery_codes', 'disable'] as $operation)
    {
      yield $operation => [$operation];
    }
  }

  /**
   * testEveryOperationNeedsTheCurrentPassword
   *
   * @param string $operation
   *
   * @return void
   */
  #[DataProvider('operationsOfTheForm')]
  public function testEveryOperationNeedsTheCurrentPassword(string $operation): void
  {
    $this->enableTotp('admin');
    $codes = $this->findUser('admin')->getTwoFactorRecoveryCodes();
    $this->login('admin');

    foreach (['', 'wrong'] as $password)
    {
      $this->submitChoice($operation, $password);
      self::assertResponseStatusCodeSame(422);
    }
    $this->assertNothingChanged($codes);
  }

  /**
   * testEveryOperationNeedsTheCsrfToken
   *
   * @param string $operation
   *
   * @return void
   */
  #[DataProvider('operationsOfTheForm')]
  public function testEveryOperationNeedsTheCsrfToken(string $operation): void
  {
    $this->enableTotp('admin');
    $codes = $this->findUser('admin')->getTwoFactorRecoveryCodes();
    $this->login('admin');

    foreach ([[], ['_token' => 'wrong']] as $token)
    {
      $this->client->request('POST', self::URL_ACCOUNT, ['two_factor_choose' => ['operation' => $operation, 'currentPassword' => 'secret'] + $token]);
      self::assertResponseStatusCodeSame(422);
    }
    $this->assertNothingChanged($codes);
  }

  /**
   * testTheConfirmationNeedsTheCsrfToken
   *
   * @return void
   */
  public function testTheConfirmationNeedsTheCsrfToken(): void
  {
    $this->login('admin');
    $this->submitChoice('email');

    $this->client->request('POST', self::URL_ACCOUNT, ['two_factor_confirm' => ['code' => $this->lastSentCode()]]);
    self::assertResponseStatusCodeSame(422);
    self::assertNull($this->findUser('admin')->getTwoFactorMethod());
  }

  /**
   * testTheAttemptsOfTheConfirmationAreLimited
   *
   * @return void
   */
  public function testTheAttemptsOfTheConfirmationAreLimited(): void
  {
    $this->login('admin');
    $this->submitChoice('totp');
    $secret = $this->twoFactor()->getPendingTotp($this->findUser('admin'))->secret ?? '';
    for ($i = 0; $i < 5; ++$i)
    {
      $this->submitConfirmation($this->wrongTotp($secret));
    }

    $this->submitConfirmation($this->totp($secret));
    self::assertResponseStatusCodeSame(422);
    self::assertStringContainsString('try again in 15 minutes', $this->client->getCrawler()->text());
    self::assertNull($this->findUser('admin')->getTwoFactorMethod());
  }

  /**
   * testAnotherMethodIsChosenBeforeTheConfirmation
   *
   * @return void
   */
  public function testAnotherMethodIsChosenBeforeTheConfirmation(): void
  {
    $this->login('admin');
    $this->submitChoice('totp');
    $crawler = $this->client->followRedirect();

    $crawler = $this->client->click($crawler->filter('a[href="'.self::URL_ACCOUNT.'?two_factor_restart=1#austral-two-factor"]')->link());
    self::assertResponseIsSuccessful();
    self::assertCount(0, $crawler->filter('form[name="two_factor_confirm"]'));
    $crawler = $this->client->request('GET', self::URL_ACCOUNT);
    self::assertCount(1, $crawler->filter('form[name="two_factor_choose"]'), 'The application is given up.');

    $this->client->submit($crawler->filter('form[name="two_factor_choose"]')->form(['two_factor_choose[operation]' => 'email', 'two_factor_choose[currentPassword]' => 'secret']));
    self::assertResponseRedirects(self::URL_FIELDSET);
    $this->submitConfirmation($this->lastSentCode());
    self::assertSame('email', $this->findUser('admin')->getTwoFactorMethod());
    self::assertNull($this->findUser('admin')->getTwoFactorPendingSecret());
  }

  /**
   * testTheOtherSessionsAreClosedWhenTheMethodChanges
   *
   * @return void
   */
  public function testTheOtherSessionsAreClosedWhenTheMethodChanges(): void
  {
    $changes = [
      'enabled' => function (): void {
        $this->submitChoice('totp');
        $this->submitConfirmation($this->totp($this->twoFactor()->getPendingTotp($this->findUser('admin'))->secret ?? ''));
      },
      'changed' => function (): void {
        $this->submitChoice('email');
        $this->submitConfirmation($this->lastSentCode());
      },
      'disabled' => fn () => $this->submitChoice('disable'),
    ];
    foreach ($changes as $state => $change)
    {
      $this->newBrowser();
      $this->login('admin');
      $this->assertLoggedIn();
      $other = $this->client->getCookieJar()->all();

      $this->newBrowser();
      $this->login('admin');
      $change();
      $this->assertLoggedIn("{$state}: the session of the change is kept.");

      $this->useCookies($other);
      $this->client->request('GET', '/austral-admin/');
      self::assertResponseRedirects('/austral-admin/login', null, "{$state}: the other session is closed.");
    }
    self::assertNull($this->findUser('admin')->getTwoFactorMethod());
  }

  /**
   * testASecretThatCannotBeDecryptedIsAnErrorOfThePage
   *
   * @return void
   */
  public function testASecretThatCannotBeDecryptedIsAnErrorOfThePage(): void
  {
    $this->login('admin');
    $this->submitChoice('totp');
    $this->updateUser('admin', ['twoFactorPendingSecret' => base64_encode(str_repeat('a', 80))]);

    $this->client->request('GET', self::URL_ACCOUNT);
    self::assertResponseRedirects(self::URL_FIELDSET);
    $crawler = $this->client->followRedirect();
    self::assertResponseIsSuccessful();
    self::assertStringContainsString('The two-factor authentication is not available', $crawler->text());
    self::assertSame(['totp', 'email'], $this->operations($crawler));
  }

  /**
   * testNewRecoveryCodes
   *
   * @return void
   */
  public function testNewRecoveryCodes(): void
  {
    [, $previous] = $this->enableTotp('admin');
    $this->login('admin');
    $this->submitChoice('recovery_codes');
    self::assertResponseIsSuccessful();
    $codes = $this->recoveryCodes($this->client->getCrawler());
    self::assertCount(10, $codes);
    self::assertSame([], array_intersect($previous, $codes));

    $this->newBrowser();
    $this->submitPassword('admin');
    $this->submitCode($previous[0]);
    $this->assertCodeIsAsked('Replaced.');
    $this->submitCode($codes[0]);
    $this->assertLoggedIn();
  }

  /**
   * testDisable
   *
   * @return void
   */
  public function testDisable(): void
  {
    $this->enableTotp('admin');
    $this->login('admin');
    $this->submitChoice('disable');
    self::assertResponseRedirects(self::URL_FIELDSET);
    self::assertStringContainsString('The two-factor authentication is disabled.', $this->client->followRedirect()->text());
    self::assertNull($this->findUser('admin')->getTwoFactorMethod());

    $this->newBrowser();
    $this->submitPassword('admin');
    $this->assertLoggedIn('The password only.');
  }

  /**
   * operations
   *
   * @param Crawler $crawler
   *
   * @return list<string>
   */
  private function operations(Crawler $crawler): array
  {
    return $crawler->filter('input[name="two_factor_choose[operation]"], select[name="two_factor_choose[operation]"] option:not([value=""])')->each(static fn (Crawler $choice): string => (string) $choice->attr('value'));
  }

  /**
   * recoveryCodes
   *
   * @param Crawler $crawler
   *
   * @return list<string>
   */
  private function recoveryCodes(Crawler $crawler): array
  {
    return explode("\n", (string) $crawler->filter('#austral-two-factor-recovery-codes [data-clipboard-value]')->attr('data-clipboard-value'));
  }

  /**
   * assertNothingChanged
   *
   * @param list<string> $codes Fingerprints of the recovery codes
   *
   * @return void
   */
  private function assertNothingChanged(array $codes): void
  {
    $this->doctrine()->clear();
    $admin = $this->findUser('admin');
    self::assertSame('totp', $admin->getTwoFactorMethod());
    self::assertNull($admin->getTwoFactorPendingSecret());
    self::assertSame($codes, $admin->getTwoFactorRecoveryCodes());
    self::assertSame([], $this->sentCodes());
  }
}
