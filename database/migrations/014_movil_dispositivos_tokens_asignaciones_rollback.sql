-- 014 rollback · Elimina las 4 tablas de INVENT Mobile.
-- Seguridad: ABORTA si alguna tiene filas (dispositivos, tokens o asignaciones registrados): respaldar y decidir.
-- Informa «nada que revertir» si no existen.

SET NAMES utf8mb4;
SET SESSION sql_mode = 'STRICT_TRANS_TABLES,NO_ENGINE_SUBSTITUTION';

DELIMITER //
BEGIN NOT ATOMIC
    IF (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN
            ('mobile_devices', 'mobile_api_tokens', 'inventory_campaign_assignments', 'inventory_campaign_assignment_assets')) = 0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Rollback 014: las tablas moviles no existen (nada que revertir)';
    END IF;
    IF (SELECT COUNT(*) FROM `mobile_devices`) + (SELECT COUNT(*) FROM `mobile_api_tokens`)
       + (SELECT COUNT(*) FROM `inventory_campaign_assignments`) + (SELECT COUNT(*) FROM `inventory_campaign_assignment_assets`) > 0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Rollback 014 abortado: hay dispositivos, tokens o asignaciones registrados';
    END IF;
END //
DELIMITER ;

DROP TABLE `inventory_campaign_assignment_assets`;
DROP TABLE `inventory_campaign_assignments`;
DROP TABLE `mobile_api_tokens`;
DROP TABLE `mobile_devices`;
