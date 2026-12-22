<?php
/**
 * INVENT Mobile · Entorno AISLADO para probar la app en un TELÉFONO conectado por USB (validación posterior a la Fase 3).
 *   C:\xampp\php\php.exe tests/mobile/entorno_dispositivo.php <archivo_estado.json> <archivo_parada>
 *
 * 1. Reconstruye db_patrimonio_mobile_test (copia de db_patrimonio_test + 014 + 015). NUNCA toca db_patrimonio.
 * 2. Crea usuarios de PRUEBA con contraseña aleatoria (A = movil_prueba, B = movil_prueba_b, uno sin asignación) y
 *    asignaciones exclusivas por lista (A: bienes de una oficina + uno sin oficina; B: otra oficina; A también en una
 *    campaña que luego se cierra) usando la
 *    interfaz web de asignaciones (smoke_runner).
 * 3. Arranca php -S 127.0.0.1:8099 (tests/mobile/servidor_e2e.php: base aislada, fotos y QR en la carpeta de pruebas)
 *    y lo lleva al teléfono con «adb reverse tcp:8099 tcp:8099» (túnel USB: nada se expone a la red local ni a internet;
 *    en el teléfono la URL es http://127.0.0.1:8099/invent).
 * 4. Escribe el estado (credenciales de prueba, secreto del canal de control, datos) en <archivo_estado.json>, FUERA del
 *    proyecto, y espera hasta que exista <archivo_parada>.
 * 5. Al terminar: detiene el servidor, quita el túnel, borra los archivos creados en la carpeta de pruebas y reconstruye
 *    la base aislada.
 */
const MOBILE_DB = 'db_patrimonio_mobile_test';
const PORT = 8099;
[$self, $stateFile, $stopFile] = array_pad($argv, 3, null);
if (!$stateFile || !$stopFile) {
    fwrite(STDERR, "Uso: php entorno_dispositivo.php <estado.json> <archivo_parada>\n");
    exit(2);
}
$root = dirname(__DIR__, 2);
require_once $root . '/app/Core/Env.php';
require_once dirname(__DIR__) . '/bootstrap_uploads.php';
\App\Core\Env::load($root . '/.env');
$adb = getenv('ADB_BIN') ?: getenv('LOCALAPPDATA') . '\\Android\\Sdk\\platform-tools\\adb.exe';
$uploads = test_uploads_dir();
$filesBefore = array_merge(glob("{$uploads}/*.*") ?: [], glob("{$uploads}/qrs/*.*") ?: []);

