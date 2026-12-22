-- 013 rollback · Quita assets.condition_reason_id (FK e índice) y el valor 'Nuevo' de los tres ENUM de condición.
-- Seguridad: ABORTA si la columna no existe (nada que revertir) o si hay datos que el rollback perdería o rechazaría:
-- algún bien con condition_reason_id, o algún bien / verificación / historial con la condición 'Nuevo'.
-- En ese caso: respaldar y decidir manualmente.

SET NAMES utf8mb4;
SET SESSION sql_mode = 'STRICT_TRANS_TABLES,NO_ENGINE_SUBSTITUTION';

DELIMITER //
BEGIN NOT ATOMIC
    IF (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'assets'
            AND COLUMN_NAME = 'condition_reason_id') = 0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Rollback 013: assets.condition_reason_id no existe (nada que revertir)';
    END IF;
    IF (SELECT COUNT(*) FROM `assets` WHERE `condition_reason_id` IS NOT NULL OR `asset_status` = 'Nuevo') > 0
       OR (SELECT COUNT(*) FROM `inventory_verifications` WHERE `asset_status` = 'Nuevo') > 0
       OR (SELECT COUNT(*) FROM `inventory_verification_history` WHERE `asset_status` = 'Nuevo') > 0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Rollback 013 abortado: hay bienes o verificaciones con la condicion Nuevo o con motivo de Para Baja';
    END IF;
END //
DELIMITER ;

ALTER TABLE `assets`
    DROP FOREIGN KEY `fk_assets_condition_reason`;
ALTER TABLE `assets`
    DROP KEY `idx_assets_condition_reason`,
    DROP COLUMN `condition_reason_id`,
    MODIFY `asset_status` ENUM('Bueno','Regular','Malo','Chatarra','Para Reparación','Para Baja') NOT NULL DEFAULT 'Bueno';

ALTER TABLE `inventory_verifications`
    MODIFY `asset_status` ENUM('Bueno','Regular','Malo','Chatarra','Para Reparación','Para Baja') NOT NULL DEFAULT 'Bueno';

ALTER TABLE `inventory_verification_history`
    MODIFY `asset_status` ENUM('Bueno','Regular','Malo','Chatarra','Para Reparación','Para Baja') NOT NULL;
