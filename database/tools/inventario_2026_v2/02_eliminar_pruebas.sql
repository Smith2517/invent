-- =====================================================================================================================
-- INVENT · Eliminación de los BIENES DE PRUEBA y de la campaña «PRUEBA» (ejecutar cuando terminen las pruebas)
-- Preparado: 12/11/2026 · Probado en copias del volcado de producción u500541674_inventario.sql
-- =====================================================================================================================
-- QUÉ ELIMINA (todo o nada, en una sola transacción):
--   · Los bienes de prueba de la lista de abajo (por defecto: 123465789 PRUEBA, 1234567890123 FSDFSDFSD, 123465780 PRUEBITA)
--     con sus fotos, movimientos, verificaciones, asignaciones y operaciones del móvil.
--   · La campaña cuyo título es exactamente «PRUEBA» con TODO lo que cuelga de ella: asignaciones, verificaciones,
--     historial, movimientos y operaciones del móvil (también las de bienes reales verificados en esa campaña).
--     Al borrarla queda libre el año 2026 para crear la campaña real (sólo puede haber una campaña por año).
-- QUÉ NO HACE:
--   · No borra usuarios, oficinas, ubicaciones, responsables ni dispositivos móviles.
--   · No borra audit_logs (queda el historial de lo que se hizo en las pruebas) y agrega una fila ELIMINAR_PRUEBAS_2026.
--   · No deshace cambios que las pruebas hayan hecho sobre BIENES REALES (condición, oficina, ubicación, foto principal).
--     Por eso, si en la campaña PRUEBA se verificó algún bien real, el script SE DETIENE y lo lista; para continuar igual,
--     cambiar abajo  SET @incluir_bienes_reales = 'NO';  por  'SI'  (y corregir esos bienes a mano en la web).
--   · No borra archivos del servidor: el paso 1 lista las fotos y QR para borrarlos en el Administrador de archivos.
--
-- RESPALDO: crea tablas bk_pruebas_* con cada fila que elimina. Antes, igual, exportar la base completa (phpMyAdmin).
-- ANTES DE EJECUTAR: sincronizar en el móvil todas las operaciones pendientes; después, en la app, cerrar sesión y volver
--   a entrar (o «Actualizar») para que desaparezca la campaña PRUEBA del teléfono.
-- =====================================================================================================================

SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci;

-- ── Parámetros (editar sólo aquí) ─────────────────────────────────────────────────────────────────────────────────────
SET @campana_titulo = 'PRUEBA';
SET @incluir_bienes_reales = 'NO';     -- 'SI' para eliminar también las verificaciones de bienes reales hechas en la campaña
DROP TEMPORARY TABLE IF EXISTS tmp_pruebas_codigos;
CREATE TEMPORARY TABLE tmp_pruebas_codigos (codigo VARCHAR(50) PRIMARY KEY) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO tmp_pruebas_codigos VALUES ('123465789'), ('1234567890123'), ('123465780');   -- agregar aquí otros de prueba

-- ── 1. Qué se va a eliminar (sólo consultas) ──────────────────────────────────────────────────────────────────────────
DROP TEMPORARY TABLE IF EXISTS tmp_pruebas_bienes, tmp_pruebas_campana;
CREATE TEMPORARY TABLE tmp_pruebas_bienes (id INT UNSIGNED PRIMARY KEY)
    SELECT a.id FROM assets a JOIN tmp_pruebas_codigos c ON c.codigo = a.custom_code;
CREATE TEMPORARY TABLE tmp_pruebas_campana (id INT PRIMARY KEY)
    SELECT id FROM inventory_campaigns WHERE title = @campana_titulo;

SELECT a.id, a.custom_code AS codigo, a.type AS denominacion, a.created_at AS registrado
  FROM assets a WHERE a.id IN (SELECT id FROM tmp_pruebas_bienes);
SELECT id, year AS anio, title AS campana, status AS estado, start_date AS inicio FROM inventory_campaigns WHERE id IN (SELECT id FROM tmp_pruebas_campana);
-- Bienes REALES verificados en la campaña de prueba (sus cambios NO se deshacen)
SELECT DISTINCT a.custom_code AS bien_real_verificado_en_prueba, a.type AS denominacion, a.asset_status AS condicion_actual
  FROM inventory_verifications v JOIN assets a ON a.id = v.asset_id
 WHERE v.campaign_id IN (SELECT id FROM tmp_pruebas_campana) AND v.asset_id NOT IN (SELECT id FROM tmp_pruebas_bienes);
