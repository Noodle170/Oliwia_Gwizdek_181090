<?php
header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');

require_once __DIR__ . '/contact.php';

try {
    require_once __DIR__ . '/cfg_auth.php';
} catch (PDOException $e) {
    error_log('Błąd połączenia z bazą w reset_hasla.php: ' . $e->getMessage());
    http_response_code(500);
    exit('Błąd serwera (500).');
}

PrzypomnijHaslo($pdo_auth);

$ustaw_blad = '';
$tryb_ustawiania = false;
$token_formularza = '';

function SprawdzFormatTokenu($token): bool
{
    return is_string($token) && preg_match('/^[0-9a-f]{64}$/', $token) === 1;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ustaw_nowe_haslo'])) {
    $token_post  = $_POST['csrf_public'] ?? null;
    $token_sesja = $_SESSION['csrf_public'] ?? null;

    if (!is_string($token_post) || !is_string($token_sesja) || $token_sesja === '' || !hash_equals($token_sesja, $token_post)) {
        http_response_code(403);
        exit('Błąd 403: Nieprawidłowy lub brakujący token CSRF.');
    }

    $raw_token  = $_POST['token'] ?? null;
    $raw_haslo1 = $_POST['haslo1'] ?? null;
    $raw_haslo2 = $_POST['haslo2'] ?? null;

    if (!SprawdzFormatTokenu($raw_token)) {
        http_response_code(400);
        $ustaw_blad = 'Nieprawidłowy lub wygasły link resetu hasła.';
    } elseif (!is_string($raw_haslo1) || !is_string($raw_haslo2)) {
        http_response_code(400);
        $tryb_ustawiania = true;
        $token_formularza = $raw_token;
        $ustaw_blad = 'Nieprawidłowy format danych.';
    } else {
        $tryb_ustawiania = true;
        $token_formularza = $raw_token;

        $dlugosc_znakow = mb_strlen($raw_haslo1, 'UTF-8');
        $dlugosc_bajtow = strlen($raw_haslo1);

        if ($raw_haslo1 !== $raw_haslo2) {
            http_response_code(400);
            $ustaw_blad = 'Podane hasła nie są identyczne.';
        } elseif ($dlugosc_znakow < 12 || $dlugosc_bajtow > 72) {
            http_response_code(400);
            $ustaw_blad = 'Hasło musi mieć co najmniej 12 znaków i maksymalnie 72 bajty.';
        } else {
            $token_hash = hash('sha256', $raw_token);
            $nowe_haslo_hash = password_hash($raw_haslo1, PASSWORD_DEFAULT);

            try {
                $stmt = $pdo_auth->prepare(
                    'UPDATE admin_accounts '
                    . 'SET password_hash = :pass_hash, '
                    . '    reset_token_hash = NULL, '
                    . '    reset_expires_at = NULL, '
                    . '    session_version = session_version + 1 '
                    . 'WHERE reset_token_hash = :token_hash '
                    . '  AND reset_expires_at > UTC_TIMESTAMP()'
                );
                $stmt->execute([
                    'pass_hash'  => $nowe_haslo_hash,
                    'token_hash' => $token_hash,
                ]);

                if ($stmt->rowCount() === 1) {
                    $_SESSION['csrf_public'] = bin2hex(random_bytes(32));
                    header('Location: admin/admin.php', true, 303);
                    exit;
                }

                http_response_code(400);
                $tryb_ustawiania = false;
                $ustaw_blad = 'Kod resetu jest niepoprawny, zużyty lub wygasł.';
            } catch (PDOException $e) {
                error_log('Błąd UPDATE hasła w reset_hasla.php: ' . $e->getMessage());
                http_response_code(500);
                exit('Błąd serwera (500).');
            }
        }
    }
} elseif ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['token'])) {
    $raw_token = $_GET['token'];

    if (!SprawdzFormatTokenu($raw_token)) {
        http_response_code(400);
        $ustaw_blad = 'Kod resetu jest niepoprawny, zużyty lub wygasł.';
    } else {
        $token_hash = hash('sha256', $raw_token);

        try {
            $stmt = $pdo_auth->prepare(
                'SELECT id FROM admin_accounts '
                . 'WHERE reset_token_hash = :token_hash '
                . '  AND reset_expires_at > UTC_TIMESTAMP() '
                . 'LIMIT 1'
            );
            $stmt->execute(['token_hash' => $token_hash]);
            $konto = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($konto !== false) {
                $tryb_ustawiania = true;
                $token_formularza = $raw_token;
            } else {
                http_response_code(400);
                $ustaw_blad = 'Kod resetu jest niepoprawny, zużyty lub wygasł.';
            }
        } catch (PDOException $e) {
            error_log('Błąd SELECT tokenu w reset_hasla.php: ' . $e->getMessage());
            http_response_code(500);
            exit('Błąd serwera (500).');
        }
    }
}

$csrf_esc = htmlspecialchars($_SESSION['csrf_public'], ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="pl">
<head>
    <meta charset="UTF-8">
    <title>Reset hasła</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="stylesheet" href="css/style.css">
</head>
<body>
    <main class="catalog">
        <h1>Reset hasła</h1>

        <?php if ($tryb_ustawiania): ?>
            <?php if ($ustaw_blad !== ''): ?>
                <p class="error"><?php echo htmlspecialchars($ustaw_blad, ENT_QUOTES, 'UTF-8'); ?></p>
            <?php endif; ?>

            <form class="cms-form" method="post" action="reset_hasla.php">
                <input type="hidden" name="csrf_public" value="<?php echo $csrf_esc; ?>">
                <input type="hidden" name="token" value="<?php echo htmlspecialchars($token_formularza, ENT_QUOTES, 'UTF-8'); ?>">

                <label for="haslo1">Nowe hasło (min. 12 znaków, maks. 72 bajty):</label>
                <input type="password" id="haslo1" name="haslo1" minlength="12" maxlength="72" required>

                <label for="haslo2">Powtórz nowe hasło:</label>
                <input type="password" id="haslo2" name="haslo2" minlength="12" maxlength="72" required>

                <button type="submit" name="ustaw_nowe_haslo" value="1">Zapisz nowe hasło</button>
            </form>
        <?php else: ?>
            <?php if (isset($_GET['wyslano']) && $_GET['wyslano'] === '1'): ?>
                <p class="success">Jeśli adres należy do konta, sprawdź skrzynkę.</p>
            <?php endif; ?>

            <?php if ($reset_blad !== ''): ?>
                <p class="error"><?php echo htmlspecialchars($reset_blad, ENT_QUOTES, 'UTF-8'); ?></p>
            <?php endif; ?>

            <?php if ($ustaw_blad !== ''): ?>
                <p class="error"><?php echo htmlspecialchars($ustaw_blad, ENT_QUOTES, 'UTF-8'); ?></p>
            <?php endif; ?>

            <form class="cms-form" method="post" action="reset_hasla.php">
                <input type="hidden" name="csrf_public" value="<?php echo $csrf_esc; ?>">

                <label for="reset_email">Adres e-mail konta:</label>
                <input type="email" id="reset_email" name="email" value="<?php echo htmlspecialchars($reset_email, ENT_QUOTES, 'UTF-8'); ?>" required>

                <button type="submit" name="przypomnij_haslo" value="1">Wyślij link resetujący</button>
            </form>
        <?php endif; ?>

        <p><a href="admin/admin.php">Wróć do logowania</a></p>
    </main>
</body>
</html>