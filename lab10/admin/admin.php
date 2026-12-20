<?php
$is_https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');

session_set_cookie_params([
    'lifetime' => 0,
    'path'     => '/',
    'secure'   => $is_https,
    'httponly' => true,
    'samesite' => 'Lax',
]);

session_start();

if (empty($_SESSION['csrf_admin']) || !is_string($_SESSION['csrf_admin'])) {
    $_SESSION['csrf_admin'] = bin2hex(random_bytes(32));
}

require_once __DIR__ . '/../vendor/autoload.php';

try {
    require_once __DIR__ . '/cfg_admin.php';
    require_once __DIR__ . '/../cfg_auth.php';
    require_once __DIR__ . '/kategorie.php';
} catch (PDOException $e) {
    error_log('Błąd połączenia z bazą w admin.php: ' . $e->getMessage());
    http_response_code(500);
    exit('Błąd serwera (500).');
}

function OczyscHtml(string $brudny_html): string
{
    $config = HTMLPurifier_Config::createDefault();
    $config->set('Core.Encoding', 'UTF-8');
    $config->set('HTML.Doctype', 'HTML 4.01 Transitional');

    $config->set(
        'HTML.Allowed',
        'div[class|id],section[class|id],article[class|id],header[class|id],footer[class|id],'
        . 'h1[class|id],h2[class|id],h3[class|id],h4[class|id],p[class|id],br,hr,'
        . 'strong,b,em,i,u,span[class|id],blockquote[class|id],pre,code,'
        . 'ul[class|id],ol[class|id],li[class|id],'
        . 'a[href|title|target|rel|class|id],'
        . 'img[src|alt|title|width|height|class|id],'
        . 'table[class|id],thead,tbody,tr,th[scope|class|id],td[class|id],'
        . 'iframe[src|width|height|title|frameborder|allow|allowfullscreen|class|id]'
    );

    $config->set('Attr.EnableID', true);
    $config->set('HTML.SafeIframe', true);
    $config->set('URI.SafeIframeRegexp', '%^https://www\.youtube\.com/embed/%');
    $config->set('URI.AllowedSchemes', ['http' => true, 'https' => true]);

    return (new HTMLPurifier($config))->purify($brudny_html);
}

function PoleCsrf(): string
{
    return '<input type="hidden" name="csrf_admin" value="'
        . htmlspecialchars($_SESSION['csrf_admin'], ENT_QUOTES, 'UTF-8')
        . '">';
}

function SprawdzCsrf(): bool
{
    $token_post = $_POST['csrf_admin'] ?? null;
    $token_sesja = $_SESSION['csrf_admin'] ?? null;

    if (!is_string($token_post) || !is_string($token_sesja) || $token_sesja === '') {
        return false;
    }

    return hash_equals($token_sesja, $token_post);
}

function WyczyscStanLogowaniaPanelu(): void
{
    unset(
        $_SESSION['admin_zalogowany'],
        $_SESSION['admin_id'],
        $_SESSION['admin_session_version']
    );
}

/**
 * Sprawdza, czy użytkownik jest zalogowany do panelu CMS oraz czy wersja sesji
 * (session_version) zgadza się z aktualną wartością w bazie danych.
 *
 * Skutek uboczny: w przypadku nieaktualnej lub niepełnej sesji czyści wyłącznie
 * klucze logowania panelu (nie usuwa wyboru produktu z sesji publicznej).
 *
 * @param PDO $pdo_auth Połączenie z bazą danych zawierającą tabelę admin_accounts.
 * @return bool Wartość true dla aktywnej i ważnej sesji administratora; false w przeciwnym razie.
 */
