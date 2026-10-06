<?php

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Core\Session;
use App\Core\Validator;
use App\Models\Asset;
use App\Models\InventoryCampaign;
use App\Models\InventoryVerification;
use App\Models\Office;
use App\Models\Responsible;
use App\Models\Location;
use App\Services\QrService;
use App\Services\ImageUploadService;
use PDO;

class InventoryController extends Controller
{
    private InventoryCampaign $campaignModel;
    private InventoryVerification $verificationModel;
    private Asset $assetModel;

    public function __construct($request, $response)
    {
        parent::__construct($request, $response);
        $this->campaignModel = new InventoryCampaign();
        $this->verificationModel = new InventoryVerification();
        $this->assetModel = new Asset();
    }

    /**
     * Vista Principal: Módulo de Toma de Inventario Físico
     */
    public function index()
    {
        $this->authorize('INVENTORY_VIEW');

        // Campañas existentes
        $campaigns = $this->campaignModel->getAllOrdered();

        // Determinar campaña activa (de sesión o la más reciente abierta)
        $activeCampaignId = Session::get('active_inventory_campaign_id');
        $activeCampaign = null;

        if ($activeCampaignId) {
            $activeCampaign = $this->campaignModel->find($activeCampaignId);
        }

        if (!$activeCampaign) {
            $activeCampaign = $this->campaignModel->getActiveCampaign();
            if (!$activeCampaign && !empty($campaigns)) {
                $activeCampaign = $campaigns[0];
            }
            if ($activeCampaign) {
                Session::set('active_inventory_campaign_id', (int)$activeCampaign['id']);
            }
        }

        // Estadísticas de la campaña activa
        $stats = $activeCampaign ? $this->campaignModel->getCampaignStats((int)$activeCampaign['id']) : [
            'total_assets'   => 0,
            'verified_count' => 0,
            'found_count'    => 0,
            'missing_count'  => 0,
            'pending_count'  => 0,
            'progress_pct'   => 0,
            'status_bueno'   => 0,
            'status_regular' => 0,
            'status_malo'    => 0,
            'status_chatarra' => 0
        ];

        // Catálogos para filtros rápidos y reasignación en campo
        $officeModel = new Office();
        $responsibleModel = new Responsible();
        $locationModel = new Location();

        $offices      = $officeModel->all();
        $responsibles = $responsibleModel->all();
        $locations    = $locationModel->all();

        $csrfToken = Session::csrfToken();

        $this->render('inventories/index', [
            'title'          => 'Toma de Inventario Físico Anual',
            'campaigns'      => $campaigns,
            'activeCampaign' => $activeCampaign,
            'stats'          => $stats,
            'offices'        => $offices,
            'responsibles'   => $responsibles,
            'locations'      => $locations,
            'csrf_token'     => $csrfToken
        ]);
    }

    /**
     * API AJAX: Cambiar campaña activa en sesión
     */
    public function ajaxSetCampaign(array $params)
    {
        $this->authorize('INVENTORY_VIEW');
        $id = (int)$params['id'];
        $campaign = $this->campaignModel->find($id);

        if (!$campaign) {
            $this->response->error('Campaña no encontrada', 404);
            return;
        }

        Session::set('active_inventory_campaign_id', $id);
        $this->response->success('Campaña seleccionada con éxito', [
            'campaign' => $campaign,
            'stats'    => $this->campaignModel->getCampaignStats($id)
        ]);
    }

