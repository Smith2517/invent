
/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;
DROP TABLE IF EXISTS `accounting_accounts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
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
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `archive_reasons`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `archive_reasons` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(20) NOT NULL,
  `name` varchar(150) NOT NULL,
  `status` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_archive_reasons_code` (`code`),
  KEY `idx_archive_reasons_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Fase 8: motivos de archivamiento (los define el área usuaria desde el catálogo)';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `asset_accounts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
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
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `asset_categories`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `asset_categories` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(20) NOT NULL,
  `name` varchar(100) NOT NULL,
  `description` varchar(255) DEFAULT NULL,
  `status` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_asset_categories_code` (`code`),
  KEY `idx_asset_categories_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Fase 8: categorías operativas de INVENT (no son grupos/subgrupos de AVALON)';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `asset_photos`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `asset_photos` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `asset_id` int(10) unsigned NOT NULL,
  `photo_path` varchar(255) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `asset_id` (`asset_id`),
  CONSTRAINT `asset_photos_ibfk_1` FOREIGN KEY (`asset_id`) REFERENCES `assets` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `assets`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `assets` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `custom_code` varchar(50) NOT NULL,
  `previous_code` varchar(100) DEFAULT NULL,
  `correlative` varchar(20) DEFAULT NULL,
  `subgroup_id` int(10) unsigned DEFAULT NULL,
  `type` varchar(255) NOT NULL,
  `category_id` int(10) unsigned DEFAULT NULL,
  `entry_date` date NOT NULL,
  `acquisition_date` date DEFAULT NULL,
  `delivery_date` date DEFAULT NULL,
  `useful_life` int(10) unsigned DEFAULT 0,
  `asset_status` enum('Bueno','Regular','Malo','Chatarra') NOT NULL DEFAULT 'Bueno',
  `operational_status` varchar(20) NOT NULL DEFAULT 'ACTIVO',
  `serial_number` varchar(100) DEFAULT NULL,
  `brand` varchar(100) DEFAULT NULL,
  `model` varchar(100) DEFAULT NULL,
  `characteristics` text DEFAULT NULL,
  `responsible_id` int(10) unsigned NOT NULL,
  `office_id` int(10) unsigned NOT NULL,
  `location_id` int(10) unsigned NOT NULL,
  `cost_center_code` varchar(50) DEFAULT NULL,
  `cost_center_desc` varchar(255) DEFAULT NULL,
  `asset_account` varchar(50) DEFAULT NULL,
  `asset_account_desc` varchar(255) DEFAULT NULL,
  `accounting_class` varchar(255) DEFAULT NULL,
  `historical_cost` decimal(15,2) DEFAULT 0.00,
  `improvements` decimal(15,2) DEFAULT 0.00,
  `book_value` decimal(15,2) DEFAULT 0.00,
  `residual_value` decimal(15,2) DEFAULT 0.00,
  `depreciation_account_39` varchar(50) DEFAULT NULL,
  `depreciation_account_68` varchar(50) DEFAULT NULL,
  `depreciation_percentage` decimal(5,2) DEFAULT 0.00,
  `accumulated_depreciation_prior` decimal(15,2) DEFAULT 0.00,
  `last_depreciation_date` date DEFAULT NULL,
  `current_depreciation` decimal(15,2) DEFAULT 0.00,
  `net_value` decimal(15,2) DEFAULT 0.00,
  `depreciation_cost_center` varchar(100) DEFAULT NULL,
  `sunass_class` varchar(50) DEFAULT NULL,
  `sunass_class_desc` varchar(255) DEFAULT NULL,
  `service_type` varchar(100) DEFAULT NULL,
  `origin_modality` varchar(100) DEFAULT NULL,
  `regulatory_type` varchar(100) DEFAULT NULL,
  `snt_type_code` varchar(50) DEFAULT NULL,
  `entry_type` varchar(100) DEFAULT NULL,
  `entry_document` varchar(100) DEFAULT NULL,
  `entry_document_number` varchar(100) DEFAULT NULL,
  `discharge_date` date DEFAULT NULL,
  `discharge_reason` varchar(255) DEFAULT NULL,
  `discharge_document` varchar(100) DEFAULT NULL,
  `discharge_observations` text DEFAULT NULL,
  `discharged_at` datetime DEFAULT NULL,
  `discharged_by` int(10) unsigned DEFAULT NULL,
  `archived_at` datetime DEFAULT NULL,
  `archived_by` int(10) unsigned DEFAULT NULL,
  `archive_reason_id` int(10) unsigned DEFAULT NULL,
  `archive_observations` text DEFAULT NULL,
  `is_insured` tinyint(1) DEFAULT 0,
  `is_revalued` tinyint(1) DEFAULT 0,
  `is_in_progress` tinyint(1) DEFAULT 0,
  `is_excluded_abc` tinyint(1) DEFAULT 0,
  `funding_source_id` int(10) unsigned DEFAULT NULL,
  `observations` text DEFAULT NULL,
  `qr_code` varchar(255) DEFAULT NULL,
  `main_photo` varchar(255) DEFAULT NULL,
  `created_by` int(10) unsigned DEFAULT NULL,
  `status` tinyint(1) DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `custom_code` (`custom_code`),
  KEY `subgroup_id` (`subgroup_id`),
  KEY `responsible_id` (`responsible_id`),
  KEY `office_id` (`office_id`),
  KEY `location_id` (`location_id`),
  KEY `funding_source_id` (`funding_source_id`),
  KEY `idx_asset_custom_code` (`custom_code`),
  KEY `idx_asset_status` (`status`),
  KEY `idx_asset_deleted` (`deleted_at`),
  KEY `idx_created_by` (`created_by`),
  KEY `idx_assets_operational_status` (`operational_status`),
  KEY `idx_assets_category` (`category_id`),
  KEY `idx_assets_discharged_by` (`discharged_by`),
  KEY `idx_assets_archived_by` (`archived_by`),
  KEY `idx_assets_archive_reason` (`archive_reason_id`),
  CONSTRAINT `assets_ibfk_1` FOREIGN KEY (`subgroup_id`) REFERENCES `subgroups` (`id`),
  CONSTRAINT `assets_ibfk_2` FOREIGN KEY (`responsible_id`) REFERENCES `responsibles` (`id`),
  CONSTRAINT `assets_ibfk_3` FOREIGN KEY (`office_id`) REFERENCES `offices` (`id`),
  CONSTRAINT `assets_ibfk_4` FOREIGN KEY (`location_id`) REFERENCES `locations` (`id`),
  CONSTRAINT `assets_ibfk_5` FOREIGN KEY (`funding_source_id`) REFERENCES `funding_sources` (`id`),
  CONSTRAINT `fk_assets_archive_reason` FOREIGN KEY (`archive_reason_id`) REFERENCES `archive_reasons` (`id`),
  CONSTRAINT `fk_assets_archived_by` FOREIGN KEY (`archived_by`) REFERENCES `users` (`id`),
  CONSTRAINT `fk_assets_category` FOREIGN KEY (`category_id`) REFERENCES `asset_categories` (`id`),
  CONSTRAINT `fk_assets_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`),
  CONSTRAINT `fk_assets_discharged_by` FOREIGN KEY (`discharged_by`) REFERENCES `users` (`id`),
  CONSTRAINT `chk_assets_operational_status` CHECK (`operational_status` in ('ACTIVO','ARCHIVADO','DADO_DE_BAJA'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `audit_logs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `audit_logs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(10) unsigned DEFAULT NULL,
  `action` varchar(100) NOT NULL,
  `module` varchar(100) NOT NULL,
  `affected_table` varchar(100) DEFAULT NULL,
  `affected_record_id` int(10) unsigned DEFAULT NULL,
  `ip_address` varchar(45) NOT NULL,
  `user_agent` varchar(255) NOT NULL,
  `details` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`details`)),
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `user_id` (`user_id`),
  KEY `idx_audit_created` (`created_at`),
  CONSTRAINT `audit_logs_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `cost_centers`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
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
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `discharge_reasons`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `discharge_reasons` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(20) NOT NULL,
  `name` varchar(150) NOT NULL,
  `correlative` varchar(20) DEFAULT NULL,
  `status` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_discharge_code` (`code`),
  KEY `idx_discharge_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `funding_sources`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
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
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `groups`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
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
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `inventory_campaigns`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `inventory_campaigns` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `year` int(11) NOT NULL,
  `title` varchar(150) NOT NULL,
  `description` text DEFAULT NULL,
  `start_date` date NOT NULL,
  `end_date` date DEFAULT NULL,
  `status` enum('OPEN','CLOSED') NOT NULL DEFAULT 'OPEN',
  `closed_at` datetime DEFAULT NULL,
  `closed_by` int(10) unsigned DEFAULT NULL,
  `created_by` int(10) unsigned DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `year` (`year`),
  KEY `idx_created_by` (`created_by`),
  KEY `idx_closed_by` (`closed_by`),
  CONSTRAINT `fk_campaigns_closed_by` FOREIGN KEY (`closed_by`) REFERENCES `users` (`id`),
  CONSTRAINT `fk_campaigns_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `inventory_verification_history`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `inventory_verification_history` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `verification_id` int(11) NOT NULL COMMENT 'id que tenía la verificación (puede ya no existir si fue anulada)',
  `campaign_id` int(11) NOT NULL,
  `asset_id` int(10) unsigned NOT NULL,
  `found` tinyint(1) NOT NULL,
  `asset_status` enum('Bueno','Regular','Malo','Chatarra') NOT NULL,
  `office_id` int(10) unsigned DEFAULT NULL,
  `responsible_id` int(10) unsigned DEFAULT NULL,
  `observations` text DEFAULT NULL,
  `verified_by` int(10) unsigned DEFAULT NULL,
  `verified_at` datetime DEFAULT NULL,
  `action` enum('REEMPLAZADA','ANULADA') NOT NULL COMMENT 'REEMPLAZADA: se registró una nueva constatación; ANULADA: se revirtió a Pendiente',
  `reason` varchar(255) DEFAULT NULL,
  `changed_by` int(10) unsigned DEFAULT NULL,
  `changed_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_hist_campaign_asset` (`campaign_id`,`asset_id`),
  KEY `idx_hist_asset` (`asset_id`),
  KEY `idx_hist_office` (`office_id`),
  KEY `idx_hist_responsible` (`responsible_id`),
  KEY `idx_hist_verified_by` (`verified_by`),
  KEY `idx_hist_changed_by` (`changed_by`),
  CONSTRAINT `fk_hist_asset` FOREIGN KEY (`asset_id`) REFERENCES `assets` (`id`),
  CONSTRAINT `fk_hist_campaign` FOREIGN KEY (`campaign_id`) REFERENCES `inventory_campaigns` (`id`),
  CONSTRAINT `fk_hist_changed_by` FOREIGN KEY (`changed_by`) REFERENCES `users` (`id`),
  CONSTRAINT `fk_hist_office` FOREIGN KEY (`office_id`) REFERENCES `offices` (`id`),
  CONSTRAINT `fk_hist_responsible` FOREIGN KEY (`responsible_id`) REFERENCES `responsibles` (`id`),
  CONSTRAINT `fk_hist_verified_by` FOREIGN KEY (`verified_by`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Fase 4: versiones anteriores de verificaciones reemplazadas o anuladas (no se borran)';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `inventory_verifications`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `inventory_verifications` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `campaign_id` int(11) NOT NULL,
  `asset_id` int(10) unsigned NOT NULL,
  `found` tinyint(1) NOT NULL DEFAULT 1,
  `asset_status` enum('Bueno','Regular','Malo','Chatarra') NOT NULL DEFAULT 'Bueno',
  `office_id` int(10) unsigned DEFAULT NULL,
  `responsible_id` int(10) unsigned DEFAULT NULL,
  `observations` text DEFAULT NULL,
  `verified_by` int(10) unsigned DEFAULT NULL,
  `verified_at` datetime DEFAULT current_timestamp(),
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_campaign_asset` (`campaign_id`,`asset_id`),
  KEY `idx_camp_found` (`campaign_id`,`found`),
  KEY `idx_asset` (`asset_id`),
  KEY `idx_office` (`office_id`),
  KEY `idx_responsible` (`responsible_id`),
  KEY `idx_verified_by` (`verified_by`),
  CONSTRAINT `fk_verif_asset` FOREIGN KEY (`asset_id`) REFERENCES `assets` (`id`),
  CONSTRAINT `fk_verif_campaign` FOREIGN KEY (`campaign_id`) REFERENCES `inventory_campaigns` (`id`),
  CONSTRAINT `fk_verif_office` FOREIGN KEY (`office_id`) REFERENCES `offices` (`id`),
  CONSTRAINT `fk_verif_responsible` FOREIGN KEY (`responsible_id`) REFERENCES `responsibles` (`id`),
  CONSTRAINT `fk_verif_verified_by` FOREIGN KEY (`verified_by`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `locations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `locations` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(50) NOT NULL,
  `name` varchar(150) NOT NULL,
  `description` varchar(255) DEFAULT NULL,
  `address` varchar(255) DEFAULT NULL,
  `office_id` int(10) unsigned DEFAULT NULL,
  `status` tinyint(1) DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `code` (`code`),
  KEY `idx_location_status` (`status`),
  KEY `idx_location_deleted` (`deleted_at`),
  KEY `idx_locations_office` (`office_id`),
  CONSTRAINT `fk_locations_office` FOREIGN KEY (`office_id`) REFERENCES `offices` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `movements`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `movements` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `movement_type` enum('Alta','Baja','Transferencia','Cambio Responsable','Cambio Ubicacion','Reasignacion','Archivamiento','Reactivacion') NOT NULL,
  `source` enum('ADMINISTRATIVO','INVENTARIO') DEFAULT NULL,
  `campaign_id` int(11) DEFAULT NULL,
  `asset_id` int(10) unsigned NOT NULL,
  `origin_responsible_id` int(10) unsigned DEFAULT NULL,
  `target_responsible_id` int(10) unsigned DEFAULT NULL,
  `origin_office_id` int(10) unsigned DEFAULT NULL,
  `target_office_id` int(10) unsigned DEFAULT NULL,
  `origin_location_id` int(10) unsigned DEFAULT NULL,
  `target_location_id` int(10) unsigned DEFAULT NULL,
  `movement_date` date NOT NULL,
  `document_reference` varchar(150) DEFAULT NULL,
  `reason` varchar(255) DEFAULT NULL,
  `observations` text DEFAULT NULL,
  `created_by` int(10) unsigned NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `snapshot_before` longtext DEFAULT NULL CHECK (`snapshot_before` is null or json_valid(`snapshot_before`)),
  `snapshot_after` longtext DEFAULT NULL CHECK (`snapshot_after` is null or json_valid(`snapshot_after`)),
  PRIMARY KEY (`id`),
  KEY `asset_id` (`asset_id`),
  KEY `created_by` (`created_by`),
  KEY `idx_mov_campaign` (`campaign_id`),
  KEY `movements_ibfk_2` (`origin_responsible_id`),
  KEY `movements_ibfk_3` (`target_responsible_id`),
  KEY `movements_ibfk_4` (`origin_office_id`),
  KEY `movements_ibfk_5` (`target_office_id`),
  KEY `movements_ibfk_6` (`origin_location_id`),
  KEY `movements_ibfk_7` (`target_location_id`),
  CONSTRAINT `fk_mov_campaign` FOREIGN KEY (`campaign_id`) REFERENCES `inventory_campaigns` (`id`),
  CONSTRAINT `movements_ibfk_1` FOREIGN KEY (`asset_id`) REFERENCES `assets` (`id`),
  CONSTRAINT `movements_ibfk_2` FOREIGN KEY (`origin_responsible_id`) REFERENCES `responsibles` (`id`),
  CONSTRAINT `movements_ibfk_3` FOREIGN KEY (`target_responsible_id`) REFERENCES `responsibles` (`id`),
  CONSTRAINT `movements_ibfk_4` FOREIGN KEY (`origin_office_id`) REFERENCES `offices` (`id`),
  CONSTRAINT `movements_ibfk_5` FOREIGN KEY (`target_office_id`) REFERENCES `offices` (`id`),
  CONSTRAINT `movements_ibfk_6` FOREIGN KEY (`origin_location_id`) REFERENCES `locations` (`id`),
  CONSTRAINT `movements_ibfk_7` FOREIGN KEY (`target_location_id`) REFERENCES `locations` (`id`),
  CONSTRAINT `movements_ibfk_8` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_general_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50017 DEFINER=`root`@`localhost`*/ /*!50003 TRIGGER `trg_movements_sin_update` BEFORE UPDATE ON `movements` FOR EACH ROW
BEGIN
    IF COALESCE(@movimientos_mantenimiento, '') <> 'AUTORIZADO' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'El historial de movimientos es de solo insercion: no se puede modificar';
    END IF;
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_general_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50017 DEFINER=`root`@`localhost`*/ /*!50003 TRIGGER `trg_movements_sin_delete` BEFORE DELETE ON `movements` FOR EACH ROW
BEGIN
    IF COALESCE(@movimientos_mantenimiento, '') <> 'AUTORIZADO' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'El historial de movimientos es de solo insercion: no se puede eliminar';
    END IF;
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
DROP TABLE IF EXISTS `offices`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `offices` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(50) NOT NULL,
  `name` varchar(150) NOT NULL,
  `status` tinyint(1) DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `code` (`code`),
  KEY `idx_office_status` (`status`),
  KEY `idx_office_deleted` (`deleted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `permissions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `permissions` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(60) NOT NULL,
  `description` varchar(150) NOT NULL,
  `module` varchar(50) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `code` (`code`),
  KEY `idx_permission_code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `responsibles`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `responsibles` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `dni` varchar(20) NOT NULL,
  `names` varchar(100) NOT NULL,
  `surnames` varchar(100) NOT NULL,
  `position` varchar(100) DEFAULT NULL,
  `office_id` int(10) unsigned DEFAULT NULL,
  `email` varchar(150) DEFAULT NULL,
  `phone` varchar(30) DEFAULT NULL,
  `status` tinyint(1) DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `dni` (`dni`),
  KEY `office_id` (`office_id`),
  KEY `idx_responsible_dni` (`dni`),
  KEY `idx_responsible_status` (`status`),
  KEY `idx_responsible_deleted` (`deleted_at`),
  CONSTRAINT `responsibles_ibfk_1` FOREIGN KEY (`office_id`) REFERENCES `offices` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `role_permissions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `role_permissions` (
  `role_id` int(10) unsigned NOT NULL,
  `permission_id` int(10) unsigned NOT NULL,
  PRIMARY KEY (`role_id`,`permission_id`),
  KEY `permission_id` (`permission_id`),
  CONSTRAINT `role_permissions_ibfk_1` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE CASCADE,
  CONSTRAINT `role_permissions_ibfk_2` FOREIGN KEY (`permission_id`) REFERENCES `permissions` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `roles`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `roles` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(50) NOT NULL,
  `description` varchar(150) DEFAULT NULL,
  `status` tinyint(1) DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `name` (`name`),
  KEY `idx_role_status` (`status`),
  KEY `idx_role_deleted` (`deleted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `subgroups`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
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
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `sunass_classes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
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
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `users`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `users` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `username` varchar(50) NOT NULL,
  `password` varchar(255) NOT NULL,
  `email` varchar(150) NOT NULL,
  `full_name` varchar(150) NOT NULL,
  `role_id` int(10) unsigned NOT NULL,
  `status` tinyint(1) DEFAULT 1 COMMENT '1: Active, 0: Inactive, 2: Blocked',
  `login_attempts` int(10) unsigned DEFAULT 0,
  `blocked_until` timestamp NULL DEFAULT NULL,
  `last_login` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `username` (`username`),
  UNIQUE KEY `email` (`email`),
  KEY `role_id` (`role_id`),
  KEY `idx_user_status` (`status`),
  KEY `idx_user_deleted` (`deleted_at`),
  CONSTRAINT `users_ibfk_1` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

