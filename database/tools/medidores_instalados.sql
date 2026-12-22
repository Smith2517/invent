-- MEDIDORES INSTALADOS -> NO ENCONTRADO (campaña 3, inventariador Katty = usuario 3)
-- Gerencia Comercial (oficina 36): responsable pasa a ODAR JAY MONTEZA LOPEZ (responsable 56)

-- PASO 1: VER LA LISTA (no modifica nada)
SELECT a.id, a.custom_code, a.type, o.name AS oficina,
       CONCAT(r.names, ' ', r.surnames) AS responsable_actual,
       IF(a.office_id = 36, 'ODAR JAY MONTEZA LOPEZ', CONCAT(r.names, ' ', r.surnames)) AS responsable_final
FROM assets a
LEFT JOIN offices o      ON o.id = a.office_id
LEFT JOIN responsibles r ON r.id = a.responsible_id
WHERE a.type LIKE '%MEDIDOR%'
  AND a.operational_status <> 'DADO_DE_BAJA'
  AND NOT EXISTS (SELECT 1 FROM inventory_verifications v WHERE v.campaign_id = 3 AND v.asset_id = a.id)
ORDER BY o.name, a.custom_code;

-- PASOS 2 a 4: EJECUTAR TODO JUNTO
START TRANSACTION;

-- PASO 2: registrar el movimiento "Cambio Responsable" (Gerencia Comercial -> ODAR JAY)
INSERT INTO movements
    (movement_type, source, campaign_id, asset_id, origin_responsible_id, target_responsible_id,
     movement_date, observations, created_by, snapshot_before, snapshot_after)
SELECT 'Cambio Responsable', 'INVENTARIO', 3, a.id, a.responsible_id, 56,
       CURDATE(), 'MEDIDORES INSTALADOS - cambio de responsable (campaña 3)', 3,
       JSON_OBJECT('custom_code', a.custom_code,
                   'responsible', JSON_OBJECT('id', a.responsible_id, 'name', TRIM(CONCAT(COALESCE(r.names,''),' ',COALESCE(r.surnames,'')))),
                   'office', JSON_OBJECT('id', a.office_id, 'name', o.name),
                   'location', JSON_OBJECT('id', a.location_id, 'name', l.name),
                   'asset_status', a.asset_status, 'operational_status', a.operational_status, 'dado_de_baja', false),
       JSON_OBJECT('custom_code', a.custom_code,
                   'responsible', JSON_OBJECT('id', 56, 'name', 'ODAR JAY MONTEZA LOPEZ'),
                   'office', JSON_OBJECT('id', a.office_id, 'name', o.name),
                   'location', JSON_OBJECT('id', a.location_id, 'name', l.name),
                   'asset_status', a.asset_status, 'operational_status', a.operational_status, 'dado_de_baja', false)
FROM assets a
LEFT JOIN responsibles r ON r.id = a.responsible_id
LEFT JOIN offices o      ON o.id = a.office_id
LEFT JOIN locations l    ON l.id = a.location_id
WHERE a.type LIKE '%MEDIDOR%'
  AND a.office_id = 36
  AND NOT (a.responsible_id <=> 56)
  AND a.operational_status <> 'DADO_DE_BAJA'
  AND NOT EXISTS (SELECT 1 FROM inventory_verifications v WHERE v.campaign_id = 3 AND v.asset_id = a.id);

-- PASO 3: cambiar el responsable en el bien
UPDATE assets a
SET a.responsible_id = 56
WHERE a.type LIKE '%MEDIDOR%'
  AND a.office_id = 36
  AND NOT (a.responsible_id <=> 56)
  AND a.operational_status <> 'DADO_DE_BAJA'
  AND NOT EXISTS (SELECT 1 FROM inventory_verifications v WHERE v.campaign_id = 3 AND v.asset_id = a.id);

-- PASO 4: marcar NO ENCONTRADO, observación MEDIDORES INSTALADOS, inventariador Katty (usuario 3)
INSERT INTO inventory_verifications
    (campaign_id, asset_id, found, asset_status, office_id, responsible_id, observations, verified_by, verified_at)
SELECT 3, a.id, 0, a.asset_status, a.office_id, a.responsible_id, 'MEDIDORES INSTALADOS', 3, NOW()
FROM assets a
WHERE a.type LIKE '%MEDIDOR%'
  AND a.operational_status <> 'DADO_DE_BAJA'
  AND NOT EXISTS (SELECT 1 FROM inventory_verifications v WHERE v.campaign_id = 3 AND v.asset_id = a.id);

