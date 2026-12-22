-- 009 · Ajuste Fase 10 · El archivamiento reutiliza el catálogo de Motivos de Baja (discharge_reasons)
-- Fecha: 2026-10-07 · Rama: fix/diagnostico-2026-10
-- Efecto: sólo cambia la tabla referenciada por la FK fk_assets_archive_reason:
--   antes  assets.archive_reason_id -> archive_reasons.id   (catálogo propio de la Fase 8, vacío)
--   ahora  assets.archive_reason_id -> discharge_reasons.id (ON DELETE RESTRICT ON UPDATE RESTRICT, igual que antes)
-- No modifica datos ni columnas. La tabla archive_reasons NO se elimina: queda sin uso (no lo impide la integridad).
-- Seguridad: ABORTA si algún bien tiene archive_reason_id (sus valores apuntan al catálogo anterior) o si la FK ya
-- apunta a discharge_reasons (migración ya aplicada).

SET SESSION sql_mode = 'STRICT_TRANS_TABLES,NO_ENGINE_SUBSTITUTION';

DELIMITER //
BEGIN NOT ATOMIC
    IF (SELECT COUNT(*) FROM `assets` WHERE `archive_reason_id` IS NOT NULL) > 0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Migracion 009 abortada: hay bienes con archive_reason_id del catalogo anterior';
    END IF;
    IF (SELECT COUNT(*) FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE `CONSTRAINT_SCHEMA` = DATABASE()
            AND `TABLE_NAME` = 'assets' AND `CONSTRAINT_NAME` = 'fk_assets_archive_reason'
            AND `REFERENCED_TABLE_NAME` = 'discharge_reasons') > 0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Migracion 009 abortada: la FK ya apunta a discharge_reasons';
    END IF;
END //
DELIMITER ;

ALTER TABLE `assets`
    DROP FOREIGN KEY IF EXISTS `fk_assets_archive_reason`;
ALTER TABLE `assets`
    ADD CONSTRAINT `fk_assets_archive_reason` FOREIGN KEY (`archive_reason_id`) REFERENCES `discharge_reasons` (`id`)
        ON DELETE RESTRICT ON UPDATE RESTRICT;
