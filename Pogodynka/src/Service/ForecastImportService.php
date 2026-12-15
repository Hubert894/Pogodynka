<?php

namespace App\Service;

use App\Entity\Forecast;
use App\Entity\Station;
use App\Repository\ForecastRepository;
use App\Repository\StationRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class ForecastImportService
{
    private const MAX_FILE_SIZE = 5_000_000;
    private const MAX_ROWS = 1000;

    private const HEADERS = [
        'station_code' => ['station_code', 'kod_stacji', 'kod', 'station'],
        'observed_at' => ['observed_at', 'data', 'data_godzina', 'data_i_godzina', 'date_time', 'datetime', 'timestamp', 'godzina'],
        'temperature' => ['temperature', 'temperatura'],
        'feels_like' => ['feels_like', 'temperatura_odczuwalna', 'odczuwalna'],
        'description' => ['description', 'opis'],
        'weather_code' => ['weather_code', 'kod_pogody'],
        'humidity' => ['humidity', 'wilgotnosc'],
        'pressure' => ['pressure', 'cisnienie'],
        'precip_prob' => ['precip_prob', 'szansa_opadow', 'opady'],
        'source' => ['source', 'zrodlo'],
    ];

    public function preview(
        UploadedFile $file,
        StationRepository $stations,
        ForecastRepository $forecasts,
    ): array {
        if (!$file->isValid()) {
            throw new ForecastImportException('Nie udało się przesłać pliku. Wybierz go ponownie.');
        }
        if (($file->getSize() ?? 0) > self::MAX_FILE_SIZE) {
            throw new ForecastImportException('Plik jest za duży. Maksymalny rozmiar to 5 MB.');
        }

        $extension = strtolower($file->getClientOriginalExtension());
        if (!in_array($extension, ['csv', 'xlsx'], true)) {
            throw new ForecastImportException('Nieobsługiwany format. Wybierz plik .csv lub .xlsx.');
        }

        $table = $extension === 'csv'
            ? $this->readCsv($file->getPathname())
            : $this->readXlsx($file->getPathname());
        if ($table === []) {
            throw new ForecastImportException('Plik nie zawiera wierszy do importu.');
        }
        while ($table !== []) {
            $firstRow = $table[0];
            unset($firstRow['__row_number']);
            if (!$this->isEmptyRow($firstRow)) {
                break;
            }
            array_shift($table);
        }
        if ($table === []) {
            throw new ForecastImportException('Plik nie zawiera wierszy do importu.');
        }

        $headerRow = array_shift($table);
        unset($headerRow['__row_number']);
        $headers = $this->mapHeaders($headerRow);
        $missing = array_diff(['station_code', 'observed_at', 'temperature'], array_keys($headers));
        if ($missing !== []) {
            throw new ForecastImportException('Brakuje wymaganych kolumn: kod stacji, data i temperatura.');
        }
        if (count($table) > self::MAX_ROWS) {
            throw new ForecastImportException('Plik może zawierać maksymalnie 1000 wierszy danych.');
        }

        $stationsByCode = [];
        foreach ($stations->findAll() as $station) {
            $stationsByCode[mb_strtolower($station->getCode())][] = $station;
        }
        $forecastByKey = [];
        foreach ($forecasts->findForAdmin() as $forecast) {
            $forecastByKey[$this->key($forecast->getStation(), $forecast->getObservedAt())] = $forecast;
        }

        $rows = [];
        $seen = [];
        foreach ($table as $index => $cells) {
            $number = (int) ($cells['__row_number'] ?? $index + 2);
            unset($cells['__row_number']);
            if ($this->isEmptyRow($cells)) {
                continue;
            }

            $data = [];
            foreach ($headers as $key => $column) {
                $data[$key] = trim((string) ($cells[$column] ?? ''));
            }
            $errors = [];
            $matchingStations = $stationsByCode[mb_strtolower($data['station_code'] ?? '')] ?? [];
            $station = count($matchingStations) === 1 ? $matchingStations[0] : null;
            if ($matchingStations === []) {
                $errors[] = sprintf('Kod stacji „%s” nie istnieje.', $data['station_code'] ?? '');
            } elseif (count($matchingStations) > 1) {
                $errors[] = sprintf('Kod stacji „%s” nie jest unikalny.', $data['station_code']);
            }

            $date = $this->parseDate($data['observed_at'] ?? '');
            if (!$date instanceof \DateTimeImmutable
                || (int) $date->format('i') !== 0
                || (int) $date->format('s') !== 0
                || (int) $date->format('G') % 3 !== 0
            ) {
                $errors[] = 'Data musi wskazywać pełną godzinę początku slotu co 3 godziny (00:00, 03:00, 06:00 itd.).';
            }

            $temperature = $this->parseNumber($data['temperature'] ?? '');
            if ($temperature === null) {
                $errors[] = 'Podaj prawidłową temperaturę.';
            }

            $feelsLike = $this->optionalNumber($data['feels_like'] ?? '', 'temperatury odczuwalnej', $errors);
            foreach (['humidity' => [0, 100, 'Wilgotność'], 'pressure' => [1, 2000, 'Ciśnienie'], 'precip_prob' => [0, 100, 'Szansa opadów']] as $field => [$min, $max, $label]) {
                $value = $data[$field] ?? '';
                if ($value !== '' && (!ctype_digit($value) || (int) $value < $min || (int) $value > $max)) {
                    $errors[] = sprintf('%s musi być liczbą całkowitą z zakresu %d–%d.', $label, $min, $max);
                }
            }
            foreach (['description' => 'Opis', 'weather_code' => 'Kod pogody', 'source' => 'Źródło'] as $field => $label) {
                if (mb_strlen($data[$field] ?? '') > 255) {
                    $errors[] = sprintf('%s nie może przekraczać 255 znaków.', $label);
                }
            }

            $existing = null;
            if ($station instanceof Station && $date instanceof \DateTimeImmutable) {
                $key = $this->key($station, $date);
                if (isset($seen[$key])) {
                    $errors[] = sprintf('Powtórzony slot w wierszu %d.', $seen[$key]);
                } elseif ($errors === []) {
                    $seen[$key] = $number;
                    $existing = $forecastByKey[$key] ?? null;
                }
            }

            $rows[] = [
                'number' => $number,
                'data' => $data,
                'errors' => $errors,
                'station_id' => $station?->getId(),
                'date' => $date?->format(\DateTimeInterface::ATOM),
                'temperature' => $temperature,
                'feels_like' => $feelsLike ?? $temperature,
                'action' => $existing instanceof Forecast ? 'update' : 'add',
            ];
        }

        if ($rows === []) {
            throw new ForecastImportException('Plik nie zawiera żadnych niepustych wierszy danych.');
        }

        $validRows = array_filter($rows, static fn (array $row): bool => $row['errors'] === []);

        return [
            'filename' => $file->getClientOriginalName(),
            'rows' => $rows,
            'created_at' => (new \DateTimeImmutable())->format('d.m.Y H:i'),
            'valid_count' => count($validRows),
            'add_count' => count(array_filter($validRows, static fn (array $row): bool => $row['action'] === 'add')),
            'update_count' => count(array_filter($validRows, static fn (array $row): bool => $row['action'] === 'update')),
            'error_count' => count($rows) - count($validRows),
        ];
    }

    public function import(array $rows, StationRepository $stations, ForecastRepository $forecasts, EntityManagerInterface $em): array
    {
        $added = 0;
        $updated = 0;
        foreach ($rows as $row) {
            if (($row['errors'] ?? []) !== []) {
                continue;
            }

            $station = $stations->find($row['station_id']);
            if (!$station instanceof Station) {
                throw new ForecastImportException(sprintf('Stacja z wiersza %d nie jest już dostępna. Wczytaj plik ponownie.', $row['number']));
            }
            $date = new \DateTimeImmutable($row['date']);
            $forecast = $forecasts->findOneBy(['station' => $station, 'observedAt' => $date]);
            if ($forecast === null) {
                $forecast = new Forecast();
                ++$added;
            } else {
                ++$updated;
            }
            $data = $row['data'];
            $forecast->setStation($station)
                ->setObservedAt($date)
                ->setTemperature((float) $row['temperature'])
                ->setFeelsLike((float) $row['feels_like'])
                ->setDescription(($data['description'] ?? '') === '' ? null : $data['description'])
                ->setWeatherCode(($data['weather_code'] ?? '') === '' ? null : $data['weather_code'])
                ->setHumidity(($data['humidity'] ?? '') === '' ? null : (int) $data['humidity'])
                ->setPressure(($data['pressure'] ?? '') === '' ? null : (int) $data['pressure'])
                ->setPrecipProb(($data['precip_prob'] ?? '') === '' ? null : (int) $data['precip_prob'])
                ->setSource(($data['source'] ?? '') === '' ? null : $data['source']);
            $em->persist($forecast);
        }

        $em->flush();

        return ['added' => $added, 'updated' => $updated];
    }

    private function readCsv(string $path): array
    {
        $handle = fopen($path, 'rb');
        if ($handle === false) {
            throw new ForecastImportException('Nie można odczytać pliku CSV.');
        }

        try {
            $first = fgets($handle);
            if ($first === false) {
                return [];
            }
            $first = preg_replace('/^\xEF\xBB\xBF/', '', $first);
            $delimiter = ',';
            foreach ([";", "\t", ','] as $candidate) {
                if (substr_count($first, $candidate) > substr_count($first, $delimiter)) {
                    $delimiter = $candidate;
                }
            }
            rewind($handle);
            $result = [];
            while (($row = fgetcsv($handle, null, $delimiter, '"', '')) !== false) {
                if ($result === []) {
                    $row[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) ($row[0] ?? ''));
                }
                $row['__row_number'] = count($result) + 1;
                $result[] = $row;
                if (count($result) > self::MAX_ROWS + 1) {
                    break;
                }
            }

            return $result;
        } finally {
            fclose($handle);
        }
    }

    private function readXlsx(string $path): array
    {
        $contents = file_get_contents($path);
        if ($contents === false || strlen($contents) > self::MAX_FILE_SIZE) {
            throw new ForecastImportException('Nie można odczytać pliku XLSX lub plik jest za duży.');
        }
        $entries = $this->unzip($contents);
        $workbook = $this->xml($entries['xl/workbook.xml'] ?? null);
        $relationships = $this->xml($entries['xl/_rels/workbook.xml.rels'] ?? null);
        if (!$workbook instanceof \DOMDocument || !$relationships instanceof \DOMDocument) {
            throw new ForecastImportException('Plik XLSX jest nieprawidłowy lub nie zawiera skoroszytu.');
        }

        $sheet = $workbook->getElementsByTagName('sheet')->item(0);
        $relationshipId = $sheet?->getAttribute('r:id');
        $target = null;
        foreach ($relationships->getElementsByTagName('Relationship') as $relationship) {
            if ($relationship->getAttribute('Id') === $relationshipId) {
                $target = $relationship->getAttribute('Target');
                break;
            }
        }
        if ($target === null || $target === '') {
            throw new ForecastImportException('Plik XLSX nie zawiera arkusza do odczytu.');
        }
        $sheetPath = $this->resolveZipPath('xl', $target);
        $sheetXml = $this->xml($entries[$sheetPath] ?? null);
        if (!$sheetXml instanceof \DOMDocument) {
            throw new ForecastImportException('Nie można odczytać arkusza w pliku XLSX.');
        }

        $sharedStrings = [];
        $sharedXml = $this->xml($entries['xl/sharedStrings.xml'] ?? null);
        if ($sharedXml instanceof \DOMDocument) {
            foreach ($sharedXml->getElementsByTagName('si') as $item) {
                $sharedStrings[] = $item->textContent;
            }
        }

        $result = [];
        foreach ($sheetXml->getElementsByTagName('row') as $row) {
            $values = [];
            foreach ($row->getElementsByTagName('c') as $cell) {
                if ($cell->parentNode !== $row) {
                    continue;
                }
                preg_match('/^([A-Z]+)/', $cell->getAttribute('r'), $match);
                if (!isset($match[1])) {
                    continue;
                }
                $column = $this->columnIndex($match[1]);
                $valueNode = $cell->getElementsByTagName('v')->item(0);
                $value = $valueNode?->textContent ?? '';
                if ($cell->getAttribute('t') === 's') {
                    $value = $sharedStrings[(int) $value] ?? '';
                } elseif ($cell->getAttribute('t') === 'inlineStr') {
                    $value = $cell->textContent;
                }
                $values[$column] = $value;
            }
            if ($values !== []) {
                $values['__row_number'] = (int) $row->getAttribute('r');
                ksort($values);
                $result[] = $values;
            }
            if (count($result) > self::MAX_ROWS + 1) {
                break;
            }
        }

        return $result;
    }

    private function unzip(string $contents): array
    {
        $eocd = strrpos($contents, "PK\x05\x06");
        if ($eocd === false || strlen($contents) - $eocd < 22) {
            throw new ForecastImportException('Plik XLSX jest uszkodzony.');
        }
        $entryCount = unpack('vcount', substr($contents, $eocd + 10, 2))['count'];
        $offset = unpack('Voffset', substr($contents, $eocd + 16, 4))['offset'];
        $entries = [];
        $totalSize = 0;
        for ($i = 0; $i < $entryCount; ++$i) {
            if ($offset < 0 || $offset + 46 > strlen($contents) || substr($contents, $offset, 4) !== "PK\x01\x02") {
                throw new ForecastImportException('Plik XLSX zawiera nieprawidłowy katalog ZIP.');
            }
            $header = unpack('vflags/vmethod/x4/Vcrc/Vcompressed/Vuncompressed/vname/vextra/vcomment/x8/Vlocal', substr($contents, $offset + 8, 38));
            $name = substr($contents, $offset + 46, $header['name']);
            if ($header['local'] + 30 > strlen($contents)) {
                throw new ForecastImportException('Plik XLSX zawiera nieprawidłowe dane ZIP.');
            }
            $dataOffset = $header['local'] + 30;
            $localName = unpack('vlength', substr($contents, $header['local'] + 26, 2))['length'];
            $localExtra = unpack('vlength', substr($contents, $header['local'] + 28, 2))['length'];
            $data = substr($contents, $dataOffset + $localName + $localExtra, $header['compressed']);
            if (($header['flags'] & 1) !== 0 || $header['uncompressed'] > 20_000_000
                || $dataOffset + $localName + $localExtra + $header['compressed'] > strlen($contents)
            ) {
                throw new ForecastImportException('Plik XLSX jest zaszyfrowany lub zawiera zbyt duże dane.');
            }
            $decoded = match ($header['method']) {
                0 => $data,
                8 => gzinflate($data, 20_000_000),
                default => false,
            };
            if ($decoded === false || strlen($decoded) !== $header['uncompressed']) {
                throw new ForecastImportException('Nie można rozpakować zawartości pliku XLSX.');
            }
            $entries[$name] = $decoded;
            $totalSize += strlen($decoded);
            if ($totalSize > 30_000_000) {
                throw new ForecastImportException('Plik XLSX zawiera zbyt dużo danych do odczytu.');
            }
            $offset += 46 + $header['name'] + $header['extra'] + $header['comment'];
        }

        return $entries;
    }

    private function xml(?string $contents): ?\DOMDocument
    {
        if ($contents === null) {
            return null;
        }
        $document = new \DOMDocument();
        if (!$document->loadXML($contents, LIBXML_NONET | LIBXML_NOBLANKS)) {
            return null;
        }

        return $document;
    }

    private function resolveZipPath(string $base, string $target): string
    {
        $path = str_starts_with($target, '/') ? ltrim($target, '/') : $base.'/'.$target;
        $parts = [];
        foreach (explode('/', $path) as $part) {
            if ($part === '..') {
                array_pop($parts);
            } elseif ($part !== '' && $part !== '.') {
                $parts[] = $part;
            }
        }

        return implode('/', $parts);
    }

    private function mapHeaders(array $headers): array
    {
        $mapped = [];
        foreach ($headers as $index => $header) {
            $normalized = strtolower(iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', trim((string) $header)) ?: '');
            $normalized = trim((string) preg_replace('/[^a-z0-9]+/', '_', $normalized), '_');
            foreach (self::HEADERS as $field => $aliases) {
                if (in_array($normalized, $aliases, true)) {
                    if (isset($mapped[$field])) {
                        throw new ForecastImportException(sprintf('Kolumna „%s” występuje w pliku więcej niż raz.', $field));
                    }
                    $mapped[$field] = $index;
                    break;
                }
            }
        }

        return $mapped;
    }

    private function parseDate(string $value): ?\DateTimeImmutable
    {
        if (is_numeric($value) && (float) $value > 20_000 && (float) $value < 80_000) {
            $seconds = (int) round(((float) $value - 25569) * 86400);

            return (new \DateTimeImmutable('@'.$seconds))->setTimezone(new \DateTimeZone(date_default_timezone_get()));
        }
        foreach (['!Y-m-d H:i', '!Y-m-d\TH:i', '!d.m.Y H:i', '!Y-m-d H:i:s', '!Y-m-d\TH:i:s'] as $format) {
            $date = \DateTimeImmutable::createFromFormat($format, $value);
            $errors = \DateTimeImmutable::getLastErrors();
            if ($date !== false && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))) {
                return $date;
            }
        }

        return null;
    }

    private function parseNumber(string $value): ?float
    {
        $value = str_replace(',', '.', $value);

        return $value !== '' && is_numeric($value) && is_finite((float) $value) ? (float) $value : null;
    }

    private function optionalNumber(string $value, string $label, array &$errors): ?float
    {
        if ($value === '') {
            return null;
        }
        $number = $this->parseNumber($value);
        if ($number === null) {
            $errors[] = sprintf('Podaj prawidłową wartość %s.', $label);
        }

        return $number;
    }

    private function key(Station $station, \DateTimeImmutable $date): string
    {
        return $station->getId().':'.$date->format('Y-m-d H:i:s');
    }

    private function isEmptyRow(array $row): bool
    {
        foreach ($row as $value) {
            if (trim((string) $value) !== '') {
                return false;
            }
        }

        return true;
    }

    private function columnIndex(string $letters): int
    {
        $index = 0;
        foreach (str_split($letters) as $letter) {
            $index = $index * 26 + ord($letter) - 64;
        }

        return $index - 1;
    }
}
