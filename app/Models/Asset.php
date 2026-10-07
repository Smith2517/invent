<?php

namespace App\Models;

use App\Core\Model;
use PDO;

class Asset extends Model
{
    /**
     * Condición física del bien (assets.asset_status e inventory_verifications.asset_status).
     * No representa el estado patrimonial (vigente / dado de baja), que hoy se deduce de deleted_at y discharge_*.
     */
    public const CONDITIONS = ['Bueno', 'Regular', 'Malo', 'Chatarra'];

    protected string $table = 'assets';

    /**
     * Obtener listado de bienes con relaciones completas
     */
    public function allWithRelations(?int $userId = null): array
    {
        $sql = "SELECT a.*, 
                       s.description as subgroup_name, 
                       g.description as group_name,
                       CONCAT(r.names, ' ', r.surnames) as responsible_name,
                       o.name as office_name,
                       l.name as location_name,
                       f.name as funding_name
                FROM `assets` a
                JOIN `subgroups` s ON a.subgroup_id = s.id
                JOIN `groups` g ON s.group_id = g.id
                JOIN `responsibles` r ON a.responsible_id = r.id
                JOIN `offices` o ON a.office_id = o.id
                JOIN `locations` l ON a.location_id = l.id
                JOIN `funding_sources` f ON a.funding_source_id = f.id
                WHERE a.deleted_at IS NULL";
                
        if ($userId !== null) {
            $sql .= " AND a.created_by = :user_id";
        }
        
        $sql .= " ORDER BY a.created_at DESC";
                
        $params = [];
        if ($userId !== null) {
            $params['user_id'] = $userId;
        }
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * Consulta optimizada para DataTables Server-Side Processing en Bienes Patrimoniales
     */
    public function getDatatable(?int $userId = null, int $start = 0, int $length = 25, string $searchValue = '', string $orderCol = 'custom_code', string $orderDir = 'DESC'): array
    {
        $allowedCols = [
            'custom_code' => 'a.custom_code',
            'type' => 'a.type',
            'group_name' => 'g.description',
            'responsible_name' => 'responsible_name',
            'office_name' => 'o.name',
            'asset_status' => 'a.asset_status'
        ];
        $col = $allowedCols[$orderCol] ?? 'a.id';
        $dir = strtoupper($orderDir) === 'ASC' ? 'ASC' : 'DESC';

        // Conteo total no filtrado
        $totalSql = "SELECT COUNT(*) FROM `assets` a WHERE a.deleted_at IS NULL";
        if ($userId !== null) {
            $totalSql .= " AND a.created_by = :uid_tot";
        }
        $totStmt = $this->db->prepare($totalSql);
        if ($userId !== null) {
            $totStmt->bindValue(':uid_tot', $userId, \PDO::PARAM_INT);
        }
        $totStmt->execute();
        $recordsTotal = (int)$totStmt->fetchColumn();

        // Construir condiciones de filtro
        $where = ["a.deleted_at IS NULL"];
        $params = [];

        if ($userId !== null) {
            $where[] = "a.created_by = :user_id";
            $params['user_id'] = $userId;
        }

        if (!empty($searchValue)) {
            $where[] = "(a.custom_code LIKE :term1 OR a.type LIKE :term2 OR a.brand LIKE :term3 OR a.model LIKE :term4 OR a.serial_number LIKE :term5 OR CONCAT(r.names, ' ', r.surnames) LIKE :term6 OR o.name LIKE :term7 OR g.description LIKE :term8)";
            $wildcard = "%{$searchValue}%";
            $params['term1'] = $wildcard;
            $params['term2'] = $wildcard;
            $params['term3'] = $wildcard;
            $params['term4'] = $wildcard;
            $params['term5'] = $wildcard;
            $params['term6'] = $wildcard;
            $params['term7'] = $wildcard;
            $params['term8'] = $wildcard;
        }

        $whereSql = implode(' AND ', $where);

        $joins = "
            JOIN `subgroups` s ON a.subgroup_id = s.id
            JOIN `groups` g ON s.group_id = g.id
            JOIN `responsibles` r ON a.responsible_id = r.id
            JOIN `offices` o ON a.office_id = o.id
            JOIN `locations` l ON a.location_id = l.id
            JOIN `funding_sources` f ON a.funding_source_id = f.id
        ";

        // Conteo filtrado
        $countSql = "SELECT COUNT(*) FROM `assets` a {$joins} WHERE {$whereSql}";
        $filteredStmt = $this->db->prepare($countSql);
        foreach ($params as $k => $v) {
            $filteredStmt->bindValue(":{$k}", $v, is_int($v) ? \PDO::PARAM_INT : \PDO::PARAM_STR);
        }
        $filteredStmt->execute();
        $recordsFiltered = (int)$filteredStmt->fetchColumn();

        // Consulta de datos paginados
        $dataSql = "
            SELECT a.id, a.custom_code, a.type, a.brand, a.model, a.serial_number, a.asset_status,
                   s.description as subgroup_name, 
                   g.description as group_name,
                   CONCAT(r.names, ' ', r.surnames) as responsible_name,
                   o.name as office_name,
                   l.name as location_name,
                   f.name as funding_name
            FROM `assets` a
            {$joins}
            WHERE {$whereSql}
            ORDER BY {$col} {$dir}
            LIMIT :lim OFFSET :off
        ";
        $dataStmt = $this->db->prepare($dataSql);
        foreach ($params as $k => $v) {
            $dataStmt->bindValue(":{$k}", $v, is_int($v) ? \PDO::PARAM_INT : \PDO::PARAM_STR);
        }
        $dataStmt->bindValue(':lim', $length, \PDO::PARAM_INT);
        $dataStmt->bindValue(':off', $start, \PDO::PARAM_INT);
        $dataStmt->execute();
        $data = $dataStmt->fetchAll();

        return [
            'recordsTotal' => $recordsTotal,
            'recordsFiltered' => $recordsFiltered,
            'data' => $data
        ];
    }

    /**
     * Buscar un bien específico con sus relaciones completas
     */
    public function findWithRelations(int $id)
    {
        $sql = "SELECT a.*, 
                       s.description as subgroup_name, 
                       s.code as subgroup_code,
                       g.description as group_name,
                       g.code as group_code,
                       g.id as group_id,
                       r.names as responsible_names,
                       r.surnames as responsible_surnames,
                       r.position as responsible_position,
                       CONCAT(COALESCE(r.names, ''), ' ', COALESCE(r.surnames, '')) as responsible_name,
                       r.dni as responsible_dni,
                       r.email as responsible_email,
                       r.phone as responsible_phone,
                       o.name as office_name,
                       o.code as office_code,
                       l.name as location_name,
                       l.code as location_code,
                       l.address as location_address,
                       f.name as funding_name,
                       f.code as funding_code,
                       u.full_name as registered_by_name,
                       dr.name as discharge_reason_name
                FROM `assets` a
                LEFT JOIN `subgroups` s ON a.subgroup_id = s.id
                LEFT JOIN `groups` g ON s.group_id = g.id
                LEFT JOIN `responsibles` r ON a.responsible_id = r.id
                LEFT JOIN `offices` o ON a.office_id = o.id
                LEFT JOIN `locations` l ON a.location_id = l.id
                LEFT JOIN `funding_sources` f ON a.funding_source_id = f.id
                LEFT JOIN `users` u ON a.created_by = u.id
                LEFT JOIN `discharge_reasons` dr ON (a.discharge_reason = dr.code OR a.discharge_reason = dr.name)
                WHERE a.id = :id AND a.deleted_at IS NULL";

        $stmt = $this->db->prepare($sql);
        $stmt->execute(['id' => $id]);
        return $stmt->fetch();
    }

    /**
     * Fase 5 · Fila vigente del bien bloqueada para escritura (SELECT … FOR UPDATE), dentro de una transacción.
     * Dos ediciones simultáneas del mismo bien quedan en fila: los movimientos se calculan sobre el estado real.
     */
    public function findForUpdate(int $id): ?array
    {
        $stmt = $this->db->prepare("SELECT * FROM `{$this->table}` WHERE `id` = :id AND `deleted_at` IS NULL FOR UPDATE");
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /**
     * Obtener fotos adicionales de un bien
     */
    public function getAdditionalPhotos(int $assetId): array
    {
        $sql = "SELECT * FROM `asset_photos` WHERE `asset_id` = :asset_id";
        $stmt = $this->db->prepare($sql);
        $stmt->execute(['asset_id' => $assetId]);
        return $stmt->fetchAll();
    }

    /**
     * Guardar fotos adicionales asociadas a un bien
     */
    public function savePhotos(int $assetId, array $photoPaths)
    {
        $sql = "INSERT INTO `asset_photos` (`asset_id`, `photo_path`) VALUES (:asset_id, :photo_path)";
        $stmt = $this->db->prepare($sql);
        foreach ($photoPaths as $path) {
            $stmt->execute([
                'asset_id' => $assetId,
                'photo_path' => $path
            ]);
        }
    }
}
