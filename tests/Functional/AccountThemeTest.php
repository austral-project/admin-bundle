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
 * Theme of the interface from the account menu: switcher of the header, POST /me/theme with the CSRF token of the
 * admin, for the user of the session only.
 */
final class AccountThemeTest extends AdminWebTestCase
{
  private const string URL = '/austral-admin/me/theme';

  public function testTheAccountMenuHasTheSwitcherOfTheTheme(): void
  {
    $admin = $this->findUser('admin');
    $admin->setInterfaceTheme('dark');
    $this->doctrine()->flush();
    $this->login('admin');

    $crawler = $this->client->request('GET', '/austral-admin/');
    self::assertResponseIsSuccessful();
    $form = $crawler->filter('#toast-account form[data-interface-theme][method="post"][action="'.self::URL.'"]');
    self::assertCount(1, $form);
    self::assertCount(1, $form->filter('input[name="_token"]'));
    self::assertCount(1, $form->filter('.field-row.field-row-switcher .field-container.field-container-type-switcher [data-switcher]'), 'Same row as a ChoiceField of a form.');
    foreach (['auto', 'light', 'dark'] as $theme)
    {
      self::assertCount(1, $form->filter("input[type=\"radio\"][name=\"interfaceTheme\"][value=\"{$theme}\"]"), $theme);
    }
    self::assertCount(1, $form->filter('input[name="interfaceTheme"][value="dark"][checked]'), 'The theme of the user is checked.');
    self::assertStringContainsString('dark', (string) $crawler->filter('body')->attr('class'));
  }

  public function testTheThemeIsSavedForTheUserOfTheSession(): void
  {
    $this->login('admin');
    $token = $this->csrfToken();

    $this->client->request('POST', self::URL, ['_token' => $token, 'interfaceTheme' => 'dark'], [], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);
    self::assertResponseStatusCodeSame(204);
    $this->doctrine()->clear();
    self::assertSame('dark', $this->findUser('admin')->getInterfaceTheme());
    self::assertSame('auto', $this->findUser('root')->getInterfaceTheme(), 'Another user is not changed.');
  }

  public function testWithoutTheScriptTheFormRedirectsToThePageOfTheSite(): void
  {
    $this->login('admin');
    $token = $this->csrfToken();

    $this->client->request('POST', self::URL, ['_token' => $token, 'interfaceTheme' => 'light'], [], ['HTTP_REFERER' => 'http://localhost/austral-admin/me']);
    self::assertResponseRedirects('http://localhost/austral-admin/me');

    $this->client->request('POST', self::URL, ['_token' => $token, 'interfaceTheme' => 'light'], [], ['HTTP_REFERER' => 'https://evil.example.com/']);
    self::assertResponseRedirects('/austral-admin/', null, 'A referer of another site is not followed.');
  }

  public function testAnInvalidRequestChangesNothing(): void
  {
    $this->login('admin');
    $token = $this->csrfToken();

    $this->client->request('POST', self::URL, ['interfaceTheme' => 'dark']);
    self::assertResponseStatusCodeSame(403, 'Without the CSRF token.');
    $this->client->request('POST', self::URL, ['_token' => 'wrong', 'interfaceTheme' => 'dark']);
    self::assertResponseStatusCodeSame(403, 'With a wrong CSRF token.');
    $this->client->request('POST', self::URL, ['_token' => $token, 'interfaceTheme' => 'purple']);
    self::assertResponseStatusCodeSame(400, 'Unknown theme.');
    $this->client->request('GET', self::URL);
    self::assertResponseStatusCodeSame(405);

    $this->doctrine()->clear();
    self::assertSame('auto', $this->findUser('admin')->getInterfaceTheme());
  }

  public function testTheRouteNeedsALoggedInUser(): void
  {
    $this->client->request('POST', self::URL, ['interfaceTheme' => 'dark']);
    self::assertResponseRedirects();
    self::assertStringEndsWith('/austral-admin/login', (string) $this->client->getResponse()->headers->get('Location'));
  }
}
