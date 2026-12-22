<?php

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Session;
use App\Services\AssignmentError;
use App\Services\CampaignAssignmentAdmin;

/**
 * INVENT Mobile · Asignación exclusiva de bienes por campaña (pantalla web «Asignaciones», dentro de Inventario).
 * INVENTORY_VIEW consulta (panel, búsqueda, bienes de un responsable); INVENTORY_CREATE (el mismo permiso que crea y
 * cierra campañas) revisa, asigna, retira, reasigna y revoca. Si las migraciones 014/015 no están aplicadas, la
 * pantalla lo informa y las acciones responden 503. La asignación sólo restringe la app móvil: no cambia el acceso web.
 */
class CampaignAssignmentController extends Controller
{
    private function admin(): CampaignAssignmentAdmin
    {
        if (!CampaignAssignmentAdmin::available()) {
            $this->response->error('El módulo de asignaciones no está habilitado en este servidor (faltan las migraciones 014 y 015).', 503);
        }
        return new CampaignAssignmentAdmin();
    }

    /** GET /inventario/asignaciones?campaign_id= · es el detalle de la campaña (un solo módulo: CampaignController::show) */
    public function index()
    {
        // Misma pantalla que el detalle de la campaña, abierta directamente en el formulario de asignación
        (new CampaignController($this->request, $this->response))->show(['id' => (int)$this->request->input('campaign_id', 0), 'focus' => 'assign']);
    }

    /** GET /api/inventario/asignaciones/historial?campaign_id= · asignaciones activas y revocadas, con autores y motivos */
    public function ajaxHistory()
    {
        $this->authorize('INVENTORY_VIEW');
        $this->run(fn(CampaignAssignmentAdmin $a) => ['Historial obtenido', ['assignments' => $a->listForCampaign($this->campaign()),
            'scopes' => CampaignAssignmentAdmin::SCOPES]]);
    }

    /** POST /api/inventario/asignaciones/responsables · agrega uno o varios responsables (user_ids[]) */
    public function ajaxAddResponsibles()
    {
        $this->authorize('INVENTORY_CREATE');
        $this->run(function (CampaignAssignmentAdmin $a) {
            $raw = $this->request->input('user_ids', []);
            $r = $a->addResponsibles($this->campaign(), is_array($raw) ? $raw : explode(',', (string)$raw), $this->actor());
            return [count($r['added']) . ' responsable(s) agregado(s).' . ($r['already'] ? ' ' . count($r['already']) . ' ya lo eran.' : ''), $r];
        });
    }

    /** POST /api/inventario/asignaciones/quitar-responsable · revoca todas sus asignaciones activas (motivo obligatorio) */
    public function ajaxRemoveResponsible()
    {
        $this->authorize('INVENTORY_CREATE');
        $this->run(function (CampaignAssignmentAdmin $a) {
            $r = $a->removeResponsible($this->campaign(), (int)$this->request->input('user_id', 0), (string)$this->request->input('reason', ''), $this->actor());
            return ['Responsable retirado: sus bienes quedan pendientes de asignar.', $r];
        });
    }

    /** GET /api/inventario/asignaciones/detalle/{id} */
    public function ajaxDetail(array $params)
    {
        $this->authorize('INVENTORY_VIEW');
        $row = $this->admin()->find((int)$params['id']);
        if (!$row) {
            $this->response->error('La asignación no existe.', 404);
            return;
        }
        $this->response->success('Detalle obtenido', $row);
    }

    /** GET /api/inventario/asignaciones/resumen?campaign_id= · panel con datos reales */
    public function ajaxSummary()
    {
        $this->authorize('INVENTORY_VIEW');
        $this->run(fn(CampaignAssignmentAdmin $a) => ['Resumen obtenido', $a->summary($this->campaign())]);
    }

    /** GET /api/inventario/asignaciones/bienes?campaign_id=&offices[]=&location=&q=&state= · búsqueda para seleccionar */
    public function ajaxSearch()
    {
        $this->authorize('INVENTORY_VIEW');
        $offices = $this->request->input('offices', []);
        $this->run(fn(CampaignAssignmentAdmin $a) => ['Búsqueda realizada', $a->searchAssets($this->campaign(), [
            'offices' => is_array($offices) ? $offices : array_filter(explode(',', (string)$offices), 'strlen'),
            'location' => (string)$this->request->input('location', ''),
            'q' => (string)$this->request->input('q', ''),
            'state' => (string)$this->request->input('state', 'all'),
        ])]);
    }

