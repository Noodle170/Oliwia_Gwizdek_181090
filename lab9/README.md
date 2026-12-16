# Lab 9

Wersja projektu: v1.8

## Instrukcja uruchomienia

1. Sklonuj repozytorium lub skopiuj katalog `lab9` do katalogu serwera WWW (np. `htdocs/lab9`).
2. Zainstaluj zależności Composera (PHPMailer, HTML Purifier):
   ```bash
   composer install
   ```
3. Uruchom Apache, serwer bazy danych (MySQL/MariaDB) oraz lokalny serwer poczty testowej **Mailpit**.
4. Utwórz odrębną bazę danych dla `lab9` i zaimportuj do niej strukturę oraz dane testowe (zachowując tabele `page_list` i `admin_accounts`) na podstawie skryptów SQL z repozytorium.
5. Na podstawie przykładowych plików konfiguracyjnych utwórz lokalne pliki:
   - `cfg.php` — połączenie PDO dla widoków publicznych
   - `admin/cfg_admin.php` — połączenie PDO dla panelu CMS
   - `cfg_auth.php` — połączenie PDO dla kont administratorów
   - `cfg_mail.php` — konfiguracja SMTP (Mailpit) oraz `$app_base_url = 'http://localhost/lab9';`
6. Otwórz w przeglądarce:
   - sklep / podstrony: `http://localhost/lab9/index.php`
   - panel CMS: `http://localhost/lab9/admin/admin.php`
   - reset hasła: `http://localhost/lab9/reset_hasla.php`
   - poczta testowa: panel Mailpit (np. `http://localhost:8025`)

---

## Uporządkowanie kodu i uzasadnienie zmian

- **Styl kodu (PHP-FIG):** w zmienianych plikach zastosowano 4 spacje na poziom wcięcia (bez tabulatorów), jedną instrukcję w wierszu, klamry otwierające funkcje w nowej linii oraz instrukcje `use` na samej górze pliku (`contact.php`).
- **Wydzielenie walidacji w `contact.php`:** utworzono funkcję `WalidujDaneKontaktu($raw_email, $raw_temat, $raw_tresc): array`, która przyjmuje surowe pola formularza, sprawdza typy, przycina białe znaki i weryfikuje poprawność adresu e-mail oraz długości pól (temat 3–120 znaków, treść 10–2000 znaków). Funkcja `WyslijMailKontakt()` korzysta z jej wyniku, aby zwrócić kod `400` i komunikat błędu albo wysłać pocztę przez SMTP. Zachowano funkcje `PokazKontakt()`, `WyslijMailKontakt()` i `PrzypomnijHaslo()`.
- **Uzasadnienie zmiany zamiennej (wspólny CSRF):** funkcja `SprawdzSesjeAdmina()` w `admin/admin.php` była już wydzielona w `lab8` (sprawdza stan zalogowania oraz zgodność `session_version`, a `WyczyscStanLogowaniaPanelu()` nie usuwa wyboru produktu z sesji publicznej). Dlatego w ramach usuwania powtórzeń wyodrębniono w `contact.php` funkcję `WymagajCsrfPublic(): void`, która zastąpiła powielony kod weryfikacji tokenu `csrf_public` (`hash_equals()` i HTTP `403`) w `contact.php` oraz `reset_hasla.php`.
- **Dokumentacja PHPDoc:** dodano bloki `/** ... */` z opisem wejścia (`@param`), wyniku (`@return`) oraz ewentualnych skutków ubocznych (wysyłka poczty, modyfikacja sesji/bazy) dla kluczowych funkcji: `PokazPodstrone()`, `WalidujDaneKontaktu()`, `WyslijMailSmtp()`, `WyslijMailKontakt()`, `PrzypomnijHaslo()`, `WymagajCsrfPublic()` oraz `SprawdzSesjeAdmina()`.

---

## Przepływ danych

### 1. Odczyt podstrony
- **Metoda i adres:** `GET index.php?idp=kontakt` (lub inny alias, np. `glowna`, `filmy`)
- **Pola wejściowe:** `$_GET['idp']`
- **Walidacja i bezpieczeństwo:** `index.php` sprawdza obecność, typ i format aliasu, a `showpage.php` (`PokazPodstrone()`) wiąże alias przez `prepare()` i `execute()`. Pliki PHP są dołączane ze stałych ścieżek (`__DIR__`).
- **Operacja na bazie / poczcie:** `SELECT id, page_title, page_content FROM page_list WHERE alias = :alias AND status = 1 LIMIT 1`
- **Wynik (sukces):** zwraca rekord podstrony i wyświetla stronę z kodem `200 OK`.
- **Wynik (błąd):** gdy brak opublikowanej strony o danym aliasie, zwraca `null` i wyświetla stronę błędu `404`.

