<?php
require_once __DIR__ . '/includes/csrf.php';

$isAjax = (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest')
    || (strpos($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json') !== false);

if (empty($_SESSION['user_id'])) {
    if ($isAjax) {
        header('Content-Type: application/json; charset=utf-8');
        http_response_code(401);
        echo json_encode(['success' => false, 'message' => 'Sesi login telah berakhir. Silakan login kembali.']);
        exit;
    }
    header('Location: pages/LoginPage.html');
    exit;
}

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/helpers.php';

$userId = (int) $_SESSION['user_id'];

function respondTransactionResult(bool $isAjax, bool $success, string $message, string $redirectUrl = 'transaksi.php'): void
{
    if ($isAjax) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => $success, 'message' => $message]);
        exit;
    }
    $_SESSION['tx_flash'] = [
        'type' => $success ? 'success' : 'error',
        'message' => $message,
    ];
    header('Location: ' . $redirectUrl);
    exit;
}

function isValidDateString(string $date): bool
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        return false;
    }
    $dt = DateTimeImmutable::createFromFormat('Y-m-d', $date);
    return $dt !== false && $dt->format('Y-m-d') === $date;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireValidCsrfRequest($isAjax);
    $action = $_POST['action'] ?? '';
    $returnQuery = trim((string) ($_POST['return_query'] ?? ''));
    $redirectTarget = 'transaksi.php' . ($returnQuery !== '' ? '?' . ltrim($returnQuery, '?') : '');

    if ($action === 'create' || $action === 'update') {
        $txId = (int) ($_POST['id_transaksi'] ?? 0);
        $jenis = trim((string) ($_POST['jenis'] ?? ''));
        $nominal = (float) ($_POST['nominal'] ?? 0);
        $tanggal = trim((string) ($_POST['tanggal'] ?? ''));
        $rawKategori = trim((string) ($_POST['id_kategori'] ?? ''));
        $deskripsi = mb_substr(trim((string) ($_POST['deskripsi'] ?? '')), 0, 255);

        if (!in_array($jenis, ['pemasukan', 'pengeluaran'], true)) {
            respondTransactionResult($isAjax, false, 'Jenis transaksi tidak valid.', $redirectTarget);
        }
        if ($nominal <= 0) {
            respondTransactionResult($isAjax, false, 'Nominal harus lebih dari 0.', $redirectTarget);
        }
        if (!isValidDateString($tanggal)) {
            respondTransactionResult($isAjax, false, 'Format tanggal tidak valid.', $redirectTarget);
        }

        $kategoriId = null;
        if ($rawKategori !== '') {
            $katCheck = $pdo->prepare('SELECT id_kategori FROM kategori WHERE id_kategori = :id_kat AND id_user = :user_id LIMIT 1');
            $katCheck->execute([
                'id_kat' => (int) $rawKategori,
                'user_id' => $userId,
            ]);
            $validKat = $katCheck->fetchColumn();
            if (!$validKat) {
                respondTransactionResult($isAjax, false, 'Kategori yang dipilih tidak ditemukan.', $redirectTarget);
            }
            $kategoriId = (int) $validKat;
        }

        try {
            if ($action === 'create') {
                $stmt = $pdo->prepare(
                    'INSERT INTO transaksi (id_user, id_kategori, tanggal, deskripsi, jenis, nominal)
                     VALUES (:user_id, :id_kategori, :tanggal, :deskripsi, :jenis, :nominal)'
                );
                $stmt->execute([
                    'user_id' => $userId,
                    'id_kategori' => $kategoriId,
                    'tanggal' => $tanggal,
                    'deskripsi' => $deskripsi !== '' ? $deskripsi : null,
                    'jenis' => $jenis,
                    'nominal' => $nominal,
                ]);
                respondTransactionResult($isAjax, true, 'Transaksi baru berhasil disimpan.', $redirectTarget);
            } else {
                if ($txId <= 0) {
                    respondTransactionResult($isAjax, false, 'ID transaksi tidak valid.', $redirectTarget);
                }
                $stmt = $pdo->prepare(
                    'UPDATE transaksi
                     SET id_kategori = :id_kategori, tanggal = :tanggal, deskripsi = :deskripsi, jenis = :jenis, nominal = :nominal
                     WHERE id_transaksi = :id_transaksi AND id_user = :user_id'
                );
                $stmt->execute([
                    'id_kategori' => $kategoriId,
                    'tanggal' => $tanggal,
                    'deskripsi' => $deskripsi !== '' ? $deskripsi : null,
                    'jenis' => $jenis,
                    'nominal' => $nominal,
                    'id_transaksi' => $txId,
                    'user_id' => $userId,
                ]);
                respondTransactionResult($isAjax, true, 'Transaksi berhasil diperbarui.', $redirectTarget);
            }
        } catch (Throwable $e) {
            error_log('Transaction save failed: ' . $e->getMessage());
            respondTransactionResult($isAjax, false, 'Terjadi kesalahan saat menyimpan transaksi.', $redirectTarget);
        }
    } elseif ($action === 'delete') {
        $txId = (int) ($_POST['id_transaksi'] ?? 0);
        if ($txId <= 0) {
            respondTransactionResult($isAjax, false, 'ID transaksi tidak valid.', $redirectTarget);
        }
        try {
            $delStmt = $pdo->prepare('DELETE FROM transaksi WHERE id_transaksi = :id_transaksi AND id_user = :user_id');
            $delStmt->execute([
                'id_transaksi' => $txId,
                'user_id' => $userId,
            ]);
            respondTransactionResult($isAjax, true, 'Transaksi berhasil dihapus.', $redirectTarget);
        } catch (Throwable $e) {
            error_log('Transaction delete failed: ' . $e->getMessage());
            respondTransactionResult($isAjax, false, 'Gagal menghapus transaksi.', $redirectTarget);
        }
    }

    respondTransactionResult($isAjax, false, 'Aksi tidak dikenali.', $redirectTarget);
}

