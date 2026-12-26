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
use Austral\AdminBundle\QuickEdit\QuickEditObject;
use Austral\AdminBundle\QuickEdit\QuickEditObjectProviderInterface;
use Austral\AdminBundle\QuickEdit\QuickEditUrlGenerator;
use Austral\AdminBundle\Tests\Fixtures\Admin\TreeAdmin;
use Austral\AdminBundle\Tests\Fixtures\Entity\Page;
use Austral\AdminBundle\Tests\Fixtures\Entity\User;
use Austral\AdminBundle\Twig\Components\QuickEdit\QuickEdit;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Twig\Environment;

/**
 * The quick edit of an entity from the website: its form (ModuleAction::QUICK_EDIT) and the component Austral:QuickEdit.
 * The rights by object use the rule of the tests (Fixtures/Security/PageObjectRight).
 */
final class QuickEditTest extends ObjectActionsWebTestCase
{
  /**
   * {@inheritDoc}
   */
  protected static function adminConfig(): array
  {
    return [
      'object_rights' => true,
      'modules' => [
        'library' => ['enabled' => false],
        'agenda' => ['enabled' => false],
        // Without quick edit field
        'tree' => ['name' => 'Tree', 'class' => TreeAdmin::class, 'entity_manager' => 'test.entity_manager.page', 'disabledActions' => ['edit']],
      ],
    ];
  }

  /**
   * testTheFormHasTheFieldsOfTheQuickEditOnly
   *
   * @return void
   */
  public function testTheFormHasTheFieldsOfTheQuickEditOnly(): void
  {
    $page = $this->page('Our "services" & <b>more</b>');
    $this->login('root');

    $crawler = $this->client->request('GET', "/austral-admin/pages/{$page->getId()}/quick-edit");

    self::assertResponseIsSuccessful();
    self::assertSame(['quick_edit[name]', 'quick_edit[_token]'], $crawler->filter('form [name]')->each(static fn (Crawler $field): string => (string) $field->attr('name')));
    self::assertSame('Our "services" & <b>more</b>', $crawler->filter('[name="quick_edit[name]"]')->attr('value'));
    self::assertCount(1, $crawler->filter('[data-quick-edit] [data-quick-edit-close]'));
    self::assertCount(0, $crawler->filter('[data-quick-edit-saved], nav'));
    // Sent by the browser, in the frame
    self::assertCount(0, $crawler->filter('form[data-reload-trigger], form[data-form-ajax]'));
    self::assertCount(1, $crawler->filter("a[target=\"_blank\"][href=\"/austral-admin/pages/{$page->getId()}/edit\"]"));
    self::assertStringContainsString('Open the full form', $crawler->filter('form')->text());
  }

  /**
   * testTheSaveHasTheEventsOfTheForm
   *
   * @return void
   */
  public function testTheSaveHasTheEventsOfTheForm(): void
  {
    $page = $this->page('Services', 'events');
    $events = [];
    foreach ([AdminEvents::FORM_CONFIGURE, AdminEvents::FORM_QUICK_CONFIGURE, AdminEvents::FORM_SAVE_BEFORE, AdminEvents::FORM_SAVE_AFTER] as $name)
    {
      $this->listen($name, static function (FormAdminEvent $event) use (&$events, $name): void {
        self::assertFalse($event->isCreate());
        $events[] = $name;
      });
    }
    $this->login('root');
    $form = $this->client->request('GET', "/austral-admin/pages/{$page->getId()}/quick-edit")->filter('form')->form();
    $events = [];

    $crawler = $this->client->submit($form, ['quick_edit[name]' => 'Changed']);

    self::assertResponseIsSuccessful();
    self::assertCount(1, $crawler->filter('[data-quick-edit-saved]'));
    self::assertCount(0, $crawler->filter('form'));
    self::assertSame([AdminEvents::FORM_QUICK_CONFIGURE, AdminEvents::FORM_SAVE_BEFORE, AdminEvents::FORM_SAVE_AFTER], $events);
    self::assertSame([], $this->flashes(), 'The next page of the admin would show it.');
    $this->doctrine()->clear();
    $saved = $this->doctrine()->getRepository(Page::class)->find($page->getId());
    self::assertInstanceOf(Page::class, $saved);
    self::assertSame('Changed', $saved->getName());
    self::assertSame('events', $saved->getCategory(), 'A field out of the quick edit is not changed.');
  }

  /**
   * invalidValues
   *
   * @return iterable<string, array{array<string, string>}>
   */
  public static function invalidValues(): iterable
  {
    yield 'empty name' => [['quick_edit[name]' => '']];
    yield 'wrong CSRF token' => [['quick_edit[name]' => 'Changed', 'quick_edit[_token]' => 'wrong']];
  }

