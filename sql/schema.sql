-- ============================================================================
-- Football Hexagon Possession Battle & Tic Tac Toe
-- Skema Database Relasional MySQL / MariaDB (11 Tabel)
-- Dioptimalkan untuk 100.000+ pemain dari Transfermarkt, Wikidata, & API Resmi
-- ============================================================================

CREATE DATABASE IF NOT EXISTS football_games
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE football_games;

SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS etl_sync_logs;
DROP TABLE IF EXISTS daily_challenges;
DROP TABLE IF EXISTS player_achievements;
DROP TABLE IF EXISTS achievements;
DROP TABLE IF EXISTS player_managers;
DROP TABLE IF EXISTS manager_teams;
DROP TABLE IF EXISTS managers;
DROP TABLE IF EXISTS player_teams;
DROP TABLE IF EXISTS players;
DROP TABLE IF EXISTS teams;
DROP TABLE IF EXISTS leagues;

SET FOREIGN_KEY_CHECKS = 1;

-- 1. Tabel Liga & Kompetisi (dari Transfermarkt competitions.csv)
CREATE TABLE leagues (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    competition_code VARCHAR(32) NOT NULL,
    name VARCHAR(150) NOT NULL,
    normalized_name VARCHAR(150) NOT NULL,
    country_name VARCHAR(100) DEFAULT NULL,
    confederation VARCHAR(32) DEFAULT NULL,
    sub_type VARCHAR(64) DEFAULT NULL,
    type VARCHAR(64) DEFAULT NULL,
    url VARCHAR(500) DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_league_code (competition_code),
    INDEX idx_league_norm (normalized_name),
    INDEX idx_league_type (type, sub_type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Tabel Tim (Klub & Negara)
CREATE TABLE teams (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(150) NOT NULL,
    normalized_name VARCHAR(150) NOT NULL,
    type ENUM('club', 'country') NOT NULL,
    country_code CHAR(3) DEFAULT NULL,
    confederation VARCHAR(32) DEFAULT NULL,
    league_id INT UNSIGNED DEFAULT NULL,
    logo_url VARCHAR(500) DEFAULT NULL,
    transfermarkt_id VARCHAR(64) DEFAULT NULL,
    wikidata_qid VARCHAR(32) DEFAULT NULL,
    apifootball_id INT UNSIGNED DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_team_league FOREIGN KEY (league_id) REFERENCES leagues(id) ON DELETE SET NULL,
    UNIQUE KEY uq_team_norm_type (normalized_name, type),
    UNIQUE KEY uq_team_tm (transfermarkt_id),
    UNIQUE KEY uq_team_wd (wikidata_qid),
    UNIQUE KEY uq_team_api (apifootball_id),
    INDEX idx_team_type (type),
    INDEX idx_team_confed (confederation),
    INDEX idx_team_league (league_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Tabel Pemain (Mendukung 100.000+ pemain + deduplikasi multi-sumber)
CREATE TABLE players (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(150) NOT NULL,
    normalized_name VARCHAR(150) NOT NULL,
    birth_year SMALLINT UNSIGNED DEFAULT NULL,
    position VARCHAR(50) DEFAULT NULL,
    nationality_id INT UNSIGNED DEFAULT NULL,
    is_retired TINYINT(1) NOT NULL DEFAULT 0,
    image_url VARCHAR(500) DEFAULT NULL,
    popularity_score INT UNSIGNED NOT NULL DEFAULT 50,
    market_value_eur BIGINT UNSIGNED DEFAULT NULL,
    transfermarkt_id VARCHAR(64) DEFAULT NULL,
    wikidata_qid VARCHAR(32) DEFAULT NULL,
    apifootball_id INT UNSIGNED DEFAULT NULL,
    source_flags SET('transfermarkt', 'wikidata', 'apifootball', 'sportmonks') NOT NULL DEFAULT 'transfermarkt',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_player_nationality FOREIGN KEY (nationality_id) REFERENCES teams(id) ON DELETE SET NULL,
    UNIQUE KEY uq_player_tm (transfermarkt_id),
    UNIQUE KEY uq_player_wd (wikidata_qid),
    UNIQUE KEY uq_player_api (apifootball_id),
    INDEX idx_player_norm_birth (normalized_name, birth_year),
    INDEX idx_player_norm_pop (normalized_name, popularity_score DESC),
    INDEX idx_player_nationality (nationality_id),
    INDEX idx_player_popularity (popularity_score DESC),
    FULLTEXT INDEX ft_player_name (name, normalized_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Tabel Relasi Karier Pemain-Tim (Awal hingga Akhir Karier)
CREATE TABLE player_teams (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    player_id INT UNSIGNED NOT NULL,
    team_id INT UNSIGNED NOT NULL,
    start_year SMALLINT UNSIGNED DEFAULT NULL,
    end_year SMALLINT UNSIGNED DEFAULT NULL,
    is_loan TINYINT(1) NOT NULL DEFAULT 0,
    appearances INT UNSIGNED DEFAULT NULL,
    goals INT UNSIGNED DEFAULT NULL,
    CONSTRAINT fk_pt_player FOREIGN KEY (player_id) REFERENCES players(id) ON DELETE CASCADE,
    CONSTRAINT fk_pt_team FOREIGN KEY (team_id) REFERENCES teams(id) ON DELETE CASCADE,
    UNIQUE KEY uq_player_team_spell (player_id, team_id, start_year),
    INDEX idx_pt_player_team (player_id, team_id),
    INDEX idx_pt_team_player (team_id, player_id),
    INDEX idx_pt_team_years (team_id, start_year, end_year)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Tabel Pelatih (Managers)
CREATE TABLE managers (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(150) NOT NULL,
    normalized_name VARCHAR(150) NOT NULL,
    nationality_id INT UNSIGNED DEFAULT NULL,
    image_url VARCHAR(500) DEFAULT NULL,
    transfermarkt_id VARCHAR(64) DEFAULT NULL,
    wikidata_qid VARCHAR(32) DEFAULT NULL,
    apifootball_id INT UNSIGNED DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_manager_nationality FOREIGN KEY (nationality_id) REFERENCES teams(id) ON DELETE SET NULL,
    UNIQUE KEY uq_manager_norm (normalized_name),
    UNIQUE KEY uq_manager_wd (wikidata_qid),
    UNIQUE KEY uq_manager_api (apifootball_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. Tabel Masa Jabatan Pelatih di Klub (dari wikidata_managers.csv)
CREATE TABLE manager_teams (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    manager_id INT UNSIGNED NOT NULL,
    team_id INT UNSIGNED NOT NULL,
    start_year SMALLINT UNSIGNED DEFAULT NULL,
    end_year SMALLINT UNSIGNED DEFAULT NULL,
    CONSTRAINT fk_mt_manager FOREIGN KEY (manager_id) REFERENCES managers(id) ON DELETE CASCADE,
    CONSTRAINT fk_mt_team FOREIGN KEY (team_id) REFERENCES teams(id) ON DELETE CASCADE,
    UNIQUE KEY uq_manager_team_spell (manager_id, team_id, start_year),
    INDEX idx_mt_team_years (team_id, start_year, end_year)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7. Tabel Relasi Pemain pernah Dilatih Pelatih (Hasil Overlap Tahun Karier)
CREATE TABLE player_managers (
    player_id INT UNSIGNED NOT NULL,
    manager_id INT UNSIGNED NOT NULL,
    team_id INT UNSIGNED DEFAULT NULL,
    overlap_start_year SMALLINT UNSIGNED DEFAULT NULL,
    overlap_end_year SMALLINT UNSIGNED DEFAULT NULL,
    PRIMARY KEY (player_id, manager_id),
    CONSTRAINT fk_pm_player FOREIGN KEY (player_id) REFERENCES players(id) ON DELETE CASCADE,
    CONSTRAINT fk_pm_manager FOREIGN KEY (manager_id) REFERENCES managers(id) ON DELETE CASCADE,
    CONSTRAINT fk_pm_team FOREIGN KEY (team_id) REFERENCES teams(id) ON DELETE SET NULL,
    INDEX idx_pm_manager_player (manager_id, player_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 8. Tabel Trofi & Penghargaan Mayor
CREATE TABLE achievements (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(150) NOT NULL,
    normalized_name VARCHAR(150) NOT NULL,
    category ENUM('individual', 'club_trophy', 'international_trophy') NOT NULL DEFAULT 'club_trophy',
    icon_url VARCHAR(500) DEFAULT NULL,
    wikidata_qid VARCHAR(32) DEFAULT NULL,
    UNIQUE KEY uq_ach_norm (normalized_name),
    UNIQUE KEY uq_ach_wd (wikidata_qid),
    INDEX idx_ach_cat (category)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 9. Tabel Relasi Pemain & Trofi/Penghargaan
CREATE TABLE player_achievements (
    player_id INT UNSIGNED NOT NULL,
    achievement_id INT UNSIGNED NOT NULL,
    times_won SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    years_won VARCHAR(255) DEFAULT NULL,
    PRIMARY KEY (player_id, achievement_id),
    CONSTRAINT fk_pa_player FOREIGN KEY (player_id) REFERENCES players(id) ON DELETE CASCADE,
    CONSTRAINT fk_pa_achievement FOREIGN KEY (achievement_id) REFERENCES achievements(id) ON DELETE CASCADE,
    INDEX idx_pa_ach_player (achievement_id, player_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 10. Tabel Tantangan Harian (Opsional)
CREATE TABLE daily_challenges (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    challenge_date DATE NOT NULL,
    game_type ENUM('tictactoe', 'hexagon') NOT NULL,
    board_json JSON NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_daily_date_game (challenge_date, game_type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 11. Tabel Log Sinkronisasi ETL & Cron API
CREATE TABLE etl_sync_logs (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    source ENUM('transfermarkt', 'wikidata', 'apifootball', 'sportmonks', 'import_all') NOT NULL,
    records_processed INT UNSIGNED NOT NULL DEFAULT 0,
    players_upserted INT UNSIGNED NOT NULL DEFAULT 0,
    careers_upserted INT UNSIGNED NOT NULL DEFAULT 0,
    status ENUM('running', 'success', 'failed') NOT NULL DEFAULT 'running',
    message TEXT DEFAULT NULL,
    started_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    finished_at TIMESTAMP NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
