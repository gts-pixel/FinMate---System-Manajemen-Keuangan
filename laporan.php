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

function rupiah($amount)
{
    return 'Rp ' . number_format((float) $amount, 0, ',', '.');
}

$indonesianMonths = [
    1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
    5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
    9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
];

// Filter bulan (default bulan sekarang, format YYYY-MM)
$selectedMonth = $_GET['bulan'] ?? date('Y-m');
if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $selectedMonth)) {
    $selectedMonth = date('Y-m');
}

$monthStart = $selectedMonth . '-01';
$nextMonthStart = date('Y-m-d', strtotime('+1 month', strtotime($monthStart)));
$prevMonthStart = date('Y-m-d', strtotime('-1 month', strtotime($monthStart)));

// Opsi 12 bulan terakhir untuk dropdown
$monthOptions = [];
for ($i = 0; $i < 12; $i++) {
    $ts = strtotime("-{$i} months", strtotime(date('Y-m-01')));
    $val = date('Y-m', $ts);
    $label = $indonesianMonths[(int) date('n', $ts)] . ' ' . date('Y', $ts);
    $monthOptions[$val] = $label;
}

// Ringkasan bulan terpilih & bulan sebelumnya
$statStmt = $pdo->prepare(
    "SELECT
        COALESCE(SUM(CASE WHEN tanggal >= :cur_income_start AND tanggal < :cur_income_end AND jenis = 'pemasukan' THEN nominal ELSE 0 END), 0) AS cur_income,
        COALESCE(SUM(CASE WHEN tanggal >= :cur_expense_start AND tanggal < :cur_expense_end AND jenis = 'pengeluaran' THEN nominal ELSE 0 END), 0) AS cur_expense,
        COALESCE(SUM(CASE WHEN tanggal >= :prev_income_start AND tanggal < :prev_income_end AND jenis = 'pemasukan' THEN nominal ELSE 0 END), 0) AS prev_income,
        COALESCE(SUM(CASE WHEN tanggal >= :prev_expense_start AND tanggal < :prev_expense_end AND jenis = 'pengeluaran' THEN nominal ELSE 0 END), 0) AS prev_expense
     FROM transaksi
     WHERE id_user = :user_id AND tanggal >= :range_start AND tanggal < :range_end"
);
$statStmt->execute([
    'cur_income_start' => $monthStart,
    'cur_income_end' => $nextMonthStart,
    'cur_expense_start' => $monthStart,
    'cur_expense_end' => $nextMonthStart,
    'prev_income_start' => $prevMonthStart,
    'prev_income_end' => $monthStart,
    'prev_expense_start' => $prevMonthStart,
    'prev_expense_end' => $monthStart,
    'user_id' => $userId,
    'range_start' => $prevMonthStart,
    'range_end' => $nextMonthStart,
]);
$stats = $statStmt->fetch();

$curIncome = (float) $stats['cur_income'];
$curExpense = (float) $stats['cur_expense'];
$prevIncome = (float) $stats['prev_income'];
$prevExpense = (float) $stats['prev_expense'];
$endingBalance = $curIncome - $curExpense;

$incomeDiffPct = $prevIncome > 0 ? round((($curIncome - $prevIncome) / $prevIncome) * 100) : ($curIncome > 0 ? 100 : 0);
$expenseDiffPct = $prevExpense > 0 ? round((($curExpense - $prevExpense) / $prevExpense) * 100) : ($curExpense > 0 ? 100 : 0);

// Perkembangan keuangan per minggu (Minggu 1 - Minggu 4)
$txMonthStmt = $pdo->prepare(
    "SELECT DAY(tanggal) AS day_num, jenis, nominal
     FROM transaksi
     WHERE id_user = :user_id AND tanggal >= :m_start AND tanggal < :m_next"
);
$txMonthStmt->execute([
    'user_id' => $userId,
    'm_start' => $monthStart,
    'm_next' => $nextMonthStart,
]);

$weeks = [
    1 => ['income' => 0, 'expense' => 0],
    2 => ['income' => 0, 'expense' => 0],
    3 => ['income' => 0, 'expense' => 0],
    4 => ['income' => 0, 'expense' => 0],
];

foreach ($txMonthStmt->fetchAll() as $row) {
    $day = (int) $row['day_num'];
    $weekIdx = min(4, (int) ceil($day / 7));
    if ($row['jenis'] === 'pemasukan') {
        $weeks[$weekIdx]['income'] += (float) $row['nominal'];
    } else {
        $weeks[$weekIdx]['expense'] += (float) $row['nominal'];
    }
}

$maxWeekVal = 1;
foreach ($weeks as $w) {
    $maxWeekVal = max($maxWeekVal, $w['income'], $w['expense']);
}

