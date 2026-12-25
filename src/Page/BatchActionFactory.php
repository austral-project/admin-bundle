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
use Austral\AdminBundle\Event\BatchAdminEvent;
use Austral\AdminBundle\Event\DeleteMessagesEvent;
use Austral\AdminBundle\Module\Module;
use Austral\AdminBundle\Module\ModuleAction;
use Austral\Contracts\Entity\EntityInterface;
use Austral\ListBundle\Column\ChoicesColumn;
use Austral\ListBundle\Column\Column;
use Austral\ListBundle\Column\SwitchColumn;

/**
 * Austral Batch Action Factory.
 *
 * The batch actions that ListConfigurator adds by itself to the list of a module: the deletion, and the change of the
 * value of each column that can be changed from the list ("change.<column>", a choice by value).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class BatchActionFactory
{
  /**
   * Beginning of the name of the action that changes the value of a column, before the name of the column.
   */
  public const string CHANGE_PREFIX = 'change.';

  /**
   * __construct
   *
   * @param ObjectDeleter $deleter
   * @param ColumnValue   $columnValue
   */
  public function __construct(
    private readonly ObjectDeleter $deleter,
    private readonly ColumnValue $columnValue,
  ) {
  }

  /**
   * delete
   *
   * @param Module              $module
   * @param DeleteMessagesEvent $messages
   *
   * @return BatchAction
   */
  public function delete(Module $module, DeleteMessagesEvent $messages): BatchAction
  {
    return new BatchAction(ModuleAction::DELETE, [
      'picto' => 'austral-picto/trash',
      'color' => 'tertiary',
      'confirm' => $messages->getBatchQuestion(),
      'confirm_text' => $messages->getBatchText(),
      'confirm_parameters' => $messages->getParameters(),
      'flash' => $messages->getBatchFlash(),
      'flash_parameters' => $messages->getParameters(),
      'granted' => static fn (?object $item = null): bool => $module->isGranted(ModuleAction::DELETE, $item),
      'handler' => function (BatchAdminEvent $event): void {
        foreach ($this->deleter->deleteAll($event->getModule(), $event->getRequest(), $event->getObjects(), true) as $deletion)
        {
          if ($deletion->isRefused())
          {
            $event->refuse($deletion->object, $deletion->getReason(), $deletion->parameters);
          }
        }
      },
    ]);
  }

  /**
   * change
   * The change of the value of a column given by ListAdminEvent::toggle(), as the action toggle does for one entity. A
   * choice of a ChoicesColumn with "confirm" is confirmed.
   *
   * @param Module                     $module
   * @param SwitchColumn|ChoicesColumn $column
   *
   * @return BatchAction
   */
  public function change(Module $module, SwitchColumn|ChoicesColumn $column): BatchAction
  {
    $label = $column->getOption('label');
    $parameters = $column->getOption('label_parameters');

    return new BatchAction(self::CHANGE_PREFIX.$column->getName(), [
      'label' => \is_string($label) ? $label : 'actions.batch_change',
      'label_parameters' => \is_string($label) && \is_array($parameters) ? $parameters : [],
      'picto' => 'austral-picto/edit',
      'confirm' => 'confirm.batch_change',
      'choices' => $this->choices($column),
      'granted' => fn (?object $item = null): bool => $module->isGranted(ModuleAction::TOGGLE, $item) && (null === $item || $this->columnValue->isGranted($column, $item)),
      'handler' => function (BatchAdminEvent $event) use ($column): void {
        $value = $this->columnValue->value($column, $event->getValue());
        $entityManager = $event->getModule()->getEntityManager();
        foreach ($event->getObjects() as $object)
        {
          $this->columnValue->change($event->getModule(), $event->getRequest(), $column, $object, $value);
          if ($object instanceof EntityInterface)
          {
            $entityManager->update($object, false);
          }
        }
      },
    ]);
  }

  /**
   * choices
   *
   * @param Column $column
   *
   * @return array<string, array{label: string, picto: string|null, confirm: bool}> By key of the value
   */
  private function choices(Column $column): array
  {
    $choices = [];
    if ($column instanceof SwitchColumn)
    {
      foreach (['on', 'off'] as $state)
      {
        $choices[(string) ChoicesColumn::choiceKey($column->getOption("{$state}_value"))] = ['label' => $column->getOption("{$state}_label"), 'picto' => null, 'confirm' => false];
      }

      return $choices;
    }
    foreach ($column->getOption('choices') as $value => $choice)
    {
      $choices[(string) $value] = ['label' => $choice['label'], 'picto' => $choice['picto'], 'confirm' => $choice['confirm']];
    }

    return $choices;
  }
}
