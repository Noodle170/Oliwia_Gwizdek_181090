<?php
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

$reset_blad = '';
$reset_email = '';

require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/cfg_mail.php';

if (session_status() === PHP_SESSION_NONE) {
    $is_https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => $is_https,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

if (empty($_SESSION['csrf_public']) || !is_string($_SESSION['csrf_public'])) {
    $_SESSION['csrf_public'] = bin2hex(random_bytes(32));
}

$kontakt_blad = '';
$kontakt_dane = [
    'email' => '',
    'temat' => '',
    'tresc' => '',
];

/**
 * Weryfikuje poprawność publicznego tokenu CSRF przesłanego w żądaniu POST.
 *
 * W przypadku braku lub niezgodności tokenu ustawia kod odpowiedzi HTTP 403
 * i przerywa wykonywanie skryptu.
 *
 * @return void
 */
function WymagajCsrfPublic(): void
{
    $token_post = $_POST['csrf_public'] ?? null;
    $token_sesja = $_SESSION['csrf_public'] ?? null;

    if (!is_string($token_post) || !is_string($token_sesja) || $token_sesja === '' || !hash_equals($token_sesja, $token_post)) {
        http_response_code(403);
        exit('Błąd 403: Nieprawidłowy lub brakujący token CSRF.');
    }
}

/**
 * Sprawdza typy, przycina białe znaki i waliduje pola formularza kontaktowego.
 *
 * @param mixed $raw_email Surowa wartość pola e-mail.
 * @param mixed $raw_temat Surowa wartość pola temat.
 * @param mixed $raw_tresc Surowa wartość pola treść.
 * @return array{ok: bool, dane: array{email: string, temat: string, tresc: string}, blad: string} Wynik walidacji, oczyszczone dane oraz ewentualny komunikat błędu.
 */
function WalidujDaneKontaktu($raw_email, $raw_temat, $raw_tresc): array
{
    if (!is_string($raw_email) || !is_string($raw_temat) || !is_string($raw_tresc)) {
        return [
            'ok'   => false,
            'dane' => [
                'email' => '',
                'temat' => '',
                'tresc' => '',
            ],
            'blad' => 'Nieprawidłowy format danych formularza.',
        ];
    }

    $email = trim($raw_email);
    $temat = trim($raw_temat);
    $tresc = trim($raw_tresc);

    $dane = [
        'email' => $email,
        'temat' => $temat,
        'tresc' => $tresc,
    ];

    $dlugosc_tematu = mb_strlen($temat, 'UTF-8');
    $dlugosc_tresci = mb_strlen($tresc, 'UTF-8');

    if (
        filter_var($email, FILTER_VALIDATE_EMAIL) === false
        || $dlugosc_tematu < 3
        || $dlugosc_tematu > 120
        || $dlugosc_tresci < 10
        || $dlugosc_tresci > 2000
    ) {
        return [
            'ok'   => false,
            'dane' => $dane,
            'blad' => 'Sprawdź poprawność pól: e-mail, temat (3-120 znaków) oraz treść (10-2000 znaków).',
        ];
    }

    return [
        'ok'   => true,
        'dane' => $dane,
        'blad' => '',
    ];
}

/**
 * Wysyła wiadomość e-mail w formacie tekstowym (UTF-8) przez skonfigurowany serwer SMTP.
 *
 * Skutek uboczny: nawiązuje połączenie z serwerem SMTP i wysyła pocztę;
 * w razie błędu zapisuje szczegóły w logu błędów PHP.
 *
 * @param string $odbiorca Adres e-mail odbiorcy.
 * @param string $temat Temat wiadomości.
 * @param string $tresc Treść wiadomości.
 * @param string|null $reply_to Opcjonalny adres Reply-To.
 * @return bool Wartość true, jeśli wiadomość została wysłana; false w przeciwnym razie.
 */
function WyslijMailSmtp(string $odbiorca, string $temat, string $tresc, ?string $reply_to = null): bool
{
    global $mail_host, $mail_port, $mail_from, $mail_from_name;

    $mail = new PHPMailer(true);

    try {
        $mail->isSMTP();
        $mail->Host        = $mail_host;
        $mail->Port        = $mail_port;
        $mail->SMTPAuth    = false;
        $mail->SMTPSecure  = '';
        $mail->SMTPAutoTLS = false;

        $mail->CharSet  = 'UTF-8';
        $mail->Encoding = 'base64';
        $mail->isHTML(false);

        $mail->setFrom($mail_from, $mail_from_name);
        $mail->addAddress($odbiorca);

        if ($reply_to !== null && $reply_to !== '') {
            $mail->addReplyTo($reply_to);
        }

        $mail->Subject = $temat;
        $mail->Body    = $tresc;

        return $mail->send();
    } catch (Exception $e) {
        error_log('Błąd wysyłki SMTP (PHPMailer): ' . $mail->ErrorInfo);
        return false;
    }
}

/**
 * Obsługuje przesłanie formularza kontaktowego metodą POST.
 *
 * Weryfikuje token CSRF i limit czasu między wysyłkami (30 s), waliduje pola
 * za pomocą WalidujDaneKontaktu() oraz wysyła wiadomość przez SMTP.
 * Skutek uboczny: może wysłać wiadomość e-mail, zaktualizować znacznik czasu
 * w sesji lub wykonać przekierowanie HTTP 303 i zakończyć skrypt.
 *
 * @return void
 */
function WyslijMailKontakt(): void
{
    global $mail_to, $kontakt_blad, $kontakt_dane;

    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_POST['wyslij_kontakt'])) {
        return;
    }

    WymagajCsrfPublic();

    $ostatnia_wysylka = $_SESSION['kontakt_ostatnia_wysylka'] ?? 0;
    if (is_int($ostatnia_wysylka) && (time() - $ostatnia_wysylka) < 30) {
        http_response_code(429);
        $kontakt_blad = 'Zbyt wiele prób wysyłki. Odczekaj 30 sekund przed wysłaniem kolejnej wiadomości.';
        return;
    }

    $wynik = WalidujDaneKontaktu(
        $_POST['email'] ?? null,
        $_POST['temat'] ?? null,
        $_POST['tresc'] ?? null
    );

    $kontakt_dane = $wynik['dane'];

    if (!$wynik['ok']) {
        http_response_code(400);
        $kontakt_blad = $wynik['blad'];
        return;
    }

    $pelna_tresc = "Nadawca (Reply-To): {$kontakt_dane['email']}\n"
        . "Temat klienta: {$kontakt_dane['temat']}\n\n"
        . $kontakt_dane['tresc'];

    $wyslano = WyslijMailSmtp($mail_to, 'Wiadomość z formularza kontaktowego', $pelna_tresc, $kontakt_dane['email']);

    if (!$wyslano) {
        http_response_code(503);
        $kontakt_blad = 'Usługa pocztowa jest chwilowo niedostępna. Spróbuj ponownie później.';
        return;
    }

    $_SESSION['kontakt_ostatnia_wysylka'] = time();
    header('Location: index.php?idp=kontakt&wyslano=1', true, 303);
    exit;
}

