<?php

namespace App\Controllers;

use App\Core\Controller;
use App\Models\CostCenter;
use App\Core\Database;
use App\Core\Validator;

class CostCenterController extends Controller
{
    private CostCenter $costCenterModel;

    public function __construct($request, $response)
    {
        parent::__construct($request, $response);
        $this->costCenterModel = new CostCenter();
    }

    /**
     * Vista principal del CRUD de Centros de Costo
     */
    public function index()
    {
        $this->authorize('CATALOG_VIEW');

        $costCenters = $this->costCenterModel->all();

        $this->render('cost_centers/index', [
            'title' => 'Centros de Costo',
            'costCenters' => $costCenters
        ]);
    }

    /**
     * API AJAX: Detalle de un centro de costo
     */
    public function ajaxDetail(array $params)
    {
        $this->authorize('CATALOG_VIEW');
        $id = (int)$params['id'];

        $costCenter = $this->costCenterModel->find($id);

        if (!$costCenter) {
            $this->response->error("El centro de costo no existe.", 404);
            return;
        }

        $this->response->success("Detalle de centro de costo obtenido", $costCenter);
    }

    /**
     * API AJAX: Guardar nuevo centro de costo
     */
    public function ajaxSave()
    {
        $this->authorize('CATALOG_EDIT');

        $code = trim($this->request->input('code', ''));
        $name = trim($this->request->input('name', ''));
        $status = (int)$this->request->input('status', 1);
        $cost_type = trim($this->request->input('cost_type', ''));
        $level_cog = trim($this->request->input('level_cog', ''));
        $level_coe = trim($this->request->input('level_coe', ''));
        $level_ccp = trim($this->request->input('level_ccp', ''));
        $level_cca = trim($this->request->input('level_cca', ''));
        $debit_account = trim($this->request->input('debit_account', ''));
        $debit_account_desc = trim($this->request->input('debit_account_desc', ''));
        $credit_account = trim($this->request->input('credit_account', ''));
        $credit_account_desc = trim($this->request->input('credit_account_desc', ''));
        $sunass_class = trim($this->request->input('sunass_class', ''));
        $branch = trim($this->request->input('branch', ''));

        if (empty($code) || empty($name)) {
            $this->response->error("Complete los campos obligatorios: Código y Nombre/Descripción.");
            return;
        }
        // Fase 2: tipo de costo dentro de la lista cerrada I/D/R (valores existentes)
        if ($cost_type !== '' && ($err = Validator::inList($cost_type, Validator::COST_TYPES, 'tipo de costo')) !== null) {
            $this->response->error($err, 422);
            return;
        }

        // Validar unicidad de código
        $conflict = $this->costCenterModel->uniqueConflict(['code' => $code]);
        if ($conflict !== null) {
            $this->response->error($conflict === 'deleted'
                ? "El código de centro de costo ingresado ya existió y fue dado de baja; no puede reutilizarse."
                : "El código del centro de costo ya se encuentra registrado.");
            return;
        }

        $record = [
            'code' => $code,
            'name' => $name,
            'status' => $status,
            'cost_type' => $cost_type ?: null,
            'level_cog' => $level_cog ?: null,
            'level_coe' => $level_coe ?: null,
            'level_ccp' => $level_ccp ?: null,
            'level_cca' => $level_cca ?: null,
            'debit_account' => $debit_account ?: null,
            'debit_account_desc' => $debit_account_desc ?: null,
            'credit_account' => $credit_account ?: null,
            'credit_account_desc' => $credit_account_desc ?: null,
            'sunass_class' => $sunass_class ?: null,
            'branch' => $branch ?: null,
            'is_in_use' => 0
        ];
        // Fase 2: longitudes según el esquema y estado 0/1 (evita truncamientos y valores fuera de rango)
        if (($invalid = $this->validateCatalogData('cost_centers', $record)) !== null) {
            $this->response->error($invalid, 422);
            return;
        }
        $id = $this->costCenterModel->create($record);

        if ($id > 0) {
            $this->response->success("Centro de costo registrado correctamente.");
        } else {
            $this->response->error("No se pudo registrar el centro de costo.");
        }
    }

