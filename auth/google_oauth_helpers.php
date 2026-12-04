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
