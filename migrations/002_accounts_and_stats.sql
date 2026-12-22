-- User accounts, shared trips, votes, place ratings and visit statistics. Safe to run repeatedly.

ALTER TABLE mt_users
    ADD COLUMN IF NOT EXISTS email_verified_at DATETIME NULL AFTER password_hash,
    ADD COLUMN IF NOT EXISTS bike VARCHAR(80) NOT NULL DEFAULT '' AFTER name,
    ADD COLUMN IF NOT EXISTS settings TEXT NULL;

UPDATE mt_users SET email_verified_at = created_at WHERE role = 'owner' AND email_verified_at IS NULL;

CREATE TABLE IF NOT EXISTS mt_user_tokens (
    selector        CHAR(24) PRIMARY KEY,
    user_id         INT UNSIGNED NOT NULL,
    type            ENUM('verify','reset') NOT NULL,
    validator_hash  CHAR(64) NOT NULL,
    expires_at      DATETIME NOT NULL,
    KEY idx_user (user_id, type),
    CONSTRAINT fk_tokens_user FOREIGN KEY (user_id) REFERENCES mt_users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

-- user_id NULL = a trip shared by somebody who is not logged in.
ALTER TABLE mt_routes
    MODIFY COLUMN user_id INT UNSIGNED NULL,
    ADD COLUMN IF NOT EXISTS source_id CHAR(16) NULL AFTER user_id,
    ADD COLUMN IF NOT EXISTS snapshot MEDIUMTEXT NULL AFTER geometry,
    ADD COLUMN IF NOT EXISTS is_public TINYINT(1) NOT NULL DEFAULT 0,
    ADD COLUMN IF NOT EXISTS published_at DATETIME NULL,
    ADD UNIQUE INDEX IF NOT EXISTS uq_user_source (user_id, source_id),
    ADD INDEX IF NOT EXISTS idx_public (is_public, published_at);

CREATE TABLE IF NOT EXISTS mt_route_votes (
    route_id    INT UNSIGNED NOT NULL,
    user_id     INT UNSIGNED NOT NULL,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (route_id, user_id),
    CONSTRAINT fk_votes_route FOREIGN KEY (route_id) REFERENCES mt_routes (id) ON DELETE CASCADE,
    CONSTRAINT fk_votes_user FOREIGN KEY (user_id) REFERENCES mt_users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

-- Keyed by osm_id: ids in mt_pois change with every data import.
CREATE TABLE IF NOT EXISTS mt_poi_ratings (
    user_id     INT UNSIGNED NOT NULL,
    osm_id      VARCHAR(24) NOT NULL,
    rating      TINYINT UNSIGNED NOT NULL,
    updated_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, osm_id),
    KEY idx_osm (osm_id),
    CONSTRAINT fk_ratings_user FOREIGN KEY (user_id) REFERENCES mt_users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

-- Visit statistics: no cookies, no IP addresses. A visitor is a hash that changes every day.
CREATE TABLE IF NOT EXISTS mt_stat_pageviews (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    pv_key        CHAR(32) NOT NULL,
    ts            INT UNSIGNED NOT NULL,
    day           DATE NOT NULL,
    visitor       CHAR(24) NOT NULL,
    session       CHAR(24) NOT NULL,
    is_entry      TINYINT(1) NOT NULL DEFAULT 0,
    path          VARCHAR(190) NOT NULL,
    section       VARCHAR(20) NOT NULL DEFAULT '',
    status        SMALLINT UNSIGNED NOT NULL DEFAULT 200,
    source        VARCHAR(80) NOT NULL,
    ref           VARCHAR(250) NULL,
    campaign      VARCHAR(250) NULL,
    device        VARCHAR(12) NULL,
    browser       VARCHAR(32) NULL,
    os            VARCHAR(16) NULL,
    browser_lang  CHAR(2) NULL,
    country       CHAR(2) NULL,
    engaged_ms    INT UNSIGNED NOT NULL DEFAULT 0,
    UNIQUE KEY uq_pv_key (pv_key),
    KEY idx_day (day),
    KEY idx_session (session, ts),
    KEY idx_visitor (visitor, ts)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

CREATE TABLE IF NOT EXISTS mt_stat_events (
    id       INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    ts       INT UNSIGNED NOT NULL,
    day      DATE NOT NULL,
    session  CHAR(24) NOT NULL,
    path     VARCHAR(190) NOT NULL,
    type     VARCHAR(12) NOT NULL,
    detail   VARCHAR(100) NOT NULL DEFAULT '',
    KEY idx_day (day, type),
    KEY idx_session (session, type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

CREATE TABLE IF NOT EXISTS mt_stat_bots (
    day   DATE NOT NULL,
    bot   VARCHAR(64) NOT NULL,
    kind  VARCHAR(8) NOT NULL,
    hits  INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (day, bot)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

CREATE TABLE IF NOT EXISTS mt_stat_filter (
    day     DATE NOT NULL,
    reason  VARCHAR(16) NOT NULL,
    hits    INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (day, reason)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

-- Daily totals are kept for good, the detail above is deleted after 13 months.
CREATE TABLE IF NOT EXISTS mt_stat_daily (
    day        DATE PRIMARY KEY,
    visitors   INT UNSIGNED NOT NULL,
    visits     INT UNSIGNED NOT NULL,
    pageviews  INT UNSIGNED NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

CREATE TABLE IF NOT EXISTS mt_stat_meta (
    name   VARCHAR(32) PRIMARY KEY,
    value  VARCHAR(190) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;
