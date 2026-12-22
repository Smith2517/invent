-- 013 · Fase 15 · Estado de conservación «Nuevo» y motivo de baja de la condición «Para Baja»
-- Fecha: 2026-10-09 · Rama: fix/diagnostico-2026-10
-- Efecto (ADITIVO; no modifica ningún dato existente):
--   1. assets.asset_status, inventory_verifications.asset_status e inventory_verification_history.asset_status admiten
--      además 'Nuevo' (se agrega al FINAL del ENUM: los valores existentes conservan su posición y su contenido).
--   2. assets.condition_reason_id (NULL): motivo de baja asociado a la condición «Para Baja» (propuesta de baja), con FK a
--      discharge_reasons (RESTRICT). Es INDEPENDIENTE de archive_reason_id (motivo de un archivamiento real) y de
--      discharge_reason (motivo de la baja real). No se rellena para ningún bien: queda NULL hasta que un usuario lo elija.
-- Seguridad: si la columna ya existe, informa «ya aplicada» y no hace nada.
-- Rollback: 013_estado_conservacion_motivo_baja_rollback.sql.

SET NAMES utf8mb4;
SET SESSION sql_mode = 'STRICT_TRANS_TABLES,NO_ENGINE_SUBSTITUTION';

DELIMITER //
BEGIN NOT ATOMIC
    IF (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'assets'
            AND COLUMN_NAME = 'condition_reason_id') > 0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Migracion 013: assets.condition_reason_id ya existe (migracion ya aplicada)';
    END IF;
END //
DELIMITER ;

ALTER TABLE `assets`
    MODIFY `asset_status` ENUM('Bueno','Regular','Malo','Chatarra','Para Reparación','Para Baja','Nuevo') NOT NULL DEFAULT 'Bueno',
    ADD COLUMN `condition_reason_id` INT(10) UNSIGNED NULL DEFAULT NULL
        COMMENT 'Fase 15: motivo de baja (discharge_reasons) de la condición Para Baja; no es la baja ni el archivamiento'
        AFTER `asset_status`,
    ADD KEY `idx_assets_condition_reason` (`condition_reason_id`),
    ADD CONSTRAINT `fk_assets_condition_reason` FOREIGN KEY (`condition_reason_id`) REFERENCES `discharge_reasons` (`id`)
        ON DELETE RESTRICT ON UPDATE RESTRICT;

ALTER TABLE `inventory_verifications`
    MODIFY `asset_status` ENUM('Bueno','Regular','Malo','Chatarra','Para Reparación','Para Baja','Nuevo') NOT NULL DEFAULT 'Bueno';

ALTER TABLE `inventory_verification_history`
    MODIFY `asset_status` ENUM('Bueno','Regular','Malo','Chatarra','Para Reparación','Para Baja','Nuevo') NOT NULL;
