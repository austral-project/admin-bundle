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

use Austral\AdminBundle\Event\BatchAdminEvent;
use Austral\Contracts\Action\Action;
use Symfony\Component\OptionsResolver\Exception\InvalidOptionsException;
use Symfony\Component\OptionsResolver\Options;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Austral Batch Action.
 *
 * An action on the entities selected in the list of a module with the option "batchActions", added to the list by
 * ListAdminEvent::addBatchAction():
 *
 *   $event->addBatchAction(new BatchAction('archive', [
 *     'picto' => 'austral-picto/inbox',
 *     'confirm' => 'confirm.archive',
 *     'granted' => static fn (?object $page = null): bool => $module->isGranted(ModuleAction::EDIT, $page),
 *     'handler' => static function (BatchAdminEvent $event): void {
 *       foreach ($event->getObjects() as $page)
 *       {
 *         $page->archive();
 *       }
 *     },
 *   ]));
 *
 * Options, with label, label_parameters, translation_domain (austral by default), picto, theme and color of the actions:
 *  - handler (required): Closure(BatchAdminEvent): void, called by chunks of entities, the flush is done after it;
 *  - granted (required): bool or Closure(?object): bool, called without entity for the button, then with each entity: give it the
 *    right of the module;
 *  - confirm, confirm_text, confirm_parameters: translation keys of the question of the confirmation modal and of the
 *    text after it, null for no confirmation;
 *  - choices: values to choose from (a menu), key => label or ['label' => string, 'picto' => ?string, 'confirm' => bool];
 *    the key is given to the handler (BatchAdminEvent::getValue()). "confirm" of a choice false: this choice is not
 *    confirmed;
 *  - flash, flash_parameters: message once it is done (parameter %count%).
 *
 * The option "batchConfirm" of the module replaces what is confirmed (withConfirm()).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class BatchAction extends Action
{
  /**
   * {@inheritDoc}
   */
  protected function configureOptions(OptionsResolver $resolver): void
  {
    parent::configureOptions($resolver);
    $resolver->setDefaults([
      'confirm' => null,
      'confirm_text' => null,
      'confirm_parameters' => [],
      'choices' => [],
      'flash' => 'flash.batch',
      'flash_parameters' => [],
    ]);
    // Required here: without it, an action would be granted to every user who sees the list
    $resolver->remove('granted');
    $resolver->setRequired(['granted', 'handler'])
      ->setAllowedTypes('granted', ['bool', \Closure::class])
      ->setAllowedTypes('handler', \Closure::class)
      ->setAllowedTypes('confirm', ['null', 'string'])
      ->setAllowedTypes('confirm_text', ['null', 'string'])
      ->setAllowedTypes('confirm_parameters', 'array')
      ->setAllowedTypes('choices', 'array')
      ->setAllowedTypes('flash', 'string')
      ->setAllowedTypes('flash_parameters', 'array')
      ->setNormalizer('choices', function (Options $options, array $choices): array {
        $normalized = [];
        foreach ($choices as $value => $choice)
        {
          $normalized[(string) $value] = $this->normalizeChoice((string) $value, $choice);
        }

        return $normalized;
      });
  }

  /**
   * process
   * Calls the handler of the action.
   *
   * @param BatchAdminEvent $event
   *
   * @return void
   */
  public function process(BatchAdminEvent $event): void
  {
    ($this->options['handler'])($event);
  }

  /**
   * withConfirm
   * The same action with another confirmation; its question is kept, or is the one of the admin when it has none.
   *
   * @param bool|list<string> $confirm true: always, false: never, or the values of the choices to confirm
   *
   * @return self
   */
  public function withConfirm(bool|array $confirm): self
  {
    $action = clone $this;
    if (false === $confirm || [] === $confirm)
    {
      $action->options['confirm'] = null;

      return $action;
    }
    $action->options['confirm'] ??= 'confirm.batch';
    foreach ($action->options['choices'] as $value => $choice)
    {
      $action->options['choices'][$value]['confirm'] = true === $confirm || \in_array((string) $value, $confirm, true);
    }

    return $action;
  }

  /**
   * hasChoices
   *
   * @return bool True when the action needs a value, one of its choices
   */
  public function hasChoices(): bool
  {
    return [] !== $this->options['choices'];
  }

  /**
   * hasChoice
   *
   * @param string $value
   *
   * @return bool
   */
  public function hasChoice(string $value): bool
  {
    return \array_key_exists($value, $this->options['choices']);
  }

  /**
   * {@inheritDoc}
   */
  public function buildView(object|array|null $item = null): ?array
  {
    if (null === ($view = parent::buildView($item)))
    {
      return null;
    }
    foreach (['confirm', 'confirm_text', 'confirm_parameters'] as $option)
    {
      $view[$option] = $this->options[$option];
    }
    $view['choices'] = [];
    foreach ($this->options['choices'] as $value => $choice)
    {
      $view['choices'][] = ['value' => (string) $value] + $choice;
    }

    return $view;
  }

  /**
   * normalizeChoice
   *
   * @param string $value
   * @param mixed  $choice
   *
   * @return array{label: string, picto: string|null, confirm: bool}
   *
   * @throws InvalidOptionsException when the choice has no label
   */
  private function normalizeChoice(string $value, mixed $choice): array
  {
    $choice = \is_string($choice) ? ['label' => $choice] : $choice;
    if (!\is_array($choice) || !\is_string($choice['label'] ?? null))
    {
      throw new InvalidOptionsException(\sprintf('The choice "%s" of the batch action "%s" must be a label or an array with a "label" key.', $value, $this->name));
    }

    return [
      'label' => $choice['label'],
      'picto' => $choice['picto'] ?? null,
      'confirm' => (bool) ($choice['confirm'] ?? true),
    ];
  }
}
