-- 006 · Fase 5 · Movimientos e historial patrimonial (evoluciona la tabla existente `movements`; no crea otra)
-- Fecha: 2026-10-07 · Rama: fix/diagnostico-2026-10
-- Efecto:
--   1. Columnas nuevas, todas NULL (los 10 movimientos existentes NO se modifican: quedan con NULL = "dato no
--      registrado antes de la Fase 5"):
--        source          ADMINISTRATIVO (bienes) | INVENTARIO (toma de inventario): de dónde provino el movimiento.
--        campaign_id     campaña de inventario que lo originó (FK).
--        reason          motivo indicado por el usuario (opcional; la obligatoriedad es una regla de negocio no definida).
--        snapshot_before / snapshot_after  estado patrimonial del bien antes y después (JSON: código, custodio, oficina,
--                        local, condición, baja), con los nombres vigentes en ese momento, para no depender del estado actual.
--   2. FKs de origen/destino (custodio, oficina, local): de ON DELETE SET NULL a ON DELETE RESTRICT. Borrar físicamente
--      un catálogo ya no puede vaciar el historial (hoy los catálogos usan borrado lógico: no cambia el comportamiento).
--   3. Historial de sólo inserción: triggers que rechazan UPDATE y DELETE sobre `movements`. Única excepción explícita:
--      una sesión de mantenimiento que ejecute antes  SET @movimientos_mantenimiento = 'AUTORIZADO';
--      (uso: limpieza de la BD de pruebas o corrección supervisada fuera de la aplicación; la aplicación nunca la usa).
-- Precondición verificada el 2026-10-07 en db_patrimonio: 10 movimientos, 0 huérfanos, 0 triggers previos.

SET SESSION sql_mode = 'STRICT_TRANS_TABLES,NO_ENGINE_SUBSTITUTION';

ALTER TABLE `movements`
    ADD COLUMN `source` ENUM('ADMINISTRATIVO','INVENTARIO') NULL DEFAULT NULL AFTER `movement_type`,
    ADD COLUMN `campaign_id` INT(11) NULL DEFAULT NULL AFTER `source`,
    ADD COLUMN `reason` VARCHAR(255) NULL DEFAULT NULL AFTER `document_reference`,
    ADD COLUMN `snapshot_before` LONGTEXT NULL DEFAULT NULL CHECK (`snapshot_before` IS NULL OR JSON_VALID(`snapshot_before`)),
    ADD COLUMN `snapshot_after` LONGTEXT NULL DEFAULT NULL CHECK (`snapshot_after` IS NULL OR JSON_VALID(`snapshot_after`)),
    ADD KEY `idx_mov_campaign` (`campaign_id`),
    ADD CONSTRAINT `fk_mov_campaign` FOREIGN KEY (`campaign_id`) REFERENCES `inventory_campaigns` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT;

ALTER TABLE `movements`
    DROP FOREIGN KEY `movements_ibfk_2`,
    DROP FOREIGN KEY `movements_ibfk_3`,
    DROP FOREIGN KEY `movements_ibfk_4`,
    DROP FOREIGN KEY `movements_ibfk_5`,
    DROP FOREIGN KEY `movements_ibfk_6`,
    DROP FOREIGN KEY `movements_ibfk_7`;

ALTER TABLE `movements`
    ADD CONSTRAINT `movements_ibfk_2` FOREIGN KEY (`origin_responsible_id`) REFERENCES `responsibles` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
    ADD CONSTRAINT `movements_ibfk_3` FOREIGN KEY (`target_responsible_id`) REFERENCES `responsibles` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
    ADD CONSTRAINT `movements_ibfk_4` FOREIGN KEY (`origin_office_id`) REFERENCES `offices` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
    ADD CONSTRAINT `movements_ibfk_5` FOREIGN KEY (`target_office_id`) REFERENCES `offices` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
    ADD CONSTRAINT `movements_ibfk_6` FOREIGN KEY (`origin_location_id`) REFERENCES `locations` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
    ADD CONSTRAINT `movements_ibfk_7` FOREIGN KEY (`target_location_id`) REFERENCES `locations` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT;

DELIMITER //
CREATE TRIGGER `trg_movements_sin_update` BEFORE UPDATE ON `movements` FOR EACH ROW
BEGIN
    IF COALESCE(@movimientos_mantenimiento, '') <> 'AUTORIZADO' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'El historial de movimientos es de solo insercion: no se puede modificar';
    END IF;
END //
CREATE TRIGGER `trg_movements_sin_delete` BEFORE DELETE ON `movements` FOR EACH ROW
BEGIN
    IF COALESCE(@movimientos_mantenimiento, '') <> 'AUTORIZADO' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'El historial de movimientos es de solo insercion: no se puede eliminar';
    END IF;
END //
DELIMITER ;
