-- MediFlow 0003 — Phase 3: staff profiles, schedules, patients, contacts, documents, appointments.
-- All DATETIME values are UTC. Schedule times are hospital-local wall-clock times.

-- Gap-free, concurrency-safe counters (patient numbers, appointment references).
CREATE TABLE IF NOT EXISTS sequences (
    name   VARCHAR(60) NOT NULL PRIMARY KEY,
    value  BIGINT UNSIGNED NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Employment details for staff accounts (1:1 with users).
CREATE TABLE IF NOT EXISTS staff (
    user_id        INT UNSIGNED NOT NULL PRIMARY KEY,
    staff_no       VARCHAR(30)  NOT NULL UNIQUE,
    job_title      VARCHAR(100) NULL,
    specialization VARCHAR(120) NULL,
    license_no     VARCHAR(60)  NULL,
    employment_type ENUM('full_time','part_time','contract','locum','volunteer') NOT NULL DEFAULT 'full_time',
    date_joined    DATE NULL,
    created_at     DATETIME NOT NULL,
    updated_at     DATETIME NOT NULL,
    CONSTRAINT fk_staff_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Weekly availability (used for appointment slots). weekday: 1 = Monday … 7 = Sunday (ISO-8601).
CREATE TABLE IF NOT EXISTS staff_schedules (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id      INT UNSIGNED NOT NULL,
    weekday      TINYINT UNSIGNED NOT NULL,
    start_time   TIME NOT NULL,
    end_time     TIME NOT NULL,
    slot_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 15,
    department_id INT UNSIGNED NULL,
    created_at   DATETIME NOT NULL,
    INDEX idx_sched_user_day (user_id, weekday),
    CONSTRAINT fk_sched_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_sched_dept FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Patient demographics only. Clinical data (allergies, history, vitals…) lives in clinical tables (Phase 4).
CREATE TABLE IF NOT EXISTS patients (
    id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    uuid           CHAR(36)     NOT NULL UNIQUE,
    patient_no     VARCHAR(30)  NOT NULL UNIQUE,
    first_name     VARCHAR(80)  NOT NULL,
    middle_name    VARCHAR(80)  NULL,
    last_name      VARCHAR(80)  NOT NULL,
    sex            ENUM('female','male','intersex','unknown') NOT NULL,
    date_of_birth  DATE NULL,
    dob_estimated  TINYINT(1)   NOT NULL DEFAULT 0,
    phone          VARCHAR(30)  NULL,
    email          VARCHAR(190) NULL,
    address        VARCHAR(255) NULL,
    city           VARCHAR(80)  NULL,
    state          VARCHAR(80)  NULL,
    status         ENUM('active','deceased','archived') NOT NULL DEFAULT 'active',
    registered_by  INT UNSIGNED NULL,
    archived_at    DATETIME NULL,
    archived_by    INT UNSIGNED NULL,
    archive_reason VARCHAR(255) NULL,
    created_at     DATETIME NOT NULL,
    updated_at     DATETIME NOT NULL,
    INDEX idx_pat_name (last_name, first_name),
    INDEX idx_pat_first (first_name),
    INDEX idx_pat_phone (phone),
    INDEX idx_pat_status (status),
    INDEX idx_pat_created (created_at),
    CONSTRAINT fk_pat_regby FOREIGN KEY (registered_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS patient_contacts (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    patient_id   INT UNSIGNED NOT NULL,
    type         ENUM('next_of_kin','emergency') NOT NULL,
    name         VARCHAR(160) NOT NULL,
    relationship VARCHAR(60)  NULL,
    phone        VARCHAR(30)  NOT NULL,
    address      VARCHAR(255) NULL,
    created_at   DATETIME NOT NULL,
    updated_at   DATETIME NOT NULL,
    INDEX idx_pc_patient (patient_id),
    CONSTRAINT fk_pc_patient FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Files live in private storage; only metadata is here. Soft-delete only.
CREATE TABLE IF NOT EXISTS patient_documents (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    patient_id    INT UNSIGNED NOT NULL,
    category      ENUM('identification','referral','consent','external_report','insurance','other') NOT NULL DEFAULT 'other',
    title         VARCHAR(150) NOT NULL,
    original_name VARCHAR(255) NOT NULL,
    stored_path   VARCHAR(255) NOT NULL,
    mime          VARCHAR(100) NOT NULL,
    size_bytes    INT UNSIGNED NOT NULL,
    sha256        CHAR(64)     NOT NULL,
    uploaded_by   INT UNSIGNED NULL,
    created_at    DATETIME NOT NULL,
    deleted_at    DATETIME NULL,
    deleted_by    INT UNSIGNED NULL,
    INDEX idx_pd_patient (patient_id),
    CONSTRAINT fk_pd_patient FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS appointments (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    ref             VARCHAR(30)  NOT NULL UNIQUE,
    patient_id      INT UNSIGNED NOT NULL,
    doctor_id       INT UNSIGNED NOT NULL,
    department_id   INT UNSIGNED NULL,
    starts_at       DATETIME NOT NULL,
    ends_at         DATETIME NOT NULL,
    type            ENUM('consultation','follow_up','procedure','review','walk_in') NOT NULL DEFAULT 'consultation',
    reason          VARCHAR(255) NULL,
    status          ENUM('scheduled','checked_in','in_progress','completed','cancelled','no_show') NOT NULL DEFAULT 'scheduled',
    cancel_reason   VARCHAR(255) NULL,
    rescheduled_count TINYINT UNSIGNED NOT NULL DEFAULT 0,
    created_by      INT UNSIGNED NULL,
    updated_by      INT UNSIGNED NULL,
    checked_in_at   DATETIME NULL,
    completed_at    DATETIME NULL,
    cancelled_at    DATETIME NULL,
    created_at      DATETIME NOT NULL,
    updated_at      DATETIME NOT NULL,
    INDEX idx_appt_doctor_time (doctor_id, starts_at),
    INDEX idx_appt_patient (patient_id, starts_at),
    INDEX idx_appt_time (starts_at),
    INDEX idx_appt_status (status),
    CONSTRAINT fk_appt_patient FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE RESTRICT,
    CONSTRAINT fk_appt_doctor FOREIGN KEY (doctor_id) REFERENCES users(id) ON DELETE RESTRICT,
    CONSTRAINT fk_appt_dept FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO settings (`key`, `value`, updated_by, updated_at) VALUES
('patient.id_prefix', 'MF', NULL, UTC_TIMESTAMP()),
('appointment.default_minutes', '15', NULL, UTC_TIMESTAMP());

-- Staff numbers for accounts that already exist (e.g. the installer's Super Administrator).
INSERT IGNORE INTO staff (user_id, staff_no, created_at, updated_at)
SELECT id, CONCAT('STF-', LPAD(id, 5, '0')), UTC_TIMESTAMP(), UTC_TIMESTAMP() FROM users;

INSERT INTO sequences (name, value)
SELECT 'staff', COALESCE(MAX(id), 0) FROM users
ON DUPLICATE KEY UPDATE value = GREATEST(value, VALUES(value));
