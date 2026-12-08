-- Run once only when upgrading a database created from the earlier schema.
-- Existing global budgets are assigned to the month this migration is run.
-- Do not run this on a fresh database created from database/schema.sql.

ALTER TABLE `budget`
    ADD COLUMN `periode` CHAR(7) NULL AFTER `id_kategori`;

UPDATE `budget`
SET `periode` = DATE_FORMAT(CURRENT_DATE, '%Y-%m')
WHERE `periode` IS NULL;

ALTER TABLE `budget`
    MODIFY COLUMN `periode` CHAR(7) NOT NULL,
    DROP INDEX `uq_budget_user_kategori`,
    ADD UNIQUE KEY `uq_budget_user_kategori_periode` (`id_user`, `id_kategori`, `periode`),
    ADD INDEX `idx_budget_user_periode` (`id_user`, `periode`);

ALTER TABLE `tagihan`
    ADD COLUMN `id_kategori` INT NULL DEFAULT NULL AFTER `id_user`,
    ADD COLUMN `frekuensi` ENUM('sekali', 'bulanan') NOT NULL DEFAULT 'sekali' AFTER `tanggal_jatuh_tempo`,
    ADD CONSTRAINT `fk_tagihan_kategori`
        FOREIGN KEY (`id_kategori`) REFERENCES `kategori` (`id_kategori`)
        ON DELETE SET NULL;
