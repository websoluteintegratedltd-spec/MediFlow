-- MediFlow 0004 — Phase 4: clinical records and laboratory.
-- Clinical rows are never hard-deleted. Mistakes are marked "entered in error" with a reason,
-- and changes to signed records are written to clinical_amendments (who, when, why, previous value).

CREATE TABLE IF NOT EXISTS allergies (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    patient_id    INT UNSIGNED NOT NULL,
    allergen      VARCHAR(150) NOT NULL,
    category      ENUM('drug','food','environmental','other') NOT NULL DEFAULT 'drug',
    reaction      VARCHAR(255) NULL,
    severity      ENUM('mild','moderate','severe','life_threatening','unknown') NOT NULL DEFAULT 'unknown',
    status        ENUM('active','inactive','entered_in_error') NOT NULL DEFAULT 'active',
    status_reason VARCHAR(255) NULL,
    recorded_by   INT UNSIGNED NULL,
    created_at    DATETIME NOT NULL,
    updated_at    DATETIME NOT NULL,
    INDEX idx_allergy_patient (patient_id, status),
    CONSTRAINT fk_allergy_patient FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS medical_history (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    patient_id    INT UNSIGNED NOT NULL,
    category      ENUM('condition','surgical','family','social','obstetric','medication','other') NOT NULL DEFAULT 'condition',
    description   VARCHAR(500) NOT NULL,
    onset         VARCHAR(60) NULL,
    status        ENUM('active','resolved','entered_in_error') NOT NULL DEFAULT 'active',
    status_reason VARCHAR(255) NULL,
    recorded_by   INT UNSIGNED NULL,
    created_at    DATETIME NOT NULL,
    updated_at    DATETIME NOT NULL,
    INDEX idx_hist_patient (patient_id, status),
    CONSTRAINT fk_hist_patient FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS consultations (
    id                 INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    ref                VARCHAR(30)  NOT NULL UNIQUE,
    patient_id         INT UNSIGNED NOT NULL,
    appointment_id     INT UNSIGNED NULL UNIQUE,
    doctor_id          INT UNSIGNED NOT NULL,
    department_id      INT UNSIGNED NULL,
    status             ENUM('draft','completed') NOT NULL DEFAULT 'draft',
    presenting_complaint TEXT NULL,
    history            TEXT NULL,
    examination        TEXT NULL,
    assessment         TEXT NULL,
    plan               TEXT NULL,
    follow_up_instructions TEXT NULL,
    follow_up_date     DATE NULL,
    started_at         DATETIME NOT NULL,
    completed_at       DATETIME NULL,
    amendment_count    SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    created_at         DATETIME NOT NULL,
    updated_at         DATETIME NOT NULL,
    INDEX idx_consult_patient (patient_id, started_at),
    INDEX idx_consult_doctor (doctor_id, status),
    CONSTRAINT fk_consult_patient FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE RESTRICT,
    CONSTRAINT fk_consult_appt FOREIGN KEY (appointment_id) REFERENCES appointments(id) ON DELETE SET NULL,
    CONSTRAINT fk_consult_doctor FOREIGN KEY (doctor_id) REFERENCES users(id) ON DELETE RESTRICT,
    CONSTRAINT fk_consult_dept FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Progress, nursing and addendum notes. Signed on save and immutable afterwards.
CREATE TABLE IF NOT EXISTS clinical_notes (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    patient_id      INT UNSIGNED NOT NULL,
    consultation_id INT UNSIGNED NULL,
    note_type       ENUM('progress','nursing','addendum','procedure','other') NOT NULL DEFAULT 'progress',
    body            TEXT NOT NULL,
    author_id       INT UNSIGNED NOT NULL,
    status          ENUM('signed','entered_in_error') NOT NULL DEFAULT 'signed',
    status_reason   VARCHAR(255) NULL,
    created_at      DATETIME NOT NULL,
    INDEX idx_note_patient (patient_id, created_at),
    INDEX idx_note_consult (consultation_id),
    CONSTRAINT fk_note_patient FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE RESTRICT,
    CONSTRAINT fk_note_consult FOREIGN KEY (consultation_id) REFERENCES consultations(id) ON DELETE RESTRICT,
    CONSTRAINT fk_note_author FOREIGN KEY (author_id) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Traceable amendment history for signed clinical records.
CREATE TABLE IF NOT EXISTS clinical_amendments (
    id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    patient_id     INT UNSIGNED NOT NULL,
    entity_type    VARCHAR(40)  NOT NULL,
    entity_id      INT UNSIGNED NOT NULL,
    field          VARCHAR(60)  NOT NULL,
    previous_value TEXT NULL,
    new_value      TEXT NULL,
    reason         VARCHAR(255) NOT NULL,
    amended_by     INT UNSIGNED NOT NULL,
    amended_at     DATETIME NOT NULL,
    INDEX idx_amend_entity (entity_type, entity_id),
    INDEX idx_amend_patient (patient_id),
    CONSTRAINT fk_amend_patient FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE RESTRICT,
    CONSTRAINT fk_amend_user FOREIGN KEY (amended_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS vital_signs (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    patient_id      INT UNSIGNED NOT NULL,
    consultation_id INT UNSIGNED NULL,
    appointment_id  INT UNSIGNED NULL,
    recorded_at     DATETIME NOT NULL,
    temperature_c   DECIMAL(4,1) NULL,
    pulse_bpm       SMALLINT UNSIGNED NULL,
    resp_rate       SMALLINT UNSIGNED NULL,
    bp_systolic     SMALLINT UNSIGNED NULL,
    bp_diastolic    SMALLINT UNSIGNED NULL,
    spo2            TINYINT UNSIGNED NULL,
    weight_kg       DECIMAL(5,2) NULL,
    height_cm       DECIMAL(5,1) NULL,
    bmi             DECIMAL(4,1) NULL,
    pain_score      TINYINT UNSIGNED NULL,
    blood_glucose   DECIMAL(5,1) NULL,
    notes           VARCHAR(255) NULL,
    recorded_by     INT UNSIGNED NOT NULL,
    status          ENUM('valid','entered_in_error') NOT NULL DEFAULT 'valid',
    status_reason   VARCHAR(255) NULL,
    created_at      DATETIME NOT NULL,
    INDEX idx_vitals_patient (patient_id, recorded_at),
    CONSTRAINT fk_vitals_patient FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE RESTRICT,
    CONSTRAINT fk_vitals_consult FOREIGN KEY (consultation_id) REFERENCES consultations(id) ON DELETE SET NULL,
    CONSTRAINT fk_vitals_user FOREIGN KEY (recorded_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS diagnoses (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    patient_id      INT UNSIGNED NOT NULL,
    consultation_id INT UNSIGNED NOT NULL,
    code            VARCHAR(20)  NULL,
    description     VARCHAR(255) NOT NULL,
    type            ENUM('primary','secondary') NOT NULL DEFAULT 'primary',
    certainty       ENUM('provisional','confirmed') NOT NULL DEFAULT 'provisional',
    status          ENUM('active','resolved','entered_in_error') NOT NULL DEFAULT 'active',
    status_reason   VARCHAR(255) NULL,
    recorded_by     INT UNSIGNED NOT NULL,
    created_at      DATETIME NOT NULL,
    updated_at      DATETIME NOT NULL,
    INDEX idx_dx_patient (patient_id, status),
    INDEX idx_dx_consult (consultation_id),
    CONSTRAINT fk_dx_patient FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE RESTRICT,
    CONSTRAINT fk_dx_consult FOREIGN KEY (consultation_id) REFERENCES consultations(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS prescriptions (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    ref             VARCHAR(30)  NOT NULL UNIQUE,
    patient_id      INT UNSIGNED NOT NULL,
    consultation_id INT UNSIGNED NULL,
    prescriber_id   INT UNSIGNED NOT NULL,
    status          ENUM('active','dispensed','cancelled') NOT NULL DEFAULT 'active',
    notes           VARCHAR(255) NULL,
    allergy_override_reason VARCHAR(255) NULL,
    cancel_reason   VARCHAR(255) NULL,
    cancelled_by    INT UNSIGNED NULL,
    cancelled_at    DATETIME NULL,
    created_at      DATETIME NOT NULL,
    updated_at      DATETIME NOT NULL,
    INDEX idx_rx_patient (patient_id, created_at),
    INDEX idx_rx_status (status),
    CONSTRAINT fk_rx_patient FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE RESTRICT,
    CONSTRAINT fk_rx_consult FOREIGN KEY (consultation_id) REFERENCES consultations(id) ON DELETE RESTRICT,
    CONSTRAINT fk_rx_prescriber FOREIGN KEY (prescriber_id) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- medicine_id will link to the pharmacy catalogue in Phase 5; until then drug_name is free text.
CREATE TABLE IF NOT EXISTS prescription_items (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    prescription_id INT UNSIGNED NOT NULL,
    medicine_id     INT UNSIGNED NULL,
    drug_name       VARCHAR(150) NOT NULL,
    strength        VARCHAR(60)  NULL,
    dosage_form     VARCHAR(40)  NULL,
    dose            VARCHAR(60)  NOT NULL,
    route           VARCHAR(30)  NOT NULL,
    frequency       VARCHAR(60)  NOT NULL,
    duration        VARCHAR(60)  NULL,
    quantity        VARCHAR(40)  NULL,
    instructions    VARCHAR(255) NULL,
    INDEX idx_rxi_rx (prescription_id),
    CONSTRAINT fk_rxi_rx FOREIGN KEY (prescription_id) REFERENCES prescriptions(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS treatment_plans (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    patient_id      INT UNSIGNED NOT NULL,
    consultation_id INT UNSIGNED NULL,
    title           VARCHAR(150) NOT NULL,
    goals           TEXT NULL,
    interventions   TEXT NOT NULL,
    start_date      DATE NOT NULL,
    review_date     DATE NULL,
    status          ENUM('active','completed','cancelled') NOT NULL DEFAULT 'active',
    status_reason   VARCHAR(255) NULL,
    created_by      INT UNSIGNED NOT NULL,
    created_at      DATETIME NOT NULL,
    updated_at      DATETIME NOT NULL,
    INDEX idx_tp_patient (patient_id, status),
    CONSTRAINT fk_tp_patient FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE RESTRICT,
    CONSTRAINT fk_tp_consult FOREIGN KEY (consultation_id) REFERENCES consultations(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- Laboratory ----------
-- Reference ranges are laboratory- and analyser-specific, so MediFlow ships no ranges: each lab enters its own.
CREATE TABLE IF NOT EXISTS lab_tests (
    id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code             VARCHAR(20)  NOT NULL UNIQUE,
    name             VARCHAR(150) NOT NULL,
    category         VARCHAR(60)  NOT NULL DEFAULT 'General',
    specimen         VARCHAR(60)  NULL,
    result_type      ENUM('numeric','text','choice') NOT NULL DEFAULT 'numeric',
    choices          VARCHAR(255) NULL,
    unit             VARCHAR(30)  NULL,
    ref_low          DECIMAL(12,3) NULL,
    ref_high         DECIMAL(12,3) NULL,
    critical_low     DECIMAL(12,3) NULL,
    critical_high    DECIMAL(12,3) NULL,
    reference_text   VARCHAR(255) NULL,
    turnaround_hours SMALLINT UNSIGNED NULL,
    is_active        TINYINT(1) NOT NULL DEFAULT 1,
    created_at       DATETIME NOT NULL,
    updated_at       DATETIME NOT NULL,
    INDEX idx_lt_active (is_active, category)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS lab_orders (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    ref             VARCHAR(30)  NOT NULL UNIQUE,
    patient_id      INT UNSIGNED NOT NULL,
    consultation_id INT UNSIGNED NULL,
    requested_by    INT UNSIGNED NOT NULL,
    priority        ENUM('routine','urgent','stat') NOT NULL DEFAULT 'routine',
    clinical_info   VARCHAR(255) NULL,
    status          ENUM('requested','collected','in_progress','completed','cancelled') NOT NULL DEFAULT 'requested',
    collected_at    DATETIME NULL,
    collected_by    INT UNSIGNED NULL,
    cancel_reason   VARCHAR(255) NULL,
    cancelled_by    INT UNSIGNED NULL,
    created_at      DATETIME NOT NULL,
    updated_at      DATETIME NOT NULL,
    INDEX idx_lo_status (status, priority),
    INDEX idx_lo_patient (patient_id, created_at),
    CONSTRAINT fk_lo_patient FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE RESTRICT,
    CONSTRAINT fk_lo_consult FOREIGN KEY (consultation_id) REFERENCES consultations(id) ON DELETE RESTRICT,
    CONSTRAINT fk_lo_req FOREIGN KEY (requested_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- One row per requested test. Test name/unit/range are copied at request time so later catalogue edits
-- never change what a historic report said.
CREATE TABLE IF NOT EXISTS lab_results (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    lab_order_id    INT UNSIGNED NOT NULL,
    lab_test_id     INT UNSIGNED NOT NULL,
    test_name       VARCHAR(150) NOT NULL,
    unit            VARCHAR(30)  NULL,
    ref_low         DECIMAL(12,3) NULL,
    ref_high        DECIMAL(12,3) NULL,
    reference_text  VARCHAR(255) NULL,
    result_value    VARCHAR(255) NULL,
    result_numeric  DECIMAL(14,4) NULL,
    flag            ENUM('normal','low','high','critical_low','critical_high','abnormal') NULL,
    comment         VARCHAR(255) NULL,
    status          ENUM('pending','entered','verified','cancelled') NOT NULL DEFAULT 'pending',
    entered_by      INT UNSIGNED NULL,
    entered_at      DATETIME NULL,
    verified_by     INT UNSIGNED NULL,
    verified_at     DATETIME NULL,
    amended         TINYINT(1) NOT NULL DEFAULT 0,
    INDEX idx_lr_order (lab_order_id),
    INDEX idx_lr_status (status),
    CONSTRAINT fk_lr_order FOREIGN KEY (lab_order_id) REFERENCES lab_orders(id) ON DELETE RESTRICT,
    CONSTRAINT fk_lr_test FOREIGN KEY (lab_test_id) REFERENCES lab_tests(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO settings (`key`, `value`, updated_by, updated_at) VALUES
('lab.independent_verification', '1', NULL, UTC_TIMESTAMP());
