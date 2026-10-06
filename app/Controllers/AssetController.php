<?php

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Session;
use App\Core\Validator;
use App\Models\Asset;
use App\Models\Group;
use App\Models\Responsible;
use App\Models\Office;
use App\Models\Location;
use App\Models\FundingSource;
use App\Services\QrService;
use App\Services\ImageUploadService;

class AssetController extends Controller
{
    private Asset $assetModel;
    private Group $groupModel;
    private Responsible $responsibleModel;
    private Office $officeModel;
    private Location $locationModel;
    private FundingSource $fundingModel;

    public function __construct($request, $response)
    {
        parent::__construct($request, $response);
        $this->assetModel = new Asset();
        $this->groupModel = new Group();
        $this->responsibleModel = new Responsible();
        $this->officeModel = new Office();
        $this->locationModel = new Location();
        $this->fundingModel = new FundingSource();
    }

    /**
     * Listar todos los bienes patrimoniales
     */
    public function index()
    {
        $this->authorize('ASSET_VIEW');
        
        $userId = Session::get('user_role_id') !== 1 ? (int)Session::get('user_id') : null;
        $groups = $this->groupModel->all();
        $responsibles = $this->responsibleModel->all();
        $offices = $this->officeModel->all();
        $locations = $this->locationModel->all();
        $fundings = $this->fundingModel->all();
        $dischargeReasons = (new \App\Models\DischargeReason())->all();

        $db = \App\Core\Database::getConnection();
        
        // Total assets (filtered by user if not admin)
        if ($userId !== null) {
            $stmt = $db->prepare("SELECT COUNT(*) FROM `assets` WHERE `deleted_at` IS NULL AND `created_by` = :user_id");
            $stmt->execute(['user_id' => $userId]);
        } else {
            $stmt = $db->query("SELECT COUNT(*) FROM `assets` WHERE `deleted_at` IS NULL");
        }
        $totalAssets = $stmt->fetchColumn();

        // Good condition assets (filtered by user if not admin)
        if ($userId !== null) {
            $stmt = $db->prepare("SELECT COUNT(*) FROM `assets` WHERE `deleted_at` IS NULL AND `asset_status` = 'Bueno' AND `created_by` = :user_id");
            $stmt->execute(['user_id' => $userId]);
        } else {
            $stmt = $db->query("SELECT COUNT(*) FROM `assets` WHERE `deleted_at` IS NULL AND `asset_status` = 'Bueno'");
        }
        $goodAssets = $stmt->fetchColumn();

        // Regular/Malo condition assets
        if ($userId !== null) {
            $stmt = $db->prepare("SELECT COUNT(*) FROM `assets` WHERE `deleted_at` IS NULL AND `asset_status` IN ('Regular', 'Malo', 'Chatarra') AND `created_by` = :user_id");
            $stmt->execute(['user_id' => $userId]);
        } else {
            $stmt = $db->query("SELECT COUNT(*) FROM `assets` WHERE `deleted_at` IS NULL AND `asset_status` IN ('Regular', 'Malo', 'Chatarra')");
        }
        $otherAssets = $stmt->fetchColumn();
        
        $this->render('assets/index', [
            'title' => 'Inventario de Bienes',
            'assets' => [],
            'groups' => $groups,
            'responsibles' => $responsibles,
            'offices' => $offices,
            'locations' => $locations,
            'fundings' => $fundings,
            'dischargeReasons' => $dischargeReasons,
            'totalAssets' => $totalAssets,
            'goodAssets' => $goodAssets,
            'otherAssets' => $otherAssets
        ]);
    }