    /**
     * API AJAX: Crear nueva campaña anual de inventario
     */
    public function ajaxCreateCampaign()
    {
        $this->authorize('INVENTORY_CREATE');

        $year        = (int)$this->request->input('year');
        $title       = trim($this->request->input('title', ''));
        $description = trim($this->request->input('description', ''));
        $startDate   = $this->request->input('start_date', date('Y-m-d'));

        if ($year < 2000 || $year > 2100) {
            $this->response->error('Por favor especifique un año válido (ej. 2026).');
            return;
        }
        // Fase 2: fecha de inicio real y longitudes según el esquema
        $err = Validator::first(
            Validator::date((string)$startDate, 'inicio de la campaña', true),
            Validator::maxLengths('inventory_campaigns', ['title' => $title])
        );
        if ($err !== null) {
            $this->response->error($err, 422);
            return;
        }

        if (empty($title)) {
            $title = "Inventario Físico Anual {$year}";
        }

        // Verificar si el año ya existe
        $existing = $this->campaignModel->findByYear($year);
        if ($existing) {
            $this->response->error("Ya existe una campaña registrada para el año fiscal {$year}.");
            return;
        }

        try {
            $id = $this->campaignModel->create([
                'year'        => $year,
                'title'       => $title,
                'description' => $description,
                'start_date'  => $startDate,
                'status'      => 'OPEN',
                'created_by'  => Session::get('user_id')
            ]);

            Session::set('active_inventory_campaign_id', $id);

            // Log de auditoría
            $this->logAudit('CREATE_CAMPAIGN', 'inventory_campaigns', $id, "Campaña creada: {$title} ({$year})");

            $this->response->success("Campaña de inventario '{$title}' aperturada correctamente.", [
                'campaign_id' => $id,
                'year'        => $year
            ]);
        } catch (\Exception $e) {
            error_log('InventoryController::createCampaign: ' . $e->getMessage());   // §2.12
            $this->response->error("No se pudo crear la campaña. Intente nuevamente o contacte al administrador.");
        }
    }

