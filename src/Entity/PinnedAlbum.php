<?php

namespace App\Entity;

use App\Repository\PinnedAlbumRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * Album épinglé en haut du profil, avec un texte facultatif expliquant ce qui le rend spécial.
 * L'épingle porte sur l'album (pas sur une critique précise) : elle survit aux révisions.
 */
#[ORM\Entity(repositoryClass: PinnedAlbumRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_pinned_album_user_album', columns: ['user_id', 'album_id'])]
class PinnedAlbum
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

    #[ORM\Column(length: 280, nullable: true)]
    private ?string $note = null;

    /** Ordre d'affichage croissant (des trous sont possibles après un retrait). */
    #[ORM\Column]
    private int $position;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct(User $user, Album $album, int $position, \DateTimeImmutable $now)
    {
        $this->user = $user;
        $this->album = $album;
        $this->position = $position;
        $this->createdAt = $now;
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

    public function getNote(): ?string
    {
        return $this->note;
    }

    public function setNote(?string $note): void
    {
        $this->note = $note;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function setPosition(int $position): void
    {
        $this->position = $position;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
