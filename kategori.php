<?php
require_once __DIR__ . '/includes/auth_guard.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/config/db.php';

$userId = (int) $_SESSION['user_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireValidCsrfRequest();
    $action = $_POST['action'] ?? '';

    if ($action === 'create_category') {
        $namaKategori = mb_substr(trim((string) ($_POST['nama_kategori'] ?? '')), 0, 100);
        $jenis = trim((string) ($_POST['jenis'] ?? 'pengeluaran'));

        if ($namaKategori === '') {
            $_SESSION['category_flash'] = ['type' => 'error', 'message' => 'Nama kategori wajib diisi.'];
        } elseif (!in_array($jenis, ['pemasukan', 'pengeluaran'], true)) {
            $_SESSION['category_flash'] = ['type' => 'error', 'message' => 'Jenis kategori tidak valid.'];
        } else {
            $dupStmt = $pdo->prepare(
                'SELECT id_kategori FROM kategori WHERE id_user = :user_id AND LOWER(nama_kategori) = LOWER(:nama) LIMIT 1'
            );
            $dupStmt->execute([
                'user_id' => $userId,
                'nama' => $namaKategori,
            ]);
            if ($dupStmt->fetch()) {
                $_SESSION['category_flash'] = ['type' => 'error', 'message' => 'Kategori dengan nama tersebut sudah ada.'];
            } else {
                $insStmt = $pdo->prepare(
                    'INSERT INTO kategori (id_user, nama_kategori, jenis) VALUES (:user_id, :nama, :jenis)'
                );
                $insStmt->execute([
                    'user_id' => $userId,
                    'nama' => $namaKategori,
                    'jenis' => $jenis,
                ]);
                $_SESSION['category_flash'] = ['type' => 'success', 'message' => 'Kategori baru berhasil ditambahkan.'];
            }
        }
    } elseif ($action === 'update_category') {
        $catId = (int) ($_POST['id_kategori'] ?? 0);
        $namaKategori = mb_substr(trim((string) ($_POST['nama_kategori'] ?? '')), 0, 100);
        $jenis = trim((string) ($_POST['jenis'] ?? 'pengeluaran'));

        if ($catId <= 0 || $namaKategori === '' || !in_array($jenis, ['pemasukan', 'pengeluaran'], true)) {
            $_SESSION['category_flash'] = ['type' => 'error', 'message' => 'Data kategori tidak valid.'];
        } else {
            $dupStmt = $pdo->prepare(
                'SELECT id_kategori FROM kategori WHERE id_user = :user_id AND LOWER(nama_kategori) = LOWER(:nama) AND id_kategori != :id_kat LIMIT 1'
            );
            $dupStmt->execute([
                'user_id' => $userId,
                'nama' => $namaKategori,
                'id_kat' => $catId,
            ]);
            if ($dupStmt->fetch()) {
                $_SESSION['category_flash'] = ['type' => 'error', 'message' => 'Nama kategori sudah digunakan.'];
            } else {
                $updStmt = $pdo->prepare(
                    'UPDATE kategori SET nama_kategori = :nama, jenis = :jenis WHERE id_kategori = :id_kat AND id_user = :user_id'
                );
                $updStmt->execute([
                    'nama' => $namaKategori,
                    'jenis' => $jenis,
                    'id_kat' => $catId,
                    'user_id' => $userId,
                ]);
                $_SESSION['category_flash'] = ['type' => 'success', 'message' => 'Kategori berhasil diperbarui.'];
            }
        }
    } elseif ($action === 'delete_category') {
        $catId = (int) ($_POST['id_kategori'] ?? 0);
        if ($catId > 0) {
            $delStmt = $pdo->prepare('DELETE FROM kategori WHERE id_kategori = :id_kat AND id_user = :user_id');
            $delStmt->execute([
                'id_kat' => $catId,
                'user_id' => $userId,
            ]);
            $_SESSION['category_flash'] = ['type' => 'success', 'message' => 'Kategori berhasil dihapus.'];
        }
    }

    header('Location: kategori.php');
    exit;
}

