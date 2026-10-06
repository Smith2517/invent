<?php
/**
 * Router para el servidor integrado de PHP (php -S) que publica un worktree del Sistema Patrimonial
 * en http://127.0.0.1:PUERTO/invent/ SIN tocar Apache ni C:\xampp\htdocs\invent.
 *
 * Variables de entorno (las fija arrancar_*.bat):
 *   INVENT_ROOT   ruta del worktree (p.ej. C:\xampp\worktrees\invent-2ab)
 *   INVENT_PORT   puerto (para aislar la cookie y las sesiones)
 *
 * Seguridad del entorno de pruebas:
 *   - Sólo sirve archivos estáticos dentro de <worktree>/public/assets/ (nunca .env, app/, *.xlsx…).
 *   - Exige que el .env del worktree apunte a db_patrimonio_test; si no, responde 503.
 *   - Cookie de sesión y carpeta de sesiones propias por puerto (no se comparten con producción :8080).
 *   - Bloquea salidas de red desde PHP (QrService → api.qrserver.com); el QR que falte no se genera.
 */

$root = rtrim((string)getenv('INVENT_ROOT'), '\\/');
$port = (int)getenv('INVENT_PORT');
if ($root === '' || !is_file($root . '/public/index.php') || $port <= 0) {
    http_response_code(500);
    exit('Router mal configurado: defina INVENT_ROOT e INVENT_PORT.');
}

// Salvaguarda: el .env del worktree debe apuntar a la copia
$env = @file_get_contents($root . '/.env');
if ($env === false || !preg_match('/^DB_NAME=db_patrimonio_test\s*$/m', $env)) {
    http_response_code(503);
    exit('ABORTADO: el .env de ' . htmlspecialchars($root) . ' no apunta a db_patrimonio_test.');
}

$path = rawurldecode((string)parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH));
if ($path === '/' || $path === '' || $path === '/invent') {
    header('Location: /invent/');
    exit;
}
if (strpos($path, '/invent/') !== 0) {
    http_response_code(404);
    exit('Sólo se publica /invent/');
}
$rel = substr($path, strlen('/invent'));

// 1) Estáticos: únicamente bajo public/assets/
if (strpos($rel, '/public/assets/') === 0) {
    $base = realpath($root . '/public/assets');
    $file = realpath($root . $rel);
    if ($file === false || $base === false || strpos($file, $base . DIRECTORY_SEPARATOR) !== 0 || !is_file($file)) {
        http_response_code(404);
        exit('No encontrado');
    }
    $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
    $types = ['css' => 'text/css', 'js' => 'application/javascript', 'png' => 'image/png', 'jpg' => 'image/jpeg',
              'jpeg' => 'image/jpeg', 'webp' => 'image/webp', 'gif' => 'image/gif', 'svg' => 'image/svg+xml',
              'ico' => 'image/x-icon', 'woff' => 'font/woff', 'woff2' => 'font/woff2', 'ttf' => 'font/ttf'];
    if (!isset($types[$ext])) {
        http_response_code(403);
        exit('Tipo no permitido');
    }
    header('Content-Type: ' . $types[$ext]);
    header('X-Content-Type-Options: nosniff');
    readfile($file);
    return true;
}
if (strpos($rel, '/public/') === 0 && $rel !== '/public/index.php') {
    http_response_code(404);
    exit('No encontrado');
}

// 2) Aislamiento de sesión por puerto
$sessDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'invent_sesiones_' . $port;
if (!is_dir($sessDir)) {
    mkdir($sessDir, 0700, true);
}
ini_set('session.save_path', $sessDir);
ini_set('session.name', 'INVENT_PRUEBAS_' . $port);

// 3) Sin salidas de red desde PHP (cURL vía proxy inexistente; wrappers http/https anulados)
putenv('http_proxy=http://127.0.0.1:9');
putenv('https_proxy=http://127.0.0.1:9');
putenv('HTTPS_PROXY=http://127.0.0.1:9');
if (!class_exists('InventBlockedStream', false)) {
    final class InventBlockedStream
    {
        public $context;
        public function stream_open($path, $mode, $options, &$opened): bool
        {
            error_log('[servidor de pruebas] salida de red bloqueada: ' . $path);
            return false;
        }
    }
}
foreach (['http', 'https'] as $proto) {
    if (in_array($proto, stream_get_wrappers(), true)) {
        @stream_wrapper_unregister($proto);
    }
    @stream_wrapper_register($proto, 'InventBlockedStream');
}

// 4) Front controller con el mismo entorno que Apache en /invent
$_SERVER['SCRIPT_NAME'] = '/invent/public/index.php';
$_SERVER['SCRIPT_FILENAME'] = $root . '/public/index.php';
$_SERVER['PHP_SELF'] = '/invent/public/index.php';
chdir($root . '/public');
require $root . '/public/index.php';
