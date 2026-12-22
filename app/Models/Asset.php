<?php

namespace App\Models;

use App\Core\Model;
use PDO;

class Asset extends Model
{
    /**
     * Condición física del bien (assets.asset_status e inventory_verifications.asset_status).
     * No representa el estado operativo (ACTIVO / ARCHIVADO / DADO_DE_BAJA), que va en operational_status.
     * Fase 9 (migración 008): + 'Para Reparación' y 'Para Baja', valores de AVALON. «Para Baja» es una condición
     * (propuesta), NO el estado DADO DE BAJA.
     */
    public const CONDITIONS = ['Nuevo', 'Bueno', 'Regular', 'Malo', 'Chatarra', 'Para Reparación', 'Para Baja'];

    /**
     * Fase 15 (unificación final) · ÚNICA definición de los estados de conservación que se pueden ELEGIR, en este orden,
     * en el registro, la edición y el inventario físico: valor guardado => texto visible (estados de AVALON).
     * Los valores guardados no cambian; 'Nuevo' y 'Chatarra' siguen siendo válidos sólo como valores ya existentes.
     */
    public const CONDITION_OPTIONS = ['Bueno' => 'BUEN ESTADO', 'Para Reparación' => 'PARA REPARACION', 'Malo' => 'MAL ESTADO',
        'Para Baja' => 'PARA BAJA', 'Regular' => 'REGULAR'];
    /** Texto visible de cualquier estado guardado (las cinco opciones y los valores históricos fuera de ellas) */
    public const CONDITION_LABELS = self::CONDITION_OPTIONS + ['Nuevo' => 'NUEVO', 'Chatarra' => 'CHATARRA'];
    /**
     * Fase 15 · Condición que exige un motivo de baja (assets.condition_reason_id → discharge_reasons). Es una PROPUESTA:
     * no cambia el estado operativo, no da de baja ni archiva el bien y no genera movimientos.
     */
    public const CONDITION_FOR_DISCHARGE = 'Para Baja';

    /** Fase 9 · Asignaciones que pueden quedar PENDIENTES (NULL) cuando AVALON no las informa */
    public const PENDING_REFS = ['responsible_id', 'office_id', 'location_id'];

    /** Fase 8 · Estado operativo (assets.operational_status, migración 007). Sustituye a deleted_at como baja. */
    public const STATUS_ACTIVE = 'ACTIVO';
    public const STATUS_ARCHIVED = 'ARCHIVADO';
    public const STATUS_DISCHARGED = 'DADO_DE_BAJA';
    public const STATUSES = [self::STATUS_ACTIVE, self::STATUS_ARCHIVED, self::STATUS_DISCHARGED];
    /** Padrón operativo: bienes inventariables (los dados de baja quedan sólo como histórico) */
    public const OPERATIONAL = [self::STATUS_ACTIVE, self::STATUS_ARCHIVED];
    public const STATUS_LABELS = [self::STATUS_ACTIVE => 'ACTIVO', self::STATUS_ARCHIVED => 'ARCHIVADO', self::STATUS_DISCHARGED => 'DADO DE BAJA'];

    /** SQL: el bien pertenece al padrón operativo (alias a) */
    public const SQL_OPERATIONAL = "a.operational_status IN ('ACTIVO', 'ARCHIVADO')";

    /**
     * Código patrimonial: texto (conserva ceros a la izquierda), sin espacios, hasta 50 caracteres.
     * Los 720 códigos existentes al 07/10/2026 cumplen este formato.
     */
    public const CODE_PATTERN = '/^[A-Za-z0-9][A-Za-z0-9._\/-]{0,49}$/';

    protected string $table = 'assets';
    /**
     * Fase 8: un bien nunca desaparece. La baja es un estado (operational_status) y los dados de baja siguen siendo
     * consultables (búsqueda, reporte de bajas, detalle). deleted_at se conserva sólo como dato histórico.
     */
    protected bool $useSoftDelete = false;

    /** Los bienes no se eliminan (ni física ni lógicamente): la baja es una operación explícita con movimiento. */
    public function delete($id): bool
    {
        throw new \LogicException('Los bienes patrimoniales no se eliminan: registre la baja.');
    }

    /** Uniones comunes a listados (LEFT: categoría y ubicación pueden faltar en datos heredados) */
    private const JOINS = "
        LEFT JOIN `asset_categories` c ON a.category_id = c.id
        LEFT JOIN `responsibles` r ON a.responsible_id = r.id
        LEFT JOIN `offices` o ON a.office_id = o.id
        LEFT JOIN `locations` l ON a.location_id = l.id
    ";