    /**
     * API AJAX: Endpoint para DataTables Server-Side Processing en Bienes Patrimoniales
     */
    public function ajaxDatatable()
    {
        $this->authorize('ASSET_VIEW');

        $draw = (int)$this->request->input('draw', 1);
        $start = (int)$this->request->input('start', 0);
        $length = (int)$this->request->input('length', 25);
        if ($length > 100) $length = 100;
        if ($length < 1) $length = 10;

        $searchArray = $this->request->input('search', []);
        $searchValue = is_array($searchArray) ? trim($searchArray['value'] ?? '') : '';

        $orderArray = $this->request->input('order', []);
        $colIndex = isset($orderArray[0]['column']) ? (int)$orderArray[0]['column'] : 0;
        $orderDir = isset($orderArray[0]['dir']) ? (string)$orderArray[0]['dir'] : 'desc';

        $columnMap = [
            0 => 'custom_code',
            1 => 'type',
            2 => 'group_name',
            3 => 'responsible_name',
            4 => 'office_name',
            5 => 'asset_status'
        ];
        $orderCol = $columnMap[$colIndex] ?? 'custom_code';

        $userId = Session::get('user_role_id') !== 1 ? (int)Session::get('user_id') : null;
        $result = $this->assetModel->getDatatable($userId, $start, $length, $searchValue, $orderCol, $orderDir);

        $userPermissions = Session::get('user_permissions') ?? [];
        $canEdit = in_array('ASSET_EDIT', $userPermissions);
        $canDelete = in_array('ASSET_DELETE', $userPermissions);

        $formattedData = [];
        foreach ($result['data'] as $asset) {
            $brandModel = htmlspecialchars($asset['brand'] ?? 'S/M') . ' - ' . htmlspecialchars($asset['model'] ?? 'S/M');
            $descCol = '<div class="fw-semibold text-dark">' . htmlspecialchars($asset['type']) . '</div>'
                     . '<span class="text-muted small fs-7">' . $brandModel . '</span>';

            $statusBadgeClass = 'bg-secondary text-secondary';
            if ($asset['asset_status'] === 'Bueno') {
                $statusBadgeClass = 'bg-success text-success';
            } elseif ($asset['asset_status'] === 'Regular') {
                $statusBadgeClass = 'bg-primary text-primary';
            } elseif ($asset['asset_status'] === 'Malo') {
                $statusBadgeClass = 'bg-warning text-warning';
            } elseif ($asset['asset_status'] === 'Chatarra') {
                $statusBadgeClass = 'bg-danger text-danger';
            }
            $statusBadge = '<span class="badge ' . $statusBadgeClass . ' bg-opacity-10 py-1.5 px-2.5 rounded-pill fs-8">'
                         . htmlspecialchars($asset['asset_status'])
                         . '</span>';

            $actions = '<div class="d-flex justify-content-center gap-1">';
            $actions .= '<button type="button" class="btn btn-sm btn-light text-secondary rounded-3 btn-detail-asset" data-id="' . $asset['id'] . '" title="Ver Detalle y QR"><i class="fa-solid fa-eye"></i></button>';
            if ($canEdit) {
                $actions .= '<button type="button" class="btn btn-sm btn-light text-primary rounded-3 btn-edit-asset" data-id="' . $asset['id'] . '" title="Editar"><i class="fa-solid fa-pen-to-square"></i></button>';
            }
            if ($canDelete) {
                $actions .= '<button type="button" class="btn btn-sm btn-light text-danger rounded-3 btn-delete-asset" data-id="' . $asset['id'] . '" data-code="' . htmlspecialchars($asset['custom_code']) . '" title="Dar de Baja / Eliminar"><i class="fa-solid fa-trash-can"></i></button>';
            }
            $actions .= '</div>';

            $formattedData[] = [
                'id' => $asset['id'],
                'custom_code' => htmlspecialchars($asset['custom_code']),
                'type_info' => $descCol,
                'group_name' => htmlspecialchars($asset['group_name']),
                'responsible_name' => htmlspecialchars($asset['responsible_name']),
                'office_name' => htmlspecialchars($asset['office_name']),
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
     * Procesar la eliminación lógica (Soft Delete)
     */
    public function delete(array $params)
    {
        $this->authorize('ASSET_DELETE');
        
        $id = (int)$params['id'];
        $asset = $this->assetModel->find($id);

        if (!$asset) {
            $this->response->error("El bien solicitado no existe.", 404);
            return;
        }

        if (Session::get('user_role_id') !== 1 && (int)$asset['created_by'] !== (int)Session::get('user_id')) {
            $this->response->error("No cuenta con permisos para eliminar este bien patrimonial.", 403);
            return;
        }

        // Fase 2: eliminación lógica + movimiento de Baja como una sola unidad (antes, si fallaba el movimiento,
        // el bien quedaba eliminado sin rastro de la baja)
        $db = \App\Core\Database::getConnection();
        $db->beginTransaction();
        try {
            if (!$this->assetModel->delete($id)) {
                throw new \RuntimeException('delete() devolvió false');
            }
            $db->prepare("
                INSERT INTO `movements` (`movement_type`, `asset_id`, `origin_responsible_id`, `origin_office_id`, `origin_location_id`, `movement_date`, `observations`, `created_by`)
                VALUES ('Baja', :asset_id, :resp_id, :office_id, :loc_id, CURDATE(), 'Baja del sistema por eliminación lógica', :user_id)
            ")->execute([
                'asset_id'  => $id,
                'resp_id'   => $asset['responsible_id'],
                'office_id' => $asset['office_id'],
                'loc_id'    => $asset['location_id'],
                'user_id'   => Session::get('user_id')
            ]);
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollBack();
            error_log('AssetController::delete: ' . $e->getMessage());
            $this->response->error("No se pudo eliminar el bien.");
            return;
        }

        $this->response->success("Bien patrimonial eliminado correctamente.");
    }

    /**
     * Mostrar vista detallada e imprimible del bien con su QR generado en PDF
     */
    public function print(array $params)
    {
        $this->authorize('ASSET_PRINT');

        $id = (int)$params['id'];
        $asset = $this->assetModel->findWithRelations($id);

        if (!$asset) {
            Session::setFlash('error', 'El bien patrimonial solicitado no existe.');
            $this->response->redirect('/bienes');
            return;
        }

        if (Session::get('user_role_id') !== 1 && (int)$asset['created_by'] !== (int)Session::get('user_id')) {
            Session::setFlash('error', 'No cuenta con permisos para ver este bien patrimonial.');
            $this->response->redirect('/bienes');
            return;
        }

        // Asegurar la existencia física del código QR
        QrService::ensureQr($asset);

        $additionalPhotos = $this->assetModel->getAdditionalPhotos($id);

        $pdfService = new \App\Services\AssetPdfService();
        $pdfService->generateFicha($asset, $additionalPhotos);
    }

    /**
     * Mostrar vista de etiqueta de barra/QR imprimible
     */
    public function label(array $params)
    {
        $this->authorize('ASSET_PRINT');
        $id = (int)$params['id'];
        $asset = $this->assetModel->findWithRelations($id);

        if (!$asset) {
            Session::setFlash('error', 'El bien patrimonial solicitado no existe.');
            $this->response->redirect('/bienes');
            return;
        }

        if (Session::get('user_role_id') !== 1 && (int)$asset['created_by'] !== (int)Session::get('user_id')) {
            Session::setFlash('error', 'No cuenta con permisos para ver esta etiqueta.');
            $this->response->redirect('/bienes');
            return;
        }

        // Asegurar la existencia física del código QR antes de imprimir etiqueta
        QrService::ensureQr($asset);

        // §5.2: el año de la etiqueta se valida aquí como entero (antes la vista leía $_GET directamente)
        $year = filter_var($this->request->query('year'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 2000, 'max_range' => 2100]]);

        $this->render('assets/label', [
            'title'     => 'Etiqueta: ' . $asset['custom_code'],
            'asset'     => $asset,
            'year'      => $year !== false ? $year : (int)date('Y'),
            'autoPrint' => $this->request->query('print') === 'true'
        ], ''); // Renderizar sin layout
    }

    /**
     * Exportar el listado general de bienes patrimoniales a un archivo CSV (Excel)
     */
    public function export()
    {
        $this->authorize('ASSET_EXPORT');

        $userId = Session::get('user_role_id') !== 1 ? (int)Session::get('user_id') : null;
        $assets = $this->assetModel->allWithRelations($userId);

        $fileName = 'inventario_bienes_' . date('Ymd_His') . '.csv';

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $fileName . '"');

        $output = fopen('php://output', 'w');

        // Escribir el BOM UTF-8 para compatibilidad directa con Microsoft Excel
        fputs($output, "\xEF\xBB\xBF");

        // Cabeceras de las columnas
        fputcsv($output, [
            'Código Patrimonial', 'Código Anterior', 'Correlativo', 'Tipo de Activo', 
            'Grupo', 'Subgrupo', 'Marca', 'Modelo', 'Número de Serie', 
            'Estado de Conservación', 'Responsable Custodio', 'Área / Oficina', 
            'Localidad / Sede', 'Fuente de Financiamiento', 'Fecha de Ingreso',
            'Centro Costo Código', 'Centro Costo Desc', 'Cuenta Activo', 'Cuenta Desc',
            'Clase Contable', 'Costo Histórico', 'Mejoras/Ajustes', 'Valor Libros', 'Valor Residual',
            'Cta Dep. 39', 'Cta Dep. 68', '% Depreciación', 'Dep. Acumulada Previa', 'Última Fecha Dep.',
            'Dep. Ejercicio', 'Valor Neto', 'C.C. Depreciación', 'Clase SUNASS', 'Desc. SUNASS',
            'Tipo Servicio', 'Modalidad Origen', 'Tipo Regulatorio', 'SNT', 'Tipo Ingreso',
            'Doc Ingreso', 'Nro Doc Ingreso', 'Fecha Baja', 'Motivo Baja', 'Doc Baja', 'Asegurado',
            'Revaluado', 'En Curso', 'Excluido ABC'
        ], ';');

        // Filas de datos
        foreach ($assets as $asset) {
            fputcsv($output, array_map([$this, 'csvSafe'], [
                $asset['custom_code'],
                $asset['previous_code'] ?? '',
                $asset['correlative'] ?? '',
                $asset['type'],
                $asset['group_name'] ?? '',
                $asset['subgroup_name'] ?? '',
                $asset['brand'] ?? 'S/M',
                $asset['model'] ?? 'S/M',
                $asset['serial_number'] ?? 'S/N',
                $asset['asset_status'],
                $asset['responsible_name'],
                $asset['office_name'],
                $asset['location_name'],
                $asset['funding_name'],
                !empty($asset['entry_date']) ? date('d/m/Y', strtotime($asset['entry_date'])) : '',
                $asset['cost_center_code'] ?? '',
                $asset['cost_center_desc'] ?? '',
                $asset['asset_account'] ?? '',
                $asset['asset_account_desc'] ?? '',
                $asset['accounting_class'] ?? '',
                $asset['historical_cost'] ?? '0.00',
                $asset['improvements'] ?? '0.00',
                $asset['book_value'] ?? '0.00',
                $asset['residual_value'] ?? '0.00',
                $asset['depreciation_account_39'] ?? '',
                $asset['depreciation_account_68'] ?? '',
                $asset['depreciation_percentage'] ?? '0.00',
                $asset['accumulated_depreciation_prior'] ?? '0.00',
                !empty($asset['last_depreciation_date']) ? date('d/m/Y', strtotime($asset['last_depreciation_date'])) : '',
                $asset['current_depreciation'] ?? '0.00',
                $asset['net_value'] ?? '0.00',
                $asset['depreciation_cost_center'] ?? '',
                $asset['sunass_class'] ?? '',
                $asset['sunass_class_desc'] ?? '',
                $asset['service_type'] ?? '',
                $asset['origin_modality'] ?? '',
                $asset['regulatory_type'] ?? '',
                $asset['snt_type_code'] ?? '',
                $asset['entry_type'] ?? '',
                $asset['entry_document'] ?? '',
                $asset['entry_document_number'] ?? '',
                !empty($asset['discharge_date']) ? date('d/m/Y', strtotime($asset['discharge_date'])) : '',
                $asset['discharge_reason'] ?? '',
                $asset['discharge_document'] ?? '',
                $asset['is_insured'] ? 'Sí' : 'No',
                $asset['is_revalued'] ? 'Sí' : 'No',
                $asset['is_in_progress'] ? 'Sí' : 'No',
                $asset['is_excluded_abc'] ? 'Sí' : 'No'
            ]), ';');
        }

        fclose($output);
        exit;
    }