/**
 * Generuje kod HTML formularza kontaktowego wraz z ewentualnymi komunikatami.
 *
 * @return string Gotowy fragment HTML z formularzem kontaktowym.
 */
function PokazKontakt(): string
{
    global $kontakt_blad, $kontakt_dane;

    $html = '';

    if (isset($_GET['wyslano']) && $_GET['wyslano'] === '1') {
        $html .= '<p class="success">Dziękujemy! Twoja wiadomość została wysłana.</p>';
    }

    if ($kontakt_blad !== '') {
        $html .= '<p class="error">' . htmlspecialchars($kontakt_blad, ENT_QUOTES, 'UTF-8') . '</p>';
    }

    $email_esc = htmlspecialchars($kontakt_dane['email'], ENT_QUOTES, 'UTF-8');
    $temat_esc = htmlspecialchars($kontakt_dane['temat'], ENT_QUOTES, 'UTF-8');
    $tresc_esc = htmlspecialchars($kontakt_dane['tresc'], ENT_QUOTES, 'UTF-8');
    $csrf_esc  = htmlspecialchars($_SESSION['csrf_public'], ENT_QUOTES, 'UTF-8');

    $html .= '<form class="cms-form contact-form" method="post" action="index.php?idp=kontakt">';
    $html .= '<input type="hidden" name="csrf_public" value="' . $csrf_esc . '">';

    $html .= '<label for="kontakt_email">E-mail:</label>';
    $html .= '<input type="email" id="kontakt_email" name="email" value="' . $email_esc . '" required>';

    $html .= '<label for="kontakt_temat">Temat:</label>';
    $html .= '<input type="text" id="kontakt_temat" name="temat" minlength="3" maxlength="120" value="' . $temat_esc . '" required>';

    $html .= '<label for="kontakt_tresc">Treść:</label>';
    $html .= '<textarea id="kontakt_tresc" name="tresc" rows="6" minlength="10" maxlength="2000" required>' . $tresc_esc . '</textarea>';

    $html .= '<button type="submit" name="wyslij_kontakt" value="1">Wyślij</button>';
    $html .= '</form>';

    return $html;
}

