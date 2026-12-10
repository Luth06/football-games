<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/config/helpers.php';

$q = trim((string) ($_GET['q'] ?? ''));
$limit = max(1, min(20, (int) ($_GET['limit'] ?? 10)));

$norm = normalize_text($q);
if (strlen($norm) < 2) {
    json_response(['ok' => true, 'players' => []]);
}

try {
    $pdo = get_db();

    // Prioritaskan kecocokan prefix agar index B-Tree (normalized_name, popularity_score) terpakai cepat (<50ms)
    $prefix = $norm . '%';
    $contains = '%' . $norm . '%';

    $sql = "
        SELECT
            p.id,
            p.name,
            p.birth_year,
            p.position,
            p.image_url,
            p.popularity_score,
            t.name AS nationality,
            t.country_code
        FROM players p
        LEFT JOIN teams t ON t.id = p.nationality_id
        WHERE p.normalized_name LIKE :prefix
           OR p.normalized_name LIKE :contains
        ORDER BY
            CASE WHEN p.normalized_name LIKE :prefix_order THEN 0 ELSE 1 END ASC,
            p.popularity_score DESC,
            p.name ASC
        LIMIT :lim
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->bindValue(':prefix', $prefix, PDO::PARAM_STR);
    $stmt->bindValue(':contains', $contains, PDO::PARAM_STR);
    $stmt->bindValue(':prefix_order', $prefix, PDO::PARAM_STR);
    $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
    $stmt->execute();

    $rows = $stmt->fetchAll();

    json_response([
        'ok'      => true,
        'query'   => $q,
        'players' => $rows,
    ]);
} catch (Throwable $e) {
    json_response([
        'ok'    => false,
        'error' => 'Pencarian gagal: ' . $e->getMessage(),
    ], 500);
}
