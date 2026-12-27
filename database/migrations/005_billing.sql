-- Phase 5: import into the existing laundrypro database AFTER 004_order_management.sql.
-- Additive migration. Existing orders, payment records and customer data are not rewritten.
CREATE TABLE IF NOT EXISTS laundry_billing_settings (
    id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
    business_name VARCHAR(100) NOT NULL,
    business_address VARCHAR(500) NOT NULL,
    business_phone VARCHAR(30) NOT NULL,
    business_email VARCHAR(160) NOT NULL DEFAULT '',
    updated_by BIGINT UNSIGNED NOT NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_lp_billing_settings_owner FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE RESTRICT,
    CONSTRAINT chk_lp_billing_settings_singleton CHECK (id=1)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS laundry_invoices (
    order_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
    invoice_number VARCHAR(48) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    issued_at DATETIME NOT NULL,
    issued_by BIGINT UNSIGNED NOT NULL,
    business_name VARCHAR(100) NOT NULL,
    business_address VARCHAR(500) NOT NULL,
    business_phone VARCHAR(30) NOT NULL,
    business_email VARCHAR(160) NOT NULL DEFAULT '',
    order_snapshot MEDIUMTEXT NOT NULL,
    amount DECIMAL(14,2) NOT NULL,
    voided_at DATETIME NULL,
    void_reason VARCHAR(240) NULL,
    UNIQUE KEY uq_lp_invoice_number (invoice_number),
    KEY idx_lp_invoice_issued (issued_at),
    CONSTRAINT fk_lp_invoice_order FOREIGN KEY (order_id) REFERENCES laundry_orders(id) ON DELETE RESTRICT,
    CONSTRAINT fk_lp_invoice_issuer FOREIGN KEY (issued_by) REFERENCES users(id) ON DELETE RESTRICT,
    CONSTRAINT chk_lp_invoice_amount CHECK (amount>=0),
    CONSTRAINT chk_lp_invoice_snapshot CHECK (JSON_VALID(order_snapshot)),
    CONSTRAINT chk_lp_invoice_void CHECK (
        (voided_at IS NULL AND void_reason IS NULL) OR
        (voided_at IS NOT NULL AND void_reason IS NOT NULL)
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS laundry_receipts (
    order_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
    receipt_number VARCHAR(48) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    issued_at DATETIME NOT NULL,
    issued_by BIGINT UNSIGNED NOT NULL,
    method ENUM('cash','upi') NOT NULL,
    amount DECIMAL(14,2) NOT NULL,
    utr CHAR(12) CHARACTER SET ascii COLLATE ascii_bin NULL,
    verified_at DATETIME NOT NULL,
    verified_by BIGINT UNSIGNED NOT NULL,
    UNIQUE KEY uq_lp_receipt_number (receipt_number),
    UNIQUE KEY uq_lp_receipt_utr (utr),
    KEY idx_lp_receipt_issued (issued_at),
    CONSTRAINT fk_lp_receipt_invoice FOREIGN KEY (order_id) REFERENCES laundry_invoices(order_id) ON DELETE RESTRICT,
    CONSTRAINT fk_lp_receipt_payment FOREIGN KEY (order_id) REFERENCES laundry_payments(order_id) ON DELETE RESTRICT,
    CONSTRAINT fk_lp_receipt_issuer FOREIGN KEY (issued_by) REFERENCES users(id) ON DELETE RESTRICT,
    CONSTRAINT fk_lp_receipt_verifier FOREIGN KEY (verified_by) REFERENCES users(id) ON DELETE RESTRICT,
    CONSTRAINT chk_lp_receipt_amount CHECK (amount>0),
    CONSTRAINT chk_lp_receipt_method CHECK ((method='cash' AND utr IS NULL) OR (method='upi' AND utr IS NOT NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
