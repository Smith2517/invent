<?php

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Session;
use App\Models\FundingSource;

class FundingSourceController extends Controller
{
    private FundingSource $fundingSourceModel;

    public function __construct($request, $response)
    {
        parent::__construct($request, $response);
        $this->fundingSourceModel = new FundingSource();
    }

    /**
     * Vista principal del CRUD de Fuentes de Financiamiento
     */
    public function index()
    {
        $this->authorize('CATALOG_VIEW');

        $sources = $this->fundingSourceModel->all();

        $this->render('funding_sources/index', [
            'title' => 'Fuentes de Financiamiento',
            'sources' => $sources
        ]);
    }

    /**
     * API AJAX: Detalle de una fuente de financiamiento
     */
    public function ajaxDetail(array $params)
    {
        $this->authorize('CATALOG_VIEW');
        $id = (int)$params['id'];

        $source = $this->fundingSourceModel->find($id);

        if (!$source) {
            $this->response->error("La fuente de financiamiento no existe.", 404);
            return;
        }

        $this->response->success("Detalle obtenido correctamente.", $source);
    }

    /**
     * API AJAX: Guardar nueva fuente de financiamiento
     */
    public function ajaxSave()
    {
        $this->authorize('CATALOG_EDIT');

        $code = trim($this->request->input('code', ''));
        $name = trim($this->request->input('name', ''));
        $sourceType = trim($this->request->input('source_type', ''));
        $status = (int)$this->request->input('status', 1);

        if (empty($code) || empty($name)) {
            $this->response->error("Complete todos los campos obligatorios (Código y Nombre).");
            return;
        }

        // Validar código único en registros activos
        $conflict = $this->fundingSourceModel->uniqueConflict(['code' => $code]);
        if ($conflict !== null) {
            $this->response->error($conflict === 'deleted'
                ? "El código de fuente de financiamiento ingresado ya existió y fue dado de baja; no puede reutilizarse."
                : "El código de la fuente de financiamiento ya se encuentra registrado.");
            return;
        }

        $record = [
            'code' => $code,
            'name' => $name,
            'source_type' => $sourceType,
            'status' => $status
        ];
        // Fase 2: longitudes según el esquema y estado 0/1 (evita truncamientos y valores fuera de rango)
        if (($invalid = $this->validateCatalogData('funding_sources', $record)) !== null) {
            $this->response->error($invalid, 422);
            return;
        }
        $sourceId = $this->fundingSourceModel->create($record);

        if ($sourceId > 0) {
            $this->response->success("Fuente de financiamiento registrada correctamente.");
        } else {
            $this->response->error("No se pudo registrar la fuente de financiamiento.");
        }
    }

    /**
     * API AJAX: Actualizar fuente de financiamiento existente
     */
    public function ajaxUpdate(array $params)
    {
        $this->authorize('CATALOG_EDIT');
        $id = (int)$params['id'];

        $source = $this->fundingSourceModel->find($id);
        if (!$source) {
            $this->response->error("La fuente de financiamiento no existe.", 404);
            return;
        }

        $code = trim($this->request->input('code', ''));
        $name = trim($this->request->input('name', ''));
        $sourceType = trim($this->request->input('source_type', ''));
        $status = (int)$this->request->input('status', 1);

        if (empty($code) || empty($name)) {
            $this->response->error("Complete todos los campos obligatorios (Código y Nombre).");
            return;
        }

        // Validar código único excluyendo al actual
        $conflict = $this->fundingSourceModel->uniqueConflict(['code' => $code], $id);
        if ($conflict !== null) {
            $this->response->error($conflict === 'deleted'
                ? "El código de fuente de financiamiento ingresado ya existió y fue dado de baja; no puede reutilizarse."
                : "El código de la fuente de financiamiento ya está registrado por otra fuente.");
            return;
        }

        $record = [
            'code' => $code,
            'name' => $name,
            'source_type' => $sourceType,
            'status' => $status
        ];
        // Fase 2: longitudes según el esquema y estado 0/1 (evita truncamientos y valores fuera de rango)
        if (($invalid = $this->validateCatalogData('funding_sources', $record)) !== null) {
            $this->response->error($invalid, 422);
            return;
        }
        $updated = $this->fundingSourceModel->update($id, $record);

        if ($updated) {
            $this->response->success("Fuente de financiamiento actualizada correctamente.");
        } else {
            $this->response->error("No se detectaron cambios o no se pudo actualizar.");
        }
    }

    /**
     * API AJAX: Eliminar fuente de financiamiento (Baja lógica con validación de dependencias)
     */
    public function ajaxDelete(array $params)
    {
        $this->authorize('CATALOG_EDIT');
        $id = (int)$params['id'];

        $source = $this->fundingSourceModel->find($id);
        if (!$source) {
            $this->response->error("La fuente de financiamiento no existe.", 404);
            return;
        }

        // Validar si tiene bienes patrimoniales asignados activos
        $db = \App\Core\Database::getConnection();
        $stmt = $db->prepare("SELECT COUNT(*) FROM `assets` WHERE `funding_source_id` = :id AND `operational_status` IN ('ACTIVO', 'ARCHIVADO')");
        $stmt->execute(['id' => $id]);
        if ($stmt->fetchColumn() > 0) {
            $this->response->error("No se puede eliminar la fuente de financiamiento porque tiene bienes patrimoniales asociados activos.");
            return;
        }

        if ($this->fundingSourceModel->delete($id)) {
            $this->response->success("Fuente de financiamiento eliminada correctamente.");
        } else {
            $this->response->error("No se pudo eliminar la fuente de financiamiento.");
        }
    }
}
