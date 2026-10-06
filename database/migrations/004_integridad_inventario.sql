-- 004 · Fase 2 · Integridad referencial del inventario y del registrador del bien
-- Fecha: 2026-10-06 · Rama: fix/diagnostico-2026-10
-- Efecto:
--   1. Alinea los tipos de las columnas de inventario con las PK referenciadas (INT UNSIGNED),
--      requisito para declarar las claves foráneas. Los valores no cambian (no hay negativos).
--   2. Declara claves foráneas ON DELETE RESTRICT ON UPDATE RESTRICT (nunca CASCADE):
--      un padre con hijos no puede borrarse físicamente. Los padres (bienes, oficinas, responsables,
--      usuarios) usan borrado lógico y las campañas no se eliminan desde la aplicación, así que el
--      comportamiento actual no cambia; sólo se impide que aparezcan huérfanos por otras vías.
-- Precondición verificada el 2026-10-06 en db_patrimonio: 0 huérfanos en todas las columnas.
-- Si el ALTER falla con el error 1452, existe un huérfano: NO borrarlo; listarlo con
--   php database/tools/diagnostico_calidad.php y resolverlo manualmente.
-- No modifica datos.

SET SESSION sql_mode = 'STRICT_TRANS_TABLES,NO_ENGINE_SUBSTITUTION';

ALTER TABLE `inventory_campaigns`
    MODIFY `created_by` INT(10) UNSIGNED NULL DEFAULT NULL,
    ADD KEY `idx_created_by` (`created_by`),
    ADD CONSTRAINT `fk_campaigns_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`)
        ON DELETE RESTRICT ON UPDATE RESTRICT;

ALTER TABLE `inventory_verifications`
    MODIFY `asset_id` INT(10) UNSIGNED NOT NULL,
    MODIFY `office_id` INT(10) UNSIGNED NULL DEFAULT NULL,
    MODIFY `responsible_id` INT(10) UNSIGNED NULL DEFAULT NULL,
    MODIFY `verified_by` INT(10) UNSIGNED NULL DEFAULT NULL,
    ADD KEY `idx_office` (`office_id`),
    ADD KEY `idx_responsible` (`responsible_id`),
    ADD KEY `idx_verified_by` (`verified_by`),
    ADD CONSTRAINT `fk_verif_campaign` FOREIGN KEY (`campaign_id`) REFERENCES `inventory_campaigns` (`id`)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    ADD CONSTRAINT `fk_verif_asset` FOREIGN KEY (`asset_id`) REFERENCES `assets` (`id`)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    ADD CONSTRAINT `fk_verif_office` FOREIGN KEY (`office_id`) REFERENCES `offices` (`id`)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    ADD CONSTRAINT `fk_verif_responsible` FOREIGN KEY (`responsible_id`) REFERENCES `responsibles` (`id`)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    ADD CONSTRAINT `fk_verif_verified_by` FOREIGN KEY (`verified_by`) REFERENCES `users` (`id`)
        ON DELETE RESTRICT ON UPDATE RESTRICT;

ALTER TABLE `assets`
    ADD KEY `idx_created_by` (`created_by`),
    ADD CONSTRAINT `fk_assets_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`)
        ON DELETE RESTRICT ON UPDATE RESTRICT;
