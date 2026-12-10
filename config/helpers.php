<?php
declare(strict_types=1);

/**
 * Mengirim respons JSON standar dengan HTTP status code.
 */
function json_response(array $payload, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/**
 * Menormalkan nama (hapus aksen/diakritik & huruf kecil) agar pencarian
 * "kaka", "mbappe", "ozil", "modric" langsung cocok dengan nama aslinya.
 */
function normalize_text(string $text): string
{
    $text = trim($text);
    if ($text === '') {
        return '';
    }

    static $translitMap = [
        'À'=>'A','Á'=>'A','Â'=>'A','Ã'=>'A','Ä'=>'A','Å'=>'A','Æ'=>'AE',
        'Ç'=>'C','Ć'=>'C','Č'=>'C','Ď'=>'D','Đ'=>'D','È'=>'E','É'=>'E',
        'Ê'=>'E','Ë'=>'E','Ę'=>'E','Ě'=>'E','Ğ'=>'G','Ì'=>'I','Í'=>'I',
        'Î'=>'I','Ï'=>'I','İ'=>'I','Ł'=>'L','Ñ'=>'N','Ń'=>'N','Ň'=>'N',
        'Ò'=>'O','Ó'=>'O','Ô'=>'O','Õ'=>'O','Ö'=>'O','Ø'=>'O','Œ'=>'OE',
        'Ŕ'=>'R','Ř'=>'R','Ś'=>'S','Ş'=>'S','Š'=>'S','ß'=>'ss','Ť'=>'T',
        'Ţ'=>'T','Ù'=>'U','Ú'=>'U','Û'=>'U','Ü'=>'U','Ů'=>'U','Ý'=>'Y',
        'Ÿ'=>'Y','Ź'=>'Z','Ż'=>'Z','Ž'=>'Z',
        'à'=>'a','á'=>'a','â'=>'a','ã'=>'a','ä'=>'a','å'=>'a','æ'=>'ae',
        'ç'=>'c','ć'=>'c','č'=>'c','ď'=>'d','đ'=>'d','è'=>'e','é'=>'e',
        'ê'=>'e','ë'=>'e','ę'=>'e','ě'=>'e','ğ'=>'g','ì'=>'i','í'=>'i',
        'î'=>'i','ï'=>'i','ı'=>'i','ł'=>'l','ñ'=>'n','ń'=>'n','ň'=>'n',
        'ò'=>'o','ó'=>'o','ô'=>'o','õ'=>'o','ö'=>'o','ø'=>'o','œ'=>'oe',
        'ŕ'=>'r','ř'=>'r','ś'=>'s','ş'=>'s','š'=>'s','ť'=>'t','ţ'=>'t',
        'ù'=>'u','ú'=>'u','û'=>'u','ü'=>'u','ů'=>'u','ý'=>'y','ÿ'=>'y',
        'ź'=>'z','ż'=>'z','ž'=>'z',
    ];

    $text = strtr($text, $translitMap);

    if (function_exists('iconv')) {
        $converted = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text);
        if ($converted !== false) {
            $text = $converted;
        }
    }

    $text = strtolower($text);
    $text = preg_replace('/[^a-z0-9\s]+/', ' ', $text) ?? $text;
    $text = preg_replace('/\s+/', ' ', $text) ?? $text;

    return trim($text);
}

/**
 * Pemetaan negara ke Konfederasi FIFA (UEFA, CONMEBOL, CONCACAF, CAF, AFC, OFC).
 */
