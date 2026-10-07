<?php

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Core\Session;
use App\Models\Office;
use App\Models\Location;
use App\Models\Responsible;
use App\Models\Group;
use App\Models\FundingSource;
use App\Models\Movement;
use App\Services\AssetPdfService;
use App\Services\CsvExport;
use App\Services\ReportPdfService;
use App\Services\ReportService;

/**
 * Reportes y consultas patrimoniales (Fase 6: se fortalece el módulo existente, no se crea uno paralelo).
 *
 * Cuatro consultas de sólo lectura sobre App\Services\ReportService: bienes (general, por oficina, responsable,
 * ubicación, cuenta…), inventario de UNA campaña, movimientos y bajas. Pantalla (paginada en servidor), CSV y PDF
 * usan la misma consulta y los mismos filtros, por lo que muestran el mismo conjunto.
 *
 * Permisos (existentes): REPORT_VIEW para la sección; además INVENTORY_VIEW (inventario) o ASSET_VIEW
 * (movimientos y bajas); REPORT_EXCEL para el CSV y REPORT_PDF para el PDF. Visibilidad por registrador como en Bienes.
 */
class ReportController extends Controller
{
    private Office $officeModel;
    private Location $locationModel;
    private Responsible $responsibleModel;
    private Group $groupModel;
    private FundingSource $fundingSourceModel;

    /** Permiso adicional (además de REPORT_VIEW) de cada consulta */
    private const TYPE_PERMISSION = ['bienes' => null, 'inventario' => 'INVENTORY_VIEW', 'movimientos' => 'ASSET_VIEW', 'bajas' => 'ASSET_VIEW'];

    public function __construct($request, $response)
    {
        parent::__construct($request, $response);
        $this->officeModel = new Office();
        $this->locationModel = new Location();
        $this->responsibleModel = new Responsible();
        $this->groupModel = new Group();
        $this->fundingSourceModel = new FundingSource();
    }

    /** null para el rol 1 (ve todo); el id del usuario para los demás (misma regla que Bienes) */
    private function scopeUserId(): ?int
    {
        return (int)Session::get('user_role_id') === 1 ? null : (int)Session::get('user_id');
    }

    private function service(): ReportService
    {
        return new ReportService($this->scopeUserId());
    }

    /**
     * Vista principal del generador de reportes con filtros
     */
    public function index()
    {
        $this->authorize('REPORT_VIEW');
        $db = Database::getConnection();
        $scope = $this->scopeUserId();

        // Años de ingreso de los bienes visibles (rango con índice, sin mezclar con otros usuarios)
        $sql = "SELECT DISTINCT YEAR(entry_date) AS year FROM `assets` WHERE `deleted_at` IS NULL AND entry_date > '0000-00-00'" . ($scope !== null ? ' AND `created_by` = :u' : '') . ' ORDER BY year DESC';
        $stmt = $db->prepare($sql);
        $stmt->execute($scope !== null ? ['u' => $scope] : []);
        $years = $stmt->fetchAll(\PDO::FETCH_COLUMN);

        // Cuentas contables usadas por los bienes visibles (fuente: assets.asset_account; ver INFORME_FASE_6 §16)
        $sql = "SELECT a.asset_account AS code, MAX(a.asset_account_desc) AS name FROM `assets` a WHERE IFNULL(a.asset_account, '') <> ''"
             . ($scope !== null ? ' AND a.created_by = :u' : '') . ' GROUP BY a.asset_account ORDER BY a.asset_account';
        $stmt = $db->prepare($sql);
        $stmt->execute($scope !== null ? ['u' => $scope] : []);
        $accounts = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        $can = fn(string $p) => $this->checkPermission($p);
        $this->render('reports/index', [
            'title' => 'Reportes Patrimoniales Analíticos',
            'offices' => $this->officeModel->all(),
            'locations' => $this->locationModel->all(),
            'responsibles' => $this->responsibleModel->all(),
            'groups' => $this->groupModel->all(),
            'subgroups' => $db->query('SELECT id, group_id, code, description FROM `subgroups` WHERE deleted_at IS NULL ORDER BY description')->fetchAll(\PDO::FETCH_ASSOC),
            'fundingSources' => $this->fundingSourceModel->all(),
            'years' => $years,
            'accounts' => $accounts,
            'campaigns' => $can('INVENTORY_VIEW') ? $db->query('SELECT id, year, title, status FROM `inventory_campaigns` ORDER BY year DESC')->fetchAll(\PDO::FETCH_ASSOC) : [],
            // Lista de usuarios sólo para el rol 1 (los demás sólo ven sus propios bienes y movimientos)
            'users' => $scope === null ? $db->query('SELECT id, full_name FROM `users` WHERE deleted_at IS NULL ORDER BY full_name')->fetchAll(\PDO::FETCH_ASSOC) : [],
            'dischargeReasons' => $db->query('SELECT code, name FROM `discharge_reasons` ORDER BY name')->fetchAll(\PDO::FETCH_ASSOC),
            'movementTypes' => Movement::TYPES,
            'repPerms' => [
                'inventario' => $can('INVENTORY_VIEW'), 'movimientos' => $can('ASSET_VIEW'), 'bajas' => $can('ASSET_VIEW'),
                'csv' => $can('REPORT_EXCEL'), 'pdf' => $can('REPORT_PDF'),
            ],
        ]);
    }

