# Lab 10

Wersja projektu: v1.9

## Instrukcja uruchomienia

1. Skopiuj katalog `lab10` do katalogu serwera lokalnego (np. `htdocs/lab10` w XAMPP).
2. Zainstaluj zależności Composera (jeśli nie ma katalogu `vendor/`):
   ```bash
   cd lab10
   composer install
   ```
3. Przygotuj lokalną kopię bazy danych (np. `moja_strona_kopia`) i uzupełnij dane połączenia w lokalnych plikach konfiguracyjnych (`cfg.php`, `admin/cfg_admin.php`, `cfg_auth.php`). Pliki z danymi dostępowymi pozostają poza repozytorium Git.

### Kolejność importu plików SQL (phpMyAdmin / MySQL)
Skrypty wykonuj **w podanej kolejności** na wybranej bazie danych (`moja_strona_kopia`):
1. Poprzednie schematy z wcześniejszych etapów (`page_list`, `admin_accounts`) — jeśli konfigurujesz bazę od zera.
2. `sql/10_kategorie.sql` — utworzenie tabeli `kategorie` (`InnoDB`, `utf8mb4`, klucz obcy `matka -> kategorie.id` z regułą `ON DELETE RESTRICT`).
3. `sql/10_kategorie_testowe.sql` — wstawienie danych testowych (2 kategorie główne oraz 1 gałąź 3-poziomowa).

### Adresy w aplikacji
- Strona główna sklepu: `http://localhost/lab10/index.php`
- Panel CMS (podstrony): `http://localhost/lab10/admin/admin.php`
- Panel kategorii: `http://localhost/lab10/admin/admin.php?akcja=kategorie`

---

## Schemat bazy danych i dane testowe

Tabela `kategorie` (`sql/10_kategorie.sql`) korzysta z silnika `InnoDB` oraz kodowania `utf8mb4_unicode_ci`:
- `id` — `INT UNSIGNED AUTO_INCREMENT PRIMARY KEY`
- `matka` — `INT UNSIGNED DEFAULT NULL`, klucz obcy wskazujący na `kategorie(id)` z regułą **`ON DELETE RESTRICT`** (baza uniemożliwia usunięcie kategorii rodzica, jeśli posiada ona dzieci).
- `nazwa` — `VARCHAR(100) NOT NULL`

Kategorie główne mają wartość **`matka = NULL`** (w zapytaniach sprawdzane przez `IS NULL`).

### Gałąź 3-poziomowa z danych testowych (`sql/10_kategorie_testowe.sql`)
- **Poziom 1:** `id = 1`, `matka = NULL` — **Karty TCG** (kategoria główna)
  - **Poziom 2:** `id = 3`, `matka = 1` — **Riftbound** (wskazuje na `id = 1`)
    - **Poziom 3:** `id = 4`, `matka = 3` — **Talie startowe** (wskazuje na `id = 3`)

Druga kategoria główna: `id = 2`, `matka = NULL` — **Akcesoria**.

---

## Rekurencyjne wyświetlanie drzewa kategorii

Moduł `admin/kategorie.php` pobiera wszystkie kategorie jednym zapytaniem (`PobierzKategorie`), grupuje je w pamięci według `matka` (`PogrupujKategorieWedlugMatki`, gdzie klucz `0` oznacza `NULL`), a następnie rekurencyjnie buduje zagnieżdżoną listę HTML `<ul>`/`<li>` funkcją `RenderujDrzewoKategorii`.

### Prześledzenie wywołań rekurencyjnych `RenderujDrzewoKategorii()`
Dla gałęzi 3-poziomowej z danych testowych (`Karty TCG` → `Riftbound` → `Talie startowe`):

1. **Wywołanie 1:** `RenderujDrzewoKategorii($grupy, NULL)`
   - **Znalezione dzieci (klucz `0`):** `Akcesoria (#2)`, `Karty TCG (#1)`
   - Dla `Akcesoria (#2)` → wywołanie z `2` (brak dzieci, natychmiastowy powrót, bez pustego `<ul>`).
   - Dla `Karty TCG (#1)` → wywołanie z `1`.
2. **Wywołanie 2:** `RenderujDrzewoKategorii($grupy, 1)`
   - **Znalezione dzieci:** `Riftbound (#3)`
   - Wywołanie z `3`.
3. **Wywołanie 3:** `RenderujDrzewoKategorii($grupy, 3)`
   - **Znalezione dzieci:** `Talie startowe (#4)`
   - Wywołanie z `4`.
4. **Wywołanie 4:** `RenderujDrzewoKategorii($grupy, 4)`
   - **Znalezione dzieci:** brak (liść) — **moment zakończenia gałęzi** (zwraca `''`, dzięki czemu w DOM nie powstaje pusty znacznik `<ul>`).

---

## CRUD, walidacja i ochrona przed cyklami

W `admin/kategorie.php` wydzielono trzy warstwy:
1. **Operacje na bazie danych** — zapytania przygotowane PDO (`PobierzKategorie`, `PobierzKategoriePoId`, `CzyKategoriaMaDzieci`, `DodajKategorie`, `ZaktualizujKategorie`, `UsunKategorie`).
2. **Reguły zapisu i walidacji** — `WalidujDaneKategorii` (długość nazwy 1–100 znaków po `trim`, jawny wybór kategorii głównej `'glowna'` lub istniejącego `id` rodzica) oraz `CzyTworzyCykl`.
3. **Kod widoku** — `RenderujDrzewoKategorii`, `ListaKategorii`, `FormularzKategorii`, `PotwierdzUsuniecieKategorii`.

