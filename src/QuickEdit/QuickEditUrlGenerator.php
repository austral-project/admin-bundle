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

use Austral\AdminBundle\Event\QueryAdminEvent;
use Austral\AdminBundle\Module\Module;
use Austral\AdminBundle\Module\ModuleAction;
use Austral\AdminBundle\Module\ModuleDefinition;
use Austral\AdminBundle\Module\ModuleFactory;
use Austral\AdminBundle\Module\ModuleRegistry;
use Austral\AdminBundle\Page\EntityQuery;
use Austral\AdminBundle\Page\FormPage;
use Austral\AdminBundle\Routing\AdminUrlGenerator;
use Austral\AdminBundle\Security\ModuleAccess;
use Austral\Contracts\Translate\TranslateMasterInterface;
use Symfony\Component\HttpFoundation\Request;

/**
 * Austral Quick Edit Url Generator.
 *
 * The URL of the quick edit of an entity, for the user: in the first module of its class where the user has the right to
 * edit it (role, restrictions of the queries, rights by object), in the variant that has the entity (e.g. its domain).
 * The roles are checked first: no query for a visitor.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class QuickEditUrlGenerator
{
  /**
   * QuickEditUrlGenerator constructor
   *
   * @param ModuleRegistry       $registry
   * @param ModuleAccess         $access
   * @param ModuleFactory        $factory
   * @param EntityQuery          $query
   * @param AdminUrlGenerator    $urls
   * @param \Closure(): FormPage $formPage         Created only when it is needed: the component is in the pages of the website
   * @param list<string>         $contentLanguages Languages of the content (austral_admin.languages.content)
   */
  public function __construct(
    private readonly ModuleRegistry $registry,
    private readonly ModuleAccess $access,
    private readonly ModuleFactory $factory,
    private readonly EntityQuery $query,
    private readonly AdminUrlGenerator $urls,
    private readonly \Closure $formPage,
    private readonly array $contentLanguages = [],
  ) {
  }

  /**
   * generate
   *
   * @param QuickEditObject $quickEditObject
   * @param Request         $request         Request given to the events of the queries
   *
   * @return string|null Null when the user cannot edit the entity in the language of the page; with the host of the admin when it has its own
   */
  public function generate(QuickEditObject $quickEditObject, Request $request): ?string
  {
    $object = $quickEditObject->object;
    if (!$this->isLanguageOfTheForm($object, $quickEditObject->language, $request))
    {
      return null;
    }
    foreach ($this->registry->findByEntity($object) as $definition)
    {
      $module = $this->access->isGranted($definition, ModuleAction::QUICK_EDIT) ? $this->findModule($definition, [], $object, $request) : null;
      // A rule of the rights by object decides on the edition: it may not know the quick edit
      if (null !== $module && $module->isGranted(ModuleAction::EDIT, $object) && $module->isGranted(ModuleAction::QUICK_EDIT, $object))
      {
        $language = $quickEditObject->language;

        return $this->urls->object(
          \in_array($language, $this->contentLanguages, true) ? $module->withLanguage($language) : $module,
          ModuleAction::QUICK_EDIT,
          $object,
          $quickEditObject->parameters
        );
      }
    }

    return null;
  }

  /**
   * isLanguageOfTheForm
   * Whether the form opens in the language of the page displayed: never the translation of another language.
   *
   * @param object      $object
   * @param string|null $language
   * @param Request     $request
   *
   * @return bool
   */
  private function isLanguageOfTheForm(object $object, ?string $language, Request $request): bool
  {
    if (!$object instanceof TranslateMasterInterface || null === $language || \in_array($language, $this->contentLanguages, true))
    {
      return true;
    }
    // Without language of the content, the form is in the default language of the site (FormPage::contentLanguage())
    $contentLanguage = [] === $this->contentLanguages ? ($this->formPage)()->contentLanguage() : null;

    return null !== $contentLanguage && $language === FormPage::defaultLanguage($object, $request, $contentLanguage);
  }

  /**
   * findModule
   * The module where the entity is found, with its variants, chosen level by level.
   *
   * @param ModuleDefinition $definition
   * @param list<string>     $variantKeys Keys of the variants already chosen
   * @param object           $object
   * @param Request          $request
   *
   * @return Module|null
   */
  private function findModule(ModuleDefinition $definition, array $variantKeys, object $object, Request $request): ?Module
  {
    $module = $this->factory->create($definition, $variantKeys);
    if ($module->hasAllVariants())
    {
      return [] !== $this->query->findByIds($module, $request, [AdminUrlGenerator::id($object)], QueryAdminEvent::CONTEXT_OBJECT) ? $module : null;
    }
    foreach ($this->factory->variants($module) as $variant)
    {
      $found = $this->findModule($definition, [...$variantKeys, $variant->key], $object, $request);
      if (null !== $found)
      {
        return $found;
      }
    }

    return null;
  }
}
