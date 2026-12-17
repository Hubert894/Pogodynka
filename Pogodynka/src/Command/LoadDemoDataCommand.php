<?php

namespace App\Command;

use App\Entity\DailyReview;
use App\Entity\Forecast;
use App\Entity\Location;
use App\Entity\Review;
use App\Entity\Station;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

#[AsCommand(name: 'app:load-demo-data', description: 'Uzupełnia dane przykładowe do testowania prognoz, opinii i panelu administratora.')]
final class LoadDemoDataCommand extends Command
{
    private const ADMIN_EMAIL = 'admin@pogodynka.local';
    private const CITIES = [
        ['Szczecin', 53.43, 14.55, 'SZC-01', 0],
        ['Warszawa', 52.23, 21.01, 'WAW-01', -1],
        ['Kraków', 50.06, 19.94, 'KRK-01', -2],
        ['Gdańsk', 54.35, 18.65, 'GDN-01', 1],
        ['Wrocław', 51.11, 17.04, 'WRO-01', 2],
    ];
    private const HOURS = [9 => 6, 12 => 8, 15 => 9, 18 => 6, 21 => 4];
    private const WEATHER = [
        ['suncloud', 'Częściowe zachmurzenie', 10, 70, 1018],
        ['sun', 'Słonecznie', 0, 55, 1024],
        ['cloud', 'Pochmurno', 30, 81, 1011],
        ['rain', 'Przelotny deszcz', 80, 90, 1004],
        ['cloud', 'Duże zachmurzenie', 40, 78, 1014],
    ];
    private const HOURLY_REVIEWS = [
        ['Temperatura zgadza się z moim termometrem.', 5],
        ['U mnie było trochę chłodniej.', 4],
        ['Zachmurzenie pojawiło się godzinę wcześniej.', 3],
        ['Prognoza opadów zupełnie się nie sprawdziła.', 1],
        ['Odczuwalna temperatura była sporo niższa.', 2],
    ];
    private const DAILY_REVIEWS = [
        ['Dzięki prognozie dobrze zaplanowaliśmy wycieczkę.', 5],
        ['Rano było chłodniej, ale po południu wszystko się zgadzało.', 4],
        ['Brakowało mi informacji o silnym wietrze.', 3],
        ['Deszcz zaskoczył nas podczas spaceru.', 2],
        ['Prognoza na cały dzień była bardzo dokładna.', 5],
    ];

    public function __construct(
        private EntityManagerInterface $em,
        private UserPasswordHasherInterface $passwordHasher,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $this->em->wrapInTransaction(function (): void {
            $this->loadAdmin();
            foreach (self::CITIES as $index => [$name, $latitude, $longitude, $code, $offset]) {
                $location = $this->location($name, $latitude, $longitude);
                $station = $this->station($location, $code, $name.' centrum');
                $this->loadForecasts($station, $index, $offset);
                if ($code === 'SZC-01') {
                    $this->station($location, 'SZC-02', 'Szczecin Dąbie');
                }
            }

            // Miejscowość bez stacji do testowania usuwania.
            $this->location('Toruń', 53.01, 18.61);
        });

        $output->writeln('<info>Uzupełniono dane demo na 24–28 listopada 2026.</info>');
        $output->writeln('Konto administratora: '.self::ADMIN_EMAIL);

        return Command::SUCCESS;
    }

    private function loadAdmin(): void
    {
        $admin = $this->em->getRepository(User::class)->findOneBy(['email' => self::ADMIN_EMAIL]);
        if ($admin) {
            if (!in_array('ROLE_ADMIN', $admin->getRoles(), true)) {
                throw new \RuntimeException('Adres konta demo jest zajęty przez użytkownika bez roli administratora.');
            }

            return;
        }

        $admin = (new User())->setEmail(self::ADMIN_EMAIL)->setRoles(['ROLE_ADMIN']);
        $admin->setPassword($this->passwordHasher->hashPassword($admin, 'admin123'));
        $this->em->persist($admin);
    }

