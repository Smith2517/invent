<?php

namespace App\Services;

use App\Core\Database;
use App\Core\Validator;
use App\Models\Asset;
use App\Models\InventoryCampaign;
use App\Models\InventoryVerification;
use App\Models\Movement;
use PDO;

/**
 * Fase 6 · Consultas de los reportes patrimoniales (bienes, inventario por campaña, movimientos y bajas).
 *
 * Una sola fuente para pantalla, CSV y PDF: cada reporte construye su WHERE con los mismos filtros validados, de modo
 * que los tres muestran exactamente el mismo conjunto. Todo se filtra, ordena (lista blanca) y pagina en SQL con
 * parámetros; nada se filtra en PHP. Sólo lectura.
 *
 * Fase 8: visibilidad institucional (todo el padrón para quien tiene los permisos de la consulta; antes, los usuarios
 * distintos del rol 1 sólo veían los bienes que registraron) y modelo operativo: sin costos, depreciación, grupos,
 * subgrupos, fuentes ni cuentas (datos de AVALON); estado operativo (ACTIVO / ARCHIVADO / DADO_DE_BAJA) en vez de deleted_at.
 */
class ReportService
{
    public const TYPES = ['bienes', 'inventario', 'movimientos', 'bajas'];
    /** Máximo de filas en un PDF (el CSV no tiene límite: se escribe fila a fila) */
    public const PDF_MAX_ROWS = 3000;
    /** Filtro de estado operativo: OPERATIVOS (activos + archivados, por defecto), un estado o TODOS */
    public const STATUS_FILTERS = ['OPERATIVOS', 'ACTIVO', 'ARCHIVADO', 'DADO_DE_BAJA', 'TODOS'];

    private PDO $db;

    public function __construct()
    {
        $this->db = Database::getConnection();
    }

    // =====================================================================================================
    // Filtros comunes
    // =====================================================================================================

    /** Texto: recorta y limita a 100 caracteres */
    private static function text(array $in, string $k): string
    {
        return mb_substr(trim((string)($in[$k] ?? '')), 0, 100);
    }

    /** Id opcional: '' = sin filtro; si no es entero positivo o no existe → error */
    private function idFilter(array $in, string $k, string $table, string $label, ?string &$error): ?int
    {
        $v = trim((string)($in[$k] ?? ''));
        if ($v === '') {
            return null;
        }
        if (!preg_match('/^\d{1,10}$/', $v) || (int)$v <= 0) {
            $error ??= "El filtro '{$label}' no es válido.";
            return null;
        }
        // Se admiten registros inactivos o dados de baja: los reportes también consultan datos históricos
        $st = $this->db->prepare("SELECT COUNT(*) FROM `{$table}` WHERE `id` = :id");
        $st->execute(['id' => (int)$v]);
        if ((int)$st->fetchColumn() === 0) {
            $error ??= "El valor seleccionado para '{$label}' no existe.";
            return null;
        }
        return (int)$v;
    }

    /**
     * Rango de fechas AAAA-MM-DD. Valida formato real, que "desde" no sea futura (no hay datos posibles) y desde ≤ hasta.
     * Las fechas 0000-00-00 heredadas quedan fuera de cualquier rango (no se alteran).
     */
    private static function dateRange(array $in, string $fromK, string $toK, string $label, ?string &$error): array
    {
        $from = trim((string)($in[$fromK] ?? ''));
        $to = trim((string)($in[$toK] ?? ''));
        $e = Validator::first(
            Validator::date($from !== '' ? $from : null, "{$label} (desde)", false, true),
            Validator::date($to !== '' ? $to : null, "{$label} (hasta)")
        );
        if ($e !== null) {
            $error ??= $e;
        } elseif ($from !== '' && $to !== '' && $from > $to) {
            $error ??= "El rango de fechas de {$label} no es válido: la fecha \"desde\" es posterior a \"hasta\".";
        }
        return [$from !== '' ? $from : null, $to !== '' ? $to : null];
    }

    /** Orden: sólo columnas de la lista blanca y dirección asc/desc */
    private static function order(array $in, array $whitelist, string $default, string $defaultDir = 'DESC'): string
    {
        $key = (string)($in['order_by'] ?? '');
        $col = $whitelist[$key] ?? $whitelist[$default];
        $dir = strtolower((string)($in['order_dir'] ?? '')) === 'asc' ? 'ASC' : (strtolower((string)($in['order_dir'] ?? '')) === 'desc' ? 'DESC' : $defaultDir);
        return "{$col} {$dir}";
    }

    /** start/length de la página (length 1–200) */
    public static function page(array $in): array
    {
        $start = max(0, (int)($in['start'] ?? 0));
        $length = (int)($in['length'] ?? 25);
        return [$start, ($length < 1 || $length > 200) ? 25 : $length];
    }

    // =====================================================================================================
    // 1. Bienes (consulta general, por oficina, responsable, ubicación, categoría, estado…)
    // =====================================================================================================

    private const ASSET_FROM = "
        FROM `assets` a
        LEFT JOIN `asset_categories` c ON c.id = a.category_id
        LEFT JOIN `offices` o ON o.id = a.office_id
        LEFT JOIN `locations` l ON l.id = a.location_id
        LEFT JOIN `responsibles` r ON r.id = a.responsible_id
        LEFT JOIN `discharge_reasons` dr ON dr.code = a.discharge_reason
        LEFT JOIN `discharge_reasons` ar ON ar.id = a.archive_reason_id";   // migración 009: motivos de baja

    public const ASSET_ORDER = [
        'custom_code' => 'a.custom_code', 'type' => 'a.type', 'category' => 'c.name', 'office' => 'o.name',
        'responsible' => 'responsible_name', 'location' => 'l.name', 'asset_status' => 'a.asset_status',
        'operational_status' => 'a.operational_status', 'entry_date' => 'a.entry_date', 'brand' => 'a.brand',
    ];

