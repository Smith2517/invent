<?php
/**
 * Prueba de humo del Sistema de Control Patrimonial (PHP CLI puro, sin frameworks).
 *
 *   php tests/smoke.php            -> ejecuta todos los casos
 *   php tests/smoke.php -v         -> muestra el inicio de la salida de los casos fallidos
 *
 * Cada caso corre en un proceso aparte (tests/smoke_runner.php) contra db_patrimonio_test.
 * Los IDs usados están elegidos para no disparar efectos externos:
 *   - bien 10 ya tiene su PNG de QR en disco (no se llama a api.qrserver.com);
 *   - centro de costo 3 y cuenta 2548 tienen bienes vinculados (el borrado se rechaza, no borra).
 * Único caso que escribe en la BD de prueba: crear campaña 2099 (§1.2), una sola vez.
 */

$verbose = in_array('-v', $argv, true);
$runner  = __DIR__ . '/smoke_runner.php';

$assetId    = 10;
$assetCode  = '010010012';
$costCenter = 3;
$account    = 2548;
// Campos obligatorios de un bien (sólo se usan en altas que deben ser rechazadas)
$assetBase  = ['subgroup_id' => 1, 'type' => 'PRUEBA', 'entry_date' => '2026-10-01', 'responsible_id' => 1,
               'office_id' => 1, 'location_id' => 1, 'funding_source_id' => 7];

