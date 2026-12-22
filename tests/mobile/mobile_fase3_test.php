<?php
/**
 * INVENT Mobile · Fase 3: asignaciones (web), autorización, sincronización, conflictos y evidencias.
 * SOLO contra la base aislada db_patrimonio_mobile_test, que este script RECONSTRUYE al empezar y al terminar
 * (tests/mobile/preparar_bd_movil.php: copia de db_patrimonio_test + migraciones 014 y 015). La tabla movements es de
 * sólo inserción (triggers), por eso no se limpia fila a fila: se recrea la base aislada completa.
 *   C:\xampp\php\php.exe tests/mobile/mobile_fase3_test.php
 * Archivos: la API escribe fotos y QR en la carpeta de PRUEBAS (tests/bootstrap_uploads.php), nunca en public/; al final se
 * borran sólo los que esta prueba creó allí.
 */
require_once __DIR__ . '/mobile_db.php';   // db_patrimonio_mobile_test o INVENT_MOBILE_TEST_DB
$root = dirname(__DIR__, 2);
require_once $root . '/app/Core/Env.php';
\App\Core\Env::load($root . '/.env');

$fails = 0;
function check(string $label, bool $ok, string $detail = ''): void
{
    global $fails;
    $ok || $fails++;
    printf("%-6s %s%s\n", $ok ? 'OK' : 'FALLA', $label, $detail !== '' ? " — {$detail}" : '');
}
function rebuild(): bool
{
    exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/preparar_bd_movil.php') . ' 2>&1', $out, $code);
    return $code === 0;
}
/** Petición a la API móvil (proceso aislado, base aislada). @return array{0:?int,1:?array} */
function api(string $method, string $uri, array $body = [], ?string $token = null): array
{
    $token !== null ? putenv("MOBILE_AUTH=Bearer {$token}") : putenv('MOBILE_AUTH');
    $p = proc_open([PHP_BINARY, __DIR__ . '/mobile_runner.php', $method, $uri, json_encode($body ?: new stdClass())], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    $out = stream_get_contents($pipes[1]);
    $err = stream_get_contents($pipes[2]);
    proc_close($p);
    putenv('MOBILE_AUTH');
    $meta = json_decode(substr($out, (int)strrpos($out, '@@MOBILE@@') + 10), true) ?: [];
    if (!empty($meta['fatal'])) {
        fwrite(STDERR, "FATAL API: {$meta['fatal']}\n");
    }
    return [$meta['status'] ?? null, json_decode(base64_decode($meta['output'] ?? ''), true)];
}
/** Petición web con sesión del usuario indicado (smoke_runner sobre la base indicada). @return array{0:?int,1:?array,2:string} */
function web(string $method, string $uri, array $post = [], int|string $user = 1, string $db = MOBILE_DB): array
{
    putenv("SMOKE_DB_NAME={$db}");
    $p = proc_open([PHP_BINARY, dirname(__DIR__) . '/smoke_runner.php', $method, $uri, json_encode($post ?: new stdClass()), (string)$user], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    $out = stream_get_contents($pipes[1]);
    stream_get_contents($pipes[2]);
    proc_close($p);
    putenv('SMOKE_DB_NAME');
    $meta = json_decode(substr($out, (int)strrpos($out, '@@SMOKE@@') + 9), true) ?: [];
    if (!empty($meta['fatal'])) {
        fwrite(STDERR, "FATAL WEB: {$meta['fatal']}\n");
    }
    $raw = base64_decode($meta['output'] ?? '');
    // En CLI una página renderizada sin código explícito informa null: equivale a 200
    return [$meta['status'] ?? ($raw !== '' && empty($meta['fatal']) ? 200 : null), json_decode($raw, true), $raw];
}
/** Petición web en un proceso que se deja corriendo (para probar solicitudes simultáneas). */
function webAsync(string $method, string $uri, array $post = [], int|string $user = 1, string $db = MOBILE_DB): array
{
    putenv("SMOKE_DB_NAME={$db}");
    $proc = proc_open([PHP_BINARY, dirname(__DIR__) . '/smoke_runner.php', $method, $uri, json_encode($post ?: new stdClass()), (string)$user], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    putenv('SMOKE_DB_NAME');
    return ['proc' => $proc, 'pipes' => $pipes];
}
/** Espera el proceso de webAsync. @return array{0:?int,1:?array} */
function webWait(array $p): array
{
    $out = stream_get_contents($p['pipes'][1]);
    stream_get_contents($p['pipes'][2]);
    proc_close($p['proc']);
    $meta = json_decode(substr($out, (int)strrpos($out, '@@SMOKE@@') + 9), true) ?: [];
    return [$meta['status'] ?? null, json_decode(base64_decode($meta['output'] ?? ''), true)];
}
$uuid = function (): string {
    $b = random_bytes(16);
    $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
    $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
};

require_once dirname(__DIR__) . '/bootstrap_uploads.php';
$uploads = test_uploads_dir();
$filesBefore = array_merge(glob("{$uploads}/*.*") ?: [], glob("{$uploads}/qrs/*.*") ?: []);

check('base aislada reconstruida (copia de db_patrimonio_test + 014 + 015)', rebuild());
$pdo = new PDO('mysql:host=' . (getenv('DB_HOST') ?: 'localhost') . ';dbname=' . MOBILE_DB . ';charset=utf8mb4',
    getenv('DB_USER') ?: 'root', getenv('DB_PASS') !== false ? getenv('DB_PASS') : '',
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
if ($pdo->query('SELECT DATABASE()')->fetchColumn() !== MOBILE_DB) {
    exit("ABORTADO: no es la base aislada\n");
}
// Las asignaciones antiguas por OFICINA que crean estas pruebas sólo se admiten con mantenimiento autorizado (015)
$pdo->exec("SET @asignaciones_mantenimiento = 'AUTORIZADO'");
$one = function (string $sql, array $p = []) use ($pdo) { $s = $pdo->prepare($sql); $s->execute($p); return $s->fetchColumn(); };
$row = function (string $sql, array $p = []) use ($pdo) { $s = $pdo->prepare($sql); $s->execute($p); return $s->fetch(); };

try {
    // ── Datos de la prueba (base aislada) ───────────────────────────────────────────────────────────────────
    $pass = 'Prueba#Fase3';
    $mkUser = function (string $name, int $role) use ($pdo, $pass): int {
        $pdo->prepare('INSERT INTO users (username, password, email, full_name, role_id, status) VALUES (?, ?, ?, ?, ?, 1)')
            ->execute([$name, password_hash($pass, PASSWORD_BCRYPT), "{$name}@prueba.invalid", 'Prueba ' . strtoupper($name), $role]);
        return (int)$pdo->lastInsertId();
    };
    $uA = $mkUser('f3_ana', 2);
    $uB = $mkUser('f3_beto', 2);
    $uC = $mkUser('f3_consulta', 3);
    $uD = $mkUser('f3_dora', 2);
    $uE = $mkUser('f3_eva', 2);
    $open = (int)$one("SELECT id FROM inventory_campaigns WHERE status = 'OPEN' ORDER BY id LIMIT 1");
    $pdo->exec("INSERT INTO inventory_campaigns (year, title, status, start_date, closed_at) VALUES (2079, 'F3 CERRADA', 'CLOSED', '2079-01-01', NOW())");
    $closed = (int)$pdo->lastInsertId();
    $office = (int)$one("SELECT a.office_id FROM assets a LEFT JOIN inventory_verifications v ON v.asset_id = a.id AND v.campaign_id = ?
                         WHERE a.operational_status = 'ACTIVO' AND v.id IS NULL AND a.office_id IS NOT NULL
                         GROUP BY a.office_id HAVING COUNT(*) BETWEEN 6 AND 15 ORDER BY a.office_id LIMIT 1", [$open]);
    $office2 = (int)$one('SELECT id FROM offices WHERE status = 1 AND deleted_at IS NULL AND id <> ? ORDER BY id LIMIT 1', [$office]);
    $pdo->exec("UPDATE assets SET office_id = NULL, location_id = NULL WHERE id = (SELECT id FROM (SELECT id FROM assets WHERE operational_status = 'ACTIVO' AND office_id <> {$office} ORDER BY id DESC LIMIT 1) t)");
    $noPlace = (int)$one("SELECT id FROM assets WHERE office_id IS NULL AND location_id IS NULL AND operational_status = 'ACTIVO' ORDER BY id DESC LIMIT 1");
    $noPlaceCode = (string)$one('SELECT custom_code FROM assets WHERE id = ?', [$noPlace]);
    $outside = (int)$one("SELECT id FROM assets WHERE operational_status = 'ACTIVO' AND office_id <> ? AND id <> ? ORDER BY id LIMIT 1", [$office, $noPlace]);
    $outsideCode = (string)$one('SELECT custom_code FROM assets WHERE id = ?', [$outside]);
    $dischargedCode = (string)$one("SELECT custom_code FROM assets WHERE operational_status = 'DADO_DE_BAJA' ORDER BY id LIMIT 1");
    $reason = (int)$one('SELECT id FROM discharge_reasons WHERE status = 1 AND deleted_at IS NULL ORDER BY id LIMIT 1');
    $pdo->exec("INSERT INTO discharge_reasons (code, name, status) VALUES ('F3INACT', 'MOTIVO INACTIVO F3', 0)");
    $inactiveReason = (int)$pdo->lastInsertId();
    $assetsTotal = (int)$one('SELECT COUNT(*) FROM assets');

    // ── 1 · Asignación EXCLUSIVA de bienes por campaña (interfaz web) ────────────────────────────────────────
    [$st, , $html] = web('GET', "/inventario/asignaciones?campaign_id={$open}", [], 1);
    check('Web: la pantalla de asignaciones carga (administrador) con el panel y la selección de bienes', $st === 200 && str_contains($html, 'Campaña y asignaciones')
        && str_contains($html, 'assignmentSummary') && str_contains($html, 'id="assignCard"'), "status {$st}");
    [$st, , $html] = web('GET', "/inventario/asignaciones?campaign_id={$open}", [], $uC);
    check('Web: con INVENTORY_VIEW sin INVENTORY_CREATE se consulta el panel, sin selección para asignar', $st === 200 && str_contains($html, 'assignmentSummary')
        && !str_contains($html, 'id="assignCard"'), "status {$st}");
    [$st, , $html] = web('GET', '/inventario/asignaciones', [], 1, 'db_patrimonio_test');
    check('Web: sin las migraciones (db_patrimonio_test) la pantalla informa que no está habilitada', $st === 200 && str_contains($html, 'assignmentsUnavailable'), "status {$st}");
    [$st] = web('POST', '/api/inventario/asignaciones/asignar', ['campaign_id' => $open, 'user_id' => $uA, 'asset_ids' => [$noPlace]], 1, 'db_patrimonio_test');
    check('Web: sin las migraciones, asignar responde 503 y no escribe', $st === 503, "status {$st}");
    [$st, , $html] = web('GET', '/', [], 1);
    [, , $html2] = web('GET', '/', [], 1, 'db_patrimonio_test');
    check('Web: el menú muestra «Campañas y asignaciones» (con y sin el módulo móvil: las campañas existen igual)',
        str_contains($html, '/inventario/campanas') && str_contains($html2, '/inventario/campanas'));

    // ── 0 · Campañas: listado, creación, edición y cierre (endpoints existentes) ─────────────────────────────
    [$st, , $html] = web('GET', '/inventario/campanas', [], 1);
    check('Campañas: el listado carga con «Nueva campaña» para quien gestiona', $st === 200 && str_contains($html, 'campaignsTable') && str_contains($html, 'id="btnNewCampaign"'), "status {$st}");
    [$st, , $html] = web('GET', '/inventario/campanas', [], $uC);
    check('Campañas: con sólo INVENTORY_VIEW se consulta, sin crear', $st === 200 && str_contains($html, 'campaignsTable') && !str_contains($html, 'id="btnNewCampaign"'), "status {$st}");
    [$st, $j, $html] = web('GET', '/api/inventario/campanas', [], 'anon');
    check('Campañas: sin sesión no se consulta el listado', $st !== 200 && !isset($j['data']['campaigns']), "status {$st}");
    [$st, $j] = web('GET', '/api/inventario/campanas', [], 1, 'db_patrimonio_test');
    $rowsNoMod = $j['data']['campaigns'] ?? [];
    check('Campañas: sin el módulo móvil (como la base real) el listado funciona; la asignación figura como no disponible (null), sin inventar cifras',
        $st === 200 && $rowsNoMod && ($j['data']['assignments_available'] ?? true) === false && $rowsNoMod[0]['assigned'] === null && is_int($rowsNoMod[0]['total']), "status {$st}");
    [$st, , $html] = web('GET', "/inventario/campanas/{$rowsNoMod[0]['id']}", [], 1, 'db_patrimonio_test');
    check('Detalle sin el módulo móvil: datos y avance de la campaña, con aviso de asignación no habilitada', $st === 200 && str_contains($html, 'campaignCard')
        && str_contains($html, 'assignmentsUnavailable'), "status {$st}");
    $newCampaign = fn(array $p, int|string $by = 1) => web('POST', '/api/inventario/campana/crear', $p + ['title' => 'F3 PLAN', 'start_date' => '2081-01-01'], $by);
    [$st] = $newCampaign(['year' => '2081'], $uC);
    check('Crear campaña sin INVENTORY_CREATE → 403', $st === 403, "status {$st}");
    [$st, $j] = $newCampaign(['year' => '2081', 'end_date' => '2080-12-31']);
    check('Crear campaña con fin anterior al inicio → 422 (validación en el servidor)', $st === 422, "status {$st}: " . ($j['message'] ?? ''));
    [$st, $j] = $newCampaign(['year' => '20x1']);
    check('Crear campaña con año inválido → 422', $st === 422, "status {$st}");
    [$st, $j] = $newCampaign(['year' => '2081', 'description' => 'Prueba de planificación']);
    $plan = (int)($j['data']['campaign_id'] ?? 0);
    check('Crear campaña → ABIERTA y auditada (CREATE_CAMPAIGN)', $st === 200 && $plan > 0 && $one('SELECT status FROM inventory_campaigns WHERE id = ?', [$plan]) === 'OPEN'
        && (int)$one("SELECT COUNT(*) FROM audit_logs WHERE action = 'CREATE_CAMPAIGN' AND affected_record_id = ?", [$plan]) === 1, "status {$st}");
    [$st] = $newCampaign(['year' => '2081']);
    check('Una campaña por año: repetir el año → 422', $st === 422, "status {$st}");
    [$st, $j] = web('GET', '/api/inventario/campanas', [], 1);
    $listed = array_column($j['data']['campaigns'] ?? [], null, 'id');
    check('La campaña creada aparece en el listado con sus indicadores reales (sin responsables)', $st === 200 && isset($listed[$plan])
        && $listed[$plan]['responsibles'] === 0 && $listed[$plan]['assigned'] === 0 && $listed[$plan]['pending_assignment'] === $listed[$plan]['total'], "status {$st}");
    [$st, $j] = web('POST', "/api/inventario/campana/actualizar/{$plan}", ['title' => 'F3 PLAN EDITADA', 'start_date' => '2081-02-01', 'end_date' => '2081-01-01'], 1);
    check('Editar con fechas incoherentes → 422', $st === 422, "status {$st}");
    [$st, $j] = web('POST', "/api/inventario/campana/actualizar/{$plan}", ['title' => 'F3 PLAN EDITADA', 'start_date' => '2081-02-01', 'end_date' => '2081-12-31'], 1);
    check('Editar campaña abierta → 200', $st === 200 && $one('SELECT title FROM inventory_campaigns WHERE id = ?', [$plan]) === 'F3 PLAN EDITADA', "status {$st}");
    [$st, , $html] = web('GET', "/inventario/campanas/{$plan}", [], 1);
    check('Detalle de la campaña: datos, indicadores, responsables y asignación', $st === 200 && str_contains($html, 'F3 PLAN EDITADA') && str_contains($html, 'assignmentSummary')
        && str_contains($html, 'id="btnAddResponsibles"') && str_contains($html, 'id="assignCard"'), "status {$st}");
    [$st, $j] = web('POST', "/api/inventario/campana/cerrar/{$plan}", [], 1);
    check('Cerrar con bienes sin verificar exige confirmación (409)', $st === 409 && ($j['data']['requires_confirmation'] ?? false) === true, "status {$st}");
    [$st] = web('POST', "/api/inventario/campana/cerrar/{$plan}", ['confirm_pending' => '1'], 1);
    check('Cerrar confirmado → CERRADA (closed_by y closed_at)', $st === 200 && $one('SELECT status FROM inventory_campaigns WHERE id = ?', [$plan]) === 'CLOSED'
        && (int)$one('SELECT closed_by FROM inventory_campaigns WHERE id = ?', [$plan]) === 1, "status {$st}");
    [$st] = web('POST', "/api/inventario/campana/actualizar/{$plan}", ['title' => 'X', 'start_date' => '2081-02-01'], 1);
    [$st2] = web('POST', '/api/inventario/asignaciones/responsables', ['campaign_id' => $plan, 'user_ids' => [$uA]], 1);
    check('Campaña cerrada: no se edita ni recibe responsables (422)', $st === 422 && $st2 === 422, "{$st}/{$st2}");
    [$st, , $html] = web('GET', "/inventario/campanas/{$plan}", [], 1);
    check('Detalle de campaña cerrada: sólo consulta (sin acciones de gestión)', $st === 200 && !str_contains($html, 'id="btnAddResponsibles"') && !str_contains($html, 'id="assignCard"')
        && !str_contains($html, 'id="btnCloseCampaign"'), "status {$st}");

    $search = fn(array $f) => web('GET', '/api/inventario/asignaciones/bienes?' . http_build_query($f + ['campaign_id' => $open]), [], 1);
    $assign = fn(int $u, array $ids, int|string $by = 1, int $camp = 0) => web('POST', '/api/inventario/asignaciones/asignar', ['campaign_id' => $camp ?: $open, 'user_id' => $u, 'asset_ids' => $ids], $by);
    $previewOf = fn(int $u, array $ids) => web('POST', '/api/inventario/asignaciones/revisar', ['campaign_id' => $open, 'user_id' => $u, 'asset_ids' => $ids], 1);
    $summary = fn() => web('GET', "/api/inventario/asignaciones/resumen?campaign_id={$open}", [], $uC)[1]['data'] ?? [];
    $holders = fn(int $assetId) => (int)$one("SELECT COUNT(DISTINCT s.user_id) FROM inventory_campaign_assignments s JOIN inventory_campaign_assignment_assets x ON x.assignment_id = s.id
                                               WHERE s.campaign_id = ? AND s.status = 'ACTIVA' AND x.asset_id = ?", [$open, $assetId]);

    // Filtros: las oficinas sólo filtran; la selección es explícita
    [$st, $j] = $search(['offices' => [$office], 'state' => 'unassigned']);
    $officeIds = array_column($j['data']['assets'] ?? [], 'id');
    check('Búsqueda: filtro por oficina devuelve sus bienes de la campaña, sin responsable, con estado de conservación y código como texto',
        $st === 200 && count($officeIds) >= 6 && !array_filter($j['data']['assets'], fn($a) => $a['assignees'] !== [])
        && array_key_exists('condition', $j['data']['assets'][0]) && is_string($j['data']['assets'][0]['custom_code']), "status {$st}, " . count($officeIds));
    [, $j2] = $search(['offices' => [$office2], 'state' => 'unassigned']);
    [$st, $jm] = $search(['offices' => [$office, $office2], 'state' => 'unassigned']);
    $both = array_column($jm['data']['assets'] ?? [], 'id');
    sort($both);
    $expectBoth = array_merge($officeIds, array_column($j2['data']['assets'] ?? [], 'id'));
    sort($expectBoth);
    check('Búsqueda: VARIAS oficinas a la vez = unión de ambas; «todo el resultado» trae todos los ids', $st === 200 && $both === $expectBoth
        && count($jm['data']['all_ids'] ?? []) === ($jm['data']['total'] ?? -1), count($both) . ' / ' . count($expectBoth));
    [$st, $j] = $search(['offices' => ['none'], 'location' => 'none']);
    check('Búsqueda: «Sin oficina» y «Sin ubicación» encuentran el bien sin oficina ni ubicación', $st === 200 && in_array($noPlace, array_column($j['data']['assets'] ?? [], 'id'), true), "status {$st}");
    [$st, $j] = $search(['q' => $noPlaceCode]);
    check('Búsqueda: por código', $st === 200 && array_column($j['data']['assets'] ?? [], 'id') === [$noPlace], "status {$st}");

    // Permisos y validaciones
    [$st] = $assign($uA, [$noPlace], $uA);
    check('Web: un inventariador (sin INVENTORY_CREATE) no puede asignar → 403', $st === 403, "status {$st}");
    [$st, $j] = $assign($uC, [$noPlace]);
    check('Web: no se asigna a un usuario sin INVENTORY_EDIT → 422', $st === 422, "status {$st}: " . ($j['message'] ?? ''));
    [$st, $j] = $assign($uA, []);
    check('Web: selección vacía → 422', $st === 422, "status {$st}");
    [$st, $j] = $assign($uA, [99999999]);
    check('Web: bien inexistente → 422; no se crean bienes', $st === 422 && (int)$one('SELECT COUNT(*) FROM assets') === $assetsTotal, "status {$st}");
    [$st, $j] = $assign($uA, [(int)$one('SELECT id FROM assets WHERE custom_code = ?', [$dischargedCode])]);
    check('Web: bien dado de baja (fuera de la campaña) → 422', $st === 422, "status {$st}");
    [$st, $j] = $assign($uA, [$noPlace], 1, $closed);
    check('Web: no se asigna en una campaña CERRADA → 422', $st === 422, "status {$st}");

    // Revisión previa y asignación de A: bienes de VARIAS oficinas (su oficina + otra) y un bien sin oficina
    $listA = array_merge($officeIds, [$noPlace, $outside]);
    [$st, $j] = $previewOf($uA, $listA);
    check('Revisión: antes de guardar, todos los bienes de A figuran como NUEVOS (no se guarda nada)', $st === 200 && ($j['data']['counts']['NUEVO'] ?? 0) === count($listA)
        && (int)$one("SELECT COUNT(*) FROM inventory_campaign_assignments WHERE campaign_id = ? AND status = 'ACTIVA'", [$open]) === 0, json_encode($j['data']['counts'] ?? null));
    [$st, $j] = $assign($uA, $listA);
    $aList = (int)($j['data']['assignment_id'] ?? 0);
    check('Asignar: A recibe bienes de dos oficinas y uno sin oficina → una asignación de LISTA activa con todos',
        $st === 200 && $aList > 0 && (int)$one('SELECT COUNT(*) FROM inventory_campaign_assignment_assets WHERE assignment_id = ?', [$aList]) === count($listA)
        && $one('SELECT scope_type FROM inventory_campaign_assignments WHERE id = ?', [$aList]) === 'LISTA', "status {$st}");
    check('Asignar: auditado (ASSIGNMENT_ASSIGN) con los códigos', (int)$one("SELECT COUNT(*) FROM audit_logs WHERE action = 'ASSIGNMENT_ASSIGN' AND affected_record_id = ?", [$aList]) === 1
        && str_contains((string)$one("SELECT details FROM audit_logs WHERE action = 'ASSIGNMENT_ASSIGN' ORDER BY id DESC LIMIT 1"), $noPlaceCode));
    [$st, $j] = $assign($uA, [$noPlace]);
    check('Asignar otra vez lo mismo a A → 422 «ya están asignados»: no se duplica', $st === 422
        && (int)$one('SELECT COUNT(*) FROM inventory_campaign_assignment_assets WHERE asset_id = ?', [$noPlace]) === 1, "status {$st}");

    // Exclusividad: B no puede recibir un bien de A, ni siquiera mezclado con bienes libres
    $office2Ids = array_column($search(['offices' => [$office2], 'state' => 'unassigned'])[1]['data']['assets'] ?? [], 'id');
    $office2Ids = array_slice(array_values(array_diff($office2Ids, [$outside])), 0, 3);
    [$st, $j] = $previewOf($uB, array_merge($office2Ids, [$officeIds[0]]));
    check('Revisión para B: detecta el bien que ya es de A (DE_OTRO, con su nombre)', $st === 200 && ($j['data']['counts']['DE_OTRO'] ?? 0) === 1
        && in_array('Prueba F3_ANA', array_merge(...array_column($j['data']['assets'] ?? [], 'assignees')), true), json_encode($j['data']['counts'] ?? null));
    [$st, $j] = $assign($uB, array_merge($office2Ids, [$officeIds[0]]));
    check('Asignar a B un bien de A → 409 con el detalle; NO se guarda nada (ni los libres) ni se reasigna en silencio', $st === 409
        && ($j['data']['conflicts'][0]['id'] ?? 0) === $officeIds[0] && $holders($officeIds[0]) === 1
        && (int)$one('SELECT COUNT(*) FROM inventory_campaign_assignments WHERE campaign_id = ? AND user_id = ?', [$open, $uB]) === 0, "status {$st}");
    [$st, $j] = $assign($uB, $office2Ids);
    check('Asignar a B sólo bienes libres → 200', $st === 200 && count($office2Ids) > 0, "status {$st}");

    // Concurrencia 1: dos solicitudes SIMULTÁNEAS por el mismo bien libre → exactamente una gana
    $free = (int)$one("SELECT a.id FROM assets a WHERE a.operational_status = 'ACTIVO' AND a.office_id IS NOT NULL AND a.office_id NOT IN (?, ?)
                       AND a.id NOT IN (SELECT x.asset_id FROM inventory_campaign_assignment_assets x) ORDER BY a.id LIMIT 1", [$office, $office2]);
    $race = [webAsync('POST', '/api/inventario/asignaciones/asignar', ['campaign_id' => $open, 'user_id' => $uA, 'asset_ids' => [$free]]),
             webAsync('POST', '/api/inventario/asignaciones/asignar', ['campaign_id' => $open, 'user_id' => $uB, 'asset_ids' => [$free]])];
    $codes = array_map(fn($p) => webWait($p)[0], $race);
    sort($codes);
    check('Concurrencia: dos asignaciones simultáneas del mismo bien a A y a B → una 200 y otra 409; el bien queda con UN responsable',
        $codes === [200, 409] && $holders($free) === 1, json_encode($codes));

    // Concurrencia 2: con la campaña bloqueada por otra transacción, la solicitud ESPERA y luego ve lo que aquélla guardó
    $free2 = (int)$one("SELECT a.id FROM assets a WHERE a.operational_status = 'ACTIVO' AND a.office_id IS NOT NULL AND a.office_id NOT IN (?, ?)
                        AND a.id NOT IN (SELECT x.asset_id FROM inventory_campaign_assignment_assets x) ORDER BY a.id LIMIT 1", [$office, $office2]);
    $other = new PDO('mysql:host=' . (getenv('DB_HOST') ?: 'localhost') . ';dbname=' . MOBILE_DB . ';charset=utf8mb4',
        getenv('DB_USER') ?: 'root', getenv('DB_PASS') !== false ? getenv('DB_PASS') : '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $other->beginTransaction();
    $other->query("SELECT id FROM inventory_campaigns WHERE id = {$open} FOR UPDATE")->fetchAll();
    $pending = webAsync('POST', '/api/inventario/asignaciones/asignar', ['campaign_id' => $open, 'user_id' => $uA, 'asset_ids' => [$free2]]);
    $stillWaiting = false;   // la solicitud queda en espera del bloqueo (lo informa InnoDB), no basta con que el proceso siga vivo
    for ($i = 0; $i < 100 && !$stillWaiting; $i++) {
        usleep(100000);
        $stillWaiting = (int)$pdo->query('SELECT COUNT(*) FROM information_schema.INNODB_LOCK_WAITS')->fetchColumn() > 0;
    }
    $stillWaiting = $stillWaiting && proc_get_status($pending['proc'])['running'];
    $other->exec("INSERT INTO inventory_campaign_assignments (campaign_id, user_id, scope_type, assigned_by) VALUES ({$open}, {$uB}, 'LISTA', 1)");
    $other->exec('INSERT INTO inventory_campaign_assignment_assets (assignment_id, asset_id) VALUES (' . (int)$other->lastInsertId() . ", {$free2})");
    $other->commit();
    [$st, $j] = webWait($pending);
    check('Concurrencia: la solicitud espera el bloqueo de la campaña y, al seguir, ve la asignación confirmada por la otra → 409 (sin duplicado)',
        $stillWaiting && $st === 409 && $holders($free2) === 1, 'esperaba=' . var_export($stillWaiting, true) . " status {$st}");

    // Panel con datos reales
    $s = $summary();
    $universe = (int)$one("SELECT COUNT(*) FROM assets a LEFT JOIN inventory_verifications v ON v.asset_id = a.id AND v.campaign_id = ?
                           WHERE a.operational_status IN ('ACTIVO','ARCHIVADO') OR v.id IS NOT NULL", [$open]);
    $assignedReal = (int)$one("SELECT COUNT(DISTINCT x.asset_id) FROM inventory_campaign_assignments s JOIN inventory_campaign_assignment_assets x ON x.assignment_id = s.id
                               WHERE s.campaign_id = ? AND s.status = 'ACTIVA'", [$open]);
    $byUser = array_column($s['by_user'] ?? [], 'assets', 'user_id');
    check('Panel: total de la campaña, asignados, pendientes y desglose por responsable con datos reales; sin bienes duplicados',
        ($s['total'] ?? -1) === $universe && ($s['assigned'] ?? -1) === $assignedReal && ($s['pending'] ?? -1) === $universe - $assignedReal
        && ($s['conflicts'] ?? -1) === 0 && array_sum($byUser) === $assignedReal && isset($byUser[$uA], $byUser[$uB]), json_encode(array_diff_key($s, ['by_user' => 1, 'conflict_asset_ids' => 1])));

    // Consultar, retirar y reasignar (operación controlada y auditada; nada se borra)
    [$st, $j] = web('GET', "/api/inventario/asignaciones/responsable?campaign_id={$open}&user_id={$uA}", [], $uC);
    $aAssets = array_column($j['data']['assets'] ?? [], 'id');
    check('Consulta: bienes asignados a A (incluye el sin oficina)', $st === 200 && in_array($noPlace, $aAssets, true) && count($aAssets) === $byUser[$uA], "status {$st}");
    [$st] = web('POST', '/api/inventario/asignaciones/retirar', ['campaign_id' => $open, 'user_id' => $uA, 'asset_ids' => [$outside], 'reason' => ''], 1);
    check('Retirar sin motivo → 422', $st === 422, "status {$st}");
    [$st] = web('POST', '/api/inventario/asignaciones/retirar', ['campaign_id' => $open, 'user_id' => $uA, 'asset_ids' => [$office2Ids[0]], 'reason' => 'x'], 1);
    check('Retirar a A un bien que es de B → 409 (no se toca)', $st === 409 && $holders($office2Ids[0]) === 1, "status {$st}");
    $rowsBefore = (int)$one('SELECT COUNT(*) FROM inventory_campaign_assignment_assets');
    [$st, $j] = web('POST', '/api/inventario/asignaciones/reasignar', ['campaign_id' => $open, 'user_id' => $uA, 'to_user_id' => $uB, 'asset_ids' => [$outside], 'reason' => 'Cambio de tramo'], 1);
    $old = $row('SELECT status, revoke_reason FROM inventory_campaign_assignments WHERE id = ?', [$aList]);
    $aNow = (int)$one("SELECT id FROM inventory_campaign_assignments WHERE campaign_id = ? AND user_id = ? AND status = 'ACTIVA' ORDER BY id DESC LIMIT 1", [$open, $uA]);
    $bHas = (int)$one("SELECT COUNT(*) FROM inventory_campaign_assignments s JOIN inventory_campaign_assignment_assets x ON x.assignment_id = s.id
                       WHERE s.campaign_id = ? AND s.user_id = ? AND s.status = 'ACTIVA' AND x.asset_id = ?", [$open, $uB, $outside]);
    check('Reasignar: el bien pasa de A a B; la asignación anterior de A queda REVOCADA con motivo y otra conserva sus demás bienes; no se borra ninguna fila',
        $st === 200 && $old['status'] === 'REVOCADA' && str_contains((string)$old['revoke_reason'], 'Cambio de tramo') && $aNow !== $aList
        && (int)$one('SELECT COUNT(*) FROM inventory_campaign_assignment_assets WHERE assignment_id = ?', [$aNow]) === $byUser[$uA] - 1
        && $bHas === 1 && $holders($outside) === 1 && (int)$one('SELECT COUNT(*) FROM inventory_campaign_assignment_assets') > $rowsBefore, "status {$st}");
    check('Reasignar: auditado (ASSIGNMENT_REASSIGN) con origen, destino, motivo y bienes', (int)$one("SELECT COUNT(*) FROM audit_logs WHERE action = 'ASSIGNMENT_REASSIGN'") === 1
        && str_contains((string)$one("SELECT details FROM audit_logs WHERE action = 'ASSIGNMENT_REASSIGN'"), $outsideCode));
    $aList = $aNow;
    $s2 = $summary();
    check('Panel tras reasignar: mismos asignados, cambia el desglose', ($s2['assigned'] ?? -1) === $assignedReal
        && (array_column($s2['by_user'] ?? [], 'assets', 'user_id')[$uA] ?? 0) === $byUser[$uA] - 1);
    [$st, $j] = web('GET', '/api/inventario/campanas', [], $uC);
    $openRow = array_column($j['data']['campaigns'] ?? [], null, 'id')[$open] ?? [];
    check('Listado de campañas: total, asignados, sin asignar y responsables coinciden con el panel (sin duplicar bienes)',
        $st === 200 && ($openRow['total'] ?? -1) === $universe && ($openRow['assigned'] ?? -1) === $assignedReal
        && ($openRow['pending_assignment'] ?? -1) === $universe - $assignedReal && ($openRow['responsibles'] ?? -1) === count($s2['by_user'] ?? []), json_encode($openRow));

    // Responsables: agregar varios (usuarios existentes, validados en el servidor) y quitar
    [$st] = web('POST', '/api/inventario/asignaciones/responsables', ['campaign_id' => $open, 'user_ids' => [$uD]], $uC);
    check('Agregar responsables sin INVENTORY_CREATE → 403', $st === 403, "status {$st}");
    [$st] = web('POST', '/api/inventario/asignaciones/responsables', ['campaign_id' => $open, 'user_ids' => [$uC]], 1);
    check('Agregar como responsable a un usuario sin INVENTORY_EDIT → 422 (no se le dan permisos)', $st === 422
        && (int)$one('SELECT COUNT(*) FROM inventory_campaign_assignments WHERE user_id = ?', [$uC]) === 0, "status {$st}");
    [$st, $j] = web('POST', '/api/inventario/asignaciones/responsables', ['campaign_id' => $open, 'user_ids' => [$uA, $uD]], 1);
    $byUserNow = array_column($summary()['by_user'] ?? [], null, 'user_id');
    check('Agregar varios responsables: D se agrega (sin bienes aún) y A, que ya lo era, no cambia; auditado',
        $st === 200 && ($j['data']['added'] ?? []) === [$uD] && ($j['data']['already'] ?? []) === [$uA]
        && ($byUserNow[$uD]['assets'] ?? -1) === 0 && (int)$one("SELECT COUNT(*) FROM audit_logs WHERE action = 'ASSIGNMENT_ADD_RESPONSIBLE'") === 1, "status {$st}");
    [, $jd] = api('POST', '/api/mobile/auth/login', ['username' => 'f3_dora', 'password' => $pass, 'device' => ['uuid' => $uuid()]]);
    $tD = $jd['data']['session']['access_token'] ?? '';
    [$st, $j] = api('GET', '/api/mobile/campaigns', [], $tD);
    [$st2, $j2] = api('GET', "/api/mobile/campaigns/{$open}/download", [], $tD);
    check('App: el responsable agregado ve la campaña y su descarga trae 0 bienes (nada que no se le haya asignado)', $st === 200
        && in_array($open, array_column($j['data']['campaigns'] ?? [], 'id'), true) && $st2 === 200 && count($j2['data']['assets'] ?? [1]) === 0, "{$st}/{$st2}");
    [$st] = web('POST', '/api/inventario/asignaciones/quitar-responsable', ['campaign_id' => $open, 'user_id' => $uD, 'reason' => ''], 1);
    check('Quitar responsable sin motivo → 422', $st === 422, "status {$st}");
    [$st] = web('POST', '/api/inventario/asignaciones/quitar-responsable', ['campaign_id' => $open, 'user_id' => $uD, 'reason' => 'No participará'], 1);
    [$st2] = api('GET', "/api/mobile/campaigns/{$open}/download", [], $tD);
    check('Quitar responsable: sus asignaciones quedan REVOCADAS (no se borran), auditado; ya no descarga (403)', $st === 200 && $st2 === 403
        && (int)$one("SELECT COUNT(*) FROM inventory_campaign_assignments WHERE user_id = ? AND status = 'REVOCADA'", [$uD]) === 1
        && (int)$one("SELECT COUNT(*) FROM audit_logs WHERE action = 'ASSIGNMENT_REMOVE_RESPONSIBLE'") === 1, "{$st}/{$st2}");

    // ── 1b · Exclusividad protegida también por la BASE (migración 015: UNIQUE active_campaign_id + asset_id) ──────
    $activeRows = fn(int $assetId) => (int)$one('SELECT COUNT(*) FROM inventory_campaign_assignment_assets WHERE active_campaign_id = ? AND asset_id = ?', [$open, $assetId]);
    $dupRows = fn() => (int)$one('SELECT COUNT(*) FROM (SELECT asset_id FROM inventory_campaign_assignment_assets WHERE active_campaign_id IS NOT NULL
                                  GROUP BY active_campaign_id, asset_id HAVING COUNT(*) > 1) d');
    $bList = (int)$one("SELECT id FROM inventory_campaign_assignments WHERE campaign_id = ? AND user_id = ? AND status = 'ACTIVA' AND scope_type = 'LISTA' ORDER BY id LIMIT 1", [$open, $uB]);
    try {
        $pdo->prepare('INSERT INTO inventory_campaign_assignment_assets (assignment_id, asset_id) VALUES (?, ?)')->execute([$bList, $noPlace]);
        $dbErr = '';
    } catch (PDOException $e) {
        $dbErr = $e->getMessage();
    }
    check('Base: aun saltándose la aplicación, un bien de A no entra en la lista activa de B (UNIQUE active_campaign_id+asset_id)',
        str_contains($dbErr, 'uq_assign_asset_active') && $activeRows($noPlace) === 1, $dbErr);
    try {
        $pdo->prepare('UPDATE inventory_campaign_assignment_assets SET active_campaign_id = ? WHERE assignment_id = ?')->execute([$closed, $bList]);
    } catch (PDOException $e) {
    }
    check('Base: la campaña de un bien no puede diferir de la de su asignación (el disparador la recalcula; FK compuesta)',
        (int)$one('SELECT COUNT(*) FROM inventory_campaign_assignment_assets WHERE assignment_id = ? AND (active_campaign_id IS NULL OR active_campaign_id <> ?)', [$bList, $open]) === 0);
    $pdo->exec("INSERT INTO inventory_campaigns (year, title, status, start_date) VALUES (2084, 'F3 OTRA CAMPAÑA', 'OPEN', '2084-01-01')");
    $other2 = (int)$pdo->lastInsertId();
    [$st] = web('POST', '/api/inventario/asignaciones/asignar', ['campaign_id' => $other2, 'user_id' => $uB, 'asset_ids' => [$noPlace]], 1);
    check('Mismo bien en OTRA campaña → permitido (la exclusividad es por campaña); en esta sigue con un solo responsable', $st === 200 && $activeRows($noPlace) === 1
        && (int)$one('SELECT COUNT(*) FROM inventory_campaign_assignment_assets WHERE asset_id = ? AND active_campaign_id IS NOT NULL', [$noPlace]) === 2, "status {$st}");
    $pdo->prepare("UPDATE inventory_campaigns SET status = 'CLOSED', closed_at = NOW() WHERE id = ?")->execute([$other2]);   // no interfiere con lo que sigue
    $freeIds = array_map('intval', $pdo->query("SELECT a.id FROM assets a WHERE a.operational_status = 'ACTIVO' AND a.office_id IS NOT NULL AND a.office_id NOT IN ({$office}, {$office2})
        AND a.id NOT IN (SELECT asset_id FROM inventory_campaign_assignment_assets WHERE active_campaign_id = {$open}) ORDER BY a.id DESC LIMIT 3")->fetchAll(PDO::FETCH_COLUMN));
    $bActive = fn() => (int)$one("SELECT COUNT(*) FROM inventory_campaign_assignments WHERE campaign_id = ? AND user_id = ? AND status = 'ACTIVA'", [$open, $uB]);
    $bBefore = $bActive();
    [$st1] = $assign($uB, [$freeIds[0]]);
    [$st2] = $assign($uB, [$freeIds[1]]);
    [$st3] = $assign($uB, [$freeIds[1]]);
    check('Varias asignaciones al mismo responsable se suman a su lista (no crean otra); repetir la misma solicitud → 422, sin duplicar',
        $st1 === 200 && $st2 === 200 && $st3 === 422 && $bActive() === $bBefore && $activeRows($freeIds[1]) === 1 && $dupRows() === 0, "{$st1}/{$st2}/{$st3}");

    // Fallo a mitad de una operación: se simula con un disparador temporal que rechaza la inserción del bien en la lista de destino
    $snap = fn() => $one("SELECT CONCAT((SELECT GROUP_CONCAT(id, ':', status ORDER BY id) FROM inventory_campaign_assignments WHERE campaign_id = {$open}), '|',
                          (SELECT COUNT(*) FROM inventory_campaign_assignment_assets), '|', (SELECT COUNT(*) FROM audit_logs))");
    $pdo->exec("CREATE TRIGGER trg_prueba_fallo BEFORE INSERT ON inventory_campaign_assignment_assets FOR EACH ROW FOLLOWS trg_assign_assets_bi
                BEGIN IF NEW.asset_id = {$freeIds[0]} THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'fallo simulado'; END IF; END");
    $before = $snap();
    [$st] = web('POST', '/api/inventario/asignaciones/reasignar', ['campaign_id' => $open, 'user_id' => $uB, 'to_user_id' => $uA, 'asset_ids' => [$freeIds[0]], 'reason' => 'Prueba de fallo'], 1);
    $pdo->exec('DROP TRIGGER trg_prueba_fallo');
    check('Fallo a mitad de una reasignación (B ya revocada y relistada, falla el alta en A): error y NADA cambia (sin revocaciones, filas ni auditoría a medias)',
        $st === 500 && $snap() === $before && $activeRows($freeIds[0]) === 1 && $dupRows() === 0, "status {$st}");

    // Solapamiento de una asignación ANTIGUA por oficina con la lista explícita del MISMO responsable
    $office3 = (int)$one("SELECT a.office_id FROM assets a LEFT JOIN inventory_campaign_assignment_assets x ON x.asset_id = a.id AND x.active_campaign_id = ?
                          WHERE a.operational_status = 'ACTIVO' AND a.office_id NOT IN (?, ?) GROUP BY a.office_id HAVING COUNT(*) BETWEEN 3 AND 15 AND COUNT(x.id) = 0
                          ORDER BY a.office_id LIMIT 1", [$open, $office, $office2]);
    $o3 = array_column($search(['offices' => [$office3], 'state' => 'unassigned'])[1]['data']['assets'] ?? [], 'id');
    $q = (int)$one('SELECT a.id FROM assets a WHERE a.operational_status = \'ACTIVO\' AND a.office_id NOT IN (?, ?, ?)
                    AND a.id NOT IN (SELECT asset_id FROM inventory_campaign_assignment_assets WHERE active_campaign_id = ?) ORDER BY a.id LIMIT 1', [$office, $office2, $office3, $open]);
    [$st1] = $assign($uE, array_merge($o3, [$q]));
    $legacyE = function () use ($pdo, $open, $uE, $office3) {
        $pdo->prepare("INSERT INTO inventory_campaign_assignments (campaign_id, user_id, scope_type, office_id, assigned_by) VALUES (?, ?, 'OFICINA', ?, 1)")->execute([$open, $uE, $office3]);
        return (int)$pdo->lastInsertId();
    };
    $legacy1 = $legacyE();
    $eAssets = fn() => count(web('GET', "/api/inventario/asignaciones/responsable?campaign_id={$open}&user_id={$uE}", [], 1)[1]['data']['assets'] ?? []);
    $s = $summary();
    check('Solape oficina + lista del mismo responsable: no cuenta como dos responsables (0 conflictos) y sus bienes no se duplican',
        $st1 === 200 && count($o3) >= 3 && ($s['conflicts'] ?? -1) === 0 && $eAssets() === count($o3) + 1, "o3=" . count($o3));
    [$st] = web('POST', '/api/inventario/asignaciones/retirar', ['campaign_id' => $open, 'user_id' => $uE, 'asset_ids' => [$o3[0]], 'reason' => 'Solape: retiro de un bien de la oficina'], 1);
    $eActive = $pdo->query("SELECT id, scope_type FROM inventory_campaign_assignments WHERE campaign_id = {$open} AND user_id = {$uE} AND status = 'ACTIVA'")->fetchAll();
    check('Retirar un bien cubierto por la lista Y por la oficina: ambas se revocan y queda UNA lista con el resto, sin bienes duplicados ni error de unicidad',
        $st === 200 && count($eActive) === 1 && $eActive[0]['scope_type'] === 'LISTA' && $activeRows($o3[0]) === 0 && $eAssets() === count($o3) && $dupRows() === 0
        && $one('SELECT status FROM inventory_campaign_assignments WHERE id = ?', [$legacy1]) === 'REVOCADA', "status {$st}");
    $legacy2 = $legacyE();   // otra vez la oficina, ahora junto a la lista nueva (que no tiene $o3[0])
    [$st] = web('POST', '/api/inventario/asignaciones/retirar', ['campaign_id' => $open, 'user_id' => $uE, 'asset_ids' => [$q], 'reason' => 'Solape: retiro del bien de la lista'], 1);
    check('Retirar el bien que sólo está en la lista: la lista se revoca y NO se re-listan los bienes que la oficina sigue cubriendo (sin duplicados); la oficina sigue',
        $st === 200 && $one('SELECT status FROM inventory_campaign_assignments WHERE id = ?', [$legacy2]) === 'ACTIVA' && $activeRows($q) === 0
        && $eAssets() === count($o3) && $dupRows() === 0
        && (int)$one("SELECT COUNT(*) FROM inventory_campaign_assignments WHERE campaign_id = ? AND user_id = ? AND status = 'ACTIVA'", [$open, $uE]) === 1, "status {$st}");
    [$st] = web('POST', "/api/inventario/asignaciones/revocar/{$legacy2}", ['reason' => 'Fin de la prueba de solape'], 1);
    check('Revocar la antigua por oficina es legítimo (no lo impide la unicidad): E queda sin bienes', $st === 200 && $eAssets() === 0, "status {$st}");
    check('Estado coherente tras los rechazos y errores: ningún bien con dos filas activas en una campaña', $dupRows() === 0);

    // Asignaciones antiguas por oficina (sólo existen en bases de prueba): cuentan para la exclusividad y el panel
    $pdo->prepare("INSERT INTO inventory_campaign_assignments (campaign_id, user_id, scope_type, office_id, assigned_by) VALUES (?, ?, 'OFICINA', ?, 1)")
        ->execute([$open, $uB, $office]);
    $legacy = (int)$pdo->lastInsertId();
    check('Antigua por OFICINA que se solapa con A: el panel lo muestra como bienes con más de un responsable', ($summary()['conflicts'] ?? 0) > 0);
    [$st] = $assign($uA, [$officeIds[1]]);
    check('Con el solape, asignar ese bien a A otra vez → 409 (también cuenta la asignación antigua)', $st === 409, "status {$st}");
    [$st] = web('POST', "/api/inventario/asignaciones/revocar/{$legacy}", ['reason' => 'Solape de prueba'], 1);
    check('Revocar la antigua (con motivo) elimina el solape', $st === 200 && ($summary()['conflicts'] ?? -1) === 0, "status {$st}");
    [$st] = web('POST', "/api/inventario/asignaciones/revocar/{$aList}", ['reason' => ''], 1);
    check('Revocar sin motivo → 422', $st === 422, "status {$st}");
    [$st, $j] = web('GET', "/api/inventario/asignaciones/detalle/{$aList}", [], $uC);
    check('Detalle de una asignación con sus bienes (INVENTORY_VIEW)', $st === 200 && count($j['data']['assets'] ?? []) === $byUser[$uA] - 1, "status {$st}");
    [$st, , $html] = web('GET', "/inventario/asignaciones?campaign_id={$open}", [], 1);
    check('/inventario/asignaciones muestra el detalle de la campaña (un solo módulo)', $st === 200 && str_contains($html, 'campaignCard') && str_contains($html, 'id="assignCard"'), "status {$st}");
    [$st, $j] = web('GET', "/api/inventario/asignaciones/historial?campaign_id={$open}", [], $uC);
    $hist = $j['data']['assignments'] ?? [];
    check('Historial (AJAX): activas y revocadas con autor y motivo', $st === 200 && array_filter($hist, fn($a) => $a['status'] === 'REVOCADA' && str_contains((string)$a['revoke_reason'], 'Cambio de tramo'))
        && array_filter($hist, fn($a) => $a['status'] === 'ACTIVA' && $a['assigned_by_name'] !== null), "status {$st}");
    $pdo->prepare("INSERT INTO inventory_campaign_assignments (campaign_id, user_id, scope_type, office_id, assigned_by) VALUES (?, ?, 'OFICINA', ?, 1)")
        ->execute([$closed, $uA, $office]);   // existía antes del cierre
    $aOfficeA = $aList;

    // ── 2 · Login y descarga del usuario A (sólo SUS bienes asignados) ──────────────────────────────────────────────
    $devA = $uuid();
    [$st, $j] = api('POST', '/api/mobile/auth/login', ['username' => 'f3_ana', 'password' => $pass, 'device' => ['uuid' => $devA]]);
    $tA = $j['data']['session']['access_token'] ?? '';
    check('API: login de la inventariadora', $st === 200 && $tA !== '', "status {$st}");
    [$st, $j] = api('GET', "/api/mobile/campaigns/{$open}/download?per_page=500", [], $tA);
    $assets = [];
    foreach ($j['data']['assets'] ?? [] as $a) {
        $assets[$a['id']] = $a;
    }
    $mineA = array_map('intval', $pdo->query("SELECT DISTINCT x.asset_id FROM inventory_campaign_assignments s JOIN inventory_campaign_assignment_assets x ON x.assignment_id = s.id
        WHERE s.campaign_id = {$open} AND s.user_id = {$uA} AND s.status = 'ACTIVA'")->fetchAll(PDO::FETCH_COLUMN));
    sort($mineA);
    $got = array_keys($assets);
    sort($got);
    check('API: A descarga exactamente sus bienes asignados (incluye el sin oficina; NO el reasignado a B)', $st === 200 && $got === $mineA
        && isset($assets[$noPlace]) && !isset($assets[$outside]), count($assets) . ' de ' . count($mineA));
    $inOffice = array_values(array_filter($assets, fn($a) => $a['office_id'] === $office && $a['verification'] === null && $a['operational_status'] === 'ACTIVO'));
    [$X, $Y, $Z, $P, $Q, $R] = array_slice($inOffice, 0, 6) + array_fill(0, 6, null);

    $op = fn(array $a, array $data, ?string $u = null, int $campaign = 0) => [
        'op_uuid' => $u ?? $uuid(), 'type' => 'VERIFY', 'campaign_id' => $campaign ?: $open, 'asset_id' => $a['id'],
        'device_created_at' => date(DATE_ATOM), 'base_verification_token' => $a['verification']['token'] ?? '',
        'base_asset_version' => $a['version'],
        'base_asset' => array_intersect_key($a, array_flip(['asset_status', 'condition_reason_id', 'office_id', 'responsible_id', 'location_id', 'category_id', 'characteristics'])),
        'data' => $data,
    ];
    $sync = fn(array $ops, string $token) => api('POST', '/api/mobile/sync/operations', ['operations' => $ops], $token);
    $res = fn($j, int $i = 0) => $j['data']['results'][$i] ?? [];

    // ── 3 · Verificación aceptada, reenvío idempotente ─────────────────────────────────────────────────────────
    $auditBefore = (int)$one("SELECT COUNT(*) FROM audit_logs WHERE action = 'VERIFY_ASSET'");
    $op1 = $op($X, ['found' => 1, 'asset_status' => 'Malo', 'observations' => 'Pata rota', 'location_id' => null]);
    [$st, $j] = $sync([$op1], $tA);
    $r = $res($j);
    $v = $row('SELECT * FROM inventory_verifications WHERE campaign_id = ? AND asset_id = ?', [$open, $X['id']]);
    check('Sync: verificación hallada → ACCEPTED; verificación registrada por la usuaria y el bien actualizado', $st === 200 && ($r['result'] ?? '') === 'ACCEPTED'
        && $v && (int)$v['verified_by'] === $uA && $v['observations'] === 'Pata rota' && $one('SELECT asset_status FROM assets WHERE id = ?', [$X['id']]) === 'Malo',
        json_encode($r));
    check('Sync: la respuesta trae el estado del servidor (versión del bien y ficha de la verificación)', isset($r['server']['asset']['version'], $r['server']['verification']['token'])
        && $r['server']['verification']['token'] === $v['id'] . '|' . $v['verified_at']);
    $audit = $row("SELECT * FROM audit_logs WHERE action = 'VERIFY_ASSET' ORDER BY id DESC LIMIT 1");
    $ad = json_decode($audit['details'], true);
    check('Sync: auditoría VERIFY_ASSET (módulo Inventario) con usuario, origen APP_MOVIL, op_uuid y dispositivo', (int)$audit['user_id'] === $uA
        && $audit['module'] === 'Inventario' && ($ad['origen'] ?? '') === 'APP_MOVIL' && ($ad['op_uuid'] ?? '') === $op1['op_uuid'] && !empty($ad['device_id']));
    check('Sync: la bitácora del cambio del bien (UPDATE assets) se atribuye a la usuaria del token', (int)$one(
        "SELECT user_id FROM audit_logs WHERE affected_table = 'assets' AND action = 'UPDATE' AND affected_record_id = ? ORDER BY id DESC LIMIT 1", [$X['id']]) === $uA);
    check('Sync: registro de idempotencia SINCRONIZADA con la verificación', $one('SELECT status FROM mobile_sync_operations WHERE op_uuid = ?', [$op1['op_uuid']]) === 'SINCRONIZADA'
        && (int)$one('SELECT verification_id FROM mobile_sync_operations WHERE op_uuid = ?', [$op1['op_uuid']]) === (int)$v['id']);
    $hist = (int)$one('SELECT COUNT(*) FROM inventory_verification_history');
    $auditMid = (int)$one('SELECT COUNT(*) FROM audit_logs');
    [$st, $j] = $sync([$op1], $tA);
    $r = $res($j);
    check('Sync: reenviar la MISMA operación → ALREADY_PROCESSED, sin duplicar verificación, historial ni auditoría', ($r['result'] ?? '') === 'ALREADY_PROCESSED'
        && ($r['original']['result'] ?? '') === 'ACCEPTED' && (int)$one('SELECT COUNT(*) FROM inventory_verifications WHERE campaign_id = ? AND asset_id = ?', [$open, $X['id']]) === 1
        && (int)$one('SELECT COUNT(*) FROM inventory_verification_history') === $hist && (int)$one('SELECT COUNT(*) FROM audit_logs') === $auditMid
        && (int)$one("SELECT COUNT(*) FROM audit_logs WHERE action = 'VERIFY_ASSET'") === $auditBefore + 1, json_encode($r));
    $reused = $op1;
    $reused['data']['observations'] = 'otro contenido';
    [$st, $j] = $sync([$reused], $tA);
    check('Sync: el mismo op_uuid con OTRO contenido → REJECTED OP_UUID_REUSED', ($res($j)['error_code'] ?? '') === 'OP_UUID_REUSED');
    [$st, $j] = api('GET', "/api/mobile/sync/operations/{$op1['op_uuid']}", [], $tA);
    check('Sync: consultar el resultado de una operación propia', $st === 200 && ($j['data']['operation']['result'] ?? '') === 'ACCEPTED', "status {$st}");

    // ── 4 · Conflictos ──────────────────────────────────────────────────────────────────────────────────────
    $otherLoc = (int)$one('SELECT id FROM locations WHERE status = 1 AND deleted_at IS NULL AND (id <> ? OR ? IS NULL) ORDER BY id LIMIT 1', [$Y['location_id'], $Y['location_id']]);
    $newLoc = (int)$one('SELECT id FROM locations WHERE status = 1 AND deleted_at IS NULL AND id NOT IN (?, ?) ORDER BY id LIMIT 1', [$otherLoc, (int)$Y['location_id']]);
    $pdo->prepare('UPDATE assets SET location_id = ? WHERE id = ?')->execute([$otherLoc, $Y['id']]);   // edición web posterior a la descarga
    $before = $row('SELECT * FROM assets WHERE id = ?', [$Y['id']]);
    $op2 = $op($Y, ['found' => 1, 'asset_status' => 'Bueno', 'location_id' => $newLoc]);
    [$st, $j] = $sync([$op2], $tA);
    $r = $res($j);
    check('Conflicto: el bien cambió en el servidor en un campo que la operación modifica → CONFLICT ASSET_CHANGED con los campos y la versión del servidor',
        ($r['result'] ?? '') === 'CONFLICT' && ($r['error_code'] ?? '') === 'ASSET_CHANGED' && in_array('location_id', $r['conflict']['fields'] ?? [], true)
        && ($r['conflict']['server']['asset']['location_id'] ?? 0) === $otherLoc, json_encode($r));
    check('Conflicto: no se sobrescribe nada (bien igual, sin verificación) y queda CONFLICTO, auditado',
        $row('SELECT * FROM assets WHERE id = ?', [$Y['id']]) == $before && (int)$one('SELECT COUNT(*) FROM inventory_verifications WHERE campaign_id = ? AND asset_id = ?', [$open, $Y['id']]) === 0
        && $one('SELECT status FROM mobile_sync_operations WHERE op_uuid = ?', [$op2['op_uuid']]) === 'CONFLICTO'
        && (int)$one("SELECT COUNT(*) FROM audit_logs WHERE action = 'MOBILE_SYNC_CONFLICT'") === 1);
    [$st, $j] = $sync([$op2], $tA);
    check('Conflicto: reenviarla devuelve ALREADY_PROCESSED con el conflicto original (no se reintenta sola)', ($res($j)['result'] ?? '') === 'ALREADY_PROCESSED'
        && ($res($j)['original']['result'] ?? '') === 'CONFLICT');
    $op2b = $op($Y, ['found' => 1, 'asset_status' => 'Regular', 'observations' => 'sin cambiar ubicación']);
    [$st, $j] = $sync([$op2b], $tA);
    check('Sin conflicto si el cambio del servidor no toca los campos que la operación modifica → ACCEPTED', ($res($j)['result'] ?? '') === 'ACCEPTED'
        && (int)$one('SELECT location_id FROM assets WHERE id = ?', [$Y['id']]) === $otherLoc, json_encode($res($j)));
    [$st, , ] = web('POST', '/api/inventario/verificar', ['campaign_id' => $open, 'asset_id' => $Z['id'], 'found' => '1', 'asset_status' => 'Bueno', 'verification_token' => ''], 1);
    check('Web: otra persona verifica el bien Z desde la web después de la descarga (servicio común)', $st === 200, "status {$st}");
    $op3 = $op($Z, ['found' => 1, 'asset_status' => 'Regular']);
    [$st, $j] = $sync([$op3], $tA);
    $r = $res($j);
    check('Conflicto: verificación hecha por otro después de la descarga → CONFLICT VERIFICATION_CHANGED con la verificación del servidor',
        ($r['result'] ?? '') === 'CONFLICT' && ($r['error_code'] ?? '') === 'VERIFICATION_CHANGED' && ($r['conflict']['server']['verification']['verified_by_name'] ?? '') !== ''
        && $one('SELECT asset_status FROM assets WHERE id = ?', [$Z['id']]) === 'Bueno', json_encode($r));

    // ── 5 · PARA BAJA y bienes no hallados ──────────────────────────────────────────────────────────────────
    [$st, $j] = $sync([
        $op($P, ['found' => 1, 'asset_status' => 'Para Baja']),
        $op($P, ['found' => 1, 'asset_status' => 'Para Baja', 'condition_reason_id' => $inactiveReason]),
        $op($P, ['found' => 1, 'asset_status' => 'Estropeado']),
    ], $tA);
    check('PARA BAJA hallado sin motivo, con motivo inactivo o estado inexistente → REJECTED 422 (cada una con su motivo)',
        ($res($j, 0)['error_code'] ?? '') === 'DISCHARGE_REASON_REQUIRED' && ($res($j, 1)['result'] ?? '') === 'REJECTED' && ($res($j, 1)['http_code'] ?? 0) === 422
        && ($res($j, 2)['error_code'] ?? '') === 'INVALID_CONDITION', json_encode($j['data']['results'] ?? null));
    $pBefore = $row('SELECT operational_status, archive_reason_id, discharged_at FROM assets WHERE id = ?', [$P['id']]);
    $movBefore = (int)$one('SELECT COUNT(*) FROM movements WHERE asset_id = ?', [$P['id']]);
    [$st, $j] = $sync([$op($P, ['found' => 1, 'asset_status' => 'Para Baja', 'condition_reason_id' => $reason])], $tA);
    check('PARA BAJA hallado con motivo activo → ACCEPTED; guarda condition_reason_id y NO da de baja, NO archiva ni genera movimientos',
        ($res($j)['result'] ?? '') === 'ACCEPTED' && (int)$one('SELECT condition_reason_id FROM assets WHERE id = ?', [$P['id']]) === $reason
        && $row('SELECT operational_status, archive_reason_id, discharged_at FROM assets WHERE id = ?', [$P['id']]) == $pBefore
        && (int)$one('SELECT COUNT(*) FROM movements WHERE asset_id = ?', [$P['id']]) === $movBefore, json_encode($res($j)));
    $physical = 'SELECT asset_status, condition_reason_id, office_id, responsible_id, location_id, category_id, characteristics, operational_status, updated_at FROM assets WHERE id = ?';
    $qBefore = $row($physical, [$Q['id']]);
    [$st, $j] = $sync([$op($Q, ['found' => 0, 'asset_status' => 'Para Baja', 'observations' => 'No ubicado'])], $tA);
    check('NO hallado (aun con PARA BAJA, sin motivo) → ACCEPTED y sus datos físicos NO se modifican (regla web vigente; sólo se genera su QR, como en la web)', ($res($j)['result'] ?? '') === 'ACCEPTED'
        && $row($physical, [$Q['id']]) == $qBefore
        && (int)$one('SELECT found FROM inventory_verifications WHERE campaign_id = ? AND asset_id = ?', [$open, $Q['id']]) === 0, json_encode($res($j)));
    $opQ = $j['data']['results'][0]['op_uuid'] ?? '';

    // Indicadores tras sincronizar: el panel usa las verificaciones reales (descargar no cuenta)
    [$st, $j] = web('GET', "/api/inventario/campanas/{$open}/resumen", [], $uC);
    $verifiedReal = (int)$one("SELECT COUNT(*) FROM assets a JOIN inventory_verifications v ON v.asset_id = a.id AND v.campaign_id = ?", [$open]);
    $aVerified = (int)$one("SELECT COUNT(DISTINCT x.asset_id) FROM inventory_campaign_assignments s JOIN inventory_campaign_assignment_assets x ON x.assignment_id = s.id
                            JOIN inventory_verifications v ON v.asset_id = x.asset_id AND v.campaign_id = s.campaign_id WHERE s.campaign_id = ? AND s.user_id = ? AND s.status = 'ACTIVA'", [$open, $uA]);
    $userRow = array_column($j['data']['summary']['by_user'] ?? [], null, 'user_id')[$uA] ?? [];
    check('Indicadores: verificados y pendientes de verificar de la campaña y avance de A con las verificaciones sincronizadas reales',
        $st === 200 && ($j['data']['stats']['verified_count'] ?? -1) === $verifiedReal && ($j['data']['summary']['verified'] ?? -1) === $verifiedReal
        && ($j['data']['summary']['pending_verification'] ?? -1) === $universe - $verifiedReal && ($userRow['verified'] ?? -1) === $aVerified && $aVerified >= 4
        && ($userRow['pending_verification'] ?? -1) === ($userRow['assets'] ?? 0) - $aVerified
        && ($j['data']['summary']['assigned_verified'] ?? -1) + ($j['data']['summary']['unassigned_verified'] ?? -1) === $verifiedReal, json_encode($userRow));

    // ── 6 · Alcance y autorización ──────────────────────────────────────────────────────────────────────────
    $far = $outside;   // bien de B (reasignado): para A está fuera de su asignación
    [$st, $j] = $sync([
        ['op_uuid' => $uuid(), 'type' => 'VERIFY', 'campaign_id' => $open, 'asset_id' => $far, 'base_verification_token' => '', 'data' => ['found' => 1]],
        ['op_uuid' => $uuid(), 'type' => 'VERIFY', 'campaign_id' => $open, 'asset_id' => 99999999, 'base_verification_token' => '', 'data' => ['found' => 1]],
        $op($assets[$noPlace], ['found' => 1, 'asset_status' => 'Regular']),
        ['op_uuid' => 'no-es-uuid', 'campaign_id' => $open, 'asset_id' => $X['id'], 'data' => ['found' => 1]],
        $op($R, ['found' => 1], null, $closed),
    ], $tA);
    check('Lote: un resultado por operación, en orden y sin afectarse entre sí', $st === 200 && count($j['data']['results'] ?? []) === 5);
    check('Alcance: bien fuera de las asignaciones (id manipulado) → REJECTED ASSET_OUT_OF_SCOPE', ($res($j, 0)['error_code'] ?? '') === 'ASSET_OUT_OF_SCOPE'
        && (int)$one('SELECT COUNT(*) FROM inventory_verifications WHERE campaign_id = ? AND asset_id = ?', [$open, $far]) === 0);
    check('Bien inexistente → la MISMA respuesta que fuera del alcance (REJECTED ASSET_OUT_OF_SCOPE, no revela si existe) y no se crea ningún bien', ($res($j, 1)['error_code'] ?? '') === 'ASSET_OUT_OF_SCOPE'
        && ($res($j, 1)['message'] ?? '') === ($res($j, 0)['message'] ?? '-') && ($res($j, 1)['http_code'] ?? 0) === ($res($j, 0)['http_code'] ?? -1)
        && (int)$one('SELECT COUNT(*) FROM assets') === $assetsTotal);
    check('Bien sin oficina ni ubicación de la LISTA → ACCEPTED (sigue sin oficina ni ubicación)', ($res($j, 2)['result'] ?? '') === 'ACCEPTED'
        && $one('SELECT office_id FROM assets WHERE id = ?', [$noPlace]) === null, json_encode($res($j, 2)));
    check('Operación mal formada → REJECTED OPERATION_INVALID', ($res($j, 3)['error_code'] ?? '') === 'OPERATION_INVALID');
    check('Campaña CERRADA (aunque asignada) → REJECTED CAMPAIGN_CLOSED', ($res($j, 4)['error_code'] ?? '') === 'CAMPAIGN_CLOSED', json_encode($res($j, 4)));

    [, $jb] = api('POST', '/api/mobile/auth/login', ['username' => 'f3_beto', 'password' => $pass, 'device' => ['uuid' => $uuid()]]);
    $tB = $jb['data']['session']['access_token'] ?? '';
    [$st, $j] = api('GET', "/api/mobile/campaigns/{$open}/download?per_page=500", [], $tB);
    $bIds = array_column($j['data']['assets'] ?? [], 'id');
    check('API: B descarga sólo SUS bienes (el reasignado y los de su oficina), ninguno de A', $st === 200 && in_array($outside, $bIds, true)
        && !array_diff($office2Ids, $bIds) && !array_intersect($bIds, $mineA), "status {$st}, " . count($bIds));
    foreach ($pdo->query("SELECT id FROM inventory_campaign_assignments WHERE campaign_id = {$open} AND user_id = {$uB} AND status = 'ACTIVA'")->fetchAll(PDO::FETCH_COLUMN) as $bId) {
        web('POST', "/api/inventario/asignaciones/revocar/{$bId}", ['reason' => 'Fin de su tramo'], 1);
    }
    [$st, $j] = $sync([$op($R, ['found' => 1, 'asset_status' => 'Bueno'])], $tB);
    check('Usuario NO asignado (asignaciones revocadas) → REJECTED CAMPAIGN_NOT_ASSIGNED', ($res($j)['error_code'] ?? '') === 'CAMPAIGN_NOT_ASSIGNED', json_encode($res($j)));
    [$st, $j] = api('GET', "/api/mobile/sync/operations/{$op1['op_uuid']}", [], $tB);
    check('Una operación ajena no se puede consultar → 404', $st === 404, "status {$st}");
    [$st, $j] = api('GET', "/api/mobile/campaigns/{$open}/download", [], $tB);
    check('Usuario sin asignación vigente no descarga → 403', $st === 403, "status {$st}");

    // ── 7 · Evidencias fotográficas ─────────────────────────────────────────────────────────────────────────
    $img = imagecreatetruecolor(8, 8);
    imagefill($img, 0, 0, imagecolorallocate($img, 200, 30, 30));
    ob_start();
    imagepng($img);
    $png = 'data:image/png;base64,' . base64_encode(ob_get_clean());
    // Base AISLADA de pruebas: el bien ya tiene una foto principal (debe pasar a la galería, no perderse)
    $pdo->prepare('UPDATE assets SET main_photo = ?, updated_at = updated_at WHERE id = ?')->execute(['/public/assets/uploads/principal_anterior_prueba.jpg', $X['id']]);
    $mainBefore = $one('SELECT main_photo FROM assets WHERE id = ?', [$X['id']]);
    $updatedBeforePhotos = $one('SELECT updated_at FROM assets WHERE id = ?', [$X['id']]);
    $photosBefore = (int)$one('SELECT COUNT(*) FROM asset_photos WHERE asset_id = ?', [$X['id']]);
    $ph = [$uuid(), $uuid(), $uuid(), $uuid()];
    [$st1] = api('POST', "/api/mobile/sync/operations/{$op1['op_uuid']}/photos", ['photo_uuid' => $ph[0], 'content' => $png], $tA);
    [$st1b, $j1b] = api('POST', "/api/mobile/sync/operations/{$op1['op_uuid']}/photos", ['photo_uuid' => $ph[0], 'content' => $png], $tA);
    [$st2] = api('POST', "/api/mobile/sync/operations/{$op1['op_uuid']}/photos", ['photo_uuid' => $ph[1], 'content' => $png], $tA);
    [$st3] = api('POST', "/api/mobile/sync/operations/{$op1['op_uuid']}/photos", ['photo_uuid' => $ph[2], 'content' => $png], $tA);
    [$st4, $j4] = api('POST', "/api/mobile/sync/operations/{$op1['op_uuid']}/photos", ['photo_uuid' => $ph[3], 'content' => $png], $tA);
    check('Fotos: 3 evidencias aceptadas (201); reenviar la misma → ALREADY_PROCESSED; la cuarta → 422 PHOTO_LIMIT',
        $st1 === 201 && $st1b === 200 && ($j1b['data']['result'] ?? '') === 'ALREADY_PROCESSED' && $st2 === 201 && $st3 === 201
        && $st4 === 422 && ($j4['error_code'] ?? '') === 'PHOTO_LIMIT', "{$st1}/{$st1b}/{$st2}/{$st3}/{$st4}");
    // 2026-11-11: la 1.ª foto de la verificación es la nueva FOTO PRINCIPAL; la principal anterior pasa a la galería
    $firstPath = $one('SELECT photo_path FROM mobile_sync_photos WHERE photo_uuid = ?', [$ph[0]]);
    $mainAfter = $one('SELECT main_photo FROM assets WHERE id = ?', [$X['id']]);
    $expectedGallery = $photosBefore + 2 + ($mainBefore ? 1 : 0);
    check('Fotos: la 1.ª es la nueva foto principal; las otras 2 (y la principal anterior, si había) quedan en asset_photos',
        $mainAfter === $firstPath && $mainAfter !== $mainBefore
        && (int)$one('SELECT COUNT(*) FROM asset_photos WHERE asset_id = ?', [$X['id']]) === $expectedGallery
        && (!$mainBefore || (int)$one('SELECT COUNT(*) FROM asset_photos WHERE asset_id = ? AND photo_path = ?', [$X['id'], $mainBefore]) === 1),
        "principal {$mainBefore} → {$mainAfter}; galería esperada {$expectedGallery}");
    check('Fotos: cambiar la foto principal no altera la versión del bien (updated_at)',
        $one('SELECT updated_at FROM assets WHERE id = ?', [$X['id']]) === $updatedBeforePhotos);
    [$st, $j] = api('POST', "/api/mobile/sync/operations/{$opQ}/photos", ['photo_uuid' => $uuid(), 'content' => $png], $tA);
    [$st2, $j2] = api('POST', "/api/mobile/sync/operations/{$op2b['op_uuid']}/photos", ['photo_uuid' => $uuid(), 'content' => 'data:image/png;base64,QUJD'], $tA);
    [$st3, $j3] = api('POST', "/api/mobile/sync/operations/{$op2['op_uuid']}/photos", ['photo_uuid' => $uuid(), 'content' => $png], $tA);
    check('Fotos: bien NO hallado → 422 PHOTO_NOT_ALLOWED; imagen inválida → 422; operación en conflicto → 409',
        $st === 422 && ($j['error_code'] ?? '') === 'PHOTO_NOT_ALLOWED' && $st2 === 422 && $st3 === 409, "{$st}/{$st2}/{$st3}");
    check('Fotos: auditadas (MOBILE_EVIDENCE_PHOTO)', (int)$one("SELECT COUNT(*) FROM audit_logs WHERE action = 'MOBILE_EVIDENCE_PHOTO'") === 3);

    // ── 8 · Búsqueda de un código escaneado ─────────────────────────────────────────────────────────────────
    $look = fn(string $code) => api('GET', "/api/mobile/campaigns/{$open}/lookup?code=" . rawurlencode($code), [], $tA);
    [$s1, $l1] = $look($X['custom_code']);
    [$s2, $l2] = $look((string)$one('SELECT custom_code FROM assets WHERE id = ?', [$far]));
    [$s3, $l3] = $look('NO-EXISTE-999');
    [$s4, $l4] = $look($dischargedCode);
    [$s5, $l5] = $look("http://servidor/invent/bienes/ficha/{$X['id']}");
    check('Lookup: en el alcance / URL antigua del QR → IN_SCOPE; de otro responsable, inexistente y dado de baja → la MISMA respuesta OUT_OF_SCOPE (no se revela si existe)',
        ($l1['data']['status'] ?? '') === 'IN_SCOPE' && ($l2['data']['status'] ?? '') === 'OUT_OF_SCOPE' && ($l3['data']['status'] ?? '') === 'OUT_OF_SCOPE'
        && ($l4['data']['status'] ?? '') === 'OUT_OF_SCOPE' && ($l5['data']['status'] ?? '') === 'IN_SCOPE'
        && array_keys($l2['data']) === array_keys($l3['data']) && array_keys($l3['data']) === array_keys($l4['data']),
        implode('/', [$l1['data']['status'] ?? '?', $l2['data']['status'] ?? '?', $l3['data']['status'] ?? '?', $l4['data']['status'] ?? '?', $l5['data']['status'] ?? '?']));
    check('Lookup: un código fuera del alcance no revela los datos del bien', !isset($l2['data']['asset']));

    // ── 8b · Anulación web de una verificación SINCRONIZADA desde el teléfono (015 sin FK en verification_id) ──────
    $vX = (int)$one('SELECT id FROM inventory_verifications WHERE campaign_id = ? AND asset_id = ?', [$open, $X['id']]);
    check('Antes: la operación móvil op1 apunta a la verificación vigente de X', $vX > 0
        && (int)$one('SELECT verification_id FROM mobile_sync_operations WHERE op_uuid = ?', [$op1['op_uuid']]) === $vX);
    // B-2 (validación 2026-10-14): el reenvío y la consulta de estado informan si la verificación sigue vigente
    [, $j] = $sync([$op1], $tA);
    [$st, $js] = api('GET', "/api/mobile/sync/operations/{$op1['op_uuid']}", [], $tA);
    check('B-2 · Reenvío de una operación aceptada con su verificación vigente → ALREADY_PROCESSED + verification_status CURRENT (también en la consulta de estado)',
        ($res($j)['result'] ?? '') === 'ALREADY_PROCESSED' && ($res($j)['verification_status'] ?? '') === 'CURRENT'
        && $st === 200 && ($js['data']['operation']['verification_status'] ?? '') === 'CURRENT', json_encode([$res($j)['verification_status'] ?? null, $js['data']['operation']['verification_status'] ?? null]));
    [$st, $j] = web('POST', '/api/inventario/revertir', ['campaign_id' => $open, 'asset_id' => $X['id'], 'reason' => 'Prueba de anulación'], 1);
    check('Web: anular la verificación que llegó del teléfono → 200 (antes la FK lo impedía con ERROR 1451)', $st === 200
        && (int)$one('SELECT COUNT(*) FROM inventory_verifications WHERE id = ?', [$vX]) === 0, "status {$st}: " . ($j['message'] ?? ''));
    check('Trazabilidad: queda en el historial (ANULADA, mismo verification_id, motivo, auditada) y la operación móvil se conserva con su referencia',
        (int)$one("SELECT COUNT(*) FROM inventory_verification_history WHERE verification_id = ? AND action = 'ANULADA' AND reason = 'Prueba de anulación'", [$vX]) === 1
        && $one('SELECT status FROM mobile_sync_operations WHERE op_uuid = ?', [$op1['op_uuid']]) === 'SINCRONIZADA'
        && (int)$one('SELECT verification_id FROM mobile_sync_operations WHERE op_uuid = ?', [$op1['op_uuid']]) === $vX
        && (int)$one("SELECT COUNT(*) FROM audit_logs WHERE action = 'REVERT_VERIFY' AND affected_record_id = ?", [$vX]) === 1);
    [$st] = web('POST', '/api/inventario/revertir', ['campaign_id' => $open, 'asset_id' => $X['id'], 'reason' => 'otra vez'], 1);
    check('Repetir la anulación → 404 «no tiene una verificación vigente», sin cambios', $st === 404
        && (int)$one('SELECT COUNT(*) FROM inventory_verification_history WHERE verification_id = ?', [$vX]) === 1, "status {$st}");
    [$st, $j] = api('POST', "/api/mobile/sync/operations/{$op1['op_uuid']}/photos", ['photo_uuid' => $uuid(), 'content' => $png], $tA);
    check('Evidencia nueva para la operación cuya verificación se anuló → 409 VERIFICATION_ANNULLED (no se registra)', $st === 409
        && ($j['error_code'] ?? '') === 'VERIFICATION_ANNULLED', "status {$st}: " . ($j['error_code'] ?? ''));
    [$st, $j] = $sync([$op1], $tA);
    check('Reenviar la operación ya sincronizada → ALREADY_PROCESSED con su resultado original; NO recrea la verificación anulada',
        ($res($j)['result'] ?? '') === 'ALREADY_PROCESSED' && (int)$one('SELECT COUNT(*) FROM inventory_verifications WHERE campaign_id = ? AND asset_id = ?', [$open, $X['id']]) === 0);
    check('B-2 · El reenvío informa verification_status ANNULLED y conserva el resultado ORIGINAL (ACCEPTED, mismo verification_id): la app no lo muestra como vigente',
        ($res($j)['verification_status'] ?? '') === 'ANNULLED' && ($res($j)['original']['result'] ?? '') === 'ACCEPTED'
        && (int)($res($j)['original']['verification_id'] ?? 0) === $vX, json_encode(['vs' => $res($j)['verification_status'] ?? null]));
    [$st, $js] = api('GET', "/api/mobile/sync/operations/{$op1['op_uuid']}", [], $tA);
    check('B-2 · La consulta de estado de la operación (recuperación tras un corte) también informa ANNULLED', $st === 200
        && ($js['data']['operation']['verification_status'] ?? '') === 'ANNULLED' && ($js['data']['operation']['result'] ?? '') === 'ACCEPTED', "status {$st}");
    $opRows = (int)$one('SELECT COUNT(*) FROM mobile_sync_operations WHERE op_uuid = ?', [$op1['op_uuid']]);
    $photoRows = (int)$one('SELECT COUNT(*) FROM mobile_sync_photos');
    $histRows = (int)$one('SELECT COUNT(*) FROM inventory_verification_history WHERE verification_id = ?', [$vX]);
    $rep = [];
    for ($i = 0; $i < 3; $i++) {
        [, $j] = $sync([$op1], $tA);
        $rep[] = ($res($j)['result'] ?? '') . '/' . ($res($j)['verification_status'] ?? '');
    }
    check('B-2 · Reintentos repetidos del mismo UUID: siempre ALREADY_PROCESSED/ANNULLED, sin recrear la verificación ni duplicar operaciones, fotos ni historial',
        $rep === array_fill(0, 3, 'ALREADY_PROCESSED/ANNULLED')
        && (int)$one('SELECT COUNT(*) FROM inventory_verifications WHERE campaign_id = ? AND asset_id = ?', [$open, $X['id']]) === 0
        && (int)$one('SELECT COUNT(*) FROM mobile_sync_operations WHERE op_uuid = ?', [$op1['op_uuid']]) === $opRows && $opRows === 1
        && (int)$one('SELECT COUNT(*) FROM mobile_sync_photos') === $photoRows
        && (int)$one('SELECT COUNT(*) FROM inventory_verification_history WHERE verification_id = ?', [$vX]) === $histRows, implode(' ', $rep));
    $staleBase = (string)$one("SELECT CONCAT(verification_id, '|', verified_at) FROM inventory_verification_history WHERE verification_id = ? AND action = 'ANULADA'", [$vX]);
    $stale = $op($X, ['found' => 1, 'asset_status' => 'Regular', 'observations' => 'registrada offline antes de la anulación']);
    $stale['base_verification_token'] = $staleBase;
    [$st, $j] = $sync([$stale], $tA);
    check('Operación offline PENDIENTE que tenía como base la verificación anulada → CONFLICT VERIFICATION_CHANGED (no se aplica a ciegas; queda guardada)',
        ($res($j)['result'] ?? '') === 'CONFLICT' && ($res($j)['error_code'] ?? '') === 'VERIFICATION_CHANGED'
        && $one('SELECT status FROM mobile_sync_operations WHERE op_uuid = ?', [$stale['op_uuid']]) === 'CONFLICTO'
        && (int)$one('SELECT COUNT(*) FROM inventory_verifications WHERE campaign_id = ? AND asset_id = ?', [$open, $X['id']]) === 0, json_encode($res($j)));
    [, $fresh] = api('GET', "/api/mobile/campaigns/{$open}/assets/{$X['id']}", [], $tA);   // el teléfono vuelve a leer el bien
    $Xnow = $fresh['data']['asset'] ?? $X;
    [$st, $j] = $sync([$op($Xnow, ['found' => 1, 'asset_status' => 'Bueno', 'observations' => 'nueva verificación tras la anulación'])], $tA);
    check('Una verificación NUEVA sobre el bien releído (sin verificación vigente: volvió a pendiente) se acepta y X queda verificado una sola vez',
        array_key_exists('verification', $Xnow) && $Xnow['verification'] === null &&
        ($res($j)['result'] ?? '') === 'ACCEPTED' && (int)$one('SELECT COUNT(*) FROM inventory_verifications WHERE campaign_id = ? AND asset_id = ?', [$open, $X['id']]) === 1, json_encode($res($j)));
    [, $j] = $sync([$op1], $tA);
    check('B-2 · Con una verificación NUEVA vigente del mismo bien, reenviar la operación antigua sigue informando ANNULLED (no la confunde con la nueva)',
        ($res($j)['verification_status'] ?? '') === 'ANNULLED'
        && (int)$one('SELECT COUNT(*) FROM inventory_verifications WHERE campaign_id = ? AND asset_id = ?', [$open, $X['id']]) === 1, json_encode($res($j)['verification_status'] ?? null));

    // ── 9 · Retiro y permiso retirado: lo registrado sin conexión ANTES se rechaza al sincronizar ─────────────────
    $pendingBeforeRevoke = $op($R, ['found' => 1, 'asset_status' => 'Bueno']);   // «registrada sin conexión» antes del retiro
    [$st] = web('POST', '/api/inventario/asignaciones/retirar', ['campaign_id' => $open, 'user_id' => $uA, 'asset_ids' => [$R['id']], 'reason' => 'Reasignación de oficinas'], 1);
    check('Retiro: el bien R se retira a A (auditado) y sus demás bienes siguen asignados', $st === 200
        && (int)$one("SELECT COUNT(*) FROM audit_logs WHERE action = 'ASSIGNMENT_WITHDRAW' AND details LIKE ?", ['%' . $R['custom_code'] . '%']) === 1 && $holders($noPlace) === 1, "status {$st}");
    [$st, $j] = $sync([$pendingBeforeRevoke], $tA);
    check('Retiro: la operación offline registrada ANTES del retiro se RECHAZA al sincronizar (autorización vigente), con su motivo; no se pierde',
        ($res($j)['result'] ?? '') === 'REJECTED' && in_array($res($j)['error_code'] ?? '', ['ASSET_OUT_OF_SCOPE', 'CAMPAIGN_NOT_ASSIGNED'], true)
        && (int)$one('SELECT COUNT(*) FROM inventory_verifications WHERE campaign_id = ? AND asset_id = ?', [$open, $R['id']]) === 0, json_encode($res($j)));
    check('Revocación: el rechazo queda guardado y auditado (MOBILE_SYNC_REJECTED)', $one('SELECT status FROM mobile_sync_operations WHERE op_uuid = ?', [$pendingBeforeRevoke['op_uuid']]) === 'RECHAZADA'
        && (int)$one("SELECT COUNT(*) FROM audit_logs WHERE action = 'MOBILE_SYNC_REJECTED'") >= 1);
    $pdo->prepare('UPDATE users SET role_id = 3 WHERE id = ?')->execute([$uA]);
    [$st, $j] = $sync([$op($assets[$noPlace], ['found' => 1, 'asset_status' => 'Bueno'])], $tA);
    check('Permiso INVENTORY_EDIT retirado → REJECTED FORBIDDEN', ($res($j)['error_code'] ?? '') === 'FORBIDDEN', json_encode($res($j)));
    $pdo->prepare('UPDATE users SET role_id = 2 WHERE id = ?')->execute([$uA]);

    // ── 10 · Formato y límites ──────────────────────────────────────────────────────────────────────────────
    [$st, $j] = api('POST', '/api/mobile/sync/operations', ['operations' => []], $tA);
    [$st2, $j2] = api('POST', '/api/mobile/sync/operations', ['operations' => array_fill(0, 51, ['op_uuid' => 'x'])], $tA);
    [$st3, $j3] = api('POST', '/api/mobile/sync/operations', ['operations' => [$op1]]);
    check('Formato: lote vacío o de más de 50 → 422; sin token → 401; siempre {success, error_code, message}',
        $st === 422 && ($j['error_code'] ?? '') === 'BATCH_INVALID' && $st2 === 422 && ($j2['error_code'] ?? '') === 'BATCH_TOO_LARGE'
        && $st3 === 401 && ($j3['success'] ?? null) === false && isset($j3['error_code'], $j3['message']), "{$st}/{$st2}/{$st3}");
    check('Ningún bien fue creado durante la prueba', (int)$one('SELECT COUNT(*) FROM assets') === $assetsTotal);
} finally {
    // Archivos creados por la prueba (evidencias y QR) en la carpeta de pruebas: sólo los nuevos
    $new = array_diff(array_merge(glob("{$uploads}/*.*") ?: [], glob("{$uploads}/qrs/*.*") ?: []), $filesBefore);
    foreach ($new as $f) {
        @unlink($f);
    }
    check('limpieza: archivos de prueba eliminados de la carpeta de pruebas (' . count($new) . ')', !array_diff(array_merge(glob("{$uploads}/*.*") ?: [], glob("{$uploads}/qrs/*.*") ?: []), $filesBefore));
    check('limpieza: base aislada reconstruida (queda como recién preparada)', rebuild());
}
echo $fails ? "\n{$fails} FALLA(S)\n" : "\nTodas las pruebas de la Fase 3 (backend) OK\n";
exit($fails ? 1 : 0);
