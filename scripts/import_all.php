<?php
declare(strict_types=1);

/**
 * Pipeline ETL 8 Tahap — Impor Data Asli Kaggle Transfermarkt + Wikidata CSV ke MySQL
 *
 * Cara pakai:
 *   php scripts/import_all.php --dir=./data
 */

if (PHP_SAPI !== 'cli') {
    exit("Script ini hanya dapat dijalankan lewat terminal / CLI.\n");
}

ini_set('memory_limit', '1024M');
set_time_limit(0);

require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/config/helpers.php';

$options = getopt('', ['dir::']);
$dataDir = rtrim((string) ($options['dir'] ?? (dirname(__DIR__) . '/data')), '/\\');

if (!is_dir($dataDir)) {
    fwrite(STDERR, "[ERROR] Direktori data tidak ditemukan: {$dataDir}\n");
    exit(1);
}

$startedAt = microtime(true);
$pdo = get_db();

echo "=============================================================\n";
echo " Football Games ETL Importer (Transfermarkt + Wikidata)\n";
echo " Folder CSV: {$dataDir}\n";
echo "=============================================================\n\n";

$logStmt = $pdo->prepare(
    "INSERT INTO etl_sync_logs (source, status, message) VALUES ('import_all', 'running', 'Memulai impor CSV')"
);
$logStmt->execute();
$logId = (int) $pdo->lastInsertId();

$stats = [
    'records' => 0,
    'players' => 0,
    'careers' => 0,
];

function open_csv_rows(string $filePath): Generator
{
    if (!is_file($filePath)) {
        echo "  [SKIP] File tidak ditemukan: " . basename($filePath) . "\n";
        return;
    }

    $fp = fopen($filePath, 'rb');
    if ($fp === false) {
        return;
    }

    $header = fgetcsv($fp);
    if (!is_array($header)) {
        fclose($fp);
        return;
    }

    // Bersihkan UTF-8 BOM jika ada
    $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $header[0]);
    $header = array_map('trim', $header);

    while (($row = fgetcsv($fp)) !== false) {
        if (count($row) !== count($header)) {
            continue;
        }
        yield array_combine($header, $row);
    }

    fclose($fp);
}

function extract_year(?string $dateStr): ?int
{
    if ($dateStr === null || trim($dateStr) === '') {
        return null;
    }
    if (preg_match('/(19\d{2}|20\d{2})/', $dateStr, $m)) {
        return (int) $m[1];
    }
    return null;
}

function extract_qid(?string $uri): ?string
{
    if ($uri === null) {
        return null;
    }
    if (preg_match('/(Q\d+)/', $uri, $m)) {
        return $m[1];
    }
    return null;
}

function ensure_country(PDO $pdo, array &$countryCache, string $name): ?int
{
    $name = trim($name);
    $norm = normalize_text($name);
    if ($norm === '') {
        return null;
    }
    if (isset($countryCache[$norm])) {
        return $countryCache[$norm];
    }

    $confed = country_to_confederation($name);
    $stmt = $pdo->prepare(
        "INSERT INTO teams (name, normalized_name, type, confederation)
         VALUES (:name, :norm, 'country', :confed)
         ON DUPLICATE KEY UPDATE confederation = COALESCE(VALUES(confederation), confederation)"
    );
    $stmt->execute([
        ':name'   => $name,
        ':norm'   => $norm,
        ':confed' => $confed,
    ]);

    $sel = $pdo->prepare("SELECT id FROM teams WHERE normalized_name = :norm AND type = 'country' LIMIT 1");
    $sel->execute([':norm' => $norm]);
    $id = (int) $sel->fetchColumn();
    $countryCache[$norm] = $id;
    return $id;
}

