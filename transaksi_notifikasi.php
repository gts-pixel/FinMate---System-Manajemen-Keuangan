<?php
require_once __DIR__ . '/includes/auth_guard.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/config/db.php';

$userId = (int) $_SESSION['user_id'];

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

        <?php $activePage = 'transactions'; require __DIR__ . '/includes/sidebar.php'; ?>

        <main class="main-content">
            <header class="topbar">
                <div class="topbar-left">
                    <button type="button" class="menu-toggle" id="menuToggle" aria-label="Buka Menu">☰</button>
                    <h1 class="greeting">Catat Transaksi dari Text Notifikasi</h1>
                </div>
            </header>

            <div class="tx-tabs">
                <a href="transaksi.php" class="tx-tab">Riwayat Transaksi</a>
                <a href="transaksi_notifikasi.php" class="tx-tab active">Catat dari Text Notifikasi</a>
            </div>

            <div id="parserAlert" class="settings-alert" style="display: none;"></div>

            <section class="notif-parser-grid">
                <!-- Kolom Kiri: Input Teks Notifikasi -->
                <div class="parser-card">
                    <h2 class="parser-title">Teks Notifikasi</h2>
                    <p class="parser-desc">Tempelkan teks notifikasi pembayaran, transfer, atau saldo masuk lalu klik Ekstrak.</p>

                    <textarea id="notifInput" class="parser-textarea" placeholder="Tempel teks notifikasi di sini, contoh: Pembayaran QRIS Warung Makan Rp 25.000 berhasil"></textarea>

                    <div class="parser-actions">
                        <button type="button" class="parser-btn-primary" id="extractBtn">Ekstrak Teks</button>
                        <button type="button" class="parser-btn-secondary" id="clearNotifBtn">Bersihkan</button>
                    </div>
                </div>

                <!-- Kolom Kanan: Hasil Ekstraksi Transaksi -->
                <div class="parser-card">
                    <h2 class="parser-title">Hasil Ekstraksi</h2>

                    <form id="parsedTxForm" class="parsed-form">
                        <?= csrfField() ?>
                        <input type="hidden" name="action" value="create">

                        <div class="parsed-field">
                            <label for="txJenis">Jenis Transaksi</label>
                            <select id="txJenis" name="jenis" required>
                                <option value="pengeluaran">Pengeluaran</option>
                                <option value="pemasukan">Pemasukan</option>
                            </select>
                        </div>

                        <div class="parsed-field">
                            <label for="txNominal">Nominal (Rp)</label>
                            <input type="number" id="txNominal" name="nominal" min="1" step="1" placeholder="Contoh: 25000" required>
                        </div>

                        <div class="parsed-field">
                            <label for="txTanggal">Tanggal</label>
                            <input type="date" id="txTanggal" name="tanggal" value="<?= e(date('Y-m-d')) ?>" required>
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
                            <input type="text" id="txDeskripsi" name="deskripsi" maxlength="255" placeholder="Ringkasan transaksi dari notifikasi">
                        </div>

                        <div class="parser-actions">
                            <button type="submit" id="saveParsedTxBtn" class="parser-btn-primary">Simpan Transaksi</button>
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
        const parserAlert = document.getElementById('parserAlert');
        const saveParsedTxBtn = document.getElementById('saveParsedTxBtn');

        function showParserAlert(message, isError = false) {
            parserAlert.className = 'settings-alert ' + (isError ? 'settings-alert-error' : 'settings-alert-success');
            parserAlert.textContent = message;
            if (!isError) {
                const link = document.createElement('a');
                link.href = 'transaksi.php';
                link.textContent = ' Lihat Riwayat Transaksi →';
                link.style.fontWeight = '700';
                link.style.color = 'inherit';
                parserAlert.appendChild(link);
            }
            parserAlert.style.display = 'block';
        }

        extractBtn.addEventListener('click', () => {
            parserAlert.style.display = 'none';
            const rawText = notifInput.value.trim();
            if (!rawText) {
                showParserAlert('Masukkan teks notifikasi terlebih dahulu.', true);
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
            parserAlert.style.display = 'none';
        });

        parsedTxForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            parserAlert.style.display = 'none';

            const nominalVal = Number(txNominal.value);
            if (!nominalVal || nominalVal <= 0) {
                showParserAlert('Nominal transaksi harus lebih dari 0.', true);
                txNominal.focus();
                return;
            }

            saveParsedTxBtn.disabled = true;
            saveParsedTxBtn.textContent = 'Menyimpan...';

            try {
                const response = await fetch('transaksi.php', {
                    method: 'POST',
                    headers: { 'X-Requested-With': 'XMLHttpRequest' },
                    body: new FormData(parsedTxForm),
                });
                const data = await response.json();

                if (data.success) {
                    showParserAlert(data.message || 'Transaksi berhasil disimpan.');
                    notifInput.value = '';
                    txNominal.value = '';
                    txDeskripsi.value = '';
                } else {
                    showParserAlert(data.message || 'Gagal menyimpan transaksi.', true);
                }
            } catch (err) {
                showParserAlert('Gagal terhubung ke server PHP.', true);
            } finally {
                saveParsedTxBtn.disabled = false;
                saveParsedTxBtn.textContent = 'Simpan Transaksi';
            }
        });
    </script>
</body>
</html>