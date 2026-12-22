<?php

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Models\User;
use App\Services\CredentialVerifier;
use App\Services\Mobile\MobileApi;
use App\Services\Mobile\MobileCatalogs;
use App\Services\Mobile\MobileContext;
use App\Services\Mobile\MobileTokenService;
use App\Services\Mobile\MobileUserGuard;
use PDO;

/**
 * INVENT Mobile · autenticación de la API móvil (/api/mobile/auth/*, /api/mobile/me).
 * Las credenciales se verifican con CredentialVerifier: las MISMAS reglas que el login web (sin duplicarlas).
 */
class MobileAuthController extends Controller
{
    /** §2.7: el mismo mensaje para usuario inexistente, desactivado, bloqueado o clave errónea */
    private const GENERIC_LOGIN_ERROR = 'Credenciales de acceso incorrectas.';

    /** POST /api/mobile/auth/login · {username, password, device:{uuid, name?, model?, os_version?, app_version?}} */
    public function login()
    {
        MobileApi::requireHttps();
        MobileApi::requireAvailable();
        $in = MobileApi::body();
        $device = is_array($in['device'] ?? null) ? $in['device'] : [];
        if (!MobileApi::isUuid($device['uuid'] ?? null)) {
            MobileApi::fail(422, 'DEVICE_UUID_INVALID', 'Identificador de dispositivo no válido.');
        }
        if (($err = $this->deviceMetaError($device)) !== null) {
            MobileApi::fail(422, 'DEVICE_DATA_INVALID', $err);
        }

        [$result, $user] = (new CredentialVerifier())->verify((string)($in['username'] ?? ''), (string)($in['password'] ?? ''));
        if ($result === CredentialVerifier::MISSING) {
            MobileApi::fail(422, 'CREDENTIALS_REQUIRED', 'Ingrese su usuario y contraseña.');
        }
        if ($result !== CredentialVerifier::OK) {
            MobileApi::fail(401, 'INVALID_CREDENTIALS', self::GENERIC_LOGIN_ERROR);
        }
        $permissions = (new User())->getPermissions((int)$user['role_id']);
        if (!in_array('INVENTORY_VIEW', $permissions, true)) {
            MobileApi::fail(403, 'MOBILE_ACCESS_DENIED', 'Su usuario no tiene permiso para usar INVENT Mobile.');
        }

        $db = Database::getConnection();
        $db->beginTransaction();
        try {
            $st = $db->prepare('SELECT * FROM `mobile_devices` WHERE `device_uuid` = :d AND `user_id` = :u FOR UPDATE');
            $st->execute(['d' => $device['uuid'], 'u' => (int)$user['id']]);
            $row = $st->fetch(PDO::FETCH_ASSOC);
            if ($row && $row['status'] !== 'ACTIVO') {
                $db->rollBack();
                MobileApi::fail(403, 'DEVICE_REVOKED', 'Este dispositivo fue revocado para su usuario.');
            }
            $meta = $this->deviceMeta($device);
            if ($row) {
                $db->prepare('UPDATE `mobile_devices` SET `name` = :n, `model` = :m, `os_version` = :o, `app_version` = :a, `last_seen_at` = NOW() WHERE `id` = :id')
                    ->execute($meta + ['id' => $row['id']]);
                $deviceId = (int)$row['id'];
            } else {
                $db->prepare('INSERT INTO `mobile_devices` (`device_uuid`, `user_id`, `name`, `model`, `os_version`, `app_version`, `last_seen_at`)
                              VALUES (:d, :u, :n, :m, :o, :a, NOW())')
                    ->execute($meta + ['d' => $device['uuid'], 'u' => (int)$user['id']]);
                $deviceId = (int)$db->lastInsertId();
            }
            $tokens = (new MobileTokenService())->issuePair((int)$user['id'], $deviceId);
            $db->prepare('UPDATE `users` SET `last_login` = NOW() WHERE `id` = :id')->execute(['id' => (int)$user['id']]);
            MobileApi::audit((int)$user['id'], 'MOBILE_LOGIN', 'mobile_devices', $deviceId,
                ['device_uuid' => $device['uuid'], 'sesion' => $tokens['family_id'], 'nuevo_dispositivo' => !$row]);
            $db->commit();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }

        MobileApi::ok([
            'user' => MobileUserGuard::publicUser($user),
            'permissions' => array_values(array_intersect(MobileUserGuard::MOBILE_PERMISSIONS, $permissions)),
            'capabilities' => MobileUserGuard::capabilities($permissions),
            'device' => ['id' => $deviceId, 'uuid' => $device['uuid'], 'status' => 'ACTIVO'],
            'session' => $tokens,
            'server_time' => MobileApi::iso(MobileApi::now()),
        ]);
    }

    /** POST /api/mobile/auth/refresh · {refresh_token, device_uuid} → nuevo par (rotación). Reinicia el plazo offline. */
    public function refresh()
    {
        MobileApi::requireHttps();
        MobileApi::requireAvailable();
        $in = MobileApi::body();
        $refresh = (string)($in['refresh_token'] ?? '');
        if ($refresh === '' || !MobileApi::isUuid($in['device_uuid'] ?? null)) {
            MobileApi::fail(422, 'REFRESH_DATA_INVALID', 'Faltan el token de renovación o el identificador del dispositivo.');
        }
        $tokens = new MobileTokenService();
        $db = Database::getConnection();
        $db->beginTransaction();
        try {
            $row = $tokens->find($refresh, 'REFRESH', true);
            if ($row === null || $row['device_uuid'] !== $in['device_uuid']) {
                $db->rollBack();
                MobileApi::fail(401, 'TOKEN_INVALID', 'Token de renovación no válido.');
            }
            if ($row['device_status'] !== 'ACTIVO') {   // antes que el token: ver MobileAuthMiddleware
                $db->rollBack();
                MobileApi::fail(401, 'DEVICE_REVOKED', 'Este dispositivo fue revocado.');
            }
            if ($row['revoked_at'] !== null) {
                if ($row['revoke_reason'] === 'ROTADO') {
                    // Un token ya rotado vuelve a usarse: posible robo ⇒ se cierra toda la sesión móvil
                    $tokens->revokeFamily($row['family_id'], 'REUTILIZACION');
                    MobileApi::audit((int)$row['user_id'], 'MOBILE_TOKEN_REUSE', 'mobile_devices', (int)$row['device_id'], ['sesion' => $row['family_id']]);
                    $db->commit();
                    MobileApi::fail(401, 'TOKEN_REUSED', 'La sesión se cerró por seguridad. Inicie sesión de nuevo.');
                }
                $db->rollBack();
                MobileApi::fail(401, 'TOKEN_REVOKED', 'La sesión fue cerrada o revocada. Inicie sesión de nuevo.');
            }
            if (strtotime($row['expires_at']) <= time()) {
                $db->rollBack();
                MobileApi::fail(401, 'TOKEN_EXPIRED', 'La sesión venció. Inicie sesión de nuevo.');
            }
            $loaded = MobileUserGuard::load((int)$row['user_id']);
            if ($loaded === null) {
                $tokens->revokeFamily($row['family_id'], 'USUARIO_INACTIVO');
                $db->commit();
                MobileApi::fail(401, 'USER_DISABLED', 'El usuario no está habilitado para operar.');
            }
            [$user, $permissions] = $loaded;
            if (!in_array('INVENTORY_VIEW', $permissions, true)) {
                $db->rollBack();
                MobileApi::fail(403, 'MOBILE_ACCESS_DENIED', 'Su usuario no tiene permiso para usar INVENT Mobile.');
            }
            // Rotación: se revocan el token de renovación usado y los de acceso vigentes de la sesión; se emite un par nuevo
            $tokens->revokeFamily($row['family_id'], 'ROTADO');
            $pair = $tokens->issuePair((int)$user['id'], (int)$row['device_id'], $row['family_id']);
            MobileApi::audit((int)$user['id'], 'MOBILE_TOKEN_REFRESH', 'mobile_devices', (int)$row['device_id'], ['sesion' => $row['family_id']]);
            $db->commit();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
        MobileApi::ok([
            'user' => MobileUserGuard::publicUser($user),
            'permissions' => array_values(array_intersect(MobileUserGuard::MOBILE_PERMISSIONS, $permissions)),
            'capabilities' => MobileUserGuard::capabilities($permissions),
            'session' => $pair,
            'server_time' => MobileApi::iso(MobileApi::now()),
        ]);
    }

    /** POST /api/mobile/auth/logout (Bearer) · revoca todos los tokens de la sesión móvil actual */
    public function logout()
    {
        $token = MobileContext::$token;
        (new MobileTokenService())->revokeFamily($token['family_id'], 'LOGOUT');
        MobileApi::audit(MobileContext::userId(), 'MOBILE_LOGOUT', 'mobile_devices', (int)$token['device_id'], ['sesion' => $token['family_id']]);
        MobileApi::ok(['logged_out' => true]);
    }

    /** GET /api/mobile/me (Bearer) */
    public function me()
    {
        $t = MobileContext::$token;
        $d = MobileContext::$device;
        MobileApi::ok([
            'user' => MobileUserGuard::publicUser(MobileContext::$user),
            'permissions' => array_values(array_intersect(MobileUserGuard::MOBILE_PERMISSIONS, MobileContext::$permissions)),
            'capabilities' => MobileUserGuard::capabilities(MobileContext::$permissions),
            'device' => ['id' => (int)$d['id'], 'uuid' => $d['device_uuid'], 'name' => $d['name'], 'status' => $d['status']],
            'session' => [
                'access_expires_at' => MobileApi::iso($t['expires_at']),
                'online_auth_at' => MobileApi::iso($t['online_auth_at']),
                'offline_valid_until' => MobileApi::iso(date('Y-m-d H:i:s', strtotime($t['online_auth_at']) + MobileTokenService::OFFLINE_MAX)),
            ],
            'conditions' => MobileCatalogs::conditions(),
            'server_time' => MobileApi::iso(MobileApi::now()),
        ]);
    }

    private function deviceMeta(array $d): array
    {
        $v = fn(string $k) => isset($d[$k]) && $d[$k] !== '' ? (string)$d[$k] : null;
        return ['n' => $v('name'), 'm' => $v('model'), 'o' => $v('os_version'), 'a' => $v('app_version')];
    }

    private function deviceMetaError(array $d): ?string
    {
        foreach (['name' => 100, 'model' => 100, 'os_version' => 50, 'app_version' => 30] as $k => $max) {
            if (isset($d[$k]) && (!is_string($d[$k]) || mb_strlen($d[$k]) > $max)) {
                return "El dato del dispositivo «{$k}» no es válido (máximo {$max} caracteres).";
            }
        }
        return null;
    }
}
