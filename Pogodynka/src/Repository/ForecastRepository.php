<?php

namespace App\Repository;

use App\Entity\Forecast;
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
}
