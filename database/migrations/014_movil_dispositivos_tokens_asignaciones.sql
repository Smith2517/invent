-- 014 · INVENT Mobile (Fase 2) · Dispositivos, tokens de la API móvil y asignación de campañas
-- Fecha: 2026-10-09 · Rama: fix/diagnostico-2026-10
-- ESTADO: PREPARADA. NO aplicar en db_patrimonio sin autorización expresa (sólo se aplicó en la base aislada de pruebas
-- db_patrimonio_mobile_test). Mientras no se aplique, la API /api/mobile/* responde 503 (MOBILE_API_UNAVAILABLE) y el
-- sistema web funciona igual que hoy.
-- ADITIVA: sólo crea 4 tablas nuevas. No modifica ni borra tablas, columnas ni datos existentes.
--   mobile_devices                        dispositivo (instalación de la app) de un usuario; revocable
--   mobile_api_tokens                     tokens de acceso (60 min) y de renovación (7 días, rotativos); sólo el hash SHA-256
--   inventory_campaign_assignments        asignación de una campaña a un usuario: CAMPANA | OFICINA | UBICACION | LISTA
--   inventory_campaign_assignment_assets  bienes de una asignación de tipo LISTA
-- La asignación sólo restringe la APP MÓVIL; el acceso web a las campañas (INVENTORY_*) no cambia.
-- Seguridad: si las tablas ya existen, informa «ya aplicada» y no hace nada.
-- Rollback: 014_movil_dispositivos_tokens_asignaciones_rollback.sql

SET NAMES utf8mb4;
SET SESSION sql_mode = 'STRICT_TRANS_TABLES,NO_ENGINE_SUBSTITUTION';

DELIMITER //
BEGIN NOT ATOMIC
    IF (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN
            ('mobile_devices', 'mobile_api_tokens', 'inventory_campaign_assignments', 'inventory_campaign_assignment_assets')) > 0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Migracion 014: las tablas moviles ya existen (migracion ya aplicada)';
    END IF;
END //
DELIMITER ;

CREATE TABLE `mobile_devices` (
    `id` INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
    `device_uuid` CHAR(36) NOT NULL COMMENT 'UUID v4 generado por la app en la instalación (no es un identificador de hardware)',
    `user_id` INT(10) UNSIGNED NOT NULL,
    `name` VARCHAR(100) DEFAULT NULL,
    `model` VARCHAR(100) DEFAULT NULL,
    `os_version` VARCHAR(50) DEFAULT NULL,
    `app_version` VARCHAR(30) DEFAULT NULL,
    `status` ENUM('ACTIVO','REVOCADO') NOT NULL DEFAULT 'ACTIVO',
    `registered_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `last_seen_at` DATETIME DEFAULT NULL,
    `revoked_at` DATETIME DEFAULT NULL,
    `revoked_by` INT(10) UNSIGNED DEFAULT NULL,
    `revoke_reason` VARCHAR(255) DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_mobile_device_user` (`device_uuid`, `user_id`),
    KEY `idx_mobile_device_user` (`user_id`, `status`),
    CONSTRAINT `fk_mobile_device_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT `fk_mobile_device_revoked_by` FOREIGN KEY (`revoked_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT `chk_mobile_device_revocado` CHECK (`status` = 'ACTIVO' OR `revoked_at` IS NOT NULL)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='INVENT Mobile: instalaciones de la app por usuario (revocables)';

CREATE TABLE `mobile_api_tokens` (
    `id` BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` INT(10) UNSIGNED NOT NULL,
    `device_id` INT(10) UNSIGNED NOT NULL,
    `token_type` ENUM('ACCESS','REFRESH') NOT NULL,
    `token_hash` CHAR(64) NOT NULL COMMENT 'SHA-256 (hex) del token; el token en claro nunca se guarda',
    `family_id` CHAR(36) NOT NULL COMMENT 'sesión móvil: todos los tokens emitidos desde un mismo login',
    `online_auth_at` DATETIME NOT NULL COMMENT 'última autenticación válida en línea (login o renovación): ancla de los 7 días offline',
    `expires_at` DATETIME NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `last_used_at` DATETIME DEFAULT NULL,
    `revoked_at` DATETIME DEFAULT NULL,
    `revoke_reason` VARCHAR(50) DEFAULT NULL COMMENT 'ROTADO | LOGOUT | DISPOSITIVO_REVOCADO | REUTILIZACION | USUARIO_INACTIVO',
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_mobile_token_hash` (`token_hash`),
    KEY `idx_mobile_token_family` (`family_id`),
    KEY `idx_mobile_token_device` (`device_id`, `token_type`),
    KEY `idx_mobile_token_user` (`user_id`),
    CONSTRAINT `fk_mobile_token_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT `fk_mobile_token_device` FOREIGN KEY (`device_id`) REFERENCES `mobile_devices` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='INVENT Mobile: tokens de acceso y de renovación (sólo hash)';

CREATE TABLE `inventory_campaign_assignments` (
    `id` INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
    `campaign_id` INT(11) NOT NULL,
    `user_id` INT(10) UNSIGNED NOT NULL,
    `scope_type` ENUM('CAMPANA','OFICINA','UBICACION','LISTA') NOT NULL,
    `office_id` INT(10) UNSIGNED DEFAULT NULL,
    `location_id` INT(10) UNSIGNED DEFAULT NULL,
    `status` ENUM('ACTIVA','REVOCADA') NOT NULL DEFAULT 'ACTIVA',
    `notes` VARCHAR(255) DEFAULT NULL,
    `assigned_by` INT(10) UNSIGNED NOT NULL,
    `assigned_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `revoked_by` INT(10) UNSIGNED DEFAULT NULL,
    `revoked_at` DATETIME DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_assign_user_campaign` (`user_id`, `campaign_id`, `status`),
    KEY `idx_assign_campaign` (`campaign_id`),
    KEY `idx_assign_office` (`office_id`),
    KEY `idx_assign_location` (`location_id`),
    CONSTRAINT `fk_assign_campaign` FOREIGN KEY (`campaign_id`) REFERENCES `inventory_campaigns` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT `fk_assign_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT `fk_assign_office` FOREIGN KEY (`office_id`) REFERENCES `offices` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT `fk_assign_location` FOREIGN KEY (`location_id`) REFERENCES `locations` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT `fk_assign_assigned_by` FOREIGN KEY (`assigned_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT `fk_assign_revoked_by` FOREIGN KEY (`revoked_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
    -- Coherencia del alcance: OFICINA sólo con office_id; UBICACION sólo con location_id; CAMPANA y LISTA sin ninguno
    CONSTRAINT `chk_assign_scope` CHECK (
        (`scope_type` = 'OFICINA'   AND `office_id` IS NOT NULL AND `location_id` IS NULL) OR
        (`scope_type` = 'UBICACION' AND `location_id` IS NOT NULL AND `office_id` IS NULL) OR
        (`scope_type` IN ('CAMPANA','LISTA') AND `office_id` IS NULL AND `location_id` IS NULL)),
    CONSTRAINT `chk_assign_revocada` CHECK (`status` = 'ACTIVA' OR `revoked_at` IS NOT NULL)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='INVENT Mobile: asignación explícita de campañas a inventariadores (sólo restringe la app)';

CREATE TABLE `inventory_campaign_assignment_assets` (
    `id` INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
    `assignment_id` INT(10) UNSIGNED NOT NULL,
    `asset_id` INT(10) UNSIGNED NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_assign_asset` (`assignment_id`, `asset_id`),
    KEY `idx_assign_asset_asset` (`asset_id`),
    CONSTRAINT `fk_assign_asset_assignment` FOREIGN KEY (`assignment_id`) REFERENCES `inventory_campaign_assignments` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT `fk_assign_asset_asset` FOREIGN KEY (`asset_id`) REFERENCES `assets` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='INVENT Mobile: bienes de las asignaciones de tipo LISTA (incluye bienes sin oficina o sin ubicación)';