function country_to_confederation(string $countryName): ?string
{
    $norm = normalize_text($countryName);
    if ($norm === '') {
        return null;
    }

    static $map = [
        // UEFA
        'england' => 'UEFA', 'scotland' => 'UEFA', 'wales' => 'UEFA', 'northern ireland' => 'UEFA',
        'ireland' => 'UEFA', 'republic of ireland' => 'UEFA', 'spain' => 'UEFA', 'france' => 'UEFA',
        'germany' => 'UEFA', 'italy' => 'UEFA', 'portugal' => 'UEFA', 'netherlands' => 'UEFA',
        'belgium' => 'UEFA', 'croatia' => 'UEFA', 'switzerland' => 'UEFA', 'austria' => 'UEFA',
        'denmark' => 'UEFA', 'sweden' => 'UEFA', 'norway' => 'UEFA', 'poland' => 'UEFA',
        'czech republic' => 'UEFA', 'czechia' => 'UEFA', 'serbia' => 'UEFA', 'ukraine' => 'UEFA',
        'russia' => 'UEFA', 'turkey' => 'UEFA', 'turkiye' => 'UEFA', 'greece' => 'UEFA',
        'romania' => 'UEFA', 'hungary' => 'UEFA', 'slovakia' => 'UEFA', 'slovenia' => 'UEFA',
        'finland' => 'UEFA', 'iceland' => 'UEFA', 'bosnia herzegovina' => 'UEFA', 'georgia' => 'UEFA',
        'albania' => 'UEFA', 'bulgaria' => 'UEFA', 'north macedonia' => 'UEFA', 'montenegro' => 'UEFA',
        'israel' => 'UEFA', 'armenia' => 'UEFA', 'cyprus' => 'UEFA', 'luxembourg' => 'UEFA',

        // CONMEBOL
        'argentina' => 'CONMEBOL', 'brazil' => 'CONMEBOL', 'uruguay' => 'CONMEBOL',
        'colombia' => 'CONMEBOL', 'chile' => 'CONMEBOL', 'ecuador' => 'CONMEBOL',
        'paraguay' => 'CONMEBOL', 'peru' => 'CONMEBOL', 'venezuela' => 'CONMEBOL',
        'bolivia' => 'CONMEBOL',

        // CONCACAF
        'united states' => 'CONCACAF', 'usa' => 'CONCACAF', 'mexico' => 'CONCACAF',
        'canada' => 'CONCACAF', 'costa rica' => 'CONCACAF', 'jamaica' => 'CONCACAF',
        'honduras' => 'CONCACAF', 'panama' => 'CONCACAF', 'el salvador' => 'CONCACAF',
        'trinidad and tobago' => 'CONCACAF', 'haiti' => 'CONCACAF', 'guatemala' => 'CONCACAF',
        'curacao' => 'CONCACAF', 'suriname' => 'CONCACAF',

        // CAF
        'morocco' => 'CAF', 'senegal' => 'CAF', 'egypt' => 'CAF', 'nigeria' => 'CAF',
        'cameroon' => 'CAF', 'ghana' => 'CAF', 'ivory coast' => 'CAF', 'cote d ivoire' => 'CAF',
        'algeria' => 'CAF', 'tunisia' => 'CAF', 'mali' => 'CAF', 'south africa' => 'CAF',
        'dr congo' => 'CAF', 'guinea' => 'CAF', 'burkina faso' => 'CAF', 'gabon' => 'CAF',
        'zambia' => 'CAF', 'angola' => 'CAF', 'togo' => 'CAF', 'cape verde' => 'CAF',

        // AFC
        'japan' => 'AFC', 'south korea' => 'AFC', 'korea south' => 'AFC', 'iran' => 'AFC',
        'australia' => 'AFC', 'saudi arabia' => 'AFC', 'qatar' => 'AFC', 'iraq' => 'AFC',
        'uzbekistan' => 'AFC', 'united arab emirates' => 'AFC', 'china' => 'AFC',
        'indonesia' => 'AFC', 'thailand' => 'AFC', 'vietnam' => 'AFC', 'malaysia' => 'AFC',
        'jordan' => 'AFC', 'oman' => 'AFC', 'bahrain' => 'AFC', 'syria' => 'AFC',

        // OFC
        'new zealand' => 'OFC', 'fiji' => 'OFC', 'tahiti' => 'OFC', 'new caledonia' => 'OFC',
    ];

    return $map[$norm] ?? null;
}

