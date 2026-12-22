<?php

namespace App\Controllers;

use App\Core\Controller;
use App\Models\DischargeReason;
use App\Core\Database;

class DischargeReasonController extends Controller
{
    private DischargeReason $reasonModel;

    public function __construct($request, $response)
    {
        parent::__construct($request, $response);
        $this->reasonModel = new DischargeReason();
    }

    /**
     * Vista principal del CRUD de Causales de Baja
     */
    public function index()
    {
        $this->authorize('CATALOG_VIEW');

        $reasons = $this->reasonModel->all();

        $this->render('discharge_reasons/index', [
            'title' => 'Causales de Baja',
            'reasons' => $reasons
        ]);
    }

    /**
     * API AJAX: Detalle de una causal de baja
     */
    public function ajaxDetail(array $params)
    {
        $this->authorize('CATALOG_VIEW');
        $id = (int)$params['id'];

        $item = $this->reasonModel->find($id);

        if (!$item) {
            $this->response->error("La causal de baja no existe.", 404);
            return;
        }

        $this->response->success("Detalle obtenido", $item);
    }

    /**
     * API AJAX: Guardar nueva causal de baja
     */
    public function ajaxSave()
    {
        $this->authorize('CATALOG_EDIT');

        $code = strtoupper(trim($this->request->input('code', '')));
        $name = strtoupper(trim($this->request->input('name', '')));
        $correlative = trim($this->request->input('correlative', ''));
        $status = (int)$this->request->input('status', 1);

        if (empty($code) || empty($name)) {
            $this->response->error("Complete los campos obligatorios: Código y Descripción del motivo.");
            return;
        }

        // Validar duplicado
        $conflict = $this->reasonModel->uniqueConflict(['code' => $code]);
        if ($conflict !== null) {
            $this->response->error($conflict === 'deleted'
                ? "El código de causal ingresado ya existió y fue dado de baja; no puede reutilizarse."
                : "El código de causal de baja ya se encuentra registrado.");
            return;
        }

        $record = [
            'code' => $code,
            'name' => $name,
            'correlative' => $correlative ?: null,
            'status' => $status
        ];
        // Fase 2: longitudes según el esquema y estado 0/1 (evita truncamientos y valores fuera de rango)
        if (($invalid = $this->validateCatalogData('discharge_reasons', $record)) !== null) {
            $this->response->error($invalid, 422);
            return;
        }
        $id = $this->reasonModel->create($record);

        if ($id > 0) {
            $this->response->success("Causal de baja registrada correctamente.");
        } else {
            $this->response->error("No se pudo registrar la causal de baja.");
        }
    }

    /**
     * API AJAX: Actualizar causal de baja existente
     */
    public function ajaxUpdate(array $params)
    {
        $this->authorize('CATALOG_EDIT');
        $id = (int)$params['id'];

        $item = $this->reasonModel->find($id);
        if (!$item) {
            $this->response->error("La causal de baja no existe.", 404);
            return;
        }

        $code = strtoupper(trim($this->request->input('code', '')));
        $name = strtoupper(trim($this->request->input('name', '')));
        $correlative = trim($this->request->input('correlative', ''));
        $status = (int)$this->request->input('status', 1);

        if (empty($code) || empty($name)) {
            $this->response->error("Complete los campos obligatorios: Código y Descripción del motivo.");
            return;
        }

        // Validar duplicado
        $conflict = $this->reasonModel->uniqueConflict(['code' => $code], $id);
        if ($conflict !== null) {
            $this->response->error($conflict === 'deleted'
                ? "El código de causal ingresado ya existió y fue dado de baja; no puede reutilizarse."
                : "El código ya está asignado a otra causal de baja.");
            return;
        }

        $record = [
            'code' => $code,
            'name' => $name,
            'correlative' => $correlative ?: null,
            'status' => $status
        ];
        // Fase 2: longitudes según el esquema y estado 0/1 (evita truncamientos y valores fuera de rango)
        if (($invalid = $this->validateCatalogData('discharge_reasons', $record)) !== null) {
            $this->response->error($invalid, 422);
            return;
        }
        $updated = $this->reasonModel->update($id, $record);

        if ($updated) {
            $this->response->success("Causal de baja actualizada correctamente.");
        } else {
            $this->response->error("No se realizaron modificaciones o hubo un error.");
        }
    }

    /**
     * API AJAX: Eliminar lógicamente una causal de baja
     */
    public function ajaxDelete(array $params)
    {
        $this->authorize('CATALOG_DELETE');
        $id = (int)$params['id'];

        $item = $this->reasonModel->find($id);
        if (!$item) {
            $this->response->error("La causal de baja no existe.", 404);
            return;
        }

        // Verificar si está en uso en bienes
        $db = Database::getConnection();
        // Migración 009: también es el motivo de archivamiento (assets.archive_reason_id)
        $stmt = $db->prepare("SELECT COUNT(*) FROM `assets` WHERE `discharge_reason` = :code OR `archive_reason_id` = :id");
        $stmt->execute(['code' => $item['code'], 'id' => $id]);
        if ($stmt->fetchColumn() > 0) {
            $this->response->error("No se puede eliminar la causal porque se encuentra asignada a bienes dados de baja o archivados.");
            return;
        }

        if ($this->reasonModel->delete($id)) {
            $this->response->success("Causal de baja eliminada correctamente.");
        } else {
            $this->response->error("No se pudo eliminar el registro.");
        }
    }

    /**
     * API AJAX: Búsqueda rápida para el selector modal de Bienes
     */
    public function ajaxLookup()
    {
        $this->authorize('ASSET_VIEW');
        $term = trim($this->request->input('term', ''));
        $data = $this->reasonModel->search($term, 50);
        $this->response->json(['success' => true, 'data' => $data]);
    }
}
