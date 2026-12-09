<?php

namespace App\Entity;

use App\Repository\ReviewDraftRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Brouillon d'une nouvelle critique (ou révision) : un seul par utilisateur et par album.
 * Note et texte sont facultatifs ; la publication transforme le brouillon en Review et le supprime.
 */
#[ORM\Entity(repositoryClass: ReviewDraftRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_review_draft_user_album', columns: ['user_id', 'album_id'])]
class ReviewDraft
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $user;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Album $album;

    #[ORM\Column(type: Types::SMALLINT, nullable: true)]
    private ?int $rating = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $content = null;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column]
    private \DateTimeImmutable $updatedAt;

    public function __construct(User $user, Album $album, \DateTimeImmutable $now)
    {
        $this->user = $user;
        $this->album = $album;
        $this->createdAt = $now;
        $this->updatedAt = $now;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function getAlbum(): Album
    {
        return $this->album;
    }

    public function getRating(): ?int
    {
        return $this->rating;
    }

    public function getContent(): ?string
    {
        return $this->content;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function update(?int $rating, ?string $content, \DateTimeImmutable $now): void
    {
        $this->rating = $rating;
        $this->content = $content;
        $this->updatedAt = $now;
    }
}