function say(string $m): void
{
    echo date('H:i:s') . " {$m}\n";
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

if (!rebuild()) {
    exit("No se pudo preparar la base aislada\n");
}
say('base aislada lista');
$pdo = new PDO('mysql:host=' . (getenv('DB_HOST') ?: 'localhost') . ';dbname=' . MOBILE_DB . ';charset=utf8mb4',
    getenv('DB_USER') ?: 'root', getenv('DB_PASS') !== false ? getenv('DB_PASS') : '',
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
if ($pdo->query('SELECT DATABASE()')->fetchColumn() !== MOBILE_DB) {
    exit("ABORTADO: no es la base aislada\n");
}
$pass = 'Disp-' . bin2hex(random_bytes(4));
$mk = function (string $u, string $name) use ($pdo, $pass): int {
    $pdo->prepare('INSERT INTO users (username, password, email, full_name, role_id, status) VALUES (?, ?, ?, ?, 2, 1)')
        ->execute([$u, password_hash($pass, PASSWORD_BCRYPT), "{$u}@prueba.invalid", $name]);
    return (int)$pdo->lastInsertId();
};
$userId = $mk('movil_prueba', 'Inventariadora de PRUEBA (dispositivo)');
$otherId = $mk('movil_sin_asignar', 'Usuario de PRUEBA sin asignación');
$userB = $mk('movil_prueba_b', 'Inventariador B de PRUEBA (dispositivo)');
$open = (int)$pdo->query("SELECT id FROM inventory_campaigns WHERE status = 'OPEN' ORDER BY id LIMIT 1")->fetchColumn();
$office = (int)$pdo->query("SELECT a.office_id FROM assets a WHERE a.operational_status = 'ACTIVO' AND a.office_id IS NOT NULL AND a.location_id IS NOT NULL
                            GROUP BY a.office_id HAVING COUNT(*) BETWEEN 6 AND 15 ORDER BY a.office_id LIMIT 1")->fetchColumn();
$officeB = (int)$pdo->query("SELECT a.office_id FROM assets a WHERE a.operational_status = 'ACTIVO' AND a.office_id IS NOT NULL AND a.office_id <> {$office}
                             GROUP BY a.office_id HAVING COUNT(*) BETWEEN 4 AND 15 ORDER BY a.office_id LIMIT 1")->fetchColumn();
$noPlaceId = (int)$pdo->query("SELECT id FROM assets WHERE operational_status = 'ACTIVO' AND office_id NOT IN ({$office}, {$officeB}) ORDER BY id DESC LIMIT 1")->fetchColumn();
$pdo->exec("UPDATE assets SET office_id = NULL, location_id = NULL WHERE id = {$noPlaceId}");   // sólo en la base aislada
$noPlace = (string)$pdo->query("SELECT custom_code FROM assets WHERE id = {$noPlaceId}")->fetchColumn();
$pdo->exec("INSERT INTO inventory_campaigns (year, title, status, start_date) VALUES (2079, 'PRUEBA DISPOSITIVO (se cerrará)', 'OPEN', '2079-01-01')");
$closed = (int)$pdo->lastInsertId();
// Asignación exclusiva por bienes: la oficina sólo filtra la búsqueda (parámetro vigente «offices»; con el antiguo
// «office» el filtro se ignoraba y se asignaban los primeros 500 bienes). Se asignan TODOS los resultados (all_ids, no
// sólo la página visible) y, a la usuaria A, también el bien sin oficina. B recibe los bienes de otra oficina.
[$s1, $found] = web('GET', "/api/inventario/asignaciones/bienes?campaign_id={$open}&offices={$office}&state=unassigned", [], 1);
$ids = array_merge($found['data']['all_ids'] ?? [], [$noPlaceId]);
[$s2] = web('POST', '/api/inventario/asignaciones/asignar', ['campaign_id' => $open, 'user_id' => $userId, 'asset_ids' => $ids], 1);
[$s3] = web('POST', '/api/inventario/asignaciones/asignar', ['campaign_id' => $closed, 'user_id' => $userId, 'asset_ids' => $ids], 1);
[$s4, $foundB] = web('GET', "/api/inventario/asignaciones/bienes?campaign_id={$open}&offices={$officeB}&state=unassigned", [], 1);
$idsB = $foundB['data']['all_ids'] ?? [];
[$s5] = web('POST', '/api/inventario/asignaciones/asignar', ['campaign_id' => $open, 'user_id' => $userB, 'asset_ids' => $idsB], 1);
$pdo->exec("UPDATE inventory_campaigns SET status = 'CLOSED', closed_at = NOW() WHERE id = {$closed}");   // asignada y luego cerrada
say("asignaciones creadas desde la web: {$s1}/{$s2}/{$s3}/{$s4}/{$s5} · A: " . count($ids) . ' bienes (oficina ' . $office
    . ' + 1 sin oficina) · B: ' . count($idsB) . " bienes (oficina {$officeB})");
$codes = $pdo->query("SELECT id, custom_code, type FROM assets WHERE office_id = {$office} AND operational_status = 'ACTIVO' ORDER BY id")->fetchAll();
$codesB = $pdo->query("SELECT id, custom_code, type FROM assets WHERE office_id = {$officeB} AND operational_status = 'ACTIVO' ORDER BY id")->fetchAll();
$outside = $codesB[0]['custom_code'] ?? null;   // un bien de B: para A está fuera de su asignación
$discharged = $pdo->query("SELECT custom_code FROM assets WHERE operational_status = 'DADO_DE_BAJA' ORDER BY id LIMIT 1")->fetchColumn();

$secret = bin2hex(random_bytes(16));
$env = array_merge(getenv(), ['E2E_SECRET' => $secret]);
$server = proc_open([PHP_BINARY, '-S', '127.0.0.1:' . PORT, __DIR__ . '/servidor_e2e.php'], [0 => ['pipe', 'r'], 1 => ['file', 'NUL', 'w'], 2 => ['file', 'NUL', 'w']], $pipes, $root, $env);
$up = false;
for ($i = 0; $i < 50 && !$up; $i++) {
    usleep(200000);
    $up = @fsockopen('127.0.0.1', PORT) !== false;
}
exec(escapeshellarg($adb) . ' reverse tcp:' . PORT . ' tcp:' . PORT . ' 2>&1', $o, $rc);
say('servidor php -S ' . ($up ? 'activo' : 'NO activo') . '; adb reverse ' . ($rc === 0 ? 'activo' : 'FALLÓ: ' . implode(' ', $o)));

file_put_contents($stateFile, json_encode([
    'url_telefono' => 'http://127.0.0.1:' . PORT . '/invent', 'usuario' => 'movil_prueba', 'usuario_sin_asignar' => 'movil_sin_asignar',
    'usuario_b' => 'movil_prueba_b', 'user_b_id' => $userB, 'office_b_id' => $officeB, 'office_b_assets' => $codesB, 'assigned_a' => count($ids),
    'assigned_b' => count($idsB),
    'password' => $pass, 'user_id' => $userId, 'other_id' => $otherId, 'secret' => $secret, 'campaign_id' => $open, 'closed_campaign_id' => $closed,
    'office_id' => $office, 'no_place_code' => $noPlace, 'no_place_id' => $noPlaceId, 'office_assets' => $codes,
    'outside_code' => $outside, 'discharged_code' => $discharged,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
say('estado escrito; esperando la señal de parada');

while (!is_file($stopFile)) {
    sleep(1);
    if (is_resource($server) && !proc_get_status($server)['running']) {
        say('el servidor se detuvo inesperadamente');
        break;
    }
}
$st = proc_get_status($server);
exec('taskkill /F /T /PID ' . (int)$st['pid'] . ' 2>NUL');
proc_close($server);
exec(escapeshellarg($adb) . ' reverse --remove tcp:' . PORT . ' 2>&1');
$new = array_diff(array_merge(glob("{$uploads}/*.*") ?: [], glob("{$uploads}/qrs/*.*") ?: []), $filesBefore);
foreach ($new as $f) {
    @unlink($f);
}
say('servidor detenido, túnel quitado, ' . count($new) . ' archivos de prueba borrados de la carpeta de pruebas');
say('base aislada reconstruida: ' . (rebuild() ? 'sí' : 'NO'));
@unlink($stateFile);
