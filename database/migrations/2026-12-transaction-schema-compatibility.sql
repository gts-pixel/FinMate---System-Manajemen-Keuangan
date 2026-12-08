-- Run once on databases created from the legacy transaction schema.
-- Preserves existing transaction data while aligning nullable fields and category deletion behavior.
-- Do not run this on a fresh database created from database/schema.sql.

ALTER TABLE `transaksi`
    DROP FOREIGN KEY `fk_transaksi_kategori`;

ALTER TABLE `transaksi`
    MODIFY COLUMN `id_kategori` INT NULL DEFAULT NULL,
    MODIFY COLUMN `deskripsi` TEXT NULL,
    MODIFY COLUMN `sumber` VARCHAR(100) NULL DEFAULT NULL;

ALTER TABLE `transaksi`
    ADD CONSTRAINT `fk_transaksi_kategori`
        FOREIGN KEY (`id_kategori`) REFERENCES `kategori` (`id_kategori`)
        ON DELETE SET NULL
        ON UPDATE CASCADE;
