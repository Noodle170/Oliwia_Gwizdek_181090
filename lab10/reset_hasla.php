<?php
require_once __DIR__ . '/cfg_auth.php';
require_once __DIR__ . '/contact.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['przypomnij_haslo'])) {
    PrzypomnijHaslo($pdo_auth);
}

$raw_token = $_GET['token'] ?? null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ustaw_nowe_haslo'])) {
    $raw_token = $_POST['token'] ?? null;
}

$token_ok = is_string($raw_token) && preg_match('/^[a-f0-9]{64}$/', $raw_token) === 1;
$token = $token_ok ? $raw_token : '';
$haslo_blad = '';
$token_wazny = false;
$konto_id = 0;

if ($token_ok) {
    $token_hash = hash('sha256', $token);
    try {
        $stmt = $pdo_auth->prepare(
            'SELECT id FROM admin_accounts '
            . 'WHERE reset_token_hash = :hash AND reset_expires_at > UTC_TIMESTAMP() '
            . 'LIMIT 1'
        );
        $stmt->execute(['hash' => $token_hash]);
        $konto = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($konto !== false) {
            $token_wazny = true;
            $konto_id = (int)$konto['id'];
        }
    } catch (PDOException $e) {
        error_log('Błąd sprawdzania tokenu w reset_hasla.php: ' . $e->getMessage());
        http_response_code(500);
        exit('Błąd serwera (500).');
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ustaw_nowe_haslo'])) {
    WymagajCsrfPublic();

    if (!$token_wazny) {
        http_response_code(400);
        $haslo_blad = 'Link do resetu hasła jest nieprawidłowy lub wygasł.';
    } else {
        $nowe_haslo = $_POST['nowe_haslo'] ?? null;
        $powtorz_haslo = $_POST['powtorz_haslo'] ?? null;

        if (!is_string($nowe_haslo) || !is_string($powtorz_haslo)) {
            http_response_code(400);
            $haslo_blad = 'Nieprawidłowy format hasła.';
        } elseif (strlen($nowe_haslo) < 8) {
            http_response_code(400);
            $haslo_blad = 'Hasło musi mieć co najmniej 8 znaków.';
        } elseif ($nowe_haslo !== $powtorz_haslo) {
            http_response_code(400);
            $haslo_blad = 'Podane hasła nie są identyczne.';
        } else {
            try {
                $nowy_hash = password_hash($nowe_haslo, PASSWORD_DEFAULT);
                $upd = $pdo_auth->prepare(
                    'UPDATE admin_accounts '
                    . 'SET password_hash = :pwd, '
                    . 'reset_token_hash = NULL, '
                    . 'reset_expires_at = NULL, '
                    . 'session_version = session_version + 1 '
                    . 'WHERE id = :id'
                );
                $upd->execute([
                    'pwd' => $nowy_hash,
                    'id'  => $konto_id,
                ]);

                header('Location: reset_hasla.php?zmieniono=1', true, 303);
                exit;
            } catch (PDOException $e) {
                error_log('Błąd aktualizacji hasła w reset_hasla.php: ' . $e->getMessage());
                http_response_code(500);
                exit('Błąd serwera (500).');
            }
        }
    }
}

$csrf_esc = htmlspecialchars($_SESSION['csrf_public'], ENT_QUOTES, 'UTF-8');
$email_esc = htmlspecialchars($reset_email, ENT_QUOTES, 'UTF-8');
$token_esc = htmlspecialchars($token, ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="pl">
<head>
    <meta charset="UTF-8">
    <title>Reset hasła — Panel CMS</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="stylesheet" href="css/style.css">
</head>
<body>
    <main class="catalog">
        <h1>Reset hasła do panelu CMS</h1>

        <?php if (isset($_GET['zmieniono']) && $_GET['zmieniono'] === '1'): ?>
            <p class="success">Hasło zostało zmienione. Możesz teraz zalogować się do panelu.</p>
            <p><a href="admin/admin.php">Przejdź do logowania</a></p>

        <?php elseif (isset($_GET['wyslano']) && $_GET['wyslano'] === '1'): ?>
            <p class="success">Jeśli podany adres e-mail istnieje w systemie, wysłaliśmy na niego link do resetu hasła.</p>
            <p><a href="admin/admin.php">Wróć do logowania</a></p>

        <?php elseif ($token_ok): ?>
            <?php if (!$token_wazny): ?>
                <p class="error">Link do resetu hasła jest nieprawidłowy lub wygasł.</p>
                <p><a href="reset_hasla.php">Wyślij nowy link</a></p>
            <?php else: ?>
                <?php if ($haslo_blad !== ''): ?>
                    <p class="error"><?php echo htmlspecialchars($haslo_blad, ENT_QUOTES, 'UTF-8'); ?></p>
                <?php endif; ?>

                <form class="cms-form" method="post" action="reset_hasla.php">
                    <input type="hidden" name="csrf_public" value="<?php echo $csrf_esc; ?>">
                    <input type="hidden" name="token" value="<?php echo $token_esc; ?>">

                    <label for="nowe_haslo">Nowe hasło (min. 8 znaków):</label>
                    <input type="password" id="nowe_haslo" name="nowe_haslo" minlength="8" required>

                    <label for="powtorz_haslo">Powtórz nowe hasło:</label>
                    <input type="password" id="powtorz_haslo" name="powtorz_haslo" minlength="8" required>

                    <button type="submit" name="ustaw_nowe_haslo" value="1">Ustaw nowe hasło</button>
                </form>
            <?php endif; ?>

        <?php else: ?>
            <?php if ($reset_blad !== ''): ?>
                <p class="error"><?php echo htmlspecialchars($reset_blad, ENT_QUOTES, 'UTF-8'); ?></p>
            <?php endif; ?>

            <form class="cms-form" method="post" action="reset_hasla.php">
                <input type="hidden" name="csrf_public" value="<?php echo $csrf_esc; ?>">

                <label for="reset_email">Adres e-mail konta administratora:</label>
                <input type="email" id="reset_email" name="email" value="<?php echo $email_esc; ?>" required>

                <button type="submit" name="przypomnij_haslo" value="1">Wyślij link do resetu hasła</button>
            </form>
            <p><a href="admin/admin.php">Wróć do logowania</a></p>
        <?php endif; ?>
    </main>
</body>
</html>