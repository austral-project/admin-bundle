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

use Austral\AdminBundle\Tests\Fixtures\Admin\FormStatusAdmin;

/**
 * The status code of a page rendered by a template (PageAdminEvent::setStatus(): 422 for a form with errors) and the
 * buttons of the template of the forms (variables save and save_back).
 */
final class PageStatusTest extends AdminWebTestCase
{
  /**
   * @return array<string, mixed>
   */
  protected static function adminConfig(): array
  {
    // The extra action "preview" of the module "pages" (template of a page, status of the query) and the page module
    // "statuses"
    return ['modules' => [
      'pages' => ['extendActions' => ['publish' => 'publish', 'preview' => 'preview']],
      'statuses' => [
        'name' => 'Statuses',
        'class' => FormStatusAdmin::class,
        'actions' => ['index' => 'index', 'form' => 'form'],
        'navigation' => ['position' => 40],
      ],
    ]];
  }

  public function testAPageOfAModuleIs200ByDefault(): void
  {
    $this->login('root');

    $crawler = $this->client->request('GET', '/austral-admin/statuses');

    self::assertResponseStatusCodeSame(200);
    self::assertStringContainsString('Statuses of the pages', $crawler->filter('main')->text());
  }

  public function testAPageOfAModuleGivesItsStatus(): void
  {
    $this->login('root');

    $crawler = $this->client->request('GET', '/austral-admin/statuses?status=422');

    self::assertResponseStatusCodeSame(422);
    self::assertStringContainsString('Statuses of the pages', $crawler->filter('main')->text(), 'The template is rendered.');
  }

  public function testAnActionOfAPageModuleGivesItsStatus(): void
  {
    $this->login('root');

    $this->client->request('GET', '/austral-admin/statuses/form');
    self::assertResponseStatusCodeSame(200);

    $this->client->request('GET', '/austral-admin/statuses/form?status=422');
    self::assertResponseStatusCodeSame(422);
  }

  public function testAnExtraActionWithATemplateGivesItsStatus(): void
  {
    $page = $this->page('About');
    $this->login('root');

    $crawler = $this->client->request('GET', "/austral-admin/pages/{$page->getId()}/preview");
    self::assertResponseStatusCodeSame(200);
    self::assertStringContainsString('Preview of About', $crawler->filter('main')->text());

    $crawler = $this->client->request('GET', "/austral-admin/pages/{$page->getId()}/preview?status=422");
    self::assertResponseStatusCodeSame(422);
    self::assertStringContainsString('Preview of About', $crawler->filter('main')->text());
  }

  /**
   * Without the variables: the buttons "save" and "save and go back".
   */
  public function testTheFormHasItsButtonsByDefault(): void
  {
    $this->login('root');

    $crawler = $this->client->request('GET', '/austral-admin/statuses/form');

    self::assertResponseIsSuccessful();
    self::assertSame(['stay', 'back'], $crawler->filter('button[name="_save"]')->each(static fn ($button): string => (string) $button->attr('value')));
    self::assertCount(1, $crawler->filter('.austral-admin-aside-buttons a'), 'The button "cancel".');
  }

  public function testTheFormWithoutTheButtonSaveAndGoBack(): void
  {
    $this->login('root');

    $crawler = $this->client->request('GET', '/austral-admin/statuses/form?save_back=0');

    self::assertSame(['stay'], $crawler->filter('button[name="_save"]')->each(static fn ($button): string => (string) $button->attr('value')));
  }

  /**
   * save false (a form read only): no button to save, the button "cancel" stays.
   */
  public function testTheFormWithoutTheButtonsToSave(): void
  {
    $this->login('root');

    $crawler = $this->client->request('GET', '/austral-admin/statuses/form?save=0');

    self::assertResponseIsSuccessful();
    self::assertCount(0, $crawler->filter('button[name="_save"]'));
    self::assertCount(1, $crawler->filter('.austral-admin-aside-buttons a'), 'The button "cancel" stays.');
    self::assertCount(1, $crawler->filter('form#austral-admin-form input[name="settings[name]"]'), 'The fields stay.');

    $crawler = $this->client->request('GET', '/austral-admin/statuses/form?save=0&save_back=1');
    self::assertCount(0, $crawler->filter('button[name="_save"]'), 'save false hides "save and go back" too.');

    $crawler = $this->client->request('GET', '/austral-admin/statuses/form?save=1');
    self::assertSame(['stay', 'back'], $crawler->filter('button[name="_save"]')->each(static fn ($button): string => (string) $button->attr('value')));
  }
}