-- Archivos a borrar después en el servidor (rutas bajo la carpeta pública del sistema)
SELECT photo_path AS archivo_a_borrar FROM asset_photos WHERE asset_id IN (SELECT id FROM tmp_pruebas_bienes)
UNION SELECT main_photo FROM assets WHERE id IN (SELECT id FROM tmp_pruebas_bienes) AND main_photo IS NOT NULL
UNION SELECT qr_code FROM assets WHERE id IN (SELECT id FROM tmp_pruebas_bienes) AND qr_code IS NOT NULL
UNION SELECT p.photo_path FROM mobile_sync_photos p JOIN mobile_sync_operations o ON o.id = p.sync_operation_id
       WHERE (o.campaign_id IN (SELECT id FROM tmp_pruebas_campana) OR o.asset_id IN (SELECT id FROM tmp_pruebas_bienes))
         AND (p.asset_photo_id IS NULL OR p.asset_photo_id IN (SELECT id FROM asset_photos WHERE asset_id IN (SELECT id FROM tmp_pruebas_bienes)));

-- ── 2. Respaldo de lo que se elimina ──────────────────────────────────────────────────────────────────────────────────
DROP TEMPORARY TABLE IF EXISTS tmp_pruebas_ops, tmp_pruebas_asig;
CREATE TEMPORARY TABLE tmp_pruebas_ops (id BIGINT UNSIGNED PRIMARY KEY)
    SELECT id FROM mobile_sync_operations
     WHERE campaign_id IN (SELECT id FROM tmp_pruebas_campana) OR asset_id IN (SELECT id FROM tmp_pruebas_bienes);
CREATE TEMPORARY TABLE tmp_pruebas_asig (id INT UNSIGNED PRIMARY KEY)
    SELECT id FROM inventory_campaign_assignments WHERE campaign_id IN (SELECT id FROM tmp_pruebas_campana);

CREATE TABLE bk_pruebas_assets AS SELECT * FROM assets WHERE id IN (SELECT id FROM tmp_pruebas_bienes);
CREATE TABLE bk_pruebas_asset_photos AS SELECT * FROM asset_photos WHERE asset_id IN (SELECT id FROM tmp_pruebas_bienes);
CREATE TABLE bk_pruebas_inventory_campaigns AS SELECT * FROM inventory_campaigns WHERE id IN (SELECT id FROM tmp_pruebas_campana);
CREATE TABLE bk_pruebas_assignments AS SELECT * FROM inventory_campaign_assignments WHERE id IN (SELECT id FROM tmp_pruebas_asig);
CREATE TABLE bk_pruebas_assignment_assets AS SELECT * FROM inventory_campaign_assignment_assets
    WHERE assignment_id IN (SELECT id FROM tmp_pruebas_asig) OR asset_id IN (SELECT id FROM tmp_pruebas_bienes);
CREATE TABLE bk_pruebas_verifications AS SELECT * FROM inventory_verifications
    WHERE campaign_id IN (SELECT id FROM tmp_pruebas_campana) OR asset_id IN (SELECT id FROM tmp_pruebas_bienes);
CREATE TABLE bk_pruebas_verification_history AS SELECT * FROM inventory_verification_history
    WHERE campaign_id IN (SELECT id FROM tmp_pruebas_campana) OR asset_id IN (SELECT id FROM tmp_pruebas_bienes);
CREATE TABLE bk_pruebas_movements AS SELECT * FROM movements
    WHERE campaign_id IN (SELECT id FROM tmp_pruebas_campana) OR asset_id IN (SELECT id FROM tmp_pruebas_bienes);
CREATE TABLE bk_pruebas_sync_operations AS SELECT * FROM mobile_sync_operations WHERE id IN (SELECT id FROM tmp_pruebas_ops);
CREATE TABLE bk_pruebas_sync_photos AS SELECT * FROM mobile_sync_photos
    WHERE sync_operation_id IN (SELECT id FROM tmp_pruebas_ops)
       OR asset_photo_id IN (SELECT id FROM asset_photos WHERE asset_id IN (SELECT id FROM tmp_pruebas_bienes));

