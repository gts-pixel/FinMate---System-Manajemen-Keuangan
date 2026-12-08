<?php
require_once __DIR__ . '/includes/auth_guard.php';
require_once __DIR__ . '/includes/helpers.php';

require_once __DIR__ . '/config/db.php';

$userId = (int) $_SESSION['user_id'];
$flashMessage = '';

// Filter bulan (format YYYY-MM)
$selectedMonth = $_GET['bulan'] ?? date('Y-m');
if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $selectedMonth)) {
    $selectedMonth = date('Y-m');
}

// Proses Simpan / Update atau Hapus Budget
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireValidCsrfRequest();
    $action = $_POST['action'] ?? '';
    $redirectMonth = $_POST['bulan'] ?? $selectedMonth;
    if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $redirectMonth)) {
        $redirectMonth = date('Y-m');
    }

    if ($action === 'save_budget') {
        $kategoriId = (int) ($_POST['id_kategori'] ?? 0);
        $jumlahBudget = (float) ($_POST['jumlah_budget'] ?? 0);

        if ($kategoriId > 0 && $jumlahBudget > 0) {
            $checkStmt = $pdo->prepare(
                'SELECT id_budget FROM budget WHERE id_user = :user_id AND id_kategori = :id_kategori AND periode = :periode LIMIT 1'
            );
            $checkStmt->execute([
                'user_id' => $userId,
                'id_kategori' => $kategoriId,
                'periode' => $redirectMonth,
            ]);
            $existing = $checkStmt->fetch();

            if ($existing) {
                $updateStmt = $pdo->prepare(
                    'UPDATE budget SET jumlah_budget = :jumlah WHERE id_budget = :id_budget AND id_user = :user_id'
                );
                $updateStmt->execute([
                    'jumlah' => $jumlahBudget,
                    'id_budget' => (int) $existing['id_budget'],
                    'user_id' => $userId,
                ]);
                $_SESSION['budget_flash'] = 'Budget kategori bulan ' . $redirectMonth . ' berhasil diperbarui.';
            } else {
                $insertStmt = $pdo->prepare(
                    'INSERT INTO budget (id_user, id_kategori, periode, jumlah_budget) VALUES (:user_id, :id_kategori, :periode, :jumlah)'
                );
                $insertStmt->execute([
                    'user_id' => $userId,
                    'id_kategori' => $kategoriId,
                    'periode' => $redirectMonth,
                    'jumlah' => $jumlahBudget,
                ]);
                $_SESSION['budget_flash'] = 'Budget kategori bulan ' . $redirectMonth . ' berhasil disimpan.';
            }
        }
    } elseif ($action === 'copy_prev_month') {
        $prevPeriod = date('Y-m', strtotime('-1 month', strtotime($redirectMonth . '-01')));
        $copyStmt = $pdo->prepare(
            'INSERT INTO budget (id_user, id_kategori, periode, jumlah_budget)
             SELECT b.id_user, b.id_kategori, :target_periode, b.jumlah_budget
             FROM budget b
             WHERE b.id_user = :user_id
               AND b.periode = :prev_periode
               AND NOT EXISTS (
                   SELECT 1 FROM budget b2
                   WHERE b2.id_user = b.id_user AND b2.id_kategori = b.id_kategori AND b2.periode = :check_periode
               )'
        );
        $copyStmt->execute([
            'target_periode' => $redirectMonth,
            'user_id' => $userId,
            'prev_periode' => $prevPeriod,
            'check_periode' => $redirectMonth,
        ]);
        $copiedCount = $copyStmt->rowCount();
        $_SESSION['budget_flash'] = $copiedCount > 0
            ? "Berhasil menyalin {$copiedCount} budget dari bulan {$prevPeriod}."
            : "Tidak ada budget baru yang dapat disalin dari bulan {$prevPeriod}.";
    } elseif ($action === 'delete_budget') {
        $budgetId = (int) ($_POST['id_budget'] ?? 0);
        if ($budgetId > 0) {
            $delStmt = $pdo->prepare('DELETE FROM budget WHERE id_budget = :id_budget AND id_user = :user_id');
            $delStmt->execute([
                'id_budget' => $budgetId,
                'user_id' => $userId,
            ]);
            $_SESSION['budget_flash'] = 'Budget kategori telah dihapus.';
        }
    }

    header('Location: budget.php?bulan=' . urlencode($redirectMonth));
    exit;
}

