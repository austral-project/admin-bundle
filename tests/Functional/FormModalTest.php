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

use Austral\AdminBundle\Controller\AbstractAdminController;
use Austral\AdminBundle\Handler\AdminHandler;
use Austral\AdminBundle\Page\FormPage;
use Austral\AdminBundle\Tests\Fixtures\Entity\Page;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;

/**
 * Austral Form Modal Test.
 *
 * The form of an entity in a modal (view=modal on the actions create and edit): the JSON of the modals and of
 * form-ajax of design-bundle, a form of its own name (form_modal_<key>_<suffix>) sent to its action with view=modal,
 * the save without flash message that closes the modal and dispatches entity-field::saved, the errors, the CSRF
 * token and the rights kept. Any other value of view: the page.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
#[CoversClass(FormPage::class)]
#[CoversClass(AdminHandler::class)]
#[CoversClass(AbstractAdminController::class)]
final class FormModalTest extends AdminWebTestCase
{
  private const string NAME_PATTERN = '/^form_modal_pages_([a-f0-9]{8})$/';

  public function testTheFormOfANewEntityInAModal(): void
  {
    $this->login('root');

    $json = $this->json('GET', '/austral-admin/pages/new?view=modal', 200);

    self::assertSame('success', $json['status']);
    $form = $this->form($json);
    $name = (string) $form->attr('name');
    self::assertMatchesRegularExpression(self::NAME_PATTERN, $name, 'A name of its own: not the one of the form of the page under the modal.');
    $suffix = $this->suffix($name);
    self::assertNotNull($form->attr('data-form-ajax'), 'Sent by form-ajax.');
    self::assertNull($form->attr('data-reload-trigger'), 'Not by the ReloadTrigger module.');
    self::assertSame('post', strtolower((string) $form->attr('method')));
    self::assertSame("/austral-admin/pages/new?view=modal&modal={$suffix}", $form->attr('action'));
    self::assertCount(1, $form->filter("[name=\"{$name}[name]\"]"));
    self::assertCount(1, $form->filter("[name=\"{$name}[_token]\"]"), 'The CSRF token of the form.');
    self::assertCount(1, $form->filter('button[type="submit"]'));
    self::assertCount(1, $form->filter('[data-modal-close]'), 'Cancel closes the modal.');
    self::assertCount(0, $form->filter('[name="form[name]"], #form_name'), 'No id of the form of the page.');
  }

  public function testEachModalGetsANameOfItsOwn(): void
  {
    $this->login('root');

    $first = (string) $this->form($this->json('GET', '/austral-admin/pages/new?view=modal', 200))->attr('name');
    $second = (string) $this->form($this->json('GET', '/austral-admin/pages/new?view=modal', 200))->attr('name');

    self::assertNotSame($first, $second, 'Two modals of the same module in the page.');
  }

  public function testTheSuffixOfTheActionIsKept(): void
  {
    $this->login('root');

    $form = $this->form($this->json('GET', '/austral-admin/pages/new?view=modal&modal=0a1b2c3d', 200));

    self::assertSame('form_modal_pages_0a1b2c3d', $form->attr('name'));
  }

  public function testAnInvalidSuffixIsNeverUsed(): void
  {
    $this->login('root');

    // "abcdef12\n": a line feed after a valid suffix (%0A in the query)
    foreach (['ZZZZZZZZ', '0a1b2c3d4', 'x"><b>', '../pages', '', "abcdef12\n"] as $value)
    {
      $form = $this->form($this->json('GET', '/austral-admin/pages/new?view=modal&modal='.rawurlencode($value), 200));
      $name = (string) $form->attr('name');
      self::assertMatchesRegularExpression(self::NAME_PATTERN, $name, "A new suffix for \"{$value}\".");
      self::assertNotSame($value, $this->suffix($name));
    }
    $form = $this->form($this->json('GET', '/austral-admin/pages/new?view=modal&modal=abcdef12%0A', 200));
    self::assertMatchesRegularExpression(self::NAME_PATTERN, (string) $form->attr('name'), 'The raw query with a line feed.');
    self::assertNotSame('form_modal_pages_abcdef12', $form->attr('name'));
    $form = $this->form($this->json('GET', '/austral-admin/pages/new?view=modal&modal[]=0a1b2c3d', 200));
    self::assertMatchesRegularExpression(self::NAME_PATTERN, (string) $form->attr('name'), 'An array is not a suffix.');
  }

  public function testTheSaveOfANewEntityClosesTheModal(): void
  {
    $this->login('root');
    $form = $this->form($this->json('GET', '/austral-admin/pages/new?view=modal', 200));
    $name = (string) $form->attr('name');

    $json = $this->json('POST', (string) $form->attr('action'), 200, [$name => ['name' => 'New page', 'category' => 'news', '_token' => $this->token($form)]]);

    $this->doctrine()->clear();
    $page = $this->doctrine()->getRepository(Page::class)->findOneBy(['name' => 'New page']);
    self::assertInstanceOf(Page::class, $page, 'Saved in the database.');
    self::assertSame([
      'status' => 'success',
      'modalClose' => true,
      'events' => [
        ['name' => 'entity-field::saved', 'values' => ['id' => $page->getId(), 'label' => 'New page', 'create' => true]],
      ],
    ], $json);
    self::assertSame([], $this->flashes(), 'No flash message: the page under the modal is not loaded again.');
  }

  public function testTheEditionOfAnEntityInAModal(): void
  {
    $page = $this->page('Alpha');
    $this->login('root');
    $url = "/austral-admin/pages/{$page->getId()}/edit?view=modal";

    $form = $this->form($this->json('GET', $url, 200));
    $name = (string) $form->attr('name');
    self::assertMatchesRegularExpression(self::NAME_PATTERN, $name);
    self::assertSame("/austral-admin/pages/{$page->getId()}/edit?view=modal&modal={$this->suffix($name)}", $form->attr('action'));
    self::assertSame('Alpha', $form->filter("[name=\"{$name}[name]\"]")->attr('value'));

    $json = $this->json('POST', (string) $form->attr('action'), 200, [$name => ['name' => 'Beta', 'category' => 'news', '_token' => $this->token($form)]]);

    self::assertSame([
      'status' => 'success',
      'modalClose' => true,
      'events' => [
        ['name' => 'entity-field::saved', 'values' => ['id' => $page->getId(), 'label' => 'Beta', 'create' => false]],
      ],
    ], $json);
    self::assertSame('Beta', $this->reload($page)?->getName());
    self::assertSame([], $this->flashes());
  }

  public function testTheLabelOfTheEntityIsEscaped(): void
  {
    $page = $this->page('<b>Bold</b> & Co');
    $this->login('root');

    $json = $this->json('GET', "/austral-admin/pages/{$page->getId()}/edit?view=modal", 200);

    $crawler = new Crawler($json['templateHtml']);
    self::assertCount(0, $crawler->filter('b'), 'No HTML of the label.');
    self::assertStringContainsString('<b>Bold</b> & Co', $crawler->text(), 'Escaped once: the label is shown as is.');
  }

  public function testAnInvalidFormIsShownAgainWithItsErrors(): void
  {
    $this->login('root');
    $form = $this->form($this->json('GET', '/austral-admin/pages/new?view=modal', 200));
    $name = (string) $form->attr('name');

    $json = $this->json('POST', (string) $form->attr('action'), 422, [$name => ['name' => '', 'category' => 'news', '_token' => $this->token($form)]]);

    self::assertSame('success', $json['status'], 'form-ajax reads the JSON whatever the status.');
    self::assertArrayNotHasKey('modalClose', $json);
    self::assertArrayNotHasKey('events', $json);
    $form = $this->form($json);
    self::assertSame($name, $form->attr('name'), 'The same form: the suffix is read again from its action.');
    self::assertCount(1, new Crawler($json['templateHtml'])->filter('[role="alert"]'), 'A message.');
    self::assertCount(0, $this->doctrine()->getRepository(Page::class)->findAll(), 'Nothing saved.');
  }

  public function testAFormWithoutValidCsrfTokenSavesNothing(): void
  {
    $page = $this->page('Alpha');
    $this->login('root');
    $form = $this->form($this->json('GET', '/austral-admin/pages/new?view=modal', 200));
    $name = (string) $form->attr('name');

    $json = $this->json('POST', (string) $form->attr('action'), 422, [$name => ['name' => 'New page', 'category' => 'news', '_token' => 'wrong']]);
    self::assertArrayNotHasKey('modalClose', $json);

    $form = $this->form($this->json('GET', "/austral-admin/pages/{$page->getId()}/edit?view=modal", 200));
    $name = (string) $form->attr('name');
    $json = $this->json('POST', (string) $form->attr('action'), 422, [$name => ['name' => 'Beta', 'category' => 'news']]);
    self::assertArrayNotHasKey('modalClose', $json);

    self::assertNull($this->doctrine()->getRepository(Page::class)->findOneBy(['name' => 'New page']));
    self::assertSame('Alpha', $this->reload($page)?->getName());
  }

  public function testTheTokenOfTheFormOfThePageIsNotTheTokenOfTheModal(): void
  {
    $this->login('root');
    $token = (string) $this->client->request('GET', '/austral-admin/pages/new')->filter('input[name="form[_token]"]')->attr('value');
    $form = $this->form($this->json('GET', '/austral-admin/pages/new?view=modal', 200));
    $name = (string) $form->attr('name');

    $this->json('POST', (string) $form->attr('action'), 422, [$name => ['name' => 'New page', 'category' => 'news', '_token' => $token]]);

    self::assertCount(0, $this->doctrine()->getRepository(Page::class)->findAll());
  }

  public function testTheCsrfTokenOfAModalIsTheTokenOfItsModule(): void
  {
    $this->login('root');
    $token = $this->token($this->form($this->json('GET', '/austral-admin/pages/new?view=modal&modal=0a1b2c3d', 200)));
    $pageToken = (string) $this->client->request('GET', '/austral-admin/pages/new')->filter('input[name="form[_token]"]')->attr('value');

    // The token of the page is refused under the name of a modal
    $this->json('POST', '/austral-admin/pages/new?view=modal&modal=1a2b3c4d', 422, ['form_modal_pages_1a2b3c4d' => ['name' => 'Refused', 'category' => 'news', '_token' => $pageToken]]);
    self::assertNull($this->doctrine()->getRepository(Page::class)->findOneBy(['name' => 'Refused']));

    // The token of a modal of the module is valid under another suffix: the CSRF token is the one of the module
    $json = $this->json('POST', '/austral-admin/pages/new?view=modal&modal=1a2b3c4d', 200, ['form_modal_pages_1a2b3c4d' => ['name' => 'New page', 'category' => 'news', '_token' => $token]]);
    self::assertTrue($json['modalClose'] ?? null);
    $this->doctrine()->clear();
    self::assertInstanceOf(Page::class, $this->doctrine()->getRepository(Page::class)->findOneBy(['name' => 'New page']));
  }

  public function testAnyOtherViewIsThePage(): void
  {
    $page = $this->page('Alpha');
    $this->login('root');

    foreach (['/austral-admin/pages/new?view=page', '/austral-admin/pages/new?view=MODAL', '/austral-admin/pages/new?view[]=modal', "/austral-admin/pages/{$page->getId()}/edit?view=other"] as $url)
    {
      $crawler = $this->client->request('GET', $url);
      self::assertResponseIsSuccessful($url);
      self::assertResponseHeaderSame('Content-Type', 'text/html; charset=UTF-8');
      self::assertCount(1, $crawler->filter('form#austral-admin-form'), "The page for {$url}.");
    }
  }

  public function testThePageKeepsTheNameOfItsForm(): void
  {
    $page = $this->page('Alpha');
    $this->login('root');

    $crawler = $this->client->request('GET', '/austral-admin/pages/new');
    self::assertResponseIsSuccessful();
    self::assertSame(FormPage::FORM_NAME, $crawler->filter('form#austral-admin-form')->attr('name'));
    self::assertCount(1, $crawler->filter('[name="form[name]"]'));
    self::assertNull($crawler->filter('form#austral-admin-form')->attr('data-form-ajax'));

    $crawler = $this->client->request('GET', "/austral-admin/pages/{$page->getId()}/edit");
    self::assertResponseIsSuccessful();
    self::assertSame(FormPage::FORM_NAME, $crawler->filter('form#austral-admin-form')->attr('name'));

    // The save of the page is unchanged: redirection and flash message
    $this->client->submit($crawler->filter('form#austral-admin-form')->form(), ['form[name]' => 'Beta']);
    self::assertResponseRedirects();
    self::assertNotSame([], $this->flashes());
    self::assertSame('Beta', $this->reload($page)?->getName());
  }

  public function testTheModalNeedsTheRights(): void
  {
    $page = $this->page('Alpha');
    $this->login('root');
    $form = $this->form($this->json('GET', '/austral-admin/pages/new?view=modal', 200));
    $name = (string) $form->attr('name');
    $token = $this->token($form);

    // The editor has the role of the list of the module only
    $this->login('editor');
    $this->client->request('GET', '/austral-admin/pages/new?view=modal');
    self::assertResponseStatusCodeSame(403);
    $this->client->request('GET', "/austral-admin/pages/{$page->getId()}/edit?view=modal");
    self::assertResponseStatusCodeSame(403);
    $this->client->request('POST', (string) $form->attr('action'), [$name => ['name' => 'New page', 'category' => 'news', '_token' => $token]]);
    self::assertResponseStatusCodeSame(403);
    $this->client->request('POST', "/austral-admin/pages/{$page->getId()}/edit?view=modal", [$name => ['name' => 'Beta', 'category' => 'news', '_token' => $token]]);
    self::assertResponseStatusCodeSame(403);

    self::assertNull($this->doctrine()->getRepository(Page::class)->findOneBy(['name' => 'New page']));
    self::assertSame('Alpha', $this->reload($page)?->getName());
  }

  /**
   * The JSON of the response, with its status.
   *
   * @param array<string, mixed> $parameters
   *
   * @return array<string, mixed>
   */
  private function json(string $method, string $url, int $status, array $parameters = []): array
  {
    $this->client->request($method, $url, $parameters);
    self::assertResponseStatusCodeSame($status, "{$method} {$url}");
    self::assertResponseHeaderSame('Content-Type', 'application/json');
    $json = json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
    self::assertIsArray($json);

    return $json;
  }

  /**
   * The form of the template of the modal (templateHtml).
   *
   * @param array<string, mixed> $json
   */
  private function form(array $json): Crawler
  {
    self::assertIsString($json['templateHtml'] ?? null, 'The HTML of the modal.');
    $form = new Crawler($json['templateHtml'], 'http://localhost')->filter('form');
    self::assertCount(1, $form);

    return $form;
  }

  private function token(Crawler $form): string
  {
    $token = (string) $form->filter('[name="'.$form->attr('name').'[_token]"]')->attr('value');
    self::assertNotSame('', $token);

    return $token;
  }

  private function suffix(string $name): string
  {
    self::assertSame(1, preg_match(self::NAME_PATTERN, $name, $matches));

    return $matches[1];
  }

  /**
   * The flash messages of the session of the last request.
   *
   * @return array<string, list<mixed>>
   */
  private function flashes(): array
  {
    $session = $this->client->getRequest()->getSession();
    self::assertInstanceOf(FlashBagAwareSessionInterface::class, $session);

    return $session->getFlashBag()->peekAll();
  }
}
