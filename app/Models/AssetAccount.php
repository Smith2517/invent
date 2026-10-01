<?php

namespace App\Models;

use App\Core\Model;

class AssetAccount extends Model
{
    protected string $table = 'accounting_accounts';

    /**
     * Buscar cuenta por código
     */
    public function findByCode(string $code)
    {
        $stmt = $this->db->prepare("SELECT * FROM `accounting_accounts` WHERE `code` = :code AND `deleted_at` IS NULL LIMIT 1");
        $stmt->execute(['code' => $code]);
        return $stmt->fetch();
    }

    /**
     * Obtener cuentas activas con límite para evitar saturar memoria en listados generales
     */
    public function getActiveAccounts(int $limit = 500, int $offset = 0): array
    {
        $stmt = $this->db->prepare("SELECT * FROM `accounting_accounts` WHERE `deleted_at` IS NULL ORDER BY `code` ASC LIMIT :lim OFFSET :off");
        $stmt->bindValue(':lim', $limit, \PDO::PARAM_INT);
        $stmt->bindValue(':off', $offset, \PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /**
     * Total de cuentas activas
     */
    public function countActive(): int
    {
        $stmt = $this->db->query("SELECT count(*) FROM `accounting_accounts` WHERE `deleted_at` IS NULL");
        return (int)$stmt->fetchColumn();
    }

    /**
     * Búsqueda para autocompletar / selector modal (búsqueda rápida sobre las 13,991 cuentas)
     */
    public function search(string $term = '', int $limit = 100): array
    {
        if (empty($term)) {
            // Devolver prioritariamente cuentas de activo (elemento 3) o vinculadas a patrimonio
            $stmt = $this->db->prepare("
                SELECT * FROM `accounting_accounts` 
                WHERE `deleted_at` IS NULL 
                ORDER BY (CASE WHEN `element` = '3' THEN 0 WHEN `in_patrimonio_config` = 1 THEN 1 ELSE 2 END), `code` ASC 
                LIMIT :lim
            ");
            $stmt->bindValue(':lim', $limit, \PDO::PARAM_INT);
            $stmt->execute();
            return $stmt->fetchAll();
        }

        $stmt = $this->db->prepare("
            SELECT * FROM `accounting_accounts` 
            WHERE `deleted_at` IS NULL 
              AND (`code` LIKE :term1 OR `name` LIKE :term2 OR `element_desc` LIKE :term3)
            ORDER BY (CASE WHEN `code` LIKE :termStart THEN 0 ELSE 1 END), `code` ASC 
            LIMIT :lim
        ");
        $termWildcard = "%{$term}%";
        $termStart = "{$term}%";
        $stmt->bindValue(':term1', $termWildcard, \PDO::PARAM_STR);
        $stmt->bindValue(':term2', $termWildcard, \PDO::PARAM_STR);
        $stmt->bindValue(':term3', $termWildcard, \PDO::PARAM_STR);
        $stmt->bindValue(':termStart', $termStart, \PDO::PARAM_STR);
        $stmt->bindValue(':lim', $limit, \PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /**
     * Consulta optimizada para DataTables Server-Side Processing
     */
    public function getDatatable(int $start = 0, int $length = 25, string $searchValue = '', ?string $element = null, string $orderCol = 'code', string $orderDir = 'ASC'): array
    {
        $allowedCols = [
            'code' => 'code',
            'name' => 'name',
            'element' => 'element',
            'account_type' => 'account_type',
            'balance_type' => 'balance_type',
            'requires_cost_center' => 'requires_cost_center',
            'status' => 'status'
        ];
        $col = $allowedCols[$orderCol] ?? 'code';
        $dir = strtoupper($orderDir) === 'DESC' ? 'DESC' : 'ASC';

        $totalStmt = $this->db->query("SELECT COUNT(*) FROM `accounting_accounts` WHERE `deleted_at` IS NULL");
        $recordsTotal = (int)$totalStmt->fetchColumn();

        $where = ["`deleted_at` IS NULL"];
        $params = [];

        if (!empty($element) && $element !== 'all') {
            $where[] = "`element` = :element";
            $params['element'] = $element;
        }

        if (!empty($searchValue)) {
            $where[] = "(`code` LIKE :term1 OR `name` LIKE :term2 OR `parent_code` LIKE :term3 OR `element_desc` LIKE :term4)";
            $wildcard = "%{$searchValue}%";
            $params['term1'] = $wildcard;
            $params['term2'] = $wildcard;
            $params['term3'] = $wildcard;
            $params['term4'] = $wildcard;
        }

        $whereSql = implode(' AND ', $where);

        $filteredStmt = $this->db->prepare("SELECT COUNT(*) FROM `accounting_accounts` WHERE {$whereSql}");
        $filteredStmt->execute($params);
        $recordsFiltered = (int)$filteredStmt->fetchColumn();

        $sql = "SELECT * FROM `accounting_accounts` WHERE {$whereSql} ORDER BY `{$col}` {$dir} LIMIT :lim OFFSET :off";
        $stmt = $this->db->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue(":{$k}", $v, \PDO::PARAM_STR);
        }
        $stmt->bindValue(':lim', $length, \PDO::PARAM_INT);
        $stmt->bindValue(':off', $start, \PDO::PARAM_INT);
        $stmt->execute();
        $data = $stmt->fetchAll();

        return [
            'recordsTotal' => $recordsTotal,
            'recordsFiltered' => $recordsFiltered,
            'data' => $data
        ];
    }
}
