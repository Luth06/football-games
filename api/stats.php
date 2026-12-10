<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/config/helpers.php';

try {
    $pdo = get_db();

    $counts = [
        'players'             => (int) $pdo->query('SELECT COUNT(*) FROM players')->fetchColumn(),
        'clubs'               => (int) $pdo->query("SELECT COUNT(*) FROM teams WHERE type = 'club'")->fetchColumn(),
        'countries'           => (int) $pdo->query("SELECT COUNT(*) FROM teams WHERE type = 'country'")->fetchColumn(),
        'leagues'             => (int) $pdo->query('SELECT COUNT(*) FROM leagues')->fetchColumn(),
        'managers'            => (int) $pdo->query('SELECT COUNT(*) FROM managers')->fetchColumn(),
        'achievements'        => (int) $pdo->query('SELECT COUNT(*) FROM achievements')->fetchColumn(),
        'player_teams'        => (int) $pdo->query('SELECT COUNT(*) FROM player_teams')->fetchColumn(),
        'player_managers'     => (int) $pdo->query('SELECT COUNT(*) FROM player_managers')->fetchColumn(),
        'player_achievements' => (int) $pdo->query('SELECT COUNT(*) FROM player_achievements')->fetchColumn(),
    ];

    $lastSync = $pdo->query('SELECT source, status, players_upserted, finished_at FROM etl_sync_logs ORDER BY id DESC LIMIT 1')->fetch();

    json_response([
        'ok'        => true,
        'ready'     => $counts['players'] >= 20 && $counts['clubs'] >= 6,
        'counts'    => $counts,
        'last_sync' => $lastSync ?: null,
        'config'    => [
            'hex_spread_mode' => env_val('HEX_SPREAD_MODE', 'flood_fill'),
            'hex_allow_steal' => env_bool('HEX_ALLOW_STEAL', false),
        ],
    ]);
} catch (Throwable $e) {
    json_response([
        'ok'    => false,
        'error' => 'Gagal membaca statistik database: ' . $e->getMessage(),
    ], 500);
}
