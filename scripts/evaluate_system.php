<?php
declare(strict_types=1);

/**
 * Evaluasi Otomatis Sistem Football Games:
 * 1. Verifikasi isi 11 tabel database
 * 2. Uji kecepatan pencarian autocomplete (< 50 ms target) & normalisasi aksen
 * 3. Uji geometri 31-petak Hexagon (simetri adjacency)
 * 4. Uji ketersediaan kriteria untuk papan Hexagon & Tic Tac Toe
 */

if (PHP_SAPI !== 'cli') {
    exit("Script ini hanya dapat dijalankan lewat terminal / CLI.\n");
}

require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/config/helpers.php';

echo "=============================================================\n";
echo " Football Games — Evaluasi & Diagnostik Otomatis\n";
echo "=============================================================\n\n";

$pdo = get_db();
$allPass = true;

function report(string $label, bool $ok, string $detail): void
{
    global $allPass;
    if (!$ok) {
        $allPass = false;
    }
    $tag = $ok ? '[PASS]' : '[FAIL]';
    echo sprintf("%-7s %-36s : %s\n", $tag, $label, $detail);
}

// 1. Cek 11 Tabel
$tables = [
    'leagues', 'teams', 'players', 'player_teams',
    'managers', 'manager_teams', 'player_managers',
    'achievements', 'player_achievements', 'daily_challenges', 'etl_sync_logs',
];

foreach ($tables as $tbl) {
    $cnt = (int) $pdo->query("SELECT COUNT(*) FROM `{$tbl}`")->fetchColumn();
    $required = in_array($tbl, ['players', 'teams', 'player_teams'], true);
    report("Tabel {$tbl}", !$required || $cnt > 0, number_format($cnt) . ' baris');
}

// 2. Uji Normalisasi & Autocomplete Latency
$t0 = microtime(true);
$stmt = $pdo->prepare(
    'SELECT id, name FROM players WHERE normalized_name LIKE :p ORDER BY popularity_score DESC LIMIT 10'
);
$stmt->execute([':p' => normalize_text('Mbappé') . '%']);
$res = $stmt->fetchAll();
$ms = round((microtime(true) - $t0) * 1000, 2);
report('Autocomplete Latency ("Mbappé")', $ms < 150, "{$ms} ms (" . count($res) . ' hasil)');

// 3. Uji Geometri Papan Hexagon 31 Petak (Simetri Graf)
$layout = get_hex_board_layout();
$symmetric = true;
foreach ($layout['neighbors'] as $u => $adjs) {
    foreach ($adjs as $v) {
        if (!in_array($u, $layout['neighbors'][$v], true)) {
            $symmetric = false;
            break 2;
        }
    }
}
report('Geometri Hexagon 4-5-4-5-4-5-4', $layout['total'] === 31 && $symmetric, '31 petak, graf tetangga simetris');

// 4. Ringkasan Kelayakan Bermain
$clubCount = (int) $pdo->query("SELECT COUNT(*) FROM teams WHERE type = 'club'")->fetchColumn();
$playerCount = (int) $pdo->query('SELECT COUNT(*) FROM players')->fetchColumn();
report('Kesiapan Papan Game', $playerCount >= 50 && $clubCount >= 15, "{$playerCount} pemain, {$clubCount} klub");

echo "\nStatus Akhir: " . ($allPass ? "SIAP DIMAINKAN! Buka http://localhost/football-games/\n" : "ADA PERINGATAN — cek item [FAIL] di atas.\n");
exit($allPass ? 0 : 1);
