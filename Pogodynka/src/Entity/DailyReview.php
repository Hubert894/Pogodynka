<?php

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Index(columns: ['station_id', 'forecast_date', 'created_at', 'id'])]
class DailyReview extends AbstractReview
{
    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Station $station,
        #[ORM\Column(type: Types::DATE_IMMUTABLE)]
        private \DateTimeImmutable $forecastDate,
        string $content,
        int $rating,
    ) {
        parent::__construct($content, $rating);
    }
}
