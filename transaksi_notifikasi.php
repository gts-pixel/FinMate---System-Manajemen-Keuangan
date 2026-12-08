<?php
session_start();

if (empty($_SESSION['user_id'])) {
    header('Location: pages/LoginPage.html');
    exit;
}

require_once __DIR__ . '/config/db.php';

$userId = (int) $_SESSION['user_id'];

function e($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

// Ambil daftar kategori milik user untuk dropdown hasil parsing
$catStmt = $pdo->prepare('SELECT id_kategori, nama_kategori FROM kategori WHERE id_user = :user_id ORDER BY nama_kategori ASC');
$catStmt->execute(['user_id' => $userId]);
$categories = $catStmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Catat Transaksi dari Text Notifikasi - FinMate</title>
    <link rel="stylesheet" href="assets/css/Style.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=Jaldi:wght@400;700&display=swap" rel="stylesheet">
</head>
<body>
    <div class="app-layout">
        <div class="sidebar-overlay" id="sidebarOverlay"></div>

        <aside class="sidebar" id="sidebar">
            <div class="sidebar-brand">
                <img src="assets/img/Untitled_Design__6_-removebg-preview.png" alt="FinMate Logo" class="sidebar-logo">
                <span class="sidebar-title">FinMate</span>
            </div>

            <nav class="sidebar-nav">
                <a href="beranda.php" class="nav-item">
                    <svg width="26" height="22" viewBox="0 0 33 27" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <path d="M12.375 24.75V13.5H20.625V24.75M4.125 10.125L16.5 2.25L28.875 10.125V22.5C28.875 23.0967 28.5853 23.669 28.0695 24.091C27.5538 24.5129 26.8543 24.75 26.125 24.75H6.875C6.14565 24.75 5.44618 24.5129 4.93046 24.091C4.41473 23.669 4.125 23.0967 4.125 22.5V10.125Z" stroke="#F3F3F3" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                    <span>Beranda</span>
                </a>

                <a href="transaksi_notifikasi.php" class="nav-item active">
                    <svg width="26" height="26" viewBox="0 0 34 34" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <path d="M9.91683 28.3333L2.8335 21.25L9.91683 14.1667L11.9002 16.1854L8.25225 19.8333H18.4168V22.6667H8.25225L11.9002 26.3146L9.91683 28.3333ZM24.0835 19.8333L22.1002 17.8146L25.7481 14.1667H15.5835V11.3333H25.7481L22.1002 7.68541L24.0835 5.66666L31.1668 12.75L24.0835 19.8333Z" fill="#F3F3F3"/>
                    </svg>
                    <span>Transaksi</span>
                </a>

                <a href="laporan.php" class="nav-item">
                    <svg width="24" height="24" viewBox="0 0 25 25" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <path d="M3.125 3.125H10.4167V10.4167H3.125V3.125ZM14.5833 3.125H21.875V10.4167H14.5833V3.125ZM14.5833 14.5833H21.875V21.875H14.5833V14.5833ZM3.125 14.5833H10.4167V21.875H3.125V14.5833Z" stroke="#F3F3F3" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                    <span>Laporan Grafik</span>
                </a>

                <a href="budget.php" class="nav-item">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <path d="M19 7H5C3.89543 7 3 7.89543 3 9V18C3 19.1046 3.89543 20 5 20H19C20.1046 20 21 19.1046 21 18V9C21 7.89543 20.1046 7 19 7Z" stroke="#F3F3F3" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                        <path d="M16 14C16.5523 14 17 13.5523 17 13C17 12.4477 16.5523 12 16 12C15.4477 12 15 12.4477 15 13C15 13.5523 15.4477 14 16 14Z" fill="#F3F3F3"/>
                        <path d="M3 10V6C3 4.89543 3.89543 4 5 4H18" stroke="#F3F3F3" stroke-width="2" stroke-linecap="round"/>
                    </svg>
                    <span>Budget</span>
                </a>

                <a href="tujuan_menabung.php" class="nav-item">
                    <svg width="26" height="24" viewBox="0 0 30 27" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <path d="M10.2625 15.6263L8.75 25.875L15 22.5L21.25 25.875L19.7375 15.615M23.75 9C23.75 13.3492 19.8325 16.875 15 16.875C10.1675 16.875 6.25 13.3492 6.25 9C6.25 4.65076 10.1675 1.125 15 1.125C19.8325 1.125 23.75 4.65076 23.75 9Z" stroke="#F3F3F3" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                    <span>Tujuan Menabung</span>
                </a>

                <a href="tagihan.php" class="nav-item">
                    <svg width="24" height="24" viewBox="0 0 28 28" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <path d="M23.3332 9.33331L16.3332 2.33331H6.99984C6.381 2.33331 5.78751 2.57915 5.34992 3.01673C4.91234 3.45432 4.6665 4.04781 4.6665 4.66665V23.3333C4.6665 23.9522 4.91234 24.5456 5.34992 24.9832C5.78751 25.4208 6.381 25.6666 6.99984 25.6666H20.9998C21.6187 25.6666 22.2122 25.4208 22.6498 24.9832C23.0873 24.5456 23.3332 23.9522 23.3332 23.3333V9.33331ZM16.3332 2.33331L16.3332 9.33331H23.3332M18.6665 15.1666H9.33317M18.6665 19.8333H9.33317M11.6665 10.5H9.33317" stroke="#F3F3F3" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                    <span>Tagihan</span>
                </a>

                <a href="pengaturan.php" class="nav-item">
                    <svg width="24" height="24" viewBox="0 0 27 27" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <path d="M10.4063 24.75L9.95635 21.15C9.7126 21.0563 9.48291 20.9438 9.26728 20.8125C9.05166 20.6812 8.84072 20.5406 8.63447 20.3906L5.2876 21.7969L2.19385 16.4531L5.09072 14.2594C5.07197 14.1281 5.0626 14.0016 5.0626 13.8797V13.1203C5.0626 12.9984 5.07197 12.8719 5.09072 12.7406L2.19385 10.5469L5.2876 5.20312L8.63447 6.60938C8.84072 6.45937 9.05635 6.31875 9.28135 6.1875C9.50635 6.05625 9.73135 5.94375 9.95635 5.85L10.4063 2.25H16.5938L17.0438 5.85C17.2876 5.94375 17.5173 6.05625 17.7329 6.1875C17.9485 6.31875 18.1595 6.45937 18.3657 6.60938L21.7126 5.20312L24.8063 10.5469L21.9095 12.7406C21.9282 12.8719 21.9376 12.9984 21.9376 13.1203V13.8797C21.9376 14.0016 21.9188 14.1281 21.8813 14.2594L24.7782 16.4531L21.6845 21.7969L18.3657 20.3906C18.1595 20.5406 17.9438 20.6812 17.7188 20.8125C17.4938 20.9438 17.2688 21.0563 17.0438 21.15L16.5938 24.75H10.4063ZM13.5563 17.4375C14.6438 17.4375 15.572 17.0531 16.3407 16.2844C17.1095 15.5156 17.4938 14.5875 17.4938 13.5C17.4938 12.4125 17.1095 11.4844 16.3407 10.7156C15.572 9.94688 14.6438 9.5625 13.5563 9.5625C12.4501 9.5625 11.5173 9.94688 10.7579 10.7156C9.99854 11.4844 9.61885 12.4125 9.61885 13.5C9.61885 14.5875 9.99854 15.5156 10.7579 16.2844C11.5173 17.0531 12.4501 17.4375 13.5563 17.4375Z" fill="#F3F3F3"/>
                    </svg>
                    <span>Pengaturan</span>
                </a>

                <a href="pengaturan.php#feedbackSection" class="nav-item">
                    <svg width="24" height="20" viewBox="0 0 28 23" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <path d="M24.5 14.375C24.5 14.8833 24.2542 15.3708 23.8166 15.7303C23.379 16.0897 22.7855 16.2917 22.1667 16.2917H8.16667L3.5 20.125V4.79167C3.5 4.28334 3.74583 3.79582 4.18342 3.43638C4.621 3.07693 5.21449 2.875 5.83333 2.875H22.1667C22.7855 2.875 23.379 3.07693 23.8166 3.43638C24.2542 3.79582 24.5 4.28334 24.5 4.79167V14.375Z" stroke="#F3F3F3" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                    <span>Masukan</span>
                </a>
            </nav>

            <div class="sidebar-footer">
                <a href="auth/logout.php" class="logout-btn">Keluar</a>
            </div>
        </aside>

        <main class="main-content">
            <header class="topbar">
                <div class="topbar-left">
                    <button type="button" class="menu-toggle" id="menuToggle" aria-label="Buka Menu">☰</button>
                    <h1 class="greeting">Catat Transaksi dari Text Notifikasi</h1>
                </div>
            </header>

            <section class="notif-parser-grid">
                <!-- Kolom Kiri: Input Teks Notifikasi -->
                <div class="parser-card">
                    <h2 class="parser-title">Teks Notifikasi</h2>
                    <p class="parser-desc">Tempelkan teks notifikasi pembayaran, transfer, atau saldo masuk lalu klik Ekstrak.</p>

                    <textarea id="notifInput" class="parser-textarea" placeholder="Jelaskan kendala atau bug yang Anda alami.. (atau tempel teks notifikasi seperti: Pembayaran QRIS Rp 25.000 berhasil)"></textarea>

                    <div class="parser-actions">
                        <button type="button" class="parser-btn-primary" id="extractBtn">Ekstrak Teks</button>
                        <button type="button" class="parser-btn-secondary" id="clearNotifBtn">Bersihkan</button>
                    </div>
                </div>

                <!-- Kolom Kanan: Hasil Ekstraksi Transaksi -->
                <div class="parser-card">
                    <h2 class="parser-title">Hasil Ekstraksi</h2>

                    <form id="parsedTxForm" class="parsed-form">
                        <div class="parsed-field">
                            <label for="txJenis">Jenis Transaksi</label>
                            <select id="txJenis" name="jenis">
                                <option value="pengeluaran">Pengeluaran</option>
                                <option value="pemasukan">Pemasukan</option>
                            </select>
                        </div>

                        <div class="parsed-field">
                            <label for="txNominal">Nominal (Rp)</label>
                            <input type="number" id="txNominal" name="nominal" min="0" step="1" placeholder="Contoh: 25000">
                        </div>

                        <div class="parsed-field">
                            <label for="txTanggal">Tanggal</label>
                            <input type="date" id="txTanggal" name="tanggal" value="<?= e(date('Y-m-d')) ?>">
                        </div>

                        <div class="parsed-field">
                            <label for="txKategori">Kategori</label>
                            <select id="txKategori" name="id_kategori">
                                <option value="">Tanpa kategori</option>
                                <?php foreach ($categories as $cat): ?>
                                <option value="<?= (int) $cat['id_kategori'] ?>"><?= e($cat['nama_kategori']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="parsed-field">
                            <label for="txDeskripsi">Deskripsi</label>
                            <input type="text" id="txDeskripsi" name="deskripsi" placeholder="Ringkasan transaksi dari notifikasi">
                        </div>

                        <div class="parser-actions">
                            <button type="submit" class="parser-btn-primary">Simpan Transaksi</button>
                        </div>
                    </form>
                </div>
            </section>
        </main>
    </div>

    <script src="assets/js/script.js"></script>
    <script>
        const notifInput = document.getElementById('notifInput');
        const extractBtn = document.getElementById('extractBtn');
        const clearNotifBtn = document.getElementById('clearNotifBtn');
        const txJenis = document.getElementById('txJenis');
        const txNominal = document.getElementById('txNominal');
        const txDeskripsi = document.getElementById('txDeskripsi');
        const parsedTxForm = document.getElementById('parsedTxForm');

        extractBtn.addEventListener('click', () => {
            const rawText = notifInput.value.trim();
            if (!rawText) {
                alert('Masukkan teks notifikasi terlebih dahulu.');
                return;
            }

            // Deteksi nominal (misal: Rp 25.000, rp25000, atau angka ribuan)
            const rpMatch = rawText.match(/rp\s*([0-9.,]+)/i);
            const numMatch = rawText.match(/([0-9]{1,3}(?:[.,][0-9]{3})+|[0-9]{4,})/);
            const rawAmount = rpMatch ? rpMatch[1] : (numMatch ? numMatch[1] : '');
            const cleanAmount = rawAmount ? parseInt(rawAmount.replace(/[.,]/g, ''), 10) : '';

            // Deteksi jenis transaksi
            const incomeKeywords = /(diterima|masuk|top\s*up|gaji|refund|transfer\s*masuk|cashback)/i;
            txJenis.value = incomeKeywords.test(rawText) ? 'pemasukan' : 'pengeluaran';

            if (cleanAmount) {
                txNominal.value = cleanAmount;
            }
            txDeskripsi.value = rawText.slice(0, 120);
        });

        clearNotifBtn.addEventListener('click', () => {
            notifInput.value = '';
            txNominal.value = '';
            txDeskripsi.value = '';
        });

        parsedTxForm.addEventListener('submit', (e) => {
            e.preventDefault();
            alert('Form transaksi siap dihubungkan ke endpoint PHP penyimpanan transaksi (`transaksi` table).');
        });
    </script>
</body>
</html>