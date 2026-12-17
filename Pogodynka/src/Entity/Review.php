<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Index(columns: ['forecast_id', 'created_at', 'id'])]
class Review extends AbstractReview
{
    public function __construct(
        #[ORM\ManyToOne(inversedBy: 'reviews')]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Forecast $forecast,
        string $content,
        int $rating,
    ) {
        parent::__construct($content, $rating);
    }
}
