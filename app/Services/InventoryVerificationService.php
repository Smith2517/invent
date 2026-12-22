<?php

namespace App\Services;

use App\Core\Database;
use App\Core\Validator;
use App\Models\Asset;
use App\Models\InventoryCampaign;
use App\Models\InventoryVerification;
use App\Models\Movement;

/**
 * Registro de una verificación física (toma de inventario). Lógica ÚNICA que usan la web (InventoryController::ajaxVerify)
 * y la API móvil (Fase 3 de INVENT Mobile). Extraída de ajaxVerify SIN cambiar su comportamiento: mismas validaciones,
 * mismos mensajes y mismo orden; misma transacción (campaña con bloqueo compartido, ficha de concurrencia, verificación
 * con historial, auditoría VERIFY_ASSET, actualización del bien con movimientos INVENTARIO).
 * El usuario se recibe como parámetro (antes se leía de la sesión web).
 */
class InventoryVerificationService
{
    private InventoryCampaign $campaignModel;
    private InventoryVerification $verificationModel;
    private Asset $assetModel;

    public function __construct()
    {
        $this->campaignModel = new InventoryCampaign();
        $this->verificationModel = new InventoryVerification();
        $this->assetModel = new Asset();
    }

    /**
     * Valida la petición y devuelve la orden normalizada. Lanza VerificationError (404/422) con el mismo mensaje que la web.
     * $in: found ('0'|'1'), asset_status, condition_reason_id (null = no enviado), office_id, responsible_id, location_id,
     *      category_id, characteristics (null = no enviado), observations.
     */
    public function prepare(int $campaignId, int $assetId, array $in): array
    {
        $asset = $this->assetModel->find($assetId);
        if (!$asset) {
            throw new VerificationError('El bien patrimonial no existe.', 404, 'ASSET_NOT_FOUND');
        }
        // Fase 8: ACTIVO y ARCHIVADO son inventariables; DADO_DE_BAJA, no (antes lo excluía deleted_at)
        if ($asset['operational_status'] === Asset::STATUS_DISCHARGED) {
            throw new VerificationError('El bien patrimonial está dado de baja: no se puede verificar en el inventario.', 422, 'ASSET_DISCHARGED');
        }
        // §3.2: sólo se registra en una campaña existente y abierta
        $campaign = $campaignId > 0 ? $this->campaignModel->find($campaignId) : null;
        if (!$campaign || ($campaign['status'] ?? '') !== 'OPEN') {
            throw new VerificationError('La campaña de inventario no existe o está cerrada.', 422, 'CAMPAIGN_CLOSED');
        }

        $officeId      = (int)($in['office_id'] ?? 0);
        $responsibleId = (int)($in['responsible_id'] ?? 0);
        $assetStatus   = ($in['asset_status'] ?? null) ?: ($asset['asset_status'] ?? 'Bueno');
        $foundRaw      = (string)($in['found'] ?? '1');
        $found         = (int)$foundRaw;
        $observations  = trim((string)($in['observations'] ?? ''));
        // Ajuste Fase 10: también se actualizan en campo la ubicación física, la categoría y las características
        // (null = no enviado → no se modifica; los bienes de AVALON pueden tenerlas pendientes y aquí se completan)
        $locationId    = (int)($in['location_id'] ?? 0);
        $categoryId    = (int)($in['category_id'] ?? 0);
        $characteristicsIn = $in['characteristics'] ?? null;
        $characteristics = $characteristicsIn === null ? null : trim((string)$characteristicsIn);

        // Lista blanca: mismos valores que assets.asset_status / inventory_verifications.asset_status
        if (!in_array($assetStatus, Asset::CONDITIONS, true)) {
            throw new VerificationError('Estado de conservación no válido.', 422, 'INVALID_CONDITION');
        }
        // Corrección Fase 15: un estado DISTINTO del actual debe ser uno de los cinco constatables en el inventario
        // (BUEN ESTADO, PARA REPARACION, MAL ESTADO, PARA BAJA, REGULAR); el estado actual del bien se acepta tal cual.
        if ($assetStatus !== $asset['asset_status'] && !array_key_exists($assetStatus, Asset::CONDITION_OPTIONS)) {
            throw new VerificationError('Estado de conservación no válido para el inventario.', 422, 'INVALID_CONDITION');
        }
        // Corrección Fase 15: PARA BAJA exige un Motivo de Baja válido (discharge_reasons: existente, activo, no eliminado;
        // el que el bien ya tiene se acepta aunque hoy esté inactivo). Se guarda en assets.condition_reason_id.
        $reasonIn = $in['condition_reason_id'] ?? null;
        // No enviado (clientes que no lo envían): se conserva el motivo que el bien ya tiene, como los demás datos constatados
        $conditionReasonId = $reasonIn === null ? (int)($asset['condition_reason_id'] ?? 0) : (int)$reasonIn;
        // Sólo un bien HALLADO actualiza su condición (Fase 4): con «Faltante» el motivo no se exige ni se guarda
        if ($assetStatus === Asset::CONDITION_FOR_DISCHARGE && $foundRaw === '1') {
            $reasonErr = $conditionReasonId <= 0
                ? 'Seleccione el motivo de baja del estado de conservación PARA BAJA.'
                : Validator::reference('discharge_reasons', $conditionReasonId, 'motivo de baja', true, $asset['condition_reason_id'] ?? null);
            if ($reasonErr !== null) {
                throw new VerificationError($reasonErr, 422, 'DISCHARGE_REASON_REQUIRED');
            }
        } else {
            $conditionReasonId = 0;   // con otro estado el motivo no aplica (no se guarda)
        }
        // Fase 2: antes un valor no numérico se convertía en 0 (Faltante) en silencio
        if (!in_array($foundRaw, ['0', '1'], true)) {
            throw new VerificationError('Valor de constatación no válido.', 422, 'INVALID_FOUND');
        }
        // Fase 2: oficina y custodio constatados deben existir y estar activos (salvo que sean los que ya tiene el bien)
        $err = Validator::first(
            $officeId > 0 ? Validator::reference('offices', $officeId, 'oficina', true, $asset['office_id']) : null,
            $responsibleId > 0 ? Validator::reference('responsibles', $responsibleId, 'custodio', true, $asset['responsible_id']) : null,
            $locationId > 0 ? Validator::reference('locations', $locationId, 'ubicación', true, $asset['location_id']) : null,
            $categoryId > 0 ? Validator::reference('asset_categories', $categoryId, 'categoría', true, $asset['category_id']) : null,
            $characteristics !== null ? Validator::maxLengths('assets', ['characteristics' => $characteristics]) : null
        );
        if ($err !== null) {
            throw new VerificationError($err, 422, 'INVALID_REFERENCE');
        }

        return [
            'campaign_id' => $campaignId, 'asset_id' => $assetId, 'asset' => $asset,
            'found' => $found, 'asset_status' => $assetStatus, 'condition_reason_id' => $conditionReasonId,
            'office_id' => $officeId, 'responsible_id' => $responsibleId, 'location_id' => $locationId,
            'category_id' => $categoryId, 'characteristics' => $characteristics, 'observations' => $observations,
        ];
    }