/**
 * Mengembalikan daftar tetangga (adjacency list) untuk papan Hexagon 31 petak
 * berpola 4-5-4-5-4-5-4 (pointy-top, indeks 0..30).
 *
 * Baris genap (0,2,4,6): 4 petak, digeser ke kanan +0.5 lebar petak.
 * Baris ganjil (1,3,5) : 5 petak, mulai dari 0.0.
 */
function get_hex_board_layout(): array
{
    $rowLengths = [4, 5, 4, 5, 4, 5, 4];
    $coordToIdx = [];
    $idxToCoord = [];

    $idx = 0;
    foreach ($rowLengths as $r => $len) {
        for ($c = 0; $c < $len; $c++) {
            $coordToIdx["{$r},{$c}"] = $idx;
            $idxToCoord[$idx] = ['row' => $r, 'col' => $c];
            $idx++;
        }
    }

    $neighbors = [];
    foreach ($idxToCoord as $i => $pos) {
        $r = $pos['row'];
        $c = $pos['col'];
        $isEvenRow = ($r % 2 === 0);

        $candidates = [
            [$r, $c - 1],
            [$r, $c + 1],
            [$r - 1, $isEvenRow ? $c : $c - 1],
            [$r - 1, $isEvenRow ? $c + 1 : $c],
            [$r + 1, $isEvenRow ? $c : $c - 1],
            [$r + 1, $isEvenRow ? $c + 1 : $c],
        ];

        $adj = [];
        foreach ($candidates as [$nr, $nc]) {
            $key = "{$nr},{$nc}";
            if (isset($coordToIdx[$key])) {
                $adj[] = $coordToIdx[$key];
            }
        }
        $neighbors[$i] = $adj;
    }

    return [
        'total'      => 31,
        'rowLengths' => $rowLengths,
        'coords'     => $idxToCoord,
        'neighbors'  => $neighbors,
    ];
}

/**
 * Mengecek apakah seorang pemain bola memenuhi 1 kriteria tertentu.
 * Mendukung 6 jenis kriteria: club, country, confederation, manager, league, achievement.
 */
function player_matches_criterion(PDO $pdo, int $playerId, array $criterion): bool
{
    $type = $criterion['type'] ?? '';

    switch ($type) {
        case 'club':
            $teamId = (int) ($criterion['id'] ?? 0);
            if ($teamId <= 0) {
                return false;
            }
            $stmt = $pdo->prepare(
                'SELECT 1 FROM player_teams WHERE player_id = :pid AND team_id = :tid LIMIT 1'
            );
            $stmt->execute([':pid' => $playerId, ':tid' => $teamId]);
            return (bool) $stmt->fetchColumn();

        case 'country':
            $countryId = (int) ($criterion['id'] ?? 0);
            if ($countryId <= 0) {
                return false;
            }
            $stmt = $pdo->prepare(
                'SELECT 1 FROM players WHERE id = :pid AND nationality_id = :cid
                 UNION ALL
                 SELECT 1 FROM player_teams WHERE player_id = :pid2 AND team_id = :cid2
                 LIMIT 1'
            );
            $stmt->execute([
                ':pid'  => $playerId,
                ':cid'  => $countryId,
                ':pid2' => $playerId,
                ':cid2' => $countryId,
            ]);
            return (bool) $stmt->fetchColumn();

        case 'confederation':
            $confed = strtoupper(trim((string) ($criterion['code'] ?? $criterion['id'] ?? '')));
            if ($confed === '') {
                return false;
            }
            $stmt = $pdo->prepare(
                'SELECT 1
                 FROM players p
                 INNER JOIN teams t ON t.id = p.nationality_id
                 WHERE p.id = :pid AND t.confederation = :confed
                 LIMIT 1'
            );
            $stmt->execute([':pid' => $playerId, ':confed' => $confed]);
            return (bool) $stmt->fetchColumn();

        case 'manager':
            $managerId = (int) ($criterion['id'] ?? 0);
            if ($managerId <= 0) {
                return false;
            }
            $stmt = $pdo->prepare(
                'SELECT 1 FROM player_managers WHERE player_id = :pid AND manager_id = :mid LIMIT 1'
            );
            $stmt->execute([':pid' => $playerId, ':mid' => $managerId]);
            return (bool) $stmt->fetchColumn();

        case 'league':
            $leagueId = (int) ($criterion['id'] ?? 0);
            if ($leagueId <= 0) {
                return false;
            }
            $stmt = $pdo->prepare(
                'SELECT 1
                 FROM player_teams pt
                 INNER JOIN teams t ON t.id = pt.team_id
                 WHERE pt.player_id = :pid AND t.league_id = :lid
                 LIMIT 1'
            );
            $stmt->execute([':pid' => $playerId, ':lid' => $leagueId]);
            return (bool) $stmt->fetchColumn();

        case 'achievement':
            $achId = (int) ($criterion['id'] ?? 0);
            if ($achId <= 0) {
                return false;
            }
            $stmt = $pdo->prepare(
                'SELECT 1 FROM player_achievements WHERE player_id = :pid AND achievement_id = :aid LIMIT 1'
            );
            $stmt->execute([':pid' => $playerId, ':aid' => $achId]);
            return (bool) $stmt->fetchColumn();

        default:
            return false;
    }
}

