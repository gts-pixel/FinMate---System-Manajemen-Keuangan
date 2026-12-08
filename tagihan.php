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

$shortMonths = [
    1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun',
    'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des',
];

// Proses Tambah Tagihan, Tandai Sudah Dibayar, atau Hapus
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $autoRecord = !empty($_POST['auto_record']);

    if ($action === 'add_bill') {
        $namaTagihan = trim($_POST['nama_tagihan'] ?? '');
        $jumlah = (float) ($_POST['jumlah'] ?? 0);
        $jatuhTempo = trim($_POST['tanggal_jatuh_tempo'] ?? '');

        if ($namaTagihan !== '' && $jumlah > 0 && preg_match('/^\d{4}-\d{2}-\d{2}$/', $jatuhTempo)) {
            $stmt = $pdo->prepare(
                "INSERT INTO tagihan (id_user, nama_tagihan, jumlah, tanggal_jatuh_tempo, status)
                 VALUES (:user_id, :nama, :jumlah, :tempo, 'belum lunas')"
            );
            $stmt->execute([
                'user_id' => $userId,
                'nama' => $namaTagihan,
                'jumlah' => $jumlah,
                'tempo' => $jatuhTempo,
            ]);
            $_SESSION['bill_flash'] = 'Pengingat tagihan baru berhasil ditambahkan.';
        }
    } elseif ($action === 'mark_paid') {
        $billId = (int) ($_POST['id_tagihan'] ?? 0);
        if ($billId > 0) {
            $findStmt = $pdo->prepare(
                "SELECT id_tagihan, nama_tagihan, jumlah, status
                 FROM tagihan
                 WHERE id_tagihan = :id AND id_user = :user_id
                 LIMIT 1"
            );
            $findStmt->execute([
                'id' => $billId,
                'user_id' => $userId,
            ]);
            $billRow = $findStmt->fetch();

            if ($billRow && $billRow['status'] !== 'lunas') {
                $updStmt = $pdo->prepare(
                    "UPDATE tagihan SET status = 'lunas' WHERE id_tagihan = :id AND id_user = :user_id"
                );
                $updStmt->execute([
                    'id' => $billId,
                    'user_id' => $userId,
                ]);

                if ($autoRecord) {
                    $txStmt = $pdo->prepare(
                        "INSERT INTO transaksi (id_user, tanggal, deskripsi, jenis, nominal)
                         VALUES (:user_id, :tanggal, :deskripsi, 'pengeluaran', :nominal)"
                    );
                    $txStmt->execute([
                        'user_id' => $userId,
                        'tanggal' => date('Y-m-d'),
                        'deskripsi' => 'Pembayaran tagihan: ' . $billRow['nama_tagihan'],
                        'nominal' => (float) $billRow['jumlah'],
                    ]);
                    $_SESSION['bill_flash'] = 'Tagihan ditandai sudah dibayar dan dicatat ke riwayat transaksi.';
                } else {
                    $_SESSION['bill_flash'] = 'Tagihan berhasil ditandai sudah dibayar.';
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

$billStmt = $pdo->prepare(
    'SELECT id_tagihan, nama_tagihan, jumlah, tanggal_jatuh_tempo, status
     FROM tagihan
     WHERE id_user = :user_id
     ORDER BY CASE WHEN status = \'lunas\' THEN 1 ELSE 0 END ASC, tanggal_jatuh_tempo ASC, id_tagihan DESC'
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
                    <span>Kategori</span>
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

                <a href="tagihan.php" class="nav-item active">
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
            <div class="bills-top-bar">
                <div class="topbar-left">
                    <button type="button" class="menu-toggle" id="menuToggle" aria-label="Buka Menu">☰</button>
                    <div>
                        <h1 class="greeting">Pengingat Tagihan</h1>
                        <p class="budget-subtitle">Catat tagihan rutin, pantau jatuh tempo, dan tandai tagihan yang sudah dibayar.</p>
                    </div>
                </div>

                <label class="bills-auto-record">
                    <input type="checkbox" id="autoRecordToggle" checked>
                    <span>Otomatis catat ke Riwayat Transaksi saat dibayar</span>
                </label>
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
                    <input type="hidden" name="action" value="add_bill">

                    <div class="bills-field">
                        <label for="namaTagihan">Nama Tagihan</label>
                        <input type="text" id="namaTagihan" name="nama_tagihan" placeholder="Contoh: Tagihan WiFi Kos" required>
                    </div>

                    <div class="bills-field">
                        <label for="nominalTagihan">Nominal (Rp)</label>
                        <input type="number" id="nominalTagihan" name="jumlah" min="1" step="100" placeholder="150000" required>
                    </div>

                    <div class="bills-field">
                        <label for="jatuhTempo">Tanggal Jatuh Tempo</label>
                        <input type="date" id="jatuhTempo" name="tanggal_jatuh_tempo" value="<?= e(date('Y-m-d', strtotime('+7 days'))) ?>" required>
                    </div>

                    <button type="submit" class="bills-add-btn">+ Simpan Pengingat Tagihan</button>
                </form>
            </section>

            <!-- Tabel Daftar Tagihan -->
            <section class="bills-card">
                <div class="bills-table-wrap">
                    <table class="bills-table">
                        <thead>
                            <tr>
                                <th>Nama Tagihan</th>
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
                                    <td><?= e($bill['nama_tagihan']) ?></td>
                                    <td><?= e($dueDateStr) ?></td>
                                    <td class="<?= $statusClass ?>"><?= e($statusText) ?></td>
                                    <td class="num-col"><?= e(rupiah($bill['jumlah'])) ?></td>
                                    <td class="act-col">
                                        <div class="bill-actions-cell">
                                            <?php if (!$isPaid): ?>
                                            <form method="POST" action="tagihan.php" class="pay-bill-form" style="display:inline;">
                                                <input type="hidden" name="action" value="mark_paid">
                                                <input type="hidden" name="id_tagihan" value="<?= (int) $bill['id_tagihan'] ?>">
                                                <input type="hidden" name="auto_record" class="auto-record-field" value="1">
                                                <button type="submit" class="bill-paid-btn">
                                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5">
                                                        <polyline points="20 6 9 17 4 12"></polyline>
                                                    </svg>
                                                    <span>Sudah Dibayar</span>
                                                </button>
                                            </form>
                                            <?php endif; ?>

                                            <form method="POST" action="tagihan.php" onsubmit="return confirm('Hapus tagihan ini?');" style="display:inline;">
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
                                    <td colspan="5" style="text-align:center; padding:24px;">Belum ada pengingat tagihan.</td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </section>
        </main>
    </div>

    <script src="assets/js/script.js"></script>
    <script>
        const autoRecordToggle = document.getElementById('autoRecordToggle');
        const autoRecordFields = document.querySelectorAll('.auto-record-field');

        function syncAutoRecord() {
            const val = autoRecordToggle && autoRecordToggle.checked ? '1' : '0';
            autoRecordFields.forEach(input => {
                input.value = val;
            });
        }

        if (autoRecordToggle) {
            autoRecordToggle.addEventListener('change', syncAutoRecord);
            syncAutoRecord();
        }
    </script>
</body>
</html>