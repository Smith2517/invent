-- 007 · Fase 8 · Modelo operativo de bienes (INVENT = control físico; lo administrativo queda en AVALON)
-- Fecha: 2026-10-07 · Rama: fix/diagnostico-2026-10
-- ADITIVA: no elimina columnas, tablas, FKs ni datos administrativos. Efecto:
--   1. assets.operational_status (ACTIVO | ARCHIVADO | DADO_DE_BAJA), VARCHAR + CHECK. Reemplaza a deleted_at como baja.
--   2. Datos de baja explícita: discharged_at, discharged_by (además de discharge_date/_reason/_document/_observations).
--   3. Archivamiento: archived_at, archived_by, archive_reason_id, archive_observations + catálogo archive_reasons.
--   4. Categoría operativa: catálogo asset_categories (7 categorías iniciales) + assets.category_id (opcional:
--      los bienes existentes quedan "sin categoría"; no se clasifican por inferencia).
--   5. subgroup_id y funding_source_id pasan a NULL: datos de AVALON que el alta manual ya no exige
--      (se conservan sus valores y sus FKs).
--   6. locations: description y office_id opcional (ubicación física, relación opcional con oficina).
--   7. movements.movement_type: + Archivamiento, Reactivacion.
--   8. Permiso ASSET_ARCHIVE (archivar / reactivar), asignado al rol 1.
-- ÚNICOS DATOS MODIFICADOS: los bienes con deleted_at (bajas históricas) pasan a operational_status = DADO_DE_BAJA, con
-- discharged_at = deleted_at y discharged_by = usuario de su último movimiento "Baja". deleted_at NO se borra.

SET SESSION sql_mode = 'STRICT_TRANS_TABLES,NO_ENGINE_SUBSTITUTION';

CREATE TABLE `asset_categories` (
    `id`          INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
    `code`        VARCHAR(20) NOT NULL,
    `name`        VARCHAR(100) NOT NULL,
    `description` VARCHAR(255) NULL DEFAULT NULL,
    `status`      TINYINT(1) NOT NULL DEFAULT 1,
    `created_at`  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    `deleted_at`  TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_asset_categories_code` (`code`),
    KEY `idx_asset_categories_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Fase 8: categorías operativas de INVENT (no son grupos/subgrupos de AVALON)';

INSERT INTO `asset_categories` (`code`, `name`) VALUES
    ('MOB', 'MOBILIARIO'), ('INF', 'EQUIPOS INFORMÁTICOS'), ('IMP', 'EQUIPOS DE IMPRESIÓN'),
    ('COM', 'EQUIPOS DE COMUNICACIÓN'), ('VEH', 'VEHÍCULOS'), ('HER', 'HERRAMIENTAS'), ('OTR', 'OTROS');

CREATE TABLE `archive_reasons` (
    `id`          INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
    `code`        VARCHAR(20) NOT NULL,
    `name`        VARCHAR(150) NOT NULL,
    `status`      TINYINT(1) NOT NULL DEFAULT 1,
    `created_at`  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    `deleted_at`  TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_archive_reasons_code` (`code`),
    KEY `idx_archive_reasons_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Fase 8: motivos de archivamiento (los define el área usuaria desde el catálogo)';

ALTER TABLE `assets`
    ADD COLUMN `operational_status` VARCHAR(20) NOT NULL DEFAULT 'ACTIVO' AFTER `asset_status`,
    ADD COLUMN `category_id` INT(10) UNSIGNED NULL DEFAULT NULL AFTER `type`,
    ADD COLUMN `discharged_at` DATETIME NULL DEFAULT NULL AFTER `discharge_observations`,
    ADD COLUMN `discharged_by` INT(10) UNSIGNED NULL DEFAULT NULL AFTER `discharged_at`,
    ADD COLUMN `archived_at` DATETIME NULL DEFAULT NULL AFTER `discharged_by`,
    ADD COLUMN `archived_by` INT(10) UNSIGNED NULL DEFAULT NULL AFTER `archived_at`,
    ADD COLUMN `archive_reason_id` INT(10) UNSIGNED NULL DEFAULT NULL AFTER `archived_by`,
    ADD COLUMN `archive_observations` TEXT NULL DEFAULT NULL AFTER `archive_reason_id`,
    MODIFY `subgroup_id` INT(10) UNSIGNED NULL DEFAULT NULL,
    MODIFY `funding_source_id` INT(10) UNSIGNED NULL DEFAULT NULL,
    ADD KEY `idx_assets_operational_status` (`operational_status`),
    ADD KEY `idx_assets_category` (`category_id`),
    ADD KEY `idx_assets_discharged_by` (`discharged_by`),
    ADD KEY `idx_assets_archived_by` (`archived_by`),
    ADD KEY `idx_assets_archive_reason` (`archive_reason_id`),
    ADD CONSTRAINT `chk_assets_operational_status` CHECK (`operational_status` IN ('ACTIVO', 'ARCHIVADO', 'DADO_DE_BAJA')),
    ADD CONSTRAINT `fk_assets_category` FOREIGN KEY (`category_id`) REFERENCES `asset_categories` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
    ADD CONSTRAINT `fk_assets_discharged_by` FOREIGN KEY (`discharged_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
    ADD CONSTRAINT `fk_assets_archived_by` FOREIGN KEY (`archived_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
    ADD CONSTRAINT `fk_assets_archive_reason` FOREIGN KEY (`archive_reason_id`) REFERENCES `archive_reasons` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT;

-- Bajas históricas: deleted_at se conserva (trazabilidad durante la coexistencia)
UPDATE `assets` a
LEFT JOIN `movements` mb ON mb.id = (SELECT MAX(m2.id) FROM `movements` m2 WHERE m2.asset_id = a.id AND m2.movement_type = 'Baja')
SET a.`operational_status` = 'DADO_DE_BAJA', a.`discharged_at` = a.`deleted_at`, a.`discharged_by` = mb.`created_by`
WHERE a.`deleted_at` IS NOT NULL;

ALTER TABLE `locations`
    ADD COLUMN `description` VARCHAR(255) NULL DEFAULT NULL AFTER `name`,
    ADD COLUMN `office_id` INT(10) UNSIGNED NULL DEFAULT NULL AFTER `address`,
    ADD KEY `idx_locations_office` (`office_id`),
    ADD CONSTRAINT `fk_locations_office` FOREIGN KEY (`office_id`) REFERENCES `offices` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT;

-- DDL: no dispara los triggers de sólo inserción de movements
ALTER TABLE `movements`
    MODIFY `movement_type` ENUM('Alta','Baja','Transferencia','Cambio Responsable','Cambio Ubicacion','Reasignacion','Archivamiento','Reactivacion') NOT NULL;

INSERT INTO `permissions` (`code`, `description`, `module`) VALUES ('ASSET_ARCHIVE', 'Archivar y reactivar bienes', 'Bienes');
INSERT INTO `role_permissions` (`role_id`, `permission_id`) SELECT 1, id FROM `permissions` WHERE `code` = 'ASSET_ARCHIVE';
