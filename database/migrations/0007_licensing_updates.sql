-- MediFlow 0007 — Phase 7: licence state and software update history.
-- Licensing data here is ONLY about the installation (installation ID, plan, dates). No patient data is
-- ever sent to or received from Web Solute's licensing/update service.

-- Every online licence/update check, for transparency to the hospital (what was sent, what came back).
CREATE TABLE IF NOT EXISTS licence_checks (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    kind         ENUM('licence','updates') NOT NULL,
    outcome      VARCHAR(40)  NOT NULL,
    detail       VARCHAR(255) NULL,
    checked_by   INT UNSIGNED NULL,
    created_at   DATETIME NOT NULL,
    INDEX idx_lc_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS update_runs (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    from_version  VARCHAR(20)  NOT NULL,
    to_version    VARCHAR(20)  NOT NULL,
    source        ENUM('online','manual') NOT NULL,
    status        ENUM('running','succeeded','failed_rolled_back','failed_rollback_error','rolled_back') NOT NULL DEFAULT 'running',
    package_sha256 CHAR(64)    NOT NULL,
    db_backup     VARCHAR(255) NULL,
    code_backup   VARCHAR(255) NULL,
    log           MEDIUMTEXT   NULL,
    started_by    INT UNSIGNED NULL,
    started_at    DATETIME NOT NULL,
    finished_at   DATETIME NULL,
    INDEX idx_ur_started (started_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO settings (`key`, `value`, updated_by, updated_at) VALUES
('licence.server_url', NULL, NULL, UTC_TIMESTAMP()),
('licence.key', NULL, NULL, UTC_TIMESTAMP()),
('licence.token', NULL, NULL, UTC_TIMESTAMP()),
('licence.last_online_check', NULL, NULL, UTC_TIMESTAMP());
