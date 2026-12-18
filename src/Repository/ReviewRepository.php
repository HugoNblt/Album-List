<?php

namespace App\Repository;

use App\Entity\Review;
use App\Entity\User;
use App\Util\SearchQuery;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Review>
 */
class ReviewRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Review::class);
    }

    /**
     * Recherche dans les critiques d'un utilisateur spécifique
     *
     * @return list<Review>
     */
    public function searchInUserReviews(User $user, string $query): array
    {
        return $this->createQueryBuilder('r')
            ->leftJoin('r.album', 'a')  // Jointure sur la relation album
            ->addSelect('a')            // Charge l'album associé
            ->where('r.user = :user')
            ->andWhere('a.title LIKE :q OR a.artist LIKE :q OR r.content LIKE :q')
            ->setParameter('user', $user)
            ->setParameter('q', SearchQuery::contains($query))
            ->orderBy('r.createdAt', 'DESC')
            ->getQuery()
            ->getResult(); // Ne posera plus d'erreur !
    }

    /**
     * Dernière critique (révision) d'un utilisateur pour chaque album, la plus récente en premier.
     *
     * @param list<int>|null $albumIds limite la recherche à ces albums (null : tous)
     *
     * @return array<int, Review> indexé par identifiant d'album
     */
    public function findLatestByAlbum(User $user, ?array $albumIds = null): array
    {
        if ($albumIds === []) {
            return [];
        }

        $qb = $this->createQueryBuilder('r')
            ->addSelect('a')
            ->join('r.album', 'a')
            ->where('r.user = :user')
            ->setParameter('user', $user)
            ->orderBy('r.createdAt', 'DESC')
            ->addOrderBy('r.id', 'DESC');
        if ($albumIds !== null) {
            $qb->andWhere('a.id IN (:albums)')->setParameter('albums', $albumIds);
        }

        $latest = [];
        /** @var Review $review */
        foreach ($qb->getQuery()->getResult() as $review) {
            $latest[(int) $review->getAlbum()?->getId()] ??= $review;
        }

        return $latest;
    }

    /**
     * Statistiques d'un utilisateur : albums uniques (révisions exclues) et artistes différents
     *
     * @return array{albums: int, artists: int}
     */
    public function getUserStats(User $user): array
    {
        $result = $this->createQueryBuilder('r')
            ->select('COUNT(DISTINCT a.id) AS albums', 'COUNT(DISTINCT a.artist) AS artists')
            ->innerJoin('r.album', 'a')
            ->where('r.user = :user')
            ->setParameter('user', $user)
            ->getQuery()
            ->getSingleResult();

        return [
            'albums' => (int) $result['albums'],
            'artists' => (int) $result['artists'],
        ];
    }

    /**
     * Recherche globale dans toutes les critiques
     *
     * @return list<Review>
     */
    public function search(string $query): array
    {
        return $this->createQueryBuilder('r')
            ->leftJoin('r.album', 'a')
            ->addSelect('a')
            ->where('a.title LIKE :q OR a.artist LIKE :q OR r.content LIKE :q')
            ->setParameter('q', SearchQuery::contains($query))
            ->orderBy('r.createdAt', 'DESC')
            ->getQuery()
            ->getResult();
    }
}