-- ── 3. Eliminación ────────────────────────────────────────────────────────────────────────────────────────────────────
DROP PROCEDURE IF EXISTS pruebas_eliminar;
DELIMITER $$
CREATE PROCEDURE pruebas_eliminar()
BEGIN
    DECLARE v_n INT DEFAULT 0;
    DECLARE v_msg VARCHAR(255);
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        SET @movimientos_mantenimiento = NULL;
        RESIGNAL;
    END;

    IF DATABASE() IS NULL OR DATABASE() IN ('db_patrimonio', 'db_patrimonio_local') THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'PRUEBAS: seleccione la base de producción (o la copia de pruebas) antes de importar';
    END IF;
    SELECT COUNT(*) INTO v_n FROM tmp_pruebas_campana;
    IF v_n > 1 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'PRUEBAS: hay más de una campaña con ese título';
    END IF;
    IF v_n = 0 AND (SELECT COUNT(*) FROM tmp_pruebas_bienes) = 0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'PRUEBAS: no hay nada que eliminar (ni la campaña ni los bienes de prueba existen)';
    END IF;
    -- Los bienes de la lista deben ser registros hechos en el sistema (no de la importación AVALON)
    SELECT COUNT(*) INTO v_n FROM assets WHERE id IN (SELECT id FROM tmp_pruebas_bienes) AND created_by IS NULL;
    IF v_n <> 0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'PRUEBAS: la lista incluye bienes de la importación AVALON; revise los códigos';
    END IF;
    -- Bienes reales verificados en la campaña de prueba
    SELECT COUNT(DISTINCT asset_id) INTO v_n FROM inventory_verifications
     WHERE campaign_id IN (SELECT id FROM tmp_pruebas_campana) AND asset_id NOT IN (SELECT id FROM tmp_pruebas_bienes);
    IF v_n <> 0 AND COALESCE(@incluir_bienes_reales, 'NO') <> 'SI' THEN
        SET v_msg = CONCAT('PRUEBAS: en la campaña se verificaron ', v_n, ' bien(es) reales (ver la consulta del paso 1); use @incluir_bienes_reales = ''SI''');
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
    END IF;

    START TRANSACTION;
    DELETE FROM mobile_sync_photos WHERE id IN (SELECT id FROM bk_pruebas_sync_photos);
    DELETE FROM mobile_sync_operations WHERE id IN (SELECT id FROM tmp_pruebas_ops);
    DELETE FROM inventory_verification_history WHERE id IN (SELECT id FROM bk_pruebas_verification_history);
    DELETE FROM inventory_verifications WHERE id IN (SELECT id FROM bk_pruebas_verifications);
    DELETE FROM inventory_campaign_assignment_assets WHERE id IN (SELECT id FROM bk_pruebas_assignment_assets);
    DELETE FROM inventory_campaign_assignments WHERE id IN (SELECT id FROM tmp_pruebas_asig);
    -- El historial de movimientos es de sólo inserción; se autoriza sólo para esta eliminación
    SET @movimientos_mantenimiento = 'AUTORIZADO';
    DELETE FROM movements WHERE id IN (SELECT id FROM bk_pruebas_movements);
    SET @movimientos_mantenimiento = NULL;
    DELETE FROM asset_photos WHERE asset_id IN (SELECT id FROM tmp_pruebas_bienes);
    DELETE FROM assets WHERE id IN (SELECT id FROM tmp_pruebas_bienes);
    DELETE FROM inventory_campaigns WHERE id IN (SELECT id FROM tmp_pruebas_campana);

    INSERT INTO audit_logs (user_id, action, module, affected_table, affected_record_id, ip_address, user_agent, details)
    VALUES (NULL, 'ELIMINAR_PRUEBAS_2026', 'Assets', 'assets', NULL, 'migracion', 'SQL 02_eliminar_pruebas.sql',
            JSON_OBJECT('bienes', (SELECT COUNT(*) FROM bk_pruebas_assets), 'campanas', (SELECT COUNT(*) FROM bk_pruebas_inventory_campaigns),
                        'verificaciones', (SELECT COUNT(*) FROM bk_pruebas_verifications), 'movimientos', (SELECT COUNT(*) FROM bk_pruebas_movements),
                        'operaciones_movil', (SELECT COUNT(*) FROM bk_pruebas_sync_operations), 'respaldo', 'tablas bk_pruebas_*'));
    COMMIT;
END$$
DELIMITER ;

CALL pruebas_eliminar();
DROP PROCEDURE IF EXISTS pruebas_eliminar;

-- ── 4. Resultado ──────────────────────────────────────────────────────────────────────────────────────────────────────
SELECT (SELECT COUNT(*) FROM assets) AS bienes_total,
       (SELECT COUNT(*) FROM assets a JOIN tmp_pruebas_codigos c ON c.codigo = a.custom_code) AS bienes_prueba_restantes,
       (SELECT COUNT(*) FROM inventory_campaigns WHERE title = @campana_titulo) AS campanas_prueba_restantes;
