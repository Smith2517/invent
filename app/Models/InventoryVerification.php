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
            SELECT v.`id`, v.`campaign_id`, v.`asset_id`, v.`found`, v.`asset_status`, v.`office_id`, v.`responsible_id`, v.`observations`, v.`verified_by`, v.`verified_at`, u.full_name as verified_by_name,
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
     * Fase 4 · Verificación vigente bloqueada para escritura (SELECT … FOR UPDATE). Llamar dentro de una transacción:
     * dos usuarios que constatan el mismo bien a la vez quedan en fila en vez de pisarse.
     */
    public function findForUpdate(int $campaignId, int $assetId): ?array
    {
        $stmt = $this->db->prepare("
            SELECT `id`, `campaign_id`, `asset_id`, `found`, `asset_status`, `office_id`, `responsible_id`,
                   `observations`, `verified_by`, `verified_at`
            FROM `{$this->table}`
            WHERE `campaign_id` = :campaign_id AND `asset_id` = :asset_id
            FOR UPDATE
        ");
        $stmt->execute(['campaign_id' => $campaignId, 'asset_id' => $assetId]);
        $res = $stmt->fetch(PDO::FETCH_ASSOC);
        return $res ?: null;
    }

    /** Fase 4 · Ficha de concurrencia de una verificación ("id|verified_at"; vacía si el bien está pendiente) */
    public static function token(?array $verification): string
    {
        return $verification ? $verification['id'] . '|' . $verification['verified_at'] : '';
    }

    /**
     * Fase 4 · Copia una verificación al historial antes de reemplazarla o anularla (antes el dato se perdía).
     * $action: 'REEMPLAZADA' | 'ANULADA'.
     */
    private function archive(array $v, string $action, ?string $reason, int $userId): void
    {
        $this->db->prepare("
            INSERT INTO `inventory_verification_history`
                (`verification_id`, `campaign_id`, `asset_id`, `found`, `asset_status`, `office_id`, `responsible_id`,
                 `observations`, `verified_by`, `verified_at`, `action`, `reason`, `changed_by`)
            VALUES (:vid, :cid, :aid, :found, :status, :office, :resp, :obs, :vby, :vat, :action, :reason, :uid)
        ")->execute([
            'vid' => $v['id'], 'cid' => $v['campaign_id'], 'aid' => $v['asset_id'], 'found' => $v['found'],
            'status' => $v['asset_status'], 'office' => $v['office_id'], 'resp' => $v['responsible_id'],
            'obs' => $v['observations'], 'vby' => $v['verified_by'], 'vat' => $v['verified_at'],
            'action' => $action, 'reason' => $reason, 'uid' => $userId ?: null,
        ]);
    }

    /**
     * Registrar o actualizar la verificación vigente del bien en la campaña (una por campaña y bien: UNIQUE).
     * Fase 4: debe llamarse dentro de una transacción; $existing es la fila obtenida con findForUpdate().
     * Si ya había una verificación, se copia al historial (REEMPLAZADA) antes de actualizarla.
     * Devuelve el id de la verificación vigente.
     */
    public function verify(int $campaignId, int $assetId, array $data, int $userId, ?array $existing = null): int
    {
        $found         = isset($data['found']) ? (int)$data['found'] : 1;
        $assetStatus   = $data['asset_status'] ?? 'Bueno';
        $officeId      = !empty($data['office_id']) ? (int)$data['office_id'] : null;
        $responsibleId = !empty($data['responsible_id']) ? (int)$data['responsible_id'] : null;
        $observations  = $data['observations'] ?? null;

        if ($existing) {
            $this->archive($existing, 'REEMPLAZADA', null, $userId);
            $this->db->prepare("
                UPDATE `{$this->table}`
                SET `found` = :found,
                    `asset_status` = :asset_status,
                    `office_id` = :office_id,
                    `responsible_id` = :responsible_id,
                    `observations` = :observations,
                    `verified_by` = :verified_by,
                    `verified_at` = NOW()
                WHERE `id` = :id
            ")->execute([
                'found'          => $found,
                'asset_status'   => $assetStatus,
                'office_id'      => $officeId,
                'responsible_id' => $responsibleId,
                'observations'   => $observations,
                'verified_by'    => $userId,
                'id'             => $existing['id']
            ]);
            return (int)$existing['id'];
        }
        $this->db->prepare("
            INSERT INTO `{$this->table}`
            (`campaign_id`, `asset_id`, `found`, `asset_status`, `office_id`, `responsible_id`, `observations`, `verified_by`, `verified_at`)
            VALUES
            (:campaign_id, :asset_id, :found, :asset_status, :office_id, :responsible_id, :observations, :verified_by, NOW())
        ")->execute([
            'campaign_id'    => $campaignId,
            'asset_id'       => $assetId,
            'found'          => $found,
            'asset_status'   => $assetStatus,
            'office_id'      => $officeId,
            'responsible_id' => $responsibleId,
            'observations'   => $observations,
            'verified_by'    => $userId
        ]);
        return (int)$this->db->lastInsertId();
    }

    /**
     * Fase 4 · Anular ("revertir") la verificación vigente: el bien vuelve a Pendiente en la campaña, pero la
     * verificación se conserva en el historial (ANULADA, con usuario, fecha y motivo). Antes era un DELETE sin rastro.
     * Debe llamarse dentro de una transacción. Devuelve la verificación anulada o null si no había.
     */
    public function annul(int $campaignId, int $assetId, int $userId, ?string $reason): ?array
    {
        $existing = $this->findForUpdate($campaignId, $assetId);
        if (!$existing) {
            return null;
        }
        $this->archive($existing, 'ANULADA', $reason, $userId);
        $this->db->prepare("DELETE FROM `{$this->table}` WHERE `id` = :id")->execute(['id' => $existing['id']]);
        return $existing;
    }

    /**
     * Fase 4 · Universo de bienes de una campaña (condición SQL sobre `a` = assets y `v` = su verificación en la campaña):
     * - abierta: bienes vigentes + bienes ya verificados en ella aunque luego se dieran de baja;
     * - cerrada: los bienes que existían al cierre (registrados hasta closed_at y no dados de baja antes) + los verificados.
     *   Así un bien registrado DESPUÉS del cierre no aparece como "pendiente" de una campaña histórica.
     * Usado por las estadísticas y el padrón para que ambos cuenten lo mismo.
     */
    public function universeSql(int $campaignId, array &$params): string
    {
        $stmt = $this->db->prepare('SELECT `closed_at` FROM `inventory_campaigns` WHERE `id` = :id');
        $stmt->execute(['id' => $campaignId]);
        $closedAt = $stmt->fetchColumn() ?: null;
        // Fase 8: inventariable = padrón operativo (ACTIVO y ARCHIVADO); los DADO_DE_BAJA quedan fuera salvo que ya se
        // hubieran verificado en la campaña. La baja se fecha con discharged_at (en las bajas históricas = deleted_at).
        if ($closedAt === null) {
            return "(a.operational_status IN ('ACTIVO', 'ARCHIVADO') OR v.id IS NOT NULL)";
        }
        $params['u_closed1'] = $closedAt;   // con EMULATE_PREPARES=false cada marcador se usa una sola vez
        $params['u_closed2'] = $closedAt;
        return "(v.id IS NOT NULL OR (a.created_at <= :u_closed1 AND (a.operational_status <> 'DADO_DE_BAJA' OR a.discharged_at > :u_closed2)))";
    }

    /** Fase 4 · Versiones anteriores (reemplazadas o anuladas) de la verificación de un bien en UNA campaña */
    public function getCampaignHistory(int $campaignId, int $assetId): array
    {
        $stmt = $this->db->prepare("
            SELECT h.`action`, h.`found`, h.`asset_status`, h.`observations`, h.`verified_at`, h.`reason`, h.`changed_at`,
                   uv.full_name AS verified_by_name, uc.full_name AS changed_by_name
            FROM `inventory_verification_history` h
            LEFT JOIN `users` uv ON uv.id = h.verified_by
            LEFT JOIN `users` uc ON uc.id = h.changed_by
            WHERE h.`campaign_id` = :campaign_id AND h.`asset_id` = :asset_id
            ORDER BY h.`id` DESC
        ");
        $stmt->execute(['campaign_id' => $campaignId, 'asset_id' => $assetId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Obtener el historial multianual de verificaciones de un bien
     */
    public function getHistoryByAsset(int $assetId): array
    {
        $stmt = $this->db->prepare("
            SELECT v.`id`, v.`campaign_id`, v.`asset_id`, v.`found`, v.`asset_status`, v.`office_id`, v.`responsible_id`, v.`observations`, v.`verified_by`, v.`verified_at`, c.year, c.title as campaign_title, c.status as campaign_status,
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
        // Fase 4: universo de la campaña (ver universeSql); antes, los bienes verificados y luego dados de baja
        // desaparecían del padrón de una campaña ya hecha. Mismo criterio que InventoryCampaign::getCampaignStats.
        $params = ['campaign_id' => $campaignId];
        $where = [$this->universeSql($campaignId, $params)];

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
                   a.asset_status as original_status, a.main_photo, a.qr_code,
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
        // Fase 4: universo de la campaña (ver universeSql); antes, los bienes verificados y luego dados de baja
        // desaparecían del padrón de una campaña ya hecha. Mismo criterio que InventoryCampaign::getCampaignStats.
        $params = ['campaign_id' => $campaignId];
        $where = [$this->universeSql($campaignId, $params)];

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