    /**
     * API AJAX: consulta general de bienes (DataTables del lado del servidor) + totales del conjunto filtrado.
     * Se conserva la ruta anterior (/api/reports/buscar). Antes devolvía TODOS los bienes y calculaba en PHP.
     */
    public function ajaxSearch()
    {
        $this->authorize('REPORT_VIEW');
        $this->answer('bienes');
    }

    public function ajaxInventory()
    {
        $this->authorize('REPORT_VIEW');
        $this->authorize('INVENTORY_VIEW');
        $this->answer('inventario');
    }

    public function ajaxMovements()
    {
        $this->authorize('REPORT_VIEW');
        $this->authorize('ASSET_VIEW');
        $this->answer('movimientos');
    }

    public function ajaxDischarges()
    {
        $this->authorize('REPORT_VIEW');
        $this->authorize('ASSET_VIEW');
        $this->answer('bajas');
    }

    /** Respuesta JSON común: página + totales del filtro, o 422 con el motivo si un filtro no es válido */
    private function answer(string $type): void
    {
        $in = $this->request->input();
        $svc = $this->service();
        try {
            [$page, $totals] = match ($type) {
                'bienes' => [$svc->assetsPage($in), $svc->assetsTotals($in)],
                'inventario' => [$svc->inventoryPage($in), $svc->inventoryTotals($in)],
                'movimientos' => [$svc->movementsPage($in), $svc->movementsTotals($in)],
                'bajas' => [$svc->dischargesPage($in), $svc->dischargesTotals($in)],
            };
        } catch (\Throwable $e) {
            error_log("ReportController::{$type}: " . $e->getMessage());
            $this->response->error('No se pudo generar el reporte. Intente nuevamente.', 500);
            return;
        }
        if (isset($page['error']) || isset($totals['error'])) {
            $this->response->error($page['error'] ?? $totals['error'], 422);
            return;
        }
        $this->response->success('Reporte generado', [
            'draw' => (int)($in['draw'] ?? 1),
            'recordsTotal' => $page['recordsTotal'],
            'recordsFiltered' => $page['recordsFiltered'],
            'rows' => $page['rows'],
            'totals' => $totals,
        ]);
    }

    /** GET /reports/csv/{tipo}: mismo conjunto que la pantalla (mismos filtros y orden), fila a fila */
    public function exportCsv(array $params)
    {
        $type = $this->checkType($params, 'REPORT_EXCEL');
        $in = $this->request->query();
        $svc = $this->service();

        // Validar antes de enviar cabeceras de descarga: un filtro inválido se informa, no se exporta "todo"
        $check = match ($type) {
            'bienes' => $svc->assetsTotals($in),
            'inventario' => $svc->inventoryTotals($in),
            'movimientos' => $svc->movementsTotals($in),
            'bajas' => $svc->dischargesTotals($in),
        };
        if (isset($check['error'])) {
            $this->plainError($check['error'], 422);
            return;
        }

        $out = CsvExport::open("reporte_{$type}_" . date('Ymd_His') . '.csv');
        if ($type === 'bienes') {
            // Mismas 52 columnas y orden que el CSV de Bienes + "Estado del registro" al final
            CsvExport::row($out, array_merge(CsvExport::ASSET_HEADER, ['Estado del Registro']));
            foreach ($svc->assetsExport($in) as $a) {
                CsvExport::row($out, array_merge(CsvExport::assetRow($a), [$a['deleted_at'] ? 'Dado de baja' : 'Vigente']));
            }
        } else {
            [$header, $rows] = $this->tabular($type, $svc, $in, null);
            CsvExport::row($out, $header);
            foreach ($rows as $r) {
                CsvExport::row($out, $r);
            }
        }
        fclose($out);
        exit;
    }