    /** Agrupaciones permitidas para los totales del conjunto filtrado */
    public const ASSET_GROUP_BY = [
        'office' => ['o.id', "COALESCE(o.name, '(sin oficina)')"],
        'responsible' => ['r.id', "TRIM(CONCAT(COALESCE(r.names, ''), ' ', COALESCE(r.surnames, '')))"],
        'location' => ['l.id', "COALESCE(l.name, '(sin ubicación)')"],
        'category' => ['c.id', "COALESCE(c.name, 'SIN CATEGORÍA')"],
        'asset_status' => ['a.asset_status', 'a.asset_status'],
        'operational_status' => ['a.operational_status', "REPLACE(a.operational_status, '_', ' ')"],
        // Fase 7 (Dashboard): mes de ingreso (sólo tiene sentido junto al filtro de un año)
        'entry_month' => ['MONTH(a.entry_date)', 'MONTH(a.entry_date)'],
    ];

    /**
     * Filtros del reporte de bienes. Devuelve [where[], params, error|null, applied(etiqueta => valor legible)].
     * search_text, custom_code, type, brand, model, serial_number, operational_status, category_id ('SIN' = sin categoría),
     * office_id, location_id, responsible_id, asset_status (condición), year / date_from / date_to (ingreso), photo, qr (CON / SIN).
     */
    public function assetFilters(array $in): array
    {
        // Fase 7: '1 = 1' garantiza un WHERE válido con "todos" y sin otros filtros
        $w = ['1 = 1'];
        $p = [];
        $applied = [];
        $error = null;

        // Estado operativo (no es la condición física). Por defecto, el padrón operativo: activos y archivados.
        $st = (string)($in['operational_status'] ?? '');
        $st = $st === '' ? 'OPERATIVOS' : $st;
        if (!in_array($st, self::STATUS_FILTERS, true)) {
            $error ??= "El filtro 'estado operativo' no es válido.";
            $st = 'OPERATIVOS';
        }
        if ($st === 'OPERATIVOS') {
            $w[] = Asset::SQL_OPERATIONAL;
        } elseif ($st === 'TODOS') {
            $applied['Estado operativo'] = 'Todos (incluye dados de baja)';
        } else {
            $w[] = 'a.operational_status = :opst';
            $p['opst'] = $st;
            $applied['Estado operativo'] = Asset::STATUS_LABELS[$st];
        }

        if (($q = self::text($in, 'search_text')) !== '') {
            $w[] = '(a.custom_code LIKE :q1 OR a.type LIKE :q2 OR a.brand LIKE :q3 OR a.model LIKE :q4 OR a.serial_number LIKE :q5 OR a.characteristics LIKE :q6)';
            for ($i = 1; $i <= 6; $i++) {
                $p["q{$i}"] = "%{$q}%";
            }
            $applied['Texto'] = $q;
        }
        foreach (['custom_code' => ['a.custom_code', 'Código', 'prefix'], 'type' => ['a.type', 'Nombre del bien', 'like'],
                  'brand' => ['a.brand', 'Marca', 'like'], 'model' => ['a.model', 'Modelo', 'like'],
                  'serial_number' => ['a.serial_number', 'Serie', 'like']] as $k => [$col, $label, $mode]) {
            if (($v = self::text($in, $k)) !== '') {
                $w[] = "{$col} LIKE :f_{$k}";
                $p["f_{$k}"] = $mode === 'prefix' ? "{$v}%" : "%{$v}%";
                $applied[$label] = $v;
            }
        }
        // Categoría: 'SIN' = bienes sin categoría (los 713 heredados no se clasificaron automáticamente)
        if (strtoupper(trim((string)($in['category_id'] ?? ''))) === 'SIN') {
            $w[] = 'a.category_id IS NULL';
            $applied['Categoría'] = 'SIN CATEGORÍA';
        } elseif (($id = $this->idFilter($in, 'category_id', 'asset_categories', 'categoría', $error)) !== null) {
            $w[] = 'a.category_id = :i_category_id';
            $p['i_category_id'] = $id;
            $applied['Categoría'] = $this->label('asset_categories', $id);
        }
        $ids = ['office_id' => ['offices', 'oficina', 'a.office_id'], 'responsible_id' => ['responsibles', 'responsable', 'a.responsible_id'],
                'location_id' => ['locations', 'ubicación', 'a.location_id']];
        foreach ($ids as $k => [$table, $label, $col]) {
            // Fase 9: 'SIN' = asignación PENDIENTE (NULL: AVALON no la informa)
            if (strtoupper(trim((string)($in[$k] ?? ''))) === 'SIN') {
                $w[] = "{$col} IS NULL";
                $applied[ucfirst($label)] = 'PENDIENTE';
            } elseif (($id = $this->idFilter($in, $k, $table, $label, $error)) !== null) {
                $w[] = "{$col} = :i_{$k}";
                $p["i_{$k}"] = $id;
                $applied[ucfirst($label)] = $this->label($table, $id);
            }
        }
        if (($cond = (string)($in['asset_status'] ?? '')) !== '') {
            if (!in_array($cond, Asset::CONDITIONS, true)) {
                $error ??= "El filtro 'condición física' no es válido.";
            } else {
                $w[] = 'a.asset_status = :cond';
                $p['cond'] = $cond;
                $applied['Condición física'] = $cond;
            }
        }
        // Foto / QR registrados (CON / SIN)
        foreach (['photo' => ["NULLIF(a.main_photo, '')", 'Fotografía'], 'qr' => ["NULLIF(a.qr_code, '')", 'QR']] as $k => [$expr, $label]) {
            $v = strtoupper(trim((string)($in[$k] ?? '')));
            if ($v === '') {
                continue;
            }
            if (!in_array($v, ['CON', 'SIN'], true)) {
                $error ??= "El filtro '{$label}' no es válido.";
                continue;
            }
            $w[] = $expr . ($v === 'CON' ? ' IS NOT NULL' : ' IS NULL');
            $applied[$label] = $v === 'CON' ? 'Con ' . strtolower($label) : 'Sin ' . strtolower($label);
        }
        if (($year = trim((string)($in['year'] ?? ''))) !== '') {
            if (!preg_match('/^\d{4}$/', $year)) {
                $error ??= "El filtro 'año de ingreso' no es válido.";
            } else {
                $w[] = 'a.entry_date BETWEEN :y_from AND :y_to';   // rango (usa índice si existiera; evita YEAR())
                $p['y_from'] = "{$year}-01-01";
                $p['y_to'] = "{$year}-12-31";
                $applied['Año de ingreso'] = $year;
            }
        }
        [$ef, $et] = self::dateRange($in, 'date_from', 'date_to', 'ingreso', $error);
        foreach ([[$ef, 'a.entry_date >= :ef', 'ef', 'Ingreso desde'], [$et, 'a.entry_date <= :et', 'et', 'Ingreso hasta']] as [$v, $cond, $key, $label]) {
            if ($v !== null) {
                $w[] = $cond;
                $p[$key] = $v;
                $applied[$label] = AssetPdfService::fmtDate($v);
            }
        }
        return [$w, $p, $error, $applied];
    }