  /**
   * testAnInvalidFormAnswers422
   *
   * @param array<string, string> $values
   *
   * @return void
   */
  #[DataProvider('invalidValues')]
  public function testAnInvalidFormAnswers422(array $values): void
  {
    $page = $this->page('Services');
    $this->login('root');
    $form = $this->client->request('GET', "/austral-admin/pages/{$page->getId()}/quick-edit")->filter('form')->form();

    $crawler = $this->client->submit($form, $values);

    self::assertResponseStatusCodeSame(422);
    self::assertGreaterThan(0, $crawler->filter('form [role="alert"]')->count());
    self::assertCount(0, $crawler->filter('[data-quick-edit-saved]'));
    self::assertSame(['Services'], $this->names());
  }

  /**
   * rights
   *
   * @return iterable<string, array{string, list<string>, string, int}>
   */
  public static function rights(): iterable
  {
    $edit = ['ROLE_PAGES', 'ROLE_PAGES_EDIT'];
    yield 'no right' => ['Services', [], 'news', 403];
    yield 'the list only' => ['Services', ['ROLE_PAGES'], 'news', 403];
    yield 'the edition' => ['Services', $edit, 'news', 200];
    yield 'outside the query of the module' => ['Services', $edit, 'secret', 404];
    yield 'outside the queries of the rights by object' => ['Other page', $edit, 'news', 404];
    yield 'refused by the rights by object' => ['Locked page', $edit, 'news', 403];
    yield 'every object' => ['Locked page', [...$edit, 'ROLE_PAGES_ALL_OBJECTS'], 'news', 200];
  }

  /**
   * testTheButtonAndTheFormHaveTheRightsOfTheEdition
   *
   * @param string       $name
   * @param list<string> $roles
   * @param string       $category
   * @param int          $status
   *
   * @return void
   */
  #[DataProvider('rights')]
  public function testTheButtonAndTheFormHaveTheRightsOfTheEdition(string $name, array $roles, string $category, int $status): void
  {
    $page = $this->page($name, $category);
    $this->userWithRoles('author', $roles);
    self::assertSame(200 === $status ? "/austral-admin/pages/{$page->getId()}/quick-edit" : null, $this->url($page, 'author'));
    $this->login('author');

    $this->client->request('GET', "/austral-admin/pages/{$page->getId()}/quick-edit");
    self::assertResponseStatusCodeSame($status);

    $this->client->request('POST', "/austral-admin/pages/{$page->getId()}/quick-edit", ['quick_edit' => ['name' => 'Changed']]);
    // Without CSRF token: 422 with the right, refused before without it
    self::assertResponseStatusCodeSame(200 === $status ? 422 : $status);
    self::assertSame([$name], $this->names());
  }

  /**
   * testARuleThatRefusesTheEditionRefusesTheQuickEdit
   * The rule only knows the action "edit" (Fixtures/Security/PageObjectRight, "Read only").
   *
   * @return void
   */
  public function testARuleThatRefusesTheEditionRefusesTheQuickEdit(): void
  {
    $page = $this->page('Read only page');
    $this->userWithRoles('author', ['ROLE_PAGES', 'ROLE_PAGES_EDIT']);

    self::assertNull($this->url($page, 'author'));
    $this->login('author');
    $this->client->request('GET', "/austral-admin/pages/{$page->getId()}/quick-edit");
    self::assertResponseStatusCodeSame(403);
  }

  /**
   * testAnErrorOfTheAdminDoesNotBreakTheWebsite
   *
   * @return void
   */
  public function testAnErrorOfTheAdminDoesNotBreakTheWebsite(): void
  {
    $page = $this->page('Services');
    $this->listen(AdminEvents::QUERY, static function (): void {
      throw new \RuntimeException('Error of a listener.');
    });

    self::assertSame('', $this->render($page, 'root'));
  }

  /**
   * testAModuleWithoutEditionHasNoQuickEdit
   *
   * @return void
   */
  public function testAModuleWithoutEditionHasNoQuickEdit(): void
  {
    $page = $this->page('Services');
    $this->login('root');

    $this->client->request('GET', "/austral-admin/tree/{$page->getId()}/quick-edit");

    self::assertResponseStatusCodeSame(404);
  }

  /**
   * testTheUrlHasTheVariantOfTheEntity
   * With the right on "articles" only (a variant by category).
   *
   * @return void
   */
  public function testTheUrlHasTheVariantOfTheEntity(): void
  {
    $this->userWithRoles('author', ['ROLE_ARTICLES', 'ROLE_ARTICLES_EDIT']);
    $event = $this->page('Event', 'events');
    $unknown = $this->page('Unknown', 'other');

    self::assertSame("/austral-admin/articles/events/{$event->getId()}/quick-edit", $this->url($event, 'author'));
    self::assertNull($this->url($unknown, 'author'), 'In no variant.');
  }

