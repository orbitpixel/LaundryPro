-- Phase 3: run in the existing laundrypro database AFTER 002_catalog.sql.
-- Additive migration; existing users, addresses and catalogue entries are preserved.
CREATE TABLE IF NOT EXISTS laundry_orders (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    request_key CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    address_id BIGINT UNSIGNED NULL,
    pickup_label VARCHAR(40) NOT NULL,
    pickup_address_line VARCHAR(200) NOT NULL,
    pickup_locality VARCHAR(100) NOT NULL,
    pickup_city VARCHAR(80) NOT NULL,
    pickup_state VARCHAR(80) NOT NULL,
    pickup_postal_code CHAR(6) NOT NULL,
    pickup_landmark VARCHAR(120) NOT NULL DEFAULT '',
    pickup_date DATE NOT NULL,
    pickup_slot VARCHAR(20) NOT NULL,
    notes VARCHAR(500) NOT NULL DEFAULT '',
    status VARCHAR(24) NOT NULL DEFAULT 'placed',
    total_quantity SMALLINT UNSIGNED NOT NULL,
    total_amount DECIMAL(14,2) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_order_request (user_id,request_key),
    KEY idx_order_user (user_id,id),
    KEY idx_order_pickup (pickup_date,pickup_slot),
    CONSTRAINT fk_laundry_order_customer FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT,
    CONSTRAINT fk_laundry_order_address FOREIGN KEY (address_id) REFERENCES addresses(id) ON DELETE SET NULL,
    CONSTRAINT chk_order_quantity CHECK (total_quantity BETWEEN 1 AND 500),
    CONSTRAINT chk_order_amount CHECK (total_amount >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS laundry_order_items (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    order_id BIGINT UNSIGNED NOT NULL,
    price_id BIGINT UNSIGNED NOT NULL,
    category_name VARCHAR(100) NOT NULL,
    item_name VARCHAR(100) NOT NULL,
    service_name VARCHAR(100) NOT NULL,
    quantity SMALLINT UNSIGNED NOT NULL,
    unit_price DECIMAL(10,2) NOT NULL,
    line_total DECIMAL(14,2) NOT NULL,
    UNIQUE KEY uq_order_item_price (order_id,price_id),
    KEY idx_order_item_price (price_id),
    CONSTRAINT fk_laundry_line_order FOREIGN KEY (order_id) REFERENCES laundry_orders(id) ON DELETE RESTRICT,
    CONSTRAINT fk_laundry_line_price FOREIGN KEY (price_id) REFERENCES laundry_prices(id) ON DELETE RESTRICT,
    CONSTRAINT chk_laundry_line_quantity CHECK (quantity BETWEEN 1 AND 99),
    CONSTRAINT chk_laundry_line_amount CHECK (unit_price >= 0 AND line_total = unit_price * quantity)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
