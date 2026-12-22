-- Moto Trips: initial schema. Prefix mt_ keeps the tables apart in a shared database.

CREATE TABLE IF NOT EXISTS mt_users (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    email           VARCHAR(190) NOT NULL UNIQUE,
    password_hash   VARCHAR(255) NOT NULL,
    name            VARCHAR(120) NOT NULL DEFAULT '',
    member_id       INT UNSIGNED NULL,
    role            ENUM('owner','user') NOT NULL DEFAULT 'user',
    created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    last_login_at   DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

CREATE TABLE IF NOT EXISTS mt_login_attempts (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    ip            VARCHAR(45) NOT NULL,
    email         VARCHAR(190) NOT NULL DEFAULT '',
    attempted_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_ip_time (ip, attempted_at),
    KEY idx_email_time (email, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

CREATE TABLE IF NOT EXISTS mt_routes (
    id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id          INT UNSIGNED NOT NULL,
    name             VARCHAR(160) NOT NULL,
    mode             ENUM('loop','a2b') NOT NULL,
    start_lat        DECIMAL(9,6) NOT NULL,
    start_lng        DECIMAL(9,6) NOT NULL,
    end_lat          DECIMAL(9,6) NULL,
    end_lng          DECIMAL(9,6) NULL,
    target_type      ENUM('time','km') NOT NULL,
    target_value     DECIMAL(7,2) NOT NULL,
    params           JSON NULL,
    waypoints        JSON NULL,
    geometry         MEDIUMTEXT NOT NULL,
    distance_m       INT UNSIGNED NOT NULL,
    duration_s       INT UNSIGNED NOT NULL,
    ascent_m         INT UNSIGNED NOT NULL DEFAULT 0,
    descent_m        INT UNSIGNED NOT NULL DEFAULT 0,
    fun_score        TINYINT UNSIGNED NOT NULL DEFAULT 0,
    score_breakdown  JSON NULL,
    is_favorite      TINYINT(1) NOT NULL DEFAULT 0,
    ridden_at        DATE NULL,
    rating           TINYINT UNSIGNED NULL,
    notes            TEXT NULL,
    share_token      CHAR(32) NULL UNIQUE,
    created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_user (user_id, updated_at),
    CONSTRAINT fk_routes_user FOREIGN KEY (user_id) REFERENCES mt_users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

CREATE TABLE IF NOT EXISTS mt_road_segments (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name          VARCHAR(190) NOT NULL DEFAULT '',
    ref           VARCHAR(40) NOT NULL DEFAULT '',
    highway       VARCHAR(20) NOT NULL DEFAULT '',
    way_ids       TEXT NULL,
    length_m      INT UNSIGNED NOT NULL,
    curvature     INT UNSIGNED NOT NULL,
    curvy_per_km  DECIMAL(6,1) NOT NULL,
    urban_share   DECIMAL(4,3) NOT NULL,
    fun_score     DECIMAL(4,1) NOT NULL,
    oneway        TINYINT(1) NOT NULL DEFAULT 0,
    start_lat     DECIMAL(9,6) NOT NULL,
    start_lng     DECIMAL(9,6) NOT NULL,
    end_lat       DECIMAL(9,6) NOT NULL,
    end_lng       DECIMAL(9,6) NOT NULL,
    mid_lat       DECIMAL(9,6) NOT NULL,
    mid_lng       DECIMAL(9,6) NOT NULL,
    min_lat       DECIMAL(9,6) NOT NULL,
    max_lat       DECIMAL(9,6) NOT NULL,
    min_lng       DECIMAL(9,6) NOT NULL,
    max_lng       DECIMAL(9,6) NOT NULL,
    geometry      MEDIUMTEXT NOT NULL,
    KEY idx_mid (mid_lat, mid_lng),
    KEY idx_score (fun_score)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

CREATE TABLE IF NOT EXISTS mt_pois (
    id        INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    osm_id    VARCHAR(24) NOT NULL UNIQUE,
    type      VARCHAR(20) NOT NULL,
    name      VARCHAR(190) NOT NULL DEFAULT '',
    lat       DECIMAL(9,6) NOT NULL,
    lng       DECIMAL(9,6) NOT NULL,
    ele       SMALLINT NULL,
    quality   DECIMAL(3,1) NOT NULL DEFAULT 1,
    wikidata  VARCHAR(20) NOT NULL DEFAULT '',
    website   VARCHAR(255) NOT NULL DEFAULT '',
    KEY idx_pos (lat, lng),
    KEY idx_type (type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

CREATE TABLE IF NOT EXISTS mt_api_cache (
    hash        CHAR(40) PRIMARY KEY,
    provider    VARCHAR(20) NOT NULL,
    response    MEDIUMTEXT NOT NULL,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    expires_at  DATETIME NOT NULL,
    KEY idx_expires (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

CREATE TABLE IF NOT EXISTS mt_api_usage (
    provider  VARCHAR(20) NOT NULL,
    day       DATE NOT NULL,
    calls     INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (provider, day)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

CREATE TABLE IF NOT EXISTS mt_migrations (
    name        VARCHAR(120) PRIMARY KEY,
    applied_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;
