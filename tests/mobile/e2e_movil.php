<?php
/**
 * INVENT Mobile · Prueba EXTREMO A EXTREMO: la app Flutter (en el PC, SQLite sin cifrar vía FFI) contra la API PHP REAL
 * por HTTP, sobre la base aislada db_patrimonio_mobile_test. Nunca usa Apache ni db_patrimonio.
 *   C:\xampp\php\php.exe tests/mobile/e2e_movil.php
 * 1. Reconstruye la base aislada (copia de db_patrimonio_test + 014 + 015).
 * 2. Crea una inventariadora y su asignación (OFICINA + LISTA) usando la INTERFAZ WEB de asignaciones (smoke_runner).
 * 3. Arranca php -S 127.0.0.1:8099 con tests/mobile/servidor_e2e.php y un secreto aleatorio para el canal de control.
 * 4. Ejecuta mobile/test_e2e/e2e_api_test.dart (flutter test) con la URL y las credenciales por --dart-define.
 * 5. Detiene el servidor, borra SÓLO los archivos que la prueba creó en la carpeta de PRUEBAS (tests/bootstrap_uploads.php;
 *    el servidor nunca escribe en public/) y reconstruye la base.
 */
require_once __DIR__ . '/mobile_db.php';   // db_patrimonio_mobile_test o INVENT_MOBILE_TEST_DB
const PORT = 8099;
$root = dirname(__DIR__, 2);
require_once $root . '/app/Core/Env.php';
\App\Core\Env::load($root . '/.env');

