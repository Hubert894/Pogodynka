<?php

namespace App\Repository;

use App\Entity\Station;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Station>
 */
class StationRepository extends ServiceEntityRepository
{
    public function deleteIfUnused(int $id): bool
    {
        $query = $this->getEntityManager()->createQuery(
            'DELETE FROM App\Entity\Station s WHERE s.id = :id
             AND NOT EXISTS (SELECT f.id FROM App\Entity\Forecast f WHERE f.station = s.id)'
        );

        return $query->setParameter('id', $id)->execute() > 0;
    }

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Station::class);
    }

    /**
     * @return Station[]
     */
    public function findForAdmin(): array
    {
        return $this->createQueryBuilder('station')
            ->addSelect('location')
            ->join('station.location', 'location')
            ->orderBy('station.name', 'ASC')
            ->getQuery()
            ->getResult();
    }
}