    /** GET /api/inventario/asignaciones/responsable?campaign_id=&user_id= · bienes que tiene hoy un responsable */
    public function ajaxUserAssets()
    {
        $this->authorize('INVENTORY_VIEW');
        $this->run(fn(CampaignAssignmentAdmin $a) => ['Bienes del responsable', ['assets' => $a->userAssets($this->campaign(), (int)$this->request->input('user_id', 0))]]);
    }

    /** POST /api/inventario/asignaciones/revisar · situación de cada bien seleccionado ANTES de guardar */
    public function ajaxPreview()
    {
        $this->authorize('INVENTORY_CREATE');
        $this->run(fn(CampaignAssignmentAdmin $a) => ['Revisión de la selección', $a->preview($this->campaign(), (int)$this->request->input('user_id', 0), $this->assetIds())]);
    }

    /** POST /api/inventario/asignaciones/asignar */
    public function ajaxAssign()
    {
        $this->authorize('INVENTORY_CREATE');
        $this->run(function (CampaignAssignmentAdmin $a) {
            $r = $a->assign($this->campaign(), (int)$this->request->input('user_id', 0), $this->assetIds(), (string)$this->request->input('notes', ''), $this->actor());
            return ["{$r['added']} bien(es) asignado(s)." . ($r['already'] ? " {$r['already']} ya eran del responsable." : ''), $r];
        });
    }

    /** POST /api/inventario/asignaciones/retirar */
    public function ajaxWithdraw()
    {
        $this->authorize('INVENTORY_CREATE');
        $this->run(function (CampaignAssignmentAdmin $a) {
            $r = $a->withdraw($this->campaign(), (int)$this->request->input('user_id', 0), $this->assetIds(), (string)$this->request->input('reason', ''), $this->actor());
            return [count($r['codes']) . ' bien(es) retirado(s): quedan pendientes de asignar.', $r];
        });
    }

    /** POST /api/inventario/asignaciones/reasignar */
    public function ajaxReassign()
    {
        $this->authorize('INVENTORY_CREATE');
        $this->run(function (CampaignAssignmentAdmin $a) {
            $r = $a->reassign($this->campaign(), (int)$this->request->input('user_id', 0), $this->assetIds(),
                (int)$this->request->input('to_user_id', 0), (string)$this->request->input('reason', ''), $this->actor());
            return ["{$r['moved']} bien(es) reasignado(s).", $r];
        });
    }

    /** POST /api/inventario/asignaciones/revocar/{id} */
    public function ajaxRevoke(array $params)
    {
        $this->authorize('INVENTORY_CREATE');
        $this->run(function (CampaignAssignmentAdmin $a) use ($params) {
            $a->revoke((int)$params['id'], (string)$this->request->input('reason', ''), $this->actor());
            return ['Asignación revocada.', []];
        });
    }

    private function campaign(): int
    {
        return (int)$this->request->input('campaign_id', 0);
    }

    /** asset_ids[] o asset_ids «1,2,3» */
    private function assetIds(): array
    {
        $raw = $this->request->input('asset_ids', []);
        return is_array($raw) ? $raw : preg_split('/[\s,]+/', (string)$raw, -1, PREG_SPLIT_NO_EMPTY);
    }

    private function actor(): int
    {
        return (int)Session::get('user_id');
    }

    private function run(callable $fn): void
    {
        $admin = $this->admin();
        try {
            [$message, $data] = $fn($admin);
            $this->response->success($message, $data);
        } catch (AssignmentError $e) {
            if ($e->data) {
                $this->response->json(['success' => false, 'message' => $e->getMessage(), 'data' => $e->data], $e->status);
                return;
            }
            $this->response->error($e->getMessage(), $e->status);
        } catch (\Throwable $e) {
            error_log('CampaignAssignmentController: ' . $e->getMessage());
            $this->response->error('No se pudo completar la operación de asignación.', 500);
        }
    }
}
