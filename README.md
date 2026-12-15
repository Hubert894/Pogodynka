# Pogodynka

Aplikacja pogodowa

## Przygotowanie aplikacji

Potrzebujesz PHP 8.2 lub nowszego z rozszerzeniem `pdo_sqlite`, Composera i Gita.

Otwórz PowerShell w głównym katalogu repozytorium, obok pliku `README.md`. Przejdź do katalogu aplikacji i zainstaluj zależności za pomocą Composera dołączonego do repozytorium.

```powershell
cd Pogodynka
php ..\composer.phar install
```

## Uzupełnianie bazy danych

W katalogu aplikacji utwórz lub zaktualizuj schemat bazy SQLite, a następnie wczytaj dane przykładowe.

```powershell
php bin/console doctrine:schema:update --force
php bin/console app:load-demo-data
```

Na pustej bazie skrypt tworzy 6 miejscowości, 6 stacji, 125 prognoz na 24–28 listopada 2026, 150 opinii godzinowych, 50 opinii dziennych i konto administratora.

Po testach CRUD możesz ponownie uruchomić `php bin/console app:load-demo-data`, aby uzupełnić brakujące rekordy. Usuwanie możesz przetestować na Toruniu, który nie ma przypisanej stacji, oraz na stacji Szczecin Dąbie, która nie ma prognoz.

## Uruchomienie i logowanie do panelu administratora

Uruchom serwer w katalogu aplikacji i pozostaw okno terminala otwarte.

```powershell
php -S localhost:8000 -t public
```

1. Otwórz [panel administratora](http://localhost:8000/admin). Aplikacja przekieruje Cię do [formularza logowania](http://localhost:8000/login).
2. Wpisz adres e-mail `admin@pogodynka.local` i hasło `admin123`.
3. Kliknij **Zaloguj się**. W panelu możesz zarządzać miejscowościami, stacjami i prognozami.

Jeśli konto administratora już istniało, użyj jego dotychczasowego hasła. Ponowne wczytanie danych zachowuje to hasło.

Prognozy i opinie znajdziesz na [stronie głównej](http://localhost:8000/).
