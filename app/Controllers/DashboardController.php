<?php

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Core\Validator;
use App\Models\Asset;
use App\Models\Movement;
use App\Services\ReportService;
use PDO;

/**
 * Dashboard (Fase 7). Tres bloques con universo propio y explícito; cada uno se carga por separado, de modo que si uno
 * falla los demás se siguen mostrando:
 *
 *  A. Padrón actual  — maestro de bienes completo (Fase 8: visibilidad institucional; no depende de campañas). Filtros:
 *                      año de ingreso, oficina, condición. Estado operativo (activos, archivados, bajas), foto, QR y
 *                      distribuciones operativas; sin costos, depreciación, grupos ni subgrupos (datos de AVALON).
 *                      Gráfico de ingresos por mes de UN año calendario (selector propio).
 *  B. Inventario     — UNA campaña (inventory_campaigns + inventory_verifications, universo de la Fase 4).
 *  C. Movimientos    — movimientos registrados en un período (fecha del movimiento), con origen.
 *
 * Los cálculos se delegan en App\Services\ReportService (los mismos que usan los Reportes, Fase 6), por lo que el
 * Dashboard y los reportes dan las mismas cifras para el mismo filtro. Sólo lectura.
 */
class DashboardController extends Controller
{
    /** Cantidad de elementos que se muestran por distribución; el resto se agrupa en "Otros" (los totales cuadran) */
    private const TOP = 10;

    private function service(): ReportService
    {
        return new ReportService();
    }

    /**
     * Renderizar el panel de control principal
     */
    public function index()
    {
        $this->authorize('DASHBOARD_VIEW');
        $db = Database::getConnection();

        // Años de ingreso del padrón (para el filtro del padrón y el gráfico de ingresos por mes)
        $years = array_map('intval', $db->query("SELECT DISTINCT YEAR(entry_date) FROM `assets` WHERE entry_date > '0000-00-00' ORDER BY 1 DESC")->fetchAll(PDO::FETCH_COLUMN));

        $canInventory = $this->checkPermission('INVENTORY_VIEW');
        $campaigns = $canInventory
            ? $db->query('SELECT id, year, title, status FROM `inventory_campaigns` ORDER BY year DESC, id DESC')->fetchAll(PDO::FETCH_ASSOC)
            : [];
        // Campaña por defecto: la abierta más reciente; si no hay, la más reciente
        $defaultCampaign = null;
        foreach ($campaigns as $c) {
            if ($c['status'] === 'OPEN') {
                $defaultCampaign = (int)$c['id'];
                break;
            }
        }
        $defaultCampaign ??= isset($campaigns[0]) ? (int)$campaigns[0]['id'] : null;

        $this->render('dashboard/index', [
            'title'           => 'Dashboard Analítico',
            'years'           => $years,
            'offices'         => $db->query('SELECT id, name FROM `offices` WHERE deleted_at IS NULL ORDER BY name')->fetchAll(PDO::FETCH_ASSOC),
            'conditions'      => Asset::CONDITIONS,
            'campaigns'       => $campaigns,
            'defaultCampaign' => $defaultCampaign,
            'dashPerms'       => ['inventory' => $canInventory, 'movements' => $this->checkPermission('ASSET_VIEW')],
        ]);
    }

    // ---------------------------------------------------------------------------------------------
    // A. Padrón actual
    // ---------------------------------------------------------------------------------------------

    /** Filtros del padrón (validados de nuevo por ReportService): año de ingreso, oficina y condición física */
    private function padronFilters(): array
    {
        $q = fn(string $k) => trim((string)($this->request->query($k) ?? ''));
        return ['year' => $q('year'), 'office_id' => $q('office_id'), 'asset_status' => $q('asset_status')];
    }

