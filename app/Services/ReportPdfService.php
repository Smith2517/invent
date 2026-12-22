<?php

namespace App\Services;

/**
 * Fase 6 · PDF tabular de reportes (A4 horizontal).
 *
 * Extiende AssetPdfService para REUTILIZAR (sin duplicar) lo ya probado en la ficha: conversión de texto a la
 * codificación de FPDF (c), celdas que reducen la fuente o recortan con "..." en vez de solaparse (Cell), partición
 * de textos en líneas (wrapText), imágenes seguras (safeImage) y fechas seguras (fmtDate).
 *
 * 2026-11-11 · Mejoras de presentación:
 *  - Las celdas largas se muestran en VARIAS líneas (hasta 3) en vez de cortarse en una; el alto de la fila se ajusta.
 *  - Columna «N°» (numeración correlativa).
 *  - Resumen del filtro en recuadros (indicador + cantidad) en lugar de una sola línea que se cortaba.
 *  - Contexto (campaña, filtros) en párrafos que se ajustan al ancho.
 *  - Encabezado de tabla en azul institucional, repetido en cada página; filas alternas.
 *  - Total de registros y bloque de firmas (Elaborado / Revisado / V° B°) al final.
 *  - "Pág. X de N" al pie.
 */
class ReportPdfService extends AssetPdfService
{
    private const LEFT = 10.0;
    private const WIDTH = 277.0;
    private const LINE_H = 3.4;      // alto de línea dentro de una fila
    private const MAX_LINES = 3;     // líneas por celda; si no alcanza, la última se recorta con "..."
    private const NUM_W = 8.0;       // columna N°

    private string $reportTitle = '';
    private string $generatedBy = '';
    /** @var array<int, array{0:string,1:float,2:string}> [título, ancho mm, alineación] */
    private array $columns = [];
    private bool $inTable = false;

    public function __construct()
    {
        parent::__construct('L', 'mm', 'A4');
    }

    public function Header()
    {
        $this->logoPath = PUBLIC_DIR . '/assets/logo.png';
        $this->safeImage($this->logoPath, 10, 7, 18, 11);
        $this->SetXY(31, 7);
        $this->SetFont('Arial', 'B', 10);
        $this->SetTextColor(15, 23, 42);
        $this->Cell(150, 5, $this->c('EPS RIOJA S.A.'), 0, 2, 'L');
        $this->SetFont('Arial', '', 7);
        $this->SetTextColor(100, 116, 139);
        $this->Cell(150, 3.5, $this->c('OFICINA DE ADMINISTRACIÓN Y FINANZAS - CONTROL PATRIMONIAL'), 0, 2, 'L');
        $this->SetFont('Arial', 'B', 9.5);
        $this->SetTextColor(30, 58, 138);
        $this->Cell(160, 5, $this->c($this->reportTitle), 0, 0, 'L');
        $this->SetXY(187, 8);
        $this->SetFont('Arial', '', 7);
        $this->SetTextColor(71, 85, 105);
        $this->Cell(100, 3.5, $this->c('Generado: ' . $this->printDate), 0, 2, 'R');
        $this->Cell(100, 3.5, $this->c('Por: ' . $this->generatedBy), 0, 2, 'R');
        $this->SetDrawColor(30, 58, 138);
        $this->SetLineWidth(0.5);
        $this->Line(self::LEFT, 20.5, self::LEFT + self::WIDTH, 20.5);
        $this->SetLineWidth(0.2);
        $this->SetY(23);
        if ($this->inTable) {
            $this->tableHeader();
        }
    }

    public function Footer()
    {
        $this->SetY(-10);
        $this->SetDrawColor(203, 213, 225);
        $this->Line(self::LEFT, $this->GetY() - 1, self::LEFT + self::WIDTH, $this->GetY() - 1);
        $this->SetFont('Arial', 'I', 7);
        $this->SetTextColor(100, 116, 139);
        $this->Cell(200, 4, $this->c('EPS RIOJA S.A. - Sistema de Control Patrimonial INVENT | Reporte de sólo consulta'), 0, 0, 'L');
        $this->Cell(77, 4, $this->c('Pág. ' . $this->PageNo() . ' de {nb}'), 0, 0, 'R');
    }

