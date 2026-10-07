<?php

namespace App\Models;

use App\Core\Model;
use PDO;

/**
 * Fase 5 · Movimientos patrimoniales (tabla existente `movements`): QUÉ le ocurrió a un bien.
 * Complementa a audit_logs, que registra qué hizo el usuario en el sistema.
 *
 * Historial de sólo inserción: este modelo no actualiza ni borra (y la BD lo impide con triggers, migración 006).
 * Una corrección se registra como un movimiento posterior (regla de negocio aún no definida: ver INFORME_FASE_5 §26).
 */
class Movement extends Model
{
    protected string $table = 'movements';
    protected bool $useSoftDelete = false;

    /**
     * Tipos existentes (ENUM de la tabla). Transferencia y Reasignacion existen pero ninguna operación los usa hoy.
     * Fase 8 (migración 007): Archivamiento y Reactivacion (archivar / reactivar un bien).
     */
    public const TYPES = ['Alta', 'Baja', 'Transferencia', 'Cambio Responsable', 'Cambio Ubicacion', 'Reasignacion', 'Archivamiento', 'Reactivacion'];
    /** Origen del movimiento */
    public const SOURCE_ADMIN = 'ADMINISTRATIVO';
    public const SOURCE_INVENTORY = 'INVENTARIO';

    /**
     * Estado patrimonial del bien en este momento, con los nombres vigentes (no depende de cómo cambien después
     * el bien o los catálogos). Sin fotos ni datos contables: sólo lo que un movimiento cambia.
     */
    public function snapshot(array $asset): array
    {
        $stmt = $this->db->prepare("
            SELECT CONCAT(COALESCE(r.names, ''), ' ', COALESCE(r.surnames, '')) AS responsible_name,
                   o.name AS office_name, l.name AS location_name
            FROM (SELECT 1) x
            LEFT JOIN `responsibles` r ON r.id = :r
            LEFT JOIN `offices` o ON o.id = :o
            LEFT JOIN `locations` l ON l.id = :l
        ");
        $stmt->execute(['r' => $asset['responsible_id'] ?? null, 'o' => $asset['office_id'] ?? null, 'l' => $asset['location_id'] ?? null]);
        $n = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
        return [
            'custom_code'  => $asset['custom_code'] ?? null,
            'responsible'  => ['id' => isset($asset['responsible_id']) ? (int)$asset['responsible_id'] : null, 'name' => trim((string)($n['responsible_name'] ?? '')) ?: null],
            'office'       => ['id' => isset($asset['office_id']) ? (int)$asset['office_id'] : null, 'name' => $n['office_name'] ?? null],
            'location'     => ['id' => isset($asset['location_id']) ? (int)$asset['location_id'] : null, 'name' => $n['location_name'] ?? null],
            'asset_status' => $asset['asset_status'] ?? null,
            // Fase 8: estado operativo; dado_de_baja se conserva (lo leen los reportes de la Fase 6) y ahora se deduce de él
            'operational_status' => $asset['operational_status'] ?? 'ACTIVO',
            'dado_de_baja' => ($asset['operational_status'] ?? '') === 'DADO_DE_BAJA',
        ];
    }

    /**
     * Registrar un movimiento. Llamar dentro de la transacción de la operación que cambia el bien.
     * $m: movement_type, asset_id, source, created_by y opcionales (campaign_id, origin_/target_{responsible,office,location}_id,
     * movement_date (por defecto hoy), document_reference, reason, observations, snapshot_before, snapshot_after).
     */
    public function record(array $m): int
    {
        if (!in_array($m['movement_type'] ?? '', self::TYPES, true)) {
            throw new \InvalidArgumentException('Tipo de movimiento no válido');
        }
        if (!in_array($m['source'] ?? '', [self::SOURCE_ADMIN, self::SOURCE_INVENTORY], true)) {
            throw new \InvalidArgumentException('Origen de movimiento no válido');
        }
        $json = fn($v) => $v === null ? null : json_encode($v, JSON_UNESCAPED_UNICODE);
        $this->db->prepare("
            INSERT INTO `movements`
                (`movement_type`, `source`, `campaign_id`, `asset_id`,
                 `origin_responsible_id`, `target_responsible_id`, `origin_office_id`, `target_office_id`,
                 `origin_location_id`, `target_location_id`, `movement_date`, `document_reference`, `reason`,
                 `observations`, `created_by`, `snapshot_before`, `snapshot_after`)
            VALUES (:type, :source, :campaign, :asset, :o_r, :t_r, :o_o, :t_o, :o_l, :t_l,
                    COALESCE(:mdate, CURDATE()), :doc, :reason, :obs, :uid, :before, :after)
        ")->execute([
            'type' => $m['movement_type'], 'source' => $m['source'], 'campaign' => $m['campaign_id'] ?? null,
            'asset' => (int)$m['asset_id'],
            'o_r' => $m['origin_responsible_id'] ?? null, 't_r' => $m['target_responsible_id'] ?? null,
            'o_o' => $m['origin_office_id'] ?? null, 't_o' => $m['target_office_id'] ?? null,
            'o_l' => $m['origin_location_id'] ?? null, 't_l' => $m['target_location_id'] ?? null,
            'mdate' => $m['movement_date'] ?? null,
            'doc' => ($m['document_reference'] ?? '') !== '' ? $m['document_reference'] : null,
            'reason' => ($m['reason'] ?? '') !== '' ? $m['reason'] : null,
            'obs' => $m['observations'] ?? null,
            'uid' => (int)$m['created_by'],
            'before' => $json($m['snapshot_before'] ?? null), 'after' => $json($m['snapshot_after'] ?? null),
        ]);
        return (int)$this->db->lastInsertId();
    }

