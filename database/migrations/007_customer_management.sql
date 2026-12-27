-- Additive, re-runnable migration. Import after 006_notifications.sql.
-- Existing customers without a row remain active with session version zero.
CREATE TABLE IF NOT EXISTS laundry_customer_access (
    user_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
    state ENUM('active','disabled','archived') NOT NULL DEFAULT 'active',
    session_version BIGINT UNSIGNED NOT NULL DEFAULT 0,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_lp_customer_access_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    KEY idx_lp_customer_access_state (state,user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
