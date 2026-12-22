-- =====================================================================================================================
-- INVENT · Migración de datos: bienes según «INVENTARIO 2026 (2).XLS» (inventario final al 11/11/2026)
-- Generado: 12/11/2026 08:30 por database/tools/inventario_2026_v2/generar_sql.php (no editar a mano)
-- Base probada: copia del volcado de producción u500541674_inventario.sql (11/11/2026 20:49)
-- =====================================================================================================================
-- ROLLBACK de 01_aplicar_inventario_2026_v2.sql: deja los bienes y ubicaciones como estaban, usando
-- bk_inv2026v2_assets y bk_inv2026v2_locations. Se detiene si después de la migración se registró actividad sobre
-- los bienes afectados (verificaciones, movimientos, fotos) que el rollback borraría o dejaría inconsistente.
-- Las tablas bk_ se conservan. Para volver a aplicar la migración después de un rollback, primero renombrarlas o
-- borrarlas (01_aplicar las vuelve a crear con la situación de ese momento).
-- =====================================================================================================================

SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci;

DROP PROCEDURE IF EXISTS inv2026v2_rollback;
DELIMITER $$
CREATE PROCEDURE inv2026v2_rollback()
BEGIN
    DECLARE v_n INT DEFAULT 0;
    DECLARE v_msg VARCHAR(255);
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    IF (SELECT COUNT(*) FROM audit_logs WHERE action = 'MIGRACION_INVENTARIO_2026_V2') <= (SELECT COUNT(*) FROM audit_logs WHERE action = 'ROLLBACK_INVENTARIO_2026_V2') THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'INV2026V2: la migración no está aplicada en esta base';
    END IF;
    IF (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('bk_inv2026v2_assets', 'bk_inv2026v2_locations')) <> 2 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'INV2026V2: faltan las tablas de respaldo bk_inv2026v2_*';
    END IF;

    -- Bienes agregados por la migración (no estaban en el respaldo)
    DROP TEMPORARY TABLE IF EXISTS tmp_inv2026v2_nuevos;
    CREATE TEMPORARY TABLE tmp_inv2026v2_nuevos (id INT UNSIGNED PRIMARY KEY)
        SELECT a.id FROM assets a WHERE a.observations = 'Incorporado según INVENTARIO 2026 (2) — migración del 12/11/2026'
           AND NOT EXISTS (SELECT 1 FROM bk_inv2026v2_assets b WHERE b.id = a.id);
    SELECT (SELECT COUNT(*) FROM asset_photos WHERE asset_id IN (SELECT id FROM tmp_inv2026v2_nuevos))
         + (SELECT COUNT(*) FROM movements WHERE asset_id IN (SELECT id FROM tmp_inv2026v2_nuevos))
         + (SELECT COUNT(*) FROM inventory_verifications WHERE asset_id IN (SELECT id FROM tmp_inv2026v2_nuevos))
         + (SELECT COUNT(*) FROM inventory_verification_history WHERE asset_id IN (SELECT id FROM tmp_inv2026v2_nuevos))
         + (SELECT COUNT(*) FROM inventory_campaign_assignment_assets WHERE asset_id IN (SELECT id FROM tmp_inv2026v2_nuevos))
         + (SELECT COUNT(*) FROM mobile_sync_operations WHERE asset_id IN (SELECT id FROM tmp_inv2026v2_nuevos))
      INTO v_n;
    IF v_n <> 0 THEN
        SET v_msg = CONCAT('INV2026V2: los bienes agregados ya tienen ', v_n, ' registro(s) relacionados; rollback manual');
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
    END IF;
    -- Ubicaciones nuevas en uso por algo distinto de los bienes
    SELECT COUNT(*) INTO v_n FROM locations l
     WHERE NOT EXISTS (SELECT 1 FROM bk_inv2026v2_locations b WHERE b.id = l.id)
       AND (EXISTS (SELECT 1 FROM inventory_campaign_assignments x WHERE x.location_id = l.id)
         OR EXISTS (SELECT 1 FROM movements x WHERE x.origin_location_id = l.id OR x.target_location_id = l.id));
    IF v_n <> 0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'INV2026V2: las ubicaciones nuevas ya se usan en asignaciones o movimientos; rollback manual';
    END IF;

    START TRANSACTION;
    DELETE FROM assets WHERE id IN (SELECT id FROM tmp_inv2026v2_nuevos);
    -- Bienes eliminados: se reinsertan tal cual (mismo id)
    INSERT INTO assets SELECT b.* FROM bk_inv2026v2_assets b WHERE NOT EXISTS (SELECT 1 FROM assets a WHERE a.id = b.id);
    -- Bienes modificados: oficina, ubicación, fecha y denominación previas
    UPDATE assets a JOIN bk_inv2026v2_assets b ON b.id = a.id
       SET a.office_id = b.office_id, a.location_id = b.location_id, a.entry_date = b.entry_date, a.type = b.type, a.updated_at = b.updated_at;
    DELETE FROM locations WHERE NOT EXISTS (SELECT 1 FROM bk_inv2026v2_locations b WHERE b.id = locations.id)
       AND code IN ('LINEA-CONDUCCION-RIOJA', 'LINEA-IMPULSION-RIOJA', 'REDES-DISTRIBUCION-RIOJA', 'COLECTORES-RIOJA',
                    'CAMARA-BOMBEO-RIOJA', 'CONEXIONES-AGUA-RIOJA', 'CONEXIONES-DESAGUE-RIOJA', 'MEDIDORES-RIOJA');
    INSERT INTO audit_logs (user_id, action, module, affected_table, affected_record_id, ip_address, user_agent, details)
    VALUES (NULL, 'ROLLBACK_INVENTARIO_2026_V2', 'Assets', 'assets', NULL, 'migracion', 'SQL 01_rollback_inventario_2026_v2.sql',
            JSON_OBJECT('respaldo', 'bk_inv2026v2_assets / bk_inv2026v2_locations'));
    COMMIT;
END$$
DELIMITER ;

CALL inv2026v2_rollback();
DROP PROCEDURE IF EXISTS inv2026v2_rollback;

SELECT COUNT(*) AS bienes_total FROM assets;
