<?php

namespace App\Controllers;

use App\Core\Controller;
use App\Models\InventoryCampaign;
use App\Services\CampaignAssignmentAdmin;

/**
 * Panel web de campañas de inventario: listado con indicadores y detalle (datos, avance de verificación, responsables,
 * asignación exclusiva de bienes e historial). Crear, editar y cerrar reutilizan los endpoints existentes de
 * InventoryController (/api/inventario/campana/*); la asignación usa CampaignAssignmentController.
 * Consultar: INVENTORY_VIEW. Gestionar: INVENTORY_CREATE (lo comprueba cada endpoint de escritura).
 * Sin las migraciones 014/015 (base real hoy) la campaña y su avance se consultan igual; la asignación se informa como
 * no habilitada.
 */
class CampaignController extends Controller
{
    /** GET /inventario/campanas */
    public function index()
    {
        $this->authorize('INVENTORY_VIEW');
        $this->render('inventories/campaigns', [
            'title' => 'Campañas de inventario',
            'assignmentsAvailable' => CampaignAssignmentAdmin::available(),
            'canManage' => $this->checkPermission('INVENTORY_CREATE'),
        ]);
    }

    /** GET /api/inventario/campanas · campañas con indicadores reales (avance de verificación y, si hay módulo, asignación) */
    public function ajaxList()
    {
        $this->authorize('INVENTORY_VIEW');
        $model = new InventoryCampaign();
        $admin = CampaignAssignmentAdmin::available() ? new CampaignAssignmentAdmin() : null;
        $rows = [];
        foreach ($model->getAllOrdered() as $c) {
            $stats = $model->getCampaignStats((int)$c['id']);
            $s = $admin?->summary((int)$c['id']);
            $rows[] = [
                'id' => (int)$c['id'], 'year' => (int)$c['year'], 'title' => $c['title'], 'description' => $c['description'],
                'start_date' => $c['start_date'], 'end_date' => $c['end_date'], 'status' => $c['status'],
                'closed_at' => $c['closed_at'], 'closed_by_name' => $c['closed_by_name'],
                'total' => $stats['total_assets'], 'verified' => $stats['verified_count'], 'progress_pct' => $stats['progress_pct'],
                'assigned' => $s['assigned'] ?? null, 'pending_assignment' => $s['pending'] ?? null,
                'responsibles' => $s === null ? null : count($s['by_user']),
            ];
        }
        $this->response->success('Campañas obtenidas', ['campaigns' => $rows, 'assignments_available' => $admin !== null]);
    }

    /** GET /inventario/campanas/{id} · detalle */
    public function show(array $params)
    {
        $this->authorize('INVENTORY_VIEW');
        $model = new InventoryCampaign();
        $campaigns = $model->getAllOrdered();
        $id = (int)($params['id'] ?? 0);
        if (!$id || !in_array($id, array_map('intval', array_column($campaigns, 'id')), true)) {
            $open = array_values(array_filter($campaigns, fn($c) => $c['status'] === 'OPEN'));
            $id = (int)(($open[0] ?? $campaigns[0] ?? ['id' => 0])['id']);
        }
        $available = CampaignAssignmentAdmin::available();
        $admin = $available ? new CampaignAssignmentAdmin() : null;
        $focusAssign = ($params['focus'] ?? '') === 'assign';
        $this->render('inventories/assignments', [
            'title' => $focusAssign ? 'Asignar bienes' : 'Detalle de campaña',
            'focusAssign' => $focusAssign,
            'schemaState' => $available ? null : \App\Services\Mobile\MobileSchema::state(),
            'available' => $available,
            'campaigns' => $campaigns,
            'campaignId' => $id,
            'campaign' => $id ? $model->find($id) : null,
            'stats' => $id ? $model->getCampaignStats($id) : null,
            'summary' => $id && $admin ? $admin->summary($id) : null,
            'users' => $admin ? $admin->eligibleUsers() : [],
            'offices' => $admin ? $admin->offices() : [],
            'locations' => $admin ? $admin->locations() : [],
        ]);
    }

    /** GET /api/inventario/campanas/{id}/resumen · datos de la campaña + avance + asignación (para refrescar sin recargar) */
    public function ajaxSummary(array $params)
    {
        $this->authorize('INVENTORY_VIEW');
        $id = (int)($params['id'] ?? 0);
        $model = new InventoryCampaign();
        $campaign = $model->find($id);
        if (!$campaign) {
            $this->response->error('La campaña no existe.', 404);
            return;
        }
        $admin = CampaignAssignmentAdmin::available() ? new CampaignAssignmentAdmin() : null;
        $this->response->success('Resumen obtenido', [
            'campaign' => $campaign,
            'stats' => $model->getCampaignStats($id),
            'summary' => $admin?->summary($id),
        ]);
    }
}
