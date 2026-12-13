<?php

namespace App\Service;

use App\Entity\Album;
use App\Entity\ReviewDraft;
use App\Entity\User;
use App\Repository\ReviewDraftRepository;
use App\Util\TextSanitizer;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/**
 * Brouillons de critiques enregistrés sur le serveur (un par utilisateur et par album).
 */
class ReviewDrafts
{
    /** Nombre maximal de brouillons par compte. */
    public const MAX_PER_USER = 50;

    public const MAX_LENGTH = 3000;

    public function __construct(
        private EntityManagerInterface $em,
        private ReviewDraftRepository $drafts,
        private ClockInterface $clock,
    ) {
    }

    public function find(User $user, Album $album): ?ReviewDraft
    {
        if (null === $album->getId()) {
            return null;
        }

        return $this->drafts->findOneBy(['user' => $user, 'album' => $album]);
    }

    /**
     * @return list<ReviewDraft>
     */
    public function listFor(User $user): array
    {
        return $this->drafts->findForUser($user);
    }

    /**
     * Crée ou met à jour le brouillon de cet album. Les données brutes du formulaire sont validées ici
     * (la note et le texte sont facultatifs, mais pas tous les deux).
     *
     * @return ReviewDraft|string le brouillon enregistré, ou le message d'erreur à afficher
     */
    public function save(User $user, Album $album, mixed $rawRating, mixed $rawContent): ReviewDraft|string
    {
        $content = TextSanitizer::multiline(is_string($rawContent) ? $rawContent : null);
        $content = $content === '' ? null : $content;

        $rating = null;
        if (is_scalar($rawRating) && (string) $rawRating !== '') {
            $rating = filter_var($rawRating, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 10]]);
            if (false === $rating) {
                return 'La note doit être comprise entre 1 et 10.';
            }
        }

        if (null === $rating && null === $content) {
            return 'Rien à sauvegarder : choisis une note ou écris quelques mots.';
        }
        if (null !== $content && mb_strlen($content) > self::MAX_LENGTH) {
            return sprintf('Ta critique ne doit pas dépasser %d caractères.', self::MAX_LENGTH);
        }

        $draft = $this->find($user, $album);
        $now = \DateTimeImmutable::createFromInterface($this->clock->now());

        if (!$draft) {
            if ($this->drafts->count(['user' => $user]) >= self::MAX_PER_USER) {
                return sprintf('Tu as déjà %d brouillons : publie ou supprime-en avant d\'en créer un autre.', self::MAX_PER_USER);
            }
            $draft = new ReviewDraft($user, $album, $now);
            $this->em->persist($draft);
        }

        $draft->update($rating, $content, $now);
        $this->em->flush();

        return $draft;
    }

    public function remove(ReviewDraft $draft): void
    {
        $this->em->remove($draft);
        $this->em->flush();
    }
}
