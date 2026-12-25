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
use Austral\AdminBundle\Event\BatchAdminEvent;
use Austral\AdminBundle\Event\QueryAdminEvent;
use Austral\AdminBundle\Module\Module;
use Austral\AdminBundle\Module\ModuleAction;
use Austral\AdminBundle\Security\CsrfGuard;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * Austral Batch Actions.
 *
 * Runs an action on the entities selected in the list of a module with the option "batchActions": a POST request with
 * the CSRF token of the admin, the name of the action ("action", one of those of the list: ListAdminEvent), the ids
 * ("ids[]", MAX_OBJECTS at most) and the value of an action with choices ("value").
 *
 * The entities are read through EntityQuery (the restrictions of the module apply), by chunks, and the right is checked
 * for each one: the others are skipped, and counted in the message, with the first reasons of the refusals.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class BatchActions
{
  /**
   * Entities of a request.
   */
  public const int MAX_OBJECTS = 500;

  /**
   * Entities by query and by flush.
   */
  public const int CHUNK = 100;

  /**
   * Fields of the request.
   */
  public const string FIELD_ACTION = 'action';
  public const string FIELD_IDS = 'ids';
  public const string FIELD_VALUE = 'value';

  /**
   * __construct
   *
   * @param EntityQuery          $query
   * @param ListConfigurator     $configurator
   * @param AdminEventDispatcher $dispatcher
   * @param CsrfGuard            $csrf
   * @param ActionResponder      $responder
   */
  public function __construct(
    private readonly EntityQuery $query,
    private readonly ListConfigurator $configurator,
    private readonly AdminEventDispatcher $dispatcher,
    private readonly CsrfGuard $csrf,
    private readonly ActionResponder $responder,
  ) {
  }

  /**
   * run
   *
   * @param Module  $module
   * @param Request $request
   *
   * @return Response
   *
   * @throws \Throwable the error of a chunk, once AdminEvents::BATCH is dispatched for the entities already saved
   */
  public function run(Module $module, Request $request): Response
  {
    $this->csrf->check($request);
    $ids = $this->ids($request);
    $action = $this->action($module, $request);
    $value = $this->value($request, $action);

    $processed = [];
    $reasons = [];
    try
    {
      foreach (array_chunk($ids, self::CHUNK) as $chunk)
      {
        $objects = array_values(array_filter(
          $this->query->findByIds($module, $request, $chunk, QueryAdminEvent::CONTEXT_BATCH),
          static fn (object $object): bool => $module->isGranted(ModuleAction::BATCH, $object) && $action->isGranted($object),
        ));
        if (!$objects)
        {
          continue;
        }
        $event = new BatchAdminEvent($module, $request, $action, $objects, $value);
        $action->process($event);
        $module->getEntityManager()->flush();
        array_push($processed, ...$event->getObjects());
        array_push($reasons, ...$event->getReasons());
      }
    }
    catch (\Throwable $exception)
    {
      // The previous chunks are saved: their entities are announced before the error is shown
      if ($processed)
      {
        $this->dispatcher->dispatch(new BatchAdminEvent($module, $request, $action, $processed, $value, \count($ids) - \count($processed)), AdminEvents::BATCH);
      }

      throw $exception;
    }

    $done = \count($processed);
    $skipped = \count($ids) - $done;
    $reasons = $this->responder->reasons($reasons);
    if ($done > 0)
    {
      $this->dispatcher->dispatch(new BatchAdminEvent($module, $request, $action, $processed, $value, $skipped), AdminEvents::BATCH);
      $this->responder->flash($request, 'success', $action->getOptions()['flash'], ['%count%' => $done] + $action->getOptions()['flash_parameters']);
    }
    if ($skipped > 0)
    {
      $this->responder->flashSkipped($request, $skipped, $reasons);
    }

    return $this->responder->respond($module, $request, ['status' => 'processed', 'action' => $action->getName(), 'count' => $done, 'skipped' => $skipped] + ($reasons ? ['reasons' => $reasons] : []));
  }

  /**
   * ids
   *
   * @param Request $request
   *
   * @return non-empty-list<string> Distinct ids
   *
   * @throws BadRequestHttpException without id, or with more than MAX_OBJECTS
   */
  private function ids(Request $request): array
  {
    $ids = $request->request->all(self::FIELD_IDS);
    $ids = array_map(static fn (mixed $id): string => \is_scalar($id) ? (string) $id : '', $ids);
    $ids = array_values(array_unique(array_filter($ids, static fn (string $id): bool => '' !== $id)));
    if (!$ids)
    {
      throw new BadRequestHttpException('A batch action needs the ids of the entities.');
    }
    if (\count($ids) > self::MAX_OBJECTS)
    {
      throw new BadRequestHttpException(\sprintf('A batch action is for %d entities at most.', self::MAX_OBJECTS));
    }

    return $ids;
  }

  /**
   * action
   *
   * @param Module  $module
   * @param Request $request
   *
   * @return BatchAction The action of the list
   *
   * @throws BadRequestHttpException when the list has no such action
   * @throws AccessDeniedException   when the user has not its right
   */
  private function action(Module $module, Request $request): BatchAction
  {
    $name = $request->request->all()[self::FIELD_ACTION] ?? null;
    $name = \is_string($name) ? $name : '';
    $action = $this->configurator->configureList($module, $request)->getBatchActions()[$name] ?? null;
    // Without the right, the columns cannot be changed: the list has no action for them
    if ((null !== $action && !$action->isGranted()) || (null === $action && str_starts_with($name, BatchActionFactory::CHANGE_PREFIX) && !$module->isGranted(ModuleAction::TOGGLE)))
    {
      throw new AccessDeniedException(\sprintf('The batch action "%s" of the admin module "%s" is not granted.', $name, $module->getPath()));
    }

    return $action ?? throw new BadRequestHttpException(\sprintf('The admin module "%s" has no batch action "%s".', $module->getPath(), $name));
  }

  /**
   * value
   *
   * @param Request     $request
   * @param BatchAction $action
   *
   * @return string|null Null for an action without choices
   *
   * @throws BadRequestHttpException when it is not one of the choices of the action
   */
  private function value(Request $request, BatchAction $action): ?string
  {
    if (!$action->hasChoices())
    {
      return null;
    }
    $value = $request->request->all()[self::FIELD_VALUE] ?? null;
    if (!\is_scalar($value) || !$action->hasChoice((string) $value))
    {
      throw new BadRequestHttpException(\sprintf('The value is not a choice of the batch action "%s".', $action->getName()));
    }

    return (string) $value;
  }
}
