-- 005 · Fase 4 · Cierre de campañas e historial de verificaciones de inventario
-- Fecha: 2026-10-06 · Rama: fix/diagnostico-2026-10
-- Efecto:
--   1. inventory_campaigns: closed_at / closed_by (quién y cuándo cerró la campaña). Hasta ahora no existía cierre
--      (auditoría §18.1 y §18.8). Los valores de `status` no cambian: siguen siendo OPEN y CLOSED.
--   2. inventory_verification_history: copia de una verificación ANTES de que se reemplace (nueva constatación del
--      mismo bien en la misma campaña) o se anule ("revertir"). Hasta ahora ambas operaciones destruían el dato
--      (UPDATE sobre la fila o DELETE físico). La tabla inventory_verifications sigue guardando la verificación
--      vigente (UNIQUE campaña + bien, sin cambios).
--   FKs ON DELETE RESTRICT (nunca CASCADE). No modifica datos existentes.

SET SESSION sql_mode = 'STRICT_TRANS_TABLES,NO_ENGINE_SUBSTITUTION';

ALTER TABLE `inventory_campaigns`
    ADD COLUMN `closed_at` DATETIME NULL DEFAULT NULL AFTER `status`,
    ADD COLUMN `closed_by` INT(10) UNSIGNED NULL DEFAULT NULL AFTER `closed_at`,
    ADD KEY `idx_closed_by` (`closed_by`),
    ADD CONSTRAINT `fk_campaigns_closed_by` FOREIGN KEY (`closed_by`) REFERENCES `users` (`id`)
        ON DELETE RESTRICT ON UPDATE RESTRICT;

CREATE TABLE `inventory_verification_history` (
    `id`              INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
    `verification_id` INT(11) NOT NULL COMMENT 'id que tenía la verificación (puede ya no existir si fue anulada)',
    `campaign_id`     INT(11) NOT NULL,
    `asset_id`        INT(10) UNSIGNED NOT NULL,
    `found`           TINYINT(1) NOT NULL,
    `asset_status`    ENUM('Bueno','Regular','Malo','Chatarra') NOT NULL,
    `office_id`       INT(10) UNSIGNED NULL DEFAULT NULL,
    `responsible_id`  INT(10) UNSIGNED NULL DEFAULT NULL,
    `observations`    TEXT NULL DEFAULT NULL,
    `verified_by`     INT(10) UNSIGNED NULL DEFAULT NULL,
    `verified_at`     DATETIME NULL DEFAULT NULL,
    `action`          ENUM('REEMPLAZADA','ANULADA') NOT NULL COMMENT 'REEMPLAZADA: se registró una nueva constatación; ANULADA: se revirtió a Pendiente',
    `reason`          VARCHAR(255) NULL DEFAULT NULL,
    `changed_by`      INT(10) UNSIGNED NULL DEFAULT NULL,
    `changed_at`      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_hist_campaign_asset` (`campaign_id`, `asset_id`),
    KEY `idx_hist_asset` (`asset_id`),
    KEY `idx_hist_office` (`office_id`),
    KEY `idx_hist_responsible` (`responsible_id`),
    KEY `idx_hist_verified_by` (`verified_by`),
    KEY `idx_hist_changed_by` (`changed_by`),
    CONSTRAINT `fk_hist_campaign` FOREIGN KEY (`campaign_id`) REFERENCES `inventory_campaigns` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT `fk_hist_asset` FOREIGN KEY (`asset_id`) REFERENCES `assets` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT `fk_hist_office` FOREIGN KEY (`office_id`) REFERENCES `offices` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT `fk_hist_responsible` FOREIGN KEY (`responsible_id`) REFERENCES `responsibles` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT `fk_hist_verified_by` FOREIGN KEY (`verified_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT `fk_hist_changed_by` FOREIGN KEY (`changed_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Fase 4: versiones anteriores de verificaciones reemplazadas o anuladas (no se borran)';
