<?php

namespace App\Services\Mobile;

use App\Core\Database;
use App\Models\Asset;
use PDO;

/**
 * INVENT Mobile · catálogos que la app descarga para trabajar sin conexión. Sólo registros activos y sólo los campos
 * necesarios (de los responsables, id y nombre: sin DNI, correo ni teléfono).
 */
final class MobileCatalogs
{
    /** Estados de conservación oficiales: valor interno ⇄ texto (Asset::CONDITION_OPTIONS, la misma definición que la web) */
    public static function conditions(): array
    {
        $out = [];
        foreach (Asset::CONDITION_OPTIONS as $value => $label) {
            $out[] = ['value' => $value, 'label' => $label, 'requires_reason' => $value === Asset::CONDITION_FOR_DISCHARGE];
        }
        return $out;
    }

    public static function all(): array
    {
        $db = Database::getConnection();
        $q = fn(string $sql) => $db->query($sql)->fetchAll(PDO::FETCH_ASSOC);
        $ints = function (array $rows, array $cols): array {
            foreach ($rows as &$r) {
                foreach ($cols as $c) {
                    $r[$c] = $r[$c] !== null ? (int)$r[$c] : null;
                }
            }
            return $rows;
        };
        return [
            'conditions' => self::conditions(),
            'condition_for_discharge' => Asset::CONDITION_FOR_DISCHARGE,
            'discharge_reasons' => $ints($q("SELECT id, code, name FROM `discharge_reasons` WHERE status = 1 AND deleted_at IS NULL ORDER BY name"), ['id']),
            'offices' => $ints($q("SELECT id, code, name FROM `offices` WHERE status = 1 AND deleted_at IS NULL ORDER BY name"), ['id']),
            'locations' => $ints($q("SELECT id, code, name, office_id FROM `locations` WHERE status = 1 AND deleted_at IS NULL ORDER BY name"), ['id', 'office_id']),
            'categories' => $ints($q("SELECT id, code, name FROM `asset_categories` WHERE status = 1 AND deleted_at IS NULL ORDER BY name"), ['id']),
            'responsibles' => $ints($q("SELECT id, TRIM(CONCAT(COALESCE(names, ''), ' ', COALESCE(surnames, ''))) AS name, office_id
                                         FROM `responsibles` WHERE status = 1 AND deleted_at IS NULL ORDER BY surnames, names"), ['id', 'office_id']),
        ];
    }
}
