-- 010 rollback · Recrea archive_reasons vacía con la definición de la migración 007
-- Seguridad: ABORTA si la tabla ya existe (rollback ya aplicado o 010 nunca aplicada).
-- La tabla estaba vacía al retirarla, por lo que el rollback no pierde ni inventa datos.

SET NAMES utf8mb4;
SET SESSION sql_mode = 'STRICT_TRANS_TABLES,NO_ENGINE_SUBSTITUTION';

DELIMITER //
BEGIN NOT ATOMIC
    IF (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'archive_reasons') > 0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Rollback 010: archive_reasons ya existe (nada que revertir)';
    END IF;
END //
DELIMITER ;

CREATE TABLE `archive_reasons` (
    `id` INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
    `code` VARCHAR(20) NOT NULL,
    `name` VARCHAR(150) NOT NULL,
    `status` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    `deleted_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_archive_reasons_code` (`code`),
    KEY `idx_archive_reasons_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Fase 8: motivos de archivamiento (los define el área usuaria desde el catálogo)';
