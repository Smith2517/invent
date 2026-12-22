<?php
/**
 * Ejecuta UNA petición contra el front controller en un proceso aislado (la app termina con exit).
 * Uso interno de tests/smoke.php:
 *   php tests/smoke_runner.php METHOD URI [JSON_POST] [USER_ID|anon]
 * Siempre trabaja contra db_patrimonio_test; aborta si la conexión apunta a otra base.
 */

// INVENT Mobile: SMOKE_DB_NAME elige otra base AISLADA de pruebas (db_patrimonio_test, db_patrimonio_mobile_test u otra
// db_patrimonio_<algo>_test, ver tests/mobile/mobile_db.php). Nunca db_patrimonio: cualquier otro nombre usa db_patrimonio_test.
$__smokeDb = (string)getenv('SMOKE_DB_NAME');
define('SMOKE_DB', preg_match('/^db_patrimonio_([a-z0-9_]+_)?test$/', $__smokeDb) ? $__smokeDb : 'db_patrimonio_test');
const SMOKE_MARK = '@@SMOKE@@';

[$self, $method, $uri] = array_pad($argv, 3, null);
$postJson = $argv[3] ?? '{}';
$userArg  = $argv[4] ?? '1';

if (!$method || !$uri) {
    fwrite(STDERR, "Uso: php smoke_runner.php METHOD URI [JSON_POST] [USER_ID|anon]\n");
    exit(2);
}

$root = dirname(__DIR__);

// Forzar la BD de prueba ANTES de que Config.php defina las constantes desde .env.
// Config.php volverá a intentar define('DB_NAME') y PHP lo ignorará con un warning que silenciamos aquí;
// Config.php restablece error_reporting(E_ALL) justo después.
error_reporting(E_ALL & ~E_WARNING);
define('DB_NAME', SMOKE_DB);

// Simular entorno HTTP de Apache en /invent
$_SERVER['REQUEST_METHOD'] = strtoupper($method);
$_SERVER['REQUEST_URI']    = '/invent' . $uri;
$_SERVER['SCRIPT_NAME']    = '/invent/public/index.php';
$_SERVER['HTTP_HOST']      = 'localhost';
$_SERVER['REMOTE_ADDR']    = '127.0.0.1';
$_SERVER['HTTP_USER_AGENT'] = 'smoke-test-cli';

$query = parse_url($uri, PHP_URL_QUERY);
$_GET = [];
if ($query) {
    parse_str($query, $_GET);
}
$_POST = json_decode($postJson, true) ?: [];

// Fase 3 · Archivos simulados: SMOKE_FILES='{"main_photo":{"path":"...","name":"x.jpg"},"photos":[{...}]}'
// (opcional "error" y "size"). Se copian a una carpeta temporal propia; ImageUploadService sólo acepta, además de
// is_uploaded_file(), archivos de esa carpeta y sólo en CLI (SMOKE_TEST_UPLOAD_DIR).
$_FILES = [];
if (($smokeFiles = getenv('SMOKE_FILES')) !== false && $smokeFiles !== '') {
    define('SMOKE_TEST_UPLOAD_DIR', sys_get_temp_dir() . '/invent_smoke_uploads_' . getmypid());
    @mkdir(SMOKE_TEST_UPLOAD_DIR, 0700, true);
    $one = function (array $spec): array {
        $tmp = tempnam(SMOKE_TEST_UPLOAD_DIR, 'up');
        if (!empty($spec['path'])) {
            copy($spec['path'], $tmp);
        }
        return ['name' => $spec['name'] ?? basename($spec['path'] ?? 'archivo'), 'type' => 'application/octet-stream', 'tmp_name' => $tmp,
                'error' => $spec['error'] ?? UPLOAD_ERR_OK, 'size' => $spec['size'] ?? filesize($tmp)];
    };
    foreach (json_decode($smokeFiles, true) ?: [] as $field => $spec) {
        if (array_is_list($spec)) {
            $list = array_map($one, $spec);
            foreach (['name', 'type', 'tmp_name', 'error', 'size'] as $k) {
                $_FILES[$field][$k] = array_column($list, $k);
            }
        } else {
            $_FILES[$field] = $one($spec);
        }
    }
    register_shutdown_function(function () {
        array_map('unlink', glob(SMOKE_TEST_UPLOAD_DIR . '/*') ?: []);
        @rmdir(SMOKE_TEST_UPLOAD_DIR);
    });
}

// Archivos (fotos y QR) en la carpeta de PRUEBAS, nunca en public/assets/uploads (tests/bootstrap_uploads.php)
require_once __DIR__ . '/bootstrap_uploads.php';
define('UPLOADS_DIR', test_uploads_dir());
require_once $root . '/app/Config/Config.php';

spl_autoload_register(function ($class) use ($root) {
    if (strncmp('App\\', $class, 4) !== 0) {
        return;
    }
    $file = $root . '/app/' . str_replace('\\', '/', substr($class, 4)) . '.php';
    if (file_exists($file)) {
        require_once $file;
    }
});

