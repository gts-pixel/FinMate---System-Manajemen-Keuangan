<?php
require_once __DIR__ . '/includes/auth_guard.php';
require_once __DIR__ . '/includes/helpers.php';

require_once __DIR__ . '/config/db.php';

$userId = (int) $_SESSION['user_id'];
$userName = $_SESSION['user_name'] ?? 'Pengguna';
$monthNames = [
    1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun',
    'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des',
];

$summaryStmt = $pdo->prepare(
    "SELECT
        COALESCE(SUM(CASE WHEN jenis = 'pemasukan' THEN nominal ELSE 0 END), 0) AS total_income,
        COALESCE(SUM(CASE WHEN jenis = 'pengeluaran' THEN nominal ELSE 0 END), 0) AS total_expense,
        COUNT(*) AS transaction_count
     FROM transaksi
     WHERE id_user = :user_id"
);
$summaryStmt->execute(['user_id' => $userId]);
$summary = $summaryStmt->fetch();

$yearStart = date('Y-01-01');
$nextYearStart = date('Y-m-d', strtotime('+1 year', strtotime($yearStart)));
$chartStmt = $pdo->prepare(
    "SELECT MONTH(tanggal) AS month_number,
        SUM(CASE WHEN jenis = 'pemasukan' THEN nominal ELSE 0 END) AS income,
        SUM(CASE WHEN jenis = 'pengeluaran' THEN nominal ELSE 0 END) AS expense
     FROM transaksi
     WHERE id_user = :user_id AND tanggal >= :year_start AND tanggal < :next_year_start
     GROUP BY MONTH(tanggal)"
);
$chartStmt->execute([
    'user_id' => $userId,
    'year_start' => $yearStart,
    'next_year_start' => $nextYearStart,
]);

$monthlyTotals = array_fill(1, 12, ['income' => 0, 'expense' => 0]);
$hasChartData = false;
foreach ($chartStmt->fetchAll() as $monthTotal) {
    $monthlyTotals[(int) $monthTotal['month_number']] = [
        'income' => (float) $monthTotal['income'],
        'expense' => (float) $monthTotal['expense'],
    ];
    $hasChartData = true;
}
$chartMax = 0;
foreach ($monthlyTotals as $monthTotal) {
    $chartMax = max($chartMax, $monthTotal['income'], $monthTotal['expense']);
}
$chartMax = max(1, $chartMax);

$currentPeriod = date('Y-m');
$monthStart = date('Y-m-01');
$nextMonthStart = date('Y-m-d', strtotime('+1 month', strtotime($monthStart)));

$budgetStmt = $pdo->prepare(
    "SELECT b.jumlah_budget, k.nama_kategori,
        COALESCE(SUM(t.nominal), 0) AS spent
     FROM budget b
     INNER JOIN kategori k ON k.id_kategori = b.id_kategori AND k.id_user = b.id_user
     LEFT JOIN transaksi t ON t.id_kategori = b.id_kategori
        AND t.id_user = b.id_user
        AND t.jenis = 'pengeluaran'
        AND t.tanggal >= :month_start
        AND t.tanggal < :next_month_start
     WHERE b.id_user = :user_id AND b.periode = :periode
     GROUP BY b.id_budget
     ORDER BY b.id_budget DESC
     LIMIT 4"
);
$budgetStmt->execute([
    'month_start' => $monthStart,
    'next_month_start' => $nextMonthStart,
    'user_id' => $userId,
    'periode' => $currentPeriod,
]);
$budgets = $budgetStmt->fetchAll();

$goalStmt = $pdo->prepare(
    "SELECT nama_target AS goal_name, jumlah_target AS target_amount,
        terkumpul AS saved_amount, batas_waktu AS deadline
     FROM tujuan_menabung
     WHERE id_user = :user_id
     ORDER BY batas_waktu ASC
     LIMIT 4"
);
$goalStmt->execute(['user_id' => $userId]);
$goals = $goalStmt->fetchAll();

$billStmt = $pdo->prepare(
    "SELECT nama_tagihan, jumlah, tanggal_jatuh_tempo, status
     FROM tagihan
     WHERE id_user = :user_id AND status = 'belum lunas'
     ORDER BY tanggal_jatuh_tempo ASC
     LIMIT 4"
);
$billStmt->execute(['user_id' => $userId]);
$bills = $billStmt->fetchAll();