$flash = $_SESSION['tx_flash'] ?? null;
unset($_SESSION['tx_flash']);

// Filter GET
$searchQuery = trim((string) ($_GET['q'] ?? ''));
$filterJenis = trim((string) ($_GET['jenis'] ?? ''));
if (!in_array($filterJenis, ['', 'pemasukan', 'pengeluaran'], true)) {
    $filterJenis = '';
}
$filterKategori = trim((string) ($_GET['kategori'] ?? ''));
$filterBulan = trim((string) ($_GET['bulan'] ?? ''));
if ($filterBulan !== '' && !preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $filterBulan)) {
    $filterBulan = '';
}

$currentQueryString = http_build_query(array_filter([
    'q' => $searchQuery,
    'jenis' => $filterJenis,
    'kategori' => $filterKategori,
    'bulan' => $filterBulan,
], static fn($v) => $v !== ''));

// Daftar kategori milik user
$catStmt = $pdo->prepare('SELECT id_kategori, nama_kategori FROM kategori WHERE id_user = :user_id ORDER BY nama_kategori ASC');
$catStmt->execute(['user_id' => $userId]);
$categories = $catStmt->fetchAll();

// Bangun query filter
$whereParts = ['t.id_user = :user_id'];
$params = ['user_id' => $userId];

if ($searchQuery !== '') {
    $whereParts[] = "(COALESCE(t.deskripsi, '') LIKE :search_desc OR COALESCE(k.nama_kategori, '') LIKE :search_cat)";
    $likeValue = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $searchQuery) . '%';
    $params['search_desc'] = $likeValue;
    $params['search_cat'] = $likeValue;
}

if ($filterJenis !== '') {
    $whereParts[] = 't.jenis = :jenis';
    $params['jenis'] = $filterJenis;
}

if ($filterKategori === 'none') {
    $whereParts[] = 't.id_kategori IS NULL';
} elseif ($filterKategori !== '' && ctype_digit($filterKategori) && (int) $filterKategori > 0) {
    $whereParts[] = 't.id_kategori = :id_kategori';
    $params['id_kategori'] = (int) $filterKategori;
}

if ($filterBulan !== '') {
    $monthStart = $filterBulan . '-01';
    $nextMonthStart = date('Y-m-d', strtotime('+1 month', strtotime($monthStart)));
    $whereParts[] = 't.tanggal >= :m_start AND t.tanggal < :m_next';
    $params['m_start'] = $monthStart;
    $params['m_next'] = $nextMonthStart;
}

$whereSql = implode(' AND ', $whereParts);

$txStmt = $pdo->prepare(
    "SELECT t.id_transaksi, t.id_kategori, t.tanggal, t.deskripsi, t.jenis, t.nominal,
            k.nama_kategori
     FROM transaksi t
     LEFT JOIN kategori k ON k.id_kategori = t.id_kategori AND k.id_user = t.id_user
     WHERE {$whereSql}
     ORDER BY t.tanggal DESC, t.id_transaksi DESC"
);
$txStmt->execute($params);
$transactions = $txStmt->fetchAll();

