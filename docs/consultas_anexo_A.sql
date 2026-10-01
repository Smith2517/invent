-- Consultas que respaldan cada cifra del Anexo A de AUDITORIA_SISTEMA.md
-- SÓLO LECTURA. Ejecutar sobre la copia:
--   mysql -uroot -t db_patrimonio_test < docs/consultas_anexo_A.sql
-- Cada consulta devuelve (n, metrica, valor) en el mismo orden que las filas del Anexo A.

-- A1 · Bienes registrados / activos / eliminados (activo = deleted_at IS NULL)
SELECT 'A1' AS n, 'Bienes registrados / activos / eliminados' AS metrica,
       CONCAT(COUNT(*), ' / ', SUM(deleted_at IS NULL), ' / ', SUM(deleted_at IS NOT NULL)) AS valor
FROM assets;

-- A2 · Bienes activos sin autor (created_by NULL) y eliminados con autor
SELECT 'A2', 'Activos con created_by NULL / eliminados con autor',
       CONCAT(SUM(deleted_at IS NULL AND created_by IS NULL), ' de ', SUM(deleted_at IS NULL),
              ' / ', SUM(deleted_at IS NOT NULL AND created_by IS NOT NULL))
FROM assets;

-- A3 · Bienes activos sin QR registrado en BD (qr_code NULL o vacío; no verifica el archivo en disco)
SELECT 'A3', 'Activos sin QR registrado', SUM(qr_code IS NULL OR qr_code = '')
FROM assets WHERE deleted_at IS NULL;

-- A4 · Fecha de baja: válidas, 0000-00-00 y causal informada (todos los bienes)
SELECT 'A4', 'discharge_date válida / 0000-00-00 / con causal de baja',
       CONCAT(SUM(discharge_date IS NOT NULL AND discharge_date <> '0000-00-00'), ' / ',
              SUM(discharge_date = '0000-00-00'), ' / ',
              SUM(discharge_reason IS NOT NULL AND discharge_reason <> ''))
FROM assets;

-- A4b · Detalle de los registros con fecha de baja informada
SELECT 'A4b', CONCAT('id ', id, ' ', custom_code), CONCAT('fecha=', discharge_date, ' causal=', IFNULL(discharge_reason, '-'),
       ' activo=', IF(deleted_at IS NULL, 'sí', 'no'))
FROM assets WHERE discharge_date IS NOT NULL ORDER BY id;

-- A5 · Denominaciones de exactamente 50 caracteres (probable truncamiento con VARCHAR(50)), activos
SELECT 'A5', 'Activos con type de 50 caracteres', COUNT(*)
FROM assets WHERE deleted_at IS NULL AND CHAR_LENGTH(type) = 50;

-- A6 · Números de serie repetidos entre bienes activos
--      (se excluyen vacíos y marcadores sin dato: S/N, SN, S/S, N/A, -, 0)
SELECT 'A6', 'Números de serie repetidos (valores / bienes afectados)',
       CONCAT(COUNT(*), ' / ', IFNULL(SUM(veces), 0))
FROM (SELECT serial_number, COUNT(*) AS veces FROM assets
      WHERE deleted_at IS NULL AND serial_number IS NOT NULL
        AND TRIM(serial_number) NOT IN ('', 'S/N', 'SN', 'S/S', 'N/A', '-', '0')
      GROUP BY serial_number HAVING COUNT(*) > 1) d;

-- A7 · Campañas de inventario y verificaciones
SELECT 'A7', 'Campañas (año:estado) / verificaciones',
       CONCAT(IFNULL((SELECT GROUP_CONCAT(CONCAT(year, ':', status) ORDER BY year) FROM inventory_campaigns), '-'),
              ' / ', (SELECT COUNT(*) FROM inventory_verifications));

-- A8 · Movimientos registrados, por tipo
SELECT 'A8', 'Movimientos (total: por tipo)',
       CONCAT((SELECT COUNT(*) FROM movements), ': ',
              IFNULL((SELECT GROUP_CONCAT(CONCAT(movement_type, '=', c) ORDER BY movement_type)
                      FROM (SELECT movement_type, COUNT(*) c FROM movements GROUP BY movement_type) t), '-'));

-- A9 · Usuarios activos (no eliminados) / roles
SELECT 'A9', 'Usuarios no eliminados (status=0) / roles',
       CONCAT((SELECT COUNT(*) FROM users WHERE deleted_at IS NULL), ' (',
              (SELECT COUNT(*) FROM users WHERE deleted_at IS NULL AND status = 0), ') / ',
              (SELECT COUNT(*) FROM roles WHERE deleted_at IS NULL));

-- A10 · sql_mode global del servidor
SELECT 'A10', 'sql_mode global', @@GLOBAL.sql_mode;

-- A11 · Versión de MariaDB (la de PHP se obtiene con: php -v)
SELECT 'A11', 'Versión del servidor de BD', VERSION();
