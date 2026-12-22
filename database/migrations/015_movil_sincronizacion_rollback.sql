-- 015 rollback · Deshace la 015: tablas de sincronización, disparadores, unicidad de bienes y columnas agregadas.
-- Sirve también para RECUPERAR una aplicación parcial (fallo a mitad de la 015): cada paso comprueba si el objeto existe.
-- Seguridad: ABORTA si hay operaciones o evidencias sincronizadas, o si alguna asignación fue modificada o revocada con
-- motivo (se perdería ese dato): respaldar y decidir. Informa «nada que revertir» si no queda ningún objeto de la 015.
-- No toca las tablas de la 014 ni sus datos (salvo quitar la columna active_campaign_id, que es derivada).

SET NAMES utf8mb4;
SET SESSION sql_mode = 'STRICT_TRANS_TABLES,NO_ENGINE_SUBSTITUTION';

DELIMITER //
BEGIN NOT ATOMIC
    DECLARE partes INT DEFAULT 0;
    SET partes = (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('mobile_sync_operations', 'mobile_sync_photos'))
               + (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
                      AND ((TABLE_NAME = 'inventory_campaign_assignments' AND COLUMN_NAME IN ('updated_by', 'updated_at', 'revoke_reason'))
                        OR (TABLE_NAME = 'inventory_campaign_assignment_assets' AND COLUMN_NAME = 'active_campaign_id')))
               + (SELECT COUNT(*) FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = DATABASE() AND TRIGGER_NAME LIKE 'trg\_assign\_%')
               + (SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND INDEX_NAME = 'uq_assign_id_campaign');
    IF partes = 0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Rollback 015: no hay objetos de la 015 (nada que revertir)';
    END IF;
    IF (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'mobile_sync_operations') = 1 THEN
        IF (SELECT COUNT(*) FROM `mobile_sync_operations`) > 0 THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Rollback 015 abortado: hay operaciones sincronizadas';
        END IF;
    END IF;
    IF (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'mobile_sync_photos') = 1 THEN
        IF (SELECT COUNT(*) FROM `mobile_sync_photos`) > 0 THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Rollback 015 abortado: hay evidencias sincronizadas';
        END IF;
    END IF;
    IF (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'inventory_campaign_assignments' AND COLUMN_NAME = 'updated_by') = 1 THEN
        IF (SELECT COUNT(*) FROM `inventory_campaign_assignments` WHERE `updated_by` IS NOT NULL) > 0 THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Rollback 015 abortado: hay asignaciones modificadas';
        END IF;
    END IF;
    IF (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'inventory_campaign_assignments' AND COLUMN_NAME = 'revoke_reason') = 1 THEN
        IF (SELECT COUNT(*) FROM `inventory_campaign_assignments` WHERE `revoke_reason` IS NOT NULL) > 0 THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Rollback 015 abortado: hay asignaciones revocadas con motivo';
        END IF;
    END IF;
END //
DELIMITER ;

DROP TABLE IF EXISTS `mobile_sync_photos`;
DROP TABLE IF EXISTS `mobile_sync_operations`;
DROP TRIGGER IF EXISTS `trg_assign_bu`;
DROP TRIGGER IF EXISTS `trg_assign_bi`;
DROP TRIGGER IF EXISTS `trg_assign_au`;
DROP TRIGGER IF EXISTS `trg_assign_assets_bu`;
DROP TRIGGER IF EXISTS `trg_assign_assets_bi`;
ALTER TABLE `inventory_campaign_assignment_assets`
    DROP FOREIGN KEY IF EXISTS `fk_assign_asset_campaign`;
ALTER TABLE `inventory_campaign_assignment_assets`
    DROP INDEX IF EXISTS `uq_assign_asset_active`,
    DROP INDEX IF EXISTS `fk_assign_asset_campaign`,
    DROP COLUMN IF EXISTS `active_campaign_id`;
ALTER TABLE `inventory_campaign_assignments`
    DROP CONSTRAINT IF EXISTS `chk_assign_campana_autorizada`,
    DROP FOREIGN KEY IF EXISTS `fk_assign_updated_by`;
ALTER TABLE `inventory_campaign_assignments`
    DROP INDEX IF EXISTS `fk_assign_updated_by`,
    DROP INDEX IF EXISTS `uq_assign_id_campaign`,
    DROP COLUMN IF EXISTS `revoke_reason`,
    DROP COLUMN IF EXISTS `updated_at`,
    DROP COLUMN IF EXISTS `updated_by`;
