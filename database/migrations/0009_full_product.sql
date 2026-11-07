-- MediFlow 0009 — patient self sign-up, email, inpatient care (wards, beds, admissions), insurance / HMO claims
-- and clinical documents (referral letters, medical certificates, discharge summaries).

-- ---------- Patient accounts: email sign-in, self sign-up, verification and password reset ----------
ALTER TABLE patient_accounts
    ADD COLUMN email              VARCHAR(190) NULL AFTER patient_id,
    ADD COLUMN email_verified_at  DATETIME NULL AFTER email,
    ADD COLUMN source             ENUM('invite','self') NOT NULL DEFAULT 'invite' AFTER status,
    ADD COLUMN verify_hash        CHAR(64) NULL AFTER activation_expires,
    ADD COLUMN verify_expires     DATETIME NULL AFTER verify_hash,
    ADD COLUMN reset_hash         CHAR(64) NULL AFTER verify_expires,
    ADD COLUMN reset_expires      DATETIME NULL AFTER reset_hash,
    ADD UNIQUE INDEX uq_pa_email (email);

ALTER TABLE patient_accounts MODIFY COLUMN status ENUM('invited','unverified','active','disabled') NOT NULL DEFAULT 'invited';

-- Self-registered records are new and empty. Staff confirm identity (and link to an existing record if the person
-- was already a patient) before anything more than what the patient entered themselves is involved.
ALTER TABLE patients
    ADD COLUMN self_registered       TINYINT(1) NOT NULL DEFAULT 0 AFTER registered_by,
    ADD COLUMN identity_verified_at  DATETIME NULL AFTER self_registered,
    ADD COLUMN identity_verified_by  INT UNSIGNED NULL AFTER identity_verified_at;

