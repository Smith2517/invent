<?php

namespace App\Services;

/**
 * Fase 8 · Generador local de códigos QR (ISO/IEC 18004), sin servicios externos ni dependencias.
 *
 * Alcance acotado a lo que INVENT necesita: modo byte (UTF-8), nivel de corrección M y versiones 1 a 6
 * (hasta 106 bytes; el código patrimonial admite hasta 50). Elige automáticamente la versión mínima y la mejor
 * máscara (penalizaciones de la norma). La salida es una matriz de módulos o un PNG (GD).
 *
 * Verificado con un decodificador independiente (jsQR) para códigos reales del padrón (ver INFORME_FASE_8).
 */
class QrEncoder
{
    /** Versión => [tamaño, ECC por bloque, bloques, centros de patrones de alineación]. Nivel M. */
    private const VERSIONS = [
        1 => [21, 10, 1, []],
        2 => [25, 16, 1, [6, 18]],
        3 => [29, 26, 1, [6, 22]],
        4 => [33, 18, 2, [6, 26]],
        5 => [37, 24, 2, [6, 30]],
        6 => [41, 16, 4, [6, 34]],
    ];
    /** Total de codewords por versión */
    private const TOTAL = [1 => 26, 2 => 44, 3 => 70, 4 => 100, 5 => 134, 6 => 172];

    private int $size = 0;
    /** @var array<int, array<int, bool>> */
    private array $modules = [];
    /** @var array<int, array<int, bool>> */
    private array $isFunction = [];

    /** Matriz de módulos (true = oscuro) para el texto dado */
    public static function matrix(string $text): array
    {
        return (new self())->encode($text);
    }

    /** PNG del QR: $scale píxeles por módulo y margen (zona de silencio) de 4 módulos */
    public static function png(string $text, int $scale = 8): string
    {
        $m = self::matrix($text);
        $n = count($m);
        $border = 4;
        $px = ($n + 2 * $border) * $scale;
        $img = imagecreate($px, $px);
        $white = imagecolorallocate($img, 255, 255, 255);
        $black = imagecolorallocate($img, 0, 0, 0);
        imagefill($img, 0, 0, $white);
        for ($y = 0; $y < $n; $y++) {
            for ($x = 0; $x < $n; $x++) {
                if ($m[$y][$x]) {
                    $x0 = ($x + $border) * $scale;
                    $y0 = ($y + $border) * $scale;
                    imagefilledrectangle($img, $x0, $y0, $x0 + $scale - 1, $y0 + $scale - 1, $black);
                }
            }
        }
        ob_start();
        imagepng($img);
        imagedestroy($img);
        return (string)ob_get_clean();
    }

