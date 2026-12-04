-- ============================================================
-- Ardson Maritime — tabel untuk admin panel (Tahap 2)
-- Jalankan setelah schema.sql. Aman diulang (IF NOT EXISTS).
-- ============================================================

SET NAMES utf8mb4;

-- ------------------------------------------------------------
-- Akun admin
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS admin_users (
    `id`            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    `name`          VARCHAR(120)    NOT NULL,
    `email`         VARCHAR(160)    NOT NULL,
    `password_hash` VARCHAR(255)    NOT NULL,
    `role`          VARCHAR(40)     NOT NULL DEFAULT 'admin',
    `status`        VARCHAR(16)     NOT NULL DEFAULT 'active',
    `last_login_at` DATETIME                 DEFAULT NULL,
    `created_at`    DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_admin_email (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Sesi login (token bearer)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS admin_sessions (
    `token_hash` VARCHAR(64)  NOT NULL PRIMARY KEY,   -- sha256 dari token
    `user_id`    BIGINT UNSIGNED NOT NULL,
    `issued_at`  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `expires_at` DATETIME     NOT NULL,
    KEY idx_sessions_expiry (`expires_at`),
    KEY idx_sessions_user (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Peran & izin
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS admin_roles (
    `id`          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    `key`         VARCHAR(40)     NOT NULL,
    `label`       VARCHAR(120)    NOT NULL,
    `permissions` TEXT                     DEFAULT NULL,   -- JSON array
    `created_at`  DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_role_key (`key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Log aktivitas
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS admin_logs (
    `id`         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    `level`      VARCHAR(16)     NOT NULL DEFAULT 'info',
    `actor`      VARCHAR(160)             DEFAULT NULL,
    `action`     VARCHAR(160)             DEFAULT NULL,
    `target`     VARCHAR(160)             DEFAULT NULL,
    `detail`     TEXT                     DEFAULT NULL,
    `created_at` DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_logs_level (`level`),
    KEY idx_logs_created (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Catatan backup (metadata saja; berkas .json ditulis ke disk)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS admin_backups (
    `id`         VARCHAR(40)     NOT NULL PRIMARY KEY,
    `label`      VARCHAR(160)             DEFAULT NULL,
    `size_bytes` INT UNSIGNED             DEFAULT NULL,
    `created_at` DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Peran bawaan
-- ------------------------------------------------------------
INSERT INTO admin_roles (`key`, `label`, `permissions`) VALUES
    ('superadmin', 'Super admin', '["*"]'),
    ('editor', 'Editor', '["jobs.write","insights.write","seafarers.read","requests.read"]'),
    ('viewer', 'Viewer', '["jobs.read","insights.read","seafarers.read","requests.read"]')
ON DUPLICATE KEY UPDATE `label` = VALUES(`label`);
