<?php

namespace App\Services\Mobile;

use App\Core\Database;
use App\Models\Asset;
use App\Models\InventoryVerification;
use App\Services\ImageUploadService;
use App\Services\InventoryVerificationService;
use App\Services\QrService;
use App\Services\VerificationError;
use PDO;

/**
 * INVENT Mobile Fase 3 · Sincronización de verificaciones registradas en la app (con o sin conexión).
 *
 * Contrato: un resultado por op_uuid — ACCEPTED, ALREADY_PROCESSED, CONFLICT, REJECTED (o ERROR, transitorio: no se
 * guarda y la app reintenta). Idempotencia: mobile_sync_operations.op_uuid es UNIQUE y guarda el resultado definitivo;
 * reenviar la misma operación devuelve ALREADY_PROCESSED con ese resultado, sin volver a verificar ni auditar.
 *
 * POLÍTICA DE AUTORIZACIÓN (explícita): cada operación se valida contra la autorización VIGENTE AL SINCRONIZAR, no contra
 * la que existía cuando se registró sin conexión. Si al sincronizar el usuario ya no tiene INVENTORY_EDIT, la asignación
 * fue revocada, el bien salió del alcance o la campaña se cerró, la operación se RECHAZA con su motivo (la app la
 * conserva como RECHAZADA, visible, nunca como sincronizada). Así una revocación tiene efecto también sobre lo que se
 * hizo sin conexión antes de ella.
 *
 * La verificación se registra con InventoryVerificationService (la misma lógica que la web), dentro de una transacción
 * que incluye la auditoría VERIFY_ASSET y la fila de idempotencia.
 */
final class SyncService
{
    public const MAX_BATCH = 50;
    public const MAX_PHOTOS_PER_OP = 3;

    /** Campos físicos que una verificación puede cambiar, comparados contra la base descargada para detectar conflictos */
    private const PHYSICAL = ['asset_status', 'condition_reason_id', 'office_id', 'responsible_id', 'location_id', 'category_id', 'characteristics'];

    private PDO $db;
    private CampaignAssignmentService $scope;
    private InventoryVerificationService $verifier;

    public function __construct()
    {
        $this->db = Database::getConnection();
        $this->scope = new CampaignAssignmentService();
        $this->verifier = new InventoryVerificationService();
    }

