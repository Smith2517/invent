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
            'csrf_token'     => $csrfToken,
            // Fase 4: qué botones mostrar (la autorización real se hace en cada endpoint)
            'invPerms'       => [
                'manage' => $this->checkPermission('INVENTORY_CREATE'),
                'verify' => $this->checkPermission('INVENTORY_EDIT'),
                'annul'  => $this->checkPermission('INVENTORY_DELETE'),
            ],
            'closedByName'   => ($activeCampaign && !empty($activeCampaign['closed_by']))
                ? (string)Database::getConnection()->query('SELECT full_name FROM users WHERE id = ' . (int)$activeCampaign['closed_by'])->fetchColumn()
                : '',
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

        $yearRaw     = trim((string)$this->request->input('year', ''));
        $title       = trim((string)$this->request->input('title', ''));
        $description = trim((string)$this->request->input('description', ''));
        $startDate   = (string)$this->request->input('start_date', date('Y-m-d'));
        $endDate     = trim((string)$this->request->input('end_date', ''));

        // Fase 4: año de 4 dígitos (antes "2026abc" se aceptaba como 2026 por el cast a entero)
        if (!preg_match('/^\d{4}$/', $yearRaw) || (int)$yearRaw < 2000 || (int)$yearRaw > 2100) {
            $this->response->error('Por favor especifique un año válido de 4 dígitos entre 2000 y 2100 (ej. 2026).', 422);
            return;
        }
        $year = (int)$yearRaw;
        if ($title === '') {
            $title = "Inventario Físico Anual {$year}";
        }
        if (($err = $this->validateCampaignFields($title, $description, $startDate, $endDate)) !== null) {
            $this->response->error($err, 422);
            return;
        }

        // Una campaña por año: restricción UNIQUE(year) ya existente en la BD (auditoría §18.1)
        if ($this->campaignModel->findByYear($year)) {
            $this->response->error("Ya existe una campaña registrada para el año fiscal {$year}.", 422);
            return;
        }

        $db = Database::getConnection();
        $db->beginTransaction();
        try {
            // No existe estado "borrador": la campaña nace abierta (OPEN), como hasta ahora
            $id = $this->campaignModel->create([
                'year'        => $year,
                'title'       => $title,
                'description' => $description,
                'start_date'  => $startDate,
                'end_date'    => $endDate !== '' ? $endDate : null,
                'status'      => InventoryCampaign::STATUS_OPEN,
                'created_by'  => Session::get('user_id')
            ]);
            $this->logAudit('CREATE_CAMPAIGN', 'inventory_campaigns', $id, ['mensaje' => "Campaña creada: {$title} ({$year})", 'campaign_id' => $id, 'year' => $year]);
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollBack();
            error_log('InventoryController::createCampaign: ' . $e->getMessage());   // §2.12
            // UNIQUE(year): otra sesión creó la campaña del mismo año en paralelo
            $dup = $e instanceof \PDOException && (int)($e->errorInfo[1] ?? 0) === 1062;
            $this->response->error($dup ? "Ya existe una campaña registrada para el año fiscal {$year}."
                : "No se pudo crear la campaña. Intente nuevamente o contacte al administrador.", $dup ? 422 : 400);
            return;
        }

        Session::set('active_inventory_campaign_id', $id);
        $this->response->success("Campaña de inventario '{$title}' aperturada correctamente.", [
            'campaign_id' => $id,
            'year'        => $year
        ]);
    }

    /** Fase 4 · Validación común de los datos editables de una campaña. Devuelve el primer error o null. */
    private function validateCampaignFields(string $title, string $description, string $startDate, string $endDate): ?string
    {
        $err = Validator::first(
            Validator::date($startDate, 'inicio de la campaña', true),
            Validator::date($endDate !== '' ? $endDate : null, 'fin de la campaña'),
            Validator::maxLengths('inventory_campaigns', ['title' => $title, 'description' => $description])
        );
        if ($err !== null) {
            return $err;
        }
        if ($endDate !== '' && $endDate < $startDate) {
            return 'La fecha de fin de la campaña no puede ser anterior a la de inicio.';
        }
        return null;
    }

    /**
     * API AJAX · Fase 4: editar título, descripción y fechas de una campaña ABIERTA.
     * Una campaña cerrada es histórica: no se modifica desde la aplicación. El año no se edita (identifica la campaña).
     */
    public function ajaxUpdateCampaign(array $params)
    {
        $this->authorize('INVENTORY_CREATE');
        $id = (int)($params['id'] ?? 0);

        $title       = trim((string)$this->request->input('title', ''));
        $description = trim((string)$this->request->input('description', ''));
        $startDate   = (string)$this->request->input('start_date', '');
        $endDate     = trim((string)$this->request->input('end_date', ''));
        if ($title === '') {
            $this->response->error('El título de la campaña es obligatorio.', 422);
            return;
        }
        if (($err = $this->validateCampaignFields($title, $description, $startDate, $endDate)) !== null) {
            $this->response->error($err, 422);
            return;
        }

        $db = Database::getConnection();
        $db->beginTransaction();
        try {
            $campaign = $this->campaignModel->findLocked($id, true);
            if (!$campaign) {
                $db->rollBack();
                $this->response->error('La campaña de inventario no existe.', 404);
                return;
            }
            if ($campaign['status'] !== InventoryCampaign::STATUS_OPEN) {
                $db->rollBack();
                $this->response->error('La campaña está cerrada: es información histórica y no puede modificarse.', 422);
                return;
            }
            // Model::update registra en audit_logs el estado anterior y el nuevo
            $this->campaignModel->update($id, [
                'title'       => $title,
                'description' => $description,
                'start_date'  => $startDate,
                'end_date'    => $endDate !== '' ? $endDate : null,
            ]);
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollBack();
            error_log('InventoryController::updateCampaign: ' . $e->getMessage());
            $this->response->error('No se pudo actualizar la campaña.');
            return;
        }
        $this->response->success('Campaña actualizada correctamente.', ['campaign' => $this->campaignModel->find($id)]);
    }

    /**
     * API AJAX · Fase 4: cerrar una campaña (antes no existía: auditoría §18.1).
     * - Sólo una campaña abierta. Registra quién y cuándo (closed_by, closed_at); si no tenía fecha de fin, se fija hoy.
     * - Si quedan bienes pendientes NO se cierra en silencio: responde 409 con el detalle y exige confirm_pending=1.
     * - Transacción con bloqueo exclusivo de la campaña: espera a las verificaciones en curso y, una vez cerrada,
     *   ninguna verificación, anulación ni edición normal la modifica.
     * - Guarda en la auditoría las cifras de la campaña al momento del cierre.
     */
    public function ajaxCloseCampaign(array $params)
    {
        $this->authorize('INVENTORY_CREATE');
        $id = (int)($params['id'] ?? 0);
        $confirmPending = (string)$this->request->input('confirm_pending', '0') === '1';

        $db = Database::getConnection();
        $db->beginTransaction();
        try {
            $campaign = $this->campaignModel->findLocked($id, true);
            if (!$campaign) {
                $db->rollBack();
                $this->response->error('La campaña de inventario no existe.', 404);
                return;
            }
            if ($campaign['status'] !== InventoryCampaign::STATUS_OPEN) {
                $db->rollBack();
                $this->response->error('La campaña ya está cerrada.', 422);
                return;
            }
            $stats = $this->campaignModel->getCampaignStats($id);
            if ($stats['pending_count'] > 0 && !$confirmPending) {
                $db->rollBack();
                $this->response->json([
                    'success' => false,
                    'message' => "Quedan {$stats['pending_count']} de {$stats['total_assets']} bienes sin verificar. "
                               . 'Si cierra la campaña, figurarán como pendientes en forma definitiva. Confirme para cerrar.',
                    'data'    => ['requires_confirmation' => true, 'stats' => $stats],
                ], 409);
                return;
            }
            $upd = $db->prepare("
                UPDATE `inventory_campaigns`
                SET `status` = 'CLOSED', `closed_at` = NOW(), `closed_by` = :uid, `end_date` = COALESCE(`end_date`, CURDATE())
                WHERE `id` = :id AND `status` = 'OPEN'
            ");
            $upd->execute(['uid' => (int)Session::get('user_id'), 'id' => $id]);
            if ($upd->rowCount() !== 1) {
                throw new \RuntimeException('el UPDATE de cierre no afectó a la campaña');
            }
            $this->logAudit('CLOSE_CAMPAIGN', 'inventory_campaigns', $id, [
                'mensaje' => "Campaña {$campaign['year']} cerrada", 'campaign_id' => $id, 'year' => (int)$campaign['year'],
                'pendientes_confirmados' => $stats['pending_count'] > 0, 'cifras_al_cierre' => $stats,
            ]);
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollBack();
            error_log('InventoryController::closeCampaign: ' . $e->getMessage());
            $this->response->error('No se pudo cerrar la campaña. No se realizó ningún cambio.');
            return;
        }
        $this->response->success("Campaña {$campaign['year']} cerrada. Queda como información histórica de sólo consulta.", [
            'campaign' => $this->campaignModel->find($id),
            'stats'    => $stats,
        ]);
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
            // Fase 8: el QR contiene el código patrimonial; los QR anteriores, la URL …/bienes/ficha/{id} (ambos se aceptan)
            $scanned = $this->assetModel->findByScan($query);
            if ($scanned) {
                $asset = $this->assetModel->findWithRelations((int)$scanned['id']);
            } else {
                // Fase 4: la serie exacta sólo si identifica a UN bien; antes "LIMIT 1" elegía uno cualquiera cuando la
                // serie estaba repetida (hay 2 series duplicadas, Fase 2).
                $db = Database::getConnection();
                $stmt = $db->prepare("SELECT id FROM assets WHERE serial_number = :q AND operational_status IN ('ACTIVO', 'ARCHIVADO') LIMIT 2");
                $stmt->execute(['q' => $query]);
                $bySerial = $stmt->fetchAll(\PDO::FETCH_COLUMN);
                if (count($bySerial) > 1) {
                    $this->response->success('La serie corresponde a varios bienes', ['multiple' => true, 'count' => count($bySerial), 'query' => $query]);
                    return;
                }
                $foundId = $bySerial[0] ?? false;

                if ($foundId) {
                    $asset = $this->assetModel->findWithRelations((int)$foundId);
                } else {
                    // Contar cuántos coinciden con la búsqueda por nombre/marca/modelo/serie/código
                    $likeQ = "%{$query}%";
                    $stmtCount = Database::getConnection()->prepare("
                        SELECT COUNT(*) FROM assets 
                        WHERE (custom_code LIKE :q1 OR serial_number LIKE :q2 OR type LIKE :q3 OR brand LIKE :q4 OR model LIKE :q5 OR characteristics LIKE :q6) 
                          AND operational_status IN ('ACTIVO', 'ARCHIVADO')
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
                              AND operational_status IN ('ACTIVO', 'ARCHIVADO')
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
        // Fase 8: un bien dado de baja es sólo histórico; no forma parte del padrón inventariable
        if (($asset['operational_status'] ?? '') === Asset::STATUS_DISCHARGED) {
            $this->response->error("El bien {$asset['custom_code']} está DADO DE BAJA: no forma parte del padrón inventariable (consúltelo en Bienes o en el reporte de bajas).", 422);
            return;
        }

        // Asegurar que el código QR exista físicamente y en BD para impresión instantánea
        QrService::ensureQr($asset);

        // Verificación en la campaña actual si existe
        $campaign = $campaignId ? $this->campaignModel->find($campaignId) : null;
        $currentVerification = $campaign ? $this->verificationModel->getByCampaignAndAsset($campaignId, (int)$asset['id']) : null;

        // Historial multianual de inventarios previos
        $history = $this->verificationModel->getHistoryByAsset((int)$asset['id']);

        $this->response->success("Bien encontrado", [
            'multiple'             => false,
            'asset'                => $asset,
            'current_verification' => $currentVerification,
            'history'              => $history,
            // Fase 4: estado de la campaña (la interfaz bloquea la constatación si está cerrada), ficha de
            // concurrencia de la verificación vista y versiones anteriores (reemplazadas/anuladas) en esta campaña
            'campaign'             => $campaign ? ['id' => (int)$campaign['id'], 'year' => (int)$campaign['year'], 'status' => $campaign['status']] : null,
            'verification_token'   => \App\Models\InventoryVerification::token($currentVerification),
            'campaign_history'     => $campaign ? $this->verificationModel->getCampaignHistory($campaignId, (int)$asset['id']) : [],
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
            WHERE a.operational_status IN ('ACTIVO', 'ARCHIVADO')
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
            $this->response->error('El bien patrimonial no existe.', 404);
            return;
        }
        // Fase 8: ACTIVO y ARCHIVADO son inventariables; DADO_DE_BAJA, no (antes lo excluía deleted_at)
        if ($asset['operational_status'] === Asset::STATUS_DISCHARGED) {
            $this->response->error('El bien patrimonial está dado de baja: no se puede verificar en el inventario.', 422);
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

        // Fase 4 · Concurrencia: la interfaz envía la ficha (id|verified_at) de la verificación que mostró al usuario
        // ('' si el bien estaba pendiente). Si otra persona verificó el bien entretanto, se responde 409 en vez de pisar
        // su resultado sin aviso. Sin el parámetro (clientes antiguos) se mantiene el comportamiento anterior.
        $expectedToken = $this->request->input('verification_token');

        $userId = (int)Session::get('user_id');
        $db = Database::getConnection();
        $db->beginTransaction();
        $conflict = null;
        try {
            // Fase 4: la campaña se relee con bloqueo compartido: si alguien la cierra en paralelo, el cierre espera
            // a esta verificación o ésta ve la campaña ya cerrada (nunca una verificación nueva en una campaña cerrada)
            $campaign = $this->campaignModel->findLocked($campaignId, false);
            if (!$campaign || $campaign['status'] !== InventoryCampaign::STATUS_OPEN) {
                throw new \DomainException('La campaña de inventario no existe o está cerrada.');
            }
            $existing = $this->verificationModel->findForUpdate($campaignId, $assetId);
            if ($expectedToken !== null && (string)$expectedToken !== \App\Models\InventoryVerification::token($existing)) {
                $conflict = $existing;
                throw new \DomainException('conflicto');
            }
            $verificationId = $this->verificationModel->verify($campaignId, $assetId, $data, $userId, $existing);
            $success = $verificationId > 0;
            $this->logAudit('VERIFY_ASSET', 'inventory_verifications', $verificationId, [
                'mensaje'      => "Bien {$asset['custom_code']} inventariado en campaña {$campaignId}",
                'campaign_id'  => $campaignId, 'asset_id' => $assetId, 'custom_code' => $asset['custom_code'],
                'resultado'    => ['found' => $found, 'asset_status' => $assetStatus, 'office_id' => $data['office_id'],
                                   'responsible_id' => $data['responsible_id'], 'observations' => $observations],
                'reemplaza_a'  => $existing ? array_intersect_key($existing, array_flip(['found', 'asset_status', 'office_id', 'responsible_id', 'observations', 'verified_by', 'verified_at'])) : null,
            ]);
            // Un bien FALTANTE no se encontró: no se modifica su estado, custodio ni ubicación en el padrón.
            // Un bien ENCONTRADO actualiza su condición física, oficina, custodio y foto constatados, con movimientos
            // y auditoría (comportamiento vigente desde §3.2; no cambia su estado patrimonial ni lo da de baja).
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
                // Fase 5: el bien se relee bloqueado: los movimientos parten de su estado real en este instante
                $lockedAsset = $this->assetModel->findForUpdate($assetId);
                if (!$lockedAsset) {
                    throw new \DomainException('El bien patrimonial no existe o fue dado de baja.');
                }
                $this->registerFieldMovements($lockedAsset, $updAsset, $campaignId, $userId);
                $this->assetModel->update($assetId, $updAsset);
            }
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollBack();
            if ($newPhotoPath) {   // Fase 4: la foto de campo no queda huérfana si la verificación no se guardó
                @unlink(PUBLIC_DIR . '/assets/uploads/' . basename($newPhotoPath));
            }
            if ($conflict !== null || ($e instanceof \PDOException && (int)($e->errorInfo[1] ?? 0) === 1062)) {
                $who = $conflict['verified_by'] ?? null;
                $name = $who ? (string)Database::getConnection()->query('SELECT full_name FROM users WHERE id = ' . (int)$who)->fetchColumn() : '';
                $this->response->error('Otro usuario' . ($name !== '' ? " ({$name})" : '') . ' registró una verificación de este bien mientras usted lo revisaba'
                    . (!empty($conflict['verified_at']) ? " ({$conflict['verified_at']})" : '') . '. Vuelva a buscar el bien para ver el resultado vigente antes de modificarlo.', 409);
                return;
            }
            if ($e instanceof \DomainException) {
                $this->response->error($e->getMessage(), 422);
                return;
            }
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
     * API AJAX: Revertir verificación (volver a estado Pendiente).
     * Fase 4: es una ANULACIÓN trazable. La verificación pasa al historial (inventory_verification_history, ANULADA,
     * con usuario, fecha y motivo opcional) y el bien vuelve a Pendiente; antes era un DELETE sin rastro.
     * Permiso INVENTORY_DELETE ("Revertir verificaciones de inventario"); antes la ruta exigía INVENTORY_EDIT.
     * No deshace los cambios que la constatación hizo en el bien (custodio, oficina, condición): eso requiere una
     * regla de negocio no definida y se documenta como pendiente.
     */
    public function ajaxRevert()
    {
        $this->authorize('INVENTORY_DELETE');

        $campaignId = (int)$this->request->input('campaign_id');
        $assetId    = (int)$this->request->input('asset_id');
        $reason     = trim((string)$this->request->input('reason', ''));

        if (!$campaignId || !$assetId) {
            $this->response->error('Parámetros insuficientes.', 422);
            return;
        }
        if (mb_strlen($reason) > 255) {
            $this->response->error('El motivo de la anulación admite hasta 255 caracteres.', 422);
            return;
        }

        $db = Database::getConnection();
        $db->beginTransaction();
        try {
            $campaign = $this->campaignModel->findLocked($campaignId, false);
            if (!$campaign || $campaign['status'] !== InventoryCampaign::STATUS_OPEN) {
                $db->rollBack();
                $this->response->error('La campaña de inventario no existe o está cerrada.', 422);
                return;
            }
            $annulled = $this->verificationModel->annul($campaignId, $assetId, (int)Session::get('user_id'), $reason !== '' ? $reason : null);
            if ($annulled === null) {
                $db->rollBack();
                $this->response->error('El bien no tiene una verificación vigente en esta campaña.', 404);
                return;
            }
            $this->logAudit('REVERT_VERIFY', 'inventory_verifications', (int)$annulled['id'], [
                'mensaje'     => "Verificación anulada para bien ID {$assetId} en campaña {$campaignId}",
                'campaign_id' => $campaignId, 'asset_id' => $assetId, 'motivo' => $reason !== '' ? $reason : null,
                'anulada'     => array_intersect_key($annulled, array_flip(['found', 'asset_status', 'office_id', 'responsible_id', 'observations', 'verified_by', 'verified_at'])),
            ]);
            $db->commit();
            $success = true;
        } catch (\Throwable $e) {
            $db->rollBack();
            error_log('InventoryController::ajaxRevert: ' . $e->getMessage());
            $success = false;
        }

        if ($success) {
            $stats = $this->campaignModel->getCampaignStats($campaignId);
            $this->response->success('Verificación anulada: el bien vuelve a estado Pendiente. La verificación anterior queda en el historial.', [
                'stats' => $stats
            ]);
        } else {
            $this->response->error('No se pudo revertir la verificación. No se realizó ningún cambio.');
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

            // Fase 4: total = universo de ESTA campaña (vigentes + verificados en ella), igual que las estadísticas
            $totalRecords = $this->verificationModel->countAssetsByCampaign($campaignId, []);
            $filteredRecords = $this->verificationModel->countAssetsByCampaign($campaignId, $filters);
            $assets = $this->verificationModel->getAssetsByCampaign($campaignId, $filters, $length, $start);

            $campaign = $campaignId > 0 ? $this->campaignModel->find($campaignId) : null;
            $campaignYear = $campaign['year'] ?? date('Y');
            $campaignClosed = ($campaign['status'] ?? '') === InventoryCampaign::STATUS_CLOSED;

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
                    <button type="button" class="btn btn-sm ' . ($campaignClosed ? 'btn-outline-secondary' : ($isVerified ? 'btn-success' : 'btn-primary')) . ' rounded-2 py-1 px-2 btn-quick-verify"
                            data-id="' . $a['id'] . '"
                            data-code="' . htmlspecialchars($a['custom_code']) . '"
                            title="' . ($campaignClosed ? 'Ver resultado (campaña cerrada)' : ($isVerified ? 'Ver/Editar Verificación' : 'Constatar / Inventariar')) . '">
                        <i class="fa-solid ' . ($campaignClosed ? 'fa-eye' : ($isVerified ? 'fa-check-double' : 'fa-clipboard-check')) . '"></i>
                    </button>
                </div>
            ';   // Fase 4: se quitó el botón "Ver Ficha Técnica" (.btn-detail-asset), que no tenía manejador en esta vista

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
    private function registerFieldMovements(array $asset, array $updAsset, int $campaignId, int $userId): void
    {
        // Fase 5: movimientos con origen INVENTARIO y la campaña que los originó (antes sólo se sabía por el texto de la
        // observación), más el estado del bien antes y después. La condición física y la foto no generan movimiento:
        // quedan en la verificación y en la auditoría.
        $responsibleId = (int)($updAsset['responsible_id'] ?? 0);
        $officeId = (int)($updAsset['office_id'] ?? 0);
        $movementModel = new \App\Models\Movement();
        $before = $movementModel->snapshot($asset);
        $after = $movementModel->snapshot(array_merge($asset, $updAsset));
        $common = ['source' => \App\Models\Movement::SOURCE_INVENTORY, 'campaign_id' => $campaignId, 'asset_id' => (int)$asset['id'],
                   'observations' => "Constatado en toma de inventario (campaña {$campaignId})", 'created_by' => $userId,
                   'snapshot_before' => $before, 'snapshot_after' => $after];
        if ($responsibleId > 0 && (int)$asset['responsible_id'] !== $responsibleId) {
            $movementModel->record($common + [
                'movement_type' => 'Cambio Responsable',
                'origin_responsible_id' => $asset['responsible_id'], 'target_responsible_id' => $responsibleId,
            ]);
        }
        if ($officeId > 0 && (int)$asset['office_id'] !== $officeId) {
            $movementModel->record($common + [
                'movement_type' => 'Cambio Ubicacion',
                'origin_office_id' => $asset['office_id'], 'target_office_id' => $officeId,
                'origin_location_id' => $asset['location_id'], 'target_location_id' => $asset['location_id'],
            ]);
        }
    }

    /**
     * Auditoría del módulo. Fase 4: el detalle es estructurado (campaña, bien, resultado, valores anteriores) y se
     * llama dentro de la transacción de la operación: si no se puede auditar, se revierte la operación completa.
     */
    private function logAudit(string $action, string $table, int $recordId, string|array $details): void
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
                'details'   => json_encode(is_array($details) ? $details : ['mensaje' => $details], JSON_UNESCAPED_UNICODE)
            ]);
        } catch (\Exception $e) {
            // Se deja rastro (sin el mensaje de la excepción, que podría incluir datos del registro) y se propaga:
            // la operación que la llamó hace rollback (Fase 4: no hay operaciones de inventario sin auditoría)
            error_log(sprintf(
                '[Inventario] No se pudo registrar auditoría: accion=%s tabla=%s id=%d usuario=%s codigo=%s',
                $action,
                $table,
                $recordId,
                (string)Session::get('user_id'),
                (string)$e->getCode()
            ));
            throw $e;
        }
    }
}
