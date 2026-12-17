<?php

namespace App\Repository;

use App\Entity\Forecast;
use App\Entity\Location;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Forecast>
 */
class ForecastRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Forecast::class);
    }

    public function findLatestForLocation(Location $location): ?Forecast
    {
        return $this->createQueryBuilder('f')
            ->join('f.station', 's')
            ->where('s.location = :location')
            ->setParameter('location', $location)
            ->orderBy('f.observedAt', 'DESC')
            ->addOrderBy('f.id', 'ASC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /** @return Forecast[] */
    public function findAround(Forecast $forecast): array
    {
        $start = $forecast->getObservedAt()->setTime(0, 0);

        return $this->createQueryBuilder('f')
            ->where('f.station = :station')
            ->andWhere('f.observedAt >= :start AND f.observedAt < :end')
            ->setParameter('station', $forecast->getStation())
            ->setParameter('start', $start->modify('-4 days'))
            ->setParameter('end', $start->modify('+5 days'))
            ->orderBy('f.observedAt', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * @return Forecast[]
     */
    public function findForAdmin(): array
    {
        return $this->createQueryBuilder('forecast')
            ->addSelect('station')
            ->join('forecast.station', 'station')
            ->orderBy('station.name', 'ASC')
            ->addOrderBy('forecast.observedAt', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * @return Forecast[]
     */
    public function findForLocation(
        Location $location,
        ?\DateTimeImmutable $from = null,
        ?\DateTimeImmutable $to = null,
    ): array {
        $qb = $this->createQueryBuilder('f')
            ->join('f.station', 's')
            ->andWhere('s.location = :location')
            ->setParameter('location', $location)
            ->orderBy('f.observedAt', 'ASC');

        if ($from !== null) {
            $qb->andWhere('f.observedAt >= :from')->setParameter('from', $from);
        }

        if ($to !== null) {
            $qb->andWhere('f.observedAt <= :to')->setParameter('to', $to);
        }

        return $qb->getQuery()->getResult();
    }
}
