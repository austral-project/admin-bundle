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

use Austral\AdminBundle\Module\ModuleFactory;
use Austral\AdminBundle\Page\FormPage;
use Austral\AdminBundle\Tests\Fixtures\Admin\PostAdmin;
use Austral\AdminBundle\Tests\Fixtures\Entity\Post;
use Austral\AdminBundle\Tests\Fixtures\Entity\PostTranslate;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * A translated entity in the admin (languages of the content "en" and "fr"): opened in a language without
 * translation, the page offers to create the translation (POST, CSRF, right of the edition) instead of a form whose
 * values would never be saved; FormPage::save() refuses a translation that is not one of the translations of the
 * entity; without language in the URL, the form is in the language of the user when the entity has it, else in its
 * reference language.
 */
final class TranslationTest extends AdminWebTestCase
{
  /**
   * A page of the admin with the CSRF token.
   */
  private const string LIST_URL = '/austral-admin/posts';

  protected static function adminConfig(): array
  {
    return [
      'languages' => ['content' => ['en', 'fr']],
      'modules' => [
        'posts' => ['name' => 'Posts', 'class' => PostAdmin::class, 'entity_manager' => 'test.entity_manager.post', 'navigation' => ['position' => 30]],
      ],
    ];
  }

  protected static function editorRoles(): array
  {
    // The list of the posts only: no right of edition
    return ['ROLE_POSTS'];
  }

  public function testOnlyTheEntityModulesHaveTheLanguagesOfTheContent(): void
  {
    $this->login('root');

    // The dashboard has no module: _languages.html.twig read "module.definition" of null (500 with strict variables)
    foreach (['/austral-admin/', '/austral-admin/library', '/austral-admin/status-configuration', '/austral-admin/me'] as $url)
    {
      $crawler = $this->client->request('GET', $url);
      self::assertResponseIsSuccessful($url);
      self::assertCount(0, $crawler->filter('a[hreflang]'), "No language of the content on {$url}.");
    }

    $crawler = $this->client->request('GET', self::LIST_URL);
    self::assertSame(['en', 'fr'], $crawler->filter('a[hreflang]')->each(static fn ($link): ?string => $link->attr('hreflang')));
  }

  public function testTheEditionInALanguageWithoutTranslationOffersToCreateIt(): void
  {
    $post = $this->post(['fr' => 'Bonjour']);
    $this->login('root');

    $crawler = $this->client->request('GET', "/austral-admin/posts/{$post->getId()}/edit/en");

    self::assertResponseIsSuccessful();
    self::assertCount(0, $crawler->filter('form#austral-admin-form'), 'No form of edition: its values would not be saved.');
    $form = $crawler->filter('form.austral-admin-translation-form');
    self::assertCount(1, $form, 'The form of the button "Create the translation".');
    self::assertSame('post', strtolower((string) $form->attr('method')));
    self::assertSame("/austral-admin/posts/{$post->getId()}/translate/en", $form->attr('action'));
    self::assertNotSame('', (string) $form->filter('input[name="_token"]')->attr('value'), 'The CSRF token of the admin.');
    self::assertStringContainsString('Create the translation', $form->filter('button[type="submit"]')->text());
    self::assertStringContainsString('No translation in English', $crawler->filter('.austral-admin-translation-missing')->text());
    self::assertSame(['fr'], $this->languages($post), 'Nothing is created by the GET.');
  }

  public function testTheCreationOfATranslationWithoutCsrfTokenIsRefused(): void
  {
    $post = $this->post(['fr' => 'Bonjour']);
    $this->login('root');

    $this->client->request('POST', "/austral-admin/posts/{$post->getId()}/translate/en");

    self::assertResponseStatusCodeSame(403);
    self::assertSame(['fr'], $this->languages($post));
  }

