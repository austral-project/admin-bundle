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

use Austral\AdminBundle\Deletion\ObjectDeleter;
use Austral\AdminBundle\Event\AdminEventDispatcher;
use Austral\AdminBundle\Event\AdminEvents;
use Austral\AdminBundle\Event\DeleteMessagesEvent;
use Austral\AdminBundle\Event\ObjectAdminEvent;
use Austral\AdminBundle\Event\QueryAdminEvent;
use Austral\AdminBundle\Event\SortAdminEvent;
use Austral\AdminBundle\Module\Module;
use Austral\AdminBundle\Module\ModuleAction;
use Austral\AdminBundle\Routing\AdminUrlGenerator;
use Austral\AdminBundle\Security\CsrfGuard;
use Austral\Contracts\Entity\EntityInterface;
use Austral\Contracts\Translate\TranslateChildInterface;
use Austral\Contracts\Translate\TranslateMasterInterface;
use Austral\ListBundle\Column\ChoicesColumn;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\PropertyAccess\PropertyAccess;
use Symfony\Component\PropertyAccess\PropertyAccessorInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * Austral Entity Actions.
 *
 * The actions of an entity module that change data: delete, duplicate, translate, truncate, toggle and sort. They are POST
 * requests with the CSRF token of the admin, and read the entities through EntityQuery (the restrictions of the
 * module apply); with rights by object, the action is also checked for the entity (403). The deletions go through
 * ObjectDeleter: a listener may refuse them or do them its own way.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class EntityActions
{
  /**
   * Entities deleted by query of the truncate.
   */
  public const int TRUNCATE_BATCH = 100;

  private readonly PropertyAccessorInterface $propertyAccessor;

  /**
   * @param EntityQuery                    $query
   * @param ListConfigurator               $configurator
   * @param AdminEventDispatcher           $dispatcher
   * @param CsrfGuard                      $csrf
   * @param AdminUrlGenerator              $urls
   * @param ObjectDeleter                  $deleter
   * @param ColumnValue                    $columnValue
   * @param ActionResponder                $responder
   * @param PropertyAccessorInterface|null $propertyAccessor
   */
  public function __construct(
    private readonly EntityQuery $query,
    private readonly ListConfigurator $configurator,
    private readonly AdminEventDispatcher $dispatcher,
    private readonly CsrfGuard $csrf,
    private readonly AdminUrlGenerator $urls,
    private readonly ObjectDeleter $deleter,
    private readonly ColumnValue $columnValue,
    private readonly ActionResponder $responder,
    ?PropertyAccessorInterface $propertyAccessor = null,
  ) {
    $this->propertyAccessor = $propertyAccessor ?? PropertyAccess::createPropertyAccessor();
  }

  /**
   * delete
   * Deletes the entity (ObjectDeleter). Refused by a listener: nothing is deleted, its message is shown (HTTP 409 in
   * JSON).
   *
   * @param Module  $module
   * @param Request $request
   * @param string  $id
   *
   * @return Response
   */
  public function delete(Module $module, Request $request, string $id): Response
  {
    $this->csrf->check($request);
    $object = $this->query->find($module, $request, $id);
    $this->assertGranted($module, ModuleAction::DELETE, $object);
    $deletion = $this->deleter->delete($module, $request, $object);
    if ($deletion->isRefused())
    {
      $this->responder->flash($request, 'error', $deletion->message, $deletion->parameters);

      return $this->responder->respond($module, $request, ['status' => 'refused', 'id' => $id, 'message' => $this->responder->message($deletion->message, $deletion->parameters)], Response::HTTP_CONFLICT);
    }
    $messages = $this->deleteMessages($module, $request);
    $this->responder->flash($request, 'success', $messages->getFlash(), $messages->getParameters());

    return $this->responder->respond($module, $request, ['status' => $deletion->status, 'id' => $id]);
  }

  /**
   * @param Module  $module
   * @param Request $request
   * @param string  $id
   *
   * @return Response
   */
  public function duplicate(Module $module, Request $request, string $id): Response
  {
    $this->csrf->check($request);
    $source = $this->query->find($module, $request, $id);
    $this->assertGranted($module, ModuleAction::DUPLICATE, $source);
    if (!$source instanceof EntityInterface)
    {
      throw new BadRequestHttpException(\sprintf('The entities of the admin module "%s" cannot be duplicated.', $module->getPath()));
    }
    $entityManager = $module->getEntityManager();
    $copy = $entityManager->duplicate($source);
    $this->dispatcher->dispatch(new ObjectAdminEvent($module, $request, $copy, $source), AdminEvents::DUPLICATE);
    $entityManager->update($copy);
    FormPage::flash($request, 'success', 'flash.duplicated');

    if ($module->isGranted(ModuleAction::EDIT, $copy))
    {
      return new RedirectResponse($this->urls->object($module, ModuleAction::EDIT, $copy));
    }

    return $this->responder->respond($module, $request, ['status' => 'duplicated', 'id' => AdminUrlGenerator::id($copy)]);
  }

  /**
   * translate
   * Creates the translation of a translated entity (TranslateMasterInterface) in the language of the module (the
   * language of the URL, one of the languages of the content), as the 3.1 did when the form was opened: a copy of its
   * reference translation by the entity manager of the module (its event of duplication: the listeners copy what is
   * attached to the translation, files...), in the language, not the reference one, added to the translations of
   * the entity (addTranslateByLanguage()), then saved. Back to the form in the language.
   * A translation that already exists is not created again: back to the form, nothing changed.
   *
   * The right is the one of the edition (ModuleAction::TRANSLATE, role "_EDIT"), checked by ModuleResolver before.
   *
   * @param Module  $module  Module of the language of the URL
   * @param Request $request
   * @param string  $id
   *
   * @return Response
   *
   * @throws NotFoundHttpException   when the URL has no language
   * @throws BadRequestHttpException when the entity is not translated or has no translation to copy
   * @throws \LogicException         when the copy of the reference translation is not a translation
   */
  public function translate(Module $module, Request $request, string $id): Response
  {
    $this->csrf->check($request);
    $language = $module->getLanguage() ?? throw new NotFoundHttpException('The translation of an entity needs a language of the content in the URL.');
    $object = $this->query->find($module, $request, $id);
    $this->assertGranted($module, ModuleAction::TRANSLATE, $object);
    if (!$object instanceof TranslateMasterInterface)
    {
      throw new BadRequestHttpException(\sprintf('The entities of the admin module "%s" are not translated.', $module->getPath()));
    }
    $object->setCurrentLanguage($language);
    if (null === $object->getTranslateByLanguage($language))
    {
      $referent = $object->getTranslateReferent() ?? throw new BadRequestHttpException('The entity has no translation to copy.');
      $entityManager = $module->getEntityManager();
      $translate = $entityManager->duplicate($referent);
      if (!$translate instanceof TranslateChildInterface)
      {
        throw new \LogicException(\sprintf('The copy of the translation "%s" is not a translation.', $referent::class));
      }
      $translate->setLanguage($language);
      $translate->setIsReferent(false);
      $object->addTranslateByLanguage($translate);
      $object->setCurrentLanguage($language);
      $entityManager->update($object);
      FormPage::flash($request, 'success', 'flash.translated');
    }

    return new RedirectResponse($this->urls->object($module, ModuleAction::EDIT, $object));
  }

  /**
   * Deletes the entities of the module, those that exist when the action starts, in batches, through the entity
   * manager (its events, the cascades and the restrictions of the module apply). The entities whose deletion is refused (by
   * a listener, or by the rights by object) are left, and counted in a message with the first reasons.
   *
   * @param Module  $module
   * @param Request $request
   *
   * @return Response
   */
  public function truncate(Module $module, Request $request): Response
  {
    $this->csrf->check($request);
    $identifier = $this->query->identifier($module);
    $root = EntityQuery::ROOT_ALIAS;
    // The ids first: an entity created during the deletion (an error logged by a listener) must not be deleted in turn,
    // or the loop never ends
    $ids = $this->query->queryBuilder($module, $request, QueryAdminEvent::CONTEXT_TRUNCATE)
      ->select("{$root}.{$identifier}")
      ->resetDQLPart('orderBy')
      ->getQuery()
      ->getSingleColumnResult();
    $ids = array_values(array_unique(array_map('strval', $ids)));
    $deleted = 0;
    $refused = 0;
    $reasons = [];
    foreach (array_chunk($ids, self::TRUNCATE_BATCH) as $batch)
    {
      $objects = $this->query->findByIds($module, $request, $batch, QueryAdminEvent::CONTEXT_TRUNCATE);
      $granted = $objects;
      if ($module->getDefinition()->isObjectRightsEnabled())
      {
        $granted = array_values(array_filter($objects, static fn (object $object): bool => $module->isGranted(ModuleAction::TRUNCATE, $object)));
      }
      $refused += \count($objects) - \count($granted);
      foreach ($this->deleter->deleteAll($module, $request, $granted) as $deletion)
      {
        if (!$deletion->isRefused())
        {
          ++$deleted;
          continue;
        }
        ++$refused;
        if (null !== ($reason = $deletion->getReason()))
        {
          $reasons[] = ['message' => $reason, 'parameters' => $deletion->parameters];
        }
      }
    }
    $reasons = $this->responder->reasons($reasons);
    $messages = $this->deleteMessages($module, $request);
    if (0 === $refused)
    {
      $this->responder->flash($request, 'success', $messages->getTruncateFlash(), $messages->getParameters());
    }
    else
    {
      if ($deleted > 0)
      {
        $this->responder->flash($request, 'success', $messages->getBatchFlash(), ['%count%' => $deleted] + $messages->getParameters());
      }
      $this->responder->flashSkipped($request, $refused, $reasons);
    }

    return $this->responder->respond($module, $request, ['status' => 'truncated', 'count' => $deleted] + ($refused > 0 ? ['refused' => $refused] : []) + ($reasons ? ['reasons' => $reasons] : []));
  }

  /**
   * Changes the value of a SwitchColumn or a ChoicesColumn of the list (its "url" option set, see
   * ListAdminEvent::toggle()), to one of its values, when its "granted" option allows it for the entity.
   *
   * @param Module  $module
   * @param Request $request
   * @param string  $id
   * @param string  $field   Name of the column
   *
   * @return Response
   */
  public function toggle(Module $module, Request $request, string $id, string $field): Response
  {
    $this->csrf->check($request);
    $mapper = $this->configurator->configureList($module, $request)->getMapper();
    $column = $mapper->has($field) ? $mapper->get($field) : null;
    if (!$this->columnValue->isEditable($column))
    {
      throw new BadRequestHttpException(\sprintf('The column "%s" of the admin module "%s" cannot be changed from the list.', $field, $module->getPath()));
    }
    $object = $this->query->find($module, $request, $id);
    $this->assertGranted($module, ModuleAction::TOGGLE, $object);
    if (!$this->columnValue->isGranted($column, $object))
    {
      throw new AccessDeniedException(\sprintf('The column "%s" of this entity cannot be changed.', $field));
    }

    $value = $this->columnValue->value($column, $request->query->get('value', $request->request->get('value')));
    $value = $this->columnValue->change($module, $request, $column, $object, $value);
    $this->save($module, $object);

    return $this->responder->respond($module, $request, ['status' => 'changed', 'id' => $id, 'field' => $field, 'value' => ChoicesColumn::choiceKey($value)]);
  }

  /**
   * New order of entities: the ids in the field "ids" (e.g. the rows of a page of the list). All the entities of the
   * module (its query of sort: restrictions and variant) are renumbered 1, 2, 3... in their order by position, the
   * entities given taking the places they had in this order, in the new order: the positions are distinct and
   * follow each other (equal positions of entities never sorted included), and a page keeps its place among the
   * others.
   *
   * @param Module  $module
   * @param Request $request
   *
   * @return Response
   *
   * @throws BadRequestHttpException when the module is not sortable or an id is not an entity of the module
   */
  public function sort(Module $module, Request $request): Response
  {
    $this->csrf->check($request);
    $field = $module->getDefinition()->getSortableField() ?? throw new BadRequestHttpException('The admin module is not sortable.');
    $ids = array_values(array_unique(array_filter(array_map(static fn (mixed $id): string => \is_scalar($id) ? (string) $id : '', $request->request->all('ids')), static fn (string $id): bool => '' !== $id)));
    $identifier = $this->query->identifier($module);

    // Every entity of the module, in its current order
    $queryBuilder = $this->query->queryBuilder($module, $request, QueryAdminEvent::CONTEXT_SORT);
    $queryBuilder->orderBy(EntityQuery::ROOT_ALIAS.".{$field}", 'ASC')->addOrderBy(EntityQuery::ROOT_ALIAS.".{$identifier}", 'ASC');
    /** @var list<object> $objects */
    $objects = $queryBuilder->getQuery()->getResult();
    $byId = [];
    foreach ($objects as $object)
    {
      $byId[(string) $this->propertyAccessor->getValue($object, $identifier)] = $object;
    }
    if (array_diff($ids, array_keys($byId)))
    {
      throw new BadRequestHttpException('Some entities of the new order do not exist.');
    }

    // The entities given take the places they had, in the new order
    $order = array_keys($byId);
    $given = array_flip($ids);
    $next = 0;
    foreach ($order as $index => $id)
    {
      if (isset($given[$id]))
      {
        $order[$index] = $ids[$next++];
      }
    }

    $changed = [];
    foreach ($order as $index => $id)
    {
      $object = $byId[$id];
      if ((int) $this->propertyAccessor->getValue($object, $field) !== $index + 1)
      {
        $this->propertyAccessor->setValue($object, $field, $index + 1);
        $changed[] = $object;
      }
    }
    $this->dispatcher->dispatch(new SortAdminEvent($module, $request, $changed, $field), AdminEvents::SORT);
    $entityManager = $module->getEntityManager();
    foreach ($changed as $object)
    {
      if ($object instanceof EntityInterface)
      {
        $entityManager->update($object, false);
      }
    }
    $entityManager->flush();

    return $this->responder->respond($module, $request, ['status' => 'sorted', 'ids' => $ids]);
  }

  /**
   * @param Module $module
   * @param object $object
   *
   * @return void
   */
  private function save(Module $module, object $object): void
  {
    $entityManager = $module->getEntityManager();
    if ($object instanceof EntityInterface)
    {
      $entityManager->update($object);

      return;
    }
    $entityManager->flush();
  }

  /**
   * deleteMessages
   *
   * @param Module  $module
   * @param Request $request
   *
   * @return DeleteMessagesEvent
   */
  private function deleteMessages(Module $module, Request $request): DeleteMessagesEvent
  {
    return $this->dispatcher->dispatch(new DeleteMessagesEvent($module, $request), AdminEvents::DELETE_MESSAGES);
  }

  /**
   * assertGranted
   * The rights by object of the module: the role is checked by ModuleResolver before.
   *
   * @param Module $module
   * @param string $action
   * @param object $object
   *
   * @return void
   *
   * @throws AccessDeniedException when the action is refused for the entity
   */
  private function assertGranted(Module $module, string $action, object $object): void
  {
    if ($module->getDefinition()->isObjectRightsEnabled() && !$module->isGranted($action, $object))
    {
      throw new AccessDeniedException(\sprintf('The action "%s" of this entity is not granted.', $action));
    }
  }
}
