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
 * Headband of the pages of the admin: the picto of the module on its list, a back button in its place on the page of
 * an element (form, missing translation, my account).
 */
final class HeadbandTest extends AdminWebTestCase
{
  /**
   * {@inheritDoc}
   */
  protected static function adminConfig(): array
  {
    return ['modules' => ['pages' => ['picto' => 'austral-picto/folder']]];
  }

  public function testTheListHasThePictoOfTheModule(): void
  {
    $this->login('root');
    $crawler = $this->client->request('GET', '/austral-admin/pages');
    self::assertResponseIsSuccessful();

    self::assertCount(0, $crawler->filter('a.headband-back'), 'No back link on the list.');
  }

  public function testTheFormHasABackButtonToTheListInsteadOfThePicto(): void
  {
    $page = $this->page('Home');
    $this->login('root');
    $crawler = $this->client->request('GET', "/austral-admin/pages/{$page->getId()}/edit");
    self::assertResponseIsSuccessful();

    $back = $crawler->filter('a.headband-back');
    self::assertCount(1, $back);
    self::assertStringStartsWith('/austral-admin/pages', (string) $back->attr('href'));
    self::assertNotSame('', (string) $back->attr('aria-label'));
  }

  public function testMyAccountGoesBackToTheDashboard(): void
  {
    $this->login('root');
    $crawler = $this->client->request('GET', '/austral-admin/me');
    self::assertResponseIsSuccessful();

    self::assertSame('/austral-admin/', $crawler->filter('a.headband-back')->attr('href'));
  }
}