  public function testTheButtonCreatesTheTranslationFromTheReferenceOne(): void
  {
    $post = $this->post(['fr' => 'Bonjour'], 'Hello post', 'Contenu');
    $this->login('root');
    $crawler = $this->client->request('GET', "/austral-admin/posts/{$post->getId()}/edit/en");

    $this->client->submit($crawler->filter('form.austral-admin-translation-form')->form());

    self::assertResponseRedirects("/austral-admin/posts/{$post->getId()}/edit/en");
    $crawler = $this->client->followRedirect();
    self::assertResponseIsSuccessful();
    self::assertCount(1, $crawler->filter('form#austral-admin-form'), 'The form in the new language.');
    self::assertStringContainsString('The translation is created.', $crawler->filter('.notification-success')->text());
    self::assertSame(['en', 'fr'], $this->languages($post), 'Saved in the database.');
    $english = $this->translation($post, 'en');
    $french = $this->translation($post, 'fr');
    self::assertSame('Bonjour', $english->getTitle(), 'A copy of the reference translation.');
    self::assertSame('Contenu', $english->getContent());
    self::assertNotSame($french->getId(), $english->getId());
    self::assertFalse($english->getIsReferent(), 'The reference translation stays the French one.');
    self::assertTrue($french->getIsReferent());
  }

  public function testAnExistingTranslationIsNotCreatedAgain(): void
  {
    $post = $this->post(['fr' => 'Bonjour', 'en' => 'Hello']);
    $this->login('root');
    $token = $this->csrfToken(self::LIST_URL);

    $this->client->request('POST', "/austral-admin/posts/{$post->getId()}/translate/en", ['_token' => $token]);

    self::assertResponseRedirects("/austral-admin/posts/{$post->getId()}/edit/en");
    self::assertSame(['en', 'fr'], $this->languages($post));
    self::assertSame('Hello', $this->translation($post, 'en')->getTitle(), 'Unchanged.');
  }

  public function testTheCreationOfATranslationNeedsTheRightOfEdition(): void
  {
    $post = $this->post(['fr' => 'Bonjour']);
    $this->login('editor');
    $token = $this->csrfToken(self::LIST_URL);

    $this->client->request('POST', "/austral-admin/posts/{$post->getId()}/translate/en", ['_token' => $token]);

    self::assertResponseStatusCodeSame(403);
    self::assertSame(['fr'], $this->languages($post));
  }

  public function testTheCreationOfATranslationNeedsALanguageOfTheContent(): void
  {
    $post = $this->post(['fr' => 'Bonjour']);
    $this->login('root');
    $token = $this->csrfToken(self::LIST_URL);

    $this->client->request('POST', "/austral-admin/posts/{$post->getId()}/translate/de", ['_token' => $token]);
    self::assertResponseStatusCodeSame(404);
    $this->client->request('POST', "/austral-admin/posts/{$post->getId()}/translate", ['_token' => $token]);
    self::assertResponseStatusCodeSame(404);
    self::assertSame(['fr'], $this->languages($post));
  }

  public function testTheFormOfAnExistingTranslationIsSaved(): void
  {
    $post = $this->post(['fr' => 'Bonjour', 'en' => 'Hello']);
    $this->login('root');
    $crawler = $this->client->request('GET', "/austral-admin/posts/{$post->getId()}/edit/en");
    self::assertSame('Hello', $crawler->filter('input[name="form[title]"]')->attr('value'));

    $this->client->submit($crawler->filter('form#austral-admin-form')->form(), ['form[title]' => 'Hello world']);

    self::assertResponseRedirects("/austral-admin/posts/{$post->getId()}/edit/en");
    self::assertSame('Hello world', $this->translation($post, 'en')->getTitle(), 'Read again from the database.');
    self::assertSame('Bonjour', $this->translation($post, 'fr')->getTitle());
  }

  public function testAFormSentInALanguageWithoutTranslationSavesNothing(): void
  {
    $post = $this->post(['fr' => 'Bonjour']);
    $this->login('root');
    // The CSRF token of the form, from the form in the reference language
    $token = (string) $this->client->request('GET', "/austral-admin/posts/{$post->getId()}/edit/fr")->filter('input[name="form[_token]"]')->attr('value');

    $crawler = $this->client->request('POST', "/austral-admin/posts/{$post->getId()}/edit/en", ['form' => ['name' => 'Changed', 'title' => 'Hello', '_token' => $token]]);

    self::assertResponseStatusCodeSame(409);
    self::assertStringContainsString('This element has no translation in this language', $crawler->filter('.notification-error')->text());
    self::assertCount(0, $crawler->filter('.notification-success'), 'Never "saved".');
    self::assertSame(['fr'], $this->languages($post));
    self::assertSame('Bonjour', $this->translation($post, 'fr')->getTitle());
    self::assertSame('Post', $this->reloadPost($post)->getName());
  }