### 2. Zapis edycji w CMS
- **Metoda i adres:** `POST admin/admin.php?akcja=edytuj&id=<id>`
- **Pola wejściowe:** `$_POST['csrf_admin']`, `$_POST['id']`, `$_POST['page_title']`, `$_POST['page_content']`, `$_POST['status']`, `$_POST['zapisz_edycje']`
- **Walidacja i bezpieczeństwo:** sprawdzenie tokenu CSRF (`SprawdzCsrf()` + `hash_equals`), weryfikacja zalogowania i `session_version` (`SprawdzSesjeAdmina()`), sprawdzenie typów i zakresów (`id >= 1`, tytuł 1–255 znaków), oczyszczenie treści HTML przez `HTMLPurifier` (`OczyscHtml()`) oraz sprawdzenie niepustej treści do 60 000 bajtów. Zwykły tekst w HTML jest kodowany przez `htmlspecialchars()`.
- **Operacja na bazie / poczcie:** `SELECT alias FROM page_list WHERE id = :id LIMIT 1`, a następnie `UPDATE page_list SET page_title = :title, page_content = :content, status = :status WHERE id = :id` (parametry wiązane przez `prepare()`/`execute()`).
- **Wynik (sukces):** przekierowanie `303 See Other` na `admin.php?komunikat=zapisano`.
- **Wynik (błąd):** `403` (brak uprawnień / zły CSRF), `400` (błędne dane), `404` (brak podstrony) lub `409` (próba wyłączenia strony głównej `glowna`).

### 3. Wysyłka formularza kontaktowego
- **Metoda i adres:** `POST index.php?idp=kontakt`
- **Pola wejściowe:** `$_POST['csrf_public']`, `$_POST['email']`, `$_POST['temat']`, `$_POST['tresc']`, `$_POST['wyslij_kontakt']`
- **Walidacja i bezpieczeństwo:** `WymagajCsrfPublic()`, limit czasu 30 s w sesji oraz `WalidujDaneKontaktu()` (typy, `trim()`, `filter_var(..., FILTER_VALIDATE_EMAIL)`, temat 3–120 znaków, treść 10–2000 znaków). Nadawca (`From`) i odbiorca (`To`) pochodzą z konfiguracji `cfg_mail.php`, a e-mail klienta służy wyłącznie jako `Reply-To`.
- **Operacja na bazie / poczcie:** wysyłka wiadomości tekstowej (UTF-8) przez SMTP (`WyslijMailSmtp()` z wykorzystaniem PHPMailer).
- **Wynik (sukces):** zapis czasu wysyłki w sesji i przekierowanie `303 See Other` na `index.php?idp=kontakt&wyslano=1`.
- **Wynik (błąd):** `403` (zły CSRF), `429` (limit czasu 30 s), `400` (błędne pola formularza) lub `503` (awaria SMTP).

### 4. Ustawienie nowego hasła
- **Metoda i adres:** `POST reset_hasla.php` (po wcześniejszym otwarciu `GET reset_hasla.php?token=<64-znaki-hex>`)
- **Pola wejściowe:** `$_POST['csrf_public']`, `$_POST['token']`, `$_POST['nowe_haslo']`, `$_POST['powtorz_haslo']`, `$_POST['ustaw_nowe_haslo']`
- **Walidacja i bezpieczeństwo:** `WymagajCsrfPublic()`, sprawdzenie formatu tokenu (`/^[a-f0-9]{64}$/`), porównanie skrótu `hash('sha256', $token)` z bazą i czasu wygaśnięcia (`UTC_TIMESTAMP()`), sprawdzenie długości hasła (min. 8 znaków) i zgodności obu pól.
- **Operacja na bazie / poczcie:** jednym zapytaniem `UPDATE admin_accounts SET password_hash = :pwd, reset_token_hash = NULL, reset_expires_at = NULL, session_version = session_version + 1 WHERE id = :id`.
- **Wynik (sukces):** przekierowanie `303 See Other` na `reset_hasla.php?zmieniono=1` (stare sesje administratora zostają unieważnione przez podniesienie `session_version`).
- **Wynik (błąd):** `403` (zły CSRF), `400` (nieprawidłowy/wygasły token lub błędne hasło) albo `500` (błąd bazy).

