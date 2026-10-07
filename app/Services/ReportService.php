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
 * Visibilidad: $scopeUserId = null para el rol 1; para los demás, sólo los bienes que registraron (misma regla que
 * Bienes, Dashboard y el reporte anterior). El inventario es institucional (como el módulo de inventario).
 */
class ReportService
{
    public const TYPES = ['bienes', 'inventario', 'movimientos', 'bajas'];
    /** Máximo de filas en un PDF (el CSV no tiene límite: se escribe fila a fila) */
    public const PDF_MAX_ROWS = 3000;

    private PDO $db;

    public function __construct(private ?int $scopeUserId)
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
    // 1. Bienes (consulta general, por oficina, responsable, ubicación, cuenta…)
    // =====================================================================================================

    private const ASSET_FROM = "
        FROM `assets` a
        LEFT JOIN `subgroups` s ON s.id = a.subgroup_id
        LEFT JOIN `groups` g ON g.id = s.group_id
        LEFT JOIN `offices` o ON o.id = a.office_id
        LEFT JOIN `locations` l ON l.id = a.location_id
        LEFT JOIN `responsibles` r ON r.id = a.responsible_id
        LEFT JOIN `funding_sources` f ON f.id = a.funding_source_id";

    public const ASSET_ORDER = [
        'custom_code' => 'a.custom_code', 'type' => 'a.type', 'group' => 'g.description', 'office' => 'o.name',
        'responsible' => 'responsible_name', 'location' => 'l.name', 'asset_status' => 'a.asset_status',
        'entry_date' => 'a.entry_date', 'acquisition_date' => 'a.acquisition_date', 'historical_cost' => 'a.historical_cost',
        'net_value' => 'a.net_value', 'asset_account' => 'a.asset_account',
    ];

    /** Agrupaciones permitidas para los totales del conjunto filtrado */
    public const ASSET_GROUP_BY = [
        'office' => ['o.id', "COALESCE(o.name, '(sin oficina)')"],
        'responsible' => ['r.id', "TRIM(CONCAT(COALESCE(r.names, ''), ' ', COALESCE(r.surnames, '')))"],
        'location' => ['l.id', "COALESCE(l.name, '(sin local)')"],
        'group' => ['g.id', "COALESCE(g.description, '(sin grupo)')"],
        'asset_status' => ['a.asset_status', 'a.asset_status'],
        'asset_account' => ['a.asset_account', "COALESCE(NULLIF(a.asset_account, ''), '(sin cuenta)')"],
        // Fase 7 (Dashboard): subgrupo y mes de ingreso (el mes sólo tiene sentido junto al filtro de un año)
        'subgroup' => ['s.id', "COALESCE(s.description, '(sin subgrupo)')"],
        'entry_month' => ['MONTH(a.entry_date)', 'MONTH(a.entry_date)'],
    ];

