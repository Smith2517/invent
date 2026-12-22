<?php

namespace App\Services\Mobile;

use App\Core\Database;

/**
 * INVENT Mobile · ¿está instalado el esquema de las migraciones 014 y 015 en la base conectada, y completo?
 *
 * Inventario tomado de database/migrations/014_movil_dispositivos_tokens_asignaciones.sql y 015_movil_sincronizacion.sql:
 * tablas, columnas que agrega la 015, índices únicos, claves foráneas, restricciones CHECK y disparadores. Además, la FK
 * fk_mobile_sync_verification NO debe existir (versión anterior de la 015: impedía anular verificaciones desde la web).
 *
 *   NOT_INSTALLED  ningún objeto de la 014/015 (estado actual de db_patrimonio) → la API responde 503
 *   READY          todos los objetos y ninguno prohibido
 *   INCOMPLETE     cualquier otro caso (sólo la 014, una migración a medias, un índice o disparador ausente…) → 503
 *
 * Sólo lee information_schema (una consulta por petición). Nunca repara ni migra. El detalle de lo que falta va al log
 * del servidor; la respuesta HTTP no nombra tablas ni objetos internos.
 */
final class MobileSchema
{
    public const NOT_INSTALLED = 'NOT_INSTALLED';
    public const READY = 'READY';
    public const INCOMPLETE = 'INCOMPLETE';

    public const TABLES = ['mobile_devices', 'mobile_api_tokens', 'inventory_campaign_assignments', 'inventory_campaign_assignment_assets',
                           'mobile_sync_operations', 'mobile_sync_photos'];

    /** Columnas que la 015 agrega a tablas de la 014 */
    public const COLUMNS = ['inventory_campaign_assignments.updated_by', 'inventory_campaign_assignments.updated_at',
                            'inventory_campaign_assignments.revoke_reason', 'inventory_campaign_assignment_assets.active_campaign_id'];

    /** information_schema.TABLE_CONSTRAINTS: TIPO:nombre */
    public const CONSTRAINTS = [
        // 014
        'UNIQUE:uq_mobile_device_user', 'FOREIGN KEY:fk_mobile_device_user', 'FOREIGN KEY:fk_mobile_device_revoked_by', 'CHECK:chk_mobile_device_revocado',
        'UNIQUE:uq_mobile_token_hash', 'FOREIGN KEY:fk_mobile_token_user', 'FOREIGN KEY:fk_mobile_token_device',
        'FOREIGN KEY:fk_assign_campaign', 'FOREIGN KEY:fk_assign_user', 'FOREIGN KEY:fk_assign_office', 'FOREIGN KEY:fk_assign_location',
        'FOREIGN KEY:fk_assign_assigned_by', 'FOREIGN KEY:fk_assign_revoked_by', 'CHECK:chk_assign_scope', 'CHECK:chk_assign_revocada',
        'UNIQUE:uq_assign_asset', 'FOREIGN KEY:fk_assign_asset_assignment', 'FOREIGN KEY:fk_assign_asset_asset',
        // 015: exclusividad de las asignaciones
        'UNIQUE:uq_assign_id_campaign', 'FOREIGN KEY:fk_assign_updated_by', 'CHECK:chk_assign_campana_autorizada',
        'UNIQUE:uq_assign_asset_active', 'FOREIGN KEY:fk_assign_asset_campaign',
        // 015: sincronización
        'UNIQUE:uq_mobile_sync_op', 'FOREIGN KEY:fk_mobile_sync_user', 'FOREIGN KEY:fk_mobile_sync_device', 'FOREIGN KEY:fk_mobile_sync_campaign',
        'FOREIGN KEY:fk_mobile_sync_asset', 'CHECK:chk_mobile_sync_aceptada',
        'UNIQUE:uq_mobile_sync_photo', 'FOREIGN KEY:fk_mobile_sync_photo_op', 'FOREIGN KEY:fk_mobile_sync_photo_asset_photo',
    ];

    public const TRIGGERS = ['trg_assign_assets_bi', 'trg_assign_assets_bu', 'trg_assign_au', 'trg_assign_bi', 'trg_assign_bu'];

    /** Objetos que NO deben existir */
    public const FORBIDDEN_CONSTRAINTS = ['FOREIGN KEY:fk_mobile_sync_verification'];

    private static ?array $state = null;

    /** @return array{state: string, missing: string[], unexpected: string[]} (se calcula una vez por petición) */
    public static function inspect(): array
    {
        if (self::$state !== null) {
            return self::$state;
        }
        $q = fn(array $names) => implode(',', array_map(fn($n) => Database::getConnection()->quote($n), $names));
        $tables = $q(self::TABLES);
        $rows = Database::getConnection()->query(
            "SELECT CONCAT('T:', TABLE_NAME) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ({$tables})
             UNION ALL
             SELECT CONCAT('C:', TABLE_NAME, '.', COLUMN_NAME) FROM information_schema.COLUMNS
              WHERE TABLE_SCHEMA = DATABASE() AND CONCAT(TABLE_NAME, '.', COLUMN_NAME) IN ({$q(self::COLUMNS)})
             UNION ALL
             SELECT CONCAT('K:', CONSTRAINT_TYPE, ':', CONSTRAINT_NAME) FROM information_schema.TABLE_CONSTRAINTS
              WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME IN ({$tables})
             UNION ALL
             SELECT CONCAT('G:', TRIGGER_NAME) FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = DATABASE() AND TRIGGER_NAME IN ({$q(self::TRIGGERS)})"
        )->fetchAll(\PDO::FETCH_COLUMN);
        $present = array_flip($rows);

        $required = array_merge(
            array_map(fn($n) => "T:{$n}", self::TABLES),
            array_map(fn($n) => "C:{$n}", self::COLUMNS),
            array_map(fn($n) => "K:{$n}", self::CONSTRAINTS),
            array_map(fn($n) => "G:{$n}", self::TRIGGERS),
        );
        $missing = array_values(array_filter($required, fn($k) => !isset($present[$k])));
        $unexpected = array_values(array_filter(array_map(fn($n) => "K:{$n}", self::FORBIDDEN_CONSTRAINTS), fn($k) => isset($present[$k])));
        $found = count($required) - count($missing);

        if ($found === 0 && !$unexpected) {
            $state = self::NOT_INSTALLED;
        } elseif (!$missing && !$unexpected) {
            $state = self::READY;
        } else {
            $state = self::INCOMPLETE;
            // Sólo al log del servidor (nunca en la respuesta): qué falta o sobra, para el administrador
            error_log('INVENT Mobile: esquema 014/015 INCOMPLETO en la base conectada. Faltan: '
                . ($missing ? implode(', ', $missing) : 'nada') . '. No deben existir: ' . ($unexpected ? implode(', ', $unexpected) : 'nada') . '.');
        }
        return self::$state = ['state' => $state, 'missing' => $missing, 'unexpected' => $unexpected];
    }

    public static function state(): string
    {
        return self::inspect()['state'];
    }

    /** Sólo para pruebas en un mismo proceso */
    public static function reset(): void
    {
        self::$state = null;
    }
}
