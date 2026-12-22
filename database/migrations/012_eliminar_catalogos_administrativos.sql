-- 012 · Fase 14 · Eliminación de los catálogos administrativos de AVALON
-- Fecha: 2026-10-09 · Rama: fix/diagnostico-2026-10 · Autorizada por el usuario (Fase 14)
-- Efecto: DROP TABLE de subgroups, groups, funding_sources, cost_centers, accounting_accounts, asset_accounts y
--   sunass_classes (catálogos sin pantallas ni código desde la Fase 13). La FK subgroups_ibfk_1 (→ groups) desaparece
--   con subgroups, que se elimina antes que groups.
-- NO elimina discharge_reasons ni los catálogos operativos (asset_categories, offices, responsibles, locations), ni
--   usuarios, roles, permisos, bienes, movimientos, campañas, verificaciones, fotografías o auditoría.
-- Seguridad: si ninguna de las 7 tablas existe, informa «ya aplicada»; ABORTA si alguna FK de OTRA tabla todavía las
--   referencia (p. ej., assets antes de aplicar la 011).
-- Rollback: 012_…_rollback.sql re-crea las tablas VACÍAS con su definición original; los datos sólo se recuperan del
--   respaldo previo a la Fase 14. Orden: 010 → 011 → 012.

SET NAMES utf8mb4;
SET SESSION sql_mode = 'STRICT_TRANS_TABLES,NO_ENGINE_SUBSTITUTION';

DELIMITER //
BEGIN NOT ATOMIC
    IF (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN
            ('subgroups','groups','funding_sources','cost_centers','accounting_accounts','asset_accounts','sunass_classes')) = 0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Migracion 012: los catalogos administrativos ya no existen (migracion ya aplicada)';
    END IF;
    IF (SELECT COUNT(*) FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE()
            AND REFERENCED_TABLE_NAME IN ('subgroups','groups','funding_sources','cost_centers','accounting_accounts','asset_accounts','sunass_classes')
            AND NOT (TABLE_NAME = 'subgroups' AND REFERENCED_TABLE_NAME = 'groups')) > 0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Migracion 012 abortada: otra tabla todavia referencia un catalogo administrativo (aplicar antes la 011)';
    END IF;
END //
DELIMITER ;

DROP TABLE IF EXISTS `subgroups`;
DROP TABLE IF EXISTS `groups`;
DROP TABLE IF EXISTS `funding_sources`;
DROP TABLE IF EXISTS `cost_centers`;
DROP TABLE IF EXISTS `accounting_accounts`;
DROP TABLE IF EXISTS `asset_accounts`;
DROP TABLE IF EXISTS `sunass_classes`;