    /**
     * Registra la verificación preparada con prepare(), en su propia transacción.
     * $expectedToken: ficha (id|verified_at) de la verificación que vio el usuario ('' si estaba pendiente); null = no se
     *   comprueba (clientes web antiguos). Si no coincide con la vigente → VerificationError 409 con ->conflict.
     * $photoPath: evidencia ya guardada en disco (sólo web); se registra como foto adicional si el bien fue hallado.
     * $opts:
     *   'audit_extra'  => array   datos adicionales para el detalle de VERIFY_ASSET (p. ej. origen, op_uuid, dispositivo)
     *   'check_asset'  => callable(array $lockedAsset, ?array $existingVerification): void   (API móvil: detección de
     *                     conflictos con la versión descargada). Si se indica, el bien se bloquea ANTES de verificar.
     *   'after'        => callable(int $verificationId): void   se ejecuta dentro de la transacción, al final
     * Devuelve ['verification_id' => int, 'existing' => ?array].
     */
    public function apply(array $cmd, int $userId, ?string $expectedToken, ?string $photoPath = null, array $opts = []): array
    {
        $campaignId = $cmd['campaign_id'];
        $assetId = $cmd['asset_id'];
        $asset = $cmd['asset'];
        $found = $cmd['found'];
        $data = [
            'found'          => $found,
            'asset_status'   => $cmd['asset_status'],
            'office_id'      => $cmd['office_id'] > 0 ? $cmd['office_id'] : ($asset['office_id'] ?? null),
            'responsible_id' => $cmd['responsible_id'] > 0 ? $cmd['responsible_id'] : ($asset['responsible_id'] ?? null),
            'observations'   => $cmd['observations'],
        ];

        $db = Database::getConnection();
        $db->beginTransaction();
        try {
            // Fase 4: la campaña se relee con bloqueo compartido: si alguien la cierra en paralelo, el cierre espera
            // a esta verificación o ésta ve la campaña ya cerrada (nunca una verificación nueva en una campaña cerrada)
            $campaign = $this->campaignModel->findLocked($campaignId, false);
            if (!$campaign || $campaign['status'] !== InventoryCampaign::STATUS_OPEN) {
                throw new VerificationError('La campaña de inventario no existe o está cerrada.', 422, 'CAMPAIGN_CLOSED');
            }
            $existing = $this->verificationModel->findForUpdate($campaignId, $assetId);
            if ($expectedToken !== null && $expectedToken !== InventoryVerification::token($existing)) {
                throw VerificationError::conflict($existing, 'VERIFICATION_CHANGED');
            }
            $lockedAsset = null;
            if (isset($opts['check_asset'])) {
                $lockedAsset = $this->assetModel->findForUpdate($assetId);
                if (!$lockedAsset) {
                    throw new VerificationError('El bien patrimonial no existe o fue dado de baja.', 422, 'ASSET_NOT_FOUND');
                }
                ($opts['check_asset'])($lockedAsset, $existing);
            }
            $verificationId = $this->verificationModel->verify($campaignId, $assetId, $data, $userId, $existing);
            $this->audit($userId, $verificationId, [
                'mensaje'      => "Bien {$asset['custom_code']} inventariado en campaña {$campaignId}",
                'campaign_id'  => $campaignId, 'asset_id' => $assetId, 'custom_code' => $asset['custom_code'],
                'resultado'    => ['found' => $found, 'asset_status' => $cmd['asset_status'], 'office_id' => $data['office_id'],
                                   'responsible_id' => $data['responsible_id'], 'observations' => $cmd['observations'],
                                   'location_id' => $cmd['location_id'] > 0 ? $cmd['location_id'] : null,
                                   'category_id' => $cmd['category_id'] > 0 ? $cmd['category_id'] : null,
                                   'characteristics' => $cmd['characteristics'],
                                   'condition_reason_id' => $cmd['condition_reason_id'] > 0 ? $cmd['condition_reason_id'] : null,   // Corrección Fase 15
                                   // Ajuste Fase 10: evidencia de esta constatación (no reemplaza la foto principal del bien)
                                   'evidencia_foto' => ($photoPath && $found === 1) ? $photoPath : null],
                'reemplaza_a'  => $existing ? array_intersect_key($existing, array_flip(['found', 'asset_status', 'office_id', 'responsible_id', 'observations', 'verified_by', 'verified_at'])) : null,
            ] + ($opts['audit_extra'] ?? []));
            // Un bien FALTANTE no se encontró: no se modifica su estado, custodio ni ubicación en el padrón.
            // Un bien ENCONTRADO actualiza su condición física, oficina, custodio y foto constatados, con movimientos
            // y auditoría (comportamiento vigente desde §3.2; no cambia su estado patrimonial ni lo da de baja).
            if ($verificationId > 0 && $found === 1) {
                $updAsset = ['asset_status' => $cmd['asset_status']];
                // Fase 15: PARA BAJA guarda su motivo en condition_reason_id (no en archive_reason_id ni en los datos de la
                // baja real); con otro estado constatado el motivo deja de aplicar y se limpia
                if ($cmd['asset_status'] === Asset::CONDITION_FOR_DISCHARGE) {
                    $updAsset['condition_reason_id'] = $cmd['condition_reason_id'];
                } elseif (!empty($asset['condition_reason_id'])) {
                    $updAsset['condition_reason_id'] = null;
                }
                foreach (['office_id', 'responsible_id', 'location_id', 'category_id'] as $k) {
                    if ($cmd[$k] > 0) {
                        $updAsset[$k] = $cmd[$k];
                    }
                }
                if ($cmd['characteristics'] !== null) {
                    $updAsset['characteristics'] = $cmd['characteristics'] !== '' ? $cmd['characteristics'] : null;
                }
                // Ajuste Fase 10: la foto de campo es EVIDENCIA de la constatación: se guarda como fotografía adicional del
                // bien (y en la auditoría de la verificación); la foto principal permanente NO se sobrescribe.
                if ($photoPath) {
                    $this->assetModel->savePhotos($assetId, [$photoPath]);
                }
                // Fase 5: el bien se relee bloqueado: los movimientos parten de su estado real en este instante
                $lockedAsset = $lockedAsset ?? $this->assetModel->findForUpdate($assetId);
                if (!$lockedAsset) {
                    throw new VerificationError('El bien patrimonial no existe o fue dado de baja.', 422, 'ASSET_NOT_FOUND');
                }
                $this->registerFieldMovements($lockedAsset, $updAsset, $campaignId, $userId);
                $this->assetModel->update($assetId, $updAsset);
            }
            if (isset($opts['after'])) {
                ($opts['after'])($verificationId);
            }
            $db->commit();
            return ['verification_id' => $verificationId, 'existing' => $existing];
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            // Dos verificaciones simultáneas del mismo bien: la segunda choca con UNIQUE (campaña, bien) → conflicto
            if ($e instanceof \PDOException && (int)($e->errorInfo[1] ?? 0) === 1062) {
                throw VerificationError::conflict($this->verificationModel->getByCampaignAndAsset($campaignId, $assetId), 'VERIFICATION_CHANGED');
            }
            throw $e;
        }
    }

