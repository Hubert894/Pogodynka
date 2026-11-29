# Pogodynka

Aplikacja pogodowa na Symfony (Twig + SQLite).  
Kod jest w folderze `Pogodynka/`.

## Jak odpalić

PHP 8.2+ (z `pdo_sqlite`), Composer, Git.

```powershell
cd Pogodynka\Pogodynka

composer install

php bin\console doctrine:schema:update --force
php bin\console app:load-demo-data

php -S localhost:8000 -t public
```

Strona: http://localhost:8000

Na Linuxie/Macu używaj `/` zamiast `\`, np. `php bin/console ...`.

`composer install` ściąga `vendor/`.  
`schema:update` robi tabele w lokalnej bazie (`var/data_dev.db` — nie wrzucamy do gita).  
`load-demo-data` wrzuca miasta (Szczecin, Warszawa, Kraków) i admina — odpalać jak baza pusta.  
Jak miasta już są, tę komendę możesz pominąć.

## Co jest w projekcie

- `/` — strona główna  
- wyszukiwanie miast z bazy (np. `War`, `Sz`)  
- `/api/locations?q=War` — API  
- `/admin` — na razie załączka pod CRUD  

Admin (bez logowania na razie): `admin@pogodynka.local` / `admin123`  

Prognoza na ekranie na razie na sztywno w szablonie. Z bazy działa na razie wyszukiwanie miast.
