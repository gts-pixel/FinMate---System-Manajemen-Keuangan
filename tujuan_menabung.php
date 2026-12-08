<?php
require_once __DIR__ . '/includes/auth_guard.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/config/db.php';

$userId = (int) $_SESSION['user_id'];

function isValidGoalDate(string $date): bool
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        return false;
    }
    $dt = DateTimeImmutable::createFromFormat('Y-m-d', $date);
    return $dt !== false && $dt->format('Y-m-d') === $date;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireValidCsrfRequest();
    $action = $_POST['action'] ?? '';

    if ($action === 'create_goal') {
        $namaTarget = mb_substr(trim((string) ($_POST['nama_target'] ?? '')), 0, 150);
        $jumlahTarget = (float) ($_POST['jumlah_target'] ?? 0);
        $terkumpul = max(0, (float) ($_POST['terkumpul'] ?? 0));
        $batasWaktu = trim((string) ($_POST['batas_waktu'] ?? ''));

        if ($namaTarget === '' || $jumlahTarget <= 0 || !isValidGoalDate($batasWaktu)) {
            $_SESSION['goal_flash'] = ['type' => 'error', 'message' => 'Nama target, nominal target (> 0), dan batas waktu yang valid wajib diisi.'];
        } else {
            $stmt = $pdo->prepare(
                'INSERT INTO tujuan_menabung (id_user, nama_target, jumlah_target, terkumpul, batas_waktu)
                 VALUES (:user_id, :nama_target, :jumlah_target, :terkumpul, :batas_waktu)'
            );
            $stmt->execute([
                'user_id' => $userId,
                'nama_target' => $namaTarget,
                'jumlah_target' => $jumlahTarget,
                'terkumpul' => $terkumpul,
                'batas_waktu' => $batasWaktu,
            ]);
            $_SESSION['goal_flash'] = ['type' => 'success', 'message' => 'Target menabung baru berhasil ditambahkan.'];
        }
    } elseif ($action === 'add_deposit') {
        $goalId = (int) ($_POST['id_tujuan'] ?? 0);
        $depositAmount = (float) ($_POST['jumlah_setoran'] ?? 0);
        $recordTx = !empty($_POST['record_tx']);

        if ($goalId <= 0 || $depositAmount <= 0) {
            $_SESSION['goal_flash'] = ['type' => 'error', 'message' => 'Nominal setoran harus lebih dari 0.'];
        } else {
            $findStmt = $pdo->prepare(
                'SELECT id_tujuan, nama_target FROM tujuan_menabung WHERE id_tujuan = :id AND id_user = :user_id LIMIT 1'
            );
            $findStmt->execute(['id' => $goalId, 'user_id' => $userId]);
            $goalRow = $findStmt->fetch();

            if (!$goalRow) {
                $_SESSION['goal_flash'] = ['type' => 'error', 'message' => 'Target menabung tidak ditemukan.'];
            } else {
                $pdo->beginTransaction();
                try {
                    $updStmt = $pdo->prepare(
                        'UPDATE tujuan_menabung SET terkumpul = terkumpul + :amount WHERE id_tujuan = :id AND id_user = :user_id'
                    );
                    $updStmt->execute([
                        'amount' => $depositAmount,
                        'id' => $goalId,
                        'user_id' => $userId,
                    ]);

                    if ($recordTx) {
                        $txStmt = $pdo->prepare(
                            "INSERT INTO transaksi (id_user, tanggal, deskripsi, jenis, nominal)
                             VALUES (:user_id, :tanggal, :deskripsi, 'pengeluaran', :nominal)"
                        );
                        $txStmt->execute([
                            'user_id' => $userId,
                            'tanggal' => date('Y-m-d'),
                            'deskripsi' => 'Setoran tabungan: ' . $goalRow['nama_target'],
                            'nominal' => $depositAmount,
                        ]);
                    }

                    $pdo->commit();
                    $_SESSION['goal_flash'] = [
                        'type' => 'success',
                        'message' => $recordTx
                            ? 'Dana tabungan ditambahkan dan dicatat ke riwayat transaksi.'
                            : 'Dana tabungan berhasil ditambahkan.',
                    ];
                } catch (Throwable $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    $_SESSION['goal_flash'] = ['type' => 'error', 'message' => 'Gagal menambahkan dana tabungan.'];
                }
            }
        }
    } elseif ($action === 'update_goal') {
        $goalId = (int) ($_POST['id_tujuan'] ?? 0);
        $namaTarget = mb_substr(trim((string) ($_POST['nama_target'] ?? '')), 0, 150);
        $jumlahTarget = (float) ($_POST['jumlah_target'] ?? 0);
        $terkumpul = max(0, (float) ($_POST['terkumpul'] ?? 0));
        $batasWaktu = trim((string) ($_POST['batas_waktu'] ?? ''));

        if ($goalId <= 0 || $namaTarget === '' || $jumlahTarget <= 0 || !isValidGoalDate($batasWaktu)) {
            $_SESSION['goal_flash'] = ['type' => 'error', 'message' => 'Data pembaruan target menabung tidak valid.'];
        } else {
            $updStmt = $pdo->prepare(
                'UPDATE tujuan_menabung
                 SET nama_target = :nama_target, jumlah_target = :jumlah_target, terkumpul = :terkumpul, batas_waktu = :batas_waktu
                 WHERE id_tujuan = :id AND id_user = :user_id'
            );
            $updStmt->execute([
                'nama_target' => $namaTarget,
                'jumlah_target' => $jumlahTarget,
                'terkumpul' => $terkumpul,
                'batas_waktu' => $batasWaktu,
                'id' => $goalId,
                'user_id' => $userId,
            ]);
            $_SESSION['goal_flash'] = ['type' => 'success', 'message' => 'Target menabung berhasil diperbarui.'];
        }
    } elseif ($action === 'delete_goal') {
        $goalId = (int) ($_POST['id_tujuan'] ?? 0);
        if ($goalId > 0) {
            $delStmt = $pdo->prepare('DELETE FROM tujuan_menabung WHERE id_tujuan = :id AND id_user = :user_id');
            $delStmt->execute(['id' => $goalId, 'user_id' => $userId]);
            $_SESSION['goal_flash'] = ['type' => 'success', 'message' => 'Target menabung berhasil dihapus.'];
        }
    }

    header('Location: tujuan_menabung.php');
    exit;
}

