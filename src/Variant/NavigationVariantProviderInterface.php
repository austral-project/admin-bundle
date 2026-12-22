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

namespace Austral\AdminBundle\Variant;

/**
 * Austral Navigation Variant Provider.
 *
 * A variant provider whose variants are shown in the menu of the admin: when it is the provider of the first level of
 * a module in the navigation, the module gets a sub menu with one item by variant (e.g. one by domain), when there are
 * at least two. The other providers (categories...) are not in the menu.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
interface NavigationVariantProviderInterface extends ModuleVariantProviderInterface
{
}
