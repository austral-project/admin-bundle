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
use Austral\EntityTranslateBundle\Entity\Traits\EntityTranslateChildTrait;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * A translation of Post.
 *
 * @extends Entity<Post>
 *
 * @implements TranslateChildInterface<Post>
 */
#[ORM\Table(name: 'post_translate')]
#[ORM\Entity]
class PostTranslate extends Entity implements TranslateChildInterface
{
  /** @use EntityTranslateChildTrait<Post> */
  use EntityTranslateChildTrait;

  #[ORM\Column(type: Types::STRING, length: 40)]
  #[ORM\Id]
  protected string $id;

  /**
   * @var TranslateMasterInterface<Post>
   */
  #[ORM\ManyToOne(targetEntity: Post::class, inversedBy: 'translates')]
  #[ORM\JoinColumn(name: 'master_id', referencedColumnName: 'id', nullable: false)]
  protected TranslateMasterInterface $master;

  #[ORM\Column(type: Types::STRING, length: 50)]
  #[Assert\NotBlank]
  #[Assert\Length(max: 50)]
  protected string $title = '';

  #[ORM\Column(type: Types::TEXT, nullable: true)]
  protected ?string $content = null;

  public function __construct()
  {
    parent::__construct();
    $this->id = Uuid::v7()->toRfc4122();
  }

  public function getTitle(): string
  {
    return $this->title;
  }

  public function setTitle(?string $title): self
  {
    $this->title = $title ?? '';

    return $this;
  }

  public function getContent(): ?string
  {
    return $this->content;
  }

  public function setContent(?string $content): self
  {
    $this->content = $content;

    return $this;
  }
}
