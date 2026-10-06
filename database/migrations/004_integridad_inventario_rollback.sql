-- 004 rollback · Fase 2 · Quitar las claves foráneas de inventario y de assets.created_by
-- Restaura los tipos INT(11) originales. Seguridad: modo estricto SÓLO en esta sesión para que el
-- ALTER falle (Out of range) en lugar de recortar valores si algún id superara 2 147 483 647.

SET SESSION sql_mode = 'STRICT_TRANS_TABLES,NO_ENGINE_SUBSTITUTION';

ALTER TABLE `assets`
    DROP FOREIGN KEY `fk_assets_created_by`,
    DROP KEY `idx_created_by`;

ALTER TABLE `inventory_verifications`
    DROP FOREIGN KEY `fk_verif_campaign`,
    DROP FOREIGN KEY `fk_verif_asset`,
    DROP FOREIGN KEY `fk_verif_office`,
    DROP FOREIGN KEY `fk_verif_responsible`,
    DROP FOREIGN KEY `fk_verif_verified_by`;

ALTER TABLE `inventory_verifications`
    DROP KEY `idx_office`,
    DROP KEY `idx_responsible`,
    DROP KEY `idx_verified_by`,
    MODIFY `asset_id` INT(11) NOT NULL,
    MODIFY `office_id` INT(11) NULL DEFAULT NULL,
    MODIFY `responsible_id` INT(11) NULL DEFAULT NULL,
    MODIFY `verified_by` INT(11) NULL DEFAULT NULL;

ALTER TABLE `inventory_campaigns`
    DROP FOREIGN KEY `fk_campaigns_created_by`;

ALTER TABLE `inventory_campaigns`
    DROP KEY `idx_created_by`,
    MODIFY `created_by` INT(11) NULL DEFAULT NULL;