    /**
     * Listado de bienes con sus datos operativos (exportación). $status: un estado operativo, 'OPERATIVOS' o null (todos).
     */
    public function allWithRelations(?string $status = null, ?int $campaignId = null, string $invResult = ''): array
    {
        [$where, $params] = $this->statusWhere($status);
        [$invJoin, $invWhere] = $this->inventoryResultSql($campaignId, $invResult, $params);
        $stmt = $this->db->prepare("SELECT a.*, c.name AS category_name, r.dni AS responsible_code,
                       CONCAT(COALESCE(r.names, ''), ' ', COALESCE(r.surnames, '')) AS responsible_name,
                       o.code AS office_code, o.name AS office_name, l.code AS location_code, l.name AS location_name,
                       dr.name AS discharge_reason_name, ar.name AS archive_reason_name,
                       iv.id AS inv_verification_id, iv.found AS inv_found, iv.observations AS inv_observations
                FROM `assets` a " . self::JOINS . "
                LEFT JOIN `discharge_reasons` dr ON dr.code = a.discharge_reason
                LEFT JOIN `discharge_reasons` ar ON ar.id = a.archive_reason_id   -- migración 009
                {$invJoin}
                WHERE {$where}{$invWhere}
                ORDER BY a.custom_code ASC");
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /** Resultados de inventario filtrables en el listado de bienes (2026-12-02) */
    public const INVENTORY_RESULTS = ['ENCONTRADO', 'NO_ENCONTRADO', 'PENDIENTE'];

    /**
     * 2026-12-02 · Resultado del bien en una campaña de inventario (sólo lectura: no cambia el estado del bien).
     * Devuelve [JOIN, condición AND] y agrega el parámetro de la campaña. Sin campaña: un JOIN vacío con columnas NULL.
     * PENDIENTE = bien activo o archivado sin verificación en la campaña (criterio de la campaña abierta).
     */
    private function inventoryResultSql(?int $campaignId, string $invResult, array &$params): array
    {
        if (!$campaignId) {
            return ['LEFT JOIN (SELECT NULL AS id, NULL AS found, NULL AS observations, NULL AS asset_id) iv ON 1 = 0', ''];
        }
        $params['inv_campaign'] = $campaignId;
        $join = 'LEFT JOIN `inventory_verifications` iv ON iv.asset_id = a.id AND iv.campaign_id = :inv_campaign';
        $cond = match ($invResult) {
            'ENCONTRADO' => ' AND iv.found = 1',
            'NO_ENCONTRADO' => ' AND iv.found = 0',
            'PENDIENTE' => ' AND iv.id IS NULL AND ' . self::SQL_OPERATIONAL,
            default => '',
        };
        return [$join, $cond];
    }

    /** Campaña de referencia del listado de bienes: la abierta o, si no hay, la más reciente. */
    public function latestInventoryCampaign(): ?array
    {
        $row = $this->db->query("SELECT `id`, `year`, `title`, `status` FROM `inventory_campaigns`
                                 ORDER BY (`status` = 'OPEN') DESC, `year` DESC, `id` DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /** Condición SQL del filtro de estado operativo: 'OPERATIVOS' (por defecto), un estado, o 'TODOS' / null */
    private function statusWhere(?string $status): array
    {
        if ($status === null || $status === 'TODOS') {
            return ['1 = 1', []];
        }
        if (in_array($status, self::STATUSES, true)) {
            return ['a.operational_status = :st', ['st' => $status]];
        }
        return [self::SQL_OPERATIONAL, []];
    }

    /**
     * DataTables server-side. Fase 8: visibilidad institucional (todo el padrón para quien tiene ASSET_VIEW);
     * $status: 'OPERATIVOS' (activos + archivados, por defecto), un estado operativo o 'TODOS'.
     */
    public function getDatatable(string $status = 'OPERATIVOS', int $start = 0, int $length = 25, string $searchValue = '', string $orderCol = 'custom_code', string $orderDir = 'DESC', ?int $campaignId = null, string $invResult = ''): array
    {
        $allowedCols = [
            'custom_code' => 'a.custom_code',
            'type' => 'a.type',
            'category_name' => 'c.name',
            'responsible_name' => 'responsible_name',
            'office_name' => 'o.name',
            'location_name' => 'l.name',
            'asset_status' => 'a.asset_status',
            'operational_status' => 'a.operational_status',
        ];
        $col = $allowedCols[$orderCol] ?? 'a.id';
        $dir = strtoupper($orderDir) === 'ASC' ? 'ASC' : 'DESC';

        [$statusSql, $params] = $this->statusWhere($status);
        $tot = $this->db->prepare("SELECT COUNT(*) FROM `assets` a WHERE {$statusSql}");
        $tot->execute($params);
        $recordsTotal = (int)$tot->fetchColumn();

        [$invJoin, $invWhere] = $this->inventoryResultSql($campaignId, $invResult, $params);
        $where = [$statusSql . $invWhere];
        if ($searchValue !== '') {
            $terms = [];
            foreach (['a.custom_code', 'a.type', 'a.brand', 'a.model', 'a.serial_number', "CONCAT(r.names, ' ', r.surnames)", 'r.dni', 'o.name', 'l.name', 'c.name'] as $i => $expr) {
                $terms[] = "{$expr} LIKE :t{$i}";
                $params["t{$i}"] = "%{$searchValue}%";
            }
            $where[] = '(' . implode(' OR ', $terms) . ')';
        }
        $whereSql = implode(' AND ', $where);

        $countStmt = $this->db->prepare("SELECT COUNT(*) FROM `assets` a " . self::JOINS . " {$invJoin} WHERE {$whereSql}");
        $countStmt->execute($params);
        $recordsFiltered = (int)$countStmt->fetchColumn();

        $dataStmt = $this->db->prepare("
            SELECT a.id, a.custom_code, a.type, a.brand, a.model, a.serial_number, a.asset_status, a.operational_status,
                   c.name AS category_name,
                   CONCAT(COALESCE(r.names, ''), ' ', COALESCE(r.surnames, '')) AS responsible_name,
                   o.name AS office_name, l.name AS location_name,
                   iv.id AS inv_verification_id, iv.found AS inv_found, iv.observations AS inv_observations
            FROM `assets` a " . self::JOINS . " {$invJoin}
            WHERE {$whereSql}
            ORDER BY {$col} {$dir}, a.id {$dir}
            LIMIT :lim OFFSET :off
        ");
        foreach ($params as $k => $v) {
            $dataStmt->bindValue(":{$k}", $v, PDO::PARAM_STR);
        }
        $dataStmt->bindValue(':lim', $length, PDO::PARAM_INT);
        $dataStmt->bindValue(':off', $start, PDO::PARAM_INT);
        $dataStmt->execute();

        return ['recordsTotal' => $recordsTotal, 'recordsFiltered' => $recordsFiltered, 'data' => $dataStmt->fetchAll()];
    }

    /**
     * Bien con sus relaciones operativas (detalle, ficha, etiqueta). Incluye los dados de baja (siguen consultables).
     */
    public function findWithRelations(int $id)
    {
        $sql = "SELECT a.*,
                       c.code AS category_code, c.name AS category_name,
                       r.names AS responsible_names, r.surnames AS responsible_surnames, r.position AS responsible_position,
                       CONCAT(COALESCE(r.names, ''), ' ', COALESCE(r.surnames, '')) AS responsible_name,
                       r.dni AS responsible_dni, r.dni AS responsible_code, r.email AS responsible_email, r.phone AS responsible_phone,
                       o.name AS office_name, o.code AS office_code,
                       l.name AS location_name, l.code AS location_code, l.address AS location_address, l.description AS location_description,
                       u.full_name AS registered_by_name,
                       dr.name AS discharge_reason_name, ud.full_name AS discharged_by_name,
                       ar.name AS archive_reason_name, ua.full_name AS archived_by_name,
                       cr.code AS condition_reason_code, cr.name AS condition_reason_name
                FROM `assets` a " . self::JOINS . "
                LEFT JOIN `users` u ON a.created_by = u.id
                LEFT JOIN `discharge_reasons` dr ON (a.discharge_reason = dr.code OR a.discharge_reason = dr.name)
                LEFT JOIN `users` ud ON a.discharged_by = ud.id
                LEFT JOIN `discharge_reasons` ar ON a.archive_reason_id = ar.id   -- migración 009
                LEFT JOIN `users` ua ON a.archived_by = ua.id
                LEFT JOIN `discharge_reasons` cr ON a.condition_reason_id = cr.id   -- Fase 15 (migración 013): motivo de «Para Baja»
                WHERE a.id = :id";

        $stmt = $this->db->prepare($sql);
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        if ($row) {
            $row['operational_status_label'] = self::STATUS_LABELS[$row['operational_status']] ?? $row['operational_status'];
        }
        return $row;
    }

    /**
     * Fase 5 · Fila del bien bloqueada para escritura (SELECT … FOR UPDATE), dentro de una transacción.
     * Fase 8: incluye cualquier estado operativo; quien la llama valida el estado (p.ej. no editar un dado de baja).
     */
    public function findForUpdate(int $id): ?array
    {
        $stmt = $this->db->prepare("SELECT * FROM `{$this->table}` WHERE `id` = :id FOR UPDATE");
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /**
     * Fase 8 · Id del bien a partir de lo leído en un QR o escrito por el usuario: el código patrimonial (contenido de
     * los QR nuevos) o una URL antigua …/bienes/ficha/{id} (contenido de los QR generados hasta la Fase 7).
     * Devuelve la fila mínima (id, custom_code, operational_status) o null.
     */
    public function findByScan(string $scanned): ?array
    {
        $scanned = trim($scanned);
        if ($scanned === '') {
            return null;
        }
        $stmt = $this->db->prepare('SELECT `id`, `custom_code`, `operational_status` FROM `assets` WHERE `custom_code` = :c');
        $stmt->execute(['c' => $scanned]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row && preg_match('#/bienes/ficha/(\d+)/?(?:[?\#].*)?$#', $scanned, $m)) {
            $stmt = $this->db->prepare('SELECT `id`, `custom_code`, `operational_status` FROM `assets` WHERE `id` = :id');
            $stmt->execute(['id' => (int)$m[1]]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
        }
        return $row ?: null;
    }

    /**
     * Fase 8 · Cambio de estado operativo (baja, archivamiento, reactivación). Llamar dentro de la transacción de la
     * operación, con la fila ya bloqueada (findForUpdate). Audita con su propia acción (BAJA / ARCHIVAR / REACTIVAR) y los
     * valores anteriores y nuevos de las columnas que cambian.
     */
    public function changeOperationalStatus(int $id, array $locked, array $data, string $action): void
    {
        $set = [];
        $params = ['_id' => $id];
        foreach ($data as $col => $val) {
            if (!preg_match('/^[a-z_]+$/', $col)) {
                throw new \InvalidArgumentException("Columna no válida: {$col}");
            }
            $set[] = "`{$col}` = :{$col}";
            $params[$col] = $val;
        }
        $stmt = $this->db->prepare('UPDATE `assets` SET ' . implode(', ', $set) . ' WHERE `id` = :_id');
        $stmt->execute($params);
        if ($stmt->rowCount() !== 1) {
            throw new \RuntimeException('No se actualizó el estado del bien');
        }
        $old = array_intersect_key($locked, $data);
        $this->logActivity($action, $id, $old + ['custom_code' => $locked['custom_code']], $data + ['custom_code' => $locked['custom_code']]);
    }

    /**
     * Fase 8 · Registra la ruta del QR regenerado. Conserva updated_at: el QR es un dato derivado del código, no una
     * modificación del bien (si cambiara, una edición abierta en ese momento recibiría un falso 409 de concurrencia).
     */
    public function setQrCode(int $id, string $path): void
    {
        $old = $this->db->prepare('SELECT `qr_code` FROM `assets` WHERE `id` = :id');
        $old->execute(['id' => $id]);
        $previous = $old->fetchColumn();
        $this->db->prepare('UPDATE `assets` SET `qr_code` = :q, `updated_at` = `updated_at` WHERE `id` = :id')->execute(['q' => $path, 'id' => $id]);
        $this->logActivity('UPDATE', $id, ['qr_code' => $previous !== false ? $previous : null], ['qr_code' => $path]);
    }

    /**
     * Obtener fotos adicionales de un bien
     */
    public function getAdditionalPhotos(int $assetId): array
    {
        $sql = "SELECT * FROM `asset_photos` WHERE `asset_id` = :asset_id";
        $stmt = $this->db->prepare($sql);
        $stmt->execute(['asset_id' => $assetId]);
        return $stmt->fetchAll();
    }

    /**
     * Guardar fotos adicionales asociadas a un bien
     */
    public function savePhotos(int $assetId, array $photoPaths)
    {
        $sql = "INSERT INTO `asset_photos` (`asset_id`, `photo_path`) VALUES (:asset_id, :photo_path)";
        $stmt = $this->db->prepare($sql);
        foreach ($photoPaths as $path) {
            $stmt->execute([
                'asset_id' => $assetId,
                'photo_path' => $path
            ]);
        }
    }
}
