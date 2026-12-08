<?php
require_once __DIR__ . '/../includes/session.php';
$config = require __DIR__ . '/../config/google.php';
require_once __DIR__ . '/google_oauth_helpers.php';

if (empty($config['client_id']) || empty($config['client_secret'])) {
    redirectWithGoogleError('Konfigurasi Google OAuth belum diatur. Atur GOOGLE_CLIENT_ID dan GOOGLE_CLIENT_SECRET di file .env.');
}

if (empty($config['redirect_uri'])) {
    $config['redirect_uri'] = googleRedirectUri();
}

// state acak keamanan untuk mencegah CSRF
$state = bin2hex(random_bytes(16));
$_SESSION['oauth_state'] = $state;

$params = http_build_query([
    'client_id'     => $config['client_id'],
    'redirect_uri'  => $config['redirect_uri'],
    'response_type' => 'code',
    'scope'         => 'openid email profile',
    'state'         => $state,
    'prompt'        => 'select_account',
]);

header('Location: https://accounts.google.com/o/oauth2/v2/auth?' . $params);
exit;
