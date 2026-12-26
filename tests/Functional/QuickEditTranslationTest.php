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

use Austral\AdminBundle\QuickEdit\QuickEditObject;
use Austral\AdminBundle\QuickEdit\QuickEditUrlGenerator;
use Austral\AdminBundle\Tests\Fixtures\Admin\PostAdmin;
use Austral\AdminBundle\Tests\Fixtures\Entity\Post;
use Austral\AdminBundle\Tests\Fixtures\Entity\PostTranslate;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

/**
 * The quick edit of a translated entity: in the language of the page displayed, never in a language without translation.
 */
final class QuickEditTranslationTest extends AdminWebTestCase
{
  /**
   * {@inheritDoc}
   */
  protected static function adminConfig(): array
  {
    return [
      'languages' => ['content' => ['en', 'fr', 'de']],
      'modules' => [
        'posts' => ['name' => 'Posts', 'class' => PostAdmin::class, 'entity_manager' => 'test.entity_manager.post'],
      ],
    ];
  }

  /**
   * testTheLanguageOfThePageDisplayed
   *
   * @return void
   */
  public function testTheLanguageOfThePageDisplayed(): void
  {
    $post = $this->post();
    $user = $this->findUser('root');
    $tokenStorage = static::getContainer()->get('security.token_storage');
    self::assertInstanceOf(TokenStorageInterface::class, $tokenStorage);
    $tokenStorage->setToken(new UsernamePasswordToken($user, 'website', $user->getRoles()));
    $urlGenerator = static::getContainer()->get(QuickEditUrlGenerator::class);
    self::assertInstanceOf(QuickEditUrlGenerator::class, $urlGenerator);

    self::assertSame("/austral-admin/posts/{$post->getId()}/quick-edit/fr", $urlGenerator->generate(new QuickEditObject($post, 'fr'), new Request()));
    self::assertNull($urlGenerator->generate(new QuickEditObject($post, 'es'), new Request()), 'The form would open another language.');
  }

  /**
   * testTheSaveChangesTheTranslationOfThePage
   *
   * @return void
   */
  public function testTheSaveChangesTheTranslationOfThePage(): void
  {
    $post = $this->post();
    $this->login('root');
    $crawler = $this->client->request('GET', "/austral-admin/posts/{$post->getId()}/quick-edit/fr");
    self::assertResponseIsSuccessful();
    self::assertSame('Bonjour', $crawler->filter('[name="quick_edit[title]"]')->attr('value'));

    $this->client->submit($crawler->filter('form')->form(), ['quick_edit[title]' => 'Bonsoir']);

    self::assertResponseIsSuccessful();
    self::assertSame(['en' => 'Hello', 'fr' => 'Bonsoir'], $this->titles($post));
  }

  /**
   * testALanguageWithoutTranslationIsRefused
   *
   * @return void
   */
  public function testALanguageWithoutTranslationIsRefused(): void
  {
    $post = $this->post();
    $this->login('root');

    $crawler = $this->client->request('GET', "/austral-admin/posts/{$post->getId()}/quick-edit/de");
    self::assertResponseIsSuccessful();
    self::assertCount(0, $crawler->filter('form'));
    self::assertCount(1, $crawler->filter('[data-quick-edit-close]'));

    $this->client->request('POST', "/austral-admin/posts/{$post->getId()}/quick-edit/de", ['quick_edit' => ['title' => 'Guten Tag']]);
    self::assertResponseStatusCodeSame(409);
    self::assertSame(['en' => 'Hello', 'fr' => 'Bonjour'], $this->titles($post));
  }

  /**
   * titles
   *
   * @param Post $post
   *
   * @return array<string, string|null> The titles saved, by language
   */
  private function titles(Post $post): array
  {
    $this->doctrine()->clear();
    $saved = $this->doctrine()->getRepository(Post::class)->find($post->getId());
    self::assertInstanceOf(Post::class, $saved);
    $titles = [];
    foreach (array_map(\strval(...), $saved->getLanguages()) as $language)
    {
      $translate = $saved->getTranslateByLanguage($language);
      self::assertInstanceOf(PostTranslate::class, $translate);
      $titles[$language] = $translate->getTitle();
    }
    ksort($titles);

    return $titles;
  }

  /**
   * post
   *
   * @return Post A post in English and in French
   */
  private function post(): Post
  {
    $post = new Post()->setName('Post')->translate('en', 'Hello')->translate('fr', 'Bonjour');
    $this->doctrine()->persist($post);
    $this->doctrine()->flush();
    $this->doctrine()->clear();

    return $post;
  }
}
