<?php

namespace App\Repository;

use App\Entity\Forecast;
use App\Entity\Location;
use App\Entity\Station;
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

    /**
     * @return Forecast[]
     */
    public function findForStation(
        Station $station,
        ?\DateTimeImmutable $from = null,
        ?\DateTimeImmutable $to = null,
    ): array {
        $qb = $this->createQueryBuilder('f')
            ->andWhere('f.station = :station')
            ->setParameter('station', $station)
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
