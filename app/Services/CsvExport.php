<?php

namespace App\Services;

/**
 * Fase 6 · Utilidades CSV comunes (antes, privadas de AssetController::export):
 * UTF-8 con BOM, separador ';', neutralización de fórmulas (§4.16) y fechas d/m/Y seguras (Fase 3).
 * Fase 8: la fila de bien tiene las columnas operativas (ASSET_HEADER), comunes al CSV de Bienes y al de Reportes.
 */
class CsvExport
{
    /**
     * Fase 8 · Encabezados del CSV de bienes: columnas OPERATIVAS (antes, 52 columnas con datos contables de AVALON:
     * costos, depreciación, cuentas, SUNASS, grupo, subgrupo, fuente…). Cambio de formato documentado en INFORME_FASE_8.
     */
    public const ASSET_HEADER = [
        'Código Patrimonial', 'Nombre del Bien', 'Categoría', 'Marca', 'Modelo', 'Número de Serie', 'Características',
        'Oficina', 'Ubicación', 'Código del Responsable', 'Responsable', 'Estado Operativo', 'Condición',
        'Fecha de Ingreso', 'Fecha de Baja', 'Motivo de Baja', 'Documento de Baja', 'Fecha de Archivamiento',
        'Motivo de Archivamiento', 'Fotografía', 'QR', 'Observaciones',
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

    /** Fila del CSV de bienes (columnas de ASSET_HEADER). Fecha de baja: la del documento o, si falta, la del registro. */
    public static function assetRow(array $a): array
    {
        $status = (string)($a['operational_status'] ?? '');
        $discharged = $status === 'DADO_DE_BAJA';
        $reason = trim(($a['discharge_reason'] ?? '') . (!empty($a['discharge_reason_name']) ? ' - ' . $a['discharge_reason_name'] : ''), ' -');
        return [
            $a['custom_code'], $a['type'], $a['category_name'] ?? 'SIN CATEGORÍA', $a['brand'] ?? '', $a['model'] ?? '',
            $a['serial_number'] ?? '', $a['characteristics'] ?? '',
            $a['office_name'] ?? '', $a['location_name'] ?? '', $a['responsible_code'] ?? '', trim((string)($a['responsible_name'] ?? '')),
            \App\Models\Asset::STATUS_LABELS[$status] ?? $status, $a['asset_status'] ?? '',
            self::date($a['entry_date'] ?? null),
            $discharged ? (self::date($a['discharge_date'] ?? null) ?: self::date($a['discharged_at'] ?? null)) : '',
            $discharged ? $reason : '', $discharged ? ($a['discharge_document'] ?? '') : '',
            $status === 'ARCHIVADO' ? self::dateTime($a['archived_at'] ?? null) : '',
            $status === 'ARCHIVADO' ? ($a['archive_reason_name'] ?? '') : '',
            !empty($a['main_photo']) ? 'Sí' : 'No', !empty($a['qr_code']) ? 'Sí' : 'No',
            $a['observations'] ?? '',
        ];
    }
}