    private function location(string $name, float $latitude, float $longitude): Location
    {
        $location = $this->em->getRepository(Location::class)->findOneBy(['name' => $name, 'country' => 'PL']);
        if (!$location) {
            $location = (new Location())->setName($name)->setCountry('PL')->setCoordinates($latitude, $longitude);
            $this->em->persist($location);
        }

        return $location;
    }

    private function station(Location $location, string $code, string $name): Station
    {
        $station = $this->em->getRepository(Station::class)->findOneBy(['code' => $code]);
        if (!$station) {
            $station = (new Station())->setLocation($location)->setCode($code)->setName($name);
            $this->em->persist($station);
        } elseif ($station->getLocation() !== $location) {
            throw new \RuntimeException(sprintf('Kod %s jest już przypisany do innej miejscowości.', $code));
        }

        return $station;
    }

    private function loadForecasts(Station $station, int $cityIndex, int $temperatureOffset): void
    {
        $start = new \DateTimeImmutable('2026-11-24');
        $forecasts = $this->em->getRepository(Forecast::class);
        foreach ([0, -1, 1, -2, -3] as $dayIndex => $dailyOffset) {
            $date = $start->modify("+$dayIndex days");
            $this->loadDailyReviews($station, $date, $cityIndex + $dayIndex);

            foreach (self::HOURS as $hour => $baseTemperature) {
                $time = $date->setTime($hour, 0);
                $forecast = $station->getId() ? $forecasts->findOneBy(['station' => $station, 'observedAt' => $time]) : null;
                if (!$forecast) {
                    $temperature = $baseTemperature + $temperatureOffset + $dailyOffset;
                    $forecast = (new Forecast())
                        ->setStation($station)
                        ->setObservedAt($time)
                        ->setTemperature($temperature)
                        ->setFeelsLike($temperature - 2);
                    $this->em->persist($forecast);
                }

                $weatherIndex = ($cityIndex + $dayIndex + ($hour >= 18 ? 1 : 0)) % count(self::WEATHER);
                [$code, $description, $rain, $humidity, $pressure] = self::WEATHER[$weatherIndex];
                $forecast->setDescription($forecast->getDescription() ?? $description)
                    ->setWeatherCode($forecast->getWeatherCode() ?? $code)
                    ->setPrecipProb($forecast->getPrecipProb() ?? $rain)
                    ->setHumidity($forecast->getHumidity() ?? $humidity)
                    ->setPressure($forecast->getPressure() ?? $pressure)
                    ->setSource($forecast->getSource() ?? 'Demo');

                $reviewIndex = ($cityIndex + $dayIndex + intdiv($hour, 3)) % count(self::HOURLY_REVIEWS);
                $this->loadHourlyReview($forecast, ...self::HOURLY_REVIEWS[$reviewIndex]);
                if ($hour === 12) {
                    $this->loadHourlyReview($forecast, 'Przydała mi się informacja o temperaturze odczuwalnej.', 5);
                }
            }
        }
    }

    private function loadHourlyReview(Forecast $forecast, string $content, int $rating): void
    {
        foreach ($forecast->getReviews() as $review) {
            if ($review->getContent() === $content) {
                return;
            }
        }

        $this->em->persist(new Review($forecast, $content, $rating));
    }

    private function loadDailyReviews(Station $station, \DateTimeImmutable $date, int $index): void
    {
        $repository = $this->em->getRepository(DailyReview::class);
        for ($i = 0; $i < 2; ++$i) {
            [$content, $rating] = self::DAILY_REVIEWS[($index + $i) % count(self::DAILY_REVIEWS)];
            $criteria = ['station' => $station, 'forecastDate' => $date, 'content' => $content];
            if (!$station->getId() || !$repository->findOneBy($criteria)) {
                $this->em->persist(new DailyReview($station, $date, $content, $rating));
            }
        }
    }
}
