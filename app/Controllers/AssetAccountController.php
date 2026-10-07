<?php

namespace App\Controllers;

use App\Core\Controller;
use App\Models\AssetAccount;
use App\Core\Database;
use App\Core\Validator;

class AssetAccountController extends Controller
{
    private AssetAccount $accountModel;

    public function __construct($request, $response)
    {
        parent::__construct($request, $response);
        $this->accountModel = new AssetAccount();
    }

    /**
     * Vista principal del CRUD de Cuentas Contables (Plan Contable 10 a 97)
     */
    public function index()
    {
        $this->authorize('CATALOG_VIEW');

        $db = Database::getConnection();

        // Elemento seleccionado (por defecto '3' Activos Inmovilizados, o 'all')
        $selectedElement = trim($this->request->input('element', '3'));

        // Obtener resumen de conteo por elementos para las pestañas de filtro
        $elemStmt = $db->query("
            SELECT element, element_desc, count(*) as total 
            FROM `accounting_accounts` 
            WHERE `deleted_at` IS NULL 
            GROUP BY element, element_desc 
            ORDER BY element ASC
        ");
        $elementsSummary = $elemStmt->fetchAll();

        // Conteo total global
        $totalAccounts = $this->accountModel->countActive();

        $this->render('asset_accounts/index', [
            'title' => 'Plan Contable Institucional (Cuentas 10 a 97)',
            'elementsSummary' => $elementsSummary,
            'selectedElement' => $selectedElement,
            'totalAccounts' => $totalAccounts
        ]);
    }

    /**
     * API AJAX: Detalle de una cuenta contable
     */
    public function ajaxDetail(array $params)
    {
        $this->authorize('CATALOG_VIEW');
        $id = (int)$params['id'];

        $account = $this->accountModel->find($id);

        if (!$account) {
            $this->response->error("La cuenta contable no existe.", 404);
            return;
        }

        $this->response->success("Detalle de cuenta obtenido", $account);
    }

    /**
     * API AJAX: Guardar nueva cuenta contable
     */
    public function ajaxSave()
    {
        $this->authorize('CATALOG_EDIT');

        $code = trim($this->request->input('code', ''));
        $name = trim($this->request->input('name', ''));
        $element = trim($this->request->input('element', ''));
        $element_desc = trim($this->request->input('element_desc', ''));
        $level = (int)$this->request->input('level', 1);
        $parent_code = trim($this->request->input('parent_code', ''));
        $balance_type = trim($this->request->input('balance_type', 'D'));
        $account_type = trim($this->request->input('account_type', 'Movimiento'));
        $requires_cost_center = trim($this->request->input('requires_cost_center', 'No'));
        $status = (int)$this->request->input('status', 1);

        if (empty($code) || empty($name)) {
            $this->response->error("Complete los campos obligatorios: Código de Cuenta y Descripción.");
            return;
        }
        // Fase 2: listas cerradas (coinciden con los valores existentes en accounting_accounts)
        $err = Validator::first(
            Validator::inList($balance_type, Validator::BALANCE_TYPES, 'tipo de saldo'),
            Validator::inList($account_type, Validator::ACCOUNT_TYPES, 'tipo de cuenta'),
            Validator::inList($requires_cost_center, Validator::YES_NO, 'requiere centro de costo')
        );
        if ($err !== null) {
            $this->response->error($err, 422);
            return;
        }

        // Si no se proporcionó elemento, calcular del primer dígito
        if (empty($element)) {
            $element = substr($code, 0, 1);
        }

        // Validar duplicado de código
        $conflict = $this->accountModel->uniqueConflict(['code' => $code]);
        if ($conflict !== null) {
            $this->response->error($conflict === 'deleted'
                ? "El código de cuenta ingresado ya existió y fue dado de baja; no puede reutilizarse."
                : "El número de cuenta ya se encuentra registrado.");
            return;
        }

        $record = [
            'code' => $code,
            'name' => $name,
            'element' => $element,
            'element_desc' => $element_desc ?: null,
            'level' => $level,
            'parent_code' => $parent_code ?: null,
            'balance_type' => $balance_type,
            'account_type' => $account_type,
            'requires_cost_center' => $requires_cost_center,
            'is_active' => 1,
            'status' => $status
        ];
        // Fase 2: longitudes según el esquema y estado 0/1 (evita truncamientos y valores fuera de rango)
        if (($invalid = $this->validateCatalogData('accounting_accounts', $record)) !== null) {
            $this->response->error($invalid, 422);
            return;
        }
        $id = $this->accountModel->create($record);

        if ($id > 0) {
            $this->response->success("Cuenta contable registrada correctamente.");
        } else {
            $this->response->error("No se pudo registrar la cuenta contable.");
        }
    }

    /**
     * API AJAX: Actualizar cuenta existente
     */
    public function ajaxUpdate(array $params)
    {
        $this->authorize('CATALOG_EDIT');
        $id = (int)$params['id'];

        $account = $this->accountModel->find($id);
        if (!$account) {
            $this->response->error("La cuenta contable no existe.", 404);
            return;
        }

        $code = trim($this->request->input('code', ''));
        $name = trim($this->request->input('name', ''));
        $element = trim($this->request->input('element', ''));
        // Fase 2: el formulario no envía level ni element_desc; antes se sobrescribían con 1 / NULL en cada edición
        $element_desc = $this->request->input('element_desc') !== null ? trim($this->request->input('element_desc')) : (string)($account['element_desc'] ?? '');
        $level = $this->request->input('level') !== null ? (int)$this->request->input('level') : (int)$account['level'];
        $parent_code = trim($this->request->input('parent_code', ''));
        $balance_type = trim($this->request->input('balance_type', 'D'));
        $account_type = trim($this->request->input('account_type', 'Movimiento'));
        $requires_cost_center = trim($this->request->input('requires_cost_center', 'No'));
        $status = (int)$this->request->input('status', 1);

        if (empty($code) || empty($name)) {
            $this->response->error("Complete los campos obligatorios: Código de Cuenta y Descripción.");
            return;
        }
        // Fase 2: listas cerradas (coinciden con los valores existentes en accounting_accounts)
        $err = Validator::first(
            Validator::inList($balance_type, Validator::BALANCE_TYPES, 'tipo de saldo'),
            Validator::inList($account_type, Validator::ACCOUNT_TYPES, 'tipo de cuenta'),
            Validator::inList($requires_cost_center, Validator::YES_NO, 'requiere centro de costo')
        );
        if ($err !== null) {
            $this->response->error($err, 422);
            return;
        }

        // Validar duplicado en otros registros
        $conflict = $this->accountModel->uniqueConflict(['code' => $code], $id);
        if ($conflict !== null) {
            $this->response->error($conflict === 'deleted'
                ? "El código de cuenta ingresado ya existió y fue dado de baja; no puede reutilizarse."
                : "El número de cuenta ya está asignado a otro registro.");
            return;
        }

        $record = [
            'code' => $code,
            'name' => $name,
            'element' => $element ?: substr($code, 0, 1),
            'element_desc' => $element_desc ?: null,
            'level' => $level,
            'parent_code' => $parent_code ?: null,
            'balance_type' => $balance_type,
            'account_type' => $account_type,
            'requires_cost_center' => $requires_cost_center,
            'status' => $status
        ];
        // Fase 2: longitudes según el esquema y estado 0/1 (evita truncamientos y valores fuera de rango)
        if (($invalid = $this->validateCatalogData('accounting_accounts', $record)) !== null) {
            $this->response->error($invalid, 422);
            return;
        }
        $updated = $this->accountModel->update($id, $record);

        if ($updated) {
            $this->response->success("Cuenta contable actualizada correctamente.");
        } else {
            $this->response->error("No se realizaron modificaciones o hubo un error.");
        }
    }

    /**
     * API AJAX: Eliminar lógicamente una cuenta contable
     */
    public function ajaxDelete(array $params)
    {
        $this->authorize('CATALOG_DELETE');
        $id = (int)$params['id'];

        $account = $this->accountModel->find($id);
        if (!$account) {
            $this->response->error("La cuenta contable no existe.", 404);
            return;
        }

        // Verificar si está en uso en bienes
        $db = Database::getConnection();
        $stmt = $db->prepare("SELECT COUNT(*) FROM `assets` WHERE (`asset_account` = :code1 OR `depreciation_account_39` = :code2 OR `depreciation_account_68` = :code3) AND `operational_status` IN ('ACTIVO', 'ARCHIVADO')");
        $stmt->execute(['code1' => $account['code'], 'code2' => $account['code'], 'code3' => $account['code']]);
        if ($stmt->fetchColumn() > 0) {
            $this->response->error("No se puede eliminar la cuenta porque está enlazada a bienes en el inventario.");
            return;
        }

        if ($this->accountModel->delete($id)) {
            $this->response->success("Cuenta contable eliminada correctamente.");
        } else {
            $this->response->error("No se pudo eliminar el registro.");
        }
    }

    /**
     * API AJAX: Búsqueda rápida para el selector modal de Bienes (sobre las 13,991 cuentas)
     */
    public function ajaxLookup()
    {
        $this->authorize('ASSET_VIEW');
        $term = trim($this->request->input('term', ''));
        $data = $this->accountModel->search($term, 100);
        $this->response->json(['success' => true, 'data' => $data]);
    }

    /**
     * API AJAX: Endpoint para DataTables Server-Side Processing (Listado Principal)
     */
    public function ajaxDatatable()
    {
        $this->authorize('CATALOG_VIEW');

        $draw = (int)$this->request->input('draw', 1);
        $start = (int)$this->request->input('start', 0);
        $length = (int)$this->request->input('length', 25);
        if ($length > 100) $length = 100;
        if ($length < 1) $length = 10;

        $searchArray = $this->request->input('search', []);
        $searchValue = is_array($searchArray) ? trim($searchArray['value'] ?? '') : '';

        $element = trim($this->request->input('element', ''));

        $orderArray = $this->request->input('order', []);
        $colIndex = isset($orderArray[0]['column']) ? (int)$orderArray[0]['column'] : 0;
        $orderDir = isset($orderArray[0]['dir']) ? (string)$orderArray[0]['dir'] : 'asc';

        $columnMap = [
            0 => 'code',
            1 => 'name',
            2 => 'element',
            3 => 'account_type',
            4 => 'balance_type',
            5 => 'requires_cost_center',
            6 => 'status'
        ];
        $orderCol = $columnMap[$colIndex] ?? 'code';

        $result = $this->accountModel->getDatatable($start, $length, $searchValue, $element, $orderCol, $orderDir);

        $userPerms = \App\Core\Session::get('user_permissions') ?? [];
        $canEdit = in_array('CATALOG_EDIT', $userPerms);
        $canDelete = in_array('CATALOG_DELETE', $userPerms);

        $formattedData = [];
        foreach ($result['data'] as $acc) {
            $parentHtml = !empty($acc['parent_code']) 
                ? '<br><small class="text-muted"><i class="fa-solid fa-arrow-turn-up fa-rotate-90 me-1"></i>Padre: ' . htmlspecialchars($acc['parent_code']) . '</small>' 
                : '';

            $typeBadge = ($acc['account_type'] === 'Título')
                ? '<span class="badge bg-secondary-subtle text-secondary rounded-pill small">Título</span>'
                : '<span class="badge bg-primary-subtle text-primary rounded-pill small">' . htmlspecialchars($acc['account_type'] ?: 'Movimiento') . '</span>';

            $balanceBadge = ($acc['balance_type'] === 'D')
                ? '<span class="badge bg-success-subtle text-success font-monospace">D</span>'
                : '<span class="badge bg-warning-subtle text-warning-emphasis font-monospace">' . htmlspecialchars($acc['balance_type'] ?: 'H') . '</span>';

            $ccBadge = ($acc['requires_cost_center'] === 'Sí')
                ? '<span class="badge bg-info-subtle text-info border">Sí</span>'
                : '<span class="text-muted small">No</span>';

            $statusBadge = ($acc['status'] == 1)
                ? '<span class="badge py-1.5 px-2.5 rounded-pill fs-8 bg-success text-success bg-opacity-10">Activo</span>'
                : '<span class="badge py-1.5 px-2.5 rounded-pill fs-8 bg-danger text-danger bg-opacity-10">Inactivo</span>';

            $actions = '<div class="d-flex justify-content-center gap-1">';
            if ($canEdit) {
                $actions .= '<button type="button" class="btn btn-sm btn-light text-primary rounded-3 btn-edit-account" data-id="' . $acc['id'] . '" title="Editar"><i class="fa-solid fa-pen"></i></button>';
            }
            if ($canDelete) {
                $actions .= '<button type="button" class="btn btn-sm btn-light text-danger rounded-3 btn-delete-account" data-id="' . $acc['id'] . '" data-code="' . htmlspecialchars($acc['code']) . '" data-name="' . htmlspecialchars($acc['name']) . '" title="Eliminar"><i class="fa-solid fa-trash-can"></i></button>';
            }
            $actions .= '</div>';

            $formattedData[] = [
                'id' => $acc['id'],
                'code' => htmlspecialchars($acc['code']),
                'name' => htmlspecialchars($acc['name']),
                'name_formatted' => '<div class="fw-semibold text-dark">' . htmlspecialchars($acc['name']) . '</div>' . $parentHtml,
                'element' => htmlspecialchars($acc['element']),
                'element_badge' => '<span class="badge bg-light text-secondary border font-monospace">Elem ' . htmlspecialchars($acc['element']) . '</span>',
                'type_badge' => $typeBadge,
                'balance_badge' => $balanceBadge,
                'cc_badge' => $ccBadge,
                'status_badge' => $statusBadge,
                'actions' => $actions
            ];
        }

        $this->response->json([
            'draw' => $draw,
            'recordsTotal' => $result['recordsTotal'],
            'recordsFiltered' => $result['recordsFiltered'],
            'data' => $formattedData
        ]);
    }

    /**
     * API AJAX: Endpoint Server-Side para el Selector Modal Lookup en Bienes
     */
    public function ajaxLookupDatatable()
    {
        $this->authorize('ASSET_VIEW');

        $draw = (int)$this->request->input('draw', 1);
        $start = (int)$this->request->input('start', 0);
        $length = (int)$this->request->input('length', 15);
        if ($length > 100) $length = 100;
        if ($length < 1) $length = 15;

        $searchArray = $this->request->input('search', []);
        $searchValue = is_array($searchArray) ? trim($searchArray['value'] ?? '') : '';

        $result = $this->accountModel->getDatatable($start, $length, $searchValue, null, 'code', 'ASC');

        $formattedData = [];
        foreach ($result['data'] as $item) {
            $typeBadge = ($item['account_type'] === 'Título')
                ? '<span class="badge bg-secondary-subtle text-secondary rounded-pill small">Título</span>'
                : '<span class="badge bg-primary-subtle text-primary rounded-pill small">' . htmlspecialchars($item['account_type'] ?: 'Movimiento') . '</span>';

            $balanceBadge = ($item['balance_type'] === 'D')
                ? '<span class="badge bg-success-subtle text-success font-monospace">D</span>'
                : '<span class="badge bg-warning-subtle text-warning-emphasis font-monospace">' . htmlspecialchars($item['balance_type'] ?: 'H') . '</span>';

            $formattedData[] = [
                'code' => htmlspecialchars($item['code']),
                'name' => htmlspecialchars($item['name']),
                // §5.2: texto sin escapar para atributos data-* (se asignan con .attr(), que no interpreta HTML);
                // evita que la descripción escapada se copie al formulario y se acumulen entidades al guardar
                'raw_code' => $item['code'],
                'raw_name' => $item['name'],
                'element' => htmlspecialchars($item['element']),
                'account_type' => $typeBadge,
                'balance_type' => $balanceBadge,
                'action' => '<button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-2.5 btn-select-lookup"><i class="fa-solid fa-check me-1"></i>Elegir</button>'
            ];
        }

        $this->response->json([
            'draw' => $draw,
            'recordsTotal' => $result['recordsTotal'],
            'recordsFiltered' => $result['recordsFiltered'],
            'data' => $formattedData
        ]);
    }
}
