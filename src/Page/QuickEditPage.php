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
use Austral\AdminBundle\Event\FormAdminEvent;
use Austral\AdminBundle\Module\Module;
use Austral\AdminBundle\Module\ModuleAction;
use Austral\AdminBundle\Routing\AdminUrlGenerator;
use Austral\AdminBundle\View\AdminView;
use Austral\Contracts\Translate\TranslateMasterInterface;
use Austral\FormBundle\Form\Type\AustralFormType;
use Austral\FormBundle\Handler\FormHandler;
use Austral\FormBundle\Handler\FormResult;
use Austral\FormBundle\Mapper\FormMapper;
use Austral\FormBundle\Mapper\FormMapperFactory;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * Austral Quick Edit Page.
 *
 * The short form of an entity (ModuleAction::QUICK_EDIT), in the frame of the modal opened on the website (component
 * Austral:QuickEdit): nothing of the admin is loaded in the page of the website.
 *
 * Its fields come from AdminEvents::FORM_QUICK_CONFIGURE (Admin::configureQuickFormMapper() and the listeners), not from
 * the form of the page "edit"; without field, the module has no quick edit (404). The entity is loaded and saved as by
 * the page "edit" (EntityQuery, FormPage::save()): same restrictions, same rights, same events.
 *
 * Saved, the page says so to the website (assets/modules/quick-edit.js), which loads its page again; no flash message,
 * the next page of the admin would show it. A form with errors answers 422.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class QuickEditPage
{
  public const string TEMPLATE = '@AustralAdmin/module/quick-edit.html.twig';
  public const string FORM_NAME = 'quick_edit';

  /**
   * QuickEditPage constructor
   *
   * @param FormPage             $formPage
   * @param FormMapperFactory    $mapperFactory
   * @param FormFactoryInterface $formFactory
   * @param FormHandler          $formHandler
   * @param AdminEventDispatcher $dispatcher
   * @param EntityQuery          $query
   * @param AdminUrlGenerator    $urls
   */
  public function __construct(
    private readonly FormPage $formPage,
    private readonly FormMapperFactory $mapperFactory,
    private readonly FormFactoryInterface $formFactory,
    private readonly FormHandler $formHandler,
    private readonly AdminEventDispatcher $dispatcher,
    private readonly EntityQuery $query,
    private readonly AdminUrlGenerator $urls,
  ) {
  }

  /**
   * handle
   *
   * @param Module  $module
   * @param Request $request
   * @param string  $id
   *
   * @return AdminView
   *
   * @throws AccessDeniedException when the edition of the entity is refused by the rights by object
   */
  public function handle(Module $module, Request $request, string $id): AdminView
  {
    $object = $this->query->find($module, $request, $id);
    // A rule of the rights by object decides on the edition: it may not know the quick edit
    if (!$module->isGranted(ModuleAction::EDIT, $object) || !$module->isGranted(ModuleAction::QUICK_EDIT, $object))
    {
      throw new AccessDeniedException('The edition of this entity is not granted.');
    }
    if ($object instanceof TranslateMasterInterface)
    {
      $language = $module->getLanguage() ?? FormPage::defaultLanguage($object, $request, $this->formPage->contentLanguage());
      if (null !== $object->getTranslateReferent() && null === $object->getTranslateByLanguage($language))
      {
        return $this->view($module, $object, ['language' => $language], $request->isMethod('POST') ? Response::HTTP_CONFLICT : Response::HTTP_OK);
      }
      $object->setCurrentLanguage($language);
    }

    $form = $this->createForm($module, $request, $object);
    $result = $this->formHandler->process($form, $request, function (FormInterface $form) use ($module, $request, $object): void {
      $this->formPage->save($module, $request, $form, $object);
    });

    return $this->view(
      $module,
      $object,
      ['form' => $form->createView(), 'saved' => $result->isSaved()],
      FormResult::STATUS_INVALID === $result->getStatus() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK
    );
  }

  /**
   * createForm
   *
   * @param Module  $module
   * @param Request $request
   * @param object  $object
   *
   * @return FormInterface<mixed>
   *
   * @throws NotFoundHttpException when the module has no field for the quick edit
   */
  private function createForm(Module $module, Request $request, object $object): FormInterface
  {
    $mapper = $this->mapperFactory->create(self::FORM_NAME, $object::class, $object, function (FormMapper $mapper) use ($module, $request, $object): void {
      $mapper->setTranslationDomain(ListConfigurator::TRANSLATION_DOMAIN);
      $this->dispatcher->dispatch(new FormAdminEvent($module, $request, $mapper, $object, false), AdminEvents::FORM_QUICK_CONFIGURE);
    });
    if (!$mapper->getFields())
    {
      throw new NotFoundHttpException(\sprintf('The admin module "%s" has no quick edit: add its fields in %s::configureQuickFormMapper().', $module->getPath(), $module->hasAdmin() ? $module->getAdmin()::class : 'its Admin'));
    }

    return $this->formFactory->createNamed($mapper->getName(), AustralFormType::class, $object, ['mapper' => $mapper]);
  }

  /**
   * view
   *
   * @param Module               $module
   * @param object               $object
   * @param array<string, mixed> $vars
   * @param int                  $status
   *
   * @return AdminView
   */
  private function view(Module $module, object $object, array $vars, int $status): AdminView
  {
    return new AdminView('quick_edit', self::TEMPLATE, $vars + [
      'form' => null,
      'saved' => false,
      'language' => null,
      'object' => $object,
      'title' => ListConfigurator::label($object),
      'edit_url' => $this->urls->object($module, ModuleAction::EDIT, $object),
    ], $status);
  }
}
