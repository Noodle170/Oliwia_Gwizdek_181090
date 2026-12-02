# Lab 7

## Wersja projektu: v1.6

## Instrukcja uruchomienia
1. Projekt wymaga lokalnego serwera Apache oraz MySQL(np. z pakietu XAMPP).
2. Skopiuj cały folder `lab7` do katalogu `htdocs` serwera XAMPP.
3. Uruchom moduł Apache w panelu kontrolnym XAMPP.
4. W przeglądarce otwórz adres: `http://localhost/lab7/`.

## Instalacja zależności PHP

Projekt wykorzystuje bibliotekę `ezyang/htmlpurifier` zarządzaną przez Composer.

W katalogu głównym projektu uruchom:

```bash
composer install
```

## Testy
### 1. Dostęp do panelu
* **Kroki:** Otwarcie `admin/admin.php` bez zalogowania, a następnie wysłanie bezpośredniego żądania `POST` (z akcją `zapisz_nowa`, `zapisz_edycje` oraz `potwierdz_usuniecie`) bez aktywnej sesji i tokenu CSRF.
* **Wynik oczekiwany:** Bez logowania widoczny wyłącznie formularz logowania (brak listy i edytora). Bezpośredni `POST` zwraca kod `403`, a baza pozostaje bez zmian.
* **Wynik rzeczywisty:** Wyświetlono wyłącznie formularz logowania; próby zapisu `POST` zakończyły się statusem `403 Forbidden`, brak zmian w tabeli `page_list`.

### 2. Logowanie i sesja
* **Kroki:** Zapisanie wartości ciasteczka `PHPSESSID`, próba logowania błędnym hasłem, logowanie poprawnymi danymi administratora, wylogowanie oraz próba wysłania formularza zapisu z poprzedniej karty.
* **Wynik oczekiwany:** Błędne hasło ponownie wyświetla formularz i nie ustawia flagi sesji (`400`). Poprawne logowanie zmienia `PHPSESSID` (`303` → `GET 200`) i otwiera panel. Po wylogowaniu zapis jest zablokowany (`403`), a wcześniejszy wybór w katalogu pozostaje zachowany.
* **Wynik rzeczywisty:** Błędne logowanie zwróciło `400` bez dostępu do panelu; poprawne logowanie wygenerowało nowy `PHPSESSID` i odnowiło token CSRF; po wylogowaniu zapis zwrócił `403`, a sesja katalogu nie została naruszona.

### 3. Dodanie i publikacja
* **Kroki:** Dodanie podstrony testowej (`alias: test-strona`) jako szkicu (`status = 0`), weryfikacja menu i adresu publicznego, następnie edycja z zaznaczeniem publikacji (`status = 1`) oraz próba dodania kolejnej podstrony z tym samym aliasem `test-strona`.
* **Wynik oczekiwany:** Szkic nie pojawia się w menu i zwraca `404` na stronie publicznej. Po publikacji strona pojawia się w menu i wyświetla treść. Powtórzony alias zwraca `409` bez utworzenia rekordu w bazie.
* **Wynik rzeczywisty:** Szkic pozostał niewidoczny publicznie, po zmianie na `status = 1` od razu pojawił się w menu; duplikat aliasu zwrócił kod `409 Conflict` i nie dodał wiersza do `page_list`.

### 4. Edycja i odświeżenie
* **Kroki:** Edycja tytułu i treści podstrony `test-strona` wraz z zapisem, sprawdzenie kodów w zakładce Sieć, odświeżenie strony (`F5`) oraz ponowny zapis bez zmiany wartości pól.
* **Wynik oczekiwany:** `id` oraz `alias` pozostają niezmienione. W zakładce Sieć widać `POST` ze statusem `303`, a następnie `GET` ze statusem `200`; odświeżenie nie ponawia zapisu. Zapis bez zmiany wartości kończy się sukcesem.
* **Wynik rzeczywisty:** `id` i `alias` nie uległy zmianie; zarejestrowano `POST 303` → `GET 200`, `F5` odświeżyło wyłącznie widok `GET`; zapis niezmienionych pól zakończył się przekierowaniem `303` i komunikatem potwierdzenia.