    /**
     * API AJAX: Actualizar centro de costo existente
     */
    public function ajaxUpdate(array $params)
    {
        $this->authorize('CATALOG_EDIT');
        $id = (int)$params['id'];

        $costCenter = $this->costCenterModel->find($id);
        if (!$costCenter) {
            $this->response->error("El centro de costo no existe.", 404);
            return;
        }

        $code = trim($this->request->input('code', ''));
        $name = trim($this->request->input('name', ''));
        $status = (int)$this->request->input('status', 1);
        $cost_type = trim($this->request->input('cost_type', ''));
        $level_cog = trim($this->request->input('level_cog', ''));
        $level_coe = trim($this->request->input('level_coe', ''));
        $level_ccp = trim($this->request->input('level_ccp', ''));
        $level_cca = trim($this->request->input('level_cca', ''));
        $debit_account = trim($this->request->input('debit_account', ''));
        $debit_account_desc = trim($this->request->input('debit_account_desc', ''));
        $credit_account = trim($this->request->input('credit_account', ''));
        $credit_account_desc = trim($this->request->input('credit_account_desc', ''));
        $sunass_class = trim($this->request->input('sunass_class', ''));
        $branch = trim($this->request->input('branch', ''));

        if (empty($code) || empty($name)) {
            $this->response->error("Complete los campos obligatorios: Código y Nombre/Descripción.");
            return;
        }
        // Fase 2: tipo de costo dentro de la lista cerrada I/D/R (valores existentes)
        if ($cost_type !== '' && ($err = Validator::inList($cost_type, Validator::COST_TYPES, 'tipo de costo')) !== null) {
            $this->response->error($err, 422);
            return;
        }

        // Validar duplicado de código en otros registros
        $conflict = $this->costCenterModel->uniqueConflict(['code' => $code], $id);
        if ($conflict !== null) {
            $this->response->error($conflict === 'deleted'
                ? "El código de centro de costo ingresado ya existió y fue dado de baja; no puede reutilizarse."
                : "El código ya está asignado a otro centro de costo.");
            return;
        }

        $record = [
            'code' => $code,
            'name' => $name,
            'status' => $status,
            'cost_type' => $cost_type ?: null,
            'level_cog' => $level_cog ?: null,
            'level_coe' => $level_coe ?: null,
            'level_ccp' => $level_ccp ?: null,
            'level_cca' => $level_cca ?: null,
            'debit_account' => $debit_account ?: null,
            'debit_account_desc' => $debit_account_desc ?: null,
            'credit_account' => $credit_account ?: null,
            'credit_account_desc' => $credit_account_desc ?: null,
            'sunass_class' => $sunass_class ?: null,
            'branch' => $branch ?: null
        ];
        // Fase 2: longitudes según el esquema y estado 0/1 (evita truncamientos y valores fuera de rango)
        if (($invalid = $this->validateCatalogData('cost_centers', $record)) !== null) {
            $this->response->error($invalid, 422);
            return;
        }
        $updated = $this->costCenterModel->update($id, $record);

        if ($updated) {
            $this->response->success("Centro de costo actualizado correctamente.");
        } else {
            $this->response->error("No se realizaron modificaciones o hubo un error.");
        }
    }

    /**
     * API AJAX: Eliminar lógicamente un centro de costo
     */
    public function ajaxDelete(array $params)
    {
        $this->authorize('CATALOG_DELETE');
        $id = (int)$params['id'];

        $costCenter = $this->costCenterModel->find($id);
        if (!$costCenter) {
            $this->response->error("El centro de costo no existe.", 404);
            return;
        }

        // Verificar si está en uso en bienes
        $db = Database::getConnection();
        $stmt = $db->prepare("SELECT COUNT(*) FROM `assets` WHERE (`cost_center_code` = :code1 OR `depreciation_cost_center` = :code2) AND `operational_status` IN ('ACTIVO', 'ARCHIVADO')");
        $stmt->execute(['code1' => $costCenter['code'], 'code2' => $costCenter['code']]);
        if ($stmt->fetchColumn() > 0) {
            $this->response->error("No se puede eliminar el centro de costo porque está enlazado a bienes activos en el inventario.");
            return;
        }

        if ($this->costCenterModel->delete($id)) {
            $this->response->success("Centro de costo eliminado correctamente.");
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
        $data = $this->costCenterModel->search($term, 100);
        $this->response->json(['success' => true, 'data' => $data]);
    }
}