    /** Nombre legible de un registro de catálogo para describir los filtros aplicados */
    private function label(string $table, int $id): string
    {
        $expr = match ($table) {
            'responsibles' => "TRIM(CONCAT(COALESCE(names, ''), ' ', COALESCE(surnames, '')))",
            'inventory_campaigns' => "CONCAT(year, ' · ', title)",   // Fase 12: estas tablas no tienen columna name (antes: error 500)
            'users' => 'full_name',
            default => 'name',
        };
        $st = $this->db->prepare("SELECT {$expr} FROM `{$table}` WHERE id = :id");
        $st->execute(['id' => $id]);
        return (string)($st->fetchColumn() ?: "#{$id}");
    }

    /** Columnas operativas del bien (pantalla, PDF y CSV) */
    private const ASSET_COLUMNS = "a.id, a.custom_code, a.type, a.brand, a.model, a.serial_number, a.characteristics, a.asset_status,
        a.operational_status, a.entry_date, a.discharge_date, a.discharged_at, a.discharge_reason, a.discharge_document,
        a.archived_at, a.archive_observations, a.main_photo, a.qr_code, a.observations,
        c.name AS category_name, o.name AS office_name, l.name AS location_name, r.dni AS responsible_code,
        dr.name AS discharge_reason_name, ar.name AS archive_reason_name,
        TRIM(CONCAT(COALESCE(r.names, ''), ' ', COALESCE(r.surnames, ''))) AS responsible_name";

    /** Página de bienes + recordsTotal (padrón operativo) + recordsFiltered */
    public function assetsPage(array $in): array
    {
        [$w, $p, $error] = $this->assetFilters($in);
        if ($error !== null) {
            return ['error' => $error];
        }
        [$start, $length] = self::page($in);
        $where = implode(' AND ', $w);
        $order = self::order($in, self::ASSET_ORDER, 'custom_code', 'ASC');
        $stmt = $this->db->prepare("SELECT " . self::ASSET_COLUMNS . self::ASSET_FROM . " WHERE {$where} ORDER BY {$order}, a.id ASC LIMIT {$length} OFFSET {$start}");
        $stmt->execute($p);
        return ['rows' => $stmt->fetchAll(PDO::FETCH_ASSOC), 'recordsFiltered' => $this->count(self::ASSET_FROM, $where, $p),
                'recordsTotal' => $this->count('FROM `assets` a', Asset::SQL_OPERATIONAL, [])];
    }

    private function count(string $from, string $where, array $p): int
    {
        $st = $this->db->prepare("SELECT COUNT(*) {$from} WHERE {$where}");
        $st->execute($p);
        return (int)$st->fetchColumn();
    }