    /**
     * Filtros del reporte de bienes. Devuelve [where[], params, error|null, applied(etiqueta => valor legible)].
     * Nombres compatibles con el formulario anterior: search_text, year, date_from/date_to (ingreso), office_id,
     * location_id, responsible_id, group_id, funding_source_id, asset_status.
     */
    public function assetFilters(array $in): array
    {
        // Fase 7: '1 = 1' garantiza un WHERE válido con "todos" y sin otros filtros (antes, error de SQL)
        $w = ['1 = 1'];
        $p = [];
        $applied = [];
        $error = null;

        // Estado del registro: vigentes (por defecto), dados de baja o todos. No es la condición física.
        $rs = (string)($in['record_status'] ?? 'vigentes');
        if (!in_array($rs, ['vigentes', 'baja', 'todos'], true)) {
            $error ??= "El filtro 'estado del registro' no es válido.";
            $rs = 'vigentes';
        }
        if ($rs === 'vigentes') {
            $w[] = 'a.deleted_at IS NULL';
        } elseif ($rs === 'baja') {
            $w[] = 'a.deleted_at IS NOT NULL';
            $applied['Estado del registro'] = 'Dados de baja';
        } else {
            $applied['Estado del registro'] = 'Vigentes y dados de baja';
        }
        if ($this->scopeUserId !== null) {
            $w[] = 'a.created_by = :scope_uid';
            $p['scope_uid'] = $this->scopeUserId;
        }

        if (($q = self::text($in, 'search_text')) !== '') {
            $w[] = '(a.custom_code LIKE :q1 OR a.type LIKE :q2 OR a.brand LIKE :q3 OR a.model LIKE :q4 OR a.serial_number LIKE :q5 OR a.characteristics LIKE :q6)';
            for ($i = 1; $i <= 6; $i++) {
                $p["q{$i}"] = "%{$q}%";
            }
            $applied['Texto'] = $q;
        }
        foreach (['custom_code' => ['a.custom_code', 'Código', 'prefix'], 'type' => ['a.type', 'Denominación', 'like'],
                  'brand' => ['a.brand', 'Marca', 'like'], 'model' => ['a.model', 'Modelo', 'like'],
                  'serial_number' => ['a.serial_number', 'Serie', 'like']] as $k => [$col, $label, $mode]) {
            if (($v = self::text($in, $k)) !== '') {
                $w[] = "{$col} LIKE :f_{$k}";
                $p["f_{$k}"] = $mode === 'prefix' ? "{$v}%" : "%{$v}%";
                $applied[$label] = $v;
            }
        }
        $ids = ['group_id' => ['groups', 'grupo', 's.group_id'], 'subgroup_id' => ['subgroups', 'subgrupo', 'a.subgroup_id'],
                'office_id' => ['offices', 'oficina', 'a.office_id'], 'responsible_id' => ['responsibles', 'responsable', 'a.responsible_id'],
                'location_id' => ['locations', 'ubicación', 'a.location_id'], 'funding_source_id' => ['funding_sources', 'fuente de financiamiento', 'a.funding_source_id']];
        foreach ($ids as $k => [$table, $label, $col]) {
            if (($id = $this->idFilter($in, $k, $table, $label, $error)) !== null) {
                $w[] = "{$col} = :i_{$k}";
                $p["i_{$k}"] = $id;
                $applied[ucfirst($label)] = $this->label($table, $id);
            }
        }
        // Cuenta contable: código guardado en assets.asset_account (fuente que hoy usa el módulo de bienes; Fase 2 §6)
        if (($acc = self::text($in, 'asset_account')) !== '') {
            $w[] = 'a.asset_account = :acc';
            $p['acc'] = $acc;
            $applied['Cuenta contable'] = $acc;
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
        [$af, $at] = self::dateRange($in, 'acq_from', 'acq_to', 'adquisición', $error);
        foreach ([[$ef, 'a.entry_date >= :ef', 'ef', 'Ingreso desde'], [$et, 'a.entry_date <= :et', 'et', 'Ingreso hasta'],
                  [$af, 'a.acquisition_date >= :af', 'af', 'Adquisición desde'], [$at, "a.acquisition_date <= :at AND a.acquisition_date > '0000-00-00'", 'at', 'Adquisición hasta']] as [$v, $cond, $key, $label]) {
            if ($v !== null) {
                $w[] = $cond;
                $p[$key] = $v;
                $applied[$label] = AssetPdfService::fmtDate($v);
            }
        }
        $vmin = trim((string)($in['value_min'] ?? ''));
        $vmax = trim((string)($in['value_max'] ?? ''));
        if (($e = Validator::first(Validator::money($vmin !== '' ? $vmin : null, 'valor desde'), Validator::money($vmax !== '' ? $vmax : null, 'valor hasta'))) !== null) {
            $error ??= $e;
        } else {
            if ($vmin !== '' && $vmax !== '' && (float)$vmin > (float)$vmax) {
                $error ??= 'El rango de valor no es válido: "desde" es mayor que "hasta".';
            }
            if ($vmin !== '') {
                $w[] = 'a.historical_cost >= :vmin';
                $p['vmin'] = $vmin;
                $applied['Valor desde'] = number_format((float)$vmin, 2);
            }
            if ($vmax !== '') {
                $w[] = 'a.historical_cost <= :vmax';
                $p['vmax'] = $vmax;
                $applied['Valor hasta'] = number_format((float)$vmax, 2);
            }
        }
        return [$w, $p, $error, $applied];
    }

    /** Nombre legible de un registro de catálogo para describir los filtros aplicados */
    private function label(string $table, int $id): string
    {
        $expr = match ($table) {
            'responsibles' => "TRIM(CONCAT(COALESCE(names, ''), ' ', COALESCE(surnames, '')))",
            'groups', 'subgroups' => 'description',
            default => 'name',
        };
        $st = $this->db->prepare("SELECT {$expr} FROM `{$table}` WHERE id = :id");
        $st->execute(['id' => $id]);
        return (string)($st->fetchColumn() ?: "#{$id}");
    }

    private const ASSET_COLUMNS = "a.id, a.custom_code, a.type, a.brand, a.model, a.serial_number, a.asset_status,
        a.entry_date, a.acquisition_date, a.historical_cost, a.accumulated_depreciation_prior, a.current_depreciation,
        a.net_value, a.asset_account, a.asset_account_desc, a.entry_document, a.entry_document_number, a.deleted_at,
        g.description AS group_name, s.description AS subgroup_name, o.name AS office_name, l.name AS location_name,
        TRIM(CONCAT(COALESCE(r.names, ''), ' ', COALESCE(r.surnames, ''))) AS responsible_name";

    /** Página de bienes + recordsTotal (universo visible) + recordsFiltered */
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
                'recordsTotal' => $this->assetUniverse()];
    }

    /** Universo visible (sin filtros): bienes vigentes que el usuario puede ver */
    private function assetUniverse(): int
    {
        $p = [];
        $sql = 'SELECT COUNT(*) FROM `assets` a WHERE a.deleted_at IS NULL';
        if ($this->scopeUserId !== null) {
            $sql .= ' AND a.created_by = :u';
            $p['u'] = $this->scopeUserId;
        }
        $st = $this->db->prepare($sql);
        $st->execute($p);
        return (int)$st->fetchColumn();
    }

    private function count(string $from, string $where, array $p): int
    {
        $st = $this->db->prepare("SELECT COUNT(*) {$from} WHERE {$where}");
        $st->execute($p);
        return (int)$st->fetchColumn();
    }

    /**
     * Totales del conjunto FILTRADO (no de la página ni del universo): cantidad, valores, condición física,
     * estado del registro y, opcionalmente, agrupación por oficina / responsable / ubicación / grupo / cuenta.
     */
    public function assetsTotals(array $in): array
    {
        [$w, $p, $error, $applied] = $this->assetFilters($in);
        if ($error !== null) {
            return ['error' => $error];
        }
        $where = implode(' AND ', $w);
        $st = $this->db->prepare("SELECT COUNT(*) AS total, COALESCE(SUM(a.historical_cost), 0) AS historical_cost,
                COALESCE(SUM(a.net_value), 0) AS net_value,
                COALESCE(SUM(COALESCE(a.accumulated_depreciation_prior, 0) + COALESCE(a.current_depreciation, 0)), 0) AS depreciation,
                SUM(a.historical_cost IS NULL) AS sin_costo, SUM(a.net_value IS NULL) AS sin_valor_neto,
                SUM(a.asset_status = 'Bueno') AS bueno, SUM(a.asset_status = 'Regular') AS regular,
                SUM(a.asset_status = 'Malo') AS malo, SUM(a.asset_status = 'Chatarra') AS chatarra,
                SUM(a.deleted_at IS NULL) AS vigentes, SUM(a.deleted_at IS NOT NULL) AS dados_de_baja " . self::ASSET_FROM . " WHERE {$where}");
        $st->execute($p);
        $t = $st->fetch(PDO::FETCH_ASSOC);
        $totals = [
            'total' => (int)$t['total'], 'historical_cost' => round((float)$t['historical_cost'], 2), 'net_value' => round((float)$t['net_value'], 2),
            'by_condition' => ['Bueno' => (int)$t['bueno'], 'Regular' => (int)$t['regular'], 'Malo' => (int)$t['malo'], 'Chatarra' => (int)$t['chatarra']],
            'vigentes' => (int)$t['vigentes'], 'dados_de_baja' => (int)$t['dados_de_baja'], 'groups' => [], 'applied' => $applied,
            // Fase 7: depreciación acumulada registrada (anterior + del ejercicio) y bienes sin importe (NULL se suma como 0)
            'depreciation' => round((float)$t['depreciation'], 2), 'sin_costo' => (int)$t['sin_costo'], 'sin_valor_neto' => (int)$t['sin_valor_neto'],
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
        $g = $this->db->prepare("SELECT {$labelExpr} AS label, COUNT(*) AS total, COALESCE(SUM(a.historical_cost), 0) AS historical_cost
            " . self::ASSET_FROM . " WHERE {$where} GROUP BY {$key}, label ORDER BY total DESC, label ASC LIMIT {$limit}");
        $g->execute($p);
        return array_map(fn($r) => ['label' => ($r['label'] !== '' && $r['label'] !== null) ? $r['label'] : '(sin dato)', 'total' => (int)$r['total'],
            'historical_cost' => round((float)$r['historical_cost'], 2)], $g->fetchAll(PDO::FETCH_ASSOC));
    }

    /** Filas para CSV (todas las columnas del bien) en el mismo orden que la pantalla. Generador: fila a fila. */
    public function assetsExport(array $in): \Generator
    {
        [$w, $p] = $this->assetFilters($in);
        $order = self::order($in, self::ASSET_ORDER, 'custom_code', 'ASC');
        $stmt = $this->db->prepare("SELECT a.*, g.description AS group_name, s.description AS subgroup_name, o.name AS office_name,
                l.name AS location_name, f.name AS funding_name,
                TRIM(CONCAT(COALESCE(r.names, ''), ' ', COALESCE(r.surnames, ''))) AS responsible_name " . self::ASSET_FROM
            . ' WHERE ' . implode(' AND ', $w) . " ORDER BY {$order}, a.id ASC");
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
        a.deleted_at";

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
        JSON_VALUE(m.snapshot_after, '$.dado_de_baja') AS baja_after";

    public function movementFilters(array $in): array
    {
        $w = ['1 = 1'];
        $p = [];
        $applied = [];
        $error = null;
        if ($this->scopeUserId !== null) {
            $w[] = 'a.created_by = :scope_uid';
            $p['scope_uid'] = $this->scopeUserId;
        }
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
        $universeP = $this->scopeUserId !== null ? ['scope_uid' => $this->scopeUserId] : [];
        return ['rows' => $stmt->fetchAll(PDO::FETCH_ASSOC), 'recordsFiltered' => $this->count(self::MOVEMENT_FROM, $where, $p),
                'recordsTotal' => $this->count(self::MOVEMENT_FROM, $this->scopeUserId !== null ? 'a.created_by = :scope_uid' : '1 = 1', $universeP)];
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
    // 4. Bajas (bienes dados de baja = deleted_at, NO la condición "Chatarra")
    // =====================================================================================================

    public const DISCHARGE_ORDER = ['baja_date' => 'a.deleted_at', 'custom_code' => 'a.custom_code', 'type' => 'a.type', 'historical_cost' => 'a.historical_cost'];

    /** Último movimiento "Baja" del bien (si se dio de baja antes de que existieran movimientos, queda NULL) */
    private const DISCHARGE_FROM = "
        FROM `assets` a
        LEFT JOIN `movements` mb ON mb.id = (SELECT MAX(m2.id) FROM `movements` m2 WHERE m2.asset_id = a.id AND m2.movement_type = 'Baja')
        LEFT JOIN `users` u ON u.id = mb.created_by
        LEFT JOIN `responsibles` r ON r.id = COALESCE(mb.origin_responsible_id, a.responsible_id)
        LEFT JOIN `offices` o ON o.id = COALESCE(mb.origin_office_id, a.office_id)
        LEFT JOIN `locations` l ON l.id = COALESCE(mb.origin_location_id, a.location_id)
        LEFT JOIN `discharge_reasons` dr ON dr.code = a.discharge_reason";

    private const DISCHARGE_COLUMNS = "a.id, a.custom_code, a.type, a.asset_status, a.deleted_at, a.discharge_date, a.discharge_reason,
        dr.name AS discharge_reason_name, a.discharge_document, a.historical_cost, a.net_value,
        TRIM(CONCAT(COALESCE(r.names, ''), ' ', COALESCE(r.surnames, ''))) AS responsible_name, o.name AS office_name, l.name AS location_name,
        mb.id AS movement_id, mb.movement_date AS movement_date, mb.reason AS movement_reason, mb.document_reference AS movement_document,
        u.full_name AS user_name";

    public function dischargeFilters(array $in): array
    {
        $w = ['a.deleted_at IS NOT NULL'];
        $p = [];
        $applied = [];
        $error = null;
        if ($this->scopeUserId !== null) {
            $w[] = 'a.created_by = :scope_uid';
            $p['scope_uid'] = $this->scopeUserId;
        }
        if (($q = self::text($in, 'search_text')) !== '') {
            $w[] = '(a.custom_code LIKE :q1 OR a.type LIKE :q2)';
            $p['q1'] = "%{$q}%";
            $p['q2'] = "%{$q}%";
            $applied['Texto'] = $q;
        }
        foreach (['office_id' => ['offices', 'oficina', 'o.id'], 'responsible_id' => ['responsibles', 'responsable', 'r.id'],
                  'user_id' => ['users', 'usuario', 'mb.created_by']] as $k => [$table, $label, $col]) {
            if (($id = $this->idFilter($in, $k, $table, $label, $error)) !== null) {
                $w[] = "{$col} = :i_{$k}";
                $p["i_{$k}"] = $id;
                $applied[ucfirst($label)] = $this->label($table, $id);
            }
        }
        if (($dr = self::text($in, 'discharge_reason')) !== '') {
            $w[] = 'a.discharge_reason = :dr';
            $p['dr'] = $dr;
            $applied['Causal'] = $dr;
        }
        // Fecha de la baja en el sistema (deleted_at); discharge_date es un dato del documento y puede faltar o ser 0000-00-00
        [$from, $to] = self::dateRange($in, 'date_from', 'date_to', 'baja', $error);
        if ($from !== null) {
            $w[] = 'a.deleted_at >= :dfrom';
            $p['dfrom'] = "{$from} 00:00:00";
            $applied['Baja desde'] = AssetPdfService::fmtDate($from);
        }
        if ($to !== null) {
            $w[] = 'a.deleted_at <= :dto';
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
        $up = $this->scopeUserId !== null ? ['scope_uid' => $this->scopeUserId] : [];
        return ['rows' => $stmt->fetchAll(PDO::FETCH_ASSOC), 'recordsFiltered' => $this->count(self::DISCHARGE_FROM, $where, $p),
                'recordsTotal' => $this->count(self::DISCHARGE_FROM, 'a.deleted_at IS NOT NULL' . ($this->scopeUserId !== null ? ' AND a.created_by = :scope_uid' : ''), $up)];
    }

    public function dischargesTotals(array $in): array
    {
        [$w, $p, $error, $applied] = $this->dischargeFilters($in);
        if ($error !== null) {
            return ['error' => $error];
        }
        $st = $this->db->prepare('SELECT COUNT(*) AS total, COALESCE(SUM(a.historical_cost), 0) AS historical_cost, COALESCE(SUM(a.net_value), 0) AS net_value,
                SUM(mb.id IS NULL) AS sin_movimiento' . self::DISCHARGE_FROM . ' WHERE ' . implode(' AND ', $w));
        $st->execute($p);
        $t = $st->fetch(PDO::FETCH_ASSOC);
        return ['total' => (int)$t['total'], 'historical_cost' => round((float)$t['historical_cost'], 2), 'net_value' => round((float)$t['net_value'], 2),
                'sin_movimiento' => (int)$t['sin_movimiento'], 'applied' => $applied];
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
