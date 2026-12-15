<?php

namespace App\Controller\Api;

use App\Entity\Forecast;
use App\Entity\Location;
use App\Entity\Station;
use App\Repository\ForecastRepository;
use App\Repository\LocationRepository;
use App\Repository\StationRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class ForecastController extends AbstractController
{
    private const DAY_NAMES = [
        1 => 'Poniedziałek',
        2 => 'Wtorek',
        3 => 'Środa',
        4 => 'Czwartek',
        5 => 'Piątek',
        6 => 'Sobota',
        7 => 'Niedziela',
    ];

    private const MONTH_NAMES = [
        1 => 'stycznia', 2 => 'lutego', 3 => 'marca', 4 => 'kwietnia',
        5 => 'maja', 6 => 'czerwca', 7 => 'lipca', 8 => 'sierpnia',
        9 => 'września', 10 => 'października', 11 => 'listopada', 12 => 'grudnia',
    ];

    #[Route('/api/forecast', name: 'api_forecast', methods: ['GET'])]
    public function show(
        Request $request,
        LocationRepository $locations,
        ForecastRepository $forecasts,
        StationRepository $stations,
    ): JsonResponse {
        $stationId = $request->query->getInt('station');
        $station = $stationId > 0 ? $stations->find($stationId) : null;
        if ($stationId > 0 && !$station instanceof Station) {
            return $this->json(['error' => 'Stacja nie istnieje.'], Response::HTTP_NOT_FOUND);
        }

        $location = $station instanceof Station
            ? $station->getLocation()
            : $this->resolveLocation($request, $locations);
        if ($location === null) {
            return $this->json(['error' => 'Miejscowość nie istnieje.'], Response::HTTP_NOT_FOUND);
        }

        $from = $this->parseDate($request->query->getString('from'), false);
        $to = $this->parseDate($request->query->getString('to'), true);

        /** @var Forecast[] $items */
        $items = $station instanceof Station
            ? $forecasts->findForStation($station, $from, $to)
            : $forecasts->findForLocation($location, $from, $to);
        $hourly = [];
        foreach ($items as $forecast) {
            $hourly[] = $this->serializeHour($forecast);
        }

        $daily = $this->buildDaily($items);
        $current = $hourly[0] ?? null;
        if ($hourly !== []) {
            $mid = null;
            foreach ($items as $forecast) {
                if ((int) $forecast->getObservedAt()->format('H') === 12) {
                    $mid = $forecast;
                    break;
                }
            }
            if ($mid !== null) {
                $current = $this->serializeHour($mid);
            }
        }

        $dayKey = $current['observedAt'] ?? null;
        $dayTemps = [];
        if ($dayKey !== null) {
            $day = (new \DateTimeImmutable($dayKey))->format('Y-m-d');
            foreach ($items as $forecast) {
                if ($forecast->getObservedAt()->format('Y-m-d') === $day) {
                    $dayTemps[] = $forecast->getTemperature();
                }
            }
        }
        if ($dayTemps === [] && $daily !== []) {
            $dayTemps = [$daily[0]['min'], $daily[0]['max']];
        }

        return $this->json([
            'location' => [
                'id' => $location->getId(),
                'name' => $location->getName(),
                'country' => $location->getCountry(),
            ],
            'station' => $station instanceof Station ? [
                'id' => $station->getId(),
                'name' => $station->getName(),
                'code' => $station->getCode(),
            ] : null,
            'current' => $current,
            'dateLabel' => $current
                ? $this->formatDateLabel(new \DateTimeImmutable($current['observedAt']))
                : null,
            'min' => $dayTemps === [] ? null : min($dayTemps),
            'max' => $dayTemps === [] ? null : max($dayTemps),
            'hourly' => $hourly,
            'daily' => $daily,
            'conditions' => $current ? [
                'time' => $current['time'],
                'humidity' => $current['humidity'],
                'pressure' => $current['pressure'],
                'precipProb' => $current['precipProb'],
            ] : null,
        ]);
    }

    private function resolveLocation(Request $request, LocationRepository $locations): ?Location
    {
        $id = $request->query->getInt('location');
        if ($id > 0) {
            return $locations->find($id);
        }

        $q = trim($request->query->getString('q'));
        if ($q === '') {
            return null;
        }

        return $locations->findOneByName($q) ?? ($locations->searchByName($q, 1)[0] ?? null);
    }

    private function parseDate(string $value, bool $endOfDay): ?\DateTimeImmutable
    {
        if ($value === '') {
            return null;
        }

        try {
            $date = new \DateTimeImmutable($value);
        } catch (\Exception) {
            return null;
        }

        return $endOfDay ? $date->setTime(23, 59, 59) : $date->setTime(0, 0, 0);
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeHour(Forecast $forecast): array
    {
        $at = $forecast->getObservedAt();

        return [
            'id' => $forecast->getId(),
            'observedAt' => $at->format('c'),
            'time' => $at->format('H:i'),
            'temperature' => $forecast->getTemperature(),
            'feelsLike' => $forecast->getFeelsLike(),
            'description' => $forecast->getDescription(),
            'weatherCode' => $forecast->getWeatherCode() ?? $this->guessCode($forecast),
            'humidity' => $forecast->getHumidity(),
            'pressure' => $forecast->getPressure(),
            'precipProb' => $forecast->getPrecipProb(),
            'icon' => $this->iconFor($forecast),
        ];
    }

    /**
     * @param Forecast[] $items
     *
     * @return list<array<string, mixed>>
     */
    private function buildDaily(array $items): array
    {
        $groups = [];
        foreach ($items as $forecast) {
            $key = $forecast->getObservedAt()->format('Y-m-d');
            $groups[$key][] = $forecast;
        }

        $daily = [];
        foreach ($groups as $day => $dayItems) {
            $temps = array_map(static fn (Forecast $f) => $f->getTemperature(), $dayItems);
            $sample = $dayItems[0];
            foreach ($dayItems as $forecast) {
                if ((int) $forecast->getObservedAt()->format('H') === 12) {
                    $sample = $forecast;
                    break;
                }
            }

            $date = new \DateTimeImmutable($day.' 12:00:00');
            $daily[] = [
                'date' => $day,
                'dayName' => self::DAY_NAMES[(int) $date->format('N')],
                'min' => min($temps),
                'max' => max($temps),
                'description' => $sample->getDescription(),
                'weatherCode' => $sample->getWeatherCode() ?? $this->guessCode($sample),
                'icon' => $this->iconFor($sample),
                'humidity' => $sample->getHumidity(),
                'pressure' => $sample->getPressure(),
                'precipProb' => $sample->getPrecipProb(),
            ];
        }

        return $daily;
    }

    private function guessCode(Forecast $forecast): string
    {
        $precip = $forecast->getPrecipProb() ?? 0;
        if ($precip >= 35) {
            return 'rain';
        }
        if ($precip >= 20) {
            return 'cloud';
        }
        if ($precip <= 10) {
            return 'sun';
        }

        return 'suncloud';
    }

    private function iconFor(Forecast $forecast): string
    {
        $code = $forecast->getWeatherCode() ?? $this->guessCode($forecast);

        return match ($code) {
            'sun' => '/images/wx-sun.svg',
            'cloud' => '/images/wx-cloud.png',
            'rain' => '/images/wx-rain.png',
            default => '/images/wx-suncloud.png',
        };
    }

    private function formatDateLabel(\DateTimeImmutable $date): string
    {
        $day = mb_strtoupper(self::DAY_NAMES[(int) $date->format('N')]);
        $month = mb_strtoupper(self::MONTH_NAMES[(int) $date->format('n')]);

        return sprintf('%s / %d %s %d', $day, (int) $date->format('j'), $month, (int) $date->format('Y'));
    }
}
