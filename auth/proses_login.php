<?php
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/login_rate_limit.php';
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../config/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method tidak diizinkan.']);
    exit;
}

requireValidCsrfRequest(true);

$email = trim($_POST['email'] ?? '');
$password = $_POST['password'] ?? '';

if ($email === '' || $password === '') {
    echo json_encode(['success' => false, 'message' => 'Email dan password wajib diisi.']);
    exit;
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    echo json_encode(['success' => false, 'message' => 'Format email tidak valid.']);
    exit;
}

$rateLimitKey = loginRateLimitKey($email);
try {
    cleanupLoginFailures($pdo);
    $retryAfter = loginRateLimitRemaining($pdo, $rateLimitKey);
    if ($retryAfter > 0) {
        http_response_code(429);
        header('Retry-After: ' . $retryAfter);
        echo json_encode(['success' => false, 'message' => 'Terlalu banyak percobaan login. Coba lagi setelah beberapa saat.']);
        exit;
    }

    $stmt = $pdo->prepare('SELECT id_user AS id, nama AS name, email, password_hash AS password FROM `user` WHERE email = :email LIMIT 1');
    $stmt->execute(['email' => $email]);
    $user = $stmt->fetch();

    if ($user && is_string($user['password']) && password_verify($password, $user['password'])) {
        clearLoginFailures($pdo, $rateLimitKey);
        session_regenerate_id(true);
        unset($_SESSION['csrf_token']);
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['user_name'] = $user['name'];
        $_SESSION['user_role'] = 'user';

        echo json_encode([
            'success' => true,
            'redirect' => '../beranda.php'
        ]);
        exit;
    }

    recordLoginFailure($pdo, $rateLimitKey);
    $retryAfter = loginRateLimitRemaining($pdo, $rateLimitKey);
    if ($retryAfter > 0) {
        http_response_code(429);
        header('Retry-After: ' . $retryAfter);
        echo json_encode(['success' => false, 'message' => 'Terlalu banyak percobaan login. Coba lagi setelah beberapa saat.']);
        exit;
    }

    echo json_encode(['success' => false, 'message' => 'Email atau password salah.']);
} catch (Throwable $e) {
    error_log('Login processing failed: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Terjadi kesalahan pada server.']);
}