    public function process(array $op): array
    {
        $uuid = $op['op_uuid'] ?? null;
        if (!MobileApi::isUuid($uuid)) {
            return $this->result($uuid, 'REJECTED', 422, 'OPERATION_INVALID', 'La operación no tiene un op_uuid v4 válido.');
        }
        $shapeError = $this->shapeError($op);
        if ($shapeError !== null) {
            return $this->result($uuid, 'REJECTED', 422, 'OPERATION_INVALID', $shapeError);
        }
        $hash = hash('sha256', json_encode(self::canonical($op), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        $stored = $this->stored($uuid);
        if ($stored !== null) {
            return $this->replay($stored, $hash);
        }

        $userId = MobileContext::userId();
        $campaignId = (int)$op['campaign_id'];
        $assetId = (int)$op['asset_id'];
        $data = $op['data'];

        // Comprobaciones del servidor, con la autorización VIGENTE (política documentada arriba)
        $campaign = $this->scope->campaign($campaignId);
        if ($campaign === null) {
            return $this->result($uuid, 'REJECTED', 404, 'CAMPAIGN_NOT_FOUND', 'La campaña no existe.');
        }
        $reject = function (int $status, string $code, string $message) use ($uuid, $op, $hash) {
            return $this->storeFinal($op, $hash, 'RECHAZADA', $this->result($uuid, 'REJECTED', $status, $code, $message));
        };
        if (!MobileContext::can('INVENTORY_EDIT')) {
            return $reject(403, 'FORBIDDEN', 'Su usuario ya no tiene permiso para registrar verificaciones (INVENTORY_EDIT).');
        }
        $assignments = $this->scope->activeAssignments($campaignId, $userId);
        if (!$assignments) {
            return $reject(403, 'CAMPAIGN_NOT_ASSIGNED', 'La campaña ya no está asignada a su usuario (asignación revocada o inexistente).');
        }
        if ($campaign['status'] !== 'OPEN') {
            return $reject(409, 'CAMPAIGN_CLOSED', 'La campaña está cerrada.');
        }
        if ($this->scope->scopedAsset($campaignId, $assignments, $assetId) === null) {
            // La MISMA respuesta si el bien es de otro responsable, está dado de baja o no existe (no se revela nada de
            // él). Un id inexistente no se guarda: no hay bien al que referir la operación.
            $message = 'El bien no está dentro del alcance asignado en esta campaña.';
            return $this->assetExists($assetId) ? $reject(403, 'ASSET_OUT_OF_SCOPE', $message)
                : $this->result($uuid, 'REJECTED', 403, 'ASSET_OUT_OF_SCOPE', $message);
        }

        try {
            $cmd = $this->verifier->prepare($campaignId, $assetId, [
                'found' => (string)$data['found'],
                'asset_status' => $data['asset_status'] ?? null,
                'condition_reason_id' => array_key_exists('condition_reason_id', $data) ? ($data['condition_reason_id'] ?? 0) : null,
                'office_id' => $data['office_id'] ?? null,
                'responsible_id' => $data['responsible_id'] ?? null,
                'location_id' => $data['location_id'] ?? null,
                'category_id' => $data['category_id'] ?? null,
                'characteristics' => $data['characteristics'] ?? null,
                'observations' => $data['observations'] ?? '',
            ]);
        } catch (VerificationError $e) {
            return $reject($e->status === 404 ? 404 : 422, $e->errorCode, $e->getMessage());
        }

        $deviceId = (int)MobileContext::$device['id'];
        $base = is_array($op['base_asset'] ?? null) ? $op['base_asset'] : null;
        $changed = [];
        try {
            $applied = $this->verifier->apply($cmd, $userId, (string)$op['base_verification_token'], null, [
                'audit_extra' => ['origen' => 'APP_MOVIL', 'op_uuid' => $uuid, 'device_id' => $deviceId,
                                  'hora_dispositivo' => $op['device_created_at'] ?? null],
                'check_asset' => function (array $locked) use ($cmd, $base, $op, &$changed) {
                    $changed = $this->changedFields($cmd, $locked, $base, $op['base_asset_version'] ?? null);
                    if ($changed) {
                        throw VerificationError::conflict(null, 'ASSET_CHANGED');
                    }
                },
                'after' => function (int $verificationId) use ($op, $hash, $uuid) {
                    $this->insertRow($op, $hash, 'SINCRONIZADA', 200, null,
                        $this->result($uuid, 'ACCEPTED', 200, null, 'Verificación registrada.') + ['verification_id' => $verificationId], $verificationId);
                },
            ]);
        } catch (VerificationError $e) {
            // ¿Otra petición con el mismo op_uuid se procesó en paralelo? Entonces es un reenvío, no un conflicto.
            $stored = $this->stored($uuid);
            if ($stored !== null) {
                return $this->replay($stored, $hash);
            }
            if ($e->isConflict()) {
                $code = $e->errorCode;
                $message = $code === 'ASSET_CHANGED'
                    ? 'El bien cambió en el servidor después de la descarga (' . implode(', ', $changed) . '). No se aplicó nada.'
                    : 'El bien fue verificado por otra persona o desde otro dispositivo después de la descarga. No se aplicó nada.';
                return $this->storeFinal($op, $hash, 'CONFLICTO', $this->result($uuid, 'CONFLICT', 409, $code, $message) + [
                    'conflict' => ['fields' => $changed, 'server' => $this->serverState($campaignId, $assetId)],
                ]);
            }
            return $reject($e->status === 404 ? 404 : 422, $e->errorCode, $e->getMessage());
        }

        // Igual que la web tras verificar: el QR del bien queda generado
        $fresh = (new Asset())->findWithRelations($assetId);
        if ($fresh) {
            QrService::ensureQr($fresh);
        }
        $result = $this->result($uuid, 'ACCEPTED', 200, null, 'Verificación registrada.') + [
            'verification_id' => $applied['verification_id'],
            'server' => $this->serverState($campaignId, $assetId),
        ];
        $this->db->prepare('UPDATE `mobile_sync_operations` SET result_json = :r WHERE op_uuid = :u')
            ->execute(['r' => json_encode($result, JSON_UNESCAPED_UNICODE), 'u' => $uuid]);
        return $result;
    }

    /** GET /sync/operations/{op_uuid}: resultado guardado de una operación propia (recuperación tras un corte) */
    public function status(string $uuid): ?array
    {
        $stored = $this->stored($uuid);
        if ($stored === null || (int)$stored['user_id'] !== MobileContext::userId()) {
            return null;
        }
        return json_decode($stored['result_json'], true) + ['photos' => $this->photoCount((int)$stored['id'])] + $this->verificationStatus($stored);
    }

    /**
     * Evidencia fotográfica de una operación ACEPTADA de un bien HALLADO. Idempotente por photo_uuid; máximo 3 por
     * operación. Revalida permiso, asignación y campaña.
     * 2026-11-11 (pedido del usuario): la PRIMERA foto de la verificación pasa a ser la FOTO PRINCIPAL del bien (la foto
     * más reciente del bien constatado). La principal anterior no se pierde: queda en las fotografías adicionales
     * (asset_photos). Las demás fotos de la operación se guardan como adicionales, como antes. El cambio de foto no
     * altera la versión del bien (updated_at), para no generar conflictos en el teléfono.
     * @return array{0:int, 1:array} [status HTTP, respuesta]
     */
    public function photo(string $opUuid, array $in): array
    {
        $fail = fn(int $s, string $c, string $m) => [$s, ['success' => false, 'error_code' => $c, 'message' => $m]];
        $photoUuid = $in['photo_uuid'] ?? null;
        if (!MobileApi::isUuid($photoUuid) || !is_string($in['content'] ?? null)) {
            return $fail(422, 'PHOTO_INVALID', 'Faltan photo_uuid (v4) o el contenido de la imagen.');
        }
        $stored = $this->stored($opUuid);
        if ($stored === null || (int)$stored['user_id'] !== MobileContext::userId()) {
            return $fail(404, 'OPERATION_NOT_FOUND', 'Operación no encontrada.');
        }
        $st = $this->db->prepare('SELECT * FROM `mobile_sync_photos` WHERE photo_uuid = :p');
        $st->execute(['p' => $photoUuid]);
        if ($existing = $st->fetch(PDO::FETCH_ASSOC)) {
            if ((int)$existing['sync_operation_id'] !== (int)$stored['id']) {
                return $fail(409, 'PHOTO_UUID_REUSED', 'El identificador de la foto ya se usó en otra operación.');
            }
            return [200, ['success' => true, 'data' => ['result' => 'ALREADY_PROCESSED', 'photo_uuid' => $photoUuid]]];
        }
        if ($stored['status'] !== 'SINCRONIZADA') {
            return $fail(409, 'OPERATION_NOT_ACCEPTED', 'La operación no fue aceptada: no admite evidencias.');
        }
        $st = $this->db->prepare('SELECT found FROM `inventory_verifications` WHERE id = :id');
        $st->execute(['id' => (int)$stored['verification_id']]);
        $found = $st->fetchColumn();
        if ($found === false) {
            // La web anuló la verificación (queda en inventory_verification_history): no se agrega evidencia a algo anulado
            return $fail(409, 'VERIFICATION_ANNULLED', 'La verificación de esta operación fue anulada en el servidor: la evidencia no se registra.');
        }
        if ((int)$found !== 1) {
            return $fail(422, 'PHOTO_NOT_ALLOWED', 'Un bien no hallado no lleva evidencia fotográfica.');
        }
        if (!MobileContext::can('INVENTORY_EDIT')) {
            return $fail(403, 'FORBIDDEN', 'Su usuario ya no tiene permiso para registrar verificaciones.');
        }
        $campaignId = (int)$stored['campaign_id'];
        $assetId = (int)$stored['asset_id'];
        $assignments = $this->scope->activeAssignments($campaignId, MobileContext::userId());
        $campaign = $this->scope->campaign($campaignId);
        if (!$assignments || ($campaign['status'] ?? '') !== 'OPEN' || $this->scope->scopedAsset($campaignId, $assignments, $assetId) === null) {
            return $fail(403, 'NOT_AUTHORIZED_ANYMORE', 'La campaña está cerrada o el bien ya no está en su alcance.');
        }
        if ($this->photoCount((int)$stored['id']) >= self::MAX_PHOTOS_PER_OP) {
            return $fail(422, 'PHOTO_LIMIT', 'La verificación ya tiene ' . self::MAX_PHOTOS_PER_OP . ' fotografías.');
        }
        $path = ImageUploadService::fromDataUri($in['content'], 'asset_mobile_' . $assetId);
        if ($path === null) {
            return $fail(422, 'PHOTO_INVALID', 'La foto no es una imagen JPG, PNG o WebP válida de hasta 5 MB.');
        }
        $this->db->beginTransaction();
        try {
            $isMain = $this->photoCount((int)$stored['id']) === 0;
            $previousMain = null;
            if ($isMain) {
                $lock = $this->db->prepare('SELECT main_photo FROM `assets` WHERE id = :a FOR UPDATE');
                $lock->execute(['a' => $assetId]);
                $previousMain = $lock->fetchColumn() ?: null;
                if ($previousMain !== null) {
                    // La principal anterior pasa a la galería del bien (no se borra ningún archivo)
                    $this->db->prepare('INSERT INTO `asset_photos` (asset_id, photo_path) VALUES (:a, :p)')->execute(['a' => $assetId, 'p' => $previousMain]);
                }
                $this->db->prepare('UPDATE `assets` SET main_photo = :p, updated_at = updated_at WHERE id = :a')->execute(['a' => $assetId, 'p' => $path]);
                $assetPhotoId = null;
            } else {
                $this->db->prepare('INSERT INTO `asset_photos` (asset_id, photo_path) VALUES (:a, :p)')->execute(['a' => $assetId, 'p' => $path]);
                $assetPhotoId = (int)$this->db->lastInsertId();
            }
            $this->db->prepare('INSERT INTO `mobile_sync_photos` (photo_uuid, sync_operation_id, asset_photo_id, photo_path) VALUES (:u, :o, :ap, :p)')
                ->execute(['u' => $photoUuid, 'o' => $stored['id'], 'ap' => $assetPhotoId, 'p' => $path]);
            MobileApi::audit(MobileContext::userId(), 'MOBILE_EVIDENCE_PHOTO', $isMain ? 'assets' : 'asset_photos', $isMain ? $assetId : $assetPhotoId,
                ['op_uuid' => $opUuid, 'photo_uuid' => $photoUuid, 'asset_id' => $assetId, 'campaign_id' => $campaignId,
                 'foto_principal' => $isMain, 'foto_principal_anterior' => $previousMain,
                 'verification_id' => (int)$stored['verification_id'], 'foto' => $path, 'device_id' => (int)MobileContext::$device['id']]);
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            @unlink(\App\Services\UploadPaths::uploaded($path));
            if ($e instanceof \PDOException && (int)($e->errorInfo[1] ?? 0) === 1062) {
                return [200, ['success' => true, 'data' => ['result' => 'ALREADY_PROCESSED', 'photo_uuid' => $photoUuid]]];
            }
            throw $e;
        }
        return [201, ['success' => true, 'data' => ['result' => 'ACCEPTED', 'photo_uuid' => $photoUuid, 'asset_photo_id' => $assetPhotoId, 'main_photo' => $isMain]]];
    }

    // ── auxiliares ────────────────────────────────────────────────────────────────────────────────────────────────

    private function shapeError(array $op): ?string
    {
        if (($op['type'] ?? 'VERIFY') !== 'VERIFY') {
            return 'Tipo de operación no admitido.';
        }
        foreach (['campaign_id', 'asset_id'] as $k) {
            if (!is_int($op[$k] ?? null) || $op[$k] <= 0) {
                return "Falta {$k}.";
            }
        }
        if (!is_array($op['data'] ?? null) || !in_array((string)($op['data']['found'] ?? ''), ['0', '1'], true)) {
            return 'Faltan los datos de la verificación (found 0/1).';
        }
        if (!is_string($op['base_verification_token'] ?? null)) {
            return 'Falta base_verification_token (vacío si el bien estaba pendiente al descargar).';
        }
        if (isset($op['device_created_at']) && (!is_string($op['device_created_at']) || strlen($op['device_created_at']) > 40)) {
            return 'device_created_at no es válido.';
        }
        if (mb_strlen((string)($op['data']['observations'] ?? '')) > 2000) {
            return 'Las observaciones admiten como máximo 2000 caracteres.';
        }
        return null;
    }

    /**
     * Campos que la operación modifica y que cambiaron en el servidor desde la descarga. Sólo un bien HALLADO modifica
     * el padrón. Sin la foto de la base (clientes antiguos) se compara la versión completa (updated_at).
     */
    private function changedFields(array $cmd, array $locked, ?array $base, ?string $baseVersion): array
    {
        if ($cmd['found'] !== 1) {
            return [];
        }
        if ($base === null) {
            $current = MobileApi::iso($locked['updated_at']);
            return ($baseVersion !== null && $current !== null && strtotime($baseVersion) === strtotime($current)) ? [] : ['version'];
        }
        $touched = ['asset_status', 'condition_reason_id'];
        foreach (['office_id', 'responsible_id', 'location_id', 'category_id'] as $k) {
            if ($cmd[$k] > 0) {
                $touched[] = $k;
            }
        }
        if ($cmd['characteristics'] !== null) {
            $touched[] = 'characteristics';
        }
        $norm = fn($v) => $v === null || $v === '' ? null : (string)$v;
        $changed = [];
        foreach ($touched as $k) {
            if (array_key_exists($k, $base) && $norm($base[$k]) !== $norm($locked[$k] ?? null)) {
                $changed[] = $k;
            }
        }
        return $changed;
    }

    /** Estado vigente del bien y de su verificación en el servidor (campos físicos, versión y ficha de concurrencia) */
    private function serverState(int $campaignId, int $assetId): array
    {
        $st = $this->db->prepare('SELECT a.id, a.custom_code, a.' . implode(', a.', self::PHYSICAL) . ', a.operational_status, a.updated_at
                                  FROM `assets` a WHERE a.id = :id');
        $st->execute(['id' => $assetId]);
        $a = $st->fetch(PDO::FETCH_ASSOC) ?: [];
        foreach (['condition_reason_id', 'office_id', 'responsible_id', 'location_id', 'category_id', 'id'] as $k) {
            if (array_key_exists($k, $a)) {
                $a[$k] = $a[$k] !== null ? (int)$a[$k] : null;
            }
        }
        $a['version'] = MobileApi::iso($a['updated_at'] ?? null);
        unset($a['updated_at']);
        $v = (new InventoryVerification())->getByCampaignAndAsset($campaignId, $assetId);
        return [
            'asset' => $a,
            'verification' => $v === null ? null : [
                'found' => (int)$v['found'], 'asset_status' => $v['asset_status'], 'office_id' => $v['office_id'] !== null ? (int)$v['office_id'] : null,
                'responsible_id' => $v['responsible_id'] !== null ? (int)$v['responsible_id'] : null, 'observations' => $v['observations'],
                'verified_at' => MobileApi::iso($v['verified_at']), 'verified_by_name' => $v['verified_by_name'],
                'token' => InventoryVerification::token($v),
            ],
        ];
    }

    private function stored(string $uuid): ?array
    {
        $st = $this->db->prepare('SELECT * FROM `mobile_sync_operations` WHERE op_uuid = :u');
        $st->execute(['u' => $uuid]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    private function replay(array $stored, string $hash): array
    {
        $uuid = $stored['op_uuid'];
        if ((int)$stored['user_id'] !== MobileContext::userId()) {
            return $this->result($uuid, 'REJECTED', 409, 'OP_UUID_CONFLICT', 'El identificador de la operación ya fue usado.');
        }
        if (!hash_equals($stored['payload_hash'], $hash)) {
            return $this->result($uuid, 'REJECTED', 409, 'OP_UUID_REUSED', 'El identificador de la operación ya se usó con otro contenido.');
        }
        $original = json_decode($stored['result_json'], true);
        return ['op_uuid' => $uuid, 'result' => 'ALREADY_PROCESSED', 'http_code' => 200, 'error_code' => null,
                'message' => 'La operación ya había sido procesada; no se aplicó de nuevo.', 'original' => $original]
            + $this->verificationStatus($stored);
    }

    /**
     * Situación ACTUAL de la verificación que creó una operación aceptada (SINCRONIZADA): CURRENT si sigue registrada,
     * ANNULLED si la web la anuló después (queda sólo en inventory_verification_history). El resultado original se
     * devuelve igual (idempotencia); este dato le dice a la app que no lo muestre como verificación vigente.
     * Operaciones rechazadas o en conflicto: no aplica (arreglo vacío).
     */
    private function verificationStatus(array $stored): array
    {
        if ($stored['status'] !== 'SINCRONIZADA' || $stored['verification_id'] === null) {
            return [];
        }
        $st = $this->db->prepare('SELECT COUNT(*) FROM `inventory_verifications` WHERE id = :id');
        $st->execute(['id' => (int)$stored['verification_id']]);
        return ['verification_status' => (int)$st->fetchColumn() > 0 ? 'CURRENT' : 'ANNULLED'];
    }

    /** Guarda un resultado definitivo (rechazo o conflicto) con su auditoría; ante un reenvío simultáneo, devuelve el guardado */
    private function storeFinal(array $op, string $hash, string $status, array $result): array
    {
        $this->db->beginTransaction();
        try {
            $this->insertRow($op, $hash, $status, $result['http_code'], $result['error_code'], $result, null);
            MobileApi::audit(MobileContext::userId(), $status === 'CONFLICTO' ? 'MOBILE_SYNC_CONFLICT' : 'MOBILE_SYNC_REJECTED',
                'mobile_sync_operations', (int)$this->db->lastInsertId(), ['op_uuid' => $op['op_uuid'], 'campaign_id' => (int)$op['campaign_id'],
                'asset_id' => (int)$op['asset_id'], 'codigo' => $result['error_code'], 'device_id' => (int)MobileContext::$device['id']]);
            $this->db->commit();
            return $result;
        } catch (\PDOException $e) {
            $this->db->rollBack();
            if ((int)($e->errorInfo[1] ?? 0) === 1062 && ($stored = $this->stored($op['op_uuid'])) !== null) {
                return $this->replay($stored, $hash);
            }
            throw $e;
        }
    }

    private function insertRow(array $op, string $hash, string $status, int $http, ?string $code, array $result, ?int $verificationId): void
    {
        $this->db->prepare('INSERT INTO `mobile_sync_operations`
            (op_uuid, op_type, user_id, device_id, campaign_id, asset_id, payload_hash, status, http_code, error_code, result_json, verification_id, device_created_at)
            VALUES (:u, \'VERIFY\', :usr, :dev, :c, :a, :h, :s, :http, :code, :r, :v, :dca)')
            ->execute(['u' => $op['op_uuid'], 'usr' => MobileContext::userId(), 'dev' => (int)MobileContext::$device['id'],
                       'c' => (int)$op['campaign_id'], 'a' => (int)$op['asset_id'], 'h' => $hash, 's' => $status, 'http' => $http,
                       'code' => $code, 'r' => json_encode($result, JSON_UNESCAPED_UNICODE), 'v' => $verificationId,
                       'dca' => $op['device_created_at'] ?? null]);
    }

    private function photoCount(int $syncOperationId): int
    {
        $st = $this->db->prepare('SELECT COUNT(*) FROM `mobile_sync_photos` WHERE sync_operation_id = :o');
        $st->execute(['o' => $syncOperationId]);
        return (int)$st->fetchColumn();
    }

    private function assetExists(int $id): bool
    {
        $st = $this->db->prepare('SELECT COUNT(*) FROM `assets` WHERE id = :id');
        $st->execute(['id' => $id]);
        return (int)$st->fetchColumn() === 1;
    }

    private function result(mixed $uuid, string $result, int $http, ?string $code, string $message): array
    {
        return ['op_uuid' => is_string($uuid) ? $uuid : null, 'result' => $result, 'http_code' => $http, 'error_code' => $code, 'message' => $message];
    }

    /** Orden estable de las claves, para que el hash no dependa del orden en que la app serializa el JSON */
    private static function canonical(mixed $v): mixed
    {
        if (!is_array($v)) {
            return $v;
        }
        if (array_is_list($v)) {
            return array_map([self::class, 'canonical'], $v);
        }
        ksort($v);
        return array_map([self::class, 'canonical'], $v);
    }
}
