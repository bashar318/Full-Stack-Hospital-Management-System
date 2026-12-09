CREATE TABLE IF NOT EXISTS LoginAttempts (
    AttemptKey CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    FailureCount INT UNSIGNED NOT NULL DEFAULT 0,
    LockedUntil DATETIME DEFAULT NULL,
    LastAttemptAt DATETIME NOT NULL,
    PRIMARY KEY (AttemptKey),
    KEY idx_login_attempts_last_attempt (LastAttemptAt)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
