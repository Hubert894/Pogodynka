<?php

namespace App\Command;

use App\Entity\Forecast;
use App\Entity\Location;
use App\Entity\Station;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'app:load-demo-data')]
class LoadDemoDataCommand extends Command
{
    public function __construct(private EntityManagerInterface $em)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        if ($this->em->getRepository(Location::class)->count([]) > 0) {
            $output->writeln('Dane demo już są w bazie.');

            return Command::SUCCESS;
        }

        $szczecin = (new Location())->setName('Szczecin')->setCountry('PL')->setCoordinates(53.43, 14.55);
        $warszawa = (new Location())->setName('Warszawa')->setCountry('PL')->setCoordinates(52.23, 21.01);
        $krakow = (new Location())->setName('Kraków')->setCountry('PL')->setCoordinates(50.06, 19.94);

        $stSzc = (new Station())->setName('Szczecin centrum')->setCode('SZC-01')->setLocation($szczecin);
        $stWaw = (new Station())->setName('Warszawa centrum')->setCode('WAW-01')->setLocation($warszawa);
        $stKrk = (new Station())->setName('Kraków centrum')->setCode('KRK-01')->setLocation($krakow);

        $this->em->persist($szczecin);
        $this->em->persist($warszawa);
        $this->em->persist($krakow);
        $this->em->persist($stSzc);
        $this->em->persist($stWaw);
        $this->em->persist($stKrk);

        $this->addForecasts($stSzc, [
            '2026-11-24' => [6, 8, 9, 6, 4],
            '2026-11-25' => [5, 7, 8, 5, 3],
            '2026-11-26' => [6, 9, 10, 7, 5],
            '2026-11-27' => [4, 6, 7, 5, 3],
            '2026-11-28' => [3, 5, 6, 4, 2],
        ]);
        $this->addForecasts($stWaw, [
            '2026-11-24' => [5, 7, 8, 5, 3],
            '2026-11-25' => [4, 6, 7, 4, 2],
            '2026-11-26' => [5, 8, 9, 6, 4],
            '2026-11-27' => [3, 5, 6, 4, 2],
            '2026-11-28' => [2, 4, 5, 3, 1],
        ]);
        $this->addForecasts($stKrk, [
            '2026-11-24' => [4, 6, 7, 4, 2],
            '2026-11-25' => [3, 5, 6, 3, 1],
            '2026-11-26' => [4, 7, 8, 5, 3],
            '2026-11-27' => [2, 4, 5, 3, 1],
            '2026-11-28' => [1, 3, 4, 2, 0],
        ]);

        $admin = (new User())
            ->setEmail('admin@pogodynka.pl')
            ->setRoles(['ROLE_ADMIN'])
            ->setPassword('admin123');
        $this->em->persist($admin);

        $this->em->flush();
        $output->writeln('OK - 3 miasta, admin@pogodynka.pl / admin123');

        return Command::SUCCESS;
    }

    /**
     * @param array<string, list<int|float>> $byDay
     */
    private function addForecasts(Station $station, array $byDay): void
    {
        $dayIndex = 0;
        foreach ($byDay as $day => $temps) {
            $start = new \DateTimeImmutable($day.' 09:00:00');

            foreach ($temps as $i => $temp) {
                $precip = min(90, 8 + ($i * 5) + ($dayIndex * 6));
                $code = $precip >= 35 ? 'rain' : ($precip >= 20 ? 'cloud' : ($i === 2 ? 'sun' : 'suncloud'));
                $hour = $start->modify('+'.($i * 3).' hours');

                $forecast = (new Forecast())
                    ->setStation($station)
                    ->setObservedAt($hour)
                    ->setTemperature((float) $temp)
                    ->setFeelsLike((float) $temp - 2)
                    ->setDescription($code === 'rain' ? 'Opady deszczu' : ($code === 'sun' ? 'Słonecznie' : 'Częściowe zachmurzenie'))
                    ->setWeatherCode($code)
                    ->setPrecipProb($precip)
                    ->setHumidity(min(95, 55 + ($i * 4) + ($dayIndex * 5)))
                    ->setPressure(1010 + $i - $dayIndex)
                    ->setSource('manual');

                $this->em->persist($forecast);
            }

            ++$dayIndex;
        }
    }
}
