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

use Austral\AdminBundle\Tests\Fixtures\Entity\Group;
use Austral\AdminBundle\Tests\Fixtures\Entity\Page;
use Austral\AdminBundle\Tests\Fixtures\Entity\Role;
use Austral\SecurityBundle\Entity\Interfaces\UserInterface;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;

/**
 * Base of the tests of the deletion, of the batch actions and of the rights by object: the POST requests with the CSRF
 * token of the admin, the flash messages, the listeners of a test and the users with their roles.
 */
abstract class ObjectActionsWebTestCase extends AdminWebTestCase
{
  protected const array JSON = ['HTTP_ACCEPT' => 'application/json'];

  /**
   * send
   * A POST with the CSRF token of the admin.
   *
   * @param string               $url
   * @param array<string, mixed> $parameters
   * @param array<string, mixed> $server
   *
   * @return void
   */
  protected function send(string $url, array $parameters = [], array $server = []): void
  {
    $this->client->request('POST', $url, ['_token' => $this->csrfToken()] + $parameters, [], $server);
  }

  /**
   * json
   *
   * @return array<string, mixed> The JSON of the last response
   */
  protected function json(): array
  {
    $data = json_decode((string) $this->client->getResponse()->getContent(), true);
    self::assertIsArray($data);

    return $data;
  }

  /**
   * flashes
   *
   * @return array<string, list<string>> The flash messages of the session after the last request, by type
   */
  protected function flashes(): array
  {
    $session = $this->client->getRequest()->getSession();
    self::assertInstanceOf(FlashBagAwareSessionInterface::class, $session);

    return $session->getFlashBag()->peekAll();
  }

  /**
   * listen
   *
   * @param string   $event    One of the AdminEvents constants
   * @param callable $listener
   *
   * @return void
   */
  protected function listen(string $event, callable $listener): void
  {
    $dispatcher = static::getContainer()->get('event_dispatcher');
    self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);
    $dispatcher->addListener($event, $listener);
  }

  /**
   * names
   *
   * @return list<string> The names of the pages of the database, sorted
   */
  protected function names(): array
  {
    $this->doctrine()->clear();
    $names = array_map(static fn (Page $page): string => $page->getName(), $this->doctrine()->getRepository(Page::class)->findAll());
    sort($names);

    return $names;
  }

  /**
   * userWithRoles
   * An administrator whose group gives the roles.
   *
   * @param string       $username
   * @param list<string> $roles
   *
   * @return void
   */
  protected function userWithRoles(string $username, array $roles): void
  {
    $user = $this->user($username, UserInterface::USER_TYPE_ADMIN);
    $group = new Group();
    $group->setName($username)->setKeyname("group-{$username}");
    foreach ($roles as $name)
    {
      $role = $this->doctrine()->getRepository(Role::class)->findOneBy(['role' => $name]) ?? new Role()->setRole($name)->setName($name);
      $this->doctrine()->persist($role);
      $group->addRole($role);
    }
    $this->doctrine()->persist($group);
    $user->addGroup($group);
    $this->doctrine()->flush();
  }
}
