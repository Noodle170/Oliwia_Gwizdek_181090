# Lab 8

## Wersja projektu: v1.7

## Instrukcja uruchomienia lokalnego

### Krok 1: Instalacja zależności PHP
W katalogu `lab8` zainstaluj biblioteki PHPMailer oraz HTML Purifier za pomocą Composera:
```powershell
composer install
```

### Krok 2: Odtworzenie bazy danych i konta administratora
1. Utwórz bazę danych `moja_strona_kopia` z kodowaniem `utf8mb4` i zaimportuj tabelę `page_list` z poprzedniego laboratorium.
2. Wykonaj skrypt `sql/08_admin.sql`, aby utworzyć tabelę `admin_accounts` oraz dodać lokalne konto administratora z loginem, adresem e-mail i skrótem hasła (`password_hash`).
3. Utwórz dedykowanego użytkownika MySQL `auth_user` i nadaj mu uprawnienia wyłącznie `SELECT` oraz `UPDATE` do tabeli `moja_strona_kopia.admin_accounts`.

### Krok 3: Konfiguracja lokalna
Skopiuj pliki szablonów `*.example.php` do ich lokalnych odpowiedników (wykluczonych z repozytorium Git) i uzupełnij dane dostępowe:
* `cfg.example.php` -> `cfg.php`
* `admin/cfg_admin.example.php` -> `admin/cfg_admin.php`
* `cfg_mail.example.php` -> `cfg_mail.php` (host `127.0.0.1`, port `1025`, adres bazowy aplikacji)
* `cfg_auth.example.php` -> `cfg_auth.php`

### Krok 4: Uruchomienie lokalnego serwera SMTP (Mailpit)
Uruchom serwer Mailpit w terminalu:
```powershell
.\mailpit.exe --smtp 127.0.0.1:1025 --listen 127.0.0.1:8025
```
* Adres serwera SMTP: `127.0.0.1:1025`
* Panel webowy skrzynki odbiorczej: `http://127.0.0.1:8025`

## Testy

### Próba 1: Kontakt i odświeżenie
* **Kroki:** Wejście na `index.php?idp=kontakt`, wysłanie formularza z polskimi znakami (`ą, ć, ę, ł, ń, ó, ś, ź, ż`), weryfikacja wiadomości w Mailpit oraz odświeżenie strony (`F5`).
* **Oczekiwany wynik:** Wysłanie formularza zwraca `POST 303` i przekierowuje na `GET 200` z komunikatem potwierdzenia. W Mailpit widoczny jest jeden e-mail z poprawnym kodowaniem UTF-8 oraz polami `From`, `To` i `Reply-To`. Odświeżenie `F5` wykonuje wyłącznie `GET` i nie wysyła duplikatu.
* **Rzeczywisty wynik:** Zgodny z oczekiwanym (`POST 303` -> `GET 200`, pojedyncza wiadomość w Mailpit, brak ponownej wysyłki przy odświeżeniu).

### Próba 2: Błędy i awaria poczty
* **Kroki:** Wysłanie formularza z błędnym adresem e-mail lub pustym polem; modyfikacja/usunięcie tokenu `csrf_public` i wysłanie formularza; ponowna wysyłka przed upływem 30 sekund; zatrzymanie serwera Mailpit i próba wysyłki po upływie limitu czasu.
* **Oczekiwany wynik:** Błędny e-mail lub puste pole zwraca `400`, brak/zły CSRF zwraca `403`, zbyt szybka ponowna wysyłka zwraca `429`, a przy wyłączonym Mailpit po upływie limitu formularz zwraca `503`.
* **Rzeczywisty wynik:** Zgodny z oczekiwanym (kody odpowiedzi HTTP `400`, `403`, `429`, `503` w panelu Sieć).

### Próba 3: Prośba o link
* **Kroki:** Wysłanie formularza w `reset_hasla.php` dla nieznanego adresu e-mail, a po 30 sekundach dla adresu zapisanego w tabeli `admin_accounts`.
* **Oczekiwany wynik:** Oba przypadki zwracają `POST 303` -> `GET 200` oraz identyczny tekst: *„Jeśli adres należy do konta, sprawdź skrzynkę.”*. Mailpit odbiera link resetujący wyłącznie dla istniejącego konta. W tabeli `admin_accounts` zapisany jest jedynie skrót SHA-256 tokenu, a w treści wiadomości nie ma hasła.
* **Rzeczywisty wynik:** Zgodny z oczekiwanym.

### Próba 4: Zmiana hasła i sesja
* **Kroki:** Zalogowanie się do panelu CMS w osobnym oknie przeglądarki (utworzenie sesji przed resetem), dwukrotne wejście na link `reset_hasla.php?token=...` metodą `GET`, a następnie zapisanie nowego hasła (min. 12 znaków) przez `POST`.
* **Oczekiwany wynik:** Dwa wejścia przez `GET` zwracają `200` (z nagłówkami `Cache-Control: no-store` i `Referrer-Policy: no-referrer`) i nie zużywają linku. Po zmianie hasła (`POST 303` do `admin/admin.php`) stare hasło jest odrzucane, nowe pozwala się zalogować, a sesja sprzed resetu traci dostęp do CMS (zachowując pozostałe dane sesji publicznej).
* **Rzeczywisty wynik:** Zgodny z oczekiwanym.

### Próba 5: Ważność linku
* **Kroki:** Ponowne otwarcie zużytego linku; wygenerowanie dwóch linków pod rząd i próba użycia pierwszego z nich; ręczne ustawienie `reset_expires_at` w bazie na czas przeszły i próba użycia linku.
* **Oczekiwany wynik:** Użyty, zastąpiony oraz wygasły link zwracają kod `400` i nie zmieniają hasła.
* **Rzeczywisty wynik:** Zgodny z oczekiwanym.

### Próba 6: Funkcje z poprzednich zajęć
* **Kroki:** Zapis i edycja podstrony w panelu CMS, weryfikacja ukrycia podstrony ze `status = 0`, sprawdzenie działania katalogu PHP, podstrony z filmami oraz skryptów JS/jQuery. Przywrócenie początkowych ustawień i danych testowych po próbach.
* **Oczekiwany wynik:** Panel nadal zapisuje podstrony, szkice pozostają ukryte w menu publicznym, a katalog, filmy i funkcje JS działają poprawnie.
* **Rzeczywisty wynik:** Zgodny z oczekiwanym.