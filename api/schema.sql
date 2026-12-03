-- ============================================================
-- Ardson Maritime — skema database (Tahap 1)
-- MySQL / MariaDB · UTF-8 · InnoDB
--
-- Jalankan di phpMyAdmin (Hostinger) pada database `ardson_beta_db`.
-- Aman dijalankan ulang: semua tabel memakai IF NOT EXISTS.
-- ============================================================

SET NAMES utf8mb4;
SET time_zone = '+07:00';

-- ------------------------------------------------------------
-- Lowongan (vacancy)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS jobs (
    `id`                VARCHAR(32)  NOT NULL PRIMARY KEY,
    `title`             VARCHAR(120) NOT NULL,
    `category`          VARCHAR(16)  NOT NULL,              -- deck | engine
    `vessel_type`       VARCHAR(80)  NOT NULL,
    `vessel_name`       VARCHAR(120)          DEFAULT NULL,
    `principal`         VARCHAR(160) NOT NULL,
    `flag_state`        VARCHAR(80)           DEFAULT NULL,
    `salary_min`        INT UNSIGNED          DEFAULT NULL,
    `salary_max`        INT UNSIGNED          DEFAULT NULL,
    `salary_currency`   VARCHAR(8)            DEFAULT 'USD',
    `contract_duration` VARCHAR(60)           DEFAULT NULL,
    `joining_date`      DATE                  DEFAULT NULL,
    `status`            VARCHAR(16)  NOT NULL DEFAULT 'open', -- open | filled | closed
    `posted_at`         DATETIME              DEFAULT NULL,
    `created_at`        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`        DATETIME              DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_jobs_status (status),
    KEY idx_jobs_category (category),
    KEY idx_jobs_posted (posted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Insight (artikel)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS insights (
    `id`         VARCHAR(32)  NOT NULL PRIMARY KEY,
    `slug`       VARCHAR(180) NOT NULL,
    `title`      VARCHAR(200) NOT NULL,
    `tag`        VARCHAR(60)           DEFAULT NULL,
    `date`     DATE                  DEFAULT NULL,
    `read`     VARCHAR(40)           DEFAULT NULL,
    `image`      VARCHAR(500)          DEFAULT NULL,
    `lede`       TEXT                  DEFAULT NULL,
    `body`       MEDIUMTEXT            DEFAULT NULL,
    `status`     VARCHAR(16)  NOT NULL DEFAULT 'published',
    `created_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_insights_slug (slug),
    KEY idx_insights_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Pengaturan situs (brand, hero copy, blok konten) — JSON per section
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS settings (
    `section`    VARCHAR(40) NOT NULL PRIMARY KEY,   -- site | hero | pages | blocks | ...
    `payload`    LONGTEXT    NOT NULL,
    `updated_at` DATETIME    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Pendaftaran seafarer (dari form publik)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS seafarers (
    `id`                 BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    `reference`          VARCHAR(32)     NOT NULL,
    `name`               VARCHAR(120)    NOT NULL,
    `email`              VARCHAR(160)    NOT NULL,
    `phone`              VARCHAR(32)     NOT NULL,
    `applied_rank`       VARCHAR(120)    NOT NULL,
    `department`         VARCHAR(16)     NOT NULL DEFAULT '',   -- deck | engine
    `vessel_experience`  VARCHAR(80)              DEFAULT NULL,
    `certifications`     TEXT                     DEFAULT NULL,  -- JSON array
    `cv_file`            VARCHAR(255)             DEFAULT NULL,
    `cv_original`        VARCHAR(255)             DEFAULT NULL,
    `source_ip`          VARCHAR(64)              DEFAULT NULL,
    `status`             VARCHAR(16)     NOT NULL DEFAULT 'new',
    `notes`              TEXT                     DEFAULT NULL,
    `created_at`         DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`         DATETIME                 DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_seafarers_reference (reference),
    KEY idx_seafarers_email (email),
    KEY idx_seafarers_status (status),
    KEY idx_seafarers_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Permintaan kru (dari principal / shipowner)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS crew_requests (
    `id`                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    `reference`         VARCHAR(32)     NOT NULL,
    `company_name`      VARCHAR(160)    NOT NULL,
    `email`             VARCHAR(160)    NOT NULL,
    `vessel_type`       VARCHAR(80)     NOT NULL,
    `joining_date`      DATE                     DEFAULT NULL,
    `required_ranks`    TEXT            NOT NULL,
    `contract_duration` VARCHAR(60)              DEFAULT NULL,
    `flag_state`        VARCHAR(80)              DEFAULT NULL,
    `emergency`         TINYINT(1)      NOT NULL DEFAULT 0,
    `port`              VARCHAR(120)             DEFAULT NULL,
    `reason`            VARCHAR(120)             DEFAULT NULL,
    `notes`             TEXT                     DEFAULT NULL,
    `status`            VARCHAR(16)     NOT NULL DEFAULT 'new',
    `source_ip`         VARCHAR(64)              DEFAULT NULL,
    `created_at`        DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`        DATETIME                 DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_creq_reference (reference),
    KEY idx_creq_status (status),
    KEY idx_creq_emergency (emergency)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Pesan kontak
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS contacts (
    `id`         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    `name`       VARCHAR(120)    NOT NULL,
    `email`      VARCHAR(160)    NOT NULL,
    `message`    TEXT            NOT NULL,
    `status`     VARCHAR(16)     NOT NULL DEFAULT 'new',
    `source_ip`  VARCHAR(64)              DEFAULT NULL,
    `created_at` DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_contacts_status (status),
    KEY idx_contacts_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Langganan newsletter
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS subscribers (
    `id`            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    `email`         VARCHAR(160)    NOT NULL,
    `subscribed_at` DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_subscribers_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Penghitung referensi (AM-2026-00001) — supaya tidak bentrok
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS counters (
    `name`       VARCHAR(40)     NOT NULL PRIMARY KEY,
    `value`      BIGINT UNSIGNED NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO counters (name, value) VALUES ('seafarer', 0), ('crew_request', 0)
    ON DUPLICATE KEY UPDATE name = name;
