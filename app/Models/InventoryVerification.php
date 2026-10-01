<?php

namespace App\Models;

use App\Core\Model;
use PDO;

class InventoryVerification extends Model
{
    protected string $table = 'inventory_verifications';
    protected string $primaryKey = 'id';
    protected bool $useSoftDelete = false;

    /**
     * Obtener registro de verificación de un bien en una campaña
     */
    public function getByCampaignAndAsset(int $campaignId, int $assetId): ?array
    {
        $stmt = $this->db->prepare("
            SELECT v.*, u.full_name as verified_by_name,
                   o.name as verified_office_name,
                   CONCAT(r.names, ' ', r.surnames) as verified_responsible_name
            FROM `{$this->table}` v
            LEFT JOIN `users` u ON v.verified_by = u.id
            LEFT JOIN `offices` o ON v.office_id = o.id
            LEFT JOIN `responsibles` r ON v.responsible_id = r.id
            WHERE v.`campaign_id` = :campaign_id AND v.`asset_id` = :asset_id
            LIMIT 1
        ");
        $stmt->execute(['campaign_id' => $campaignId, 'asset_id' => $assetId]);
        $res = $stmt->fetch(PDO::FETCH_ASSOC);
        return $res ?: null;
    }

    /**
     * Registrar o actualizar verificación física (Upsert)
     */
    public function verify(int $campaignId, int $assetId, array $data, int $userId): bool
    {
        $existing = $this->getByCampaignAndAsset($campaignId, $assetId);

        $found         = isset($data['found']) ? (int)$data['found'] : 1;
        $assetStatus   = $data['asset_status'] ?? 'Bueno';
        $officeId      = !empty($data['office_id']) ? (int)$data['office_id'] : null;
        $responsibleId = !empty($data['responsible_id']) ? (int)$data['responsible_id'] : null;
        $observations  = $data['observations'] ?? null;

        if ($existing) {
            $stmt = $this->db->prepare("
                UPDATE `{$this->table}`
                SET `found` = :found,
                    `asset_status` = :asset_status,
                    `office_id` = :office_id,
                    `responsible_id` = :responsible_id,
                    `observations` = :observations,
                    `verified_by` = :verified_by,
                    `verified_at` = NOW()
                WHERE `id` = :id
            ");
            return $stmt->execute([
                'found'          => $found,
                'asset_status'   => $assetStatus,
                'office_id'      => $officeId,
                'responsible_id' => $responsibleId,
                'observations'   => $observations,
                'verified_by'    => $userId,
                'id'             => $existing['id']
            ]);
        } else {
            $stmt = $this->db->prepare("
                INSERT INTO `{$this->table}` 
                (`campaign_id`, `asset_id`, `found`, `asset_status`, `office_id`, `responsible_id`, `observations`, `verified_by`, `verified_at`)
                VALUES
                (:campaign_id, :asset_id, :found, :asset_status, :office_id, :responsible_id, :observations, :verified_by, NOW())
            ");
            return $stmt->execute([
                'campaign_id'    => $campaignId,
                'asset_id'       => $assetId,
                'found'          => $found,
                'asset_status'   => $assetStatus,
                'office_id'      => $officeId,
                'responsible_id' => $responsibleId,
                'observations'   => $observations,
                'verified_by'    => $userId
            ]);
        }
    }

    /**
     * Revertir la verificación de un bien en una campaña
     */
    public function revert(int $campaignId, int $assetId): bool
    {
        $stmt = $this->db->prepare("
            DELETE FROM `{$this->table}` 
            WHERE `campaign_id` = :campaign_id AND `asset_id` = :asset_id
        ");
        return $stmt->execute(['campaign_id' => $campaignId, 'asset_id' => $assetId]);
    }

    /**
     * Obtener el historial multianual de verificaciones de un bien
     */
    public function getHistoryByAsset(int $assetId): array
    {
        $stmt = $this->db->prepare("
            SELECT v.*, c.year, c.title as campaign_title,
                   u.full_name as verified_by_name,
                   o.name as office_name,
                   CONCAT(r.names, ' ', r.surnames) as responsible_name
            FROM `{$this->table}` v
            JOIN `inventory_campaigns` c ON v.campaign_id = c.id
            LEFT JOIN `users` u ON v.verified_by = u.id
            LEFT JOIN `offices` o ON v.office_id = o.id
            LEFT JOIN `responsibles` r ON v.responsible_id = r.id
            WHERE v.`asset_id` = :asset_id
            ORDER BY c.`year` DESC, v.`verified_at` DESC
        ");
        $stmt->execute(['asset_id' => $assetId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Obtener listado de bienes con su estado en la campaña
     */
    public function getAssetsByCampaign(int $campaignId, array $filters = [], int $limit = 50, int $offset = 0): array
    {
        $where = ["a.deleted_at IS NULL"];
        $params = ['campaign_id' => $campaignId];

        // Filtro por estado de verificación
        if (!empty($filters['verification_status'])) {
            if ($filters['verification_status'] === 'VERIFIED') {
                $where[] = "v.id IS NOT NULL AND v.found = 1";
            } elseif ($filters['verification_status'] === 'PENDING') {
                $where[] = "v.id IS NULL";
            } elseif ($filters['verification_status'] === 'MISSING') {
                $where[] = "v.id IS NOT NULL AND v.found = 0";
            }
        }

        // Filtro por oficina
        if (!empty($filters['office_id'])) {
            $where[] = "a.office_id = :office_id";
            $params['office_id'] = (int)$filters['office_id'];
        }

        // Filtro por responsable
        if (!empty($filters['responsible_id'])) {
            $where[] = "a.responsible_id = :responsible_id";
            $params['responsible_id'] = (int)$filters['responsible_id'];
        }

        // Búsqueda por texto (código, denominación, serie, marca, modelo)
        if (!empty($filters['search'])) {
            $where[] = "(a.custom_code LIKE :search1 OR a.type LIKE :search2 OR a.serial_number LIKE :search3 OR a.brand LIKE :search4 OR a.model LIKE :search5)";
            $searchTerm = "%" . $filters['search'] . "%";
            $params['search1'] = $searchTerm;
            $params['search2'] = $searchTerm;
            $params['search3'] = $searchTerm;
            $params['search4'] = $searchTerm;
            $params['search5'] = $searchTerm;
        }

        $whereClause = implode(" AND ", $where);

        $sql = "
            SELECT a.id, a.custom_code, a.type, a.brand, a.model, a.serial_number,
                   a.asset_status as original_status, a.net_value, a.main_photo, a.qr_code,
                   o.name as office_name,
                   l.name as location_name,
                   CONCAT(COALESCE(r.names, ''), ' ', COALESCE(r.surnames, '')) as responsible_name,
                   r.dni as responsible_dni,
                   v.id as verification_id,
                   v.found,
                   v.asset_status as verified_status,
                   v.observations as verification_notes,
                   v.verified_at,
                   u.full_name as verified_by_name
            FROM `assets` a
            LEFT JOIN `offices` o ON a.office_id = o.id
            LEFT JOIN `locations` l ON a.location_id = l.id
            LEFT JOIN `responsibles` r ON a.responsible_id = r.id
            LEFT JOIN `{$this->table}` v ON a.id = v.asset_id AND v.campaign_id = :campaign_id
            LEFT JOIN `users` u ON v.verified_by = u.id
            WHERE {$whereClause}
            ORDER BY a.custom_code ASC
            LIMIT {$limit} OFFSET {$offset}
        ";

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Contar total de registros para paginación
     */
    public function countAssetsByCampaign(int $campaignId, array $filters = []): int
    {
        $where = ["a.deleted_at IS NULL"];
        $params = ['campaign_id' => $campaignId];

        if (!empty($filters['verification_status'])) {
            if ($filters['verification_status'] === 'VERIFIED') {
                $where[] = "v.id IS NOT NULL AND v.found = 1";
            } elseif ($filters['verification_status'] === 'PENDING') {
                $where[] = "v.id IS NULL";
            } elseif ($filters['verification_status'] === 'MISSING') {
                $where[] = "v.id IS NOT NULL AND v.found = 0";
            }
        }

        if (!empty($filters['office_id'])) {
            $where[] = "a.office_id = :office_id";
            $params['office_id'] = (int)$filters['office_id'];
        }

        if (!empty($filters['responsible_id'])) {
            $where[] = "a.responsible_id = :responsible_id";
            $params['responsible_id'] = (int)$filters['responsible_id'];
        }

        if (!empty($filters['search'])) {
            $where[] = "(a.custom_code LIKE :search1 OR a.type LIKE :search2 OR a.serial_number LIKE :search3 OR a.brand LIKE :search4 OR a.model LIKE :search5)";
            $searchTerm = "%" . $filters['search'] . "%";
            $params['search1'] = $searchTerm;
            $params['search2'] = $searchTerm;
            $params['search3'] = $searchTerm;
            $params['search4'] = $searchTerm;
            $params['search5'] = $searchTerm;
        }

        $whereClause = implode(" AND ", $where);

        $sql = "
            SELECT COUNT(*)
            FROM `assets` a
            LEFT JOIN `{$this->table}` v ON a.id = v.asset_id AND v.campaign_id = :campaign_id
            WHERE {$whereClause}
        ";

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return (int)$stmt->fetchColumn();
    }
}
