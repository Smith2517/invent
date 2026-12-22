<?php

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Services\Mobile\CampaignAssignmentService;
use App\Services\Mobile\MobileApi;
use App\Services\Mobile\MobileCatalogs;
use App\Services\Mobile\MobileContext;

/**
 * INVENT Mobile · campañas ASIGNADAS y su descarga (/api/mobile/campaigns*). En cada petición el servidor comprueba:
 * permiso INVENTORY_VIEW, asignación ACTIVA del usuario, campaña abierta y alcance de los bienes. Sólo lectura: la app
 * no crea ni modifica bienes en esta fase.
 */
class MobileCampaignController extends Controller
{
    private const PER_PAGE_DEFAULT = 200;
    private const PER_PAGE_MAX = 500;

    private CampaignAssignmentService $svc;

    public function __construct($request, $response)
    {
        parent::__construct($request, $response);
        $this->svc = new CampaignAssignmentService();
    }

    private function requireView(): void
    {
        if (!MobileContext::can('INVENTORY_VIEW')) {
            MobileApi::fail(403, 'FORBIDDEN', 'No tiene permiso para consultar campañas de inventario.');
        }
    }

    /** GET /api/mobile/campaigns · campañas abiertas con asignación activa del usuario */
    public function index()
    {
        $this->requireView();
        $out = [];
        foreach ($this->svc->openAssignedCampaigns(MobileContext::userId()) as $c) {
            $assignments = $this->svc->activeAssignments((int)$c['id'], MobileContext::userId());
            $out[] = $this->presentCampaign($c, $assignments) + [
                'asset_count' => $this->svc->countScoped((int)$c['id'], $assignments),
                'data_version' => $this->svc->dataVersion((int)$c['id'], $assignments),
            ];
        }
        MobileApi::ok(['campaigns' => $out, 'server_time' => MobileApi::iso(MobileApi::now())]);
    }

    /** Campaña asignada y abierta, o respuesta de error. @return array{0: array, 1: array} [campaña, asignaciones] */
    private function authorizedCampaign(string $rawId): array
    {
        $this->requireView();
        if (!ctype_digit($rawId)) {
            MobileApi::fail(404, 'CAMPAIGN_NOT_FOUND', 'Campaña no encontrada.');
        }
        $campaign = $this->svc->campaign((int)$rawId);
        if ($campaign === null) {
            MobileApi::fail(404, 'CAMPAIGN_NOT_FOUND', 'Campaña no encontrada.');
        }
        $assignments = $this->svc->activeAssignments((int)$campaign['id'], MobileContext::userId());
        if (!$assignments) {
            MobileApi::fail(403, 'CAMPAIGN_NOT_ASSIGNED', 'La campaña no está asignada a su usuario.');
        }
        if ($campaign['status'] !== 'OPEN') {
            MobileApi::fail(409, 'CAMPAIGN_CLOSED', 'La campaña está cerrada.');
        }
        return [$campaign, $assignments];
    }

    /** GET /api/mobile/campaigns/{id}/download?page=1&per_page=200 · bienes autorizados (paginado) + catálogos (página 1) */
    public function download(array $params)
    {
        [$campaign, $assignments] = $this->authorizedCampaign((string)($params['id'] ?? ''));
        $page = $_GET['page'] ?? '1';
        $perPage = $_GET['per_page'] ?? (string)self::PER_PAGE_DEFAULT;
        if (!ctype_digit((string)$page) || (int)$page < 1 || !ctype_digit((string)$perPage) || (int)$perPage < 1 || (int)$perPage > self::PER_PAGE_MAX) {
            MobileApi::fail(422, 'PAGINATION_INVALID', 'Parámetros de paginación no válidos (page ≥ 1; per_page entre 1 y ' . self::PER_PAGE_MAX . ').');
        }
        $page = (int)$page;
        $perPage = (int)$perPage;
        $total = $this->svc->countScoped((int)$campaign['id'], $assignments);
        $pages = max(1, (int)ceil($total / $perPage));
        if ($page > $pages) {
            MobileApi::fail(422, 'PAGE_OUT_OF_RANGE', "La página {$page} no existe (hay {$pages}).");
        }
        $assets = $this->svc->scopedAssets((int)$campaign['id'], $assignments, $perPage, ($page - 1) * $perPage);
        $version = $this->svc->dataVersion((int)$campaign['id'], $assignments);

        $data = [
            'campaign' => $this->presentCampaign($campaign, $assignments),
            'data_version' => $version,
            'generated_at' => MobileApi::iso(MobileApi::now()),
            'pagination' => ['page' => $page, 'per_page' => $perPage, 'total' => $total, 'pages' => $pages],
            'assets' => $assets,
        ];
        if ($page === 1) {
            $data['catalogs'] = MobileCatalogs::all();
            MobileApi::audit(MobileContext::userId(), 'MOBILE_CAMPAIGN_DOWNLOAD', 'inventory_campaigns', (int)$campaign['id'],
                ['device_id' => (int)MobileContext::$device['id'], 'bienes' => $total, 'version' => $version]);
        }
        MobileApi::ok($data);
    }