-- Every message MediFlow tries to send (never the message body: it may contain personal data).
CREATE TABLE IF NOT EXISTS mail_log (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    recipient   VARCHAR(190) NOT NULL,
    template    VARCHAR(60)  NOT NULL,
    subject     VARCHAR(190) NOT NULL,
    status      ENUM('sent','failed','skipped') NOT NULL,
    error       VARCHAR(255) NULL,
    created_at  DATETIME NOT NULL,
    INDEX idx_ml_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- Inpatient care ----------
CREATE TABLE IF NOT EXISTS wards (
    id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name             VARCHAR(100) NOT NULL UNIQUE,
    code             VARCHAR(20)  NULL,
    type             ENUM('general','private','icu','maternity','paediatric','surgical','isolation','other') NOT NULL DEFAULT 'general',
    gender           ENUM('mixed','female','male') NOT NULL DEFAULT 'mixed',
    department_id    INT UNSIGNED NULL,
    daily_rate_minor BIGINT UNSIGNED NOT NULL DEFAULT 0,
    is_active        TINYINT(1) NOT NULL DEFAULT 1,
    created_at       DATETIME NOT NULL,
    updated_at       DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS beds (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    ward_id     INT UNSIGNED NOT NULL,
    label       VARCHAR(30)  NOT NULL,
    status      ENUM('available','occupied','cleaning','out_of_service') NOT NULL DEFAULT 'available',
    notes       VARCHAR(255) NULL,
    created_at  DATETIME NOT NULL,
    updated_at  DATETIME NOT NULL,
    UNIQUE KEY uq_bed_label (ward_id, label),
    CONSTRAINT fk_bed_ward FOREIGN KEY (ward_id) REFERENCES wards(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS admissions (
    id                     INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    ref                    VARCHAR(20)  NOT NULL UNIQUE,
    patient_id             INT UNSIGNED NOT NULL,
    ward_id                INT UNSIGNED NOT NULL,
    bed_id                 INT UNSIGNED NULL,
    admitting_doctor_id    INT UNSIGNED NOT NULL,
    department_id          INT UNSIGNED NULL,
    consultation_id        INT UNSIGNED NULL,
    status                 ENUM('admitted','discharged','cancelled') NOT NULL DEFAULT 'admitted',
    admitted_at            DATETIME NOT NULL,
    reason                 VARCHAR(255) NOT NULL,
    provisional_diagnosis  VARCHAR(255) NULL,
    expected_discharge     DATE NULL,
    discharged_at          DATETIME NULL,
    discharge_type         ENUM('home','referred','against_advice','transferred_out','deceased') NULL,
    discharge_summary      TEXT NULL,
    discharge_instructions TEXT NULL,
    follow_up_date         DATE NULL,
    discharged_by          INT UNSIGNED NULL,
    cancel_reason          VARCHAR(255) NULL,
    created_by             INT UNSIGNED NULL,
    created_at             DATETIME NOT NULL,
    updated_at             DATETIME NOT NULL,
    INDEX idx_adm_status (status, ward_id),
    INDEX idx_adm_patient (patient_id, admitted_at),
    CONSTRAINT fk_adm_patient FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE RESTRICT,
    CONSTRAINT fk_adm_ward FOREIGN KEY (ward_id) REFERENCES wards(id) ON DELETE RESTRICT,
    CONSTRAINT fk_adm_bed FOREIGN KEY (bed_id) REFERENCES beds(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- MySQL 8 forbids ON DELETE SET NULL/CASCADE on a column used by a stored generated column (MariaDB allows it).
-- Re-create the bed key as RESTRICT so tables left by an earlier, interrupted run of this migration are repaired too.
-- (Beds are never deleted in MediFlow; they are taken out of service.)
ALTER TABLE admissions DROP FOREIGN KEY fk_adm_bed;
ALTER TABLE admissions ADD CONSTRAINT fk_adm_bed FOREIGN KEY (bed_id) REFERENCES beds(id) ON DELETE RESTRICT;

-- A patient can have at most one open admission; enforced with a generated column + unique index.
ALTER TABLE admissions
    ADD COLUMN open_patient INT UNSIGNED AS (IF(status = 'admitted', patient_id, NULL)) STORED,
    ADD COLUMN open_bed INT UNSIGNED AS (IF(status = 'admitted', bed_id, NULL)) STORED,
    ADD UNIQUE INDEX uq_adm_open_patient (open_patient),
    ADD UNIQUE INDEX uq_adm_open_bed (open_bed);

CREATE TABLE IF NOT EXISTS bed_moves (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    admission_id  INT UNSIGNED NOT NULL,
    from_bed_id   INT UNSIGNED NULL,
    to_bed_id     INT UNSIGNED NULL,
    from_ward_id  INT UNSIGNED NULL,
    to_ward_id    INT UNSIGNED NOT NULL,
    reason        VARCHAR(255) NULL,
    moved_by      INT UNSIGNED NULL,
    moved_at      DATETIME NOT NULL,
    INDEX idx_bm_adm (admission_id),
    CONSTRAINT fk_bm_adm FOREIGN KEY (admission_id) REFERENCES admissions(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- Insurance / HMO ----------
CREATE TABLE IF NOT EXISTS payers (
    id                        INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name                      VARCHAR(150) NOT NULL UNIQUE,
    code                      VARCHAR(30)  NULL,
    type                      ENUM('hmo','nhis','company','other') NOT NULL DEFAULT 'hmo',
    contact_name              VARCHAR(120) NULL,
    phone                     VARCHAR(30)  NULL,
    email                     VARCHAR(190) NULL,
    address                   VARCHAR(255) NULL,
    default_coverage_percent  TINYINT UNSIGNED NOT NULL DEFAULT 100,
    is_active                 TINYINT(1) NOT NULL DEFAULT 1,
    created_at                DATETIME NOT NULL,
    updated_at                DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS patient_coverages (
    id                INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    patient_id        INT UNSIGNED NOT NULL,
    payer_id          INT UNSIGNED NOT NULL,
    member_no         VARCHAR(60)  NOT NULL,
    plan_name         VARCHAR(120) NULL,
    coverage_percent  TINYINT UNSIGNED NOT NULL DEFAULT 100,
    valid_from        DATE NULL,
    valid_to          DATE NULL,
    status            ENUM('active','inactive') NOT NULL DEFAULT 'active',
    notes             VARCHAR(255) NULL,
    created_by        INT UNSIGNED NULL,
    created_at        DATETIME NOT NULL,
    updated_at        DATETIME NOT NULL,
    INDEX idx_cov_patient (patient_id, status),
    CONSTRAINT fk_cov_patient FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE RESTRICT,
    CONSTRAINT fk_cov_payer FOREIGN KEY (payer_id) REFERENCES payers(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS claims (
    id                  INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    ref                 VARCHAR(20)  NOT NULL UNIQUE,
    payer_id            INT UNSIGNED NOT NULL,
    patient_id          INT UNSIGNED NOT NULL,
    invoice_id          INT UNSIGNED NOT NULL,
    coverage_id         INT UNSIGNED NULL,
    amount_minor        BIGINT UNSIGNED NOT NULL,
    paid_minor          BIGINT UNSIGNED NOT NULL DEFAULT 0,
    status              ENUM('submitted','approved','partially_paid','paid','rejected','cancelled') NOT NULL DEFAULT 'submitted',
    authorization_code  VARCHAR(60)  NULL,
    decision_note       VARCHAR(255) NULL,
    created_by          INT UNSIGNED NULL,
    submitted_at        DATETIME NOT NULL,
    decided_at          DATETIME NULL,
    updated_at          DATETIME NOT NULL,
    INDEX idx_claim_status (status, payer_id),
    INDEX idx_claim_invoice (invoice_id),
    CONSTRAINT fk_claim_payer FOREIGN KEY (payer_id) REFERENCES payers(id) ON DELETE RESTRICT,
    CONSTRAINT fk_claim_invoice FOREIGN KEY (invoice_id) REFERENCES invoices(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE payments MODIFY COLUMN method ENUM('cash','pos','transfer','paystack','insurance','other') NOT NULL;

-- ---------- Clinical documents ----------
CREATE TABLE IF NOT EXISTS clinical_documents (
    id                   INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    ref                  VARCHAR(20)  NOT NULL UNIQUE,
    patient_id           INT UNSIGNED NOT NULL,
    type                 ENUM('referral','medical_certificate','sick_note','medical_report','discharge_summary') NOT NULL,
    admission_id         INT UNSIGNED NULL,
    title                VARCHAR(190) NOT NULL,
    recipient            VARCHAR(255) NULL,
    body                 TEXT NOT NULL,
    valid_from           DATE NULL,
    valid_to             DATE NULL,
    shared_with_patient  TINYINT(1) NOT NULL DEFAULT 0,
    status               ENUM('issued','revoked') NOT NULL DEFAULT 'issued',
    revoked_reason       VARCHAR(255) NULL,
    author_id            INT UNSIGNED NOT NULL,
    issued_at            DATETIME NOT NULL,
    revoked_at           DATETIME NULL,
    revoked_by           INT UNSIGNED NULL,
    INDEX idx_cd_patient (patient_id, issued_at),
    CONSTRAINT fk_cd_patient FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- Permissions ----------
INSERT IGNORE INTO permissions (slug, module, description) VALUES
('inpatient.view',   'inpatient', 'View wards, beds and admissions'),
('inpatient.admit',  'inpatient', 'Admit and discharge patients'),
('inpatient.manage', 'inpatient', 'Move patients between beds and update bed status'),
('wards.manage',     'inpatient', 'Set up wards, beds and daily rates'),
('insurance.manage', 'billing',   'Manage insurers/HMOs, patient cover and claims'),
('documents.issue',  'clinical',  'Issue referral letters, certificates and medical reports');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.slug IN ('inpatient.view','inpatient.admit','inpatient.manage','wards.manage','insurance.manage','documents.issue') WHERE r.slug = 'super_admin';
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.slug IN ('inpatient.view','wards.manage','insurance.manage') WHERE r.slug = 'admin';
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.slug IN ('inpatient.view','inpatient.admit','inpatient.manage','documents.issue') WHERE r.slug = 'doctor';
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.slug IN ('inpatient.view','inpatient.manage') WHERE r.slug = 'nurse';
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.slug IN ('inpatient.view') WHERE r.slug IN ('receptionist','records_officer');
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.slug IN ('insurance.manage') WHERE r.slug = 'accountant';

-- ---------- Settings ----------
INSERT IGNORE INTO settings (`key`, `value`, updated_by, updated_at) VALUES
('portal.self_signup', '1', NULL, UTC_TIMESTAMP()),
('mail.transport', 'off', NULL, UTC_TIMESTAMP()),
('mail.from_address', NULL, NULL, UTC_TIMESTAMP()),
('mail.from_name', NULL, NULL, UTC_TIMESTAMP()),
('mail.smtp_host', NULL, NULL, UTC_TIMESTAMP()),
('mail.smtp_port', '587', NULL, UTC_TIMESTAMP()),
('mail.smtp_encryption', 'tls', NULL, UTC_TIMESTAMP()),
('mail.smtp_username', NULL, NULL, UTC_TIMESTAMP()),
('mail.smtp_password_enc', NULL, NULL, UTC_TIMESTAMP()),
('mail.appointment_emails', '1', NULL, UTC_TIMESTAMP());
