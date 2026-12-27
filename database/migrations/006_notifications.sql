-- Phase 7: import after 005_billing.sql into the existing laundrypro database.
-- Additive and safe to re-run. No historical notifications are fabricated.
CREATE TABLE IF NOT EXISTS laundry_notifications (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    recipient_id BIGINT UNSIGNED NOT NULL,
    order_id BIGINT UNSIGNED NOT NULL,
    event_key VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    kind VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    read_at DATETIME NULL,
    UNIQUE KEY uq_lp_notice_event (recipient_id,event_key),
    KEY idx_lp_notice_inbox (recipient_id,id),
    KEY idx_lp_notice_unread (recipient_id,read_at,id),
    CONSTRAINT fk_lp_notice_user FOREIGN KEY (recipient_id) REFERENCES users(id) ON DELETE RESTRICT,
    CONSTRAINT fk_lp_notice_order FOREIGN KEY (order_id) REFERENCES laundry_orders(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
