CREATE TABLE request_limits (
    limiter_key CHAR(64) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    attempts INT UNSIGNED NOT NULL,
    window_start BIGINT UNSIGNED NOT NULL
) ENGINE=InnoDB;
