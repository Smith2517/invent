<?php

namespace App\Controllers;

use App\Core\Controller;
use App\Services\Mobile\MobileApi;
use App\Services\Mobile\MobileContext;
use App\Services\Mobile\SyncService;

/**
 * INVENT Mobile Fase 3 · Sincronización (/api/mobile/sync/*). Token, dispositivo y usuario los valida
 * MobileAuthMiddleware; permiso, asignación, alcance, campaña, bien y datos los valida SyncService por operación.
 */
class MobileSyncController extends Controller
{
    /**
     * POST /api/mobile/sync/operations · {operations: [...]} (máximo 50). Responde 200 con un resultado por op_uuid,
     * en el mismo orden. Un fallo de una operación no afecta a las demás.
     */
    public function operations()
    {
        $ops = MobileApi::body()['operations'] ?? null;
        if (!is_array($ops) || !array_is_list($ops) || $ops === []) {
            MobileApi::fail(422, 'BATCH_INVALID', 'Envíe la lista «operations» con al menos una operación.');
        }
        if (count($ops) > SyncService::MAX_BATCH) {
            MobileApi::fail(422, 'BATCH_TOO_LARGE', 'Se admiten como máximo ' . SyncService::MAX_BATCH . ' operaciones por envío.');
        }
        $svc = new SyncService();
        $results = [];
        foreach ($ops as $op) {
            try {
                $results[] = $svc->process(is_array($op) ? $op : []);
            } catch (\Throwable $e) {
                // Error transitorio: no se guarda nada; la app conserva la operación PENDIENTE y reintenta
                error_log('MobileSyncController: ' . $e->getMessage());
                $results[] = ['op_uuid' => is_array($op) && is_string($op['op_uuid'] ?? null) ? $op['op_uuid'] : null,
                              'result' => 'ERROR', 'http_code' => 500, 'error_code' => 'SERVER_ERROR',
                              'message' => 'Error del servidor; se reintentará.'];
            }
        }
        MobileApi::ok(['results' => $results, 'server_time' => MobileApi::iso(MobileApi::now())]);
    }

    /** GET /api/mobile/sync/operations/{op_uuid} · resultado guardado de una operación propia */
    public function status(array $params)
    {
        $uuid = (string)($params['opUuid'] ?? '');
        $res = MobileApi::isUuid($uuid) ? (new SyncService())->status($uuid) : null;
        if ($res === null) {
            MobileApi::fail(404, 'OPERATION_NOT_FOUND', 'Operación no encontrada.');
        }
        MobileApi::ok(['operation' => $res]);
    }

    /** POST /api/mobile/sync/operations/{op_uuid}/photos · {photo_uuid, content: data URI} */
    public function photo(array $params)
    {
        if (!MobileContext::can('INVENTORY_EDIT')) {
            MobileApi::fail(403, 'FORBIDDEN', 'No tiene permiso para registrar verificaciones.');
        }
        [$status, $payload] = (new SyncService())->photo((string)($params['opUuid'] ?? ''), MobileApi::body());
        if ($payload['success']) {
            MobileApi::ok($payload['data'], $status);
        }
        MobileApi::fail($status, $payload['error_code'], $payload['message']);
    }
}
