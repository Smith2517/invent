<?php

namespace App\Models;

use App\Core\Model;
use PDO;

class InventoryCampaign extends Model
{
    protected string $table = 'inventory_campaigns';
    protected string $primaryKey = 'id';
    protected bool $useSoftDelete = false;

    /** Estados existentes (ENUM de la tabla). No hay borrador: la campaña nace abierta. */
    public const STATUS_OPEN = 'OPEN';
    public const STATUS_CLOSED = 'CLOSED';

    private const COLUMNS = '`id`, `year`, `title`, `description`, `start_date`, `end_date`, `status`, `closed_at`, `closed_by`, `created_by`, `created_at`, `updated_at`';

    /**
     * Obtener la campaña actualmente activa (abierta), ordenada por año descendente
     */
    public function getActiveCampaign(): ?array
    {
        $stmt = $this->db->prepare("
            SELECT " . self::COLUMNS . " FROM `{$this->table}`
            WHERE `status` = 'OPEN'
            ORDER BY `year` DESC, `id` DESC
            LIMIT 1
        ");
        $stmt->execute();
        $res = $stmt->fetch(PDO::FETCH_ASSOC);
        return $res ?: null;
    }

    /**
     * Buscar la campaña de un año fiscal específico
     */
    public function findByYear(int $year): ?array
    {
        $stmt = $this->db->prepare("SELECT " . self::COLUMNS . " FROM `{$this->table}` WHERE `year` = :year LIMIT 1");
        $stmt->execute(['year' => $year]);
        $res = $stmt->fetch(PDO::FETCH_ASSOC);
        return $res ?: null;
    }

    /**
     * Fase 4 · Campaña leída con bloqueo, dentro de una transacción.
     * $exclusive=false (LOCK IN SHARE MODE): para verificar/anular; varias verificaciones conviven, pero el cierre espera.
     * $exclusive=true (FOR UPDATE): para cerrar o editar; espera a que terminen las verificaciones en curso.
     */
    public function findLocked(int $id, bool $exclusive): ?array
    {
        $stmt = $this->db->prepare("SELECT " . self::COLUMNS . " FROM `{$this->table}` WHERE `id` = :id " . ($exclusive ? 'FOR UPDATE' : 'LOCK IN SHARE MODE'));
        $stmt->execute(['id' => $id]);
        $res = $stmt->fetch(PDO::FETCH_ASSOC);
        return $res ?: null;
    }

    /**
     * Obtener todas las campañas ordenadas por año descendente
     */
    public function getAllOrdered(): array
    {
        $stmt = $this->db->query("
            SELECT c.`id`, c.`year`, c.`title`, c.`description`, c.`start_date`, c.`end_date`, c.`status`,
                   c.`closed_at`, c.`closed_by`, uc.full_name AS closed_by_name,
                   COUNT(v.id) as total_verified,
                   SUM(CASE WHEN v.found = 1 THEN 1 ELSE 0 END) as total_found,
                   SUM(CASE WHEN v.found = 0 THEN 1 ELSE 0 END) as total_missing
            FROM `{$this->table}` c
            LEFT JOIN `inventory_verifications` v ON c.id = v.campaign_id
            LEFT JOIN `users` uc ON uc.id = c.closed_by
            GROUP BY c.id
            ORDER BY c.year DESC
        ");
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Obtener estadísticas completas de una campaña específica.
     *
     * Fase 4 · Universo de la campaña (InventoryVerification::universeSql): abierta = vigentes + verificados en ella;
     * cerrada = los que existían al cierre + los verificados (un bien registrado después no cuenta como pendiente).
     * Antes el total eran sólo los vigentes de hoy, pero "verificados" incluía bienes ya dados de baja: los pendientes
     * (total − verificados) salían de menos y el avance podía superar lo real. Todos los conteos son de esta campaña.
     */
    public function getCampaignStats(int $campaignId): array
    {
        $params = ['campaign_id' => $campaignId];
        $universe = (new InventoryVerification())->universeSql($campaignId, $params);
        $stmt = $this->db->prepare("
            SELECT
                COUNT(*) AS total_assets,
                SUM(v.id IS NOT NULL) AS verified_count,
                SUM(v.found = 1) AS found_count,
                SUM(v.found = 0) AS missing_count,
                SUM(v.asset_status = 'Nuevo' AND v.found = 1) AS status_nuevo,   -- Fase 15
                SUM(v.asset_status = 'Bueno' AND v.found = 1) AS status_bueno,
                SUM(v.asset_status = 'Regular' AND v.found = 1) AS status_regular,
                SUM(v.asset_status = 'Malo' AND v.found = 1) AS status_malo,
                SUM(v.asset_status = 'Chatarra' AND v.found = 1) AS status_chatarra,
                SUM(v.asset_status = 'Para Reparación' AND v.found = 1) AS status_para_reparacion,   -- Fase 9
                SUM(v.asset_status = 'Para Baja' AND v.found = 1) AS status_para_baja,
                SUM(v.id IS NOT NULL AND v.observations IS NOT NULL AND v.observations <> '') AS with_observations
            FROM `assets` a
            LEFT JOIN `inventory_verifications` v ON v.asset_id = a.id AND v.campaign_id = :campaign_id
            WHERE {$universe}
        ");
        $stmt->execute($params);
        $r = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

        $totalAssets   = (int)($r['total_assets'] ?? 0);
        $verifiedCount = (int)($r['verified_count'] ?? 0);
        $foundCount    = (int)($r['found_count'] ?? 0);
        $missingCount  = (int)($r['missing_count'] ?? 0);
        $pendingCount  = max(0, $totalAssets - $verifiedCount);
        $pct = fn(int $n) => $totalAssets > 0 ? round($n / $totalAssets * 100, 1) : 0;

        return [
            'total_assets'      => $totalAssets,
            'verified_count'    => $verifiedCount,
            'found_count'       => $foundCount,
            'missing_count'     => $missingCount,
            'pending_count'     => $pendingCount,
            'progress_pct'      => $pct($verifiedCount),
            'found_pct'         => $pct($foundCount),
            'missing_pct'       => $pct($missingCount),
            'pending_pct'       => $pct($pendingCount),
            'status_nuevo'      => (int)($r['status_nuevo'] ?? 0),   // Fase 15
            'status_bueno'      => (int)($r['status_bueno'] ?? 0),
            'status_regular'    => (int)($r['status_regular'] ?? 0),
            'status_malo'       => (int)($r['status_malo'] ?? 0),
            'status_chatarra'   => (int)($r['status_chatarra'] ?? 0),   // HA-04 / §1.7
            'status_para_reparacion' => (int)($r['status_para_reparacion'] ?? 0),   // Fase 9
            'status_para_baja'  => (int)($r['status_para_baja'] ?? 0),
            'with_observations' => (int)($r['with_observations'] ?? 0),
        ];
    }
}
