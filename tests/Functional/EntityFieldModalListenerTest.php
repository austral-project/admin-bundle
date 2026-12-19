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
use Austral\AdminBundle\Routing\AdminRouteLoader;
use Austral\AdminBundle\Tests\Fixtures\Admin\PostAdmin;
use Austral\AdminBundle\Tests\Fixtures\Entity\Group;
use Austral\AdminBundle\Tests\Fixtures\Entity\Page;
use Austral\AdminBundle\Tests\Fixtures\Entity\Post;
use Austral\AdminBundle\Tests\Fixtures\Entity\Role;
use Austral\AdminBundle\Tests\Fixtures\Entity\User;
use Austral\FormBundle\Event\FieldBuildEvent;
use Austral\FormBundle\Event\FormEvents;
use Austral\FormBundle\Field\EntityField;
use Austral\FormBundle\Form\Type\AustralFormType;
use Austral\FormBundle\Mapper\FormMapper;
use Austral\SecurityBundle\Entity\Interfaces\UserInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

/**
 * Austral Entity Field Modal Listener Test.
 *
 * The URLs of the form of the module of the entity of an EntityField in a modal (create_url, edit_url), given on the
 * event field.build of form-bundle during a page of an admin module only: the module of "admin_module" (which must
 * exist and manage the class of the field) or the only module of the class; none for several modules or a module
 * with variants; each URL only when the action is granted and allowed by the field.
 *
 * The test application: the class Page is managed by the modules "pages", "books", "authors" and "articles" (with
 * variants), the class Post by the module "posts" only.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
#[CoversClass(EntityFieldModalListener::class)]
final class EntityFieldModalListenerTest extends AdminWebTestCase
{
  /**
   * {@inheritDoc}
   */
  protected static function adminConfig(): array
  {
    return [
      'modules' => [
        'posts' => ['name' => 'Posts', 'class' => PostAdmin::class, 'entity_manager' => 'test.entity_manager.post', 'navigation' => ['position' => 30]],
      ],
    ];
  }

  public function testNothingOutsideAPageOfTheAdmin(): void
  {
    $this->authenticate($this->findUser('root'));

    $field = $this->build(EntityField::create('post', Post::class), null);
    self::assertNull($field->getCreateUrl(), 'No request.');
    self::assertNull($field->getEditUrl());

    $field = $this->build(EntityField::create('post', Post::class), Request::create('/contact'));
    self::assertNull($field->getCreateUrl(), 'A request outside the admin.');
    self::assertNull($field->getEditUrl());
  }

  public function testTheOnlyModuleOfTheClassGivesTheUrlsOfItsFormInAModal(): void
  {
    $this->authenticate($this->findUser('root'));

    $field = $this->build(EntityField::create('post', Post::class), $this->adminRequest());

    self::assertSame('/austral-admin/posts/new?view=modal', $field->getCreateUrl());
    self::assertSame('/austral-admin/posts/__id__/edit?view=modal', $field->getEditUrl(), 'The token __id__ is not encoded: the script replaces it.');
  }

  public function testTheUrlsAreGivenToTheWidgetOfTheField(): void
  {
    $this->authenticate($this->findUser('root'));
    $request = $this->adminRequest();
    $this->requestStack()->push($request);
    $page = new Page('Alpha');
    $mapper = new FormMapper('form', Page::class, $page);
    $mapper->add(EntityField::create('post', Post::class, ['required' => false, 'mapped' => false]));

    $view = $this->formFactory()->createNamed('form', AustralFormType::class, $page, ['mapper' => $mapper, 'csrf_protection' => false])->createView();
    $this->requestStack()->pop();

    self::assertSame('/austral-admin/posts/new?view=modal', $view['post']->vars['attr']['data-entity-create'] ?? null);
    self::assertSame('/austral-admin/posts/__id__/edit?view=modal', $view['post']->vars['attr']['data-entity-edit'] ?? null);
  }

  public function testNoUrlForAClassOfSeveralModulesWithoutAdminModule(): void
  {
    $this->authenticate($this->findUser('root'));

    $field = $this->build(EntityField::create('page', Page::class), $this->adminRequest());

    self::assertNull($field->getCreateUrl(), 'Never a module chosen at random.');
    self::assertNull($field->getEditUrl());
  }

  public function testTheModuleOfAdminModule(): void
  {
    $this->authenticate($this->findUser('root'));

    $field = $this->build(EntityField::create('page', Page::class, ['admin_module' => 'books']), $this->adminRequest());

    self::assertSame('/austral-admin/library/books/new?view=modal', $field->getCreateUrl());
    self::assertSame('/austral-admin/library/books/__id__/edit?view=modal', $field->getEditUrl());
  }

  public function testAnUnknownAdminModuleIsAnError(): void
  {
    $this->authenticate($this->findUser('root'));

    $this->expectException(\LogicException::class);
    $this->expectExceptionMessage('no admin module has this key');
    $this->build(EntityField::create('page', Page::class, ['admin_module' => 'unknown']), $this->adminRequest());
  }

  public function testAnAdminModuleOfAnotherClassIsAnError(): void
  {
    $this->authenticate($this->findUser('root'));

    $this->expectException(\LogicException::class);
    $this->expectExceptionMessage('not the class of the field');
    $this->build(EntityField::create('page', Page::class, ['admin_module' => 'posts']), $this->adminRequest());
  }

  public function testNoUrlForAModuleWithVariants(): void
  {
    $this->authenticate($this->findUser('root'));

    $field = $this->build(EntityField::create('page', Page::class, ['admin_module' => 'articles']), $this->adminRequest());

    self::assertNull($field->getCreateUrl(), 'The variant to open cannot be chosen from another form.');
    self::assertNull($field->getEditUrl());
  }

  public function testEachUrlNeedsItsRight(): void
  {
    $this->authenticate($this->editor('creator', ['ROLE_POSTS', 'ROLE_POSTS_CREATE']));
    $field = $this->build(EntityField::create('post', Post::class), $this->adminRequest());
    self::assertSame('/austral-admin/posts/new?view=modal', $field->getCreateUrl());
    self::assertNull($field->getEditUrl(), 'No right of edition.');

    $this->authenticate($this->editor('writer', ['ROLE_POSTS', 'ROLE_POSTS_EDIT']));
    $field = $this->build(EntityField::create('post', Post::class), $this->adminRequest());
    self::assertNull($field->getCreateUrl(), 'No right of creation.');
    self::assertSame('/austral-admin/posts/__id__/edit?view=modal', $field->getEditUrl());

    $this->authenticate($this->editor('reader', ['ROLE_POSTS']));
    $field = $this->build(EntityField::create('post', Post::class), $this->adminRequest());
    self::assertNull($field->getCreateUrl(), 'The list only.');
    self::assertNull($field->getEditUrl());
  }

  public function testTheActionsNotAllowedByTheFieldGetNoUrl(): void
  {
    $this->authenticate($this->findUser('root'));

    $field = $this->build(EntityField::create('post', Post::class, ['allow' => ['create' => false]]), $this->adminRequest());
    self::assertNull($field->getOption('create_url'));
    self::assertSame('/austral-admin/posts/__id__/edit?view=modal', $field->getEditUrl());

    $field = $this->build(EntityField::create('post', Post::class, ['allow' => ['edit' => false]]), $this->adminRequest());
    self::assertSame('/austral-admin/posts/new?view=modal', $field->getCreateUrl());
    self::assertNull($field->getOption('edit_url'));

    $field = $this->build(EntityField::create('post', Post::class, ['allow' => ['create' => false, 'edit' => false]]), $this->adminRequest());
    self::assertNull($field->getOption('create_url'));
    self::assertNull($field->getOption('edit_url'));
  }

  /**
   * Dispatches field.build for the field during the request (null: no request).
   */
  private function build(EntityField $field, ?Request $request): EntityField
  {
    if (null !== $request)
    {
      $this->requestStack()->push($request);
    }
    try
    {
      $builder = $this->formFactory()->createNamedBuilder('form', FormType::class);
      $dispatcher = static::getContainer()->get('event_dispatcher');
      self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);
      $dispatcher->dispatch(new FieldBuildEvent(new FormMapper('form', Page::class), $field, $builder), FormEvents::FIELD_BUILD);
    }
    finally
    {
      if (null !== $request)
      {
        $this->requestStack()->pop();
      }
    }

    return $field;
  }

  /**
   * A request of a page of an admin module (the form of a page).
   */
  private function adminRequest(): Request
  {
    $request = Request::create('/austral-admin/pages/new');
    $request->attributes->set(AdminRouteLoader::ATTRIBUTE_ADMIN, true);
    $request->attributes->set(AdminRouteLoader::ATTRIBUTE_MODULE, 'pages');
    $request->attributes->set(AdminRouteLoader::ATTRIBUTE_ACTION, 'create');

    return $request;
  }

  /**
   * An administrator whose group gives the roles.
   *
   * @param list<string> $roles
   */
  private function editor(string $username, array $roles): User
  {
    $user = $this->user($username, UserInterface::USER_TYPE_ADMIN);
    $group = new Group();
    $group->setName($username)->setKeyname($username);
    foreach ($roles as $name)
    {
      $role = $this->doctrine()->getRepository(Role::class)->findOneBy(['role' => $name]) ?? new Role()->setRole($name)->setName($name);
      $this->doctrine()->persist($role);
      $group->addRole($role);
    }
    $this->doctrine()->persist($group);
    $user->addGroup($group);
    $this->doctrine()->flush();

    return $user;
  }

  private function authenticate(User $user): void
  {
    $tokenStorage = static::getContainer()->get('security.token_storage');
    self::assertInstanceOf(TokenStorageInterface::class, $tokenStorage);
    $tokenStorage->setToken(new UsernamePasswordToken($user, 'austral_admin', $user->getRoles()));
  }

  private function requestStack(): RequestStack
  {
    $requestStack = static::getContainer()->get('request_stack');
    self::assertInstanceOf(RequestStack::class, $requestStack);

    return $requestStack;
  }

  private function formFactory(): FormFactoryInterface
  {
    $formFactory = static::getContainer()->get('form.factory');
    self::assertInstanceOf(FormFactoryInterface::class, $formFactory);

    return $formFactory;
  }
}
