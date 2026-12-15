<?php

namespace App\Controller;

use App\Entity\Forecast;
use App\Entity\Location;
use App\Entity\Station;
use App\Repository\ForecastRepository;
use App\Repository\LocationRepository;
use App\Repository\StationRepository;
use App\Service\ForecastImportException;
use App\Service\ForecastImportService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class AdminController extends AbstractController
{
    #[Route('/admin', name: 'admin', methods: ['GET'])]
    public function index(
        Request $request,
        LocationRepository $locations,
        ForecastRepository $forecasts,
        StationRepository $stations,
    ): Response
    {
        $section = $request->query->get('sekcja', 'miejscowosci');
        if ($section === 'prognozy') {
            $view = $request->query->get('widok');
            if ($view === 'dodaj') {
                return $this->forecastForm(new Forecast(), $stations->findBy([], ['name' => 'ASC']));
            }
            if ($view === 'edytuj') {
                $id = $request->query->getInt('prognoza');
                return $this->forecastForm(
                    $forecasts->find($id) ?? throw $this->createNotFoundException(),
                    $stations->findBy([], ['name' => 'ASC']),
                );
            }

            return $this->render('admin/index.html.twig', [
                'selected' => $section,
                'forecasts' => $forecasts->findForAdmin(),
            ]);
        }
        if ($section === 'stacje') {
            $view = $request->query->get('widok');
            if ($view === 'dodaj') {
                return $this->stationForm(new Station(), $locations->findBy([], ['name' => 'ASC']));
            }
            if ($view === 'edytuj') {
                $id = $request->query->getInt('stacja');

                return $this->stationForm(
                    $stations->find($id) ?? throw $this->createNotFoundException(),
                    $locations->findBy([], ['name' => 'ASC']),
                );
            }

            return $this->render('admin/index.html.twig', [
                'selected' => $section,
                'stations' => $stations->findForAdmin(),
            ]);
        }
        if ($section === 'import') {
            $session = $request->getSession();
            if ($request->query->getBoolean('nowy')) {
                $session->remove('forecast_import_preview');
                $session->remove('forecast_import_result');
            }
            $result = $session->get('forecast_import_result');
            $session->remove('forecast_import_result');

            return $this->render('admin/index.html.twig', [
                'selected' => $section,
                'stations' => $stations->findForAdmin(),
                'importPreview' => $session->get('forecast_import_preview'),
                'importResult' => $result,
            ]);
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

    #[Route('/admin/import/szablon', name: 'admin_import_template', methods: ['GET'])]
    public function importTemplate(): Response
    {
        $content = "station_code,observed_at,temperature,feels_like,description,weather_code,humidity,pressure,precip_prob,source\r\n";
        $response = new Response("\xEF\xBB\xBF".$content, Response::HTTP_OK, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
        $response->headers->set('Content-Disposition', 'attachment; filename="szablon_prognoz.csv"');

        return $response;
    }

    #[Route('/admin/import/podglad', name: 'admin_import_preview', methods: ['POST'])]
    public function previewImport(Request $request, ForecastImportService $imports, StationRepository $stations, ForecastRepository $forecasts): Response
    {
        $this->checkToken($request, 'forecast-import-preview');
        $request->getSession()->remove('forecast_import_preview');
        $request->getSession()->remove('forecast_import_result');
        $file = $request->files->get('import_file');
        if (!$file instanceof \Symfony\Component\HttpFoundation\File\UploadedFile) {
            $this->addFlash('error', 'Wybierz plik CSV lub XLSX do importu.');

            return $this->redirectToRoute('admin', ['sekcja' => 'import'], Response::HTTP_SEE_OTHER);
        }

        try {
            $request->getSession()->set('forecast_import_preview', $imports->preview($file, $stations, $forecasts));
        } catch (ForecastImportException $exception) {
            $this->addFlash('error', $exception->getMessage());
        }

        return $this->redirectToRoute('admin', ['sekcja' => 'import'], Response::HTTP_SEE_OTHER);
    }

    #[Route('/admin/import/zastosuj', name: 'admin_import_apply', methods: ['POST'])]
    public function applyImport(
        Request $request,
        ForecastImportService $imports,
        StationRepository $stations,
        ForecastRepository $forecasts,
        EntityManagerInterface $em,
    ): Response {
        $this->checkToken($request, 'forecast-import-apply');
        $session = $request->getSession();
        $preview = $session->get('forecast_import_preview');
        if (!is_array($preview) || !is_array($preview['rows'] ?? null)) {
            $this->addFlash('error', 'Podgląd importu wygasł. Wczytaj plik ponownie.');

            return $this->redirectToRoute('admin', ['sekcja' => 'import'], Response::HTTP_SEE_OTHER);
        }

        try {
            $counts = $imports->import($preview['rows'], $stations, $forecasts, $em);
            $session->set('forecast_import_result', [
                'filename' => $preview['filename'],
                'added' => $counts['added'],
                'updated' => $counts['updated'],
                'count' => $counts['added'] + $counts['updated'],
                'skipped' => $preview['error_count'],
            ]);
            $session->remove('forecast_import_preview');
        } catch (ForecastImportException $exception) {
            $this->addFlash('error', $exception->getMessage());
        }

        return $this->redirectToRoute('admin', ['sekcja' => 'import'], Response::HTTP_SEE_OTHER);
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

    #[Route('/admin/stacje', name: 'admin_station_create', methods: ['POST'])]
    #[Route('/admin/stacje/{id}', name: 'admin_station_update', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function saveStation(
        Request $request,
        StationRepository $stations,
        LocationRepository $locations,
        EntityManagerInterface $em,
        ?int $id = null,
    ): Response {
        $station = $id === null ? new Station() : ($stations->find($id) ?? throw $this->createNotFoundException());
        $this->checkToken($request, 'save-station-'.($id ?? 'new'));

        $values = [
            'name' => trim($request->request->getString('name')),
            'code' => trim($request->request->getString('code')),
            'location' => $request->request->getInt('location'),
        ];
        $location = $locations->find($values['location']);
        $errors = [];

        if ($values['name'] === '' || mb_strlen($values['name']) > 255) {
            $errors['name'] = 'Podaj nazwę stacji (od 1 do 255 znaków).';
        }
        if ($values['code'] === '' || mb_strlen($values['code']) > 255) {
            $errors['code'] = 'Podaj kod stacji (od 1 do 255 znaków).';
        }
        if (!$location instanceof Location) {
            $errors['location'] = 'Wybierz prawidłową miejscowość.';
        }

        if ($errors) {
            return $this->stationForm(
                $station,
                $locations->findBy([], ['name' => 'ASC']),
                $values,
                $errors,
            );
        }

        $station->setName($values['name'])->setCode($values['code'])->setLocation($location);
        $em->persist($station);
        $em->flush();

        return $this->redirectToRoute('admin', ['sekcja' => 'stacje'], Response::HTTP_SEE_OTHER);
    }

    #[Route('/admin/stacje/{id}/usun', name: 'admin_station_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function deleteStation(
        int $id,
        Request $request,
        StationRepository $stations,
    ): Response {
        $this->checkToken($request, 'delete-station-'.$id);
        if (!$stations->deleteIfUnused($id) && $stations->find($id)) {
            $this->addFlash('error', 'Ta stacja ma przypisane prognozy. Usuń najpierw jej prognozy, aby móc usunąć stację.');
        }

        return $this->redirectToRoute('admin', ['sekcja' => 'stacje'], Response::HTTP_SEE_OTHER);
    }

    #[Route('/admin/prognozy', name: 'admin_forecast_create', methods: ['POST'])]
    #[Route('/admin/prognozy/{id}', name: 'admin_forecast_update', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function saveForecast(
        Request $request,
        ForecastRepository $forecasts,
        StationRepository $stations,
        EntityManagerInterface $em,
    ): Response {
        $routeId = $request->attributes->get('id');
        $id = $routeId === null ? null : (int) $routeId;
        $forecast = $id === null ? new Forecast() : ($forecasts->find($id) ?? throw $this->createNotFoundException());
        $this->checkToken($request, 'save-forecast-'.($id ?? 'new'));

        $stationId = $request->request->getInt('station');
        $station = $stations->find($stationId);
        $slotValue = trim($request->request->getString('observedAt'));
        $temperatureValue = str_replace(',', '.', trim($request->request->getString('temperature')));
        $feelsLikeValue = str_replace(',', '.', trim($request->request->getString('feelsLike')));
        $descriptionValue = trim($request->request->getString('description'));
        $weatherCodeValue = trim($request->request->getString('weatherCode'));
        $humidityValue = trim($request->request->getString('humidity'));
        $pressureValue = trim($request->request->getString('pressure'));
        $precipProbValue = trim($request->request->getString('precipProb'));
        $sourceValue = trim($request->request->getString('source'));
        $values = [
            'station' => $stationId,
            'observedAt' => $slotValue,
            'temperature' => $temperatureValue,
            'feelsLike' => $feelsLikeValue,
            'description' => $descriptionValue,
            'weatherCode' => $weatherCodeValue,
            'humidity' => $humidityValue,
            'pressure' => $pressureValue,
            'precipProb' => $precipProbValue,
            'source' => $sourceValue,
        ];
        $errors = [];

        if (!$station instanceof Station) {
            $errors['station'] = 'Wybierz stację.';
        }

        $slot = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $slotValue);
        $slotErrors = \DateTimeImmutable::getLastErrors();
        if (
            $slot === false
            || ($slotErrors !== false && ($slotErrors['warning_count'] > 0 || $slotErrors['error_count'] > 0))
            || $slot->format('Y-m-d\TH:i') !== $slotValue
            || (int) $slot->format('i') !== 0
            || (int) $slot->format('G') % 3 !== 0
        ) {
            $errors['observedAt'] = 'Wybierz pełną godzinę będącą początkiem slotu co 3 godziny (00:00, 03:00, 06:00 itd.).';
        }

        if ($temperatureValue === '' || !is_numeric($temperatureValue) || !is_finite((float) $temperatureValue)) {
            $errors['temperature'] = 'Podaj prawidłową temperaturę.';
        }

        if ($feelsLikeValue !== '' && (!is_numeric($feelsLikeValue) || !is_finite((float) $feelsLikeValue))) {
            $errors['feelsLike'] = 'Podaj prawidłową temperaturę odczuwalną.';
        }

        foreach (['description' => $descriptionValue, 'weatherCode' => $weatherCodeValue, 'source' => $sourceValue] as $field => $value) {
            if (mb_strlen($value) > 255) {
                $errors[$field] = 'Wartość nie może przekraczać 255 znaków.';
            }
        }

        foreach (['humidity' => $humidityValue, 'precipProb' => $precipProbValue] as $field => $value) {
            if ($value !== '' && (!ctype_digit($value) || (int) $value > 100)) {
                $errors[$field] = 'Wartość musi być liczbą całkowitą z zakresu 0–100.';
            }
        }

        if ($pressureValue !== '' && (!ctype_digit($pressureValue) || (int) $pressureValue < 1 || (int) $pressureValue > 2000)) {
            $errors['pressure'] = 'Ciśnienie musi być liczbą całkowitą z zakresu 1–2000 hPa.';
        }

        if ($station instanceof Station && $slot instanceof \DateTimeImmutable) {
            $existing = $forecasts->findOneBy(['station' => $station, 'observedAt' => $slot]);
            if ($existing !== null && $existing->getId() !== $forecast->getId()) {
                $errors['observedAt'] = 'Prognoza dla tej stacji i slotu już istnieje.';
            }
        }

        if ($errors) {
            return $this->forecastForm(
                $forecast,
                $stations->findBy([], ['name' => 'ASC']),
                $values,
                $errors,
            );
        }

        $temperature = (float) $temperatureValue;
        $forecast->setStation($station)
            ->setObservedAt($slot)
            ->setTemperature($temperature)
            ->setFeelsLike($feelsLikeValue === '' ? $temperature : (float) $feelsLikeValue)
            ->setDescription($descriptionValue === '' ? null : $descriptionValue)
            ->setWeatherCode($weatherCodeValue === '' ? null : $weatherCodeValue)
            ->setHumidity($humidityValue === '' ? null : (int) $humidityValue)
            ->setPressure($pressureValue === '' ? null : (int) $pressureValue)
            ->setPrecipProb($precipProbValue === '' ? null : (int) $precipProbValue)
            ->setSource($sourceValue === '' ? null : $sourceValue);
        $em->persist($forecast);
        $em->flush();

        return $this->redirectToRoute('admin', ['sekcja' => 'prognozy'], Response::HTTP_SEE_OTHER);
    }

    #[Route('/admin/prognozy/{id}/usun', name: 'admin_forecast_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function deleteForecast(int $id, Request $request, ForecastRepository $forecasts, EntityManagerInterface $em): Response
    {
        $this->checkToken($request, 'delete-forecast-'.$id);
        $forecast = $forecasts->find($id) ?? throw $this->createNotFoundException();
        $em->remove($forecast);
        $em->flush();

        return $this->redirectToRoute('admin', ['sekcja' => 'prognozy'], Response::HTTP_SEE_OTHER);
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

    /**
     * @param Station[] $stations
     */
    private function forecastForm(Forecast $forecast, array $stations, ?array $values = null, array $errors = []): Response
    {
        return $this->render('admin/index.html.twig', [
            'selected' => 'prognozy',
            'forecast' => $forecast,
            'stations' => $stations,
            'values' => $values ?? [
                'station' => $forecast->getStation()?->getId(),
                'observedAt' => $forecast->getObservedAt()?->format('Y-m-d\TH:i'),
                'temperature' => $forecast->getTemperature(),
                'feelsLike' => $forecast->getFeelsLike(),
                'description' => $forecast->getDescription(),
                'weatherCode' => $forecast->getWeatherCode(),
                'humidity' => $forecast->getHumidity(),
                'pressure' => $forecast->getPressure(),
                'precipProb' => $forecast->getPrecipProb(),
                'source' => $forecast->getSource(),
            ],
            'errors' => $errors,
        ], new Response(status: $errors ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    /**
     * @param Location[] $locations
     */
    private function stationForm(Station $station, array $locations, ?array $values = null, array $errors = []): Response
    {
        return $this->render('admin/index.html.twig', [
            'selected' => 'stacje',
            'station' => $station,
            'locations' => $locations,
            'values' => $values ?? [
                'name' => $station->getName(),
                'code' => $station->getCode(),
                'location' => $station->getLocation()?->getId(),
            ],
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
