-- Device-scoped installation status. Safe to import again on an existing database.
CREATE TABLE IF NOT EXISTS laundry_pwa_devices (
    device_key CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
    user_id BIGINT UNSIGNED NULL,
    last_action ENUM('add','not_now') NULL,
    dismissed_until DATETIME NULL,
    installed_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_pwa_user (user_id),
    CONSTRAINT fk_pwa_device_customer FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