function step(string $label, bool $ok, string $detail = ''): bool
{
    printf("%-6s %s%s\n", $ok ? 'OK' : 'FALLA', $label, $detail !== '' ? " — {$detail}" : '');
    return $ok;
}
function rebuild(): bool
{
    exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/preparar_bd_movil.php') . ' 2>&1', $out, $code);
    return $code === 0;
}
function web(string $method, string $uri, array $post, int $user): array
{
    putenv('SMOKE_DB_NAME=' . MOBILE_DB);
    $p = proc_open([PHP_BINARY, dirname(__DIR__) . '/smoke_runner.php', $method, $uri, json_encode($post ?: new stdClass()), (string)$user], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    $out = stream_get_contents($pipes[1]);
    stream_get_contents($pipes[2]);
    proc_close($p);
    putenv('SMOKE_DB_NAME');
    $meta = json_decode(substr($out, (int)strrpos($out, '@@SMOKE@@') + 9), true) ?: [];
    return [$meta['status'] ?? null, json_decode(base64_decode($meta['output'] ?? ''), true)];
}

require_once dirname(__DIR__) . '/bootstrap_uploads.php';
$uploads = test_uploads_dir();
$filesBefore = array_merge(glob("{$uploads}/*.*") ?: [], glob("{$uploads}/qrs/*.*") ?: []);
$ok = step('base aislada reconstruida', rebuild());
$server = null;
$exit = 1;
try {
    $pdo = new PDO('mysql:host=' . (getenv('DB_HOST') ?: 'localhost') . ';dbname=' . MOBILE_DB . ';charset=utf8mb4',
        getenv('DB_USER') ?: 'root', getenv('DB_PASS') !== false ? getenv('DB_PASS') : '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $pass = 'E2e#Movil2026';
    $pdo->prepare('INSERT INTO users (username, password, email, full_name, role_id, status) VALUES (?, ?, ?, ?, 2, 1)')
        ->execute(['e2e_movil', password_hash($pass, PASSWORD_BCRYPT), 'e2e@prueba.invalid', 'Inventariadora E2E']);
    $userId = (int)$pdo->lastInsertId();
    $open = (int)$pdo->query("SELECT id FROM inventory_campaigns WHERE status = 'OPEN' ORDER BY id LIMIT 1")->fetchColumn();
    $office = (int)$pdo->query("SELECT a.office_id FROM assets a WHERE a.operational_status = 'ACTIVO' AND a.office_id IS NOT NULL AND a.location_id IS NOT NULL
                                GROUP BY a.office_id HAVING COUNT(*) BETWEEN 5 AND 15 ORDER BY a.office_id LIMIT 1")->fetchColumn();
    $pdo->exec("UPDATE assets SET office_id = NULL, location_id = NULL WHERE id = (SELECT id FROM (SELECT id FROM assets WHERE operational_status = 'ACTIVO'
                AND office_id <> {$office} ORDER BY id DESC LIMIT 1) t)");
    $noPlace = (string)$pdo->query("SELECT custom_code FROM assets WHERE office_id IS NULL AND location_id IS NULL AND operational_status = 'ACTIVO' ORDER BY id DESC LIMIT 1")->fetchColumn();
    // Asignación exclusiva por bienes: la oficina sólo filtra la búsqueda; se asignan sus bienes y el que no tiene oficina
    [$st1, $found] = web('GET', "/api/inventario/asignaciones/bienes?campaign_id={$open}&offices={$office}&state=unassigned", [], 1);
    $ids = $found['data']['all_ids'] ?? [];
    $expected = (int)$pdo->query("SELECT COUNT(*) FROM assets WHERE office_id = {$office} AND operational_status = 'ACTIVO'")->fetchColumn();
    $ok = step("el filtro por oficina (offices) devuelve sólo los {$expected} bienes de la oficina", count($ids) === $expected, count($ids) . " de {$expected}") && $ok;
    $ids[] = (int)$pdo->query('SELECT id FROM assets WHERE custom_code = ' . $pdo->quote($noPlace))->fetchColumn();
    [$st2] = web('POST', '/api/inventario/asignaciones/asignar', ['campaign_id' => $open, 'user_id' => $userId, 'asset_ids' => $ids], 1);
    $ok = step('bienes de una oficina y uno sin oficina asignados desde la interfaz web', $st1 === 200 && $st2 === 200 && count($ids) > 1, "{$st1}/{$st2}") && $ok;

    $secret = bin2hex(random_bytes(16));
    $env = array_merge(getenv(), ['E2E_SECRET' => $secret]);
    $server = proc_open([PHP_BINARY, '-S', '127.0.0.1:' . PORT, __DIR__ . '/servidor_e2e.php'], [0 => ['pipe', 'r'], 1 => ['file', 'NUL', 'w'], 2 => ['file', 'NUL', 'w']], $pipes, $root, $env);
    $up = false;
    for ($i = 0; $i < 50 && !$up; $i++) {
        usleep(200000);
        $up = @fsockopen('127.0.0.1', PORT) !== false;
    }
    $ok = step('servidor php -S en 127.0.0.1:' . PORT . ' (base aislada)', $up) && $ok;

    $flutter = getenv('FLUTTER_BIN') ?: 'C:\\flutter\\bin\\flutter.bat';   // FLUTTER_BIN: otra instalación de Flutter
    $cmd = 'cd /d ' . escapeshellarg($root . '\\mobile') . ' && ' . escapeshellarg($flutter) . ' test test_e2e/e2e_api_test.dart'
        . ' --dart-define=INVENT_E2E_URL=http://127.0.0.1:' . PORT . '/invent'
        . ' --dart-define=E2E_SECRET=' . $secret . ' --dart-define=E2E_USER=e2e_movil --dart-define=E2E_PASS=' . escapeshellarg($pass)
        . ' --dart-define=E2E_USER_ID=' . $userId . ' 2>&1';
    passthru($cmd, $code);
    $ok = step('flutter test test_e2e/e2e_api_test.dart', $code === 0, "código {$code}") && $ok;
    $exit = $ok ? 0 : 1;
} finally {
    if (is_resource($server)) {
        $status = proc_get_status($server);
        exec('taskkill /F /T /PID ' . (int)$status['pid'] . ' 2>NUL');
        proc_close($server);
    }
    $new = array_diff(array_merge(glob("{$uploads}/*.*") ?: [], glob("{$uploads}/qrs/*.*") ?: []), $filesBefore);
    foreach ($new as $f) {
        @unlink($f);
    }
    step('limpieza: archivos de prueba eliminados de la carpeta de pruebas (' . count($new) . ')', true);
    step('limpieza: base aislada reconstruida', rebuild());
}
echo $exit === 0 ? "\nPrueba extremo a extremo OK\n" : "\nPrueba extremo a extremo con FALLAS\n";
exit($exit);
