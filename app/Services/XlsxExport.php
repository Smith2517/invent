<?php

namespace App\Services;

/**
 * Exportación a Excel (.xlsx, Office Open XML) con formato, sin dependencias externas (sólo ZipArchive de PHP).
 * 2026-11-11: reemplaza al CSV en Reportes.
 *
 * Cada hoja: bloque de títulos (institución, título, generado, filtros…), tabla con encabezado de color, bordes,
 * filas alternas, fechas como FECHAS reales de Excel (d/m/Y y d/m/Y H:i), números como números, encabezado
 * inmovilizado, autofiltro, anchos de columna según el contenido y página A4 horizontal ajustada al ancho con el
 * encabezado repetido en cada hoja impresa y "Página X de N" al pie.
 *
 * Seguridad: los textos van como cadenas en línea (inlineStr): Excel nunca los interpreta como fórmulas (§4.16).
 * Los códigos patrimoniales con ceros a la izquierda se conservan (son texto). Los datos guardados con entidades
 * HTML (§2.6) se muestran decodificados, como en el PDF.
 */
class XlsxExport
{
    // Índices de estilo (cellXfs de styles.xml)
    private const S_INSTITUTION = 1, S_TITLE = 2, S_INFO = 3, S_HEADER = 4;
    private const S_TEXT = 5, S_DATE = 6, S_DATETIME = 7, S_INT = 8;
    private const S_TEXT_ALT = 9, S_DATE_ALT = 10, S_DATETIME_ALT = 11, S_INT_ALT = 12;
    private const S_LABEL = 13, S_TOTAL = 14;

    private const MAX_CELL = 32767;

    /** @var array<int, array{name:string, file:string}> */
    private array $sheets = [];
    private array $temps = [];

    /**
     * Agrega una hoja.
     * @param string[]        $titleLines líneas sobre la tabla: la 1.ª es la institución, la 2.ª el título, el resto información
     * @param string[]        $header     encabezados de la tabla
     * @param iterable<array> $rows       filas (en el orden de $header)
     * @param array           $types      tipo por columna (índice): 'auto' (por defecto: detecta fechas d/m/Y), 'text' o 'int'
     * @param bool            $totalRow   agrega «Total de registros: N» debajo de la tabla
     */
    public function addSheet(string $name, array $titleLines, array $header, iterable $rows, array $types = [], bool $totalRow = true): void
    {
        $cols = count($header);
        $widths = array_map(fn($h) => min(40, max(8, mb_strlen($h) + 2)), $header);
        $data = $this->temp();
        $out = fopen($data, 'wb');
        $r = 0;
        $merges = [];
        foreach ($titleLines as $i => $line) {
            $r++;
            $style = $i === 0 ? self::S_INSTITUTION : ($i === 1 ? self::S_TITLE : self::S_INFO);
            $height = $i === 1 ? ' ht="22" customHeight="1"' : '';
            fwrite($out, "<row r=\"{$r}\"{$height}>" . $this->cell(0, $r, $line, $style) . '</row>');
            if ($cols > 1) {
                $merges[] = 'A' . $r . ':' . self::col($cols - 1) . $r;
            }
        }
        if ($titleLines) {
            $r++;   // fila en blanco
        }
        $headerRow = ++$r;
        fwrite($out, "<row r=\"{$r}\" ht=\"30\" customHeight=\"1\">");
        foreach ($header as $c => $h) {
            fwrite($out, $this->cell($c, $r, (string)$h, self::S_HEADER));
        }
        fwrite($out, '</row>');

        $n = 0;
        foreach ($rows as $row) {
            $r++;
            $alt = $n++ % 2 === 1;
            fwrite($out, "<row r=\"{$r}\">");
            for ($c = 0; $c < $cols; $c++) {
                $v = $row[$c] ?? '';
                $type = $types[$c] ?? 'auto';
                fwrite($out, $this->typedCell($c, $r, $v, $type, $alt, $widths));
            }
            fwrite($out, '</row>');
        }
        if ($n === 0) {
            $r++;
            fwrite($out, "<row r=\"{$r}\">" . $this->cell(0, $r, 'Sin resultados para los filtros aplicados.', self::S_TEXT) . '</row>');
            if ($cols > 1) {
                $merges[] = "A{$r}:" . self::col($cols - 1) . $r;
            }
        } elseif ($totalRow) {
            // Fila de total de registros
            $r++;
            fwrite($out, "<row r=\"{$r}\">" . $this->cell(0, $r, "Total de registros: {$n}", self::S_TOTAL) . '</row>');
        }
        fclose($out);

        $lastCol = self::col($cols - 1);
        $lastData = $n === 0 ? $headerRow : $headerRow + $n;
        $sheet = $this->temp();
        $s = fopen($sheet, 'wb');
        fwrite($s, '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
            . 'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheetPr><pageSetUpPr fitToPage="1"/></sheetPr>'
            . "<dimension ref=\"A1:{$lastCol}{$r}\"/>"
            . '<sheetViews><sheetView workbookViewId="0" zoomScale="100">'
            . "<pane ySplit=\"{$headerRow}\" topLeftCell=\"A" . ($headerRow + 1) . '" activePane="bottomLeft" state="frozen"/>'
            . '<selection pane="bottomLeft" activeCell="A' . ($headerRow + 1) . '" sqref="A' . ($headerRow + 1) . '"/>'
            . '</sheetView></sheetViews><sheetFormatPr defaultRowHeight="15"/><cols>');
        foreach ($widths as $c => $w) {
            $i = $c + 1;
            fwrite($s, "<col min=\"{$i}\" max=\"{$i}\" width=\"" . min(60, $w + 1) . '" customWidth="1"/>');
        }
        fwrite($s, '</cols><sheetData>');
        $in = fopen($data, 'rb');
        stream_copy_to_stream($in, $s);
        fclose($in);
        fwrite($s, '</sheetData>');
        if ($n > 0) {
            fwrite($s, "<autoFilter ref=\"A{$headerRow}:{$lastCol}{$lastData}\"/>");
        }
        if ($merges) {
            fwrite($s, '<mergeCells count="' . count($merges) . '">');
            foreach ($merges as $m) {
                fwrite($s, "<mergeCell ref=\"{$m}\"/>");
            }
            fwrite($s, '</mergeCells>');
        }
        fwrite($s, '<pageMargins left="0.4" right="0.4" top="0.5" bottom="0.6" header="0.3" footer="0.3"/>'
            . '<pageSetup paperSize="9" orientation="landscape" fitToWidth="1" fitToHeight="0"/>'
            . '<headerFooter><oddFooter>&amp;L&amp;8EPS RIOJA S.A. - Control Patrimonial&amp;R&amp;8Página &amp;P de &amp;N</oddFooter></headerFooter>'
            . '</worksheet>');
        fclose($s);

        $this->sheets[] = ['name' => self::sheetName($name), 'file' => $sheet, 'headerRow' => $headerRow, 'filter' => $n > 0 ? "\$A\${$headerRow}:\${$lastCol}\${$lastData}" : null];
    }

