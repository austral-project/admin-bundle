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
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

/**
 * The quick edit of a translated entity without languages of the content: the form is in the default language of the
 * site ("fr" here), the button is on the pages in this language only.
 */
final class QuickEditDefaultLanguageTest extends AdminWebTestCase
{
  /**
   * {@inheritDoc}
   */
  protected static function adminConfig(): array
  {
    return [
      'modules' => [
        'posts' => ['name' => 'Posts', 'class' => PostAdmin::class, 'entity_manager' => 'test.entity_manager.post'],
      ],
    ];
  }

  /**
   * {@inheritDoc}
   */
  protected static function httpConfig(): array
  {
    return ['default_language' => 'fr', 'languages' => ['fr', 'en']];
  }

  /**
   * testTheButtonIsOnThePagesInTheLanguageOfTheForm
   *
   * @return void
   */
  public function testTheButtonIsOnThePagesInTheLanguageOfTheForm(): void
  {
    $post = new Post()->setName('Post')->translate('en', 'Hello')->translate('fr', 'Bonjour');
    $this->doctrine()->persist($post);
    $this->doctrine()->flush();
    $this->doctrine()->clear();
    $post = $this->doctrine()->find(Post::class, $post->getId());
    self::assertInstanceOf(Post::class, $post);
    $user = $this->findUser('root');
    $tokenStorage = static::getContainer()->get('security.token_storage');
    self::assertInstanceOf(TokenStorageInterface::class, $tokenStorage);
    $tokenStorage->setToken(new UsernamePasswordToken($user, 'website', $user->getRoles()));
    $urlGenerator = static::getContainer()->get(QuickEditUrlGenerator::class);
    self::assertInstanceOf(QuickEditUrlGenerator::class, $urlGenerator);

    self::assertSame("/austral-admin/posts/{$post->getId()}/quick-edit", $urlGenerator->generate(new QuickEditObject($post, 'fr'), new Request()));
    self::assertNull($urlGenerator->generate(new QuickEditObject($post, 'en'), new Request()));

    $this->login('root');
    $crawler = $this->client->request('GET', "/austral-admin/posts/{$post->getId()}/quick-edit");
    self::assertSame('Bonjour', $crawler->filter('[name="quick_edit[title]"]')->attr('value'));
  }
}
