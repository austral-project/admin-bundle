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

use Austral\AdminBundle\Event\AdminEventDispatcher;
use Austral\AdminBundle\Event\AdminEvents;
use Austral\AdminBundle\Event\DeleteMessagesEvent;
use Austral\AdminBundle\Event\FormAdminEvent;
use Austral\AdminBundle\Module\Module;
use Austral\AdminBundle\Module\ModuleAction;
use Austral\AdminBundle\Routing\AdminUrlGenerator;
use Austral\AdminBundle\View\AdminView;
use Austral\Contracts\Entity\EntityInterface;
use Austral\Contracts\Translate\TranslateMasterInterface;
use Austral\FormBundle\Form\Type\AustralFormType;
use Austral\FormBundle\Handler\FormHandler;
use Austral\FormBundle\Handler\FormResult;
use Austral\FormBundle\Mapper\FormMapper;
use Austral\FormBundle\Mapper\FormMapperFactory;
use Austral\ToolsBundle\Configuration\ConfigurationInterface;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * Austral Form Page.
 *
 * The form of an entity of a module (create, edit), on form-bundle: the mapper configured by
 * AdminEvents::FORM_CONFIGURE, the form handled by FormHandler, the entity saved by the entity manager. Called by
 * AdminHandler::create() and AdminHandler::edit(). createForm() and save() build the form and save the entity
 * of a module outside the page (mcp-bundle).
 *
 * The actions of the page of an existing entity (headband) are FormAction of the FormMapper, added before
 * AdminEvents::FORM_CONFIGURE, each one only when granted: the extra actions of the module with the options of
 * their configuration (GET, or POST with "post: true", confirmed with "confirm"), then create (GET), duplicate
 * (POST, confirmed) and delete (POST, its modal). configureFormMapper() of the Admin (and the listeners) can remove,
 * replace or add actions (FormMapper::addAction(), removeAction()); the template receives their views (variable
 * "actions"). An action added in PHP is filtered only by its option "granted": give it the right of the module,
 * e.g. new FormAction('send', ['url' => $url, 'method' => FormAction::METHOD_POST, 'granted' =>
 * $module->isGranted('send')]). An ActionGroup is not a menu in the headband: its actions are rendered one after the
 * other (actionViews()).
 *
 * Translated entity (TranslateMasterInterface): the form is in the language of the module (the language of the URL),
 * else in the language of the interface when the entity has a translation in it, else in the language of its
 * reference translation. An entity opened in a language without translation has no form (entity-translate-bundle
 * would give the form a copy of the reference translation in memory, never saved): the page says so and offers to
 * create the translation (ModuleAction::TRANSLATE, POST), when granted. save() refuses to save an entity whose
 * current translation is not one of its translations.
 *
 * In a modal (option "modal" of handle(), given by AdminHandler for the query parameter view=modal, isModalRequest()):
 * the form alone (TEMPLATE_MODAL, without layout, headband nor actions), sent to the same URL with view=modal by the
 * script form-ajax of design-bundle. The save gives no flash message and no redirection: the JSON of form-ajax, which
 * closes the modal and dispatches EVENT_SAVED with the id and the label of the entity (EntityField of form-bundle, URLs
 * given by EntityFieldModalListener). An entity opened in a language without translation shows the message only,
 * without the button that creates the translation (its POST opens the page of the form).
 *
 * The form of a modal has a name of its own (modalFormName()): form_modal_<key of the module>_<suffix>, so that its
 * ids are not those of the form of the page under it, nor those of another modal (even of the same module). The
 * suffix is random, given to the action of the form (query parameter MODAL_PARAMETER) to be read again by its POST:
 * a value that does not match MODAL_SUFFIX_PATTERN is never used, a new suffix is made.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class FormPage
{
  public const string TEMPLATE = '@AustralAdmin/module/form.html.twig';
  public const string FORM_NAME = 'form';

  /**
   * Page of an entity opened in a language without translation.
   */
  public const string TEMPLATE_TRANSLATION = '@AustralAdmin/module/translation.html.twig';

  /**
   * Form in a modal (view=modal): the form alone, or the message of a missing translation.
   */
  public const string TEMPLATE_MODAL = '@AustralAdmin/module/form-modal.html.twig';

  /**
   * Name of the submit buttons, "back" goes back to the list after the save.
   */
  public const string SAVE_PARAMETER = '_save';

  /**
   * Query parameter of the view of the form, VIEW_MODAL its only value (any other value: the page).
   */
  public const string VIEW_PARAMETER = 'view';
  public const string VIEW_MODAL = 'modal';

  /**
   * Query parameter of the suffix of the name of the form of a modal (modalFormName()), and the pattern of a valid
   * suffix.
   */
  public const string MODAL_PARAMETER = 'modal';
  public const string MODAL_SUFFIX_PATTERN = '/^[a-f0-9]{8}\z/';

  /**
   * Beginning of the name of the form of a modal.
   */
  public const string MODAL_FORM_NAME = 'form_modal';

  /**
   * Event dispatched in the page by the script form-ajax after the save in a modal, with the values id, label and
   * create.
   */
  public const string EVENT_SAVED = 'entity-field::saved';

  /**
   * __construct
   *
   * @param FormMapperFactory           $mapperFactory
   * @param FormFactoryInterface        $formFactory
   * @param FormHandler                 $formHandler
   * @param AdminEventDispatcher        $dispatcher
   * @param EntityQuery                 $query
   * @param AdminUrlGenerator           $urls
   * @param ListUrlStore                $listUrls
   * @param ConfigurationInterface|null $httpConfiguration Configuration of http-bundle (default_language)
   * @param list<string>                $contentLanguages  Languages of the content (austral_admin.languages.content)
   *
   * @return void
   */
  public function __construct(
    private readonly FormMapperFactory $mapperFactory,
    private readonly FormFactoryInterface $formFactory,
    private readonly FormHandler $formHandler,
    private readonly AdminEventDispatcher $dispatcher,
    private readonly EntityQuery $query,
    private readonly AdminUrlGenerator $urls,
    private readonly ListUrlStore $listUrls,
    private readonly ?ConfigurationInterface $httpConfiguration = null,
    private readonly array $contentLanguages = [],
  ) {
  }

  /**
   * contentLanguage
   * The language of the content without language in the URL when the admin has no languages of the content
   * (austral_admin.languages.content empty): the default language of the site (austral_http.default_language, the
   * language of its URLs), not the language of the interface of the user. Null with languages of the content: the
   * language of the user when the entity has it (defaultLanguage()).
   *
   * @return string|null
   */
  public function contentLanguage(): ?string
  {
    if ([] !== $this->contentLanguages)
    {
      return null;
    }
    $language = $this->httpConfiguration?->get('default_language');

    return \is_string($language) && '' !== $language ? $language : null;
  }

  /**
   * handle
   * Saves the form and redirects (to the list or to the form), else the page of the form; for a translated entity
   * in a language without translation, the page that offers to create it (missingTranslation()). In a modal
   * (option "modal"): the JSON of the save (modalSaved()), else the form alone, without flash message.
   *
   * @param Module                                                 $module
   * @param Request                                                $request
   * @param string|null                                            $id      Null to create an entity
   * @param array{url?: string, cancel_url?: string, modal?: bool} $options url: the page where the save redirects,
   *                                                                        without the button "save and go back" (my
   *                                                                        account); cancel_url: the button "cancel"
   *                                                                        (the list by default); modal: the form in a
   *                                                                        modal (view=modal, see isModalRequest())
   *
   * @return Response|AdminView
   *
   * @throws AccessDeniedException when the edition of the entity is refused by the rights by object
   */
  public function handle(Module $module, Request $request, ?string $id = null, array $options = []): Response|AdminView
  {
    $create = null === $id;
    $modal = true === ($options['modal'] ?? false);
    $object = $create ? $this->newObject($module, $module->getLanguage() ?? $this->contentLanguage()) : $this->query->find($module, $request, $id);
    // Only the rights by object: the role is checked before (ModuleResolver), and my account needs none
    if (!$create && $module->getDefinition()->isObjectRightsEnabled() && !$module->isGranted(ModuleAction::EDIT, $object))
    {
      throw new AccessDeniedException('The edition of this entity is not granted.');
    }
    if ($object instanceof TranslateMasterInterface)
    {
      $language = $module->getLanguage() ?? self::defaultLanguage($object, $request, $this->contentLanguage());
      if (!$create && null !== $object->getTranslateReferent() && null === $object->getTranslateByLanguage($language))
      {
        return $this->missingTranslation($module, $request, $object, $language, $modal);
      }
      // Without language in the URL, createForm() keeps the language set here; a new object gets its first
      // translation in this language (the default language with one language)
      $object->setCurrentLanguage($language);
    }
    $form = $modal ? $this->modalForm($module, $request, $object, $create) : $this->createForm($module, $request, $object, $create);
    $result = $this->formHandler->process($form, $request, function (FormInterface $form) use ($module, $request, $object, $create): void {
      $this->save($module, $request, $form, $object, $create);
    });
    if ($modal)
    {
      return $this->modalView($form, $result, $object, $create);
    }

    if ($result->isSaved())
    {
      self::flash($request, 'success', $create ? 'flash.created' : 'flash.saved');
      if (isset($options['url']))
      {
        return new RedirectResponse($options['url']);
      }
      $back = 'back' === $request->request->get(self::SAVE_PARAMETER) || !$module->isGranted(ModuleAction::EDIT, $object);

      return new RedirectResponse($back ? $this->listUrls->get($module, $request) : $this->urls->object($module, ModuleAction::EDIT, $object));
    }
    if (FormResult::STATUS_INVALID === $result->getStatus())
    {
      self::flash($request, 'error', 'flash.invalid');
    }

    return new AdminView($create ? 'create' : 'edit', self::TEMPLATE, [
      'form' => $form->createView(),
      'object' => $object,
      'create' => $create,
      'title' => $create ? null : ListConfigurator::label($object),
      'actions' => $this->actionViews($form, $object),
      'cancel_url' => $options['cancel_url'] ?? null,
      'save_back' => !isset($options['url']),
      'delete_messages' => $create ? null : $this->dispatcher->dispatch(new DeleteMessagesEvent($module, $request), AdminEvents::DELETE_MESSAGES),
    ], FormResult::STATUS_INVALID === $result->getStatus() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK, $create ? 'breadcrumb.create' : ListConfigurator::label($object), $create);
  }

  /**
   * createForm
   * The form of an entity of a module, built as the page builds it: the language of the module given to a
   * translated entity, the mapper of the module (translation domain of the admin) configured by
   * AdminEvents::FORM_CONFIGURE (configureFormMapper() of the Admin and the listeners), then the Austral form type.
   * The form is not handled: the caller submits it (FormHandler::process() or FormInterface::submit()) and saves the
   * entity with save().
   *
   * No right is checked here: the caller checks $module->isGranted('create') or isGranted('edit', $object) first (as
   * AdminHandler does). The CSRF protection of the form type stays on; a caller outside of a browser (an API, the
   * mcp-bundle with its own authentication) is the only one that may give 'csrf_protection' => false.
   *
   * @param Module               $module
   * @param Request              $request Request given to the events of the admin
   * @param object               $object  Entity of the module: newObject() to create one
   * @param bool                 $create  True for a new entity (given to the events)
   * @param array<string, mixed> $options Options of the form type added to the mapper (method, csrf_protection...)
   * @param string               $name    Name of the form (of its mapper), FORM_NAME for the page; the form of a
   *                                      modal has its own (modalFormName())
   *
   * @return FormInterface<mixed>
   *
   * @throws \LogicException when the form of the module has no field
   */
  public function createForm(Module $module, Request $request, object $object, bool $create = false, array $options = [], string $name = self::FORM_NAME): FormInterface
  {
    if ($object instanceof TranslateMasterInterface && null !== $module->getLanguage())
    {
      $object->setCurrentLanguage($module->getLanguage());
    }
    $mapper = $this->mapperFactory->create($name, $object::class, $object, function (FormMapper $mapper) use ($module, $request, $object, $create): void {
      $mapper->setTranslationDomain(ListConfigurator::TRANSLATION_DOMAIN);
      if (!$create)
      {
        $this->addDefaultActions($mapper, $module, $object);
      }
      $this->dispatcher->dispatch(new FormAdminEvent($module, $request, $mapper, $object, $create), AdminEvents::FORM_CONFIGURE);
    });
    if (!$mapper->getFields())
    {
      throw new \LogicException(\sprintf('The form of the admin module "%s" has no field: add them in %s::configureFormMapper().', $module->getPath(), $module->hasAdmin() ? $module->getAdmin()::class : 'its Admin'));
    }

    return $this->formFactory->createNamed($mapper->getName(), AustralFormType::class, $object, ['mapper' => $mapper] + $options);
  }

  /**
   * save
   * Saves the entity of a submitted and valid form built by createForm(), as the page does:
   * AdminEvents::FORM_SAVE_BEFORE, the entity manager of the module (update() for an Austral entity, else persist
   * and flush), then AdminEvents::FORM_SAVE_AFTER. Validation is the job of the caller (FormHandler::process()
   * calls its callback only for a valid form).
   *
   * A translated entity is saved only when its current translation is one of its translations: in a language
   * without translation, entity-translate-bundle gives a copy of the reference translation made in memory, never
   * saved; the values written into it would be lost while the save says it is done. Nothing is saved then, and no
   * event is dispatched: the translation is created first (ModuleAction::TRANSLATE, EntityActions::translate()).
   *
   * @param Module               $module
   * @param Request              $request Request given to the events of the admin
   * @param FormInterface<mixed> $form    Form built by createForm()
   * @param object               $object  Entity of the form
   * @param bool                 $create  True for a new entity (given to the events)
   *
   * @return void
   *
   * @throws \LogicException when the form was not built by createForm() (no mapper), or the current translation of a
   *                         translated entity is not one of its translations
   */
  public function save(Module $module, Request $request, FormInterface $form, object $object, bool $create = false): void
  {
    $mapper = $form->getConfig()->getOption('mapper');
    if (!$mapper instanceof FormMapper)
    {
      throw new \LogicException(\sprintf('The form "%s" was not built by %s::createForm() (option "mapper").', $form->getName(), self::class));
    }
    if ($object instanceof TranslateMasterInterface)
    {
      self::assertTranslation($object);
    }
    $this->dispatcher->dispatch(new FormAdminEvent($module, $request, $mapper, $object, $create, $form), AdminEvents::FORM_SAVE_BEFORE);
    $entityManager = $module->getEntityManager();
    if ($object instanceof EntityInterface)
    {
      $entityManager->update($object);
    }
    else
    {
      $entityManager->getDoctrineEntityManager()->persist($object);
      $entityManager->flush();
    }
    $this->dispatcher->dispatch(new FormAdminEvent($module, $request, $mapper, $object, $create, $form), AdminEvents::FORM_SAVE_AFTER);
  }

  /**
   * assertTranslation
   * Checks that the values of a translated entity are written into one of its translations: its current
   * translation (none when it has no translated value yet) must be in getTranslates().
   *
   * @param TranslateMasterInterface<object> $object
   *
   * @return void
   *
   * @throws \LogicException when the current translation is not one of the translations of the entity
   */
  public static function assertTranslation(TranslateMasterInterface $object): void
  {
    $translate = $object->getTranslateCurrent();
    if (null !== $translate && !$object->getTranslates()->contains($translate))
    {
      throw new \LogicException(\sprintf('The entity "%s" has no translation in the language "%s": its values would be written into a translation that is never saved. Create the translation first (action "%s" of the admin).', $object::class, $object->getLanguageCurrent() ?? '', ModuleAction::TRANSLATE));
    }
  }

  /**
   * defaultLanguage
   * The language of the form of a translated entity without language in the URL: the given language of the content
   * (contentLanguage()), else the language of the interface (locale of the request), when the entity has a
   * translation in it or is new; else the language of its reference translation.
   *
   * @param TranslateMasterInterface<object> $object
   * @param Request                          $request
   * @param string|null                      $contentLanguage
   *
   * @return string
   */
  public static function defaultLanguage(TranslateMasterInterface $object, Request $request, ?string $contentLanguage = null): string
  {
    $language = $contentLanguage ?? $request->getLocale();
    if (null !== $object->getTranslateByLanguage($language))
    {
      return $language;
    }

    return $object->getTranslateReferent()?->getLanguage() ?? $language;
  }

  /**
   * newObject
   * A new entity of the module. With a language, the entity manager creates it in this language (the first
   * translation of a translated entity, made by create()), not in the language of the interface.
   *
   * @param Module      $module
   * @param string|null $language Language of the content
   *
   * @return object
   */
  public function newObject(Module $module, ?string $language = null): object
  {
    $entityManager = $module->getEntityManager();
    if (null === $language)
    {
      $object = $entityManager->create();
    }
    else
    {
      // The entity managers are shared services: their language is given back after the creation
      $entityManager->setCurrentLanguage($language);
      try
      {
        $object = $entityManager->create();
      }
      finally
      {
        $entityManager->setCurrentLanguage(null);
      }
    }
    foreach ($module->getVariants() as $variant)
    {
      if (null !== $variant->create)
      {
        ($variant->create)($object);
      }
    }

    return $object;
  }

  /**
   * flash
   *
   * @param Request $request
   * @param string  $type
   * @param string  $message Translation key (domain austral)
   *
   * @return void
   */
  public static function flash(Request $request, string $type, string $message): void
  {
    if ($request->hasSession() && method_exists($session = $request->getSession(), 'getFlashBag'))
    {
      $session->getFlashBag()->add($type, $message);
    }
  }

  /**
   * isModalRequest
   * The form is asked in a modal: the query parameter view is VIEW_MODAL (allow list: any other value is the page).
   *
   * @param Request $request
   *
   * @return bool
   */
  public static function isModalRequest(Request $request): bool
  {
    return self::VIEW_MODAL === ($request->query->all()[self::VIEW_PARAMETER] ?? null);
  }

  /**
   * modalForm
   * The form of a modal: its own name (modalFormName()), the CSRF token of the modals of the module (the same for
   * every suffix: one token in the session by module), and its action, the URL of the page with view=modal and the
   * suffix of its name, read again by the POST (form-ajax sends the form to its action).
   *
   * @param Module  $module
   * @param Request $request
   * @param object  $object
   * @param bool    $create
   *
   * @return FormInterface<mixed>
   */
  private function modalForm(Module $module, Request $request, object $object, bool $create): FormInterface
  {
    $suffix = $this->modalSuffix($request);

    return $this->createForm($module, $request, $object, $create, [
      'action' => $this->modalUrl($module, $object, $create, $suffix),
      'csrf_token_id' => $this->modalFormName($module),
    ], $this->modalFormName($module, $suffix));
  }

  /**
   * modalView
   * The answer of the form of a modal: the JSON of the save (modalSaved()), else the form alone (TEMPLATE_MODAL),
   * HTTP 422 with errors; no flash message.
   *
   * @param FormInterface<mixed> $form
   * @param FormResult           $result
   * @param object               $object
   * @param bool                 $create
   *
   * @return JsonResponse|AdminView
   */
  private function modalView(FormInterface $form, FormResult $result, object $object, bool $create): JsonResponse|AdminView
  {
    if ($result->isSaved())
    {
      return $this->modalSaved($object, $create);
    }

    return new AdminView($create ? 'create_modal' : 'edit_modal', self::TEMPLATE_MODAL, [
      'form' => $form->createView(),
      'object' => $object,
      'create' => $create,
      'title' => $create ? null : ListConfigurator::label($object),
    ], FormResult::STATUS_INVALID === $result->getStatus() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK);
  }

  /**
   * modalUrl
   * The URL of the form in a modal (action of its form): the page of the creation or of the edition with view=modal
   * and the suffix of the name of the form (modalFormName()), in the language of the module.
   *
   * @param Module $module
   * @param object $object
   * @param bool   $create
   * @param string $suffix Suffix of the name of the form (modalSuffix())
   *
   * @return string
   */
  private function modalUrl(Module $module, object $object, bool $create, string $suffix): string
  {
    $parameters = [self::VIEW_PARAMETER => self::VIEW_MODAL, self::MODAL_PARAMETER => $suffix];

    return $create ? $this->urls->module($module, ModuleAction::CREATE, $parameters) : $this->urls->object($module, ModuleAction::EDIT, $object, $parameters);
  }

  /**
   * modalSuffix
   * The suffix of the name of the form of a modal: the one of the query (MODAL_PARAMETER, the action of the form
   * rendered before) when it matches MODAL_SUFFIX_PATTERN, else a new random one. A value of the query that does not
   * match is never used.
   *
   * @param Request $request
   *
   * @return string
   */
  private function modalSuffix(Request $request): string
  {
    $suffix = $request->query->all()[self::MODAL_PARAMETER] ?? null;

    return \is_string($suffix) && 1 === preg_match(self::MODAL_SUFFIX_PATTERN, $suffix) ? $suffix : bin2hex(random_bytes(4));
  }

  /**
   * modalFormName
   * The name of the form of a modal: MODAL_FORM_NAME, the key of the module (characters other than letters, digits
   * and "_" replaced by "_") and the suffix, e.g. form_modal_pages_1a2b3c4d. Unique in the page: its ids are not
   * those of the form under the modal, nor those of another modal of the same module. Without suffix: the name
   * without its random part (e.g. form_modal_pages), the id of the CSRF token of the modals of the module.
   *
   * @param Module      $module
   * @param string|null $suffix Suffix checked by modalSuffix()
   *
   * @return string
   */
  private function modalFormName(Module $module, ?string $suffix = null): string
  {
    $name = self::MODAL_FORM_NAME.'_'.preg_replace('/[^A-Za-z0-9_]/', '_', $module->getDefinition()->getKey());

    return null !== $suffix ? $name.'_'.$suffix : $name;
  }

  /**
   * modalSaved
   * The JSON of form-ajax (design-bundle) after the save in a modal: closes the modal and dispatches EVENT_SAVED
   * with the id of the entity, its label (ListConfigurator::label()) and create (true for a new entity). No flash
   * message: the page under the modal is not loaded again.
   *
   * @param object $object
   * @param bool   $create
   *
   * @return JsonResponse
   */
  private function modalSaved(object $object, bool $create): JsonResponse
  {
    return new JsonResponse([
      'status' => 'success',
      'modalClose' => true,
      'events' => [
        [
          'name' => self::EVENT_SAVED,
          'values' => [
            'id' => AdminUrlGenerator::id($object),
            'label' => ListConfigurator::label($object),
            'create' => $create,
          ],
        ],
      ],
    ]);
  }

  /**
   * missingTranslation
   * Page of an entity opened in a language without translation: no form, a message and the button that creates the
   * translation (POST with the CSRF token of the admin) when the action is granted. A form sent in this language
   * (POST) is refused: nothing is saved, an error message (HTTP 409). In a modal: the message only (TEMPLATE_MODAL,
   * without form), without flash message nor the button that creates the translation.
   *
   * @param Module                           $module
   * @param Request                          $request
   * @param TranslateMasterInterface<object> $object
   * @param string                           $language
   * @param bool                             $modal
   *
   * @return AdminView
   */
  private function missingTranslation(Module $module, Request $request, TranslateMasterInterface $object, string $language, bool $modal): AdminView
  {
    $post = $request->isMethod('POST');
    $title = ListConfigurator::label($object);
    if ($modal)
    {
      return new AdminView('translation_modal', self::TEMPLATE_MODAL, [
        'form' => null,
        'object' => $object,
        'create' => false,
        'title' => $title,
        'language' => $language,
      ], $post ? Response::HTTP_CONFLICT : Response::HTTP_OK);
    }
    if ($post)
    {
      self::flash($request, 'error', 'flash.translation_missing');
    }

    return new AdminView('translation', self::TEMPLATE_TRANSLATION, [
      'object' => $object,
      'title' => $title,
      'language' => $language,
      'translate_url' => $module->isGranted(ModuleAction::TRANSLATE, $object) ? $this->urls->object($module->withLanguage($language), ModuleAction::TRANSLATE, $object) : null,
    ], $post ? Response::HTTP_CONFLICT : Response::HTTP_OK, $title);
  }

  /**
   * addDefaultActions
   * The actions of the page of an existing entity, each one only when granted: the extra actions of the module with
   * the options of their configuration (GET, or POST with "post", confirmed with "confirm": attribute
   * data-confirm), then create (GET), duplicate (POST, confirmed) and delete (POST, the modal of the template), with
   * their picto.
   *
   * @param FormMapper $mapper
   * @param Module     $module
   * @param object     $object
   *
   * @return void
   */
  private function addDefaultActions(FormMapper $mapper, Module $module, object $object): void
  {
    $extendActionOptions = $module->getDefinition()->getExtendActionOptions();
    foreach (array_keys($module->getDefinition()->getExtendActions()) as $action)
    {
      if ($module->isGranted($action, $object))
      {
        $options = $extendActionOptions[$action] ?? ['picto' => null, 'target' => null, 'is_internal' => true, 'post' => false, 'confirm' => null];
        $mapper->addAction(new FormAction($action, [
          'url' => $this->urls->object($module, $action, $object),
          'picto' => $options['picto'],
          'target' => $options['target'],
          'is_internal' => $options['is_internal'],
          'method' => $options['post'] ? FormAction::METHOD_POST : FormAction::METHOD_GET,
          'attr' => null !== $options['confirm'] ? ['data-confirm' => $options['confirm']] : [],
        ]));
      }
    }
    if ($module->isGranted(ModuleAction::CREATE))
    {
      $mapper->addAction(new FormAction(ModuleAction::CREATE, ['url' => $this->urls->module($module, ModuleAction::CREATE), 'picto' => 'austral-picto/plus']));
    }
    if ($module->isGranted(ModuleAction::DUPLICATE, $object))
    {
      $mapper->addAction(new FormAction(ModuleAction::DUPLICATE, [
        'url' => $this->urls->object($module, ModuleAction::DUPLICATE, $object),
        'method' => FormAction::METHOD_POST,
        'picto' => 'austral-picto/copy',
        'attr' => ['data-confirm' => 'confirm.duplicate', 'data-confirm-text' => 'confirm.duplicate_text'],
      ]));
    }
    if ($module->isGranted(ModuleAction::DELETE, $object))
    {
      $mapper->addAction(new FormAction(ModuleAction::DELETE, [
        'url' => $this->urls->object($module, ModuleAction::DELETE, $object),
        'method' => FormAction::METHOD_POST,
        'picto' => 'austral-picto/trash',
      ]));
    }
  }

  /**
   * actionViews
   * Views of the actions of the FormMapper of the form, for the template; an action that is not granted for the
   * entity is left out. The headband has no menu: the actions of an ActionGroup (view with "actions") are given one
   * after the other in its place, the group itself is not rendered. The name of a view is the id of its form in the
   * template: two views of the same name (e.g. an action of a group named as another action) are refused.
   *
   * @param FormInterface<mixed> $form   Form built by createForm()
   * @param object               $object
   *
   * @return list<array<string, mixed>>
   *
   * @throws \LogicException when two actions to render have the same name
   */
  private function actionViews(FormInterface $form, object $object): array
  {
    $mapper = $form->getConfig()->getOption('mapper');
    $views = [];
    foreach ($mapper instanceof FormMapper ? $mapper->getActions() : [] as $action)
    {
      if (null !== ($view = $action->buildView($object)))
      {
        array_push($views, ...$this->flatten($view));
      }
    }
    $names = [];
    foreach ($views as $view)
    {
      $name = \is_scalar($view['name'] ?? null) ? (string) $view['name'] : '';
      if (isset($names[$name]))
      {
        throw new \LogicException(\sprintf('Two actions of the form have the name "%s" (an action of an ActionGroup is rendered next to the other actions of the headband): rename one of them.', $name));
      }
      $names[$name] = true;
    }

    return $views;
  }

  /**
   * flatten
   * The view of an action, or the views of the actions of a group (recursively) when it has some.
   *
   * @param array<string, mixed> $view
   *
   * @return list<array<string, mixed>>
   */
  private function flatten(array $view): array
  {
    $children = \is_array($view['actions'] ?? null) ? $view['actions'] : [];
    if (!$children)
    {
      return [$view];
    }
    $views = [];
    foreach ($children as $child)
    {
      if (\is_array($child))
      {
        array_push($views, ...$this->flatten($child));
      }
    }

    return $views;
  }
}
