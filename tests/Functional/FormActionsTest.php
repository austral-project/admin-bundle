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

use Austral\AdminBundle\Event\AdminEvents;
use Austral\AdminBundle\Event\FormAdminEvent;
use Austral\AdminBundle\Event\ListAdminEvent;
use Austral\AdminBundle\Module\Module;
use Austral\AdminBundle\Module\ModuleFactory;
use Austral\AdminBundle\Page\FormAction;
use Austral\AdminBundle\Page\FormPage;
use Austral\Contracts\Action\Action;
use Austral\Contracts\Action\ActionGroup;
use Austral\FormBundle\Mapper\FormMapper;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\Request;

/**
 * Austral Form Actions Test.
 *
 * The actions of the page of the form of an entity: the defaults added by FormPage to the FormMapper (extra actions
 * of the module with the options of their configuration, create, duplicate, delete), each one only when granted;
 * changed by a listener of AdminEvents::FORM_CONFIGURE; rendered by @AustralAdmin/module/form.html.twig (POST
 * actions with their confirmation, CSRF token for a URL of the site only, accessibility). And the options of the extra
 * actions on the rows of the list (ListConfigurator).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
#[CoversClass(FormPage::class)]
#[CoversClass(FormAction::class)]
final class FormActionsTest extends AdminWebTestCase
{
  /**
   * {@inheritDoc}
   */
  protected static function adminConfig(): array
  {
    return ['modules' => ['pages' => ['extendActions' => [
      'publish' => ['method' => 'publish', 'picto' => 'austral-picto/check'],
      'open' => ['method' => 'publish', 'picto' => 'austral-picto/eye', 'target' => '_blank'],
      'website' => ['method' => 'publish', 'is_internal' => false],
      'send' => ['method' => 'publish', 'picto' => 'austral-picto/send', 'post' => true, 'confirm' => 'confirm.send'],
      'touch' => ['method' => 'publish', 'post' => true],
    ]]]];
  }

  /**
   * {@inheritDoc}
   */
  protected static function editorRoles(): array
  {
    return ['ROLE_PAGES', 'ROLE_PAGES_EDIT', 'ROLE_PAGES_OPEN', 'ROLE_PAGES_DELETE'];
  }

  /**
   * testTheDefaultActionsOfAnExistingEntity
   *
   * @return void
   */
  public function testTheDefaultActionsOfAnExistingEntity(): void
  {
    $this->login('root');
    $page = $this->page('Alpha');

    $actions = $this->actions($page);

    self::assertSame(['publish', 'open', 'website', 'send', 'touch', 'create', 'duplicate', 'delete'], array_keys($actions), 'The extra actions of the module in the order of the configuration, then create, duplicate, delete.');
    foreach ($actions as $action)
    {
      self::assertInstanceOf(FormAction::class, $action);
    }
    $views = array_map(static fn (Action $action): ?array => $action->buildView($page), $actions);
    $id = $page->getId();
    self::assertSame(['get', 'get', 'get', 'post', 'post', 'get', 'post', 'post'], array_column($views, 'method'), 'GET links, POST forms for the extra actions with post, duplicate and delete.');
    self::assertSame(['austral-picto/check', 'austral-picto/eye', null, 'austral-picto/send', null, 'austral-picto/plus', 'austral-picto/copy', 'austral-picto/trash'], array_column($views, 'picto'));
    self::assertSame(["/austral-admin/pages/{$id}/publish", "/austral-admin/pages/{$id}/open", "/austral-admin/pages/{$id}/website", "/austral-admin/pages/{$id}/send", "/austral-admin/pages/{$id}/touch", '/austral-admin/pages/new', "/austral-admin/pages/{$id}/duplicate", "/austral-admin/pages/{$id}/delete"], array_column($views, 'url'));
    self::assertSame([true, false, false, true, true, true, true, true], array_column($views, 'is_internal'), 'Target _blank: never internal.');
    self::assertSame([null, '_blank', null, null, null, null, null, null], array_column($views, 'target'));
    self::assertSame([[], [], [], ['data-confirm' => 'confirm.send'], [], [], ['data-confirm' => 'confirm.duplicate', 'data-confirm-text' => 'confirm.duplicate_text'], []], array_column($views, 'attr'), 'The confirmation of the configuration, duplicate confirmed as in the list.');
  }

  /**
   * testNoActionToCreateAnEntity
   *
   * @return void
   */
  public function testNoActionToCreateAnEntity(): void
  {
    $this->login('root');
    $formPage = $this->formPage();
    $module = $this->module();

    $form = $formPage->createForm($module, new Request(), $formPage->newObject($module), true);

    self::assertSame([], $this->mapper($form->getConfig()->getOption('mapper'))->getActions());
    $crawler = $this->client->request('GET', '/austral-admin/pages/new');
    self::assertResponseIsSuccessful();
    self::assertCount(0, $crawler->filter('.austral-admin-action'));
  }

  /**
   * testEachDefaultActionOnlyWhenGranted
   *
   * @return void
   */
  public function testEachDefaultActionOnlyWhenGranted(): void
  {
    $page = $this->page('Alpha');
    $this->login('editor');

    self::assertSame(['open', 'delete'], array_keys($this->actions($page)), 'ROLE_PAGES_OPEN and ROLE_PAGES_DELETE only.');

    $crawler = $this->client->request('GET', "/austral-admin/pages/{$page->getId()}/edit");
    self::assertResponseIsSuccessful();
    self::assertSame(['open', 'delete'], $this->renderedActions($crawler));
    self::assertCount(0, $crawler->filter('form#austral-admin-action-duplicate'));
  }

  /**
   * testAListenerChangesTheActions
   *
   * @return void
   */
  public function testAListenerChangesTheActions(): void
  {
    $this->login('root');
    $page = $this->page('Alpha');
    $this->eventDispatcher()->addListener(AdminEvents::FORM_CONFIGURE, static function (FormAdminEvent $event): void {
      $event->getMapper()
        ->removeAction('duplicate')
        ->removeAction('website')
        ->addAction(new FormAction('publish', ['url' => '/custom-publish', 'picto' => 'austral-picto/send']), 20)
        ->addAction(new FormAction('archive', ['url' => '/archive', 'method' => FormAction::METHOD_POST, 'picto' => 'austral-picto/trash']), 10);
    });

    $actions = $this->actions($page);
    self::assertSame(['open', 'send', 'touch', 'create', 'delete', 'archive', 'publish'], array_keys($actions), 'Removed, replaced at its new position, added.');

    $crawler = $this->client->request('GET', "/austral-admin/pages/{$page->getId()}/edit");
    self::assertResponseIsSuccessful();
    self::assertSame(['open', 'send', 'touch', 'create', 'delete', 'archive', 'publish'], $this->renderedActions($crawler));
    self::assertSame(1, $crawler->filter('a.austral-admin-publish[href="/custom-publish"]')->count(), 'The action of the listener replaces the default one.');
    self::assertSame(1, $crawler->filter('button.austral-admin-archive[type="submit"][form="austral-admin-action-archive"]')->count());
    self::assertSame(1, $crawler->filter('body form#austral-admin-action-archive[method="post"][action="/archive"] input[name="_token"]')->count(), 'A POST action: its own form.');
    self::assertSame(0, $crawler->filter('form[name="form"] form')->count(), 'No form in the form of the entity.');
    self::assertSame(0, $crawler->filter('form#austral-admin-action-duplicate')->count());
  }

  /**
   * testTheTemplateRendersTheActions
   *
   * @return void
   */
  public function testTheTemplateRendersTheActions(): void
  {
    $this->login('root');
    $page = $this->page('Alpha');
    $id = $page->getId();

    $crawler = $this->client->request('GET', "/austral-admin/pages/{$id}/edit");
    self::assertResponseIsSuccessful();

    self::assertSame(['publish', 'open', 'website', 'send', 'touch', 'create', 'duplicate', 'delete'], $this->renderedActions($crawler));
    $publish = $crawler->filter("a.austral-admin-publish[href=\"/austral-admin/pages/{$id}/publish\"]");
    self::assertSame(1, $publish->count());
    self::assertNotNull($publish->attr('data-reload-trigger'), 'An internal link: loaded by the ReloadTrigger module.');
    self::assertNull($publish->attr('target'));

    $open = $crawler->filter("a.austral-admin-open[href=\"/austral-admin/pages/{$id}/open\"]");
    self::assertSame(1, $open->count());
    self::assertSame('_blank', $open->attr('target'));
    self::assertNull($open->attr('data-reload-trigger'), 'Target _blank: a normal link, never loaded by the ReloadTrigger module.');
    self::assertSame('noopener', $open->attr('rel'), 'A new tab gets no access to the page.');
    self::assertStringEndsWith('(new window)', (string) $open->attr('aria-label'), 'Picto only, new window: said to the screen readers.');
    self::assertSame($open->attr('aria-label'), $open->attr('title'));
    self::assertNotNull($publish->attr('aria-label'), 'Picto only: the label as aria-label.');
    self::assertSame($publish->attr('title'), $publish->attr('aria-label'));
    self::assertStringNotContainsString('new window', (string) $publish->attr('aria-label'));

    $website = $crawler->filter("a.austral-admin-website[href=\"/austral-admin/pages/{$id}/website\"]");
    self::assertSame(1, $website->count());
    self::assertNull($website->attr('target'), 'is_internal false without target: the same tab.');
    self::assertNull($website->attr('data-reload-trigger'));
    self::assertNull($website->attr('aria-label'), 'The label is shown: no aria-label.');

    // The extra actions with post: a submit button of their own form (CSRF token), confirmed with confirm
    $send = $crawler->filter('button.austral-admin-send[type="submit"][form="austral-admin-action-send"]');
    self::assertSame(1, $send->count());
    self::assertNotNull($send->attr('aria-label'));
    self::assertNull($send->attr('data-confirm'), 'The confirmation is on the form, not on the button.');
    $sendForm = $crawler->filter("body form#austral-admin-action-send[method=\"post\"][action=\"/austral-admin/pages/{$id}/send\"]");
    self::assertSame(1, $sendForm->filter('input[name="_token"]')->count());
    self::assertSame('confirm.send', $sendForm->attr('data-confirm'), 'The question of the configuration (translation key).');
    self::assertNotNull($sendForm->attr('data-confirm-yes'));
    self::assertSame(1, $crawler->filter('button.austral-admin-touch[type="submit"][form="austral-admin-action-touch"]')->count());
    $touchForm = $crawler->filter("body form#austral-admin-action-touch[method=\"post\"][action=\"/austral-admin/pages/{$id}/touch\"]");
    self::assertSame(1, $touchForm->filter('input[name="_token"]')->count());
    self::assertNull($touchForm->attr('data-confirm'), 'Without confirm: sent without confirmation.');

    self::assertSame(1, $crawler->filter('a.austral-admin-create[href="/austral-admin/pages/new"][data-reload-trigger]')->count());
    self::assertSame(1, $crawler->filter('button.austral-admin-duplicate[type="submit"][form="austral-admin-action-duplicate"]')->count());
    $duplicateForm = $crawler->filter("body form#austral-admin-action-duplicate[method=\"post\"][action=\"/austral-admin/pages/{$id}/duplicate\"]");
    self::assertSame(1, $duplicateForm->filter('input[name="_token"]')->count());
    self::assertNotNull($duplicateForm->attr('data-confirm'), 'Duplicate: confirmed, as in the list.');
    self::assertNotNull($duplicateForm->attr('data-confirm-text'));
    self::assertSame(1, $crawler->filter('button.austral-admin-delete[type="button"][data-modal-open="austral-admin-delete"]')->count(), 'Delete: opens its modal.');
    self::assertNotNull($crawler->filter('button.austral-admin-delete')->attr('aria-label'));
    self::assertSame(1, $crawler->filter("#austral-admin-delete form.austral-admin-delete-form[method=\"post\"][action=\"/austral-admin/pages/{$id}/delete\"]")->count());
    self::assertSame(0, $crawler->filter('form#austral-admin-action-delete')->count(), 'Delete has its modal, not a form of a POST action.');
    self::assertSame(0, $crawler->filter('form[name="form"] form')->count(), 'No form in the form of the entity.');
  }

  /**
   * testTheDataMethodPostOfAnActionAndTheUrlsOfTheSite
   * An action with the attribute data-method="post" is a POST action, as in the list; the CSRF token is only given to
   * a URL of the site; an ActionGroup gives its actions one after the other.
   *
   * @return void
   */
  public function testTheDataMethodPostOfAnActionAndTheUrlsOfTheSite(): void
  {
    $this->login('root');
    $page = $this->page('Alpha');
    $this->eventDispatcher()->addListener(AdminEvents::FORM_CONFIGURE, static function (FormAdminEvent $event): void {
      $event->getMapper()
        ->addAction(new Action('legacy', ['url' => '/austral-admin/legacy', 'attr' => ['data-method' => 'post', 'data-confirm' => 'confirm.legacy', 'data-confirm-text' => 'confirm.legacy_text', 'data-confirm-color' => 'tertiary', 'data-id' => '7']]), 30)
        ->addAction(new FormAction('external', ['url' => 'https://example.com/x', 'method' => FormAction::METHOD_POST]), 30)
        ->addAction(new FormAction('protocol', ['url' => '//example.com/x', 'method' => FormAction::METHOD_POST]), 30)
        ->addAction(new FormAction('backslash', ['url' => '/\\example.com/x', 'method' => FormAction::METHOD_POST]), 30)
        ->addAction(new FormAction('host', ['url' => 'http://localhost/austral-admin/host', 'method' => FormAction::METHOD_POST]), 30)
        ->addAction(new ActionGroup('more', ['picto' => 'austral-picto/ellipsis-vertical'])
          ->add(new Action('first', ['url' => '/austral-admin/first']))
          ->add(new Action('second', ['url' => '/austral-admin/second', 'granted' => false]))
          ->add(new FormAction('third', ['url' => '/austral-admin/third', 'method' => FormAction::METHOD_POST])), 40);
    });

    $crawler = $this->client->request('GET', "/austral-admin/pages/{$page->getId()}/edit");
    self::assertResponseIsSuccessful();

    $legacy = $crawler->filter('button.austral-admin-legacy[type="submit"][form="austral-admin-action-legacy"]');
    self::assertSame(1, $legacy->count(), 'data-method="post": a POST action.');
    self::assertNull($legacy->attr('data-method'), 'data-method is not rendered.');
    self::assertNull($legacy->attr('data-confirm'));
    self::assertNull($legacy->attr('data-confirm-color'));
    self::assertSame('7', $legacy->attr('data-id'), 'The other attributes are kept.');
    $legacyForm = $crawler->filter('body form#austral-admin-action-legacy[method="post"][action="/austral-admin/legacy"]');
    self::assertSame(1, $legacyForm->filter('input[name="_token"]')->count());
    self::assertSame('confirm.legacy', $legacyForm->attr('data-confirm'));
    self::assertSame('confirm.legacy_text', $legacyForm->attr('data-confirm-text'));
    self::assertSame('tertiary', $legacyForm->attr('data-confirm-color'));

    foreach (['external', 'protocol', 'backslash'] as $name)
    {
      self::assertSame(0, $crawler->filter(".austral-admin-{$name}")->count(), "{$name}: a POST action to another site is left out.");
      self::assertSame(0, $crawler->filter("form#austral-admin-action-{$name}")->count(), "{$name}: no form, no CSRF token.");
    }
    self::assertSame(1, $crawler->filter('body form#austral-admin-action-host[action="http://localhost/austral-admin/host"] input[name="_token"]')->count(), 'A URL of the host of the request.');

    self::assertSame(0, $crawler->filter('.austral-admin-more')->count(), 'The group is not rendered.');
    self::assertSame(1, $crawler->filter('a.austral-admin-first[href="/austral-admin/first"]')->count(), 'Its actions are, one after the other.');
    self::assertSame(0, $crawler->filter('.austral-admin-second')->count(), 'An action of the group that is not granted is left out.');
    self::assertSame(1, $crawler->filter('body form#austral-admin-action-third input[name="_token"]')->count());
    self::assertSame(['host', 'first', 'third'], \array_slice($this->renderedActions($crawler), -3));
  }

  /**
   * testOnlyTheAttributesOfTheAllowListAreRendered
   * The attributes of an action (headband of the form, rows of the list): class, id, title, aria-*, data-* except
   * data-confirm*, data-method, data-url, data-reload-trigger*; the others are removed.
   *
   * @return void
   */
  public function testOnlyTheAttributesOfTheAllowListAreRendered(): void
  {
    $this->login('root');
    $page = $this->page('Alpha');
    $id = $page->getId();
    $attr = [
      'class' => 'custom',
      'aria-describedby' => 'help',
      'data-id' => '7',
      'onclick' => 'alert(1)',
      'style' => 'display:none',
      'form' => 'other-form',
      'formaction' => 'https://example.com/x',
      'rel' => 'opener',
      'data-reload-trigger-options' => '{"x":1}',
      'data-confirm-url' => 'https://example.com/x',
    ];
    $this->eventDispatcher()->addListener(AdminEvents::FORM_CONFIGURE, static function (FormAdminEvent $event) use ($attr): void {
      $event->getMapper()
        ->addAction(new Action('link', ['url' => '/austral-admin/link', 'attr' => $attr + ['href' => 'https://example.com/x', 'target' => '_blank']]), 30)
        ->addAction(new FormAction('post', ['url' => '/austral-admin/post', 'method' => FormAction::METHOD_POST, 'attr' => $attr + ['id' => 'my-post']]), 30);
    });
    $this->eventDispatcher()->addListener(AdminEvents::LIST_CONFIGURE, static function (ListAdminEvent $event) use ($attr): void {
      $event->getMapper()
        ->addRowAction(new Action('link', ['url' => static fn (object $page): string => '/austral-admin/link', 'attr' => $attr + ['href' => 'https://example.com/x', 'target' => '_blank']]), 30)
        ->addRowAction(new Action('post', ['url' => static fn (object $page): string => '/austral-admin/post', 'attr' => $attr + ['data-method' => 'post']]), 30);
    });

    $crawler = $this->client->request('GET', "/austral-admin/pages/{$id}/edit");
    self::assertResponseIsSuccessful();
    $link = $crawler->filter('a.austral-admin-link');
    self::assertSame(1, $link->count());
    self::assertSame('/austral-admin/link', $link->attr('href'), 'The URL of the action, not an attribute href.');
    self::assertNull($link->attr('target'));
    self::assertNotNull($link->attr('data-reload-trigger'), 'An internal link: the attribute target is removed.');
    self::assertNull($link->attr('data-reload-trigger-options'));
    $post = $crawler->filter('button.austral-admin-post');
    self::assertSame('austral-admin-action-post', $post->attr('form'), 'The form of the action, not an attribute form.');
    self::assertSame('my-post', $post->attr('id'));
    foreach (['link' => $link, 'post' => $post] as $name => $action)
    {
      self::assertStringContainsString('custom', (string) $action->attr('class'), $name);
      self::assertSame('help', $action->attr('aria-describedby'), $name);
      self::assertSame('7', $action->attr('data-id'), $name);
      foreach (['onclick', 'style', 'formaction', 'rel', 'data-confirm-url'] as $attribute)
      {
        self::assertNull($action->attr($attribute), "{$name}: {$attribute} is removed.");
      }
    }

    $crawler = $this->client->request('GET', '/austral-admin/pages');
    self::assertResponseIsSuccessful();
    $link = $crawler->filter('tbody a[href="/austral-admin/link"]');
    self::assertSame(1, $link->count());
    self::assertNull($link->attr('target'));
    $post = $crawler->filter('tbody form[method="post"][action="/austral-admin/post"] button[type="submit"]');
    self::assertSame(1, $post->count());
    foreach (['link' => $link, 'post' => $post] as $name => $action)
    {
      self::assertStringContainsString('custom', (string) $action->attr('class'), $name);
      self::assertSame('7', $action->attr('data-id'), $name);
      foreach (['onclick', 'style', 'form', 'formaction', 'rel', 'data-confirm-url', 'data-url', 'data-reload-trigger-options'] as $attribute)
      {
        self::assertNull($action->attr($attribute), "{$name}: {$attribute} is removed.");
      }
    }
  }

  /**
   * testAPostRowActionToAnotherSiteIsLeftOut
   * The CSRF token of the rows of the list is only given to a URL of the site, as in the headband of the form.
   *
   * @return void
   */
  public function testAPostRowActionToAnotherSiteIsLeftOut(): void
  {
    $this->login('root');
    $this->page('Alpha');
    $urls = ['external' => 'https://example.com/x', 'protocol' => '//example.com/x', 'backslash' => '/\\example.com/x', 'tab' => "/\t/example.com/x", 'host' => 'http://localhost/austral-admin/host'];
    $this->eventDispatcher()->addListener(AdminEvents::LIST_CONFIGURE, static function (ListAdminEvent $event) use ($urls): void {
      foreach ($urls as $name => $url)
      {
        $event->getMapper()
          ->addRowAction(new Action($name, ['url' => static fn (object $page): string => $url, 'attr' => ['data-method' => 'post']]), 30)
          ->addRowAction(new Action("{$name}-confirm", ['url' => static fn (object $page): string => $url, 'attr' => ['data-method' => 'post', 'data-confirm' => 'confirm.send']]), 30);
      }
    });

    $crawler = $this->client->request('GET', '/austral-admin/pages');
    self::assertResponseIsSuccessful();
    foreach (array_keys($urls) as $name)
    {
      $count = 'host' === $name ? 1 : 0;
      self::assertSame($count, $crawler->filter(".austral-list-action--{$name}")->count(), "{$name}: a form only for a URL of the site.");
      self::assertSame($count, $crawler->filter(".austral-list-action--{$name}-confirm")->count(), "{$name}: a confirmation by URL only for a URL of the site.");
    }
    self::assertSame(1, $crawler->filter('tbody form[action="http://localhost/austral-admin/host"] input[name="_token"]')->count());
    self::assertSame(1, $crawler->filter('tbody button[data-confirm-url="http://localhost/austral-admin/host"]')->count());
  }

  /**
   * testAPostActionOnlyAnswersToAPostWithTheToken
   * "post: true": a link (from another site, a mail) cannot run the action.
   *
   * @return void
   */
  public function testAPostActionOnlyAnswersToAPostWithTheToken(): void
  {
    $page = $this->page('Alpha');
    $this->login('root');
    $token = $this->csrfToken();
    $url = "/austral-admin/pages/{$page->getId()}/touch";

    $this->client->request('GET', $url);
    self::assertResponseStatusCodeSame(405);
    $this->client->request('GET', $url, ['_token' => $token]);
    self::assertResponseStatusCodeSame(405, 'A GET is refused, even with the token.');
    $this->client->request('POST', $url);
    self::assertResponseStatusCodeSame(403);
    self::assertFalse($this->reload($page)?->getIsPublished());

    $this->client->request('POST', $url, ['_token' => $token]);
    self::assertResponseRedirects('/published');
    self::assertTrue($this->reload($page)?->getIsPublished());
  }

  /**
   * testTwoActionsOfTheSameNameAreRefused
   * An action of an ActionGroup is rendered next to the others in the headband: its name must be unique.
   *
   * @return void
   */
  public function testTwoActionsOfTheSameNameAreRefused(): void
  {
    $this->login('root');
    $page = $this->page('Alpha');
    $this->eventDispatcher()->addListener(AdminEvents::FORM_CONFIGURE, static function (FormAdminEvent $event): void {
      $event->getMapper()->addAction(new ActionGroup('more')->add(new Action('publish', ['url' => '/austral-admin/other-publish'])), 40);
    });
    $this->client->catchExceptions(false);

    $this->expectException(\LogicException::class);
    $this->expectExceptionMessage('"publish"');
    $this->client->request('GET', "/austral-admin/pages/{$page->getId()}/edit");
  }

  /**
   * testTheRowActionsOfTheListHaveTheOptionsOfTheConfiguration
   *
   * @return void
   */
  public function testTheRowActionsOfTheListHaveTheOptionsOfTheConfiguration(): void
  {
    $this->login('root');
    $id = $this->page('Alpha')->getId();

    $crawler = $this->client->request('GET', '/austral-admin/pages');
    self::assertResponseIsSuccessful();

    $publish = $crawler->filter("tbody a[href=\"/austral-admin/pages/{$id}/publish\"]");
    self::assertSame(1, $publish->count());
    self::assertNotNull($publish->attr('data-reload-trigger'));
    $open = $crawler->filter("tbody a[href=\"/austral-admin/pages/{$id}/open\"]");
    self::assertSame(1, $open->count());
    self::assertSame('_blank', $open->attr('target'));
    self::assertNull($open->attr('data-reload-trigger'));
    self::assertSame('noopener', $open->attr('rel'));
    self::assertStringEndsWith('(new window)', (string) $open->attr('aria-label'));
    $website = $crawler->filter("tbody a[href=\"/austral-admin/pages/{$id}/website\"]");
    self::assertSame(1, $website->count());
    self::assertNull($website->attr('target'));
    self::assertNull($website->attr('data-reload-trigger'));

    // post and confirm: the confirmation modal of the layout (data-confirm-url), or a form with the CSRF token
    $send = $crawler->filter("tbody button[data-confirm-url=\"/austral-admin/pages/{$id}/send\"]");
    self::assertSame(1, $send->count(), 'A POST action with its confirmation.');
    self::assertSame('confirm.send', $send->attr('data-confirm'));
    self::assertNull($send->attr('data-method'));
    $touch = $crawler->filter("tbody form[method=\"post\"][action=\"/austral-admin/pages/{$id}/touch\"]");
    self::assertSame(1, $touch->filter('input[name="_token"]')->count(), 'A POST action without confirmation: a form.');
    self::assertSame(1, $touch->filter('button[type="submit"]')->count());
  }

  /**
   * actions
   * The actions of the FormMapper of the form of the page, by name.
   *
   * @param object $object
   *
   * @return array<string, Action>
   */
  private function actions(object $object): array
  {
    $form = $this->formPage()->createForm($this->module(), new Request(), $object);
    $actions = [];
    foreach ($this->mapper($form->getConfig()->getOption('mapper'))->getActions() as $action)
    {
      $actions[$action->getName()] = $action;
    }

    return $actions;
  }

  /**
   * renderedActions
   * Names of the actions of the headband of the page, in their order.
   *
   * @param Crawler $crawler
   *
   * @return list<string>
   */
  private function renderedActions(Crawler $crawler): array
  {
    return $crawler->filter('.austral-admin-action')->each(static function (Crawler $action): string {
      preg_match('/(?:^|\s)austral-admin-(?!action(?:\s|$))([a-z0-9_-]+)/', (string) $action->attr('class'), $matches);

      return $matches[1] ?? '';
    });
  }

  /**
   * mapper
   *
   * @param mixed $mapper
   *
   * @return FormMapper
   */
  private function mapper(mixed $mapper): FormMapper
  {
    self::assertInstanceOf(FormMapper::class, $mapper);

    return $mapper;
  }

  /**
   * formPage
   *
   * @return FormPage
   */
  private function formPage(): FormPage
  {
    $formPage = static::getContainer()->get(FormPage::class);
    self::assertInstanceOf(FormPage::class, $formPage);

    return $formPage;
  }

  /**
   * module
   *
   * @return Module
   */
  private function module(): Module
  {
    $factory = static::getContainer()->get('austral.admin.module_factory');
    self::assertInstanceOf(ModuleFactory::class, $factory);

    return $factory->create('pages');
  }

  /**
   * eventDispatcher
   *
   * @return EventDispatcherInterface
   */
  private function eventDispatcher(): EventDispatcherInterface
  {
    $dispatcher = static::getContainer()->get('event_dispatcher');
    self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);

    return $dispatcher;
  }
}