$flash = $_SESSION['goal_flash'] ?? null;
unset($_SESSION['goal_flash']);

$goalStmt = $pdo->prepare(
    "SELECT id_tujuan, nama_target AS goal_name, jumlah_target AS target_amount,
            terkumpul AS saved_amount, batas_waktu AS deadline
     FROM tujuan_menabung
     WHERE id_user = :user_id
     ORDER BY batas_waktu ASC, id_tujuan DESC"
);
$goalStmt->execute(['user_id' => $userId]);
$goals = $goalStmt->fetchAll();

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
    <title>Tujuan Menabung - FinMate</title>
    <link rel="stylesheet" href="assets/css/Style.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=Jaldi:wght@400;700&display=swap" rel="stylesheet">
</head>
<body>
    <div class="app-layout">
        <div class="sidebar-overlay" id="sidebarOverlay"></div>

        <?php $activePage = 'goals'; require __DIR__ . '/includes/sidebar.php'; ?>

        <main class="main-content">
            <header class="topbar">
                <div class="topbar-left">
                    <button type="button" class="menu-toggle" id="menuToggle" aria-label="Buka Menu">☰</button>
                    <h1 class="greeting">Tujuan Menabung</h1>
                </div>

                <div class="topbar-actions">
                    <button type="button" class="add-tx-btn" id="focusGoalBtn">
                        <svg width="22" height="22" viewBox="0 0 27 28" fill="none" xmlns="http://www.w3.org/2000/svg">
                            <path d="M13.5 5.83334V22.1667M5.625 14H21.375" stroke="#F3F3F3" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/>
                        </svg>
                        <span>Buat Target Menabung Baru</span>
                    </button>
                </div>
            </header>

            <?php if (is_array($flash) && !empty($flash['message'])): ?>
            <div class="settings-alert <?= ($flash['type'] ?? '') === 'error' ? 'settings-alert-error' : 'settings-alert-success' ?>" role="alert">
                <?= e($flash['message']) ?>
            </div>
            <?php endif; ?>

            <!-- Form Buat Target Menabung Baru -->
            <section class="savings-form-card">
                <h2 class="savings-form-title">Buat Target Menabung Baru</h2>
                <form id="goalForm" method="POST" action="tujuan_menabung.php" class="savings-form-grid">
    <?= csrfField() ?>
                    <input type="hidden" name="action" value="create_goal">

                    <div class="savings-field">
                        <label for="goalName">Nama Target</label>
                        <input type="text" id="goalName" name="nama_target" maxlength="150" placeholder="Beli Laptop" required>
                    </div>

                    <div class="savings-field">
                        <label for="targetAmount">Jumlah Target (Rp)</label>
                        <input type="number" id="targetAmount" name="jumlah_target" min="1" step="1000" placeholder="8000000" required>
                    </div>

                    <div class="savings-field">
                        <label for="deadline">Batas Waktu</label>
                        <input type="date" id="deadline" name="batas_waktu" value="<?= e(date('Y-m-d', strtotime('+3 months'))) ?>" required>
                    </div>

                    <button type="submit" class="savings-submit-btn">Simpan Target</button>
                </form>
            </section>

            <!-- Daftar Target Menabung -->
            <section class="savings-cards-grid" id="goalsGrid">
                <?php if ($goals): ?>
                    <?php foreach ($goals as $goal): ?>
                    <?php
                        $target = (float) $goal['target_amount'];
                        $saved = (float) $goal['saved_amount'];
                        $percent = $target > 0 ? min(100, (int) round($saved / $target * 100)) : 0;
                        $deadlineLabel = '-';
                        if (!empty($goal['deadline'])) {
                            $ts = strtotime($goal['deadline']);
                            $deadlineLabel = date('j', $ts) . ' ' . $shortMonths[(int) date('n', $ts)] . ' ' . date('Y', $ts);
                        }
                    ?>
                    <article class="saving-goal-card">
                        <div>
                            <h3 class="saving-goal-name"><?= e($goal['goal_name']) ?></h3>
                            <p class="saving-goal-meta">
                                Tenggat: <?= e($deadlineLabel) ?>
                                <?= $saved >= $target && $target > 0 ? ' · Tercapai!' : '' ?>
                            </p>
                        </div>

                        <div>
                            <div class="saving-goal-amounts">
                                <span><?= e(rupiah($saved)) ?></span>
                                <span><?= e(rupiah($target)) ?> (<?= $percent ?>%)</span>
                            </div>
                            <div class="saving-progress-track">
                                <span class="saving-progress-fill" style="width: <?= $percent ?>%"></span>
                            </div>
                        </div>

                        <div class="goal-card-actions">
                            <button
                                type="button"
                                class="goal-deposit-btn"
                                data-id="<?= (int) $goal['id_tujuan'] ?>"
                                data-name="<?= e($goal['goal_name']) ?>"
                            >+ Tambah Dana</button>

                            <div class="goal-card-actions-right">
                                <button
                                    type="button"
                                    class="tx-edit-btn goal-edit-btn"
                                    data-id="<?= (int) $goal['id_tujuan'] ?>"
                                    data-name="<?= e($goal['goal_name']) ?>"
                                    data-target="<?= e((string) (float) $goal['target_amount']) ?>"
                                    data-saved="<?= e((string) (float) $goal['saved_amount']) ?>"
                                    data-deadline="<?= e((string) ($goal['deadline'] ?? '')) ?>"
                                >Edit</button>

                                <form method="POST" action="tujuan_menabung.php" onsubmit="return confirm('Hapus target menabung ini?');" style="display:inline;">
    <?= csrfField() ?>
                                    <input type="hidden" name="action" value="delete_goal">
                                    <input type="hidden" name="id_tujuan" value="<?= (int) $goal['id_tujuan'] ?>">
                                    <button type="submit" class="bill-del-btn" title="Hapus Target" aria-label="Hapus Target">
                                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                            <polyline points="3 6 5 6 21 6"></polyline>
                                            <path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"></path>
                                            <path d="M10 11v6M14 11v6"></path>
                                        </svg>
                                    </button>
                                </form>
                            </div>
                        </div>
                    </article>
                    <?php endforeach; ?>
                <?php else: ?>
                    <article class="saving-goal-card">
                        <div>
                            <h3 class="saving-goal-name">Belum ada target menabung</h3>
                            <p class="saving-goal-meta">Isi form di atas untuk menambahkan target baru.</p>
                        </div>
                    </article>
                <?php endif; ?>
            </section>
        </main>
    </div>

    <!-- Modal Tambah Dana Tabungan -->
    <div class="finmate-modal" id="depositModal" role="dialog" aria-modal="true" aria-labelledby="depositModalTitle">
        <div class="finmate-modal-dialog">
            <div class="finmate-modal-header">
                <h2 class="finmate-modal-title" id="depositModalTitle">Tambah Dana Tabungan</h2>
                <button type="button" class="finmate-modal-close" id="closeDepositModal" aria-label="Tutup">&times;</button>
            </div>

            <form method="POST" action="tujuan_menabung.php" class="parsed-form">
    <?= csrfField() ?>
                <input type="hidden" name="action" value="add_deposit">
                <input type="hidden" name="id_tujuan" id="depositGoalId" value="">

                <p class="settings-desc" id="depositGoalLabel" style="margin-bottom: 4px;"></p>

                <div class="parsed-field">
                    <label for="depositAmount">Nominal Setoran (Rp)</label>
                    <input type="number" id="depositAmount" name="jumlah_setoran" min="1" step="1000" placeholder="Contoh: 250000" required>
                </div>

                <label class="bills-auto-record">
                    <input type="checkbox" name="record_tx" value="1">
                    <span>Catat juga sebagai pengeluaran di Riwayat Transaksi</span>
                </label>

                <div class="modal-actions">
                    <button type="button" class="parser-btn-secondary" id="cancelDepositModal">Batal</button>
                    <button type="submit" class="parser-btn-primary">Simpan Setoran</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal Edit Target Menabung -->
    <div class="finmate-modal" id="editGoalModal" role="dialog" aria-modal="true" aria-labelledby="editGoalModalTitle">
        <div class="finmate-modal-dialog">
            <div class="finmate-modal-header">
                <h2 class="finmate-modal-title" id="editGoalModalTitle">Edit Target Menabung</h2>
                <button type="button" class="finmate-modal-close" id="closeEditGoalModal" aria-label="Tutup">&times;</button>
            </div>

            <form method="POST" action="tujuan_menabung.php" class="parsed-form">
    <?= csrfField() ?>
                <input type="hidden" name="action" value="update_goal">
                <input type="hidden" name="id_tujuan" id="editGoalId" value="">

                <div class="parsed-field">
                    <label for="editGoalName">Nama Target</label>
                    <input type="text" id="editGoalName" name="nama_target" maxlength="150" required>
                </div>

                <div class="parsed-field">
                    <label for="editGoalTarget">Jumlah Target (Rp)</label>
                    <input type="number" id="editGoalTarget" name="jumlah_target" min="1" step="1000" required>
                </div>

                <div class="parsed-field">
                    <label for="editGoalSaved">Dana Terkumpul (Rp)</label>
                    <input type="number" id="editGoalSaved" name="terkumpul" min="0" step="1000" required>
                </div>

                <div class="parsed-field">
                    <label for="editGoalDeadline">Batas Waktu</label>
                    <input type="date" id="editGoalDeadline" name="batas_waktu" required>
                </div>

                <div class="modal-actions">
                    <button type="button" class="parser-btn-secondary" id="cancelEditGoalModal">Batal</button>
                    <button type="submit" class="parser-btn-primary">Simpan Perubahan</button>
                </div>
            </form>
        </div>
    </div>

    <script src="assets/js/script.js"></script>
    <script>
        const focusGoalBtn = document.getElementById('focusGoalBtn');
        const goalNameInput = document.getElementById('goalName');

        if (focusGoalBtn && goalNameInput) {
            focusGoalBtn.addEventListener('click', () => {
                goalNameInput.focus();
                goalNameInput.scrollIntoView({ behavior: 'smooth', block: 'center' });
            });
        }

        // Modal Tambah Dana
        const depositModal = document.getElementById('depositModal');
        const depositGoalId = document.getElementById('depositGoalId');
        const depositGoalLabel = document.getElementById('depositGoalLabel');
        const depositAmount = document.getElementById('depositAmount');
        const closeDepositModal = document.getElementById('closeDepositModal');
        const cancelDepositModal = document.getElementById('cancelDepositModal');

        function closeDeposit() {
            depositModal.classList.remove('open');
        }

        document.querySelectorAll('.goal-deposit-btn').forEach((btn) => {
            btn.addEventListener('click', () => {
                depositGoalId.value = btn.dataset.id || '';
                depositGoalLabel.textContent = 'Target: ' + (btn.dataset.name || '');
                depositAmount.value = '';
                depositModal.classList.add('open');
                depositAmount.focus();
            });
        });

        if (closeDepositModal) closeDepositModal.addEventListener('click', closeDeposit);
        if (cancelDepositModal) cancelDepositModal.addEventListener('click', closeDeposit);
        if (depositModal) {
            depositModal.addEventListener('click', (e) => {
                if (e.target === depositModal) closeDeposit();
            });
        }

        // Modal Edit Target
        const editGoalModal = document.getElementById('editGoalModal');
        const editGoalId = document.getElementById('editGoalId');
        const editGoalName = document.getElementById('editGoalName');
        const editGoalTarget = document.getElementById('editGoalTarget');
        const editGoalSaved = document.getElementById('editGoalSaved');
        const editGoalDeadline = document.getElementById('editGoalDeadline');
        const closeEditGoalModal = document.getElementById('closeEditGoalModal');
        const cancelEditGoalModal = document.getElementById('cancelEditGoalModal');

        function closeEditGoal() {
            editGoalModal.classList.remove('open');
        }

        document.querySelectorAll('.goal-edit-btn').forEach((btn) => {
            btn.addEventListener('click', () => {
                editGoalId.value = btn.dataset.id || '';
                editGoalName.value = btn.dataset.name || '';
                editGoalTarget.value = btn.dataset.target ? Math.round(Number(btn.dataset.target)) : '';
                editGoalSaved.value = btn.dataset.saved ? Math.round(Number(btn.dataset.saved)) : '0';
                editGoalDeadline.value = btn.dataset.deadline || '';
                editGoalModal.classList.add('open');
                editGoalName.focus();
            });
        });

        if (closeEditGoalModal) closeEditGoalModal.addEventListener('click', closeEditGoal);
        if (cancelEditGoalModal) cancelEditGoalModal.addEventListener('click', closeEditGoal);
        if (editGoalModal) {
            editGoalModal.addEventListener('click', (e) => {
                if (e.target === editGoalModal) closeEditGoal();
            });
        }

        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') {
                closeDeposit();
                closeEditGoal();
            }
        });
    </script>
</body>
</html>
