<?php
require_once __DIR__ . '/includes/auth_guard.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/config/db.php';

$userId = (int) $_SESSION['user_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireValidCsrfRequest();
    $action = $_POST['action'] ?? '';

    if ($action === 'update_profile') {
        $nama = trim((string) ($_POST['nama'] ?? ''));
        $username = trim((string) ($_POST['username'] ?? ''));
        $email = trim((string) ($_POST['email'] ?? ''));

        if ($nama === '' || $username === '' || $email === '') {
            $_SESSION['settings_flash'] = ['type' => 'error', 'message' => 'Nama, username, dan email wajib diisi.'];
        } elseif (mb_strlen($nama) > 100) {
            $_SESSION['settings_flash'] = ['type' => 'error', 'message' => 'Nama maksimal 100 karakter.'];
        } elseif (!preg_match('/^[a-zA-Z0-9._-]{3,50}$/', $username)) {
            $_SESSION['settings_flash'] = ['type' => 'error', 'message' => 'Username harus 3-50 karakter dan hanya boleh berisi huruf, angka, titik, garis bawah, atau tanda hubung.'];
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 100) {
            $_SESSION['settings_flash'] = ['type' => 'error', 'message' => 'Format email tidak valid.'];
        } else {
            $dupStmt = $pdo->prepare(
                'SELECT email, username FROM `user` WHERE (email = :email OR username = :username) AND id_user != :id_user LIMIT 1'
            );
            $dupStmt->execute([
                'email' => $email,
                'username' => $username,
                'id_user' => $userId,
            ]);
            $dup = $dupStmt->fetch();

            if ($dup) {
                if (strcasecmp($dup['email'], $email) === 0) {
                    $_SESSION['settings_flash'] = ['type' => 'error', 'message' => 'Email tersebut sudah digunakan oleh akun lain.'];
                } else {
                    $_SESSION['settings_flash'] = ['type' => 'error', 'message' => 'Username tersebut sudah digunakan oleh akun lain.'];
                }
            } else {
                $updStmt = $pdo->prepare(
                    'UPDATE `user` SET nama = :nama, username = :username, email = :email WHERE id_user = :id_user'
                );
                $updStmt->execute([
                    'nama' => $nama,
                    'username' => $username,
                    'email' => $email,
                    'id_user' => $userId,
                ]);
                $_SESSION['user_name'] = $nama;
                $_SESSION['settings_flash'] = ['type' => 'success', 'message' => 'Profil pengguna berhasil diperbarui.'];
            }
        }
    } elseif ($action === 'change_password') {
        $currentPassword = (string) ($_POST['current_password'] ?? '');
        $newPassword = (string) ($_POST['new_password'] ?? '');
        $confirmPassword = (string) ($_POST['confirm_password'] ?? '');

        if ($currentPassword === '' || $newPassword === '' || $confirmPassword === '') {
            $_SESSION['settings_flash'] = ['type' => 'error', 'message' => 'Semua kolom password wajib diisi.'];
        } elseif (strlen($newPassword) < 6) {
            $_SESSION['settings_flash'] = ['type' => 'error', 'message' => 'Password baru minimal 6 karakter.'];
        } elseif ($newPassword !== $confirmPassword) {
            $_SESSION['settings_flash'] = ['type' => 'error', 'message' => 'Konfirmasi password baru tidak cocok.'];
        } else {
            $pwdStmt = $pdo->prepare('SELECT password_hash FROM `user` WHERE id_user = :id_user LIMIT 1');
            $pwdStmt->execute(['id_user' => $userId]);
            $pwdRow = $pwdStmt->fetch();

            if (!$pwdRow || !password_verify($currentPassword, (string) $pwdRow['password_hash'])) {
                $_SESSION['settings_flash'] = ['type' => 'error', 'message' => 'Password saat ini salah. (Jika akun dibuat via Google/Guest tanpa password, gunakan Lupa Password untuk menyetel password baru.)'];
            } else {
                $newHash = password_hash($newPassword, PASSWORD_DEFAULT);
                if ($newHash === false) {
                    $_SESSION['settings_flash'] = ['type' => 'error', 'message' => 'Gagal mengenkripsi password baru.'];
                } else {
                    $updPwd = $pdo->prepare('UPDATE `user` SET password_hash = :hash WHERE id_user = :id_user');
                    $updPwd->execute([
                        'hash' => $newHash,
                        'id_user' => $userId,
                    ]);
                    $_SESSION['settings_flash'] = ['type' => 'success', 'message' => 'Password berhasil diperbarui.'];
                }
            }
        }
    } elseif ($action === 'submit_report') {
        $reportText = trim((string) ($_POST['report_text'] ?? ''));

        if ($reportText === '') {
            $_SESSION['settings_flash'] = ['type' => 'error', 'message' => 'Silakan jelaskan kendala atau bug yang dialami.'];
        } else {
            $repStmt = $pdo->prepare(
                'INSERT INTO laporan_bug (id_user, isi_laporan) VALUES (:id_user, :isi_laporan)'
            );
            $repStmt->execute([
                'id_user' => $userId,
                'isi_laporan' => $reportText,
            ]);
            $_SESSION['settings_flash'] = ['type' => 'success', 'message' => 'Laporan bug Anda berhasil dikirim. Terima kasih!'];
        }
    } elseif ($action === 'submit_feedback') {
        $rating = (int) ($_POST['rating'] ?? 0);
        $feedbackText = trim((string) ($_POST['feedback_text'] ?? ''));

        if ($rating < 1 || $rating > 5) {
            $_SESSION['settings_flash'] = ['type' => 'error', 'message' => 'Silakan pilih penilaian 1 hingga 5 bintang terlebih dahulu.'];
        } elseif ($feedbackText === '') {
            $_SESSION['settings_flash'] = ['type' => 'error', 'message' => 'Tuliskan masukan Anda sebelum mengirim.'];
        } else {
            $fbStmt = $pdo->prepare(
                'INSERT INTO feedback (id_user, rating, pesan) VALUES (:id_user, :rating, :pesan)'
            );
            $fbStmt->execute([
                'id_user' => $userId,
                'rating' => $rating,
                'pesan' => $feedbackText,
            ]);
            $_SESSION['settings_flash'] = ['type' => 'success', 'message' => 'Terima kasih atas penilaian dan masukan Anda!'];
        }
    }

    header('Location: pengaturan.php');
    exit;
}

