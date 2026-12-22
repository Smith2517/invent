-- 015 · INVENT Mobile (Fase 3) · Ajustes de las asignaciones, exclusividad de bienes y registro de sincronización
-- Fecha: 2026-10-09 · Revisada 2026-10-12 (aún NO aplicada en db_patrimonio) · Rama: fix/diagnostico-2026-10
-- ESTADO: PREPARADA. NO aplicar en db_patrimonio sin autorización expresa (sólo se aplicó en bases aisladas de pruebas).
-- Requiere la 014. Mientras no se apliquen, la API /api/mobile/* responde 503 y la pantalla web de asignaciones
-- informa que el módulo no está habilitado.
-- ADITIVA: agrega columnas, índices, restricciones y disparadores a las tablas de la 014 y crea 2 tablas nuevas. No
-- modifica tablas ni datos anteriores a la 014.
--   inventory_campaign_assignments        + updated_by / updated_at / revoke_reason
--                                         + CHECK: el alcance CAMPANA exige una nota con la autorización expresa
--                                         + UNIQUE (id, campaign_id): destino de la FK compuesta de abajo
--                                         + disparadores: sólo asignaciones por LISTA (salvo mantenimiento autorizado)
--                                           y, al cambiar el estado, actualización de active_campaign_id de sus bienes
--   inventory_campaign_assignment_assets  + active_campaign_id = campaign_id de la asignación mientras está ACTIVA;
--                                           NULL si está revocada (lo derivan los disparadores, no la aplicación)
--                                         + UNIQUE (active_campaign_id, asset_id): un bien, una asignación activa por
--                                           campaña (los NULL no participan: un bien revocado se puede volver a asignar)
--                                         + FK (assignment_id, active_campaign_id) → (id, campaign_id): la campaña del
--                                           registro no puede diferir de la de su asignación
--   mobile_sync_operations                una fila por op_uuid recibido: idempotencia (UNIQUE) y resultado guardado.
--                                           verification_id SIN clave foránea (sólo índice): la web anula verificaciones
--                                           con DELETE (InventoryVerification::annul) y la verificación anulada queda en
--                                           inventory_verification_history con el mismo verification_id
--   mobile_sync_photos                    evidencias subidas por op (photo_uuid UNIQUE; máximo 3 por operación)
-- Si encuentra la 015 aplicada en parte (fallo anterior), se detiene y pide ejecutar el rollback (que tolera estados
-- parciales) antes de volver a aplicarla.
-- Rollback: 015_movil_sincronizacion_rollback.sql

SET NAMES utf8mb4;
SET SESSION sql_mode = 'STRICT_TRANS_TABLES,NO_ENGINE_SUBSTITUTION';

DELIMITER //
BEGIN NOT ATOMIC
    DECLARE partes INT DEFAULT 0;
    IF (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()
            AND TABLE_NAME IN ('inventory_campaign_assignments', 'inventory_campaign_assignment_assets', 'mobile_devices')) < 3 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Migracion 015: requiere la migracion 014';
    END IF;
    -- Objetos que crea la 015: si existen todos, ya está aplicada; si existen algunos, quedó a medias
    SET partes = (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('mobile_sync_operations', 'mobile_sync_photos'))
               + (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
                      AND ((TABLE_NAME = 'inventory_campaign_assignments' AND COLUMN_NAME IN ('updated_by', 'updated_at', 'revoke_reason'))
                        OR (TABLE_NAME = 'inventory_campaign_assignment_assets' AND COLUMN_NAME = 'active_campaign_id')))
               + (SELECT COUNT(*) FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = DATABASE() AND TRIGGER_NAME LIKE 'trg\_assign\_%');
    IF partes = 11 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Migracion 015: ya aplicada';
    END IF;
    IF partes > 0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Migracion 015: aplicada EN PARTE (fallo anterior). Ejecute 015_movil_sincronizacion_rollback.sql y vuelva a aplicarla';
    END IF;
    IF (SELECT COUNT(*) FROM `inventory_campaign_assignments` WHERE `scope_type` = 'CAMPANA' AND (`notes` IS NULL OR TRIM(`notes`) = '')) > 0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Migracion 015: hay asignaciones CAMPANA sin nota de autorizacion; completarlas antes';
    END IF;
    -- La unicidad no podría crearse si un bien ya está en dos listas ACTIVAS de la misma campaña: resolverlo antes
    IF (SELECT COUNT(*) FROM (SELECT s.campaign_id, x.asset_id FROM `inventory_campaign_assignment_assets` x
            JOIN `inventory_campaign_assignments` s ON s.id = x.assignment_id WHERE s.status = 'ACTIVA'
            GROUP BY s.campaign_id, x.asset_id HAVING COUNT(*) > 1) d) > 0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Migracion 015: hay bienes en mas de una lista ACTIVA de la misma campana; resolverlos antes';
    END IF;
END //
DELIMITER ;

ALTER TABLE `inventory_campaign_assignments`
    ADD COLUMN `updated_by` INT(10) UNSIGNED DEFAULT NULL AFTER `assigned_at`,
    ADD COLUMN `updated_at` DATETIME DEFAULT NULL AFTER `updated_by`,
    ADD COLUMN `revoke_reason` VARCHAR(255) DEFAULT NULL AFTER `revoked_at`,
    ADD UNIQUE KEY `uq_assign_id_campaign` (`id`, `campaign_id`),
    ADD CONSTRAINT `fk_assign_updated_by` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
    ADD CONSTRAINT `chk_assign_campana_autorizada` CHECK (`scope_type` <> 'CAMPANA' OR (`notes` IS NOT NULL AND TRIM(`notes`) <> ''));

ALTER TABLE `inventory_campaign_assignment_assets`
    ADD COLUMN `active_campaign_id` INT(11) DEFAULT NULL AFTER `asset_id`;

-- Valor inicial de las filas existentes (en una base sin asignaciones no cambia nada)
UPDATE `inventory_campaign_assignment_assets` x
JOIN `inventory_campaign_assignments` s ON s.id = x.assignment_id
SET x.`active_campaign_id` = IF(s.`status` = 'ACTIVA', s.`campaign_id`, NULL);

ALTER TABLE `inventory_campaign_assignment_assets`
    ADD UNIQUE KEY `uq_assign_asset_active` (`active_campaign_id`, `asset_id`),
    ADD CONSTRAINT `fk_assign_asset_campaign` FOREIGN KEY (`assignment_id`, `active_campaign_id`)
        REFERENCES `inventory_campaign_assignments` (`id`, `campaign_id`) ON DELETE RESTRICT ON UPDATE RESTRICT;

DELIMITER //
-- El bien toma la campaña de su asignación sólo si está ACTIVA (no se confía en el valor que envíe la aplicación)
CREATE TRIGGER `trg_assign_assets_bi` BEFORE INSERT ON `inventory_campaign_assignment_assets` FOR EACH ROW
BEGIN
    SET NEW.`active_campaign_id` = (SELECT IF(s.`status` = 'ACTIVA', s.`campaign_id`, NULL)
                                    FROM `inventory_campaign_assignments` s WHERE s.`id` = NEW.`assignment_id`);
END //
CREATE TRIGGER `trg_assign_assets_bu` BEFORE UPDATE ON `inventory_campaign_assignment_assets` FOR EACH ROW
BEGIN
    SET NEW.`active_campaign_id` = (SELECT IF(s.`status` = 'ACTIVA', s.`campaign_id`, NULL)
                                    FROM `inventory_campaign_assignments` s WHERE s.`id` = NEW.`assignment_id`);
END //
-- Al revocar (o reactivar) una asignación, sus bienes dejan de (o vuelven a) participar en la unicidad
CREATE TRIGGER `trg_assign_au` AFTER UPDATE ON `inventory_campaign_assignments` FOR EACH ROW
BEGIN
    IF NOT (NEW.`status` <=> OLD.`status`) THEN
        UPDATE `inventory_campaign_assignment_assets`
        SET `active_campaign_id` = IF(NEW.`status` = 'ACTIVA', NEW.`campaign_id`, NULL)
        WHERE `assignment_id` = NEW.`id`;
    END IF;
END //
-- Las asignaciones dinámicas (OFICINA, UBICACION, CAMPANA) no se pueden proteger con un índice: ya no se crean.
-- Sólo un mantenimiento expreso (SET @asignaciones_mantenimiento = 'AUTORIZADO') puede hacerlo.
CREATE TRIGGER `trg_assign_bi` BEFORE INSERT ON `inventory_campaign_assignments` FOR EACH ROW
BEGIN
    IF NEW.`scope_type` <> 'LISTA' AND COALESCE(@asignaciones_mantenimiento, '') <> 'AUTORIZADO' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Asignaciones: solo se crean por lista de bienes (exclusividad por campana)';
    END IF;
END //
CREATE TRIGGER `trg_assign_bu` BEFORE UPDATE ON `inventory_campaign_assignments` FOR EACH ROW
BEGIN
    IF NEW.`scope_type` <> OLD.`scope_type` AND NEW.`scope_type` <> 'LISTA' AND COALESCE(@asignaciones_mantenimiento, '') <> 'AUTORIZADO' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Asignaciones: no se puede cambiar a un alcance dinamico';
    END IF;
END //
DELIMITER ;

CREATE TABLE `mobile_sync_operations` (
    `id` BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
    `op_uuid` CHAR(36) NOT NULL COMMENT 'UUID v4 generado por la app al guardar la operación (idempotencia)',
    `op_type` ENUM('VERIFY') NOT NULL DEFAULT 'VERIFY',
    `user_id` INT(10) UNSIGNED NOT NULL,
    `device_id` INT(10) UNSIGNED NOT NULL,
    `campaign_id` INT(11) NOT NULL,
    `asset_id` INT(10) UNSIGNED NOT NULL,
    `payload_hash` CHAR(64) NOT NULL COMMENT 'SHA-256 del contenido: el mismo op_uuid con otro contenido se rechaza',
    `status` ENUM('SINCRONIZADA','CONFLICTO','RECHAZADA') NOT NULL,
    `http_code` SMALLINT(5) UNSIGNED NOT NULL,
    `error_code` VARCHAR(50) DEFAULT NULL,
    `result_json` LONGTEXT NOT NULL CHECK (json_valid(`result_json`)),
    `verification_id` INT(11) DEFAULT NULL COMMENT 'verificación creada; si la web la anula, sigue en inventory_verification_history (mismo id)',
    `device_created_at` VARCHAR(40) DEFAULT NULL COMMENT 'hora del teléfono al guardar (informativa; la oficial es verified_at del servidor)',
    `received_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_mobile_sync_op` (`op_uuid`),
    KEY `idx_mobile_sync_user` (`user_id`, `received_at`),
    KEY `idx_mobile_sync_campaign_asset` (`campaign_id`, `asset_id`),
    KEY `idx_mobile_sync_verification` (`verification_id`),
    CONSTRAINT `fk_mobile_sync_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT `fk_mobile_sync_device` FOREIGN KEY (`device_id`) REFERENCES `mobile_devices` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT `fk_mobile_sync_campaign` FOREIGN KEY (`campaign_id`) REFERENCES `inventory_campaigns` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT `fk_mobile_sync_asset` FOREIGN KEY (`asset_id`) REFERENCES `assets` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT `chk_mobile_sync_aceptada` CHECK (`status` <> 'SINCRONIZADA' OR `verification_id` IS NOT NULL)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='INVENT Mobile: operaciones recibidas (una por op_uuid) y su resultado definitivo';

CREATE TABLE `mobile_sync_photos` (
    `id` INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
    `photo_uuid` CHAR(36) NOT NULL,
    `sync_operation_id` BIGINT(20) UNSIGNED NOT NULL,
    `asset_photo_id` INT(10) UNSIGNED DEFAULT NULL COMMENT 'evidencia en asset_photos (nunca la foto principal del bien)',
    `photo_path` VARCHAR(255) NOT NULL,
    `received_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_mobile_sync_photo` (`photo_uuid`),
    KEY `idx_mobile_sync_photo_op` (`sync_operation_id`),
    CONSTRAINT `fk_mobile_sync_photo_op` FOREIGN KEY (`sync_operation_id`) REFERENCES `mobile_sync_operations` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT `fk_mobile_sync_photo_asset_photo` FOREIGN KEY (`asset_photo_id`) REFERENCES `asset_photos` (`id`) ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='INVENT Mobile: evidencias fotográficas recibidas por operación (idempotencia por photo_uuid)';