    /** GET /reports/pdf/{tipo}: mismo conjunto que la pantalla; hasta ReportService::PDF_MAX_ROWS filas */
    public function exportPdf(array $params)
    {
        $type = $this->checkType($params, 'REPORT_PDF');
        $in = $this->request->query();
        $svc = $this->service();

        $totals = match ($type) {
            'bienes' => $svc->assetsTotals($in),
            'inventario' => $svc->inventoryTotals($in),
            'movimientos' => $svc->movementsTotals($in),
            'bajas' => $svc->dischargesTotals($in),
        };
        if (isset($totals['error'])) {
            $this->plainError($totals['error'], 422);
            return;
        }
        $count = $type === 'inventario' ? $totals['filtered']['total'] : $totals['total'];
        if ($count > ReportService::PDF_MAX_ROWS) {
            $this->plainError("El reporte tiene {$count} registros; el PDF admite hasta " . ReportService::PDF_MAX_ROWS
                . '. Aplique más filtros o use la exportación CSV.', 422);
            return;
        }

        [$header, $rows, $widths, $aligns] = $this->tabular($type, $svc, $in, ReportService::PDF_MAX_ROWS, true);
        // Etiquetas cortas en el PDF para columnas angostas (el CSV conserva las completas)
        $short = ['Registro' => 'Reg.', 'Condición constatada' => 'Cond. constat.', 'Anulaciones' => 'Anul.', 'Fecha verificación' => 'Verificado el',
                  'Fecha baja (sistema)' => 'Baja (sistema)', 'Fecha baja (documento)' => 'Baja (doc.)', 'Condición física' => 'Condición'];
        $header = array_map(fn($h) => $short[$h] ?? $h, $header);
        $columns = array_map(null, $header, $widths, $aligns);
        $info = [];
        $summary = [];
        $money = fn($v) => 'S/ ' . number_format((float)$v, 2);
        switch ($type) {
            case 'bienes':
                $title = 'REPORTE GENERAL DE BIENES PATRIMONIALES';
                $summary = ['Bienes' => $totals['total'], 'Costo histórico' => $money($totals['historical_cost']), 'Valor neto' => $money($totals['net_value']),
                            'Bueno' => $totals['by_condition']['Bueno'], 'Regular' => $totals['by_condition']['Regular'],
                            'Malo' => $totals['by_condition']['Malo'], 'Chatarra' => $totals['by_condition']['Chatarra']];
                break;
            case 'inventario':
                $c = $totals['campaign'];
                $cs = $totals['campaign_stats'];
                $title = 'REPORTE DE INVENTARIO FÍSICO · CAMPAÑA ' . $c['year'];
                $info[] = "Campaña: {$c['title']} ({$c['year']}) · Estado: " . ($c['status'] === 'CLOSED' ? 'Cerrada' : 'En ejecución')
                        . ' · Inicio: ' . AssetPdfService::fmtDate($c['start_date'])
                        . ' · Cierre: ' . (!empty($c['closed_at']) ? date('d/m/Y H:i', strtotime($c['closed_at'])) : '-');
                $info[] = "Totales de la campaña completa: {$cs['total_assets']} bienes · Encontrados {$cs['found_count']} · "
                        . "No encontrados {$cs['missing_count']} · Pendientes {$cs['pending_count']} · Avance {$cs['progress_pct']}%";
                $f = $totals['filtered'];
                $summary = ['Bienes en el reporte' => $f['total'], 'Encontrados' => $f['encontrados'], 'No encontrados' => $f['no_encontrados'], 'Pendientes' => $f['pendientes']];
                break;
            case 'movimientos':
                $title = 'REPORTE DE MOVIMIENTOS PATRIMONIALES';
                $summary = ['Movimientos' => $totals['total']] + $totals['by_type'];
                break;
            default:
                $title = 'REPORTE DE BIENES DADOS DE BAJA';
                $info[] = 'Bien dado de baja = baja registrada en el sistema. No equivale a la condición física "Chatarra".';
                $summary = ['Bienes dados de baja' => $totals['total'], 'Costo histórico' => $money($totals['historical_cost']), 'Valor neto' => $money($totals['net_value'])];
        }
        $info[] = 'Filtros aplicados: ' . ($totals['applied'] ? implode(' · ', array_map(fn($k, $v) => "{$k}: {$v}", array_keys($totals['applied']), $totals['applied'])) : 'ninguno');

        try {
            (new ReportPdfService())->render($title, (string)(Session::get('user_fullname') ?: Session::get('user_name')), $info, $summary,
                $columns, $rows, "reporte_{$type}_" . date('Ymd_His') . '.pdf');
        } catch (\Throwable $e) {
            error_log("ReportController::exportPdf({$type}): " . $e->getMessage());
            $this->plainError('No se pudo generar el PDF. Intente nuevamente o use la exportación CSV.', 500);
            return;
        }
        exit;
    }

