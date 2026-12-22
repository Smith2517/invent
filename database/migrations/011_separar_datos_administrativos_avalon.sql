-- 011 · Fase 14 · Eliminación de las 37 columnas administrativas de AVALON de `assets`
-- Fecha: 2026-10-09 · Rama: fix/diagnostico-2026-10 · Autorizada por el usuario (Fase 14)
-- (Reescrita en la Fase 14: la versión preparada en la Fase 13 las trasladaba a `assets_avalon_admin`; por decisión del
--  usuario ya no se conservan en la aplicación. Esa versión nunca se aplicó en db_patrimonio ni en db_patrimonio_test.)
--
-- Efecto: quita de `assets` las FKs assets_ibfk_1 (→ subgroups) y assets_ibfk_5 (→ funding_sources), sus índices y las
--   37 columnas administrativas (grupo/subgrupo, correlativo, fechas de adquisición y entrega, vida útil, centro de costo,
--   cuentas, valores contables, depreciación, SUNASS, modalidad, documentos de ingreso, indicadores y fuente).
-- NO toca ninguna columna física/operativa de los bienes (código, nombre, categoría, marca, modelo, serie,
--   características, responsable, oficina, ubicación, condición, estado operativo, fechas de ingreso y baja, baja,
--   archivamiento, observaciones, fotografía, QR, auditoría), ni otras tablas.
-- Seguridad: si las 37 columnas ya no existen, informa «ya aplicada» y no hace nada (SIGNAL); si sólo existen algunas
--   (estructura inesperada), ABORTA.
-- Rollback: 011_…_rollback.sql re-crea las columnas VACÍAS (valores por defecto). Los valores eliminados sólo se recuperan
--   del respaldo previo a la Fase 14 (docs/FASE14_ELIMINACION_ESTRUCTURA_ADMINISTRATIVA.md).
-- Orden: 010 → 011 → 012.

SET NAMES utf8mb4;
SET SESSION sql_mode = 'STRICT_TRANS_TABLES,NO_ENGINE_SUBSTITUTION';

DELIMITER //
BEGIN NOT ATOMIC
    DECLARE n INT DEFAULT (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'assets'
        AND COLUMN_NAME IN ('previous_code','correlative','subgroup_id','acquisition_date','delivery_date','useful_life','cost_center_code',
            'cost_center_desc','asset_account','asset_account_desc','accounting_class','historical_cost','improvements','book_value',
            'residual_value','depreciation_account_39','depreciation_account_68','depreciation_percentage',
            'accumulated_depreciation_prior','last_depreciation_date','current_depreciation','net_value','depreciation_cost_center',
            'sunass_class','sunass_class_desc','service_type','origin_modality','regulatory_type','snt_type_code','entry_type',
            'entry_document','entry_document_number','is_insured','is_revalued','is_in_progress','is_excluded_abc','funding_source_id'));
    IF n = 0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Migracion 011: las columnas administrativas ya no existen (migracion ya aplicada)';
    END IF;
    IF n <> 37 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Migracion 011 abortada: assets no tiene exactamente las 37 columnas administrativas esperadas';
    END IF;
END //
DELIMITER ;

ALTER TABLE `assets`
    DROP FOREIGN KEY `assets_ibfk_1`,
    DROP FOREIGN KEY `assets_ibfk_5`;
ALTER TABLE `assets`
    DROP KEY `subgroup_id`,
    DROP KEY `funding_source_id`,
    DROP COLUMN `previous_code`, DROP COLUMN `correlative`, DROP COLUMN `subgroup_id`, DROP COLUMN `acquisition_date`,
    DROP COLUMN `delivery_date`, DROP COLUMN `useful_life`, DROP COLUMN `cost_center_code`, DROP COLUMN `cost_center_desc`,
    DROP COLUMN `asset_account`, DROP COLUMN `asset_account_desc`, DROP COLUMN `accounting_class`, DROP COLUMN `historical_cost`,
    DROP COLUMN `improvements`, DROP COLUMN `book_value`, DROP COLUMN `residual_value`, DROP COLUMN `depreciation_account_39`,
    DROP COLUMN `depreciation_account_68`, DROP COLUMN `depreciation_percentage`, DROP COLUMN `accumulated_depreciation_prior`,
    DROP COLUMN `last_depreciation_date`, DROP COLUMN `current_depreciation`, DROP COLUMN `net_value`,
    DROP COLUMN `depreciation_cost_center`, DROP COLUMN `sunass_class`, DROP COLUMN `sunass_class_desc`, DROP COLUMN `service_type`,
    DROP COLUMN `origin_modality`, DROP COLUMN `regulatory_type`, DROP COLUMN `snt_type_code`, DROP COLUMN `entry_type`,
    DROP COLUMN `entry_document`, DROP COLUMN `entry_document_number`, DROP COLUMN `is_insured`, DROP COLUMN `is_revalued`,
    DROP COLUMN `is_in_progress`, DROP COLUMN `is_excluded_abc`, DROP COLUMN `funding_source_id`;