function SprawdzSesjeAdmina(PDO $pdo_auth): bool
{
    if (empty($_SESSION['admin_zalogowany'])
        || !isset($_SESSION['admin_id'], $_SESSION['admin_session_version'])
        || !is_int($_SESSION['admin_id'])
        || !is_int($_SESSION['admin_session_version'])
    ) {
        WyczyscStanLogowaniaPanelu();
        return false;
    }

    try {
        $stmt = $pdo_auth->prepare('SELECT session_version FROM admin_accounts WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $_SESSION['admin_id']]);
        $konto = $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log('Błąd weryfikacji sesji w admin.php: ' . $e->getMessage());
        http_response_code(500);
        exit('Błąd serwera (500).');
    }

    if ($konto === false || (int)$konto['session_version'] !== $_SESSION['admin_session_version']) {
        WyczyscStanLogowaniaPanelu();
        return false;
    }

    return true;
}

function FormularzLogowania(string $komunikat = ''): string
{
    $html = '';

    if ($komunikat !== '') {
        $html .= '<p class="error">' . htmlspecialchars($komunikat, ENT_QUOTES, 'UTF-8') . '</p>';
    }

    $html .= '<form class="cms-form" method="post" action="admin.php">';
    $html .= PoleCsrf();
    $html .= '<label for="login">Login:</label>';
    $html .= '<input type="text" id="login" name="login" required>';
    $html .= '<label for="haslo">Hasło:</label>';
    $html .= '<input type="password" id="haslo" name="haslo" required>';
    $html .= '<button type="submit" name="zaloguj" value="1">Zaloguj</button>';
    $html .= '</form>';
    $html .= '<p><a href="../reset_hasla.php">Nie pamiętam hasła</a></p>';

    return $html;
}

function ListaPodstron(PDO $pdo): string
{
    $stmt = $pdo->query('SELECT id, alias, page_title, status FROM page_list ORDER BY id');

    $html = '<p>';
    $html .= '<a href="admin.php?akcja=dodaj">Nowa podstrona</a> | ';
    $html .= '<a href="../index.php">Wróć do sklepu</a>';
    $html .= '</p>';

    $html .= '<table>';
    $html .= '<thead><tr>';
    $html .= '<th scope="col">ID</th>';
    $html .= '<th scope="col">Alias</th>';
    $html .= '<th scope="col">Tytuł</th>';
    $html .= '<th scope="col">Status</th>';
    $html .= '<th scope="col">Akcje</th>';
    $html .= '</tr></thead>';
    $html .= '<tbody>';

    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $id = (int)$row['id'];
        $alias = htmlspecialchars($row['alias'], ENT_QUOTES, 'UTF-8');
        $tytul = htmlspecialchars($row['page_title'], ENT_QUOTES, 'UTF-8');
        $status_tekst = ((int)$row['status'] === 1) ? 'Opublikowana (1)' : 'Szkic (0)';

        $html .= '<tr>';
        $html .= '<td>' . $id . '</td>';
        $html .= '<td>' . $alias . '</td>';
        $html .= '<td>' . $tytul . '</td>';
        $html .= '<td>' . $status_tekst . '</td>';
        $html .= '<td>';
        $html .= '<a href="admin.php?akcja=edytuj&amp;id=' . $id . '">Edytuj</a> | ';
        $html .= '<a href="admin.php?akcja=usun&amp;id=' . $id . '">Usuń</a>';
        $html .= '</td>';
        $html .= '</tr>';
    }

    $html .= '</tbody></table>';

    return $html;
}