$flash = $_SESSION['category_flash'] ?? null;
unset($_SESSION['category_flash']);

$catStmt = $pdo->prepare(
    'SELECT k.id_kategori, k.nama_kategori, k.jenis,
            COUNT(t.id_transaksi) AS tx_count
     FROM kategori k
     LEFT JOIN transaksi t ON t.id_kategori = k.id_kategori AND t.id_user = k.id_user
     WHERE k.id_user = :user_id
     GROUP BY k.id_kategori, k.nama_kategori, k.jenis
     ORDER BY k.jenis DESC, k.nama_kategori ASC'
);
$catStmt->execute(['user_id' => $userId]);
$categories = $catStmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kelola Kategori - FinMate</title>
    <link rel="stylesheet" href="assets/css/Style.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=Jaldi:wght@400;700&display=swap" rel="stylesheet">
</head>
<body>
    <div class="app-layout">
        <div class="sidebar-overlay" id="sidebarOverlay"></div>

        <?php $activePage = 'budget'; require __DIR__ . '/includes/sidebar.php'; ?>

        <main class="main-content">
            <div class="budget-header-row">
                <div class="topbar-left">
                    <button type="button" class="menu-toggle" id="menuToggle" aria-label="Buka Menu">☰</button>
                    <div>
                        <h1 class="greeting">Kelola Kategori</h1>
                        <p class="budget-subtitle">Tambah, ubah, atau hapus kategori pemasukan dan pengeluaran Anda.</p>
                    </div>
                </div>
            </div>

            <div class="tx-tabs">
                <a href="budget.php" class="tx-tab">Budget Per Kategori</a>
                <a href="kategori.php" class="tx-tab active">Kelola Kategori</a>
            </div>

            <?php if (is_array($flash) && !empty($flash['message'])): ?>
            <div class="settings-alert <?= ($flash['type'] ?? '') === 'error' ? 'settings-alert-error' : 'settings-alert-success' ?>" role="alert">
                <?= e($flash['message']) ?>
            </div>
            <?php endif; ?>

            <!-- Form Tambah Kategori -->
            <section class="budget-card">
                <h2 class="budget-card-title">Tambah Kategori Baru</h2>
                <form method="POST" action="kategori.php" class="budget-form-grid">
    <?= csrfField() ?>
                    <input type="hidden" name="action" value="create_category">

                    <div class="budget-field">
                        <label for="namaKategoriInput">Nama Kategori</label>
                        <input type="text" id="namaKategoriInput" name="nama_kategori" maxlength="100" placeholder="Contoh: Olahraga, Investasi" required>
                    </div>

                    <div class="budget-field">
                        <label for="jenisKategoriSelect">Jenis</label>
                        <select id="jenisKategoriSelect" name="jenis" required>
                            <option value="pengeluaran">Pengeluaran</option>
                            <option value="pemasukan">Pemasukan</option>
                        </select>
                    </div>

                    <button type="submit" class="budget-save-btn">+ Tambah Kategori</button>
                </form>
            </section>

            <!-- Daftar Kategori -->
            <section class="bills-card">
                <div class="bills-table-wrap">
                    <table class="bills-table">
                        <thead>
                            <tr>
                                <th>Nama Kategori</th>
                                <th>Jenis</th>
                                <th class="num-col">Jumlah Transaksi</th>
                                <th class="act-col">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($categories): ?>
                                <?php foreach ($categories as $cat): ?>
                                <?php $isIncome = ($cat['jenis'] === 'pemasukan'); ?>
                                <tr>
                                    <td><?= e($cat['nama_kategori']) ?></td>
                                    <td>
                                        <span class="tx-type-badge <?= $isIncome ? 'tx-badge-income' : 'tx-badge-expense' ?>">
                                            <?= $isIncome ? 'Pemasukan' : 'Pengeluaran' ?>
                                        </span>
                                    </td>
                                    <td class="num-col"><?= (int) $cat['tx_count'] ?></td>
                                    <td class="act-col">
                                        <div class="bill-actions-cell">
                                            <button
                                                type="button"
                                                class="tx-edit-btn cat-edit-btn"
                                                data-id="<?= (int) $cat['id_kategori'] ?>"
                                                data-name="<?= e($cat['nama_kategori']) ?>"
                                                data-jenis="<?= e($cat['jenis']) ?>"
                                            >Edit</button>

                                            <form method="POST" action="kategori.php" onsubmit="return confirm('Hapus kategori ini? Budget terkait kategori ini juga akan terhapus, sedangkan transaksi lama akan menjadi Tanpa Kategori.');" style="display:inline;">
    <?= csrfField() ?>
                                                <input type="hidden" name="action" value="delete_category">
                                                <input type="hidden" name="id_kategori" value="<?= (int) $cat['id_kategori'] ?>">
                                                <button type="submit" class="bill-del-btn" title="Hapus Kategori" aria-label="Hapus Kategori">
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
                                    <td colspan="4" style="text-align:center; padding:24px;">Belum ada kategori. Tambahkan kategori baru di atas.</td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </section>
        </main>
    </div>

    <!-- Modal Edit Kategori -->
    <div class="finmate-modal" id="editCatModal" role="dialog" aria-modal="true" aria-labelledby="editCatTitle">
        <div class="finmate-modal-dialog">
            <div class="finmate-modal-header">
                <h2 class="finmate-modal-title" id="editCatTitle">Edit Kategori</h2>
                <button type="button" class="finmate-modal-close" id="closeEditCatModal" aria-label="Tutup">&times;</button>
            </div>

            <form method="POST" action="kategori.php" class="parsed-form">
    <?= csrfField() ?>
                <input type="hidden" name="action" value="update_category">
                <input type="hidden" name="id_kategori" id="editCatId" value="">

                <div class="parsed-field">
                    <label for="editCatName">Nama Kategori</label>
                    <input type="text" id="editCatName" name="nama_kategori" maxlength="100" required>
                </div>

                <div class="parsed-field">
                    <label for="editCatJenis">Jenis</label>
                    <select id="editCatJenis" name="jenis" required>
                        <option value="pengeluaran">Pengeluaran</option>
                        <option value="pemasukan">Pemasukan</option>
                    </select>
                </div>

                <div class="modal-actions">
                    <button type="button" class="parser-btn-secondary" id="cancelEditCatModal">Batal</button>
                    <button type="submit" class="parser-btn-primary">Simpan Perubahan</button>
                </div>
            </form>
        </div>
    </div>

    <script src="assets/js/script.js"></script>
    <script>
        const editCatModal = document.getElementById('editCatModal');
        const editCatId = document.getElementById('editCatId');
        const editCatName = document.getElementById('editCatName');
        const editCatJenis = document.getElementById('editCatJenis');
        const closeEditCatModal = document.getElementById('closeEditCatModal');
        const cancelEditCatModal = document.getElementById('cancelEditCatModal');

        function closeCatModal() {
            editCatModal.classList.remove('open');
        }

        document.querySelectorAll('.cat-edit-btn').forEach((btn) => {
            btn.addEventListener('click', () => {
                editCatId.value = btn.dataset.id || '';
                editCatName.value = btn.dataset.name || '';
                editCatJenis.value = btn.dataset.jenis || 'pengeluaran';
                editCatModal.classList.add('open');
                editCatName.focus();
            });
        });

        if (closeEditCatModal) closeEditCatModal.addEventListener('click', closeCatModal);
        if (cancelEditCatModal) cancelEditCatModal.addEventListener('click', closeCatModal);
        if (editCatModal) {
            editCatModal.addEventListener('click', (e) => {
                if (e.target === editCatModal) closeCatModal();
            });
        }
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') closeCatModal();
        });
    </script>
</body>
</html>
