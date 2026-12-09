<?php

namespace App\Entity;

use App\Repository\EmailChangeRequestRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * Changement d'adresse e-mail en attente : appliqué seulement quand le lien envoyé à la nouvelle adresse
 * est utilisé, annulable depuis l'ancienne adresse. Une seule demande par compte.
 * Seuls les hash SHA-256 des jetons sont stockés ; les jetons en clair ne figurent que dans les e-mails.
 */
#[ORM\Entity(repositoryClass: EmailChangeRequestRepository::class)]
class EmailChangeRequest
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\OneToOne]
    #[ORM\JoinColumn(nullable: false, unique: true, onDelete: 'CASCADE')]
    private User $user;

    #[ORM\Column(length: 180)]
    private string $newEmail;

    #[ORM\Column(length: 64, unique: true)]
    private string $confirmTokenHash;

    #[ORM\Column(length: 64, unique: true)]
    private string $cancelTokenHash;

    #[ORM\Column]
    private \DateTimeImmutable $requestedAt;

    #[ORM\Column]
    private \DateTimeImmutable $expiresAt;

    /** Dernier envoi du lien de confirmation (limite les renvois). */
    #[ORM\Column]
    private \DateTimeImmutable $lastSentAt;

    public function __construct(
        User $user,
        string $newEmail,
        string $confirmTokenHash,
        string $cancelTokenHash,
        \DateTimeImmutable $requestedAt,
        \DateTimeImmutable $expiresAt,
    ) {
        $this->user = $user;
        $this->newEmail = $newEmail;
        $this->confirmTokenHash = $confirmTokenHash;
        $this->cancelTokenHash = $cancelTokenHash;
        $this->requestedAt = $requestedAt;
        $this->expiresAt = $expiresAt;
        $this->lastSentAt = $requestedAt;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function getNewEmail(): string
    {
        return $this->newEmail;
    }

    public function getRequestedAt(): \DateTimeImmutable
    {
        return $this->requestedAt;
    }

    public function getExpiresAt(): \DateTimeImmutable
    {
        return $this->expiresAt;
    }

    public function isExpired(\DateTimeImmutable $now): bool
    {
        return $this->expiresAt <= $now;
    }

    public function getLastSentAt(): \DateTimeImmutable
    {
        return $this->lastSentAt;
    }

    /**
     * Renvoi du lien : nouveau jeton de confirmation (l'ancien lien ne marche plus), délai prolongé.
     */
    public function renewConfirmToken(string $confirmTokenHash, \DateTimeImmutable $now, \DateTimeImmutable $expiresAt): void
    {
        $this->confirmTokenHash = $confirmTokenHash;
        $this->lastSentAt = $now;
        $this->expiresAt = $expiresAt;
    }
}