    /** GET /api/mobile/campaigns/{id}/assets/{assetId} · un bien, sólo si está dentro del alcance del usuario */
    public function asset(array $params)
    {
        [$campaign, $assignments] = $this->authorizedCampaign((string)($params['id'] ?? ''));
        $rawAsset = (string)($params['assetId'] ?? '');
        if (!ctype_digit($rawAsset)) {
            MobileApi::fail(404, 'ASSET_NOT_FOUND', 'Bien no encontrado.');
        }
        $asset = $this->svc->scopedAsset((int)$campaign['id'], $assignments, (int)$rawAsset);
        if ($asset === null) {
            // Misma respuesta si el bien es de otro responsable, está dado de baja o no existe: no se revela nada de él
            MobileApi::fail(403, 'ASSET_OUT_OF_SCOPE', 'El bien no está dentro del alcance asignado en esta campaña.');
        }
        MobileApi::ok(['asset' => $asset, 'data_version' => $this->svc->dataVersion((int)$campaign['id'], $assignments)]);
    }

    /**
     * GET /api/mobile/campaigns/{id}/lookup?code= · Fase 3: qué es un código escaneado que no está en los datos
     * descargados. Nunca crea nada. Estados: IN_SCOPE (con el bien: falta descargar de nuevo) u OUT_OF_SCOPE (no está en
     * la asignación del usuario: bien de otro responsable, dado de baja o código inexistente; no se distingue).
     * Acepta también la URL antigua …/bienes/ficha/{id} de los QR anteriores (Asset::findByScan, igual que la web).
     */
    public function lookup(array $params)
    {
        [$campaign, $assignments] = $this->authorizedCampaign((string)($params['id'] ?? ''));
        $code = trim((string)($_GET['code'] ?? ''));
        if ($code === '' || mb_strlen($code) > 255) {
            MobileApi::fail(422, 'CODE_REQUIRED', 'Indique el código escaneado.');
        }
        $found = (new \App\Models\Asset())->findByScan($code);
        $asset = $found === null ? null : $this->svc->scopedAsset((int)$campaign['id'], $assignments, (int)$found['id']);
        if ($asset !== null) {
            MobileApi::ok(['status' => 'IN_SCOPE', 'code' => $found['custom_code'], 'asset' => $asset]);
        }
        // Fuera de su asignación: la MISMA respuesta para un bien de otro responsable, uno dado de baja o un código
        // inexistente, y sólo con el código que envió el cliente (ni siquiera el código real de una URL antigua)
        MobileApi::ok(['status' => 'OUT_OF_SCOPE', 'code' => $code]);
    }

    private function presentCampaign(array $c, array $assignments): array
    {
        return [
            'id' => (int)$c['id'],
            'year' => (int)$c['year'],
            'title' => $c['title'],
            'description' => $c['description'],
            'start_date' => $c['start_date'],
            'end_date' => $c['end_date'],
            'status' => $c['status'],
            'assignments' => array_map(fn($s) => [
                'id' => (int)$s['id'],
                'scope_type' => $s['scope_type'],
                'office' => $s['office_id'] !== null ? ['id' => (int)$s['office_id'], 'name' => $s['office_name']] : null,
                'location' => $s['location_id'] !== null ? ['id' => (int)$s['location_id'], 'name' => $s['location_name']] : null,
                'list_size' => $s['scope_type'] === 'LISTA' ? (int)$s['list_size'] : null,
            ], $assignments),
        ];
    }
}
