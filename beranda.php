<?php
session_start();

if (empty($_SESSION['user_id'])) {
    header('Location: pages/LoginPage.html');
    exit;
}

require_once __DIR__ . '/config/db.php';

$userId = (int) $_SESSION['user_id'];
$userName = $_SESSION['user_name'] ?? 'Pengguna';
$monthNames = [
    1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun',
    'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des',
];

function e($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function rupiah($amount)
{
    return 'Rp ' . number_format((float) $amount, 0, ',', '.');
}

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
     WHERE b.id_user = :user_id
     GROUP BY b.id_budget
     ORDER BY b.id_budget DESC
     LIMIT 4"
);
$monthStart = date('Y-m-01');
$nextMonthStart = date('Y-m-d', strtotime('+1 month', strtotime($monthStart)));
$budgetStmt->execute([
    'month_start' => $monthStart,
    'next_month_start' => $nextMonthStart,
    'user_id' => $userId,
]);
$budgets = $budgetStmt->fetchAll();

$goalStmt = $pdo->prepare(
    "SELECT nama_terget AS goal_name, jumlah_target AS target_amount,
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
        <aside class="sidebar" id="sidebar">
            <div class="sidebar-brand">
                <img src="assets/img/Untitled_Design__6_-removebg-preview.png" alt="FinMate Logo" class="sidebar-logo">
                <span class="sidebar-title">FinMate</span>
            </div>

            <nav class="sidebar-nav">
                <a href="beranda.php" class="nav-item active">
                    <svg width="26" height="22" viewBox="0 0 33 27" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <path d="M12.375 24.75V13.5H20.625V24.75M4.125 10.125L16.5 2.25L28.875 10.125V22.5C28.875 23.0967 28.5853 23.669 28.0695 24.091C27.5538 24.5129 26.8543 24.75 26.125 24.75H6.875C6.14565 24.75 5.44618 24.5129 4.93046 24.091C4.41473 23.669 4.125 23.0967 4.125 22.5V10.125Z" stroke="#F3F3F3" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                    <span>Beranda</span>
                </a>

                <a href="#" class="nav-item">
                    <svg width="26" height="26" viewBox="0 0 34 34" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <path d="M9.91671 28.3333L2.83337 21.25L9.91671 14.1667L11.9 16.1854L8.25212 19.8333H18.4167V22.6667H8.25212L11.9 26.3146L9.91671 28.3333ZM24.0834 19.8333L22.1 17.8146L25.748 14.1667H15.5834V11.3333H25.748L22.1 7.68541L24.0834 5.66666L31.1667 12.75L24.0834 19.8333Z" fill="#F3F3F3"/>
                    </svg>
                    <span>Transaksi</span>
                </a>

                <a href="#" class="nav-item">
                    <svg width="24" height="24" viewBox="0 0 25 25" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <path d="M3.125 3.125H10.4167V10.4167H3.125V3.125ZM14.5833 3.125H21.875V10.4167H14.5833V3.125ZM14.5833 14.5833H21.875V21.875H14.5833V14.5833ZM3.125 14.5833H10.4167V21.875H3.125V14.5833Z" stroke="#F3F3F3" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                    <span>Kategori</span>
                </a>

                <a href="#" class="nav-item">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <path d="M19 7H5C3.89543 7 3 7.89543 3 9V18C3 19.1046 3.89543 20 5 20H19C20.1046 20 21 19.1046 21 18V9C21 7.89543 20.1046 7 19 7Z" stroke="#F3F3F3" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                        <path d="M16 14C16.5523 14 17 13.5523 17 13C17 12.4477 16.5523 12 16 12C15.4477 12 15 12.4477 15 13C15 13.5523 15.4477 14 16 14Z" fill="#F3F3F3"/>
                        <path d="M3 10V6C3 4.89543 3.89543 4 5 4H18" stroke="#F3F3F3" stroke-width="2" stroke-linecap="round"/>
                    </svg>
                    <span>Budget</span>
                </a>

                <a href="#" class="nav-item">
                    <svg width="26" height="24" viewBox="0 0 30 27" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <path d="M10.2625 15.6263L8.75 25.875L15 22.5L21.25 25.875L19.7375 15.615M23.75 9C23.75 13.3492 19.8325 16.875 15 16.875C10.1675 16.875 6.25 13.3492 6.25 9C6.25 4.65076 10.1675 1.125 15 1.125C19.8325 1.125 23.75 4.65076 23.75 9Z" stroke="#F3F3F3" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                    <span>Tujuan Menabung</span>
                </a>

                <a href="#" class="nav-item">
                    <svg width="24" height="24" viewBox="0 0 28 28" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <path d="M23.3333 9.33331L16.3333 2.33331H6.99996C6.38112 2.33331 5.78763 2.57915 5.35004 3.01673C4.91246 3.45432 4.66663 4.04781 4.66663 4.66665V23.3333C4.66663 23.9522 4.91246 24.5456 5.35004 24.9832C5.78763 25.4208 6.38112 25.6666 6.99996 25.6666H21C21.6188 25.6666 22.2123 25.4208 22.6499 24.9832C23.0875 24.5456 23.3333 23.9522 23.3333 23.3333V9.33331ZM16.3333 2.33331L16.3333 9.33331H23.3333M18.6666 15.1666H9.33329M18.6666 19.8333H9.33329M11.6666 10.5H9.33329" stroke="#F3F3F3" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                    <span>Tagihan</span>
                </a>

                <a href="pengaturan.php" class="nav-item">
                    <svg width="24" height="24" viewBox="0 0 27 27" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <path d="M10.4062 24.75L9.95623 21.15C9.71248 21.0563 9.48279 20.9438 9.26716 20.8125C9.05154 20.6812 8.8406 20.5406 8.63435 20.3906L5.28748 21.7969L2.19373 16.4531L5.0906 14.2594C5.07185 14.1281 5.06248 14.0016 5.06248 13.8797V13.1203C5.06248 12.9984 5.07185 12.8719 5.0906 12.7406L2.19373 10.5469L5.28748 5.20312L8.63435 6.60938C8.8406 6.45937 9.05623 6.31875 9.28123 6.1875C9.50623 6.05625 9.73123 5.94375 9.95623 5.85L10.4062 2.25H16.5937L17.0437 5.85C17.2875 5.94375 17.5172 6.05625 17.7328 6.1875C17.9484 6.31875 18.1594 6.45937 18.3656 6.60938L21.7125 5.20312L24.8062 10.5469L21.9093 12.7406C21.9281 12.8719 21.9375 12.9984 21.9375 13.1203V13.8797C21.9375 14.0016 21.9187 14.1281 21.8812 14.2594L24.7781 16.4531L21.6844 21.7969L18.3656 20.3906C18.1594 20.5406 17.9437 20.6812 17.7187 20.8125C17.4937 20.9438 17.2687 21.0563 17.0437 21.15L16.5937 24.75H10.4062ZM13.5562 17.4375C14.6437 17.4375 15.5719 17.0531 16.3406 16.2844C17.1094 15.5156 17.4937 14.5875 17.4937 13.5C17.4937 12.4125 17.1094 11.4844 16.3406 10.7156C15.5719 9.94688 14.6437 9.5625 13.5562 9.5625C12.45 9.5625 11.5172 9.94688 10.7578 10.7156C9.99841 11.4844 9.61873 12.4125 9.61873 13.5C9.61873 14.5875 9.99841 15.5156 10.7578 16.2844C11.5172 17.0531 12.45 17.4375 13.5562 17.4375Z" fill="#F3F3F3"/>
                    </svg>
                    <span>Pengaturan</span>
                </a>

                <a href="#" class="nav-item">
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
                    <button type="button" class="notif-btn" aria-label="Notifikasi">
                        <svg width="24" height="25" viewBox="0 0 30 31" fill="none" xmlns="http://www.w3.org/2000/svg">
                            <path d="M17.1625 27.125C16.9427 27.5165 16.6273 27.8414 16.2478 28.0673C15.8683 28.2932 15.438 28.4121 15 28.4121C14.562 28.4121 14.1317 28.2932 13.7522 28.0673C13.3727 27.8414 13.0573 27.5165 12.8375 27.125M22.5 10.3333C22.5 8.2779 21.7098 6.30666 20.3033 4.85325C18.8968 3.39985 16.9891 2.58333 15 2.58333C13.0109 2.58333 11.1032 3.39985 9.6967 4.85325C8.29018 6.30666 7.5 8.2779 7.5 10.3333C7.5 19.375 3.75 21.9583 3.75 21.9583H26.25C26.25 21.9583 22.5 19.375 22.5 10.3333Z" stroke="#1E1E1E" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                        </svg>
                    </button>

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
                        <h2 class="panel-title">Transaksi Terakhir</h2>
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

    <script>
        const sidebar = document.getElementById('sidebar');
        const overlay = document.getElementById('sidebarOverlay');
        const menuToggle = document.getElementById('menuToggle');

        function toggleSidebar() {
            sidebar.classList.toggle('open');
            overlay.classList.toggle('active');
        }

        menuToggle.addEventListener('click', toggleSidebar);
        overlay.addEventListener('click', toggleSidebar);
    </script>
</body>
</html>