// [nombre, método, URI, POST, expectativa, referencia del informe]
$cases = [
    // Páginas
    ['Dashboard',                 'GET', '/',                  [], 'html'],
    ['Bienes (listado)',          'GET', '/bienes',            [], 'html'],
    ['Toma de inventario',        'GET', '/inventario',        [], 'html'],
    ['Reportes',                  'GET', '/reports',           [], 'html'],
    ['Grupos',                    'GET', '/groups',            [], 'html'],
    ['Responsables',              'GET', '/responsibles',      [], 'html'],
    ['Oficinas',                  'GET', '/offices',           [], 'html'],
    ['Fuentes de financiamiento', 'GET', '/funding-sources',   [], 'html'],
    ['Locales',                   'GET', '/locations',         [], 'html'],
    ['Centros de costo',          'GET', '/cost-centers',      [], 'html'],
    ['Cuentas del activo',        'GET', '/asset-accounts',    [], 'html'],
    ['Clases SUNASS',             'GET', '/sunass-classes',    [], 'html'],
    ['Causales de baja',          'GET', '/discharge-reasons', [], 'html'],
    ['Roles',                     'GET', '/roles',             [], 'html'],
    ['Usuarios',                  'GET', '/users',             [], 'html'],
    ['Etiqueta térmica',          'GET', "/bienes/etiqueta/{$assetId}", [], 'html'],

    // Documentos
    ['Ficha PDF',                 'GET', "/bienes/ficha/{$assetId}", [], 'pdf'],
    ['Exportar CSV',              'GET', '/bienes/exportar',   [], 'csv', '§1.1'],

    // APIs de lectura
    ['API detalle bien',          'GET',  "/api/bienes/detalle/{$assetId}", [], 'json_ok'],
    ['API datatable bienes',      'POST', '/api/bienes/datatable', ['draw' => 1, 'start' => 0, 'length' => 10], 'json_dt'],
    ['API buscar por código',     'GET',  "/api/bienes/buscar-por-codigo?code={$assetCode}", [], 'json_ok'],
    ['API subgrupos por grupo',   'GET',  '/api/subgroups/by-group/1', [], 'json_any'],
    ['API lookup responsables',   'GET',  '/api/responsibles/lookup?term=a', [], 'json_ok'],
    ['API lookup centros costo',  'GET',  '/api/cost-centers/lookup?term=1', [], 'json_any'],
    ['API lookup cuentas',        'GET',  '/api/asset-accounts/lookup?term=33', [], 'json_any'],
    ['API datatable cuentas',     'POST', '/api/asset-accounts/datatable', ['draw' => 1, 'start' => 0, 'length' => 10], 'json_dt'],
    ['API lookup SUNASS',         'GET',  '/api/sunass-classes/lookup?term=a', [], 'json_any'],
    ['API lookup causales',       'GET',  '/api/discharge-reasons/lookup?term=a', [], 'json_any'],
    ['API detalle rol',           'GET',  '/api/roles/detalle/1', [], 'json_ok'],
    ['API detalle usuario',       'GET',  '/api/users/detalle/1', [], 'json_ok'],
    ['API detalle grupo',         'GET',  '/api/groups/detalle/1', [], 'json_ok'],
    ['API inventario: escanear',  'GET',  "/api/inventario/buscar-bien?query={$assetCode}", [], 'json_ok'],
    ['API inventario: catálogo',  'GET',  '/api/inventario/buscar-catalogo?query=silla', [], 'json_ok'],
    ['API inventario: datatable', 'POST', '/api/inventario/datatable', ['draw' => 1, 'start' => 0, 'length' => 10, 'campaign_id' => 1], 'json_dt'],
    ['API reportes sin filtro',   'POST', '/api/reports/buscar', [], 'json_ok'],
    ['API reportes con texto',    'POST', '/api/reports/buscar', ['search_text' => 'silla'], 'json_ok', '§1.3'],

    // APIs de escritura (rechazadas por validación o acotadas a la BD de prueba)
    ['Crear campaña 2099',        'POST', '/api/inventario/campana/crear', ['year' => 2099, 'title' => 'SMOKE TEST'], 'json_handled', '§1.2'],
    ['Eliminar centro de costo vinculado', 'POST', "/api/cost-centers/eliminar/{$costCenter}", [], 'json_handled', '§1.4'],
    ['Eliminar cuenta vinculada', 'POST', "/api/asset-accounts/eliminar/{$account}", [], 'json_handled', '§1.5'],

    ['Verificar con estado inválido', 'POST', '/api/inventario/verificar', ['campaign_id' => 1, 'asset_id' => $assetId, 'asset_status' => 'Excelente'], 'json_rejected', '§1.7'],

    ['Alta con código dado de baja', 'POST', '/api/bienes/guardar', $assetBase + ['custom_code' => 'PAT-0001'], 'json_rejected', '§1.8'],
    ['Alta con código activo',     'POST', '/api/bienes/guardar', $assetBase + ['custom_code' => $assetCode], 'json_rejected', '§1.8'],

    // Control de acceso
    ['Sin sesión → redirige',     'GET', '/bienes', [], 'redirect', null, 'anon'],
    ['Inventariador: Grupos sin CATALOG_VIEW → redirige', 'GET', '/groups', [], 'redirect', '§2.2', '2'],
    ['Inventariador: búsqueda de responsables (ASSET_VIEW)', 'GET', '/api/responsibles/lookup?q=a', [], 'json_any', '§2.2', '2'],
    ['Inventariador: guardar grupo → rechazo', 'POST', '/api/groups/guardar', ['code' => 'ZZ', 'description' => 'ZZ'], 'json_rejected', '§2.2', '2'],
];

function runCase(string $runner, string $method, string $uri, array $post, string $user): array
{
    $cmd = [PHP_BINARY, $runner, $method, $uri, json_encode($post ?: new stdClass()), $user];
    $proc = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $exit = proc_close($proc);

    $pos = strrpos($stdout, '@@SMOKE@@');
    if ($pos === false) {
        return ['error' => "sin resultado (exit {$exit}) " . trim($stderr . ' ' . $stdout)];
    }
    $res = json_decode(substr($stdout, $pos + 9), true);
    $res['output'] = base64_decode($res['output'] ?? '');
    $res['stray']  = trim(substr($stdout, 0, $pos) . $stderr);
    return $res;
}

