<?php

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Core\Session;
use App\Models\Office;
use App\Models\Location;
use App\Models\Responsible;
use App\Models\Asset;
use App\Models\Movement;
use App\Services\AssetPdfService;
use App\Services\CsvExport;
use App\Services\ReportPdfService;
use App\Services\ReportService;
use App\Services\XlsxExport;

/**
 * Reportes y consultas patrimoniales (Fase 6: se fortalece el módulo existente, no se crea uno paralelo).
 *
 * Cuatro consultas de sólo lectura sobre App\Services\ReportService: bienes (general, por oficina, responsable,
 * ubicación, cuenta…), inventario de UNA campaña, movimientos y bajas. Pantalla (paginada en servidor), CSV y PDF
 * usan la misma consulta y los mismos filtros, por lo que muestran el mismo conjunto.
 *
 * Permisos (existentes): REPORT_VIEW para la sección; además INVENTORY_VIEW (inventario) o ASSET_VIEW
 * (movimientos y bajas); REPORT_EXCEL para el CSV y REPORT_PDF para el PDF. Fase 8: visibilidad institucional y
 * modelo operativo (sin costos, depreciación, grupos, subgrupos, fuentes ni cuentas: datos de AVALON).
 */
class ReportController extends Controller
{
    private Office $officeModel;
    private Location $locationModel;
    private Responsible $responsibleModel;

    /** Permiso adicional (además de REPORT_VIEW) de cada consulta */
    private const TYPE_PERMISSION = ['bienes' => null, 'inventario' => 'INVENTORY_VIEW', 'movimientos' => 'ASSET_VIEW', 'bajas' => 'ASSET_VIEW'];

    public function __construct($request, $response)
    {
        parent::__construct($request, $response);
        $this->officeModel = new Office();
        $this->locationModel = new Location();
        $this->responsibleModel = new Responsible();
    }

    private function service(): ReportService
    {
        return new ReportService();
    }

