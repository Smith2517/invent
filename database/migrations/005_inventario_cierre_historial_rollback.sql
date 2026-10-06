-- 005 rollback · Fase 4 · Quitar cierre de campañas e historial de verificaciones
-- Seguridad: ABORTA (SIGNAL) si ya hay historial registrado o alguna campaña cerrada con fecha/usuario de cierre,
-- para no destruir información institucional. En ese caso, respaldar y decidir manualmente antes de reintentar.

SET SESSION sql_mode = 'STRICT_TRANS_TABLES,NO_ENGINE_SUBSTITUTION';

DELIMITER //
BEGIN NOT ATOMIC
    IF (SELECT COUNT(*) FROM `inventory_verification_history`) > 0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Rollback 005 abortado: inventory_verification_history tiene registros';
    END IF;
    IF (SELECT COUNT(*) FROM `inventory_campaigns` WHERE `closed_at` IS NOT NULL OR `closed_by` IS NOT NULL) > 0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Rollback 005 abortado: hay campañas con datos de cierre';
    END IF;
END //
DELIMITER ;

DROP TABLE `inventory_verification_history`;

ALTER TABLE `inventory_campaigns`
    DROP FOREIGN KEY `fk_campaigns_closed_by`;

ALTER TABLE `inventory_campaigns`
    DROP KEY `idx_closed_by`,
    DROP COLUMN `closed_by`,
    DROP COLUMN `closed_at`;
