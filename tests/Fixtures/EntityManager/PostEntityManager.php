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

namespace Austral\AdminBundle\Tests\Fixtures\EntityManager;

use Austral\AdminBundle\Tests\Fixtures\Entity\Post;
use Austral\Contracts\Entity\EntityInterface;
use Austral\EntityBundle\EntityManager\EntityManager;
use Doctrine\ORM\EntityManagerInterface as DoctrineEntityManagerInterface;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Entity manager of the posts that creates the first translation in create(), in its current language, else the
 * locale of the request (as PageEntityManager of website-bundle).
 *
 * @extends EntityManager<object>
 */
final class PostEntityManager extends EntityManager
{
  /**
   * PostEntityManager constructor
   *
   * @param DoctrineEntityManagerInterface $doctrineEntityManager
   * @param EventDispatcherInterface       $eventDispatcher
   * @param RequestStack                   $requestStack
   */
  public function __construct(
    DoctrineEntityManagerInterface $doctrineEntityManager,
    EventDispatcherInterface $eventDispatcher,
    private readonly RequestStack $requestStack,
  ) {
    parent::__construct($doctrineEntityManager, $eventDispatcher, Post::class);
  }

  /**
   * {@inheritDoc}
   */
  public function create(array $values = []): EntityInterface
  {
    $object = parent::create($values);
    \assert($object instanceof Post);
    $object->setCurrentLanguage($this->currentLanguage ?? $this->requestStack->getCurrentRequest()?->getLocale());
    $object->createNewTranslateByLanguage();

    return $object;
  }
}
