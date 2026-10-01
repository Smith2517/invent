<?php

namespace App\Models;

use App\Core\Model;

class Responsible extends Model
{
    protected string $table = 'responsibles';

    /**
     * Listar responsables con el nombre de su unidad orgánica
     */
    public function allWithOffice(): array
    {
        $sql = "SELECT r.*, o.name as office_name 
                FROM `responsibles` r
                LEFT JOIN `offices` o ON r.office_id = o.id
                WHERE r.deleted_at IS NULL";
        $stmt = $this->db->query($sql);
        return $stmt->fetchAll();
    }

    /**
     * Búsqueda de responsables para autocompletar / selector modal
     */
    public function search(string $term = '', int $limit = 200): array
    {
        if (empty($term)) {
            $sql = "SELECT r.id, r.dni, r.names, r.surnames, r.position, r.office_id, o.name as office_name 
                    FROM `responsibles` r
                    LEFT JOIN `offices` o ON r.office_id = o.id
                    WHERE r.deleted_at IS NULL 
                    ORDER BY r.names ASC 
                    LIMIT :lim";
            $stmt = $this->db->prepare($sql);
            $stmt->bindValue(':lim', $limit, \PDO::PARAM_INT);
            $stmt->execute();
            return $stmt->fetchAll();
        }

        $sql = "SELECT r.id, r.dni, r.names, r.surnames, r.position, r.office_id, o.name as office_name 
                FROM `responsibles` r
                LEFT JOIN `offices` o ON r.office_id = o.id
                WHERE r.deleted_at IS NULL 
                  AND (r.names LIKE :term1 OR r.surnames LIKE :term2 OR r.dni LIKE :term3 OR r.position LIKE :term4 OR o.name LIKE :term5)
                ORDER BY r.names ASC 
                LIMIT :lim";
        $wildcard = "%{$term}%";
        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':term1', $wildcard, \PDO::PARAM_STR);
        $stmt->bindValue(':term2', $wildcard, \PDO::PARAM_STR);
        $stmt->bindValue(':term3', $wildcard, \PDO::PARAM_STR);
        $stmt->bindValue(':term4', $wildcard, \PDO::PARAM_STR);
        $stmt->bindValue(':term5', $wildcard, \PDO::PARAM_STR);
        $stmt->bindValue(':lim', $limit, \PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }
}