    /** Historial de sólo inserción: no se actualiza un movimiento */
    public function update($id, array $data): bool
    {
        throw new \LogicException('Los movimientos patrimoniales no se modifican: registre un movimiento posterior.');
    }

    /** Historial de sólo inserción: no se elimina un movimiento */
    public function delete($id): bool
    {
        throw new \LogicException('Los movimientos patrimoniales no se eliminan.');
    }

    /**
     * Historial de un bien, del más reciente al más antiguo, con filtros opcionales:
     * type (tipo), source (origen), from/to (fecha del movimiento, AAAA-MM-DD), user_id. Paginado.
     * Devuelve ['total' => n, 'rows' => [...]].
     */
    public function getByAsset(int $assetId, array $f = [], int $limit = 50, int $offset = 0): array
    {
        $where = ['m.asset_id = :asset'];
        $params = ['asset' => $assetId];
        if (!empty($f['type'])) {
            $where[] = 'm.movement_type = :type';
            $params['type'] = $f['type'];
        }
        if (!empty($f['source'])) {
            $where[] = 'm.source = :source';
            $params['source'] = $f['source'];
        }
        if (!empty($f['from'])) {
            $where[] = 'm.movement_date >= :from';
            $params['from'] = $f['from'];
        }
        if (!empty($f['to'])) {
            $where[] = 'm.movement_date <= :to';
            $params['to'] = $f['to'];
        }
        if (!empty($f['user_id'])) {
            $where[] = 'm.created_by = :uid';
            $params['uid'] = (int)$f['user_id'];
        }
        $w = implode(' AND ', $where);

        $count = $this->db->prepare("SELECT COUNT(*) FROM `movements` m WHERE {$w}");
        $count->execute($params);

        $limit = max(1, min(200, $limit));
        $offset = max(0, $offset);
        $stmt = $this->db->prepare("
            SELECT m.id, m.movement_type, m.source, m.campaign_id, c.year AS campaign_year,
                   m.movement_date, m.created_at, m.document_reference, m.reason, m.observations,
                   m.created_by, u.full_name AS user_name,
                   m.origin_responsible_id, CONCAT(COALESCE(ro.names, ''), ' ', COALESCE(ro.surnames, '')) AS origin_responsible_name,
                   m.target_responsible_id, CONCAT(COALESCE(rt.names, ''), ' ', COALESCE(rt.surnames, '')) AS target_responsible_name,
                   m.origin_office_id, oo.name AS origin_office_name, m.target_office_id, ot.name AS target_office_name,
                   m.origin_location_id, lo.name AS origin_location_name, m.target_location_id, lt.name AS target_location_name,
                   m.snapshot_before, m.snapshot_after
            FROM `movements` m
            LEFT JOIN `users` u ON u.id = m.created_by
            LEFT JOIN `inventory_campaigns` c ON c.id = m.campaign_id
            LEFT JOIN `responsibles` ro ON ro.id = m.origin_responsible_id
            LEFT JOIN `responsibles` rt ON rt.id = m.target_responsible_id
            LEFT JOIN `offices` oo ON oo.id = m.origin_office_id
            LEFT JOIN `offices` ot ON ot.id = m.target_office_id
            LEFT JOIN `locations` lo ON lo.id = m.origin_location_id
            LEFT JOIN `locations` lt ON lt.id = m.target_location_id
            WHERE {$w}
            ORDER BY m.created_at DESC, m.id DESC
            LIMIT {$limit} OFFSET {$offset}
        ");
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as &$r) {
            $r['snapshot_before'] = $r['snapshot_before'] !== null ? json_decode($r['snapshot_before'], true) : null;
            $r['snapshot_after'] = $r['snapshot_after'] !== null ? json_decode($r['snapshot_after'], true) : null;
        }
        return ['total' => (int)$count->fetchColumn(), 'rows' => $rows];
    }
}
