<?php

function loginRateLimitKey(string $email): string
{
    $remoteAddress = (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown');

    return hash('sha256', strtolower(trim($email)) . "\0" . $remoteAddress);
}

function loginRateLimitRemaining(PDO $pdo, string $bucketHash): int
{
    $stmt = $pdo->prepare(
        'SELECT GREATEST(TIMESTAMPDIFF(SECOND, CURRENT_TIMESTAMP, locked_until), 0)
         FROM login_rate_limits
         WHERE bucket_hash = :bucket_hash'
    );
    $stmt->execute(['bucket_hash' => $bucketHash]);

    return max(0, (int) $stmt->fetchColumn());
}

function cleanupLoginFailures(PDO $pdo): void
{
    $pdo->exec(
        'DELETE FROM login_rate_limits
         WHERE updated_at <= DATE_SUB(CURRENT_TIMESTAMP, INTERVAL 1 DAY)'
    );
}

function recordLoginFailure(PDO $pdo, string $bucketHash): void
{
    $stmt = $pdo->prepare(
        'INSERT INTO login_rate_limits (bucket_hash, window_started_at, failed_attempts, locked_until)
         VALUES (:bucket_hash, CURRENT_TIMESTAMP, 1, NULL)
         ON DUPLICATE KEY UPDATE
             locked_until = CASE
                 WHEN window_started_at <= DATE_SUB(CURRENT_TIMESTAMP, INTERVAL 15 MINUTE) THEN NULL
                 WHEN failed_attempts >= 4 THEN DATE_ADD(CURRENT_TIMESTAMP, INTERVAL 15 MINUTE)
                 ELSE locked_until
             END,
             failed_attempts = CASE
                 WHEN window_started_at <= DATE_SUB(CURRENT_TIMESTAMP, INTERVAL 15 MINUTE) THEN 1
                 ELSE failed_attempts + 1
             END,
             window_started_at = CASE
                 WHEN window_started_at <= DATE_SUB(CURRENT_TIMESTAMP, INTERVAL 15 MINUTE) THEN CURRENT_TIMESTAMP
                 ELSE window_started_at
             END'
    );
    $stmt->execute(['bucket_hash' => $bucketHash]);
}

function clearLoginFailures(PDO $pdo, string $bucketHash): void
{
    $stmt = $pdo->prepare('DELETE FROM login_rate_limits WHERE bucket_hash = :bucket_hash');
    $stmt->execute(['bucket_hash' => $bucketHash]);
}
