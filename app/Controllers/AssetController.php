<?php

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Core\Session;
use App\Core\Validator;
use App\Models\Asset;
use App\Models\AssetCategory;
use App\Models\DischargeReason;
use App\Models\Movement;
use App\Models\Responsible;
use App\Models\Office;
use App\Models\Location;
use App\Services\QrService;
use App\Services\ImageUploadService;
use App\Services\CsvExport;
use App\Services\XlsxExport;

/**
 * Bienes patrimoniales.
 *
 * Fase 8 · Modelo operativo: INVENT controla lo físico (código, nombre, categoría, marca, modelo, serie, oficina,
 * ubicación, responsable, condición, foto, estado operativo). Los datos administrativos (grupo, subgrupo, fuente,
 * cuentas, costos, depreciación, SUNASS…) quedan en AVALON: ya no se capturan ni se muestran; sus columnas y valores se
 * conservan sin cambios. Visibilidad institucional: con ASSET_VIEW se consulta todo el padrón; las escrituras dependen
 * sólo de su permiso (ASSET_CREATE, ASSET_EDIT, ASSET_DELETE = baja, ASSET_ARCHIVE = archivar / reactivar).
 */
class AssetController extends Controller
{
    private Asset $assetModel;

    public function __construct($request, $response)
    {
        parent::__construct($request, $response);
        $this->assetModel = new Asset();
    }

