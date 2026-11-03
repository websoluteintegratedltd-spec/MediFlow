-- MediFlow 0005 — Phase 5: billing, payments (incl. Paystack), pharmacy and inventory.
-- Money is stored as integer minor units (kobo/cents) in *_minor BIGINT columns: no floating-point rounding.

-- ---------- Billing ----------

CREATE TABLE IF NOT EXISTS billable_services (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code         VARCHAR(30)  NOT NULL UNIQUE,
    name         VARCHAR(150) NOT NULL,
    category     ENUM('consultation','procedure','admission','nursing','registration','other') NOT NULL DEFAULT 'other',
    price_minor  BIGINT UNSIGNED NOT NULL DEFAULT 0,
    is_active    TINYINT(1) NOT NULL DEFAULT 1,
    created_at   DATETIME NOT NULL,
    updated_at   DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Plain ADD COLUMN (no IF NOT EXISTS): that syntax is MariaDB-only and fails on MySQL 8.
ALTER TABLE lab_tests ADD COLUMN price_minor BIGINT UNSIGNED NULL AFTER turnaround_hours;

CREATE TABLE IF NOT EXISTS invoices (
    id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    invoice_no       VARCHAR(30)  NOT NULL UNIQUE,
    patient_id       INT UNSIGNED NOT NULL,
    status           ENUM('draft','issued','partially_paid','paid','cancelled') NOT NULL DEFAULT 'draft',
    currency         CHAR(3)      NOT NULL DEFAULT 'NGN',
    subtotal_minor   BIGINT NOT NULL DEFAULT 0,
    discount_minor   BIGINT NOT NULL DEFAULT 0,
    total_minor      BIGINT NOT NULL DEFAULT 0,
    paid_minor       BIGINT NOT NULL DEFAULT 0,
    notes            VARCHAR(255) NULL,
    issued_at        DATETIME NULL,
    issued_by        INT UNSIGNED NULL,
    cancelled_at     DATETIME NULL,
    cancelled_by     INT UNSIGNED NULL,
    cancel_reason    VARCHAR(255) NULL,
    created_by       INT UNSIGNED NULL,
    created_at       DATETIME NOT NULL,
    updated_at       DATETIME NOT NULL,
    INDEX idx_inv_patient (patient_id, status),
    INDEX idx_inv_status (status, issued_at),
    CONSTRAINT fk_inv_patient FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- "origin" identifies what a charge is for (e.g. lab_result:12, dispense_item:7, consultation:3).
-- Its UNIQUE index guarantees the same thing is never billed twice, even under concurrent requests.
CREATE TABLE IF NOT EXISTS invoice_items (
    id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    invoice_id       INT UNSIGNED NOT NULL,
    category         ENUM('consultation','laboratory','pharmacy','procedure','admission','other') NOT NULL DEFAULT 'other',
    origin           VARCHAR(60)  NULL UNIQUE,
    description      VARCHAR(255) NOT NULL,
    quantity         INT UNSIGNED NOT NULL DEFAULT 1,
    unit_price_minor BIGINT UNSIGNED NOT NULL,
    line_total_minor BIGINT UNSIGNED NOT NULL,
    added_by         INT UNSIGNED NULL,
    created_at       DATETIME NOT NULL,
    INDEX idx_ii_invoice (invoice_id),
    CONSTRAINT fk_ii_invoice FOREIGN KEY (invoice_id) REFERENCES invoices(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS invoice_discounts (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    invoice_id    INT UNSIGNED NOT NULL,
    kind          ENUM('percent','amount') NOT NULL,
    value         DECIMAL(12,2) NOT NULL,
    amount_minor  BIGINT UNSIGNED NOT NULL,
    reason        VARCHAR(255) NOT NULL,
    status        ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
    requested_by  INT UNSIGNED NOT NULL,
    decided_by    INT UNSIGNED NULL,
    decided_at    DATETIME NULL,
    decision_note VARCHAR(255) NULL,
    created_at    DATETIME NOT NULL,
    INDEX idx_disc_invoice (invoice_id, status),
    CONSTRAINT fk_disc_invoice FOREIGN KEY (invoice_id) REFERENCES invoices(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS payments (
    id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    receipt_no       VARCHAR(30)  NOT NULL UNIQUE,
    invoice_id       INT UNSIGNED NOT NULL,
    patient_id       INT UNSIGNED NOT NULL,
    amount_minor     BIGINT UNSIGNED NOT NULL,
    method           ENUM('cash','pos','transfer','paystack','other') NOT NULL,
    reference        VARCHAR(100) NULL,
    status           ENUM('successful','reversed') NOT NULL DEFAULT 'successful',
    received_by      INT UNSIGNED NULL,
    received_at      DATETIME NOT NULL,
    notes            VARCHAR(255) NULL,
    reversed_by      INT UNSIGNED NULL,
    reversed_at      DATETIME NULL,
    reversal_reason  VARCHAR(255) NULL,
    created_at       DATETIME NOT NULL,
    INDEX idx_pay_invoice (invoice_id),
    INDEX idx_pay_received (received_at, status),
    INDEX idx_pay_method (method, received_at),
    CONSTRAINT fk_pay_invoice FOREIGN KEY (invoice_id) REFERENCES invoices(id) ON DELETE RESTRICT,
    CONSTRAINT fk_pay_patient FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- One row per Paystack reference. payment_id is set exactly once (the idempotency guard).
-- No card data is ever stored: only reference, status, channel and amounts.
CREATE TABLE IF NOT EXISTS paystack_transactions (
    id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    reference        VARCHAR(100) NOT NULL UNIQUE,
    invoice_id       INT UNSIGNED NOT NULL,
    amount_minor     BIGINT UNSIGNED NOT NULL,
    currency         CHAR(3) NOT NULL,
    payer_email      VARCHAR(190) NOT NULL,
    status           ENUM('initialized','success','failed','abandoned','mismatch') NOT NULL DEFAULT 'initialized',
    authorization_url VARCHAR(255) NULL,
    paystack_id      BIGINT UNSIGNED NULL,
    channel          VARCHAR(30) NULL,
    gateway_response VARCHAR(255) NULL,
    verified_at      DATETIME NULL,
    payment_id       INT UNSIGNED NULL UNIQUE,
    created_by       INT UNSIGNED NULL,
    created_at       DATETIME NOT NULL,
    updated_at       DATETIME NOT NULL,
    INDEX idx_pst_invoice (invoice_id),
    CONSTRAINT fk_pst_invoice FOREIGN KEY (invoice_id) REFERENCES invoices(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Every webhook delivery is logged (valid or not) and de-duplicated by a hash of its body.
CREATE TABLE IF NOT EXISTS paystack_events (
    id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    body_hash        CHAR(64) NOT NULL UNIQUE,
    event            VARCHAR(60) NULL,
    reference        VARCHAR(100) NULL,
    signature_valid  TINYINT(1) NOT NULL,
    outcome          VARCHAR(60) NULL,
    received_at      DATETIME NOT NULL,
    INDEX idx_pse_ref (reference)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- Pharmacy & inventory ----------

CREATE TABLE IF NOT EXISTS medicines (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code            VARCHAR(30)  NOT NULL UNIQUE,
    generic_name    VARCHAR(150) NOT NULL,
    brand_name      VARCHAR(150) NULL,
    strength        VARCHAR(60)  NULL,
    dosage_form     VARCHAR(40)  NULL,
    unit            VARCHAR(30)  NOT NULL DEFAULT 'unit',
    category        VARCHAR(60)  NULL,
    reorder_level   INT UNSIGNED NOT NULL DEFAULT 0,
    price_minor     BIGINT UNSIGNED NOT NULL DEFAULT 0,
    is_active       TINYINT(1) NOT NULL DEFAULT 1,
    created_at      DATETIME NOT NULL,
    updated_at      DATETIME NOT NULL,
    INDEX idx_med_name (generic_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS suppliers (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name            VARCHAR(150) NOT NULL UNIQUE,
    contact_person  VARCHAR(120) NULL,
    phone           VARCHAR(30)  NULL,
    email           VARCHAR(190) NULL,
    address         VARCHAR(255) NULL,
    is_active       TINYINT(1) NOT NULL DEFAULT 1,
    created_at      DATETIME NOT NULL,
    updated_at      DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- A goods-received note: one delivery from a supplier, possibly several batches.
CREATE TABLE IF NOT EXISTS stock_receipts (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    ref             VARCHAR(30)  NOT NULL UNIQUE,
    supplier_id     INT UNSIGNED NULL,
    supplier_invoice VARCHAR(60) NULL,
    received_on     DATE NOT NULL,
    total_cost_minor BIGINT UNSIGNED NOT NULL DEFAULT 0,
    notes           VARCHAR(255) NULL,
    received_by     INT UNSIGNED NOT NULL,
    created_at      DATETIME NOT NULL,
    CONSTRAINT fk_sr_supplier FOREIGN KEY (supplier_id) REFERENCES suppliers(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS stock_batches (
    id                INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    medicine_id       INT UNSIGNED NOT NULL,
    receipt_id        INT UNSIGNED NULL,
    batch_no          VARCHAR(60)  NOT NULL,
    expiry_date       DATE NOT NULL,
    quantity_received INT UNSIGNED NOT NULL,
    quantity_on_hand  INT UNSIGNED NOT NULL,
    unit_cost_minor   BIGINT UNSIGNED NOT NULL DEFAULT 0,
    status            ENUM('available','quarantined','recalled') NOT NULL DEFAULT 'available',
    status_reason     VARCHAR(255) NULL,
    created_at        DATETIME NOT NULL,
    updated_at        DATETIME NOT NULL,
    INDEX idx_batch_fefo (medicine_id, status, expiry_date),
    CONSTRAINT fk_batch_med FOREIGN KEY (medicine_id) REFERENCES medicines(id) ON DELETE RESTRICT,
    CONSTRAINT fk_batch_receipt FOREIGN KEY (receipt_id) REFERENCES stock_receipts(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Append-only stock ledger: on-hand quantities can always be reconciled against it.
CREATE TABLE IF NOT EXISTS stock_movements (
    id           BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    medicine_id  INT UNSIGNED NOT NULL,
    batch_id     INT UNSIGNED NOT NULL,
    type         ENUM('receipt','dispense','adjust_in','adjust_out','expired_writeoff','recall_writeoff','supplier_return') NOT NULL,
    quantity     INT NOT NULL,
    reference    VARCHAR(60) NULL,
    reason       VARCHAR(255) NULL,
    user_id      INT UNSIGNED NOT NULL,
    created_at   DATETIME NOT NULL,
    INDEX idx_mv_med (medicine_id, created_at),
    INDEX idx_mv_batch (batch_id),
    CONSTRAINT fk_mv_med FOREIGN KEY (medicine_id) REFERENCES medicines(id) ON DELETE RESTRICT,
    CONSTRAINT fk_mv_batch FOREIGN KEY (batch_id) REFERENCES stock_batches(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE prescriptions MODIFY status ENUM('active','partially_dispensed','dispensed','cancelled') NOT NULL DEFAULT 'active';

CREATE TABLE IF NOT EXISTS dispensations (
    id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    ref              VARCHAR(30)  NOT NULL UNIQUE,
    prescription_id  INT UNSIGNED NOT NULL,
    patient_id       INT UNSIGNED NOT NULL,
    dispensed_by     INT UNSIGNED NOT NULL,
    notes            VARCHAR(255) NULL,
    created_at       DATETIME NOT NULL,
    INDEX idx_disp_rx (prescription_id),
    CONSTRAINT fk_disp_rx FOREIGN KEY (prescription_id) REFERENCES prescriptions(id) ON DELETE RESTRICT,
    CONSTRAINT fk_disp_patient FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS dispensation_items (
    id                   INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    dispensation_id      INT UNSIGNED NOT NULL,
    prescription_item_id INT UNSIGNED NOT NULL,
    medicine_id          INT UNSIGNED NOT NULL,
    batch_id             INT UNSIGNED NOT NULL,
    quantity             INT UNSIGNED NOT NULL,
    unit_price_minor     BIGINT UNSIGNED NOT NULL,
    INDEX idx_di_disp (dispensation_id),
    INDEX idx_di_rxi (prescription_item_id),
    CONSTRAINT fk_di_disp FOREIGN KEY (dispensation_id) REFERENCES dispensations(id) ON DELETE RESTRICT,
    CONSTRAINT fk_di_batch FOREIGN KEY (batch_id) REFERENCES stock_batches(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO settings (`key`, `value`, updated_by, updated_at) VALUES
('billing.consultation_service_id', NULL, NULL, UTC_TIMESTAMP()),
('pharmacy.expiry_warning_days', '90', NULL, UTC_TIMESTAMP());
