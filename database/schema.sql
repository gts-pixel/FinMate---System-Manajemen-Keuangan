CREATE DATABASE IF NOT EXISTS finmate_db
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE finmate_db;

-- 1. Tabel Pengguna
CREATE TABLE IF NOT EXISTS `user` (
    id_user INT AUTO_INCREMENT PRIMARY KEY,
    nama VARCHAR(100) NOT NULL,
    username VARCHAR(50) NOT NULL,
    email VARCHAR(100) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_user_email (email),
    INDEX idx_user_username (username)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Tabel Kategori Transaksi
CREATE TABLE IF NOT EXISTS `kategori` (
    id_kategori INT AUTO_INCREMENT PRIMARY KEY,
    id_user INT NOT NULL,
    nama_kategori VARCHAR(100) NOT NULL,
    jenis ENUM('pemasukan', 'pengeluaran') NOT NULL DEFAULT 'pengeluaran',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_kategori_user_nama (id_user, nama_kategori),
    CONSTRAINT fk_kategori_user
        FOREIGN KEY (id_user) REFERENCES `user`(id_user)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Tabel Transaksi (Pemasukan & Pengeluaran)
CREATE TABLE IF NOT EXISTS `transaksi` (
    id_transaksi INT AUTO_INCREMENT PRIMARY KEY,
    id_user INT NOT NULL,
    id_kategori INT NULL DEFAULT NULL,
    tanggal DATE NOT NULL,
    deskripsi VARCHAR(255) NULL DEFAULT NULL,
    jenis ENUM('pemasukan', 'pengeluaran') NOT NULL,
    nominal DECIMAL(15, 2) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_transaksi_user_tanggal (id_user, tanggal),
    INDEX idx_transaksi_user_jenis_tanggal (id_user, jenis, tanggal),
    CONSTRAINT fk_transaksi_user
        FOREIGN KEY (id_user) REFERENCES `user`(id_user)
        ON DELETE CASCADE,
    CONSTRAINT fk_transaksi_kategori
        FOREIGN KEY (id_kategori) REFERENCES `kategori`(id_kategori)
        ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Tabel Budget Per Kategori & Periode Bulan (YYYY-MM)
CREATE TABLE IF NOT EXISTS `budget` (
    id_budget INT AUTO_INCREMENT PRIMARY KEY,
    id_user INT NOT NULL,
    id_kategori INT NOT NULL,
    periode CHAR(7) NOT NULL,
    jumlah_budget DECIMAL(15, 2) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_budget_user_kategori_periode (id_user, id_kategori, periode),
    INDEX idx_budget_user_periode (id_user, periode),
    CONSTRAINT fk_budget_user
        FOREIGN KEY (id_user) REFERENCES `user`(id_user)
        ON DELETE CASCADE,
    CONSTRAINT fk_budget_kategori
        FOREIGN KEY (id_kategori) REFERENCES `kategori`(id_kategori)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Tabel Tujuan Menabung
CREATE TABLE IF NOT EXISTS `tujuan_menabung` (
    id_tujuan INT AUTO_INCREMENT PRIMARY KEY,
    id_user INT NOT NULL,
    nama_target VARCHAR(150) NOT NULL,
    jumlah_target DECIMAL(15, 2) NOT NULL,
    terkumpul DECIMAL(15, 2) NOT NULL DEFAULT 0.00,
    batas_waktu DATE NULL DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_tujuan_user_batas (id_user, batas_waktu),
    CONSTRAINT fk_tujuan_user
        FOREIGN KEY (id_user) REFERENCES `user`(id_user)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. Tabel Pengingat Tagihan
CREATE TABLE IF NOT EXISTS `tagihan` (
    id_tagihan INT AUTO_INCREMENT PRIMARY KEY,
    id_user INT NOT NULL,
    id_kategori INT NULL DEFAULT NULL,
    nama_tagihan VARCHAR(150) NOT NULL,
    jumlah DECIMAL(15, 2) NOT NULL,
    tanggal_jatuh_tempo DATE NOT NULL,
    frekuensi ENUM('sekali', 'bulanan') NOT NULL DEFAULT 'sekali',
    status ENUM('belum lunas', 'lunas') NOT NULL DEFAULT 'belum lunas',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_tagihan_user_status_tempo (id_user, status, tanggal_jatuh_tempo),
    CONSTRAINT fk_tagihan_user
        FOREIGN KEY (id_user) REFERENCES `user`(id_user)
        ON DELETE CASCADE,
    CONSTRAINT fk_tagihan_kategori
        FOREIGN KEY (id_kategori) REFERENCES `kategori`(id_kategori)
        ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7. Tabel Laporan Bug (Pengaturan -> Melaporkan)
CREATE TABLE IF NOT EXISTS `laporan_bug` (
    id_laporan INT AUTO_INCREMENT PRIMARY KEY,
    id_user INT NOT NULL,
    isi_laporan TEXT NOT NULL,
    status ENUM('baru', 'diproses', 'selesai') NOT NULL DEFAULT 'baru',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_laporan_bug_user
        FOREIGN KEY (id_user) REFERENCES `user`(id_user)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 8. Tabel Feedback & Rating (Pengaturan -> Feedback)
CREATE TABLE IF NOT EXISTS `feedback` (
    id_feedback INT AUTO_INCREMENT PRIMARY KEY,
    id_user INT NOT NULL,
    rating TINYINT UNSIGNED NOT NULL DEFAULT 0,
    pesan TEXT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_feedback_user
        FOREIGN KEY (id_user) REFERENCES `user`(id_user)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 9. Tabel Reset Password (untuk fitur Forgot Password)
CREATE TABLE IF NOT EXISTS `password_reset` (
    id_reset INT AUTO_INCREMENT PRIMARY KEY,
    id_user INT NOT NULL,
    token_hash VARCHAR(255) NOT NULL,
    expires_at DATETIME NOT NULL,
    used_at DATETIME NULL DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_password_reset_token (token_hash),
    CONSTRAINT fk_password_reset_user
        FOREIGN KEY (id_user) REFERENCES `user`(id_user)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 10. Pembatasan Percobaan Login
CREATE TABLE IF NOT EXISTS `login_rate_limits` (
    id_rate_limit BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    bucket_hash CHAR(64) NOT NULL,
    window_started_at DATETIME NOT NULL,
    failed_attempts SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    locked_until DATETIME NULL DEFAULT NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_login_rate_bucket (bucket_hash),
    INDEX idx_login_rate_updated (updated_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
