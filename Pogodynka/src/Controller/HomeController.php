<?php

namespace App\Controller;

use App\Entity\DailyReview;
use App\Entity\Forecast;
use App\Entity\Review;
use App\Repository\ForecastRepository;
use App\Repository\LocationRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class HomeController extends AbstractController
{
    public function __construct(
        private ForecastRepository $forecasts,
        private EntityManagerInterface $em,
    ) {
    }

    #[Route('/', name: 'home', methods: ['GET'])]
    public function index(Request $request, LocationRepository $locations): Response
    {
        if ($request->query->has('location')) {
            $location = $locations->find($request->query->getInt('location')) ?? throw $this->createNotFoundException();
        } else {
            $location = $locations->findOneBy(['name' => 'Szczecin', 'country' => 'PL']) ?? $locations->findOneBy([]);
        }

        $forecast = $location ? $this->forecasts->findLatestForLocation($location) : null;
        if (!$forecast) {
            return $this->render('home/index.html.twig', ['location' => $location, 'forecast' => null]);
        }

        $days = $this->forecastDays($forecast);
        $firstDay = reset($days);

        return $this->showForecast($request, $firstDay['forecast'], $days);
    }

    #[Route('/prognoza/{id}', name: 'forecast', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    #[Route('/prognoza/{id}/dzien/{date}', name: 'daily_forecast', requirements: [
        'id' => '\d+',
        'date' => '\d{4}-\d{2}-\d{2}',
    ], methods: ['GET', 'POST'])]
    public function forecast(
        #[MapEntity(id: 'id')] Forecast $forecast,
        Request $request,
        ?string $date = null,
    ): Response {
        return $this->showForecast($request, $forecast, $this->forecastDays($forecast), $date);
    }

    private function showForecast(Request $request, Forecast $forecast, array $days, ?string $date = null): Response
    {
        $station = $forecast->getStation();
        if ($date !== null && !isset($days[$date])) {
            throw $this->createNotFoundException();
        }

        $day = $days[$date] ?? null;
        $tokenId = $day ? 'daily-review-'.$station->getId().'-'.$date : 'review-'.$forecast->getId();
        $reviewUrl = $day
            ? $this->generateUrl('daily_forecast', ['id' => $forecast->getId(), 'date' => $date])
            : $this->generateUrl('forecast', ['id' => $forecast->getId()]);
        $reviewUrl .= '#opinie';

        $content = trim(str_replace("\r\n", "\n", $request->request->getString('content')));
        $rating = $request->request->getString('rating');
        $errors = [];
        if ($request->isMethod('POST')) {
            $errors = $this->validateReview($tokenId, $request->request->getString('_token'), $content, $rating);
            if (!$errors) {
                $review = $day
                    ? new DailyReview($station, $day['date'], $content, (int) $rating)
                    : new Review($forecast, $content, (int) $rating);
                $this->em->persist($review);
                $this->em->flush();
                $this->addFlash($tokenId, 'Dziękujemy! Twoja opinia została dodana.');

                return $this->redirect($reviewUrl, Response::HTTP_SEE_OTHER);
            }
        }

        $reviews = $day
            ? $this->em->getRepository(DailyReview::class)->findBy(
                ['station' => $station, 'forecastDate' => $day['date']],
                ['createdAt' => 'DESC', 'id' => 'DESC'],
            )
            : $forecast->getReviews();

        return $this->render('home/index.html.twig', [
            'location' => $station->getLocation(),
            'forecast' => $forecast,
            'currentDay' => $days[$forecast->getObservedAt()->format('Y-m-d')],
            'days' => $days,
            'day' => $day,
            'reviews' => $reviews,
            'reviewUrl' => $reviewUrl,
            'tokenId' => $tokenId,
            'content' => $content,
            'rating' => $rating,
            'maxLength' => Review::MAX_LENGTH,
            'errors' => $errors,
        ], new Response(status: $errors ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    private function validateReview(string $tokenId, string $token, string $content, string $rating): array
    {
        $errors = [];
        if (!$this->isCsrfTokenValid($tokenId, $token)) {
            $errors['form'] = 'Formularz wygasł. Wyślij opinię ponownie.';
        }
        if (!preg_match('/\S/u', $content)) {
            $errors['content'] = 'Wpisz treść opinii.';
        } elseif (mb_strlen($content) > Review::MAX_LENGTH) {
            $errors['content'] = sprintf('Opinia może mieć maksymalnie %d znaków.', Review::MAX_LENGTH);
        }
        if (!in_array($rating, ['1', '2', '3', '4', '5'], true)) {
            $errors['rating'] = 'Wybierz ocenę od 1 do 5 gwiazdek.';
        }

        return $errors;
    }

    private function forecastDays(Forecast $selected): array
    {
        $weekdays = ['Poniedziałek', 'Wtorek', 'Środa', 'Czwartek', 'Piątek', 'Sobota', 'Niedziela'];
        $grouped = [];
        foreach ($this->forecasts->findAround($selected) as $hour) {
            $grouped[$hour->getObservedAt()->format('Y-m-d')][] = $hour;
        }

        $days = [];
        foreach (array_slice($grouped, -5, null, true) as $key => $hours) {
            $date = $hours[0]->getObservedAt()->setTime(0, 0);
            $temperatures = array_map(static fn (Forecast $hour) => $hour->getTemperature(), $hours);
            $representative = $hours[0];
            foreach ($hours as $hour) {
                if ($hour->getObservedAt()->format('H:i') === '12:00') {
                    $representative = $hour;
                    break;
                }
            }

            $days[$key] = [
                'date' => $date,
                'name' => $weekdays[(int) $date->format('N') - 1],
                'min' => min($temperatures),
                'max' => max($temperatures),
                'forecast' => $representative,
                'hours' => $hours,
            ];
        }

        return $days;
    }
}