    /**
     * Totales del conjunto FILTRADO (no de la página ni del universo): cantidad, condición física, estado operativo,
     * con/sin foto y QR y, opcionalmente, agrupación por oficina / responsable / ubicación / categoría / condición / estado.
     */
    public function assetsTotals(array $in): array
    {
        [$w, $p, $error, $applied] = $this->assetFilters($in);
        if ($error !== null) {
            return ['error' => $error];
        }
        $where = implode(' AND ', $w);
        // Fase 9: una suma por cada condición de Asset::CONDITIONS (lista blanca: los alias son índices, no datos)
        $condSql = implode(', ', array_map(fn($i) => "SUM(a.asset_status = :cnd{$i}) AS cnd{$i}", array_keys(Asset::CONDITIONS)));
        $pt = $p;   // parámetros sólo de esta consulta (la agrupación de abajo usa $p)
        foreach (Asset::CONDITIONS as $i => $c) {
            $pt["cnd{$i}"] = $c;
        }
        $st = $this->db->prepare("SELECT COUNT(*) AS total, {$condSql},
                SUM(a.office_id IS NULL) AS sin_oficina, SUM(a.location_id IS NULL) AS sin_ubicacion, SUM(a.responsible_id IS NULL) AS sin_responsable,
                SUM(a.operational_status = 'ACTIVO') AS activos, SUM(a.operational_status = 'ARCHIVADO') AS archivados,
                SUM(a.operational_status = 'DADO_DE_BAJA') AS bajas, SUM(a.category_id IS NULL) AS sin_categoria,
                SUM(NULLIF(a.main_photo, '') IS NOT NULL) AS con_foto, SUM(NULLIF(a.qr_code, '') IS NOT NULL) AS con_qr " . self::ASSET_FROM . " WHERE {$where}");
        $st->execute($pt);
        $t = array_map('intval', $st->fetch(PDO::FETCH_ASSOC));
        $totals = [
            'total' => $t['total'],
            'by_condition' => array_combine(Asset::CONDITIONS, array_map(fn($i) => $t["cnd{$i}"], array_keys(Asset::CONDITIONS))),
            // Fase 9: asignaciones pendientes (sin dato en AVALON)
            'sin_oficina' => $t['sin_oficina'], 'sin_ubicacion' => $t['sin_ubicacion'], 'sin_responsable' => $t['sin_responsable'],
            'by_operational' => ['ACTIVO' => $t['activos'], 'ARCHIVADO' => $t['archivados'], 'DADO_DE_BAJA' => $t['bajas']],
            'sin_categoria' => $t['sin_categoria'],
            'con_foto' => $t['con_foto'], 'sin_foto' => $t['total'] - $t['con_foto'],
            'con_qr' => $t['con_qr'], 'sin_qr' => $t['total'] - $t['con_qr'],
            'groups' => [], 'applied' => $applied,
        ];
        $gb = (string)($in['group_by'] ?? '');
        if ($gb !== '') {
            if (!isset(self::ASSET_GROUP_BY[$gb])) {
                return ['error' => "La agrupación de totales no es válida."];
            }
            $totals['groups'] = $this->groupRows($gb, $where, $p, 100);
            $totals['group_by'] = $gb;
        }
        return $totals;
    }

    /**
     * Fase 7 · Sólo la agrupación (sin recalcular los totales) del conjunto filtrado de bienes: la usa el Dashboard para
     * varias distribuciones sobre el mismo filtro. $groupBy debe estar en ASSET_GROUP_BY (lista blanca).
     */
    public function assetsGroup(array $in, string $groupBy, int $limit = 100): array
    {
        if (!isset(self::ASSET_GROUP_BY[$groupBy])) {
            return ['error' => 'La agrupación de totales no es válida.'];
        }
        [$w, $p, $error] = $this->assetFilters($in);
        if ($error !== null) {
            return ['error' => $error];
        }
        return ['groups' => $this->groupRows($groupBy, implode(' AND ', $w), $p, max(1, min(1000, $limit)))];
    }

    private function groupRows(string $groupBy, string $where, array $p, int $limit): array
    {
        [$key, $labelExpr] = self::ASSET_GROUP_BY[$groupBy];
        $g = $this->db->prepare("SELECT {$labelExpr} AS label, COUNT(*) AS total
            " . self::ASSET_FROM . " WHERE {$where} GROUP BY {$key}, label ORDER BY total DESC, label ASC LIMIT {$limit}");
        $g->execute($p);
        return array_map(fn($r) => ['label' => ($r['label'] !== '' && $r['label'] !== null) ? $r['label'] : '(sin dato)', 'total' => (int)$r['total']],
            $g->fetchAll(PDO::FETCH_ASSOC));
    }

    /** Filas para CSV (columnas operativas) en el mismo orden que la pantalla. Generador: fila a fila. */
    public function assetsExport(array $in): \Generator
    {
        [$w, $p] = $this->assetFilters($in);
        $order = self::order($in, self::ASSET_ORDER, 'custom_code', 'ASC');
        $stmt = $this->db->prepare("SELECT " . self::ASSET_COLUMNS . self::ASSET_FROM . ' WHERE ' . implode(' AND ', $w) . " ORDER BY {$order}, a.id ASC");
        $stmt->execute($p);
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            yield $row;
        }
    }

    /** Filas (columnas de pantalla) para PDF, hasta $max+1 para detectar exceso */
    public function assetsAll(array $in, int $max): array
    {
        [$w, $p] = $this->assetFilters($in);
        $order = self::order($in, self::ASSET_ORDER, 'custom_code', 'ASC');
        $limit = $max + 1;
        $stmt = $this->db->prepare("SELECT " . self::ASSET_COLUMNS . self::ASSET_FROM . ' WHERE ' . implode(' AND ', $w) . " ORDER BY {$order}, a.id ASC LIMIT {$limit}");
        $stmt->execute($p);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // =====================================================================================================
    // 2. Inventario físico de UNA campaña (nunca mezcla campañas)
    // =====================================================================================================

    public const INVENTORY_ORDER = [
        'custom_code' => 'a.custom_code', 'type' => 'a.type', 'office' => 'o.name', 'responsible' => 'responsible_name',
        'location' => 'l.name', 'result' => 'result_order', 'verified_at' => 'v.verified_at', 'verified_by' => 'u.full_name',
    ];

    /** Campaña obligatoria y existente. Devuelve [campaña|null, error|null] */
    public function campaign(array $in): array
    {
        $v = trim((string)($in['campaign_id'] ?? ''));
        if ($v === '') {
            return [null, 'Seleccione la campaña de inventario.'];
        }
        if (!preg_match('/^\d{1,10}$/', $v)) {
            return [null, 'La campaña indicada no es válida.'];
        }
        $c = (new InventoryCampaign())->find((int)$v);
        return $c ? [$c, null] : [null, 'La campaña de inventario no existe.'];
    }

    /** WHERE del reporte de inventario, siempre con v.campaign_id = la campaña y su universo (Fase 4) */
    public function inventoryFilters(array $in): array
    {
        [$c, $error] = $this->campaign($in);
        if ($error !== null) {
            return [[], [], $error, [], null];
        }
        $p = ['campaign_id' => (int)$c['id']];
        $w = [(new InventoryVerification())->universeSql((int)$c['id'], $p)];
        $applied = [];
        $res = (string)($in['result'] ?? '');
        if ($res !== '') {
            $map = ['PENDIENTE' => 'v.id IS NULL', 'ENCONTRADO' => 'v.found = 1', 'NO_ENCONTRADO' => 'v.found = 0'];
            if (!isset($map[$res])) {
                $error = "El filtro 'resultado' no es válido.";
            } else {
                $w[] = $map[$res];
                $applied['Resultado'] = ['PENDIENTE' => 'Pendiente', 'ENCONTRADO' => 'Encontrado', 'NO_ENCONTRADO' => 'No encontrado'][$res];
            }
        }
        if (($q = self::text($in, 'search_text')) !== '') {
            $w[] = '(a.custom_code LIKE :q1 OR a.type LIKE :q2 OR a.serial_number LIKE :q3)';
            for ($i = 1; $i <= 3; $i++) {
                $p["q{$i}"] = "%{$q}%";
            }
            $applied['Texto'] = $q;
        }
        foreach (['office_id' => ['offices', 'oficina', 'a.office_id'], 'responsible_id' => ['responsibles', 'responsable', 'a.responsible_id'],
                  'location_id' => ['locations', 'ubicación', 'a.location_id']] as $k => [$table, $label, $col]) {
            if (($id = $this->idFilter($in, $k, $table, $label, $error)) !== null) {
                $w[] = "{$col} = :i_{$k}";
                $p["i_{$k}"] = $id;
                $applied[ucfirst($label)] = $this->label($table, $id);
            }
        }
        if (($cond = (string)($in['asset_status'] ?? '')) !== '') {
            if (!in_array($cond, Asset::CONDITIONS, true)) {
                $error ??= "El filtro 'condición constatada' no es válido.";
            } else {
                $w[] = 'v.asset_status = :cond';
                $p['cond'] = $cond;
                $applied['Condición constatada'] = $cond;
            }
        }
        return [$w, $p, $error, $applied, $c];
    }

    private const INVENTORY_FROM = "
        FROM `assets` a
        LEFT JOIN `inventory_verifications` v ON v.asset_id = a.id AND v.campaign_id = :campaign_id
        LEFT JOIN `offices` o ON o.id = a.office_id
        LEFT JOIN `locations` l ON l.id = a.location_id
        LEFT JOIN `responsibles` r ON r.id = a.responsible_id
        LEFT JOIN `users` u ON u.id = v.verified_by";

    private const INVENTORY_COLUMNS = "a.id, a.custom_code, a.type, a.serial_number, o.name AS office_name, l.name AS location_name,
        TRIM(CONCAT(COALESCE(r.names, ''), ' ', COALESCE(r.surnames, ''))) AS responsible_name,
        v.id AS verification_id, v.found, v.asset_status AS verified_status, v.observations, v.verified_at, u.full_name AS verified_by_name,
        CASE WHEN v.id IS NULL THEN 'Pendiente' WHEN v.found = 1 THEN 'Encontrado' ELSE 'No encontrado' END AS result,
        CASE WHEN v.id IS NULL THEN 0 WHEN v.found = 0 THEN 1 ELSE 2 END AS result_order,
        (SELECT COUNT(*) FROM `inventory_verification_history` h WHERE h.campaign_id = v2c.cid AND h.asset_id = a.id AND h.action = 'ANULADA') AS annulled_count,
        a.operational_status";

    /** El subselect de anulaciones necesita la campaña sin repetir el marcador (EMULATE_PREPARES=false) */
    private function inventoryColumns(int $campaignId): string
    {
        return str_replace('v2c.cid', (string)$campaignId, self::INVENTORY_COLUMNS);   // entero validado, no dato del usuario
    }

    public function inventoryPage(array $in): array
    {
        [$w, $p, $error, , $c] = $this->inventoryFilters($in);
        if ($error !== null) {
            return ['error' => $error];
        }
        [$start, $length] = self::page($in);
        $where = implode(' AND ', $w);
        $order = self::order($in, self::INVENTORY_ORDER, 'custom_code', 'ASC');
        $stmt = $this->db->prepare('SELECT ' . $this->inventoryColumns((int)$c['id']) . self::INVENTORY_FROM . " WHERE {$where} ORDER BY {$order}, a.id ASC LIMIT {$length} OFFSET {$start}");
        $stmt->execute($p);
        $universeP = ['campaign_id' => (int)$c['id']];
        $universe = (new InventoryVerification())->universeSql((int)$c['id'], $universeP);
        return ['rows' => $stmt->fetchAll(PDO::FETCH_ASSOC), 'recordsFiltered' => $this->count(self::INVENTORY_FROM, $where, $p),
                'recordsTotal' => $this->count(self::INVENTORY_FROM, $universe, $universeP)];
    }

    /** Totales: los de la campaña completa (Fase 4) y los del conjunto filtrado, claramente separados */
    public function inventoryTotals(array $in): array
    {
        [$w, $p, $error, $applied, $c] = $this->inventoryFilters($in);
        if ($error !== null) {
            return ['error' => $error];
        }
        $st = $this->db->prepare("SELECT COUNT(*) AS total, SUM(v.id IS NULL) AS pendientes, SUM(v.found = 1) AS encontrados,
                SUM(v.found = 0) AS no_encontrados " . self::INVENTORY_FROM . ' WHERE ' . implode(' AND ', $w));
        $st->execute($p);
        $f = $st->fetch(PDO::FETCH_ASSOC);
        return [
            'campaign' => ['id' => (int)$c['id'], 'year' => (int)$c['year'], 'title' => $c['title'], 'status' => $c['status'],
                           'start_date' => $c['start_date'], 'end_date' => $c['end_date'], 'closed_at' => $c['closed_at'] ?? null],
            'campaign_stats' => (new InventoryCampaign())->getCampaignStats((int)$c['id']),
            // Fase 7: anulaciones (verificaciones revertidas, conservadas en el historial) de ESTA campaña
            'annulled' => $this->campaignAnnulments((int)$c['id']),
            'filtered' => ['total' => (int)$f['total'], 'pendientes' => (int)$f['pendientes'], 'encontrados' => (int)$f['encontrados'],
                           'no_encontrados' => (int)$f['no_encontrados']],
            'applied' => $applied,
        ];
    }

    /** Fase 7 · Anulaciones registradas en una campaña: cantidad y bienes distintos afectados */
    private function campaignAnnulments(int $campaignId): array
    {
        $st = $this->db->prepare("SELECT COUNT(*) AS total, COUNT(DISTINCT asset_id) AS assets FROM `inventory_verification_history`
                                  WHERE campaign_id = :c AND action = 'ANULADA'");
        $st->execute(['c' => $campaignId]);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        return ['total' => (int)$r['total'], 'assets' => (int)$r['assets']];
    }

    public function inventoryAll(array $in, ?int $max = null): \Generator
    {
        [$w, $p, , , $c] = $this->inventoryFilters($in);
        $order = self::order($in, self::INVENTORY_ORDER, 'custom_code', 'ASC');
        $limit = $max !== null ? ' LIMIT ' . ($max + 1) : '';
        $stmt = $this->db->prepare('SELECT ' . $this->inventoryColumns((int)$c['id']) . self::INVENTORY_FROM . ' WHERE ' . implode(' AND ', $w) . " ORDER BY {$order}, a.id ASC{$limit}");
        $stmt->execute($p);
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            yield $row;
        }
    }

    // =====================================================================================================
    // 3. Movimientos (historial de la Fase 5)
    // =====================================================================================================

    public const MOVEMENT_ORDER = ['date' => 'm.created_at', 'type' => 'm.movement_type', 'custom_code' => 'a.custom_code', 'user' => 'u.full_name'];

    private const MOVEMENT_FROM = "
        FROM `movements` m
        JOIN `assets` a ON a.id = m.asset_id
        LEFT JOIN `users` u ON u.id = m.created_by
        LEFT JOIN `inventory_campaigns` c ON c.id = m.campaign_id
        LEFT JOIN `responsibles` ro ON ro.id = m.origin_responsible_id
        LEFT JOIN `responsibles` rt ON rt.id = m.target_responsible_id
        LEFT JOIN `offices` oo ON oo.id = m.origin_office_id
        LEFT JOIN `offices` ot ON ot.id = m.target_office_id
        LEFT JOIN `locations` lo ON lo.id = m.origin_location_id
        LEFT JOIN `locations` lt ON lt.id = m.target_location_id";

    private const MOVEMENT_COLUMNS = "m.id, m.movement_type, m.source, m.campaign_id, c.year AS campaign_year, m.movement_date, m.created_at,
        m.reason, m.document_reference, m.observations, u.full_name AS user_name, a.id AS asset_id, a.custom_code, a.type,
        TRIM(CONCAT(COALESCE(ro.names, ''), ' ', COALESCE(ro.surnames, ''))) AS origin_responsible_name,
        TRIM(CONCAT(COALESCE(rt.names, ''), ' ', COALESCE(rt.surnames, ''))) AS target_responsible_name,
        oo.name AS origin_office_name, ot.name AS target_office_name, lo.name AS origin_location_name, lt.name AS target_location_name,
        JSON_VALUE(m.snapshot_before, '$.asset_status') AS status_before, JSON_VALUE(m.snapshot_after, '$.asset_status') AS status_after,
        JSON_VALUE(m.snapshot_after, '$.dado_de_baja') AS baja_after, JSON_VALUE(m.snapshot_before, '$.operational_status') AS op_before,
        JSON_VALUE(m.snapshot_after, '$.operational_status') AS op_after";

    public function movementFilters(array $in): array
    {
        $w = ['1 = 1'];
        $p = [];
        $applied = [];
        $error = null;
        if (($t = (string)($in['movement_type'] ?? '')) !== '') {
            if (!in_array($t, Movement::TYPES, true)) {
                $error ??= "El filtro 'tipo de movimiento' no es válido.";
            } else {
                $w[] = 'm.movement_type = :mtype';
                $p['mtype'] = $t;
                $applied['Tipo'] = $t;
            }
        }
        if (($s = (string)($in['source'] ?? '')) !== '') {
            if (!in_array($s, [Movement::SOURCE_ADMIN, Movement::SOURCE_INVENTORY, 'SIN_REGISTRO'], true)) {
                $error ??= "El filtro 'origen' no es válido.";
            } elseif ($s === 'SIN_REGISTRO') {
                $w[] = 'm.source IS NULL';
                $applied['Origen'] = 'No registrado (anterior a la Fase 5)';
            } else {
                $w[] = 'm.source = :msource';
                $p['msource'] = $s;
                $applied['Origen'] = $s === Movement::SOURCE_ADMIN ? 'Administrativo' : 'Inventario';
            }
        }
        if (($cid = $this->idFilter($in, 'campaign_id', 'inventory_campaigns', 'campaña', $error)) !== null) {
            $w[] = 'm.campaign_id = :mcamp';
            $p['mcamp'] = $cid;
            $applied['Campaña'] = $this->label('inventory_campaigns', $cid);
        }
        if (($q = self::text($in, 'search_text')) !== '') {
            $w[] = '(a.custom_code LIKE :q1 OR a.type LIKE :q2)';
            $p['q1'] = "%{$q}%";
            $p['q2'] = "%{$q}%";
            $applied['Bien'] = $q;
        }
        if (($aid = $this->idFilter($in, 'asset_id', 'assets', 'bien', $error)) !== null) {
            $w[] = 'm.asset_id = :maid';
            $p['maid'] = $aid;
            $applied['Bien (id)'] = (string)$aid;
        }
        if (($uid = $this->idFilter($in, 'user_id', 'users', 'usuario', $error)) !== null) {
            $w[] = 'm.created_by = :muid';
            $p['muid'] = $uid;
            $applied['Usuario'] = $this->label('users', $uid);
        }
        // Oficina / responsable: el movimiento la involucra como origen O destino
        if (($oid = $this->idFilter($in, 'office_id', 'offices', 'oficina', $error)) !== null) {
            $w[] = '(m.origin_office_id = :moff1 OR m.target_office_id = :moff2)';
            $p['moff1'] = $oid;
            $p['moff2'] = $oid;
            $applied['Oficina (origen o destino)'] = $this->label('offices', $oid);
        }
        if (($rid = $this->idFilter($in, 'responsible_id', 'responsibles', 'responsable', $error)) !== null) {
            $w[] = '(m.origin_responsible_id = :mres1 OR m.target_responsible_id = :mres2)';
            $p['mres1'] = $rid;
            $p['mres2'] = $rid;
            $applied['Responsable (origen o destino)'] = $this->label('responsibles', $rid);
        }
        [$from, $to] = self::dateRange($in, 'date_from', 'date_to', 'movimiento', $error);
        if ($from !== null) {
            $w[] = 'm.movement_date >= :mfrom';
            $p['mfrom'] = $from;
            $applied['Desde'] = AssetPdfService::fmtDate($from);
        }
        if ($to !== null) {
            $w[] = 'm.movement_date <= :mto';
            $p['mto'] = $to;
            $applied['Hasta'] = AssetPdfService::fmtDate($to);
        }
        return [$w, $p, $error, $applied];
    }

    public function movementsPage(array $in): array
    {
        [$w, $p, $error] = $this->movementFilters($in);
        if ($error !== null) {
            return ['error' => $error];
        }
        [$start, $length] = self::page($in);
        $where = implode(' AND ', $w);
        $order = self::order($in, self::MOVEMENT_ORDER, 'date', 'DESC');
        $stmt = $this->db->prepare('SELECT ' . self::MOVEMENT_COLUMNS . self::MOVEMENT_FROM . " WHERE {$where} ORDER BY {$order}, m.id DESC LIMIT {$length} OFFSET {$start}");
        $stmt->execute($p);
        return ['rows' => $stmt->fetchAll(PDO::FETCH_ASSOC), 'recordsFiltered' => $this->count(self::MOVEMENT_FROM, $where, $p),
                'recordsTotal' => $this->count(self::MOVEMENT_FROM, '1 = 1', [])];
    }

    public function movementsTotals(array $in): array
    {
        [$w, $p, $error, $applied] = $this->movementFilters($in);
        if ($error !== null) {
            return ['error' => $error];
        }
        $st = $this->db->prepare('SELECT m.movement_type AS label, COUNT(*) AS total' . self::MOVEMENT_FROM . ' WHERE ' . implode(' AND ', $w) . ' GROUP BY m.movement_type ORDER BY total DESC');
        $st->execute($p);
        $by = $st->fetchAll(PDO::FETCH_KEY_PAIR);
        // Fase 7: también por origen (los movimientos anteriores a la Fase 5 no lo registran)
        $so = $this->db->prepare("SELECT COALESCE(m.source, 'NO_REGISTRADO') AS label, COUNT(*) AS total" . self::MOVEMENT_FROM . ' WHERE ' . implode(' AND ', $w) . ' GROUP BY label');
        $so->execute($p);
        $bySource = array_map('intval', $so->fetchAll(PDO::FETCH_KEY_PAIR)) + ['ADMINISTRATIVO' => 0, 'INVENTARIO' => 0, 'NO_REGISTRADO' => 0];
        return ['total' => array_sum(array_map('intval', $by)), 'by_type' => array_map('intval', $by), 'by_source' => $bySource, 'applied' => $applied];
    }

    public function movementsAll(array $in, ?int $max = null): \Generator
    {
        [$w, $p] = $this->movementFilters($in);
        $order = self::order($in, self::MOVEMENT_ORDER, 'date', 'DESC');
        $limit = $max !== null ? ' LIMIT ' . ($max + 1) : '';
        $stmt = $this->db->prepare('SELECT ' . self::MOVEMENT_COLUMNS . self::MOVEMENT_FROM . ' WHERE ' . implode(' AND ', $w) . " ORDER BY {$order}, m.id DESC{$limit}");
        $stmt->execute($p);
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            yield $row;
        }
    }

    // =====================================================================================================
    // 4. Bajas (estado operativo DADO_DE_BAJA, NO la condición "Chatarra"). Fase 8: ya no se basa en deleted_at.
    // =====================================================================================================

    public const DISCHARGE_ORDER = ['baja_date' => 'a.discharged_at', 'custom_code' => 'a.custom_code', 'type' => 'a.type', 'discharge_date' => 'a.discharge_date'];

    /**
     * Último movimiento "Baja" del bien (las bajas anteriores a la Fase 5 pueden no tenerlo). El usuario es el que registró
     * la baja (assets.discharged_by, migración 007) o, si falta, el del movimiento.
     */
    private const DISCHARGE_FROM = "
        FROM `assets` a
        LEFT JOIN `movements` mb ON mb.id = (SELECT MAX(m2.id) FROM `movements` m2 WHERE m2.asset_id = a.id AND m2.movement_type = 'Baja')
        LEFT JOIN `users` u ON u.id = COALESCE(a.discharged_by, mb.created_by)
        LEFT JOIN `asset_categories` c ON c.id = a.category_id
        LEFT JOIN `responsibles` r ON r.id = COALESCE(mb.origin_responsible_id, a.responsible_id)
        LEFT JOIN `offices` o ON o.id = COALESCE(mb.origin_office_id, a.office_id)
        LEFT JOIN `locations` l ON l.id = COALESCE(mb.origin_location_id, a.location_id)
        LEFT JOIN `discharge_reasons` dr ON dr.code = a.discharge_reason";

    private const DISCHARGE_COLUMNS = "a.id, a.custom_code, a.type, a.asset_status, a.discharged_at, a.discharge_date, a.discharge_reason,
        dr.name AS discharge_reason_name, a.discharge_document, a.discharge_observations, c.name AS category_name,
        TRIM(CONCAT(COALESCE(r.names, ''), ' ', COALESCE(r.surnames, ''))) AS responsible_name, o.name AS office_name, l.name AS location_name,
        mb.id AS movement_id, mb.movement_date AS movement_date, mb.reason AS movement_reason, mb.document_reference AS movement_document,
        u.full_name AS user_name";

    private const DISCHARGE_BASE = "a.operational_status = 'DADO_DE_BAJA'";

    public function dischargeFilters(array $in): array
    {
        $w = [self::DISCHARGE_BASE];
        $p = [];
        $applied = [];
        $error = null;
        if (($q = self::text($in, 'search_text')) !== '') {
            $w[] = '(a.custom_code LIKE :q1 OR a.type LIKE :q2)';
            $p['q1'] = "%{$q}%";
            $p['q2'] = "%{$q}%";
            $applied['Texto'] = $q;
        }
        foreach (['office_id' => ['offices', 'oficina', 'o.id'], 'responsible_id' => ['responsibles', 'responsable', 'r.id'],
                  'user_id' => ['users', 'usuario', 'u.id']] as $k => [$table, $label, $col]) {
            if (($id = $this->idFilter($in, $k, $table, $label, $error)) !== null) {
                $w[] = "{$col} = :i_{$k}";
                $p["i_{$k}"] = $id;
                $applied[ucfirst($label)] = $this->label($table, $id);
            }
        }
        if (($dr = self::text($in, 'discharge_reason')) !== '') {
            $w[] = 'a.discharge_reason = :dr';
            $p['dr'] = $dr;
            $applied['Motivo de baja'] = $dr;
        }
        // Fecha en que se registró la baja en el sistema (discharged_at; en las bajas anteriores a la Fase 8, la de
        // deleted_at). discharge_date es la fecha del documento y en datos heredados puede faltar o ser 0000-00-00.
        [$from, $to] = self::dateRange($in, 'date_from', 'date_to', 'baja', $error);
        if ($from !== null) {
            $w[] = 'a.discharged_at >= :dfrom';
            $p['dfrom'] = "{$from} 00:00:00";
            $applied['Baja desde'] = AssetPdfService::fmtDate($from);
        }
        if ($to !== null) {
            $w[] = 'a.discharged_at <= :dto';
            $p['dto'] = "{$to} 23:59:59";
            $applied['Baja hasta'] = AssetPdfService::fmtDate($to);
        }
        return [$w, $p, $error, $applied];
    }

    public function dischargesPage(array $in): array
    {
        [$w, $p, $error] = $this->dischargeFilters($in);
        if ($error !== null) {
            return ['error' => $error];
        }
        [$start, $length] = self::page($in);
        $where = implode(' AND ', $w);
        $order = self::order($in, self::DISCHARGE_ORDER, 'baja_date', 'DESC');
        $stmt = $this->db->prepare('SELECT ' . self::DISCHARGE_COLUMNS . self::DISCHARGE_FROM . " WHERE {$where} ORDER BY {$order}, a.id DESC LIMIT {$length} OFFSET {$start}");
        $stmt->execute($p);
        return ['rows' => $stmt->fetchAll(PDO::FETCH_ASSOC), 'recordsFiltered' => $this->count(self::DISCHARGE_FROM, $where, $p),
                'recordsTotal' => $this->count('FROM `assets` a', self::DISCHARGE_BASE, [])];
    }

    public function dischargesTotals(array $in): array
    {
        [$w, $p, $error, $applied] = $this->dischargeFilters($in);
        if ($error !== null) {
            return ['error' => $error];
        }
        $st = $this->db->prepare('SELECT COUNT(*) AS total, SUM(mb.id IS NULL) AS sin_movimiento' . self::DISCHARGE_FROM . ' WHERE ' . implode(' AND ', $w));
        $st->execute($p);
        $t = $st->fetch(PDO::FETCH_ASSOC);
        return ['total' => (int)$t['total'], 'sin_movimiento' => (int)$t['sin_movimiento'], 'applied' => $applied];
    }

    public function dischargesAll(array $in, ?int $max = null): \Generator
    {
        [$w, $p] = $this->dischargeFilters($in);
        $order = self::order($in, self::DISCHARGE_ORDER, 'baja_date', 'DESC');
        $limit = $max !== null ? ' LIMIT ' . ($max + 1) : '';
        $stmt = $this->db->prepare('SELECT ' . self::DISCHARGE_COLUMNS . self::DISCHARGE_FROM . ' WHERE ' . implode(' AND ', $w) . " ORDER BY {$order}, a.id DESC{$limit}");
        $stmt->execute($p);
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            yield $row;
        }
    }
}