$flash = $_SESSION['settings_flash'] ?? null;
unset($_SESSION['settings_flash']);

$userStmt = $pdo->prepare('SELECT nama, username, email FROM `user` WHERE id_user = :id_user LIMIT 1');
$userStmt->execute(['id_user' => $userId]);
$currentUser = $userStmt->fetch() ?: [
    'nama' => $_SESSION['user_name'] ?? '',
    'username' => '',
    'email' => '',
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pengaturan Aplikasi - FinMate</title>
    <link rel="stylesheet" href="assets/css/Style.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=Jaldi:wght@400;700&display=swap" rel="stylesheet">
</head>
<body>
    <div class="app-layout">
        <!-- Overlay Mobile Sidebar -->
        <div class="sidebar-overlay" id="sidebarOverlay"></div>

        <!-- Sidebar Kiri -->
        <?php $activePage = 'settings'; require __DIR__ . '/includes/sidebar.php'; ?>

        <!-- Konten Utama -->
        <main class="main-content">
            <header class="topbar">
                <div class="topbar-left">
                    <button type="button" class="menu-toggle" id="menuToggle" aria-label="Buka Menu">☰</button>
                    <h1 class="greeting">Pengaturan Aplikasi</h1>
                </div>
            </header>

            <?php if (is_array($flash) && !empty($flash['message'])): ?>
            <div class="settings-alert <?= ($flash['type'] ?? '') === 'error' ? 'settings-alert-error' : 'settings-alert-success' ?>" role="alert">
                <?= e($flash['message']) ?>
            </div>
            <?php endif; ?>

            <section class="settings-grid">
                <!-- Kolom Kiri -->
                <div class="settings-col">
                    <!-- Card Profil Pengguna -->
                    <div class="settings-card">
                        <h2 class="settings-heading">Profil Pengguna</h2>
                        <p class="settings-desc">Perbarui nama tampilan, username, dan alamat email akun Anda</p>

                        <form method="POST" action="pengaturan.php">
    <?= csrfField() ?>
                            <input type="hidden" name="action" value="update_profile">

                            <div class="settings-field">
                                <label for="profileNama">Nama Lengkap</label>
                                <input type="text" id="profileNama" name="nama" class="settings-input" value="<?= e($currentUser['nama']) ?>" maxlength="100" required>
                            </div>

                            <div class="settings-field">
                                <label for="profileUsername">Username</label>
                                <input type="text" id="profileUsername" name="username" class="settings-input" value="<?= e($currentUser['username']) ?>" minlength="3" maxlength="50" pattern="[a-zA-Z0-9._-]{3,50}" required>
                            </div>

                            <div class="settings-field">
                                <label for="profileEmail">Email</label>
                                <input type="email" id="profileEmail" name="email" class="settings-input" value="<?= e($currentUser['email']) ?>" maxlength="100" required>
                            </div>

                            <button type="submit" class="settings-btn">Simpan Profil</button>
                        </form>
                    </div>

                    <!-- Card Melaporkan Bug -->
                    <div class="settings-card">
                        <h2 class="settings-heading">Melaporkan</h2>
                        <p class="settings-desc">Laporkan masalah, bug, atau kendala saat menggunakan sistem</p>

                        <form id="reportForm" method="POST" action="pengaturan.php">
    <?= csrfField() ?>
                            <input type="hidden" name="action" value="submit_report">
                            <textarea class="settings-textarea" name="report_text" placeholder="Jelaskan kendala atau bug yang Anda alami.." required></textarea>
                            <button type="submit" class="settings-btn">Kirim Laporan</button>
                        </form>
                    </div>

                    <!-- Card Info Aplikasi -->
                    <div class="settings-card">
                        <h2 class="settings-heading-inter">Info Aplikasi</h2>
                        <div class="app-info-name">FinMate</div>
                        <p class="app-info-text">Versi 1.0.0</p>
                        <p class="app-info-text">Dikembangkan Oleh Tim FinMate</p>
                    </div>
                </div>

                <!-- Kolom Kanan -->
                <div class="settings-col">
                    <!-- Card Ubah Password -->
                    <div class="settings-card">
                        <h2 class="settings-heading">Ubah Password</h2>
                        <p class="settings-desc">Ganti password akun secara berkala untuk menjaga keamanan</p>

                        <form method="POST" action="pengaturan.php">
    <?= csrfField() ?>
                            <input type="hidden" name="action" value="change_password">

                            <div class="settings-field">
                                <label for="currentPassword">Password Saat Ini</label>
                                <input type="password" id="currentPassword" name="current_password" class="settings-input" placeholder="Masukkan password saat ini" required>
                            </div>

                            <div class="settings-field">
                                <label for="newPassword">Password Baru</label>
                                <input type="password" id="newPassword" name="new_password" class="settings-input" placeholder="Minimal 6 karakter" minlength="6" required>
                            </div>

                            <div class="settings-field">
                                <label for="confirmNewPassword">Konfirmasi Password Baru</label>
                                <input type="password" id="confirmNewPassword" name="confirm_password" class="settings-input" placeholder="Ulangi password baru" minlength="6" required>
                            </div>

                            <button type="submit" class="settings-btn">Perbarui Password</button>
                        </form>
                    </div>

                    <!-- Card Feedback -->
                    <div class="settings-card" id="feedbackSection">
                        <h2 class="settings-heading">Feedback</h2>

                        <div class="star-rating" id="starRating" aria-label="Beri penilaian bintang">
                            <button type="button" class="star-btn" data-value="1" aria-label="1 Bintang">
                                <svg width="34" height="32" viewBox="0 0 39 37" fill="none" xmlns="http://www.w3.org/2000/svg">
                                    <path d="M19.5 3.08334L24.5212 12.7342L35.75 14.2913L27.625 21.7992L29.5425 32.4058L19.5 27.3954L9.4575 32.4058L11.375 21.7992L3.25 14.2913L14.4788 12.7342L19.5 3.08334Z" stroke="#1E1E1E" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
                                </svg>
                            </button>
                            <button type="button" class="star-btn" data-value="2" aria-label="2 Bintang">
                                <svg width="34" height="32" viewBox="0 0 39 37" fill="none" xmlns="http://www.w3.org/2000/svg">
                                    <path d="M19.5 3.08334L24.5212 12.7342L35.75 14.2913L27.625 21.7992L29.5425 32.4058L19.5 27.3954L9.4575 32.4058L11.375 21.7992L3.25 14.2913L14.4788 12.7342L19.5 3.08334Z" stroke="#1E1E1E" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
                                </svg>
                            </button>
                            <button type="button" class="star-btn" data-value="3" aria-label="3 Bintang">
                                <svg width="34" height="32" viewBox="0 0 39 37" fill="none" xmlns="http://www.w3.org/2000/svg">
                                    <path d="M19.5 3.08334L24.5212 12.7342L35.75 14.2913L27.625 21.7992L29.5425 32.4058L19.5 27.3954L9.4575 32.4058L11.375 21.7992L3.25 14.2913L14.4788 12.7342L19.5 3.08334Z" stroke="#1E1E1E" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
                                </svg>
                            </button>
                            <button type="button" class="star-btn" data-value="4" aria-label="4 Bintang">
                                <svg width="34" height="32" viewBox="0 0 39 37" fill="none" xmlns="http://www.w3.org/2000/svg">
                                    <path d="M19.5 3.08334L24.5212 12.7342L35.75 14.2913L27.625 21.7992L29.5425 32.4058L19.5 27.3954L9.4575 32.4058L11.375 21.7992L3.25 14.2913L14.4788 12.7342L19.5 3.08334Z" stroke="#1E1E1E" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
                                </svg>
                            </button>
                            <button type="button" class="star-btn" data-value="5" aria-label="5 Bintang">
                                <svg width="34" height="32" viewBox="0 0 39 37" fill="none" xmlns="http://www.w3.org/2000/svg">
                                    <path d="M19.5 3.08334L24.5212 12.7342L35.75 14.2913L27.625 21.7992L29.5425 32.4058L19.5 27.3954L9.4575 32.4058L11.375 21.7992L3.25 14.2913L14.4788 12.7342L19.5 3.08334Z" stroke="#1E1E1E" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
                                </svg>
                            </button>
                        </div>

                        <form id="feedbackForm" method="POST" action="pengaturan.php">
    <?= csrfField() ?>
                            <input type="hidden" name="action" value="submit_feedback">
                            <input type="hidden" name="rating" id="ratingInput" value="0">
                            <textarea class="settings-textarea" name="feedback_text" placeholder="Tuliskan masukan Anda di sini.." required></textarea>
                            <button type="submit" class="settings-btn">Kirim Masukan</button>
                        </form>
                    </div>

                    <!-- Card Ubah Warna -->
                    <div class="settings-card">
                        <h2 class="settings-heading">Ubah Warna</h2>

                        <div class="theme-options">
                            <button type="button" class="theme-option theme-light-btn selected" id="lightThemeBtn">
                                <span class="theme-option-left">
                                    <svg width="32" height="30" viewBox="0 0 43 39" fill="none" xmlns="http://www.w3.org/2000/svg">
                                        <path d="M39.4168 19.5C39.4168 28.4746 31.3953 35.75 21.5002 35.75C11.6051 35.75 3.5835 28.4746 3.5835 19.5C3.5835 10.5254 11.6051 3.25 21.5002 3.25C31.3953 3.25 39.4168 10.5254 39.4168 19.5Z" stroke="#1E1E1E" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                                    </svg>
                                    <span>Terang</span>
                                </span>
                                <svg width="46" height="32" viewBox="0 0 63 45" fill="none" xmlns="http://www.w3.org/2000/svg">
                                    <path d="M20.6667 2H42C52.3093 2 60.6667 11.0103 60.6667 22.125C60.6667 33.2397 52.3093 42.25 42 42.25H20.6667C10.3574 42.25 2 33.2397 2 22.125C2 11.0103 10.3574 2 20.6667 2ZM50 22.125C50 26.8885 46.4183 30.75 42 30.75C37.5817 30.75 34 26.8885 34 22.125C34 17.3615 37.5817 13.5 42 13.5C46.4183 13.5 50 17.3615 50 22.125Z" stroke="#1E1E1E" stroke-width="4" stroke-linecap="round" stroke-linejoin="round"/>
                                </svg>
                            </button>

                            <button type="button" class="theme-option theme-dark-btn" id="darkThemeBtn">
                                <span class="theme-option-left">
                                    <svg width="32" height="30" viewBox="0 0 43 39" fill="none" xmlns="http://www.w3.org/2000/svg">
                                        <path d="M39.4168 19.5C39.4168 28.4746 31.3953 35.75 21.5002 35.75C11.6051 35.75 3.5835 28.4746 3.5835 19.5C3.5835 10.5254 11.6051 3.25 21.5002 3.25C31.3953 3.25 39.4168 10.5254 39.4168 19.5Z" stroke="#ECFEFF" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                                    </svg>
                                    <span>Gelap</span>
                                </span>
                                <svg width="46" height="32" viewBox="0 0 63 43" fill="none" xmlns="http://www.w3.org/2000/svg">
                                    <path d="M20.6667 2H42C52.3093 2 60.6667 10.6185 60.6667 21.25C60.6667 31.8815 52.3093 40.5 42 40.5H20.6667C10.3574 40.5 2 31.8815 2 21.25C2 10.6185 10.3574 2 20.6667 2ZM28.6667 21.25C28.6667 25.8063 25.0849 29.5 20.6667 29.5C16.2484 29.5 12.6667 25.8063 12.6667 21.25C12.6667 16.6937 16.2484 13 20.6667 13C25.0849 13 28.6667 16.6937 28.6667 21.25Z" stroke="#F3F3F3" stroke-width="4" stroke-linecap="round" stroke-linejoin="round"/>
                                </svg>
                            </button>
                        </div>
                    </div>
                </div>
            </section>
        </main>
    </div>

    <script src="assets/js/script.js"></script>
</body>
</html>