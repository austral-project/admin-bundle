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

use Austral\AdminBundle\Listener\EntityFieldModalListener;
use Austral\AdminBundle\Page\FormPage;
use Austral\AdminBundle\Routing\AdminRouteLoader;
use Austral\AdminBundle\Tests\Fixtures\Admin\PostAdmin;
use Austral\AdminBundle\Tests\Fixtures\Entity\Page;
use Austral\AdminBundle\Tests\Fixtures\Entity\Post;
use Austral\AdminBundle\Tests\Fixtures\Entity\PostTranslate;
use Austral\FormBundle\Event\FieldBuildEvent;
use Austral\FormBundle\Event\FormEvents;
use Austral\FormBundle\Field\EntityField;
use Austral\FormBundle\Mapper\FormMapper;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

/**
 * Austral Form Modal Translation Test.
 *
 * With languages of the content: the URLs of an EntityField are in the language of the page (the object is created
 * or edited in the language of the main object), the form of a modal is sent in this language, and an entity
 * opened in a language without translation shows the message only (no form, no button that creates the
 * translation), its POST saves nothing (HTTP 409).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
#[CoversClass(FormPage::class)]
#[CoversClass(EntityFieldModalListener::class)]
final class FormModalTranslationTest extends AdminWebTestCase
{
  /**
   * {@inheritDoc}
   */
  protected static function adminConfig(): array
  {
    return [
      'languages' => ['content' => ['en', 'fr']],
      'modules' => [
        'posts' => ['name' => 'Posts', 'class' => PostAdmin::class, 'entity_manager' => 'test.entity_manager.post', 'navigation' => ['position' => 30]],
      ],
    ];
  }

  public function testTheUrlsOfAnEntityFieldAreInTheLanguageOfThePage(): void
  {
    $user = $this->findUser('root');
    $tokenStorage = static::getContainer()->get('security.token_storage');
    self::assertInstanceOf(TokenStorageInterface::class, $tokenStorage);
    $tokenStorage->setToken(new UsernamePasswordToken($user, 'austral_admin', $user->getRoles()));
    $request = Request::create('/austral-admin/pages/new/fr');
    $request->attributes->add([AdminRouteLoader::ATTRIBUTE_ADMIN => true, AdminRouteLoader::ATTRIBUTE_MODULE => 'pages', AdminRouteLoader::ATTRIBUTE_ACTION => 'create', 'language' => 'fr']);
    $requestStack = static::getContainer()->get('request_stack');
    self::assertInstanceOf(RequestStack::class, $requestStack);
    $formFactory = static::getContainer()->get('form.factory');
    self::assertInstanceOf(FormFactoryInterface::class, $formFactory);
    $dispatcher = static::getContainer()->get('event_dispatcher');
    self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);
    $field = EntityField::create('post', Post::class);

    $requestStack->push($request);
    try
    {
      $dispatcher->dispatch(new FieldBuildEvent(new FormMapper('form', Page::class), $field, $formFactory->createNamedBuilder('form', FormType::class)), FormEvents::FIELD_BUILD);
    }
    finally
    {
      $requestStack->pop();
    }

    self::assertSame('/austral-admin/posts/new/fr?view=modal', $field->getCreateUrl());
    self::assertSame('/austral-admin/posts/__id__/edit/fr?view=modal', $field->getEditUrl());
  }

  public function testTheFormOfAModalIsSentInItsLanguage(): void
  {
    $post = $this->post(['fr' => 'Bonjour', 'en' => 'Hello']);
    $this->login('root');

    $form = $this->form($this->json('GET', "/austral-admin/posts/{$post->getId()}/edit/fr?view=modal", 200));
    $name = (string) $form->attr('name');
    self::assertMatchesRegularExpression('/^form_modal_posts_[a-f0-9]{8}$/', $name);
    self::assertStringStartsWith("/austral-admin/posts/{$post->getId()}/edit/fr?view=modal&modal=", (string) $form->attr('action'));
    self::assertSame('Bonjour', $form->filter("[name=\"{$name}[title]\"]")->attr('value'));

    $json = $this->json('POST', (string) $form->attr('action'), 200, [$name => ['name' => 'Post', 'title' => 'Salut', '_token' => $this->token($form)]]);

    self::assertTrue($json['modalClose'] ?? null);
    $this->doctrine()->clear();
    $reloaded = $this->doctrine()->find(Post::class, $post->getId());
    self::assertInstanceOf(Post::class, $reloaded);
    $french = $reloaded->getTranslateByLanguage('fr');
    $english = $reloaded->getTranslateByLanguage('en');
    self::assertInstanceOf(PostTranslate::class, $french);
    self::assertInstanceOf(PostTranslate::class, $english);
    self::assertSame('Salut', $french->getTitle());
    self::assertSame('Hello', $english->getTitle(), 'The other language is unchanged.');
  }

  public function testAMissingTranslationInAModalShowsTheMessageOnly(): void
  {
    $post = $this->post(['fr' => 'Bonjour']);
    $this->login('root');

    $json = $this->json('GET', "/austral-admin/posts/{$post->getId()}/edit/en?view=modal", 200);

    self::assertSame('success', $json['status']);
    $crawler = new Crawler($json['templateHtml']);
    self::assertCount(0, $crawler->filter('form'), 'No form: its values would not be saved, and the creation of the translation opens the page.');
    self::assertStringContainsString('This element has no translation in English yet', $crawler->text());
    self::assertCount(1, $crawler->filter('[data-modal-close]'));
    self::assertSame(['fr'], $this->languages($post), 'Nothing is created by the GET.');
  }

  public function testAFormSentInALanguageWithoutTranslationSavesNothing(): void
  {
    $post = $this->post(['fr' => 'Bonjour']);
    $this->login('root');
    $form = $this->form($this->json('GET', "/austral-admin/posts/{$post->getId()}/edit/fr?view=modal", 200));
    $name = (string) $form->attr('name');
    $action = str_replace('/edit/fr?', '/edit/en?', (string) $form->attr('action'));

    $json = $this->json('POST', $action, 409, [$name => ['name' => 'Changed', 'title' => 'Hello', '_token' => $this->token($form)]]);

    self::assertArrayNotHasKey('modalClose', $json);
    self::assertSame([], $this->flashes(), 'No flash message in a modal.');
    self::assertSame(['fr'], $this->languages($post));
    $this->doctrine()->clear();
    self::assertSame('Post', $this->doctrine()->find(Post::class, $post->getId())?->getName());
  }

  /**
   * @param array<string, string> $titles Title by language
   */
  private function post(array $titles): Post
  {
    $post = new Post();
    $post->setName('Post');
    foreach ($titles as $language => $title)
    {
      $post->translate($language, $title);
    }
    $this->doctrine()->persist($post);
    $this->doctrine()->flush();

    return $post;
  }

  /**
   * @return list<string> Languages of the translations saved in the database
   */
  private function languages(Post $post): array
  {
    $this->doctrine()->clear();
    $reloaded = $this->doctrine()->find(Post::class, $post->getId());
    self::assertInstanceOf(Post::class, $reloaded);
    $languages = array_map(\strval(...), $reloaded->getLanguages());
    sort($languages);

    return $languages;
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
