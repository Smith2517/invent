<?php
// TEMPORAL (scratchpad): sirve el panel web de htdocs con php -S contra la base AISLADA db_patrimonio_asignacion_test,
// con sesión de administrador simulada (como tests/smoke_runner.php). Nunca toca db_patrimonio ni public/assets/uploads.
const TEST_DB = 'db_patrimonio_validacion_test';
$root = 'C:/xampp/htdocs/invent';
$path = rawurldecode((string)parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH));
if (str_starts_with($path, '/invent/public/assets/') && !str_contains($path, '/uploads/')) {
    $file = realpath($root . substr($path, strlen('/invent')));
    $baseDir = realpath($root . '/public/assets');
    $types = ['css' => 'text/css', 'js' => 'application/javascript', 'png' => 'image/png', 'jpg' => 'image/jpeg', 'svg' => 'image/svg+xml', 'ico' => 'image/x-icon', 'woff2' => 'font/woff2'];
    $ext = strtolower(pathinfo((string)$file, PATHINFO_EXTENSION));
    if ($file && str_starts_with($file, $baseDir) && isset($types[$ext])) {
        header('Content-Type: ' . $types[$ext]);
        readfile($file);
        return true;
    }
    http_response_code(404);
    exit;
}
error_reporting(E_ALL & ~E_WARNING);
define('DB_NAME', TEST_DB);
require_once $root . '/tests/bootstrap_uploads.php';
define('UPLOADS_DIR', test_uploads_dir());
$_SERVER['SCRIPT_NAME'] = '/invent/public/index.php';
require_once $root . '/app/Config/Config.php';
spl_autoload_register(function ($class) use ($root) {
    if (strncmp('App\\', $class, 4) === 0 && is_file($f = $root . '/app/' . str_replace('\\', '/', substr($class, 4)) . '.php')) {
        require_once $f;
    }
});
$db = App\Core\Database::getConnection();
if ($db->query('SELECT DATABASE()')->fetchColumn() !== TEST_DB) {
    http_response_code(503);
    exit('ABORTADO: no es la base aislada');
}
putenv('http_proxy=http://127.0.0.1:9');
putenv('https_proxy=http://127.0.0.1:9');
$sess = sys_get_temp_dir() . '/invent_validacion_' . (getenv('PANEL_PORT') ?: 'x');
@mkdir($sess, 0700, true);
session_save_path($sess);
App\Core\Session::init();
$uid = (int)(getenv('PANEL_USER') ?: 1);
if (getenv('PANEL_USER') !== 'none' && ($_SESSION['user_id'] ?? null) != $uid) {
    $st = $db->prepare('SELECT u.*, r.name AS role_name FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ?');
    $st->execute([$uid]);
    $u = $st->fetch();
    $_SESSION['user_id'] = $u['id'];
    $_SESSION['app_uid'] = 'invent_patrimonio';
    $_SESSION['user_name'] = $u['username'];
    $_SESSION['user_fullname'] = $u['full_name'];
    $_SESSION['user_role_id'] = $u['role_id'];
    $_SESSION['user_role_name'] = $u['role_name'];
    $_SESSION['user_permissions'] = (new App\Models\User())->getPermissions((int)$u['role_id']);
}
if (getenv('PANEL_USER') !== 'none') { $_SESSION['last_activity'] = time(); }
$router = new App\Core\Router();
require $root . '/app/Config/Routes.php';
$router->dispatch();
