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
            $this->Cell(110, 3.5, $this->c("Hoja 2: Valores Contables, Depreciación, Ingreso y Firmas"), 0, 1, 'L');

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
        // PÁGINA 1
        // =====================================================================
        $this->AddPage();

        // ---------------------------------------------------------------------
        // 1. IDENTIFICACIÓN Y REGISTRO DEL BIEN PATRIMONIAL
        // ---------------------------------------------------------------------
        $this->drawSectionTitle("1. IDENTIFICACIÓN Y REGISTRO DEL BIEN PATRIMONIAL", 42);

        $ySec1 = 48;
        $this->SetXY(12, $ySec1);

        // Cuadro de datos (Columna Izquierda: Ancho 128mm)
        $colW = 128;
        $this->SetDrawColor(226, 232, 240);
        $this->SetFillColor(248, 250, 252);
        $this->Rect(12, $ySec1, $colW, 46, 'F');
        $this->Rect(12, $ySec1, $colW, 46, 'D');

        // Fila 1: Código Patrimonial y Anterior
        $this->SetXY(14, $ySec1 + 2);
        $this->SetFont('Arial', 'B', 7.5);
        $this->SetTextColor(100, 116, 139);
        $this->Cell(28, 5, $this->c("Cód. Patrimonial:"), 0, 0);
        $this->SetFont('Arial', 'B', 10);
        $this->SetTextColor(13, 110, 253);
        $this->Cell(42, 5, $this->c($asset['custom_code']), 0, 0);

        $this->SetFont('Arial', 'B', 7.5);
        $this->SetTextColor(100, 116, 139);
        $this->Cell(24, 5, $this->c("Cód. Anterior:"), 0, 0);
        $this->SetFont('Arial', '', 8);
        $this->SetTextColor(15, 23, 42);
        $this->Cell(30, 5, $this->c($asset['previous_code'] ?? 'Ninguno'), 0, 1);

        // Fila 2: Denominación / Tipo
        $this->SetX(14);
        $this->SetFont('Arial', 'B', 7.5);
        $this->SetTextColor(100, 116, 139);
        $this->Cell(28, 5, $this->c("Tipo de Activo:"), 0, 0);
        $this->SetFont('Arial', 'B', 8);
        $this->SetTextColor(15, 23, 42);
        $this->fitBlock(96, 2.5, $this->c($asset['type']), 2, 5);   // Fase 3: hasta 2 líneas sin invadir la fila siguiente

        // Fila 3: Grupo Genérico
        $this->SetX(14);
        $this->SetFont('Arial', 'B', 7.5);
        $this->SetTextColor(100, 116, 139);
        $this->Cell(28, 5, $this->c("Grupo Genérico:"), 0, 0);
        $this->SetFont('Arial', '', 7.5);
        $this->SetTextColor(15, 23, 42);
        $grpTxt = (!empty($asset['group_code']) ? "[" . $asset['group_code'] . "] " : "") . ($asset['group_name'] ?? '-');
        $this->Cell(96, 5, $this->c($grpTxt), 0, 1);

        // Fila 4: Subgrupo
        $this->SetX(14);
        $this->SetFont('Arial', 'B', 7.5);
        $this->SetTextColor(100, 116, 139);
        $this->Cell(28, 5, $this->c("Subgrupo:"), 0, 0);
        $this->SetFont('Arial', '', 7.5);
        $this->SetTextColor(15, 23, 42);
        $subTxt = (!empty($asset['subgroup_code']) ? "[" . $asset['subgroup_code'] . "] " : "") . ($asset['subgroup_name'] ?? '-');
        $this->Cell(96, 5, $this->c($subTxt), 0, 1);

        // Fila 5: Correlativo y Estado
        $this->SetX(14);
        $this->SetFont('Arial', 'B', 7.5);
        $this->SetTextColor(100, 116, 139);
        $this->Cell(28, 5, $this->c("Correlativo:"), 0, 0);
        $this->SetFont('Courier', 'B', 8);
        $this->SetTextColor(15, 23, 42);
        $this->Cell(42, 5, $this->c($asset['correlative'] ?? '-'), 0, 0);

        $this->SetFont('Arial', 'B', 7.5);
        $this->SetTextColor(100, 116, 139);
        $this->Cell(24, 5, $this->c("Estado Físico:"), 0, 0);

        $status = $asset['asset_status'] ?? 'Bueno';
        if ($status === 'Bueno') {
            $this->SetTextColor(22, 101, 52);
            $this->SetFillColor(220, 252, 231);
        } elseif ($status === 'Regular') {
            $this->SetTextColor(30, 64, 175);
            $this->SetFillColor(219, 234, 254);
        } elseif ($status === 'Malo') {
            $this->SetTextColor(154, 52, 18);
            $this->SetFillColor(254, 243, 199);
        } else {
            $this->SetTextColor(153, 27, 27);
            $this->SetFillColor(254, 226, 226);
        }
        $this->SetFont('Arial', 'B', 8);
        $this->Cell(26, 5, $this->c($status), 0, 1, 'C', true);

        // Cuadro de Fotografía Principal (Columna Derecha: Ancho 55mm)
        $photoBoxX = 143;
        $photoBoxW = 55;
        $photoBoxH = 46;
        $this->SetDrawColor(203, 213, 225);
        $this->SetFillColor(248, 250, 252);
        $this->Rect($photoBoxX, $ySec1, $photoBoxW, $photoBoxH, 'F');
        $this->Rect($photoBoxX, $ySec1, $photoBoxW, $photoBoxH, 'D');

        $photoPath = '';
        if (!empty($asset['main_photo'])) {
            $cleanedPhoto = str_replace(ASSET_URL_PREFIX, '', $asset['main_photo']);
            $photoPath = PUBLIC_DIR . $cleanedPhoto;
        }

        // Fase 3: las fotos WebP (aceptadas por la carga) hacían fallar el PDF; safeImage las convierte
        if (!empty($photoPath) && $this->safeImage($photoPath, $photoBoxX + 1.5, $ySec1 + 1.5, $photoBoxW - 3, $photoBoxH - 3)) {
            // foto dibujada
        } else {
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
        $this->SetDrawColor(226, 232, 240);
        $this->SetFillColor(248, 250, 252);
        $this->Rect(12, $ySec2, 186, 36, 'F');
        $this->Rect(12, $ySec2, 186, 36, 'D');

        // Fila 1: Marca, Modelo, Serie
        $this->SetXY(14, $ySec2 + 2);
        $this->SetFont('Arial', 'B', 7.5);
        $this->SetTextColor(100, 116, 139);
        $this->Cell(14, 4.5, $this->c("Marca:"), 0, 0);
        $this->SetFont('Arial', '', 8);
        $this->SetTextColor(15, 23, 42);
        $this->Cell(48, 4.5, $this->c($asset['brand'] ?? 'S/M'), 0, 0);

        $this->SetFont('Arial', 'B', 7.5);
        $this->SetTextColor(100, 116, 139);
        $this->Cell(14, 4.5, $this->c("Modelo:"), 0, 0);
        $this->SetFont('Arial', '', 8);
        $this->SetTextColor(15, 23, 42);
        $this->Cell(48, 4.5, $this->c($asset['model'] ?? 'S/M'), 0, 0);

        $this->SetFont('Arial', 'B', 7.5);
        $this->SetTextColor(100, 116, 139);
        $this->Cell(16, 4.5, $this->c("N° Serie:"), 0, 0);
        $this->SetFont('Courier', 'B', 8);
        $this->SetTextColor(15, 23, 42);
        $this->Cell(42, 4.5, $this->c($asset['serial_number'] ?? 'S/N'), 0, 1);

        // Divisoria
        $this->SetDrawColor(226, 232, 240);
        $this->Line(14, $ySec2 + 8, 196, $ySec2 + 8);

        // Características
        $this->SetXY(14, $ySec2 + 9.5);
        $this->SetFont('Arial', 'B', 7.5);
        $this->SetTextColor(100, 116, 139);
        $this->Cell(182, 3.5, $this->c("Características Particulares:"), 0, 1);

        $this->SetX(14);
        $this->SetFont('Arial', '', 7.2);
        $this->SetTextColor(30, 41, 59);
        $charTxt = !empty($asset['characteristics']) ? $asset['characteristics'] : 'Ninguna característica particular registrada.';
        $this->fitBlock(182, 3.8, $this->c($charTxt), 2);   // Fase 3: antes un texto largo se montaba sobre "Observaciones"

        // Observaciones
        $this->SetXY(14, $ySec2 + 22.5);
        $this->SetFont('Arial', 'B', 7.5);
        $this->SetTextColor(100, 116, 139);
        $this->Cell(182, 3.5, $this->c("Observaciones Generales:"), 0, 1);

        $this->SetX(14);
        $this->SetFont('Arial', '', 7.2);
        $this->SetTextColor(30, 41, 59);
        $obsTxt = !empty($asset['observations']) ? $asset['observations'] : 'Ninguna observación registrada.';
        $this->fitBlock(182, 3.8, $this->c($obsTxt), 3);    // Fase 3: antes un texto largo invadía la sección 3

        // ---------------------------------------------------------------------
        // 3. ASIGNACIÓN INSTITUCIONAL, CUSTODIA Y UBICACIÓN
        // ---------------------------------------------------------------------
        $this->drawSectionTitle("3. ASIGNACIÓN INSTITUCIONAL, CUSTODIA Y UBICACIÓN", 144);

        $ySec3 = 150;
        $this->SetDrawColor(226, 232, 240);
        $this->SetFillColor(248, 250, 252);
        $this->Rect(12, $ySec3, 186, 32, 'F');
        $this->Rect(12, $ySec3, 186, 32, 'D');

        // Responsable y DNI
        $this->SetXY(14, $ySec3 + 2);
        $this->SetFont('Arial', 'B', 7.5);
        $this->SetTextColor(100, 116, 139);
        $this->Cell(28, 5, $this->c("Servidor Custodio:"), 0, 0);
        $this->SetFont('Arial', 'B', 8.5);
        $this->SetTextColor(15, 23, 42);
        $respName = !empty($asset['responsible_name']) ? trim($asset['responsible_name']) : 'No asignado';
        $this->Cell(96, 5, $this->c($respName), 0, 0);

        $this->SetFont('Arial', 'B', 7.5);
        $this->SetTextColor(100, 116, 139);
        $this->Cell(16, 5, $this->c("DNI / Cód:"), 0, 0);
        $this->SetFont('Arial', 'B', 8);
        $this->SetTextColor(15, 23, 42);
        $this->Cell(42, 5, $this->c($asset['responsible_dni'] ?? '-'), 0, 1);

        // Cargo del Custodio
        $this->SetX(14);
        $this->SetFont('Arial', 'B', 7.5);
        $this->SetTextColor(100, 116, 139);
        $this->Cell(28, 5, $this->c("Cargo Oficial:"), 0, 0);
        $this->SetFont('Arial', '', 7.5);
        $this->SetTextColor(15, 23, 42);
        $this->Cell(154, 5, $this->c($asset['responsible_position'] ?? 'No especificado'), 0, 1);

        // Área / Oficina
        $this->SetX(14);
        $this->SetFont('Arial', 'B', 7.5);
        $this->SetTextColor(100, 116, 139);
        $this->Cell(28, 5, $this->c("Unidad Orgánica / Área:"), 0, 0);
        $this->SetFont('Arial', '', 7.5);
        $this->SetTextColor(15, 23, 42);
        $offTxt = (!empty($asset['office_code']) ? "[" . $asset['office_code'] . "] " : "") . ($asset['office_name'] ?? '-');
        $this->Cell(154, 5, $this->c($offTxt), 0, 1);

        // Sede y Financiamiento
        $this->SetX(14);
        $this->SetFont('Arial', 'B', 7.5);
        $this->SetTextColor(100, 116, 139);
        $this->Cell(28, 5, $this->c("Sede / Localidad:"), 0, 0);
        $this->SetFont('Arial', '', 7.5);
        $this->SetTextColor(15, 23, 42);
        $locTxt = ($asset['location_name'] ?? '-') . (!empty($asset['location_address']) ? " (" . $asset['location_address'] . ")" : "");
        $this->Cell(96, 5, $this->c($locTxt), 0, 0);

        $this->SetFont('Arial', 'B', 7.5);
        $this->SetTextColor(100, 116, 139);
        $this->Cell(22, 5, $this->c("Financiamiento:"), 0, 0);
        $this->SetFont('Arial', '', 7.5);
        $this->SetTextColor(15, 23, 42);
        $fundTxt = (!empty($asset['funding_code']) ? "[" . $asset['funding_code'] . "] " : "") . ($asset['funding_name'] ?? '-');
        $this->Cell(36, 5, $this->c($fundTxt), 0, 1);

        // ---------------------------------------------------------------------
        // 4. CLASIFICACIÓN SUNASS Y MARCO REGULATORIO
        // ---------------------------------------------------------------------
        $this->drawSectionTitle("4. CLASIFICACIÓN SUNASS Y MARCO REGULATORIO", 186);

        $ySec4 = 192;
        $this->SetDrawColor(226, 232, 240);
        $this->SetFillColor(248, 250, 252);
        $this->Rect(12, $ySec4, 186, 26, 'F');
        $this->Rect(12, $ySec4, 186, 26, 'D');

        // Clase SUNASS y Descripción
        $this->SetXY(14, $ySec4 + 2);
        $this->SetFont('Arial', 'B', 7.5);
        $this->SetTextColor(100, 116, 139);
        $this->Cell(28, 5, $this->c("Clase SUNASS:"), 0, 0);
        $this->SetFont('Arial', '', 7.5);
        $this->SetTextColor(15, 23, 42);
        $sunassTxt = (!empty($asset['sunass_class']) ? "[" . $asset['sunass_class'] . "] " : "") . ($asset['sunass_class_desc'] ?? '-');
        $this->Cell(154, 5, $this->c($sunassTxt), 0, 1);

        // Tipo de Servicio y Modalidad de Origen
        $this->SetX(14);
        $this->SetFont('Arial', 'B', 7.5);
        $this->SetTextColor(100, 116, 139);
        $this->Cell(28, 5, $this->c("Tipo de Servicio:"), 0, 0);
        $this->SetFont('Arial', '', 7.5);
        $this->SetTextColor(15, 23, 42);
        $this->Cell(64, 5, $this->c($asset['service_type'] ?? '-'), 0, 0);

        $this->SetFont('Arial', 'B', 7.5);
        $this->SetTextColor(100, 116, 139);
        $this->Cell(28, 5, $this->c("Modalidad Origen:"), 0, 0);
        $this->SetFont('Arial', '', 7.5);
        $this->SetTextColor(15, 23, 42);
        $this->Cell(62, 5, $this->c($asset['origin_modality'] ?? '-'), 0, 1);

        // Tipo Regulatorio y SNT
        $this->SetX(14);
        $this->SetFont('Arial', 'B', 7.5);
        $this->SetTextColor(100, 116, 139);
        $this->Cell(28, 5, $this->c("Tipo Regulatorio:"), 0, 0);
        $this->SetFont('Arial', '', 7.5);
        $this->SetTextColor(15, 23, 42);
        $this->Cell(64, 5, $this->c($asset['regulatory_type'] ?? '-'), 0, 0);

        $this->SetFont('Arial', 'B', 7.5);
        $this->SetTextColor(100, 116, 139);
        $this->Cell(28, 5, $this->c("Cód. Tipo SNT:"), 0, 0);
        $this->SetFont('Arial', '', 7.5);
        $this->SetTextColor(15, 23, 42);
        $this->Cell(62, 5, $this->c($asset['snt_type_code'] ?? '-'), 0, 1);

        // =====================================================================
        // PÁGINA 2
        // =====================================================================
        $this->AddPage();

        // ---------------------------------------------------------------------
        // 5. INFORMACIÓN CONTABLE Y VALORES PATRIMONIALES
        // ---------------------------------------------------------------------
        $this->drawSectionTitle("5. INFORMACIÓN CONTABLE Y VALORES PATRIMONIALES", 24);

        $ySec5 = 30;
        $this->SetDrawColor(226, 232, 240);
        $this->SetFillColor(248, 250, 252);
        $this->Rect(12, $ySec5, 186, 38, 'F');
        $this->Rect(12, $ySec5, 186, 38, 'D');

        // Fila C.C. y Cuenta Activo
        $this->SetXY(14, $ySec5 + 2);
        $this->SetFont('Arial', 'B', 7.5);
        $this->SetTextColor(100, 116, 139);
        $this->Cell(28, 4.5, $this->c("Centro de Costo:"), 0, 0);
        $this->SetFont('Arial', '', 7.5);
        $this->SetTextColor(15, 23, 42);
        $ccTxt = (!empty($asset['cost_center_code']) ? "[" . $asset['cost_center_code'] . "] " : "") . ($asset['cost_center_desc'] ?? '-');
        $this->Cell(154, 4.5, $this->c($ccTxt), 0, 1);

        $this->SetX(14);
        $this->SetFont('Arial', 'B', 7.5);
        $this->SetTextColor(100, 116, 139);
        $this->Cell(28, 4.5, $this->c("Cuenta Activo (33):"), 0, 0);
        $this->SetFont('Arial', '', 7.5);
        $this->SetTextColor(15, 23, 42);
        $ctaTxt = (!empty($asset['asset_account']) ? "[" . $asset['asset_account'] . "] " : "") . ($asset['asset_account_desc'] ?? '-');
        $this->Cell(154, 4.5, $this->c($ctaTxt), 0, 1);

        $this->SetX(14);
        $this->SetFont('Arial', 'B', 7.5);
        $this->SetTextColor(100, 116, 139);
        $this->Cell(28, 4.5, $this->c("Clase Contable:"), 0, 0);
        $this->SetFont('Arial', '', 7.5);
        $this->SetTextColor(15, 23, 42);
        $this->Cell(154, 4.5, $this->c($asset['accounting_class'] ?? '-'), 0, 1);

        // Tabla de Valores Financieros (5 columnas)
        $yValTab = $ySec5 + 18;
        $valColW = 182 / 5;
        $this->SetXY(14, $yValTab);

        $this->SetFillColor(241, 245, 249);
        $this->SetFont('Arial', 'B', 6.8);
        $this->SetTextColor(71, 85, 105);
        $this->Cell($valColW, 5, $this->c("COSTO HISTÓRICO"), 1, 0, 'C', true);
        $this->Cell($valColW, 5, $this->c("MEJORAS / AJUSTES"), 1, 0, 'C', true);
        $this->Cell($valColW, 5, $this->c("VALOR EN LIBROS"), 1, 0, 'C', true);
        $this->Cell($valColW, 5, $this->c("VALOR RESIDUAL"), 1, 0, 'C', true);
        $this->SetFillColor(219, 234, 254);
        $this->SetTextColor(30, 64, 175);
        $this->Cell($valColW, 5, $this->c("VALOR NETO"), 1, 1, 'C', true);

        // Fila valores
        $this->SetX(14);
        $this->SetFont('Arial', 'B', 7.5);
        $this->SetTextColor(15, 23, 42);
        $this->Cell($valColW, 6, $this->c("S/. " . number_format((float)($asset['historical_cost'] ?? 0), 2)), 1, 0, 'C');
        $this->Cell($valColW, 6, $this->c("S/. " . number_format((float)($asset['improvements'] ?? 0), 2)), 1, 0, 'C');
        $this->Cell($valColW, 6, $this->c("S/. " . number_format((float)($asset['book_value'] ?? 0), 2)), 1, 0, 'C');
        $this->Cell($valColW, 6, $this->c("S/. " . number_format((float)($asset['residual_value'] ?? 0), 2)), 1, 0, 'C');
        $this->SetFont('Arial', 'B', 8);
        $this->SetTextColor(22, 101, 52);
        $this->Cell($valColW, 6, $this->c("S/. " . number_format((float)($asset['net_value'] ?? 0), 2)), 1, 1, 'C');

        // ---------------------------------------------------------------------
        // 6. DEPRECIACIÓN Y AMORTIZACIÓN
        // ---------------------------------------------------------------------
        $this->drawSectionTitle("6. DEPRECIACIÓN Y AMORTIZACIÓN", 72);

        $ySec6 = 78;
        $this->SetDrawColor(226, 232, 240);
        $this->SetFillColor(248, 250, 252);
        $this->Rect(12, $ySec6, 186, 27, 'F');
        $this->Rect(12, $ySec6, 186, 27, 'D');

        // Fila 1: Vida Útil, % Dep, C.C. Imputación
        $this->SetXY(14, $ySec6 + 2);
        $this->SetFont('Arial', 'B', 7.5);
        $this->SetTextColor(100, 116, 139);
        $this->Cell(24, 4.5, $this->c("Vida Útil:"), 0, 0);
        $this->SetFont('Arial', 'B', 7.5);
        $this->SetTextColor(15, 23, 42);
        $this->Cell(36, 4.5, $this->c(($asset['useful_life'] ?? 0) . " años"), 0, 0);

        $this->SetFont('Arial', 'B', 7.5);
        $this->SetTextColor(100, 116, 139);
        $this->Cell(24, 4.5, $this->c("% Dep. Anual:"), 0, 0);
        $this->SetFont('Arial', 'B', 7.5);
        $this->SetTextColor(15, 23, 42);
        $this->Cell(36, 4.5, $this->c(number_format((float)($asset['depreciation_percentage'] ?? 0), 2) . " %"), 0, 0);

        $this->SetFont('Arial', 'B', 7.5);
        $this->SetTextColor(100, 116, 139);
        $this->Cell(28, 4.5, $this->c("C.C. Depreciación:"), 0, 0);
        $this->SetFont('Arial', '', 7.5);
        $this->SetTextColor(15, 23, 42);
        $this->Cell(34, 4.5, $this->c($asset['depreciation_cost_center'] ?? '-'), 0, 1);

        // Fila 2: Cta 39 y Cta 68
        $this->SetX(14);
        $this->SetFont('Arial', 'B', 7.5);
        $this->SetTextColor(100, 116, 139);
        $this->Cell(24, 4.5, $this->c("Cta. Deprec. 39:"), 0, 0);
        $this->SetFont('Arial', '', 7.5);
        $this->SetTextColor(15, 23, 42);
        $this->Cell(66, 4.5, $this->c($asset['depreciation_account_39'] ?? '-'), 0, 0);

        $this->SetFont('Arial', 'B', 7.5);
        $this->SetTextColor(100, 116, 139);
        $this->Cell(28, 4.5, $this->c("Cta. Gasto Dep. 68:"), 0, 0);
        $this->SetFont('Arial', '', 7.5);
        $this->SetTextColor(15, 23, 42);
        $this->Cell(64, 4.5, $this->c($asset['depreciation_account_68'] ?? '-'), 0, 1);

        // Fila 3: Dep. Acumulada, Ejercicio, Última Fecha
        $this->SetX(14);
        $this->SetFont('Arial', 'B', 7.5);
        $this->SetTextColor(100, 116, 139);
        $this->Cell(24, 4.5, $this->c("Dep. Acumulada:"), 0, 0);
        $this->SetFont('Arial', 'B', 7.5);
        $this->SetTextColor(185, 28, 28);
        $this->Cell(36, 4.5, $this->c("S/. " . number_format((float)($asset['accumulated_depreciation_prior'] ?? 0), 2)), 0, 0);

        $this->SetFont('Arial', 'B', 7.5);
        $this->SetTextColor(100, 116, 139);
        $this->Cell(24, 4.5, $this->c("Dep. Ejercicio:"), 0, 0);
        $this->SetFont('Arial', 'B', 7.5);
        $this->SetTextColor(185, 28, 28);
        $this->Cell(36, 4.5, $this->c("S/. " . number_format((float)($asset['current_depreciation'] ?? 0), 2)), 0, 0);

        $this->SetFont('Arial', 'B', 7.5);
        $this->SetTextColor(100, 116, 139);
        $this->Cell(28, 4.5, $this->c("Última F. Deprec.:"), 0, 0);
        $this->SetFont('Arial', '', 7.5);
        $this->SetTextColor(15, 23, 42);
        $lastDepDate = self::fmtDate($asset['last_depreciation_date'] ?? null);
        $this->Cell(34, 4.5, $this->c($lastDepDate), 0, 1);

        // ---------------------------------------------------------------------
        // 7. MOVIMIENTO DE INGRESO, FECHAS Y CONDICIONES ESPECIALES
        // ---------------------------------------------------------------------
        $this->drawSectionTitle("7. MOVIMIENTO DE INGRESO, FECHAS Y BANDERAS", 109);

        $ySec7 = 115;
        $this->SetDrawColor(226, 232, 240);
        $this->SetFillColor(248, 250, 252);
        $this->Rect(12, $ySec7, 186, 28, 'F');
        $this->Rect(12, $ySec7, 186, 28, 'D');

        // Fila 1: Fechas
        $this->SetXY(14, $ySec7 + 2);
        $this->SetFont('Arial', 'B', 7.5);
        $this->SetTextColor(100, 116, 139);
        $this->Cell(24, 4.5, $this->c("Fecha Ingreso:"), 0, 0);
        $this->SetFont('Arial', '', 7.5);
        $this->SetTextColor(15, 23, 42);
        $entryDate = self::fmtDate($asset['entry_date'] ?? null);
        $this->Cell(36, 4.5, $this->c($entryDate), 0, 0);

        $this->SetFont('Arial', 'B', 7.5);
        $this->SetTextColor(100, 116, 139);
        $this->Cell(24, 4.5, $this->c("Fecha Alta:"), 0, 0);
        $this->SetFont('Arial', '', 7.5);
        $this->SetTextColor(15, 23, 42);
        $acqDate = self::fmtDate($asset['acquisition_date'] ?? null);
        $this->Cell(36, 4.5, $this->c($acqDate), 0, 0);

        $this->SetFont('Arial', 'B', 7.5);
        $this->SetTextColor(100, 116, 139);
        $this->Cell(28, 4.5, $this->c("Fecha Entrega:"), 0, 0);
        $this->SetFont('Arial', '', 7.5);
        $this->SetTextColor(15, 23, 42);
        $delDate = self::fmtDate($asset['delivery_date'] ?? null);
        $this->Cell(34, 4.5, $this->c($delDate), 0, 1);

        // Fila 2: Documentos de ingreso
        $this->SetX(14);
        $this->SetFont('Arial', 'B', 7.5);
        $this->SetTextColor(100, 116, 139);
        $this->Cell(24, 4.5, $this->c("Tipo Ingreso:"), 0, 0);
        $this->SetFont('Arial', '', 7.5);
        $this->SetTextColor(15, 23, 42);
        $this->Cell(36, 4.5, $this->c($asset['entry_type'] ?? '-'), 0, 0);

        $this->SetFont('Arial', 'B', 7.5);
        $this->SetTextColor(100, 116, 139);
        $this->Cell(24, 4.5, $this->c("Doc. Ingreso:"), 0, 0);
        $this->SetFont('Arial', '', 7.5);
        $this->SetTextColor(15, 23, 42);
        $this->Cell(36, 4.5, $this->c($asset['entry_document'] ?? '-'), 0, 0);

        $this->SetFont('Arial', 'B', 7.5);
        $this->SetTextColor(100, 116, 139);
        $this->Cell(28, 4.5, $this->c("N° Doc. Ingreso:"), 0, 0);
        $this->SetFont('Arial', '', 7.5);
        $this->SetTextColor(15, 23, 42);
        $this->Cell(34, 4.5, $this->c($asset['entry_document_number'] ?? '-'), 0, 1);

        // Fila 3: Banderas
        $this->SetX(14);
        $this->SetFont('Arial', 'B', 7.5);
        $this->SetTextColor(100, 116, 139);
        $this->Cell(24, 5, $this->c("Condiciones:"), 0, 0);

        $flagW = 38;
        $this->SetFont('Arial', '', 7.2);
        $flags = [
            'Asegurado' => !empty($asset['is_insured']),
            'Revaluado' => !empty($asset['is_revalued']),
            'En Curso' => !empty($asset['is_in_progress']),
            'Excluido ABC' => !empty($asset['is_excluded_abc'])
        ];
        foreach ($flags as $fLabel => $fVal) {
            if ($fVal) {
                $this->SetTextColor(22, 101, 52);
                $this->Cell($flagW, 5, $this->c("[ X ] " . $fLabel), 0, 0);
            } else {
                $this->SetTextColor(148, 163, 184);
                $this->Cell($flagW, 5, $this->c("[   ] " . $fLabel), 0, 0);
            }
        }
        $this->Ln();

        // ---------------------------------------------------------------------
        // 8. SITUACIÓN PATRIMONIAL / INFORMACIÓN DE BAJA
        // ---------------------------------------------------------------------
        $isDischarged = self::fmtDate($asset['discharge_date'] ?? null) !== '-' || !empty($asset['discharge_reason']);

        if ($isDischarged) {
            $this->SetY(147);
            $this->SetX(12);
            $this->SetFillColor(220, 38, 38);
            $this->SetTextColor(255, 255, 255);
            $this->SetFont('Arial', 'B', 8);
            $this->Cell(186, 5.2, $this->c("  8. INFORMACIÓN DE BAJA PATRIMONIAL (ACTIVO RETIRADO)"), 0, 1, 'L', true);
            
            $ySec8 = 153;
            $this->SetDrawColor(254, 202, 202);
            $this->SetFillColor(254, 242, 242);
            $this->Rect(12, $ySec8, 186, 22, 'F');
            $this->Rect(12, $ySec8, 186, 22, 'D');

            $this->SetXY(14, $ySec8 + 2);
            $this->SetFont('Arial', 'B', 7.5);
            $this->SetTextColor(153, 27, 27);
            $this->Cell(24, 4.5, $this->c("Fecha de Baja:"), 0, 0);
            $this->SetFont('Arial', 'B', 7.5);
            $this->SetTextColor(15, 23, 42);
            $disDate = self::fmtDate($asset['discharge_date'] ?? null);
            $this->Cell(40, 4.5, $this->c($disDate), 0, 0);

            $this->SetFont('Arial', 'B', 7.5);
            $this->SetTextColor(153, 27, 27);
            $this->Cell(28, 4.5, $this->c("Motivo / Causal:"), 0, 0);
            $this->SetFont('Arial', '', 7.5);
            $this->SetTextColor(15, 23, 42);
            // Fase 3: si la causal se guardó por nombre, no repetirla ("[ROBO] ROBO")
            $drName = (string)($asset['discharge_reason_name'] ?? '');
            $disReason = (!empty($asset['discharge_reason']) ? "[" . $asset['discharge_reason'] . "] " : "") . ($drName !== (string)($asset['discharge_reason'] ?? '') ? $drName : '');
            $this->Cell(90, 4.5, $this->c($disReason), 0, 1);

            $this->SetX(14);
            $this->SetFont('Arial', 'B', 7.5);
            $this->SetTextColor(153, 27, 27);
            $this->Cell(24, 4.5, $this->c("Doc. de Baja:"), 0, 0);
            $this->SetFont('Arial', '', 7.5);
            $this->SetTextColor(15, 23, 42);
            $this->Cell(40, 4.5, $this->c($asset['discharge_document'] ?? '-'), 0, 0);

            $this->SetFont('Arial', 'B', 7.5);
            $this->SetTextColor(153, 27, 27);
            $this->Cell(28, 4.5, $this->c("Obs. de Baja:"), 0, 0);
            $this->SetFont('Arial', '', 7.5);
            $this->SetTextColor(15, 23, 42);
            $this->fitBlock(90, 3.2, $this->c($asset['discharge_observations'] ?? '-'), 4, 4.5);   // Fase 3: texto largo en hasta 4 líneas dentro del recuadro
        } else {
            $this->drawSectionTitle("8. SITUACIÓN PATRIMONIAL ACTUAL", 147);
            $ySec8 = 153;
            $this->SetDrawColor(226, 232, 240);
            $this->SetFillColor(240, 253, 244);
            $this->Rect(12, $ySec8, 186, 12, 'F');
            $this->Rect(12, $ySec8, 186, 12, 'D');

            $this->SetXY(14, $ySec8 + 2.5);
            $this->SetFont('Arial', 'B', 7.5);
            $this->SetTextColor(22, 101, 52);
            $this->Cell(30, 4, $this->c("ESTADO OPERATIVO:"), 0, 0);
            $this->SetFont('Arial', '', 7.5);
            $this->SetTextColor(15, 23, 42);
            $this->Cell(152, 4, $this->c("ACTIVO VIGENTE EN CUSTODIA - El bien no cuenta con registros de causal de baja patrimonial."), 0, 1);

            $this->SetX(14);
            $this->SetFont('Arial', 'I', 6.8);
            $this->SetTextColor(100, 116, 139);
            $this->Cell(182, 3.5, $this->c("La custodia física y administrativa corresponde al servidor público asignado en la Sección 3."), 0, 1);
        }

        // ---------------------------------------------------------------------
        // 9. ACTA DE ASIGNACIÓN, CUSTODIA Y CONFORMIDAD
        // ---------------------------------------------------------------------
        $yLegal = $isDischarged ? 179 : 169;
        $this->drawSectionTitle("9. ACTA DE ASIGNACIÓN, CUSTODIA Y CONFORMIDAD", $yLegal);

        $yBoxLegal = $yLegal + 6;
        $this->SetDrawColor(226, 232, 240);
        $this->SetFillColor(248, 250, 252);
        $this->Rect(12, $yBoxLegal, 186, 23, 'F');
        $this->Rect(12, $yBoxLegal, 186, 23, 'D');

        $this->SetXY(15, $yBoxLegal + 2);
        $this->SetFont('Arial', 'B', 6.8);
        $this->SetTextColor(71, 85, 105);
        $this->Cell(180, 3.5, $this->c("DECLARACIÓN JURADA DE ASIGNACIÓN Y RESPONSABILIDAD:"), 0, 1);

        $this->SetX(15);
        $this->SetFont('Arial', '', 6.7);
        $this->SetTextColor(51, 65, 85);
        $legalText = "El servidor público firmante declara bajo juramento haber recibido en la fecha el bien patrimonial detallado en la presente ficha técnica en el estado de conservación indicado, asumiendo la responsabilidad plena de su custodia, conservación y uso exclusivo para el cumplimiento de las labores institucionales encomendadas en EPS RIOJA S.A. Asimismo, se compromete a no trasladarlo de su sede física u oficina sin previa autorización escrita de la Unidad de Control Patrimonial.";
        $this->MultiCell(180, 3.4, $this->c($legalText), 0, 'J');

        // Bloque de Firmas
        $yFirmas = $yBoxLegal + 27;

        // Firma Izquierda: Custodio
        $this->SetDrawColor(100, 116, 139);
        $this->SetLineWidth(0.3);
        $this->Line(25, $yFirmas + 25, 95, $yFirmas + 25);

        $this->SetXY(25, $yFirmas + 26);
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
        $this->Cell(70, 3.5, $this->c("DNI: " . ($asset['responsible_dni'] ?? '...............') . " | Cargo: " . ($asset['responsible_position'] ?? 'No especificado')), 0, 1, 'C');

        // Firma Derecha: Control Patrimonial
        $this->Line(115, $yFirmas + 25, 185, $yFirmas + 25);

        $this->SetXY(115, $yFirmas + 26);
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
