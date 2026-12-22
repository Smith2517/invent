-- 009 rollback · Devuelve fk_assets_archive_reason a archive_reasons (estructura de la migración 007)
-- Seguridad: ABORTA si algún bien tiene archive_reason_id: esos valores son ids de discharge_reasons y no existen
-- (o significan otra cosa) en archive_reasons. En ese caso: respaldar y decidir manualmente.

SET SESSION sql_mode = 'STRICT_TRANS_TABLES,NO_ENGINE_SUBSTITUTION';

DELIMITER //
BEGIN NOT ATOMIC
    -- Fase 14: tras la migración 010 archive_reasons ya no existe; sin esta guarda el rollback quitaría la FK y no podría
    -- volver a crearla. Revertir antes la 010 (010_retiro_archive_reasons_rollback.sql) si realmente se necesita.
    IF (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'archive_reasons') = 0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Rollback 009 abortado: archive_reasons no existe (migracion 010 aplicada)';
    END IF;
    IF (SELECT COUNT(*) FROM `assets` WHERE `archive_reason_id` IS NOT NULL) > 0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Rollback 009 abortado: hay bienes archivados con un motivo de baja';
    END IF;
END //
DELIMITER ;

ALTER TABLE `assets`
    DROP FOREIGN KEY IF EXISTS `fk_assets_archive_reason`;
ALTER TABLE `assets`
    ADD CONSTRAINT `fk_assets_archive_reason` FOREIGN KEY (`archive_reason_id`) REFERENCES `archive_reasons` (`id`)
        ON DELETE RESTRICT ON UPDATE RESTRICT;