    /**
     * §3.2: un cambio de custodio u oficina constatado en campo deja su movimiento, igual que la edición
     * del bien (AssetController::ajaxUpdate). Se llama dentro de la transacción de apply().
     */
    private function registerFieldMovements(array $asset, array $updAsset, int $campaignId, int $userId): void
    {
        // Fase 5: movimientos con origen INVENTARIO y la campaña que los originó (antes sólo se sabía por el texto de la
        // observación), más el estado del bien antes y después. La condición física y la foto no generan movimiento:
        // quedan en la verificación y en la auditoría.
        $responsibleId = (int)($updAsset['responsible_id'] ?? 0);
        $officeId = (int)($updAsset['office_id'] ?? 0);
        $movementModel = new Movement();
        $before = $movementModel->snapshot($asset);
        $after = $movementModel->snapshot(array_merge($asset, $updAsset));
        $common = ['source' => Movement::SOURCE_INVENTORY, 'campaign_id' => $campaignId, 'asset_id' => (int)$asset['id'],
                   'observations' => "Constatado en toma de inventario (campaña {$campaignId})", 'created_by' => $userId,
                   'snapshot_before' => $before, 'snapshot_after' => $after];
        if ($responsibleId > 0 && (int)$asset['responsible_id'] !== $responsibleId) {
            $movementModel->record($common + [
                'movement_type' => 'Cambio Responsable',
                'origin_responsible_id' => $asset['responsible_id'], 'target_responsible_id' => $responsibleId,
            ]);
        }
        // Ajuste Fase 10: la ubicación física constatada también genera el movimiento (con la oficina, en uno solo)
        $locationId = (int)($updAsset['location_id'] ?? 0);
        $officeChanged = $officeId > 0 && (int)$asset['office_id'] !== $officeId;
        $locationChanged = $locationId > 0 && (int)$asset['location_id'] !== $locationId;
        if ($officeChanged || $locationChanged) {
            $movementModel->record($common + [
                'movement_type' => 'Cambio Ubicacion',
                'origin_office_id' => $asset['office_id'], 'target_office_id' => $officeChanged ? $officeId : $asset['office_id'],
                'origin_location_id' => $asset['location_id'], 'target_location_id' => $locationChanged ? $locationId : $asset['location_id'],
            ]);
        }
    }

