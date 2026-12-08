-- Run once on databases created from the legacy savings-goal schema.
-- Renames the primary key without changing goal data.
-- Do not run this on a fresh database created from database/schema.sql.

ALTER TABLE `tujuan_menabung`
    DROP FOREIGN KEY `fk_target_user`;

ALTER TABLE `tujuan_menabung`
    CHANGE COLUMN `id_target` `id_tujuan` INT(11) NOT NULL AUTO_INCREMENT,
    MODIFY COLUMN `batas_waktu` DATE NULL DEFAULT NULL,
    ADD COLUMN `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP AFTER `batas_waktu`,
    ADD INDEX `idx_tujuan_user_batas` (`id_user`, `batas_waktu`);

ALTER TABLE `tujuan_menabung`
    ADD CONSTRAINT `fk_tujuan_user`
        FOREIGN KEY (`id_user`) REFERENCES `user` (`id_user`)
        ON DELETE CASCADE
        ON UPDATE CASCADE;
