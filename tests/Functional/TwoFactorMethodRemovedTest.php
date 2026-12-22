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

/**
 * austral_security.two_factor.methods without the method of a user whose role needs one: he logs in with it, then must
 * enable another one.
 */
final class TwoFactorMethodRemovedTest extends TwoFactorWebTestCase
{
  /**
   * {@inheritDoc}
   */
  protected static function twoFactorConfig(): array
  {
    return ['methods' => ['totp'], 'required_roles' => [UserInterface::ROLE_ADMIN_ACCESS]];
  }

  /**
   * testTheUserEnablesAnotherMethod
   *
   * @return void
   */
  public function testTheUserEnablesAnotherMethod(): void
  {
    $this->updateUser('admin', ['twoFactorMethod' => 'email']);
    $this->submitPassword('admin');
    $this->assertCodeIsAsked('Still two steps.');
    $this->submitCode($this->loginCode());

    $this->client->request('GET', '/austral-admin/');
    self::assertResponseRedirects(self::URL_FIELDSET);
    $crawler = $this->client->followRedirect();
    self::assertResponseIsSuccessful();
    self::assertCount(0, $crawler->filter('[name="two_factor_choose[operation]"][value="email"], [name="two_factor_choose[operation]"] option[value="email"]'));

    $this->submitChoice('totp');
    $this->submitConfirmation($this->totp($this->twoFactor()->getPendingTotp($this->findUser('admin'))->secret ?? ''));
    self::assertResponseIsSuccessful();
    $this->assertLoggedIn();
  }
}
