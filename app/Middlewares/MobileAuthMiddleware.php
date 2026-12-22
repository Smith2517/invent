<?php

namespace App\Middlewares;

use App\Core\Middleware;
use App\Core\Request;
use App\Core\Response;
use App\Services\Mobile\MobileApi;
use App\Services\Mobile\MobileContext;
use App\Services\Mobile\MobileTokenService;
use App\Services\Mobile\MobileUserGuard;

/**
 * INVENT Mobile · autenticación de /api/mobile/* por token Bearer (sin cookie ni sesión, por eso sin CSRF).
 * En CADA petición: token de acceso válido (existe, no revocado, no vencido) → dispositivo ACTIVO → usuario vigente
 * (mismas reglas que AuthMiddleware) → permisos leídos de la base. Los permisos de cada endpoint los comprueba el
 * controlador. Equivalente móvil de AuthMiddleware; no reemplaza ni modifica la autenticación web.
 */
class MobileAuthMiddleware extends Middleware
{
    public function handle(Request $request, Response $response, array $permissions, callable $next)
    {
        MobileApi::requireHttps();
        $token = MobileApi::bearerToken();
        if ($token === null) {
            MobileApi::fail(401, 'TOKEN_MISSING', 'Falta el token de acceso.');
        }
        MobileApi::requireAvailable();

        $tokens = new MobileTokenService();
        $row = $tokens->find($token, 'ACCESS');
        if ($row === null) {
            MobileApi::fail(401, 'TOKEN_INVALID', 'Token de acceso no válido.');
        }
        // El dispositivo se comprueba ANTES que el token: su revocación también revoca los tokens, y la app necesita
        // recibir DEVICE_REVOKED (no TOKEN_REVOKED) para bloquearse y borrar sus datos locales (diseño §10).
        if ($row['device_status'] !== 'ACTIVO') {
            MobileApi::fail(401, 'DEVICE_REVOKED', 'Este dispositivo fue revocado.');
        }
        if ($row['revoked_at'] !== null) {
            MobileApi::fail(401, 'TOKEN_REVOKED', 'La sesión fue cerrada o revocada. Inicie sesión de nuevo.');
        }
        if (strtotime($row['expires_at']) <= time()) {
            MobileApi::fail(401, 'TOKEN_EXPIRED', 'El token de acceso venció. Renueve la sesión.');
        }
        $loaded = MobileUserGuard::load((int)$row['user_id']);
        if ($loaded === null) {
            MobileApi::fail(401, 'USER_DISABLED', 'El usuario no está habilitado para operar.');
        }
        [$user, $perms] = $loaded;

        $st = \App\Core\Database::getConnection()->prepare('SELECT * FROM `mobile_devices` WHERE `id` = :id');
        $st->execute(['id' => (int)$row['device_id']]);
        MobileContext::$device = $st->fetch(\PDO::FETCH_ASSOC) ?: [];
        MobileContext::$user = $user;
        MobileContext::$permissions = $perms;
        MobileContext::$token = $row;
        // Fase 3: la API no tiene sesión web; la bitácora de los modelos (Model::logActivity) se atribuye al usuario del token
        \App\Core\Model::$actingUserId = (int)$user['id'];
        $tokens->touch((int)$row['id'], (int)$row['device_id']);

        $next();
    }
}
