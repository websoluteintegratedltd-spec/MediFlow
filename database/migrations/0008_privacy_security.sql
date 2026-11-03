-- MediFlow 0008 — Phase 8: legal pages, consent, records of processing, breach register,
-- staff two-factor authentication and encrypted backups.

CREATE TABLE IF NOT EXISTS legal_pages (
    slug         VARCHAR(40)  NOT NULL PRIMARY KEY,
    title        VARCHAR(150) NOT NULL,
    body         MEDIUMTEXT   NOT NULL,
    is_published TINYINT(1)   NOT NULL DEFAULT 0,
    version      INT UNSIGNED NOT NULL DEFAULT 1,
    updated_by   INT UNSIGNED NULL,
    updated_at   DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Consent ledger: every grant/withdrawal is a new row; the latest row per purpose is the current state.
CREATE TABLE IF NOT EXISTS patient_consents (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    patient_id   INT UNSIGNED NOT NULL,
    purpose      VARCHAR(40)  NOT NULL,
    granted      TINYINT(1)   NOT NULL,
    method       ENUM('portal','in_person','paper','phone','email_link') NOT NULL,
    recorded_by  INT UNSIGNED NULL,
    notes        VARCHAR(255) NULL,
    created_at   DATETIME NOT NULL,
    INDEX idx_pc_patient (patient_id, purpose, id),
    CONSTRAINT fk_pcons_patient FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Record of processing activities (lawful basis documentation). Seeded rows are drafts for the hospital/DPO to review.
CREATE TABLE IF NOT EXISTS processing_activities (
    id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name             VARCHAR(150) NOT NULL,
    purpose          TEXT NOT NULL,
    data_subjects    VARCHAR(255) NOT NULL,
    data_categories  TEXT NOT NULL,
    lawful_basis     VARCHAR(255) NOT NULL,
    recipients       TEXT NULL,
    retention        VARCHAR(255) NULL,
    security         TEXT NULL,
    transfers        VARCHAR(255) NULL,
    status           ENUM('draft','reviewed') NOT NULL DEFAULT 'draft',
    reviewed_by      INT UNSIGNED NULL,
    reviewed_on      DATE NULL,
    created_at       DATETIME NOT NULL,
    updated_at       DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS breach_incidents (
    id                     INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    ref                    VARCHAR(20)  NOT NULL UNIQUE,
    title                  VARCHAR(190) NOT NULL,
    discovered_at          DATETIME NOT NULL,
    occurred_at            DATETIME NULL,
    description            TEXT NOT NULL,
    data_categories        VARCHAR(255) NULL,
    subjects_affected      INT UNSIGNED NULL,
    risk                   ENUM('unknown','low','medium','high') NOT NULL DEFAULT 'unknown',
    status                 ENUM('open','contained','closed') NOT NULL DEFAULT 'open',
    authority_notified_at  DATETIME NULL,
    subjects_notified_at   DATETIME NULL,
    actions                TEXT NULL,
    reported_by            INT UNSIGNED NULL,
    created_at             DATETIME NOT NULL,
    updated_at             DATETIME NOT NULL,
    INDEX idx_bi_status (status, discovered_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Staff two-factor authentication (TOTP). The secret is AES-256-GCM encrypted with the app key;
-- recovery codes are stored only as hashes.
ALTER TABLE users
    ADD COLUMN mfa_secret_enc VARCHAR(255) NULL AFTER password_changed_at,
    ADD COLUMN mfa_enabled_at DATETIME NULL AFTER mfa_secret_enc,
    ADD COLUMN mfa_recovery   TEXT NULL AFTER mfa_enabled_at,
    ADD COLUMN mfa_last_step  BIGINT UNSIGNED NULL AFTER mfa_recovery;

CREATE TABLE IF NOT EXISTS backups (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    file         VARCHAR(190) NULL,
    kind         ENUM('scheduled','manual') NOT NULL,
    status       ENUM('running','ok','failed') NOT NULL DEFAULT 'running',
    size         BIGINT UNSIGNED NULL,
    sha256       CHAR(64) NULL,
    db_tables    INT UNSIGNED NULL,
    db_rows      INT UNSIGNED NULL,
    files        INT UNSIGNED NULL,
    error        VARCHAR(255) NULL,
    verified_at  DATETIME NULL,
    verify_ok    TINYINT(1) NULL,
    verify_note  VARCHAR(255) NULL,
    created_by   INT UNSIGNED NULL,
    started_at   DATETIME NOT NULL,
    finished_at  DATETIME NULL,
    INDEX idx_bk_started (started_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO settings (`key`, `value`, updated_by, updated_at) VALUES
('security.mfa_required_roles', '', NULL, UTC_TIMESTAMP()),
('backup.frequency_hours', '24', NULL, UTC_TIMESTAMP()),
('backup.keep', '14', NULL, UTC_TIMESTAMP()),
('retention.audit_years', '7', NULL, UTC_TIMESTAMP()),
('retention.notifications_days', '180', NULL, UTC_TIMESTAMP()),
('retention.operational_days', '90', NULL, UTC_TIMESTAMP()),
('retention.patient_review_years', '10', NULL, UTC_TIMESTAMP()),
('privacy.breach_notify_hours', '72', NULL, UTC_TIMESTAMP()),
('privacy.dpo_name', NULL, NULL, UTC_TIMESTAMP()),
('privacy.dpo_email', NULL, NULL, UTC_TIMESTAMP());

INSERT INTO processing_activities (name, purpose, data_subjects, data_categories, lawful_basis, recipients, retention, security, transfers, created_at, updated_at) VALUES
('Patient registration and care', 'Identifying patients and providing diagnosis, treatment and continuity of care.', 'Patients; next of kin and emergency contacts', 'Identity and contact details; health data (consultations, diagnoses, prescriptions, laboratory results, vital signs)', 'DRAFT — to be confirmed by the hospital/DPO (typically provision of health care / vital interests / legal obligation)', 'Treating clinical staff; laboratory; pharmacy', 'DRAFT — per the hospital''s medical records retention policy', 'Role-based access; audit log; encrypted backups; HTTPS', 'None by MediFlow', UTC_TIMESTAMP(), UTC_TIMESTAMP()),
('Billing and payments', 'Invoicing, receiving payments and financial records.', 'Patients and payers', 'Identity and contact details; invoices; payment references (no card data)', 'DRAFT — to be confirmed (typically contract / legal obligation)', 'Accounts staff; Paystack (if online payments are enabled)', 'DRAFT — per financial record-keeping obligations', 'Role-based access; server-side payment verification', 'Paystack processes online payments (review its terms)', UTC_TIMESTAMP(), UTC_TIMESTAMP()),
('Staff accounts and audit', 'Controlling access to systems and keeping an audit trail.', 'Staff', 'Name, work contact details, role, sign-in activity', 'DRAFT — to be confirmed (typically legitimate interests / legal obligation)', 'Hospital administrators', 'DRAFT — audit log retention setting', 'Hash-chained audit log; optional two-factor sign-in', 'None by MediFlow', UTC_TIMESTAMP(), UTC_TIMESTAMP()),
('Software licensing and updates', 'Licence verification and update checks with Web Solute Integrated Ltd.', 'The hospital (installation)', 'Installation ID, licence key, software and PHP version only — no patient data', 'DRAFT — contract with Web Solute', 'Web Solute Integrated Ltd', 'Per licence agreement', 'Signed licences; HTTPS', 'Depends on Web Solute hosting location — confirm in the DPA', UTC_TIMESTAMP(), UTC_TIMESTAMP());
