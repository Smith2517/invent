<?php

namespace App\Services;

use App\Core\Database;
use App\Models\Asset;
use App\Models\InventoryVerification;
use App\Services\Mobile\CampaignAssignmentService;
use App\Services\Mobile\MobileApi;
use PDO;

/**
 * INVENT Mobile · Asignación EXCLUSIVA de bienes por campaña (tablas de las migraciones 014 y 015, sin cambios de estructura).
 *
 * Reglas:
 *  - La unidad de asignación es (campaña, responsable, bienes concretos). Un responsable puede tener bienes de varias
 *    oficinas; las oficinas y ubicaciones sólo FILTRAN la búsqueda: lo que se guarda es la lista explícita (LISTA), que
 *    admite bienes sin oficina o sin ubicación.
 *  - EXCLUSIVIDAD: un bien tiene como máximo UN responsable por campaña (puede estar en otras campañas). La comprueba el
 *    servidor dentro de una transacción que primero BLOQUEA la fila de la campaña (SELECT … FOR UPDATE): las escrituras
 *    concurrentes sobre la misma campaña se ejecutan una después de otra y la segunda ve lo que guardó la primera.
 *    Un bien ya asignado a otro responsable NUNCA se reasigna en silencio: se rechaza toda la operación con el detalle.
 *  - Retirar y reasignar no borran nada: la asignación afectada queda REVOCADA (con motivo) y, si le quedan bienes, se
 *    crea otra con los restantes. Todo se audita (módulo Inventario). Las operaciones offline del teléfono siguen sujetas
 *    a la autorización vigente: el servidor las valida contra las asignaciones activas al sincronizar (SyncService).
 *  - Sólo campañas ABIERTAS admiten cambios. Asignables: usuarios activos con INVENTORY_EDIT.
 *  - Las asignaciones antiguas por OFICINA / UBICACION / CAMPANA (sólo existen en bases de prueba) se siguen respetando:
 *    cuentan para la exclusividad y el panel; ya no se crean. Al retirar uno de sus bienes se convierten en LISTA.
 */
class CampaignAssignmentAdmin
{
    public const SCOPES = ['CAMPANA' => 'Campaña completa', 'OFICINA' => 'Oficina', 'UBICACION' => 'Ubicación', 'LISTA' => 'Lista de bienes'];
    public const MAX_SELECTION = 5000;
    public const MAX_RESULTS = 500;

    private PDO $db;

    public function __construct()
    {
        $this->db = Database::getConnection();
    }

    /** ¿Están aplicadas las migraciones 014 y 015 en la base conectada? */
    public static function available(): bool
    {
        return MobileApi::isAvailable();
    }