    private function tableHeader(): void
    {
        $this->SetFont('Arial', 'B', 7);
        $this->SetFillColor(30, 58, 138);
        $this->SetTextColor(255, 255, 255);
        $this->SetDrawColor(203, 213, 225);
        // Encabezados de hasta 2 líneas
        $lines = [];
        foreach ($this->columns as $i => [$label, $w]) {
            $lines[$i] = $this->wrapText($this->c($label), $w - 2 * $this->cMargin);
        }
        $n = min(2, max(array_map('count', $lines)));
        $h = max(6.5, $n * 3.4 + 1.5);
        $y = $this->GetY();
        $x = self::LEFT;
        foreach ($this->columns as $i => [, $w]) {
            $this->Rect($x, $y, $w, $h, 'DF');
            $ls = array_slice($lines[$i], 0, 2);
            $top = $y + ($h - count($ls) * 3.4) / 2;
            foreach ($ls as $k => $line) {
                $this->SetXY($x, $top + $k * 3.4);
                $this->Cell($w, 3.4, $line, 0, 0, 'C');
            }
            $x += $w;
        }
        $this->SetXY(self::LEFT, $y + $h);
        $this->SetTextColor(15, 23, 42);
    }

    /**
     * Genera el PDF y lo envía al navegador.
     * @param string   $title     título del reporte
     * @param string[] $infoLines líneas de contexto (campaña, período, filtros aplicados)
     * @param array    $summary   ['Etiqueta' => 'valor'] resumen del conjunto filtrado
     * @param array    $columns   [[título, ancho mm, 'L'|'C'|'R'], ...] (suma ≤ 277 mm; se agrega la columna N°)
     * @param iterable $rows      filas: arrays de textos en el orden de $columns
     */
    public function render(string $title, string $generatedBy, array $infoLines, array $summary, array $columns, iterable $rows, string $fileName): void
    {
        $this->reportTitle = $title;
        $this->generatedBy = $generatedBy;
        $this->printDate = date('d/m/Y H:i');
        // Columna N° al inicio: las demás se reducen en proporción para seguir ocupando el ancho útil
        $sum = array_sum(array_column($columns, 1));
        $scale = $sum > 0 ? (self::WIDTH - self::NUM_W) / $sum : 1;
        $this->columns = array_merge([['N°', self::NUM_W, 'C']], array_map(fn($c) => [$c[0], $c[1] * $scale, $c[2]], $columns));
        $this->AliasNbPages();
        $this->SetMargins(self::LEFT, 10, 10);
        $this->SetAutoPageBreak(false);
        $this->AddPage();

        // Contexto: párrafos ajustados al ancho
        $this->SetFont('Arial', '', 7.5);
        $this->SetTextColor(30, 41, 59);
        foreach ($infoLines as $line) {
            $this->SetX(self::LEFT);
            $this->MultiCell(self::WIDTH, 3.8, $this->c($line), 0, 'L');
        }
        if ($summary) {
            $this->Ln(1.5);
            $this->summaryBoxes($summary);
        }
        $this->Ln(2.5);
        $this->inTable = true;
        $this->tableHeader();

        $n = 0;
        $limit = $this->GetPageHeight() - 13;
        foreach ($rows as $row) {
            $cells = [$this->c((string)($n + 1))];
            foreach ($columns as $i => $_) {
                $cells[] = $this->c((string)($row[$i] ?? ''));
            }
            $this->SetFont('Arial', '', 6.8);
            $lines = [];
            $max = 1;
            foreach ($this->columns as $i => [, $w]) {
                $ls = $cells[$i] === '' ? [''] : $this->wrapText($cells[$i], $w - 2 * $this->cMargin);
                if (count($ls) > self::MAX_LINES) {
                    $ls = array_merge(array_slice($ls, 0, self::MAX_LINES - 1), [implode(' ', array_slice($ls, self::MAX_LINES - 1))]);
                }
                $lines[$i] = $ls;
                $max = max($max, count($ls));
            }
            $h = $max * self::LINE_H + 1.4;
            if ($this->GetY() + $h > $limit) {
                $this->AddPage();   // Header() repite el encabezado de la tabla
            }
            $this->SetFont('Arial', '', 6.8);
            $this->SetTextColor(15, 23, 42);
            $this->SetDrawColor(226, 232, 240);
            $this->SetFillColor(241, 245, 249);
            $y = $this->GetY();
            $x = self::LEFT;
            $fill = $n % 2 === 1;
            foreach ($this->columns as $i => [, $w, $align]) {
                $this->Rect($x, $y, $w, $h, $fill ? 'DF' : 'D');
                $top = $y + ($h - count($lines[$i]) * self::LINE_H) / 2;
                foreach ($lines[$i] as $k => $line) {
                    $this->SetXY($x, $top + $k * self::LINE_H);
                    $this->Cell($w, self::LINE_H, $line, 0, 0, $align);   // Cell() recorta la última línea si hiciera falta
                }
                $x += $w;
            }
            $this->SetXY(self::LEFT, $y + $h);
            $n++;
        }
        $this->inTable = false;
        if ($n === 0) {
            $this->SetX(self::LEFT);
            $this->SetFont('Arial', 'I', 8);
            $this->SetDrawColor(203, 213, 225);
            $this->Cell(self::WIDTH, 8, $this->c('Sin resultados para los filtros aplicados.'), 1, 1, 'C');
        } else {
            $this->Ln(1.5);
            $this->SetX(self::LEFT);
            $this->SetFont('Arial', 'B', 7.5);
            $this->Cell(self::WIDTH, 4.5, $this->c("Total de registros: {$n}"), 0, 1, 'R');
        }
        $this->signatures();
        $this->Output('I', preg_replace('/[^A-Za-z0-9_.-]/', '_', $fileName));
    }

