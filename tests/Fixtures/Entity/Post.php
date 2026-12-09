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

namespace Austral\AdminBundle\Tests\Fixtures\Entity;

use Austral\Contracts\Translate\TranslateChildInterface;
use Austral\Contracts\Translate\TranslateMasterInterface;
use Austral\EntityBundle\Entity\Entity;
use Austral\EntityTranslateBundle\Entity\Traits\EntityTranslateMasterTrait;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

/**
 * A translated entity (entity-translate-bundle): a field of the entity (name) and translated fields (title,
 * content) in PostTranslate.
 *
 * @extends Entity<Post>
 *
 * @implements TranslateMasterInterface<Post>
 */
#[ORM\Table(name: 'post')]
#[ORM\Entity(repositoryClass: PostRepository::class)]
class Post extends Entity implements TranslateMasterInterface, \Stringable
{
  /** @use EntityTranslateMasterTrait<Post> */
  use EntityTranslateMasterTrait;

  #[ORM\Column(type: Types::STRING, length: 40)]
  #[ORM\Id]
  protected string $id;

  /**
   * @var Collection<int, TranslateChildInterface<Post>>
   */
  #[ORM\OneToMany(targetEntity: PostTranslate::class, mappedBy: 'master', cascade: ['persist', 'remove'])]
  protected Collection $translates;

  #[ORM\Column(type: Types::STRING, length: 50)]
  protected string $name = '';

  public function __construct()
  {
    parent::__construct();
    $this->id = Uuid::v7()->toRfc4122();
    $this->translates = new ArrayCollection();
  }

  public function __toString(): string
  {
    return $this->name;
  }

  public function getTranslateClassname(): string
  {
    return PostTranslate::class;
  }

  public function createNewTranslateByLanguage(): TranslateChildInterface
  {
    $translate = new PostTranslate();
    $translate->setMaster($this);
    $translate->setIsReferent(0 === \count($this->getTranslatesByLanguage()));
    $translate->setLanguage($this->getLanguageCurrent());
    $this->setTranslateCurrent($translate);

    return $translate;
  }

  /**
   * Adds a translation in a language.
   */
  public function translate(string $language, string $title, ?string $content = null): self
  {
    $this->setCurrentLanguage($language);
    $translate = $this->createNewTranslateByLanguage();
    \assert($translate instanceof PostTranslate);
    $translate->setTitle($title)->setContent($content);

    return $this;
  }

  public function getName(): string
  {
    return $this->name;
  }

  public function setName(?string $name): self
  {
    $this->name = $name ?? '';

    return $this;
  }
}
