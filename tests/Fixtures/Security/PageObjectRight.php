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

namespace Austral\AdminBundle\Tests\Fixtures\Security;

use Austral\AdminBundle\Module\Module;
use Austral\AdminBundle\Module\ModuleAction;
use Austral\AdminBundle\Security\ObjectRightRuleInterface;
use Austral\AdminBundle\Tests\Fixtures\Entity\Page;
use Austral\AdminBundle\Tests\Fixtures\Entity\Post;
use Doctrine\ORM\QueryBuilder;

/**
 * Rule of the rights by object of the test modules, by the name of the entity: "Other…" is the entity of somebody else
 * (outside every query), "Locked…" is only seen, "Kept…" is not deleted, "Read only…" is not edited. An entity that is
 * neither a Page nor a Post is always refused.
 */
final class PageObjectRight implements ObjectRightRuleInterface
{
  public const string OTHER = 'Other';
  public const string LOCKED = 'Locked';
  public const string KEPT = 'Kept';
  public const string READ_ONLY = 'Read only';

  /**
   * {@inheritDoc}
   */
  public function restrict(Module $module, QueryBuilder $queryBuilder, string $rootAlias, string $context): void
  {
    if (!\in_array($module->getDefinition()->getEntityClass(), [Page::class, Post::class], true))
    {
      $queryBuilder->andWhere('1 = 0');

      return;
    }
    $queryBuilder->andWhere("{$rootAlias}.name NOT LIKE :test_object_right")->setParameter('test_object_right', self::OTHER.'%');
  }

  /**
   * {@inheritDoc}
   */
  public function isGranted(Module $module, string $action, object $object): bool
  {
    if (!$object instanceof Page && !$object instanceof Post)
    {
      return false;
    }
    $name = $object->getName();

    return match (true)
    {
      str_starts_with($name, self::OTHER) => false,
      str_starts_with($name, self::LOCKED) => ModuleAction::LIST === $action,
      str_starts_with($name, self::KEPT) => !\in_array($action, [ModuleAction::DELETE, ModuleAction::TRUNCATE], true),
      str_starts_with($name, self::READ_ONLY) => ModuleAction::EDIT !== $action,
      default => true,
    };
  }
}
