-- 012 rollback · Re-crea VACÍOS los catálogos administrativos de AVALON con su definición original (database/schema.sql
-- anterior a la Fase 14). LOS DATOS NO SE RESTAURAN: sólo están en el respaldo previo a la Fase 14
-- (C:\respaldos\patrimonio\db_patrimonio_pre_fase14_*.sql).
-- Seguridad: ABORTA si alguna de las 7 tablas ya existe.

SET NAMES utf8mb4;
SET SESSION sql_mode = 'STRICT_TRANS_TABLES,NO_ENGINE_SUBSTITUTION';

DELIMITER //
BEGIN NOT ATOMIC
    IF (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN
            ('subgroups','groups','funding_sources','cost_centers','accounting_accounts','asset_accounts','sunass_classes')) > 0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Rollback 012 abortado: algun catalogo administrativo ya existe';
    END IF;
END //
DELIMITER ;

CREATE TABLE `accounting_accounts` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(50) NOT NULL,
  `name` varchar(255) NOT NULL,
  `level` int(10) unsigned DEFAULT 1,
  `parent_code` varchar(50) DEFAULT NULL,
  `element` varchar(10) DEFAULT NULL,
  `element_desc` varchar(255) DEFAULT NULL,
  `balance_type` varchar(10) DEFAULT NULL,
  `account_type` varchar(50) DEFAULT NULL,
  `requires_cost_center` varchar(10) DEFAULT 'No',
  `equivalent_account` varchar(50) DEFAULT NULL,
  `budget_classifier` varchar(50) DEFAULT NULL,
  `funding_code` varchar(50) DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `asset_role` varchar(150) DEFAULT NULL,
  `linked_assets_count` int(10) unsigned DEFAULT 0,
  `in_patrimonio_config` tinyint(1) NOT NULL DEFAULT 0,
  `status` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_account_code` (`code`),
  KEY `idx_acc_parent` (`parent_code`),
  KEY `idx_acc_element` (`element`),
  KEY `idx_acc_type` (`account_type`),
  KEY `idx_acc_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `asset_accounts` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(50) NOT NULL,
  `name` varchar(255) NOT NULL,
  `accounting_class_code` varchar(50) DEFAULT NULL,
  `accounting_class_name` varchar(255) DEFAULT NULL,
  `depreciation_account_39` varchar(50) DEFAULT NULL,
  `depreciation_desc_39` varchar(255) DEFAULT NULL,
  `expense_account_68` varchar(50) DEFAULT NULL,
  `expense_desc_68` varchar(255) DEFAULT NULL,
  `revaluation_account_a` varchar(50) DEFAULT NULL,
  `revaluation_account_b` varchar(50) DEFAULT NULL,
  `type_code` varchar(50) DEFAULT NULL,
  `is_in_use` tinyint(1) NOT NULL DEFAULT 0,
  `status` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_asset_account_code` (`code`),
  KEY `idx_asset_account_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `cost_centers` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(50) NOT NULL,
  `name` varchar(255) NOT NULL,
  `status` tinyint(1) NOT NULL DEFAULT 1,
  `cost_type` varchar(50) DEFAULT NULL,
  `level_cog` varchar(20) DEFAULT NULL,
  `level_coe` varchar(20) DEFAULT NULL,
  `level_ccp` varchar(20) DEFAULT NULL,
  `level_cca` varchar(20) DEFAULT NULL,
  `debit_account` varchar(50) DEFAULT NULL,
  `debit_account_desc` varchar(255) DEFAULT NULL,
  `credit_account` varchar(50) DEFAULT NULL,
  `credit_account_desc` varchar(255) DEFAULT NULL,
  `sunass_class` varchar(50) DEFAULT NULL,
  `branch` varchar(50) DEFAULT NULL,
  `is_in_use` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_cost_center_code` (`code`),
  KEY `idx_cost_center_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `funding_sources` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(50) NOT NULL,
  `name` varchar(150) NOT NULL,
  `source_type` varchar(20) DEFAULT NULL,
  `status` tinyint(1) DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `code` (`code`),
  KEY `idx_funding_status` (`status`),
  KEY `idx_funding_deleted` (`deleted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `groups` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(50) NOT NULL,
  `description` varchar(150) NOT NULL,
  `useful_life` int(10) unsigned DEFAULT 0,
  `depreciation_rate` decimal(5,2) DEFAULT 0.00,
  `depreciation_account_39` varchar(50) DEFAULT NULL,
  `depreciation_desc_39` varchar(255) DEFAULT NULL,
  `expense_account_68` varchar(50) DEFAULT NULL,
  `expense_desc_68` varchar(255) DEFAULT NULL,
  `adjustment_account_debit` varchar(50) DEFAULT NULL,
  `adjustment_account_credit` varchar(50) DEFAULT NULL,
  `status` tinyint(1) DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `code` (`code`),
  KEY `idx_group_status` (`status`),
  KEY `idx_group_deleted` (`deleted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `subgroups` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `group_id` int(10) unsigned NOT NULL,
  `code` varchar(50) NOT NULL,
  `full_code` varchar(20) DEFAULT NULL,
  `abc_inductor` varchar(50) DEFAULT NULL,
  `description` varchar(150) NOT NULL,
  `status` tinyint(1) DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_group_subgroup` (`group_id`,`code`),
  KEY `idx_subgroup_status` (`status`),
  KEY `idx_subgroup_deleted` (`deleted_at`),
  CONSTRAINT `subgroups_ibfk_1` FOREIGN KEY (`group_id`) REFERENCES `groups` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `sunass_classes` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(50) NOT NULL,
  `name` varchar(255) NOT NULL,
  `is_in_use` tinyint(1) NOT NULL DEFAULT 0,
  `status` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_sunass_class_code` (`code`),
  KEY `idx_sunass_class_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
