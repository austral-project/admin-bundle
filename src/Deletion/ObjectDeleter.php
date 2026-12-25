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

namespace Austral\AdminBundle\Deletion;

use Austral\AdminBundle\Event\AdminEventDispatcher;
use Austral\AdminBundle\Event\AdminEvents;
use Austral\AdminBundle\Event\DeleteAdminEvent;
use Austral\AdminBundle\Event\ObjectAdminEvent;
use Austral\AdminBundle\Module\Module;
use Austral\Contracts\Entity\EntityInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * Austral Object Deleter.
 *
 * The deletion of an entity of a module, for the actions delete, truncate and batch: AdminEvents::DELETE_BEFORE, then
 * AdminEvents::DELETE, whose listeners refuse the deletion or do it their own way (a trash), else the entity is removed by
 * the entity manager of the module (its events and the cascades apply), then AdminEvents::DELETE_AFTER once it is saved
 * (ObjectAdminEvent::getDeletion(): what was done). A refused deletion changes nothing and has no DELETE_AFTER.
 *
 * The rights are not checked here: the caller does it first (Module::isGranted() with the entity).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class ObjectDeleter
{
  /**
   * __construct
   *
   * @param AdminEventDispatcher $dispatcher
   */
  public function __construct(private readonly AdminEventDispatcher $dispatcher)
  {
  }

  /**
   * delete
   *
   * @param Module  $module
   * @param Request $request
   * @param object  $object
   *
   * @return Deletion
   */
  public function delete(Module $module, Request $request, object $object): Deletion
  {
    $deletion = $this->process($module, $request, $object);
    if (Deletion::DELETED === $deletion->status)
    {
      $module->getEntityManager()->flush();
    }
    $this->finish($module, $request, $deletion);

    return $deletion;
  }

  /**
   * deleteAll
   * Deletes entities with one flush for all of them; the refused ones do not stop the others.
   *
   * @param Module       $module
   * @param Request      $request
   * @param list<object> $objects
   * @param bool         $skipDenied True: an entity whose deletion is denied by a listener (AccessDeniedException) is
   *                                 refused as well, instead of stopping everything
   *
   * @return list<Deletion> One by entity, in the same order
   *
   * @throws AccessDeniedException     when a listener denies a deletion, without $skipDenied
   * @throws AccessDeniedHttpException when a listener denies a deletion, without $skipDenied
   */
  public function deleteAll(Module $module, Request $request, array $objects, bool $skipDenied = false): array
  {
    $deletions = [];
    foreach ($objects as $object)
    {
      try
      {
        $deletions[] = $this->process($module, $request, $object);
      }
      catch (AccessDeniedException|AccessDeniedHttpException $exception)
      {
        if (!$skipDenied)
        {
          throw $exception;
        }
        $deletions[] = new Deletion($object, null);
      }
    }
    $module->getEntityManager()->flush();
    foreach ($deletions as $deletion)
    {
      $this->finish($module, $request, $deletion);
    }

    return $deletions;
  }

  /**
   * process
   * The deletion of an entity, not flushed: refused or replaced by a listener, else the entity is removed.
   *
   * @param Module  $module
   * @param Request $request
   * @param object  $object
   *
   * @return Deletion
   */
  private function process(Module $module, Request $request, object $object): Deletion
  {
    $this->dispatcher->dispatch(new ObjectAdminEvent($module, $request, $object), AdminEvents::DELETE_BEFORE);
    $event = $this->dispatcher->dispatch(new DeleteAdminEvent($module, $request, $object), AdminEvents::DELETE);
    if (null !== ($message = $event->getMessage()))
    {
      return new Deletion($object, null, $message, $event->getParameters());
    }
    if (null !== ($status = $event->getStatus()))
    {
      return new Deletion($object, $status);
    }
    $entityManager = $module->getEntityManager();
    if ($object instanceof EntityInterface)
    {
      $entityManager->delete($object, false);
    }
    else
    {
      $entityManager->getDoctrineEntityManager()->remove($object);
    }

    return new Deletion($object);
  }

  /**
   * finish
   * AdminEvents::DELETE_AFTER of a deletion that is saved, nothing for a refused one.
   *
   * @param Module   $module
   * @param Request  $request
   * @param Deletion $deletion
   *
   * @return void
   */
  private function finish(Module $module, Request $request, Deletion $deletion): void
  {
    if (!$deletion->isRefused())
    {
      $this->dispatcher->dispatch(new ObjectAdminEvent($module, $request, $deletion->object, deletion: $deletion->status), AdminEvents::DELETE_AFTER);
    }
  }
}
