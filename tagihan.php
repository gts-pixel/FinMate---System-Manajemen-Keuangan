<?php
require_once __DIR__ . '/includes/auth_guard.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/config/db.php';

$userId = (int) $_SESSION['user_id'];
$flashMessage = '';

function isValidBillDate(string $date): bool
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        return false;
    }
    $dt = DateTimeImmutable::createFromFormat('Y-m-d', $date);
    return $dt !== false && $dt->format('Y-m-d') === $date;
}

function addOneMonthSafe(string $date): string
{
    $dt = new DateTimeImmutable($date);
    $origDay = (int) $dt->format('d');
    $firstOfNextMonth = $dt->modify('first day of next month');
    $daysInNextMonth = (int) $firstOfNextMonth->format('t');
    $targetDay = min($origDay, $daysInNextMonth);
    return $firstOfNextMonth->setDate(
        (int) $firstOfNextMonth->format('Y'),
        (int) $firstOfNextMonth->format('m'),
        $targetDay
    )->format('Y-m-d');
}

function resolveUserCategoryId(PDO $pdo, int $userId, $rawCatId): ?int
{
    $trimmed = trim((string) $rawCatId);
    if ($trimmed === '' || !ctype_digit($trimmed) || (int) $trimmed <= 0) {
        return null;
    }
    $stmt = $pdo->prepare('SELECT id_kategori FROM kategori WHERE id_kategori = :id AND id_user = :user_id LIMIT 1');
    $stmt->execute(['id' => (int) $trimmed, 'user_id' => $userId]);
    $found = $stmt->fetchColumn();
    return $found ? (int) $found : null;
}

$shortMonths = [
    1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun',
    'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des',
];

