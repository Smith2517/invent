<?php

namespace App\Services;

require_once ROOT_DIR . '/app/ThirdParty/fpdf/fpdf.php';

class AssetPdfService extends \FPDF
{
    public string $customCode = '';
    public string $printDate = '';
    public string $logoPath = '';
    public string $qrPath = '';

    public function Header()
    {
        $rBlue = 13; $gBlue = 110; $bBlue = 253;

        if ($this->PageNo() == 1) {
            // CABECERA PÁGINA 1
            if (!empty($this->logoPath) && file_exists($this->logoPath)) {
                $this->safeImage($this->logoPath, 12, 10, 24, 15);
            }

            // Título Institucional
            $this->SetXY(38, 10);
            $this->SetFont('Arial', 'B', 11);
            $this->SetTextColor(15, 23, 42);
            $this->Cell(115, 5, $this->c("EPS RIOJA S.A."), 0, 1, 'L');

            $this->SetX(38);
            $this->SetFont('Arial', '', 7);
            $this->SetTextColor(100, 116, 139);
            $this->Cell(115, 4, $this->c("EMPRESA PRESTADORA DE SERVICIOS DE SANEAMIENTO RIOJA S.A."), 0, 1, 'L');

            $this->SetX(38);
            $this->SetFont('Arial', 'B', 7.5);
            $this->SetTextColor(71, 85, 105);
            $this->Cell(115, 4, $this->c("OFICINA DE ADMINISTRACIÓN Y FINANZAS - CONTROL PATRIMONIAL"), 0, 1, 'L');

            $this->SetX(38);
            $this->SetFont('Arial', 'B', 9);
            $this->SetTextColor($rBlue, $gBlue, $bBlue);
            $this->Cell(115, 5, $this->c("FICHA TÉCNICA DE CONTROL PATRIMONIAL Y ACTA DE ASIGNACIÓN"), 0, 1, 'L');

            // Código QR (Esquina Superior Derecha)
            $qrBoxX = 168;
            $qrBoxY = 8;
            $qrSize = 25;
            if (!empty($this->qrPath) && $this->safeImage($this->qrPath, $qrBoxX + 2, $qrBoxY, $qrSize, $qrSize)) {
                // QR dibujado (Fase 3: safeImage)
            } else {
                $this->Rect($qrBoxX + 2, $qrBoxY, $qrSize, $qrSize);
                $this->SetXY($qrBoxX + 2, $qrBoxY + 10);
                $this->SetFont('Arial', 'I', 6.5);
                $this->SetTextColor(150, 150, 150);
                $this->Cell($qrSize, 4, $this->c("Sin QR"), 0, 0, 'C');
            }
            $this->SetXY($qrBoxX - 2, $qrBoxY + $qrSize + 1);
            $this->SetFont('Arial', 'B', 7.5);
            $this->SetTextColor(30, 41, 59);
            $this->Cell($qrSize + 8, 4, $this->c("CÓD: " . $this->customCode), 0, 0, 'C');

            // Doble línea divisoria
            $this->SetDrawColor($rBlue, $gBlue, $bBlue);
            $this->SetLineWidth(0.8);
            $this->Line(12, 38, 198, 38);
            $this->SetDrawColor(226, 232, 240);
            $this->SetLineWidth(0.3);
            $this->Line(12, 39.5, 198, 39.5);
        } else {
            // CABECERA PÁGINA 2
            if (!empty($this->logoPath) && file_exists($this->logoPath)) {
                $this->safeImage($this->logoPath, 12, 8, 16, 10);
            }
            $this->SetXY(30, 9);
            $this->SetFont('Arial', 'B', 8.5);
            $this->SetTextColor(15, 23, 42);
            $this->Cell(110, 4, $this->c("EPS RIOJA S.A. | FICHA TÉCNICA DE CONTROL PATRIMONIAL"), 0, 1, 'L');

            $this->SetX(30);
            $this->SetFont('Arial', '', 7);
            $this->SetTextColor(100, 116, 139);
            $this->Cell(110, 3.5, $this->c("Continuación de la ficha"), 0, 1, 'L');

            $this->SetXY(140, 9);
            $this->SetFont('Arial', 'B', 8.5);
            $this->SetTextColor($rBlue, $gBlue, $bBlue);
            $this->Cell(58, 4, $this->c("CÓDIGO: " . $this->customCode), 0, 1, 'R');

            $this->SetDrawColor($rBlue, $gBlue, $bBlue);
            $this->SetLineWidth(0.6);
            $this->Line(12, 20, 198, 20);
        }
    }

