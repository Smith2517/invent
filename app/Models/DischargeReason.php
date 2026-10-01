<?php

namespace App\Models;

use App\Core\Model;

class DischargeReason extends Model
{
    protected string $table = 'discharge_reasons';

    /**
     * Buscar causal de baja por código
     */
    public function findByCode(string $code)
    {
        $stmt = $this->db->prepare("SELECT * FROM `discharge_reasons` WHERE `code` = :code AND `deleted_at` IS NULL LIMIT 1");
        $stmt->execute(['code' => $code]);
        return $stmt->fetch();
    }

    /**
     * Búsqueda para autocompletar / selector modal
     */
    public function search(string $term = '', int $limit = 50): array
    {
        if (empty($term)) {
            $stmt = $this->db->prepare("SELECT * FROM `discharge_reasons` WHERE `deleted_at` IS NULL ORDER BY `code` ASC LIMIT :lim");
            $stmt->bindValue(':lim', $limit, \PDO::PARAM_INT);
            $stmt->execute();
            return $stmt->fetchAll();
        }

        $stmt = $this->db->prepare("
            SELECT * FROM `discharge_reasons` 
            WHERE `deleted_at` IS NULL 
              AND (`code` LIKE :term1 OR `name` LIKE :term2)
            ORDER BY `code` ASC 
            LIMIT :lim
        ");
        $termWildcard = "%{$term}%";
        $stmt->bindValue(':term1', $termWildcard, \PDO::PARAM_STR);
        $stmt->bindValue(':term2', $termWildcard, \PDO::PARAM_STR);
        $stmt->bindValue(':lim', $limit, \PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }
}
