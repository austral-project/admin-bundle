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

namespace Austral\AdminBundle\QuickEdit;

/**
 * Austral Quick Edit Object.
 *
 * The entity displayed by a page of the website, given to the button of its quick edit (component Austral:QuickEdit).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class QuickEditObject
{
  /**
   * QuickEditObject constructor
   *
   * @param object               $object
   * @param string|null          $language   Language of the page displayed, null for the default one of the admin
   * @param array<string, mixed> $parameters Parameters added to the query of the form, read by the listeners of
   *                                         AdminEvents::FORM_QUICK_CONFIGURE (e.g. the URL displayed)
   */
  public function __construct(
    public readonly object $object,
    public readonly ?string $language = null,
    public readonly array $parameters = [],
  ) {
  }
}