    /** Tipo de reporte válido y permisos: REPORT_VIEW + el de la consulta + el de la exportación */
    private function checkType(array $params, string $exportPermission): string
    {
        $type = (string)($params['tipo'] ?? '');
        if (!array_key_exists($type, self::TYPE_PERMISSION)) {
            $this->plainError('El reporte solicitado no existe.', 404);
        }
        $this->authorize('REPORT_VIEW');
        if (self::TYPE_PERMISSION[$type] !== null) {
            $this->authorize(self::TYPE_PERMISSION[$type]);
        }
        $this->authorize($exportPermission);
        return $type;
    }

    /** Error legible para descargas abiertas en otra pestaña (sin rutas, SQL ni trazas) */
    private function plainError(string $message, int $status): void
    {
        http_response_code($status);
        header('Content-Type: text/html; charset=utf-8');
        echo '<!doctype html><html lang="es"><head><meta charset="utf-8"><title>Reporte</title></head><body style="font-family:sans-serif;padding:2rem">'
           . '<h3>No se pudo generar el reporte</h3><p>' . htmlspecialchars($message, ENT_QUOTES, 'UTF-8') . '</p>'
           . '<p><a href="' . htmlspecialchars(BASE_URL . '/reports', ENT_QUOTES, 'UTF-8') . '">Volver a Reportes</a></p></body></html>';
        exit;
    }