$transactionStmt = $pdo->prepare(
    "SELECT t.tanggal, t.deskripsi, t.jenis, t.nominal, k.nama_kategori
     FROM transaksi t
     LEFT JOIN kategori k ON k.id_kategori = t.id_kategori AND k.id_user = t.id_user
     WHERE t.id_user = :user_id
     ORDER BY t.tanggal DESC, t.id_transaksi DESC
     LIMIT 5"
);
$transactionStmt->execute(['user_id' => $userId]);
$transactions = $transactionStmt->fetchAll();

// Daftar kategori untuk modal tambah transaksi
$catStmt = $pdo->prepare('SELECT id_kategori, nama_kategori, jenis FROM kategori WHERE id_user = :user_id ORDER BY nama_kategori ASC');
$catStmt->execute(['user_id' => $userId]);
$categories = $catStmt->fetchAll();

// Notifikasi dinamis: tagihan mendesak (<= 3 hari / lewat tempo) & budget >= 80%
$notifications = [];
$todayObj = new DateTimeImmutable(date('Y-m-d'));

$urgentBillStmt = $pdo->prepare(
    "SELECT nama_tagihan, jumlah, tanggal_jatuh_tempo
     FROM tagihan
     WHERE id_user = :user_id
       AND status = 'belum lunas'
       AND tanggal_jatuh_tempo <= DATE_ADD(CURDATE(), INTERVAL 3 DAY)
     ORDER BY tanggal_jatuh_tempo ASC
     LIMIT 5"
);
$urgentBillStmt->execute(['user_id' => $userId]);
foreach ($urgentBillStmt->fetchAll() as $ub) {
    $dueObj = new DateTimeImmutable($ub['tanggal_jatuh_tempo']);
    $diffDays = (int) $todayObj->diff($dueObj)->format('%r%a');
    if ($diffDays < 0) {
        $badgeText = 'Terlewat ' . abs($diffDays) . ' hari';
        $badgeClass = 'notif-tag-danger';
    } elseif ($diffDays === 0) {
        $badgeText = 'Jatuh tempo hari ini';
        $badgeClass = 'notif-tag-danger';
    } else {
        $badgeText = "Jatuh tempo {$diffDays} hari lagi";
        $badgeClass = 'notif-tag-warn';
    }
    $notifications[] = [
        'title' => 'Tagihan: ' . $ub['nama_tagihan'],
        'meta' => rupiah($ub['jumlah']) . ' · ' . date('d/m/Y', strtotime($ub['tanggal_jatuh_tempo'])),
        'tag' => $badgeText,
        'tagClass' => $badgeClass,
        'href' => 'tagihan.php',
    ];
}

$alertBudgetStmt = $pdo->prepare(
    "SELECT b.jumlah_budget, k.nama_kategori,
        COALESCE(SUM(t.nominal), 0) AS spent
     FROM budget b
     INNER JOIN kategori k ON k.id_kategori = b.id_kategori AND k.id_user = b.id_user
     LEFT JOIN transaksi t ON t.id_kategori = b.id_kategori
        AND t.id_user = b.id_user
        AND t.jenis = 'pengeluaran'
        AND t.tanggal >= :month_start
        AND t.tanggal < :next_month_start
     WHERE b.id_user = :user_id AND b.periode = :periode
     GROUP BY b.id_budget, b.jumlah_budget, k.nama_kategori
     HAVING b.jumlah_budget > 0 AND (COALESCE(SUM(t.nominal), 0) / b.jumlah_budget) >= 0.8"
);
$alertBudgetStmt->execute([
    'month_start' => $monthStart,
    'next_month_start' => $nextMonthStart,
    'user_id' => $userId,
    'periode' => $currentPeriod,
]);
foreach ($alertBudgetStmt->fetchAll() as $ab) {
    $pct = (int) round(((float) $ab['spent'] / (float) $ab['jumlah_budget']) * 100);
    $isOver = $pct > 100;
    $notifications[] = [
        'title' => 'Budget ' . $ab['nama_kategori'] . ($isOver ? ' melewati batas' : ' mendekati batas'),
        'meta' => rupiah($ab['spent']) . ' / ' . rupiah($ab['jumlah_budget']) . " ({$pct}%)",
        'tag' => $isOver ? 'Over Budget' : 'Hampir Penuh',
        'tagClass' => $isOver ? 'notif-tag-danger' : 'notif-tag-warn',
        'href' => 'budget.php',
    ];
}

