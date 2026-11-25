-- MediFlow 0010 — Records department: all record types, files, version history, trash, and offline drafts
-- (client_uuid makes uploads from the offline queue idempotent). Every statement is safe to repeat.

CREATE TABLE IF NOT EXISTS record_types (
    id                INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name              VARCHAR(120) NOT NULL UNIQUE,
    code              VARCHAR(20)  NULL,
    description       VARCHAR(255) NULL,
    requires_patient  TINYINT(1) NOT NULL DEFAULT 0,
    retention_years   SMALLINT UNSIGNED NULL,
    is_active         TINYINT(1) NOT NULL DEFAULT 1,
    created_at        DATETIME NOT NULL,
    updated_at        DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- status: draft (not yet filed), active (filed), deleted (in the trash, restorable).
CREATE TABLE IF NOT EXISTS records (
    id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    ref              VARCHAR(20)  NOT NULL UNIQUE,
    record_type_id   INT UNSIGNED NOT NULL,
    patient_id       INT UNSIGNED NULL,
    title            VARCHAR(190) NOT NULL,
    record_date      DATE NULL,
    reference_no     VARCHAR(60)  NULL,
    details          MEDIUMTEXT NULL,
    confidentiality  ENUM('normal','restricted') NOT NULL DEFAULT 'normal',
    status           ENUM('draft','active','deleted') NOT NULL DEFAULT 'draft',
    status_before_delete ENUM('draft','active') NULL,
    version          INT UNSIGNED NOT NULL DEFAULT 1,
    client_uuid      CHAR(36) NULL,
    created_by       INT UNSIGNED NULL,
    updated_by       INT UNSIGNED NULL,
    deleted_by       INT UNSIGNED NULL,
    deleted_at       DATETIME NULL,
    delete_reason    VARCHAR(255) NULL,
    created_at       DATETIME NOT NULL,
    updated_at       DATETIME NOT NULL,
    UNIQUE KEY uq_records_client (client_uuid),
    INDEX idx_records_status (status, record_type_id, updated_at),
    INDEX idx_records_patient (patient_id),
    CONSTRAINT fk_records_type FOREIGN KEY (record_type_id) REFERENCES record_types(id) ON DELETE RESTRICT,
    CONSTRAINT fk_records_patient FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS record_files (
    id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    record_id      INT UNSIGNED NOT NULL,
    original_name  VARCHAR(200) NOT NULL,
    stored_path    VARCHAR(120) NOT NULL,
    mime           VARCHAR(120) NOT NULL,
    size_bytes     INT UNSIGNED NOT NULL,
    sha256         CHAR(64) NOT NULL,
    uploaded_by    INT UNSIGNED NULL,
    created_at     DATETIME NOT NULL,
    deleted_at     DATETIME NULL,
    deleted_by     INT UNSIGNED NULL,
    INDEX idx_rf_record (record_id),
    CONSTRAINT fk_rf_record FOREIGN KEY (record_id) REFERENCES records(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Every change keeps the previous values. client_uuid makes a re-sent offline edit apply only once.
CREATE TABLE IF NOT EXISTS record_versions (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    record_id    INT UNSIGNED NOT NULL,
    version      INT UNSIGNED NOT NULL,
    action       VARCHAR(30)  NOT NULL,
    snapshot     LONGTEXT NOT NULL,
    changed_by   INT UNSIGNED NULL,
    client_uuid  CHAR(36) NULL,
    created_at   DATETIME NOT NULL,
    UNIQUE KEY uq_rv_client (client_uuid),
    INDEX idx_rv_record (record_id, version),
    CONSTRAINT fk_rv_record FOREIGN KEY (record_id) REFERENCES records(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO record_types (name, code, description, requires_patient, retention_years, is_active, created_at, updated_at) VALUES
('Medical record file (case notes)', 'MRF', 'Scanned or summarised paper case notes', 1, NULL, 1, UTC_TIMESTAMP(), UTC_TIMESTAMP()),
('Birth record', 'BIRTH', 'Births at the hospital (for civil registration)', 1, NULL, 1, UTC_TIMESTAMP(), UTC_TIMESTAMP()),
('Death record', 'DEATH', 'Deaths and certificates of cause of death', 1, NULL, 1, UTC_TIMESTAMP(), UTC_TIMESTAMP()),
('Consent form', 'CONSENT', 'Signed consent for procedures, treatment or data use', 1, NULL, 1, UTC_TIMESTAMP(), UTC_TIMESTAMP()),
('Referral or transfer letter (incoming)', 'REFIN', 'Letters and records received from other facilities', 1, NULL, 1, UTC_TIMESTAMP(), UTC_TIMESTAMP()),
('Medico-legal record', 'MEDLEG', 'Police reports, court requests, medico-legal examinations', 0, NULL, 1, UTC_TIMESTAMP(), UTC_TIMESTAMP()),
('Correspondence', 'CORR', 'Letters and emails to and from the hospital', 0, NULL, 1, UTC_TIMESTAMP(), UTC_TIMESTAMP()),
('Administrative record', 'ADMIN', 'Policies, minutes, certificates, licences and other hospital records', 0, NULL, 1, UTC_TIMESTAMP(), UTC_TIMESTAMP()),
('Other', 'OTHER', NULL, 0, NULL, 1, UTC_TIMESTAMP(), UTC_TIMESTAMP());

INSERT IGNORE INTO permissions (slug, module, description) VALUES
('records.view',   'records', 'View records in the records department'),
('records.manage', 'records', 'Create, edit, upload to, delete and restore records; manage record types'),
('records.purge',  'records', 'Permanently delete records from the trash');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.slug IN ('records.view','records.manage','records.purge') WHERE r.slug = 'super_admin';
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.slug IN ('records.view','records.manage') WHERE r.slug = 'records_officer';
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.slug IN ('records.view') WHERE r.slug IN ('admin','doctor','nurse');

INSERT IGNORE INTO settings (`key`, `value`, updated_by, updated_at) VALUES
('records.offline_drafts', '1', NULL, UTC_TIMESTAMP());