    public function campaigns(): array
    {
        return $this->db->query('SELECT id, year, title, status FROM `inventory_campaigns` ORDER BY year DESC, id DESC')->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Usuarios activos con INVENTORY_EDIT */
    public function eligibleUsers(): array
    {
        return $this->db->query(
            "SELECT u.id, u.username, u.full_name, r.name AS role_name
             FROM `users` u JOIN `roles` r ON r.id = u.role_id
             WHERE u.status = 1 AND u.deleted_at IS NULL AND EXISTS (
                 SELECT 1 FROM `role_permissions` rp JOIN `permissions` p ON p.id = rp.permission_id
                 WHERE rp.role_id = u.role_id AND p.code = 'INVENTORY_EDIT')
             ORDER BY u.full_name"
        )->fetchAll(PDO::FETCH_ASSOC);
    }

    public function offices(): array
    {
        return $this->db->query('SELECT id, code, name FROM `offices` WHERE status = 1 AND deleted_at IS NULL ORDER BY name')->fetchAll(PDO::FETCH_ASSOC);
    }

    public function locations(): array
    {
        return $this->db->query('SELECT id, code, name FROM `locations` WHERE status = 1 AND deleted_at IS NULL ORDER BY name')->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Historial de asignaciones de la campaña (activas y revocadas), con autores y bienes que cubren hoy */
    public function listForCampaign(int $campaignId): array
    {
        $st = $this->db->prepare(
            "SELECT s.*, u.full_name AS user_name, u.username, o.name AS office_name, l.name AS location_name,
                    ab.full_name AS assigned_by_name, ub.full_name AS updated_by_name, rb.full_name AS revoked_by_name,
                    (SELECT COUNT(*) FROM `inventory_campaign_assignment_assets` x WHERE x.assignment_id = s.id) AS list_size
             FROM `inventory_campaign_assignments` s
             JOIN `users` u ON u.id = s.user_id
             LEFT JOIN `offices` o ON o.id = s.office_id
             LEFT JOIN `locations` l ON l.id = s.location_id
             LEFT JOIN `users` ab ON ab.id = s.assigned_by
             LEFT JOIN `users` ub ON ub.id = s.updated_by
             LEFT JOIN `users` rb ON rb.id = s.revoked_by
             WHERE s.campaign_id = :c
             ORDER BY s.status, u.full_name, s.id"
        );
        $st->execute(['c' => $campaignId]);
        $rows = $st->fetchAll(PDO::FETCH_ASSOC);
        $scope = new CampaignAssignmentService();
        foreach ($rows as &$r) {
            $r['asset_count'] = $r['status'] === 'ACTIVA' ? $scope->countScoped($campaignId, [$r]) : (int)$r['list_size'];
        }
        return $rows;
    }

    public function find(int $id): ?array
    {
        $st = $this->db->prepare('SELECT * FROM `inventory_campaign_assignments` WHERE id = :id');
        $st->execute(['id' => $id]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return null;
        }
        $st = $this->db->prepare('SELECT a.id, a.custom_code, a.type FROM `inventory_campaign_assignment_assets` x
                                  JOIN `assets` a ON a.id = x.asset_id WHERE x.assignment_id = :id ORDER BY a.custom_code');
        $st->execute(['id' => $id]);
        $row['assets'] = $st->fetchAll(PDO::FETCH_ASSOC);
        return $row;
    }

    // ── Consultas: cobertura, panel, búsqueda ─────────────────────────────────────────────────────────────────────

    /**
     * Cobertura real de la campaña: una fila por (bien, asignación ACTIVA que lo cubre), dentro del universo de la
     * campaña (InventoryVerification::universeSql, la misma regla que la web y la app).
     * @return array<int, array{asset_id: int, user_id: int, assignment_id: int, verified: bool}>
     */
    private function coverage(int $campaignId): array
    {
        $params = ['cl' => $campaignId, 'cd' => $campaignId, 'cv' => $campaignId];
        $universe = (new InventoryVerification())->universeSql($campaignId, $params);
        $st = $this->db->prepare(
            "SELECT cov.asset_id, cov.user_id, cov.assignment_id, (v.id IS NOT NULL) AS verified
             FROM (
                 SELECT x.asset_id, s.user_id, s.id AS assignment_id
                 FROM `inventory_campaign_assignments` s
                 JOIN `inventory_campaign_assignment_assets` x ON x.assignment_id = s.id
                 WHERE s.campaign_id = :cl AND s.status = 'ACTIVA' AND s.scope_type = 'LISTA'
                 UNION ALL
                 SELECT a2.id, s.user_id, s.id
                 FROM `inventory_campaign_assignments` s
                 JOIN `assets` a2 ON s.scope_type = 'CAMPANA'
                                  OR (s.scope_type = 'OFICINA' AND a2.office_id = s.office_id)
                                  OR (s.scope_type = 'UBICACION' AND a2.location_id = s.location_id)
                 WHERE s.campaign_id = :cd AND s.status = 'ACTIVA' AND s.scope_type <> 'LISTA'
             ) cov
             JOIN `assets` a ON a.id = cov.asset_id
             LEFT JOIN `inventory_verifications` v ON v.asset_id = a.id AND v.campaign_id = :cv
             WHERE {$universe}"
        );
        $st->execute($params);
        return array_map(fn($r) => ['asset_id' => (int)$r['asset_id'], 'user_id' => (int)$r['user_id'],
            'assignment_id' => (int)$r['assignment_id'], 'verified' => (bool)$r['verified']], $st->fetchAll(PDO::FETCH_ASSOC));
    }

    /** bien → [user_id => true] */
    private function holders(array $coverage): array
    {
        $map = [];
        foreach ($coverage as $c) {
            $map[$c['asset_id']][$c['user_id']] = true;
        }
        return $map;
    }

    /** Total del universo de la campaña y cuántos tienen verificación registrada en ella (inventory_verifications) */
    private function universeCounts(int $campaignId): array
    {
        $params = ['vc' => $campaignId];
        $universe = (new InventoryVerification())->universeSql($campaignId, $params);
        $st = $this->db->prepare("SELECT COUNT(*) AS total, COALESCE(SUM(v.id IS NOT NULL), 0) AS verified
                                  FROM `assets` a LEFT JOIN `inventory_verifications` v ON v.asset_id = a.id AND v.campaign_id = :vc WHERE {$universe}");
        $st->execute($params);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        return ['total' => (int)$r['total'], 'verified' => (int)$r['verified']];
    }

    /**
     * Panel de la campaña, con datos reales:
     *  - total: universo de la campaña (misma regla que la web y la app);
     *  - assigned / pending: bienes distintos con / sin responsable (un bien cubierto por dos asignaciones cuenta UNA vez);
     *  - verified / pending_verification: bienes con / sin verificación registrada en la campaña (inventory_verifications,
     *    lo que guarda la web y lo que llega SINCRONIZADO desde el teléfono; descargar no cuenta como verificar);
     *  - assigned_verified, unassigned_verified;
     *  - conflicts: bienes con más de un responsable (debe ser 0; sólo podría ocurrir con asignaciones antiguas);
     *  - by_user: responsables con asignación activa (también los que aún no tienen bienes): bienes, verificados, pendientes.
     */
    public function summary(int $campaignId): array
    {
        $coverage = $this->coverage($campaignId);
        $holders = $this->holders($coverage);
        $counts = $this->universeCounts($campaignId);
        $total = $counts['total'];
        $byUser = [];
        $verifiedByUser = [];
        $verifiedAssets = [];
        foreach ($coverage as $c) {
            $byUser[$c['user_id']][$c['asset_id']] = true;
            if ($c['verified']) {
                $verifiedByUser[$c['user_id']][$c['asset_id']] = true;
                $verifiedAssets[$c['asset_id']] = true;
            }
        }
        // Responsables con asignación activa aunque todavía no tengan bienes
        $st = $this->db->prepare("SELECT DISTINCT user_id FROM `inventory_campaign_assignments` WHERE campaign_id = :c AND status = 'ACTIVA'");
        $st->execute(['c' => $campaignId]);
        foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $uid) {
            $byUser[(int)$uid] ??= [];
        }
        $names = [];
        if ($byUser) {
            $ids = implode(',', array_map('intval', array_keys($byUser)));
            foreach ($this->db->query("SELECT id, full_name, username FROM `users` WHERE id IN ({$ids})")->fetchAll(PDO::FETCH_ASSOC) as $u) {
                $names[(int)$u['id']] = $u;
            }
        }
        $rows = [];
        foreach ($byUser as $uid => $assets) {
            $verified = count($verifiedByUser[$uid] ?? []);
            $rows[] = ['user_id' => $uid, 'full_name' => $names[$uid]['full_name'] ?? "#{$uid}", 'username' => $names[$uid]['username'] ?? '',
                       'assets' => count($assets), 'verified' => $verified, 'pending_verification' => count($assets) - $verified,
                       'progress_pct' => count($assets) > 0 ? round($verified / count($assets) * 100, 1) : 0];
        }
        usort($rows, fn($a, $b) => strcmp($a['full_name'], $b['full_name']));
        $conflicts = array_keys(array_filter($holders, fn($h) => count($h) > 1));
        return [
            'total' => $total,
            'assigned' => count($holders),
            'pending' => max(0, $total - count($holders)),
            'verified' => $counts['verified'],
            'pending_verification' => max(0, $total - $counts['verified']),
            'progress_pct' => $total > 0 ? round($counts['verified'] / $total * 100, 1) : 0,
            'assigned_verified' => count($verifiedAssets),
            'unassigned_verified' => max(0, $counts['verified'] - count($verifiedAssets)),
            'conflicts' => count($conflicts),
            'conflict_asset_ids' => $conflicts,
            'by_user' => $rows,
        ];
    }

    /**
     * Búsqueda de bienes del universo para seleccionar. Filtros: offices (lista de ids de oficina; 'none' = sin oficina;
     * vacía = todas), location ('' todas, 'none' sin ubicación, id), q (código o denominación), state ('all' |
     * 'unassigned' | 'assigned'). Cada fila indica su estado de conservación y su responsable actual en la campaña.
     * Devuelve como máximo MAX_RESULTS filas para mostrar y, aparte, los ids de TODOS los resultados (para «seleccionar
     * todo el resultado»; el servidor vuelve a validar cada id al revisar y al guardar).
     */
    public function searchAssets(int $campaignId, array $f): array
    {
        $params = ['vc' => $campaignId];
        $where = [(new InventoryVerification())->universeSql($campaignId, $params)];
        $offices = array_values(array_unique(array_map('strval', (array)($f['offices'] ?? []))));
        $officeOr = [];
        foreach ($offices as $i => $o) {
            if ($o === 'none') {
                $officeOr[] = 'a.office_id IS NULL';
            } elseif ((int)$o > 0) {
                $officeOr[] = "a.office_id = :of{$i}";
                $params["of{$i}"] = (int)$o;
            }
        }
        if ($officeOr) {
            $where[] = '(' . implode(' OR ', $officeOr) . ')';
        }
        $loc = (string)($f['location'] ?? '');
        if ($loc === 'none') {
            $where[] = 'a.location_id IS NULL';
        } elseif ($loc !== '' && (int)$loc > 0) {
            $where[] = 'a.location_id = :location';
            $params['location'] = (int)$loc;
        }
        $q = trim((string)($f['q'] ?? ''));
        if ($q !== '') {
            $where[] = '(a.custom_code LIKE :q1 OR a.type LIKE :q2)';
            $params['q1'] = $params['q2'] = '%' . $q . '%';
        }
        $st = $this->db->prepare('SELECT a.id, a.custom_code, a.type, o.name AS office_name, l.name AS location_name, a.asset_status
                                  FROM `assets` a
                                  LEFT JOIN `inventory_verifications` v ON v.asset_id = a.id AND v.campaign_id = :vc
                                  LEFT JOIN `offices` o ON o.id = a.office_id
                                  LEFT JOIN `locations` l ON l.id = a.location_id
                                  WHERE ' . implode(' AND ', $where) . ' ORDER BY a.custom_code');
        $st->execute($params);
        $rows = $st->fetchAll(PDO::FETCH_ASSOC);
        $holders = $this->holders($this->coverage($campaignId));
        $names = array_column($this->db->query('SELECT id, full_name FROM `users`')->fetchAll(PDO::FETCH_ASSOC), 'full_name', 'id');
        $state = (string)($f['state'] ?? 'all');
        $out = [];
        foreach ($rows as $r) {
            $ids = array_keys($holders[(int)$r['id']] ?? []);
            if (($state === 'unassigned' && $ids) || ($state === 'assigned' && !$ids)) {
                continue;
            }
            $out[] = ['id' => (int)$r['id'], 'custom_code' => (string)$r['custom_code'], 'type' => $r['type'], 'office_name' => $r['office_name'],
                      'location_name' => $r['location_name'], 'condition' => $r['asset_status'] === null ? null : (Asset::CONDITION_LABELS[$r['asset_status']] ?? $r['asset_status']),
                      'assignees' => array_map(fn($u) => ['id' => $u, 'name' => $names[$u] ?? "#{$u}"], $ids)];
        }
        return ['total' => count($out), 'truncated' => count($out) > self::MAX_RESULTS, 'assets' => array_slice($out, 0, self::MAX_RESULTS),
                'all_ids' => array_column($out, 'id')];
    }

    /** Bienes que tiene hoy un responsable en la campaña (con verificación en la campaña, si la hay) */
    public function userAssets(int $campaignId, int $userId): array
    {
        $ids = [];
        foreach ($this->coverage($campaignId) as $c) {
            if ($c['user_id'] === $userId) {
                $ids[$c['asset_id']] = $c['verified'];
            }
        }
        if (!$ids) {
            return [];
        }
        $st = $this->db->query('SELECT a.id, a.custom_code, a.type, o.name AS office_name, l.name AS location_name FROM `assets` a
                                LEFT JOIN `offices` o ON o.id = a.office_id LEFT JOIN `locations` l ON l.id = a.location_id
                                WHERE a.id IN (' . implode(',', array_map('intval', array_keys($ids))) . ') ORDER BY a.custom_code');
        return array_map(fn($r) => ['id' => (int)$r['id'], 'custom_code' => $r['custom_code'], 'type' => $r['type'],
            'office_name' => $r['office_name'], 'location_name' => $r['location_name'], 'verified' => $ids[(int)$r['id']]], $st->fetchAll(PDO::FETCH_ASSOC));
    }

    /**
     * Revisión ANTES de guardar: cada bien seleccionado con su situación para ese responsable:
     *   NUEVO (se asignará), YA_ES_SUYO (no cambia), DE_OTRO (asignado a otro: NO se asignará; reasígnelo de forma expresa).
     */
    public function preview(int $campaignId, int $userId, array $assetIds): array
    {
        $this->requireEligible($userId);
        $assets = $this->resolveAssets($campaignId, $assetIds);
        $holders = $this->holders($this->coverage($campaignId));
        $names = array_column($this->db->query('SELECT id, full_name FROM `users`')->fetchAll(PDO::FETCH_ASSOC), 'full_name', 'id');
        $rows = [];
        $counts = ['NUEVO' => 0, 'YA_ES_SUYO' => 0, 'DE_OTRO' => 0];
        foreach ($assets as $a) {
            $others = array_values(array_diff(array_keys($holders[$a['id']] ?? []), [$userId]));
            $status = $others ? 'DE_OTRO' : (isset($holders[$a['id']][$userId]) ? 'YA_ES_SUYO' : 'NUEVO');
            $counts[$status]++;
            $rows[] = $a + ['status' => $status, 'assignees' => array_map(fn($u) => $names[$u] ?? "#{$u}", $others)];
        }
        return ['counts' => $counts, 'assets' => $rows];
    }

    // ── Escrituras (transacción + bloqueo de la campaña) ──────────────────────────────────────────────────────────

    /**
     * Asigna bienes concretos a UN responsable. Si alguno ya es de otro responsable en esta campaña, no se guarda nada
     * (409, con la lista). Los que ya eran suyos no cambian. Se agregan a su asignación de lista activa (o se crea una).
     * @return array{assignment_id: int, added: int, already: int}
     */
    public function assign(int $campaignId, int $userId, array $assetIds, string $notes, int $actorId): array
    {
        return $this->tx($campaignId, fn() => $this->doAssign($campaignId, $userId, $assetIds, $notes, $actorId, 'ASSIGNMENT_ASSIGN'));
    }

    /** Retira bienes de su responsable (quedan pendientes de asignar). Motivo obligatorio. */
    public function withdraw(int $campaignId, int $userId, array $assetIds, string $reason, int $actorId): array
    {
        return $this->tx($campaignId, fn() => $this->doWithdraw($campaignId, $userId, $assetIds, $this->reason($reason), $actorId, 'ASSIGNMENT_WITHDRAW'));
    }

    /** Reasignación controlada: los bienes pasan de un responsable a otro en una sola operación auditada. */
    public function reassign(int $campaignId, int $fromUserId, array $assetIds, int $toUserId, string $reason, int $actorId): array
    {
        $reason = $this->reason($reason);
        if ($fromUserId === $toUserId) {
            throw new AssignmentError('Elija un responsable distinto del actual.');
        }
        return $this->tx($campaignId, function () use ($campaignId, $fromUserId, $assetIds, $toUserId, $reason, $actorId) {
            $this->requireEligible($toUserId);
            $out = $this->doWithdraw($campaignId, $fromUserId, $assetIds, "Reasignación: {$reason}", $actorId, null);
            $in = $this->doAssign($campaignId, $toUserId, $assetIds, "Reasignado: {$reason}", $actorId, null);
            $this->audit($actorId, 'ASSIGNMENT_REASSIGN', $in['assignment_id'], [
                'mensaje' => count($out['codes']) . " bien(es) reasignado(s) en la campaña {$campaignId}",
                'campaign_id' => $campaignId, 'de_user_id' => $fromUserId, 'a_user_id' => $toUserId, 'motivo' => $reason,
                'bienes' => $out['codes'], 'revocadas' => $out['revoked'], 'nuevas' => $out['created']]);
            return ['moved' => count($out['codes']), 'assignment_id' => $in['assignment_id']];
        });
    }

    /**
     * Agrega responsables a la campaña: a cada usuario asignable que todavía no tiene asignación activa se le crea una
     * lista vacía (verá la campaña en la app, sin bienes, hasta que se le asignen). Los que ya son responsables no cambian.
     * @return array{added: int[], already: int[]}
     */
    public function addResponsibles(int $campaignId, array $userIds, int $actorId): array
    {
        $userIds = array_values(array_unique(array_filter(array_map('intval', $userIds), fn($i) => $i > 0)));
        if (!$userIds) {
            throw new AssignmentError('Seleccione al menos un usuario.');
        }
        return $this->tx($campaignId, function () use ($campaignId, $userIds, $actorId) {
            $added = [];
            $already = [];
            $check = $this->db->prepare("SELECT COUNT(*) FROM `inventory_campaign_assignments` WHERE campaign_id = :c AND user_id = :u AND status = 'ACTIVA'");
            foreach ($userIds as $uid) {
                $name = $this->requireEligible($uid);
                $check->execute(['c' => $campaignId, 'u' => $uid]);
                if ((int)$check->fetchColumn() > 0) {
                    $already[] = $uid;
                    continue;
                }
                $id = $this->createList($campaignId, $uid, null, $actorId);
                $this->audit($actorId, 'ASSIGNMENT_ADD_RESPONSIBLE', $id, [
                    'mensaje' => "{$name} agregado como responsable de la campaña {$campaignId}", 'campaign_id' => $campaignId, 'user_id' => $uid]);
                $added[] = $uid;
            }
            return ['added' => $added, 'already' => $already];
        });
    }

    /** Quita un responsable: revoca TODAS sus asignaciones activas en la campaña (sus bienes quedan pendientes). */
    public function removeResponsible(int $campaignId, int $userId, string $reason, int $actorId): array
    {
        $reason = $this->reason($reason);
        return $this->tx($campaignId, function () use ($campaignId, $userId, $reason, $actorId) {
            $st = $this->db->prepare("SELECT id FROM `inventory_campaign_assignments` WHERE campaign_id = :c AND user_id = :u AND status = 'ACTIVA'");
            $st->execute(['c' => $campaignId, 'u' => $userId]);
            $ids = array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
            if (!$ids) {
                throw new AssignmentError('Ese usuario no es responsable activo de la campaña.', 409);
            }
            foreach ($ids as $id) {
                $this->revokeRow($id, $reason, $actorId);
            }
            $this->audit($actorId, 'ASSIGNMENT_REMOVE_RESPONSIBLE', $ids[0], [
                'mensaje' => "Responsable retirado de la campaña {$campaignId}", 'campaign_id' => $campaignId, 'user_id' => $userId,
                'motivo' => $reason, 'revocadas' => $ids]);
            return ['revoked' => $ids];
        });
    }

    /** Revoca una asignación completa (sus bienes quedan pendientes). Motivo obligatorio. */
    public function revoke(int $id, string $reason, int $actorId): void
    {
        $reason = $this->reason($reason);
        $row = $this->find($id);
        if (!$row) {
            throw new AssignmentError('La asignación no existe.', 404);
        }
        $this->tx((int)$row['campaign_id'], function () use ($id, $reason, $actorId, $row) {
            $this->revokeRow($id, $reason, $actorId);
            $this->audit($actorId, 'ASSIGNMENT_REVOKE', $id, [
                'mensaje' => "Asignación {$id} revocada", 'campaign_id' => (int)$row['campaign_id'],
                'user_id' => (int)$row['user_id'], 'motivo' => $reason]);
        }, false);
    }

    // ── auxiliares ────────────────────────────────────────────────────────────────────────────────────────────────

    /**
     * Ejecuta $fn en una transacción que empieza bloqueando la fila de la campaña: es la PRIMERA lectura de la
     * transacción, así las lecturas posteriores ven lo que confirmó cualquier escritura concurrente que esperó antes.
     */
    private function tx(int $campaignId, callable $fn, bool $requireOpen = true): mixed
    {
        $this->db->beginTransaction();
        try {
            $st = $this->db->prepare('SELECT status FROM `inventory_campaigns` WHERE id = :id FOR UPDATE');
            $st->execute(['id' => $campaignId]);
            $status = $st->fetchColumn();
            if ($status === false) {
                throw new AssignmentError('La campaña no existe.', 404);
            }
            if ($requireOpen && $status !== 'OPEN') {
                throw new AssignmentError('La campaña está cerrada: no se pueden crear ni modificar asignaciones.');
            }
            $result = $fn();
            $this->db->commit();
            return $result;
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    private function doAssign(int $campaignId, int $userId, array $assetIds, string $notes, int $actorId, ?string $auditAction): array
    {
        $name = $this->requireEligible($userId);
        $notes = trim($notes);
        if (mb_strlen($notes) > 255) {
            throw new AssignmentError('La nota admite como máximo 255 caracteres.');
        }
        $assets = $this->resolveAssets($campaignId, $assetIds);
        $holders = $this->holders($this->coverage($campaignId));
        $conflicts = [];
        $new = [];
        $already = 0;
        $names = null;
        foreach ($assets as $a) {
            $others = array_values(array_diff(array_keys($holders[$a['id']] ?? []), [$userId]));
            if ($others) {
                $names ??= array_column($this->db->query('SELECT id, full_name FROM `users`')->fetchAll(PDO::FETCH_ASSOC), 'full_name', 'id');
                $conflicts[] = ['id' => $a['id'], 'custom_code' => $a['custom_code'], 'assignees' => array_map(fn($u) => $names[$u] ?? "#{$u}", $others)];
            } elseif (isset($holders[$a['id']][$userId])) {
                $already++;
            } else {
                $new[] = $a;
            }
        }
        if ($conflicts) {
            throw new AssignmentError(count($conflicts) . ' bien(es) ya están asignados a otro responsable en esta campaña. No se guardó nada: '
                . 'quítelos de la selección o use «Reasignar».', 409, ['conflicts' => $conflicts]);
        }
        if (!$new) {
            throw new AssignmentError('Todos los bienes seleccionados ya están asignados a ' . $name . '. No hay cambios que guardar.');
        }
        // Se agregan a su asignación de lista activa (una por responsable y campaña); si no tiene, se crea
        $st = $this->db->prepare("SELECT id FROM `inventory_campaign_assignments` WHERE campaign_id = :c AND user_id = :u AND status = 'ACTIVA'
                                  AND scope_type = 'LISTA' ORDER BY id DESC LIMIT 1");
        $st->execute(['c' => $campaignId, 'u' => $userId]);
        $assignmentId = (int)$st->fetchColumn();
        if ($assignmentId > 0) {
            $this->db->prepare('UPDATE `inventory_campaign_assignments` SET updated_by = :by, updated_at = NOW() WHERE id = :id')
                ->execute(['by' => $actorId, 'id' => $assignmentId]);
        } else {
            $assignmentId = $this->createList($campaignId, $userId, $notes, $actorId);
        }
        $this->insertList($assignmentId, array_column($new, 'id'));
        if ($auditAction !== null) {
            $this->audit($actorId, $auditAction, $assignmentId, [
                'mensaje' => count($new) . " bien(es) asignado(s) a {$name} en la campaña {$campaignId}",
                'campaign_id' => $campaignId, 'user_id' => $userId, 'bienes' => array_column($new, 'custom_code'),
                'ya_eran_suyos' => $already, 'nota' => $notes !== '' ? $notes : null]);
        }
        return ['assignment_id' => $assignmentId, 'added' => count($new), 'already' => $already];
    }

    /**
     * Quita bienes a un responsable. Cada asignación activa suya que los cubre queda REVOCADA y, si le quedan bienes, se
     * crea otra (LISTA) con los restantes. Nada se borra.
     */
    private function doWithdraw(int $campaignId, int $userId, array $assetIds, string $reason, int $actorId, ?string $auditAction): array
    {
        $assets = $this->resolveAssets($campaignId, $assetIds);
        $remove = array_column($assets, 'id');
        $coverage = $this->coverage($campaignId);
        $mine = [];
        $byAssignment = [];
        foreach ($coverage as $c) {
            if ($c['user_id'] === $userId) {
                $mine[$c['asset_id']] = true;
                $byAssignment[$c['assignment_id']][$c['asset_id']] = true;
            }
        }
        $notMine = array_values(array_filter($assets, fn($a) => !isset($mine[$a['id']])));
        if ($notMine) {
            throw new AssignmentError(count($notMine) . ' bien(es) no están asignados a ese responsable: '
                . implode(', ', array_slice(array_column($notMine, 'custom_code'), 0, 20)) . '. No se cambió nada.', 409);
        }
        // Asignaciones del responsable afectadas (las que cubren algún bien retirado) y las que no se tocan
        $affected = [];
        $keptElsewhere = [];
        foreach ($byAssignment as $assignmentId => $covered) {
            if (array_intersect($remove, array_keys($covered))) {
                $affected[$assignmentId] = array_keys($covered);
            } else {
                $keptElsewhere += $covered;
            }
        }
        // Lo que sigue siendo suyo se reúne en UNA lista nueva, sin repetir bienes y sin los que ya conserva en otra
        // asignación suya que no se toca (caso de una asignación antigua por oficina que se solapa con una lista)
        $remaining = array_values(array_diff(array_unique(array_merge(...array_values($affected))), $remove, array_keys($keptElsewhere)));
        $newId = $remaining ? $this->createList($campaignId, $userId, null, $actorId) : null;
        $revoked = [];
        foreach (array_keys($affected) as $assignmentId) {
            // Primero se revoca (sus bienes dejan de contar para la unicidad) y después se vuelven a listar los restantes
            $this->revokeRow($assignmentId, mb_substr($reason . ($newId ? " (continúa en la asignación #{$newId})" : ''), 0, 255), $actorId);
            $revoked[] = $assignmentId;
        }
        $created = [];
        if ($newId) {
            $this->insertList($newId, $remaining);
            $created[] = $newId;
        }
        $codes = array_column($assets, 'custom_code');
        if ($auditAction !== null) {
            $this->audit($actorId, $auditAction, $created[0] ?? $revoked[0], [
                'mensaje' => count($codes) . " bien(es) retirado(s) en la campaña {$campaignId}",
                'campaign_id' => $campaignId, 'user_id' => $userId, 'motivo' => $reason, 'bienes' => $codes,
                'revocadas' => $revoked, 'nuevas' => $created]);
        }
        return ['codes' => $codes, 'revoked' => $revoked, 'created' => $created];
    }

    private function createList(int $campaignId, int $userId, ?string $notes, int $actorId): int
    {
        $this->db->prepare("INSERT INTO `inventory_campaign_assignments` (campaign_id, user_id, scope_type, notes, assigned_by)
                            VALUES (:c, :u, 'LISTA', :n, :by)")
            ->execute(['c' => $campaignId, 'u' => $userId, 'n' => ($notes !== null && trim($notes) !== '') ? mb_substr(trim($notes), 0, 255) : null, 'by' => $actorId]);
        return (int)$this->db->lastInsertId();
    }

    /**
     * Agrega bienes a una lista. Sin INSERT IGNORE: una colisión NO se descarta en silencio. La base (migración 015)
     * rechaza un bien que ya está en otra asignación activa de la misma campaña (UNIQUE active_campaign_id + asset_id);
     * aquí se convierte en un 409 comprensible y la transacción completa se deshace.
     */
    private function insertList(int $assignmentId, array $assetIds): void
    {
        $st = $this->db->prepare('INSERT INTO `inventory_campaign_assignment_assets` (assignment_id, asset_id) VALUES (:a, :b)');
        foreach (array_values(array_unique(array_map('intval', $assetIds))) as $assetId) {
            try {
                $st->execute(['a' => $assignmentId, 'b' => $assetId]);
            } catch (\PDOException $e) {
                if ((int)($e->errorInfo[1] ?? 0) === 1062) {
                    $code = (string)$this->db->query('SELECT custom_code FROM `assets` WHERE id = ' . $assetId)->fetchColumn();
                    throw new AssignmentError("El bien {$code} ya está en otra asignación activa de esta campaña (lo impidió la base de datos). No se guardó nada.", 409,
                        ['conflicts' => [['id' => $assetId, 'custom_code' => $code, 'assignees' => []]]]);
                }
                throw $e;
            }
        }
    }

    private function revokeRow(int $id, string $reason, int $actorId): void
    {
        $st = $this->db->prepare("UPDATE `inventory_campaign_assignments` SET status = 'REVOCADA', revoked_at = NOW(), revoked_by = :by,
                                  revoke_reason = :r WHERE id = :id AND status = 'ACTIVA'");
        $st->execute(['by' => $actorId, 'r' => $reason, 'id' => $id]);
        if ($st->rowCount() !== 1) {
            throw new AssignmentError('La asignación ya no está activa.', 409);
        }
    }

    private function reason(string $reason): string
    {
        $reason = trim($reason);
        if ($reason === '' || mb_strlen($reason) > 200) {
            throw new AssignmentError('Indique el motivo (máximo 200 caracteres).');
        }
        return $reason;
    }

    /** Nombre del usuario si es asignable (activo y con INVENTORY_EDIT) */
    private function requireEligible(int $userId): string
    {
        foreach ($this->eligibleUsers() as $u) {
            if ((int)$u['id'] === $userId) {
                return $u['full_name'];
            }
        }
        throw new AssignmentError('El responsable no está activo o no tiene permiso para registrar verificaciones (INVENTORY_EDIT).');
    }

    /**
     * Ids seleccionados → bienes del universo de la campaña. Rechaza selecciones vacías, demasiado grandes, ids
     * inexistentes o fuera del universo (dados de baja y no verificados en la campaña).
     * @return array<int, array{id: int, custom_code: string, type: ?string, office_name: ?string, location_name: ?string}>
     */
    private function resolveAssets(int $campaignId, array $assetIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $assetIds), fn($i) => $i > 0)));
        if (!$ids) {
            throw new AssignmentError('Seleccione al menos un bien.');
        }
        if (count($ids) > self::MAX_SELECTION) {
            throw new AssignmentError('La selección admite como máximo ' . self::MAX_SELECTION . ' bienes por operación.');
        }
        $params = ['vc' => $campaignId];
        $universe = (new InventoryVerification())->universeSql($campaignId, $params);
        $st = $this->db->prepare("SELECT a.id, a.custom_code, a.type, o.name AS office_name, l.name AS location_name, ({$universe}) AS in_universe
                                  FROM `assets` a
                                  LEFT JOIN `inventory_verifications` v ON v.asset_id = a.id AND v.campaign_id = :vc
                                  LEFT JOIN `offices` o ON o.id = a.office_id
                                  LEFT JOIN `locations` l ON l.id = a.location_id
                                  WHERE a.id IN (" . implode(',', $ids) . ') ORDER BY a.custom_code');
        $st->execute($params);
        $rows = $st->fetchAll(PDO::FETCH_ASSOC);
        if (count($rows) !== count($ids)) {
            throw new AssignmentError('Algunos bienes seleccionados no existen. No se crean bienes desde aquí.');
        }
        $outside = array_column(array_filter($rows, fn($r) => !(int)$r['in_universe']), 'custom_code');
        if ($outside) {
            throw new AssignmentError('Estos bienes no pertenecen a la campaña (dados de baja): ' . implode(', ', array_slice($outside, 0, 20)) . '.');
        }
        return array_map(fn($r) => ['id' => (int)$r['id'], 'custom_code' => $r['custom_code'], 'type' => $r['type'],
            'office_name' => $r['office_name'], 'location_name' => $r['location_name']], $rows);
    }

    private function audit(int $userId, string $action, int $id, array $details): void
    {
        $this->db->prepare("INSERT INTO `audit_logs` (`user_id`, `action`, `module`, `affected_table`, `affected_record_id`, `ip_address`, `user_agent`, `details`)
                            VALUES (:u, :a, 'Inventario', 'inventory_campaign_assignments', :id, :ip, :ua, :d)")
            ->execute(['u' => $userId, 'a' => $action, 'id' => $id, 'ip' => $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1',
                       'ua' => substr($_SERVER['HTTP_USER_AGENT'] ?? 'Unknown', 0, 255), 'd' => json_encode($details, JSON_UNESCAPED_UNICODE)]);
    }
}
