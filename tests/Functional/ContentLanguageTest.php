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

use Austral\AdminBundle\Template\TemplateParameters;
use Austral\AdminBundle\Tests\Fixtures\Admin\PostAdmin;
use Austral\AdminBundle\Tests\Fixtures\Entity\Post;

/**
 * Without languages of the content (austral_admin.languages.content empty), the content is in the default language of
 * the site (austral_http.default_language, "fr" here), not in the language of the interface of the user ("en"): a
 * new translated entity gets its translation in the language of the site, the one of its URLs (seo-bundle).
 */
final class ContentLanguageTest extends AdminWebTestCase
{
  protected static function adminConfig(): array
  {
    return [
      'modules' => [
        'posts' => ['name' => 'Posts', 'class' => PostAdmin::class, 'entity_manager' => 'test.entity_manager.post', 'navigation' => ['position' => 30]],
      ],
    ];
  }

  protected static function httpConfig(): array
  {
    return ['default_language' => 'fr', 'languages' => ['fr']];
  }

  public function testANewEntityGetsItsTranslationInTheLanguageOfTheSite(): void
  {
    $this->login('root');
    $crawler = $this->client->request('GET', '/austral-admin/posts/new');
    self::assertResponseIsSuccessful();

    $this->client->submit($crawler->filter('form#austral-admin-form')->form(), ['form[name]' => 'Post', 'form[title]' => 'Bonjour']);

    self::assertResponseRedirects();
    $this->doctrine()->clear();
    $post = $this->doctrine()->getRepository(Post::class)->findOneBy(['name' => 'Post']);
    self::assertInstanceOf(Post::class, $post);
    self::assertSame(['fr'], array_map(\strval(...), $post->getLanguages()), 'The language of the site, not the one of the user (en).');
  }

  public function testTheLanguageOfTheContentOfTheTemplatesIsTheLanguageOfTheSite(): void
  {
    $this->login('root');

    $this->client->request('GET', '/austral-admin/posts');

    self::assertResponseIsSuccessful();
    $templateParameters = static::getContainer()->get(TemplateParameters::class);
    self::assertInstanceOf(TemplateParameters::class, $templateParameters);
    self::assertSame(['interface' => 'en', 'current' => 'fr', 'default' => 'fr', 'list' => []], $templateParameters->getParameter('language'));
  }
}