    /**
     * GET /api/dashboard/padron
     * Fase 8 · Tarjetas: registrados (todos los estados), activos, archivados, dados de baja; con / sin foto y QR y sin
     * categoría del padrón OPERATIVO (activos + archivados). Distribuciones (oficina, ubicación, responsable, categoría,
     * condición) sobre el padrón operativo, mismo filtro; distribución por estado operativo sobre todos los registrados.
     */
    public function ajaxPadron()
    {
        $this->authorize('DASHBOARD_VIEW');
        $f = $this->padronFilters();
        $svc = $this->service();
        try {
            $all = $svc->assetsTotals($f + ['operational_status' => 'TODOS']);
            $op = $svc->assetsTotals($f + ['operational_status' => 'OPERATIVOS']);
            if (isset($all['error']) || isset($op['error'])) {
                $this->response->error($all['error'] ?? $op['error'], 422);
                return;
            }
            $dist = [];
            foreach (['office', 'location', 'responsible', 'category'] as $gb) {
                $g = $svc->assetsGroup($f + ['operational_status' => 'OPERATIVOS'], $gb, self::TOP);
                $dist[$gb] = $this->withOthers($g['groups'], $op['total']);
            }
            $byOp = $all['by_operational'];
            $dist['operational_status'] = $this->withOthers([
                ['label' => 'ACTIVO', 'total' => $byOp['ACTIVO']], ['label' => 'ARCHIVADO', 'total' => $byOp['ARCHIVADO']],
                ['label' => 'DADO DE BAJA', 'total' => $byOp['DADO_DE_BAJA']],
            ], $all['total']);
        } catch (\Throwable $e) {
            error_log('DashboardController::ajaxPadron: ' . $e->getMessage());
            $this->response->error('No se pudieron calcular los indicadores del padrón.', 500);
            return;
        }
        $registered = $all['total'];
        $operational = $op['total'];
        $this->response->success('Padrón', [
            'universe' => 'Padrón completo de bienes (visibilidad institucional).',
            'applied' => array_diff_key($all['applied'], ['Estado operativo' => 1]),
            'cards' => [
                'registered' => $registered,
                'activos' => $byOp['ACTIVO'],
                'archivados' => $byOp['ARCHIVADO'],
                'dados_de_baja' => $byOp['DADO_DE_BAJA'],
                'activos_pct' => $this->pct($byOp['ACTIVO'], $registered),
                'archivados_pct' => $this->pct($byOp['ARCHIVADO'], $registered),
                'baja_pct' => $this->pct($byOp['DADO_DE_BAJA'], $registered),
                'operational' => $operational,
                'con_foto' => $op['con_foto'], 'sin_foto' => $op['sin_foto'], 'con_foto_pct' => $this->pct($op['con_foto'], $operational),
                'con_qr' => $op['con_qr'], 'sin_qr' => $op['sin_qr'], 'con_qr_pct' => $this->pct($op['con_qr'], $operational),
                'sin_categoria' => $op['sin_categoria'],
            ],
            'by_condition' => $op['by_condition'],
            'distributions' => $dist,
            'operational_total' => $operational,
        ]);
    }
    /** Los primeros TOP elementos + "Otros" = total − suma de los mostrados (así la distribución suma el total) */
    private function withOthers(array $groups, int $total): array
    {
        $shown = array_sum(array_column($groups, 'total'));
        if ($total - $shown > 0) {
            $groups[] = ['label' => 'Otros', 'total' => $total - $shown, 'others' => true];
        }
        return array_map(fn($g) => $g + ['pct' => $this->pct($g['total'], $total)], $groups);
    }

    /** Porcentaje 0–100 con 1 decimal; sin división por cero */
    private function pct(int $n, int $total): float
    {
        return $total > 0 ? min(100.0, max(0.0, round($n * 100 / $total, 1))) : 0.0;
    }

    /**
     * GET /api/dashboard/ingresos?year=AAAA (+ filtros del padrón)
     * Bienes ingresados (fecha de ingreso) en CADA mes de UN año calendario, en cualquier estado operativo actual.
     * Corrige el gráfico anterior, que agrupaba por mes una ventana móvil de 12 meses y sumaba meses de años distintos.
     */
    public function ajaxEntries()
    {
        $this->authorize('DASHBOARD_VIEW');
        $year = trim((string)($this->request->query('year') ?? ''));
        if ($year === '') {
            $year = date('Y');
        }
        if (!preg_match('/^\d{4}$/', $year) || (int)$year < 1900 || (int)$year > (int)date('Y')) {
            $this->response->error('El año indicado no es válido.', 422);
            return;
        }
        $f = ['year' => $year, 'operational_status' => 'TODOS'] + array_diff_key($this->padronFilters(), ['year' => 1]);
        try {
            $g = $this->service()->assetsGroup($f, 'entry_month', 12);
        } catch (\Throwable $e) {
            error_log('DashboardController::ajaxEntries: ' . $e->getMessage());
            $this->response->error('No se pudo calcular el ingreso mensual de bienes.', 500);
            return;
        }
        if (isset($g['error'])) {
            $this->response->error($g['error'], 422);
            return;
        }
        $months = array_fill(1, 12, 0);
        foreach ($g['groups'] as $row) {
            $months[(int)$row['label']] = $row['total'];
        }
        $this->response->success('Ingresos', ['year' => (int)$year, 'months' => array_values($months), 'total' => array_sum($months)]);
    }

    // ---------------------------------------------------------------------------------------------
    // B. Inventario de UNA campaña
    // ---------------------------------------------------------------------------------------------

