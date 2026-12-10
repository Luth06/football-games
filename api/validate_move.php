<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/config/helpers.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['ok' => false, 'error' => 'Gunakan metode POST.'], 405);
}

$rawBody = file_get_contents('php://input');
$input = json_decode($rawBody ?: '{}', true);
if (!is_array($input)) {
    json_response(['ok' => false, 'error' => 'Body JSON tidak valid.'], 400);
}

$game = strtolower(trim((string) ($input['game'] ?? '')));
$playerId = (int) ($input['player_id'] ?? 0);

if ($playerId <= 0) {
    json_response(['ok' => false, 'error' => 'player_id wajib diisi.'], 400);
}

try {
    $pdo = get_db();

    $stmt = $pdo->prepare(
        'SELECT p.id, p.name, p.birth_year, p.position, p.image_url, p.popularity_score,
                t.name AS nationality, t.country_code
         FROM players p
         LEFT JOIN teams t ON t.id = p.nationality_id
         WHERE p.id = :id
         LIMIT 1'
    );
    $stmt->execute([':id' => $playerId]);
    $player = $stmt->fetch();

    if (!$player) {
        json_response(['ok' => false, 'error' => 'Pemain tidak ditemukan di database.'], 404);
    }

    // Skor kelangkaan (rarity) sederhana: makin kecil popularitas, makin langka jawabannya
    $pop = max(1, min(100, (int) ($player['popularity_score'] ?? 50)));
    $rarityScore = max(1, 101 - $pop);

    // =========================================================================
    // MODE 1: FOOTBALL TIC TAC TOE (Validasi Irisan 2 Kriteria: Row x Col)
    // =========================================================================
    if ($game === 'tictactoe') {
        $rowCrit = $input['row_criterion'] ?? null;
        $colCrit = $input['col_criterion'] ?? null;

        if (!is_array($rowCrit) || !is_array($colCrit)) {
            json_response(['ok' => false, 'error' => 'row_criterion dan col_criterion wajib dikirim.'], 400);
        }

        $matchRow = player_matches_criterion($pdo, $playerId, $rowCrit);
        $matchCol = player_matches_criterion($pdo, $playerId, $colCrit);
        $valid = $matchRow && $matchCol;

        $reason = '';
        if (!$valid) {
            if (!$matchRow && !$matchCol) {
                $reason = "{$player['name']} tidak memenuhi kriteria {$rowCrit['label']} maupun {$colCrit['label']}.";
            } elseif (!$matchRow) {
                $reason = "{$player['name']} tidak memenuhi kriteria {$rowCrit['label']}.";
            } else {
                $reason = "{$player['name']} tidak memenuhi kriteria {$colCrit['label']}.";
            }
        }

        json_response([
            'ok'           => true,
            'valid'        => $valid,
            'match_row'    => $matchRow,
            'match_col'    => $matchCol,
            'reason'       => $reason,
            'rarity_score' => $rarityScore,
            'player'       => $player,
        ]);
    }

    // =========================================================================
    // MODE 2: FOOTBALL HEXAGON (Validasi Target + BFS Flood-Fill Spread)
    // =========================================================================
    if ($game === 'hexagon') {
        $targetIndex = isset($input['target_index']) ? (int) $input['target_index'] : -1;
        $tiles = $input['tiles'] ?? null;
        $activeTeam = strtoupper(trim((string) ($input['active_team'] ?? 'BLUES')));

        if ($targetIndex < 0 || $targetIndex >= 31 || !is_array($tiles) || count($tiles) !== 31) {
            json_response(['ok' => false, 'error' => 'Data papan Hexagon (31 petak) atau target_index tidak valid.'], 400);
        }

        $spreadMode = env_val('HEX_SPREAD_MODE', 'flood_fill');
        $allowSteal = env_bool('HEX_ALLOW_STEAL', false);

        $targetTile = $tiles[$targetIndex];
        $targetOwner = $targetTile['owner'] ?? null;

        if ($targetOwner === $activeTeam) {
            json_response(['ok' => false, 'error' => 'Petak target sudah menjadi milik tim Anda.'], 400);
        }
        if ($targetOwner !== null && !$allowSteal) {
            json_response(['ok' => false, 'error' => 'Petak milik lawan terkunci dan tidak dapat direbut.'], 400);
        }

        $targetCrit = $targetTile['criterion'] ?? [];
        $targetValid = player_matches_criterion($pdo, $playerId, $targetCrit);

        if (!$targetValid) {
            json_response([
                'ok'            => true,
                'valid'         => false,
                'claimed_tiles' => [],
                'spread_waves'  => [],
                'reason'        => "{$player['name']} tidak memenuhi kriteria {$targetCrit['label']}. Giliran berpindah!",
                'player'        => $player,
            ]);
        }

        // BFS Spread dari petak target ke petak-petak yang bersinggungan sisi
        $layout = get_hex_board_layout();
        $neighborsMap = $layout['neighbors'];

        $visited = [$targetIndex => true];
        $queue = [[$targetIndex, 0]]; // [tileIndex, waveDepth]
        $claimed = [$targetIndex];
        $waves = [[$targetIndex]];

        while (!empty($queue)) {
            [$currIdx, $depth] = array_shift($queue);

            // Jika mode 1 lapis saja, berhenti menyebar setelah depth 1
            if ($spreadMode === 'one_layer' && $depth >= 1) {
                continue;
            }

            foreach ($neighborsMap[$currIdx] as $adjIdx) {
                if (isset($visited[$adjIdx])) {
                    continue;
                }
                $visited[$adjIdx] = true;

                $adjTile = $tiles[$adjIdx] ?? null;
                if (!is_array($adjTile)) {
                    continue;
                }

                $adjOwner = $adjTile['owner'] ?? null;
                if ($adjOwner === $activeTeam) {
                    continue;
                }
                if ($adjOwner !== null && !$allowSteal) {
                    continue;
                }

                $adjCrit = $adjTile['criterion'] ?? [];
                if (player_matches_criterion($pdo, $playerId, $adjCrit)) {
                    $nextDepth = $depth + 1;
                    $claimed[] = $adjIdx;
                    $waves[$nextDepth][] = $adjIdx;
                    $queue[] = [$adjIdx, $nextDepth];
                }
            }
        }

        json_response([
            'ok'            => true,
            'valid'         => true,
            'claimed_tiles' => $claimed,
            'spread_waves'  => array_values($waves),
            'claimed_count' => count($claimed),
            'rarity_score'  => $rarityScore,
            'player'        => $player,
        ]);
    }

    json_response(['ok' => false, 'error' => 'Parameter game harus "hexagon" atau "tictactoe".'], 400);
} catch (Throwable $e) {
    json_response([
        'ok'    => false,
        'error' => 'Validasi gagal: ' . $e->getMessage(),
    ], 500);
}