    private function encode(string $text): array
    {
        $bytes = array_values(unpack('C*', $text) ?: []);
        $len = count($bytes);
        $version = null;
        foreach (self::VERSIONS as $v => [, $ecc, $blocks]) {
            $dataCw = self::TOTAL[$v] - $ecc * $blocks;
            if (4 + 8 + 8 * $len <= $dataCw * 8) {
                $version = $v;
                break;
            }
        }
        if ($version === null) {
            throw new \InvalidArgumentException('Texto demasiado largo para el QR (máximo 106 bytes).');
        }
        [$size, $ecc, $blocks, $align] = self::VERSIONS[$version];
        $dataCw = self::TOTAL[$version] - $ecc * $blocks;

        // Flujo de bits: modo byte (0100), longitud (8 bits en v1-9), datos, terminador, relleno
        $bits = [];
        $put = function (int $val, int $n) use (&$bits) {
            for ($i = $n - 1; $i >= 0; $i--) {
                $bits[] = ($val >> $i) & 1;
            }
        };
        $put(0b0100, 4);
        $put($len, 8);
        foreach ($bytes as $b) {
            $put($b, 8);
        }
        $cap = $dataCw * 8;
        $put(0, min(4, $cap - count($bits)));
        while (count($bits) % 8 !== 0) {
            $bits[] = 0;
        }
        for ($pad = 0xEC; count($bits) < $cap; $pad ^= 0xEC ^ 0x11) {
            $put($pad, 8);
        }
        $data = [];
        foreach (array_chunk($bits, 8) as $chunk) {
            $data[] = bindec(implode('', $chunk));
        }

        // Bloques con ECC Reed-Solomon e intercalado (todos los bloques de estas versiones tienen igual longitud)
        $per = intdiv($dataCw, $blocks);
        $divisor = self::rsDivisor($ecc);
        $dataBlocks = [];
        $eccBlocks = [];
        for ($b = 0; $b < $blocks; $b++) {
            $chunk = array_slice($data, $b * $per, $per);
            $dataBlocks[] = $chunk;
            $eccBlocks[] = self::rsRemainder($chunk, $divisor);
        }
        $final = [];
        for ($i = 0; $i < $per; $i++) {
            foreach ($dataBlocks as $blk) {
                $final[] = $blk[$i];
            }
        }
        for ($i = 0; $i < $ecc; $i++) {
            foreach ($eccBlocks as $blk) {
                $final[] = $blk[$i];
            }
        }

        // Patrones de función
        $this->size = $size;
        $this->modules = array_fill(0, $size, array_fill(0, $size, false));
        $this->isFunction = array_fill(0, $size, array_fill(0, $size, false));
        for ($i = 0; $i < $size; $i++) {
            $this->setFunction(6, $i, $i % 2 === 0);
            $this->setFunction($i, 6, $i % 2 === 0);
        }
        $this->finder(3, 3);
        $this->finder($size - 4, 3);
        $this->finder(3, $size - 4);
        $last = count($align) - 1;
        foreach ($align as $i => $ax) {
            foreach ($align as $j => $ay) {
                if (($i === 0 && $j === 0) || ($i === 0 && $j === $last) || ($i === $last && $j === 0)) {
                    continue;
                }
                $this->alignment($ax, $ay);
            }
        }
        $this->formatBits(0);   // reserva las áreas de formato (se reescriben con la máscara elegida)

        // Ubicación de los datos en zigzag
        $i = 0;
        $total = count($final) * 8;
        for ($right = $size - 1; $right >= 1; $right -= 2) {
            if ($right === 6) {
                $right = 5;
            }
            for ($vert = 0; $vert < $size; $vert++) {
                for ($j = 0; $j < 2; $j++) {
                    $x = $right - $j;
                    $upward = (($right + 1) & 2) === 0;
                    $y = $upward ? $size - 1 - $vert : $vert;
                    if (!$this->isFunction[$y][$x] && $i < $total) {
                        $this->modules[$y][$x] = (($final[$i >> 3] >> (7 - ($i & 7))) & 1) === 1;
                        $i++;
                    }
                }
            }
        }

        // Máscara con menor penalización
        $best = 0;
        $bestPenalty = PHP_INT_MAX;
        for ($mask = 0; $mask < 8; $mask++) {
            $this->applyMask($mask);
            $this->formatBits($mask);
            $p = $this->penalty();
            if ($p < $bestPenalty) {
                $best = $mask;
                $bestPenalty = $p;
            }
            $this->applyMask($mask);   // XOR: deshace
        }
        $this->applyMask($best);
        $this->formatBits($best);
        return $this->modules;
    }

    private function setFunction(int $x, int $y, bool $dark): void
    {
        $this->modules[$y][$x] = $dark;
        $this->isFunction[$y][$x] = true;
    }

    private function finder(int $cx, int $cy): void
    {
        for ($dy = -4; $dy <= 4; $dy++) {
            for ($dx = -4; $dx <= 4; $dx++) {
                $x = $cx + $dx;
                $y = $cy + $dy;
                if ($x >= 0 && $x < $this->size && $y >= 0 && $y < $this->size) {
                    $dist = max(abs($dx), abs($dy));
                    $this->setFunction($x, $y, $dist !== 2 && $dist !== 4);
                }
            }
        }
    }

    private function alignment(int $cx, int $cy): void
    {
        for ($dy = -2; $dy <= 2; $dy++) {
            for ($dx = -2; $dx <= 2; $dx++) {
                $this->setFunction($cx + $dx, $cy + $dy, max(abs($dx), abs($dy)) !== 1);
            }
        }
    }

