-- Run once on existing databases to enable login rate limiting.
CREATE TABLE IF NOT EXISTS `login_rate_limits` (
    id_rate_limit BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    bucket_hash CHAR(64) NOT NULL,
    window_started_at DATETIME NOT NULL,
    failed_attempts SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    locked_until DATETIME NULL DEFAULT NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_login_rate_bucket (bucket_hash),
    INDEX idx_login_rate_updated (updated_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