    /**
     * Vista principal del generador de reportes con filtros
     */
    public function index()
    {
        $this->authorize('REPORT_VIEW');
        $db = Database::getConnection();

        // Años de ingreso del padrón (todos los estados: el filtro de estado operativo se elige aparte)
        $years = $db->query("SELECT DISTINCT YEAR(entry_date) AS year FROM `assets` WHERE entry_date > '0000-00-00' ORDER BY year DESC")->fetchAll(\PDO::FETCH_COLUMN);

        $can = fn(string $p) => $this->checkPermission($p);
        $this->render('reports/index', [
            'title' => 'Reportes Patrimoniales',
            'offices' => $this->officeModel->all(),
            'locations' => $this->locationModel->all(),
            'responsibles' => $this->responsibleModel->all(),
            'categories' => $db->query('SELECT id, name FROM `asset_categories` WHERE deleted_at IS NULL ORDER BY name')->fetchAll(\PDO::FETCH_ASSOC),
            'statusLabels' => Asset::STATUS_LABELS,
            'years' => $years,
            'campaigns' => $can('INVENTORY_VIEW') ? $db->query('SELECT id, year, title, status FROM `inventory_campaigns` ORDER BY year DESC')->fetchAll(\PDO::FETCH_ASSOC) : [],
            'users' => $db->query('SELECT id, full_name FROM `users` WHERE deleted_at IS NULL ORDER BY full_name')->fetchAll(\PDO::FETCH_ASSOC),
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
            // Fase 8: mismas columnas operativas que el CSV de Bienes (incluyen el estado operativo)
            CsvExport::row($out, CsvExport::ASSET_HEADER);
            foreach ($svc->assetsExport($in) as $a) {
                CsvExport::row($out, CsvExport::assetRow($a));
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
                . '. Aplique más filtros o use la exportación a Excel (sin límite).', 422);
            return;
        }

        [$header, $rows, $widths, $aligns] = $this->tabular($type, $svc, $in, ReportService::PDF_MAX_ROWS, true);
        // Etiquetas cortas en el PDF para columnas angostas (el CSV conserva las completas)
        $short = ['Registro' => 'Reg.', 'Condición constatada' => 'Cond. constat.', 'Anulaciones' => 'Anul.', 'Fecha verificación' => 'Verificado el',
                  'Fecha baja (sistema)' => 'Baja (sistema)', 'Fecha baja (documento)' => 'Baja (doc.)', 'Condición física' => 'Condición',
                  'Estado operativo' => 'Estado', 'Fecha baja / archivo' => 'Baja/Archivo'];
        $header = array_map(fn($h) => $short[$h] ?? $h, $header);
        $columns = array_map(null, $header, $widths, $aligns);
        [$title, $info, $summary] = $this->describe($type, $totals);

        try {
            (new ReportPdfService())->render($title, $this->userName(), $info, $summary,
                $columns, $rows, "reporte_{$type}_" . date('Ymd_His') . '.pdf');
        } catch (\Throwable $e) {
            error_log("ReportController::exportPdf({$type}): " . $e->getMessage());
            $this->plainError('No se pudo generar el PDF. Intente nuevamente o use la exportación a Excel.', 500);
            return;
        }
        exit;
    }

    /**
     * GET /reports/excel/{tipo} (2026-11-11): Excel .xlsx con formato; mismo conjunto, filtros y orden que la pantalla
     * y el PDF, sin el límite de filas del PDF. Hoja «Reporte» (tabla) y hoja «Resumen» (indicadores del filtro).
     */
    public function exportExcel(array $params)
    {
        $type = $this->checkType($params, 'REPORT_EXCEL');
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
        [$title, $info, $summary] = $this->describe($type, $totals);
        if ($type === 'bienes') {
            // Todas las columnas operativas del bien (las mismas del antiguo CSV)
            $header = CsvExport::ASSET_HEADER;
            $rows = (function () use ($svc, $in) {
                foreach ($svc->assetsExport($in) as $a) {
                    yield CsvExport::assetRow($a);
                }
            })();
            $types = [];
        } else {
            [$header, $rows] = $this->tabular($type, $svc, $in, null);
            $types = $type === 'inventario' ? [9 => 'int'] : [];
        }
        $heading = array_merge(['EPS RIOJA S.A. - OFICINA DE ADMINISTRACIÓN Y FINANZAS - CONTROL PATRIMONIAL', $title,
            'Generado: ' . date('d/m/Y H:i') . ' · Por: ' . $this->userName()], $info);
        try {
            $x = new XlsxExport();
            $x->addSheet('Reporte', $heading, $header, $rows, $types);
            $x->addSheet('Resumen', array_slice($heading, 0, 3), ['Indicador', 'Cantidad'],
                array_map(fn($k, $v) => [$k, $v], array_keys($summary), array_values($summary)), [0 => 'text', 1 => 'int'], false);
            $x->send("reporte_{$type}_" . date('Ymd_His') . '.xlsx');
        } catch (\Throwable $e) {
            error_log("ReportController::exportExcel({$type}): " . $e->getMessage());
            $this->plainError('No se pudo generar el Excel. Intente nuevamente.', 500);
            return;
        }
        exit;
    }

    private function userName(): string
    {
        return (string)(Session::get('user_fullname') ?: Session::get('user_name'));
    }

    /** Título, líneas de contexto y resumen de un reporte (comunes al PDF y al Excel) */
    private function describe(string $type, array $totals): array
    {
        $info = [];
        $summary = [];
        switch ($type) {
            case 'bienes':
                $title = 'REPORTE GENERAL DE BIENES PATRIMONIALES';
                $summary = ['Bienes' => $totals['total'], 'Activos' => $totals['by_operational']['ACTIVO'], 'Archivados' => $totals['by_operational']['ARCHIVADO'],
                            'Dados de baja' => $totals['by_operational']['DADO_DE_BAJA']] + $totals['by_condition']   // Fase 9: todas las condiciones
                          + ['Con foto' => $totals['con_foto'], 'Con QR' => $totals['con_qr'], 'Sin oficina' => $totals['sin_oficina'],
                             'Sin ubicación' => $totals['sin_ubicacion'], 'Sin responsable' => $totals['sin_responsable']];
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
                $info[] = 'Bien dado de baja = estado operativo DADO DE BAJA registrado en el sistema. No equivale a la condición física "Chatarra".';
                $summary = ['Bienes dados de baja' => $totals['total'], 'Sin movimiento de baja (históricos)' => $totals['sin_movimiento']];
        }
        $info[] = 'Filtros aplicados: ' . ($totals['applied'] ? implode(' · ', array_map(fn($k, $v) => "{$k}: {$v}", array_keys($totals['applied']), $totals['applied'])) : 'ninguno');
        return [$title, $info, $summary];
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
        switch ($type) {
            case 'bienes':
                $header = ['Código', 'Nombre del bien', 'Categoría', 'Marca / Modelo', 'Serie', 'Oficina', 'Ubicación', 'Responsable', 'Estado operativo', 'Condición', 'Ingreso', 'Fecha baja / archivo', 'Motivo', 'Foto'];
                $widths = [20, 42, 22, 26, 18, 22, 20, 28, 16, 14, 14, 16, 0, 8];
                $widths[12] = 277 - array_sum($widths);
                $aligns = ['L', 'L', 'L', 'L', 'L', 'L', 'L', 'L', 'C', 'C', 'C', 'C', 'L', 'C'];
                $rows = (function () use ($svc, $in, $max, $d) {
                    foreach ($svc->assetsAll($in, $max ?? PHP_INT_MAX - 1) as $a) {
                        $st = $a['operational_status'];
                        [$when, $why] = match ($st) {
                            'DADO_DE_BAJA' => [$d($a['discharge_date']) ?: $d($a['discharged_at']), trim(($a['discharge_reason'] ?? '') . ($a['discharge_reason_name'] ? ' - ' . $a['discharge_reason_name'] : ''), ' -')],
                            'ARCHIVADO' => [$d($a['archived_at']), (string)($a['archive_reason_name'] ?? '')],
                            default => ['', ''],
                        };
                        yield [$a['custom_code'], $a['type'], $a['category_name'] ?? 'SIN CATEGORÍA', trim(($a['brand'] ?? '') . ' / ' . ($a['model'] ?? ''), ' /'),
                               $a['serial_number'] ?? '', $a['office_name'], $a['location_name'], $a['responsible_name'],
                               Asset::STATUS_LABELS[$st] ?? $st, $a['asset_status'], $d($a['entry_date']), $when, $why, !empty($a['main_photo']) ? 'Sí' : 'No'];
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
                $header = ['Código', 'Nombre del bien', 'Fecha baja (sistema)', 'Fecha baja (documento)', 'Motivo', 'Documento / Observación', 'Responsable', 'Oficina', 'Ubicación', 'Condición física', 'Usuario'];
                $widths = [20, 46, 22, 20, 30, 40, 30, 24, 20, 15, 0];
                $widths[10] = 277 - array_sum($widths);
                $aligns = ['L', 'L', 'C', 'C', 'L', 'L', 'L', 'L', 'L', 'C', 'L'];
                $rows = (function () use ($svc, $in, $max, $d, $dt) {
                    foreach ($svc->dischargesAll($in, $max) as $b) {
                        $reason = trim(($b['discharge_reason'] ?? '') . ($b['discharge_reason_name'] && $b['discharge_reason_name'] !== $b['discharge_reason'] ? ' - ' . $b['discharge_reason_name'] : ''));
                        $document = $b['discharge_document'] ?: $b['movement_document'];
                        $doc = trim(($document ? 'Doc.: ' . $document : '') . ($b['discharge_observations'] ? ' · ' . $b['discharge_observations'] : ''), ' ·');
                        yield [$b['custom_code'], $b['type'], $dt($b['discharged_at']), $d($b['discharge_date']), $reason, $doc, $b['responsible_name'],
                               $b['office_name'], $b['location_name'], $b['asset_status'], $b['user_name'] ?? ''];
                    }
                })();
        }
        return [$header, $rows, $widths, $aligns];
    }
}