    /** Resumen en recuadros: hasta 8 por fila, del ancho útil */
    private function summaryBoxes(array $summary): void
    {
        $perRow = min(8, max(1, count($summary)));
        $gap = 2.0;
        $w = (self::WIDTH - ($perRow - 1) * $gap) / $perRow;
        $h = 10.5;
        $i = 0;
        foreach ($summary as $label => $value) {
            if ($i > 0 && $i % $perRow === 0) {
                $this->SetY($this->GetY() + $h + $gap);
            }
            $x = self::LEFT + ($i % $perRow) * ($w + $gap);
            $y = $this->GetY();
            $this->SetDrawColor(203, 213, 225);
            $this->SetFillColor(248, 250, 252);
            $this->Rect($x, $y, $w, $h, 'DF');
            $this->SetFillColor(30, 58, 138);
            $this->Rect($x, $y, 1.2, $h, 'F');
            $this->SetXY($x + 2, $y + 1.2);
            $this->SetFont('Arial', 'B', 10);
            $this->SetTextColor(30, 58, 138);
            $this->Cell($w - 3, 4.5, $this->c(is_numeric($value) ? number_format((float)$value, 0, ',', '.') : (string)$value), 0, 2, 'L');
            $this->SetFont('Arial', '', 6.5);
            $this->SetTextColor(71, 85, 105);
            $this->Cell($w - 3, 3.5, $this->c((string)$label), 0, 0, 'L');
            $this->SetY($y);
            $i++;
        }
        $this->SetY($this->GetY() + $h);
    }

    /** Bloque de firmas al final del reporte (en una página nueva si no entra) */
    private function signatures(): void
    {
        $need = 28;
        if ($this->GetY() + $need > $this->GetPageHeight() - 13) {
            $this->AddPage();
        }
        $y = $this->GetY() + 22;   // espacio para la firma
        $w = 70.0;
        $gap = (self::WIDTH - 3 * $w) / 2;
        $this->SetDrawColor(71, 85, 105);
        $this->SetFont('Arial', '', 7.5);
        $this->SetTextColor(30, 41, 59);
        foreach (['Elaborado por', 'Revisado por', 'V° B° Jefe de Control Patrimonial'] as $k => $label) {
            $x = self::LEFT + $k * ($w + $gap);
            $this->Line($x, $y, $x + $w, $y);
            $this->SetXY($x, $y + 1);
            $this->Cell($w, 4, $this->c($label), 0, 0, 'C');
        }
        $this->SetY($y + 6);
    }
}
