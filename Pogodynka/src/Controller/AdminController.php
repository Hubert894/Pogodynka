<?php

namespace App\Controller;

use App\Entity\Location;
use App\Repository\LocationRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class AdminController extends AbstractController
{
    #[Route('/admin', name: 'admin', methods: ['GET'])]
    public function index(Request $request, LocationRepository $locations): Response
    {
        $section = $request->query->get('sekcja', 'miejscowosci');
        if (in_array($section, ['stacje', 'prognozy', 'import'], true)) {
            return $this->render('admin/index.html.twig', ['selected' => $section]);
        }

        $view = $request->query->get('widok');
        if ($view === 'dodaj') {
            return $this->locationForm(new Location());
        }
        if ($view === 'edytuj') {
            $id = $request->query->getInt('miasto');
            return $this->locationForm($locations->find($id) ?? throw $this->createNotFoundException());
        }

        return $this->render('admin/index.html.twig', ['cities' => $locations->findBy([], ['name' => 'ASC', 'id' => 'ASC'])]);
    }

    #[Route('/admin/miejscowosci', name: 'admin_location_create', methods: ['POST'])]
    #[Route('/admin/miejscowosci/{id}', name: 'admin_location_update', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function save(Request $request, LocationRepository $locations, EntityManagerInterface $em, ?int $id = null): Response
    {
        $location = $id === null ? new Location() : ($locations->find($id) ?? throw $this->createNotFoundException());
        $this->checkToken($request, 'save-location-'.($id ?? 'new'));

        $values = [];
        foreach (['name', 'country', 'latitude', 'longitude'] as $field) {
            $values[$field] = trim($request->request->getString($field));
        }
        $country = mb_strtolower($values['country']) === 'polska' ? 'PL' : strtoupper($values['country']);
        $errors = [];
        if ($values['name'] === '' || mb_strlen($values['name']) > 120) {
            $errors['name'] = 'Podaj nazwę miejscowości (od 1 do 120 znaków).';
        }
        if (!preg_match('/^[A-Z]{2}$/D', $country)) {
            $errors['country'] = 'Wpisz dwuliterowy kod kraju, np. DE dla Niemiec lub PL dla Polski.';
        }
        foreach (['latitude' => 90, 'longitude' => 180] as $field => $limit) {
            $values[$field] = str_replace(',', '.', $values[$field]);
            if (!is_numeric($values[$field]) || abs((float) $values[$field]) > $limit) {
                $label = $field === 'latitude' ? 'Szerokość' : 'Długość';
                $errors[$field] = sprintf('%s geograficzna musi być liczbą z zakresu od -%d do %d.', $label, $limit, $limit);
            }
        }
        if ($errors) {
            return $this->locationForm($location, $values, $errors);
        }

        $location->setName($values['name'])->setCountry($country)
            ->setCoordinates((float) $values['latitude'], (float) $values['longitude']);
        $em->persist($location);
        $em->flush();

        return $this->redirectToRoute('admin', [], Response::HTTP_SEE_OTHER);
    }

    #[Route('/admin/miejscowosci/{id}/usun', name: 'admin_location_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function delete(int $id, Request $request, LocationRepository $locations): Response
    {
        $this->checkToken($request, 'delete-location-'.$id);
        if (!$locations->deleteIfUnused($id) && $locations->find($id)) {
            $this->addFlash('error', 'Ta miejscowość ma przypisane stacje. Przed usunięciem przenieś lub usuń jej stacje.');
        }

        return $this->redirectToRoute('admin', [], Response::HTTP_SEE_OTHER);
    }

    private function locationForm(Location $location, ?array $values = null, array $errors = []): Response
    {
        return $this->render('admin/index.html.twig', [
            'location' => $location,
            'values' => $values ?? $location,
            'errors' => $errors,
        ], new Response(status: $errors ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    private function checkToken(Request $request, string $key): void
    {
        if (!$this->isCsrfTokenValid($key, $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Formularz wygasł. Odśwież stronę i spróbuj ponownie.');
        }
    }
}