$totalIncome = (float) $summary['total_income'];
$totalExpense = (float) $summary['total_expense'];
$balance = $totalIncome - $totalExpense;
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Beranda - FinMate</title>
    <link rel="stylesheet" href="assets/css/Style.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=Jaldi:wght@400;700&display=swap" rel="stylesheet">
</head>
<body>
    <div class="app-layout">
        <!-- Overlay Mobile Sidebar -->
        <div class="sidebar-overlay" id="sidebarOverlay"></div>

        <!-- Sidebar Kiri -->
        <?php $activePage = 'dashboard'; require __DIR__ . '/includes/sidebar.php'; ?>

        <!-- Area Konten Utama -->
        <main class="main-content">
            <!-- Topbar -->
            <header class="topbar">
                <div class="topbar-left">
                    <button type="button" class="menu-toggle" id="menuToggle" aria-label="Buka Menu">
                        ☰
                    </button>
                    <h1 class="greeting">Halo, <span id="userName"><?= e($userName) ?></span>!</h1>
                </div>

                <div class="topbar-actions">
                    <div class="notif-wrap" id="notifWrap">
                        <button type="button" class="notif-btn" id="notifBtn" aria-label="Notifikasi" aria-expanded="false" aria-controls="notifDropdown">
                            <svg width="24" height="25" viewBox="0 0 30 31" fill="none" xmlns="http://www.w3.org/2000/svg">
                                <path d="M17.1625 27.125C16.9427 27.5165 16.6273 27.8414 16.2478 28.0673C15.8683 28.2932 15.438 28.4121 15 28.4121C14.562 28.4121 14.1317 28.2932 13.7522 28.0673C13.3727 27.8414 13.0573 27.5165 12.8375 27.125M22.5 10.3333C22.5 8.2779 21.7098 6.30666 20.3033 4.85325C18.8968 3.39985 16.9891 2.58333 15 2.58333C13.0109 2.58333 11.1032 3.39985 9.6967 4.85325C8.29018 6.30666 7.5 8.2779 7.5 10.3333C7.5 19.375 3.75 21.9583 3.75 21.9583H26.25C26.25 21.9583 22.5 19.375 22.5 10.3333Z" stroke="#1E1E1E" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                            </svg>
                            <?php if (count($notifications) > 0): ?>
                            <span class="notif-badge"><?= count($notifications) ?></span>
                            <?php endif; ?>
                        </button>

                        <div class="notif-dropdown" id="notifDropdown" role="region" aria-label="Daftar Notifikasi">
                            <div class="notif-dropdown-header">
                                <span>Notifikasi</span>
                                <small><?= count($notifications) ?> pengingat</small>
                            </div>
                            <div class="notif-dropdown-list">
                                <?php if ($notifications): ?>
                                    <?php foreach ($notifications as $notif): ?>
                                    <a href="<?= e($notif['href']) ?>" class="notif-item">
                                        <span class="notif-item-title"><?= e($notif['title']) ?></span>
                                        <span class="notif-item-meta"><?= e($notif['meta']) ?></span>
                                        <span class="notif-item-tag <?= e($notif['tagClass']) ?>"><?= e($notif['tag']) ?></span>
                                    </a>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <div class="notif-empty">Tidak ada notifikasi tagihan atau budget yang mendesak.</div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <button type="button" class="add-tx-btn" id="openTxModal">
                        <svg width="22" height="22" viewBox="0 0 27 28" fill="none" xmlns="http://www.w3.org/2000/svg">
                            <path d="M13.5 5.83333V22.1667M5.625 14H21.375" stroke="#F3F3F3" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/>
                        </svg>
                        <span>Tambah Transaksi</span>
                    </button>
                </div>
            </header>

            <!-- 4 Kartu Ringkasan Keuangan -->
            <section class="summary-grid">
                <div class="stat-card">
                    <span class="stat-label">Saldo Bersih</span>
                    <div class="stat-value text-dark" id="uangDimiliki"><?= e(rupiah($balance)) ?></div>
                </div>

                <div class="stat-card">
                    <span class="stat-label">Total Pemasukan</span>
                    <div class="stat-value text-income" id="totalPemasukan"><?= e(rupiah($totalIncome)) ?></div>
                </div>

                <div class="stat-card">
                    <span class="stat-label">Total Pengeluaran</span>
                    <div class="stat-value text-expense" id="totalPengeluaran"><?= e(rupiah($totalExpense)) ?></div>
                </div>

                <div class="stat-card">
                    <span class="stat-label">Total Transaksi</span>
                    <div class="stat-value text-dark" id="saldoAkhir"><?= e(number_format((int) $summary['transaction_count'], 0, ',', '.')) ?></div>
                </div>
            </section>

            <!-- Grid Utama Widget -->
            <section class="dashboard-grid">
                <!-- Kolom Kiri (Chart / Ringkasan + Status Budget & Tujuan Menabung) -->
                <div class="dashboard-left">
                    <!-- Kotak Besar (Rectangle 18) -->
                    <div class="panel-card panel-chart">
                        <h2 class="panel-title">Ringkasan Arus Kas</h2>
                        <div class="cashflow-legend" aria-label="Legenda grafik">
                            <span><i class="legend-dot income-dot"></i>Pemasukan</span>
                            <span><i class="legend-dot expense-dot"></i>Pengeluaran</span>
                        </div>
                        <?php if ($hasChartData): ?>
                        <div class="cashflow-chart" role="img" aria-label="Grafik pemasukan dan pengeluaran per bulan">
                            <?php foreach ($monthlyTotals as $monthNumber => $monthTotal): ?>
                            <div class="chart-month">
                                <div class="chart-bars">
                                    <span class="chart-bar income-bar" style="height: <?= $monthTotal['income'] > 0 ? max(3, (int) round($monthTotal['income'] / $chartMax * 100)) : 0 ?>%" title="Pemasukan <?= e(rupiah($monthTotal['income'])) ?>"></span>
                                    <span class="chart-bar expense-bar" style="height: <?= $monthTotal['expense'] > 0 ? max(3, (int) round($monthTotal['expense'] / $chartMax * 100)) : 0 ?>%" title="Pengeluaran <?= e(rupiah($monthTotal['expense'])) ?>"></span>
                                </div>
                                <span class="chart-month-label"><?= e($monthNames[$monthNumber]) ?></span>
                            </div>
                            <?php endforeach; ?>
                        </div>
                        <?php else: ?>
                        <div class="widget-empty">Belum ada transaksi untuk ditampilkan.</div>
                        <?php endif; ?>
                        <p class="chart-caption">Arus kas tahun <?= e(date('Y')) ?></p>
                    </div>

                    <!-- Dua Kotak Bawah (Rectangle 21 & 22) -->
                    <div class="bottom-widgets">
                        <div class="panel-card">
                            <h2 class="panel-title">Status Budget</h2>
                            <?php if ($budgets): ?>
                            <div class="progress-list">
                                <?php foreach ($budgets as $budget): ?>
                                <?php
                                    $budgetAmount = (float) $budget['jumlah_budget'];
                                    $spentAmount = (float) $budget['spent'];
                                    $budgetPercent = $budgetAmount > 0 ? min(100, (int) round($spentAmount / $budgetAmount * 100)) : 0;
                                ?>
                                <div class="progress-item">
                                    <div class="progress-item-heading">
                                        <span><?= e($budget['nama_kategori']) ?></span>
                                        <span><?= e(rupiah($spentAmount)) ?> / <?= e(rupiah($budgetAmount)) ?></span>
                                    </div>
                                    <div class="progress-track"><span class="progress-fill <?= $spentAmount > $budgetAmount ? 'progress-over' : '' ?>" style="width: <?= $budgetPercent ?>%"></span></div>
                                </div>
                                <?php endforeach; ?>
                            </div>
                            <?php else: ?>
                            <div class="widget-empty">Belum ada budget yang diatur.</div>
                            <?php endif; ?>
                        </div>

                        <div class="panel-card">
                            <h2 class="panel-title">Tujuan Menabung</h2>
                            <?php if ($goals): ?>
                            <div class="progress-list">
                                <?php foreach ($goals as $goal): ?>
                                <?php
                                    $targetAmount = (float) $goal['target_amount'];
                                    $savedAmount = (float) $goal['saved_amount'];
                                    $goalPercent = $targetAmount > 0 ? min(100, (int) round($savedAmount / $targetAmount * 100)) : 0;
                                ?>
                                <div class="progress-item">
                                    <div class="progress-item-heading">
                                        <span><?= e($goal['goal_name']) ?></span>
                                        <span><?= e(rupiah($savedAmount)) ?> / <?= e(rupiah($targetAmount)) ?></span>
                                    </div>
                                    <div class="progress-track"><span class="progress-fill" style="width: <?= $goalPercent ?>%"></span></div>
                                </div>
                                <?php endforeach; ?>
                            </div>
                            <?php else: ?>
                            <div class="widget-empty">Belum ada target tabungan.</div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <!-- Kolom Kanan (Tagihan Terdekat & Transaksi Terakhir) -->
                <div class="dashboard-right">
                    <!-- Rectangle 19 -->
                    <div class="panel-card">
                        <h2 class="panel-title">Tagihan Terdekat</h2>
                        <?php if ($bills): ?>
                        <div class="dashboard-list">
                            <?php foreach ($bills as $bill): ?>
                            <div class="bill-row">
                                <span class="list-icon bill-icon" aria-hidden="true">$</span>
                                <div class="list-main">
                                    <strong><?= e($bill['nama_tagihan']) ?></strong>
                                    <small><?= e(date('d', strtotime($bill['tanggal_jatuh_tempo'])) . ' ' . $monthNames[(int) date('n', strtotime($bill['tanggal_jatuh_tempo']))]) ?> · <?= e(rupiah($bill['jumlah'])) ?></small>
                                </div>
                                <span class="status-pill">Belum lunas</span>
                            </div>
                            <?php endforeach; ?>
                        </div>
                        <?php else: ?>
                        <div class="widget-empty">Tidak ada tagihan yang belum lunas.</div>
                        <?php endif; ?>
                    </div>

                    <!-- Rectangle 20 -->
                    <div class="panel-card panel-grow">
                        <div class="panel-title-row">
                            <h2 class="panel-title">Transaksi Terakhir</h2>
                            <a href="transaksi.php" class="panel-link">Lihat Semua →</a>
                        </div>
                        <?php if ($transactions): ?>
                        <div class="dashboard-list transaction-list">
                            <?php foreach ($transactions as $transaction): ?>
                            <?php $isIncome = $transaction['jenis'] === 'pemasukan'; ?>
                            <div class="transaction-row">
                                <span class="list-icon <?= $isIncome ? 'income-icon' : 'expense-icon' ?>" aria-hidden="true"><?= $isIncome ? '+' : '−' ?></span>
                                <div class="list-main">
                                    <strong><?= e($transaction['deskripsi'] ?: $transaction['nama_kategori'] ?: 'Transaksi') ?></strong>
                                    <small><?= e($transaction['nama_kategori'] ?: 'Tanpa kategori') ?> · <?= e(date('d', strtotime($transaction['tanggal'])) . ' ' . $monthNames[(int) date('n', strtotime($transaction['tanggal']))]) ?></small>
                                </div>
                                <span class="transaction-amount <?= $isIncome ? 'amount-income' : 'amount-expense' ?>"><?= $isIncome ? '+' : '−' ?><?= e(rupiah($transaction['nominal'])) ?></span>
                            </div>
                            <?php endforeach; ?>
                        </div>
                        <?php else: ?>
                        <div class="widget-empty">Belum ada riwayat transaksi terbaru.</div>
                        <?php endif; ?>
                    </div>
                </div>
            </section>
        </main>
    </div>

    <!-- Modal Tambah Transaksi -->
    <div class="finmate-modal" id="txModal" role="dialog" aria-modal="true" aria-labelledby="txModalTitle">
        <div class="finmate-modal-dialog">
            <div class="finmate-modal-header">
                <h2 class="finmate-modal-title" id="txModalTitle">Tambah Transaksi</h2>
                <button type="button" class="finmate-modal-close" id="closeTxModal" aria-label="Tutup">&times;</button>
            </div>

            <div id="berandaTxAlert" class="settings-alert settings-alert-error" style="display: none;"></div>

            <form id="berandaTxForm" class="parsed-form">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="create">

                <div class="parsed-field">
                    <label for="modalJenis">Jenis Transaksi</label>
                    <select id="modalJenis" name="jenis" required>
                        <option value="pengeluaran">Pengeluaran</option>
                        <option value="pemasukan">Pemasukan</option>
                    </select>
                </div>

                <div class="parsed-field">
                    <label for="modalNominal">Nominal (Rp)</label>
                    <input type="number" id="modalNominal" name="nominal" min="1" step="1" placeholder="Contoh: 50000" required>
                </div>

                <div class="parsed-field">
                    <label for="modalTanggal">Tanggal</label>
                    <input type="date" id="modalTanggal" name="tanggal" value="<?= e(date('Y-m-d')) ?>" required>
                </div>

                <div class="parsed-field">
                    <label for="modalKategori">Kategori</label>
                    <select id="modalKategori" name="id_kategori">
                        <option value="">Tanpa kategori</option>
                        <?php foreach ($categories as $cat): ?>
                        <option value="<?= (int) $cat['id_kategori'] ?>"><?= e($cat['nama_kategori']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="parsed-field">
                    <label for="modalDeskripsi">Deskripsi</label>
                    <input type="text" id="modalDeskripsi" name="deskripsi" maxlength="255" placeholder="Contoh: Makan siang">
                </div>

                <div class="modal-actions">
                    <button type="button" class="parser-btn-secondary" id="cancelTxModal">Batal</button>
                    <button type="submit" class="parser-btn-primary" id="saveBerandaTxBtn">Simpan Transaksi</button>
                </div>
            </form>
        </div>
    </div>

    <script src="assets/js/script.js"></script>
    <script>
        // Dropdown Notifikasi
        const notifBtn = document.getElementById('notifBtn');
        const notifDropdown = document.getElementById('notifDropdown');
        const notifWrap = document.getElementById('notifWrap');

        if (notifBtn && notifDropdown) {
            notifBtn.addEventListener('click', (e) => {
                e.stopPropagation();
                const isOpen = notifDropdown.classList.toggle('open');
                notifBtn.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
            });

            document.addEventListener('click', (e) => {
                if (notifWrap && !notifWrap.contains(e.target)) {
                    notifDropdown.classList.remove('open');
                    notifBtn.setAttribute('aria-expanded', 'false');
                }
            });
        }

        // Modal Tambah Transaksi
        const openTxModal = document.getElementById('openTxModal');
        const txModal = document.getElementById('txModal');
        const closeTxModal = document.getElementById('closeTxModal');
        const cancelTxModal = document.getElementById('cancelTxModal');
        const berandaTxForm = document.getElementById('berandaTxForm');
        const berandaTxAlert = document.getElementById('berandaTxAlert');
        const saveBerandaTxBtn = document.getElementById('saveBerandaTxBtn');

        function openModal() {
            if (!txModal) return;
            berandaTxAlert.style.display = 'none';
            txModal.classList.add('open');
            const nominalInput = document.getElementById('modalNominal');
            if (nominalInput) nominalInput.focus();
        }

        function closeModal() {
            if (!txModal) return;
            txModal.classList.remove('open');
        }

        if (openTxModal) openTxModal.addEventListener('click', openModal);
        if (closeTxModal) closeTxModal.addEventListener('click', closeModal);
        if (cancelTxModal) cancelTxModal.addEventListener('click', closeModal);

        if (txModal) {
            txModal.addEventListener('click', (e) => {
                if (e.target === txModal) closeModal();
            });
        }

        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') {
                closeModal();
                if (notifDropdown) {
                    notifDropdown.classList.remove('open');
                    if (notifBtn) notifBtn.setAttribute('aria-expanded', 'false');
                }
            }
        });

        if (berandaTxForm) {
            berandaTxForm.addEventListener('submit', async (e) => {
                e.preventDefault();
                berandaTxAlert.style.display = 'none';
                saveBerandaTxBtn.disabled = true;
                saveBerandaTxBtn.textContent = 'Menyimpan...';

                try {
                    const response = await fetch('transaksi.php', {
                        method: 'POST',
                        headers: { 'X-Requested-With': 'XMLHttpRequest' },
                        body: new FormData(berandaTxForm),
                    });
                    const data = await response.json();

                    if (data.success) {
                        window.location.reload();
                    } else {
                        berandaTxAlert.textContent = data.message || 'Gagal menyimpan transaksi.';
                        berandaTxAlert.style.display = 'block';
                        saveBerandaTxBtn.disabled = false;
                        saveBerandaTxBtn.textContent = 'Simpan Transaksi';
                    }
                } catch (err) {
                    berandaTxAlert.textContent = 'Gagal terhubung ke server.';
                    berandaTxAlert.style.display = 'block';
                    saveBerandaTxBtn.disabled = false;
                    saveBerandaTxBtn.textContent = 'Simpan Transaksi';
                }
            });
        }
    </script>
</body>
</html>