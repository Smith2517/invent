-- 007 rollback · Fase 8 · Volver al modelo anterior
-- Seguridad: ABORTA (SIGNAL) si ya existe información del modelo nuevo que el rollback destruiría:
-- bienes archivados o con datos de archivamiento, bienes con categoría, bajas registradas sin deleted_at (bajas nuevas),
-- bienes sin subgrupo o sin fuente (altas nuevas), movimientos de archivamiento/reactivación, ubicaciones con
-- descripción u oficina, o categorías/motivos creados por los usuarios. En ese caso: respaldar y decidir manualmente.
-- Las bajas históricas se conservan igual (siguen marcadas con deleted_at).

SET SESSION sql_mode = 'STRICT_TRANS_TABLES,NO_ENGINE_SUBSTITUTION';

DELIMITER //
BEGIN NOT ATOMIC
    IF (SELECT COUNT(*) FROM `assets` WHERE `operational_status` = 'ARCHIVADO' OR `archived_at` IS NOT NULL OR `archive_reason_id` IS NOT NULL
            OR `category_id` IS NOT NULL OR (`operational_status` = 'DADO_DE_BAJA' AND `deleted_at` IS NULL)
            OR `subgroup_id` IS NULL OR `funding_source_id` IS NULL) > 0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Rollback 007 abortado: hay bienes con datos del modelo operativo nuevo';
    END IF;
    IF (SELECT COUNT(*) FROM `movements` WHERE `movement_type` IN ('Archivamiento', 'Reactivacion')) > 0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Rollback 007 abortado: hay movimientos de archivamiento o reactivacion';
    END IF;
    IF (SELECT COUNT(*) FROM `locations` WHERE `description` IS NOT NULL OR `office_id` IS NOT NULL) > 0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Rollback 007 abortado: hay ubicaciones con descripcion u oficina';
    END IF;
    IF (SELECT COUNT(*) FROM `archive_reasons`) > 0 OR (SELECT COUNT(*) FROM `asset_categories` WHERE `code` NOT IN ('MOB','INF','IMP','COM','VEH','HER','OTR')) > 0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Rollback 007 abortado: hay motivos de archivamiento o categorias creadas por usuarios';
    END IF;
END //
DELIMITER ;

DELETE FROM `role_permissions` WHERE `permission_id` = (SELECT id FROM `permissions` WHERE `code` = 'ASSET_ARCHIVE');
DELETE FROM `permissions` WHERE `code` = 'ASSET_ARCHIVE';

ALTER TABLE `movements`
    MODIFY `movement_type` ENUM('Alta','Baja','Transferencia','Cambio Responsable','Cambio Ubicacion','Reasignacion') NOT NULL;

ALTER TABLE `locations`
    DROP FOREIGN KEY `fk_locations_office`;
ALTER TABLE `locations`
    DROP KEY `idx_locations_office`,
    DROP COLUMN `office_id`,
    DROP COLUMN `description`;

ALTER TABLE `assets`
    DROP FOREIGN KEY `fk_assets_category`,
    DROP FOREIGN KEY `fk_assets_discharged_by`,
    DROP FOREIGN KEY `fk_assets_archived_by`,
    DROP FOREIGN KEY `fk_assets_archive_reason`,
    DROP CONSTRAINT `chk_assets_operational_status`;
ALTER TABLE `assets`
    DROP KEY `idx_assets_operational_status`,
    DROP KEY `idx_assets_category`,
    DROP KEY `idx_assets_discharged_by`,
    DROP KEY `idx_assets_archived_by`,
    DROP KEY `idx_assets_archive_reason`,
    DROP COLUMN `operational_status`,
    DROP COLUMN `category_id`,
    DROP COLUMN `discharged_at`,
    DROP COLUMN `discharged_by`,
    DROP COLUMN `archived_at`,
    DROP COLUMN `archived_by`,
    DROP COLUMN `archive_reason_id`,
    DROP COLUMN `archive_observations`,
    MODIFY `subgroup_id` INT(10) UNSIGNED NOT NULL,
    MODIFY `funding_source_id` INT(10) UNSIGNED NOT NULL;

DROP TABLE `archive_reasons`;
DROP TABLE `asset_categories`;