    public function Footer()
    {
        $this->SetY(-13);
        $this->SetDrawColor(203, 213, 225);
        $this->SetLineWidth(0.3);
        $this->Line(12, $this->GetY(), 198, $this->GetY());
        
        $this->SetY(-10);
        $this->SetFont('Arial', 'I', 7);
        $this->SetTextColor(100, 116, 139);
        $this->Cell(110, 4, $this->c("EPS RIOJA S.A. - Sistema de Control Patrimonial | Documento Oficial de Custodia"), 0, 0, 'L');
        $this->Cell(76, 4, $this->c("Generado: " . $this->printDate . " | Pág. " . $this->PageNo() . " de {nb}"), 0, 0, 'R');
    }

    /**
     * §4.15 · Texto UTF-8 → Windows-1252 (codificación de las fuentes estándar de FPDF).
     * 1) Decodifica entidades HTML (datos guardados escapados por §2.6, incluso escapados varias veces).
     * 2) Convierte a Windows-1252 (incluye – “ ” € …); lo que no exista se translitera.
     */
    public function c(?string $str): string
    {
        if ($str === null || $str === '') return '';
        for ($i = 0; $i < 3; $i++) {
            $decoded = html_entity_decode($str, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if ($decoded === $str) {
                break;
            }
            $str = $decoded;
        }
        if (function_exists('iconv')) {
            $out = @iconv('UTF-8', 'Windows-1252//TRANSLIT', $str);
            if ($out !== false) {
                return $out;
            }
        }
        return mb_convert_encoding($str, 'Windows-1252', 'UTF-8');
    }

    /** Fase 3 · Tamaño mínimo de fuente al ajustar textos largos a su celda */
    private const MIN_FONT = 5;
    /** Archivos temporales (imágenes convertidas para FPDF) que se borran al terminar */
    private array $tempFiles = [];

    /**
     * Fase 3 · Las celdas de ancho fijo de FPDF no recortan el texto: uno largo se dibujaba encima de la celda vecina.
     * Si el texto no cabe se reduce la fuente (hasta MIN_FONT) y, si aún no cabe, se recorta con "...".
     * Las llamadas internas de MultiCell ya llegan con líneas que caben, así que no se ven afectadas.
     */
    public function Cell($w, $h = 0, $txt = '', $border = 0, $ln = 0, $align = '', $fill = false, $link = '')
    {
        $txt = (string)$txt;
        $size = $this->FontSizePt;
        $max = $w - 2 * $this->cMargin;
        if ($w > 0 && $txt !== '' && $this->GetStringWidth($txt) > $max) {
            while ($this->FontSizePt > self::MIN_FONT && $this->GetStringWidth($txt) > $max) {
                $this->SetFontSize(max(self::MIN_FONT, $this->FontSizePt - 0.5));
            }
            if ($this->GetStringWidth($txt) > $max) {
                while ($txt !== '' && $this->GetStringWidth($txt . '...') > $max) {
                    $txt = substr($txt, 0, -1);   // texto ya en Windows-1252: 1 byte por carácter
                }
                $txt = rtrim($txt) . '...';
            }
        }
        parent::Cell($w, $h, $txt, $border, $ln, $align, $fill, $link);
        if ($this->FontSizePt != $size) {
            $this->SetFontSize($size);
        }
    }

    /**
     * Fase 3 · Texto en un bloque de hasta $maxLines líneas de alto $lineH (una sola línea usa $singleH).
     * Reduce la fuente hasta que quepa; si ni así cabe, la última línea se recorta con "...".
     * Deja el cursor en la x inicial, debajo del bloque reservado (alto fijo: no empuja al resto del diseño).
     */
    public function fitBlock(float $w, float $lineH, string $txt, int $maxLines, ?float $singleH = null): void
    {
        $x0 = $this->GetX();
        $y0 = $this->GetY();
        $singleH = $singleH ?? $lineH;
        $size = $this->FontSizePt;
        $max = $w - 2 * $this->cMargin;
        $lines = [$txt];
        for ($s = $size; $s >= self::MIN_FONT; $s -= 0.5) {
            $this->SetFontSize($s);
            if ($this->GetStringWidth($txt) <= $max) {
                $lines = [$txt];
                break;
            }
            $lines = $this->wrapText($txt, $max);
            if (count($lines) <= $maxLines && $s * 0.3528 <= $lineH * 1.05) {
                break;
            }
        }
        if (count($lines) > $maxLines) {
            $rest = implode(' ', array_slice($lines, $maxLines - 1));
            $lines = array_merge(array_slice($lines, 0, $maxLines - 1), [$rest]);   // Cell() recorta la última
        }
        if (count($lines) === 1) {
            $this->Cell($w, $singleH, $lines[0], 0, 2);
        } else {
            foreach ($lines as $line) {
                $this->SetX($x0);
                $this->Cell($w, $lineH, $line, 0, 2);
            }
        }
        $this->SetFontSize($size);
        $this->SetXY($x0, $y0 + max($singleH, $lineH * $maxLines));
    }

    /** Parte un texto en líneas que caben en $max (corta palabras más largas que una línea) */
    private function wrapText(string $txt, float $max): array
    {
        $lines = [];
        $cur = '';
        foreach (preg_split('/\s+/', trim($txt)) as $word) {
            while ($this->GetStringWidth($word) > $max && strlen($word) > 1) {
                $cut = strlen($word) - 1;
                while ($cut > 1 && $this->GetStringWidth(substr($word, 0, $cut)) > $max) {
                    $cut--;
                }
                if ($cur !== '') {
                    $lines[] = $cur;
                    $cur = '';
                }
                $lines[] = substr($word, 0, $cut);
                $word = substr($word, $cut);
            }
            $try = $cur === '' ? $word : "{$cur} {$word}";
            if ($this->GetStringWidth($try) <= $max) {
                $cur = $try;
            } else {
                $lines[] = $cur;
                $cur = $word;
            }
        }
        if ($cur !== '') {
            $lines[] = $cur;
        }
        return $lines ?: [''];
    }

    /**
     * Fase 3 · Inserta una imagen sin romper el PDF. FPDF sólo admite JPEG, PNG (no entrelazado, 8 bits) y GIF:
     * las fotos WebP que acepta la carga (ImageUploadService) o un PNG no soportado se convierten con GD a un JPEG
     * temporal sobre fondo blanco. Devuelve false si el archivo no existe o no es una imagen legible.
     */
    public function safeImage(string $file, float $x, float $y, float $w, float $h): bool
    {
        if ($file === '' || !is_file($file)) {
            return false;
        }
        $info = @getimagesize($file);
        if (!$info) {
            return false;
        }
        if (in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG], true)) {
            try {
                $this->Image($file, $x, $y, $w, $h, $info[2] === IMAGETYPE_JPEG ? 'JPG' : 'PNG');
                return true;
            } catch (\Throwable $e) {
                // p.ej. PNG entrelazado o de 16 bits: se intenta la conversión
            }
        }
        $src = @imagecreatefromstring((string)file_get_contents($file));
        if ($src === false) {
            return false;
        }
        $canvas = imagecreatetruecolor(imagesx($src), imagesy($src));
        imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255));
        imagecopy($canvas, $src, 0, 0, 0, 0, imagesx($src), imagesy($src));
        $base = tempnam(sys_get_temp_dir(), 'pdfimg');
        $tmp = $base . '.jpg';
        $ok = imagejpeg($canvas, $tmp, 85);
        imagedestroy($src);
        imagedestroy($canvas);
        $this->tempFiles[] = $base;   // archivo vacío creado por tempnam()
        if (!$ok) {
            return false;
        }
        $this->tempFiles[] = $tmp;
        try {
            $this->Image($tmp, $x, $y, $w, $h, 'JPG');
            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /** Fase 3 · Fecha d/m/Y; vacía, '0000-00-00' o no válida → '-' (antes salía 30/11/-0001) */
    public static function fmtDate(?string $date): string
    {
        if ($date === null || $date === '' || strncmp($date, '0000-00-00', 10) === 0) {
            return '-';
        }
        $d = \DateTime::createFromFormat('!Y-m-d', substr($date, 0, 10));
        return ($d && $d->format('Y-m-d') === substr($date, 0, 10)) ? $d->format('d/m/Y') : '-';   // 2026-02-30 no se desborda a marzo
    }

    public function __destruct()
    {
        foreach ($this->tempFiles as $f) {
            @unlink($f);
        }
    }

    public function drawSectionTitle(string $title, int $y = 0)
    {
        if ($y > 0) $this->SetY($y);
        $this->SetX(12);
        $this->SetFillColor(13, 110, 253);
        $this->SetTextColor(255, 255, 255);
        $this->SetFont('Arial', 'B', 8);
        $this->Cell(186, 5.2, $this->c("  " . $title), 0, 1, 'L', true);
        $this->SetTextColor(30, 41, 59);
    }

    /**
     * Generar ficha completa de control patrimonial en formato PDF
     */
    public function generateFicha(array $asset, array $additionalPhotos = []): void
    {
        $this->AliasNbPages();
        $this->customCode = $asset['custom_code'];
        $this->printDate = date('d/m/Y H:i');
        $this->logoPath = PUBLIC_DIR . '/assets/logo.png';

        // Asegurar ruta física correcta del QR
        $this->qrPath = '';
        if (!empty($asset['qr_code'])) {
            $cleaned = str_replace(ASSET_URL_PREFIX, '', $asset['qr_code']);
            $this->qrPath = PUBLIC_DIR . $cleaned;
        }

        $this->SetMargins(12, 12, 12);
        $this->SetAutoPageBreak(false);

        // =====================================================================
        // Fase 8 · Ficha OPERATIVA en una página. Se retiraron las secciones administrativas (grupo, subgrupo,
        // correlativo, código anterior, financiamiento, SUNASS, contabilidad, depreciación, documentos de ingreso y
        // banderas): son datos de AVALON. Sus columnas se conservan en la BD sin cambios.
        // =====================================================================
        $this->AddPage();
        $label = function (float $w, string $txt, float $h = 5) {
            $this->SetFont('Arial', 'B', 7.5);
            $this->SetTextColor(100, 116, 139);
            $this->Cell($w, $h, $this->c($txt), 0, 0);
        };
        $value = function (float $w, ?string $txt, int $ln = 0, string $style = '', float $size = 7.5, float $h = 5) {
            $this->SetFont('Arial', $style, $size);
            $this->SetTextColor(15, 23, 42);
            $this->Cell($w, $h, $this->c(($txt === null || $txt === '') ? '-' : $txt), 0, $ln);
        };
        $box = function (float $y, float $h, array $fill = [248, 250, 252], array $draw = [226, 232, 240]) {
            $this->SetDrawColor(...$draw);
            $this->SetFillColor(...$fill);
            $this->Rect(12, $y, 186, $h, 'F');
            $this->Rect(12, $y, 186, $h, 'D');
        };

        // ---------------------------------------------------------------------
        // 1. IDENTIFICACIÓN DEL BIEN
        // ---------------------------------------------------------------------
        $this->drawSectionTitle("1. IDENTIFICACIÓN DEL BIEN PATRIMONIAL", 42);
        $ySec1 = 48;
        $colW = 128;
        $this->SetDrawColor(226, 232, 240);
        $this->SetFillColor(248, 250, 252);
        $this->Rect(12, $ySec1, $colW, 46, 'F');
        $this->Rect(12, $ySec1, $colW, 46, 'D');

        $this->SetXY(14, $ySec1 + 2);
        $label(30, "Cód. Patrimonial:");
        $this->SetFont('Arial', 'B', 11);
        $this->SetTextColor(13, 110, 253);
        $this->Cell(94, 5, $this->c($asset['custom_code']), 0, 1);

        $this->SetX(14);
        $label(30, "Nombre del Bien:");
        $this->SetFont('Arial', 'B', 8);
        $this->SetTextColor(15, 23, 42);
        $this->fitBlock(94, 2.5, $this->c($asset['type']), 2, 5);

        $this->SetX(14);
        $label(30, "Categoría:");
        $value(94, $asset['category_name'] ?? 'SIN CATEGORÍA', 1);

        $this->SetX(14);
        $label(30, "Estado Operativo:");
        $op = (string)($asset['operational_status'] ?? 'ACTIVO');
        $opColors = ['ACTIVO' => [[22, 101, 52], [220, 252, 231]], 'ARCHIVADO' => [[71, 85, 105], [226, 232, 240]], 'DADO_DE_BAJA' => [[153, 27, 27], [254, 226, 226]]];
        [$fg, $bg] = $opColors[$op] ?? $opColors['ACTIVO'];
        $this->SetTextColor(...$fg);
        $this->SetFillColor(...$bg);
        $this->SetFont('Arial', 'B', 8);
        $this->Cell(30, 5, $this->c(\App\Models\Asset::STATUS_LABELS[$op] ?? $op), 0, 0, 'C', true);
        $this->Cell(6, 5, '', 0, 0);
        $label(28, "Condición Física:");
        $status = $asset['asset_status'] ?? 'Bueno';
        $condColors = ['Bueno' => [[22, 101, 52], [220, 252, 231]], 'Regular' => [[30, 64, 175], [219, 234, 254]], 'Malo' => [[154, 52, 18], [254, 243, 199]]];
        [$fg, $bg] = $condColors[$status] ?? [[153, 27, 27], [254, 226, 226]];
        $this->SetTextColor(...$fg);
        $this->SetFillColor(...$bg);
        $this->SetFont('Arial', 'B', 8);
        $this->Cell(26, 5, $this->c($status), 0, 1, 'C', true);

        $this->SetX(14);
        $label(30, "Fecha de Ingreso:");
        $value(94, self::fmtDate($asset['entry_date'] ?? null), 1);

        // Fotografía principal (columna derecha)
        $photoBoxX = 143;
        $photoBoxW = 55;
        $photoBoxH = 46;
        $this->SetDrawColor(203, 213, 225);
        $this->SetFillColor(248, 250, 252);
        $this->Rect($photoBoxX, $ySec1, $photoBoxW, $photoBoxH, 'F');
        $this->Rect($photoBoxX, $ySec1, $photoBoxW, $photoBoxH, 'D');
        $photoPath = !empty($asset['main_photo']) ? PUBLIC_DIR . str_replace(ASSET_URL_PREFIX, '', $asset['main_photo']) : '';
        // Fase 3: las fotos WebP hacían fallar el PDF; safeImage las convierte
        if ($photoPath === '' || !$this->safeImage($photoPath, $photoBoxX + 1.5, $ySec1 + 1.5, $photoBoxW - 3, $photoBoxH - 3)) {
            $this->SetXY($photoBoxX, $ySec1 + 18);
            $this->SetFont('Arial', 'I', 7.5);
            $this->SetTextColor(148, 163, 184);
            $this->Cell($photoBoxW, 4, $this->c("Sin fotografía principal"), 0, 1, 'C');
            $this->SetX($photoBoxX);
            $this->SetFont('Arial', '', 6.5);
            $this->Cell($photoBoxW, 3.5, $this->c("registrada en el sistema"), 0, 0, 'C');
        }

        // ---------------------------------------------------------------------
        // 2. ESPECIFICACIONES TÉCNICAS Y CARACTERÍSTICAS
        // ---------------------------------------------------------------------
        $this->drawSectionTitle("2. ESPECIFICACIONES TÉCNICAS Y CARACTERÍSTICAS", 98);
        $ySec2 = 104;
        $box($ySec2, 36);
        $this->SetXY(14, $ySec2 + 2);
        $label(14, "Marca:", 4.5);
        $value(48, $asset['brand'] ?? 'S/M', 0, '', 8, 4.5);
        $label(14, "Modelo:", 4.5);
        $value(48, $asset['model'] ?? 'S/M', 0, '', 8, 4.5);
        $label(16, "N° Serie:", 4.5);
        $this->SetFont('Courier', 'B', 8);
        $this->SetTextColor(15, 23, 42);
        $this->Cell(42, 4.5, $this->c($asset['serial_number'] ?? 'S/N'), 0, 1);
        $this->SetDrawColor(226, 232, 240);
        $this->Line(14, $ySec2 + 8, 196, $ySec2 + 8);

        $this->SetXY(14, $ySec2 + 9.5);
        $label(182, "Características Particulares:", 3.5);
        $this->Ln();
        $this->SetX(14);
        $this->SetFont('Arial', '', 7.2);
        $this->SetTextColor(30, 41, 59);
        $this->fitBlock(182, 3.8, $this->c(!empty($asset['characteristics']) ? $asset['characteristics'] : 'Ninguna característica particular registrada.'), 2);

        $this->SetXY(14, $ySec2 + 22.5);
        $label(182, "Observaciones Generales:", 3.5);
        $this->Ln();
        $this->SetX(14);
        $this->SetFont('Arial', '', 7.2);
        $this->SetTextColor(30, 41, 59);
        $this->fitBlock(182, 3.8, $this->c(!empty($asset['observations']) ? $asset['observations'] : 'Ninguna observación registrada.'), 3);

        // ---------------------------------------------------------------------
        // 3. ASIGNACIÓN, CUSTODIA Y UBICACIÓN FÍSICA
        // ---------------------------------------------------------------------
        $this->drawSectionTitle("3. ASIGNACIÓN, CUSTODIA Y UBICACIÓN FÍSICA", 144);
        $ySec3 = 150;
        $box($ySec3, 26);
        $respName = !empty(trim((string)($asset['responsible_name'] ?? ''))) ? trim($asset['responsible_name']) : 'No asignado';
        $this->SetXY(14, $ySec3 + 2);
        $label(30, "Responsable:");
        $value(94, $respName, 0, 'B', 8.5);
        $label(26, "Cód. Responsable:");
        $value(32, $asset['responsible_dni'] ?? '-', 1, 'B', 8);

        $this->SetX(14);
        $label(30, "Cargo:");
        $value(152, $asset['responsible_position'] ?? 'No especificado', 1);

        $this->SetX(14);
        $label(30, "Oficina / Área:");
        $value(152, (!empty($asset['office_code']) ? "[" . $asset['office_code'] . "] " : "") . ($asset['office_name'] ?? '-'), 1);

        $this->SetX(14);
        $label(30, "Ubicación Física:");
        $loc = ($asset['location_name'] ?? '-') . (!empty($asset['location_description']) ? " - " . $asset['location_description'] : '')
             . (!empty($asset['location_address']) ? " (" . $asset['location_address'] . ")" : '');
        $value(152, $loc, 1);

        // ---------------------------------------------------------------------
        // 4. SITUACIÓN OPERATIVA (ACTIVO / ARCHIVADO / DADO DE BAJA)
        // ---------------------------------------------------------------------
        $ySec4 = 186;
        if ($op === 'DADO_DE_BAJA') {
            $this->SetY(180);
            $this->SetX(12);
            $this->SetFillColor(220, 38, 38);
            $this->SetTextColor(255, 255, 255);
            $this->SetFont('Arial', 'B', 8);
            $this->Cell(186, 5.2, $this->c("  4. SITUACIÓN OPERATIVA: BIEN DADO DE BAJA (SÓLO HISTÓRICO)"), 0, 1, 'L', true);
            $box($ySec4, 22, [254, 242, 242], [254, 202, 202]);
            $drName = (string)($asset['discharge_reason_name'] ?? '');
            $reason = trim((!empty($asset['discharge_reason']) ? "[" . $asset['discharge_reason'] . "] " : "") . ($drName !== (string)($asset['discharge_reason'] ?? '') ? $drName : ''));
            $date = self::fmtDate($asset['discharge_date'] ?? null);
            $this->SetXY(14, $ySec4 + 2);
            $label(26, "Fecha de Baja:", 4.5);
            $value(36, $date !== '-' ? $date : self::fmtDate($asset['discharged_at'] ?? null), 0, 'B', 7.5, 4.5);
            $label(16, "Motivo:", 4.5);
            $value(104, $reason, 1, '', 7.5, 4.5);
            $this->SetX(14);
            $label(26, "Documento:", 4.5);
            $value(36, $asset['discharge_document'] ?? '-', 0, '', 7.5, 4.5);
            $label(16, "Registró:", 4.5);
            $value(104, trim(($asset['discharged_by_name'] ?? '-') . (!empty($asset['discharged_at']) ? ' · ' . date('d/m/Y H:i', strtotime($asset['discharged_at'])) : '')), 1, '', 7.5, 4.5);
            $this->SetX(14);
            $label(26, "Observación:", 4.5);
            $this->SetFont('Arial', '', 7.5);
            $this->SetTextColor(15, 23, 42);
            $this->fitBlock(156, 3.2, $this->c($asset['discharge_observations'] ?? '-'), 2, 4.5);
        } elseif ($op === 'ARCHIVADO') {
            $this->drawSectionTitle("4. SITUACIÓN OPERATIVA: BIEN ARCHIVADO (EN EL PADRÓN, SIN USO OPERATIVO)", 180);
            $box($ySec4, 22, [241, 245, 249]);
            $this->SetXY(14, $ySec4 + 2);
            $label(30, "Archivado el:", 4.5);
            $value(40, !empty($asset['archived_at']) ? date('d/m/Y H:i', strtotime($asset['archived_at'])) : '-', 0, 'B', 7.5, 4.5);
            $label(16, "Motivo:", 4.5);
            $value(96, $asset['archive_reason_name'] ?? '-', 1, '', 7.5, 4.5);
            $this->SetX(14);
            $label(30, "Registró:", 4.5);
            $value(152, $asset['archived_by_name'] ?? '-', 1, '', 7.5, 4.5);
            $this->SetX(14);
            $label(30, "Observación:", 4.5);
            $this->SetFont('Arial', '', 7.5);
            $this->SetTextColor(15, 23, 42);
            $this->fitBlock(152, 3.2, $this->c($asset['archive_observations'] ?? '-'), 2, 4.5);
        } else {
            $this->drawSectionTitle("4. SITUACIÓN OPERATIVA", 180);
            $box($ySec4, 22, [240, 253, 244]);
            $this->SetXY(14, $ySec4 + 3);
            $this->SetFont('Arial', 'B', 7.5);
            $this->SetTextColor(22, 101, 52);
            $this->Cell(30, 4, $this->c("ESTADO OPERATIVO:"), 0, 0);
            $value(152, "ACTIVO - Bien en uso, bajo la custodia del responsable indicado en la Sección 3.", 1, '', 7.5, 4);
            $this->SetX(14);
            $this->SetFont('Arial', 'I', 6.8);
            $this->SetTextColor(100, 116, 139);
            $this->Cell(182, 4, $this->c("Los datos administrativos y contables del bien se gestionan en AVALON."), 0, 1);
        }

        // ---------------------------------------------------------------------
        // 5. ACTA DE ASIGNACIÓN, CUSTODIA Y CONFORMIDAD
        // ---------------------------------------------------------------------
        $yLegal = 212;
        $this->drawSectionTitle("5. ACTA DE ASIGNACIÓN, CUSTODIA Y CONFORMIDAD", $yLegal);
        $yBoxLegal = $yLegal + 6;
        $box($yBoxLegal, 23);
        $this->SetXY(15, $yBoxLegal + 2);
        $this->SetFont('Arial', 'B', 6.8);
        $this->SetTextColor(71, 85, 105);
        $this->Cell(180, 3.5, $this->c("DECLARACIÓN JURADA DE ASIGNACIÓN Y RESPONSABILIDAD:"), 0, 1);
        $this->SetX(15);
        $this->SetFont('Arial', '', 6.7);
        $this->SetTextColor(51, 65, 85);
        $legalText = "El servidor público firmante declara bajo juramento haber recibido en la fecha el bien patrimonial detallado en la presente ficha técnica en el estado de conservación indicado, asumiendo la responsabilidad plena de su custodia, conservación y uso exclusivo para el cumplimiento de las labores institucionales encomendadas en EPS RIOJA S.A. Asimismo, se compromete a no trasladarlo de su sede física u oficina sin previa autorización escrita de la Unidad de Control Patrimonial.";
        $this->MultiCell(180, 3.4, $this->c($legalText), 0, 'J');

        // Firmas
        $yLine = $yBoxLegal + 45;
        $this->SetDrawColor(100, 116, 139);
        $this->SetLineWidth(0.3);
        $this->Line(25, $yLine, 95, $yLine);
        $this->Line(115, $yLine, 185, $yLine);

        $this->SetXY(25, $yLine + 1);
        $this->SetFont('Arial', 'B', 8);
        $this->SetTextColor(15, 23, 42);
        $this->Cell(70, 4, $this->c("FIRMA DEL SERVIDOR CUSTODIO"), 0, 1, 'C');
        $this->SetX(25);
        $this->SetFont('Arial', '', 7.5);
        $this->SetTextColor(71, 85, 105);
        $this->Cell(70, 3.5, $this->c($respName), 0, 1, 'C');
        $this->SetX(25);
        $this->SetFont('Arial', '', 7);
        $this->SetTextColor(100, 116, 139);
        $this->Cell(70, 3.5, $this->c("Cód.: " . ($asset['responsible_dni'] ?? '...............') . " | Cargo: " . ($asset['responsible_position'] ?? 'No especificado')), 0, 1, 'C');

        $this->SetXY(115, $yLine + 1);
        $this->SetFont('Arial', 'B', 8);
        $this->SetTextColor(15, 23, 42);
        $this->Cell(70, 4, $this->c("CONTROL PATRIMONIAL"), 0, 1, 'C');
        $this->SetX(115);
        $this->SetFont('Arial', '', 7.5);
        $this->SetTextColor(71, 85, 105);
        $this->Cell(70, 3.5, $this->c("Unidad de Control Patrimonial y Servicios"), 0, 1, 'C');
        $this->SetX(115);
        $this->SetFont('Arial', '', 7);
        $this->SetTextColor(100, 116, 139);
        $this->Cell(70, 3.5, $this->c("Oficina de Administración y Finanzas - EPS RIOJA S.A."), 0, 1, 'C');

        // Salida al navegador en modo Inline
        $fileName = 'ficha_patrimonial_' . $asset['custom_code'] . '.pdf';
        $this->Output('I', $fileName);
        exit;
    }
}
