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

namespace Austral\AdminBundle\Handler;

use Austral\AdminBundle\Event\AdminEventDispatcher;
use Austral\AdminBundle\Event\AdminEvents;
use Austral\AdminBundle\Event\AdminHttpEvent;
use Austral\AdminBundle\Event\PageAdminEvent;
use Austral\AdminBundle\Event\PageRenderEvent;
use Austral\AdminBundle\Export\Exporter;
use Austral\AdminBundle\Module\Module;
use Austral\AdminBundle\Module\ModuleDefinition;
use Austral\AdminBundle\Module\ModuleFactory;
use Austral\AdminBundle\Page\AccountPage;
use Austral\AdminBundle\Page\BatchActions;
use Austral\AdminBundle\Page\DashboardPage;
use Austral\AdminBundle\Page\EntityActions;
use Austral\AdminBundle\Page\EntityQuery;
use Austral\AdminBundle\Page\FormPage;
use Austral\AdminBundle\Page\ListConfigurator;
use Austral\AdminBundle\Page\ListPage;
use Austral\AdminBundle\Page\ListUrlStore;
use Austral\AdminBundle\Page\QuickEditPage;
use Austral\AdminBundle\Page\TwoFactorPage;
use Austral\AdminBundle\Routing\AdminRouteLoader;
use Austral\AdminBundle\Routing\AdminUrlGenerator;
use Austral\AdminBundle\Security\CsrfGuard;
use Austral\AdminBundle\Template\TemplateParameters;
use Austral\AdminBundle\View\AdminView;
use Austral\AdminBundle\View\Breadcrumb;
use Austral\AdminBundle\View\Navigation;
use Austral\HttpBundle\Handler\HttpHandler;
use Austral\ToolsBundle\Services\Debug;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Austral Admin Handler.
 *
 * One method per page of the admin, called by AdminController and SecurityController. HttpAdminEventSubscriber
 * gives it the module of the route (already granted) and the template parameters. A method either fills the
 * template parameters with view(), or sets the response to return (redirection, JSON, export). The form of an
 * entity asked in a modal (view=modal, FormPage::isModalRequest()) is a modal page (isModal()): the controller
 * renders its template in the JSON of the modals of design-bundle.
 * Shared service, reset between two requests (kernel.reset).
 *
 * @extends HttpHandler<object>
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class AdminHandler extends HttpHandler
{
  public const string TEMPLATE_TILES = '@AustralAdmin/module/tiles.html.twig';
  public const string TEMPLATE_PAGE = '@AustralAdmin/module/page.html.twig';

  /**
   * @var Module|null
   */
  private ?Module $module = null;

  /**
   * @var Response|null
   */
  private ?Response $response = null;

  /**
   * @var bool
   */
  private bool $modal = false;

  /**
   * __construct
   *
   * @param EventDispatcherInterface $dispatcher
   * @param TranslatorInterface      $translator
   * @param RouterInterface          $router
   * @param RequestStack             $requestStack
   * @param string                   $environment
   * @param Debug|null               $debug
   * @param AdminEventDispatcher     $adminDispatcher
   * @param ModuleFactory            $factory
   * @param ListPage                 $listPage
   * @param FormPage                 $formPage
   * @param QuickEditPage            $quickEditPage
   * @param EntityActions            $entityActions
   * @param BatchActions             $batchActions
   * @param EntityQuery              $query
   * @param Exporter                 $exporter
   * @param DashboardPage            $dashboardPage
   * @param AccountPage              $accountPage
   * @param Navigation               $navigation
   * @param Breadcrumb               $breadcrumb
   * @param AdminUrlGenerator        $urls
   * @param ListUrlStore             $listUrls
   * @param CsrfGuard                $csrf
   * @param array{enabled: bool}     $reloadTrigger   austral_admin.reload_trigger
   * @param TwoFactorPage|null       $twoFactorPage   austral_admin.security.two_factor
   *
   * @return void
   */
  public function __construct(
    EventDispatcherInterface $dispatcher,
    TranslatorInterface $translator,
    RouterInterface $router,
    RequestStack $requestStack,
    string $environment,
    ?Debug $debug,
    private readonly AdminEventDispatcher $adminDispatcher,
    private readonly ModuleFactory $factory,
    private readonly ListPage $listPage,
    private readonly FormPage $formPage,
    private readonly QuickEditPage $quickEditPage,
    private readonly EntityActions $entityActions,
    private readonly BatchActions $batchActions,
    private readonly EntityQuery $query,
    private readonly Exporter $exporter,
    private readonly DashboardPage $dashboardPage,
    private readonly AccountPage $accountPage,
    private readonly Navigation $navigation,
    private readonly Breadcrumb $breadcrumb,
    private readonly AdminUrlGenerator $urls,
    private readonly ListUrlStore $listUrls,
    private readonly CsrfGuard $csrf,
    private readonly array $reloadTrigger = ['enabled' => true],
    private readonly ?TwoFactorPage $twoFactorPage = null,
  ) {
    parent::__construct($dispatcher, $translator, $router, $requestStack, $environment, $debug);
  }

  /**
   * hasModule
   *
   * @return bool
   */
  public function hasModule(): bool
  {
    return null !== $this->module;
  }

  /**
   * getModule
   * Module of the route, resolved and granted by HttpAdminEventSubscriber.
   *
   * @return Module
   *
   * @throws \LogicException on a page without module (dashboard, my account, firewall)
   */
  public function getModule(): Module
  {
    return $this->module ?? throw new \LogicException('This page of the admin has no module: the route has no _austral_admin_module attribute.');
  }

  /**
   * setModule
   *
   * @param Module $module
   *
   * @return $this
   */
  public function setModule(Module $module): self
  {
    $this->module = $module;

    return $this;
  }

  /**
   * getResponse
   * Response set by the page (redirection, JSON, export); null when the template parameters are rendered.
   *
   * @return Response|null
   */
  public function getResponse(): ?Response
  {
    return $this->response;
  }

  /**
   * setResponse
   *
   * @param Response $response
   *
   * @return $this
   */
  public function setResponse(Response $response): self
  {
    $this->response = $response;

    return $this;
  }

  /**
   * isModal
   * The page is the form of an entity in a modal (view=modal): its template is rendered in the JSON of the modals
   * of design-bundle, not as a page.
   *
   * @return bool
   */
  public function isModal(): bool
  {
    return $this->modal;
  }

  /**
   * view
   * Fills the template parameters with a page: its variables, the module and the breadcrumb, after
   * AdminEvents::PAGE_RENDER (an application or a bridge can change the template and add variables).
   *
   * @param AdminView $view
   *
   * @return void
   */
  public function view(AdminView $view): void
  {
    $vars = $view->vars + [
      'module' => $this->module,
      'page' => $view->page,
      'breadcrumb' => $this->breadcrumb->build($this->module, $view->last, $view->lastTranslate),
      'navigation' => $this->navigation->build(),
      'reloadTrigger' => [
        'enabled' => $this->reloadTrigger['enabled'],
        'options' => [
          'refresh' => [
            'all' => ['body'],
            'default' => ['#austral-body-container'],
            'container' => ['#austral-body-container'],
          ],
        ],
      ],
    ];
    $event = $this->adminDispatcher->dispatchGlobal(new PageRenderEvent($this->request(), $view->page, $view->template, $vars, $this->module), AdminEvents::PAGE_RENDER);

    $templateParameters = $this->templateParameters();
    $templateParameters->setStatus($view->status);
    $templateParameters->setPath($event->getTemplate());
    foreach ($event->getVars() as $key => $value)
    {
      $templateParameters->addParameters($key, $value);
    }
  }

  /**
   * dashboard
   *
   * @return void
   */
  public function dashboard(): void
  {
    $this->view($this->dashboardPage->build($this->request()));
  }

  /**
   * account
   * My account: form of the connected user.
   *
   * @return void
   */
  public function account(): void
  {
    $this->apply($this->accountPage->handle($this->request()));
  }

  /**
   * accountTheme
   * Saves the theme of the interface of the user of the session.
   *
   * @return void
   */
  public function accountTheme(): void
  {
    $this->setResponse($this->accountPage->saveInterfaceTheme($this->request()));
  }

  /**
   * twoFactorReset
   * Removes the two-factor authentication of the user of the route.
   *
   * @return void
   */
  public function twoFactorReset(): void
  {
    $this->setResponse($this->twoFactorPage()->reset($this->request(), $this->id()));
  }

  /**
   * list
   *
   * @return void
   */
  public function list(): void
  {
    $this->view($this->listPage->build($this->getModule(), $this->request()));
  }

  /**
   * variants
   * Tiles of the variants of the next level (ex. one tile per domain). A level with one variant only (a site with
   * one domain) is skipped: redirection to its URL.
   *
   * @return void
   */
  public function variants(): void
  {
    $module = $this->getModule();
    $variants = $this->factory->variants($module);
    if (1 === \count($variants))
    {
      $this->setResponse(new RedirectResponse($this->urls->module($module->withVariants([...$module->getVariants(), $variants[0]]))));

      return;
    }

    $tiles = [];
    foreach ($variants as $variant)
    {
      $tiles[] = [
        'keyname' => $variant->key,
        'entitled' => $variant->name,
        'translate' => false,
        // The illustration of the tile (pictoTile of the module), else the picto of the module
        'picto' => $variant->picto ?? $module->getDefinition()->getPictoTile() ?? $module->getDefinition()->getPicto(),
        'image' => $variant->image,
        'url' => $this->urls->module($module->withVariants([...$module->getVariants(), $variant])),
        'attributes' => $variant->attributes,
      ];
    }

    $this->view(new AdminView('variants', self::TEMPLATE_TILES, ['tiles' => $tiles]));
  }

  /**
   * container
   * Tiles of the children of a container module. A container with one tile only (one child shown to the user,
   * after the rights) is skipped: redirection to its URL.
   *
   * @return void
   */
  public function container(): void
  {
    $tiles = array_map(static fn (array $item): array => [
      'keyname' => $item['keyname'],
      'entitled' => $item['entitled'],
      'translate' => true,
      'picto' => $item['picto_tile'] ?? $item['picto'],
      'image' => null,
      'url' => $item['url'],
      'attributes' => [],
    ], $this->navigation->children($this->getModule()->getDefinition(), Navigation::TYPE_TILE));
    if (1 === \count($tiles))
    {
      $this->setResponse(new RedirectResponse($tiles[0]['url']));

      return;
    }

    $this->view(new AdminView('container', self::TEMPLATE_TILES, ['tiles' => $tiles]));
  }

  /**
   * create
   * The form of a new entity, in a modal with view=modal.
   *
   * @return void
   */
  public function create(): void
  {
    $this->form(null);
  }

  /**
   * edit
   * The form of an entity, in a modal with view=modal.
   *
   * @return void
   */
  public function edit(): void
  {
    $this->form($this->id());
  }

  /**
   * quickEdit
   * The short form of an entity, opened from the website.
   *
   * @return void
   */
  public function quickEdit(): void
  {
    $this->view($this->quickEditPage->handle($this->getModule(), $this->request(), $this->id()));
  }

  /**
   * duplicate
   *
   * @return void
   */
  public function duplicate(): void
  {
    $this->setResponse($this->entityActions->duplicate($this->getModule(), $this->request(), $this->id()));
  }

  /**
   * delete
   *
   * @return void
   */
  public function delete(): void
  {
    $this->setResponse($this->entityActions->delete($this->getModule(), $this->request(), $this->id()));
  }

  /**
   * translate
   * Creates the translation of an entity in the language of the URL, then the form in this language.
   *
   * @return void
   */
  public function translate(): void
  {
    $this->setResponse($this->entityActions->translate($this->getModule(), $this->request(), $this->id()));
  }

  /**
   * truncate
   *
   * @return void
   */
  public function truncate(): void
  {
    $this->setResponse($this->entityActions->truncate($this->getModule(), $this->request()));
  }

  /**
   * batch
   * Action on the entities selected in the list.
   *
   * @return void
   */
  public function batch(): void
  {
    $this->setResponse($this->batchActions->run($this->getModule(), $this->request()));
  }

  /**
   * toggle
   *
   * @return void
   */
  public function toggle(): void
  {
    $request = $this->request();
    $this->setResponse($this->entityActions->toggle($this->getModule(), $request, $this->id(), (string) $request->attributes->get('field')));
  }

  /**
   * sort
   *
   * @return void
   */
  public function sort(): void
  {
    $this->setResponse($this->entityActions->sort($this->getModule(), $this->request()));
  }

  /**
   * export
   *
   * @return void
   */
  public function export(): void
  {
    $request = $this->request();
    $this->setResponse($this->exporter->export($this->getModule(), $request, (string) $request->attributes->get('format')));
  }

  /**
   * action
   * Extra action of an entity module: a method of the Admin, which returns a response, a template, or nothing
   * (back to the list).
   *
   * @return void
   *
   * @throws AccessDeniedException when the action is refused for the entity (rights by object)
   */
  public function action(): void
  {
    $module = $this->getModule();
    $request = $this->request();
    $action = (string) $request->attributes->get(AdminRouteLoader::ATTRIBUTE_ACTION);
    if ($request->isMethod('POST'))
    {
      $this->csrf->check($request);
    }

    $object = $this->query->find($module, $request, $this->id());
    if (!$module->isGranted($action, $object))
    {
      throw new AccessDeniedException(\sprintf('The action "%s" of this entity is not granted.', $action));
    }
    $event = new PageAdminEvent($module, $request, $action, $object);
    $module->getAdmin()->callAction($module->getDefinition()->getExtendActions()[$action], $event);
    if (null !== ($response = $event->getResponse()))
    {
      $this->setResponse($response);

      return;
    }
    if (null !== $event->getTemplate())
    {
      $this->view(new AdminView('action', $event->getTemplate(), $event->getVars() + ['object' => $object, 'action' => $action], $event->getStatus(), ListConfigurator::label($object)));

      return;
    }

    $this->setResponse(new RedirectResponse($this->listUrls->get($module, $request)));
  }

  /**
   * page
   * Action of a page module: a method of the Admin.
   *
   * @return void
   */
  public function page(): void
  {
    $module = $this->getModule();
    $request = $this->request();
    $action = (string) $request->attributes->get(AdminRouteLoader::ATTRIBUTE_ACTION, ModuleDefinition::PAGE_INDEX);
    $event = new PageAdminEvent($module, $request, $action);
    $module->getAdmin()->callAction($module->getDefinition()->getActions()[$action], $event);
    if (null !== ($response = $event->getResponse()))
    {
      $this->setResponse($response);

      return;
    }

    $this->view(new AdminView('page', $event->getTemplate() ?? self::TEMPLATE_PAGE, $event->getVars() + ['action' => $action], $event->getStatus()));
  }

  /**
   * {@inheritDoc}
   */
  public function reset(): void
  {
    parent::reset();
    $this->module = null;
    $this->response = null;
    $this->modal = false;
  }

  /**
   * form
   * The form of the module (FormPage::handle()), in a modal when the request asks for it (FormPage::isModalRequest()).
   *
   * @param string|null $id Null to create an entity
   *
   * @return void
   */
  private function form(?string $id): void
  {
    $request = $this->request();
    $this->modal = FormPage::isModalRequest($request);
    $this->apply($this->formPage->handle($this->getModule(), $request, $id, ['modal' => $this->modal]));
  }

  /**
   * apply
   *
   * @param Response|AdminView $result
   *
   * @return void
   */
  private function apply(Response|AdminView $result): void
  {
    if ($result instanceof Response)
    {
      $this->setResponse($result);

      return;
    }

    $this->view($result);
  }

  /**
   * templateParameters
   *
   * @return TemplateParameters
   *
   * @throws \LogicException when HttpAdminEventSubscriber did not prepare the handler
   */
  private function templateParameters(): TemplateParameters
  {
    $templateParameters = $this->getTemplateParameters();
    if (!$templateParameters instanceof TemplateParameters)
    {
      throw new \LogicException('The template parameters of the admin are not set: the route must have the "_austral_http_event" attribute set to '.AdminHttpEvent::class.'.');
    }

    return $templateParameters;
  }

  /**
   * request
   *
   * @return Request
   *
   * @throws \LogicException outside of a request
   */
  private function request(): Request
  {
    return $this->getRequest() ?? throw new \LogicException('The admin handler is used outside of a request.');
  }

  /**
   * id
   *
   * @return string
   */
  private function id(): string
  {
    return (string) $this->request()->attributes->get('id');
  }

  /**
   * twoFactorPage
   *
   * @return TwoFactorPage
   *
   * @throws NotFoundHttpException when the two-factor authentication is not enabled
   */
  private function twoFactorPage(): TwoFactorPage
  {
    return $this->twoFactorPage ?? throw new NotFoundHttpException('The two-factor authentication is not enabled.');
  }
}