    /**
     * Listado de bienes patrimoniales
     */
    public function index()
    {
        $this->authorize('ASSET_VIEW');

        $counts = Database::getConnection()->query("SELECT SUM(operational_status = 'ACTIVO') AS activos,
                SUM(operational_status = 'ARCHIVADO') AS archivados, SUM(operational_status = 'DADO_DE_BAJA') AS bajas,
                SUM(operational_status IN ('ACTIVO', 'ARCHIVADO') AND category_id IS NULL) AS sin_categoria FROM `assets`")->fetch();

        $this->render('assets/index', [
            'title' => 'Bienes Patrimoniales',
            'categories' => (new AssetCategory())->active(),
            'responsibles' => (new Responsible())->all(),
            'offices' => (new Office())->all(),
            'locations' => (new Location())->all(),
            'dischargeReasons' => (new DischargeReason())->all(),
            // Migración 009: el archivamiento usa los Motivos de Baja (discharge_reasons) activos
            'archiveReasons' => array_values(array_filter((new DischargeReason())->all(), fn($d) => (int)$d['status'] === 1)),
            'counts' => array_map('intval', $counts ?: []),
            'inventoryCampaign' => $this->assetModel->latestInventoryCampaign(),   // 2026-12-02
            'statusLabels' => Asset::STATUS_LABELS,
            'conditions' => Asset::CONDITIONS,
            // Fase 15: estados de conservación elegibles y sus etiquetas; los motivos de «Para Baja» son los Motivos de Baja
            // activos (los mismos que usa el archivamiento: $archiveReasons)
            'conditionOptions' => Asset::CONDITION_OPTIONS,
            'conditionLabels' => Asset::CONDITION_LABELS,
        ]);
    }

    /**
     * API AJAX: DataTables del lado del servidor. Filtro operational_status: OPERATIVOS (por defecto), ACTIVO, ARCHIVADO,
     * DADO_DE_BAJA o TODOS.
     */
    public function ajaxDatatable()
    {
        $this->authorize('ASSET_VIEW');

        $draw = (int)$this->request->input('draw', 1);
        $start = max(0, (int)$this->request->input('start', 0));
        $length = (int)$this->request->input('length', 25);
        if ($length > 100) $length = 100;
        if ($length < 1) $length = 10;

        $searchArray = $this->request->input('search', []);
        $searchValue = is_array($searchArray) ? mb_substr(trim((string)($searchArray['value'] ?? '')), 0, 100) : '';

        $orderArray = $this->request->input('order', []);
        $colIndex = isset($orderArray[0]['column']) ? (int)$orderArray[0]['column'] : 0;
        $orderDir = isset($orderArray[0]['dir']) ? (string)$orderArray[0]['dir'] : 'desc';
        $columnMap = [0 => 'custom_code', 1 => 'type', 2 => 'category_name', 3 => 'responsible_name', 4 => 'office_name',
                      5 => 'location_name', 6 => 'asset_status', 7 => 'operational_status'];
        $orderCol = $columnMap[$colIndex] ?? 'custom_code';

        $status = (string)$this->request->input('operational_status', 'OPERATIVOS');
        if (!in_array($status, ['OPERATIVOS', 'TODOS', ...Asset::STATUSES], true)) {
            $this->response->error("El filtro 'estado operativo' no es válido.", 422);
            return;
        }

        // 2026-12-02 · Resultado del bien en la campaña de inventario de referencia (abierta o la más reciente)
        $invResult = (string)$this->request->input('inventory_result', '');
        if ($invResult !== '' && !in_array($invResult, Asset::INVENTORY_RESULTS, true)) {
            $this->response->error("El filtro 'resultado de inventario' no es válido.", 422);
            return;
        }
        $campaign = $this->assetModel->latestInventoryCampaign();
        $campaignId = $campaign ? (int)$campaign['id'] : null;

        $result = $this->assetModel->getDatatable($status, $start, $length, $searchValue, $orderCol, $orderDir, $campaignId, $campaignId ? $invResult : '');

        $canEdit = $this->checkPermission('ASSET_EDIT');
        $canDischarge = $this->checkPermission('ASSET_DELETE');
        $canArchive = $this->checkPermission('ASSET_ARCHIVE');
        $conditionClass = ['Nuevo' => 'bg-success text-success', 'Bueno' => 'bg-success text-success', 'Regular' => 'bg-primary text-primary', 'Malo' => 'bg-warning text-warning', 'Chatarra' => 'bg-danger text-danger',
                           'Para Reparación' => 'bg-info text-info', 'Para Baja' => 'bg-dark text-dark'];
        // Fase 9: oficina, ubicación o responsable sin dato en AVALON (pendiente de levantamiento)
        $pending = '<span class="badge bg-warning text-dark bg-opacity-25 fw-normal">PENDIENTE</span>';
        $statusClass = [Asset::STATUS_ACTIVE => 'bg-success text-white', Asset::STATUS_ARCHIVED => 'bg-secondary text-white', Asset::STATUS_DISCHARGED => 'bg-dark text-white'];
        $h = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');

        $formattedData = [];
        foreach ($result['data'] as $asset) {
            $id = (int)$asset['id'];
            $st = $asset['operational_status'];
            $code = $h($asset['custom_code']);
            $brandModel = $h($asset['brand'] ?: 'S/M') . ' - ' . $h($asset['model'] ?: 'S/M');

            $actions = '<div class="d-flex justify-content-center gap-1">';
            $actions .= '<button type="button" class="btn btn-sm btn-light text-secondary rounded-3 btn-detail-asset" data-id="' . $id . '" title="Ver detalle y QR"><i class="fa-solid fa-eye"></i></button>';
            if ($canEdit && $st !== Asset::STATUS_DISCHARGED) {
                $actions .= '<button type="button" class="btn btn-sm btn-light text-primary rounded-3 btn-edit-asset" data-id="' . $id . '" title="Editar"><i class="fa-solid fa-pen-to-square"></i></button>';
            }
            if ($canArchive && $st === Asset::STATUS_ACTIVE) {
                $actions .= '<button type="button" class="btn btn-sm btn-light text-secondary rounded-3 btn-archive-asset" data-id="' . $id . '" data-code="' . $code . '" title="Archivar"><i class="fa-solid fa-box-archive"></i></button>';
            }
            if ($canArchive && $st === Asset::STATUS_ARCHIVED) {
                $actions .= '<button type="button" class="btn btn-sm btn-light text-success rounded-3 btn-reactivate-asset" data-id="' . $id . '" data-code="' . $code . '" title="Reactivar"><i class="fa-solid fa-rotate-left"></i></button>';
            }
            if ($canDischarge && $st !== Asset::STATUS_DISCHARGED) {
                $actions .= '<button type="button" class="btn btn-sm btn-light text-danger rounded-3 btn-discharge-asset" data-id="' . $id . '" data-code="' . $code . '" title="Dar de baja"><i class="fa-solid fa-ban"></i></button>';
            }
            $actions .= '</div>';

            $formattedData[] = [
                'id' => $id,
                'custom_code' => $code,
                'type_info' => '<div class="fw-semibold text-dark">' . $h($asset['type']) . '</div><span class="text-muted small fs-7">' . $brandModel . '</span>',
                'category_name' => $asset['category_name'] !== null ? $h($asset['category_name']) : '<span class="text-muted fst-italic">SIN CATEGORÍA</span>',
                'responsible_name' => trim((string)$asset['responsible_name']) !== '' ? $h(trim((string)$asset['responsible_name'])) : $pending,
                'office_name' => $asset['office_name'] !== null ? $h($asset['office_name']) : $pending,
                'location_name' => $asset['location_name'] !== null ? $h($asset['location_name']) : $pending,
                'status_badge' => '<span class="badge ' . ($conditionClass[$asset['asset_status']] ?? 'bg-secondary text-secondary') . ' bg-opacity-10 py-1.5 px-2.5 rounded-pill fs-8">' . $h($asset['asset_status']) . '</span>',
                'operational_badge' => '<span class="badge ' . ($statusClass[$st] ?? 'bg-light text-dark') . ' py-1.5 px-2.5 rounded-pill fs-8">' . $h(Asset::STATUS_LABELS[$st] ?? $st) . '</span>',
                'inventory_badge' => $this->inventoryBadge($campaignId, $asset, $h),
                'actions' => $actions,
            ];
        }

        $this->response->json([
            'draw' => $draw,
            'recordsTotal' => $result['recordsTotal'],
            'recordsFiltered' => $result['recordsFiltered'],
            'data' => $formattedData
        ]);
    }

    /** 2026-12-02 · Texto del resultado de inventario de un bien: Encontrado / No encontrado / Pendiente / '' (fuera del padrón) */
    private function inventoryLabel(?int $campaignId, array $asset): string
    {
        if (!$campaignId) return '';
        if ($asset['inv_verification_id'] !== null) {
            return (int)$asset['inv_found'] === 1 ? 'Encontrado' : 'No encontrado';
        }
        return in_array($asset['operational_status'], Asset::OPERATIONAL, true) ? 'Pendiente' : '';
    }

    private function inventoryBadge(?int $campaignId, array $asset, callable $h): string
    {
        $label = $this->inventoryLabel($campaignId, $asset);
        if ($label === '') return '<span class="text-muted">—</span>';
        $cls = ['Encontrado' => 'bg-success text-success', 'No encontrado' => 'bg-danger text-danger', 'Pendiente' => 'bg-warning text-warning'][$label];
        $title = trim((string)($asset['inv_observations'] ?? ''));
        return '<span class="badge ' . $cls . ' bg-opacity-10 py-1.5 px-2.5 rounded-pill fs-8"' . ($title !== '' ? ' title="' . $h($title) . '"' : '') . '>' . $h($label) . '</span>';
    }

    // =====================================================================================================
    // Baja, archivamiento y reactivación (Fase 8): operaciones explícitas, transaccionales, con movimiento y auditoría
    // =====================================================================================================

    /**
     * BAJA del bien (ruta conservada POST /bienes/eliminar/{id}, permiso ASSET_DELETE). Fase 8: ya no es una eliminación
     * lógica (deleted_at): el bien pasa a DADO_DE_BAJA con fecha, motivo (catálogo de motivos de baja), documento,
     * observación y usuario; queda consultable. Una segunda baja se rechaza.
     */
    public function delete(array $params)
    {
        $this->authorize('ASSET_DELETE');
        $id = (int)$params['id'];

        $date = trim((string)$this->request->input('discharge_date', ''));
        $reason = strtoupper(trim((string)$this->request->input('discharge_reason', '')));
        $document = trim((string)$this->request->input('discharge_document', ''));
        $observations = trim((string)$this->request->input('discharge_observations', ''));

        $err = Validator::first(
            Validator::date($date, 'baja', true, true),
            $reason === '' ? 'Seleccione el motivo de la baja.' : Validator::code('discharge_reasons', $reason, 'motivo de baja'),
            mb_strlen($document) > 150 ? 'El documento de la baja admite hasta 150 caracteres.' : null,
            mb_strlen($observations) > 2000 ? 'La observación de la baja admite hasta 2000 caracteres.' : null
        );
        if ($err !== null) {
            $this->response->error($err, 422);
            return;
        }

        $userId = (int)Session::get('user_id');
        $db = Database::getConnection();
        $db->beginTransaction();
        try {
            $locked = $this->assetModel->findForUpdate($id);
            if (!$locked) {
                throw new \DomainException('El bien solicitado no existe.', 404);
            }
            if ($locked['operational_status'] === Asset::STATUS_DISCHARGED) {
                throw new \DomainException("El bien {$locked['custom_code']} ya fue dado de baja.", 422);
            }
            $entry = (string)$locked['entry_date'];
            if ($entry !== '' && $entry !== '0000-00-00' && $date < $entry) {
                throw new \DomainException('La fecha de baja no puede ser anterior a la fecha de ingreso del bien.', 422);
            }
            $reasonName = (string)$db->query('SELECT name FROM discharge_reasons WHERE code = ' . $db->quote($reason))->fetchColumn();

            $movementModel = new Movement();
            $before = $movementModel->snapshot($locked);
            $data = ['operational_status' => Asset::STATUS_DISCHARGED, 'discharge_date' => $date, 'discharge_reason' => $reason,
                     'discharge_document' => $document !== '' ? $document : null, 'discharge_observations' => $observations !== '' ? $observations : null,
                     'discharged_at' => date('Y-m-d H:i:s'), 'discharged_by' => $userId];
            $this->assetModel->changeOperationalStatus($id, $locked, $data, 'BAJA');
            $movementModel->record([
                'movement_type' => 'Baja', 'source' => Movement::SOURCE_ADMIN, 'asset_id' => $id, 'movement_date' => $date,
                'origin_responsible_id' => $locked['responsible_id'], 'origin_office_id' => $locked['office_id'],
                'origin_location_id' => $locked['location_id'],
                'reason' => trim("{$reason} - {$reasonName}", ' -'), 'document_reference' => $document,
                'observations' => $observations !== '' ? $observations : 'Baja del bien patrimonial',
                'created_by' => $userId,
                'snapshot_before' => $before, 'snapshot_after' => $movementModel->snapshot(array_merge($locked, $data)),
            ]);
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollBack();
            $this->failOperation($e, 'delete');
            return;
        }

        $this->response->success("Bien dado de baja correctamente. Se conserva en el histórico.");
    }

    /**
     * ARCHIVAR (POST /bienes/archivar/{id}, permiso ASSET_ARCHIVE): sólo un bien ACTIVO. Motivo del catálogo de Motivos de
     * Baja (discharge_reasons, migración 009) y observación opcional. El bien sigue en el padrón y es inventariable.
     */
    public function archive(array $params)
    {
        $this->authorize('ASSET_ARCHIVE');
        $id = (int)$params['id'];

        $reasonId = (int)$this->request->input('archive_reason_id', 0);
        $observations = trim((string)$this->request->input('archive_observations', ''));
        $err = Validator::first(
            $reasonId <= 0 ? 'Seleccione el motivo del archivamiento.' : Validator::reference('discharge_reasons', $reasonId, 'motivo de archivamiento'),
            mb_strlen($observations) > 2000 ? 'La observación del archivamiento admite hasta 2000 caracteres.' : null
        );
        if ($err !== null) {
            $this->response->error($err, 422);
            return;
        }

        $userId = (int)Session::get('user_id');
        $db = Database::getConnection();
        $db->beginTransaction();
        try {
            $locked = $this->assetModel->findForUpdate($id);
            if (!$locked) {
                throw new \DomainException('El bien solicitado no existe.', 404);
            }
            if ($locked['operational_status'] !== Asset::STATUS_ACTIVE) {
                throw new \DomainException("Sólo se puede archivar un bien ACTIVO; el bien {$locked['custom_code']} está "
                    . Asset::STATUS_LABELS[$locked['operational_status']] . '.', 422);
            }
            $reasonName = (string)$db->query('SELECT name FROM discharge_reasons WHERE id = ' . $reasonId)->fetchColumn();

            $movementModel = new Movement();
            $data = ['operational_status' => Asset::STATUS_ARCHIVED, 'archived_at' => date('Y-m-d H:i:s'), 'archived_by' => $userId,
                     'archive_reason_id' => $reasonId, 'archive_observations' => $observations !== '' ? $observations : null];
            $before = $movementModel->snapshot($locked);
            $this->assetModel->changeOperationalStatus($id, $locked, $data, 'ARCHIVAR');
            $movementModel->record([
                'movement_type' => 'Archivamiento', 'source' => Movement::SOURCE_ADMIN, 'asset_id' => $id,
                'origin_responsible_id' => $locked['responsible_id'], 'origin_office_id' => $locked['office_id'],
                'origin_location_id' => $locked['location_id'],
                'reason' => $reasonName, 'observations' => $observations !== '' ? $observations : 'Archivamiento del bien patrimonial',
                'created_by' => $userId,
                'snapshot_before' => $before, 'snapshot_after' => $movementModel->snapshot(array_merge($locked, $data)),
            ]);
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollBack();
            $this->failOperation($e, 'archive');
            return;
        }

        $this->response->success("Bien archivado correctamente.");
    }

    /**
     * REACTIVAR (POST /bienes/reactivar/{id}, permiso ASSET_ARCHIVE): sólo un bien ARCHIVADO vuelve a ACTIVO. Los datos
     * del último archivamiento se conservan en el bien y cada archivamiento / reactivación queda en los movimientos.
     */
    public function reactivate(array $params)
    {
        $this->authorize('ASSET_ARCHIVE');
        $id = (int)$params['id'];
        $observations = trim((string)$this->request->input('observations', ''));
        if (mb_strlen($observations) > 2000) {
            $this->response->error('La observación de la reactivación admite hasta 2000 caracteres.', 422);
            return;
        }

        $userId = (int)Session::get('user_id');
        $db = Database::getConnection();
        $db->beginTransaction();
        try {
            $locked = $this->assetModel->findForUpdate($id);
            if (!$locked) {
                throw new \DomainException('El bien solicitado no existe.', 404);
            }
            if ($locked['operational_status'] !== Asset::STATUS_ARCHIVED) {
                throw new \DomainException("Sólo se puede reactivar un bien ARCHIVADO; el bien {$locked['custom_code']} está "
                    . Asset::STATUS_LABELS[$locked['operational_status']] . '.', 422);
            }
            $movementModel = new Movement();
            $data = ['operational_status' => Asset::STATUS_ACTIVE];
            $before = $movementModel->snapshot($locked);
            $this->assetModel->changeOperationalStatus($id, $locked, $data, 'REACTIVAR');
            $movementModel->record([
                'movement_type' => 'Reactivacion', 'source' => Movement::SOURCE_ADMIN, 'asset_id' => $id,
                'target_responsible_id' => $locked['responsible_id'], 'target_office_id' => $locked['office_id'],
                'target_location_id' => $locked['location_id'],
                'observations' => $observations !== '' ? $observations : 'Reactivación del bien patrimonial',
                'created_by' => $userId,
                'snapshot_before' => $before, 'snapshot_after' => $movementModel->snapshot(array_merge($locked, $data)),
            ]);
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollBack();
            $this->failOperation($e, 'reactivate');
            return;
        }

        $this->response->success("Bien reactivado correctamente.");
    }

    /** Respuesta de error de una operación transaccional: DomainException = regla de negocio (su código HTTP); lo demás, 500 */
    private function failOperation(\Throwable $e, string $op): void
    {
        if ($e instanceof \DomainException) {
            $this->response->error($e->getMessage(), $e->getCode() ?: 422);
            return;
        }
        error_log("AssetController::{$op}: " . $e->getMessage());
        $this->response->error('No se pudo completar la operación. No se guardó ningún cambio.', 500);
    }

    // =====================================================================================================
    // Consulta, ficha, etiqueta y exportación
    // =====================================================================================================

    /**
     * Ficha PDF del bien (incluye los dados de baja: siguen consultables)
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

        QrService::ensureQr($asset);
        $additionalPhotos = $this->assetModel->getAdditionalPhotos($id);
        (new \App\Services\AssetPdfService())->generateFicha($asset, $additionalPhotos);
    }

    /**
     * Etiqueta imprimible con QR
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
     * Exportar el listado de bienes a Excel (.xlsx, antes CSV). Fase 8: columnas operativas (CsvExport::ASSET_HEADER); filtro opcional
     * operational_status (OPERATIVOS por defecto, como el listado; TODOS incluye los dados de baja).
     */
    public function export()
    {
        $this->authorize('ASSET_EXPORT');

        $status = (string)($this->request->query('operational_status') ?? 'OPERATIVOS');
        if (!in_array($status, ['OPERATIVOS', 'TODOS', ...Asset::STATUSES], true)) {
            $status = 'OPERATIVOS';
        }
        // 2026-12-02 · filtro y columna del resultado en la campaña de inventario de referencia
        $invResult = (string)($this->request->query('inventory_result') ?? '');
        if (!in_array($invResult, Asset::INVENTORY_RESULTS, true)) {
            $invResult = '';
        }
        $campaign = $this->assetModel->latestInventoryCampaign();
        $campaignId = $campaign ? (int)$campaign['id'] : null;
        $assets = $this->assetModel->allWithRelations($status === 'TODOS' ? null : $status, $campaignId, $campaignId ? $invResult : '');

        // 2026-11-11: Excel (.xlsx) con formato en lugar de CSV; mismas 22 columnas operativas (CsvExport::ASSET_HEADER)
        $label = match ($status) {
            'OPERATIVOS' => 'Activos y archivados',
            'TODOS' => 'Todos (incluye dados de baja)',
            default => Asset::STATUS_LABELS[$status] ?? $status,
        };
        $byStatus = array_count_values(array_map(fn($a) => Asset::STATUS_LABELS[$a['operational_status']] ?? (string)$a['operational_status'], $assets));
        $heading = ['EPS RIOJA S.A. - OFICINA DE ADMINISTRACIÓN Y FINANZAS - CONTROL PATRIMONIAL', 'PADRÓN DE BIENES PATRIMONIALES',
            'Generado: ' . date('d/m/Y H:i') . ' · Por: ' . (string)(Session::get('user_fullname') ?: Session::get('user_name')),
            'Estado operativo: ' . $label];
        $header = CsvExport::ASSET_HEADER;
        $rows = array_map([CsvExport::class, 'assetRow'], $assets);
        if ($campaignId) {
            $invLabels = ['ENCONTRADO' => 'Encontrado', 'NO_ENCONTRADO' => 'No encontrado', 'PENDIENTE' => 'Pendiente'];
            $heading[] = 'Inventario ' . $campaign['year'] . ': ' . ($invResult !== '' ? $invLabels[$invResult] : 'Todos');
            $header[] = 'Inventario ' . $campaign['year'];
            $header[] = 'Observación de inventario';
            foreach ($assets as $i => $a) {
                $rows[$i][] = $this->inventoryLabel($campaignId, $a);
                $rows[$i][] = (string)($a['inv_observations'] ?? '');
            }
        }
        try {
            $x = new XlsxExport();
            $x->addSheet('Bienes', $heading, $header, $rows);
            $x->addSheet('Resumen', $heading, ['Estado operativo', 'Bienes'],
                array_merge(array_map(fn($k, $v) => [$k, $v], array_keys($byStatus), array_values($byStatus)), [['TOTAL', count($assets)]]),
                [0 => 'text', 1 => 'int'], false);
            $x->send('padron_bienes_' . date('Ymd_His') . '.xlsx');
        } catch (\Throwable $e) {
            error_log('AssetController::export: ' . $e->getMessage());
            http_response_code(500);
            echo 'No se pudo generar el Excel. Intente nuevamente.';
        }
        exit;
    }

    /**
     * API AJAX: detalle completo de un bien (incluye los dados de baja)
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

        $asset['additional_photos'] = $this->assetModel->getAdditionalPhotos($id);
        QrService::ensureQr($asset);

        ob_end_clean();
        $this->response->success("Detalle obtenido", $asset);
    }

    /**
     * API AJAX: id de un bien a partir del código patrimonial (contenido de los QR nuevos) o de la URL de un QR antiguo
     * (…/bienes/ficha/{id}). Incluye los dados de baja (su detalle es consultable).
     */
    public function ajaxGetIdByCode()
    {
        $this->authorize('ASSET_VIEW');
        $code = trim((string)$this->request->input('code', ''));
        if ($code === '') {
            $this->response->error("Código de bien no proporcionado.", 422);
            return;
        }
        $row = $this->assetModel->findByScan($code);
        if (!$row) {
            $this->response->error("No se encontró ningún bien con el código escaneado: " . $code, 404);
            return;
        }
        $this->response->success("Bien encontrado", ['id' => (int)$row['id'], 'custom_code' => $row['custom_code'],
            'operational_status' => $row['operational_status']]);
    }

    // =====================================================================================================
    // Alta y edición
    // =====================================================================================================

    /** Campos operativos opcionales del formulario (texto). Vacío = NULL. */
    private const OPTIONAL_FIELDS = ['brand', 'model', 'serial_number', 'characteristics', 'observations'];
    private const PHOTO_ERROR = 'La fotografía no es válida: debe ser una imagen JPG, PNG o WebP de hasta 5 MB (máx. 8000 px por lado).';

    /**
     * Datos operativos del bien desde la petición, comunes al alta y a la edición. En edición ($current), un campo que NO
     * se envía conserva su valor actual; un campo opcional enviado vacío se guarda como NULL. Los datos administrativos
     * (AVALON) no se leen ni se escriben: conservan su valor.
     */
    private function collectAssetData(?array $current = null): array
    {
        $in = fn(string $f) => $this->request->input($f);   // null si no se envió
        $keep = fn(string $f, $default = '') => $in($f) !== null ? trim((string)$in($f)) : (string)($current[$f] ?? $default);
        $data = [
            'type'           => $keep('type'),
            'category_id'    => $keep('category_id'),
            'entry_date'     => $keep('entry_date'),
            'asset_status'   => $keep('asset_status', 'Bueno'),
            'responsible_id' => (int)$keep('responsible_id', 0),
            'office_id'      => (int)$keep('office_id', 0),
            'location_id'    => (int)$keep('location_id', 0),
        ];
        $data['category_id'] = $data['category_id'] !== '' ? (int)$data['category_id'] : null;
        // Fase 9: oficina, responsable y ubicación pueden estar PENDIENTES (NULL); 0 / vacío = sin valor
        foreach (Asset::PENDING_REFS as $f) {
            $data[$f] = $data[$f] > 0 ? $data[$f] : null;
        }
        // Fase 3: una fecha 0000-00-00 heredada (el navegador la muestra vacía) no se pierde por editar el bien
        if ($data['entry_date'] === '' && ($current['entry_date'] ?? null) === '0000-00-00') {
            $data['entry_date'] = '0000-00-00';
        }
        foreach (self::OPTIONAL_FIELDS as $f) {
            $v = $in($f);
            if ($v === null) {
                $v = $current[$f] ?? null;
            } else {
                $v = trim((string)$v);
                $v = $v === '' ? null : $v;
            }
            $data[$f] = $v;
        }
        // Fase 15 · Motivo de baja de la condición «Para Baja» (assets.condition_reason_id → discharge_reasons). Sólo se
        // guarda mientras la condición sea «Para Baja»: con cualquier otra condición se descarta lo enviado y queda NULL.
        // Es independiente de archive_reason_id (archivamiento real) y de discharge_reason (baja real), que no se tocan.
        $reasonIn = $in('condition_reason_id');
        $reason = $reasonIn === null ? ($current['condition_reason_id'] ?? null) : ((int)$reasonIn > 0 ? (int)$reasonIn : null);
        $data['condition_reason_id'] = $data['asset_status'] === Asset::CONDITION_FOR_DISCHARGE ? $reason : null;
        return $data;
    }

    /**
     * Código patrimonial: obligatorio, texto (conserva ceros a la izquierda), sin espacios internos, hasta 50 caracteres,
     * único entre TODOS los bienes (incluidos archivados y dados de baja). Nunca se genera automáticamente.
     */
    private function validateCode(string $code): ?string
    {
        if ($code === '') {
            return 'El código patrimonial es obligatorio.';
        }
        if (!preg_match(Asset::CODE_PATTERN, $code)) {
            return 'El código patrimonial sólo admite letras, números y los caracteres . _ - / (sin espacios), hasta 50 caracteres.';
        }
        $st = Database::getConnection()->prepare('SELECT `operational_status` FROM `assets` WHERE `custom_code` = :c LIMIT 1');
        $st->execute(['c' => $code]);
        $existing = $st->fetchColumn();
        if ($existing !== false) {
            return $existing === Asset::STATUS_DISCHARGED
                ? 'El código patrimonial ingresado pertenece a un bien dado de baja; no puede reutilizarse.'
                : 'El código patrimonial ingresado ya está registrado.';
        }
        return null;
    }

    /**
     * API AJAX: ALTA manual de un bien. Obligatorios: código, nombre, categoría, oficina, ubicación, responsable,
     * condición y fecha de ingreso. Estado inicial ACTIVO. Registra el movimiento de Alta en la misma transacción.
     */
    public function ajaxSave()
    {
        $this->authorize('ASSET_CREATE');

        $code = trim((string)$this->request->input('custom_code', ''));
        if (($err = $this->validateCode($code)) !== null) {
            $this->response->error($err, 422);
            return;
        }
        $assetData = ['custom_code' => $code] + $this->collectAssetData();
        if (($invalid = $this->validateAssetInput($assetData)) !== null) {
            $this->response->error($invalid, 422);
            return;
        }
        $assetData += [
            'operational_status' => Asset::STATUS_ACTIVE,
            'main_photo' => null,
            'created_by' => Session::get('user_id'),
            'status'     => 1,
        ];

        // Fotos (se validan y guardan antes; si la transacción falla se borran)
        [$mainPhoto, $additionalPhotos, $photoError] = $this->collectPhotos();
        if ($photoError !== null) {
            $this->response->error($photoError, 422);
            return;
        }
        $assetData['main_photo'] = $mainPhoto;
        $newFiles = array_merge($mainPhoto ? [$mainPhoto] : [], $additionalPhotos);

        // §3.4: alta + fotos + movimiento de alta, todo o nada
        $db = Database::getConnection();
        $db->beginTransaction();
        try {
            $assetId = $this->assetModel->create($assetData);
            if ($assetId <= 0) {
                throw new \RuntimeException('create() no devolvió id');
            }
            if ($additionalPhotos) {
                $this->assetModel->savePhotos($assetId, $additionalPhotos);
            }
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
            if ($e instanceof \PDOException && ($e->errorInfo[1] ?? 0) === 1062) {
                // Otra sesión registró el mismo código entre la validación y el INSERT (índice único)
                $this->response->error('El código patrimonial ingresado ya está registrado.', 422);
                return;
            }
            error_log('AssetController::ajaxSave: ' . $e->getMessage());
            $this->response->error("Ocurrió un error al registrar el bien patrimonial.", 500);
            return;
        }

        // Fase 3: el QR se genera DESPUÉS de confirmar el alta. Fase 8: localmente, con el código patrimonial como contenido.
        try {
            $qrAsset = ['id' => $assetId, 'custom_code' => $code, 'qr_code' => ''];
            QrService::ensureQr($qrAsset);
        } catch (\Throwable $e) {
            error_log('AssetController::ajaxSave (QR): ' . $e->getMessage());
        }

        $this->response->success("Bien patrimonial registrado exitosamente.", ['id' => $assetId]);
    }

    /** Borra archivos recién subidos (rutas públicas /…/assets/uploads/…) cuando la transacción no se confirmó */
    private function deleteUploadedFiles(array $publicPaths): void
    {
        foreach ($publicPaths as $p) {
            $file = \App\Services\UploadPaths::uploaded((string)$p);
            if ($p && is_file($file)) {
                @unlink($file);
            }
        }
    }

    /**
     * API AJAX: EDICIÓN de un bien. Fase 8: el código patrimonial no se modifica (identifica al bien en AVALON, en el QR y
     * en el inventario; su corrección queda como trámite administrativo pendiente de definir) y un bien DADO DE BAJA no se
     * edita (sólo histórico). Un bien ARCHIVADO sí puede editarse.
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
        if ($asset['operational_status'] === Asset::STATUS_DISCHARGED) {
            $this->response->error("El bien {$asset['custom_code']} está DADO DE BAJA: sólo puede consultarse.", 422);
            return;
        }
        $sentCode = $this->request->input('custom_code');
        if ($sentCode !== null && trim((string)$sentCode) !== (string)$asset['custom_code']) {
            $this->response->error('El código patrimonial no puede modificarse.', 422);
            return;
        }

        $assetData = $this->collectAssetData($asset);

        // Fase 5: motivo / documento del movimiento (opcionales) y ficha de concurrencia (updated_at visto por el usuario)
        [$reason, $document, $err] = $this->movementInputs();
        if ($err !== null) {
            $this->response->error($err, 422);
            return;
        }
        $expectedUpdatedAt = $this->request->input('expected_updated_at');
        $expectedUpdatedAt = ($expectedUpdatedAt === null || $expectedUpdatedAt === '') ? null : (string)$expectedUpdatedAt;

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

        // §3.4: movimientos + actualización + fotos, todo o nada
        $db = Database::getConnection();
        $db->beginTransaction();
        $conflict = false;
        try {
            // Fase 5: fila bloqueada; los movimientos se calculan sobre el estado REAL del bien en este instante
            $locked = $this->assetModel->findForUpdate($id);
            if (!$locked) {
                throw new \DomainException('El bien patrimonial solicitado no existe.', 404);
            }
            if ($locked['operational_status'] === Asset::STATUS_DISCHARGED) {
                throw new \DomainException("El bien {$locked['custom_code']} fue dado de baja: sólo puede consultarse.", 422);
            }
            // Fase 5: concurrencia (409 si otro usuario lo modificó mientras se editaba)
            if ($expectedUpdatedAt !== null && $expectedUpdatedAt !== (string)$locked['updated_at']) {
                $conflict = true;
                throw new \DomainException('conflicto', 409);
            }
            $movementModel = new Movement();
            $before = $movementModel->snapshot($locked);
            $after = $movementModel->snapshot(array_merge($locked, $assetData));
            $common = ['source' => Movement::SOURCE_ADMIN, 'asset_id' => $id, 'reason' => $reason, 'document_reference' => $document,
                       'created_by' => (int)Session::get('user_id'), 'snapshot_before' => $before, 'snapshot_after' => $after];

            if ((int)$locked['responsible_id'] !== (int)$assetData['responsible_id']) {   // Fase 9: NULL (pendiente) = 0
                $movementModel->record($common + [
                    'movement_type' => 'Cambio Responsable',
                    'origin_responsible_id' => $locked['responsible_id'], 'target_responsible_id' => $assetData['responsible_id'],
                    'observations' => 'Reasignación de custodia de bienes patrimoniales',
                ]);
            }
            if ((int)$locked['office_id'] !== (int)$assetData['office_id'] || (int)$locked['location_id'] !== (int)$assetData['location_id']) {
                $movementModel->record($common + [
                    'movement_type' => 'Cambio Ubicacion',
                    'origin_office_id' => $locked['office_id'], 'target_office_id' => $assetData['office_id'],
                    'origin_location_id' => $locked['location_id'], 'target_location_id' => $assetData['location_id'],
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
            $this->failOperation($e, 'ajaxUpdate');
            return;
        }

        $this->response->success("Bien patrimonial actualizado correctamente.");
    }

    /**
     * Validación de servidor de los datos operativos (alta y edición). Devuelve el primer error o null.
     * $current: fila actual en edición; las reglas que podrían chocar con datos heredados (referencias hoy inactivas,
     * fechas 0000-00-00) sólo se aplican a los valores que cambian.
     */
    private function validateAssetInput(array $data, ?array $current = null): ?string
    {
        $changed = fn(string $f) => $current === null || (string)($current[$f] ?? '') !== (string)($data[$f] ?? '');

        if ($data['type'] === '') {
            return 'El nombre del bien es obligatorio.';
        }
        // Categoría: obligatoria en el alta. En edición, un bien heredado puede seguir SIN CATEGORÍA, pero una categoría
        // asignada no se puede quitar.
        if ($data['category_id'] === null && ($current === null || $current['category_id'] !== null)) {
            return 'Seleccione la categoría del bien.';
        }
        // Fase 15 · Estado de conservación: un valor NUEVO (alta o cambio) debe ser una de las opciones elegibles; un valor
        // existente fuera de ellas (p. ej. «Para Reparación» o «Chatarra») se conserva mientras no se cambie.
        $err = Validator::first(
            Validator::maxLengths('assets', $data),
            $changed('asset_status') ? Validator::inList($data['asset_status'], array_keys(Asset::CONDITION_OPTIONS), 'estado de conservación')
                                     : Validator::inList($data['asset_status'], Asset::CONDITIONS, 'estado de conservación'),
            $changed('entry_date') ? Validator::date($data['entry_date'], 'ingreso', true, true) : null
        );
        if ($err !== null) {
            return $err;
        }
        // Fase 15 · «Para Baja» exige un motivo de baja válido (existente, activo y no eliminado en discharge_reasons; el que
        // el bien ya tiene se acepta aunque hoy esté inactivo). Un bien que YA estaba «Para Baja» sin motivo (dato de AVALON)
        // puede editarse sin inventarle uno; al pasar a «Para Baja» el motivo es obligatorio.
        if ($data['asset_status'] === Asset::CONDITION_FOR_DISCHARGE) {
            $becomesForDischarge = $current === null || $current['asset_status'] !== Asset::CONDITION_FOR_DISCHARGE;
            if ($data['condition_reason_id'] === null) {
                if ($becomesForDischarge) {
                    return 'Seleccione el motivo de baja del estado de conservación PARA BAJA.';
                }
            } elseif (($e = Validator::reference('discharge_reasons', $data['condition_reason_id'], 'motivo de baja', true,
                    $current['condition_reason_id'] ?? null)) !== null) {
                return $e;
            }
        }

        // Referencias: deben existir, no estar dadas de baja y estar activas (salvo que sean las que el bien ya tiene)
        $refs = ['category_id' => ['asset_categories', 'categoría'], 'responsible_id' => ['responsibles', 'responsable'],
                 'office_id' => ['offices', 'oficina'], 'location_id' => ['locations', 'ubicación']];
        foreach ($refs as $f => [$table, $label]) {
            if ($f === 'category_id' && $data[$f] === null) {
                continue;
            }
            // Fase 9: obligatorias en el alta. En edición, un bien con la asignación PENDIENTE (sin dato en AVALON) puede
            // seguir pendiente; una asignación existente no se puede quitar.
            if ($data[$f] === null && $current !== null && $current[$f] === null) {
                continue;
            }
            if (($e = Validator::reference($table, $data[$f], $label, true, $current[$f] ?? null)) !== null) {
                return $e;
            }
        }
        return null;
    }

    /**
     * Fase 3 · Fotos del formulario (main_photo y photos[]). Si se envió un archivo y no es una imagen válida
     * (contenido real, tipo, tamaño, error de subida) se devuelve el error para responder 422. Ante un error se borran
     * las fotos de esta petición que ya se guardaron.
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
     * Filtros: type, source, from, to (AAAA-MM-DD), user_id. Paginado (page, per_page ≤ 100). Incluye los dados de baja.
     */
    public function ajaxHistory(array $params)
    {
        $this->authorize('ASSET_VIEW');
        $id = (int)($params['id'] ?? 0);

        $stmt = Database::getConnection()->prepare('SELECT `id`, `custom_code`, `operational_status` FROM `assets` WHERE `id` = :id');
        $stmt->execute(['id' => $id]);
        $asset = $stmt->fetch(\PDO::FETCH_ASSOC);
        if (!$asset) {
            $this->response->error('El bien patrimonial solicitado no existe.', 404);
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
            'asset'    => ['id' => (int)$asset['id'], 'custom_code' => $asset['custom_code'], 'operational_status' => $asset['operational_status'],
                           'dado_de_baja' => $asset['operational_status'] === Asset::STATUS_DISCHARGED],
            'total'    => $result['total'],
            'page'     => $page,
            'per_page' => $perPage,
            'rows'     => $result['rows'],
        ]);
    }
}
