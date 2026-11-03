-- MediFlow 0006 — Phase 6: patient portal.
-- Patients authenticate against their own table, completely separate from staff `users`, so a portal
-- account can never acquire a staff role or permission, and staff sessions never carry patient identity.

CREATE TABLE IF NOT EXISTS patient_accounts (
    id                   INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    patient_id           INT UNSIGNED NOT NULL UNIQUE,
    password_hash        VARCHAR(255) NULL,
    status               ENUM('invited','active','disabled') NOT NULL DEFAULT 'invited',
    activation_hash      CHAR(64) NULL,
    activation_expires   DATETIME NULL,
    session_version      INT UNSIGNED NOT NULL DEFAULT 1,
    last_login_at        DATETIME NULL,
    invited_by           INT UNSIGNED NULL,
    disabled_reason      VARCHAR(255) NULL,
    created_at           DATETIME NOT NULL,
    updated_at           DATETIME NOT NULL,
    CONSTRAINT fk_pa_patient FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS portal_notifications (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    patient_id  INT UNSIGNED NOT NULL,
    type        VARCHAR(40)  NOT NULL,
    title       VARCHAR(150) NOT NULL,
    body        VARCHAR(255) NULL,
    link        VARCHAR(120) NULL,
    read_at     DATETIME NULL,
    created_at  DATETIME NOT NULL,
    INDEX idx_pn_patient (patient_id, read_at),
    CONSTRAINT fk_pn_patient FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Patients REQUEST appointments; reception confirms them through the normal booking rules.
CREATE TABLE IF NOT EXISTS appointment_requests (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    patient_id      INT UNSIGNED NOT NULL,
    department_id   INT UNSIGNED NULL,
    doctor_id       INT UNSIGNED NULL,
    preferred_date  DATE NOT NULL,
    preferred_time  ENUM('morning','afternoon','any') NOT NULL DEFAULT 'any',
    reason          VARCHAR(255) NULL,
    status          ENUM('pending','booked','declined','withdrawn') NOT NULL DEFAULT 'pending',
    appointment_id  INT UNSIGNED NULL,
    response        VARCHAR(255) NULL,
    handled_by      INT UNSIGNED NULL,
    handled_at      DATETIME NULL,
    created_at      DATETIME NOT NULL,
    INDEX idx_ar_status (status, preferred_date),
    INDEX idx_ar_patient (patient_id),
    CONSTRAINT fk_ar_patient FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE RESTRICT,
    CONSTRAINT fk_ar_appt FOREIGN KEY (appointment_id) REFERENCES appointments(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Data-subject / information requests (NDPA 2023): access, correction, deletion, portability, objection.
CREATE TABLE IF NOT EXISTS data_requests (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    ref           VARCHAR(30)  NOT NULL UNIQUE,
    patient_id    INT UNSIGNED NOT NULL,
    type          ENUM('access','correction','deletion','portability','objection','other') NOT NULL,
    details       TEXT NOT NULL,
    channel       ENUM('portal','in_person','email','phone','letter') NOT NULL DEFAULT 'portal',
    status        ENUM('open','in_progress','completed','rejected','withdrawn') NOT NULL DEFAULT 'open',
    response      TEXT NULL,
    due_date      DATE NOT NULL,
    handled_by    INT UNSIGNED NULL,
    closed_at     DATETIME NULL,
    created_at    DATETIME NOT NULL,
    updated_at    DATETIME NOT NULL,
    INDEX idx_dr_status (status, due_date),
    INDEX idx_dr_patient (patient_id),
    CONSTRAINT fk_dr_patient FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO settings (`key`, `value`, updated_by, updated_at) VALUES
('portal.enabled', '1', NULL, UTC_TIMESTAMP()),
('portal.show_prescriptions', '1', NULL, UTC_TIMESTAMP()),
('privacy.request_days', '30', NULL, UTC_TIMESTAMP());
