<?php
require_once __DIR__ . '/includes/auth_guard.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/config/db.php';

$userId = (int) $_SESSION['user_id'];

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

$exportFormat = strtolower(trim((string) ($_GET['export'] ?? '')));
if (in_array($exportFormat, ['csv', 'excel', 'pdf'], true)) {
    $exportStmt = $pdo->prepare(
        "SELECT t.tanggal, t.jenis, COALESCE(t.deskripsi, '') AS deskripsi,
                COALESCE(k.nama_kategori, 'Tanpa Kategori') AS nama_kategori, t.nominal
         FROM transaksi t
         LEFT JOIN kategori k ON k.id_kategori = t.id_kategori AND k.id_user = t.id_user
         WHERE t.id_user = :user_id AND t.tanggal >= :month_start AND t.tanggal < :next_month_start
         ORDER BY t.tanggal ASC, t.id_transaksi ASC"
    );
    $exportStmt->execute([
        'user_id' => $userId,
        'month_start' => $monthStart,
        'next_month_start' => $nextMonthStart,
    ]);
    $exportTransactions = $exportStmt->fetchAll();
    $monthLabel = $indonesianMonths[(int) date('n', strtotime($monthStart))] . ' ' . date('Y', strtotime($monthStart));
    $filenameMonth = str_replace('-', '', $selectedMonth);

    if ($exportFormat === 'csv') {
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="laporan-finmate-' . $filenameMonth . '.csv"');
        echo "\xEF\xBB\xBF";
        $output = fopen('php://output', 'w');
        fputcsv($output, ['Laporan FinMate', $monthLabel]);
        fputcsv($output, ['Total Pemasukan', $curIncome]);
        fputcsv($output, ['Total Pengeluaran', $curExpense]);
        fputcsv($output, ['Saldo Akhir', $endingBalance]);
        fputcsv($output, []);
        fputcsv($output, ['Tanggal', 'Jenis', 'Deskripsi', 'Kategori', 'Nominal']);
        foreach ($exportTransactions as $transaction) {
            $textValues = [
                (string) $transaction['tanggal'],
                (string) $transaction['jenis'],
                (string) $transaction['deskripsi'],
                (string) $transaction['nama_kategori'],
            ];
            foreach ($textValues as &$value) {
                if (preg_match('/^[\s]*[=+\-@]/', $value)) {
                    $value = "'" . $value;
                }
            }
            unset($value);
            fputcsv($output, array_merge($textValues, [(float) $transaction['nominal']]));
        }
        fclose($output);
        exit;
    }

    if ($exportFormat === 'excel') {
        header('Content-Type: application/vnd.ms-excel; charset=UTF-8');
        header('Content-Disposition: attachment; filename="laporan-finmate-' . $filenameMonth . '.xls"');
        $xmlEscape = static function ($value) {
            return htmlspecialchars((string) $value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        };
        $xmlRow = static function (array $cells) use ($xmlEscape) {
            $xml = '<Row>';
            foreach ($cells as $cell) {
                $type = is_numeric($cell) ? 'Number' : 'String';
                $value = $type === 'Number' ? (string) $cell : $xmlEscape($cell);
                $xml .= '<Cell><Data ss:Type="' . $type . '">' . $value . '</Data></Cell>';
            }
            return $xml . '</Row>';
        };

        echo '<?xml version="1.0" encoding="UTF-8"?>';
        echo '<Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet" xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet">';
        echo '<Worksheet ss:Name="Laporan"><Table>';
        echo $xmlRow(['Laporan FinMate', $monthLabel]);
        echo $xmlRow(['Total Pemasukan', $curIncome]);
        echo $xmlRow(['Total Pengeluaran', $curExpense]);
        echo $xmlRow(['Saldo Akhir', $endingBalance]);
        echo $xmlRow([]);
        echo $xmlRow(['Tanggal', 'Jenis', 'Deskripsi', 'Kategori', 'Nominal']);
        foreach ($exportTransactions as $transaction) {
            echo $xmlRow([
                $transaction['tanggal'],
                $transaction['jenis'],
                $transaction['deskripsi'],
                $transaction['nama_kategori'],
                (float) $transaction['nominal'],
            ]);
        }
        echo '</Table></Worksheet></Workbook>';
        exit;
    }

    header('Content-Type: text/html; charset=UTF-8');
    header('Content-Disposition: inline; filename="laporan-finmate-' . $filenameMonth . '.html"');
    ?>
    <!DOCTYPE html>
    <html lang="id">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>PDF Laporan FinMate - <?= e($monthLabel) ?></title>
        <style>
            body { color: #172033; font: 14px Arial, sans-serif; margin: 32px auto; max-width: 1000px; }
            h1 { margin-bottom: 4px; }
            .summary { display: flex; gap: 28px; margin: 24px 0; }
            .summary div { min-width: 180px; }
            .summary strong { display: block; margin-top: 6px; }
            table { border-collapse: collapse; width: 100%; }
            th, td { border: 1px solid #CBD5E1; padding: 8px; text-align: left; }
            th { background: #E2E8F0; }
            .amount { text-align: right; white-space: nowrap; }
            .print-button { margin-bottom: 20px; padding: 9px 14px; }
            @page { size: landscape; margin: 14mm; }
            @media print {
                body { margin: 0; max-width: none; }
                .print-button { display: none; }
                tr { break-inside: avoid; }
            }
        </style>
    </head>
    <body>
        <button class="print-button" type="button" onclick="window.print()">Cetak / Simpan sebagai PDF</button>
        <h1>Laporan Keuangan FinMate</h1>
        <div><?= e($monthLabel) ?></div>
        <section class="summary">
            <div>Total Pemasukan<strong><?= e(rupiah($curIncome)) ?></strong></div>
            <div>Total Pengeluaran<strong><?= e(rupiah($curExpense)) ?></strong></div>
            <div>Saldo Akhir<strong><?= e(rupiah($endingBalance)) ?></strong></div>
        </section>
        <table>
            <thead>
                <tr><th>Tanggal</th><th>Jenis</th><th>Deskripsi</th><th>Kategori</th><th class="amount">Nominal</th></tr>
            </thead>
            <tbody>
                <?php foreach ($exportTransactions as $transaction): ?>
                <tr>
                    <td><?= e($transaction['tanggal']) ?></td>
                    <td><?= e($transaction['jenis']) ?></td>
                    <td><?= e($transaction['deskripsi']) ?></td>
                    <td><?= e($transaction['nama_kategori']) ?></td>
                    <td class="amount"><?= e(rupiah($transaction['nominal'])) ?></td>
                </tr>
                <?php endforeach; ?>
                <?php if (!$exportTransactions): ?>
                <tr><td colspan="5">Tidak ada transaksi pada periode ini.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
        <script>window.addEventListener('load', function () { window.print(); });</script>
    </body>
    </html>
    <?php
    exit;
}

// Perkembangan keuangan per minggu, berdasarkan rentang tanggal 1-7, 8-14, dan seterusnya.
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
    5 => ['income' => 0, 'expense' => 0],
];

foreach ($txMonthStmt->fetchAll() as $row) {
    $day = (int) $row['day_num'];
    $weekIdx = min(5, (int) ceil($day / 7));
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
    "SELECT COALESCE(k.nama_kategori, 'Tanpa Kategori') AS category_name,
            SUM(t.nominal) AS total_spent
     FROM transaksi t
     LEFT JOIN kategori k ON k.id_kategori = t.id_kategori AND k.id_user = t.id_user
     WHERE t.id_user = :user_id
       AND t.jenis = 'pengeluaran'
       AND t.tanggal >= :m_start
       AND t.tanggal < :m_next
     GROUP BY t.id_kategori, k.nama_kategori
     ORDER BY total_spent DESC
     "
);
$catStmt->execute([
    'user_id' => $userId,
    'm_start' => $monthStart,
    'm_next' => $nextMonthStart,
]);
$allCategoryBreakdown = $catStmt->fetchAll();
$categoryBreakdown = $allCategoryBreakdown;
if (count($allCategoryBreakdown) > 5) {
    $categoryBreakdown = array_slice($allCategoryBreakdown, 0, 5);
    $otherTotal = array_sum(array_column(array_slice($allCategoryBreakdown, 5), 'total_spent'));
    $otherIndex = null;
    foreach ($categoryBreakdown as $idx => $category) {
        if ($category['category_name'] === 'Lainnya') {
            $otherIndex = $idx;
            break;
        }
    }
    if ($otherIndex !== null) {
        $categoryBreakdown[$otherIndex]['total_spent'] += $otherTotal;
    } else {
        $categoryBreakdown[] = ['category_name' => 'Lainnya', 'total_spent' => $otherTotal];
    }
}

$palette = ['#067695', '#14B8A6', '#F59E0B', '#F43F5E', '#8B5CF6', '#64748B'];
$totalCatExpense = array_sum(array_column($allCategoryBreakdown, 'total_spent'));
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

        <?php $activePage = 'reports'; require __DIR__ . '/includes/sidebar.php'; ?>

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
                    <div class="report-export-actions" style="display:flex; flex-wrap:wrap; gap:8px; margin-left:12px;">
                        <a class="tx-edit-btn" href="laporan.php?bulan=<?= e($selectedMonth) ?>&amp;export=csv">CSV</a>
                        <a class="tx-edit-btn" href="laporan.php?bulan=<?= e($selectedMonth) ?>&amp;export=excel">Excel</a>
                        <a class="tx-edit-btn" href="laporan.php?bulan=<?= e($selectedMonth) ?>&amp;export=pdf" target="_blank" rel="noopener">PDF</a>
                    </div>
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