function ensure_club(PDO $pdo, array &$clubNormCache, string $name, ?string $tmId = null, ?int $leagueId = null): ?int
{
    $name = trim($name);
    $norm = normalize_text($name);
    if ($norm === '') {
        return null;
    }
    if (isset($clubNormCache[$norm])) {
        return $clubNormCache[$norm];
    }

    $stmt = $pdo->prepare(
        "INSERT INTO teams (name, normalized_name, type, league_id, transfermarkt_id)
         VALUES (:name, :norm, 'club', :lid, :tmid)
         ON DUPLICATE KEY UPDATE
            league_id = COALESCE(VALUES(league_id), league_id),
            transfermarkt_id = COALESCE(VALUES(transfermarkt_id), transfermarkt_id)"
    );
    $stmt->execute([
        ':name' => $name,
        ':norm' => $norm,
        ':lid'  => $leagueId,
        ':tmid' => $tmId,
    ]);

    $sel = $pdo->prepare("SELECT id FROM teams WHERE normalized_name = :norm AND type = 'club' LIMIT 1");
    $sel->execute([':norm' => $norm]);
    $id = (int) $sel->fetchColumn();
    $clubNormCache[$norm] = $id;
    return $id;
}

try {
    $leagueCodeMap = [];
    $clubTmIdMap = [];
    $clubNormCache = [];
    $countryCache = [];
    $playerTmIdMap = [];
    $playerWdMap = [];

    // -------------------------------------------------------------------------
    // TAHAP 1: competitions.csv -> leagues
    // -------------------------------------------------------------------------
    echo "[1/8] Mengimpor competitions.csv ke tabel leagues...\n";
    $stmtLeague = $pdo->prepare(
        "INSERT INTO leagues (competition_code, name, normalized_name, country_name, confederation, sub_type, type, url)
         VALUES (:code, :name, :norm, :country, :confed, :sub_type, :type, :url)
         ON DUPLICATE KEY UPDATE name = VALUES(name), country_name = VALUES(country_name), confederation = VALUES(confederation)"
    );

    $pdo->beginTransaction();
    $cnt = 0;
    foreach (open_csv_rows($dataDir . '/competitions.csv') as $row) {
        $code = trim((string) ($row['competition_id'] ?? $row['competition_code'] ?? ''));
        $rawName = trim((string) ($row['name'] ?? ''));
        if ($code === '' || $rawName === '') {
            continue;
        }
        $prettyName = ucwords(str_replace('-', ' ', $rawName));
        $stmtLeague->execute([
            ':code'     => $code,
            ':name'     => $prettyName,
            ':norm'     => normalize_text($prettyName),
            ':country'  => trim((string) ($row['country_name'] ?? '')) ?: null,
            ':confed'   => trim((string) ($row['confederation'] ?? '')) ?: null,
            ':sub_type' => trim((string) ($row['sub_type'] ?? '')) ?: null,
            ':type'     => trim((string) ($row['type'] ?? '')) ?: null,
            ':url'      => trim((string) ($row['url'] ?? '')) ?: null,
        ]);
        $cnt++;
        $stats['records']++;
    }
    $pdo->commit();

    foreach ($pdo->query('SELECT id, competition_code FROM leagues')->fetchAll() as $l) {
        $leagueCodeMap[$l['competition_code']] = (int) $l['id'];
    }
    echo "      -> {$cnt} kompetisi diproses.\n";

    // -------------------------------------------------------------------------
    // TAHAP 2: clubs.csv -> teams (type = club)
    // -------------------------------------------------------------------------
    echo "[2/8] Mengimpor clubs.csv ke tabel teams...\n";
    $pdo->beginTransaction();
    $cnt = 0;
    foreach (open_csv_rows($dataDir . '/clubs.csv') as $row) {
        $tmId = trim((string) ($row['club_id'] ?? ''));
        $name = trim((string) ($row['name'] ?? $row['club_code'] ?? ''));
        $compId = trim((string) ($row['domestic_competition_id'] ?? ''));
        if ($name === '') {
            continue;
        }
        $leagueId = $leagueCodeMap[$compId] ?? null;
        $teamId = ensure_club($pdo, $clubNormCache, $name, $tmId !== '' ? $tmId : null, $leagueId);
        if ($tmId !== '' && $teamId) {
            $clubTmIdMap[$tmId] = $teamId;
        }
        $cnt++;
        $stats['records']++;
    }
    $pdo->commit();
    echo "      -> {$cnt} klub diproses.\n";

    // -------------------------------------------------------------------------
    // TAHAP 3: players.csv -> players
    // -------------------------------------------------------------------------
    echo "[3/8] Mengimpor players.csv ke tabel players...\n";
    $stmtPlayer = $pdo->prepare(
        "INSERT INTO players
            (name, normalized_name, birth_year, position, nationality_id, image_url, popularity_score, market_value_eur, transfermarkt_id, source_flags)
         VALUES
            (:name, :norm, :byear, :pos, :nat_id, :img, :pop, :mv, :tmid, 'transfermarkt')
         ON DUPLICATE KEY UPDATE
            image_url = COALESCE(VALUES(image_url), image_url),
            popularity_score = GREATEST(popularity_score, VALUES(popularity_score)),
            market_value_eur = COALESCE(VALUES(market_value_eur), market_value_eur)"
    );

    $pdo->beginTransaction();
    $cnt = 0;
    foreach (open_csv_rows($dataDir . '/players.csv') as $row) {
        $tmId = trim((string) ($row['player_id'] ?? ''));
        $name = trim((string) ($row['name'] ?? ''));
        if ($name === '') {
            continue;
        }

        $natName = trim((string) ($row['country_of_citizenship'] ?? ''));
        $natId = $natName !== '' ? ensure_country($pdo, $countryCache, $natName) : null;

        $mv = (int) ($row['highest_market_value_in_eur'] ?? $row['market_value_in_eur'] ?? 0);
        // Hitung popularity_score 20..99 dari highest market value secara logaritmik
        $pop = $mv > 0 ? min(99, max(35, (int) round(20 + log10($mv + 1) * 9.5))) : 35;

        $stmtPlayer->execute([
            ':name'   => $name,
            ':norm'   => normalize_text($name),
            ':byear'  => extract_year($row['date_of_birth'] ?? null),
            ':pos'    => trim((string) ($row['position'] ?? '')) ?: null,
            ':nat_id' => $natId,
            ':img'    => trim((string) ($row['image_url'] ?? '')) ?: null,
            ':pop'    => $pop,
            ':mv'     => $mv > 0 ? $mv : null,
            ':tmid'   => $tmId !== '' ? $tmId : null,
        ]);

        $cnt++;
        $stats['players']++;
        $stats['records']++;

        if ($cnt % 5000 === 0) {
            $pdo->commit();
            $pdo->beginTransaction();
            echo "      ... {$cnt} pemain\n";
        }
    }
    $pdo->commit();

    foreach ($pdo->query('SELECT id, transfermarkt_id FROM players WHERE transfermarkt_id IS NOT NULL')->fetchAll() as $p) {
        $playerTmIdMap[$p['transfermarkt_id']] = (int) $p['id'];
    }
    echo "      -> {$cnt} pemain Transfermarkt diimpor.\n";

    // -------------------------------------------------------------------------
    // TAHAP 4: transfers.csv -> player_teams
    // -------------------------------------------------------------------------
    echo "[4/8] Mengimpor transfers.csv ke tabel player_teams...\n";
    $stmtPT = $pdo->prepare(
        "INSERT INTO player_teams (player_id, team_id, start_year, end_year)
         VALUES (:pid, :tid, :sy, :ey)
         ON DUPLICATE KEY UPDATE end_year = COALESCE(VALUES(end_year), end_year)"
    );

    $pdo->beginTransaction();
    $cnt = 0;
    foreach (open_csv_rows($dataDir . '/transfers.csv') as $row) {
        $pTmId = trim((string) ($row['player_id'] ?? ''));
        $pid = $playerTmIdMap[$pTmId] ?? null;
        if (!$pid) {
            continue;
        }

        $year = extract_year($row['transfer_date'] ?? $row['transfer_season'] ?? null);

        foreach ([['from_club_id', 'from_club_name'], ['to_club_id', 'to_club_name']] as [$idCol, $nameCol]) {
            $cTmId = trim((string) ($row[$idCol] ?? ''));
            $cName = trim((string) ($row[$nameCol] ?? ''));
            if ($cName === '' || in_array(strtolower($cName), ['retired', 'without club', 'unknown'], true)) {
                continue;
            }
            $tid = ($cTmId !== '' && isset($clubTmIdMap[$cTmId]))
                ? $clubTmIdMap[$cTmId]
                : ensure_club($pdo, $clubNormCache, $cName, $cTmId !== '' ? $cTmId : null);

            if ($tid) {
                $stmtPT->execute([
                    ':pid' => $pid,
                    ':tid' => $tid,
                    ':sy'  => $year,
                    ':ey'  => $year,
                ]);
                $cnt++;
                $stats['careers']++;
            }
        }
        $stats['records']++;

        if ($cnt > 0 && $cnt % 10000 === 0) {
            $pdo->commit();
            $pdo->beginTransaction();
        }
    }
    $pdo->commit();
    echo "      -> {$cnt} riwayat klub Transfermarkt diproses.\n";

    // -------------------------------------------------------------------------
    // TAHAP 5: wikidata_teams.csv -> legenda & riwayat klub
    // -------------------------------------------------------------------------
    echo "[5/8] Mengimpor wikidata_teams.csv (legenda & karier klub)...\n";
    $stmtFindPlayer = $pdo->prepare(
        "SELECT id FROM players WHERE wikidata_qid = :qid OR (normalized_name = :norm AND (birth_year = :byear OR :byear2 IS NULL)) LIMIT 1"
    );
    $stmtInsWdPlayer = $pdo->prepare(
        "INSERT INTO players (name, normalized_name, birth_year, nationality_id, is_retired, image_url, popularity_score, wikidata_qid, source_flags)
         VALUES (:name, :norm, :byear, :nat_id, :retired, :img, :pop, :qid, 'wikidata')"
    );
    $stmtUpdWdPlayer = $pdo->prepare(
        "UPDATE players
         SET wikidata_qid = COALESCE(wikidata_qid, :qid),
             image_url = COALESCE(image_url, :img),
             popularity_score = GREATEST(popularity_score, :pop),
             source_flags = IF(FIND_IN_SET('wikidata', source_flags) > 0, source_flags, CONCAT_WS(',', source_flags, 'wikidata'))
         WHERE id = :id"
    );

    $pdo->beginTransaction();
    $cnt = 0;
    foreach (open_csv_rows($dataDir . '/wikidata_teams.csv') as $row) {
        $qid = extract_qid($row['player'] ?? null);
        $pName = trim((string) ($row['playerLabel'] ?? ''));
        $tName = trim((string) ($row['teamLabel'] ?? ''));
        if ($pName === '' || str_starts_with($pName, 'Q')) {
            continue;
        }

        $byear = extract_year($row['birthDate'] ?? null);
        $sitelinks = (int) ($row['sitelinks'] ?? 50);
        $pop = min(100, max(60, 45 + (int) round($sitelinks * 0.45)));
        $img = trim((string) ($row['image'] ?? '')) ?: null;

        if ($qid && isset($playerWdMap[$qid])) {
            $pid = $playerWdMap[$qid];
        } else {
            $norm = normalize_text($pName);
            $stmtFindPlayer->execute([':qid' => $qid, ':norm' => $norm, ':byear' => $byear, ':byear2' => $byear]);
            $existingId = $stmtFindPlayer->fetchColumn();

            if ($existingId) {
                $pid = (int) $existingId;
                $stmtUpdWdPlayer->execute([':qid' => $qid, ':img' => $img, ':pop' => $pop, ':id' => $pid]);
            } else {
                $natId = ensure_country($pdo, $countryCache, (string) ($row['countryLabel'] ?? ''));
                $isRetired = ($byear !== null && $byear <= 1983) ? 1 : 0;
                $stmtInsWdPlayer->execute([
                    ':name'    => $pName,
                    ':norm'    => $norm,
                    ':byear'   => $byear,
                    ':nat_id'  => $natId,
                    ':retired' => $isRetired,
                    ':img'     => $img,
                    ':pop'     => $pop,
                    ':qid'     => $qid,
                ]);
                $pid = (int) $pdo->lastInsertId();
                $stats['players']++;
            }
            if ($qid) {
                $playerWdMap[$qid] = $pid;
            }
        }

        if ($tName !== '' && !str_starts_with($tName, 'Q')) {
            $tid = ensure_club($pdo, $clubNormCache, $tName);
            if ($tid) {
                $sy = extract_year($row['startDate'] ?? null);
                $ey = extract_year($row['endDate'] ?? null);
                $stmtPT->execute([':pid' => $pid, ':tid' => $tid, ':sy' => $sy, ':ey' => $ey]);
                $stats['careers']++;
            }
        }
        $cnt++;
        $stats['records']++;

        if ($cnt % 5000 === 0) {
            $pdo->commit();
            $pdo->beginTransaction();
        }
    }
    $pdo->commit();
    echo "      -> {$cnt} baris wikidata_teams diproses.\n";

    // -------------------------------------------------------------------------
    // TAHAP 6: wikidata_awards.csv -> achievements & player_achievements
    // -------------------------------------------------------------------------
    echo "[6/8] Mengimpor wikidata_awards.csv ke achievements & player_achievements...\n";
    $achCache = [];
    $stmtAch = $pdo->prepare(
        "INSERT INTO achievements (name, normalized_name, category)
         VALUES (:name, :norm, :cat)
         ON DUPLICATE KEY UPDATE name = VALUES(name)"
    );
    $stmtPA = $pdo->prepare(
        "INSERT IGNORE INTO player_achievements (player_id, achievement_id) VALUES (:pid, :aid)"
    );

    $pdo->beginTransaction();
    $cnt = 0;
    foreach (open_csv_rows($dataDir . '/wikidata_awards.csv') as $row) {
        $qid = extract_qid($row['player'] ?? null);
        $pName = trim((string) ($row['playerLabel'] ?? ''));
        $award = trim((string) ($row['awardLabel'] ?? ''));
        if ($award === '' || str_starts_with($award, 'Q')) {
            continue;
        }

        $pid = ($qid && isset($playerWdMap[$qid])) ? $playerWdMap[$qid] : null;
        if (!$pid && $pName !== '') {
            $sel = $pdo->prepare('SELECT id FROM players WHERE normalized_name = :n ORDER BY popularity_score DESC LIMIT 1');
            $sel->execute([':n' => normalize_text($pName)]);
            $pid = $sel->fetchColumn() ? (int) $sel->fetchColumn() : null;
        }
        if (!$pid) {
            continue;
        }

        $aNorm = normalize_text($award);
        if (!isset($achCache[$aNorm])) {
            $cat = str_contains($aNorm, 'world cup') || str_contains($aNorm, 'euro') || str_contains($aNorm, 'copa')
                ? 'international_trophy'
                : (str_contains($aNorm, 'ballon') || str_contains($aNorm, 'boot') || str_contains($aNorm, 'player of')
                    ? 'individual'
                    : 'club_trophy');

            $stmtAch->execute([':name' => $award, ':norm' => $aNorm, ':cat' => $cat]);
            $selA = $pdo->prepare('SELECT id FROM achievements WHERE normalized_name = :n LIMIT 1');
            $selA->execute([':n' => $aNorm]);
            $achCache[$aNorm] = (int) $selA->fetchColumn();
        }

        $stmtPA->execute([':pid' => $pid, ':aid' => $achCache[$aNorm]]);
        $cnt++;
        $stats['records']++;
    }
    $pdo->commit();
    echo "      -> {$cnt} relasi trofi/penghargaan diproses.\n";

    // -------------------------------------------------------------------------
    // TAHAP 7: wikidata_managers.csv -> managers & manager_teams
    // -------------------------------------------------------------------------
    echo "[7/8] Mengimpor wikidata_managers.csv ke managers & manager_teams...\n";
    $mgrCache = [];
    $stmtMgr = $pdo->prepare(
        "INSERT INTO managers (name, normalized_name, wikidata_qid)
         VALUES (:name, :norm, :qid)
         ON DUPLICATE KEY UPDATE wikidata_qid = COALESCE(wikidata_qid, VALUES(wikidata_qid))"
    );
    $stmtMT = $pdo->prepare(
        "INSERT INTO manager_teams (manager_id, team_id, start_year, end_year)
         VALUES (:mid, :tid, :sy, :ey)
         ON DUPLICATE KEY UPDATE end_year = COALESCE(VALUES(end_year), end_year)"
    );

    $pdo->beginTransaction();
    $cnt = 0;
    foreach (open_csv_rows($dataDir . '/wikidata_managers.csv') as $row) {
        $mName = trim((string) ($row['managerLabel'] ?? ''));
        $tName = trim((string) ($row['teamLabel'] ?? ''));
        if ($mName === '' || $tName === '' || str_starts_with($mName, 'Q') || str_starts_with($tName, 'Q')) {
            continue;
        }

        $mNorm = normalize_text($mName);
        if (!isset($mgrCache[$mNorm])) {
            $stmtMgr->execute([
                ':name' => $mName,
                ':norm' => $mNorm,
                ':qid'  => extract_qid($row['manager'] ?? null),
            ]);
            $selM = $pdo->prepare('SELECT id FROM managers WHERE normalized_name = :n LIMIT 1');
            $selM->execute([':n' => $mNorm]);
            $mgrCache[$mNorm] = (int) $selM->fetchColumn();
        }

        $tid = ensure_club($pdo, $clubNormCache, $tName);
        if ($tid) {
            $stmtMT->execute([
                ':mid' => $mgrCache[$mNorm],
                ':tid' => $tid,
                ':sy'  => extract_year($row['startDate'] ?? null),
                ':ey'  => extract_year($row['endDate'] ?? null),
            ]);
            $cnt++;
        }
        $stats['records']++;
    }
    $pdo->commit();
    echo "      -> {$cnt} riwayat masa jabatan pelatih diproses.\n";

    // -------------------------------------------------------------------------
    // TAHAP 8: Bangun relasi player_managers dari overlap tahun di klub yang sama
    // -------------------------------------------------------------------------
    echo "[8/8] Membangun relasi player_managers dari irisan tahun klub...\n";
    $affected = $pdo->exec("
        INSERT IGNORE INTO player_managers (player_id, manager_id, team_id, overlap_start_year, overlap_end_year)
        SELECT
            pt.player_id,
            mt.manager_id,
            pt.team_id,
            GREATEST(COALESCE(pt.start_year, 1900), COALESCE(mt.start_year, 1900)) AS ov_start,
            LEAST(COALESCE(pt.end_year, YEAR(CURDATE())), COALESCE(mt.end_year, YEAR(CURDATE()))) AS ov_end
        FROM player_teams pt
        INNER JOIN manager_teams mt ON mt.team_id = pt.team_id
        WHERE pt.start_year IS NOT NULL
          AND mt.start_year IS NOT NULL
          AND COALESCE(pt.start_year, 1900) <= COALESCE(mt.end_year, YEAR(CURDATE()))
          AND COALESCE(mt.start_year, 1900) <= COALESCE(pt.end_year, YEAR(CURDATE()))
    ");
    echo "      -> {$affected} relasi pemain-pelatih terbentuk.\n";

    $elapsed = round(microtime(true) - $startedAt, 2);

    $updLog = $pdo->prepare(
        "UPDATE etl_sync_logs
         SET status = 'success',
             records_processed = :rec,
             players_upserted = :pl,
             careers_upserted = :car,
             message = :msg,
             finished_at = NOW()
         WHERE id = :id"
    );
    $updLog->execute([
        ':rec' => $stats['records'],
        ':pl'  => $stats['players'],
        ':car' => $stats['careers'],
        ':msg' => "Selesai dalam {$elapsed} detik",
        ':id'  => $logId,
    ]);

    echo "\nSELESAI dalam {$elapsed} detik! Jalankan 'php scripts/evaluate_system.php' untuk memverifikasi.\n";
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $failLog = $pdo->prepare("UPDATE etl_sync_logs SET status = 'failed', message = :msg, finished_at = NOW() WHERE id = :id");
    $failLog->execute([':msg' => $e->getMessage(), ':id' => $logId]);
    fwrite(STDERR, "\n[ERROR] Impor gagal: " . $e->getMessage() . "\n");
    exit(1);
}