// Pengeluaran berdasarkan kategori
$catStmt = $pdo->prepare(
    "SELECT COALESCE(k.nama_kategori, 'Lainnya') AS category_name,
            SUM(t.nominal) AS total_spent
     FROM transaksi t
     LEFT JOIN kategori k ON k.id_kategori = t.id_kategori AND k.id_user = t.id_user
     WHERE t.id_user = :user_id
       AND t.jenis = 'pengeluaran'
       AND t.tanggal >= :m_start
       AND t.tanggal < :m_next
     GROUP BY COALESCE(k.nama_kategori, 'Lainnya')
     ORDER BY total_spent DESC
     LIMIT 5"
);
$catStmt->execute([
    'user_id' => $userId,
    'm_start' => $monthStart,
    'm_next' => $nextMonthStart,
]);
$categoryBreakdown = $catStmt->fetchAll();

$palette = ['#067695', '#14B8A6', '#F59E0B', '#F43F5E', '#8B5CF6'];
$totalCatExpense = array_sum(array_column($categoryBreakdown, 'total_spent'));
$gradientStops = [];
$accPct = 0;

foreach ($categoryBreakdown as $idx => $cat) {
    $pct = $totalCatExpense > 0 ? round(((float) $cat['total_spent'] / $totalCatExpense) * 100, 1) : 0;
    $nextPct = min(100, $accPct + $pct);
    $color = $palette[$idx % count($palette)];
    $gradientStops[] = "{$color} {$accPct}% {$nextPct}%";
    $accPct = $nextPct;
}
$donutGradient = $gradientStops ? 'conic-gradient(' . implode(', ', $gradientStops) . ')' : 'conic-gradient(#CBD5E1 0% 100%)';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Laporan & Grafik Bulanan - FinMate</title>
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

                <a href="transaksi_notifikasi.php" class="nav-item">
                    <svg width="26" height="26" viewBox="0 0 34 34" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <path d="M9.91671 28.3334L2.83337 21.2501L9.91671 14.1667L11.9 16.1855L8.25212 19.8334H18.4167V22.6667H8.25212L11.9 26.3147L9.91671 28.3334ZM24.0834 19.8334L22.1 17.8147L25.748 14.1667H15.5834V11.3334H25.748L22.1 7.6855L24.0834 5.66675L31.1667 12.7501L24.0834 19.8334Z" fill="#F3F3F3"/>
                    </svg>
                    <span>Transaksi</span>
                </a>

                <a href="laporan.php" class="nav-item active">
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
                        <path d="M23.3333 9.33325L16.3333 2.33325H6.99996C6.38112 2.33325 5.78763 2.57908 5.35004 3.01667C4.91246 3.45425 4.66663 4.04775 4.66663 4.66659V23.3333C4.66663 23.9521 4.91246 24.5456 5.35004 24.9832C5.78763 25.4208 6.38112 25.6666 6.99996 25.6666H21C21.6188 25.6666 22.2123 25.4208 22.6499 24.9832C23.0875 24.5456 23.3333 23.9521 23.3333 23.3333V9.33325ZM16.3333 2.33325L16.3333 9.33325H23.3333M18.6666 15.1666H9.33329M18.6666 19.8333H9.33329M11.6666 10.4999H9.33329" stroke="#F3F3F3" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                    <span>Tagihan</span>
                </a>

                <a href="pengaturan.php" class="nav-item">
                    <svg width="24" height="24" viewBox="0 0 27 27" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <path d="M10.4062 24.75L9.95623 21.15C9.71248 21.0563 9.48279 20.9438 9.26716 20.8125C9.05154 20.6812 8.8406 20.5406 8.63435 20.3906L5.28748 21.7969L2.19373 16.4531L5.0906 14.2594C5.07185 14.1281 5.06248 14.0016 5.06248 13.8797V13.1203C5.06248 12.9984 5.07185 12.8719 5.0906 12.7406L2.19373 10.5469L5.28748 5.20312L8.63435 6.60938C8.8406 6.45937 9.05623 6.31875 9.28123 6.1875C9.50623 6.05625 9.73123 5.94375 9.95623 5.85L10.4062 2.25H16.5937L17.0437 5.85C17.2875 5.94375 17.5172 6.05625 17.7328 6.1875C17.9484 6.31875 18.1594 6.45937 18.3656 6.60938L21.7125 5.20312L24.8062 10.5469L21.9093 12.7406C21.9281 12.8719 21.9375 12.9984 21.9375 13.1203V13.8797C21.9375 14.0016 21.9187 14.1281 21.8812 14.2594L24.7781 16.4531L21.6844 21.7969L18.3656 20.3906C18.1594 20.5406 17.9437 20.6812 17.7187 20.8125C17.4937 20.9438 17.2687 21.0563 17.0437 21.15L16.5937 24.75H10.4062ZM13.5562 17.4375C14.6437 17.4375 15.5719 17.0531 16.3406 16.2844C17.1094 15.5156 17.4937 14.5875 17.4937 13.5C17.4937 12.4125 17.1094 11.4844 16.3406 10.7156C15.5719 9.94688 14.6437 9.5625 13.5562 9.5625C12.45 9.5625 11.5172 9.94688 10.7578 10.7156C9.99841 11.4844 9.61873 12.4125 9.61873 13.5C9.61873 14.5875 9.99841 15.5156 10.7578 16.2844C11.5172 17.0531 12.45 17.4375 13.5562 17.4375Z" fill="#F3F3F3"/>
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
                    <h1 class="greeting">Laporan &amp; Grafik Bulanan</h1>
                </div>

                <div class="topbar-actions">
                    <form method="GET" action="laporan.php" class="month-picker-form">
                        <select name="bulan" class="month-select" onchange="this.form.submit()" aria-label="Pilih Bulan Laporan">
                            <?php foreach ($monthOptions as $val => $label): ?>
                            <option value="<?= e($val) ?>" <?= $val === $selectedMonth ? 'selected' : '' ?>><?= e($label) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </form>
                </div>
            </header>

            <!-- 3 Kartu Ringkasan Bulanan -->
            <section class="report-summary-grid">
                <div class="report-stat-card">
                    <span class="report-stat-title">Total Pemasukan</span>
                    <div class="report-stat-amount"><?= e(rupiah($curIncome)) ?></div>
                    <span class="report-stat-note <?= $incomeDiffPct >= 0 ? 'note-positive' : 'note-negative' ?>">
                        <?= ($incomeDiffPct >= 0 ? '+' : '') . $incomeDiffPct ?>% dari bulan lalu
                    </span>
                </div>

                <div class="report-stat-card">
                    <span class="report-stat-title">Total Pengeluaran</span>
                    <div class="report-stat-amount"><?= e(rupiah($curExpense)) ?></div>
                    <span class="report-stat-note <?= $expenseDiffPct <= 0 ? 'note-positive' : 'note-negative' ?>">
                        <?= ($expenseDiffPct > 0 ? '+' : '') . $expenseDiffPct ?>% dari bulan lalu
                    </span>
                </div>

                <div class="report-stat-card">
                    <span class="report-stat-title">Saldo Akhir</span>
                    <div class="report-stat-amount"><?= e(rupiah($endingBalance)) ?></div>
                    <span class="report-stat-note <?= $endingBalance >= 0 ? 'note-positive' : 'note-negative' ?>">
                        <?= $endingBalance >= 0 ? 'Aman & surplus' : 'Pengeluaran melebihi pemasukan' ?>
                    </span>
                </div>
            </section>

            <!-- Grid Grafik Perkembangan & Kategori -->
            <section class="report-charts-grid">
                <!-- Kiri: Grafik Perkembangan Keuangan -->
                <div class="report-chart-card">
                    <h2 class="report-card-heading">Grafik Perkembangan Keuangan</h2>
                    <div class="cashflow-legend">
                        <span><i class="legend-dot income-dot"></i>Pemasukan</span>
                        <span><i class="legend-dot expense-dot"></i>Pengeluaran</span>
                    </div>

                    <div class="monthly-trend-bars">
                        <?php foreach ($weeks as $weekNum => $weekData): ?>
                        <?php
                            $incPct = $weekData['income'] > 0 ? max(4, (int) round(($weekData['income'] / $maxWeekVal) * 100)) : 0;
                            $expPct = $weekData['expense'] > 0 ? max(4, (int) round(($weekData['expense'] / $maxWeekVal) * 100)) : 0;
                        ?>
                        <div class="trend-week-col">
                            <div class="trend-pair">
                                <span class="trend-bar income" style="height: <?= $incPct ?>%" title="Pemasukan: <?= e(rupiah($weekData['income'])) ?>"></span>
                                <span class="trend-bar expense" style="height: <?= $expPct ?>%" title="Pengeluaran: <?= e(rupiah($weekData['expense'])) ?>"></span>
                            </div>
                            <span class="trend-label">Minggu <?= $weekNum ?></span>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- Kanan: Pengeluaran Berdasarkan Kategori -->
                <div class="report-chart-card">
                    <h2 class="report-card-heading">Pengeluaran Berdasarkan Kategori</h2>

                    <div class="category-donut-wrap">
                        <div class="category-donut" style="background: <?= e($donutGradient) ?>"></div>

                        <?php if ($categoryBreakdown): ?>
                        <div class="category-legend-list">
                            <?php foreach ($categoryBreakdown as $idx => $cat): ?>
                            <?php $pct = $totalCatExpense > 0 ? round(((float) $cat['total_spent'] / $totalCatExpense) * 100) : 0; ?>
                            <div class="category-legend-item">
                                <span class="category-legend-left">
                                    <i class="category-dot" style="background-color: <?= e($palette[$idx % count($palette)]) ?>"></i>
                                    <span><?= e($cat['category_name']) ?></span>
                                </span>
                                <span><?= $pct ?>% (<?= e(rupiah($cat['total_spent'])) ?>)</span>
                            </div>
                            <?php endforeach; ?>
                        </div>
                        <?php else: ?>
                        <div class="widget-empty">Belum ada pengeluaran pada bulan ini.</div>
                        <?php endif; ?>
                    </div>
                </div>
            </section>
        </main>
    </div>

    <script src="assets/js/script.js"></script>
</body>
</html>