    /**
     * API AJAX: Buscar bien por código QR, ID o texto para inspección en campo
     */
    public function ajaxScanSearch()
    {
        $this->authorize('INVENTORY_VIEW');

        $query      = trim((string)($this->request->input('query') ?? $this->request->query('query', '')));
        $assetId    = (int)($this->request->input('asset_id') ?? $this->request->query('asset_id', 0));
        $campaignId = (int)($this->request->input('campaign_id') ?? $this->request->query('campaign_id', Session::get('active_inventory_campaign_id')));
        if ($campaignId <= 0) {
            $activeCamp = $this->campaignModel->getActiveCampaign();
            $campaignId = $activeCamp ? (int)$activeCamp['id'] : 0;
        }

        $asset = null;

        if ($assetId > 0) {
            $asset = $this->assetModel->findWithRelations($assetId);
        } elseif (!empty($query)) {
            // Si el QR viene con URL completa, extraer el código o ID final
            if (preg_match('/(?:detalle|bienes|ficha)\/([0-9]+)/i', $query, $matches)) {
                $asset = $this->assetModel->findWithRelations((int)$matches[1]);
            } else {
                // Buscar por custom_code exacto o serie
                $stmt = Database::getConnection()->prepare("
                    SELECT id FROM assets 
                    WHERE (custom_code = :q1 OR serial_number = :q2) AND deleted_at IS NULL 
                    LIMIT 1
                ");
                $stmt->execute(['q1' => $query, 'q2' => $query]);
                $foundId = $stmt->fetchColumn();

                if ($foundId) {
                    $asset = $this->assetModel->findWithRelations((int)$foundId);
                } else {
                    // Contar cuántos coinciden con la búsqueda por nombre/marca/modelo/serie/código
                    $likeQ = "%{$query}%";
                    $stmtCount = Database::getConnection()->prepare("
                        SELECT COUNT(*) FROM assets 
                        WHERE (custom_code LIKE :q1 OR serial_number LIKE :q2 OR type LIKE :q3 OR brand LIKE :q4 OR model LIKE :q5 OR characteristics LIKE :q6) 
                          AND deleted_at IS NULL
                    ");
                    $stmtCount->execute([
                        'q1' => $likeQ, 'q2' => $likeQ, 'q3' => $likeQ, 
                        'q4' => $likeQ, 'q5' => $likeQ, 'q6' => $likeQ
                    ]);
                    $matchCount = (int)$stmtCount->fetchColumn();

                    if ($matchCount === 1) {
                        $stmtSingle = Database::getConnection()->prepare("
                            SELECT id FROM assets 
                            WHERE (custom_code LIKE :q1 OR serial_number LIKE :q2 OR type LIKE :q3 OR brand LIKE :q4 OR model LIKE :q5 OR characteristics LIKE :q6) 
                              AND deleted_at IS NULL 
                            LIMIT 1
                        ");
                        $stmtSingle->execute([
                            'q1' => $likeQ, 'q2' => $likeQ, 'q3' => $likeQ, 
                            'q4' => $likeQ, 'q5' => $likeQ, 'q6' => $likeQ
                        ]);
                        $singleId = $stmtSingle->fetchColumn();
                        $asset = $singleId ? $this->assetModel->findWithRelations((int)$singleId) : null;
                    } elseif ($matchCount > 1) {
                        // Múltiples coincidencias: avisar al frontend para abrir modal de selección
                        $this->response->success("Múltiples bienes encontrados ({$matchCount})", [
                            'multiple' => true,
                            'count'    => $matchCount,
                            'query'    => $query
                        ]);
                        return;
                    }
                }
            }
        }

        if (!$asset) {
            $this->response->error("No se encontró ningún bien patrimonial que coincida con '{$query}'.", 404);
            return;
        }

        // Asegurar que el código QR exista físicamente y en BD para impresión instantánea
        QrService::ensureQr($asset);

        // Verificación en la campaña actual si existe
        $currentVerification = $campaignId ? $this->verificationModel->getByCampaignAndAsset($campaignId, (int)$asset['id']) : null;

        // Historial multianual de inventarios previos
        $history = $this->verificationModel->getHistoryByAsset((int)$asset['id']);

        $this->response->success("Bien encontrado", [
            'multiple'             => false,
            'asset'                => $asset,
            'current_verification' => $currentVerification,
            'history'              => $history
        ]);
    }

    /**
     * API AJAX: Búsqueda avanzada en catálogo de bienes para toma de inventario físico
     */
    public function ajaxSearchCatalog()
    {
        $this->authorize('INVENTORY_VIEW');

        $query         = trim((string)($this->request->input('query') ?? $this->request->query('query', '')));
        $officeId      = (int)($this->request->input('office_id') ?? $this->request->query('office_id', 0));
        $responsibleId = (int)($this->request->input('responsible_id') ?? $this->request->query('responsible_id', 0));
        $statusFilter  = trim((string)($this->request->input('status_filter') ?? $this->request->query('status_filter', '')));
        $campaignId    = (int)($this->request->input('campaign_id') ?? $this->request->query('campaign_id', Session::get('active_inventory_campaign_id')));
        if ($campaignId <= 0) {
            $activeCamp = $this->campaignModel->getActiveCampaign();
            $campaignId = $activeCamp ? (int)$activeCamp['id'] : 0;
        }

        $sql = "
            SELECT 
                a.id,
                a.custom_code,
                a.type,
                a.brand,
                a.model,
                a.serial_number,
                a.characteristics,
                a.asset_status,
                a.main_photo,
                o.name as office_name,
                CONCAT(COALESCE(r.names, ''), ' ', COALESCE(r.surnames, '')) as responsible_name,
                iv.id as verification_id,
                iv.found as verification_found,
                iv.asset_status as verification_status,
                iv.verified_at,
                u.full_name as verified_by_name
            FROM assets a
            LEFT JOIN offices o ON a.office_id = o.id
            LEFT JOIN responsibles r ON a.responsible_id = r.id
            LEFT JOIN inventory_verifications iv ON a.id = iv.asset_id AND iv.campaign_id = :campaign_id
            LEFT JOIN users u ON iv.verified_by = u.id
            WHERE a.deleted_at IS NULL
        ";

        $params = ['campaign_id' => $campaignId];

        if (!empty($query)) {
            $sql .= " AND (
                a.type LIKE :q1 
                OR a.custom_code LIKE :q2 
                OR a.brand LIKE :q3 
                OR a.model LIKE :q4 
                OR a.serial_number LIKE :q5 
                OR a.characteristics LIKE :q6
            )";
            $likeTerm = "%{$query}%";
            $params['q1'] = $likeTerm;
            $params['q2'] = $likeTerm;
            $params['q3'] = $likeTerm;
            $params['q4'] = $likeTerm;
            $params['q5'] = $likeTerm;
            $params['q6'] = $likeTerm;
        }

        if ($officeId > 0) {
            $sql .= " AND a.office_id = :office_id";
            $params['office_id'] = $officeId;
        }

        if ($responsibleId > 0) {
            $sql .= " AND a.responsible_id = :responsible_id";
            $params['responsible_id'] = $responsibleId;
        }

        if ($statusFilter === 'VERIFIED') {
            $sql .= " AND iv.id IS NOT NULL";
        } elseif ($statusFilter === 'PENDING') {
            $sql .= " AND iv.id IS NULL";
        }

        $sql .= " ORDER BY a.type ASC, a.custom_code ASC LIMIT 60";

        $stmt = Database::getConnection()->prepare($sql);
        $stmt->execute($params);
        $results = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        $this->response->success("Bienes encontrados", [
            'results' => $results,
            'count'   => count($results)
        ]);
    }

    /**
     * API AJAX: Registrar verificación física en la campaña activa
     */
    public function ajaxVerify()
    {
        $this->authorize('INVENTORY_EDIT');

        $campaignId = (int)$this->request->input('campaign_id');
        $assetId    = (int)$this->request->input('asset_id');

        if (!$campaignId || !$assetId) {
            $this->response->error('Datos incompletos para registrar la verificación.');
            return;
        }

        $asset = $this->assetModel->find($assetId);
        if (!$asset) {
            $this->response->error('El bien patrimonial no existe.');
            return;
        }
        // §3.2: sólo se registra en una campaña existente y abierta
        if (!$this->isCampaignOpen($campaignId)) {
            $this->response->error('La campaña de inventario no existe o está cerrada.', 422);
            return;
        }

        $officeId      = (int)$this->request->input('office_id');
        $responsibleId = (int)$this->request->input('responsible_id');
        $assetStatus   = $this->request->input('asset_status') ?: ($asset['asset_status'] ?? 'Bueno');
        $foundRaw      = (string)$this->request->input('found', '1');
        $found         = (int)$foundRaw;
        $observations  = trim((string)$this->request->input('observations', ''));

        // Lista blanca: mismos valores que assets.asset_status / inventory_verifications.asset_status
        if (!in_array($assetStatus, Asset::CONDITIONS, true)) {
            $this->response->error('Estado de conservación no válido.', 422);
            return;
        }
        // Fase 2: antes un valor no numérico se convertía en 0 (Faltante) en silencio
        if (!in_array($foundRaw, ['0', '1'], true)) {
            $this->response->error('Valor de constatación no válido.', 422);
            return;
        }
        // Fase 2: oficina y custodio constatados deben existir y estar activos (salvo que sean los que ya tiene el bien)
        $err = Validator::first(
            $officeId > 0 ? Validator::reference('offices', $officeId, 'oficina', true, $asset['office_id']) : null,
            $responsibleId > 0 ? Validator::reference('responsibles', $responsibleId, 'custodio', true, $asset['responsible_id']) : null
        );
        if ($err !== null) {
            $this->response->error($err, 422);
            return;
        }

        // Manejar foto tomada en campo (subida de archivo o captura de cámara/webcam)
        $newPhotoPath = null;
        // §2.8: se valida el contenido real de la imagen (no la extensión) y se guarda re-codificada
        if (isset($_FILES['photo']) && $_FILES['photo']['error'] !== UPLOAD_ERR_NO_FILE) {
            $newPhotoPath = ImageUploadService::fromUpload($_FILES['photo'], 'asset_field_' . $assetId);
            if ($newPhotoPath === null) {
                $this->response->error('La foto no es una imagen JPG, PNG o WebP válida de hasta 5 MB.', 422);
                return;
            }
        } elseif (!empty($_POST['photo_base64'])) {
            $newPhotoPath = ImageUploadService::fromDataUri((string)$_POST['photo_base64'], 'asset_cam_' . $assetId);
            if ($newPhotoPath === null) {
                $this->response->error('La captura no es una imagen JPG, PNG o WebP válida de hasta 5 MB.', 422);
                return;
            }
        }

        // Datos para la tabla de verificaciones de la campaña
        $data = [
            'found'          => $found,
            'asset_status'   => $assetStatus,
            'office_id'      => $officeId > 0 ? $officeId : ($asset['office_id'] ?? null),
            'responsible_id' => $responsibleId > 0 ? $responsibleId : ($asset['responsible_id'] ?? null),
            'observations'   => $observations
        ];

        $userId = (int)Session::get('user_id');
        $db = Database::getConnection();
        $db->beginTransaction();
        try {
            $success = $this->verificationModel->verify($campaignId, $assetId, $data, $userId);
            // Un bien FALTANTE no se encontró: no se modifica su estado, custodio ni ubicación en el padrón
            if ($success && $found === 1) {
                // Actualizar datos del bien (estado de conservación, oficina, responsable y foto constatados en campo)
                $updAsset = [
                    'asset_status' => $assetStatus
                ];
                if ($officeId > 0) {
                    $updAsset['office_id'] = $officeId;
                }
                if ($responsibleId > 0) {
                    $updAsset['responsible_id'] = $responsibleId;
                }
                if ($newPhotoPath) {
                    $updAsset['main_photo'] = $newPhotoPath;
                }
                $this->registerFieldMovements($asset, $responsibleId, $officeId, $campaignId, $userId);
                $this->assetModel->update($assetId, $updAsset);
            }
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollBack();
            error_log('InventoryController::ajaxVerify: ' . $e->getMessage());
            $success = false;
        }

        if ($success) {

            // Generar y asegurar físicamente el código QR para el bien
            $freshAsset = $this->assetModel->findWithRelations($assetId);
            QrService::ensureQr($freshAsset);

            // Año de la campaña para la etiqueta térmica
            $campaign = $this->campaignModel->find($campaignId);
            $campaignYear = $campaign['year'] ?? date('Y');
            $labelUrl = BASE_URL . "/bienes/etiqueta/{$assetId}?print=true&year={$campaignYear}";

            // Log de auditoría
            $this->logAudit('VERIFY_ASSET', 'inventory_verifications', $assetId, "Bien {$asset['custom_code']} inventariado en campaña {$campaignId}");

            // Devolver estadísticas actualizadas y enlace para impresión térmica
            $stats = $this->campaignModel->getCampaignStats($campaignId);

            $this->response->success("Bien patrimonial '{$asset['custom_code']}' inventariado correctamente.", [
                'stats'     => $stats,
                'asset'     => $freshAsset,
                'label_url' => $labelUrl
            ]);
        } else {
            $this->response->error('Ocurrió un error al guardar la verificación física.');
        }
    }

    /**
     * API AJAX: Revertir verificación (volver a estado Pendiente)
     */
    public function ajaxRevert()
    {
        if (!$this->checkPermission('INVENTORY_EDIT') && !$this->checkPermission('INVENTORY_DELETE')) {
            $this->response->error('No cuenta con permisos para revertir la verificación física.', 403);
            return;
        }

        $campaignId = (int)$this->request->input('campaign_id');
        $assetId    = (int)$this->request->input('asset_id');

        if (!$campaignId || !$assetId) {
            $this->response->error('Parámetros insuficientes.');
            return;
        }
        if (!$this->isCampaignOpen($campaignId)) {
            $this->response->error('La campaña de inventario no existe o está cerrada.', 422);
            return;
        }

        $success = $this->verificationModel->revert($campaignId, $assetId);

        if ($success) {
            $this->logAudit('REVERT_VERIFY', 'inventory_verifications', $assetId, "Verificación revertida para bien ID {$assetId} en campaña {$campaignId}");
            $stats = $this->campaignModel->getCampaignStats($campaignId);
            $this->response->success('Se ha restablecido el bien a estado Pendiente.', [
                'stats' => $stats
            ]);
        } else {
            $this->response->error('No se pudo revertir la verificación.');
        }
    }

    /**
     * API AJAX: Datos para el DataTable de la campaña
     */
    public function ajaxDatatable()
    {
        $this->authorize('INVENTORY_VIEW');

        try {
            $campaignId = (int)$this->request->input('campaign_id', Session::get('active_inventory_campaign_id'));
            if ($campaignId <= 0) {
                $activeCamp = $this->campaignModel->getActiveCampaign();
                $campaignId = $activeCamp ? (int)$activeCamp['id'] : 0;
            }

            $draw       = (int)$this->request->input('draw', 1);
            // §3.2: DataTables envía -1 para "Todos"; se acota a 1–500 y start ≥ 0 (antes: LIMIT -1 → error SQL)
            $start      = max(0, (int)$this->request->input('start', 0));
            $length     = (int)$this->request->input('length', 25);
            $length     = ($length < 1 || $length > 500) ? 500 : $length;
            
            $searchRaw = $this->request->input('search');
            $search = is_array($searchRaw) ? ($searchRaw['value'] ?? '') : (string)($searchRaw ?? '');
            if (empty($search)) {
                $search = (string)$this->request->input('search_custom', '');
            }
            
            $filters = [
                'verification_status' => $this->request->input('verification_status'),
                'office_id'           => $this->request->input('office_id'),
                'responsible_id'      => $this->request->input('responsible_id'),
                'search'              => trim($search)
            ];

            $totalRecords = (int)Database::getConnection()->query("SELECT COUNT(*) FROM assets WHERE deleted_at IS NULL")->fetchColumn();
            $filteredRecords = $this->verificationModel->countAssetsByCampaign($campaignId, $filters);
            $assets = $this->verificationModel->getAssetsByCampaign($campaignId, $filters, $length, $start);

            $campaign = $campaignId > 0 ? $this->campaignModel->find($campaignId) : null;
            $campaignYear = $campaign['year'] ?? date('Y');

        $data = [];
        foreach ($assets as $a) {
            $isVerified = !empty($a['verification_id']);
            $isFound    = $isVerified && $a['found'] == 1;
            $isMissing  = $isVerified && $a['found'] == 0;

            // Badge de Estado de Inventario
            if ($isFound) {
                $statusBadge = '<span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25 rounded-pill px-2.5 py-1 fs-8"><i class="fa-solid fa-check me-1"></i> Inventariado</span>';
            } elseif ($isMissing) {
                $statusBadge = '<span class="badge bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25 rounded-pill px-2.5 py-1 fs-8"><i class="fa-solid fa-xmark me-1"></i> Faltante</span>';
            } else {
                $statusBadge = '<span class="badge bg-warning bg-opacity-10 text-warning border border-warning border-opacity-25 rounded-pill px-2.5 py-1 fs-8"><i class="fa-regular fa-clock me-1"></i> Pendiente</span>';
            }

            // Datos Técnicos concatenados
            $typeInfo = '<div><strong class="text-dark fs-7">' . htmlspecialchars($a['type']) . '</strong>';
            $meta = [];
            if (!empty($a['brand'])) $meta[] = 'Marca: ' . htmlspecialchars($a['brand']);
            if (!empty($a['model'])) $meta[] = 'Mod: ' . htmlspecialchars($a['model']);
            if (!empty($a['serial_number'])) $meta[] = 'S/N: ' . htmlspecialchars($a['serial_number']);
            if (!empty($meta)) {
                $typeInfo .= '<span class="text-muted d-block fs-8">' . implode(' | ', $meta) . '</span>';
            }
            $typeInfo .= '</div>';

            // Custodio y Oficina
            $assignment = '<div><span class="fw-semibold text-dark fs-8 d-block"><i class="fa-solid fa-user text-secondary me-1"></i> ' . htmlspecialchars($a['responsible_name'] ?: 'Sin Asignar') . '</span>';
            $assignment .= '<span class="text-muted fs-8 d-block"><i class="fa-solid fa-building text-secondary me-1"></i> ' . htmlspecialchars($a['office_name'] ?: '-') . '</span></div>';

            // Botones de acción rápida
            $thermalUrl = BASE_URL . "/bienes/etiqueta/{$a['id']}?print=true&year={$campaignYear}";
            $actions = '
                <div class="d-flex align-items-center justify-content-center gap-1">
                    <a href="' . $thermalUrl . '" target="_blank" class="btn btn-sm btn-outline-dark rounded-2 py-1 px-2" title="Imprimir Etiqueta Térmica (1x1)">
                        <i class="fa-solid fa-print"></i>
                    </a>
                    <button type="button" class="btn btn-sm ' . ($isVerified ? 'btn-success' : 'btn-primary') . ' rounded-2 py-1 px-2 btn-quick-verify" 
                            data-id="' . $a['id'] . '" 
                            data-code="' . htmlspecialchars($a['custom_code']) . '"
                            title="' . ($isVerified ? 'Ver/Editar Verificación' : 'Constatar / Inventariar') . '">
                        <i class="fa-solid ' . ($isVerified ? 'fa-check-double' : 'fa-clipboard-check') . '"></i>
                    </button>
                    <button type="button" class="btn btn-sm btn-outline-secondary rounded-2 py-1 px-2 btn-detail-asset" data-id="' . $a['id'] . '" title="Ver Ficha Técnica">
                        <i class="fa-solid fa-eye"></i>
                    </button>
                </div>
            ';

            $data[] = [
                'custom_code'     => '<span class="font-monospace fw-bold text-primary fs-7">' . htmlspecialchars($a['custom_code']) . '</span>',
                'type_info'       => $typeInfo,
                'assignment'      => $assignment,
                'status_badge'    => $statusBadge,
                'verification_at' => $isVerified ? date('d/m/Y H:i', strtotime($a['verified_at'])) : '<span class="text-muted">-</span>',
                'actions'         => $actions
            ];
        }

        $this->response->json([
            'draw'            => $draw,
            'recordsTotal'    => $totalRecords,
            'recordsFiltered' => $filteredRecords,
            'data'            => $data
        ]);
        } catch (\Exception $e) {
            error_log('InventoryController::ajaxDatatable: ' . $e->getMessage());   // §2.12
            $this->response->json([
                'draw'            => (int)($this->request->input('draw', 1)),
                'recordsTotal'    => 0,
                'recordsFiltered' => 0,
                'data'            => [],
                'error'           => 'No se pudieron cargar los datos.'
            ]);
        }
    }

    /**
     * Registro auxiliar en log de auditoría
     */
    /** §3.2: la campaña existe y está abierta (status = 'OPEN') */
    private function isCampaignOpen(int $campaignId): bool
    {
        $campaign = $campaignId > 0 ? $this->campaignModel->find($campaignId) : null;
        return $campaign && ($campaign['status'] ?? '') === 'OPEN';
    }

    /**
     * §3.2: un cambio de custodio u oficina constatado en campo deja su movimiento, igual que la edición
     * del bien (AssetController::ajaxUpdate). Se llama dentro de la transacción de ajaxVerify.
     */
    private function registerFieldMovements(array $asset, int $responsibleId, int $officeId, int $campaignId, int $userId): void
    {
        $db = Database::getConnection();
        $note = "Constatado en toma de inventario (campaña {$campaignId})";
        if ($responsibleId > 0 && (int)$asset['responsible_id'] !== $responsibleId) {
            $db->prepare("
                INSERT INTO `movements` (`movement_type`, `asset_id`, `origin_responsible_id`, `target_responsible_id`, `movement_date`, `observations`, `created_by`)
                VALUES ('Cambio Responsable', :asset_id, :origin_id, :target_id, CURDATE(), :obs, :user_id)
            ")->execute([
                'asset_id' => $asset['id'], 'origin_id' => $asset['responsible_id'], 'target_id' => $responsibleId,
                'obs' => $note, 'user_id' => $userId,
            ]);
        }
        if ($officeId > 0 && (int)$asset['office_id'] !== $officeId) {
            $db->prepare("
                INSERT INTO `movements` (`movement_type`, `asset_id`, `origin_office_id`, `target_office_id`, `origin_location_id`, `target_location_id`, `movement_date`, `observations`, `created_by`)
                VALUES ('Cambio Ubicacion', :asset_id, :origin_off, :target_off, :loc, :loc2, CURDATE(), :obs, :user_id)
            ")->execute([
                'asset_id' => $asset['id'], 'origin_off' => $asset['office_id'], 'target_off' => $officeId,
                'loc' => $asset['location_id'], 'loc2' => $asset['location_id'], 'obs' => $note, 'user_id' => $userId,
            ]);
        }
    }

