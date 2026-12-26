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

use Symfony\Component\HttpFoundation\Request;

/**
 * Austral Quick Edit Object Provider Interface.
 *
 * Which entity is displayed by a page of the website: the admin does not know the website. A service tagged
 * "austral.admin.quick_edit_object" (automatic for the classes of the application), the first one that gives an entity
 * wins. seo-bundle has one, for the pages with a URL.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
interface QuickEditObjectProviderInterface
{
  /**
   * getQuickEditObject
   *
   * @param Request $request Main request of the website
   *
   * @return QuickEditObject|null Null when the provider does not know the page
   */
  public function getQuickEditObject(Request $request): ?QuickEditObject;
}
