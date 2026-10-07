<?php

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Session;
use App\Models\Location;

class LocationController extends Controller
{
    private Location $locationModel;

    public function __construct($request, $response)
    {
        parent::__construct($request, $response);
        $this->locationModel = new Location();
    }

    /**
     * Vista principal del CRUD de Locales / Sedes
     */
    public function index()
    {
        $this->authorize('CATALOG_VIEW');

        // Fase 8: con el nombre de la oficina relacionada (opcional)
        $locations = \App\Core\Database::getConnection()->query("SELECT l.*, o.name AS office_name FROM `locations` l LEFT JOIN `offices` o ON o.id = l.office_id WHERE l.deleted_at IS NULL ORDER BY l.name")->fetchAll();

        $this->render('locations/index', [
            'title' => 'Ubicaciones Físicas',
            'locations' => $locations,
            'offices' => (new \App\Models\Office())->all(),
        ]);
    }

    /**
     * API AJAX: Detalle de un local / sede
     */
    public function ajaxDetail(array $params)
    {
        $this->authorize('CATALOG_VIEW');
        $id = (int)$params['id'];

        $location = $this->locationModel->find($id);

        if (!$location) {
            $this->response->error("El local / sede no existe.", 404);
            return;
        }

        $this->response->success("Detalle obtenido correctamente.", $location);
    }

    /**
     * API AJAX: Guardar nuevo local / sede
     */
    public function ajaxSave()
    {
        $this->authorize('CATALOG_EDIT');

        $code = trim($this->request->input('code', ''));
        $name = trim($this->request->input('name', ''));
        $address = trim($this->request->input('address', ''));
        $status = (int)$this->request->input('status', 1);
        // Fase 8: descripción y oficina relacionada (opcionales)
        $description = trim((string)$this->request->input('description', ''));
        $officeId = (int)$this->request->input('office_id', 0);
        if ($officeId > 0 && ($e = \App\Core\Validator::reference('offices', $officeId, 'oficina', true, $location['office_id'] ?? null)) !== null) {
            $this->response->error($e, 422);
            return;
        }

        if (empty($code) || empty($name)) {
            $this->response->error("Complete todos los campos obligatorios (Código y Nombre).");
            return;
        }

        // Validar código de local único en registros activos
        $conflict = $this->locationModel->uniqueConflict(['code' => $code]);
        if ($conflict !== null) {
            $this->response->error($conflict === 'deleted'
                ? "El código de local ingresado ya existió y fue dado de baja; no puede reutilizarse."
                : "El código del local ya se encuentra registrado.");
            return;
        }

        $record = [
            'code' => $code,
            'name' => $name,
            'address' => !empty($address) ? $address : null,
            'description' => $description !== '' ? $description : null,
            'office_id' => $officeId > 0 ? $officeId : null,
            'status' => $status
        ];
        // Fase 2: longitudes según el esquema y estado 0/1 (evita truncamientos y valores fuera de rango)
        if (($invalid = $this->validateCatalogData('locations', $record)) !== null) {
            $this->response->error($invalid, 422);
            return;
        }
        $locationId = $this->locationModel->create($record);

        if ($locationId > 0) {
            $this->response->success("Local / Sede registrado correctamente.");
        } else {
            $this->response->error("No se pudo registrar el local.");
        }
    }

    /**
     * API AJAX: Actualizar local / sede existente
     */
    public function ajaxUpdate(array $params)
    {
        $this->authorize('CATALOG_EDIT');
        $id = (int)$params['id'];

        $location = $this->locationModel->find($id);
        if (!$location) {
            $this->response->error("El local / sede no existe.", 404);
            return;
        }

        $code = trim($this->request->input('code', ''));
        $name = trim($this->request->input('name', ''));
        $address = trim($this->request->input('address', ''));
        $status = (int)$this->request->input('status', 1);
        // Fase 8: descripción y oficina relacionada (opcionales)
        $description = trim((string)$this->request->input('description', ''));
        $officeId = (int)$this->request->input('office_id', 0);
        if ($officeId > 0 && ($e = \App\Core\Validator::reference('offices', $officeId, 'oficina', true, $location['office_id'] ?? null)) !== null) {
            $this->response->error($e, 422);
            return;
        }

        if (empty($code) || empty($name)) {
            $this->response->error("Complete todos los campos obligatorios (Código y Nombre).");
            return;
        }

        // Validar código de local único excluyendo al actual
        $conflict = $this->locationModel->uniqueConflict(['code' => $code], $id);
        if ($conflict !== null) {
            $this->response->error($conflict === 'deleted'
                ? "El código de local ingresado ya existió y fue dado de baja; no puede reutilizarse."
                : "El código del local ya está registrado por otro local.");
            return;
        }

        $record = [
            'code' => $code,
            'name' => $name,
            'address' => !empty($address) ? $address : null,
            'description' => $description !== '' ? $description : null,
            'office_id' => $officeId > 0 ? $officeId : null,
            'status' => $status
        ];
        // Fase 2: longitudes según el esquema y estado 0/1 (evita truncamientos y valores fuera de rango)
        if (($invalid = $this->validateCatalogData('locations', $record)) !== null) {
            $this->response->error($invalid, 422);
            return;
        }
        $updated = $this->locationModel->update($id, $record);

        if ($updated) {
            $this->response->success("Local / Sede actualizado correctamente.");
        } else {
            $this->response->error("No se detectaron cambios o no se pudo actualizar.");
        }
    }

    /**
     * API AJAX: Eliminar local / sede (Baja lógica con validación de dependencias)
     */
    public function ajaxDelete(array $params)
    {
        $this->authorize('CATALOG_EDIT');
        $id = (int)$params['id'];

        $location = $this->locationModel->find($id);
        if (!$location) {
            $this->response->error("El local / sede no existe.", 404);
            return;
        }

        // Validar si tiene bienes patrimoniales asignados activos
        $db = \App\Core\Database::getConnection();
        $stmt = $db->prepare("SELECT COUNT(*) FROM `assets` WHERE `location_id` = :id AND `operational_status` IN ('ACTIVO', 'ARCHIVADO')");
        $stmt->execute(['id' => $id]);
        if ($stmt->fetchColumn() > 0) {
            $this->response->error("No se puede eliminar el local / sede porque tiene bienes patrimoniales asociados activos.");
            return;
        }

        if ($this->locationModel->delete($id)) {
            $this->response->success("Local / Sede eliminado correctamente.");
        } else {
            $this->response->error("No se pudo eliminar el local.");
        }
    }
}