    /**
     * GET /api/dashboard/inventario?campaign_id=N
     * Todo se calcula sólo para esa campaña: padrón de la campaña, verificados (vigentes; las anulaciones no cuentan),
     * encontrados, no encontrados, pendientes, avance = verificados / padrón de la campaña × 100, condición constatada.
     */
    public function ajaxInventory()
    {
        $this->authorize('DASHBOARD_VIEW');
        $this->authorize('INVENTORY_VIEW');
        $cid = trim((string)($this->request->query('campaign_id') ?? ''));
        try {
            $t = $this->service()->inventoryTotals(['campaign_id' => $cid]);
        } catch (\Throwable $e) {
            error_log('DashboardController::ajaxInventory: ' . $e->getMessage());
            $this->response->error('No se pudieron calcular los indicadores de inventario.', 500);
            return;
        }
        if (isset($t['error'])) {
            $this->response->error($t['error'], 422);
            return;
        }
        $c = $t['campaign'];
        $s = $t['campaign_stats'];
        $closedBy = null;
        if (!empty($c['closed_at'])) {
            $st = Database::getConnection()->prepare('SELECT u.full_name FROM `inventory_campaigns` c LEFT JOIN `users` u ON u.id = c.closed_by WHERE c.id = :id');
            $st->execute(['id' => $c['id']]);
            $closedBy = $st->fetchColumn() ?: null;
        }
        $total = (int)$s['total_assets'];
        $this->response->success('Inventario', [
            'campaign' => $c + ['closed_by_name' => $closedBy],
            'has_padron' => $total > 0,
            'cards' => [
                'padron' => $total,
                'verified' => (int)$s['verified_count'],
                'found' => (int)$s['found_count'],
                'missing' => (int)$s['missing_count'],
                'pending' => (int)$s['pending_count'],
                'progress_pct' => $this->pct((int)$s['verified_count'], $total),
                'found_pct' => $this->pct((int)$s['found_count'], $total),
                'missing_pct' => $this->pct((int)$s['missing_count'], $total),
                'pending_pct' => $this->pct((int)$s['pending_count'], $total),
                'annulled' => $t['annulled']['total'],
                'annulled_assets' => $t['annulled']['assets'],
            ],
            'by_condition' => ['Nuevo' => (int)$s['status_nuevo'], 'Bueno' => (int)$s['status_bueno'], 'Regular' => (int)$s['status_regular'], 'Malo' => (int)$s['status_malo'], 'Chatarra' => (int)$s['status_chatarra'],
                               'Para Reparación' => (int)$s['status_para_reparacion'], 'Para Baja' => (int)$s['status_para_baja']],
        ]);
    }

    // ---------------------------------------------------------------------------------------------
    // C. Movimientos de un período
    // ---------------------------------------------------------------------------------------------

    /**
     * GET /api/dashboard/movimientos?date_from=&date_to=&source=
     * Movimientos con fecha de movimiento en el período (por defecto: 1 de enero del año en curso → hoy), por tipo y origen.
     */
    public function ajaxMovements()
    {
        $this->authorize('DASHBOARD_VIEW');
        $this->authorize('ASSET_VIEW');
        $from = trim((string)($this->request->query('date_from') ?? '')) ?: date('Y') . '-01-01';
        $to = trim((string)($this->request->query('date_to') ?? '')) ?: date('Y-m-d');
        $source = trim((string)($this->request->query('source') ?? ''));
        // Rango razonable: fechas reales (ReportService valida formato y orden) y como máximo 30 años
        if (Validator::date($from, 'inicio') === null && Validator::date($to, 'fin') === null && $from <= $to
            && (new \DateTime($from))->diff(new \DateTime($to))->y > 30) {
            $this->response->error('El período no puede superar los 30 años.', 422);
            return;
        }
        try {
            $t = $this->service()->movementsTotals(['date_from' => $from, 'date_to' => $to, 'source' => $source]);
        } catch (\Throwable $e) {
            error_log('DashboardController::ajaxMovements: ' . $e->getMessage());
            $this->response->error('No se pudieron calcular los indicadores de movimientos.', 500);
            return;
        }
        if (isset($t['error'])) {
            $this->response->error($t['error'], 422);
            return;
        }
        // Todos los tipos existentes, con 0 cuando no hay movimientos (no se inventan tipos)
        $byType = array_fill_keys(Movement::TYPES, 0);
        foreach ($t['by_type'] as $k => $v) {
            $byType[$k] = (int)$v;
        }
        $this->response->success('Movimientos', [
            'period' => ['from' => $from, 'to' => $to],
            'source' => $source,
            'total' => $t['total'],
            'by_type' => $byType,
            'by_source' => $t['by_source'],
        ]);
    }
}