$filteredIncome = 0.0;
$filteredExpense = 0.0;
foreach ($transactions as $row) {
    if ($row['jenis'] === 'pemasukan') {
        $filteredIncome += (float) $row['nominal'];
    } else {
        $filteredExpense += (float) $row['nominal'];
    }
}

$shortMonths = [
    1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun',
    'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des',
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Riwayat Transaksi - FinMate</title>
    <link rel="stylesheet" href="assets/css/Style.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=Jaldi:wght@400;700&display=swap" rel="stylesheet">
</head>
<body>
    <div class="app-layout">
        <div class="sidebar-overlay" id="sidebarOverlay"></div>

        <!-- Sidebar Kiri -->
        <?php $activePage = 'transactions'; require __DIR__ . '/includes/sidebar.php'; ?>

        <main class="main-content">
            <header class="topbar">
                <div class="topbar-left">
                    <button type="button" class="menu-toggle" id="menuToggle" aria-label="Buka Menu">☰</button>
                    <div>
                        <h1 class="greeting">Riwayat &amp; Kelola Transaksi</h1>
                        <p class="budget-subtitle">Lihat seluruh pemasukan dan pengeluaran, cari, filter, tambah, ubah, atau hapus transaksi.</p>
                    </div>
                </div>

                <div class="topbar-actions">
                    <button type="button" class="add-tx-btn" id="openCreateTxBtn">
                        <svg width="22" height="22" viewBox="0 0 27 28" fill="none" xmlns="http://www.w3.org/2000/svg">
                            <path d="M13.5 5.83333V22.1667M5.625 14H21.375" stroke="#F3F3F3" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/>
                        </svg>
                        <span>Tambah Transaksi</span>
                    </button>
                </div>
            </header>

            <div class="tx-tabs">
                <a href="transaksi.php" class="tx-tab active">Riwayat Transaksi</a>
                <a href="transaksi_notifikasi.php" class="tx-tab">Catat dari Text Notifikasi</a>
            </div>

            <?php if (is_array($flash) && !empty($flash['message'])): ?>
            <div class="settings-alert <?= ($flash['type'] ?? '') === 'error' ? 'settings-alert-error' : 'settings-alert-success' ?>" role="alert">
                <?= e($flash['message']) ?>
            </div>
            <?php endif; ?>

            <!-- Ringkasan Sesuai Filter -->
            <section class="tx-summary-mini">
                <div class="stat-card">
                    <span class="stat-label">Pemasukan (Filter)</span>
                    <div class="stat-value text-income"><?= e(rupiah($filteredIncome)) ?></div>
                </div>
                <div class="stat-card">
                    <span class="stat-label">Pengeluaran (Filter)</span>
                    <div class="stat-value text-expense"><?= e(rupiah($filteredExpense)) ?></div>
                </div>
                <div class="stat-card">
                    <span class="stat-label">Jumlah Transaksi</span>
                    <div class="stat-value text-dark"><?= count($transactions) ?></div>
                </div>
            </section>

            <!-- Filter & Pencarian -->
            <section class="bills-card">
                <h2 class="bills-card-title">Filter &amp; Pencarian</h2>
                <form method="GET" action="transaksi.php" class="tx-filter-grid">
                    <div class="bills-field">
                        <label for="filterQ">Cari Deskripsi / Kategori</label>
                        <input type="text" id="filterQ" name="q" value="<?= e($searchQuery) ?>" placeholder="Contoh: kopi, gaji, listrik...">
                    </div>

                    <div class="bills-field">
                        <label for="filterJenis">Jenis</label>
                        <select id="filterJenis" name="jenis">
                            <option value="">Semua Jenis</option>
                            <option value="pemasukan" <?= $filterJenis === 'pemasukan' ? 'selected' : '' ?>>Pemasukan</option>
                            <option value="pengeluaran" <?= $filterJenis === 'pengeluaran' ? 'selected' : '' ?>>Pengeluaran</option>
                        </select>
                    </div>

                    <div class="bills-field">
                        <label for="filterKategori">Kategori</label>
                        <select id="filterKategori" name="kategori">
                            <option value="">Semua Kategori</option>
                            <option value="none" <?= $filterKategori === 'none' ? 'selected' : '' ?>>Tanpa kategori</option>
                            <?php foreach ($categories as $cat): ?>
                            <option value="<?= (int) $cat['id_kategori'] ?>" <?= $filterKategori === (string) $cat['id_kategori'] ? 'selected' : '' ?>>
                                <?= e($cat['nama_kategori']) ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="bills-field">
                        <label for="filterBulan">Bulan</label>
                        <input type="month" id="filterBulan" name="bulan" value="<?= e($filterBulan) ?>">
                    </div>

                    <div style="display:flex; gap:8px;">
                        <button type="submit" class="bills-add-btn">Terapkan</button>
                        <?php if ($currentQueryString !== ''): ?>
                        <a href="transaksi.php" class="parser-btn-secondary" style="height:46px; display:inline-flex; align-items:center; text-decoration:none;">Reset</a>
                        <?php endif; ?>
                    </div>
                </form>
            </section>

            <!-- Tabel Riwayat Transaksi -->
            <section class="bills-card">
                <div class="bills-table-wrap">
                    <table class="bills-table">
                        <thead>
                            <tr>
                                <th>Tanggal</th>
                                <th>Deskripsi</th>
                                <th>Kategori</th>
                                <th>Jenis</th>
                                <th class="num-col">Nominal</th>
                                <th class="act-col">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($transactions): ?>
                                <?php foreach ($transactions as $tx): ?>
                                <?php
                                    $isIncome = ($tx['jenis'] === 'pemasukan');
                                    $dateLabel = '-';
                                    if (!empty($tx['tanggal'])) {
                                        $ts = strtotime($tx['tanggal']);
                                        $dateLabel = date('j', $ts) . ' ' . $shortMonths[(int) date('n', $ts)] . ' ' . date('Y', $ts);
                                    }
                                ?>
                                <tr>
                                    <td><?= e($dateLabel) ?></td>
                                    <td><?= e($tx['deskripsi'] ?: ($tx['nama_kategori'] ?: 'Transaksi')) ?></td>
                                    <td><?= e($tx['nama_kategori'] ?: 'Tanpa kategori') ?></td>
                                    <td>
                                        <span class="tx-type-badge <?= $isIncome ? 'tx-badge-income' : 'tx-badge-expense' ?>">
                                            <?= $isIncome ? 'Pemasukan' : 'Pengeluaran' ?>
                                        </span>
                                    </td>
                                    <td class="num-col <?= $isIncome ? 'amount-income' : 'amount-expense' ?>">
                                        <?= $isIncome ? '+' : '−' ?><?= e(rupiah($tx['nominal'])) ?>
                                    </td>
                                    <td class="act-col">
                                        <div class="bill-actions-cell">
                                            <button
                                                type="button"
                                                class="tx-edit-btn"
                                                data-id="<?= (int) $tx['id_transaksi'] ?>"
                                                data-jenis="<?= e($tx['jenis']) ?>"
                                                data-nominal="<?= e((string) (float) $tx['nominal']) ?>"
                                                data-tanggal="<?= e($tx['tanggal']) ?>"
                                                data-kategori="<?= e((string) ($tx['id_kategori'] ?? '')) ?>"
                                                data-deskripsi="<?= e((string) ($tx['deskripsi'] ?? '')) ?>"
                                            >Edit</button>

                                            <form method="POST" action="transaksi.php" onsubmit="return confirm('Hapus transaksi ini?');" style="display:inline;">
    <?= csrfField() ?>
                                                <input type="hidden" name="action" value="delete">
                                                <input type="hidden" name="id_transaksi" value="<?= (int) $tx['id_transaksi'] ?>">
                                                <input type="hidden" name="return_query" value="<?= e($currentQueryString) ?>">
                                                <button type="submit" class="bill-del-btn" title="Hapus Transaksi" aria-label="Hapus Transaksi">
                                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                        <polyline points="3 6 5 6 21 6"></polyline>
                                                        <path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"></path>
                                                        <path d="M10 11v6M14 11v6"></path>
                                                    </svg>
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="6" style="text-align:center; padding:24px;">Belum ada transaksi yang sesuai.</td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </section>
        </main>
    </div>

    <!-- Modal Tambah / Edit Transaksi -->
    <div class="finmate-modal" id="txFormModal" role="dialog" aria-modal="true" aria-labelledby="txFormModalTitle">
        <div class="finmate-modal-dialog">
            <div class="finmate-modal-header">
                <h2 class="finmate-modal-title" id="txFormModalTitle">Tambah Transaksi</h2>
                <button type="button" class="finmate-modal-close" id="closeTxFormModal" aria-label="Tutup">&times;</button>
            </div>

            <form method="POST" action="transaksi.php" id="crudTxForm" class="parsed-form">
    <?= csrfField() ?>
                <input type="hidden" name="action" id="crudAction" value="create">
                <input type="hidden" name="id_transaksi" id="crudTxId" value="">
                <input type="hidden" name="return_query" value="<?= e($currentQueryString) ?>">

                <div class="parsed-field">
                    <label for="crudJenis">Jenis Transaksi</label>
                    <select id="crudJenis" name="jenis" required>
                        <option value="pengeluaran">Pengeluaran</option>
                        <option value="pemasukan">Pemasukan</option>
                    </select>
                </div>

                <div class="parsed-field">
                    <label for="crudNominal">Nominal (Rp)</label>
                    <input type="number" id="crudNominal" name="nominal" min="1" step="1" placeholder="Contoh: 50000" required>
                </div>

                <div class="parsed-field">
                    <label for="crudTanggal">Tanggal</label>
                    <input type="date" id="crudTanggal" name="tanggal" value="<?= e(date('Y-m-d')) ?>" required>
                </div>

                <div class="parsed-field">
                    <label for="crudKategori">Kategori</label>
                    <select id="crudKategori" name="id_kategori">
                        <option value="">Tanpa kategori</option>
                        <?php foreach ($categories as $cat): ?>
                        <option value="<?= (int) $cat['id_kategori'] ?>"><?= e($cat['nama_kategori']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="parsed-field">
                    <label for="crudDeskripsi">Deskripsi</label>
                    <input type="text" id="crudDeskripsi" name="deskripsi" maxlength="255" placeholder="Catatan singkat transaksi">
                </div>

                <div class="modal-actions">
                    <button type="button" class="parser-btn-secondary" id="cancelTxFormModal">Batal</button>
                    <button type="submit" class="parser-btn-primary" id="crudSubmitBtn">Simpan Transaksi</button>
                </div>
            </form>
        </div>
    </div>

    <script src="assets/js/script.js"></script>
    <script>
        const txFormModal = document.getElementById('txFormModal');
        const txFormModalTitle = document.getElementById('txFormModalTitle');
        const openCreateTxBtn = document.getElementById('openCreateTxBtn');
        const closeTxFormModal = document.getElementById('closeTxFormModal');
        const cancelTxFormModal = document.getElementById('cancelTxFormModal');

        const crudAction = document.getElementById('crudAction');
        const crudTxId = document.getElementById('crudTxId');
        const crudJenis = document.getElementById('crudJenis');
        const crudNominal = document.getElementById('crudNominal');
        const crudTanggal = document.getElementById('crudTanggal');
        const crudKategori = document.getElementById('crudKategori');
        const crudDeskripsi = document.getElementById('crudDeskripsi');
        const crudSubmitBtn = document.getElementById('crudSubmitBtn');

        function openCreateModal() {
            txFormModalTitle.textContent = 'Tambah Transaksi';
            crudAction.value = 'create';
            crudTxId.value = '';
            crudJenis.value = 'pengeluaran';
            crudNominal.value = '';
            crudTanggal.value = '<?= e(date('Y-m-d')) ?>';
            crudKategori.value = '';
            crudDeskripsi.value = '';
            crudSubmitBtn.textContent = 'Simpan Transaksi';
            txFormModal.classList.add('open');
            crudNominal.focus();
        }

        function openEditModal(btn) {
            txFormModalTitle.textContent = 'Edit Transaksi';
            crudAction.value = 'update';
            crudTxId.value = btn.dataset.id || '';
            crudJenis.value = btn.dataset.jenis || 'pengeluaran';
            crudNominal.value = btn.dataset.nominal ? Math.round(Number(btn.dataset.nominal)) : '';
            crudTanggal.value = btn.dataset.tanggal || '<?= e(date('Y-m-d')) ?>';
            crudKategori.value = btn.dataset.kategori || '';
            crudDeskripsi.value = btn.dataset.deskripsi || '';
            crudSubmitBtn.textContent = 'Perbarui Transaksi';
            txFormModal.classList.add('open');
            crudNominal.focus();
        }

        function closeCrudModal() {
            txFormModal.classList.remove('open');
        }

        if (openCreateTxBtn) openCreateTxBtn.addEventListener('click', openCreateModal);
        if (closeTxFormModal) closeTxFormModal.addEventListener('click', closeCrudModal);
        if (cancelTxFormModal) cancelTxFormModal.addEventListener('click', closeCrudModal);

        if (txFormModal) {
            txFormModal.addEventListener('click', (e) => {
                if (e.target === txFormModal) closeCrudModal();
            });
        }

        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') closeCrudModal();
        });

        document.querySelectorAll('.tx-edit-btn').forEach((btn) => {
            btn.addEventListener('click', () => openEditModal(btn));
        });
    </script>
</body>
</html>
