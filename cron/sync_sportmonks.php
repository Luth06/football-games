<?php
declare(strict_types=1);

/**
 * Cron Job Sinkronisasi Berkala via Sportmonks Football API v3
 * Contoh Crontab (mingguan setiap Minggu 02:30):
 *   30 2 * * 0 /usr/bin/php /path/to/football-games/cron/sync_sportmonks.php --page=1
 */

if (PHP_SAPI !== 'cli') {
    exit("Script ini hanya dijalankan lewat CLI / Cron Job.\n");
}

require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/config/helpers.php';

$token = env_val('SPORTMONKS_API_TOKEN');
$baseUrl = rtrim(env_val('SPORTMONKS_BASE_URL', 'https://api.sportmonks.com/v3/football'), '/');

if ($token === '') {
    fwrite(STDERR, "[INFO] SPORTMONKS_API_TOKEN belum diisi di file .env. Sinkronisasi dibatalkan.\n");
    exit(1);
}

$opts = getopt('', ['page::']);
$page = max(1, (int) ($opts['page'] ?? 1));

$url = "{$baseUrl}/players?api_token=" . urlencode($token) . "&page={$page}";
$ch = curl_init($url);
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT        => 30,
    CURLOPT_HTTPHEADER     => ['Accept: application/json'],
]);

$body = curl_exec($ch);
$httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
$err = curl_error($ch);
curl_close($ch);

if ($body === false || $httpCode >= 400) {
    fwrite(STDERR, "[ERROR] Sportmonks gagal (HTTP {$httpCode}): {$err}\n");
    exit(1);
}

$json = json_decode($body, true);
$items = $json['data'] ?? [];
$pdo = get_db();

$stmtUpsert = $pdo->prepare(
    "INSERT INTO players (name, normalized_name, birth_year, image_url, source_flags)
     VALUES (:name, :norm, :byear, :img, 'sportmonks')
     ON DUPLICATE KEY UPDATE
        image_url = COALESCE(VALUES(image_url), image_url)"
);

$upserted = 0;
foreach ($items as $p) {
    $name = trim((string) ($p['display_name'] ?? $p['name'] ?? ''));
    if ($name === '') {
        continue;
    }
    $dob = (string) ($p['date_of_birth'] ?? '');
    $byear = preg_match('/(\d{4})/', $dob, $m) ? (int) $m[1] : null;

    $stmtUpsert->execute([
        ':name'  => $name,
        ':norm'  => normalize_text($name),
        ':byear' => $byear,
        ':img'   => $p['image_path'] ?? null,
    ]);
    $upserted++;
}

$log = $pdo->prepare(
    "INSERT INTO etl_sync_logs (source, records_processed, players_upserted, status, message, finished_at)
     VALUES ('sportmonks', :rec, :up, 'success', :msg, NOW())"
);
$log->execute([
    ':rec' => count($items),
    ':up'  => $upserted,
    ':msg' => "Sinkronisasi Sportmonks page={$page}",
]);

echo "[OK] Sportmonks selesai: {$upserted} pemain diperbarui.\n";