> **Dlaczego samo otwarcie linku przez `GET` nie zużywa kodu:** żądanie `GET reset_hasla.php?token=...` wykonuje wyłącznie `SELECT` sprawdzający ważność tokenu i wyświetla formularz. Token jest unieważniany dopiero po wysłaniu formularza metodą `POST` wraz z poprawnym tokenem CSRF i nowym hasłem, dzięki temu podgląd linku nie zużywa go przedwcześnie.

---

## Zapytania i użycie `LIMIT`

| Zapytanie | Oczekiwana liczba wierszy | Co to zapewnia |
| --- | --- | --- |
| Pobranie strony po aliasie (`SELECT ... FROM page_list WHERE alias = :alias AND status = 1 LIMIT 1`) | 0 lub 1 | Warunek równości na kolumnie `alias` z kluczem unikalnym (`UNIQUE`) oraz `LIMIT 1`. |
| Lista stron w menu (`SELECT ... FROM page_list WHERE status = 1 ORDER BY id`) | Wszystkie opublikowane | Warunek `status = 1`, brak `LIMIT`, kolejność zachowana przez `ORDER BY id`. |
| Zapis lub usunięcie podstrony po `id` (`UPDATE` / `DELETE ... WHERE id = :id`) | 0 lub 1 | Poprawny warunek `WHERE id = :id` na kluczu głównym (`PRIMARY KEY`). |

### Wynik `EXPLAIN`
```sql
EXPLAIN SELECT id, page_title, page_content FROM page_list WHERE alias = 'glowna' AND status = 1 LIMIT 1;
```
- **Kolumna `key`:** `alias`
- **Wyjaśnienie:** Baza wybrała indeks unikalny `alias` (`type: const`, `rows: 1`, `key_len: 82`), dzięki czemu nie musi skanować całej tabeli `page_list` i od razu odczytuje jeden konkretny wiersz.

---

## Struktura plików

- **Widok / routing publiczny:** `index.php` (oraz `lab4.php`, `status.php`)
- **Dostęp do bazy danych:** `showpage.php`, lokalne konfiguracje `cfg.php`, `cfg_auth.php`, `admin/cfg_admin.php` (wykluczone w `.gitignore`)
- **Panel CMS:** `admin/admin.php`
- **Wysyłka poczty i reset hasła:** `contact.php`, `reset_hasla.php`, lokalne `cfg_mail.php` (wykluczone w `.gitignore`)
- **Zależności i baza:** `composer.json`, `composer.lock`, skrypty SQL oraz przykładowe konfiguracje

---

## Wyniki testów — sprawdzenie działania przed i po zmianach

| Próba | Oczekiwany wynik | Wynik przed zmianami (`lab8` / stan wyjściowy) | Wynik po zmianach (`v1.8`) | Przyczyna ewentualnej różnicy |
| --- | --- | --- | --- | --- |
| **Widoki i katalog** | Strona główna, Filmy, style i AJAX do `status.php` działają. Nieznany alias daje `404`. Katalog filtruje produkty i zapamiętuje wybór. | OK (brak różnic) | OK (brak różnic) | Brak |
| **Edycja i dostęp do CMS** | Zapisz treść szkicu. Strona pojawia się w menu dopiero po publikacji. Po wylogowaniu ten sam adres edycji nie pokazuje formularza. | OK (brak różnic) | OK (brak różnic) | Brak |
| **Kontakt i poczta** | Poprawne zgłoszenie daje `303` i jedną wiadomość w Mailpit. Odświeżenie nie ponawia wysyłki. Przy wyłączonym Mailpit po upływie limitu widzisz `503`. Włącz pocztę po próbie. | OK (brak różnic) | OK (brak różnic) | Brak |
| **Reset hasła i sesja** | Zaloguj się i zapisz wybór w katalogu w pierwszym profilu przeglądarki. W drugim zresetuj hasło. Użyty link daje `400`, nowe hasło działa. W pierwszym profilu po odświeżeniu dostęp do panelu znika, wybór zostaje. | OK (brak różnic) | OK (brak różnic) | Brak |
| **Błąd danych przy edycji** | W zalogowanym panelu otwórz własny adres edycji z `id` równym `0`. Serwer odrzuca ten identyfikator kodem `400`. Treści w bazie pozostają bez zmian. | OK (brak różnic) | OK (brak różnic) | Brak |
| **Start z czystej kopii** | W nowej kopii z Git wykonaj `composer install`. Odtwórz bazę, konto, konfiguracje i pocztę według README. Sklep, panel i wysyłka działają z tej kopii. | *nie dotyczy — po zmianach* | OK (brak różnic) | Brak |