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

use Austral\AdminBundle\Routing\AdminRouteLoader;
use Austral\AdminBundle\Tests\Fixtures\MailCollector;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\RouterInterface;

/**
 * The admin on its own host, at the root of the host: austral_admin.host "admin.example.com" and path "/"; the
 * firewall and the access rules of the test application have "host: %austral_admin.host%".
 */
final class AdminHostTest extends AdminWebTestCase
{
  private const string ADMIN = 'http://admin.example.com';
  private const string FRONT = 'http://www.example.com';

  protected static function adminConfig(): array
  {
    return ['host' => 'admin.example.com', 'path' => '/'];
  }

  public function testTheLoginPageIsOnTheHostOfTheAdmin(): void
  {
    $crawler = $this->client->request('GET', self::ADMIN.'/login');
    self::assertResponseIsSuccessful();
    self::assertCount(1, $crawler->filter('input[name="_csrf_token"]'));
    self::assertCount(1, $crawler->filter('a[href="/login/link"]'));
    self::assertCount(1, $crawler->filter('a[href="/password/forgot"]'));
  }

  public function testTheDashboardNeedsTheLogin(): void
  {
    $this->client->request('GET', self::ADMIN.'/');
    self::assertResponseRedirects(self::ADMIN.'/login');

    $crawler = $this->client->followRedirect();
    $this->client->submit($crawler->filter('form')->form(['_username' => 'root', '_password' => 'secret']));
    self::assertResponseRedirects(self::ADMIN.'/');
    $this->client->followRedirect();
    self::assertResponseIsSuccessful();
    self::assertSame('admin.example.com', $this->client->getRequest()->getHost());

    $this->client->request('GET', self::ADMIN.'/pages');
    self::assertResponseIsSuccessful();
  }

  public function testTheAdminIsNotFoundOnAnotherHost(): void
  {
    foreach (['/', '/login', '/pages', '/password/forgot'] as $path)
    {
      $this->client->request('GET', self::FRONT.$path);
      self::assertResponseStatusCodeSame(404, $path);
    }

    $this->login('root');
    $this->client->request('GET', self::FRONT.'/pages');
    self::assertResponseStatusCodeSame(404, 'Logged in, the admin is still not on another host.');
  }

  public function testTheLinkOfThePasswordResetIsOnTheHostOfTheAdmin(): void
  {
    $crawler = $this->client->request('GET', self::ADMIN.'/password/forgot');
    $this->client->submit($crawler->filter('form')->form(['login' => 'admin']));
    self::assertResponseIsSuccessful();
    $urls = $this->collector()->passwordResetUrls;
    self::assertCount(1, $urls);
    self::assertMatchesRegularExpression('{^http://admin\.example\.com/password/reset/[0-9a-f]+$}', $urls[0]);

    $this->client->request('GET', $urls[0]);
    self::assertResponseIsSuccessful();
  }

  public function testTheLoginLinkIsOnTheHostOfTheAdmin(): void
  {
    $crawler = $this->client->request('GET', self::ADMIN.'/login/link');
    $this->client->submit($crawler->filter('form')->form(['login' => 'root@austral.dev']));
    self::assertResponseIsSuccessful();
    $urls = $this->collector()->loginLinkUrls;
    self::assertCount(1, $urls);
    self::assertStringStartsWith(self::ADMIN.'/login/link/check?', $urls[0]);

    $crawler = $this->client->request('GET', $urls[0]);
    self::assertResponseIsSuccessful();
    $this->client->submit($crawler->filter('form')->form());
    self::assertResponseRedirects(self::ADMIN.'/');
  }

  public function testTheUrlsOfTheAdminFromAnotherHost(): void
  {
    $router = static::getContainer()->get('router');
    self::assertInstanceOf(RouterInterface::class, $router);
    $context = $router->getContext();
    $router->setContext(new RequestContext(host: 'www.example.com', scheme: 'https'));
    try
    {
      self::assertSame('//admin.example.com/', $router->generate(AdminRouteLoader::ROUTE_INDEX), 'A path becomes a network path.');
      self::assertSame('https://admin.example.com/', $router->generate(AdminRouteLoader::ROUTE_INDEX, [], UrlGeneratorInterface::ABSOLUTE_URL));
      self::assertSame('https://admin.example.com/password/reset/abc', $router->generate(AdminRouteLoader::ROUTE_PASSWORD_RESET, ['token' => 'abc'], UrlGeneratorInterface::ABSOLUTE_URL));
      self::assertSame('//admin.example.com/pages', $router->generate('austral_admin.module.pages.list'));
    }
    finally
    {
      $router->setContext($context);
    }
  }

  private function collector(): MailCollector
  {
    $collector = static::getContainer()->get(MailCollector::class);
    self::assertInstanceOf(MailCollector::class, $collector);

    return $collector;
  }
}
