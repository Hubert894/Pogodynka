<?php

namespace App\Repository;

use App\Entity\Location;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Location>
 */
class LocationRepository extends ServiceEntityRepository
{
    public function deleteIfUnused(int $id): bool
    {
        $query = $this->getEntityManager()->createQuery(
            'DELETE FROM App\Entity\Location l WHERE l.id = :id
             AND NOT EXISTS (SELECT s.id FROM App\Entity\Station s WHERE s.location = l.id)'
        );

        return $query->setParameter('id', $id)->execute() > 0;
    }

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Location::class);
    }

    /**
     * @return Location[]
     */
    public function searchByName(string $q, int $limit = 10): array
    {
        return $this->createQueryBuilder('l')
            ->andWhere('LOWER(l.name) LIKE LOWER(:q)')
            ->setParameter('q', '%'.$q.'%')
            ->orderBy('l.name', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    public function findOneByName(string $name): ?Location
    {
        return $this->createQueryBuilder('l')
            ->andWhere('LOWER(l.name) = LOWER(:name)')
            ->setParameter('name', $name)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }
}
