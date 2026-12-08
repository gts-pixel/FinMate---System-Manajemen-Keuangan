<?php
session_start();

if (empty($_SESSION['user_id'])) {
    header('Location: pages/LoginPage.html');
    exit;
}

require_once __DIR__ . '/config/db.php';

$userId = (int) $_SESSION['user_id'];
$flashMessage = '';

function e($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function rupiah($amount)
{
    return 'Rp ' . number_format((float) $amount, 0, ',', '.');
}

// Filter bulan (format YYYY-MM)
$selectedMonth = $_GET['bulan'] ?? date('Y-m');
if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $selectedMonth)) {
    $selectedMonth = date('Y-m');
}

// Proses Simpan / Update atau Hapus Budget
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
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
                'SELECT id_budget FROM budget WHERE id_user = :user_id AND id_kategori = :id_kategori LIMIT 1'
            );
            $checkStmt->execute([
                'user_id' => $userId,
                'id_kategori' => $kategoriId,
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
                $_SESSION['budget_flash'] = 'Budget kategori berhasil diperbarui.';
            } else {
                $insertStmt = $pdo->prepare(
                    'INSERT INTO budget (id_user, id_kategori, jumlah_budget) VALUES (:user_id, :id_kategori, :jumlah)'
                );
                $insertStmt->execute([
                    'user_id' => $userId,
                    'id_kategori' => $kategoriId,
                    'jumlah' => $jumlahBudget,
                ]);
                $_SESSION['budget_flash'] = 'Budget kategori berhasil disimpan.';
            }
        }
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
     WHERE b.id_user = :user_id
     GROUP BY b.id_budget, b.id_kategori, b.jumlah_budget, k.nama_kategori
     ORDER BY k.nama_kategori ASC"
);
$budgetStmt->execute([
    'month_start' => $monthStart,
    'next_month_start' => $nextMonthStart,
    'user_id' => $userId,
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
                        <path d="M9.91671 28.3333L2.83337 21.25L9.91671 14.1667L11.9 16.1854L8.25212 19.8333H18.4167V22.6667H8.25212L11.9 26.3146L9.91671 28.3333ZM24.0834 19.8333L22.1 17.8146L25.748 14.1667H15.5834V11.3333H25.748L22.1 7.68541L24.0834 5.66666L31.1667 12.75L24.0834 19.8333Z" fill="#F3F3F3"/>
                    </svg>
                    <span>Transaksi</span>
                </a>

                <a href="laporan.php" class="nav-item">
                    <svg width="24" height="24" viewBox="0 0 25 25" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <path d="M3.125 3.125H10.4167V10.4167H3.125V3.125ZM14.5833 3.125H21.875V10.4167H14.5833V3.125ZM14.5833 14.5833H21.875V21.875H14.5833V14.5833ZM3.125 14.5833H10.4167V21.875H3.125V14.5833Z" stroke="#F3F3F3" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                    <span>Laporan Grafik</span>
                </a>

                <a href="budget.php" class="nav-item active">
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

            <?php if ($flashMessage !== ''): ?>
            <div class="budget-alert-banner"><?= e($flashMessage) ?></div>
            <?php endif; ?>

            <!-- Form Atur / Perbarui Budget -->
            <section class="budget-card">
                <h2 class="budget-card-title">Atur atau Perbarui Budget (<?= e($selectedMonth) ?>)</h2>

                <form method="POST" action="budget.php?bulan=<?= e($selectedMonth) ?>" class="budget-form-grid">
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