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

try {
    $suffix = bin2hex(random_bytes(4));
    $guestName = 'Guest';
    $guestUsername = 'guest_' . $suffix;
    $guestEmail = $guestUsername . '@finmate.local';
    $passwordHash = password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT);

    if ($passwordHash === false) {
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Gagal menyiapkan sesi tamu.']);
        exit;
    }

    $pdo->beginTransaction();

    $insertUser = $pdo->prepare(
        'INSERT INTO `user` (nama, username, email, password_hash) VALUES (:nama, :username, :email, :password_hash)'
    );
    $insertUser->execute([
        'nama' => $guestName,
        'username' => $guestUsername,
        'email' => $guestEmail,
        'password_hash' => $passwordHash,
    ]);
    $userId = (int) $pdo->lastInsertId();

    // Kategori awal untuk akun tamu
    $categories = [
        'Gaji' => 'pemasukan',
        'Bonus' => 'pemasukan',
        'Makanan & Minuman' => 'pengeluaran',
        'Transportasi' => 'pengeluaran',
        'Tagihan & Utilitas' => 'pengeluaran',
        'Belanja' => 'pengeluaran',
        'Hiburan' => 'pengeluaran',
        'Kesehatan' => 'pengeluaran',
        'Lainnya' => 'pengeluaran',
    ];

    $catStmt = $pdo->prepare(
        'INSERT INTO `kategori` (id_user, nama_kategori, jenis) VALUES (:id_user, :nama_kategori, :jenis)'
    );
    $catIds = [];
    foreach ($categories as $catName => $catType) {
        $catStmt->execute([
            'id_user' => $userId,
            'nama_kategori' => $catName,
            'jenis' => $catType,
        ]);
        $catIds[$catName] = (int) $pdo->lastInsertId();
    }

    // Data contoh transaksi agar dashboard & grafik langsung terisi
    $today = date('Y-m-d');
    $monthStart = date('Y-m-01');
    $twoDaysAgo = date('Y-m-d', strtotime('-2 days'));
    $oneDayAgo = date('Y-m-d', strtotime('-1 day'));

    $sampleTransactions = [
        [$catIds['Gaji'], $monthStart, 'Gaji Bulanan (Demo)', 'pemasukan', 5500000],
        [$catIds['Makanan & Minuman'], $twoDaysAgo, 'Makan Siang & Kopi', 'pengeluaran', 85000],
        [$catIds['Transportasi'], $oneDayAgo, 'Isi BBM & Parkir', 'pengeluaran', 120000],
        [$catIds['Hiburan'], $today, 'Langganan Streaming', 'pengeluaran', 65000],
    ];

    $txStmt = $pdo->prepare(
        'INSERT INTO `transaksi` (id_user, id_kategori, tanggal, deskripsi, jenis, nominal)
         VALUES (:id_user, :id_kategori, :tanggal, :deskripsi, :jenis, :nominal)'
    );
    foreach ($sampleTransactions as [$catId, $tanggal, $deskripsi, $jenis, $nominal]) {
        $txStmt->execute([
            'id_user' => $userId,
            'id_kategori' => $catId,
            'tanggal' => $tanggal,
            'deskripsi' => $deskripsi,
            'jenis' => $jenis,
            'nominal' => $nominal,
        ]);
    }

    // Data contoh budget bulan berjalan
    $currentPeriod = date('Y-m');
    $budgetStmt = $pdo->prepare(
        'INSERT INTO `budget` (id_user, id_kategori, periode, jumlah_budget) VALUES (:id_user, :id_kategori, :periode, :jumlah_budget)'
    );
    $sampleBudgets = [
        [$catIds['Makanan & Minuman'], 1500000],
        [$catIds['Transportasi'], 600000],
        [$catIds['Hiburan'], 300000],
    ];
    foreach ($sampleBudgets as [$catId, $limit]) {
        $budgetStmt->execute([
            'id_user' => $userId,
            'id_kategori' => $catId,
            'periode' => $currentPeriod,
            'jumlah_budget' => $limit,
        ]);
    }

    // Data contoh tujuan menabung
    $goalStmt = $pdo->prepare(
        'INSERT INTO `tujuan_menabung` (id_user, nama_target, jumlah_target, terkumpul, batas_waktu)
         VALUES (:id_user, :nama_target, :jumlah_target, :terkumpul, :batas_waktu)'
    );
    $sampleGoals = [
        ['Dana Darurat', 10000000, 3500000, date('Y-m-d', strtotime('+6 months'))],
        ['Beli Laptop Baru', 8000000, 2000000, date('Y-m-d', strtotime('+4 months'))],
    ];
    foreach ($sampleGoals as [$goalName, $target, $saved, $deadline]) {
        $goalStmt->execute([
            'id_user' => $userId,
            'nama_target' => $goalName,
            'jumlah_target' => $target,
            'terkumpul' => $saved,
            'batas_waktu' => $deadline,
        ]);
    }

    // Data contoh tagihan
    $billStmt = $pdo->prepare(
        "INSERT INTO `tagihan` (id_user, nama_tagihan, jumlah, tanggal_jatuh_tempo, status)
         VALUES (:id_user, :nama_tagihan, :jumlah, :tempo, 'belum lunas')"
    );
    $sampleBills = [
        ['Tagihan Internet WiFi', 250000, date('Y-m-d', strtotime('+2 days'))],
        ['Tagihan Listrik', 320000, date('Y-m-d', strtotime('+10 days'))],
    ];
    foreach ($sampleBills as [$billName, $amount, $due]) {
        $billStmt->execute([
            'id_user' => $userId,
            'nama_tagihan' => $billName,
            'jumlah' => $amount,
            'tempo' => $due,
        ]);
    }

    $pdo->commit();

    session_regenerate_id(true);
    unset($_SESSION['csrf_token']);
    $_SESSION['user_id'] = $userId;
    $_SESSION['user_name'] = $guestName;
    $_SESSION['user_role'] = 'guest';
    $_SESSION['is_guest'] = true;

    echo json_encode([
        'success' => true,
        'redirect' => '../beranda.php',
    ]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Gagal masuk sebagai tamu. Pastikan skema database sudah lengkap.']);
}