    /** Bits de formato: nivel M (00) + máscara, BCH(15,5) y máscara 0x5412 */
    private function formatBits(int $mask): void
    {
        $data = (0b00 << 3) | $mask;
        $rem = $data;
        for ($i = 0; $i < 10; $i++) {
            $rem = ($rem << 1) ^ (($rem >> 9) * 0x537);
        }
        $bits = (($data << 10) | $rem) ^ 0x5412;
        $bit = fn(int $i) => (($bits >> $i) & 1) === 1;
        for ($i = 0; $i <= 5; $i++) {
            $this->setFunction(8, $i, $bit($i));
        }
        $this->setFunction(8, 7, $bit(6));
        $this->setFunction(8, 8, $bit(7));
        $this->setFunction(7, 8, $bit(8));
        for ($i = 9; $i < 15; $i++) {
            $this->setFunction(14 - $i, 8, $bit($i));
        }
        for ($i = 0; $i < 8; $i++) {
            $this->setFunction($this->size - 1 - $i, 8, $bit($i));
        }
        for ($i = 8; $i < 15; $i++) {
            $this->setFunction(8, $this->size - 15 + $i, $bit($i));
        }
        $this->setFunction(8, $this->size - 8, true);   // módulo oscuro fijo
    }

    private function applyMask(int $mask): void
    {
        for ($y = 0; $y < $this->size; $y++) {
            for ($x = 0; $x < $this->size; $x++) {
                if ($this->isFunction[$y][$x]) {
                    continue;
                }
                $invert = match ($mask) {
                    0 => ($x + $y) % 2 === 0,
                    1 => $y % 2 === 0,
                    2 => $x % 3 === 0,
                    3 => ($x + $y) % 3 === 0,
                    4 => (intdiv($x, 3) + intdiv($y, 2)) % 2 === 0,
                    5 => ($x * $y) % 2 + ($x * $y) % 3 === 0,
                    6 => (($x * $y) % 2 + ($x * $y) % 3) % 2 === 0,
                    default => ((($x + $y) % 2) + ($x * $y) % 3) % 2 === 0,
                };
                if ($invert) {
                    $this->modules[$y][$x] = !$this->modules[$y][$x];
                }
            }
        }
    }

    /** Penalización de la norma: corridas, bloques 2x2, patrones tipo buscador y balance de oscuros */
    private function penalty(): int
    {
        $n = $this->size;
        $m = $this->modules;
        $p = 0;
        $lines = [];
        for ($i = 0; $i < $n; $i++) {
            $lines[] = $m[$i];
            $lines[] = array_column($m, $i);
        }
        foreach ($lines as $line) {
            $run = 1;
            for ($k = 1; $k <= $n; $k++) {
                if ($k < $n && $line[$k] === $line[$k - 1]) {
                    $run++;
                } else {
                    if ($run >= 5) {
                        $p += 3 + ($run - 5);
                    }
                    $run = 1;
                }
            }
            $s = implode('', array_map(fn($v) => $v ? '1' : '0', $line));
            $p += 40 * (substr_count('0000' . $s . '0000', '10111010000') + substr_count('0000' . $s . '0000', '00001011101'));
        }
        for ($y = 0; $y < $n - 1; $y++) {
            for ($x = 0; $x < $n - 1; $x++) {
                $c = $m[$y][$x];
                if ($c === $m[$y][$x + 1] && $c === $m[$y + 1][$x] && $c === $m[$y + 1][$x + 1]) {
                    $p += 3;
                }
            }
        }
        $dark = 0;
        foreach ($m as $row) {
            $dark += count(array_filter($row));
        }
        $p += 10 * intdiv(abs($dark * 20 - $n * $n * 10), $n * $n);
        return $p;
    }

    /** Polinomio divisor de Reed-Solomon de grado $degree sobre GF(256) (0x11D) */
    private static function rsDivisor(int $degree): array
    {
        $result = array_fill(0, $degree, 0);
        $result[$degree - 1] = 1;
        $root = 1;
        for ($i = 0; $i < $degree; $i++) {
            for ($j = 0; $j < $degree; $j++) {
                $result[$j] = self::gfMul($result[$j], $root);
                if ($j + 1 < $degree) {
                    $result[$j] ^= $result[$j + 1];
                }
            }
            $root = self::gfMul($root, 0x02);
        }
        return $result;
    }

    private static function rsRemainder(array $data, array $divisor): array
    {
        $result = array_fill(0, count($divisor), 0);
        foreach ($data as $b) {
            $factor = $b ^ array_shift($result);
            $result[] = 0;
            foreach ($divisor as $i => $coef) {
                $result[$i] ^= self::gfMul($coef, $factor);
            }
        }
        return $result;
    }

    private static function gfMul(int $x, int $y): int
    {
        $z = 0;
        for ($i = 7; $i >= 0; $i--) {
            $z = ($z << 1) ^ (($z >> 7) * 0x11D);
            $z ^= (($y >> $i) & 1) * $x;
        }
        return $z & 0xFF;
    }
}
