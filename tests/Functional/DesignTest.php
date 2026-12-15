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
 * The pages of the admin use the build of the project (entry austral-admin, read from the entrypoints.json of the
 * option austral_admin.build) and the form theme of design-bundle. Strict Content Security Policy: an inline style or
 * script is only allowed with the nonce of the CSP (attribute nonce, managed by http-bundle), never without it.
 */
final class DesignTest extends AdminWebTestCase
{
  public function testTheLayoutLoadsTheBuildOfTheProject(): void
  {
    $this->login('root');

    $crawler = $this->client->request('GET', '/austral-admin/');

    self::assertResponseIsSuccessful();
    self::assertGreaterThan(0, $crawler->filter('link[rel="stylesheet"][href="/build/austral-admin.css"]')->count());
    self::assertGreaterThan(0, $crawler->filter('script[src="/build/austral-admin.js"][defer]')->count());
  }

  public function testThePagesHaveNoInlineStyleNorScript(): void
  {
    $this->login('root');
    $page = $this->page('Home');

    foreach (['/austral-admin/', '/austral-admin/pages', '/austral-admin/pages/new', "/austral-admin/pages/{$page->getId()}/edit", '/austral-admin/me'] as $url)
    {
      $crawler = $this->client->request('GET', $url);
      self::assertResponseIsSuccessful($url);
      self::assertSame(0, $crawler->filter('style:not([nonce])')->count(), "Inline style without the CSP nonce on {$url}.");
      self::assertSame(0, $crawler->filter('script:not([src]):not([nonce])')->count(), "Inline script without the CSP nonce on {$url}.");
      self::assertSame(0, $crawler->filter('[onclick], [onsubmit], [onchange]')->count(), "Inline event handler on {$url}.");
    }
  }

  public function testTheLoginPageHasNoInlineScript(): void
  {
    $crawler = $this->client->request('GET', '/austral-admin/login');

    self::assertResponseIsSuccessful();
    self::assertSame(0, $crawler->filter('style:not([nonce]), script:not([src]):not([nonce])')->count(), 'Inline style or script without the CSP nonce on the login page.');
  }

  public function testTheFormsToConfirmHaveTheTextsOfTheConfirmation(): void
  {
    $this->login('root');
    $page = $this->page('Home');

    $crawler = $this->client->request('GET', "/austral-admin/pages/{$page->getId()}/edit");

    $form = $crawler->filter('form[action$="/duplicate"][data-confirm]');
    self::assertSame(1, $form->count());
    self::assertSame('Duplicate this element?', $form->attr('data-confirm'));
    self::assertSame('Confirm', $form->attr('data-confirm-yes'));
    self::assertSame('Cancel', $form->attr('data-confirm-no'));
  }

  public function testTheDeletionOfTheFormIsInAModal(): void
  {
    $this->login('root');
    $page = $this->page('Home');

    $crawler = $this->client->request('GET', "/austral-admin/pages/{$page->getId()}/edit");

    $button = $crawler->filter('header.headband .headband-actions button.austral-admin-delete[data-modal-open="austral-admin-delete"]');
    self::assertSame(1, $button->count(), 'The button of the deletion next to the buttons of the form.');
    self::assertSame('Delete', trim($button->filter('.entitled')->text()));
    $form = $crawler->filter('#austral-admin-delete.modal-area form.austral-admin-delete-form[method="post"][action$="/delete"]');
    self::assertSame(1, $form->count(), 'The form of the deletion is in the modal.');
    self::assertSame(0, $form->filter('[data-confirm]')->count() + $crawler->filter('form[action$="/delete"][data-confirm]')->count(), 'The modal is the confirmation.');
    self::assertSame(1, $form->filter('input[name="_token"]')->count());
    self::assertSame('Delete this element?', $crawler->filter('#austral-admin-delete-title')->text());
    self::assertSame('The element is deleted for good, this cannot be undone.', trim($form->filter('.modal-confirm-text')->text()), 'The text after the title.');
    self::assertSame(1, $form->filter('button[type="submit"]')->count());
    self::assertStringContainsString('color-tertiary', (string) $form->filter('button[type="submit"]')->attr('class'), 'The confirm button of the deletion in the danger color.');
    self::assertSame(0, $crawler->filter('form[name="form"] form')->count(), 'No form in the form of the entity.');
  }

  public function testTheFormHasItsColumnOnTheRight(): void
  {
    $this->login('root');
    $page = $this->page('Home');

    $crawler = $this->client->request('GET', "/austral-admin/pages/{$page->getId()}/edit");

    $aside = $crawler->filter('form[name="form"].austral-admin-form > aside.austral-admin-aside');
    self::assertSame(1, $aside->count(), 'The column on the right, in the form.');
    self::assertSame(1, $crawler->filter('main#austral-admin-content > form#austral-admin-form > .austral-admin-form-main > header.headband')->count(), 'In the main content, the form: the headband at the top of its main column.');
    self::assertSame(1, $crawler->filter('form#austral-admin-form > .austral-admin-form-main > header.headband + .fields-container')->count(), 'The fields of the main column after the headband.');
    self::assertSame(0, $crawler->filter('form#austral-admin-form .austral-admin-topbar, form#austral-admin-form main')->count(), 'The form no longer wraps the page.');
    self::assertSame(1, $crawler->filter('main#austral-admin-content > form#austral-admin-form ~ .austral-admin-delete-modal')->count(), 'The modal of the deletion after the form, in the main content.');
    self::assertSame(['stay', 'back'], $aside->filter('.austral-admin-aside-buttons button[type="submit"][name="_save"]')->each(static fn ($button): string => (string) $button->attr('value')), 'The buttons of the form in the column.');
    self::assertSame('/austral-admin/pages', $aside->filter('.austral-admin-aside-buttons a.button')->attr('href'), 'Cancel: back to the list.');
    self::assertSame(0, $crawler->filter('header.headband button[name="_save"]')->count(), 'No more in the headband.');

    $actions = $crawler->filter('header.headband .headband-actions .austral-admin-action');
    self::assertSame(['publish', 'create', 'duplicate', 'delete'], $actions->each(static fn ($action): string => match (true)
    {
      str_contains((string) $action->attr('class'), 'austral-admin-publish') => 'publish',
      str_contains((string) $action->attr('class'), 'austral-admin-create') => 'create',
      str_contains((string) $action->attr('class'), 'austral-admin-duplicate') => 'duplicate',
      str_contains((string) $action->attr('class'), 'austral-admin-delete') => 'delete',
      default => (string) $action->attr('class'),
    }), 'The extra action of the module (publish), then create, duplicate, delete: the actions granted to root, in this order, as in 3.1.');
    self::assertSame(3, $actions->filter('.picto svg')->count(), 'Pictos.');
    self::assertSame("/austral-admin/pages/{$page->getId()}/publish", $actions->filter('.austral-admin-publish')->attr('href'), 'The extra action: a link to its URL.');
    self::assertSame('/austral-admin/pages/new', $actions->filter('.austral-admin-create')->attr('href'));
    self::assertSame('austral-admin-action-duplicate', $actions->filter('.austral-admin-duplicate')->attr('form'), 'Duplicate: sends the form of the duplication, outside of the form of the entity.');
    self::assertSame(1, $crawler->filter('body form#austral-admin-action-duplicate[action$="/duplicate"][data-confirm] input[name="_token"]')->count());
    self::assertSame(0, $crawler->filter('form[name="form"] #austral-admin-action-duplicate')->count());
  }
}
