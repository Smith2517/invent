<?php
/**
 * §2.8 · Validación real de imágenes subidas (App\Services\ImageUploadService). PHP CLI.
 *   php tests/upload_test.php
 * Parte 1: el servicio, con un directorio temporal como PUBLIC_DIR (no toca public/).
 * Parte 2: el endpoint de verificación de inventario rechaza una "foto" que es código PHP (vía smoke_runner,
 *          contra db_patrimonio_test) y no deja archivos nuevos (el runner escribe en la carpeta de PRUEBAS, nunca en public/).
 */
$root = dirname(__DIR__);
$tmp = sys_get_temp_dir() . '/upload_test_' . getmypid();
mkdir($tmp . '/assets/uploads', 0700, true);
define('PUBLIC_DIR', $tmp);
define('UPLOADS_DIR', $tmp . '/assets/uploads');   // el servicio escribe en UPLOADS_DIR
define('ASSET_URL_PREFIX', '');
require_once $root . '/app/Services/ImageUploadService.php';
use App\Services\ImageUploadService as Img;

$fails = 0;
function check(string $label, bool $ok, string $detail = ''): void
{
    global $fails;
    $ok || $fails++;
    printf("%-6s %s%s\n", $ok ? 'OK' : 'FALLA', $label, $detail !== '' ? " — {$detail}" : '');
}
function gdBytes(string $type, int $w = 40, int $h = 30): string
{
    $im = imagecreatetruecolor($w, $h);
    imagefilledrectangle($im, 0, 0, $w - 1, $h - 1, imagecolorallocate($im, 200, 30, 30));
    ob_start();
    $type === 'png' ? imagepng($im) : ($type === 'webp' ? imagewebp($im) : imagejpeg($im));
    imagedestroy($im);
    return ob_get_clean();
}
$saved = fn(?string $p) => $p === null ? null : $tmp . $p;

try {
    foreach (['jpeg' => 'jpg', 'png' => 'png', 'webp' => 'webp'] as $t => $ext) {
        $p = Img::fromBytes(gdBytes($t), 'prueba');
        check("{$t} válido se guarda como .{$ext}", $p !== null && str_ends_with($p, ".{$ext}") && is_file($saved($p)), (string)$p);
    }
    check('PHP con extensión de imagen → rechazado', Img::fromBytes("<?php echo 'x'; ?>", 'prueba') === null);
    check('texto plano → rechazado', Img::fromBytes('hola', 'prueba') === null);
    check('GIF (no permitido) → rechazado', Img::fromBytes("GIF89a\x01\x00\x01\x00\x00\x00\x00;", 'prueba') === null);
    check('cabecera JPEG truncada → rechazada', Img::fromBytes(substr(gdBytes('jpeg'), 0, 40), 'prueba') === null);

    $poly = gdBytes('jpeg') . "<?php system(\$_GET['c']); ?>";
    $p = Img::fromBytes($poly, 'prueba');
    check('JPEG con PHP pegado al final: se re-codifica y el PHP desaparece', $p !== null && strpos(file_get_contents($saved($p)), '<?php') === false);

    $exif = gdBytes('jpeg');
    $exif = substr($exif, 0, 2) . "\xFF\xE1\x00\x16Exif\x00\x00GPS-SECRETO-1234" . substr($exif, 2);
    $p = Img::fromBytes($exif, 'prueba');
    check('metadatos (APP1/EXIF) eliminados al re-codificar', $p !== null && strpos(file_get_contents($saved($p)), 'GPS-SECRETO') === false);

    check('más de 5 MB → rechazado', Img::fromBytes(str_repeat("\xFF", Img::MAX_BYTES + 1), 'prueba') === null);
    $big = @imagecreatetruecolor(Img::MAX_SIDE + 1, 1);
    ob_start(); imagepng($big); $bigBytes = ob_get_clean(); imagedestroy($big);
    check('más de 8000 px de lado → rechazado', Img::fromBytes($bigBytes, 'prueba') === null);

    $a = Img::fromBytes(gdBytes('png'), 'prueba');
    $b = Img::fromBytes(gdBytes('png'), 'prueba');
    check('nombres aleatorios sin colisión en el mismo segundo', $a !== $b && preg_match('/prueba_[0-9a-f]{16}\.png$/', $a));
    check('prefijo saneado (sin ../ ni barras)', preg_match('~^/assets/uploads/x_+[0-9a-f]{16}\.png$~', (string)Img::fromBytes(gdBytes('png'), '../x_')) === 1);

    check('data URI válido', Img::fromDataUri('data:image/png;base64,' . base64_encode(gdBytes('png')), 'cam') !== null);
    check('data URI con PHP declarado como image/png → rechazado', Img::fromDataUri('data:image/png;base64,' . base64_encode('<?php phpinfo();'), 'cam') === null);
    check('data URI con base64 inválido → rechazado', Img::fromDataUri('data:image/png;base64,@@@###', 'cam') === null);
    check('data URI que no es imagen → rechazado', Img::fromDataUri('data:text/html;base64,' . base64_encode('<b>x</b>'), 'cam') === null);
    check('fromUpload sin is_uploaded_file → rechazado', Img::fromUpload(['error' => UPLOAD_ERR_OK, 'tmp_name' => __FILE__, 'size' => 10], 'x') === null);
} finally {
    array_map('unlink', glob($tmp . '/assets/uploads/*') ?: []);
    @rmdir($tmp . '/assets/uploads');
    @rmdir($tmp . '/assets');
    @rmdir($tmp);
}

// Parte 2 · endpoint de inventario (copia de prueba). El runner escribe en la carpeta de archivos de PRUEBA.
require_once __DIR__ . '/bootstrap_uploads.php';
$uploads = test_uploads_dir();
$before = glob($uploads . '/*') ?: [];
$post = ['campaign_id' => 1, 'asset_id' => 10, 'found' => 1, 'asset_status' => 'Bueno',
         'photo_base64' => 'data:image/jpeg;base64,' . base64_encode("<?php echo 'pwn'; ?>")];
$p = proc_open([PHP_BINARY, __DIR__ . '/smoke_runner.php', 'POST', '/api/inventario/verificar', json_encode($post), '1'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
$out = stream_get_contents($pipes[1]);
proc_close($p);
$meta = json_decode(substr($out, strrpos($out, '@@SMOKE@@') + 9), true) ?: [];
$json = json_decode(base64_decode($meta['output'] ?? ''), true);
$after = glob($uploads . '/*') ?: [];
check('endpoint: "foto" con PHP → 422 y no se registra', ($meta['status'] ?? null) === 422 && ($json['success'] ?? null) === false, 'status ' . ($meta['status'] ?? '?'));
check('endpoint: ningún archivo nuevo en la carpeta de subidas', count($after) === count($before));

echo $fails ? "\n{$fails} FALLA(S)\n" : "\nTodas las pruebas de subida OK\n";
exit($fails ? 1 : 0);