function FormularzPodstrony(array $dane, bool $czy_edycja, string $blad = ''): string
{
    $tytul_naglowka  = $czy_edycja ? 'Edycja podstrony' : 'Nowa podstrona';
    $akcja_url       = $czy_edycja ? 'admin.php?akcja=edytuj&amp;id=' . (int)$dane['id'] : 'admin.php?akcja=dodaj';
    $nazwa_przycisku = $czy_edycja ? 'zapisz_edycje' : 'zapisz_nowa';
    $tekst_przycisku = $czy_edycja ? 'Zapisz zmiany' : 'Dodaj podstronę';

    $alias_escaped = htmlspecialchars($dane['alias'], ENT_QUOTES, 'UTF-8');
    $tytul_escaped = htmlspecialchars($dane['page_title'], ENT_QUOTES, 'UTF-8');
    $tresc_escaped = htmlspecialchars($dane['page_content'], ENT_QUOTES, 'UTF-8');
    $checked       = ((int)$dane['status'] === 1) ? ' checked' : '';

    $html = '<h2>' . $tytul_naglowka . '</h2>';

    if ($blad !== '') {
        $html .= '<p class="error">' . htmlspecialchars($blad, ENT_QUOTES, 'UTF-8') . '</p>';
    }

    $html .= '<form class="cms-form" method="post" action="' . $akcja_url . '">';
    $html .= PoleCsrf();

    if ($czy_edycja) {
        $html .= '<input type="hidden" name="id" value="' . (int)$dane['id'] . '">';
        $html .= '<label for="alias_readonly">Alias (bez możliwości zmiany):</label>';
        $html .= '<input type="text" id="alias_readonly" value="' . $alias_escaped . '" disabled readonly>';
    } else {
        $html .= '<label for="alias">Alias (1-20 małych liter a-z, cyfr lub łączników):</label>';
        $html .= '<input type="text" id="alias" name="alias" maxlength="20" pattern="[a-z0-9-]{1,20}" value="' . $alias_escaped . '" required>';
    }

    $html .= '<label for="page_title">Tytuł strony:</label>';
    $html .= '<input type="text" id="page_title" name="page_title" maxlength="255" value="' . $tytul_escaped . '" required>';

    $html .= '<label for="page_content">Treść HTML:</label>';
    $html .= '<textarea id="page_content" name="page_content" rows="12" required>' . $tresc_escaped . '</textarea>';

    $html .= '<label for="status"><input type="checkbox" id="status" name="status" value="1"' . $checked . '> Opublikowana (status = 1)</label>';

    $html .= '<button type="submit" name="' . $nazwa_przycisku . '" value="1">' . $tekst_przycisku . '</button>';
    $html .= '</form>';
    $html .= '<p><a href="admin.php">Powrót do listy</a></p>';

    return $html;
}