    private function logAudit(string $action, string $table, int $recordId, string $details): void
    {
        try {
            $db = Database::getConnection();
            $stmt = $db->prepare("
                INSERT INTO `audit_logs` (`user_id`, `action`, `module`, `affected_table`, `affected_record_id`, `ip_address`, `user_agent`, `details`) 
                VALUES (:user_id, :action, 'Inventario', :table, :record_id, :ip, :ua, :details)
            ");
            $stmt->execute([
                'user_id'   => Session::get('user_id'),
                'action'    => $action,
                'table'     => $table,
                'record_id' => $recordId,
                'ip'        => $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1',
                'ua'        => substr($_SERVER['HTTP_USER_AGENT'] ?? 'Unknown', 0, 255),
                // audit_logs.details tiene CHECK (json_valid(details)): debe enviarse JSON
                'details'   => json_encode(['mensaje' => $details], JSON_UNESCAPED_UNICODE)
            ]);
        } catch (\Exception $e) {
            // Evitar que un fallo en auditoría interrumpa el proceso principal, pero dejar rastro
            // (sin el mensaje de la excepción, que podría incluir datos del registro)
            error_log(sprintf(
                '[Inventario] No se pudo registrar auditoría: accion=%s tabla=%s id=%d usuario=%s codigo=%s',
                $action,
                $table,
                $recordId,
                (string)Session::get('user_id'),
                (string)$e->getCode()
            ));
        }
    }
}