    /**
     * §4.16: neutralizar fórmulas en celdas CSV (=, +, -, @, tabulador, retorno) anteponiendo un apóstrofo.
     * Los valores numéricos (p.ej. importes negativos) se dejan intactos para que Excel los trate como números.
     */
    private function csvSafe($value)
    {
        if (!is_string($value) || $value === '' || is_numeric($value)) {
            return $value;
        }
        return in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'" . $value : $value;
    }

    /**
     * API AJAX: Obtener detalle completo de un bien patrimonial en JSON
     */
    public function ajaxDetail(array $params)
    {
        // Limpiar cualquier output previo (warnings PHP) que podría corromper el JSON
        ob_start();

        $this->authorize('ASSET_VIEW');
        $id = (int)$params['id'];
        
        $asset = $this->assetModel->findWithRelations($id);

        if (!$asset) {
            ob_end_clean();
            $this->response->error("El bien patrimonial solicitado no existe.", 404);
            return;
        }

        if (Session::get('user_role_id') !== 1 && (int)$asset['created_by'] !== (int)Session::get('user_id')) {
            ob_end_clean();
            $this->response->error("No cuenta con permisos para acceder a este bien patrimonial.", 403);
            return;
        }

        // Obtener fotografías adicionales de soporte
        $asset['additional_photos'] = $this->assetModel->getAdditionalPhotos($id);

        // Asegurar la existencia física del código QR
        QrService::ensureQr($asset);

        // Limpiar output buffer antes de enviar JSON
        ob_end_clean();
        $this->response->success("Detalle obtenido", $asset);
    }