if (!empty($_SESSION['budget_flash'])) {
    $flashMessage = $_SESSION['budget_flash'];
    unset($_SESSION['budget_flash']);
}

// Ambil daftar kategori user untuk dropdown
$catStmt = $pdo->prepare('SELECT id_kategori, nama_kategori FROM kategori WHERE id_user = :user_id ORDER BY nama_kategori ASC');
$catStmt->execute(['user_id' => $userId]);
$categories = $catStmt->fetchAll();

// Ambil data budget + total pengeluaran pada bulan terpilih
$monthStart = $selectedMonth . '-01';
$nextMonthStart = date('Y-m-d', strtotime('+1 month', strtotime($monthStart)));

$budgetStmt = $pdo->prepare(
    "SELECT b.id_budget, b.id_kategori, b.jumlah_budget, k.nama_kategori,
            COALESCE(SUM(t.nominal), 0) AS spent
     FROM budget b
     INNER JOIN kategori k ON k.id_kategori = b.id_kategori AND k.id_user = b.id_user
     LEFT JOIN transaksi t ON t.id_kategori = b.id_kategori
        AND t.id_user = b.id_user
        AND t.jenis = 'pengeluaran'
        AND t.tanggal >= :month_start
        AND t.tanggal < :next_month_start
     WHERE b.id_user = :user_id AND b.periode = :periode
     GROUP BY b.id_budget, b.id_kategori, b.jumlah_budget, k.nama_kategori
     ORDER BY k.nama_kategori ASC"
);
$budgetStmt->execute([
    'month_start' => $monthStart,
    'next_month_start' => $nextMonthStart,
    'user_id' => $userId,
    'periode' => $selectedMonth,
]);
$budgets = $budgetStmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Budget Per Kategori - FinMate</title>
    <link rel="stylesheet" href="assets/css/Style.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=Jaldi:wght@400;700&display=swap" rel="stylesheet">
