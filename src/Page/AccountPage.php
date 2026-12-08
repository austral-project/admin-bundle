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

namespace Austral\AdminBundle\Page;

use Austral\AdminBundle\Module\ModuleFactory;
use Austral\AdminBundle\Routing\AdminRouteLoader;
use Austral\AdminBundle\Routing\AdminUrlGenerator;
use Austral\AdminBundle\View\AdminView;
use Austral\SecurityBundle\Entity\Interfaces\UserInterface;
use Austral\SecurityBundle\EntityManager\Interfaces\UserEntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * Austral Account Page.
 *
 * "My account" (/me): the form of the module "account" (AccountAdmin of security-bundle) with the user of the
 * session, rendered by FormPage as any form of a module. Every user of the admin reaches it, without a role of the
 * module: the roles of the module only guard its own routes. The fields are changed as for any module (its Admin
 * class, AdminEvents::FORM_CONFIGURE). Called by AdminHandler::account().
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class AccountPage
{
  public const string MODULE = 'account';

  public const string TITLE = 'account.title';

  /**
   * __construct
   *
   * @param TokenStorageInterface      $tokenStorage
   * @param UserEntityManagerInterface $users
   * @param FormPage                   $formPage
   * @param ModuleFactory              $moduleFactory
   * @param AdminUrlGenerator          $urls
   *
   * @return void
   */
  public function __construct(
    private readonly TokenStorageInterface $tokenStorage,
    private readonly UserEntityManagerInterface $users,
    private readonly FormPage $formPage,
    private readonly ModuleFactory $moduleFactory,
    private readonly AdminUrlGenerator $urls,
  ) {
  }

  /**
   * handle
   * Saves the form and redirects to my account, else the page of the form.
   *
   * @param Request $request
   *
   * @return Response|AdminView
   *
   * @throws AccessDeniedException without an Austral user
   * @throws \LogicException       without the module "account" (the Admin bridge of security-bundle)
   */
  public function handle(Request $request): Response|AdminView
  {
    $user = $this->tokenStorage->getToken()?->getUser();
    if (!$user instanceof UserInterface)
    {
      throw new AccessDeniedException('My account needs an Austral user.');
    }
    if (!$this->moduleFactory->getRegistry()->has(self::MODULE))
    {
      throw new \LogicException(\sprintf('My account needs the admin module "%s" (the Admin bridge of austral/security-bundle).', self::MODULE));
    }

    $module = $this->moduleFactory->create(self::MODULE);
    $result = $this->formPage->handle($module, $request, (string) $user->getId(), [
      'url' => $this->urls->route(AdminRouteLoader::ROUTE_ACCOUNT),
      'cancel_url' => $this->urls->route(AdminRouteLoader::ROUTE_INDEX),
    ]);
    if ($result instanceof Response)
    {
      return $result;
    }
    if (Response::HTTP_UNPROCESSABLE_ENTITY === $result->status)
    {
      // The user of the session must not keep the values refused by the form.
      $this->users->refresh($user);
    }

    return new AdminView('account', $result->template, [
      'module' => $module,
      'heading' => self::TITLE,
      'languages' => false,
    ] + $result->vars, $result->status, self::TITLE, true);
  }
}
