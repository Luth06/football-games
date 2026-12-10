<?php
declare(strict_types=1);

/**
 * Cron Job Sinkronisasi Berkala via API-Football v3 (RapidAPI / API-Sports)
 * Contoh Crontab (mingguan setiap Minggu 02:00):
 *   0 2 * * 0 /usr/bin/php /path/to/football-games/cron/sync_api_football.php --league=39 --season=2025
 */

if (PHP_SAPI !== 'cli') {
    exit("Script ini hanya dijalankan lewat CLI / Cron Job.\n");
}

require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/config/helpers.php';

$apiKey = env_val('APIFOOTBALL_API_KEY');
$baseUrl = rtrim(env_val('APIFOOTBALL_BASE_URL', 'https://v3.football.api-sports.io'), '/');

if ($apiKey === '') {
    fwrite(STDERR, "[INFO] APIFOOTBALL_API_KEY belum diisi di file .env. Sinkronisasi dibatalkan.\n");
    exit(1);
}

$opts = getopt('', ['league::', 'season::']);
$league = (int) ($opts['league'] ?? 39); // Default: Premier League
$season = (int) ($opts['season'] ?? (int) date('Y'));

$url = "{$baseUrl}/players?league={$league}&season={$season}&page=1";
$ch = curl_init($url);
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT        => 30,
    CURLOPT_HTTPHEADER     => [
        'x-apisports-key: ' . $apiKey,
        'Accept: application/json',
    ],
]);

$body = curl_exec($ch);
$httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
$err = curl_error($ch);
curl_close($ch);

if ($body === false || $httpCode >= 400) {
    fwrite(STDERR, "[ERROR] API-Football gagal (HTTP {$httpCode}): {$err}\n");
    exit(1);
}

$json = json_decode($body, true);
$items = $json['response'] ?? [];
$pdo = get_db();

$stmtUpsert = $pdo->prepare(
    "INSERT INTO players (name, normalized_name, birth_year, image_url, apifootball_id, source_flags)
     VALUES (:name, :norm, :byear, :img, :api_id, 'apifootball')
     ON DUPLICATE KEY UPDATE
        image_url = COALESCE(VALUES(image_url), image_url),
        source_flags = IF(FIND_IN_SET('apifootball', source_flags) > 0, source_flags, CONCAT_WS(',', source_flags, 'apifootball'))"
);

$upserted = 0;
foreach ($items as $entry) {
    $p = $entry['player'] ?? [];
    $name = trim((string) ($p['name'] ?? ''));
    if ($name === '') {
        continue;
    }
    $birthDate = (string) ($p['birth']['date'] ?? '');
    $byear = preg_match('/(\d{4})/', $birthDate, $m) ? (int) $m[1] : null;

    $stmtUpsert->execute([
        ':name'   => $name,
        ':norm'   => normalize_text($name),
        ':byear'  => $byear,
        ':img'    => $p['photo'] ?? null,
        ':api_id' => isset($p['id']) ? (int) $p['id'] : null,
    ]);
    $upserted++;
}

$log = $pdo->prepare(
    "INSERT INTO etl_sync_logs (source, records_processed, players_upserted, status, message, finished_at)
     VALUES ('apifootball', :rec, :up, 'success', :msg, NOW())"
);
$log->execute([
    ':rec' => count($items),
    ':up'  => $upserted,
    ':msg' => "Sinkronisasi league={$league}, season={$season}",
]);

echo "[OK] API-Football selesai: {$upserted} pemain diperbarui.\n";
