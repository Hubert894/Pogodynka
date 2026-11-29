# Pogodynka

Aplikacja pogodowa   
Kod siedzi w `Pogodynka`

## Start

Potrzebne: PHP 8.2+ (`pdo_sqlite`), Composer, Git.

```powershell
cd Pogodynka\Pogodynka

composer install
php bin\console doctrine:schema:update --force
php bin\console app:load-demo-data
php -S localhost:8000 -t public
```

Potem: http://localhost:8000



## Co działa

Admin: `admin@pogodynka.local` / `admin123`
