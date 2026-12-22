-- 010 · Fase 13 · Retiro físico de la tabla archive_reasons (catálogo propio de motivos de archivamiento, Fase 8)
-- Fecha: 2026-10-09 · Rama: fix/diagnostico-2026-10 · PREPARADA — NO APLICAR SIN AUTORIZACIÓN EXPRESA
-- Contexto: desde la migración 009 assets.archive_reason_id apunta a discharge_reasons; desde la Fase 13 no existe
-- código (modelo, controlador, vista ni ruta) que use archive_reasons. La tabla está vacía en la base real (0 filas).
-- Efecto: DROP TABLE archive_reasons. No toca ninguna otra tabla ni dato.
-- Seguridad: ABORTA (SIGNAL) si la tabla ya no existe (migración ya aplicada), si tiene alguna fila o si alguna FK la
-- referencia. Rollback: 010_retiro_archive_reasons_rollback.sql (la recrea vacía, con la misma definición).

SET NAMES utf8mb4;
SET SESSION sql_mode = 'STRICT_TRANS_TABLES,NO_ENGINE_SUBSTITUTION';

DELIMITER //
BEGIN NOT ATOMIC
    IF (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'archive_reasons') = 0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Migracion 010: archive_reasons ya no existe (migracion ya aplicada)';
    END IF;
    IF (SELECT COUNT(*) FROM information_schema.REFERENTIAL_CONSTRAINTS
            WHERE CONSTRAINT_SCHEMA = DATABASE() AND REFERENCED_TABLE_NAME = 'archive_reasons') > 0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Migracion 010 abortada: una FK todavia referencia archive_reasons';
    END IF;
    IF (SELECT COUNT(*) FROM `archive_reasons`) > 0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Migracion 010 abortada: archive_reasons tiene registros (respaldar y decidir)';
    END IF;
END //
DELIMITER ;

DROP TABLE `archive_reasons`;
