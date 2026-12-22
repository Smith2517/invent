<?php

namespace App\Services\Mobile;

/**
 * INVENT Mobile · identidad autenticada de la petición actual (la fija MobileAuthMiddleware a partir del token Bearer;
 * la API móvil no usa la sesión PHP).
 */
final class MobileContext
{
    /** @var array{id:int, username:string, full_name:string, role_id:int, role_name:string} */
    public static array $user = [];
    /** @var string[] códigos de permiso vigentes del rol (leídos de la base en cada petición) */
    public static array $permissions = [];
    /** @var array fila de mobile_devices */
    public static array $device = [];
    /** @var array fila de mobile_api_tokens (token de acceso usado) */
    public static array $token = [];

    public static function userId(): int
    {
        return (int)(self::$user['id'] ?? 0);
    }

    public static function can(string $permission): bool
    {
        return in_array($permission, self::$permissions, true);
    }
}
