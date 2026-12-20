<?php
declare(strict_types=1);

/**
 * Pobiera opublikowaną podstronę na podstawie jej aliasu.
 *
 * @param PDO $pdo Połączenie z bazą danych zawierającą tabelę page_list.
 * @param string $alias Unikalny alias podstrony.
 * @return array<string, mixed>|null Tablica z danymi podstrony (id, page_title, page_content) albo null, gdy nie ma opublikowanej strony o danym aliasie.
 */
function PokazPodstrone(PDO $pdo, string $alias): ?array
{
    $stmt = $pdo->prepare(
        'SELECT id, page_title, page_content FROM page_list WHERE alias = :alias AND status = 1 LIMIT 1'
    );
    $stmt->execute(['alias' => $alias]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    return $row !== false ? $row : null;
}
?>