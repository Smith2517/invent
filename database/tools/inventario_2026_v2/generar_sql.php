<?php
/**
 * INVENT · Generador de la migración de datos «INVENTARIO 2026 (2)» (2026-11-12).
 *
 *   php database/tools/inventario_2026_v2/generar_sql.php <base_aislada_con_xls_inventario2>
 *
 * Lee el inventario final (tabla xls_inventario2 cargada desde «INVENTARIO 2026 (2).XLS» en una base AISLADA) y escribe,
 * junto a este archivo:
 *   01_aplicar_inventario_2026_v2.sql      deja los bienes de la BD exactamente como el documento 2
 *   01_rollback_inventario_2026_v2.sql     deshace el anterior con las tablas de respaldo que crea
 * Los datos del documento van DENTRO del .sql: en producción no hace falta el XLS ni este generador.
 * Sólo lee; no modifica ninguna base.
 */
date_default_timezone_set('America/Lima');
$db = $argv[1] ?? '';
if (!preg_match('/_test$/', $db)) {
    fwrite(STDERR, "Uso: php generar_sql.php <base_aislada_test>\n");
    exit(2);
}
$pdo = new PDO("mysql:host=localhost;dbname={$db};charset=utf8mb4", 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$rows = $pdo->query('SELECT fila, seccion, codigo, descripcion, fecha_ingreso FROM xls_inventario2 ORDER BY fila')->fetchAll(PDO::FETCH_ASSOC);
if (count($rows) !== 660) {
    fwrite(STDERR, 'Se esperaban 660 bienes en xls_inventario2; hay ' . count($rows) . "\n");
    exit(1);
}
$q = fn($v) => $v === null ? 'NULL' : $pdo->quote((string)$v);

// Sección del documento → código de oficina (offices.code) y código de ubicación (locations.code).
const MAPA = [
    'GERENCIA GENERAL' => ['0006', 'RIOJA'],
    'OFICINA DE DESARROLLO Y PRESUPUESTO' => ['015', 'RIOJA'],
    'OFICINA DE RECURSOS HUAMNOS' => ['0042', 'RIOJA'],
    'SECRETARIA DE GERENCIA GENERAL' => ['012', 'RIOJA'],
    'OFICINA DE TECNOLOGIA DE LA INFORMACION' => ['TI-001', 'RIOJA'],
    'GERENCIA DE ADMINISTRACION Y FINANZAS' => ['0040', 'RIOJA'],
    'OFICINA DE CONTABILIDAD' => ['0044', 'RIOJA'],
    'OFICINA DE TESORERIA' => ['0046', 'RIOJA'],
    'OFICINA DE LOGISTICA Y CONTROL PATRIMONIAL' => ['013', 'RIOJA'],
    'AREA DE ALMACEN' => ['0086', 'RIOJA'],
    'GERENCIA DE OPERACIONES' => ['0050', 'RIOJA'],
    'OFICINA DE CONTROL DE CALIDAD DE AGUA Y EFLUENTES' => ['007', 'RIOJA'],
    'GERENCIA COMERCIAL' => ['0075', 'RIOJA'],
    'OFICINA DE CONTROL COMERCIAL Y ATENCION AL CLIENTE (ASISTENTE DE COBRANZA)' => ['010', 'RIOJA'],
    'OFICINA DE CATASTRO COMERCIAL,MEDICION Y FACTURACION' => ['018', 'RIOJA'],
    'OFICINA DE CONTROL COMERCIAL Y ATENCION AL CLIENTE (ATENCION AL CLIENTE)' => ['010', 'RIOJA'],
    'GERENCIA DE OPERACIONES (INSTALACIONES DE CAPTACION UQUIHUA)' => ['0050', 'CAPTACION UQUIHUA-RIOJA'],
    'INSTALACIONES DE PLANTA DE TRATAMIENTO DE AGUA POTABLE' => ['0050', 'PTAP-RIOJA'],
    'GERENCIA DE OPERACIONES (INSTALACIONES DE CISTERNA)' => ['0050', 'CISTERNA-RIOJA'],
    'GERENCIA DE OPERACIONES (INSTALACIONES DE RESERVORIO)' => ['0050', 'RESERVORIOS-RIOJA'],
    'GERENCIA DE OPERACIONES (LINEA DE CONDUCCION )' => ['0050', 'LINEA-CONDUCCION-RIOJA'],
    'GERENCIA DE OPERACIONES (LINEA DE IMPULSION)' => ['0050', 'LINEA-IMPULSION-RIOJA'],
    'GERENCIA DE OPERACIONES (REDES DE DISTRIBUCION)' => ['0050', 'REDES-DISTRIBUCION-RIOJA'],
    'GERENCIA DE OPERACIONES (COLECTORES)' => ['0050', 'COLECTORES-RIOJA'],
    'GERENCIA DE OPERACIONES (CAMARA DE BOMBEO)' => ['0050', 'CAMARA-BOMBEO-RIOJA'],
    'GERENCIA DE OPERACIONES (CONEXIONES AGUA)' => ['0050', 'CONEXIONES-AGUA-RIOJA'],
    'GERENCIA DE OPERACIONES (CONEXIONES DESAGUE)' => ['0050', 'CONEXIONES-DESAGUE-RIOJA'],
    'GERENCIA COMERCIAL (INSTALACIONES DE MEDIDORES)' => ['0075', 'MEDIDORES-RIOJA'],
    'GERENCIA DE OPERACIONES (INSTALACIONES DE PLANTA DE TRATAMIENTO DE AGUAS RESIDUALES)' => ['0050', 'PTAR-RIOJA'],
];
// Ubicaciones nuevas (las del documento que no existen en producción)
const UBICACIONES_NUEVAS = [
    'LINEA-CONDUCCION-RIOJA' => 'Línea de Conducción',
    'LINEA-IMPULSION-RIOJA' => 'Línea de Impulsión',
    'REDES-DISTRIBUCION-RIOJA' => 'Redes de Distribución',
    'COLECTORES-RIOJA' => 'Colectores',
    'CAMARA-BOMBEO-RIOJA' => 'Cámara de Bombeo',
    'CONEXIONES-AGUA-RIOJA' => 'Conexiones de Agua',
    'CONEXIONES-DESAGUE-RIOJA' => 'Conexiones de Desagüe',
    'MEDIDORES-RIOJA' => 'Instalaciones de Medidores',
];
// Denominaciones corregidas: el XLS y la BD traen caracteres dañados (N§, A¥O, MOTOGUADA¥A…) o una errata (IMPORESORA)
const NOMBRES = [
    '060090179' => 'MOTOGUADAÑA STHIL',
    '060090180' => 'MOTOGUADAÑA STHIL',
    '060090186' => 'IMPRESORA TICKETERA TP 300',
    '060060085' => 'RADIO MOVIL SERIE Nº 799TYA0752',
    '060070006' => 'MONITOR 15" FLATRON MARCA LG SERIE Nº 603DIKDOQ333',
    '060090086' => 'LECTOR OPTICOS (CÓDIGO DE BARRAS)',
    '020040088' => 'CONEXIONES DOMICI.AGUA AÑO 2002',
    '070020016' => '01 MEDIDOR DE 1"CHORRO MUL.Nº 0224',
];
foreach ($rows as $r) {
    if (!isset(MAPA[$r['seccion']])) {
        fwrite(STDERR, "Sección sin equivalencia: {$r['seccion']}\n");
        exit(1);
    }
}

$hoy = date('d/m/Y H:i');
$cab = <<<TXT
-- =====================================================================================================================
-- INVENT · Migración de datos: bienes según «INVENTARIO 2026 (2).XLS» (inventario final al 11/11/2026)
-- Generado: {$hoy} por database/tools/inventario_2026_v2/generar_sql.php (no editar a mano)
-- Base probada: copia del volcado de producción u500541674_inventario.sql (11/11/2026 20:49)
-- =====================================================================================================================

TXT;

// ── Datos del documento ─────────────────────────────────────────────────────────────────────────────────────────────
$datos = "CREATE TEMPORARY TABLE tmp_inv2026v2_doc (\n  fila INT PRIMARY KEY, seccion VARCHAR(255) NOT NULL, codigo VARCHAR(50) NOT NULL,\n"
    . "  descripcion VARCHAR(255) NOT NULL, fecha_ingreso DATE NOT NULL, UNIQUE KEY (codigo)\n) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;\n";
foreach (array_chunk($rows, 100) as $chunk) {
    $datos .= "INSERT INTO tmp_inv2026v2_doc (fila, seccion, codigo, descripcion, fecha_ingreso) VALUES\n"
        . implode(",\n", array_map(fn($r) => "({$r['fila']}, {$q($r['seccion'])}, {$q($r['codigo'])}, {$q($r['descripcion'])}, {$q($r['fecha_ingreso'])})", $chunk)) . ";\n";
}
$datos .= "\nCREATE TEMPORARY TABLE tmp_inv2026v2_mapa (\n  seccion VARCHAR(255) PRIMARY KEY, oficina_codigo VARCHAR(50) NOT NULL, ubicacion_codigo VARCHAR(50) NOT NULL\n"
    . ") DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;\nINSERT INTO tmp_inv2026v2_mapa VALUES\n"
    . implode(",\n", array_map(fn($s, $m) => "({$q($s)}, {$q($m[0])}, {$q($m[1])})", array_keys(MAPA), MAPA)) . ";\n";
$datos .= "\nCREATE TEMPORARY TABLE tmp_inv2026v2_nombres (codigo VARCHAR(50) PRIMARY KEY, nombre VARCHAR(255) NOT NULL) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;\n"
    . "INSERT INTO tmp_inv2026v2_nombres VALUES\n" . implode(",\n", array_map(fn($c, $n) => "({$q($c)}, {$q($n)})", array_keys(NOMBRES), NOMBRES)) . ";\n";
$datos .= "\nCREATE TEMPORARY TABLE tmp_inv2026v2_ubic (codigo VARCHAR(50) PRIMARY KEY, nombre VARCHAR(150) NOT NULL) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;\n"
    . "INSERT INTO tmp_inv2026v2_ubic VALUES\n" . implode(",\n", array_map(fn($c, $n) => "({$q($c)}, {$q($n)})", array_keys(UBICACIONES_NUEVAS), UBICACIONES_NUEVAS)) . ";\n";

$aplicar = $cab . <<<'SQL'
-- QUÉ HACE (todo o nada, en una sola transacción):
--   1. Agrega 8 ubicaciones del documento que no existen (Línea de Conducción, Conexiones de Agua, Medidores, …).
--   2. Los 646 bienes del documento que ya están: oficina y ubicación según su sección del documento, fecha de ingreso
--      del documento (cambian 10) y 8 denominaciones corregidas (caracteres dañados / errata).
--   3. Agrega los 14 bienes del documento que no existen (Gerencia de Operaciones, ingresos set.–oct. 2026):
--      condición «Bueno», estado ACTIVO, sin responsable; el QR se genera solo al abrirlos o imprimir la etiqueta.
--   4. ELIMINA los 67 bienes de la importación AVALON que no figuran en el documento (no tienen fotos, movimientos,
--      verificaciones ni asignaciones; si alguno tuviera, el script se detiene sin cambiar nada).
--   5. NO toca: usuarios, responsables, oficinas, campañas, ni los 3 bienes de prueba (123465789, 1234567890123,
--      123465780) — se eliminan después con 02_eliminar_pruebas.sql.
--   6. Deja una fila en audit_logs (MIGRACION_INVENTARIO_2026_V2).
--
-- RESPALDO: crea bk_inv2026v2_assets y bk_inv2026v2_locations (copia exacta previa). El rollback los usa.
--   Igual, ANTES de ejecutar, exportar la base completa desde phpMyAdmin (Exportar → Personalizado → SQL).
--
-- SI ALGO NO CUADRA (la BD cambió desde el 11/11, faltan oficinas, etc.) se detiene con «INV2026V2: …» y NO cambia
-- ningún bien. Las tablas bk_ ya creadas se pueden dejar o borrar (DROP TABLE) antes de reintentar.
-- =====================================================================================================================

SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci;

-- ── Comprobación previa: base correcta y migración no aplicada (antes de crear nada) ─────────────────────────────────
DROP PROCEDURE IF EXISTS inv2026v2_verificar_base;
DELIMITER $$
CREATE PROCEDURE inv2026v2_verificar_base()
BEGIN
    IF DATABASE() IS NULL OR DATABASE() IN ('db_patrimonio', 'db_patrimonio_local') THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'INV2026V2: seleccione la base de producción (o la copia de pruebas) antes de importar';
    END IF;
    IF (SELECT COUNT(*) FROM audit_logs WHERE action = 'MIGRACION_INVENTARIO_2026_V2') > (SELECT COUNT(*) FROM audit_logs WHERE action = 'ROLLBACK_INVENTARIO_2026_V2') THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'INV2026V2: la migración ya se aplicó en esta base';
    END IF;
END$$
DELIMITER ;
CALL inv2026v2_verificar_base();
DROP PROCEDURE IF EXISTS inv2026v2_verificar_base;

-- ── Respaldo (fuera de la transacción: CREATE TABLE confirma implícitamente) ─────────────────────────────────────────
CREATE TABLE bk_inv2026v2_assets AS SELECT * FROM assets;
CREATE TABLE bk_inv2026v2_locations AS SELECT * FROM locations;

-- ── Datos del documento 2 (tablas temporales: sólo existen durante esta ejecución) ──────────────────────────────────
DROP TEMPORARY TABLE IF EXISTS tmp_inv2026v2_doc, tmp_inv2026v2_mapa, tmp_inv2026v2_nombres, tmp_inv2026v2_ubic;

SQL;
$aplicar .= $datos . <<<'SQL'

-- ── Aplicación con validaciones ─────────────────────────────────────────────────────────────────────────────────────
DROP PROCEDURE IF EXISTS inv2026v2_aplicar;
DELIMITER $$
CREATE PROCEDURE inv2026v2_aplicar()
BEGIN
    DECLARE v_n INT DEFAULT 0;
    DECLARE v_msg VARCHAR(255);
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    IF DATABASE() IN ('db_patrimonio', 'db_patrimonio_local') THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'INV2026V2: base local de trabajo; este script es para la copia de pruebas o producción';
    END IF;
    IF (SELECT COUNT(*) FROM audit_logs WHERE action = 'MIGRACION_INVENTARIO_2026_V2') > (SELECT COUNT(*) FROM audit_logs WHERE action = 'ROLLBACK_INVENTARIO_2026_V2') THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'INV2026V2: la migración ya se aplicó en esta base';
    END IF;

    -- Documento completo y equivalencias
    SELECT COUNT(*) INTO v_n FROM tmp_inv2026v2_doc;
    IF v_n <> 660 THEN
        SET v_msg = CONCAT('INV2026V2: el documento debe tener 660 bienes; hay ', v_n);
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
    END IF;
    SELECT COUNT(*) INTO v_n FROM tmp_inv2026v2_doc d LEFT JOIN tmp_inv2026v2_mapa m ON m.seccion = d.seccion WHERE m.seccion IS NULL;
    IF v_n <> 0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'INV2026V2: hay secciones del documento sin oficina/ubicación';
    END IF;

    -- Oficinas destino: existen, una sola por código, activas
    SELECT COUNT(*) INTO v_n FROM (SELECT DISTINCT oficina_codigo FROM tmp_inv2026v2_mapa) m
     WHERE (SELECT COUNT(*) FROM offices o WHERE o.code = m.oficina_codigo AND o.status = 1 AND o.deleted_at IS NULL) <> 1;
    IF v_n <> 0 THEN
        SET v_msg = CONCAT('INV2026V2: ', v_n, ' oficina(s) destino no existen o no están activas (ver tmp_inv2026v2_mapa)');
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
    END IF;
    -- Ubicaciones existentes que usa el documento
    SELECT COUNT(*) INTO v_n FROM (SELECT DISTINCT ubicacion_codigo FROM tmp_inv2026v2_mapa) m
     WHERE m.ubicacion_codigo NOT IN (SELECT codigo FROM tmp_inv2026v2_ubic)
       AND NOT EXISTS (SELECT 1 FROM locations l WHERE l.code = m.ubicacion_codigo AND l.deleted_at IS NULL);
    IF v_n <> 0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'INV2026V2: falta alguna ubicación existente (RIOJA, PTAP-RIOJA, PTAR-RIOJA, …)';
    END IF;

    -- Situación esperada (la del volcado del 11/11/2026). Si producción cambió, se detiene para revisar.
    SELECT COUNT(*) INTO v_n FROM assets a JOIN tmp_inv2026v2_doc d ON d.codigo = a.custom_code;
    IF v_n <> 646 THEN
        SET v_msg = CONCAT('INV2026V2: se esperaban 646 bienes del documento ya registrados; hay ', v_n);
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
    END IF;
    SELECT COUNT(*) INTO v_n FROM assets a WHERE a.created_by IS NULL AND NOT EXISTS (SELECT 1 FROM tmp_inv2026v2_doc d WHERE d.codigo = a.custom_code);
    IF v_n <> 67 THEN
        SET v_msg = CONCAT('INV2026V2: se esperaban 67 bienes AVALON fuera del documento; hay ', v_n);
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
    END IF;
    SELECT COUNT(*) INTO v_n FROM assets a WHERE a.created_by IS NOT NULL AND NOT EXISTS (SELECT 1 FROM tmp_inv2026v2_doc d WHERE d.codigo = a.custom_code)
       AND a.custom_code NOT IN ('123465789', '1234567890123', '123465780');
    IF v_n <> 0 THEN
        SET v_msg = CONCAT('INV2026V2: hay ', v_n, ' bien(es) registrados en el sistema fuera del documento y distintos de los 3 de prueba');
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
    END IF;

    -- Bienes a eliminar: sin historial ni dependencias
    DROP TEMPORARY TABLE IF EXISTS tmp_inv2026v2_eliminar;
    CREATE TEMPORARY TABLE tmp_inv2026v2_eliminar (id INT UNSIGNED PRIMARY KEY)
        SELECT a.id FROM assets a WHERE a.created_by IS NULL AND NOT EXISTS (SELECT 1 FROM tmp_inv2026v2_doc d WHERE d.codigo = a.custom_code);
    SELECT (SELECT COUNT(*) FROM asset_photos WHERE asset_id IN (SELECT id FROM tmp_inv2026v2_eliminar))
         + (SELECT COUNT(*) FROM movements WHERE asset_id IN (SELECT id FROM tmp_inv2026v2_eliminar))
         + (SELECT COUNT(*) FROM inventory_verifications WHERE asset_id IN (SELECT id FROM tmp_inv2026v2_eliminar))
         + (SELECT COUNT(*) FROM inventory_verification_history WHERE asset_id IN (SELECT id FROM tmp_inv2026v2_eliminar))
         + (SELECT COUNT(*) FROM inventory_campaign_assignment_assets WHERE asset_id IN (SELECT id FROM tmp_inv2026v2_eliminar))
         + (SELECT COUNT(*) FROM mobile_sync_operations WHERE asset_id IN (SELECT id FROM tmp_inv2026v2_eliminar))
      INTO v_n;
    IF v_n <> 0 THEN
        SET v_msg = CONCAT('INV2026V2: los bienes a eliminar tienen ', v_n, ' registro(s) relacionados (fotos, movimientos, verificaciones…)');
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
    END IF;

    START TRANSACTION;

    -- 1. Ubicaciones nuevas
    INSERT INTO locations (code, name, description, status)
    SELECT u.codigo, u.nombre, 'Según INVENTARIO 2026 (2)', 1 FROM tmp_inv2026v2_ubic u
     WHERE NOT EXISTS (SELECT 1 FROM locations l WHERE l.code = u.codigo);

    -- 2. Bienes existentes: oficina, ubicación y fecha de ingreso según el documento
    UPDATE assets a
      JOIN tmp_inv2026v2_doc d ON d.codigo = a.custom_code
      JOIN tmp_inv2026v2_mapa m ON m.seccion = d.seccion
      JOIN offices o ON o.code = m.oficina_codigo
      JOIN locations l ON l.code = m.ubicacion_codigo
       SET a.office_id = o.id, a.location_id = l.id, a.entry_date = d.fecha_ingreso;
    --    Denominaciones corregidas
    UPDATE assets a JOIN tmp_inv2026v2_nombres n ON n.codigo = a.custom_code SET a.type = n.nombre;

    -- 3. Bienes del documento que no existían
    INSERT INTO assets (custom_code, type, entry_date, asset_status, operational_status, office_id, location_id, observations, created_by, status)
    SELECT d.codigo, d.descripcion, d.fecha_ingreso, 'Bueno', 'ACTIVO', o.id, l.id,
           'Incorporado según INVENTARIO 2026 (2) — migración del 12/11/2026', NULL, 1
      FROM tmp_inv2026v2_doc d
      JOIN tmp_inv2026v2_mapa m ON m.seccion = d.seccion
      JOIN offices o ON o.code = m.oficina_codigo
      JOIN locations l ON l.code = m.ubicacion_codigo
     WHERE NOT EXISTS (SELECT 1 FROM assets a WHERE a.custom_code = d.codigo)
     ORDER BY d.fila;
    IF ROW_COUNT() <> 14 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'INV2026V2: no se agregaron exactamente 14 bienes';
    END IF;

    -- 4. Bienes fuera del documento
    DELETE FROM assets WHERE id IN (SELECT id FROM tmp_inv2026v2_eliminar);
    IF ROW_COUNT() <> 67 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'INV2026V2: no se eliminaron exactamente 67 bienes';
    END IF;

    -- Comprobación final: los 660 del documento, cada uno en su oficina/ubicación; fuera del documento sólo los 3 de prueba
    SELECT COUNT(*) INTO v_n FROM tmp_inv2026v2_doc d
      JOIN tmp_inv2026v2_mapa m ON m.seccion = d.seccion
      JOIN assets a ON a.custom_code = d.codigo
      JOIN offices o ON o.id = a.office_id AND o.code = m.oficina_codigo
      JOIN locations l ON l.id = a.location_id AND l.code = m.ubicacion_codigo
     WHERE a.entry_date = d.fecha_ingreso;
    IF v_n <> 660 THEN
        SET v_msg = CONCAT('INV2026V2: comprobación final fallida: ', v_n, ' de 660 bienes coinciden con el documento');
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
    END IF;
    SELECT COUNT(*) INTO v_n FROM assets a WHERE NOT EXISTS (SELECT 1 FROM tmp_inv2026v2_doc d WHERE d.codigo = a.custom_code)
       AND a.custom_code NOT IN ('123465789', '1234567890123', '123465780');
    IF v_n <> 0 THEN
        SET v_msg = CONCAT('INV2026V2: comprobación final fallida: ', v_n, ' bienes fuera del documento además de los 3 de prueba');
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
    END IF;

    INSERT INTO audit_logs (user_id, action, module, affected_table, affected_record_id, ip_address, user_agent, details)
    VALUES (NULL, 'MIGRACION_INVENTARIO_2026_V2', 'Assets', 'assets', NULL, 'migracion', 'SQL 01_aplicar_inventario_2026_v2.sql',
            JSON_OBJECT('documento', 'INVENTARIO 2026 (2).XLS', 'al', '2026-11-11', 'bienes_documento', 660, 'agregados', 14,
                        'eliminados', 67, 'ubicaciones_nuevas', 8, 'respaldo', 'bk_inv2026v2_assets / bk_inv2026v2_locations'));

    COMMIT;
END$$
DELIMITER ;

CALL inv2026v2_aplicar();
DROP PROCEDURE IF EXISTS inv2026v2_aplicar;

-- ── Resultado (debe decir: 663 bienes = 660 del documento + 3 de prueba) ─────────────────────────────────────────────
SELECT COUNT(*) AS bienes_total,
       SUM(EXISTS (SELECT 1 FROM tmp_inv2026v2_doc d WHERE d.codigo = a.custom_code)) AS del_documento,
       SUM(NOT EXISTS (SELECT 1 FROM tmp_inv2026v2_doc d WHERE d.codigo = a.custom_code)) AS fuera_del_documento
  FROM assets a;

SQL;

$rollback = $cab . <<<'SQL'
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

SQL;

$dir = __DIR__;
file_put_contents("{$dir}/01_aplicar_inventario_2026_v2.sql", $aplicar);
file_put_contents("{$dir}/01_rollback_inventario_2026_v2.sql", $rollback);
echo "ok: 01_aplicar_inventario_2026_v2.sql (" . strlen($aplicar) . " bytes), 01_rollback_inventario_2026_v2.sql\n";
