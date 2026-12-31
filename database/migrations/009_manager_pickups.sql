-- Phase 8: additive, safe to re-run after 008. Existing orders are unchanged.
CREATE TABLE IF NOT EXISTS laundry_pickup_requests (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    request_key CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    address_id BIGINT UNSIGNED NULL,
    label VARCHAR(40) NOT NULL,
    address_line VARCHAR(200) NOT NULL,
    locality VARCHAR(100) NOT NULL,
    city VARCHAR(80) NOT NULL,
    state VARCHAR(80) NOT NULL,
    postal_code CHAR(6) NOT NULL,
    landmark VARCHAR(120) NOT NULL DEFAULT '',
    pickup_date DATE NOT NULL,
    pickup_slot VARCHAR(20) NOT NULL,
    notes VARCHAR(500) NOT NULL DEFAULT '',
    status ENUM('pending','converted','cancelled') NOT NULL DEFAULT 'pending',
    order_id BIGINT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_pickup_request (user_id,request_key),
    UNIQUE KEY uq_pickup_order (order_id),
    KEY idx_pickup_queue (status,pickup_date,id),
    CONSTRAINT fk_pickup_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT,
    CONSTRAINT fk_pickup_address FOREIGN KEY (address_id) REFERENCES addresses(id) ON DELETE SET NULL,
    CONSTRAINT fk_pickup_order FOREIGN KEY (order_id) REFERENCES laundry_orders(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS laundry_manager_orders (
    order_id BIGINT UNSIGNED PRIMARY KEY,
    actor_id BIGINT UNSIGNED NOT NULL,
    request_key CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    source ENUM('pickup','walkin','request') NOT NULL,
    expected_delivery DATE NULL,
    UNIQUE KEY uq_manager_order_request (request_key),
    CONSTRAINT fk_manager_order FOREIGN KEY (order_id) REFERENCES laundry_orders(id) ON DELETE RESTRICT,
    CONSTRAINT fk_manager_actor FOREIGN KEY (actor_id) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS laundry_manager_line_notes (
    line_id BIGINT UNSIGNED PRIMARY KEY,
    instructions VARCHAR(240) NOT NULL,
    CONSTRAINT fk_manager_line_note FOREIGN KEY (line_id) REFERENCES laundry_order_items(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS laundry_guest_customers (
    user_id BIGINT UNSIGNED PRIMARY KEY,
    activation_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
    expires_at DATETIME NULL,
    CONSTRAINT fk_guest_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