// Proses Tambah Tagihan, Edit, Tandai Sudah Dibayar, atau Hapus
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireValidCsrfRequest();
    $action = $_POST['action'] ?? '';
    $autoRecord = !empty($_POST['auto_record']);

    if ($action === 'add_bill') {
        $namaTagihan = mb_substr(trim((string) ($_POST['nama_tagihan'] ?? '')), 0, 150);
        $jumlah = (float) ($_POST['jumlah'] ?? 0);
        $jatuhTempo = trim((string) ($_POST['tanggal_jatuh_tempo'] ?? ''));
        $kategoriId = resolveUserCategoryId($pdo, $userId, $_POST['id_kategori'] ?? '');
        $frekuensi = (($_POST['frekuensi'] ?? '') === 'bulanan') ? 'bulanan' : 'sekali';

        if ($namaTagihan !== '' && $jumlah > 0 && isValidBillDate($jatuhTempo)) {
            $stmt = $pdo->prepare(
                "INSERT INTO tagihan (id_user, id_kategori, nama_tagihan, jumlah, tanggal_jatuh_tempo, frekuensi, status)
                 VALUES (:user_id, :id_kategori, :nama, :jumlah, :tempo, :frekuensi, 'belum lunas')"
            );
            $stmt->execute([
                'user_id' => $userId,
                'id_kategori' => $kategoriId,
                'nama' => $namaTagihan,
                'jumlah' => $jumlah,
                'tempo' => $jatuhTempo,
                'frekuensi' => $frekuensi,
            ]);
            $_SESSION['bill_flash'] = 'Pengingat tagihan baru berhasil ditambahkan.';
        }
    } elseif ($action === 'edit_bill') {
        $billId = (int) ($_POST['id_tagihan'] ?? 0);
        $namaTagihan = mb_substr(trim((string) ($_POST['nama_tagihan'] ?? '')), 0, 150);
        $jumlah = (float) ($_POST['jumlah'] ?? 0);
        $jatuhTempo = trim((string) ($_POST['tanggal_jatuh_tempo'] ?? ''));
        $kategoriId = resolveUserCategoryId($pdo, $userId, $_POST['id_kategori'] ?? '');
        $frekuensi = (($_POST['frekuensi'] ?? '') === 'bulanan') ? 'bulanan' : 'sekali';
        $status = (($_POST['status'] ?? '') === 'lunas') ? 'lunas' : 'belum lunas';

        if ($billId > 0 && $namaTagihan !== '' && $jumlah > 0 && isValidBillDate($jatuhTempo)) {
            $updStmt = $pdo->prepare(
                'UPDATE tagihan
                 SET id_kategori = :id_kategori, nama_tagihan = :nama, jumlah = :jumlah,
                     tanggal_jatuh_tempo = :tempo, frekuensi = :frekuensi, status = :status
                 WHERE id_tagihan = :id AND id_user = :user_id'
            );
            $updStmt->execute([
                'id_kategori' => $kategoriId,
                'nama' => $namaTagihan,
                'jumlah' => $jumlah,
                'tempo' => $jatuhTempo,
                'frekuensi' => $frekuensi,
                'status' => $status,
                'id' => $billId,
                'user_id' => $userId,
            ]);
            $_SESSION['bill_flash'] = 'Tagihan berhasil diperbarui.';
        }
    } elseif ($action === 'mark_paid') {
        $billId = (int) ($_POST['id_tagihan'] ?? 0);
        $fallbackCatId = resolveUserCategoryId($pdo, $userId, $_POST['fallback_id_kategori'] ?? '');

        if ($billId > 0) {
            $findStmt = $pdo->prepare(
                "SELECT id_tagihan, id_kategori, nama_tagihan, jumlah, tanggal_jatuh_tempo, frekuensi, status
                 FROM tagihan
                 WHERE id_tagihan = :id AND id_user = :user_id
                 LIMIT 1"
            );
            $findStmt->execute([
                'id' => $billId,
                'user_id' => $userId,
            ]);
            $billRow = $findStmt->fetch();

            if ($billRow && $billRow['status'] !== 'lunas' && $autoRecord && $billRow['id_kategori'] === null && $fallbackCatId === null) {
                $_SESSION['bill_flash'] = 'Pilih kategori default untuk pencatatan transaksi otomatis, atau nonaktifkan opsi otomatis.';
            } elseif ($billRow && $billRow['status'] !== 'lunas') {
                $txCatId = $billRow['id_kategori'] !== null ? (int) $billRow['id_kategori'] : $fallbackCatId;
                $pdo->beginTransaction();
                try {
                    $updStmt = $pdo->prepare(
                        "UPDATE tagihan SET status = 'lunas' WHERE id_tagihan = :id AND id_user = :user_id"
                    );
                    $updStmt->execute([
                        'id' => $billId,
                        'user_id' => $userId,
                    ]);

                    $nextRecurringMsg = '';
                    if (($billRow['frekuensi'] ?? 'sekali') === 'bulanan' && !empty($billRow['tanggal_jatuh_tempo'])) {
                        $nextDueDate = addOneMonthSafe($billRow['tanggal_jatuh_tempo']);
                        $nextBillStmt = $pdo->prepare(
                            "INSERT INTO tagihan (id_user, id_kategori, nama_tagihan, jumlah, tanggal_jatuh_tempo, frekuensi, status)
                             VALUES (:user_id, :id_kategori, :nama, :jumlah, :tempo, 'bulanan', 'belum lunas')"
                        );
                        $nextBillStmt->execute([
                            'user_id' => $userId,
                            'id_kategori' => $billRow['id_kategori'] !== null ? (int) $billRow['id_kategori'] : null,
                            'nama' => $billRow['nama_tagihan'],
                            'jumlah' => (float) $billRow['jumlah'],
                            'tempo' => $nextDueDate,
                        ]);
                        $nextRecurringMsg = ' Tagihan bulan berikutnya otomatis dijadwalkan untuk ' . date('d/m/Y', strtotime($nextDueDate)) . '.';
                    }

                    if ($autoRecord) {
                        $txStmt = $pdo->prepare(
                            "INSERT INTO transaksi (id_user, id_kategori, tanggal, deskripsi, jenis, nominal)
                             VALUES (:user_id, :id_kategori, :tanggal, :deskripsi, 'pengeluaran', :nominal)"
                        );
                        $txStmt->execute([
                            'user_id' => $userId,
                            'id_kategori' => $txCatId,
                            'tanggal' => date('Y-m-d'),
                            'deskripsi' => 'Pembayaran tagihan: ' . $billRow['nama_tagihan'],
                            'nominal' => (float) $billRow['jumlah'],
                        ]);
                        $_SESSION['bill_flash'] = 'Tagihan ditandai sudah dibayar dan dicatat ke riwayat transaksi.' . $nextRecurringMsg;
                    } else {
                        $_SESSION['bill_flash'] = 'Tagihan berhasil ditandai sudah dibayar.' . $nextRecurringMsg;
                    }

                    $pdo->commit();
                } catch (Throwable $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    $_SESSION['bill_flash'] = 'Gagal memproses pembayaran tagihan.';
                }
            }
        }
    } elseif ($action === 'delete_bill') {
        $billId = (int) ($_POST['id_tagihan'] ?? 0);
        if ($billId > 0) {
            $delStmt = $pdo->prepare('DELETE FROM tagihan WHERE id_tagihan = :id AND id_user = :user_id');
            $delStmt->execute([
                'id' => $billId,
                'user_id' => $userId,
            ]);
            $_SESSION['bill_flash'] = 'Pengingat tagihan berhasil dihapus.';
        }
    }

    header('Location: tagihan.php');
    exit;
}

