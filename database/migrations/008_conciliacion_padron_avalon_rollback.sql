-- 008 rollback · Fase 9 · Volver a oficina/responsable/ubicación obligatorios y a las 4 condiciones
-- Seguridad: ABORTA (SIGNAL) si hay bienes con oficina, responsable o ubicación PENDIENTE (NULL) o con las condiciones
-- 'Para Reparación' / 'Para Baja' (en bienes, verificaciones o historial): revertir obligaría a inventar valores.
-- En ese caso: revertir primero los datos desde el respaldo pre-Fase 9 o decidir manualmente.

SET SESSION sql_mode = 'STRICT_TRANS_TABLES,NO_ENGINE_SUBSTITUTION';

DELIMITER //
BEGIN NOT ATOMIC
    IF (SELECT COUNT(*) FROM `assets` WHERE `responsible_id` IS NULL OR `office_id` IS NULL OR `location_id` IS NULL) > 0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Rollback 008 abortado: hay bienes con oficina, responsable o ubicacion pendiente (NULL)';
    END IF;
    IF (SELECT COUNT(*) FROM `assets` WHERE `asset_status` IN ('Para Reparación', 'Para Baja'))
       + (SELECT COUNT(*) FROM `inventory_verifications` WHERE `asset_status` IN ('Para Reparación', 'Para Baja'))
       + (SELECT COUNT(*) FROM `inventory_verification_history` WHERE `asset_status` IN ('Para Reparación', 'Para Baja')) > 0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Rollback 008 abortado: hay condiciones Para Reparacion / Para Baja en uso';
    END IF;
END //
DELIMITER ;

ALTER TABLE `inventory_verification_history`
    MODIFY `asset_status` ENUM('Bueno','Regular','Malo','Chatarra') NOT NULL;

ALTER TABLE `inventory_verifications`
    MODIFY `asset_status` ENUM('Bueno','Regular','Malo','Chatarra') NOT NULL DEFAULT 'Bueno';

-- MariaDB 10.4 no permite pasar a NOT NULL una columna usada en una FK (error 1832, aun con FOREIGN_KEY_CHECKS=0):
-- se quitan y se vuelven a crear las tres FKs originales (mismos nombres, RESTRICT por defecto). La guardia de arriba
-- garantizó que no hay NULL; al recrearlas se vuelve a validar cada valor.
ALTER TABLE `assets`
    DROP FOREIGN KEY `assets_ibfk_2`,
    DROP FOREIGN KEY `assets_ibfk_3`,
    DROP FOREIGN KEY `assets_ibfk_4`;
ALTER TABLE `assets`
    MODIFY `asset_status` ENUM('Bueno','Regular','Malo','Chatarra') NOT NULL DEFAULT 'Bueno',
    MODIFY `location_id` INT(10) UNSIGNED NOT NULL,
    MODIFY `office_id` INT(10) UNSIGNED NOT NULL,
    MODIFY `responsible_id` INT(10) UNSIGNED NOT NULL,
    ADD CONSTRAINT `assets_ibfk_2` FOREIGN KEY (`responsible_id`) REFERENCES `responsibles` (`id`),
    ADD CONSTRAINT `assets_ibfk_3` FOREIGN KEY (`office_id`) REFERENCES `offices` (`id`),
    ADD CONSTRAINT `assets_ibfk_4` FOREIGN KEY (`location_id`) REFERENCES `locations` (`id`);