COMMIT;


-- =====================================================================
-- GERENCIA DE OPERACIONES (oficina 32): responsable JEAN ANTHONY LIZANA CARRASCO (39)
-- Sirve se haya ejecutado o no el bloque anterior.
-- =====================================================================

-- VER LA LISTA
SELECT a.id, a.custom_code, a.type, o.name AS oficina,
       CONCAT(r.names, ' ', r.surnames) AS responsable_actual,
       v.found AS verificacion, v.observations
FROM assets a
LEFT JOIN offices o      ON o.id = a.office_id
LEFT JOIN responsibles r ON r.id = a.responsible_id
LEFT JOIN inventory_verifications v ON v.campaign_id = 3 AND v.asset_id = a.id
WHERE a.type LIKE '%MEDIDOR%'
  AND a.office_id = 32
  AND a.operational_status <> 'DADO_DE_BAJA'
ORDER BY a.custom_code;

-- EJECUTAR TODO JUNTO
START TRANSACTION;

-- a) Movimiento "Cambio Responsable" (Gerencia de Operaciones -> JEAN ANTHONY)
INSERT INTO movements
    (movement_type, source, campaign_id, asset_id, origin_responsible_id, target_responsible_id,
     movement_date, observations, created_by, snapshot_before, snapshot_after)
SELECT 'Cambio Responsable', 'INVENTARIO', 3, a.id, a.responsible_id, 39,
       CURDATE(), 'MEDIDORES INSTALADOS - cambio de responsable (campaña 3)', 3,
       JSON_OBJECT('custom_code', a.custom_code,
                   'responsible', JSON_OBJECT('id', a.responsible_id, 'name', TRIM(CONCAT(COALESCE(r.names,''),' ',COALESCE(r.surnames,'')))),
                   'office', JSON_OBJECT('id', a.office_id, 'name', o.name),
                   'location', JSON_OBJECT('id', a.location_id, 'name', l.name),
                   'asset_status', a.asset_status, 'operational_status', a.operational_status, 'dado_de_baja', false),
       JSON_OBJECT('custom_code', a.custom_code,
                   'responsible', JSON_OBJECT('id', 39, 'name', 'JEAN ANTHONY LIZANA CARRASCO'),
                   'office', JSON_OBJECT('id', a.office_id, 'name', o.name),
                   'location', JSON_OBJECT('id', a.location_id, 'name', l.name),
                   'asset_status', a.asset_status, 'operational_status', a.operational_status, 'dado_de_baja', false)
FROM assets a
LEFT JOIN responsibles r ON r.id = a.responsible_id
LEFT JOIN offices o      ON o.id = a.office_id
LEFT JOIN locations l    ON l.id = a.location_id
WHERE a.type LIKE '%MEDIDOR%'
  AND a.office_id = 32
  AND NOT (a.responsible_id <=> 39)
  AND a.operational_status <> 'DADO_DE_BAJA';

-- b) Cambia el responsable en el bien
UPDATE assets a
SET a.responsible_id = 39
WHERE a.type LIKE '%MEDIDOR%'
  AND a.office_id = 32
  AND NOT (a.responsible_id <=> 39)
  AND a.operational_status <> 'DADO_DE_BAJA';

-- c) Si ya estaban marcados como MEDIDORES INSTALADOS, corrige el responsable en esa verificación
UPDATE inventory_verifications v
JOIN assets a ON a.id = v.asset_id
SET v.responsible_id = 39
WHERE v.campaign_id = 3
  AND v.found = 0
  AND v.observations = 'MEDIDORES INSTALADOS'
  AND a.type LIKE '%MEDIDOR%'
  AND a.office_id = 32
  AND NOT (v.responsible_id <=> 39);

-- d) Los que aún estén pendientes: NO ENCONTRADO, MEDIDORES INSTALADOS, inventariador Katty
INSERT INTO inventory_verifications
    (campaign_id, asset_id, found, asset_status, office_id, responsible_id, observations, verified_by, verified_at)
SELECT 3, a.id, 0, a.asset_status, a.office_id, a.responsible_id, 'MEDIDORES INSTALADOS', 3, NOW()
FROM assets a
WHERE a.type LIKE '%MEDIDOR%'
  AND a.office_id = 32
  AND a.operational_status <> 'DADO_DE_BAJA'
  AND NOT EXISTS (SELECT 1 FROM inventory_verifications v WHERE v.campaign_id = 3 AND v.asset_id = a.id);