/**
 * Obsługuje prośbę o wysłanie linku do resetu hasła administratora.
 *
 * Zapisuje w bazie wyłącznie skrót SHA-256 tokenu z 15-minutowym czasem ważności
 * i wysyła wiadomość e-mail z linkiem resetującym.
 * Skutek uboczny: modyfikuje rekord w tabeli admin_accounts, może wysłać pocztę
 * oraz wykonuje przekierowanie HTTP 303.
 *
 * @param PDO $pdo_auth Połączenie z bazą danych zawierającą tabelę admin_accounts.
 * @return void
 */
function PrzypomnijHaslo(PDO $pdo_auth): void
{
    global $app_base_url, $reset_blad, $reset_email;

    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_POST['przypomnij_haslo'])) {
        return;
    }

    WymagajCsrfPublic();

    $ostatnia_proba = $_SESSION['reset_ostatnia_wysylka'] ?? 0;
    if (is_int($ostatnia_proba) && (time() - $ostatnia_proba) < 30) {
        http_response_code(429);
        $reset_blad = 'Zbyt wiele prób. Odczekaj 30 sekund przed ponowną próbą.';
        return;
    }

    $raw_email = $_POST['email'] ?? null;
    if (!is_string($raw_email)) {
        http_response_code(400);
        $reset_blad = 'Nieprawidłowy format adresu e-mail.';
        return;
    }

    $email = trim($raw_email);
    $reset_email = $email;

    if (filter_var($email, FILTER_VALIDATE_EMAIL) === false || strlen($email) > 254) {
        http_response_code(400);
        $reset_blad = 'Podaj poprawny adres e-mail.';
        return;
    }

    $_SESSION['reset_ostatnia_wysylka'] = time();

    try {
        $stmt = $pdo_auth->prepare('SELECT id, email FROM admin_accounts WHERE email = :email LIMIT 1');
        $stmt->execute(['email' => $email]);
        $konto = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($konto !== false) {
            $kod = bin2hex(random_bytes(32));
            $kod_hash = hash('sha256', $kod);

            $upd = $pdo_auth->prepare(
                'UPDATE admin_accounts '
                . 'SET reset_token_hash = :hash, reset_expires_at = DATE_ADD(UTC_TIMESTAMP(), INTERVAL 15 MINUTE) '
                . 'WHERE id = :id'
            );
            $upd->execute([
                'hash' => $kod_hash,
                'id'   => (int)$konto['id'],
            ]);

            $link = rtrim($app_base_url, '/') . '/reset_hasla.php?token=' . $kod;
            $tresc = "Aby ustawić nowe hasło do panelu administracyjnego, otwórz poniższy link (ważny 15 minut):\n\n"
                . $link;

            $wyslano = WyslijMailSmtp($konto['email'], 'Reset hasła do panelu CMS', $tresc);
            if (!$wyslano) {
                error_log('Błąd wysyłki maila resetującego hasło dla konta ID: ' . (int)$konto['id']);
            }
        }
    } catch (Throwable $e) {
        error_log('Błąd obsługi resetu hasła w PrzypomnijHaslo(): ' . $e->getMessage());
    }

    header('Location: reset_hasla.php?wyslano=1', true, 303);
    exit;
}
?>