function EdytujPodstrone(PDO $pdo, int $id, array $nadpisane = [], string $blad = ''): string
{
    $stmt = $pdo->prepare('SELECT id, alias, page_title, page_content, status FROM page_list WHERE id = :id LIMIT 1');
    $stmt->execute(['id' => $id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($row === false) {
        http_response_code(404);
        return '<p class="error">Nie znaleziono podstrony o podanym ID.</p><p><a href="admin.php">Powrót do listy</a></p>';
    }

    if ($nadpisane !== []) {
        $row['page_title']   = $nadpisane['page_title'] ?? $row['page_title'];
        $row['page_content'] = $nadpisane['page_content'] ?? $row['page_content'];
        $row['status']       = $nadpisane['status'] ?? $row['status'];
    }

    return FormularzPodstrony($row, true, $blad);
}

function DodajNowaPodstrone(array $dane = [], string $blad = ''): string
{
    $domyslne = [
        'id'           => 0,
        'alias'        => $dane['alias'] ?? '',
        'page_title'   => $dane['page_title'] ?? '',
        'page_content' => $dane['page_content'] ?? '',
        'status'       => $dane['status'] ?? 1,
    ];

    return FormularzPodstrony($domyslne, false, $blad);
}

function UsunPodstrone(PDO $pdo, int $id, string $blad = ''): string
{
    $stmt = $pdo->prepare('SELECT id, alias, page_title FROM page_list WHERE id = :id LIMIT 1');
    $stmt->execute(['id' => $id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($row === false) {
        http_response_code(404);
        return '<p class="error">Nie znaleziono podstrony o podanym ID.</p><p><a href="admin.php">Powrót do listy</a></p>';
    }

    if ($row['alias'] === 'glowna') {
        http_response_code(409);
        return '<p class="error">Strony głównej (glowna) nie wolno usunąć.</p><p><a href="admin.php">Powrót do listy</a></p>';
    }

    $tytul_escaped = htmlspecialchars($row['page_title'], ENT_QUOTES, 'UTF-8');

    $html = '<h2>Potwierdzenie usunięcia podstrony</h2>';
    if ($blad !== '') {
        $html .= '<p class="error">' . htmlspecialchars($blad, ENT_QUOTES, 'UTF-8') . '</p>';
    }
    $html .= '<p>Czy na pewno chcesz usunąć podstronę <strong>#' . (int)$row['id'] . ' — ' . $tytul_escaped . '</strong>?</p>';
    $html .= '<form class="cms-form" method="post" action="admin.php?akcja=usun&amp;id=' . (int)$row['id'] . '">';
    $html .= PoleCsrf();
    $html .= '<input type="hidden" name="id" value="' . (int)$row['id'] . '">';
    $html .= '<button type="submit" name="potwierdz_usuniecie" value="1">Tak, usuń podstronę</button>';
    $html .= '</form>';
    $html .= '<p><a href="admin.php">Anuluj i wróć do listy</a></p>';

    return $html;
}

$blad_logowania = '';
$blad_edycji = '';
$blad_dodawania = '';
$blad_usuwania = '';
$dane_edycji = [];
$dane_nowej = [];
$blad_kategorii = '';
$dane_kategorii = [
    'id'    => 0,
    'nazwa' => '',
    'matka' => 'glowna',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!SprawdzCsrf()) {
        http_response_code(403);
        exit('Błąd 403: Nieprawidłowy lub brakujący token CSRF.');
    }

    if (isset($_POST['wyloguj'])) {
        if (!SprawdzSesjeAdmina($pdo_auth)) {
            http_response_code(403);
            exit('Błąd 403: Brak dostępu.');
        }

        WyczyscStanLogowaniaPanelu();
        unset($_SESSION['csrf_admin']);
        header('Location: admin.php', true, 303);
        exit;
    }

    if (isset($_POST['zaloguj'])) {
        $raw_login = $_POST['login'] ?? null;
        $raw_haslo = $_POST['haslo'] ?? null;

        if (!is_string($raw_login) || !is_string($raw_haslo) || trim($raw_login) === '') {
            http_response_code(400);
            $blad_logowania = 'Nieprawidłowy format danych logowania.';
        } else {
            try {
                $stmt = $pdo_auth->prepare(
                    'SELECT id, password_hash, session_version FROM admin_accounts WHERE login = :login LIMIT 1'
                );
                $stmt->execute(['login' => trim($raw_login)]);
                $konto = $stmt->fetch(PDO::FETCH_ASSOC);
            } catch (PDOException $e) {
                error_log('Błąd logowania w admin.php: ' . $e->getMessage());
                http_response_code(500);
                exit('Błąd serwera (500).');
            }

            if ($konto !== false && password_verify($raw_haslo, $konto['password_hash'])) {
                session_regenerate_id(true);
                $_SESSION['admin_zalogowany']      = true;
                $_SESSION['admin_id']              = (int)$konto['id'];
                $_SESSION['admin_session_version'] = (int)$konto['session_version'];
                $_SESSION['csrf_admin']            = bin2hex(random_bytes(32));
                header('Location: admin.php', true, 303);
                exit;
            } else {
                http_response_code(400);
                $blad_logowania = 'Nieprawidłowy login lub hasło';
            }
        }
    }

    if (isset($_POST['zapisz_edycje'])) {
        if (!SprawdzSesjeAdmina($pdo_auth)) {
            http_response_code(403);
            exit('Błąd 403: Brak dostępu do zapisu.');
        }

        $raw_id     = $_POST['id'] ?? null;
        $raw_tytul  = $_POST['page_title'] ?? null;
        $raw_tresc  = $_POST['page_content'] ?? null;
        $raw_status = $_POST['status'] ?? null;

        $id_ok     = !is_array($raw_id) && filter_var($raw_id, FILTER_VALIDATE_INT) !== false && (int)$raw_id >= 1;
        $status_ok = ($raw_status === null || $raw_status === '1');
        $tytul     = is_string($raw_tytul) ? trim($raw_tytul) : '';
        $tresc     = is_string($raw_tresc) ? $raw_tresc : '';
        $status    = ($raw_status === '1') ? 1 : 0;

        $dane_edycji = [
            'page_title'   => $tytul,
            'page_content' => $tresc,
            'status'       => $status,
        ];

        if (!$id_ok || !is_string($raw_tytul) || !is_string($raw_tresc) || !$status_ok
            || $tytul === '' || mb_strlen($tytul, 'UTF-8') > 255
        ) {
            http_response_code(400);
            $blad_edycji = 'Nieprawidłowe dane formularza.';
        } else {
            $czysty_html = OczyscHtml($tresc);
            if (trim($czysty_html) === '' || strlen($czysty_html) > 60000) {
                http_response_code(400);
                $blad_edycji = 'Treść po oczyszczeniu musi być niepusta i nie przekraczać 60 000 bajtów.';
            } else {
                try {
                    $stmt_check = $pdo_admin->prepare('SELECT alias FROM page_list WHERE id = :id LIMIT 1');
                    $stmt_check->execute(['id' => (int)$raw_id]);
                    $rekord = $stmt_check->fetch(PDO::FETCH_ASSOC);

                    if ($rekord === false) {
                        http_response_code(404);
                        $blad_edycji = 'Nie znaleziono podstrony.';
                    } elseif ($rekord['alias'] === 'glowna' && $status === 0) {
                        http_response_code(409);
                        $blad_edycji = 'Strony głównej (glowna) nie wolno wyłączyć.';
                    } else {
                        $stmt = $pdo_admin->prepare(
                            'UPDATE page_list SET page_title = :title, page_content = :content, status = :status WHERE id = :id'
                        );
                        $stmt->execute([
                            'title'   => $tytul,
                            'content' => $czysty_html,
                            'status'  => $status,
                            'id'      => (int)$raw_id,
                        ]);

                        header('Location: admin.php?komunikat=zapisano', true, 303);
                        exit;
                    }
                } catch (PDOException $e) {
                    error_log('Błąd UPDATE w admin.php: ' . $e->getMessage());
                    http_response_code(500);
                    exit('Błąd serwera (500).');
                }
            }
        }
    }

    if (isset($_POST['zapisz_nowa'])) {
        if (!SprawdzSesjeAdmina($pdo_auth)) {
            http_response_code(403);
            exit('Błąd 403: Brak dostępu do zapisu.');
        }

        $raw_alias  = $_POST['alias'] ?? null;
        $raw_tytul  = $_POST['page_title'] ?? null;
        $raw_tresc  = $_POST['page_content'] ?? null;
        $raw_status = $_POST['status'] ?? null;

        $status_ok = ($raw_status === null || $raw_status === '1');
        $alias     = is_string($raw_alias) ? trim($raw_alias) : '';
        $tytul     = is_string($raw_tytul) ? trim($raw_tytul) : '';
        $tresc     = is_string($raw_tresc) ? $raw_tresc : '';
        $status    = ($raw_status === '1') ? 1 : 0;

        $dane_nowej = [
            'alias'        => $alias,
            'page_title'   => $tytul,
            'page_content' => $tresc,
            'status'       => $status,
        ];

        if (!is_string($raw_alias) || !is_string($raw_tytul) || !is_string($raw_tresc) || !$status_ok
            || preg_match('/^[a-z0-9-]{1,20}$/', $alias) !== 1
            || $tytul === '' || mb_strlen($tytul, 'UTF-8') > 255
        ) {
            http_response_code(400);
            $blad_dodawania = 'Nieprawidłowe dane formularza (sprawdź alias oraz tytuł).';
        } else {
            $czysty_html = OczyscHtml($tresc);
            if (trim($czysty_html) === '' || strlen($czysty_html) > 60000) {
                http_response_code(400);
                $blad_dodawania = 'Treść po oczyszczeniu musi być niepusta i nie przekraczać 60 000 bajtów.';
            } else {
                try {
                    $stmt = $pdo_admin->prepare(
                        'INSERT INTO page_list (alias, page_title, page_content, status) VALUES (:alias, :title, :content, :status)'
                    );
                    $stmt->execute([
                        'alias'   => $alias,
                        'title'   => $tytul,
                        'content' => $czysty_html,
                        'status'  => $status,
                    ]);

                    header('Location: admin.php?komunikat=dodano', true, 303);
                    exit;
                } catch (PDOException $e) {
                    if ((int)($e->errorInfo[1] ?? 0) === 1062) {
                        http_response_code(409);
                        $blad_dodawania = 'Podany alias już istnieje w bazie danych.';
                    } else {
                        error_log('Błąd INSERT w admin.php: ' . $e->getMessage());
                        http_response_code(500);
                        exit('Błąd serwera (500).');
                    }
                }
            }
        }
    }

    if (isset($_POST['potwierdz_usuniecie'])) {
        if (!SprawdzSesjeAdmina($pdo_auth)) {
            http_response_code(403);
            exit('Błąd 403: Brak dostępu do zapisu.');
        }

        $raw_id = $_POST['id'] ?? null;
        $id_ok = !is_array($raw_id) && filter_var($raw_id, FILTER_VALIDATE_INT) !== false && (int)$raw_id >= 1;

        if (!$id_ok) {
            http_response_code(400);
            $blad_usuwania = 'Nieprawidłowy identyfikator podstrony.';
        } else {
            try {
                $stmt_check = $pdo_admin->prepare('SELECT alias FROM page_list WHERE id = :id LIMIT 1');
                $stmt_check->execute(['id' => (int)$raw_id]);
                $rekord = $stmt_check->fetch(PDO::FETCH_ASSOC);

                if ($rekord === false) {
                    http_response_code(404);
                    $blad_usuwania = 'Nie znaleziono podstrony o podanym ID.';
                } elseif ($rekord['alias'] === 'glowna') {
                    http_response_code(409);
                    $blad_usuwania = 'Strony głównej (glowna) nie wolno usunąć.';
                } else {
                    $stmt = $pdo_admin->prepare('DELETE FROM page_list WHERE id = :id');
                    $stmt->execute(['id' => (int)$raw_id]);

                    header('Location: admin.php?komunikat=usunieto', true, 303);
                    exit;
                }
            } catch (PDOException $e) {
                error_log('Błąd DELETE w admin.php: ' . $e->getMessage());
                http_response_code(500);
                exit('Błąd serwera (500).');
            }
        }
    }

    if (isset($_POST['kat_zapisz_nowa'])) {
        if (!SprawdzSesjeAdmina($pdo_auth)) {
            http_response_code(403);
            exit('Błąd 403: Brak dostępu do zapisu.');
        }

        $wszystkie = PobierzKategorie($pdo_admin);
        $wynik = WalidujDaneKategorii($_POST['nazwa'] ?? null, $_POST['matka'] ?? null, $wszystkie, null);

        $dane_kategorii = [
            'id'    => 0,
            'nazwa' => $wynik['nazwa'],
            'matka' => is_string($_POST['matka'] ?? null) ? $_POST['matka'] : 'glowna',
        ];

        if (!$wynik['ok']) {
            http_response_code(400);
            $blad_kategorii = $wynik['blad'];
        } else {
            DodajKategorie($pdo_admin, $wynik['nazwa'], $wynik['matka']);
            header('Location: admin.php?akcja=kategorie&komunikat=kat_dodano', true, 303);
            exit;
        }
    }

    if (isset($_POST['kat_zapisz_edycje'])) {
        if (!SprawdzSesjeAdmina($pdo_auth)) {
            http_response_code(403);
            exit('Błąd 403: Brak dostępu do zapisu.');
        }

        $raw_id = $_POST['id'] ?? null;
        $id_ok = !is_array($raw_id) && filter_var($raw_id, FILTER_VALIDATE_INT) !== false && (int)$raw_id >= 1;

        if (!$id_ok) {
            http_response_code(400);
            $blad_kategorii = 'Nieprawidłowy identyfikator kategorii.';
        } else {
            $edit_id = (int)$raw_id;
            $istnieje = PobierzKategoriePoId($pdo_admin, $edit_id);

            if ($istnieje === null) {
                http_response_code(404);
                $blad_kategorii = 'Nie znaleziono kategorii o podanym ID.';
            } else {
                $wszystkie = PobierzKategorie($pdo_admin);
                $wynik = WalidujDaneKategorii($_POST['nazwa'] ?? null, $_POST['matka'] ?? null, $wszystkie, $edit_id);

                $dane_kategorii = [
                    'id'    => $edit_id,
                    'nazwa' => $wynik['nazwa'],
                    'matka' => is_string($_POST['matka'] ?? null) ? $_POST['matka'] : 'glowna',
                ];

                if (!$wynik['ok']) {
                    http_response_code(400);
                    $blad_kategorii = $wynik['blad'];
                } else {
                    ZaktualizujKategorie($pdo_admin, $edit_id, $wynik['nazwa'], $wynik['matka']);
                    header('Location: admin.php?akcja=kategorie&komunikat=kat_zapisano', true, 303);
                    exit;
                }
            }
        }
    }

    if (isset($_POST['kat_potwierdz_usuniecie'])) {
        if (!SprawdzSesjeAdmina($pdo_auth)) {
            http_response_code(403);
            exit('Błąd 403: Brak dostępu do zapisu.');
        }

        $raw_id = $_POST['id'] ?? null;
        $id_ok = !is_array($raw_id) && filter_var($raw_id, FILTER_VALIDATE_INT) !== false && (int)$raw_id >= 1;

        if (!$id_ok) {
            http_response_code(400);
            $blad_kategorii = 'Nieprawidłowy identyfikator kategorii.';
        } else {
            $del_id = (int)$raw_id;
            $istnieje = PobierzKategoriePoId($pdo_admin, $del_id);

            if ($istnieje === null) {
                http_response_code(404);
                $blad_kategorii = 'Nie znaleziono kategorii o podanym ID.';
            } elseif (CzyKategoriaMaDzieci($pdo_admin, $del_id)) {
                http_response_code(409);
                $blad_kategorii = 'Nie można usunąć kategorii, która posiada podkategorie.';
            } else {
                UsunKategorie($pdo_admin, $del_id);
                header('Location: admin.php?akcja=kategorie&komunikat=kat_usunieto', true, 303);
                exit;
            }
        }
    }
}

$czy_zalogowany = SprawdzSesjeAdmina($pdo_auth);

$dozwolone_akcje = ['lista', 'dodaj', 'edytuj', 'usun', 'kategorie', 'kat_dodaj', 'kat_edytuj', 'kat_usun'];
$raw_akcja = $_GET['akcja'] ?? 'lista';
$akcja = (is_string($raw_akcja) && in_array($raw_akcja, $dozwolone_akcje, true)) ? $raw_akcja : 'lista';
?>
<!DOCTYPE html>
<html lang="pl">
<head>
    <meta charset="UTF-8">
    <title>Panel CMS</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="stylesheet" href="../css/style.css">
</head>
<body>
    <main class="catalog">
        <h1>Panel CMS</h1>
        <?php if (!$czy_zalogowany): ?>
            <?php echo FormularzLogowania($blad_logowania); ?>
            <p><a href="../index.php">Wróć do sklepu</a></p>
        <?php else: ?>
            <form class="cms-form" method="post" action="admin.php">
                <?php echo PoleCsrf(); ?>
                <button type="submit" name="wyloguj" value="1">Wyloguj</button>
            </form>
            <p>
                <a href="admin.php">Podstrony</a>
                <a href="admin.php?akcja=kategorie">Kategorie</a>
            </p>
            <?php
            switch ($akcja) {
                case 'dodaj':
                    echo DodajNowaPodstrone($dane_nowej, $blad_dodawania);
                    break;
                case 'edytuj':
                    $raw_get_id = $_GET['id'] ?? null;
                    $edit_id = (!is_array($raw_get_id) && filter_var($raw_get_id, FILTER_VALIDATE_INT) !== false)
                        ? (int)$raw_get_id
                        : 0;
                    echo EdytujPodstrone($pdo_admin, $edit_id, $dane_edycji, $blad_edycji);
                    break;
                case 'usun':
                    $raw_get_id = $_GET['id'] ?? null;
                    $del_id = (!is_array($raw_get_id) && filter_var($raw_get_id, FILTER_VALIDATE_INT) !== false)
                        ? (int)$raw_get_id
                        : 0;
                    echo UsunPodstrone($pdo_admin, $del_id, $blad_usuwania);
                    break;
case 'kategorie':
                    $kom = $_GET['komunikat'] ?? '';
                    if ($kom === 'kat_dodano') {
                        echo '<p class="success">Nowa kategoria została dodana.</p>';
                    } elseif ($kom === 'kat_zapisano') {
                        echo '<p class="success">Zmiany w kategorii zostały zapisane.</p>';
                    } elseif ($kom === 'kat_usunieto') {
                        echo '<p class="success">Kategoria została usunięta.</p>';
                    }
                    echo ListaKategorii(PobierzKategorie($pdo_admin));
                    break;
                case 'kat_dodaj':
                    echo FormularzKategorii(PobierzKategorie($pdo_admin), $dane_kategorii, false, $blad_kategorii);
                    break;
                case 'kat_edytuj':
                    $raw_get_id = $_GET['id'] ?? null;
                    $edit_id = (!is_array($raw_get_id) && filter_var($raw_get_id, FILTER_VALIDATE_INT) !== false)
                        ? (int)$raw_get_id
                        : 0;
                    $wszystkie = PobierzKategorie($pdo_admin);
                    if ($blad_kategorii === '') {
                        $rekord = ($edit_id >= 1) ? PobierzKategoriePoId($pdo_admin, $edit_id) : null;
                        if ($rekord === null) {
                            http_response_code($edit_id >= 1 ? 404 : 400);
                            echo '<p class="error">Nie znaleziono kategorii o podanym ID.</p>';
                            echo '<p><a href="admin.php?akcja=kategorie">Powrót do kategorii</a></p>';
                            break;
                        }
                        $dane_kategorii = [
                            'id'    => $rekord['id'],
                            'nazwa' => $rekord['nazwa'],
                            'matka' => ($rekord['matka'] === null) ? 'glowna' : (string)$rekord['matka'],
                        ];
                    }
                    echo FormularzKategorii($wszystkie, $dane_kategorii, true, $blad_kategorii);
                    break;
                case 'kat_usun':
                    $raw_get_id = $_GET['id'] ?? null;
                    $del_id = (!is_array($raw_get_id) && filter_var($raw_get_id, FILTER_VALIDATE_INT) !== false)
                        ? (int)$raw_get_id
                        : 0;
                    echo PotwierdzUsuniecieKategorii($pdo_admin, $del_id, $blad_kategorii);
                    break;
                default:
                    $kom = $_GET['komunikat'] ?? '';
                    if ($kom === 'zapisano') {
                        echo '<p>Zmiany zostały zapisane.</p>';
                    } elseif ($kom === 'dodano') {
                        echo '<p>Nowa podstrona została dodana.</p>';
                    } elseif ($kom === 'usunieto') {
                        echo '<p>Podstrona została usunięta.</p>';
                    }
                    echo ListaPodstron($pdo_admin);
                    break;
            }
            ?>
        <?php endif; ?>
    </main>
</body>
</html>