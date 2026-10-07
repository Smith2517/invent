<?php

namespace App\Services;

/**
 * Fase 6 · Utilidades CSV comunes (antes, privadas de AssetController::export):
 * UTF-8 con BOM, separador ';', neutralización de fórmulas (§4.16) y fechas d/m/Y seguras (Fase 3).
 * La fila de bien conserva EXACTAMENTE las 52 columnas y su orden del CSV de Bienes (compatibilidad).
 */
class CsvExport
{
    /** Encabezados del CSV de bienes (48 originales + 4 agregadas al final en la Fase 3) */
    public const ASSET_HEADER = [
        'Código Patrimonial', 'Código Anterior', 'Correlativo', 'Tipo de Activo',
        'Grupo', 'Subgrupo', 'Marca', 'Modelo', 'Número de Serie',
        'Estado de Conservación', 'Responsable Custodio', 'Área / Oficina',
        'Localidad / Sede', 'Fuente de Financiamiento', 'Fecha de Ingreso',
        'Centro Costo Código', 'Centro Costo Desc', 'Cuenta Activo', 'Cuenta Desc',
        'Clase Contable', 'Costo Histórico', 'Mejoras/Ajustes', 'Valor Libros', 'Valor Residual',
        'Cta Dep. 39', 'Cta Dep. 68', '% Depreciación', 'Dep. Acumulada Previa', 'Última Fecha Dep.',
        'Dep. Ejercicio', 'Valor Neto', 'C.C. Depreciación', 'Clase SUNASS', 'Desc. SUNASS',
        'Tipo Servicio', 'Modalidad Origen', 'Tipo Regulatorio', 'SNT', 'Tipo Ingreso',
        'Doc Ingreso', 'Nro Doc Ingreso', 'Fecha Baja', 'Motivo Baja', 'Doc Baja', 'Asegurado',
        'Revaluado', 'En Curso', 'Excluido ABC',
        'Fecha Adquisición', 'Fecha Entrega', 'Vida Útil (años)', 'Obs. Baja',
    ];

    /** Envía las cabeceras de descarga y el BOM; devuelve el flujo de salida */
    public static function open(string $fileName)
    {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9_.-]/', '_', $fileName) . '"');
        header('Cache-Control: no-store');
        $out = fopen('php://output', 'w');
        fputs($out, "\xEF\xBB\xBF");   // BOM UTF-8 para Excel
        return $out;
    }

    /** Escribe una fila neutralizando fórmulas */
    public static function row($out, array $values): void
    {
        fputcsv($out, array_map([self::class, 'safe'], $values), ';');
    }

    /**
     * §4.16: neutralizar fórmulas en celdas CSV (=, +, -, @, tabulador, retorno) anteponiendo un apóstrofo.
     * Los valores numéricos (p.ej. importes negativos) se dejan intactos para que Excel los trate como números.
     */
    public static function safe($value)
    {
        if (!is_string($value) || $value === '' || is_numeric($value)) {
            return $value;
        }
        return in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'" . $value : $value;
    }

    /** Fecha d/m/Y; vacía, 0000-00-00 o no válida → '' (Fase 3) */
    public static function date(?string $date): string
    {
        if ($date === null || $date === '' || strncmp($date, '0000-00-00', 10) === 0) {
            return '';
        }
        $d = \DateTime::createFromFormat('!Y-m-d', substr($date, 0, 10));
        return ($d && $d->format('Y-m-d') === substr($date, 0, 10)) ? $d->format('d/m/Y') : '';   // 2026-02-30 no se desborda
    }

    /** Fecha y hora d/m/Y H:i (para datetime/timestamp) */
    public static function dateTime(?string $dt): string
    {
        $d = self::date($dt);
        return ($d !== '' && strlen((string)$dt) >= 16) ? $d . ' ' . substr($dt, 11, 5) : $d;
    }

    /** Fila del CSV de bienes (mismas 52 columnas y orden que el CSV de Bienes) */
    public static function assetRow(array $a): array
    {
        return [
            $a['custom_code'], $a['previous_code'] ?? '', $a['correlative'] ?? '', $a['type'],
            $a['group_name'] ?? '', $a['subgroup_name'] ?? '', $a['brand'] ?? 'S/M', $a['model'] ?? 'S/M', $a['serial_number'] ?? 'S/N',
            $a['asset_status'], $a['responsible_name'], $a['office_name'], $a['location_name'], $a['funding_name'],
            self::date($a['entry_date'] ?? null),
            $a['cost_center_code'] ?? '', $a['cost_center_desc'] ?? '', $a['asset_account'] ?? '', $a['asset_account_desc'] ?? '',
            $a['accounting_class'] ?? '', $a['historical_cost'] ?? '0.00', $a['improvements'] ?? '0.00', $a['book_value'] ?? '0.00',
            $a['residual_value'] ?? '0.00', $a['depreciation_account_39'] ?? '', $a['depreciation_account_68'] ?? '',
            $a['depreciation_percentage'] ?? '0.00', $a['accumulated_depreciation_prior'] ?? '0.00',
            self::date($a['last_depreciation_date'] ?? null), $a['current_depreciation'] ?? '0.00', $a['net_value'] ?? '0.00',
            $a['depreciation_cost_center'] ?? '', $a['sunass_class'] ?? '', $a['sunass_class_desc'] ?? '', $a['service_type'] ?? '',
            $a['origin_modality'] ?? '', $a['regulatory_type'] ?? '', $a['snt_type_code'] ?? '', $a['entry_type'] ?? '',
            $a['entry_document'] ?? '', $a['entry_document_number'] ?? '', self::date($a['discharge_date'] ?? null),
            $a['discharge_reason'] ?? '', $a['discharge_document'] ?? '',
            $a['is_insured'] ? 'Sí' : 'No', $a['is_revalued'] ? 'Sí' : 'No', $a['is_in_progress'] ? 'Sí' : 'No', $a['is_excluded_abc'] ? 'Sí' : 'No',
            self::date($a['acquisition_date'] ?? null), self::date($a['delivery_date'] ?? null), $a['useful_life'] ?? '',
            $a['discharge_observations'] ?? '',
        ];
    }
}
