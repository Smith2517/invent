<?php
/**
 * INVENT Android · genera los iconos del launcher a partir del logo EXISTENTE (la mascota de favicon-32.png).
 *   C:\xampp\php\php.exe tool/generar_iconos.php
 *
 * Fuente: favicon-32.png (32×32) y apple-touch-icon.png (180×180) son el mismo logo pero demasiado pequeños para los
 * 432 px del icono adaptativo; se usa la MISMA mascota recortada de eps-rioja-logo.png (466 px de alto), sin el texto.
 * Los originales sólo se leen: no se modifican.
 * Genera:
 *   res/mipmap-<densidad>/ic_launcher.png             icono clásico (48–192 px): fondo blanco redondeado + mascota
 *   res/mipmap-<densidad>/ic_launcher_foreground.png  primer plano adaptativo (108 dp): mascota dentro de la zona segura
 *   res/mipmap-anydpi-v26/ic_launcher.xml              icono adaptativo (fondo blanco + primer plano)
 *   res/values/ic_launcher_background.xml              color de fondo
 */
$root = dirname(__DIR__, 2);
$res = dirname(__DIR__) . '/android/app/src/main/res';
$src = imagecreatefrompng("{$root}/eps-rioja-logo.png");
$hashAntes = hash_file('sha256', "{$root}/eps-rioja-logo.png");

// Recorte de la mascota: columnas a la izquierda del texto «EPS RIOJA» con algún píxel no transparente
$w = imagesx($src);
$h = imagesy($src);
$limite = (int)round($w * 0.355);   // el texto empieza hacia el 36 % del ancho
$x0 = $limite; $x1 = 0; $y0 = $h; $y1 = 0;
for ($y = 0; $y < $h; $y++) {
    for ($x = 0; $x < $limite; $x++) {
        $a = (imagecolorat($src, $x, $y) >> 24) & 0x7F;   // 0 opaco … 127 transparente
        if ($a < 110) {
            $x0 = min($x0, $x); $x1 = max($x1, $x); $y0 = min($y0, $y); $y1 = max($y1, $y);
        }
    }
}
$cw = $x1 - $x0 + 1;
$ch = $y1 - $y0 + 1;
$lado = max($cw, $ch);
$mascota = imagecreatetruecolor($lado, $lado);
imagealphablending($mascota, false);
imagesavealpha($mascota, true);
imagefill($mascota, 0, 0, imagecolorallocatealpha($mascota, 0, 0, 0, 127));
imagecopy($mascota, $src, intdiv($lado - $cw, 2), intdiv($lado - $ch, 2), $x0, $y0, $cw, $ch);
printf("Mascota recortada de eps-rioja-logo.png: %d×%d (cuadrado %d px)\n", $cw, $ch, $lado);

/** Lienzo transparente de $n px con la mascota escalada a $frac del lado, centrada (opcional: fondo blanco redondeado) */
function lienzo(GdImage $m, int $n, float $frac, bool $fondo): GdImage
{
    $img = imagecreatetruecolor($n, $n);
    imagealphablending($img, false);
    imagesavealpha($img, true);
    imagefill($img, 0, 0, imagecolorallocatealpha($img, 0, 0, 0, 127));
    imagealphablending($img, true);
    if ($fondo) {
        // Fondo blanco con esquinas redondeadas (radio 22 %), suavizado por supermuestreo
        $k = 4;
        $big = imagecreatetruecolor($n * $k, $n * $k);
        imagealphablending($big, false);
        imagesavealpha($big, true);
        imagefill($big, 0, 0, imagecolorallocatealpha($big, 0, 0, 0, 127));
        $blanco = imagecolorallocatealpha($big, 255, 255, 255, 0);
        $r = (int)round($n * $k * 0.22);
        $s = $n * $k - 1;
        imagefilledrectangle($big, $r, 0, $s - $r, $s, $blanco);
        imagefilledrectangle($big, 0, $r, $s, $s - $r, $blanco);
        foreach ([[$r, $r], [$s - $r, $r], [$r, $s - $r], [$s - $r, $s - $r]] as [$cx, $cy]) {
            imagefilledellipse($big, $cx, $cy, $r * 2, $r * 2, $blanco);
        }
        imagecopyresampled($img, $big, 0, 0, 0, 0, $n, $n, $n * $k, $n * $k);
    }
    $t = (int)round($n * $frac);
    $off = intdiv($n - $t, 2);
    imagecopyresampled($img, $m, $off, $off, 0, 0, $t, $t, imagesx($m), imagesy($m));
    return $img;
}

$densidades = ['mdpi' => 1, 'hdpi' => 1.5, 'xhdpi' => 2, 'xxhdpi' => 3, 'xxxhdpi' => 4];
foreach ($densidades as $d => $f) {
    @mkdir("{$res}/mipmap-{$d}", 0755, true);
    $clasico = (int)round(48 * $f);
    imagepng(lienzo($mascota, $clasico, 0.84, true), "{$res}/mipmap-{$d}/ic_launcher.png", 9);
    // Adaptativo: 108 dp; la zona segura es un círculo de 66 dp → mascota de 54 dp (su recuadro queda casi dentro)
    $fg = (int)round(108 * $f);
    imagepng(lienzo($mascota, $fg, 54 / 108, false), "{$res}/mipmap-{$d}/ic_launcher_foreground.png", 9);
    printf("mipmap-%s: ic_launcher %d px · ic_launcher_foreground %d px\n", $d, $clasico, $fg);
}
@mkdir("{$res}/mipmap-anydpi-v26", 0755, true);
file_put_contents("{$res}/mipmap-anydpi-v26/ic_launcher.xml", <<<'XML'
<?xml version="1.0" encoding="utf-8"?>
<!-- Icono adaptativo (Android 8+): fondo blanco y la mascota de EPS RIOJA (logo de favicon-32) en la zona segura -->
<adaptive-icon xmlns:android="http://schemas.android.com/apk/res/android">
    <background android:drawable="@color/ic_launcher_background"/>
    <foreground android:drawable="@mipmap/ic_launcher_foreground"/>
</adaptive-icon>

XML);
file_put_contents("{$res}/values/ic_launcher_background.xml", <<<'XML'
<?xml version="1.0" encoding="utf-8"?>
<resources>
    <color name="ic_launcher_background">#FFFFFF</color>
</resources>

XML);
echo 'Original sin cambios: ' . ($hashAntes === hash_file('sha256', "{$root}/eps-rioja-logo.png") ? 'sí' : 'NO') . "\n";
