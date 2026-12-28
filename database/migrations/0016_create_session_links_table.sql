-- One-time, expiring links that let a customer upload a fresh ChatGPT
-- session.json onto an order that is already saved. The token is the only
-- secret, so a row is single-use (used_at) and time-boxed (expires_at).
-- One CREATE = one statement, matching the runner's one-exec-per-file contract.
CREATE TABLE IF NOT EXISTS session_links (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    order_id    INT UNSIGNED NOT NULL,
    token       VARCHAR(64) NOT NULL,
    created_by  INT UNSIGNED DEFAULT NULL,
    expires_at  TIMESTAMP NOT NULL,
    used_at     TIMESTAMP NULL DEFAULT NULL,
    used_ip     VARCHAR(45) DEFAULT NULL,
    created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uniq_session_links_token (token),
    KEY idx_session_links_order (order_id),
    CONSTRAINT fk_session_links_order FOREIGN KEY (order_id) REFERENCES orders (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
