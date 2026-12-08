<?php
function googleRedirectUri(): string
{
    $scriptName = rawurldecode(str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '/auth/google_login.php'));
    $projectPath = dirname(dirname($scriptName));
    $callbackPath = '/' . implode('/', array_map(
        'rawurlencode',
        explode('/', trim($projectPath . '/auth/google_callback.php', '/'))
    ));
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';

    return $scheme . '://' . $host . $callbackPath;
}

function redirectWithGoogleError(string $message): void
{
    header('Location: ../pages/LoginPage.html?error=' . rawurlencode($message));
    exit;
}

function generateUniqueUsername(PDO $pdo, string $email): string
{
    $prefix = explode('@', $email, 2)[0] ?? '';
    $base = preg_replace('/[^a-zA-Z0-9._-]/', '', $prefix);
    if (!is_string($base) || strlen($base) < 3) {
        $base = 'user';
    }
    $base = substr($base, 0, 42);

    $checkStmt = $pdo->prepare('SELECT 1 FROM `user` WHERE username = :username LIMIT 1');
    $candidate = $base;
    $counter = 1;

    while (true) {
        $checkStmt->execute(['username' => $candidate]);
        if (!$checkStmt->fetchColumn()) {
            return $candidate;
        }
        $suffix = (string) $counter;
        $candidate = substr($base, 0, 50 - strlen($suffix)) . $suffix;
        $counter++;

        if ($counter > 1000) {
            $candidate = substr($base, 0, 41) . '_' . bin2hex(random_bytes(4));
            return $candidate;
        }
    }
}