  public function testWithoutLanguageInTheUrlTheFormIsInTheLanguageOfTheUser(): void
  {
    $post = $this->post(['fr' => 'Bonjour', 'en' => 'Hello']);
    $this->login('root');

    $crawler = $this->client->request('GET', "/austral-admin/posts/{$post->getId()}/edit");

    self::assertResponseIsSuccessful();
    self::assertSame('Hello', $crawler->filter('input[name="form[title]"]')->attr('value'), 'The language of the user (en).');
  }

  public function testWithoutLanguageInTheUrlTheFormIsInTheReferenceLanguageWhenTheUserLanguageIsMissing(): void
  {
    $post = $this->post(['fr' => 'Bonjour']);
    $this->login('root');
    $crawler = $this->client->request('GET', "/austral-admin/posts/{$post->getId()}/edit");
    self::assertResponseIsSuccessful();
    self::assertSame('Bonjour', $crawler->filter('input[name="form[title]"]')->attr('value'), 'The reference translation (fr).');

    $this->client->submit($crawler->filter('form#austral-admin-form')->form(), ['form[title]' => 'Bonjour à tous']);

    self::assertResponseRedirects();
    self::assertSame(['fr'], $this->languages($post), 'No translation in the language of the user.');
    self::assertSame('Bonjour à tous', $this->translation($post, 'fr')->getTitle(), 'Saved into the reference translation.');
  }

  public function testSaveRefusesATranslationThatIsNotOneOfTheTranslationsOfTheEntity(): void
  {
    $post = $this->post(['fr' => 'Bonjour']);
    $requestStack = static::getContainer()->get('request_stack');
    self::assertInstanceOf(RequestStack::class, $requestStack);
    $requestStack->push($request = new Request());
    $factory = static::getContainer()->get('austral.admin.module_factory');
    self::assertInstanceOf(ModuleFactory::class, $factory);
    $module = $factory->create('posts');
    $formPage = static::getContainer()->get(FormPage::class);
    self::assertInstanceOf(FormPage::class, $formPage);
    $post = $this->reloadPost($post);
    // A language without translation: entity-translate-bundle gives a copy of the French one, made in memory
    $post->setCurrentLanguage('en');

    $form = $formPage->createForm($module, $request, $post, false, ['csrf_protection' => false]);
    try
    {
      // entity-translate-bundle refuses the value as soon as the form writes it into the copy; save() refuses it too
      $form->submit(['name' => 'Changed', 'title' => 'Hello']);
      $formPage->save($module, $request, $form, $post);
      self::fail('A translation that is not one of the translations of the entity must be refused.');
    }
    catch (\LogicException $exception)
    {
      self::assertStringContainsString('has no translation in the language "en"', $exception->getMessage());
    }

    self::assertSame(['fr'], $this->languages($post), 'Nothing saved.');
    self::assertSame('Bonjour', $this->translation($post, 'fr')->getTitle());
    self::assertSame('Post', $this->reloadPost($post)->getName());
  }

  /**
   * A post saved with its translations, the first one is the reference one.
   *
   * @param array<string, string> $titles Language => title
   */
  private function post(array $titles, string $name = 'Post', ?string $content = null): Post
  {
    $post = new Post();
    $post->setName($name);
    foreach ($titles as $language => $title)
    {
      $post->translate($language, $title, $content);
    }
    $this->doctrine()->persist($post);
    $this->doctrine()->flush();

    return $post;
  }

  private function reloadPost(Post $post): Post
  {
    $this->doctrine()->clear();
    $reloaded = $this->doctrine()->find(Post::class, $post->getId());
    self::assertInstanceOf(Post::class, $reloaded);

    return $reloaded;
  }

  /**
   * @return list<string> Languages of the translations saved in the database
   */
  private function languages(Post $post): array
  {
    $languages = array_map(\strval(...), $this->reloadPost($post)->getLanguages());
    sort($languages);

    return $languages;
  }

  private function translation(Post $post, string $language): PostTranslate
  {
    $translation = $this->reloadPost($post)->getTranslateByLanguage($language);
    self::assertInstanceOf(PostTranslate::class, $translation, "No translation \"{$language}\" in the database.");

    return $translation;
  }
}