  /**
   * testTheComponentRendersTheButtonOfTheEntity
   *
   * @return void
   */
  public function testTheComponentRendersTheButtonOfTheEntity(): void
  {
    $page = $this->page('Services');

    $crawler = new Crawler($this->render($page, 'root'));

    self::assertSame("/austral-admin/pages/{$page->getId()}/quick-edit", $crawler->filter('iframe[data-austral-quick-edit-frame]')->attr('data-austral-quick-edit-frame'));
    self::assertNull($crawler->filter('iframe')->attr('src'), 'The form is loaded when the modal opens.');
    self::assertCount(1, $crawler->filter('button[data-austral-quick-edit-open][aria-haspopup="dialog"]'));
    self::assertCount(1, $crawler->filter('dialog[data-austral-quick-edit-dialog][aria-labelledby="austral-quick-edit-title"] #austral-quick-edit-title'));
    self::assertNotNull($crawler->filter('button[data-austral-quick-edit-close]')->attr('aria-label'));
    // CSP: nothing inline, the nonce on the files
    self::assertCount(0, $crawler->filter('style, [style], script:not([src]), script:not([nonce]), link:not([nonce])'));
    foreach (['script' => 'src', 'link' => 'href'] as $tag => $attribute)
    {
      $file = (string) preg_replace('#^/?bundles/australadmin/#', '', (string) $crawler->filter($tag)->attr($attribute));
      self::assertFileExists(\dirname(__DIR__, 2)."/public/{$file}");
    }
  }

  /**
   * testTheComponentRendersNothing
   * For a visitor, a user without right, and a page without entity.
   *
   * @return void
   */
  public function testTheComponentRendersNothing(): void
  {
    $page = $this->page('Services');

    self::assertSame('', $this->render($page, null));
    self::assertSame('', $this->render($page, 'editor'), 'ROLE_PAGES only.');
    self::assertSame('', $this->render(null, 'root'));
  }

  /**
   * testTheEntityOfTheProviders
   *
   * @return void
   */
  public function testTheEntityOfTheProviders(): void
  {
    $displayed = $this->page('Displayed');
    $other = $this->page('Other one');
    $provider = new class(new QuickEditObject($displayed, 'fr', ['url' => '12'])) implements QuickEditObjectProviderInterface {
      /**
       * @param QuickEditObject|null $object
       */
      public function __construct(private readonly ?QuickEditObject $object)
      {
      }

      /**
       * {@inheritDoc}
       */
      public function getQuickEditObject(Request $request): ?QuickEditObject
      {
        return $this->object;
      }
    };
    $unknown = new $provider(null);

    $this->asUser('root', function (RequestStack $requestStack) use ($unknown, $provider, $displayed, $other): void {
      $component = new QuickEdit($requestStack, [$unknown, $provider], $this->urlGenerator());
      self::assertSame("/austral-admin/pages/{$displayed->getId()}/quick-edit?url=12", $component->getUrl());

      $component = new QuickEdit($requestStack, [$unknown, $provider], $this->urlGenerator());
      $component->object = $displayed;
      self::assertSame("/austral-admin/pages/{$displayed->getId()}/quick-edit?url=12", $component->getUrl());

      $component = new QuickEdit($requestStack, [$unknown, $provider], $this->urlGenerator());
      $component->object = $other;
      self::assertSame("/austral-admin/pages/{$other->getId()}/quick-edit", $component->getUrl(), 'The parameters of the page are not the ones of another entity.');
    });
  }

  /**
   * url
   *
   * @param Page   $page
   * @param string $username
   *
   * @return string|null
   */
  private function url(Page $page, string $username): ?string
  {
    return $this->asUser($username, fn (RequestStack $requestStack): ?string => $this->urlGenerator()->generate(new QuickEditObject($page), $requestStack->getMainRequest() ?? new Request()));
  }

  /**
   * render
   *
   * @param Page|null   $page
   * @param string|null $username Null for a visitor
   *
   * @return string
   */
  private function render(?Page $page, ?string $username): string
  {
    $twig = static::getContainer()->get('twig');
    self::assertInstanceOf(Environment::class, $twig);

    return trim($this->asUser($username, static fn (): string => $twig->createTemplate('<twig:Austral:QuickEdit object="{{ page }}"/>')->render(['page' => $page])));
  }

  /**
   * urlGenerator
   *
   * @return QuickEditUrlGenerator
   */
  private function urlGenerator(): QuickEditUrlGenerator
  {
    $urlGenerator = static::getContainer()->get(QuickEditUrlGenerator::class);
    self::assertInstanceOf(QuickEditUrlGenerator::class, $urlGenerator);

    return $urlGenerator;
  }

  /**
   * asUser
   * Calls a function in a page of the website, for a user or a visitor.
   *
   * @template R
   *
   * @param string|null               $username
   * @param callable(RequestStack): R $function
   *
   * @return R
   */
  private function asUser(?string $username, callable $function): mixed
  {
    $request = Request::create('/services');
    $request->setSession(new Session(new MockArraySessionStorage()));
    $user = null !== $username ? $this->findUser($username) : null;
    $tokenStorage = static::getContainer()->get('security.token_storage');
    self::assertInstanceOf(TokenStorageInterface::class, $tokenStorage);
    $requestStack = static::getContainer()->get('request_stack');
    self::assertInstanceOf(RequestStack::class, $requestStack);
    $tokenStorage->setToken($user instanceof User ? new UsernamePasswordToken($user, 'website', $user->getRoles()) : null);
    $requestStack->push($request);
    try
    {
      return $function($requestStack);
    }
    finally
    {
      $requestStack->pop();
      $tokenStorage->setToken(null);
    }
  }
}