### Jak działa blokada cyklu (`CzyTworzyCykl`)
Przykład z drzewa `Karty TCG (#1)` → `Riftbound (#3)` → `Talie startowe (#4)`:
- Próba ustawienia `matka = 4` (`Talie startowe`) dla kategorii `id = 1` (`Karty TCG`):
  1. Startujemy od proponowanej matki (`$biezace_id = 4`).
  2. `4 !== 1` → przechodzimy do rodzica `4`, czyli `3` (`Riftbound`).
  3. `3 !== 1` → przechodzimy do rodzica `3`, czyli `1` (`Karty TCG`).
  4. `1 === 1` (trafiliśmy na edytowaną kategorię) → funkcja zwraca `true` i zapis jest odrzucany z kodem HTTP `400`.
- Dodatkowo zabezpieczenie przed nieistniejącą lub uszkodzoną pętlą w danych realizuje tablica `$odwiedzone`.

---

## Wyniki prób

### 1. Pusta tabela i drzewo
- **Kroki:** Wejść na `admin/admin.php?akcja=kategorie` przed importem `sql/10_kategorie_testowe.sql`, następnie zaimportować dane testowe i dodać kategorię 4. poziomu.
- **Oczekiwany wynik:** Przed importem widoczny jest komunikat „Brak kategorii”. Po imporcie widać wszystkie kategorie główne (`Akcesoria`, `Karty TCG`). Czwarty poziom pojawia się we właściwej gałęzi bez zmiany kodu widoku, a w DOM lista dzieci `<ul>` znajduje się wewnątrz `<li>` rodzica.
- **Faktyczny wynik:** Przed importem wyświetlił się komunikat „Brak kategorii”. Po zaimportowaniu `sql/10_kategorie_testowe.sql` widoczne są kategorie główne (`Akcesoria #2`, `Karty TCG #1`) oraz gałąź 3-poziomowa (`Karty TCG #1` → `Riftbound #3` → `Talie startowe #4`). Dodana kategoria 4. poziomu pojawiła się prawidłowo pod `Talie startowe #4`, a w narzędziach deweloperskich zagnieżdżone listy `<ul>` znajdują się wewnątrz elementów `<li>` rodzica.

### 2. Edycja i przeniesienie
- **Kroki:** Zmienić nazwę i przenieść kategorię z dziećmi (np. `Riftbound #3`) do innej gałęzi (`Akcesoria #2`), a następnie odświeżyć listę (`F5`).
- **Oczekiwany wynik:** Całe poddrzewo zmienia położenie, identyfikatory pozostają te same, a odświeżenie listy nie powtarza zapisu (przekierowanie `303`).
- **Faktyczny wynik:** Po zmianie nazwy i rodzica kategorii `Riftbound #3` całe poddrzewo (wraz z dziećmi) przeniosło się pod `Akcesoria #2`. Identyfikatory kategorii nie uległy zmianie. Odświeżenie strony (`F5`) po przekierowaniu `303` nie powtórzyło operacji zapisu.

### 3. Błędne dane i cykl
- **Kroki:** Spróbować zapisać pustą nazwę (same spacje), nieistniejącego rodzica, własne `id` oraz `id` potomka jako rodzica.
- **Oczekiwany wynik:** Każda próba zostaje odrzucona z komunikatem błędu (`400`), a drzewo pozostaje bez zmian.
- **Faktyczny wynik:** Próby zapisu pustej nazwy, nieistniejącego rodzica, ustawienia własnego `id` oraz `id` potomka jako rodzica zostały odrzucone przez walidację (`WalidujDaneKategorii` i `CzyTworzyCykl`) z kodem `400` i odpowiednim komunikatem błędu. Struktura drzewa pozostała bez zmian.

### 4. Usuwanie
- **Kroki:** Usunąć kategorię bez dzieci (liść) z potwierdzeniem, a następnie spróbować usunąć kategorię posiadającą podkategorie (np. `Karty TCG #1`).
- **Oczekiwany wynik:** Kategoria bez dzieci znika po potwierdzeniu. Próba usunięcia kategorii z dziećmi kończy się komunikatem błędu (`409`), a cała gałąź zostaje bez zmian.
- **Faktyczny wynik:** Kategoria bez dzieci została usunięta po potwierdzeniu w formularzu. Próba usunięcia kategorii posiadającej podkategorie została zablokowana z kodem `409` i komunikatem błędu — cała gałąź pozostała nienaruszona.

### 5. Dostęp do panelu
- **Kroki:** Wylogować się i otworzyć ręcznie `admin/admin.php?akcja=kategorie`. Następnie wysłać żądanie zapisu POST bez poprawnego tokenu CSRF.
- **Oczekiwany wynik:** Po wylogowaniu panel kategorii jest niedostępny (wyświetla się formularz logowania). Zapis bez poprawnego tokenu CSRF zostaje odrzucony (`403`).
- **Faktyczny wynik:** Po wylogowaniu wejście na `admin/admin.php?akcja=kategorie` wyświetla formularz logowania bez dostępu do kategorii. Żądanie POST bez poprawnego tokenu CSRF zostało odrzucone z kodem `403`.

### 6. Poprzednie moduły
- **Kroki:** Otworzyć dotychczasowe widoki aplikacji (`index.php` oraz listę podstron w `admin/admin.php`) i zapisać edycję wybranej podstrony.
- **Oczekiwany wynik:** Dotychczasowe widoki aplikacji otwierają się poprawnie, a zapis edycji podstrony w CMS nadal działa.
- **Faktyczny wynik:** Strona główna (`index.php`) oraz lista podstron w panelu CMS otwierają się poprawnie. Edycja i zapis wybranej podstrony działają bez błędów.