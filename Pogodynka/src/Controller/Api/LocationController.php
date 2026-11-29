<?php

namespace App\Controller\Api;

use App\Repository\LocationRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

final class LocationController extends AbstractController
{
    #[Route('/api/locations', name: 'api_locations', methods: ['GET'])]
    public function search(Request $request, LocationRepository $locations): JsonResponse
    {
        $q = trim((string) $request->query->get('q', ''));

        if ($q === '') {
            return $this->json([]);
        }

        $results = [];
        foreach ($locations->searchByName($q) as $location) {
            $results[] = [
                'id' => $location->getId(),
                'name' => $location->getName(),
                'country' => $location->getCountry(),
            ];
        }

        return $this->json($results);
    }
}
