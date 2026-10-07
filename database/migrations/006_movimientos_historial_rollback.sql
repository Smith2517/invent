-- 006 rollback · Fase 5 · Volver `movements` a su estructura anterior
-- Seguridad: ABORTA (SIGNAL) si algún movimiento ya tiene datos en las columnas nuevas (origen, campaña, motivo o
-- estados antes/después), porque borrarlas destruiría historial. En ese caso, respaldar y decidir manualmente.

SET SESSION sql_mode = 'STRICT_TRANS_TABLES,NO_ENGINE_SUBSTITUTION';

DELIMITER //
BEGIN NOT ATOMIC
    IF (SELECT COUNT(*) FROM `movements`
        WHERE `source` IS NOT NULL OR `campaign_id` IS NOT NULL OR `reason` IS NOT NULL
           OR `snapshot_before` IS NOT NULL OR `snapshot_after` IS NOT NULL) > 0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Rollback 006 abortado: hay movimientos con datos en las columnas de la Fase 5';
    END IF;
END //
DELIMITER ;

DROP TRIGGER IF EXISTS `trg_movements_sin_update`;
DROP TRIGGER IF EXISTS `trg_movements_sin_delete`;

ALTER TABLE `movements`
    DROP FOREIGN KEY `movements_ibfk_2`,
    DROP FOREIGN KEY `movements_ibfk_3`,
    DROP FOREIGN KEY `movements_ibfk_4`,
    DROP FOREIGN KEY `movements_ibfk_5`,
    DROP FOREIGN KEY `movements_ibfk_6`,
    DROP FOREIGN KEY `movements_ibfk_7`,
    DROP FOREIGN KEY `fk_mov_campaign`;

ALTER TABLE `movements`
    ADD CONSTRAINT `movements_ibfk_2` FOREIGN KEY (`origin_responsible_id`) REFERENCES `responsibles` (`id`) ON DELETE SET NULL,
    ADD CONSTRAINT `movements_ibfk_3` FOREIGN KEY (`target_responsible_id`) REFERENCES `responsibles` (`id`) ON DELETE SET NULL,
    ADD CONSTRAINT `movements_ibfk_4` FOREIGN KEY (`origin_office_id`) REFERENCES `offices` (`id`) ON DELETE SET NULL,
    ADD CONSTRAINT `movements_ibfk_5` FOREIGN KEY (`target_office_id`) REFERENCES `offices` (`id`) ON DELETE SET NULL,
    ADD CONSTRAINT `movements_ibfk_6` FOREIGN KEY (`origin_location_id`) REFERENCES `locations` (`id`) ON DELETE SET NULL,
    ADD CONSTRAINT `movements_ibfk_7` FOREIGN KEY (`target_location_id`) REFERENCES `locations` (`id`) ON DELETE SET NULL,
    DROP KEY `idx_mov_campaign`,
    DROP COLUMN `source`,
    DROP COLUMN `campaign_id`,
    DROP COLUMN `reason`,
    DROP COLUMN `snapshot_before`,
    DROP COLUMN `snapshot_after`;
