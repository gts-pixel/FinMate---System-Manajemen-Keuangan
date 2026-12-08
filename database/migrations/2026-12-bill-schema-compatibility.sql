-- Run once on databases created from the legacy bill schema.
-- Existing bills remain intact and use one-time frequency by default.
-- Do not run this on a fresh database created from database/schema.sql.

ALTER TABLE `tagihan`
    MODIFY COLUMN `nama_tagihan` VARCHAR(150) NOT NULL,
    MODIFY COLUMN `jumlah` DECIMAL(15, 2) NOT NULL,
    MODIFY COLUMN `status` ENUM('belum lunas', 'lunas') NOT NULL DEFAULT 'belum lunas',
    ADD COLUMN `id_kategori` INT NULL DEFAULT NULL AFTER `id_user`,
    ADD COLUMN `frekuensi` ENUM('sekali', 'bulanan') NOT NULL DEFAULT 'sekali' AFTER `tanggal_jatuh_tempo`,
    ADD COLUMN `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    ADD INDEX `idx_tagihan_user_status_tempo` (`id_user`, `status`, `tanggal_jatuh_tempo`),
    ADD CONSTRAINT `fk_tagihan_kategori`
        FOREIGN KEY (`id_kategori`) REFERENCES `kategori` (`id_kategori`)
        ON DELETE SET NULL
        ON UPDATE CASCADE;
