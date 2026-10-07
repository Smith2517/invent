<?php

namespace App\Controllers;

use App\Core\Controller;
use App\Models\SunassClass;
use App\Core\Database;

class SunassClassController extends Controller
{
    private SunassClass $sunassModel;

    public function __construct($request, $response)
    {
        parent::__construct($request, $response);
        $this->sunassModel = new SunassClass();
    }

    /**
     * Vista principal del CRUD de Clases SUNASS
     */
    public function index()
    {
        $this->authorize('CATALOG_VIEW');

        $classes = $this->sunassModel->all();

        $this->render('sunass_classes/index', [
            'title' => 'Clases SUNASS',
            'classes' => $classes
        ]);
    }

    /**
     * API AJAX: Detalle de una clase SUNASS
     */
    public function ajaxDetail(array $params)
    {
        $this->authorize('CATALOG_VIEW');
        $id = (int)$params['id'];

        $item = $this->sunassModel->find($id);

        if (!$item) {
            $this->response->error("La clase SUNASS no existe.", 404);
            return;
        }

        $this->response->success("Detalle obtenido", $item);
    }

    /**
     * API AJAX: Guardar nueva clase SUNASS
     */
    public function ajaxSave()
    {
        $this->authorize('CATALOG_EDIT');

        $code = trim($this->request->input('code', ''));
        $name = trim($this->request->input('name', ''));
        $status = (int)$this->request->input('status', 1);

        if (empty($code) || empty($name)) {
            $this->response->error("Complete los campos obligatorios: Código y Denominación.");
            return;
        }

        // Validar duplicado
        $conflict = $this->sunassModel->uniqueConflict(['code' => $code]);
        if ($conflict !== null) {
            $this->response->error($conflict === 'deleted'
                ? "El código de clase SUNASS ingresado ya existió y fue dado de baja; no puede reutilizarse."
                : "El código de clase SUNASS ya se encuentra registrado.");
            return;
        }

        $record = [
            'code' => $code,
            'name' => $name,
            'status' => $status,
            'is_in_use' => 0
        ];
        // Fase 2: longitudes según el esquema y estado 0/1 (evita truncamientos y valores fuera de rango)
        if (($invalid = $this->validateCatalogData('sunass_classes', $record)) !== null) {
            $this->response->error($invalid, 422);
            return;
        }
        $id = $this->sunassModel->create($record);

        if ($id > 0) {
            $this->response->success("Clase SUNASS registrada correctamente.");
        } else {
            $this->response->error("No se pudo registrar la clase SUNASS.");
        }
    }

    /**
     * API AJAX: Actualizar clase SUNASS existente
     */
    public function ajaxUpdate(array $params)
    {
        $this->authorize('CATALOG_EDIT');
        $id = (int)$params['id'];

        $item = $this->sunassModel->find($id);
        if (!$item) {
            $this->response->error("La clase SUNASS no existe.", 404);
            return;
        }

        $code = trim($this->request->input('code', ''));
        $name = trim($this->request->input('name', ''));
        $status = (int)$this->request->input('status', 1);

        if (empty($code) || empty($name)) {
            $this->response->error("Complete los campos obligatorios: Código y Denominación.");
            return;
        }

        // Validar duplicado
        $conflict = $this->sunassModel->uniqueConflict(['code' => $code], $id);
        if ($conflict !== null) {
            $this->response->error($conflict === 'deleted'
                ? "El código de clase SUNASS ingresado ya existió y fue dado de baja; no puede reutilizarse."
                : "El código ya está asignado a otra clase SUNASS.");
            return;
        }

        $record = [
            'code' => $code,
            'name' => $name,
            'status' => $status
        ];
        // Fase 2: longitudes según el esquema y estado 0/1 (evita truncamientos y valores fuera de rango)
        if (($invalid = $this->validateCatalogData('sunass_classes', $record)) !== null) {
            $this->response->error($invalid, 422);
            return;
        }
        $updated = $this->sunassModel->update($id, $record);

        if ($updated) {
            $this->response->success("Clase SUNASS actualizada correctamente.");
        } else {
            $this->response->error("No se realizaron modificaciones o hubo un error.");
        }
    }

    /**
     * API AJAX: Eliminar lógicamente una clase SUNASS
     */
    public function ajaxDelete(array $params)
    {
        $this->authorize('CATALOG_DELETE');
        $id = (int)$params['id'];

        $item = $this->sunassModel->find($id);
        if (!$item) {
            $this->response->error("La clase SUNASS no existe.", 404);
            return;
        }

        // Verificar si está en uso en bienes
        $db = Database::getConnection();
        $stmt = $db->prepare("SELECT COUNT(*) FROM `assets` WHERE `sunass_class` = :code AND `operational_status` IN ('ACTIVO', 'ARCHIVADO')");
        $stmt->execute(['code' => $item['code']]);
        if ($stmt->fetchColumn() > 0) {
            $this->response->error("No se puede eliminar la clase SUNASS porque está enlazada a bienes en el inventario.");
            return;
        }

        if ($this->sunassModel->delete($id)) {
            $this->response->success("Clase SUNASS eliminada correctamente.");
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
        $data = $this->sunassModel->search($term, 50);
        $this->response->json(['success' => true, 'data' => $data]);
    }
}