if (!empty($_SESSION['bill_flash'])) {
    $flashMessage = $_SESSION['bill_flash'];
    unset($_SESSION['bill_flash']);
}

$catStmt = $pdo->prepare('SELECT id_kategori, nama_kategori FROM kategori WHERE id_user = :user_id ORDER BY nama_kategori ASC');
$catStmt->execute(['user_id' => $userId]);
$categories = $catStmt->fetchAll();

$billStmt = $pdo->prepare(
    "SELECT t.id_tagihan, t.id_kategori, t.nama_tagihan, t.jumlah, t.tanggal_jatuh_tempo, t.frekuensi, t.status,
            k.nama_kategori
     FROM tagihan t
     LEFT JOIN kategori k ON k.id_kategori = t.id_kategori AND k.id_user = t.id_user
     WHERE t.id_user = :user_id
     ORDER BY CASE WHEN t.status = 'lunas' THEN 1 ELSE 0 END ASC, t.tanggal_jatuh_tempo ASC, t.id_tagihan DESC"
);
$billStmt->execute(['user_id' => $userId]);
$bills = $billStmt->fetchAll();

// Hitung tagihan yang jatuh tempo hari ini, lewat tempo, atau <= 3 hari lagi
$today = new DateTimeImmutable(date('Y-m-d'));
$urgentCount = 0;
foreach ($bills as $b) {
    if ($b['status'] !== 'lunas' && !empty($b['tanggal_jatuh_tempo'])) {
        $due = new DateTimeImmutable($b['tanggal_jatuh_tempo']);
        $diffDays = (int) $today->diff($due)->format('%r%a');
        if ($diffDays <= 3) {
            $urgentCount++;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pengingat Tagihan - FinMate</title>
    <link rel="stylesheet" href="assets/css/Style.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=Jaldi:wght@400;700&display=swap" rel="stylesheet">
</head>
<body>
    <div class="app-layout">
        <div class="sidebar-overlay" id="sidebarOverlay"></div>

        <!-- Sidebar Kiri -->
        <?php $activePage = 'bills'; require __DIR__ . '/includes/sidebar.php'; ?>

        <!-- Konten Utama -->
        <main class="main-content">
            <div class="bills-top-bar">
                <div class="topbar-left">
                    <button type="button" class="menu-toggle" id="menuToggle" aria-label="Buka Menu">☰</button>
                    <div>
                        <h1 class="greeting">Pengingat Tagihan</h1>
                        <p class="budget-subtitle">Catat tagihan rutin, pantau jatuh tempo, dan tandai tagihan yang sudah dibayar.</p>
                    </div>
                </div>

                <div style="display:flex; flex-wrap:wrap; align-items:center; gap:12px;">
                    <label class="bills-auto-record">
                        <input type="checkbox" id="autoRecordToggle" checked>
                        <span>Otomatis catat ke Riwayat Transaksi saat dibayar</span>
                    </label>
                    <select id="fallbackCatSelect" aria-label="Kategori default saat catat otomatis" style="height:38px; padding:0 10px; border-radius:8px; border:1px solid #A3A3A3;">
                        <option value="">Kategori default (jika tagihan tanpa kategori)</option>
                        <?php foreach ($categories as $cat): ?>
                        <option value="<?= (int) $cat['id_kategori'] ?>"><?= e($cat['nama_kategori']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <?php if ($flashMessage !== ''): ?>
            <div class="budget-alert-banner"><?= e($flashMessage) ?></div>
            <?php endif; ?>

            <?php if ($urgentCount > 0): ?>
            <div class="bills-warning-banner" role="alert">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"></path>
                    <path d="M13.73 21a2 2 0 0 1-3.46 0"></path>
                </svg>
                <span>Ada <strong><?= $urgentCount ?></strong> tagihan yang mendekati atau melewati tanggal jatuh tempo. Segera lakukan pembayaran dan tandai Sudah Dibayar.</span>
            </div>
            <?php endif; ?>

            <!-- Form Tambah Pengingat Tagihan Baru -->
            <section class="bills-card">
                <h2 class="bills-card-title">Tambah Pengingat Tagihan Baru</h2>
                <form method="POST" action="tagihan.php" class="bills-form-grid">
    <?= csrfField() ?>
                    <input type="hidden" name="action" value="add_bill">

                    <div class="bills-field">
                        <label for="namaTagihan">Nama Tagihan</label>
                        <input type="text" id="namaTagihan" name="nama_tagihan" maxlength="150" placeholder="Contoh: Tagihan WiFi Kos" required>
                    </div>

                    <div class="bills-field">
                        <label for="nominalTagihan">Nominal (Rp)</label>
                        <input type="number" id="nominalTagihan" name="jumlah" min="1" step="100" placeholder="150000" required>
                    </div>

                    <div class="bills-field">
                        <label for="jatuhTempo">Tanggal Jatuh Tempo</label>
                        <input type="date" id="jatuhTempo" name="tanggal_jatuh_tempo" value="<?= e(date('Y-m-d', strtotime('+7 days'))) ?>" required>
                    </div>

                    <div class="bills-field">
                        <label for="kategoriTagihan">Kategori</label>
                        <select id="kategoriTagihan" name="id_kategori">
                            <option value="">Tanpa kategori</option>
                            <?php foreach ($categories as $cat): ?>
                            <option value="<?= (int) $cat['id_kategori'] ?>"><?= e($cat['nama_kategori']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="bills-form-actions">
                        <label class="bills-auto-record">
                            <input type="checkbox" name="frekuensi" value="bulanan">
                            <span>Tagihan berulang setiap bulan (otomatis buat tagihan bulan berikutnya saat lunas)</span>
                        </label>

                        <button type="submit" class="bills-add-btn">+ Simpan Pengingat Tagihan</button>
                    </div>
                </form>
            </section>

            <!-- Tabel Daftar Tagihan -->
            <section class="bills-card">
                <div class="bills-table-wrap">
                    <table class="bills-table">
                        <thead>
                            <tr>
                                <th>Nama Tagihan</th>
                                <th>Kategori</th>
                                <th>Jatuh Tempo</th>
                                <th>Status Pembayaran</th>
                                <th class="num-col">Nominal</th>
                                <th class="act-col">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($bills): ?>
                                <?php foreach ($bills as $bill): ?>
                                <?php
                                    $isPaid = ($bill['status'] === 'lunas');
                                    $isRecurring = (($bill['frekuensi'] ?? 'sekali') === 'bulanan');
                                    $dueDateStr = '-';
                                    $statusText = 'Belum lunas';
                                    $statusClass = 'bill-status-normal';

                                    if (!empty($bill['tanggal_jatuh_tempo'])) {
                                        $dueObj = new DateTimeImmutable($bill['tanggal_jatuh_tempo']);
                                        $dueDateStr = $dueObj->format('j') . ' ' . $shortMonths[(int) $dueObj->format('n')] . ' ' . $dueObj->format('Y');

                                        if ($isPaid) {
                                            $statusText = 'Sudah Dibayar';
                                            $statusClass = 'bill-status-paid';
                                        } else {
                                            $diffDays = (int) $today->diff($dueObj)->format('%r%a');
                                            if ($diffDays < 0) {
                                                $statusText = 'Terlewat ' . abs($diffDays) . ' hari';
                                                $statusClass = 'bill-status-overdue';
                                            } elseif ($diffDays === 0) {
                                                $statusText = 'Jatuh Tempo Hari Ini';
                                                $statusClass = 'bill-status-today';
                                            } elseif ($diffDays <= 3) {
                                                $statusText = "Jatuh tempo {$diffDays} hari lagi";
                                                $statusClass = 'bill-status-soon';
                                            } else {
                                                $statusText = "{$diffDays} hari lagi";
                                                $statusClass = 'bill-status-normal';
                                            }
                                        }
                                    } elseif ($isPaid) {
                                        $statusText = 'Sudah Dibayar';
                                        $statusClass = 'bill-status-paid';
                                    }
                                ?>
                                <tr>
                                    <td>
                                        <?= e($bill['nama_tagihan']) ?>
                                        <?php if ($isRecurring): ?>
                                        <span class="bill-freq-badge">Bulanan</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><?= e($bill['nama_kategori'] ?: 'Tanpa kategori') ?></td>
                                    <td><?= e($dueDateStr) ?></td>
                                    <td class="<?= $statusClass ?>"><?= e($statusText) ?></td>
                                    <td class="num-col"><?= e(rupiah($bill['jumlah'])) ?></td>
                                    <td class="act-col">
                                        <div class="bill-actions-cell">
                                            <?php if (!$isPaid): ?>
                                            <form method="POST" action="tagihan.php" class="pay-bill-form" style="display:inline;">
    <?= csrfField() ?>
                                                <input type="hidden" name="action" value="mark_paid">
                                                <input type="hidden" name="id_tagihan" value="<?= (int) $bill['id_tagihan'] ?>">
                                                <input type="hidden" name="auto_record" class="auto-record-field" value="1">
                                                <input type="hidden" name="fallback_id_kategori" class="fallback-cat-field" value="">
                                                <button type="submit" class="bill-paid-btn">
                                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5">
                                                        <polyline points="20 6 9 17 4 12"></polyline>
                                                    </svg>
                                                    <span>Sudah Dibayar</span>
                                                </button>
                                            </form>
                                            <?php endif; ?>

                                            <button
                                                type="button"
                                                class="tx-edit-btn bill-edit-btn"
                                                data-id="<?= (int) $bill['id_tagihan'] ?>"
                                                data-nama="<?= e($bill['nama_tagihan']) ?>"
                                                data-jumlah="<?= e((string) (float) $bill['jumlah']) ?>"
                                                data-tempo="<?= e((string) $bill['tanggal_jatuh_tempo']) ?>"
                                                data-kategori="<?= e((string) ($bill['id_kategori'] ?? '')) ?>"
                                                data-frekuensi="<?= e($bill['frekuensi'] ?? 'sekali') ?>"
                                                data-status="<?= e($bill['status']) ?>"
                                            >Edit</button>

                                            <form method="POST" action="tagihan.php" onsubmit="return confirm('Hapus tagihan ini?');" style="display:inline;">
    <?= csrfField() ?>
                                                <input type="hidden" name="action" value="delete_bill">
                                                <input type="hidden" name="id_tagihan" value="<?= (int) $bill['id_tagihan'] ?>">
                                                <button type="submit" class="bill-del-btn" title="Hapus Tagihan" aria-label="Hapus Tagihan">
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
                                    <td colspan="6" style="text-align:center; padding:24px;">Belum ada pengingat tagihan.</td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </section>
        </main>
    </div>

    <!-- Modal Edit Tagihan -->
    <div class="finmate-modal" id="editBillModal" role="dialog" aria-modal="true" aria-labelledby="editBillTitle">
        <div class="finmate-modal-dialog">
            <div class="finmate-modal-header">
                <h2 class="finmate-modal-title" id="editBillTitle">Edit Tagihan</h2>
                <button type="button" class="finmate-modal-close" id="closeEditBillModal" aria-label="Tutup">&times;</button>
            </div>

            <form method="POST" action="tagihan.php" class="parsed-form">
    <?= csrfField() ?>
                <input type="hidden" name="action" value="edit_bill">
                <input type="hidden" name="id_tagihan" id="editBillId" value="">

                <div class="parsed-field">
                    <label for="editBillNama">Nama Tagihan</label>
                    <input type="text" id="editBillNama" name="nama_tagihan" maxlength="150" required>
                </div>

                <div class="parsed-field">
                    <label for="editBillJumlah">Nominal (Rp)</label>
                    <input type="number" id="editBillJumlah" name="jumlah" min="1" step="100" required>
                </div>

                <div class="parsed-field">
                    <label for="editBillTempo">Tanggal Jatuh Tempo</label>
                    <input type="date" id="editBillTempo" name="tanggal_jatuh_tempo" required>
                </div>

                <div class="parsed-field">
                    <label for="editBillKategori">Kategori</label>
                    <select id="editBillKategori" name="id_kategori">
                        <option value="">Tanpa kategori</option>
                        <?php foreach ($categories as $cat): ?>
                        <option value="<?= (int) $cat['id_kategori'] ?>"><?= e($cat['nama_kategori']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="parsed-field">
                    <label for="editBillFrekuensi">Frekuensi</label>
                    <select id="editBillFrekuensi" name="frekuensi">
                        <option value="sekali">Sekali</option>
                        <option value="bulanan">Berulang Bulanan</option>
                    </select>
                </div>

                <div class="parsed-field">
                    <label for="editBillStatus">Status</label>
                    <select id="editBillStatus" name="status">
                        <option value="belum lunas">Belum Lunas</option>
                        <option value="lunas">Sudah Dibayar</option>
                    </select>
                </div>

                <div class="modal-actions">
                    <button type="button" class="parser-btn-secondary" id="cancelEditBillModal">Batal</button>
                    <button type="submit" class="parser-btn-primary">Simpan Perubahan</button>
                </div>
            </form>
        </div>
    </div>

    <script src="assets/js/script.js"></script>
    <script>
        const autoRecordToggle = document.getElementById('autoRecordToggle');
        const autoRecordFields = document.querySelectorAll('.auto-record-field');
        const fallbackCatSelect = document.getElementById('fallbackCatSelect');
        const fallbackCatFields = document.querySelectorAll('.fallback-cat-field');

        function syncAutoRecord() {
            const val = autoRecordToggle && autoRecordToggle.checked ? '1' : '0';
            autoRecordFields.forEach(input => {
                input.value = val;
            });
            if (autoRecordToggle) {
                localStorage.setItem('finmate_bill_auto_record', val);
            }
        }

        function syncFallbackCategory() {
            const catVal = fallbackCatSelect ? fallbackCatSelect.value : '';
            fallbackCatFields.forEach(input => {
                input.value = catVal;
            });
        }

        if (autoRecordToggle) {
            const savedAuto = localStorage.getItem('finmate_bill_auto_record');
            if (savedAuto === '0') {
                autoRecordToggle.checked = false;
            }
            autoRecordToggle.addEventListener('change', syncAutoRecord);
            syncAutoRecord();
        }

        if (fallbackCatSelect) {
            fallbackCatSelect.addEventListener('change', syncFallbackCategory);
            syncFallbackCategory();
        }

        // Modal Edit Tagihan
        const editBillModal = document.getElementById('editBillModal');
        const editBillId = document.getElementById('editBillId');
        const editBillNama = document.getElementById('editBillNama');
        const editBillJumlah = document.getElementById('editBillJumlah');
        const editBillTempo = document.getElementById('editBillTempo');
        const editBillKategori = document.getElementById('editBillKategori');
        const editBillFrekuensi = document.getElementById('editBillFrekuensi');
        const editBillStatus = document.getElementById('editBillStatus');
        const closeEditBillModal = document.getElementById('closeEditBillModal');
        const cancelEditBillModal = document.getElementById('cancelEditBillModal');

        function closeBillModal() {
            editBillModal.classList.remove('open');
        }

        document.querySelectorAll('.bill-edit-btn').forEach((btn) => {
            btn.addEventListener('click', () => {
                editBillId.value = btn.dataset.id || '';
                editBillNama.value = btn.dataset.nama || '';
                editBillJumlah.value = btn.dataset.jumlah ? Math.round(Number(btn.dataset.jumlah)) : '';
                editBillTempo.value = btn.dataset.tempo || '';
                editBillKategori.value = btn.dataset.kategori || '';
                editBillFrekuensi.value = btn.dataset.frekuensi || 'sekali';
                editBillStatus.value = btn.dataset.status || 'belum lunas';
                editBillModal.classList.add('open');
                editBillNama.focus();
            });
        });

        if (closeEditBillModal) closeEditBillModal.addEventListener('click', closeBillModal);
        if (cancelEditBillModal) cancelEditBillModal.addEventListener('click', closeBillModal);
        if (editBillModal) {
            editBillModal.addEventListener('click', (e) => {
                if (e.target === editBillModal) closeBillModal();
            });
        }
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') closeBillModal();
        });
    </script>
</body>
</html>