function evaluate(string $expect, array $r): array
{
    if (isset($r['error'])) {
        return [false, $r['error']];
    }
    $out = $r['output'];
    if (!empty($r['qr_generated'])) {
        return [false, 'la petición generó un QR nuevo (efecto secundario: revisar el bien usado)'];
    }
    if ($r['fatal']) {
        return [false, 'Error fatal: ' . strtok($r['fatal'], "\n")];
    }
    foreach (['SQLSTATE', 'Fatal error', 'Uncaught', 'Warning:', 'Notice:', 'Deprecated:'] as $bad) {
        if (stripos($out, $bad) !== false) {
            return [false, "salida contiene '{$bad}'"];
        }
    }
    $json = json_decode($out, true);

    switch ($expect) {
        case 'html':
            return [stripos($out, '</html>') !== false, 'HTML incompleto (' . strlen($out) . ' bytes)'];
        case 'pdf':
            return [strncmp($out, '%PDF', 4) === 0, 'no es PDF'];
        case 'csv':
            return [strncmp($out, "\xEF\xBB\xBF", 3) === 0 && strpos($out, ';') !== false, 'no es CSV'];
        case 'json_ok':
            return [is_array($json) && ($json['success'] ?? false) === true, 'JSON sin success=true: ' . substr($out, 0, 160)];
        case 'json_dt':
            return [is_array($json) && isset($json['data']) && !isset($json['error']), 'respuesta DataTables inválida: ' . substr($out, 0, 160)];
        case 'json_any':
            return [is_array($json), 'no es JSON: ' . substr($out, 0, 160)];
        case 'json_handled':
            return [is_array($json) && array_key_exists('success', $json), 'no es JSON controlado: ' . substr($out, 0, 160)];
        case 'json_rejected':
            return [is_array($json) && ($json['success'] ?? null) === false, 'se esperaba rechazo (success=false): ' . substr($out, 0, 160)];
        case 'redirect':
            return [$out === '', 'se esperaba redirección sin contenido'];
    }
    return [false, "expectativa desconocida {$expect}"];
}

$ok = 0;
$fail = 0;
printf("Prueba de humo — %s — BD: db_patrimonio_test\n\n", date('Y-m-d H:i:s'));
foreach ($cases as $c) {
    [$name, $method, $uri, $post, $expect] = $c;
    $ref  = $c[5] ?? null;
    $user = $c[6] ?? '1';

    $r = runCase($runner, $method, $uri, $post, $user);
    [$passed, $why] = evaluate($expect, $r);
    $passed ? $ok++ : $fail++;

    $detail = '';
    if ($passed && in_array($expect, ['json_handled', 'json_rejected'], true)) {
        $j = json_decode($r['output'], true);
        $detail = ' — ' . mb_substr((string)($j['message'] ?? ''), 0, 80);
    }
    printf("%-6s %-36s %-5s %-48s%s%s\n",
        $passed ? 'OK' : 'FALLA', $name, $method, $uri, $ref ? " [{$ref}]" : '', $passed ? $detail : '');
    if (!$passed) {
        echo "       → {$why}\n";
        if ($verbose && isset($r['output'])) {
            echo '       ' . str_replace("\n", "\n       ", substr(strip_tags($r['output']), 0, 400)) . "\n";
        }
    }
}
// Limpieza: retirar la campaña creada por el caso §1.2 para que cada corrida sea idéntica
// (sólo en db_patrimonio_test; la conexión se valida antes de borrar)
require_once dirname(__DIR__) . '/app/Core/Env.php';
\App\Core\Env::load(dirname(__DIR__) . '/.env');
$pdo = new PDO(
    'mysql:host=' . (getenv('DB_HOST') ?: 'localhost') . ';dbname=db_patrimonio_test;charset=utf8mb4',
    getenv('DB_USER') ?: 'root',
    getenv('DB_PASS') !== false ? getenv('DB_PASS') : '',
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);
if ($pdo->query('SELECT DATABASE()')->fetchColumn() === 'db_patrimonio_test') {
    $pdo->exec("DELETE FROM inventory_campaigns WHERE year = 2099 AND title = 'SMOKE TEST'");
}

printf("\nTotal: %d  OK: %d  FALLA: %d\n", $ok + $fail, $ok, $fail);
exit($fail > 0 ? 1 : 0);
