-- Additive and safe to re-run after 007_customer_management.sql.
-- The absence of a saved prefix keeps the original INV-LP numbering.
CREATE TABLE IF NOT EXISTS laundry_invoice_number_settings (
    id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
    invoice_prefix VARCHAR(24) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    updated_by BIGINT UNSIGNED NOT NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_lp_invoice_prefix_owner FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE RESTRICT,
    CONSTRAINT chk_lp_invoice_prefix_singleton CHECK (id=1)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