    /** Arma el .xlsx y lo envía al navegador como descarga. */
    public function send(string $fileName): void
    {
        $zipFile = $this->temp();
        $zip = new \ZipArchive();
        if ($zip->open($zipFile, \ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('No se pudo crear el archivo Excel.');
        }
        $zip->addFromString('[Content_Types].xml', $this->contentTypes());
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/>'
            . '<Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/extended-properties" Target="docProps/app.xml"/>'
            . '</Relationships>');
        $now = gmdate('Y-m-d\TH:i:s\Z');
        $zip->addFromString('docProps/core.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" '
            . 'xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:dcterms="http://purl.org/dc/terms/" '
            . 'xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">'
            . '<dc:title>Reporte patrimonial</dc:title><dc:creator>EPS RIOJA S.A. - Control Patrimonial</dc:creator>'
            . "<dcterms:created xsi:type=\"dcterms:W3CDTF\">{$now}</dcterms:created>"
            . "<dcterms:modified xsi:type=\"dcterms:W3CDTF\">{$now}</dcterms:modified></cp:coreProperties>");
        $zip->addFromString('docProps/app.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Properties xmlns="http://schemas.openxmlformats.org/officeDocument/2006/extended-properties"><Application>INVENT</Application></Properties>');
        $zip->addFromString('xl/workbook.xml', $this->workbook());
        $zip->addFromString('xl/_rels/workbook.xml.rels', $this->workbookRels());
        $zip->addFromString('xl/styles.xml', $this->styles());
        foreach ($this->sheets as $i => $sheet) {
            $zip->addFile($sheet['file'], 'xl/worksheets/sheet' . ($i + 1) . '.xml');
        }
        $zip->close();

        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9_.-]/', '_', $fileName) . '"');
        header('Content-Length: ' . filesize($zipFile));
        header('Cache-Control: no-store');
        readfile($zipFile);
        $this->cleanup();
    }

    public function __destruct()
    {
        $this->cleanup();
    }

    // ── celdas ───────────────────────────────────────────────────────────────────────────────────────────────────

    private function typedCell(int $c, int $r, $v, string $type, bool $alt, array &$widths): string
    {
        if ($type === 'int' && (is_int($v) || (is_string($v) && preg_match('/^-?\d{1,15}$/', $v)))) {
            $widths[$c] = max($widths[$c], strlen((string)$v) + 2);
            return '<c r="' . self::col($c) . $r . '" s="' . ($alt ? self::S_INT_ALT : self::S_INT) . '"><v>' . (int)$v . '</v></c>';
        }
        $text = self::clean((string)$v);
        if ($type === 'auto' && preg_match('#^(\d{2})/(\d{2})/(\d{4})(?: (\d{2}):(\d{2}))?$#', $text, $m) && checkdate((int)$m[2], (int)$m[1], (int)$m[3])) {
            $serial = gmmktime(0, 0, 0, (int)$m[2], (int)$m[1], (int)$m[3]) / 86400 + 25569;
            $withTime = isset($m[4]);
            if ($withTime) {
                $serial += ((int)$m[4] * 60 + (int)$m[5]) / 1440;
            }
            $widths[$c] = max($widths[$c], $withTime ? 17 : 12);
            $style = $withTime ? ($alt ? self::S_DATETIME_ALT : self::S_DATETIME) : ($alt ? self::S_DATE_ALT : self::S_DATE);
            return '<c r="' . self::col($c) . $r . "\" s=\"{$style}\"><v>" . rtrim(rtrim(sprintf('%.10F', $serial), '0'), '.') . '</v></c>';
        }
        $widths[$c] = max($widths[$c], min(60, mb_strlen($text) + 2));
        return $this->cell($c, $r, $text, $alt ? self::S_TEXT_ALT : self::S_TEXT, false);
    }

    private function cell(int $c, int $r, string $text, int $style, bool $clean = true): string
    {
        $text = $clean ? self::clean($text) : $text;
        $ref = self::col($c) . $r;
        if ($text === '') {
            return "<c r=\"{$ref}\" s=\"{$style}\"/>";
        }
        return "<c r=\"{$ref}\" s=\"{$style}\" t=\"inlineStr\"><is><t xml:space=\"preserve\">"
             . htmlspecialchars($text, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</t></is></c>';
    }

    /** Decodifica entidades HTML guardadas (§2.6), quita caracteres no válidos en XML y respeta el límite de Excel */
    private static function clean(string $s): string
    {
        for ($i = 0; $i < 3; $i++) {
            $d = html_entity_decode($s, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if ($d === $s) {
                break;
            }
            $s = $d;
        }
        if (!mb_check_encoding($s, 'UTF-8')) {
            $s = mb_convert_encoding($s, 'UTF-8', 'Windows-1252');
        }
        $s = preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}]/u', '', $s) ?? '';
        return mb_strlen($s) > self::MAX_CELL ? mb_substr($s, 0, self::MAX_CELL) : $s;
    }

    /** Índice de columna (0) → letra (A, B, … Z, AA…) */
    public static function col(int $i): string
    {
        $s = '';
        for ($i++; $i > 0; $i = intdiv($i - 1, 26)) {
            $s = chr(65 + ($i - 1) % 26) . $s;
        }
        return $s;
    }

    /** Nombre de hoja válido para Excel (≤ 31 caracteres, sin : \ / ? * [ ]) */
    private static function sheetName(string $name): string
    {
        $name = trim(preg_replace('#[:\\\\/?*\[\]]#', ' ', $name));
        return mb_substr($name !== '' ? $name : 'Hoja', 0, 31);
    }

    // ── partes del paquete ───────────────────────────────────────────────────────────────────────────────────────

    private function contentTypes(): string
    {
        $x = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
           . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
           . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
           . '<Default Extension="xml" ContentType="application/xml"/>'
           . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
           . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
           . '<Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/>'
           . '<Override PartName="/docProps/app.xml" ContentType="application/vnd.openxmlformats-officedocument.extended-properties+xml"/>';
        foreach ($this->sheets as $i => $_) {
            $x .= '<Override PartName="/xl/worksheets/sheet' . ($i + 1) . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
        }
        return $x . '</Types>';
    }

    private function workbook(): string
    {
        $sheets = '';
        $names = '';
        foreach ($this->sheets as $i => $sh) {
            $n = htmlspecialchars($sh['name'], ENT_XML1 | ENT_QUOTES, 'UTF-8');
            $sheets .= "<sheet name=\"{$n}\" sheetId=\"" . ($i + 1) . '" r:id="rId' . ($i + 1) . '"/>';
            $q = "'" . str_replace("'", "''", $n) . "'";
            if ($sh['filter']) {
                $names .= "<definedName name=\"_xlnm._FilterDatabase\" localSheetId=\"{$i}\" hidden=\"1\">{$q}!{$sh['filter']}</definedName>";
            }
            $names .= "<definedName name=\"_xlnm.Print_Titles\" localSheetId=\"{$i}\">{$q}!\${$sh['headerRow']}:\${$sh['headerRow']}</definedName>";
        }
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
             . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
             . '<bookViews><workbookView activeTab="0"/></bookViews>'
             . "<sheets>{$sheets}</sheets><definedNames>{$names}</definedNames></workbook>";
    }

    private function workbookRels(): string
    {
        $x = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">';
        foreach ($this->sheets as $i => $_) {
            $x .= '<Relationship Id="rId' . ($i + 1) . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . ($i + 1) . '.xml"/>';
        }
        $styles = count($this->sheets) + 1;
        return $x . "<Relationship Id=\"rId{$styles}\" Type=\"http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles\" Target=\"styles.xml\"/></Relationships>";
    }

    /** Estilos: colores del sistema (azul institucional en el encabezado, gris claro en filas alternas) */
    private function styles(): string
    {
        $border = '<border><left style="thin"><color rgb="FFCBD5E1"/></left><right style="thin"><color rgb="FFCBD5E1"/></right>'
                . '<top style="thin"><color rgb="FFCBD5E1"/></top><bottom style="thin"><color rgb="FFCBD5E1"/></bottom><diagonal/></border>';
        $xf = fn(int $font, int $fill, int $border, int $numFmt = 0, string $align = '') =>
            "<xf numFmtId=\"{$numFmt}\" fontId=\"{$font}\" fillId=\"{$fill}\" borderId=\"{$border}\" xfId=\"0\""
            . ($numFmt ? ' applyNumberFormat="1"' : '') . ($font ? ' applyFont="1"' : '') . ($fill ? ' applyFill="1"' : '')
            . ($border ? ' applyBorder="1"' : '') . ($align ? " applyAlignment=\"1\">{$align}</xf>" : '/>');
        $vc = '<alignment vertical="center"/>';
        $center = '<alignment horizontal="center" vertical="center"/>';
        $cells = [
            $xf(0, 0, 0),                                                                   // 0 por defecto
            $xf(1, 0, 0, 0, $vc),                                                           // 1 institución
            $xf(2, 0, 0, 0, $vc),                                                           // 2 título
            $xf(3, 0, 0, 0, $vc),                                                           // 3 información
            $xf(4, 2, 1, 0, '<alignment horizontal="center" vertical="center" wrapText="1"/>'),   // 4 encabezado
            $xf(5, 0, 1, 0, $vc), $xf(5, 0, 1, 164, $center), $xf(5, 0, 1, 165, $center), $xf(5, 0, 1, 1, $center),   // 5-8
            $xf(5, 3, 1, 0, $vc), $xf(5, 3, 1, 164, $center), $xf(5, 3, 1, 165, $center), $xf(5, 3, 1, 1, $center),   // 9-12 alternas
            $xf(6, 3, 1, 0, $vc),                                                           // 13 etiqueta
            $xf(6, 0, 0, 0, $vc),                                                           // 14 total
        ];
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
             . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
             . '<numFmts count="2"><numFmt numFmtId="164" formatCode="dd/mm/yyyy"/><numFmt numFmtId="165" formatCode="dd/mm/yyyy hh:mm"/></numFmts>'
             . '<fonts count="7">'
             . '<font><sz val="10"/><name val="Calibri"/><family val="2"/></font>'
             . '<font><b/><sz val="11"/><color rgb="FF0F172A"/><name val="Calibri"/><family val="2"/></font>'
             . '<font><b/><sz val="14"/><color rgb="FF0D6EFD"/><name val="Calibri"/><family val="2"/></font>'
             . '<font><i/><sz val="9"/><color rgb="FF475569"/><name val="Calibri"/><family val="2"/></font>'
             . '<font><b/><sz val="10"/><color rgb="FFFFFFFF"/><name val="Calibri"/><family val="2"/></font>'
             . '<font><sz val="10"/><color rgb="FF0F172A"/><name val="Calibri"/><family val="2"/></font>'
             . '<font><b/><sz val="10"/><color rgb="FF0F172A"/><name val="Calibri"/><family val="2"/></font>'
             . '</fonts>'
             . '<fills count="4"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>'
             . '<fill><patternFill patternType="solid"><fgColor rgb="FF1E3A8A"/><bgColor indexed="64"/></patternFill></fill>'
             . '<fill><patternFill patternType="solid"><fgColor rgb="FFF1F5F9"/><bgColor indexed="64"/></patternFill></fill></fills>'
             . '<borders count="2"><border><left/><right/><top/><bottom/><diagonal/></border>' . $border . '</borders>'
             . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
             . '<cellXfs count="' . count($cells) . '">' . implode('', $cells) . '</cellXfs>'
             . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
             . '</styleSheet>';
    }

    private function temp(): string
    {
        $f = tempnam(sys_get_temp_dir(), 'xlsx');
        if ($f === false) {
            throw new \RuntimeException('No se pudo crear un archivo temporal para el Excel.');
        }
        $this->temps[] = $f;
        return $f;
    }

    private function cleanup(): void
    {
        foreach ($this->temps as $f) {
            @unlink($f);
        }
        $this->temps = [];
    }
}