/**
 * Mengembalikan sub-query SQL (SELECT player_id ...) untuk 1 kriteria,
 * dipakai oleh generator papan untuk menghitung jumlah jawaban valid di irisan sel.
 */
function criterion_player_subquery(array $criterion, string $prefix): array
{
    $type = $criterion['type'] ?? '';
    $param = ':' . $prefix;

    return match ($type) {
        'club' => [
            'sql'    => "SELECT DISTINCT player_id FROM player_teams WHERE team_id = {$param}",
            'params' => [$param => (int) ($criterion['id'] ?? 0)],
        ],
        'country' => [
            'sql'    => "SELECT id AS player_id FROM players WHERE nationality_id = {$param}",
            'params' => [$param => (int) ($criterion['id'] ?? 0)],
        ],
        'confederation' => [
            'sql'    => "SELECT p.id AS player_id FROM players p INNER JOIN teams t ON t.id = p.nationality_id WHERE t.confederation = {$param}",
            'params' => [$param => strtoupper((string) ($criterion['code'] ?? $criterion['id'] ?? ''))],
        ],
        'manager' => [
            'sql'    => "SELECT DISTINCT player_id FROM player_managers WHERE manager_id = {$param}",
            'params' => [$param => (int) ($criterion['id'] ?? 0)],
        ],
        'league' => [
            'sql'    => "SELECT DISTINCT pt.player_id FROM player_teams pt INNER JOIN teams t ON t.id = pt.team_id WHERE t.league_id = {$param}",
            'params' => [$param => (int) ($criterion['id'] ?? 0)],
        ],
        'achievement' => [
            'sql'    => "SELECT DISTINCT player_id FROM player_achievements WHERE achievement_id = {$param}",
            'params' => [$param => (int) ($criterion['id'] ?? 0)],
        ],
        default => [
            'sql'    => 'SELECT 0 AS player_id WHERE 1=0',
            'params' => [],
        ],
    };
}

/**
 * Menghitung jumlah pemain valid yang memenuhi irisan 2 kriteria (untuk Tic Tac Toe 3x3).
 */
function count_intersection_players(PDO $pdo, array $critA, array $critB): int
{
    $subA = criterion_player_subquery($critA, 'a');
    $subB = criterion_player_subquery($critB, 'b');

    $sql = "SELECT COUNT(*) FROM ({$subA['sql']}) AS qa INNER JOIN ({$subB['sql']}) AS qb ON qa.player_id = qb.player_id";
    $stmt = $pdo->prepare($sql);
    $stmt->execute(array_merge($subA['params'], $subB['params']));

    return (int) $stmt->fetchColumn();
}