</head>
<body>
    <div class="app-layout">
        <div class="sidebar-overlay" id="sidebarOverlay"></div>

        <!-- Sidebar Kiri -->
        <?php $activePage = 'budget'; require __DIR__ . '/includes/sidebar.php'; ?>

        <!-- Konten Utama -->
        <main class="main-content">
            <div class="budget-header-row">
                <div class="topbar-left">
                    <button type="button" class="menu-toggle" id="menuToggle" aria-label="Buka Menu">☰</button>
                    <div>
                        <h1 class="greeting">Budget Per Kategori</h1>
                        <p class="budget-subtitle">Tetapkan batas pengeluaran bulanan per kategori dan pantau peringatan otomatis.</p>
                    </div>
                </div>

                <form method="GET" action="budget.php" class="budget-month-box">
                    <label for="bulanInput">Bulan:</label>
                    <input type="month" id="bulanInput" name="bulan" class="budget-month-input" value="<?= e($selectedMonth) ?>" onchange="this.form.submit()">
                </form>
            </div>

            <div class="tx-tabs">
                <a href="budget.php?bulan=<?= e($selectedMonth) ?>" class="tx-tab active">Budget Per Kategori</a>
                <a href="kategori.php" class="tx-tab">Kelola Kategori</a>
            </div>

            <?php if ($flashMessage !== ''): ?>
            <div class="budget-alert-banner"><?= e($flashMessage) ?></div>
            <?php endif; ?>

            <!-- Form Atur / Perbarui Budget -->
            <section class="budget-card">
                <div class="panel-title-row" style="margin-bottom:14px;">
                    <h2 class="budget-card-title" style="margin-bottom:0;">Atur atau Perbarui Budget (<?= e($selectedMonth) ?>)</h2>
                    <form method="POST" action="budget.php?bulan=<?= e($selectedMonth) ?>" style="display:inline;">
                        <?= csrfField() ?>
                        <input type="hidden" name="action" value="copy_prev_month">
                        <input type="hidden" name="bulan" value="<?= e($selectedMonth) ?>">
                        <button type="submit" class="tx-edit-btn">Salin dari Bulan Lalu</button>
                    </form>
                </div>

                <form method="POST" action="budget.php?bulan=<?= e($selectedMonth) ?>" class="budget-form-grid">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="save_budget">
                    <input type="hidden" name="bulan" value="<?= e($selectedMonth) ?>">

                    <div class="budget-field">
                        <label for="kategoriSelect">Kategori</label>
                        <select id="kategoriSelect" name="id_kategori" required>
                            <?php if ($categories): ?>
                                <?php foreach ($categories as $cat): ?>
                                <option value="<?= (int) $cat['id_kategori'] ?>"><?= e($cat['nama_kategori']) ?></option>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <option value="">Belum ada kategori</option>
                            <?php endif; ?>
                        </select>
                    </div>

                    <div class="budget-field">
                        <label for="batasInput">Batas Pengeluaran (Rp)</label>
                        <input type="number" id="batasInput" name="jumlah_budget" min="1" step="1000" placeholder="500000" required>
                    </div>

                    <button type="submit" class="budget-save-btn">Simpan Budget Kategori</button>
                </form>
            </section>

            <!-- Pemantauan Pengeluaran vs Budget -->
            <section class="budget-card">
                <h2 class="budget-card-title">Pemantauan Pengeluaran vs Budget</h2>

                <?php if ($budgets): ?>
                <div class="budget-monitor-list">
                    <?php foreach ($budgets as $item): ?>
                    <?php
                        $limit = (float) $item['jumlah_budget'];
                        $spent = (float) $item['spent'];
                        $rawPct = $limit > 0 ? ($spent / $limit) * 100 : 0;
                        $displayPct = (int) round($rawPct);
                        $barWidth = min(100, $displayPct);
                        $diff = $limit - $spent;

                        if ($rawPct > 100) {
                            $statusClass = 'badge-over';
                            $fillClass = 'fill-over';
                            $statusText = "Melewati Batas ({$displayPct}%)";
                            $footText = 'Melewati batas sebesar ' . rupiah(abs($diff));
                        } elseif ($rawPct >= 80) {
                            $statusClass = 'badge-warning';
                            $fillClass = 'fill-warning';
                            $statusText = "Mendekati Batas ({$displayPct}%)";
                            $footText = 'Sisa anggaran: ' . rupiah($diff);
                        } else {
                            $statusClass = 'badge-safe';
                            $fillClass = 'fill-safe';
                            $statusText = "Aman ({$displayPct}%)";
                            $footText = 'Sisa anggaran: ' . rupiah($diff);
                        }
                    ?>
                    <div class="budget-monitor-item">
                        <div class="budget-item-top">
                            <div class="budget-item-left">
                                <span class="budget-cat-name"><?= e($item['nama_kategori']) ?></span>
                                <span class="budget-badge <?= $statusClass ?>"><?= e($statusText) ?></span>
                            </div>

                            <div class="budget-item-right">
                                <span><?= e(rupiah($spent)) ?> / <?= e(rupiah($limit)) ?></span>
                                <form method="POST" action="budget.php?bulan=<?= e($selectedMonth) ?>" onsubmit="return confirm('Hapus budget kategori ini?');" style="display:inline;">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="action" value="delete_budget">
                                    <input type="hidden" name="bulan" value="<?= e($selectedMonth) ?>">
                                    <input type="hidden" name="id_budget" value="<?= (int) $item['id_budget'] ?>">
                                    <button type="submit" class="budget-delete-btn" title="Hapus Budget" aria-label="Hapus Budget">
                                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                            <polyline points="3 6 5 6 21 6"></polyline>
                                            <path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"></path>
                                            <path d="M10 11v6M14 11v6"></path>
                                        </svg>
                                    </button>
                                </form>
                            </div>
                        </div>

                        <div class="budget-bar-track">
                            <span class="budget-bar-fill <?= $fillClass ?>" style="width: <?= $barWidth ?>%"></span>
                        </div>

                        <div class="budget-item-foot"><?= e($footText) ?></div>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php else: ?>
                <div class="widget-empty">Belum ada budget kategori yang diatur. Tambahkan batas pengeluaran pada form di atas.</div>
                <?php endif; ?>
            </section>
        </main>
    </div>

    <script src="assets/js/script.js"></script>
    <script>
        // Otomatis isi input nominal jika kategori yang dipilih sudah punya budget
        const existingBudgets = <?= json_encode(array_column($budgets, 'jumlah_budget', 'id_kategori')) ?>;
        const kategoriSelect = document.getElementById('kategoriSelect');
        const batasInput = document.getElementById('batasInput');

        function syncExistingBudget() {
            const selectedCat = kategoriSelect.value;
            batasInput.value = existingBudgets[selectedCat] ? Math.round(existingBudgets[selectedCat]) : '';
        }

        if (kategoriSelect && batasInput) {
            kategoriSelect.addEventListener('change', syncExistingBudget);
            syncExistingBudget();
        }
    </script>
</body>
</html>