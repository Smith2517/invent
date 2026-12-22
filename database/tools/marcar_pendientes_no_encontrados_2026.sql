-- Marca como NO ENCONTRADOS los bienes pendientes de la campaña 3 «INVENTARIO 2026», a nombre de Katty (usuario 3).
-- Solo actúa si la campaña está abierta. No modifica condición, oficina, custodio ni ubicación del bien.

SET @campana = 3;
SET @usuario = 3;
SET @obs     = 'NO UBICADO AL CIERRE DEL INVENTARIO 2026 (REGISTRO MASIVO)';
SET @ahora   = NOW();

START TRANSACTION;

INSERT INTO inventory_verifications
    (campaign_id, asset_id, found, asset_status, office_id, responsible_id, observations, verified_by, verified_at, created_at, updated_at)
SELECT @campana, a.id, 0, a.asset_status, a.office_id, a.responsible_id, @obs, @usuario, @ahora, @ahora, @ahora
FROM assets a
JOIN inventory_campaigns c ON c.id = @campana AND c.status = 'OPEN'
LEFT JOIN inventory_verifications v ON v.asset_id = a.id AND v.campaign_id = @campana
WHERE a.operational_status IN ('ACTIVO', 'ARCHIVADO') AND v.id IS NULL;

INSERT INTO audit_logs (user_id, action, module, affected_table, affected_record_id, ip_address, user_agent, details, created_at)
SELECT @usuario, 'VERIFY_ASSET', 'Inventario', 'inventory_verifications', v.id, '127.0.0.1', 'SQL-MASIVO',
       JSON_OBJECT(
           'mensaje', CONCAT('Bien ', a.custom_code, ' inventariado en campaña ', @campana),
           'campaign_id', @campana, 'asset_id', a.id, 'custom_code', a.custom_code,
           'resultado', JSON_OBJECT('found', 0, 'asset_status', v.asset_status, 'office_id', v.office_id,
                                    'responsible_id', v.responsible_id, 'observations', v.observations,
                                    'location_id', NULL, 'category_id', NULL, 'characteristics', NULL,
                                    'condition_reason_id', NULL, 'evidencia_foto', NULL),
           'reemplaza_a', NULL,
           'origen', 'SQL_MASIVO'),
       @ahora
FROM inventory_verifications v
JOIN assets a ON a.id = v.asset_id
WHERE v.campaign_id = @campana AND v.found = 0 AND v.verified_by = @usuario AND v.verified_at = @ahora;

COMMIT;

SELECT COUNT(*) AS total, SUM(v.found = 1) AS encontrados, SUM(v.found = 0) AS no_encontrados, SUM(v.id IS NULL) AS pendientes
FROM assets a
LEFT JOIN inventory_verifications v ON v.asset_id = a.id AND v.campaign_id = @campana
WHERE (a.operational_status IN ('ACTIVO', 'ARCHIVADO') OR v.id IS NOT NULL);
