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

use Austral\Contracts\Action\Action;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Austral Form Action.
 *
 * An action of the page of the form of an entity (headband of @AustralAdmin/module/form.html.twig), added to the
 * FormMapper by FormPage before AdminEvents::FORM_CONFIGURE. The option "method" tells how the action is sent:
 *  - get: a link (the extra actions of the module, create);
 *  - post: a form with the CSRF token of the admin, outside of the form of the entity (duplicate, delete).
 * The view of the action (buildView()) has the key "method".
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class FormAction extends Action
{
  public const string METHOD_GET = 'get';
  public const string METHOD_POST = 'post';

  /**
   * {@inheritDoc}
   */
  protected function configureOptions(OptionsResolver $resolver): void
  {
    parent::configureOptions($resolver);
    $resolver->setDefault('method', self::METHOD_GET)
      ->setAllowedValues('method', [self::METHOD_GET, self::METHOD_POST]);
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
    $view['method'] = $this->options['method'];

    return $view;
  }
}
