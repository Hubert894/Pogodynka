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

        $this->addForecasts($stSzc, [6, 8, 9, 6, 4]);
        $this->addForecasts($stWaw, [5, 7, 8, 5, 3]);
        $this->addForecasts($stKrk, [4, 6, 7, 4, 2]);

        $admin = (new User())
            ->setEmail('admin@pogodynka.local')
            ->setRoles(['ROLE_ADMIN'])
            ->setPassword('admin123');
        $this->em->persist($admin);

        $this->em->flush();
        $output->writeln('OK - 3 miasta, admin@pogodynka.local / admin123');

        return Command::SUCCESS;
    }

    private function addForecasts(Station $station, array $temps): void
    {
        $start = new \DateTimeImmutable('2026-11-24 09:00:00');

        foreach ($temps as $i => $temp) {
            $forecast = (new Forecast())
                ->setStation($station)
                ->setObservedAt($start->modify('+' . ($i * 3) . ' hours'))
                ->setTemperature((float) $temp)
                ->setFeelsLike((float) $temp - 2)
                ->setDescription('Częściowe zachmurzenie')
                ->setPrecipProb(10 + ($i * 5));

            $this->em->persist($forecast);
        }
    }
}
