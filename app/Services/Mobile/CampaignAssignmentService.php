<?php

namespace App\Services\Mobile;

use App\Core\Database;
use App\Models\InventoryVerification;
use PDO;

/**
 * INVENT Mobile · campañas ASIGNADAS (migración 014: inventory_campaign_assignments / _assets).
 *
 * Una campaña abierta NO se considera asignada por estar abierta: la app sólo ve las campañas con al menos una
 * asignación ACTIVA del usuario. El alcance del usuario en la campaña es la UNIÓN de sus asignaciones activas,
 * intersectada con el universo de la campaña (InventoryVerification::universeSql, la misma regla que la web):
 *   CAMPANA   → todo el universo (sólo si se asignó expresamente)
 *   OFICINA   → bienes con esa office_id
 *   UBICACION → bienes con esa location_id
 *   LISTA     → bienes enumerados (así se incluyen bienes sin oficina o sin ubicación, sin asignarles una artificial)
 * No cambia el acceso web (INVENTORY_*), que sigue igual.
 */
final class CampaignAssignmentService
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::getConnection();
    }

    /** Asignaciones ACTIVAS del usuario en la campaña (con nombres de oficina / ubicación y tamaño de la lista) */
    public function activeAssignments(int $campaignId, int $userId): array
    {
        $st = $this->db->prepare(
            "SELECT s.id, s.scope_type, s.office_id, o.name AS office_name, s.location_id, l.name AS location_name, s.assigned_at,
                    (SELECT COUNT(*) FROM `inventory_campaign_assignment_assets` x WHERE x.assignment_id = s.id) AS list_size
             FROM `inventory_campaign_assignments` s
             LEFT JOIN `offices` o ON o.id = s.office_id
             LEFT JOIN `locations` l ON l.id = s.location_id
             WHERE s.campaign_id = :c AND s.user_id = :u AND s.status = 'ACTIVA'
             ORDER BY s.id"
        );
        $st->execute(['c' => $campaignId, 'u' => $userId]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Campañas ABIERTAS con al menos una asignación activa del usuario */
    public function openAssignedCampaigns(int $userId): array
    {
        $st = $this->db->prepare(
            "SELECT DISTINCT c.id, c.year, c.title, c.description, c.start_date, c.end_date, c.status
             FROM `inventory_campaigns` c
             JOIN `inventory_campaign_assignments` s ON s.campaign_id = c.id AND s.user_id = :u AND s.status = 'ACTIVA'
             WHERE c.status = 'OPEN'
             ORDER BY c.year DESC, c.id DESC"
        );
        $st->execute(['u' => $userId]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    public function campaign(int $campaignId): ?array
    {
        $st = $this->db->prepare('SELECT id, year, title, description, start_date, end_date, status, closed_at FROM `inventory_campaigns` WHERE id = :id');
        $st->execute(['id' => $campaignId]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /**
     * Condición SQL del alcance (alias a = assets) para un conjunto de asignaciones. Cada marcador se usa una sola vez
     * (PDO con EMULATE_PREPARES desactivado). Sin asignaciones ⇒ '0 = 1'.
     * @return array{0: string, 1: array}
     */
    public function scopeSql(array $assignments): array
    {
        $or = [];
        $params = [];
        foreach ($assignments as $i => $s) {
            switch ($s['scope_type']) {
                case 'CAMPANA':
                    $or[] = '1 = 1';
                    break;
                case 'OFICINA':
                    $or[] = "a.office_id = :sc_o{$i}";
                    $params["sc_o{$i}"] = (int)$s['office_id'];
                    break;
                case 'UBICACION':
                    $or[] = "a.location_id = :sc_l{$i}";
                    $params["sc_l{$i}"] = (int)$s['location_id'];
                    break;
                case 'LISTA':
                    $or[] = "EXISTS (SELECT 1 FROM `inventory_campaign_assignment_assets` x WHERE x.assignment_id = :sc_a{$i} AND x.asset_id = a.id)";
                    $params["sc_a{$i}"] = (int)$s['id'];
                    break;
            }
        }
        return [$or ? '(' . implode(' OR ', $or) . ')' : '0 = 1', $params];
    }

    /** FROM + WHERE de los bienes autorizados: universo de la campaña ∩ alcance del usuario */
    private function scopedFrom(int $campaignId, array $assignments, array &$params): string
    {
        $universe = (new InventoryVerification())->universeSql($campaignId, $params);
        [$scope, $scopeParams] = $this->scopeSql($assignments);
        $params += $scopeParams;
        $params['vcamp'] = $campaignId;
        return " FROM `assets` a
                 LEFT JOIN `inventory_verifications` v ON v.asset_id = a.id AND v.campaign_id = :vcamp
                 LEFT JOIN `users` vu ON vu.id = v.verified_by
                 WHERE {$universe} AND {$scope}";
    }

    /** Campos físicos que la app necesita (sin datos administrativos ni de auditoría) + versión y verificación */
    private const ASSET_COLUMNS = 'a.id, a.custom_code, a.type, a.category_id, a.brand, a.model, a.serial_number, a.characteristics,
        a.office_id, a.location_id, a.responsible_id, a.asset_status, a.condition_reason_id, a.operational_status, a.entry_date,
        a.updated_at, v.id AS v_id, v.found AS v_found, v.asset_status AS v_asset_status, v.verified_at AS v_verified_at,
        vu.full_name AS v_verified_by_name';

    public function countScoped(int $campaignId, array $assignments): int
    {
        $params = [];
        $from = $this->scopedFrom($campaignId, $assignments, $params);
        $st = $this->db->prepare('SELECT COUNT(*)' . $from);
        $st->execute($params);
        return (int)$st->fetchColumn();
    }

    /** Página de bienes autorizados, en orden estable por id */
    public function scopedAssets(int $campaignId, array $assignments, int $limit, int $offset): array
    {
        $params = [];
        $from = $this->scopedFrom($campaignId, $assignments, $params);
        $st = $this->db->prepare('SELECT ' . self::ASSET_COLUMNS . $from . " ORDER BY a.id LIMIT {$limit} OFFSET {$offset}");
        $st->execute($params);
        return array_map([$this, 'presentAsset'], $st->fetchAll(PDO::FETCH_ASSOC));
    }

    /** Un bien concreto si está dentro del alcance; null si no lo está (o no existe) */
    public function scopedAsset(int $campaignId, array $assignments, int $assetId): ?array
    {
        $params = ['one_id' => $assetId];
        $from = $this->scopedFrom($campaignId, $assignments, $params);
        $st = $this->db->prepare('SELECT ' . self::ASSET_COLUMNS . $from . ' AND a.id = :one_id');
        $st->execute($params);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row ? $this->presentAsset($row) : null;
    }

    /**
     * Versión de los datos del alcance: cambia si cambia algún bien (updated_at), alguna verificación o la asignación.
     * La app la compara entre páginas (si cambia a mitad de la descarga, reinicia) y entre descargas (conflictos).
     */
    public function dataVersion(int $campaignId, array $assignments): string
    {
        $params = [];
        $from = $this->scopedFrom($campaignId, $assignments, $params);
        $st = $this->db->prepare('SELECT COUNT(*) AS n, MAX(a.updated_at) AS au, MAX(v.updated_at) AS vu, COALESCE(SUM(v.id), 0) AS vs' . $from);
        $st->execute($params);
        $agg = $st->fetch(PDO::FETCH_ASSOC);
        $sig = array_map(fn($s) => $s['id'] . ':' . $s['scope_type'] . ':' . $s['office_id'] . ':' . $s['location_id'] . ':' . $s['list_size'], $assignments);
        return substr(hash('sha256', json_encode([$campaignId, $agg, $sig])), 0, 32);
    }

    private function presentAsset(array $r): array
    {
        return [
            'id' => (int)$r['id'],
            'custom_code' => $r['custom_code'],
            'type' => $r['type'],
            'category_id' => $r['category_id'] !== null ? (int)$r['category_id'] : null,
            'brand' => $r['brand'],
            'model' => $r['model'],
            'serial_number' => $r['serial_number'],
            'characteristics' => $r['characteristics'],
            'office_id' => $r['office_id'] !== null ? (int)$r['office_id'] : null,
            'location_id' => $r['location_id'] !== null ? (int)$r['location_id'] : null,
            'responsible_id' => $r['responsible_id'] !== null ? (int)$r['responsible_id'] : null,
            'asset_status' => $r['asset_status'],
            'condition_reason_id' => $r['condition_reason_id'] !== null ? (int)$r['condition_reason_id'] : null,
            'operational_status' => $r['operational_status'],
            'entry_date' => $r['entry_date'],
            'version' => MobileApi::iso($r['updated_at']),   // assets.updated_at: base para detectar conflictos
            'verification' => $r['v_id'] === null ? null : [
                'found' => (int)$r['v_found'],
                'asset_status' => $r['v_asset_status'],
                'verified_at' => MobileApi::iso($r['v_verified_at']),
                'verified_by_name' => $r['v_verified_by_name'],
                // ficha de concurrencia existente (InventoryVerification::token): id|verified_at
                'token' => InventoryVerification::token(['id' => $r['v_id'], 'verified_at' => $r['v_verified_at']]),
            ],
        ];
    }
}
