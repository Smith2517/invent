<?php

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Services\Mobile\MobileApi;
use App\Services\Mobile\MobileContext;
use App\Services\Mobile\MobileTokenService;
use PDO;

/**
 * INVENT Mobile · dispositivos (/api/mobile/devices*). El dispositivo se registra al iniciar sesión; aquí se actualizan
 * sus datos, se consultan y se revocan. Revocar invalida en el servidor todos sus tokens (incluidos los de renovación).
 * LIMITACIÓN: un dispositivo sin conexión no recibe la revocación hasta su siguiente contacto con el servidor; mientras
 * tanto nada de lo que haga es aceptado por el servidor.
 * Permisos: cada usuario gestiona sus propios dispositivos; ver o revocar los de otros exige USER_EDIT (permiso
 * existente de administración de usuarios; no se crean permisos nuevos).
 */
class MobileDeviceController extends Controller
{
    /** POST /api/mobile/devices/register · actualiza los datos del dispositivo autenticado {name?, model?, os_version?, app_version?} */
    public function register()
    {
        $in = MobileApi::body();
        foreach (['name' => 100, 'model' => 100, 'os_version' => 50, 'app_version' => 30] as $k => $max) {
            if (isset($in[$k]) && (!is_string($in[$k]) || mb_strlen($in[$k]) > $max)) {
                MobileApi::fail(422, 'DEVICE_DATA_INVALID', "El dato del dispositivo «{$k}» no es válido (máximo {$max} caracteres).");
            }
        }
        $d = MobileContext::$device;
        $data = [];
        foreach (['name', 'model', 'os_version', 'app_version'] as $k) {
            $data[$k] = array_key_exists($k, $in) ? ($in[$k] !== '' ? $in[$k] : null) : $d[$k];
        }
        Database::getConnection()->prepare('UPDATE `mobile_devices` SET `name` = :name, `model` = :model, `os_version` = :os_version, `app_version` = :app_version WHERE `id` = :id')
            ->execute($data + ['id' => (int)$d['id']]);
        MobileApi::audit(MobileContext::userId(), 'MOBILE_DEVICE_UPDATE', 'mobile_devices', (int)$d['id'], ['antes' => array_intersect_key($d, $data), 'despues' => $data]);
        MobileApi::ok(['device' => $this->present(array_merge($d, $data))]);
    }

    /** GET /api/mobile/devices · propios; ?scope=all (USER_EDIT) todos */
    public function index()
    {
        $all = ($_GET['scope'] ?? '') === 'all';
        if ($all && !MobileContext::can('USER_EDIT')) {
            MobileApi::fail(403, 'FORBIDDEN', 'No tiene permiso para ver los dispositivos de otros usuarios.');
        }
        $sql = 'SELECT d.*, u.username FROM `mobile_devices` d JOIN `users` u ON u.id = d.user_id' . ($all ? '' : ' WHERE d.user_id = :u') . ' ORDER BY d.registered_at DESC';
        $st = Database::getConnection()->prepare($sql);
        $st->execute($all ? [] : ['u' => MobileContext::userId()]);
        MobileApi::ok(['devices' => array_map([$this, 'present'], $st->fetchAll(PDO::FETCH_ASSOC))]);
    }

    /** POST /api/mobile/devices/{id}/revoke · {reason?} */
    public function revoke(array $params)
    {
        $id = (int)($params['id'] ?? 0);
        $reason = trim((string)(MobileApi::body()['reason'] ?? ''));
        if (mb_strlen($reason) > 255) {
            MobileApi::fail(422, 'REASON_TOO_LONG', 'El motivo admite hasta 255 caracteres.');
        }
        $db = Database::getConnection();
        $db->beginTransaction();
        $st = $db->prepare('SELECT * FROM `mobile_devices` WHERE `id` = :id FOR UPDATE');
        $st->execute(['id' => $id]);
        $d = $st->fetch(PDO::FETCH_ASSOC);
        // Sin USER_EDIT, un dispositivo ajeno se trata como inexistente (no se revela su existencia)
        if (!$d || ((int)$d['user_id'] !== MobileContext::userId() && !MobileContext::can('USER_EDIT'))) {
            $db->rollBack();
            MobileApi::fail(404, 'DEVICE_NOT_FOUND', 'Dispositivo no encontrado.');
        }
        if ($d['status'] === 'REVOCADO') {
            $db->rollBack();
            MobileApi::fail(409, 'DEVICE_ALREADY_REVOKED', 'El dispositivo ya estaba revocado.');
        }
        $db->prepare("UPDATE `mobile_devices` SET `status` = 'REVOCADO', `revoked_at` = NOW(), `revoked_by` = :by, `revoke_reason` = :r WHERE `id` = :id")
            ->execute(['by' => MobileContext::userId(), 'r' => $reason !== '' ? $reason : null, 'id' => $id]);
        $revoked = (new MobileTokenService())->revokeDevice($id, 'DISPOSITIVO_REVOCADO');
        MobileApi::audit(MobileContext::userId(), 'MOBILE_DEVICE_REVOKE', 'mobile_devices', $id,
            ['device_uuid' => $d['device_uuid'], 'propietario' => (int)$d['user_id'], 'motivo' => $reason, 'tokens_revocados' => $revoked]);
        $db->commit();
        $st = $db->prepare('SELECT d.*, u.username FROM `mobile_devices` d JOIN `users` u ON u.id = d.user_id WHERE d.id = :id');
        $st->execute(['id' => $id]);
        MobileApi::ok([
            'device' => $this->present($st->fetch(PDO::FETCH_ASSOC)),
            'tokens_revoked' => $revoked,
            'note' => 'La revocación rige en el servidor desde ahora. Un dispositivo sin conexión la recibirá en su próximo contacto; hasta entonces el servidor rechaza todo lo que envíe.',
        ]);
    }

    private function present(array $d): array
    {
        return [
            'id' => (int)$d['id'],
            'uuid' => $d['device_uuid'],
            'user' => isset($d['username']) ? ['id' => (int)$d['user_id'], 'username' => $d['username']] : ['id' => (int)$d['user_id']],
            'name' => $d['name'], 'model' => $d['model'], 'os_version' => $d['os_version'], 'app_version' => $d['app_version'],
            'status' => $d['status'],
            'registered_at' => MobileApi::iso($d['registered_at']),
            'last_seen_at' => MobileApi::iso($d['last_seen_at']),
            'revoked_at' => MobileApi::iso($d['revoked_at']),
            'revoke_reason' => $d['revoke_reason'],
            'is_current' => (int)$d['id'] === (int)(MobileContext::$device['id'] ?? 0),
        ];
    }
}