    /**
     * Columnas tabulares (CSV de inventario/movimientos/bajas y todos los PDF). Devuelve [encabezados, filas, anchos, alineaciones].
     * Las filas salen del mismo método del servicio que la pantalla (mismos filtros y orden).
     */
    private function tabular(string $type, ReportService $svc, array $in, ?int $max, bool $forPdf = false): array
    {
        $d = [CsvExport::class, 'date'];
        $dt = [CsvExport::class, 'dateTime'];
        $num = fn($v) => $v === null || $v === '' ? '' : ($forPdf ? number_format((float)$v, 2) : $v);
        switch ($type) {
            case 'bienes':
                $header = ['Código', 'Denominación', 'Grupo', 'Oficina', 'Responsable', 'Ubicación', 'Cuenta', 'Condición', 'Ingreso', 'Adquisición', 'Costo hist.', 'Valor neto', 'Registro'];
                $widths = [20, 50, 24, 24, 30, 24, 20, 14, 15, 16, 16, 15, 9];
                $aligns = ['L', 'L', 'L', 'L', 'L', 'L', 'L', 'C', 'C', 'C', 'R', 'R', 'C'];
                $rows = (function () use ($svc, $in, $max, $d, $num) {
                    foreach ($svc->assetsAll($in, $max ?? PHP_INT_MAX - 1) as $a) {
                        yield [$a['custom_code'], $a['type'], $a['group_name'], $a['office_name'], $a['responsible_name'], $a['location_name'],
                               $a['asset_account'], $a['asset_status'], $d($a['entry_date']), $d($a['acquisition_date']),
                               $num($a['historical_cost']), $num($a['net_value']), $a['deleted_at'] ? 'Baja' : 'Vig.'];
                    }
                })();
                break;
            case 'inventario':
                $header = ['Código', 'Denominación', 'Oficina', 'Responsable', 'Ubicación', 'Resultado', 'Condición constatada', 'Verificado por', 'Fecha verificación', 'Anulaciones', 'Observaciones'];
                $widths = [20, 48, 24, 30, 22, 18, 20, 26, 22, 12, 35];
                $aligns = ['L', 'L', 'L', 'L', 'L', 'C', 'C', 'L', 'C', 'C', 'L'];
                $rows = (function () use ($svc, $in, $max, $dt) {
                    foreach ($svc->inventoryAll($in, $max) as $r) {
                        yield [$r['custom_code'], $r['type'], $r['office_name'], $r['responsible_name'], $r['location_name'], $r['result'],
                               $r['verified_status'] ?? '', $r['verified_by_name'] ?? '', $dt($r['verified_at']), (string)$r['annulled_count'], $r['observations'] ?? ''];
                    }
                })();
                break;
            case 'movimientos':
                $header = ['Fecha', 'Tipo', 'Origen', 'Código', 'Denominación', 'Responsable (antes → después)', 'Oficina / Local (antes → después)', 'Condición', 'Motivo / Documento', 'Usuario'];
                $widths = [22, 22, 20, 20, 36, 40, 44, 16, 33, 24];
                $aligns = ['C', 'L', 'C', 'L', 'L', 'L', 'L', 'C', 'L', 'L'];
                $rows = (function () use ($svc, $in, $max, $dt) {
                    foreach ($svc->movementsAll($in, $max) as $m) {
                        $arrow = fn($a, $b) => trim((string)$a) === '' && trim((string)$b) === '' ? '' : (trim((string)$a) ?: '-') . ' → ' . (trim((string)$b) ?: '-');
                        yield [$dt($m['created_at']) ?: CsvExport::date($m['movement_date']), $m['movement_type'],
                               $m['source'] === null ? 'No registrado' : ($m['source'] === 'INVENTARIO' ? 'Inventario ' . $m['campaign_year'] : 'Administrativo'),
                               $m['custom_code'], $m['type'], $arrow($m['origin_responsible_name'], $m['target_responsible_name']),
                               $arrow(trim($m['origin_office_name'] . ' / ' . $m['origin_location_name'], ' /'), trim($m['target_office_name'] . ' / ' . $m['target_location_name'], ' /')),
                               $arrow($m['status_before'], $m['status_after']),
                               trim(($m['reason'] ?? $m['observations'] ?? '') . ($m['document_reference'] ? ' · Doc.: ' . $m['document_reference'] : '')),
                               $m['user_name'] ?? ''];
                    }
                })();
                break;
            default:
                $header = ['Código', 'Denominación', 'Fecha baja (sistema)', 'Fecha baja (documento)', 'Causal', 'Motivo / Documento', 'Responsable', 'Oficina', 'Ubicación', 'Condición física', 'Costo hist.', 'Usuario'];
                $widths = [20, 44, 22, 20, 26, 34, 28, 22, 18, 15, 16, 12 + 0];
                $widths[11] = 277 - array_sum(array_slice($widths, 0, 11));
                $aligns = ['L', 'L', 'C', 'C', 'L', 'L', 'L', 'L', 'L', 'C', 'R', 'L'];
                $rows = (function () use ($svc, $in, $max, $d, $dt, $num) {
                    foreach ($svc->dischargesAll($in, $max) as $b) {
                        $reason = trim(($b['discharge_reason'] ?? '') . ($b['discharge_reason_name'] && $b['discharge_reason_name'] !== $b['discharge_reason'] ? ' - ' . $b['discharge_reason_name'] : ''));
                        $doc = trim(($b['movement_reason'] ?? '') . (($b['movement_document'] ?: $b['discharge_document']) ? ' · Doc.: ' . ($b['movement_document'] ?: $b['discharge_document']) : ''));
                        yield [$b['custom_code'], $b['type'], $dt($b['deleted_at']), $d($b['discharge_date']), $reason, $doc, $b['responsible_name'],
                               $b['office_name'], $b['location_name'], $b['asset_status'], $num($b['historical_cost']), $b['user_name'] ?? ''];
                    }
                })();
        }
        return [$header, $rows, $widths, $aligns];
    }
}
