-- 011 rollback · Re-crea en `assets` las 37 columnas administrativas, en su posición original, VACÍAS (valores por defecto),
-- con sus índices y FKs (assets_ibfk_1 → subgroups, assets_ibfk_5 → funding_sources).
-- Requisito: las tablas subgroups y funding_sources deben existir (aplicar antes el rollback de la 012).
-- LOS VALORES NO SE RESTAURAN: sólo están en el respaldo previo a la Fase 14
--   (C:\respaldos\patrimonio\db_patrimonio_pre_fase14_*.sql; ver docs/FASE14_ELIMINACION_ESTRUCTURA_ADMINISTRATIVA.md).
-- Seguridad: ABORTA si assets ya tiene alguna de las columnas o si faltan las tablas referenciadas.

SET NAMES utf8mb4;
SET SESSION sql_mode = 'STRICT_TRANS_TABLES,NO_ENGINE_SUBSTITUTION';

DELIMITER //
BEGIN NOT ATOMIC
    IF (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'assets'
            AND COLUMN_NAME IN ('previous_code','subgroup_id','historical_cost','funding_source_id','is_excluded_abc')) > 0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Rollback 011: assets ya tiene columnas administrativas (nada que revertir)';
    END IF;
    IF (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('subgroups', 'funding_sources')) <> 2 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Rollback 011 abortado: faltan subgroups o funding_sources (aplicar antes el rollback de la 012)';
    END IF;
END //
DELIMITER ;

ALTER TABLE `assets`
    ADD COLUMN `previous_code` VARCHAR(100) DEFAULT NULL AFTER `custom_code`,
    ADD COLUMN `correlative` VARCHAR(20) DEFAULT NULL AFTER `previous_code`,
    ADD COLUMN `subgroup_id` INT(10) UNSIGNED DEFAULT NULL AFTER `correlative`,
    ADD COLUMN `acquisition_date` DATE DEFAULT NULL AFTER `entry_date`,
    ADD COLUMN `delivery_date` DATE DEFAULT NULL AFTER `acquisition_date`,
    ADD COLUMN `useful_life` INT(10) UNSIGNED DEFAULT 0 AFTER `delivery_date`,
    ADD COLUMN `cost_center_code` VARCHAR(50) DEFAULT NULL AFTER `location_id`,
    ADD COLUMN `cost_center_desc` VARCHAR(255) DEFAULT NULL AFTER `cost_center_code`,
    ADD COLUMN `asset_account` VARCHAR(50) DEFAULT NULL AFTER `cost_center_desc`,
    ADD COLUMN `asset_account_desc` VARCHAR(255) DEFAULT NULL AFTER `asset_account`,
    ADD COLUMN `accounting_class` VARCHAR(255) DEFAULT NULL AFTER `asset_account_desc`,
    ADD COLUMN `historical_cost` DECIMAL(15,2) DEFAULT 0.00 AFTER `accounting_class`,
    ADD COLUMN `improvements` DECIMAL(15,2) DEFAULT 0.00 AFTER `historical_cost`,
    ADD COLUMN `book_value` DECIMAL(15,2) DEFAULT 0.00 AFTER `improvements`,
    ADD COLUMN `residual_value` DECIMAL(15,2) DEFAULT 0.00 AFTER `book_value`,
    ADD COLUMN `depreciation_account_39` VARCHAR(50) DEFAULT NULL AFTER `residual_value`,
    ADD COLUMN `depreciation_account_68` VARCHAR(50) DEFAULT NULL AFTER `depreciation_account_39`,
    ADD COLUMN `depreciation_percentage` DECIMAL(5,2) DEFAULT 0.00 AFTER `depreciation_account_68`,
    ADD COLUMN `accumulated_depreciation_prior` DECIMAL(15,2) DEFAULT 0.00 AFTER `depreciation_percentage`,
    ADD COLUMN `last_depreciation_date` DATE DEFAULT NULL AFTER `accumulated_depreciation_prior`,
    ADD COLUMN `current_depreciation` DECIMAL(15,2) DEFAULT 0.00 AFTER `last_depreciation_date`,
    ADD COLUMN `net_value` DECIMAL(15,2) DEFAULT 0.00 AFTER `current_depreciation`,
    ADD COLUMN `depreciation_cost_center` VARCHAR(100) DEFAULT NULL AFTER `net_value`,
    ADD COLUMN `sunass_class` VARCHAR(50) DEFAULT NULL AFTER `depreciation_cost_center`,
    ADD COLUMN `sunass_class_desc` VARCHAR(255) DEFAULT NULL AFTER `sunass_class`,
    ADD COLUMN `service_type` VARCHAR(100) DEFAULT NULL AFTER `sunass_class_desc`,
    ADD COLUMN `origin_modality` VARCHAR(100) DEFAULT NULL AFTER `service_type`,
    ADD COLUMN `regulatory_type` VARCHAR(100) DEFAULT NULL AFTER `origin_modality`,
    ADD COLUMN `snt_type_code` VARCHAR(50) DEFAULT NULL AFTER `regulatory_type`,
    ADD COLUMN `entry_type` VARCHAR(100) DEFAULT NULL AFTER `snt_type_code`,
    ADD COLUMN `entry_document` VARCHAR(100) DEFAULT NULL AFTER `entry_type`,
    ADD COLUMN `entry_document_number` VARCHAR(100) DEFAULT NULL AFTER `entry_document`,
    ADD COLUMN `is_insured` TINYINT(1) DEFAULT 0 AFTER `archive_observations`,
    ADD COLUMN `is_revalued` TINYINT(1) DEFAULT 0 AFTER `is_insured`,
    ADD COLUMN `is_in_progress` TINYINT(1) DEFAULT 0 AFTER `is_revalued`,
    ADD COLUMN `is_excluded_abc` TINYINT(1) DEFAULT 0 AFTER `is_in_progress`,
    ADD COLUMN `funding_source_id` INT(10) UNSIGNED DEFAULT NULL AFTER `is_excluded_abc`;

ALTER TABLE `assets`
    ADD KEY `subgroup_id` (`subgroup_id`),
    ADD KEY `funding_source_id` (`funding_source_id`),
    ADD CONSTRAINT `assets_ibfk_1` FOREIGN KEY (`subgroup_id`) REFERENCES `subgroups` (`id`),
    ADD CONSTRAINT `assets_ibfk_5` FOREIGN KEY (`funding_source_id`) REFERENCES `funding_sources` (`id`);
