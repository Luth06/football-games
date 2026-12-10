<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/config/helpers.php';

/**
 * Mengambil pool kriteria berkualitas (yang memiliki banyak pemain) dari database.
 */
function fetch_criteria_pools(PDO $pdo): array
{
    $pools = [
        'club'          => [],
        'country'       => [],
        'confederation' => [],
        'manager'       => [],
        'league'        => [],
        'achievement'   => [],
    ];

    // 1. Klub terpopuler berdasarkan jumlah pemain di player_teams
    $stmt = $pdo->query("
        SELECT t.id, t.name, t.logo_url, COUNT(DISTINCT pt.player_id) AS cnt
        FROM teams t
        INNER JOIN player_teams pt ON pt.team_id = t.id
        WHERE t.type = 'club'
        GROUP BY t.id
        HAVING cnt >= 12
        ORDER BY cnt DESC
        LIMIT 80
    ");
    foreach ($stmt->fetchAll() as $r) {
        $pools['club'][] = [
            'type'         => 'club',
            'id'           => (int) $r['id'],
            'label'        => $r['name'],
            'sublabel'     => 'Club',
            'icon_type'    => 'jersey',
            'logo_url'     => $r['logo_url'],
            'player_count' => (int) $r['cnt'],
        ];
    }

    // 2. Negara dengan pemain terbanyak
    $stmt = $pdo->query("
        SELECT t.id, t.name, t.country_code, COUNT(p.id) AS cnt
        FROM teams t
        INNER JOIN players p ON p.nationality_id = t.id
        WHERE t.type = 'country'
        GROUP BY t.id
        HAVING cnt >= 10
        ORDER BY cnt DESC
        LIMIT 40
    ");
    foreach ($stmt->fetchAll() as $r) {
        $pools['country'][] = [
            'type'         => 'country',
            'id'           => (int) $r['id'],
            'code'         => $r['country_code'],
            'label'        => $r['name'],
            'sublabel'     => 'Nationality',
            'icon_type'    => 'flag',
            'player_count' => (int) $r['cnt'],
        ];
    }

    // 3. Konfederasi FIFA
    $stmt = $pdo->query("
        SELECT t.confederation, COUNT(p.id) AS cnt
        FROM players p
        INNER JOIN teams t ON t.id = p.nationality_id
        WHERE t.confederation IS NOT NULL AND t.confederation <> ''
        GROUP BY t.confederation
        HAVING cnt >= 10
        ORDER BY cnt DESC
    ");
    foreach ($stmt->fetchAll() as $r) {
        $pools['confederation'][] = [
            'type'         => 'confederation',
            'id'           => $r['confederation'],
            'code'         => $r['confederation'],
            'label'        => $r['confederation'],
            'sublabel'     => 'Confederation',
            'icon_type'    => 'flag',
            'player_count' => (int) $r['cnt'],
        ];
    }

    // 4. Pelatih ("Managed by ...")
    $stmt = $pdo->query("
        SELECT m.id, m.name, m.image_url, COUNT(DISTINCT pm.player_id) AS cnt
        FROM managers m
        INNER JOIN player_managers pm ON pm.manager_id = m.id
        GROUP BY m.id
        HAVING cnt >= 8
        ORDER BY cnt DESC
        LIMIT 40
    ");
    foreach ($stmt->fetchAll() as $r) {
        $pools['manager'][] = [
            'type'         => 'manager',
            'id'           => (int) $r['id'],
            'label'        => 'Managed by ' . $r['name'],
            'short_label'  => $r['name'],
            'sublabel'     => 'Manager',
            'icon_type'    => 'manager',
            'image_url'    => $r['image_url'],
            'player_count' => (int) $r['cnt'],
        ];
    }

    // 5. Liga Domestik
    $stmt = $pdo->query("
        SELECT l.id, l.name, l.country_name, COUNT(DISTINCT pt.player_id) AS cnt
        FROM leagues l
        INNER JOIN teams t ON t.league_id = l.id
        INNER JOIN player_teams pt ON pt.team_id = t.id
        WHERE l.type = 'domestic_league'
        GROUP BY l.id
        HAVING cnt >= 20
        ORDER BY cnt DESC
        LIMIT 25
    ");
    foreach ($stmt->fetchAll() as $r) {
        $pools['league'][] = [
            'type'         => 'league',
            'id'           => (int) $r['id'],
            'label'        => $r['name'],
            'sublabel'     => $r['country_name'] ? ($r['country_name'] . ' League') : 'League',
            'icon_type'    => 'league',
            'player_count' => (int) $r['cnt'],
        ];
    }

    // 6. Trofi & Penghargaan Mayor
    $stmt = $pdo->query("
        SELECT a.id, a.name, a.category, COUNT(DISTINCT pa.player_id) AS cnt
        FROM achievements a
        INNER JOIN player_achievements pa ON pa.achievement_id = a.id
        GROUP BY a.id
        HAVING cnt >= 6
        ORDER BY cnt DESC
        LIMIT 30
    ");
    foreach ($stmt->fetchAll() as $r) {
        $pools['achievement'][] = [
            'type'         => 'achievement',
            'id'           => (int) $r['id'],
            'label'        => $r['name'],
            'sublabel'     => 'Trophy / Award',
            'icon_type'    => 'trophy',
            'player_count' => (int) $r['cnt'],
        ];
    }

    return $pools;
}

/**
 * Generator papan Football Tic Tac Toe 3x3 yang DIJAMIN solvable (setiap 9 kotak >= 2 pemain valid).
 */
function generate_tictactoe_board(PDO $pdo, array $pools): array
{
    $rowCandidates = array_merge($pools['club'], $pools['manager']);
    $colCandidates = array_merge($pools['club'], $pools['country'], $pools['achievement'], $pools['league']);

    if (count($rowCandidates) < 3 || count($colCandidates) < 3) {
        throw new RuntimeException('Data database belum mencukupi untuk membuat papan Tic Tac Toe. Jalankan scripts/import_all.php terlebih dahulu.');
    }

    $maxAttempts = 80;
    for ($attempt = 0; $attempt < $maxAttempts; $attempt++) {
        shuffle($rowCandidates);
        shuffle($colCandidates);

        $rows = array_slice($rowCandidates, 0, 3);
        $usedKeys = [];
        foreach ($rows as $r) {
            $usedKeys[$r['type'] . ':' . $r['id']] = true;
        }

        $cols = [];
        foreach ($colCandidates as $cand) {
            $k = $cand['type'] . ':' . $cand['id'];
            if (isset($usedKeys[$k])) {
                continue;
            }
            $cols[] = $cand;
            $usedKeys[$k] = true;
            if (count($cols) === 3) {
                break;
            }
        }

        if (count($cols) < 3) {
            continue;
        }

        $allSolvable = true;
        $solutionCounts = [];

        for ($r = 0; $r < 3; $r++) {
            for ($c = 0; $c < 3; $c++) {
                $cnt = count_intersection_players($pdo, $rows[$r], $cols[$c]);
                if ($cnt < 2) {
                    $allSolvable = false;
                    break 2;
                }
                $solutionCounts[$r . '_' . $c] = $cnt;
            }
        }

        if ($allSolvable) {
            return [
                'game'            => 'tictactoe',
                'rows'            => $rows,
                'cols'            => $cols,
                'solvable_counts' => $solutionCounts,
            ];
        }
    }

    throw new RuntimeException('Gagal menemukan kombinasi 3x3 solvable setelah ' . $maxAttempts . ' percobaan. Perbanyak data impor.');
}

/**
 * Generator papan Football Hexagon Possession Battle (31 petak, pola 4-5-4-5-4-5-4)
 * dengan komposisi seimbang dari 5 kategori kriteria: Klub, Negara/Konfederasi, Pelatih, Liga, & Trofi.
 */
function generate_hexagon_board(array $pools): array
{
    $layout = get_hex_board_layout();

    // Target proporsi 31 petak yang kaya seperti papan arena referensi:
    // ~13 klub, ~5 negara/konfederasi, ~5 pelatih, ~3 liga, ~5 trofi (fallback otomatis ke kategori lain bila ada yang sedikit)
    $quotas = [
        'club'          => 13,
        'country'       => 4,
        'confederation' => 1,
        'manager'       => 5,
        'league'        => 3,
        'achievement'   => 5,
    ];

    $selected = [];
    $usedKeys = [];

    foreach ($quotas as $cat => $qty) {
        $items = $pools[$cat] ?? [];
        shuffle($items);
        $taken = 0;
        foreach ($items as $item) {
            $k = $item['type'] . ':' . $item['id'];
            if (isset($usedKeys[$k])) {
                continue;
            }
            $selected[] = $item;
            $usedKeys[$k] = true;
            $taken++;
            if ($taken >= $qty) {
                break;
            }
        }
    }

    // Isi sisa slot jika ada kategori yang datanya kurang dari kuota (misal wikidata_managers belum diimpor)
    if (count($selected) < 31) {
        $allRemaining = [];
        foreach ($pools as $items) {
            foreach ($items as $item) {
                $k = $item['type'] . ':' . $item['id'];
                if (!isset($usedKeys[$k])) {
                    $allRemaining[] = $item;
                }
            }
        }
        shuffle($allRemaining);
        foreach ($allRemaining as $item) {
            $selected[] = $item;
            if (count($selected) === 31) {
                break;
            }
        }
    }

    if (count($selected) < 31) {
        throw new RuntimeException(
            'Database baru memiliki ' . count($selected) . ' kriteria unik (minimal butuh 31 kriteria untuk papan Hexagon). Jalankan scripts/import_all.php terlebih dahulu.'
        );
    }

    shuffle($selected);

    $tiles = [];
    foreach ($selected as $idx => $crit) {
        $tiles[] = [
            'index'     => $idx,
            'row'       => $layout['coords'][$idx]['row'],
            'col'       => $layout['coords'][$idx]['col'],
            'neighbors' => $layout['neighbors'][$idx],
            'owner'     => null,
            'criterion' => $crit,
        ];
    }

    return [
        'game'        => 'hexagon',
        'total_tiles' => 31,
        'row_lengths' => $layout['rowLengths'],
        'rules'       => [
            'spread_mode' => env_val('HEX_SPREAD_MODE', 'flood_fill'),
            'allow_steal' => env_bool('HEX_ALLOW_STEAL', false),
        ],
        'tiles'       => $tiles,
    ];
}

try {
    $game = strtolower(trim((string) ($_GET['game'] ?? 'hexagon')));
    $pdo = get_db();
    $pools = fetch_criteria_pools($pdo);

    if ($game === 'tictactoe') {
        $board = generate_tictactoe_board($pdo, $pools);
    } elseif ($game === 'hexagon') {
        $board = generate_hexagon_board($pools);
    } else {
        json_response(['ok' => false, 'error' => 'Parameter game harus "hexagon" atau "tictactoe".'], 400);
    }

    json_response([
        'ok'    => true,
        'board' => $board,
    ]);
} catch (Throwable $e) {
    json_response([
        'ok'    => false,
        'error' => $e->getMessage(),
    ], 500);
}
