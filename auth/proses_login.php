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

$identifier = trim($_POST['identifier'] ?? $_POST['email'] ?? '');
$password = $_POST['password'] ?? '';
$captchaAnswer = trim((string) ($_POST['captcha_answer'] ?? ''));

if ($identifier === '' || $password === '') {
    echo json_encode(['success' => false, 'message' => 'Email/username dan password wajib diisi.', 'captcha_required' => true]);
    exit;
}

if (mb_strlen($identifier) > 100) {
    echo json_encode(['success' => false, 'message' => 'Email atau username terlalu panjang.', 'captcha_required' => true]);
    exit;
}

$captchaExpired = empty($_SESSION['login_captcha_answer'])
    || empty($_SESSION['login_captcha_expires'])
    || (int) $_SESSION['login_captcha_expires'] < time();
$captchaValid = !$captchaExpired
    && hash_equals((string) $_SESSION['login_captcha_answer'], $captchaAnswer);

if (!$captchaValid) {
    http_response_code(422);
    echo json_encode([
        'success' => false,
        'message' => 'Jawaban CAPTCHA salah atau sudah kedaluwarsa.',
        'captcha_required' => true,
    ]);
    unset($_SESSION['login_captcha_answer'], $_SESSION['login_captcha_expires']);
    exit;
}

unset($_SESSION['login_captcha_answer'], $_SESSION['login_captcha_expires']);

$rateLimitKey = loginRateLimitKey($identifier);
try {
    cleanupLoginFailures($pdo);
    $retryAfter = loginRateLimitRemaining($pdo, $rateLimitKey);
    if ($retryAfter > 0) {
        http_response_code(429);
        header('Retry-After: ' . $retryAfter);
        echo json_encode(['success' => false, 'message' => 'Terlalu banyak percobaan login. Coba lagi setelah beberapa saat.']);
        exit;
    }

    $stmt = $pdo->prepare(
        'SELECT id_user AS id, nama AS name, email, username, password_hash AS password
         FROM `user`
         WHERE email = :identifier OR username = :identifier
         LIMIT 1'
    );
    $stmt->execute(['identifier' => $identifier]);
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

    echo json_encode(['success' => false, 'message' => 'Email/username atau password salah.', 'captcha_required' => true]);
} catch (Throwable $e) {
    error_log('Login processing failed: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Terjadi kesalahan pada server.']);
}