COMMIT;


-- =====================================================================
-- CONEXIONES (palabra CONEX) - Gerencia de Operaciones (32): responsable JEAN ANTHONY (39)
-- Observacion: CONEXIONES INSTALADAS
-- =====================================================================

-- VER LA LISTA
SELECT a.id, a.custom_code, a.type, o.name AS oficina,
       CONCAT(r.names, ' ', r.surnames) AS responsable_actual,
       v.found AS verificacion, v.observations
FROM assets a
LEFT JOIN offices o      ON o.id = a.office_id
LEFT JOIN responsibles r ON r.id = a.responsible_id
LEFT JOIN inventory_verifications v ON v.campaign_id = 3 AND v.asset_id = a.id
WHERE a.type LIKE '%CONEX%'
  AND a.office_id = 32
  AND a.operational_status <> 'DADO_DE_BAJA'
ORDER BY a.custom_code;

-- EJECUTAR TODO JUNTO
START TRANSACTION;

-- a) Movimiento "Cambio Responsable" (Gerencia de Operaciones -> JEAN ANTHONY)
INSERT INTO movements
    (movement_type, source, campaign_id, asset_id, origin_responsible_id, target_responsible_id,
     movement_date, observations, created_by, snapshot_before, snapshot_after)
SELECT 'Cambio Responsable', 'INVENTARIO', 3, a.id, a.responsible_id, 39,
       CURDATE(), 'CONEXIONES INSTALADAS - cambio de responsable (campaña 3)', 3,
       JSON_OBJECT('custom_code', a.custom_code,
                   'responsible', JSON_OBJECT('id', a.responsible_id, 'name', TRIM(CONCAT(COALESCE(r.names,''),' ',COALESCE(r.surnames,'')))),
                   'office', JSON_OBJECT('id', a.office_id, 'name', o.name),
                   'location', JSON_OBJECT('id', a.location_id, 'name', l.name),
                   'asset_status', a.asset_status, 'operational_status', a.operational_status, 'dado_de_baja', false),
       JSON_OBJECT('custom_code', a.custom_code,
                   'responsible', JSON_OBJECT('id', 39, 'name', 'JEAN ANTHONY LIZANA CARRASCO'),
                   'office', JSON_OBJECT('id', a.office_id, 'name', o.name),
                   'location', JSON_OBJECT('id', a.location_id, 'name', l.name),
                   'asset_status', a.asset_status, 'operational_status', a.operational_status, 'dado_de_baja', false)
FROM assets a
LEFT JOIN responsibles r ON r.id = a.responsible_id
LEFT JOIN offices o      ON o.id = a.office_id
LEFT JOIN locations l    ON l.id = a.location_id
WHERE a.type LIKE '%CONEX%'
  AND a.office_id = 32
  AND NOT (a.responsible_id <=> 39)
  AND a.operational_status <> 'DADO_DE_BAJA';

-- b) Cambia el responsable en el bien
UPDATE assets a
SET a.responsible_id = 39
WHERE a.type LIKE '%CONEX%'
  AND a.office_id = 32
  AND NOT (a.responsible_id <=> 39)
  AND a.operational_status <> 'DADO_DE_BAJA';

-- c) Si ya estaban marcados como CONEXIONES INSTALADAS, corrige el responsable en esa verificación
UPDATE inventory_verifications v
JOIN assets a ON a.id = v.asset_id
SET v.responsible_id = 39
WHERE v.campaign_id = 3
  AND v.found = 0
  AND v.observations = 'CONEXIONES INSTALADAS'
  AND a.type LIKE '%CONEX%'
  AND a.office_id = 32
  AND NOT (v.responsible_id <=> 39);

-- d) Los que aún estén pendientes: NO ENCONTRADO, CONEXIONES INSTALADAS, inventariador Katty
INSERT INTO inventory_verifications
    (campaign_id, asset_id, found, asset_status, office_id, responsible_id, observations, verified_by, verified_at)
SELECT 3, a.id, 0, a.asset_status, a.office_id, a.responsible_id, 'CONEXIONES INSTALADAS', 3, NOW()
FROM assets a
WHERE a.type LIKE '%CONEX%'
  AND a.office_id = 32
  AND a.operational_status <> 'DADO_DE_BAJA'
  AND NOT EXISTS (SELECT 1 FROM inventory_verifications v WHERE v.campaign_id = 3 AND v.asset_id = a.id);

COMMIT;
