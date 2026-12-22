CREATE TABLE IF NOT EXISTS dpop_replays (
    proof_id CHAR(43) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
    expires_at BIGINT UNSIGNED NOT NULL,
    INDEX dpop_replays_expiry (expires_at)
) ENGINE=InnoDB;