// Salvaguarda: nunca ejecutar contra la BD real
$db = App\Core\Database::getConnection();
$current = $db->query('SELECT DATABASE()')->fetchColumn();
if ($current !== SMOKE_DB) {
    fwrite(STDERR, "ABORTADO: conectado a '{$current}', se esperaba '" . SMOKE_DB . "'.\n");
    exit(3);
}

// Bloquear salidas a internet desde las pruebas (p.ej. QrService → api.qrserver.com):
// cURL usa el proxy de entorno (inexistente) y los wrappers http/https de PHP quedan anulados.
putenv('http_proxy=http://127.0.0.1:9');
putenv('https_proxy=http://127.0.0.1:9');
putenv('HTTPS_PROXY=http://127.0.0.1:9');
final class SmokeBlockedStream
{
    public $context;
    public function stream_open($path, $mode, $options, &$opened): bool
    {
        fwrite(STDERR, "SMOKE: salida de red bloqueada: {$path}\n");
        return false;
    }
}
foreach (['http', 'https'] as $proto) {
    if (in_array($proto, stream_get_wrappers(), true)) {
        stream_wrapper_unregister($proto);
    }
    stream_wrapper_register($proto, SmokeBlockedStream::class);
}
// Detectar si la petición generó QR nuevos (efecto secundario no deseado en pruebas)
$GLOBALS['smokeQrBefore'] = (int)$db->query("SELECT COUNT(*) FROM assets WHERE qr_code IS NOT NULL AND qr_code <> ''")->fetchColumn();

// Sesión de prueba aislada (no comparte archivos con Apache)
$sessDir = sys_get_temp_dir() . '/invent_smoke_sessions';
if (!is_dir($sessDir)) {
    mkdir($sessDir, 0700, true);
}
session_save_path($sessDir);
App\Core\Session::init();
$GLOBALS['smokeSessionIdBefore'] = session_id();
$_SESSION = [];

if ($userArg !== 'anon') {
    $stmt = $db->prepare('SELECT u.*, r.name AS role_name FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = :id');
    $stmt->execute(['id' => (int)$userArg]);
    $user = $stmt->fetch();
    if (!$user) {
        fwrite(STDERR, "Usuario de prueba {$userArg} no existe en " . SMOKE_DB . "\n");
        exit(2);
    }
    $_SESSION['user_id']          = $user['id'];
    $_SESSION['app_uid']          = 'invent_patrimonio';
    $_SESSION['user_name']        = $user['username'];
    $_SESSION['user_fullname']    = $user['full_name'];
    $_SESSION['user_role_id']     = $user['role_id'];
    $_SESSION['user_role_name']   = $user['role_name'];
    $_SESSION['user_permissions'] = (new App\Models\User())->getPermissions((int)$user['role_id']);
    // Simula una sesión con permisos viejos (§2.4): SMOKE_SESSION_PERMS="CODE1,CODE2"
    if (($stale = getenv('SMOKE_SESSION_PERMS')) !== false) {
        $_SESSION['user_permissions'] = array_values(array_filter(explode(',', $stale)));
    }
    $_SESSION['last_activity']    = time();
}
$_SESSION['csrf_token'] = bin2hex(random_bytes(16));
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Fase 3: SMOKE_CSRF=omitir (sin token) o SMOKE_CSRF=incorrecto (token ajeno) para probar el rechazo
    $csrfMode = getenv('SMOKE_CSRF');
    if ($csrfMode === 'incorrecto') {
        $_POST['csrf_token'] = bin2hex(random_bytes(16));
    } elseif ($csrfMode !== 'omitir') {
        $_POST['csrf_token'] = $_SESSION['csrf_token'];
    }
}

// Capturar toda la salida (incluidos buffers anidados de la app) y reportar al terminar
ob_start();
register_shutdown_function(function () {
    $chunks = [];
    while (ob_get_level() > 0) {
        $chunks[] = ob_get_clean();
    }
    $output = implode('', array_reverse($chunks));
    $err = error_get_last();
    $fatal = $err && in_array($err['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR], true);
    fwrite(STDOUT, SMOKE_MARK . json_encode([
        'status' => http_response_code() ?: null,
        'fatal'  => $fatal ? ($err['message'] . ' @ ' . basename($err['file']) . ':' . $err['line']) : null,
        'length' => strlen($output),
        'session_user_id' => $_SESSION['user_id'] ?? null,
        'qr_generated' => (int)App\Core\Database::getConnection()->query("SELECT COUNT(*) FROM assets WHERE qr_code IS NOT NULL AND qr_code <> ''")->fetchColumn() !== $GLOBALS['smokeQrBefore'],
        'session_id_changed' => session_id() !== $GLOBALS['smokeSessionIdBefore'],
        'flash' => $_SESSION['flash'] ?? null,
        'session_ini' => [
            'use_strict_mode'  => ini_get('session.use_strict_mode'),
            'use_only_cookies' => ini_get('session.use_only_cookies'),
            'cookie'           => session_get_cookie_params(),
        ],
        'output' => base64_encode(substr($output, 0, 20000000)),
    ]) . "\n");
});

$router = new App\Core\Router();
require $root . '/app/Config/Routes.php';
$router->dispatch();
