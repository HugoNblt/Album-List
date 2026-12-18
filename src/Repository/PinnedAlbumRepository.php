<?php

namespace App\Repository;

use App\Entity\PinnedAlbum;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<PinnedAlbum>
 */
class PinnedAlbumRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, PinnedAlbum::class);
    }

    /**
     * Albums épinglés d'un utilisateur, dans l'ordre d'affichage (album chargé d'avance).
     *
     * @return list<PinnedAlbum>
     */
    public function findForUser(User $user): array
    {
        /** @var list<PinnedAlbum> */
        return $this->createQueryBuilder('p')
            ->addSelect('a')
            ->join('p.album', 'a')
            ->where('p.user = :user')
            ->setParameter('user', $user)
            ->orderBy('p.position', 'ASC')
            ->addOrderBy('p.id', 'ASC')
            ->getQuery()
            ->getResult();
    }
}
