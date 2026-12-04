<?php
session_start();
require_once __DIR__ . '/../config/db.php';
$config = require __DIR__ . '/../config/google.php';
require_once __DIR__ . '/google_oauth_helpers.php';
$config['redirect_uri'] = googleRedirectUri();

function googleHttpRequest($url, $method, array $headers = [], $body = null)
{
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        if ($ch === false) {
            return false;
        }

        $options = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_CUSTOMREQUEST  => $method,
        ];

        if ($headers) {
            $options[CURLOPT_HTTPHEADER] = $headers;
        }
        if ($body !== null) {
            $options[CURLOPT_POSTFIELDS] = $body;
        }

        curl_setopt_array($ch, $options);
        $response = curl_exec($ch);
        $statusCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        return $response !== false && $statusCode >= 200 && $statusCode < 300
            ? $response
            : false;
    }

    $options = [
        'method'        => $method,
        'header'        => implode("\r\n", $headers),
        'timeout'       => 15,
        'ignore_errors' => true,
    ];

    if ($body !== null) {
        $options['content'] = $body;
    }

    $context = stream_context_create(['http' => $options]);
    $response = @file_get_contents($url, false, $context);

    if ($response === false) {
        return false;
    }

    $statusLine = $http_response_header[0] ?? '';
    if (!preg_match('/\s2\d{2}\s/', $statusLine)) {
        return false;
    }

    return $response;
}

// Validasi state
if (
    empty($_GET['state']) ||
    empty($_SESSION['oauth_state']) ||
    !hash_equals($_SESSION['oauth_state'], $_GET['state'])
) {
    die('State OAuth tidak valid.');
}
unset($_SESSION['oauth_state']);

if (empty($_GET['code'])) {
    die('Login Google dibatalkan atau gagal.');
}

// 1. Tukar authorization code dengan access_token / id_token
$tokenUrl = 'https://oauth2.googleapis.com/token';
$postData = [
    'code'          => $_GET['code'],
    'client_id'     => $config['client_id'],
    'client_secret' => $config['client_secret'],
    'redirect_uri'  => $config['redirect_uri'],
    'grant_type'    => 'authorization_code',
];

$tokenResponse = googleHttpRequest(
    $tokenUrl,
    'POST',
    ['Content-Type: application/x-www-form-urlencoded'],
    http_build_query($postData)
);
if ($tokenResponse === false) {
    die('Gagal menghubungi endpoint token Google. Periksa koneksi internet dan konfigurasi PHP OpenSSL/allow_url_fopen.');
}

$tokenData = json_decode($tokenResponse, true);
if (empty($tokenData['access_token'])) {
    die('Gagal mendapatkan token dari Google.');
}

// 2. Ambil data user dari Google UserInfo endpoint
$userInfoResponse = googleHttpRequest(
    'https://www.googleapis.com/oauth2/v3/userinfo',
    'GET',
    [
        'Authorization: Bearer ' . $tokenData['access_token'],
    ]
);
if ($userInfoResponse === false) {
    die('Gagal mengambil profil dari Google. Periksa koneksi internet dan konfigurasi PHP OpenSSL/allow_url_fopen.');
}

$googleUser = json_decode($userInfoResponse, true);
if (
    empty($googleUser['sub']) ||
    empty($googleUser['email']) ||
    empty($googleUser['email_verified'])
) {
    die('Data profil Google tidak lengkap.');
}

$email    = $googleUser['email'];
$name     = $googleUser['name'] ?? explode('@', $email)[0];

// 3. Cari akun dengan email Google yang sudah diverifikasi
$stmt = $pdo->prepare('SELECT id_user AS id, nama AS name, email FROM `user` WHERE email = :email LIMIT 1');
$stmt->execute(['email' => $email]);
$user = $stmt->fetch();

if ($user) {
    $userId   = $user['id'];
    $userName = $user['name'];
} else {
    // Buat akun baru dengan password acak yang tidak diketahui pengguna
    $passwordHash = password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT);
    if ($passwordHash === false) {
        die('Gagal menyiapkan akun Google.');
    }

    $insert = $pdo->prepare('INSERT INTO `user` (nama, username, email, password_hash) VALUES (:name, :username, :email, :password_hash)');
    $insert->execute([
        'name'          => $name,
        'username'      => substr(explode('@', $email, 2)[0], 0, 50),
        'email'         => $email,
        'password_hash' => $passwordHash,
    ]);
    $userId   = $pdo->lastInsertId();
    $userName = $name;
}

// 4. Buat session login FinMate
session_regenerate_id(true);
$_SESSION['user_id']   = $userId;
$_SESSION['user_name'] = $userName;
$_SESSION['user_role'] = 'user';

header('Location: ../beranda.php');
exit;