### 5. Usuwanie i strona główna
* **Kroki:** Wejście na `admin.php?akcja=usun&id=...` metodą `GET` i kliknięcie „Anuluj”, zatwierdzenie usunięcia formularzem `POST` dla podstrony testowej, a następnie próba usunięcia lub wyłączenia (`status = 0`) strony o aliasie `glowna` (również przez bezpośredni `POST`).
* **Wynik oczekiwany:** Samo `GET` oraz anulowanie nie usuwają rekordu. Potwierdzony `POST` usuwa wyłącznie wybrany rekord (`303` → `GET 200`). Próba usunięcia lub wyłączenia `glowna` daje `409` bez zmian w bazie.
* **Wynik rzeczywisty:** `GET` i anulowanie pozostawiły rekord; potwierdzony `POST` usunął wyłącznie testową podstronę; operacje usunięcia i wyłączenia dla `glowna` zwróciły `409 Conflict` i zostały zablokowane po stronie serwera.

### 6. Walidacja i token CSRF
* **Kroki:** Wysłanie formularza z pustym tytułem, `id = 0`, tablicą `id[]=1` oraz błędnym aliasem (`Test_1!`), wysłanie formularza dla nieistniejącego dodatniego `id` (`99999`), oraz wysłanie formularza z usuniętym lub zmodyfikowanym polem `csrf_admin`.
* **Wynik oczekiwany:** Błędne dane wejściowe zwracają `400`. Nieistniejące dodatnie `id` zwraca `404`. Brak lub niezgodność tokenu CSRF zwraca `403`. Dane w bazie pozostają bez zmian.
* **Wynik rzeczywisty:** Niepoprawne typy i wartości zwróciły `400`, brak rekordu `404`, a naruszenie tokenu CSRF `403`; żaden z testów nie zmodyfikował tabeli `page_list`.

### 7. Treść HTML i stare funkcje
* **Kroki:** Wklejenie w treść podstrony `<script>alert(1)</script>`, `<p onclick="alert(1)">tekst</p>` oraz `</textarea><script>alert(1)</script>`, zapisanie zmian oraz sprawdzenie działania polskich znaków, 3 osadzonych filmów (`iframe`), podstrony z AJAX i katalogu z sesją.
* **Wynik oczekiwany:** Kod JS nie uruchamia się ani w panelu (`textarea`), ani w sklepie publicznym. Zachowane są polskie znaki UTF-8, 3 osadzone filmy, AJAX oraz działanie katalogu z sesją.
* **Wynik rzeczywisty:** Znaczniki `<script>` i atrybut `onclick` zostały wycięte przez HTML Purifier, a zamknięcie `</textarea>` zakodowane przez `htmlspecialchars()`; polskie znaki, 3 filmy, AJAX i katalog działają prawidłowo.

### 8. Awaria połączenia panelu
* **Kroki:** Zmiana numeru portu bazy danych na błędny w `admin/cfg_admin.php`, otwarcie `admin/admin.php` oraz równolegle strony publicznej sklepu (`index.php`), a następnie przywrócenie poprawnego portu.
* **Wynik oczekiwany:** Panel administracyjny zwraca status `500` i ogólny komunikat bez danych technicznych (szczegóły zapisane w logu błędów PHP). Publiczny odczyt sklepu przez `cfg.php` działa normalnie. Po przywróceniu portu panel działa ponownie.
* **Wynik rzeczywisty:** `admin/admin.php` zwrócił kod `500` bez ujawniania hasła, portu czy ścieżek, strona główna sklepu działała bez zakłóceń przez `cfg.php`, a po przywróceniu portu panel odzyskał pełną funkcjonalność.