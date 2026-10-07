<?php

namespace App\Services;

/**
 * Fase 6 · PDF tabular de reportes (A4 horizontal).
 *
 * Extiende AssetPdfService para REUTILIZAR (sin duplicar) lo ya probado en la ficha: conversión de texto a la
 * codificación de FPDF (c), celdas que reducen la fuente o recortan con "..." en vez de solaparse (Cell), imágenes
 * seguras (safeImage) y fechas seguras (fmtDate). Sólo redefine el encabezado, el pie y el dibujo de la tabla.
 *
 * - Encabezado institucional en cada página y encabezado de la tabla repetido en cada página.
 * - Título, filtros aplicados, campaña / período, fecha de generación y usuario que genera.
 * - Páginas múltiples con "Pág. X de N".
 */
class ReportPdfService extends AssetPdfService
{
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
        $this->SetFont('Arial', 'B', 9);
        $this->SetTextColor(13, 110, 253);
        $this->Cell(150, 5, $this->c($this->reportTitle), 0, 0, 'L');
        $this->SetXY(187, 8);
        $this->SetFont('Arial', '', 7);
        $this->SetTextColor(71, 85, 105);
        $this->Cell(100, 3.5, $this->c('Generado: ' . $this->printDate), 0, 2, 'R');
        $this->Cell(100, 3.5, $this->c('Por: ' . $this->generatedBy), 0, 2, 'R');
        $this->SetDrawColor(203, 213, 225);
        $this->Line(10, 20, 287, 20);
        $this->SetY(22);
        if ($this->inTable) {
            $this->tableHeader();
        }
    }

    public function Footer()
    {
        $this->SetY(-10);
        $this->SetFont('Arial', 'I', 7);
        $this->SetTextColor(100, 116, 139);
        $this->Cell(200, 4, $this->c('EPS RIOJA S.A. - Sistema de Control Patrimonial | Reporte de sólo consulta'), 0, 0, 'L');
        $this->Cell(77, 4, $this->c('Pág. ' . $this->PageNo() . ' de {nb}'), 0, 0, 'R');
    }

    private function tableHeader(): void
    {
        $this->SetFont('Arial', 'B', 7);
        $this->SetFillColor(226, 232, 240);
        $this->SetTextColor(15, 23, 42);
        $this->SetX(10);
        foreach ($this->columns as [$label, $w]) {
            $this->Cell($w, 6, $this->c($label), 1, 0, 'C', true);
        }
        $this->Ln();
    }

    /**
     * Genera el PDF y lo envía al navegador.
     * @param string   $title     título del reporte
     * @param string[] $infoLines líneas de contexto (campaña, período, filtros aplicados)
     * @param array    $summary   ['Etiqueta' => 'valor'] resumen del conjunto filtrado
     * @param array    $columns   [[título, ancho mm, 'L'|'C'|'R'], ...] (suma ≤ 277 mm)
     * @param iterable $rows      filas: arrays de textos en el orden de $columns
     */
    public function render(string $title, string $generatedBy, array $infoLines, array $summary, array $columns, iterable $rows, string $fileName): void
    {
        $this->reportTitle = $title;
        $this->generatedBy = $generatedBy;
        $this->printDate = date('d/m/Y H:i');
        $this->columns = $columns;
        $this->AliasNbPages();
        $this->SetMargins(10, 10, 10);
        $this->SetAutoPageBreak(false);
        $this->AddPage();

        $this->SetFont('Arial', '', 7.5);
        $this->SetTextColor(30, 41, 59);
        foreach ($infoLines as $line) {
            $this->SetX(10);
            $this->Cell(277, 4.2, $this->c($line), 0, 1, 'L');
        }
        if ($summary) {
            $this->Ln(1);
            $this->SetFont('Arial', 'B', 7.5);
            $this->SetFillColor(248, 250, 252);
            $this->SetX(10);
            $parts = [];
            foreach ($summary as $k => $v) {
                $parts[] = "{$k}: {$v}";
            }
            $this->Cell(277, 6, $this->c(implode('   |   ', $parts)), 1, 1, 'L', true);
        }
        $this->Ln(2);
        $this->inTable = true;
        $this->tableHeader();

        $this->SetFont('Arial', '', 6.8);
        $this->SetTextColor(15, 23, 42);
        $n = 0;
        foreach ($rows as $row) {
            if ($this->GetY() + 5 > $this->GetPageHeight() - 12) {
                $this->AddPage();   // Header() repite el encabezado de la tabla
                $this->SetFont('Arial', '', 6.8);
                $this->SetTextColor(15, 23, 42);
            }
            $fill = $n++ % 2 === 1;
            $this->SetFillColor(248, 250, 252);
            $this->SetX(10);
            foreach ($columns as $i => [, $w, $align]) {
                $this->Cell($w, 5, $this->c((string)($row[$i] ?? '')), 'LR', 0, $align, $fill);
            }
            $this->Ln();
        }
        if ($n === 0) {
            $this->SetX(10);
            $this->SetFont('Arial', 'I', 8);
            $this->Cell(277, 8, $this->c('Sin resultados para los filtros aplicados.'), 1, 1, 'C');
        } else {
            $this->SetX(10);
            $this->Cell(array_sum(array_column($columns, 1)), 0, '', 'T', 1);
        }
        $this->inTable = false;
        $this->Output('I', preg_replace('/[^A-Za-z0-9_.-]/', '_', $fileName));
    }
}