    /**
     * API AJAX: Obtener el ID de un bien patrimonial buscando por su código de barras / QR
     */
    public function ajaxGetIdByCode()
    {
        $this->authorize('ASSET_VIEW');
        $code = trim($this->request->input('code', ''));
        
        if (empty($code)) {
            $this->response->error("Código de bien no proporcionado.");
            return;
        }
        
        $db = \App\Core\Database::getConnection();
        $stmt = $db->prepare("SELECT `id`, `created_by` FROM `assets` WHERE `custom_code` = :code AND `deleted_at` IS NULL");
        $stmt->execute(['code' => $code]);
        $row = $stmt->fetch();
        
        if (!$row) {
            $this->response->error("No se encontró ningún bien con el código escaneado: " . $code);
            return;
        }

        // Verificar aislamiento de registros si no es administrador
        if (Session::get('user_role_id') !== 1 && (int)$row['created_by'] !== (int)Session::get('user_id')) {
            $this->response->error("No cuenta con permisos para acceder a este bien patrimonial.", 403);
            return;
        }
        
        $this->response->success("Bien encontrado", ['id' => $row['id']]);
    }

    /**
     * API AJAX: Guardar nuevo bien patrimonial
     */
    public function ajaxSave()
    {
        $this->authorize('ASSET_CREATE');

        $customCode      = $this->request->input('custom_code', '');
        $subgroupId      = (int)$this->request->input('subgroup_id', 0);
        $type            = $this->request->input('type', '');
        $entryDate       = $this->request->input('entry_date', '');
        $acquisitionDate = $this->request->input('acquisition_date', '');
        $deliveryDate    = $this->request->input('delivery_date', '');
        $usefulLife      = (int)$this->request->input('useful_life', 0);
        $assetStatus     = $this->request->input('asset_status', 'Bueno');
        $serialNumber    = $this->request->input('serial_number', '');
        $brand           = $this->request->input('brand', '');
        $model           = $this->request->input('model', '');
        $characteristics = $this->request->input('characteristics', '');
        $responsibleId   = (int)$this->request->input('responsible_id', 0);
        $officeId        = (int)$this->request->input('office_id', 0);
        $locationId      = (int)$this->request->input('location_id', 0);
        $fundingSourceId = (int)$this->request->input('funding_source_id', 0);
        $observations    = $this->request->input('observations', '');

        // Validaciones básicas
        if (empty($customCode) || $subgroupId <= 0 || empty($type) || empty($entryDate) || $responsibleId <= 0 || $officeId <= 0 || $locationId <= 0 || $fundingSourceId <= 0) {
            $this->response->error('Por favor, complete todos los campos obligatorios marcados con (*).');
            return;
        }

        // Validar código patrimonial único (incluye bienes dados de baja: el código no se reutiliza)
        $db = \App\Core\Database::getConnection();
        $conflict = $this->assetModel->uniqueConflict(['custom_code' => $customCode]);
        if ($conflict !== null) {
            $this->response->error($conflict === 'deleted'
                ? 'El código patrimonial ingresado ya existió y fue dado de baja; no puede reutilizarse.'
                : 'El código patrimonial ingresado ya está registrado.');
            return;
        }

        // Insertar el bien
        $extraFields = ['previous_code', 'correlative', 'cost_center_code', 'cost_center_desc', 'asset_account', 'asset_account_desc', 'accounting_class', 'historical_cost', 'improvements', 'book_value', 'residual_value', 'depreciation_account_39', 'depreciation_account_68', 'depreciation_percentage', 'accumulated_depreciation_prior', 'last_depreciation_date', 'current_depreciation', 'net_value', 'depreciation_cost_center', 'sunass_class', 'sunass_class_desc', 'service_type', 'origin_modality', 'regulatory_type', 'snt_type_code', 'entry_type', 'entry_document', 'entry_document_number', 'discharge_date', 'discharge_reason', 'discharge_document', 'discharge_observations', 'is_insured', 'is_revalued', 'is_in_progress', 'is_excluded_abc'];
        $extraData = [];
        foreach ($extraFields as $field) {
            $val = $this->request->input($field, null);
            if ($val === '') $val = null;
            if (in_array($field, ['is_insured', 'is_revalued', 'is_in_progress', 'is_excluded_abc'])) {
                $val = $this->request->input($field, 0) ? 1 : 0;
            }
            $extraData[$field] = $val;
        }

        $assetData = array_merge([
            'custom_code'       => $customCode,
            'subgroup_id'       => $subgroupId,
            'type'              => $type,
            'entry_date'        => $entryDate,
            'acquisition_date'  => !empty($acquisitionDate) ? $acquisitionDate : null,
            'delivery_date'     => !empty($deliveryDate) ? $deliveryDate : null,
            'useful_life'       => $usefulLife,
            'asset_status'      => $assetStatus,
            'serial_number'     => !empty($serialNumber) ? $serialNumber : null,
            'brand'             => !empty($brand) ? $brand : null,
            'model'             => !empty($model) ? $model : null,
            'characteristics'   => !empty($characteristics) ? $characteristics : null,
            'responsible_id'    => $responsibleId,
            'office_id'         => $officeId,
            'location_id'       => $locationId,
            'funding_source_id' => $fundingSourceId,
            'observations'      => !empty($observations) ? $observations : null,
            'main_photo'        => null,
            'created_by'        => Session::get('user_id'),
            'status'            => 1
        ], $extraData);

        // §3.5: validación de servidor antes de tocar disco o BD
        if (($invalid = $this->validateAssetInput($assetData)) !== null) {
            $this->response->error($invalid, 422);
            return;
        }

        // Fotos (se validan y guardan antes; si la transacción falla se borran)
        $newFiles = [];
        if (isset($_FILES['main_photo']) && $_FILES['main_photo']['error'] === UPLOAD_ERR_OK) {
            $assetData['main_photo'] = $this->uploadPhoto($_FILES['main_photo']);
            $assetData['main_photo'] && $newFiles[] = $assetData['main_photo'];
        }
        $additionalPhotos = isset($_FILES['photos']) ? $this->uploadMultiplePhotos($_FILES['photos']) : [];
        $newFiles = array_merge($newFiles, $additionalPhotos);

        // §3.4: alta + QR + fotos + movimiento de alta, todo o nada
        $db->beginTransaction();
        try {
            $assetId = $this->assetModel->create($assetData);
            if ($assetId <= 0) {
                throw new \RuntimeException('create() no devolvió id');
            }
            $qrCodePath = $this->generateAndSaveQr($assetId, $customCode);
            $this->assetModel->update($assetId, ['qr_code' => $qrCodePath]);
            if ($additionalPhotos) {
                $this->assetModel->savePhotos($assetId, $additionalPhotos);
            }
            $db->prepare("
                INSERT INTO `movements` (`movement_type`, `asset_id`, `target_responsible_id`, `target_office_id`, `target_location_id`, `movement_date`, `observations`, `created_by`)
                VALUES ('Alta', :asset_id, :resp_id, :office_id, :loc_id, :entry_date, 'Registro inicial de alta del bien patrimonial', :user_id)
            ")->execute([
                'asset_id'   => $assetId,
                'resp_id'    => $responsibleId,
                'office_id'  => $officeId,
                'loc_id'     => $locationId,
                'entry_date' => $entryDate,
                'user_id'    => Session::get('user_id')
            ]);
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollBack();
            $this->deleteUploadedFiles($newFiles);
            error_log('AssetController::ajaxSave: ' . $e->getMessage());
            $this->response->error("Ocurrió un error al registrar el bien patrimonial.");
            return;
        }

