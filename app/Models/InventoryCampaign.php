<?php

namespace App\Models;

use App\Core\Model;
use PDO;

class InventoryCampaign extends Model
{
    protected string $table = 'inventory_campaigns';
    protected string $primaryKey = 'id';
    protected bool $useSoftDelete = false;

    /**
     * Obtener la campaña actualmente activa (abierta), ordenada por año descendente
     */
    public function getActiveCampaign(): ?array
    {
        $stmt = $this->db->prepare("
            SELECT * FROM `{$this->table}` 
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
        $stmt = $this->db->prepare("SELECT * FROM `{$this->table}` WHERE `year` = :year LIMIT 1");
        $stmt->execute(['year' => $year]);
        $res = $stmt->fetch(PDO::FETCH_ASSOC);
        return $res ?: null;
    }

    /**
     * Obtener todas las campañas ordenadas por año descendente
     */
    public function getAllOrdered(): array
    {
        $stmt = $this->db->query("
            SELECT c.*, 
                   COUNT(v.id) as total_verified,
                   SUM(CASE WHEN v.found = 1 THEN 1 ELSE 0 END) as total_found,
                   SUM(CASE WHEN v.found = 0 THEN 1 ELSE 0 END) as total_missing
            FROM `{$this->table}` c
            LEFT JOIN `inventory_verifications` v ON c.id = v.campaign_id
            GROUP BY c.id
            ORDER BY c.year DESC
        ");
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Obtener estadísticas completas de una campaña específica
     */
    public function getCampaignStats(int $campaignId): array
    {
        // 1. Total de activos activos en el sistema (no dados de baja lógica)
        $totalAssets = (int)$this->db->query("SELECT COUNT(*) FROM `assets` WHERE `deleted_at` IS NULL")->fetchColumn();

        // 2. Conteo de verificados en esta campaña
        $stmt = $this->db->prepare("
            SELECT 
                COUNT(*) as verified_count,
                SUM(CASE WHEN found = 1 THEN 1 ELSE 0 END) as found_count,
                SUM(CASE WHEN found = 0 THEN 1 ELSE 0 END) as missing_count,
                SUM(CASE WHEN asset_status = 'Bueno' AND found = 1 THEN 1 ELSE 0 END) as status_bueno,
                SUM(CASE WHEN asset_status = 'Regular' AND found = 1 THEN 1 ELSE 0 END) as status_regular,
                SUM(CASE WHEN asset_status = 'Malo' AND found = 1 THEN 1 ELSE 0 END) as status_malo,
                SUM(CASE WHEN asset_status = 'Chatarra' AND found = 1 THEN 1 ELSE 0 END) as status_chatarra
            FROM `inventory_verifications`
            WHERE `campaign_id` = :campaign_id
        ");
        $stmt->execute(['campaign_id' => $campaignId]);
        $verif = $stmt->fetch(PDO::FETCH_ASSOC);

        $verifiedCount = (int)($verif['verified_count'] ?? 0);
        $foundCount    = (int)($verif['found_count'] ?? 0);
        $missingCount  = (int)($verif['missing_count'] ?? 0);
        $pendingCount  = max(0, $totalAssets - $verifiedCount);
        $progressPct   = $totalAssets > 0 ? round(($verifiedCount / $totalAssets) * 100, 1) : 0;

        return [
            'total_assets'   => $totalAssets,
            'verified_count' => $verifiedCount,
            'found_count'    => $foundCount,
            'missing_count'  => $missingCount,
            'pending_count'  => $pendingCount,
            'progress_pct'   => $progressPct,
            'status_bueno'   => (int)($verif['status_bueno'] ?? 0),
            'status_regular' => (int)($verif['status_regular'] ?? 0),
            'status_malo'    => (int)($verif['status_malo'] ?? 0),
            'status_chatarra' => (int)($verif['status_chatarra'] ?? 0),   // HA-04 / §1.7
        ];
    }
}
