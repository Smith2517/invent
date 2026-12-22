<?php
/**
 * INVENT Mobile · Router de php -S para las pruebas EXTREMO A EXTREMO (app Flutter en el PC ↔ API PHP real por HTTP).
 * Lo arranca tests/mobile/e2e_movil.php:  php -S 127.0.0.1:PUERTO tests/mobile/servidor_e2e.php
 *
 * Seguridad:
 *  - Sólo funciona con el servidor integrado (cli-server) y SIEMPRE contra db_patrimonio_mobile_test (aborta si no).
 *  - Apache nunca sirve este archivo: todo lo de htdocs/invent se reescribe hacia public/.
 *  - /__e2e/* es un canal de control SÓLO para la prueba (editar un bien, revocar asignaciones, consultar hechos), con un
 *    secreto aleatorio por ejecución (E2E_SECRET) y sólo sobre la base aislada.
 *  - Sin salidas a internet.
 */
require_once __DIR__ . '/mobile_db.php';   // db_patrimonio_mobile_test o INVENT_MOBILE_TEST_DB
const E2E_DB = MOBILE_DB;
if (PHP_SAPI !== 'cli-server') {
    http_response_code(404);
    exit;
}
$root = dirname(__DIR__, 2);
error_reporting(E_ALL & ~E_WARNING);
define('DB_NAME', E2E_DB);   // antes de Config.php
require_once dirname(__DIR__) . '/bootstrap_uploads.php';
define('UPLOADS_DIR', test_uploads_dir());   // fotos y QR en la carpeta de pruebas, nunca en public/

$uri = (string)($_SERVER['REQUEST_URI'] ?? '/');
$path = (string)parse_url($uri, PHP_URL_PATH);

if (str_starts_with($path, '/__e2e/')) {
    header('Content-Type: application/json; charset=utf-8');
    $secret = (string)getenv('E2E_SECRET');
    if ($secret === '' || !hash_equals($secret, (string)($_SERVER['HTTP_X_E2E_SECRET'] ?? ''))) {
        http_response_code(403);
        exit('{"error":"secreto"}');
    }
    require_once $root . '/app/Core/Env.php';
    \App\Core\Env::load($root . '/.env');
    $pdo = new PDO('mysql:host=' . (getenv('DB_HOST') ?: 'localhost') . ';dbname=' . E2E_DB . ';charset=utf8mb4',
        getenv('DB_USER') ?: 'root', getenv('DB_PASS') !== false ? getenv('DB_PASS') : '',
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    if ($pdo->query('SELECT DATABASE()')->fetchColumn() !== E2E_DB) {
        http_response_code(500);
        exit('{"error":"base"}');
    }
    $q = $_GET;
    $one = function (string $sql, array $p = []) use ($pdo) { $s = $pdo->prepare($sql); $s->execute($p); return $s->fetchColumn(); };
    switch (substr($path, 7)) {
        case 'editar-bien':   // simula una edición web del bien después de la descarga
            $pdo->prepare('UPDATE assets SET location_id = ? WHERE id = ?')->execute([(int)$q['location_id'], (int)$q['id']]);
            echo json_encode(['ok' => true]);
            break;
        case 'revocar':       // simula la revocación desde la pantalla web de asignaciones
            $pdo->prepare("UPDATE inventory_campaign_assignments SET status = 'REVOCADA', revoked_at = NOW(), revoked_by = 1, revoke_reason = 'E2E'
                           WHERE user_id = ? AND status = 'ACTIVA'")->execute([(int)$q['user_id']]);
            echo json_encode(['ok' => true]);
            break;
        case 'hechos':        // hechos del servidor para las comprobaciones de la prueba
            $op = (string)($q['op'] ?? '');
            $asset = (int)($q['asset'] ?? 0);
            echo json_encode([
                'assets_total' => (int)$one('SELECT COUNT(*) FROM assets'),
                'op_status' => $one('SELECT status FROM mobile_sync_operations WHERE op_uuid = ?', [$op]) ?: null,
                'op_rows' => (int)$one('SELECT COUNT(*) FROM mobile_sync_operations WHERE op_uuid = ?', [$op]),
                'audit_verify_op' => (int)$one("SELECT COUNT(*) FROM audit_logs WHERE action = 'VERIFY_ASSET' AND JSON_VALUE(details, '$.op_uuid') = ?", [$op]),
                'verifications' => (int)$one('SELECT COUNT(*) FROM inventory_verifications WHERE asset_id = ?', [$asset]),
                'verified_by' => $one('SELECT verified_by FROM inventory_verifications WHERE asset_id = ? ORDER BY id DESC LIMIT 1', [$asset]) ?: null,
                'asset_status' => $one('SELECT asset_status FROM assets WHERE id = ?', [$asset]) ?: null,
                'location_id' => ($l = $one('SELECT location_id FROM assets WHERE id = ?', [$asset])) === false ? null : $l,
                'evidence_photos' => (int)$one('SELECT COUNT(*) FROM mobile_sync_photos p JOIN mobile_sync_operations o ON o.id = p.sync_operation_id WHERE o.op_uuid = ?', [$op]),
                'main_photo' => $one('SELECT main_photo FROM assets WHERE id = ?', [$asset]) ?: null,
            ]);
            break;
        default:
            http_response_code(404);
            echo '{"error":"accion"}';
    }
    return true;
}

if (!str_starts_with($path, '/invent/')) {
    http_response_code(404);
    exit;
}
// Mismo entorno que Apache en /invent (la app se publica en /invent/public/index.php)
$_SERVER['SCRIPT_NAME'] = '/invent/public/index.php';
$_SERVER['PHP_SELF'] = '/invent/public/index.php';
foreach (['http', 'https'] as $proto) {
    if (in_array($proto, stream_get_wrappers(), true)) {
        stream_wrapper_unregister($proto);
    }
}
require_once $root . '/app/Config/Config.php';
spl_autoload_register(function ($class) use ($root) {
    if (strncmp('App\\', $class, 4) === 0 && is_file($f = $root . '/app/' . str_replace('\\', '/', substr($class, 4)) . '.php')) {
        require_once $f;
    }
});
if (App\Core\Database::getConnection()->query('SELECT DATABASE()')->fetchColumn() !== E2E_DB) {
    http_response_code(503);
    exit('ABORTADO: no es la base aislada');
}
App\Core\ErrorHandler::register();
App\Core\SecurityHeaders::send();
App\Core\Session::init();
$router = new App\Core\Router();
require $root . '/app/Config/Routes.php';
$router->dispatch();
