<?php

namespace App\Service;

use App\Entity\Album;
use App\Entity\PinnedAlbum;
use App\Entity\User;
use App\Repository\PinnedAlbumRepository;
use App\Repository\ReviewRepository;
use App\Util\TextSanitizer;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/**
 * Albums épinglés en haut du profil : 5 au maximum, choisis parmi les albums critiqués par l'utilisateur.
 */
class PinnedAlbums
{
    public const MAX_PER_USER = 5;

    public const MAX_NOTE_LENGTH = 280;

    public function __construct(
        private EntityManagerInterface $em,
        private PinnedAlbumRepository $pins,
        private ReviewRepository $reviews,
        private ClockInterface $clock,
    ) {
    }

    public function find(User $user, Album $album): ?PinnedAlbum
    {
        return $this->pins->findOneBy(['user' => $user, 'album' => $album]);
    }

    /**
     * @return list<PinnedAlbum>
     */
    public function listFor(User $user): array
    {
        return $this->pins->findForUser($user);
    }

    /**
     * Identifiants des albums épinglés (libellé du bouton « Épingler » sur les critiques).
     *
     * @return list<int>
     */
    public function albumIdsFor(User $user): array
    {
        return array_map(static fn (PinnedAlbum $pin) => (int) $pin->getAlbum()->getId(), $this->listFor($user));
    }

    /** Seul un album déjà critiqué par l'utilisateur peut être épinglé. */
    public function canPin(User $user, Album $album): bool
    {
        return $this->reviews->count(['user' => $user, 'album' => $album]) > 0;
    }

    /**
     * Épingle l'album, ou met à jour son texte s'il l'est déjà.
     *
     * @param int|null $replacedPinId épingle à remplacer quand les 5 places sont prises
     *
     * @return PinnedAlbum|string l'épingle enregistrée, ou le message d'erreur à afficher
     */
    public function save(User $user, Album $album, ?string $rawNote, ?int $replacedPinId = null): PinnedAlbum|string
    {
        $note = TextSanitizer::multiline($rawNote);
        $note = $note === '' ? null : $note;
        if (null !== $note && mb_strlen($note) > self::MAX_NOTE_LENGTH) {
            return sprintf('Ton texte ne doit pas dépasser %d caractères.', self::MAX_NOTE_LENGTH);
        }

        return $this->em->wrapInTransaction(function () use ($user, $album, $note, $replacedPinId): PinnedAlbum|string {
            // Verrou sur le compte : deux envois simultanés ne peuvent pas dépasser la limite
            $this->em->lock($user, LockMode::PESSIMISTIC_WRITE);

            $pins = $this->listFor($user);
            foreach ($pins as $pin) {
                if ($pin->getAlbum() === $album) {
                    $pin->setNote($note);

                    return $pin;
                }
            }

            $position = $pins === [] ? 1 : end($pins)->getPosition() + 1;
            if (count($pins) >= self::MAX_PER_USER) {
                $replaced = null;
                foreach ($pins as $pin) {
                    if ($pin->getId() === $replacedPinId) {
                        $replaced = $pin;
                    }
                }
                if (!$replaced) {
                    return sprintf('Tes %d places sont prises : choisis l\'album à remplacer.', self::MAX_PER_USER);
                }
                // Le nouvel album prend la place de l'ancien
                $position = $replaced->getPosition();
                $this->em->remove($replaced);
            }

            $pin = new PinnedAlbum($user, $album, $position, \DateTimeImmutable::createFromInterface($this->clock->now()));
            $pin->setNote($note);
            $this->em->persist($pin);

            return $pin;
        });
    }

    public function remove(PinnedAlbum $pin): void
    {
        $this->em->remove($pin);
        $this->em->flush();
    }

    /**
     * Enregistre le nouvel ordre d'affichage.
     *
     * @param array<mixed> $rawIds identifiants de toutes les épingles de l'utilisateur, dans l'ordre voulu
     *
     * @return bool false si la liste ne correspond pas aux épingles actuelles (page périmée, autre onglet…)
     */
    public function reorder(User $user, array $rawIds): bool
    {
        $ids = array_map(static fn (mixed $id) => is_scalar($id) ? (int) $id : 0, array_values($rawIds));

        return $this->em->wrapInTransaction(function () use ($user, $ids): bool {
            $this->em->lock($user, LockMode::PESSIMISTIC_WRITE);

            $pins = [];
            foreach ($this->listFor($user) as $pin) {
                $pins[(int) $pin->getId()] = $pin;
            }
            if (count($ids) !== count($pins) || array_diff(array_keys($pins), $ids) !== []) {
                return false;
            }

            foreach ($ids as $index => $id) {
                $pins[$id]->setPosition($index + 1);
            }

            return true;
        });
    }

    /**
     * À appeler après la suppression d'une critique : sans critique restante, l'album n'est plus épinglé.
     *
     * @return bool true si une épingle a été retirée
     */
    public function removeIfNotReviewed(User $user, Album $album): bool
    {
        $pin = $this->find($user, $album);
        if (!$pin || $this->canPin($user, $album)) {
            return false;
        }
        $this->remove($pin);

        return true;
    }
}
