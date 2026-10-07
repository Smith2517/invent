<?php

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Session;
use App\Core\Validator;
use App\Models\Asset;
use App\Models\Movement;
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
        
        $userId = $this->scopeUserId();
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

        $userId = $this->scopeUserId();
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

        if (!$this->canAccess($asset)) {
            $this->response->error("No cuenta con permisos para eliminar este bien patrimonial.", 403);
            return;
        }

        // Fase 5: motivo y documento de sustento opcionales (su obligatoriedad es una regla de negocio no definida)
        [$reason, $document, $err] = $this->movementInputs();
        if ($err !== null) {
            $this->response->error($err, 422);
            return;
        }

        // Fase 2: eliminación lógica + movimiento de Baja como una sola unidad (antes, si fallaba el movimiento,
        // el bien quedaba eliminado sin rastro de la baja)
        $db = \App\Core\Database::getConnection();
        $db->beginTransaction();
        try {
            // Fase 5: fila bloqueada; si otra sesión la dio de baja entretanto, no hay doble baja
            $locked = $this->assetModel->findForUpdate($id);
            if (!$locked) {
                $db->rollBack();
                $this->response->error("El bien solicitado no existe o ya fue dado de baja.", 404);
                return;
            }
            $movementModel = new Movement();
            $before = $movementModel->snapshot($locked);
            if (!$this->assetModel->delete($id)) {
                throw new \RuntimeException('delete() devolvió false');
            }
            $movementModel->record([
                'movement_type' => 'Baja', 'source' => Movement::SOURCE_ADMIN, 'asset_id' => $id,
                'origin_responsible_id' => $locked['responsible_id'], 'origin_office_id' => $locked['office_id'],
                'origin_location_id' => $locked['location_id'],
                'observations' => 'Baja del sistema por eliminación lógica', 'reason' => $reason, 'document_reference' => $document,
                'created_by' => (int)Session::get('user_id'),
                'snapshot_before' => $before, 'snapshot_after' => ['dado_de_baja' => true] + $before,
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

        if (!$this->canAccess($asset)) {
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

        if (!$this->canAccess($asset)) {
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

        $userId = $this->scopeUserId();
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
            'Revaluado', 'En Curso', 'Excluido ABC',
            // Fase 3: columnas agregadas AL FINAL (no se altera la posición de las anteriores)
            'Fecha Adquisición', 'Fecha Entrega', 'Vida Útil (años)', 'Obs. Baja'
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
                $this->csvDate($asset['entry_date'] ?? null),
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
                $this->csvDate($asset['last_depreciation_date'] ?? null),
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
                $this->csvDate($asset['discharge_date'] ?? null),
                $asset['discharge_reason'] ?? '',
                $asset['discharge_document'] ?? '',
                $asset['is_insured'] ? 'Sí' : 'No',
                $asset['is_revalued'] ? 'Sí' : 'No',
                $asset['is_in_progress'] ? 'Sí' : 'No',
                $asset['is_excluded_abc'] ? 'Sí' : 'No',
                $this->csvDate($asset['acquisition_date'] ?? null),
                $this->csvDate($asset['delivery_date'] ?? null),
                $asset['useful_life'] ?? '',
                $asset['discharge_observations'] ?? ''
            ]), ';');
        }

        fclose($output);
        exit;
    }

    /** Fase 3 · Fecha d/m/Y para el CSV; vacía, 0000-00-00 o no válida → '' (antes salía 30/11/-0001) */
    private function csvDate(?string $date): string
    {
        if ($date === null || $date === '' || strncmp($date, '0000-00-00', 10) === 0) {
            return '';
        }
        $d = \DateTime::createFromFormat('!Y-m-d', substr($date, 0, 10));
        return ($d && $d->format('Y-m-d') === substr($date, 0, 10)) ? $d->format('d/m/Y') : '';   // 2026-02-30 no se desborda a marzo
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

        if (!$this->canAccess($asset)) {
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
        if (!$this->canAccess($row)) {
            $this->response->error("No cuenta con permisos para acceder a este bien patrimonial.", 403);
            return;
        }
        
        $this->response->success("Bien encontrado", ['id' => $row['id']]);
    }

    /** Campos opcionales del formulario (texto, importes y fechas). Vacío = NULL. */
    private const OPTIONAL_FIELDS = [
        'acquisition_date', 'delivery_date', 'useful_life', 'serial_number', 'brand', 'model', 'characteristics', 'observations',
        'previous_code', 'correlative', 'cost_center_code', 'cost_center_desc', 'asset_account', 'asset_account_desc', 'accounting_class',
        'historical_cost', 'improvements', 'book_value', 'residual_value', 'depreciation_account_39', 'depreciation_account_68',
        'depreciation_percentage', 'accumulated_depreciation_prior', 'last_depreciation_date', 'current_depreciation', 'net_value',
        'depreciation_cost_center', 'sunass_class', 'sunass_class_desc', 'service_type', 'origin_modality', 'regulatory_type',
        'snt_type_code', 'entry_type', 'entry_document', 'entry_document_number', 'discharge_date', 'discharge_reason',
        'discharge_document', 'discharge_observations',
    ];
    private const FLAG_FIELDS = ['is_insured', 'is_revalued', 'is_in_progress', 'is_excluded_abc'];
    private const DATE_FIELDS = ['acquisition_date', 'delivery_date', 'last_depreciation_date', 'discharge_date'];
    private const PHOTO_ERROR = 'La fotografía no es válida: debe ser una imagen JPG, PNG o WebP de hasta 5 MB (máx. 8000 px por lado).';

    /**
     * Fase 3 · Datos del bien desde la petición, comunes al alta y a la edición.
     * En edición ($current), un campo que NO se envía conserva su valor actual (antes pasaba a NULL / 0);
     * un campo enviado vacío se guarda como NULL. Las fechas 0000-00-00 heredadas (hallazgo de la Fase 2) no se
     * convierten en NULL por el solo hecho de editar el bien: el navegador las muestra vacías y se conservan.
     */
    private function collectAssetData(?array $current = null): array
    {
        $in = fn(string $f) => $this->request->input($f);   // null si no se envió
        $data = [
            'custom_code'       => (string)($in('custom_code') ?? ''),
            'subgroup_id'       => (int)$in('subgroup_id'),
            'type'              => (string)($in('type') ?? ''),
            'entry_date'        => (string)($in('entry_date') ?? ''),
            'asset_status'      => (string)($in('asset_status') ?? ($current['asset_status'] ?? 'Bueno')),
            'responsible_id'    => (int)$in('responsible_id'),
            'office_id'         => (int)$in('office_id'),
            'location_id'       => (int)$in('location_id'),
            'funding_source_id' => (int)$in('funding_source_id'),
        ];
        foreach (self::OPTIONAL_FIELDS as $f) {
            $v = $in($f);
            if ($v === null) {
                $v = $current[$f] ?? null;
            } elseif (is_string($v) && $v === '') {
                $v = (in_array($f, self::DATE_FIELDS, true) && ($current[$f] ?? null) === '0000-00-00') ? '0000-00-00' : null;
            }
            $data[$f] = $v;
        }
        foreach (self::FLAG_FIELDS as $f) {
            $v = $in($f);
            $data[$f] = $v === null ? (int)($current[$f] ?? 0) : ($v ? 1 : 0);
        }
        return $data;
    }

    /**
     * API AJAX: Guardar nuevo bien patrimonial
     */
    public function ajaxSave()
    {
        $this->authorize('ASSET_CREATE');

        $assetData = $this->collectAssetData();

        // Validaciones básicas
        if ($assetData['custom_code'] === '' || $assetData['subgroup_id'] <= 0 || $assetData['type'] === '' || $assetData['entry_date'] === ''
            || $assetData['responsible_id'] <= 0 || $assetData['office_id'] <= 0 || $assetData['location_id'] <= 0 || $assetData['funding_source_id'] <= 0) {
            $this->response->error('Por favor, complete todos los campos obligatorios marcados con (*).');
            return;
        }

        // Validar código patrimonial único (incluye bienes dados de baja: el código no se reutiliza)
        $db = \App\Core\Database::getConnection();
        $conflict = $this->assetModel->uniqueConflict(['custom_code' => $assetData['custom_code']]);
        if ($conflict !== null) {
            $this->response->error($conflict === 'deleted'
                ? 'El código patrimonial ingresado ya existió y fue dado de baja; no puede reutilizarse.'
                : 'El código patrimonial ingresado ya está registrado.');
            return;
        }

        $assetData += [
            'main_photo' => null,
            'created_by' => Session::get('user_id'),
            'status'     => 1,
        ];

        // §3.5: validación de servidor antes de tocar disco o BD
        if (($invalid = $this->validateAssetInput($assetData)) !== null) {
            $this->response->error($invalid, 422);
            return;
        }

        // Fotos (se validan y guardan antes; si la transacción falla se borran)
        [$mainPhoto, $additionalPhotos, $photoError] = $this->collectPhotos();
        if ($photoError !== null) {
            $this->response->error($photoError, 422);
            return;
        }
        $assetData['main_photo'] = $mainPhoto;
        $newFiles = array_merge($mainPhoto ? [$mainPhoto] : [], $additionalPhotos);

        // §3.4: alta + fotos + movimiento de alta, todo o nada
        $db->beginTransaction();
        try {
            $assetId = $this->assetModel->create($assetData);
            if ($assetId <= 0) {
                throw new \RuntimeException('create() no devolvió id');
            }
            if ($additionalPhotos) {
                $this->assetModel->savePhotos($assetId, $additionalPhotos);
            }
            // Movimiento de Alta en la misma transacción (Fase 5: con origen y estado inicial del bien)
            $movementModel = new Movement();
            $movementModel->record([
                'movement_type' => 'Alta', 'source' => Movement::SOURCE_ADMIN, 'asset_id' => $assetId,
                'target_responsible_id' => $assetData['responsible_id'], 'target_office_id' => $assetData['office_id'],
                'target_location_id' => $assetData['location_id'], 'movement_date' => $assetData['entry_date'],
                'observations' => 'Registro inicial de alta del bien patrimonial',
                'created_by' => (int)Session::get('user_id'),
                'snapshot_before' => null, 'snapshot_after' => $movementModel->snapshot(['id' => $assetId] + $assetData),
            ]);
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollBack();
            $this->deleteUploadedFiles($newFiles);
            error_log('AssetController::ajaxSave: ' . $e->getMessage());
            $this->response->error("Ocurrió un error al registrar el bien patrimonial.");
            return;
        }

        // Fase 3: el QR se genera DESPUÉS de confirmar el alta y con el servicio común. Antes se descargaba dentro
        // de la transacción (hasta 6 s de red con la transacción abierta) y, si ésta fallaba, el PNG quedaba huérfano.
        // Si la API externa no responde, QrService::ensureQr lo genera al abrir el detalle, la ficha o la etiqueta.
        try {
            $qrAsset = ['id' => $assetId, 'custom_code' => $assetData['custom_code'], 'qr_code' => ''];
            QrService::ensureQr($qrAsset);
        } catch (\Throwable $e) {
            error_log('AssetController::ajaxSave (QR): ' . $e->getMessage());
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
        $asset = $this->assetModel->find($id);   // fila real de assets (sin columnas de relaciones)

        if (!$asset) {
            $this->response->error("El bien patrimonial solicitado no existe.", 404);
            return;
        }

        if (!$this->canAccess($asset)) {
            $this->response->error("No cuenta con permisos para modificar este bien patrimonial.", 403);
            return;
        }

        $assetData = $this->collectAssetData($asset);

        if ($assetData['custom_code'] === '' || $assetData['subgroup_id'] <= 0 || $assetData['type'] === '' || $assetData['entry_date'] === ''
            || $assetData['responsible_id'] <= 0 || $assetData['office_id'] <= 0 || $assetData['location_id'] <= 0 || $assetData['funding_source_id'] <= 0) {
            $this->response->error('Por favor, complete todos los campos obligatorios.');
            return;
        }

        // Validar que el código patrimonial no pertenezca a otro bien (activo o dado de baja)
        $db = \App\Core\Database::getConnection();
        $conflict = $this->assetModel->uniqueConflict(['custom_code' => $assetData['custom_code']], $id);
        if ($conflict !== null) {
            $this->response->error($conflict === 'deleted'
                ? 'El código patrimonial ingresado ya existió en un bien dado de baja; no puede reutilizarse.'
                : 'El código patrimonial ingresado ya está registrado en otro bien.');
            return;
        }

        // Fase 5: motivo / documento del movimiento (opcionales) y ficha de concurrencia (updated_at visto por el usuario)
        [$reason, $document, $err] = $this->movementInputs();
        if ($err !== null) {
            $this->response->error($err, 422);
            return;
        }
        $expectedUpdatedAt = $this->request->input('expected_updated_at');
        $expectedUpdatedAt = ($expectedUpdatedAt === null || $expectedUpdatedAt === '') ? null : (string)$expectedUpdatedAt;

        $assetData['main_photo'] = $asset['main_photo'];
        $responsibleId = $assetData['responsible_id'];
        $officeId = $assetData['office_id'];
        $locationId = $assetData['location_id'];

        // §3.5: validación de servidor antes de tocar disco o BD
        if (($invalid = $this->validateAssetInput($assetData, $asset)) !== null) {
            $this->response->error($invalid, 422);
            return;
        }

        // Fotos nuevas (se validan y guardan antes; si la transacción falla se borran).
        // La foto principal anterior no se borra del disco: queda como respaldo y la lista el diagnóstico de archivos.
        [$mainPhoto, $additionalPhotos, $photoError] = $this->collectPhotos();
        if ($photoError !== null) {
            $this->response->error($photoError, 422);
            return;
        }
        if ($mainPhoto) {
            $assetData['main_photo'] = $mainPhoto;
        }
        $newFiles = array_merge($mainPhoto ? [$mainPhoto] : [], $additionalPhotos);

        // §3.4: movimientos + actualización + fotos, todo o nada (antes el movimiento quedaba aunque fallara el UPDATE)
        $db->beginTransaction();
        $conflict = false;
        try {
            // Fase 5: fila bloqueada; los movimientos se calculan sobre el estado REAL del bien en este instante
            $locked = $this->assetModel->findForUpdate($id);
            if (!$locked) {
                throw new \DomainException('El bien patrimonial solicitado no existe o fue dado de baja.');
            }
            // Fase 5: concurrencia. La pantalla envía el updated_at del bien que mostró al usuario; si otro usuario lo
            // modificó entretanto (p.ej. cambió el custodio), se responde 409 en vez de devolverlo a su valor anterior.
            if ($expectedUpdatedAt !== null && $expectedUpdatedAt !== (string)$locked['updated_at']) {
                $conflict = true;
                throw new \DomainException('conflicto');
            }
            $movementModel = new Movement();
            $before = $movementModel->snapshot($locked);
            $after = $movementModel->snapshot(array_merge($locked, $assetData));
            $common = ['source' => Movement::SOURCE_ADMIN, 'asset_id' => $id, 'reason' => $reason, 'document_reference' => $document,
                       'created_by' => (int)Session::get('user_id'), 'snapshot_before' => $before, 'snapshot_after' => $after];

            if ((int)$locked['responsible_id'] !== $responsibleId) {
                $movementModel->record($common + [
                    'movement_type' => 'Cambio Responsable',
                    'origin_responsible_id' => $locked['responsible_id'], 'target_responsible_id' => $responsibleId,
                    'observations' => 'Reasignación de custodia de bienes patrimoniales',
                ]);
            }
            if ((int)$locked['office_id'] !== $officeId || (int)$locked['location_id'] !== $locationId) {
                $movementModel->record($common + [
                    'movement_type' => 'Cambio Ubicacion',
                    'origin_office_id' => $locked['office_id'], 'target_office_id' => $officeId,
                    'origin_location_id' => $locked['location_id'], 'target_location_id' => $locationId,
                    'observations' => 'Traslado físico del bien patrimonial',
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
            if ($conflict) {
                $this->response->error('Otro usuario modificó este bien mientras usted lo editaba. Vuelva a abrir la edición para ver los datos vigentes; no se guardó ningún cambio.', 409);
                return;
            }
            if ($e instanceof \DomainException) {
                $this->response->error($e->getMessage(), 404);
                return;
            }
            error_log('AssetController::ajaxUpdate: ' . $e->getMessage());
            $this->response->error("Ocurrió un error al actualizar el bien patrimonial.");
            return;
        }

        $this->response->success("Bien patrimonial actualizado correctamente.");
    }

    /**
     * §3.5 / Fase 2 · Validación de servidor de un bien (alta y edición). Devuelve el primer error o null.
     * $current: fila actual en edición. Las reglas nuevas que podrían chocar con datos ya existentes
     * (referencias inactivas, coherencia de fechas, códigos de catálogo) sólo se aplican a los valores que cambian.
     */
    private function validateAssetInput(array $data, ?array $current = null): ?string
    {
        $changed = fn(string $f) => $current === null || (string)($current[$f] ?? '') !== (string)($data[$f] ?? '');
        // Fase 3: una fecha que no cambia se conserva tal cual (incluye 0000-00-00 heredadas, pendientes de saneamiento)
        $date = fn(string $f, string $label, bool $required = false) => $changed($f) ? Validator::date($data[$f] ?? null, $label, $required, true) : null;

        $err = Validator::first(
            Validator::maxLengths('assets', $data),
            Validator::inList($data['asset_status'], Asset::CONDITIONS, 'estado de conservación'),
            $date('entry_date', 'ingreso', true),
            $date('acquisition_date', 'adquisición'),
            $date('delivery_date', 'entrega'),
            $date('last_depreciation_date', 'última depreciación'),
            $date('discharge_date', 'baja')
        );
        if ($err !== null) {
            return $err;
        }

        // Coherencia entre fechas relacionadas (0 casos contrarios en los datos existentes al 06/10/2026)
        $acq = $data['acquisition_date'] ?? null;
        $del = $data['delivery_date'] ?? null;
        $dis = $data['discharge_date'] ?? null;
        $real = fn($d) => $d && $d !== '0000-00-00';
        if ($real($acq) && $real($del) && $del < $acq && ($changed('acquisition_date') || $changed('delivery_date'))) {
            return 'La fecha de entrega no puede ser anterior a la de adquisición.';
        }
        if ($real($dis) && $dis < $data['entry_date'] && ($changed('discharge_date') || $changed('entry_date'))) {
            return 'La fecha de baja no puede ser anterior a la de ingreso.';
        }

        // Fase 3: vida útil entera (antes "abc" se convertía en 0 sin aviso); vacía = sin dato
        $life = $data['useful_life'] ?? null;
        if ($life !== null && $life !== '' && (!preg_match('/^\d{1,3}$/', (string)$life) || (int)$life > 100)) {
            return 'La vida útil debe ser un número entero entre 0 y 100 años.';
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

        // Fase 3: códigos de catálogo guardados como texto. Se validan sólo si cambian: los valores históricos que hoy
        // no están en el catálogo (p.ej. clase SUNASS "0", hallazgo de la Fase 2) no bloquean la edición del bien.
        $codes = ['cost_center_code' => ['cost_centers', 'centro de costo'], 'asset_account' => ['accounting_accounts', 'cuenta del activo'],
                  'depreciation_account_39' => ['accounting_accounts', 'cuenta 39'], 'depreciation_account_68' => ['accounting_accounts', 'cuenta 68'],
                  'sunass_class' => ['sunass_classes', 'clase SUNASS'], 'discharge_reason' => ['discharge_reasons', 'causal de baja']];
        foreach ($codes as $f => [$table, $label]) {
            if ($changed($f) && ($e = Validator::code($table, $data[$f] ?? null, $label)) !== null) {
                return $e;
            }
        }
        return null;
    }

    /**
     * Fase 3 · Fotos del formulario (main_photo y photos[]). Si se envió un archivo y no es una imagen válida
     * (contenido real, tipo, tamaño, error de subida) se devuelve el error para responder 422; antes el bien se
     * guardaba sin la foto y sin aviso. Ante un error se borran las fotos de esta petición que ya se guardaron.
     *
     * @return array{0: ?string, 1: string[], 2: ?string} [foto principal, fotos adicionales, error]
     */
    private function collectPhotos(): array
    {
        $saved = [];
        $fail = function (string $msg) use (&$saved): array {
            $this->deleteUploadedFiles($saved);
            return [null, [], $msg];
        };

        $main = null;
        $f = $_FILES['main_photo'] ?? null;
        if (is_array($f) && ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $main = ImageUploadService::fromUpload($f, 'asset');   // §2.8: contenido real, re-codificado, nombre aleatorio
            if ($main === null) {
                return $fail('Foto principal: ' . self::PHOTO_ERROR);
            }
            $saved[] = $main;
        }

        $extras = [];
        $p = $_FILES['photos'] ?? null;
        if (is_array($p) && is_array($p['name'] ?? null)) {
            $idx = array_keys(array_filter($p['error'], fn($e) => $e !== UPLOAD_ERR_NO_FILE));
            if (count($idx) > 10) {
                return $fail('Puede adjuntar como máximo 10 fotografías adicionales por vez.');
            }
            foreach ($idx as $i) {
                $path = ImageUploadService::fromUpload([
                    'name' => $p['name'][$i], 'tmp_name' => $p['tmp_name'][$i],
                    'error' => $p['error'][$i], 'size' => $p['size'][$i],
                ], 'asset_extra');
                if ($path === null) {
                    return $fail('Fotografía adicional ' . ($i + 1) . ': ' . self::PHOTO_ERROR);
                }
                $saved[] = $path;
                $extras[] = $path;
            }
        }
        return [$main, $extras, null];
    }

    /**
     * Fase 5 · Motivo y documento de sustento de un movimiento (opcionales). Devuelve [motivo, documento, error].
     * Longitudes según el esquema: movements.reason 255, movements.document_reference 150.
     */
    private function movementInputs(): array
    {
        $reason = trim((string)$this->request->input('movement_reason', ''));
        $document = trim((string)$this->request->input('movement_document', ''));
        if (mb_strlen($reason) > 255) {
            return [null, null, 'El motivo del movimiento admite hasta 255 caracteres.'];
        }
        if (mb_strlen($document) > 150) {
            return [null, null, 'El documento de sustento admite hasta 150 caracteres.'];
        }
        return [$reason !== '' ? $reason : null, $document !== '' ? $document : null, null];
    }

    /**
     * API AJAX · Fase 5: historial de movimientos de un bien (sólo lectura), del más reciente al más antiguo.
     * Filtros: type, source, from, to (AAAA-MM-DD), user_id. Paginado (page, per_page ≤ 100).
     * Permiso ASSET_VIEW y el mismo aislamiento que el detalle del bien. Incluye los bienes dados de baja:
     * su historial también debe poder consultarse.
     */
    public function ajaxHistory(array $params)
    {
        $this->authorize('ASSET_VIEW');
        $id = (int)($params['id'] ?? 0);

        $stmt = \App\Core\Database::getConnection()->prepare('SELECT `id`, `custom_code`, `created_by`, `deleted_at` FROM `assets` WHERE `id` = :id');
        $stmt->execute(['id' => $id]);
        $asset = $stmt->fetch(\PDO::FETCH_ASSOC);
        if (!$asset) {
            $this->response->error('El bien patrimonial solicitado no existe.', 404);
            return;
        }
        if (!$this->canAccess($asset)) {
            $this->response->error('No cuenta con permisos para acceder a este bien patrimonial.', 403);
            return;
        }

        $q = fn(string $k) => trim((string)($this->request->query($k) ?? $this->request->input($k, '')));
        $filters = ['type' => $q('type'), 'source' => $q('source'), 'from' => $q('from'), 'to' => $q('to'), 'user_id' => (int)$q('user_id')];
        $err = Validator::first(
            $filters['type'] !== '' ? Validator::inList($filters['type'], Movement::TYPES, 'tipo de movimiento') : null,
            $filters['source'] !== '' ? Validator::inList($filters['source'], [Movement::SOURCE_ADMIN, Movement::SOURCE_INVENTORY], 'origen') : null,
            Validator::date($filters['from'] !== '' ? $filters['from'] : null, 'inicio del filtro'),
            Validator::date($filters['to'] !== '' ? $filters['to'] : null, 'fin del filtro')
        );
        if ($err !== null) {
            $this->response->error($err, 422);
            return;
        }
        $perPage = max(1, min(100, (int)($q('per_page') ?: 20)));
        $page = max(1, (int)($q('page') ?: 1));

        $result = (new Movement())->getByAsset($id, $filters, $perPage, ($page - 1) * $perPage);
        $this->response->success('Historial obtenido', [
            'asset'    => ['id' => (int)$asset['id'], 'custom_code' => $asset['custom_code'], 'dado_de_baja' => $asset['deleted_at'] !== null],
            'total'    => $result['total'],
            'page'     => $page,
            'per_page' => $perPage,
            'rows'     => $result['rows'],
        ]);
    }

    /**
     * Fase 3 · Aislamiento de registros: el rol 1 accede a todo; los demás, sólo a los bienes que registraron.
     * Comparación entera (el id de rol puede llegar como texto según el origen de la sesión).
     */
    private function canAccess(array $asset): bool
    {
        return (int)Session::get('user_role_id') === 1 || (int)($asset['created_by'] ?? 0) === (int)Session::get('user_id');
    }

    /** null para el rol 1 (ve todo); el id del usuario para los demás */
    private function scopeUserId(): ?int
    {
        return (int)Session::get('user_role_id') === 1 ? null : (int)Session::get('user_id');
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
