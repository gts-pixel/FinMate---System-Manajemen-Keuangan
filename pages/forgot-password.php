<?php
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/password_reset_mailer.php';
require_once __DIR__ . '/../config/db.php';

function isLocalEnvironment(): bool
{
    $host = strtolower((string) ($_SERVER['SERVER_NAME'] ?? $_SERVER['HTTP_HOST'] ?? ''));
    $host = preg_replace('/:\d+$/', '', $host);
    return in_array($host, ['localhost', '127.0.0.1', '::1'], true);
}

$token = trim((string) ($_GET['token'] ?? $_POST['token'] ?? ''));
$isResetMode = ($token !== '');
$errorMessage = '';
$successMessage = '';
$resetValid = false;
$resetRow = null;

if ($isResetMode) {
    $tokenHash = hash('sha256', $token);
    $stmt = $pdo->prepare(
        'SELECT pr.id_reset, pr.id_user, u.email
         FROM password_reset pr
         INNER JOIN `user` u ON u.id_user = pr.id_user
         WHERE pr.token_hash = :token_hash
           AND pr.used_at IS NULL
           AND pr.expires_at > NOW()
         LIMIT 1'
    );
    $stmt->execute(['token_hash' => $tokenHash]);
    $resetRow = $stmt->fetch();
    $resetValid = (bool) $resetRow;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireValidCsrfRequest();
    $action = $_POST['action'] ?? '';

    if ($action === 'request_reset') {
        $email = trim((string) ($_POST['email'] ?? ''));

        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errorMessage = 'Masukkan alamat email yang valid.';
        } else {
            $userStmt = $pdo->prepare('SELECT id_user, email FROM `user` WHERE email = :email LIMIT 1');
            $userStmt->execute(['email' => $email]);
            $user = $userStmt->fetch();

            if ($user) {
                $rawToken = bin2hex(random_bytes(32));
                $tokenHash = hash('sha256', $rawToken);
                $expiresAt = date('Y-m-d H:i:s', strtotime('+1 hour'));

                $pdo->beginTransaction();
                try {
                    // Tandai token lama yang belum terpakai sebagai sudah kedaluwarsa/terpakai
                    $invalidateStmt = $pdo->prepare(
                        'UPDATE password_reset SET used_at = NOW() WHERE id_user = :id_user AND used_at IS NULL'
                    );
                    $invalidateStmt->execute(['id_user' => (int) $user['id_user']]);

                    $insertStmt = $pdo->prepare(
                        'INSERT INTO password_reset (id_user, token_hash, expires_at) VALUES (:id_user, :token_hash, :expires_at)'
                    );
                    $insertStmt->execute([
                        'id_user' => (int) $user['id_user'],
                        'token_hash' => $tokenHash,
                        'expires_at' => $expiresAt,
                    ]);
                    $resetId = (int) $pdo->lastInsertId();
                    $pdo->commit();

                    $mailConfig = require __DIR__ . '/../config/mail.php';
                    $baseUrl = rtrim($mailConfig['app_base_url'], '/');
                    if ($baseUrl === '' && isLocalEnvironment()) {
                        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
                        $host = 'localhost';
                        $scriptPath = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '/pages/forgot-password.php');
                        $baseUrl = $scheme . '://' . $host . rtrim(dirname($scriptPath), '/');
                    }
                    if ($baseUrl === '') {
                        throw new RuntimeException('APP_BASE_URL must be configured for password reset emails.');
                    }

                    $resetUrl = $baseUrl . '/pages/forgot-password.php?token=' . urlencode($rawToken);
                    try {
                        sendPasswordResetEmail((string) $user['email'], $resetUrl);
                    } catch (Throwable $e) {
                        error_log('Password reset email delivery failed: ' . $e->getMessage());
                        $invalidateToken = $pdo->prepare(
                            'UPDATE password_reset SET used_at = NOW() WHERE id_reset = :id_reset'
                        );
                        $invalidateToken->execute(['id_reset' => $resetId]);
                    }
                } catch (Throwable $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    error_log('Password reset request failed: ' . $e->getMessage());
                    if (!empty($resetId)) {
                        try {
                            $invalidateToken = $pdo->prepare(
                                'UPDATE password_reset SET used_at = NOW() WHERE id_reset = :id_reset'
                            );
                            $invalidateToken->execute(['id_reset' => $resetId]);
                        } catch (Throwable $invalidateError) {
                            error_log('Failed to invalidate undelivered password reset token: ' . $invalidateError->getMessage());
                        }
                    }
                    $errorMessage = 'Terjadi kesalahan saat memproses permintaan reset password.';
                }
            }

            if ($errorMessage === '') {
                $successMessage = 'Jika email terdaftar, tautan reset password akan dikirim ke alamat tersebut. Jika tidak menerima email, periksa konfigurasi email atau coba lagi.';
            }
        }
    } elseif ($action === 'reset_password') {
        $password = (string) ($_POST['password'] ?? '');
        $confirmPassword = (string) ($_POST['confirm_password'] ?? '');

        if (!$resetValid || !$resetRow) {
            $errorMessage = 'Tautan reset password tidak valid atau sudah kedaluwarsa.';
        } elseif (strlen($password) < 6) {
            $errorMessage = 'Password baru minimal 6 karakter.';
        } elseif ($password !== $confirmPassword) {
            $errorMessage = 'Konfirmasi password baru tidak cocok.';
        } else {
            $newHash = password_hash($password, PASSWORD_DEFAULT);
            if ($newHash === false) {
                $errorMessage = 'Gagal mengenkripsi password baru.';
            } else {
                $pdo->beginTransaction();
                try {
                    $updUser = $pdo->prepare('UPDATE `user` SET password_hash = :hash WHERE id_user = :id_user');
                    $updUser->execute([
                        'hash' => $newHash,
                        'id_user' => (int) $resetRow['id_user'],
                    ]);

                    $updToken = $pdo->prepare('UPDATE password_reset SET used_at = NOW() WHERE id_reset = :id_reset');
                    $updToken->execute(['id_reset' => (int) $resetRow['id_reset']]);

                    $pdo->commit();
                    $successMessage = 'Password berhasil diperbarui! Silakan login dengan password baru Anda.';
                    $resetValid = false;
                } catch (Throwable $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    $errorMessage = 'Gagal menyimpan password baru.';
                }
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Lupa Password - FinMate</title>
    <link rel="stylesheet" href="../assets/css/Style.css">
    <link href="https://fonts.googleapis.com/css2?family=Jaldi:wght@400;700&display=swap" rel="stylesheet">
</head>
<body>
    <div class="top-banner"></div>

    <main class="page-wrapper">
        <header class="brand-header">
            <img src="../assets/img/Untitled_Design__6_-removebg-preview.png" alt="FinMate Logo" class="brand-logo">
            <h1 class="brand-title">FinMate</h1>
        </header>

        <section class="login-card">
            <div class="auth-providers">
                <h2 class="providers-heading"><?= $isResetMode ? 'Atur Ulang Password' : 'Lupa Password?' ?></h2>
                <p style="color: #050505; font-size: 1.05rem; line-height: 1.5; margin-bottom: 20px;">
                    <?= $isResetMode
                        ? 'Masukkan password baru minimal 6 karakter untuk mengamankan kembali akun FinMate Anda.'
                        : 'Masukkan alamat email yang terdaftar di FinMate untuk membuat tautan reset password.' ?>
                </p>

                <a href="LoginPage.html" class="provider-btn" style="text-decoration: none; justify-content: center;">
                    <span>Kembali ke Halaman Login</span>
                </a>
            </div>

            <div class="divider" aria-hidden="true"></div>

            <div class="login-form">
                <?php if ($errorMessage !== ''): ?>
                <div class="alert" style="color: #8b0000; background: rgba(255, 255, 255, 0.9); padding: 10px 14px; border-radius: 12px; margin-bottom: 14px; font-size: 0.95rem;">
                    <?= e($errorMessage) ?>
                </div>
                <?php endif; ?>

                <?php if ($successMessage !== ''): ?>
                <div class="alert" style="color: #065f46; background: rgba(255, 255, 255, 0.92); padding: 12px 14px; border-radius: 12px; margin-bottom: 14px; font-size: 0.95rem; word-break: break-word;">
                    <div><?= e($successMessage) ?></div>
                </div>
                <?php endif; ?>

                <?php if ($isResetMode): ?>
                    <?php if ($resetValid): ?>
                    <form method="POST" action="forgot-password.php?token=<?= e(urlencode($token)) ?>">
                        <?= csrfField() ?>
                        <input type="hidden" name="action" value="reset_password">
                        <input type="hidden" name="token" value="<?= e($token) ?>">

                        <div class="input-group">
                            <input type="password" name="password" class="form-input" placeholder="Password Baru (min. 6 karakter)" minlength="6" required>
                        </div>

                        <div class="input-group">
                            <input type="password" name="confirm_password" class="form-input" placeholder="Konfirmasi Password Baru" minlength="6" required>
                        </div>

                        <button type="submit" class="submit-btn">Simpan Password Baru</button>
                    </form>
                    <?php elseif ($successMessage === ''): ?>
                    <div class="alert" style="color: #8b0000; background: rgba(255, 255, 255, 0.9); padding: 12px 14px; border-radius: 12px; margin-bottom: 14px; font-size: 0.95rem;">
                        Tautan reset password tidak valid atau sudah kedaluwarsa. Silakan ajukan permintaan baru.
                    </div>
                    <a href="forgot-password.php" class="submit-btn" style="display: block; text-align: center; text-decoration: none;">Minta Tautan Baru</a>
                    <?php else: ?>
                    <a href="LoginPage.html" class="submit-btn" style="display: block; text-align: center; text-decoration: none;">Login Sekarang</a>
                    <?php endif; ?>
                <?php else: ?>
                <form method="POST" action="forgot-password.php">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="request_reset">

                    <div class="input-group">
                        <input type="email" name="email" class="form-input" placeholder="Masukkan Email Terdaftar" required>
                    </div>

                    <button type="submit" class="submit-btn">Buat Tautan Reset</button>
                </form>
                <?php endif; ?>
            </div>
        </section>
    </main>
</body>
</html>
