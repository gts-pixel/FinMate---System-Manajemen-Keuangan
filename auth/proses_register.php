<?php
require_once __DIR__ . '/../includes/csrf.php';
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../config/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method tidak diizinkan.']);
    exit;
}

requireValidCsrfRequest(true);

$nama = trim($_POST['nama'] ?? '');
$username = trim($_POST['username'] ?? '');
$email = trim($_POST['email'] ?? '');
$password = $_POST['password'] ?? '';
$confirmPassword = $_POST['confirm_password'] ?? '';

if ($nama === '' || $username === '' || $email === '' || $password === '' || $confirmPassword === '') {
    echo json_encode(['success' => false, 'message' => 'Semua kolom wajib diisi.']);
    exit;
}

if (mb_strlen($nama) > 100) {
    echo json_encode(['success' => false, 'message' => 'Nama maksimal 100 karakter.']);
    exit;
}

if (!preg_match('/^[a-zA-Z0-9._-]{3,50}$/', $username)) {
    echo json_encode(['success' => false, 'message' => 'Username harus 3-50 karakter dan hanya boleh berisi huruf, angka, titik, garis bawah, atau tanda hubung.']);
    exit;
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 100) {
    echo json_encode(['success' => false, 'message' => 'Format email tidak valid.']);
    exit;
}

if (strlen($password) < 6) {
    echo json_encode(['success' => false, 'message' => 'Password minimal 6 karakter.']);
    exit;
}

if ($password !== $confirmPassword) {
    echo json_encode(['success' => false, 'message' => 'Konfirmasi password tidak cocok.']);
    exit;
}

try {
    $checkStmt = $pdo->prepare(
        'SELECT email, username FROM `user` WHERE email = :email OR username = :username LIMIT 1'
    );
    $checkStmt->execute([
        'email' => $email,
        'username' => $username,
    ]);
    $existing = $checkStmt->fetch();

    if ($existing) {
        if (strcasecmp($existing['email'], $email) === 0) {
            echo json_encode(['success' => false, 'message' => 'Email sudah terdaftar. Silakan login.']);
            exit;
        }
        echo json_encode(['success' => false, 'message' => 'Username sudah digunakan. Pilih username lain.']);
        exit;
    }

    $passwordHash = password_hash($password, PASSWORD_DEFAULT);
    if ($passwordHash === false) {
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Gagal memproses password.']);
        exit;
    }

    $pdo->beginTransaction();

    $insertUser = $pdo->prepare(
        'INSERT INTO `user` (nama, username, email, password_hash) VALUES (:nama, :username, :email, :password_hash)'
    );
    $insertUser->execute([
        'nama' => $nama,
        'username' => $username,
        'email' => $email,
        'password_hash' => $passwordHash,
    ]);

    $userId = (int) $pdo->lastInsertId();

    // Kategori awal default agar pengguna baru langsung dapat menggunakan fitur Budget & Transaksi
    $defaultCategories = [
        ['Gaji', 'pemasukan'],
        ['Bonus', 'pemasukan'],
        ['Makanan & Minuman', 'pengeluaran'],
        ['Transportasi', 'pengeluaran'],
        ['Tagihan & Utilitas', 'pengeluaran'],
        ['Belanja', 'pengeluaran'],
        ['Hiburan', 'pengeluaran'],
        ['Kesehatan', 'pengeluaran'],
        ['Lainnya', 'pengeluaran'],
    ];

    $catStmt = $pdo->prepare(
        'INSERT INTO `kategori` (id_user, nama_kategori, jenis) VALUES (:id_user, :nama_kategori, :jenis)'
    );
    foreach ($defaultCategories as [$catName, $catType]) {
        $catStmt->execute([
            'id_user' => $userId,
            'nama_kategori' => $catName,
            'jenis' => $catType,
        ]);
    }

    $pdo->commit();

    session_regenerate_id(true);
    unset($_SESSION['csrf_token']);
    $_SESSION['user_id'] = $userId;
    $_SESSION['user_name'] = $nama;
    $_SESSION['user_role'] = 'user';

    echo json_encode([
        'success' => true,
        'message' => 'Akun berhasil dibuat! Mengalihkan ke beranda...',
        'redirect' => '../beranda.php',
    ]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Terjadi kesalahan pada server.']);
}