    /**
     * Auditoría VERIFY_ASSET (módulo Inventario), dentro de la transacción: si no se puede auditar, se revierte todo
     * (Fase 4: no hay operaciones de inventario sin auditoría).
     */
    private function audit(int $userId, int $recordId, array $details): void
    {
        try {
            Database::getConnection()->prepare("
                INSERT INTO `audit_logs` (`user_id`, `action`, `module`, `affected_table`, `affected_record_id`, `ip_address`, `user_agent`, `details`)
                VALUES (:user_id, 'VERIFY_ASSET', 'Inventario', 'inventory_verifications', :record_id, :ip, :ua, :details)
            ")->execute([
                'user_id'   => $userId ?: null,
                'record_id' => $recordId,
                'ip'        => $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1',
                'ua'        => substr($_SERVER['HTTP_USER_AGENT'] ?? 'Unknown', 0, 255),
                // audit_logs.details tiene CHECK (json_valid(details)): debe enviarse JSON
                'details'   => json_encode($details, JSON_UNESCAPED_UNICODE),
            ]);
        } catch (\Exception $e) {
            // Se deja rastro (sin el mensaje de la excepción, que podría incluir datos del registro) y se propaga
            error_log(sprintf('[Inventario] No se pudo registrar auditoría: accion=VERIFY_ASSET tabla=inventory_verifications id=%d usuario=%d codigo=%s',
                $recordId, $userId, (string)$e->getCode()));
            throw $e;
        }
    }
}
