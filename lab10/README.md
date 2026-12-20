# Lab 10

Wersja projektu: v1.9

## Instrukcja uruchomienia

1. Sklonuj repozytorium lub skopiuj katalog `lab10` do katalogu serwera WWW (np. `htdocs/lab10`).
2. Zainstaluj zależności Composera (PHPMailer, HTML Purifier):
   ```bash
   composer install
   ```
3. Uruchom Apache, serwer bazy danych (MySQL/MariaDB) oraz lokalny serwer poczty testowej **Mailpit**.
4. Utwórz odrębną bazę danych dla `lab10` i zaimportuj do niej strukturę oraz dane testowe (zachowując tabele `page_list` i `admin_accounts`) na podstawie skryptów SQL z repozytorium.
5. Na podstawie przykładowych plików konfiguracyjnych utwórz lokalne pliki:
   - `cfg.php` — połączenie PDO dla widoków publicznych
   - `admin/cfg_admin.php` — połączenie PDO dla panelu CMS
   - `cfg_auth.php` — połączenie PDO dla kont administratorów
   - `cfg_mail.php` — konfiguracja SMTP (Mailpit) oraz `$app_base_url = 'http://localhost/lab10';`
6. Otwórz w przeglądarce:
   - sklep / podstrony: `http://localhost/lab10/index.php`
   - panel CMS: `http://localhost/lab10/admin/admin.php`
   - reset hasła: `http://localhost/lab10/reset_hasla.php`
   - poczta testowa: panel Mailpit (np. `http://localhost:8025`)

---