-- 008 · Fase 9 · Conciliación del padrón contra AVALON (soporte estructural mínimo)
-- Fecha: 2026-10-07 · Rama: fix/diagnostico-2026-10
-- ADITIVA: no elimina columnas, tablas, FKs ni datos. Efecto:
--   1. assets.responsible_id, office_id y location_id admiten NULL (= PENDIENTE). El Excel de AVALON no tiene oficina
--      para 124 bienes, responsable para 4 ni ubicación física para ninguno; INVENT les había puesto valores de
--      demostración (TI-001, 11111111, SEDE-CENTRAL). Las FKs RESTRICT se conservan.
--   2. Condición física: + 'Para Reparación' y 'Para Baja' (valores de AVALON que la carga anterior convirtió en
--      'Bueno') en assets, inventory_verifications e inventory_verification_history. No son estados operativos.
-- No modifica datos: la conciliación la hace database/tools/conciliacion_fase9.php (con respaldo, simulación y auditoría).

SET SESSION sql_mode = 'STRICT_TRANS_TABLES,NO_ENGINE_SUBSTITUTION';

ALTER TABLE `assets`
    MODIFY `responsible_id` INT(10) UNSIGNED NULL DEFAULT NULL,
    MODIFY `office_id` INT(10) UNSIGNED NULL DEFAULT NULL,
    MODIFY `location_id` INT(10) UNSIGNED NULL DEFAULT NULL,
    MODIFY `asset_status` ENUM('Bueno','Regular','Malo','Chatarra','Para Reparación','Para Baja') NOT NULL DEFAULT 'Bueno';

ALTER TABLE `inventory_verifications`
    MODIFY `asset_status` ENUM('Bueno','Regular','Malo','Chatarra','Para Reparación','Para Baja') NOT NULL DEFAULT 'Bueno';

ALTER TABLE `inventory_verification_history`
    MODIFY `asset_status` ENUM('Bueno','Regular','Malo','Chatarra','Para Reparación','Para Baja') NOT NULL;
