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

use Austral\AdminBundle\Tests\Fixtures\Admin\PostAdmin;
use Austral\AdminBundle\Tests\Fixtures\Entity\Post;

/**
 * The rights by object of a translated entity: the creation of a translation is an action on the entity.
 */
final class ObjectRightsTranslationTest extends ObjectActionsWebTestCase
{
  /**
   * {@inheritDoc}
   */
  protected static function adminConfig(): array
  {
    return [
      'languages' => ['content' => ['en', 'fr']],
      'modules' => [
        'posts' => ['name' => 'Posts', 'class' => PostAdmin::class, 'entity_manager' => 'test.entity_manager.post', 'objectRights' => true, 'batchActions' => true, 'navigation' => ['position' => 30]],
      ],
    ];
  }

  /**
   * {@inheritDoc}
   */
  protected static function editorRoles(): array
  {
    return ['ROLE_POSTS', 'ROLE_POSTS_EDIT', 'ROLE_POSTS_DELETE'];
  }

  /**
   * testTheCreationOfATranslation
   *
   * @return void
   */
  public function testTheCreationOfATranslation(): void
  {
    $mine = $this->post('Mine');
    $other = $this->post('Other');
    $locked = $this->post('Locked');
    $this->login('editor');
    $token = $this->csrfToken('/austral-admin/posts');

    foreach ([$other => 404, $locked => 403, $mine => 302] as $id => $status)
    {
      $this->client->request('POST', "/austral-admin/posts/{$id}/translate/en", ['_token' => $token]);
      self::assertResponseStatusCodeSame($status);
      self::assertSame(302 === $status ? ['en', 'fr'] : ['fr'], $this->languages($id));
    }
    $this->client->request('GET', "/austral-admin/posts/{$locked}/edit/fr");
    self::assertResponseStatusCodeSame(403);
  }

  /**
   * testTheBatchActionsKeepTheLanguage
   *
   * @return void
   */
  public function testTheBatchActionsKeepTheLanguage(): void
  {
    $mine = $this->post('Mine');
    $other = $this->post('Other');
    $this->login('editor');
    $crawler = $this->client->request('GET', '/austral-admin/posts/fr');
    self::assertResponseIsSuccessful();
    self::assertSame('/austral-admin/posts/batch/fr', $crawler->filter('form#austral-admin-batch')->attr('action'));

    $this->client->request('POST', '/austral-admin/posts/batch/fr', ['_token' => $this->csrfToken('/austral-admin/posts'), 'action' => 'delete', 'ids' => [$mine, $other]]);
    self::assertResponseRedirects();
    $this->doctrine()->clear();
    self::assertNull($this->doctrine()->find(Post::class, $mine));
    self::assertNotNull($this->doctrine()->find(Post::class, $other));
  }

  /**
   * post
   *
   * @param string $name
   *
   * @return string The id of a post with a French translation
   */
  private function post(string $name): string
  {
    $post = new Post()->setName($name)->translate('fr', $name);
    $this->doctrine()->persist($post);
    $this->doctrine()->flush();

    return $post->getId();
  }

  /**
   * languages
   *
   * @param string $id
   *
   * @return list<string> The languages of the translations saved
   */
  private function languages(string $id): array
  {
    $this->doctrine()->clear();
    $post = $this->doctrine()->find(Post::class, $id);
    self::assertInstanceOf(Post::class, $post);
    $languages = array_map(\strval(...), $post->getLanguages());
    sort($languages);

    return $languages;
  }
}
