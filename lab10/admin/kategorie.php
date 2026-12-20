<?php
declare(strict_types=1);

/* 1. OPERACJE NA BAZIE DANYCH */

function PobierzKategorie(PDO $pdo): array
{
    $stmt = $pdo->query('SELECT id, matka, nazwa FROM kategorie ORDER BY nazwa, id');
    $wynik = [];

    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $wynik[] = [
            'id'    => (int)$row['id'],
            'matka' => ($row['matka'] === null) ? null : (int)$row['matka'],
            'nazwa' => (string)$row['nazwa'],
        ];
    }

    return $wynik;
}

function PogrupujKategorieWedlugMatki(array $kategorie): array
{
    $grupy = [];

    foreach ($kategorie as $kat) {
        $klucz_rodzica = ($kat['matka'] === null) ? 0 : $kat['matka'];
        $grupy[$klucz_rodzica][] = $kat;
    }

    return $grupy;
}

function PobierzKategoriePoId(PDO $pdo, int $id): ?array
{
    $stmt = $pdo->prepare('SELECT id, matka, nazwa FROM kategorie WHERE id = :id LIMIT 1');
    $stmt->execute(['id' => $id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($row === false) {
        return null;
    }

    return [
        'id'    => (int)$row['id'],
        'matka' => ($row['matka'] === null) ? null : (int)$row['matka'],
        'nazwa' => (string)$row['nazwa'],
    ];
}

function CzyKategoriaMaDzieci(PDO $pdo, int $id): bool
{
    $stmt = $pdo->prepare('SELECT 1 FROM kategorie WHERE matka = :id LIMIT 1');
    $stmt->execute(['id' => $id]);

    return $stmt->fetchColumn() !== false;
}

function DodajKategorie(PDO $pdo, string $nazwa, ?int $matka): void
{
    $stmt = $pdo->prepare('INSERT INTO kategorie (matka, nazwa) VALUES (:matka, :nazwa)');
    $stmt->bindValue(':nazwa', $nazwa, PDO::PARAM_STR);
    if ($matka === null) {
        $stmt->bindValue(':matka', null, PDO::PARAM_NULL);
    } else {
        $stmt->bindValue(':matka', $matka, PDO::PARAM_INT);
    }
    $stmt->execute();
}

function ZaktualizujKategorie(PDO $pdo, int $id, string $nazwa, ?int $matka): void
{
    $stmt = $pdo->prepare('UPDATE kategorie SET matka = :matka, nazwa = :nazwa WHERE id = :id');
    $stmt->bindValue(':nazwa', $nazwa, PDO::PARAM_STR);
    $stmt->bindValue(':id', $id, PDO::PARAM_INT);
    if ($matka === null) {
        $stmt->bindValue(':matka', null, PDO::PARAM_NULL);
    } else {
        $stmt->bindValue(':matka', $matka, PDO::PARAM_INT);
    }
    $stmt->execute();
}

function UsunKategorie(PDO $pdo, int $id): void
{
    $stmt = $pdo->prepare('DELETE FROM kategorie WHERE id = :id');
    $stmt->execute(['id' => $id]);
}

/* 2. REGUŁY ZAPISU I WALIDACJI */

function CzyTworzyCykl(array $mapa_rodzicow, int $id_kategorii, ?int $proponowana_matka): bool
{
    if ($proponowana_matka === null) {
        return false;
    }

    $odwiedzone = [];
    $biezace_id = $proponowana_matka;

    while ($biezace_id !== null) {
        if ($biezace_id === $id_kategorii) {
            return true;
        }

        if (isset($odwiedzone[$biezace_id])) {
            return true;
        }

        $odwiedzone[$biezace_id] = true;
        $biezace_id = $mapa_rodzicow[$biezace_id] ?? null;
    }

    return false;
}

function WalidujDaneKategorii(
    $raw_nazwa,
    $raw_matka,
    array $wszystkie_kategorie,
    ?int $edytowane_id = null
): array {
    if (!is_string($raw_nazwa) || !is_string($raw_matka)) {
        return [
            'ok'    => false,
            'nazwa' => '',
            'matka' => null,
            'blad'  => 'Nieprawidłowy format danych formularza.',
        ];
    }

    $nazwa = trim($raw_nazwa);
    $dlugosc = mb_strlen($nazwa, 'UTF-8');

    if ($dlugosc < 1 || $dlugosc > 100) {
        return [
            'ok'    => false,
            'nazwa' => $nazwa,
            'matka' => null,
            'blad'  => 'Nazwa kategorii musi mieć od 1 do 100 znaków.',
        ];
    }

    $mapa_rodzicow = [];
    foreach ($wszystkie_kategorie as $kat) {
        $mapa_rodzicow[$kat['id']] = $kat['matka'];
    }

    $matka = null;
    if ($raw_matka === 'glowna') {
        $matka = null;
    } elseif (filter_var($raw_matka, FILTER_VALIDATE_INT) !== false && (int)$raw_matka >= 1) {
        $matka_id = (int)$raw_matka;
        if (!array_key_exists($matka_id, $mapa_rodzicow)) {
            return [
                'ok'    => false,
                'nazwa' => $nazwa,
                'matka' => null,
                'blad'  => 'Wybrana kategoria nadrzędna nie istnieje.',
            ];
        }
        $matka = $matka_id;
    } else {
        return [
            'ok'    => false,
            'nazwa' => $nazwa,
            'matka' => null,
            'blad'  => 'Wybierz poprawną kategorię nadrzędną (lub jawnie „Kategoria główna”).',
        ];
    }

    if ($edytowane_id !== null && CzyTworzyCykl($mapa_rodzicow, $edytowane_id, $matka)) {
        return [
            'ok'    => false,
            'nazwa' => $nazwa,
            'matka' => $matka,
            'blad'  => 'Nie można przenieść kategorii do samej siebie ani do jej potomka (cykl).',
        ];
    }

    return [
        'ok'    => true,
        'nazwa' => $nazwa,
        'matka' => $matka,
        'blad'  => '',
    ];
}

/* 3. KOD WIDOKU (REKURENCJA I FORMULARZE) */

function RenderujDrzewoKategorii(array $grupy, ?int $rodzic_id = null): string
{
    $klucz = ($rodzic_id === null) ? 0 : $rodzic_id;

    if (empty($grupy[$klucz])) {
        return '';
    }

    $html = '<ul class="category-tree">';

    foreach ($grupy[$klucz] as $kat) {
        $id = $kat['id'];
        $nazwa_esc = htmlspecialchars($kat['nazwa'], ENT_QUOTES, 'UTF-8');

        $html .= '<li>';
        $html .= '<strong>' . $nazwa_esc . '</strong> (#' . $id . ') ';
        $html .= '<a href="admin.php?akcja=kat_edytuj&amp;id=' . $id . '">Edytuj</a> | ';
        $html .= '<a href="admin.php?akcja=kat_usun&amp;id=' . $id . '">Usuń</a>';

        $dzieci_html = RenderujDrzewoKategorii($grupy, $id);
        if ($dzieci_html !== '') {
            $html .= $dzieci_html;
        }

        $html .= '</li>';
    }

    $html .= '</ul>';

    return $html;
}

function ListaKategorii(array $kategorie): string
{
    $html = '<h2>Kategorie</h2>';
    $html .= '<p>';
    $html .= '<a href="admin.php?akcja=kat_dodaj">Nowa kategoria</a> | ';
    $html .= '<a href="admin.php">Powrót do podstron</a>';
    $html .= '</p>';

    if ($kategorie === []) {
        $html .= '<p>Brak kategorii</p>';
        return $html;
    }

    $grupy = PogrupujKategorieWedlugMatki($kategorie);
    $html .= RenderujDrzewoKategorii($grupy, null);

    return $html;
}

function FormularzKategorii(
    array $wszystkie_kategorie,
    array $dane,
    bool $czy_edycja,
    string $blad = ''
): string {
    $tytul     = $czy_edycja ? 'Edycja kategorii' : 'Nowa kategoria';
    $akcja_url = $czy_edycja
        ? 'admin.php?akcja=kat_edytuj&amp;id=' . (int)$dane['id']
        : 'admin.php?akcja=kat_dodaj';
    $przycisk  = $czy_edycja ? 'kat_zapisz_edycje' : 'kat_zapisz_nowa';
    $etykieta  = $czy_edycja ? 'Zapisz zmiany' : 'Dodaj kategorię';

    $nazwa_esc = htmlspecialchars($dane['nazwa'], ENT_QUOTES, 'UTF-8');

    $html = '<h2>' . $tytul . '</h2>';

    if ($blad !== '') {
        $html .= '<p class="error">' . htmlspecialchars($blad, ENT_QUOTES, 'UTF-8') . '</p>';
    }

    $html .= '<form class="cms-form" method="post" action="' . $akcja_url . '">';
    $html .= PoleCsrf();

    if ($czy_edycja) {
        $html .= '<input type="hidden" name="id" value="' . (int)$dane['id'] . '">';
    }

    $html .= '<label for="kat_nazwa">Nazwa kategorii (1-100 znaków):</label>';
    $html .= '<input type="text" id="kat_nazwa" name="nazwa" maxlength="100" value="' . $nazwa_esc . '" required>';

    $html .= '<label for="kat_matka">Kategoria nadrzędna:</label>';
    $html .= '<select id="kat_matka" name="matka" required>';
    $wybrana_glowna = ($dane['matka'] === 'glowna') ? ' selected' : '';
    $html .= '<option value="glowna"' . $wybrana_glowna . '>Kategoria główna</option>';

    foreach ($wszystkie_kategorie as $kat) {
        $wybrana = ($dane['matka'] === (string)$kat['id']) ? ' selected' : '';
        $html .= '<option value="' . $kat['id'] . '"' . $wybrana . '>'
            . htmlspecialchars($kat['nazwa'], ENT_QUOTES, 'UTF-8')
            . ' (#' . $kat['id'] . ')</option>';
    }

    $html .= '</select>';
    $html .= '<button type="submit" name="' . $przycisk . '" value="1">' . $etykieta . '</button>';
    $html .= '</form>';
    $html .= '<p><a href="admin.php?akcja=kategorie">Powrót do kategorii</a></p>';

    return $html;
}

function PotwierdzUsuniecieKategorii(PDO $pdo, int $id, string $blad = ''): string
{
    if ($id < 1) {
        http_response_code(400);
        return '<p class="error">Nieprawidłowy identyfikator kategorii.</p>'
            . '<p><a href="admin.php?akcja=kategorie">Powrót do kategorii</a></p>';
    }

    $kat = PobierzKategoriePoId($pdo, $id);
    if ($kat === null) {
        http_response_code(404);
        return '<p class="error">Nie znaleziono kategorii o podanym ID.</p>'
            . '<p><a href="admin.php?akcja=kategorie">Powrót do kategorii</a></p>';
    }

    if (CzyKategoriaMaDzieci($pdo, $id)) {
        http_response_code(409);
        return '<p class="error">Nie można usunąć kategorii, która posiada podkategorie. Najpierw usuń lub przenieś jej dzieci.</p>'
            . '<p><a href="admin.php?akcja=kategorie">Powrót do kategorii</a></p>';
    }

    $nazwa_esc = htmlspecialchars($kat['nazwa'], ENT_QUOTES, 'UTF-8');

    $html = '<h2>Potwierdzenie usunięcia kategorii</h2>';
    if ($blad !== '') {
        $html .= '<p class="error">' . htmlspecialchars($blad, ENT_QUOTES, 'UTF-8') . '</p>';
    }
    $html .= '<p>Czy na pewno chcesz usunąć kategorię <strong>#' . $id . ' — ' . $nazwa_esc . '</strong>?</p>';
    $html .= '<form class="cms-form" method="post" action="admin.php?akcja=kat_usun&amp;id=' . $id . '">';
    $html .= PoleCsrf();
    $html .= '<input type="hidden" name="id" value="' . $id . '">';
    $html .= '<button type="submit" name="kat_potwierdz_usuniecie" value="1">Tak, usuń kategorię</button>';
    $html .= '</form>';
    $html .= '<p><a href="admin.php?akcja=kategorie">Anuluj i wróć do kategorii</a></p>';

    return $html;
}