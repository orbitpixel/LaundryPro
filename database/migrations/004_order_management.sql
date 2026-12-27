-- Phase 4: select the existing laundrypro database; import after 003_bookings.sql.
-- Additive and safe to re-run. No existing records or columns are reset.
CREATE TABLE IF NOT EXISTS laundry_payment_settings (
    id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
    upi_enabled TINYINT UNSIGNED NOT NULL DEFAULT 0,
    upi_id VARCHAR(100) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT '',
    payee_name VARCHAR(80) NOT NULL DEFAULT '',
    updated_by BIGINT UNSIGNED NOT NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_lp_settings_owner FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE RESTRICT,
    CONSTRAINT chk_lp_settings_singleton CHECK (id=1),
    CONSTRAINT chk_lp_settings_enabled CHECK (upi_enabled IN (0,1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS laundry_payments (
    order_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
    method ENUM('cash','upi') NOT NULL,
    state ENUM('unpaid','pending','paid') NOT NULL DEFAULT 'unpaid',
    amount DECIMAL(14,2) NOT NULL,
    upi_id VARCHAR(100) CHARACTER SET ascii COLLATE ascii_bin NULL,
    payee_name VARCHAR(80) NULL,
    utr CHAR(12) CHARACTER SET ascii COLLATE ascii_bin NULL,
    submitted_at DATETIME NULL,
    verified_at DATETIME NULL,
    verified_by BIGINT UNSIGNED NULL,
    rejection_reason VARCHAR(240) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_lp_payment_utr (utr),
    KEY idx_lp_payment_state (state,method),
    CONSTRAINT fk_lp_payment_order FOREIGN KEY (order_id) REFERENCES laundry_orders(id) ON DELETE RESTRICT,
    CONSTRAINT fk_lp_payment_verifier FOREIGN KEY (verified_by) REFERENCES users(id) ON DELETE RESTRICT,
    CONSTRAINT chk_lp_payment_amount CHECK (amount > 0),
    CONSTRAINT chk_lp_payment_method CHECK (
        (method='cash' AND upi_id IS NULL AND payee_name IS NULL AND utr IS NULL AND state<>'pending') OR
        (method='upi' AND upi_id IS NOT NULL AND payee_name IS NOT NULL AND
            ((state='unpaid' AND utr IS NULL) OR (state IN ('pending','paid') AND utr IS NOT NULL)))
    ),
    CONSTRAINT chk_lp_payment_verified CHECK (
        (state='paid' AND verified_at IS NOT NULL) OR
        (state<>'paid' AND verified_at IS NULL)
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS laundry_order_events (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    order_id BIGINT UNSIGNED NOT NULL,
    actor_user_id BIGINT UNSIGNED NOT NULL,
    event_type VARCHAR(32) NOT NULL,
    old_state VARCHAR(24) NULL,
    new_state VARCHAR(24) NOT NULL,
    method VARCHAR(12) NULL,
    utr CHAR(12) CHARACTER SET ascii COLLATE ascii_bin NULL,
    note VARCHAR(240) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_lp_event_order (order_id,id),
    CONSTRAINT fk_lp_event_order FOREIGN KEY (order_id) REFERENCES laundry_orders(id) ON DELETE RESTRICT,
    CONSTRAINT fk_lp_event_actor FOREIGN KEY (actor_user_id) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
