<?php
$reset_blad = '';
$reset_email = '';
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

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

function WyslijMailKontakt(): void
{
    global $mail_to, $kontakt_blad, $kontakt_dane;

    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_POST['wyslij_kontakt'])) {
        return;
    }

    $token_post  = $_POST['csrf_public'] ?? null;
    $token_sesja = $_SESSION['csrf_public'] ?? null;

    if (!is_string($token_post) || !is_string($token_sesja) || $token_sesja === '' || !hash_equals($token_sesja, $token_post)) {
        http_response_code(403);
        exit('Błąd 403: Nieprawidłowy lub brakujący token CSRF.');
    }

    $ostatnia_wysylka = $_SESSION['kontakt_ostatnia_wysylka'] ?? 0;
    if (is_int($ostatnia_wysylka) && (time() - $ostatnia_wysylka) < 30) {
        http_response_code(429);
        $kontakt_blad = 'Zbyt wiele prób wysyłki. Odczekaj 30 sekund przed wysłaniem kolejnej wiadomości.';
        return;
    }

    $raw_email = $_POST['email'] ?? null;
    $raw_temat = $_POST['temat'] ?? null;
    $raw_tresc = $_POST['tresc'] ?? null;

    if (!is_string($raw_email) || !is_string($raw_temat) || !is_string($raw_tresc)) {
        http_response_code(400);
        $kontakt_blad = 'Nieprawidłowy format danych formularza.';
        return;
    }

    $email = trim($raw_email);
    $temat = trim($raw_temat);
    $tresc = trim($raw_tresc);

    $kontakt_dane = [
        'email' => $email,
        'temat' => $temat,
        'tresc' => $tresc,
    ];

    $dlugosc_tematu = mb_strlen($temat, 'UTF-8');
    $dlugosc_tresci = mb_strlen($tresc, 'UTF-8');

    if (filter_var($email, FILTER_VALIDATE_EMAIL) === false
        || $dlugosc_tematu < 3 || $dlugosc_tematu > 120
        || $dlugosc_tresci < 10 || $dlugosc_tresci > 2000
    ) {
        http_response_code(400);
        $kontakt_blad = 'Sprawdź poprawność pól: e-mail, temat (3-120 znaków) oraz treść (10-2000 znaków).';
        return;
    }

    $pelna_tresc = "Nadawca (Reply-To): {$email}\n"
        . "Temat klienta: {$temat}\n\n"
        . $tresc;

    $wyslano = WyslijMailSmtp($mail_to, 'Wiadomość z formularza kontaktowego', $pelna_tresc, $email);

    if (!$wyslano) {
        http_response_code(503);
        $kontakt_blad = 'Usługa pocztowa jest chwilowo niedostępna. Spróbuj ponownie później.';
        return;
    }

    $_SESSION['kontakt_ostatnia_wysylka'] = time();
    header('Location: index.php?idp=kontakt&wyslano=1', true, 303);
    exit;
}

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
function PrzypomnijHaslo(PDO $pdo_auth): void
{
    global $app_base_url, $reset_blad, $reset_email;

    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_POST['przypomnij_haslo'])) {
        return;
    }

    $token_post  = $_POST['csrf_public'] ?? null;
    $token_sesja = $_SESSION['csrf_public'] ?? null;

    if (!is_string($token_post) || !is_string($token_sesja) || $token_sesja === '' || !hash_equals($token_sesja, $token_post)) {
        http_response_code(403);
        exit('Błąd 403: Nieprawidłowy lub brakujący token CSRF.');
    }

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