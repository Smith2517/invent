<?php

namespace App\Services\Mobile;

use App\Core\Database;
use App\Models\User;
use PDO;

/**
 * INVENT Mobile · estado vigente del usuario, con las mismas reglas que AuthMiddleware (§2.4): se rechaza si fue
 * eliminado, desactivado (status 0) o bloqueado MANUALMENTE (status 2 sin blocked_until). El bloqueo automático por
 * intentos (status 2 con blocked_until) no corta una sesión ya abierta, igual que en la web.
 */
final class MobileUserGuard
{
    /** Permisos que la app usa para decidir sus capacidades (el servidor revalida cada operación) */
    public const MOBILE_PERMISSIONS = ['INVENTORY_VIEW', 'INVENTORY_EDIT', 'QR_PRINT', 'USER_EDIT'];

    /** @return array|null [user(row), permissions[]] o null si el usuario ya no puede operar */
    public static function load(int $userId): ?array
    {
        $st = Database::getConnection()->prepare(
            'SELECT u.id, u.username, u.full_name, u.role_id, u.status, u.blocked_until, r.name AS role_name
             FROM `users` u JOIN `roles` r ON r.id = u.role_id
             WHERE u.id = :id AND u.deleted_at IS NULL'
        );
        $st->execute(['id' => $userId]);
        $u = $st->fetch(PDO::FETCH_ASSOC);
        if (!$u || (int)$u['status'] === 0 || ((int)$u['status'] === 2 && empty($u['blocked_until']))) {
            return null;
        }
        return [$u, (new User())->getPermissions((int)$u['role_id'])];
    }

    /** Datos del usuario que se envían a la app (sin hash, correo, intentos ni datos internos) */
    public static function publicUser(array $u): array
    {
        return ['id' => (int)$u['id'], 'username' => $u['username'], 'full_name' => $u['full_name'],
                'role' => ['id' => (int)$u['role_id'], 'name' => $u['role_name']]];
    }

    /** Capacidades móviles derivadas de los permisos */
    public static function capabilities(array $permissions): array
    {
        return [
            'can_download_campaigns' => in_array('INVENTORY_VIEW', $permissions, true),
            'can_verify' => in_array('INVENTORY_EDIT', $permissions, true),
            'can_print_labels' => in_array('QR_PRINT', $permissions, true),
            'can_manage_devices' => in_array('USER_EDIT', $permissions, true),
        ];
    }
}
