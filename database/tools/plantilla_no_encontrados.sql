-- =====================================================================================================
-- PLANTILLA: MARCAR COMO «NO ENCONTRADO» TODOS LOS BIENES QUE CONTENGAN UNA PALABRA EN SU DESCRIPCIÓN
-- y pasarlos a un responsable. SÓLO CAMBIE LOS VALORES DE LAS SECCIONES «DATOS A CAMBIAR».
-- Ejecute cada paso completo (de una vez) en phpMyAdmin.
-- =====================================================================================================


-- ===================== PASO 0 (opcional): CONSULTAR LOS IDs QUE NECESITA =====================
SELECT id, name FROM offices WHERE deleted_at IS NULL ORDER BY name;                       -- oficinas
SELECT id, CONCAT(names, ' ', surnames) AS responsable, position, office_id
FROM responsibles WHERE deleted_at IS NULL ORDER BY names;                                  -- responsables
SELECT id, full_name FROM users;                                                            -- inventariadores


-- ===================== PASO 1: VER LA LISTA (no modifica nada) =====================

-- >>>>>>>>>> DATOS A CAMBIAR <<<<<<<<<<
SET @palabra        = 'CONEX';                   -- palabra que se busca en la descripción del bien
SET @oficina_id     = 32;                        -- oficina de los bienes (32 = Gerencia de Operaciones)
-- >>>>>>>>>>>>>>>>>>>><<<<<<<<<<<<<<<<<<<<

SELECT a.id, a.custom_code, a.type, o.name AS oficina,
       CONCAT(r.names, ' ', r.surnames) AS responsable_actual,
       v.found AS verificacion, v.observations
FROM assets a
LEFT JOIN offices o      ON o.id = a.office_id
LEFT JOIN responsibles r ON r.id = a.responsible_id
LEFT JOIN inventory_verifications v ON v.campaign_id = 3 AND v.asset_id = a.id
WHERE a.type LIKE CONCAT('%', @palabra, '%') COLLATE utf8mb4_unicode_ci
  AND a.office_id = @oficina_id
  AND a.operational_status <> 'DADO_DE_BAJA'
ORDER BY a.custom_code;


-- ===================== PASO 2: EJECUTAR TODO JUNTO =====================

-- >>>>>>>>>> DATOS A CAMBIAR (los mismos del PASO 1 + los demás) <<<<<<<<<<
SET @palabra        = 'CONEX';                   -- palabra que se busca en la descripción del bien
SET @observacion    = 'CONEXIONES INSTALADAS';   -- observación que quedará en la verificación
SET @oficina_id     = 32;                        -- oficina de los bienes (32 = Gerencia de Operaciones)
SET @responsable_id = 39;                        -- nuevo responsable (39 = JEAN ANTHONY LIZANA CARRASCO)
SET @inventariador  = 3;                         -- usuario que figura como inventariador (3 = Katty)
SET @campana_id     = 3;                         -- campaña (3 = INVENTARIO 2026)
-- >>>>>>>>>>>>>>>>>>>><<<<<<<<<<<<<<<<<<<<

START TRANSACTION;

-- a) Movimiento "Cambio Responsable" (sólo los bienes cuyo responsable cambia)
INSERT INTO movements
    (movement_type, source, campaign_id, asset_id, origin_responsible_id, target_responsible_id,
     movement_date, observations, created_by, snapshot_before, snapshot_after)
SELECT 'Cambio Responsable', 'INVENTARIO', @campana_id, a.id, a.responsible_id, @responsable_id,
       CURDATE(), CONCAT(@observacion, ' - cambio de responsable (campaña ', @campana_id, ')'), @inventariador,
       JSON_OBJECT('custom_code', a.custom_code,
                   'responsible', JSON_OBJECT('id', a.responsible_id, 'name', TRIM(CONCAT(COALESCE(r.names,''),' ',COALESCE(r.surnames,'')))),
                   'office', JSON_OBJECT('id', a.office_id, 'name', o.name),
                   'location', JSON_OBJECT('id', a.location_id, 'name', l.name),
                   'asset_status', a.asset_status, 'operational_status', a.operational_status, 'dado_de_baja', false),
       JSON_OBJECT('custom_code', a.custom_code,
                   'responsible', JSON_OBJECT('id', rn.id, 'name', TRIM(CONCAT(rn.names,' ',rn.surnames))),
                   'office', JSON_OBJECT('id', a.office_id, 'name', o.name),
                   'location', JSON_OBJECT('id', a.location_id, 'name', l.name),
                   'asset_status', a.asset_status, 'operational_status', a.operational_status, 'dado_de_baja', false)
FROM assets a
JOIN responsibles rn     ON rn.id = @responsable_id          -- si el responsable no existe, no se hace nada
LEFT JOIN responsibles r ON r.id = a.responsible_id
LEFT JOIN offices o      ON o.id = a.office_id
LEFT JOIN locations l    ON l.id = a.location_id
WHERE a.type LIKE CONCAT('%', @palabra, '%') COLLATE utf8mb4_unicode_ci
  AND a.office_id = @oficina_id
  AND NOT (a.responsible_id <=> @responsable_id)
  AND a.operational_status <> 'DADO_DE_BAJA';

SELECT ROW_COUNT() AS movimientos_registrados;

-- b) Cambia el responsable en el bien
UPDATE assets a
JOIN responsibles rn ON rn.id = @responsable_id
SET a.responsible_id = @responsable_id
WHERE a.type LIKE CONCAT('%', @palabra, '%') COLLATE utf8mb4_unicode_ci
  AND a.office_id = @oficina_id
  AND NOT (a.responsible_id <=> @responsable_id)
  AND a.operational_status <> 'DADO_DE_BAJA';

SELECT ROW_COUNT() AS responsables_cambiados;   -- debe ser igual a movimientos_registrados

-- c) Si ya estaban marcados con esta misma observación, corrige el responsable en esa verificación
UPDATE inventory_verifications v
JOIN assets a ON a.id = v.asset_id
SET v.responsible_id = a.responsible_id
WHERE v.campaign_id = @campana_id
  AND v.found = 0
  AND v.observations = @observacion COLLATE utf8mb4_unicode_ci
  AND a.type LIKE CONCAT('%', @palabra, '%') COLLATE utf8mb4_unicode_ci
  AND a.office_id = @oficina_id
  AND NOT (v.responsible_id <=> a.responsible_id);

-- d) Los que aún estén pendientes: NO ENCONTRADO con la observación indicada
INSERT INTO inventory_verifications
    (campaign_id, asset_id, found, asset_status, office_id, responsible_id, observations, verified_by, verified_at)
SELECT @campana_id, a.id, 0, a.asset_status, a.office_id, a.responsible_id, @observacion, @inventariador, NOW()
FROM assets a
JOIN inventory_campaigns c ON c.id = @campana_id AND c.status = 'OPEN'   -- sólo si la campaña está abierta
WHERE a.type LIKE CONCAT('%', @palabra, '%') COLLATE utf8mb4_unicode_ci
  AND a.office_id = @oficina_id
  AND a.operational_status <> 'DADO_DE_BAJA'
  AND NOT EXISTS (SELECT 1 FROM inventory_verifications v WHERE v.campaign_id = @campana_id AND v.asset_id = a.id);

SELECT ROW_COUNT() AS marcados_no_encontrado;

COMMIT;