        $this->response->success("Bien patrimonial registrado exitosamente.");
    }

    /** Borra archivos recién subidos (rutas públicas /…/assets/uploads/…) cuando la transacción no se confirmó */
    private function deleteUploadedFiles(array $publicPaths): void
    {
        foreach ($publicPaths as $p) {
            $file = PUBLIC_DIR . '/assets/uploads/' . basename((string)$p);
            if ($p && is_file($file)) {
                @unlink($file);
            }
        }
    }

    /**
     * API AJAX: Actualizar bien patrimonial existente
     */
    public function ajaxUpdate(array $params)
    {
        $this->authorize('ASSET_EDIT');

        $id = (int)$params['id'];
        $asset = $this->assetModel->findWithRelations($id);

        if (!$asset) {
            $this->response->error("El bien patrimonial solicitado no existe.", 404);
            return;
        }

        if (Session::get('user_role_id') !== 1 && (int)$asset['created_by'] !== (int)Session::get('user_id')) {
            $this->response->error("No cuenta con permisos para modificar este bien patrimonial.", 403);
            return;
        }

        $customCode      = $this->request->input('custom_code', '');
        $subgroupId      = (int)$this->request->input('subgroup_id', 0);
        $type            = $this->request->input('type', '');
        $entryDate       = $this->request->input('entry_date', '');
        $acquisitionDate = $this->request->input('acquisition_date', '');
        $deliveryDate    = $this->request->input('delivery_date', '');
        $usefulLife      = (int)$this->request->input('useful_life', 0);
        $assetStatus     = $this->request->input('asset_status', 'Bueno');
        $serialNumber    = $this->request->input('serial_number', '');
        $brand           = $this->request->input('brand', '');
        $model           = $this->request->input('model', '');
        $characteristics = $this->request->input('characteristics', '');
        $responsibleId   = (int)$this->request->input('responsible_id', 0);
        $officeId        = (int)$this->request->input('office_id', 0);
        $locationId      = (int)$this->request->input('location_id', 0);
        $fundingSourceId = (int)$this->request->input('funding_source_id', 0);
        $observations    = $this->request->input('observations', '');

        if (empty($customCode) || $subgroupId <= 0 || empty($type) || empty($entryDate) || $responsibleId <= 0 || $officeId <= 0 || $locationId <= 0 || $fundingSourceId <= 0) {
            $this->response->error('Por favor, complete todos los campos obligatorios.');
            return;
        }

        // Validar que el código patrimonial no pertenezca a otro bien (activo o dado de baja)
        $db = \App\Core\Database::getConnection();
        $conflict = $this->assetModel->uniqueConflict(['custom_code' => $customCode], $id);
        if ($conflict !== null) {
            $this->response->error($conflict === 'deleted'
                ? 'El código patrimonial ingresado ya existió en un bien dado de baja; no puede reutilizarse.'
                : 'El código patrimonial ingresado ya está registrado en otro bien.');
            return;
        }

        // Actualizar datos del bien
        $extraFields = ['previous_code', 'correlative', 'cost_center_code', 'cost_center_desc', 'asset_account', 'asset_account_desc', 'accounting_class', 'historical_cost', 'improvements', 'book_value', 'residual_value', 'depreciation_account_39', 'depreciation_account_68', 'depreciation_percentage', 'accumulated_depreciation_prior', 'last_depreciation_date', 'current_depreciation', 'net_value', 'depreciation_cost_center', 'sunass_class', 'sunass_class_desc', 'service_type', 'origin_modality', 'regulatory_type', 'snt_type_code', 'entry_type', 'entry_document', 'entry_document_number', 'discharge_date', 'discharge_reason', 'discharge_document', 'discharge_observations', 'is_insured', 'is_revalued', 'is_in_progress', 'is_excluded_abc'];
        $extraData = [];
        foreach ($extraFields as $field) {
            $val = $this->request->input($field, null);
            if ($val === '') $val = null;
            if (in_array($field, ['is_insured', 'is_revalued', 'is_in_progress', 'is_excluded_abc'])) {
                $val = $this->request->input($field, 0) ? 1 : 0;
            }
            $extraData[$field] = $val;
        }

        $assetData = array_merge([
            'custom_code'       => $customCode,
            'subgroup_id'       => $subgroupId,
            'type'              => $type,
            'entry_date'        => $entryDate,
            'acquisition_date'  => !empty($acquisitionDate) ? $acquisitionDate : null,
            'delivery_date'     => !empty($deliveryDate) ? $deliveryDate : null,
            'useful_life'       => $usefulLife,
            'asset_status'      => $assetStatus,
            'serial_number'     => !empty($serialNumber) ? $serialNumber : null,
            'brand'             => !empty($brand) ? $brand : null,
            'model'             => !empty($model) ? $model : null,
            'characteristics'   => !empty($characteristics) ? $characteristics : null,
            'responsible_id'    => $responsibleId,
            'office_id'         => $officeId,
            'location_id'       => $locationId,
            'funding_source_id' => $fundingSourceId,
            'observations'      => !empty($observations) ? $observations : null,
            'main_photo'        => $asset['main_photo']
        ], $extraData);

        // §3.5: validación de servidor antes de tocar disco o BD
        if (($invalid = $this->validateAssetInput($assetData, $asset)) !== null) {
            $this->response->error($invalid, 422);
            return;
        }

        // Fotos nuevas (se validan y guardan antes; si la transacción falla se borran)
        $newFiles = [];
        if (isset($_FILES['main_photo']) && $_FILES['main_photo']['error'] === UPLOAD_ERR_OK) {
            $uploaded = $this->uploadPhoto($_FILES['main_photo']);
            if ($uploaded) {
                $assetData['main_photo'] = $uploaded;
                $newFiles[] = $uploaded;
            }
        }
        $additionalPhotos = isset($_FILES['photos']) ? $this->uploadMultiplePhotos($_FILES['photos']) : [];
        $newFiles = array_merge($newFiles, $additionalPhotos);

        // §3.4: movimientos + actualización + fotos, todo o nada (antes el movimiento quedaba aunque fallara el UPDATE)
        $db->beginTransaction();
        try {
            if ($asset['responsible_id'] != $responsibleId) {
                $db->prepare("
                    INSERT INTO `movements` (`movement_type`, `asset_id`, `origin_responsible_id`, `target_responsible_id`, `movement_date`, `observations`, `created_by`) 
                    VALUES ('Cambio Responsable', :asset_id, :origin_id, :target_id, CURDATE(), 'Reasignación de custodia de bienes patrimoniales', :user_id)
                ")->execute([
                    'asset_id'  => $id,
                    'origin_id' => $asset['responsible_id'],
                    'target_id' => $responsibleId,
                    'user_id'   => Session::get('user_id')
                ]);
            }
    
            if ($asset['office_id'] != $officeId || $asset['location_id'] != $locationId) {
                $db->prepare("
                    INSERT INTO `movements` (`movement_type`, `asset_id`, `origin_office_id`, `target_office_id`, `origin_location_id`, `target_location_id`, `movement_date`, `observations`, `created_by`) 
                    VALUES ('Cambio Ubicacion', :asset_id, :origin_off, :target_off, :origin_loc, :target_loc, CURDATE(), 'Traslado físico del bien patrimonial', :user_id)
                ")->execute([
                    'asset_id'   => $id,
                    'origin_off' => $asset['office_id'],
                    'target_off' => $officeId,
                    'origin_loc' => $asset['location_id'],
                    'target_loc' => $locationId,
                    'user_id'    => Session::get('user_id')
                ]);
            }

            if (!$this->assetModel->update($id, $assetData)) {
                throw new \RuntimeException('update() devolvió false');
            }
            if ($additionalPhotos) {
                $this->assetModel->savePhotos($id, $additionalPhotos);
            }
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollBack();
            $this->deleteUploadedFiles($newFiles);
            error_log('AssetController::ajaxUpdate: ' . $e->getMessage());
            $this->response->error("Ocurrió un error al actualizar el bien patrimonial.");
            return;
        }

        $this->response->success("Bien patrimonial actualizado correctamente.");
    }

    /**
     * §3.5 / Fase 2 · Validación de servidor de un bien (alta y edición). Devuelve el primer error o null.
     * $current: fila actual en edición. Las reglas nuevas que podrían chocar con datos ya existentes
     * (referencias inactivas, coherencia de fechas) sólo se aplican a los valores que cambian.
     */
    private function validateAssetInput(array $data, ?array $current = null): ?string
    {
        $changed = fn(string $f) => $current === null || (string)($current[$f] ?? '') !== (string)($data[$f] ?? '');

        $err = Validator::first(
            Validator::maxLengths('assets', $data),
            Validator::inList($data['asset_status'], Asset::CONDITIONS, 'estado de conservación'),
            Validator::date($data['entry_date'], 'ingreso', true, $changed('entry_date')),
            Validator::date($data['acquisition_date'] ?? null, 'adquisición', false, $changed('acquisition_date')),
            Validator::date($data['delivery_date'] ?? null, 'entrega', false, $changed('delivery_date')),
            Validator::date($data['last_depreciation_date'] ?? null, 'última depreciación', false, $changed('last_depreciation_date')),
            Validator::date($data['discharge_date'] ?? null, 'baja', false, $changed('discharge_date'))
        );
        if ($err !== null) {
            return $err;
        }

        // Coherencia entre fechas relacionadas (0 casos contrarios en los datos existentes al 06/10/2026)
        $acq = $data['acquisition_date'] ?? null;
        $del = $data['delivery_date'] ?? null;
        $dis = $data['discharge_date'] ?? null;
        if ($acq && $del && $del < $acq && ($changed('acquisition_date') || $changed('delivery_date'))) {
            return 'La fecha de entrega no puede ser anterior a la de adquisición.';
        }
        if ($dis && $dis < $data['entry_date'] && ($changed('discharge_date') || $changed('entry_date'))) {
            return 'La fecha de baja no puede ser anterior a la de ingreso.';
        }

        if ($data['useful_life'] < 0 || $data['useful_life'] > 100) {
            return 'La vida útil debe estar entre 0 y 100 años.';
        }
        // DECIMAL(15,2): máximo 2 decimales. El valor neto puede ser negativo (existe en el padrón); los demás no.
        foreach (['historical_cost', 'improvements', 'book_value', 'residual_value', 'accumulated_depreciation_prior', 'current_depreciation', 'net_value'] as $f) {
            if (($e = Validator::money($data[$f] ?? null, $f, $f === 'net_value')) !== null) {
                return $e;
            }
        }
        if (($e = Validator::percentage($data['depreciation_percentage'] ?? null, 'porcentaje de depreciación')) !== null) {
            return $e;
        }

        // Referencias: deben existir, no estar dadas de baja y estar activas (salvo que sean las que el bien ya tiene)
        $refs = ['subgroup_id' => ['subgroups', 'subgrupo'], 'responsible_id' => ['responsibles', 'responsable'],
                 'office_id' => ['offices', 'oficina'], 'location_id' => ['locations', 'local'],
                 'funding_source_id' => ['funding_sources', 'fuente de financiamiento']];
        foreach ($refs as $f => [$table, $label]) {
            if (($e = Validator::reference($table, $data[$f], $label, true, $current[$f] ?? null)) !== null) {
                return $e;
            }
        }
        return null;
    }

    /**
     * Generar y guardar la imagen QR a nivel local
     */
    private function generateAndSaveQr(int $assetId, string $customCode): string
    {
        $qrData = BASE_URL . "/bienes/ficha/" . $assetId;
        $qrUrl = "https://api.qrserver.com/v1/create-qr-code/?size=200x200&data=" . urlencode($qrData);

        // Crear directorios si no existen
        $uploadDir = PUBLIC_DIR . '/assets/uploads/qrs';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }

        $fileName = 'qr_' . $assetId . '_' . time() . '.png';
        $savePath = $uploadDir . '/' . $fileName;

        // Descargar la imagen
        $imgContent = @file_get_contents($qrUrl);
        if ($imgContent !== false) {
            file_put_contents($savePath, $imgContent);
            return ASSET_URL_PREFIX . '/assets/uploads/qrs/' . $fileName;
        }

        return '';
    }

    /**
     * Auxiliar de carga de archivos (foto principal)
     */
    private function uploadPhoto(array $file): ?string
    {
        // §2.8: se valida el contenido (no la extensión) y se guarda una copia re-codificada
        return ImageUploadService::fromUpload($file, 'asset');
    }

    /**
     * Auxiliar de carga de múltiples fotos adicionales
     */
    private function uploadMultiplePhotos(array $files): array
    {
        $uploadedPaths = [];
        $count = is_array($files['name'] ?? null) ? count($files['name']) : 0;
        for ($i = 0; $i < min($count, 10); $i++) {
            $path = ImageUploadService::fromUpload([
                'name' => $files['name'][$i], 'tmp_name' => $files['tmp_name'][$i],
                'error' => $files['error'][$i], 'size' => $files['size'][$i],
            ], 'asset_extra');
            if ($path !== null) {
                $uploadedPaths[] = $path;
            }
        }
        return $uploadedPaths;
    }

    /**
     * Convertir cadenas de UTF-8 a ISO-8859-1 para compatibilidad con FPDF
     */
    private function cleanString(?string $str): string
    {
        if ($str === null || $str === '') {
            return '';
        }
        if (function_exists('mb_convert_encoding')) {
            return mb_convert_encoding($str, 'ISO-8859-1', 'UTF-8');
        } elseif (function_exists('iconv')) {
            return @iconv('UTF-8', 'ISO-8859-1//TRANSLIT//IGNORE', $str) ?: '';
        }
        return utf8_decode($str);
    }
}
