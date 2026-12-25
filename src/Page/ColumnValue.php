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
use Austral\AdminBundle\Event\ObjectAdminEvent;
use Austral\AdminBundle\Module\Module;
use Austral\ListBundle\Column\ChoicesColumn;
use Austral\ListBundle\Column\Column;
use Austral\ListBundle\Column\SwitchColumn;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\PropertyAccess\PropertyAccess;
use Symfony\Component\PropertyAccess\PropertyAccessorInterface;

/**
 * Austral Column Value.
 *
 * The value of a SwitchColumn or a ChoicesColumn changed from the list, for one entity (action toggle) or for the
 * entities selected (batch action): only a value of the column, written into its property in the type of the current one.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class ColumnValue
{
  /**
   * @var PropertyAccessorInterface
   */
  private readonly PropertyAccessorInterface $propertyAccessor;

  /**
   * __construct
   *
   * @param AdminEventDispatcher           $dispatcher
   * @param PropertyAccessorInterface|null $propertyAccessor
   */
  public function __construct(private readonly AdminEventDispatcher $dispatcher, ?PropertyAccessorInterface $propertyAccessor = null)
  {
    $this->propertyAccessor = $propertyAccessor ?? PropertyAccess::createPropertyAccessor();
  }

  /**
   * isEditable
   *
   * @param Column|null $column
   *
   * @return bool True for a switch or choices column with a "url" (ListAdminEvent::toggle())
   *
   * @phpstan-assert-if-true Column $column
   */
  public function isEditable(?Column $column): bool
  {
    return ($column instanceof SwitchColumn || $column instanceof ChoicesColumn) && null !== $column->getOption('url');
  }

  /**
   * isGranted
   *
   * @param Column $column
   * @param object $object
   *
   * @return bool The option "granted" of the column for the entity
   */
  public function isGranted(Column $column, object $object): bool
  {
    $granted = $column->getOption('granted');

    return $granted instanceof \Closure ? (bool) $granted($object) : (bool) $granted;
  }

  /**
   * value
   * The value of the column for the key sent by the request.
   *
   * @param Column $column
   * @param mixed  $raw
   *
   * @return mixed
   *
   * @throws BadRequestHttpException when it is not a value of the column
   */
  public function value(Column $column, mixed $raw): mixed
  {
    $allowed = $this->allowedValues($column);
    if (!\is_scalar($raw) || !\array_key_exists((string) $raw, $allowed))
    {
      throw new BadRequestHttpException(\sprintf('The value is not a value of the column "%s".', $column->getName()));
    }

    return $allowed[(string) $raw];
  }

  /**
   * change
   * Writes the value into the entity, then dispatches AdminEvents::TOGGLE. The entity is not saved.
   *
   * @param Module  $module
   * @param Request $request
   * @param Column  $column
   * @param object  $object
   * @param mixed   $value   A value of the column (value())
   *
   * @return mixed The value written, in the type of the previous one
   *
   * @throws BadRequestHttpException when the property cannot be written
   */
  public function change(Module $module, Request $request, Column $column, object $object, mixed $value): mixed
  {
    $field = $column->getName();
    $path = $column->getOption('property_path') ?? $field;
    if (!\is_string($path) || !$this->propertyAccessor->isWritable($object, $path))
    {
      throw new BadRequestHttpException(\sprintf('The property of the column "%s" cannot be written.', $field));
    }
    $value = $this->convert($value, $this->propertyAccessor->getValue($object, $path));
    $this->propertyAccessor->setValue($object, $path, $value);
    $this->dispatcher->dispatch(new ObjectAdminEvent($module, $request, $object, null, $field, $value), AdminEvents::TOGGLE);

    return $value;
  }

  /**
   * allowedValues
   *
   * @param Column $column
   *
   * @return array<string, mixed> Key of a value => value
   */
  private function allowedValues(Column $column): array
  {
    if ($column instanceof SwitchColumn)
    {
      $values = [];
      foreach (['on_value', 'off_value'] as $option)
      {
        $value = $column->getOption($option);
        $values[(string) ChoicesColumn::choiceKey($value)] = $value;
      }

      return $values;
    }
    $choices = $column->getOption('choices');
    $values = [];
    foreach (\is_array($choices) ? array_keys($choices) : [] as $key)
    {
      $values[(string) $key] = (string) $key;
    }

    return $values;
  }

  /**
   * convert
   * The value in the type of the current value (an enum case, an integer, a boolean).
   *
   * @param mixed $value
   * @param mixed $current
   *
   * @return mixed
   */
  private function convert(mixed $value, mixed $current): mixed
  {
    $key = (string) ChoicesColumn::choiceKey($value);

    return match (true)
    {
      $current instanceof \BackedEnum => $current::from(\is_int($current->value) ? (int) $key : $key),
      \is_bool($current) => \in_array(strtolower($key), ['1', 'true', 'on', 'yes'], true),
      \is_int($current) => (int) $key,
      \is_float($current) => (float) $key,
      \is_string($current) => $key,
      default => $value,
    };
  }
}
