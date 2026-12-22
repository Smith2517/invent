<?php
/**
 * INVENT Mobile · ejecuta UNA petición a la API móvil contra el front controller, en un proceso aislado y SIEMPRE sobre
 * la base aislada db_patrimonio_mobile_test (aborta si la conexión apunta a otra base). Uso interno de
 * tests/mobile/mobile_api_test.php:
 *   php tests/mobile/mobile_runner.php METHOD URI [JSON_BODY]
 *   Variable de entorno MOBILE_AUTH="Bearer <token>" (opcional).
 * No crea sesión de usuario: la API móvil se autentica sólo con el token.
 */
require_once __DIR__ . '/mobile_db.php';   // db_patrimonio_mobile_test o INVENT_MOBILE_TEST_DB
const MOBILE_MARK = '@@MOBILE@@';

[$self, $method, $uri] = array_pad($argv, 3, null);
$body = $argv[3] ?? '{}';
if (!$method || !$uri) {
    fwrite(STDERR, "Uso: php mobile_runner.php METHOD URI [JSON_BODY]\n");
    exit(2);
}
$root = dirname(__DIR__, 2);

error_reporting(E_ALL & ~E_WARNING);
define('DB_NAME', MOBILE_DB);   // antes de Config.php: fuerza la base aislada

$_SERVER['REQUEST_METHOD'] = strtoupper($method);
$_SERVER['REQUEST_URI'] = '/invent' . $uri;
$_SERVER['SCRIPT_NAME'] = '/invent/public/index.php';
$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$_SERVER['HTTP_USER_AGENT'] = 'invent-mobile-test';
if (($auth = getenv('MOBILE_AUTH')) !== false && $auth !== '') {
    $_SERVER['HTTP_AUTHORIZATION'] = $auth;
}
$query = parse_url($uri, PHP_URL_QUERY);
$_GET = [];
if ($query) {
    parse_str($query, $_GET);
}
// En CLI php://input está vacío: el cuerpo JSON llega como $_POST (MobileApi::body() acepta ambos)
$_POST = json_decode($body, true) ?: [];

// Archivos (fotos y QR) en la carpeta de PRUEBAS, nunca en public/assets/uploads (tests/bootstrap_uploads.php)
require_once dirname(__DIR__) . '/bootstrap_uploads.php';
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

$db = App\Core\Database::getConnection();
$current = $db->query('SELECT DATABASE()')->fetchColumn();
if ($current !== MOBILE_DB) {
    fwrite(STDERR, "ABORTADO: conectado a '{$current}', se esperaba '" . MOBILE_DB . "'.\n");
    exit(3);
}
// Sin salidas a internet desde las pruebas (mismo bloqueo que tests/smoke_runner.php)
putenv('http_proxy=http://127.0.0.1:9');
putenv('https_proxy=http://127.0.0.1:9');
putenv('HTTPS_PROXY=http://127.0.0.1:9');
foreach (['http', 'https'] as $proto) {
    if (in_array($proto, stream_get_wrappers(), true)) {
        stream_wrapper_unregister($proto);
    }
}
$sessDir = sys_get_temp_dir() . '/invent_mobile_sessions';
if (!is_dir($sessDir)) {
    mkdir($sessDir, 0700, true);
}
session_save_path($sessDir);
App\Core\Session::init();

ob_start();
register_shutdown_function(function () {
    $chunks = [];
    while (ob_get_level() > 0) {
        $chunks[] = ob_get_clean();
    }
    $output = implode('', array_reverse($chunks));
    $err = error_get_last();
    $fatal = $err && in_array($err['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR], true);
    fwrite(STDOUT, MOBILE_MARK . json_encode([
        'status' => http_response_code() ?: null,
        'fatal' => $fatal ? ($err['message'] . ' @ ' . basename($err['file']) . ':' . $err['line']) : null,
        'output' => base64_encode($output),
    ]) . "\n");
});

$router = new App\Core\Router();
require $root . '/app/Config/Routes.php';
$router->dispatch();
