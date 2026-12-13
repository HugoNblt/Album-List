<?php

namespace App\Repository;

use App\Entity\ReviewDraft;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ReviewDraft>
 */
class ReviewDraftRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ReviewDraft::class);
    }

    /**
     * Brouillons d'un utilisateur, le plus récemment modifié en premier (album chargé d'avance).
     *
     * @return list<ReviewDraft>
     */
    public function findForUser(User $user): array
    {
        /** @var list<ReviewDraft> */
        return $this->createQueryBuilder('d')
            ->addSelect('a')
            ->join('d.album', 'a')
            ->where('d.user = :user')
            ->setParameter('user', $user)
            ->orderBy('d.updatedAt', 'DESC')
            ->getQuery()
            ->getResult();
    }
}
