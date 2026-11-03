-- Web Solute Integrated Ltd — MediFlow licensing & update service.
-- Holds ONLY commercial/installation data. It never receives or stores patient information.

CREATE TABLE IF NOT EXISTS admins (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name          VARCHAR(120) NOT NULL,
    email         VARCHAR(190) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    is_active     TINYINT(1) NOT NULL DEFAULT 1,
    last_login_at DATETIME NULL,
    created_at    DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Prices are configurable here; the seeded values are the initial suggestions from the product brief, not fixed rates.
CREATE TABLE IF NOT EXISTS plans (
    id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code             VARCHAR(30)  NOT NULL UNIQUE,
    name             VARCHAR(100) NOT NULL,
    monthly_price_minor BIGINT UNSIGNED NULL,
    user_limit       INT UNSIGNED NOT NULL DEFAULT 0,
    modules          VARCHAR(500) NOT NULL DEFAULT '',
    support_level    VARCHAR(255) NULL,
    is_active        TINYINT(1) NOT NULL DEFAULT 1,
    updated_at       DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS licences (
    id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    licence_ref      VARCHAR(20)  NOT NULL UNIQUE,
    key_hash         CHAR(64)     NOT NULL UNIQUE,
    key_hint         VARCHAR(12)  NOT NULL,
    installation_id  CHAR(36)     NOT NULL,
    hospital_name    VARCHAR(190) NOT NULL,
    contact_name     VARCHAR(120) NULL,
    contact_email    VARCHAR(190) NULL,
    contact_phone    VARCHAR(30)  NULL,
    plan_id          INT UNSIGNED NOT NULL,
    user_limit       INT UNSIGNED NULL,
    modules          VARCHAR(500) NULL,
    starts_on        DATE NOT NULL,
    expires_on       DATE NOT NULL,
    grace_days       SMALLINT UNSIGNED NOT NULL DEFAULT 30,
    support_until    DATE NULL,
    status           ENUM('active','suspended') NOT NULL DEFAULT 'active',
    notes            TEXT NULL,
    last_checkin_at  DATETIME NULL,
    last_version     VARCHAR(20)  NULL,
    created_at       DATETIME NOT NULL,
    updated_at       DATETIME NOT NULL,
    INDEX idx_lic_install (installation_id),
    CONSTRAINT fk_lic_plan FOREIGN KEY (plan_id) REFERENCES plans(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS releases (
    id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    version          VARCHAR(20)  NOT NULL UNIQUE,
    min_from_version VARCHAR(20)  NOT NULL,
    notes            TEXT NULL,
    filename         VARCHAR(120) NOT NULL,
    size             BIGINT UNSIGNED NOT NULL,
    sha256           CHAR(64)     NOT NULL,
    manifest_token   TEXT NOT NULL,
    is_published     TINYINT(1) NOT NULL DEFAULT 0,
    created_at       DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- What installations reported (installation metadata only).
CREATE TABLE IF NOT EXISTS checkins (
    id              BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    licence_id      INT UNSIGNED NULL,
    installation_id CHAR(36) NULL,
    endpoint        VARCHAR(40) NOT NULL,
    version         VARCHAR(20) NULL,
    php             VARCHAR(20) NULL,
    outcome         VARCHAR(40) NOT NULL,
    ip              VARCHAR(45) NULL,
    created_at      DATETIME NOT NULL,
    INDEX idx_ci_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS rate_limits (
    bucket       VARCHAR(120) NOT NULL PRIMARY KEY,
    hits         INT UNSIGNED NOT NULL,
    window_start DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS admin_log (
    id         BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    admin_id   INT UNSIGNED NULL,
    action     VARCHAR(60) NOT NULL,
    detail     VARCHAR(255) NULL,
    ip         VARCHAR(45) NULL,
    created_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Starting point only — edit modules, limits and support before selling. Enterprise is priced per quotation.
INSERT IGNORE INTO plans (code, name, monthly_price_minor, user_limit, modules, support_level, updated_at) VALUES
('starter',      'Starter',      2000000, 10,  'patients,appointments,billing,reports', 'Email support, business hours', UTC_TIMESTAMP()),
('professional', 'Professional', 4500000, 30,  'patients,appointments,clinical,laboratory,pharmacy,billing,reports', 'Email and phone support, business hours', UTC_TIMESTAMP()),
('hospital',     'Hospital',     8000000, 100, 'patients,appointments,clinical,laboratory,pharmacy,billing,reports,portal,online_payments', 'Priority support', UTC_TIMESTAMP()),
('enterprise',   'Enterprise',   NULL,    0,   'all', 'As agreed in contract', UTC_TIMESTAMP());
