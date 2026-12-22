<?php
/**
 * INVENT Mobile · Asignación web y descarga EXCLUSIVA en Android (2026-10-14), de extremo a extremo por HTTP interno:
 *   A) panel web (controladores reales con sesión): campaña de prueba, asignación por oficina y por selección explícita,
 *      exclusividad entre responsables (atómica), retiro, revocación y reasignación, totales e historial;
 *   B) API móvil con dos usuarios: cada uno descarga EXACTAMENTE sus bienes; un bien del otro no se consulta por código,
 *      QR ni petición directa (sin revelar nada); revocar impide operar; pendiente sin conexión; reintentos sin
 *      duplicados; B-2 (verificación anulada) sigue funcionando.
 * SOLO contra una base AISLADA (por defecto db_patrimonio_exclusiva_test; INVENT_MOBILE_TEST_DB para otra), que este
 * script RECONSTRUYE (tests/mobile/preparar_bd_movil.php: copia de db_patrimonio_test + 014 + 015). Nunca db_patrimonio.
 *   C:\xampp\php\php.exe tests/mobile/asignacion_exclusiva_test.php
 */
if (getenv('INVENT_MOBILE_TEST_DB') === false || getenv('INVENT_MOBILE_TEST_DB') === '') {
    putenv('INVENT_MOBILE_TEST_DB=db_patrimonio_exclusiva_test');   // la heredan los procesos hijos (preparación y API)
}
require_once __DIR__ . '/mobile_db.php';
if (MOBILE_DB === 'db_patrimonio_mobile_test') {
    exit("Use una base propia (INVENT_MOBILE_TEST_DB): db_patrimonio_mobile_test es la del teléfono.\n");
}
$root = dirname(__DIR__, 2);
require_once $root . '/app/Core/Env.php';
\App\Core\Env::load($root . '/.env');
require_once dirname(__DIR__) . '/bootstrap_uploads.php';
$uploads = test_uploads_dir();
$filesBefore = array_merge(glob("{$uploads}/*.*") ?: [], glob("{$uploads}/qrs/*.*") ?: []);

$fails = 0;
function check(string $label, bool $ok, string $detail = ''): void
{
    global $fails;
    $ok || $fails++;
    printf("%-6s %s%s\n", $ok ? 'OK' : 'FALLA', $label, $detail !== '' ? " — {$detail}" : '');
}
function api(string $method, string $uri, array $body = [], ?string $token = null): array
{
    $token !== null ? putenv("MOBILE_AUTH=Bearer {$token}") : putenv('MOBILE_AUTH');
    $p = proc_open([PHP_BINARY, __DIR__ . '/mobile_runner.php', $method, $uri, json_encode($body ?: new stdClass())], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    $out = stream_get_contents($pipes[1]);
    stream_get_contents($pipes[2]);
    proc_close($p);
    putenv('MOBILE_AUTH');
    $meta = json_decode(substr($out, (int)strrpos($out, '@@MOBILE@@') + 10), true) ?: [];
    if (!empty($meta['fatal'])) {
        fwrite(STDERR, "FATAL API: {$meta['fatal']}\n");
    }
    return [$meta['status'] ?? null, json_decode(base64_decode($meta['output'] ?? ''), true), base64_decode($meta['output'] ?? '')];
}
function web(string $method, string $uri, array $post = [], int|string $user = 1): array
{
    putenv('SMOKE_DB_NAME=' . MOBILE_DB);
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
    return [$meta['status'] ?? ($raw !== '' && empty($meta['fatal']) ? 200 : null), json_decode($raw, true), $raw];
}
$uuid = function (): string {
    $b = random_bytes(16);
    $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
    $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
};

if (getenv('INVENT_TEST_SIN_RECONSTRUIR') === '1') {
    // Sobre una COPIA ya restaurada (p. ej. de la base preparada para producción): no se reconstruye; debe existir
    check('base aislada ' . MOBILE_DB . ' usada tal como está (copia restaurada, sin reconstruir)', true);
} else {
    exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/preparar_bd_movil.php') . ' 2>&1', $prepOut, $prepCode);
    check('base aislada ' . MOBILE_DB . ' reconstruida (copia de db_patrimonio_test + 014 + 015)', $prepCode === 0, $prepCode === 0 ? '' : implode(' | ', array_slice($prepOut, -3)));
}
$pdo = new PDO('mysql:host=' . (getenv('DB_HOST') ?: 'localhost') . ';dbname=' . MOBILE_DB . ';charset=utf8mb4',
    getenv('DB_USER') ?: 'root', getenv('DB_PASS') !== false ? getenv('DB_PASS') : '',
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
if ($pdo->query('SELECT DATABASE()')->fetchColumn() !== MOBILE_DB || MOBILE_DB === 'db_patrimonio') {
    exit("ABORTADO: no es la base aislada\n");
}
$one = function (string $sql, array $p = []) use ($pdo) { $s = $pdo->prepare($sql); $s->execute($p); return $s->fetchColumn(); };
$col = function (string $sql, array $p = []) use ($pdo) { $s = $pdo->prepare($sql); $s->execute($p); return array_map('intval', $s->fetchAll(PDO::FETCH_COLUMN)); };

// ── Datos (base aislada) ────────────────────────────────────────────────────────────────────────────────────────
$pass = 'Prueba#Exclusiva';
$mk = function (string $u, string $name, int $role = 2) use ($pdo, $pass): int {
    $pdo->prepare('INSERT INTO users (username, password, email, full_name, role_id, status) VALUES (?, ?, ?, ?, ?, 1)')
        ->execute([$u, password_hash($pass, PASSWORD_BCRYPT), "{$u}@prueba.invalid", $name, $role]);
    return (int)$pdo->lastInsertId();
};
$uA = $mk('ex_ana', 'Prueba A EXCLUSIVA');
$uB = $mk('ex_beto', 'Prueba B EXCLUSIVA');
$uC = $mk('ex_consulta', 'Prueba CONSULTA', 3);
// Oficina de A: 10 bienes activos (más el bien sin oficina = 11, el caso que antes devolvía 501)
$officeA = (int)$one("SELECT office_id FROM assets WHERE operational_status = 'ACTIVO' AND office_id IS NOT NULL GROUP BY office_id HAVING COUNT(*) = 10 ORDER BY office_id LIMIT 1");
$officeB = (int)$one("SELECT office_id FROM assets WHERE operational_status = 'ACTIVO' AND office_id IS NOT NULL AND office_id <> ? GROUP BY office_id HAVING COUNT(*) BETWEEN 4 AND 9 ORDER BY office_id LIMIT 1", [$officeA]);
$officeB2 = (int)$one("SELECT office_id FROM assets WHERE operational_status = 'ACTIVO' AND office_id IS NOT NULL AND office_id NOT IN (?, ?) GROUP BY office_id HAVING COUNT(*) BETWEEN 2 AND 9 ORDER BY office_id LIMIT 1", [$officeA, $officeB]);
$noPlace = (int)$one("SELECT id FROM assets WHERE operational_status = 'ACTIVO' AND office_id NOT IN (?, ?, ?) ORDER BY id DESC LIMIT 1", [$officeA, $officeB, $officeB2]);
$pdo->exec("UPDATE assets SET office_id = NULL, location_id = NULL WHERE id = {$noPlace}");   // sólo en la base aislada
$discharged = (string)$one("SELECT custom_code FROM assets WHERE operational_status = 'DADO_DE_BAJA' ORDER BY id LIMIT 1") ?: 'OTRO-INEXISTENTE-2';   // la base de producción no tiene bienes de baja
$assetsTotal = (int)$one('SELECT COUNT(*) FROM assets');
check('Datos: oficinas de prueba con 10, 4-9 y 2-9 bienes; un bien sin oficina', $officeA > 0 && $officeB > 0 && $officeB2 > 0 && $noPlace > 0,
    "A={$officeA} B={$officeB} B2={$officeB2}");

// ════════ A · PANEL WEB ════════════════════════════════════════════════════════════════════════════════════════════
// A.1 · Campaña de prueba (endpoint web existente)
[$st, $j] = web('POST', '/api/inventario/campana/crear', ['year' => '2083', 'title' => 'PRUEBA EXCLUSIVA', 'start_date' => '2083-01-01'], 1);
$camp = (int)($j['data']['campaign_id'] ?? 0);
check('A.1 Crear la campaña de prueba (web) → ABIERTA', $st === 200 && $camp > 0 && $one('SELECT status FROM inventory_campaigns WHERE id = ?', [$camp]) === 'OPEN', "status {$st}");
[$st, $j] = web('POST', '/api/inventario/asignaciones/responsables', ['campaign_id' => $camp, 'user_ids' => [$uA, $uB]], 1);
check('A.1 Agregar VARIOS responsables a la vez (A y B)', $st === 200 && count($j['data']['added'] ?? []) === 2, "status {$st}");

$search = fn(array $f) => web('GET', '/api/inventario/asignaciones/bienes?' . http_build_query($f + ['campaign_id' => $camp]), [], 1);
$assign = fn(int $u, array $ids) => web('POST', '/api/inventario/asignaciones/asignar', ['campaign_id' => $camp, 'user_id' => $u, 'asset_ids' => $ids], 1);
$mine = fn(int $u) => $col("SELECT x.asset_id FROM inventory_campaign_assignments s JOIN inventory_campaign_assignment_assets x ON x.assignment_id = s.id
                              WHERE s.campaign_id = ? AND s.user_id = ? AND s.status = 'ACTIVA' ORDER BY x.asset_id", [$camp, $u]);

// A.2 · Por oficina: el filtro vigente «offices» devuelve EXACTAMENTE los bienes de la oficina (T-1: el antiguo «office» se ignoraba)
[$st, $j] = $search(['offices' => (string)$officeA, 'state' => 'unassigned']);
$expectedA = $col("SELECT id FROM assets WHERE office_id = ? AND operational_status = 'ACTIVO' ORDER BY id", [$officeA]);
$gotIds = $j['data']['all_ids'] ?? [];
sort($gotIds);
check('A.2 Búsqueda por UNA oficina (offices) → sólo sus 10 bienes', $st === 200 && $gotIds === $expectedA && ($j['data']['total'] ?? 0) === 10, count($gotIds) . ' bienes');
[, $jOld] = $search(['office' => (string)$officeA, 'state' => 'unassigned']);
check('T-1 reproducido: el parámetro antiguo «office» se ignora (todo el universo, ≥ 500) — por eso el entorno asignaba 501', ($jOld['data']['total'] ?? 0) >= 500,
    ($jOld['data']['total'] ?? 0) . ' bienes');
[$st, $j] = $search(['offices' => "{$officeB},{$officeB2}", 'state' => 'unassigned']);
$expectedBB2 = $col("SELECT id FROM assets WHERE office_id IN (?, ?) AND operational_status = 'ACTIVO' ORDER BY id", [$officeB, $officeB2]);
$gotB = $j['data']['all_ids'] ?? [];
sort($gotB);
check('A.2 Búsqueda por VARIAS oficinas → exactamente la unión de sus bienes', $st === 200 && $gotB === $expectedBB2, count($gotB) . ' de ' . count($expectedBB2));
[$st, $j] = $search(['offices' => 'none', 'q' => (string)$one('SELECT custom_code FROM assets WHERE id = ?', [$noPlace])]);
check('A.2 «Sin oficina» encuentra el bien sin oficina', $st === 200 && ($j['data']['all_ids'] ?? []) === [$noPlace]);

$idsA = array_merge($expectedA, [$noPlace]);
[$st, $j] = web('POST', '/api/inventario/asignaciones/revisar', ['campaign_id' => $camp, 'user_id' => $uA, 'asset_ids' => $idsA], 1);
check('A.2 Revisión previa: los 11 bienes figuran como NUEVOS (aún no se guardó nada)', $st === 200 && ($j['data']['counts']['NUEVO'] ?? 0) === 11
    && $mine($uA) === [], json_encode($j['data']['counts'] ?? null));
[$st, $j] = $assign($uA, $idsA);
$a = $mine($uA);
$sortedA = $idsA;
sort($sortedA);
check('A.2 Asignar a A los 11 bienes (oficina + uno sin oficina)', $st === 200 && ($j['data']['added'] ?? 0) === 11 && $a === $sortedA, count($a) . ' asignados');

// A.3 · Otro conjunto a B (varias oficinas)
[$st] = $assign($uB, $expectedB = $col("SELECT id FROM assets WHERE office_id = ? AND operational_status = 'ACTIVO' ORDER BY id", [$officeB]));
check('A.3 Asignar a B un conjunto distinto (otra oficina)', $st === 200 && $mine($uB) === $expectedB && !array_intersect($mine($uA), $mine($uB)));

// A.4 · El mismo bien a ambos: se rechaza TODO (atómico) con el motivo
$beforeB = $mine($uB);
$extra = $col("SELECT id FROM assets WHERE office_id = ? AND operational_status = 'ACTIVO' ORDER BY id", [$officeB2]);
[$st, $j] = $assign($uB, array_merge($extra, [$idsA[0]]));
check('A.4 Asignar a B un bien que ya es de A (junto con otros libres) → 409, con el bien y su responsable', $st === 409
    && ($j['data']['conflicts'][0]['id'] ?? 0) === $idsA[0] && str_contains(json_encode($j['data']['conflicts'][0]['assignees'] ?? [], JSON_UNESCAPED_UNICODE), 'Prueba A'),
    "status {$st}: " . ($j['message'] ?? ''));
check('A.4 Atómico: no se guardó NINGUNO de los bienes libres de esa petición', $mine($uB) === $beforeB && $mine($uA) === $sortedA);
check('A.4 La base garantiza la exclusividad (UNIQUE): 0 bienes con dos responsables activos', (int)$one(
    "SELECT COUNT(*) FROM (SELECT x.asset_id FROM inventory_campaign_assignment_assets x JOIN inventory_campaign_assignments s ON s.id = x.assignment_id
     WHERE s.campaign_id = ? AND s.status = 'ACTIVA' GROUP BY x.asset_id HAVING COUNT(DISTINCT s.user_id) > 1) t", [$camp]) === 0);

// A.5 · Selección individual
[$st, $j] = $assign($uB, [$extra[0]]);
check('A.5 Asignar UN bien individual a B → se guarda', $st === 200 && in_array($extra[0], $mine($uB), true) && ($j['data']['added'] ?? 0) === 1);
[$st, $j] = $assign($uB, [$extra[0]]);
check('A.5 Repetir la misma asignación → sin cambios (no duplica)', $st === 422 && count(array_keys($mine($uB), $extra[0])) === 1, "status {$st}");

// A.6 · Retirar, revocar y reasignar
$toMove = $idsA[1];
[$st] = web('POST', '/api/inventario/asignaciones/retirar', ['campaign_id' => $camp, 'user_id' => $uA, 'asset_ids' => [$toMove], 'reason' => ''], 1);
check('A.6 Retirar sin motivo → rechazado (422) y sin cambios', $st === 422 && in_array($toMove, $mine($uA), true), "status {$st}");
[$st] = web('POST', '/api/inventario/asignaciones/retirar', ['campaign_id' => $camp, 'user_id' => $uA, 'asset_ids' => [$toMove], 'reason' => 'Prueba: retiro'], 1);
check('A.6 Retirar un bien de A con motivo → queda sin responsable', $st === 200 && !in_array($toMove, $mine($uA), true) && count($mine($uA)) === 10);
[$st] = web('POST', '/api/inventario/asignaciones/reasignar', ['campaign_id' => $camp, 'user_id' => $uA, 'to_user_id' => $uB, 'asset_ids' => [$idsA[2]], 'reason' => 'Prueba: reasignación'], 1);
check('A.6 Reasignar un bien de A a B → pasa a B, sin duplicados', $st === 200 && !in_array($idsA[2], $mine($uA), true) && in_array($idsA[2], $mine($uB), true), "status {$st}");
$assignB = (int)$one("SELECT id FROM inventory_campaign_assignments WHERE campaign_id = ? AND user_id = ? AND status = 'ACTIVA' ORDER BY id DESC LIMIT 1", [$camp, $uB]);
$bBefore = $mine($uB);
[$st] = web('POST', "/api/inventario/asignaciones/revocar/{$assignB}", ['reason' => 'Prueba: revocación'], 1);
check('A.6 Revocar la asignación de B con motivo → B queda sin bienes', $st === 200 && $mine($uB) === [], "status {$st}");
[$st] = $assign($uA, [$bBefore[0], $toMove]);
check('A.6 Reasignar los bienes ya libres (de la revocación y del retiro) a A → se guardan', $st === 200 && in_array($bBefore[0], $mine($uA), true) && in_array($toMove, $mine($uA), true));
[$st] = $assign($uB, array_values(array_diff($bBefore, [$bBefore[0]])));
check('A.6 Volver a asignar a B el resto → B tiene otra vez su conjunto, sin bienes de A', $st === 200 && !array_intersect($mine($uA), $mine($uB)) && count($mine($uB)) === count($bBefore) - 1);

// A.7 · Totales e historial
[$st, $j] = web('GET', "/api/inventario/asignaciones/resumen?campaign_id={$camp}", [], $uC);
$sum = $j['data'] ?? [];
$byUser = array_column($sum['by_user'] ?? [], null, 'user_id');
$distinct = (int)$one("SELECT COUNT(DISTINCT x.asset_id) FROM inventory_campaign_assignment_assets x JOIN inventory_campaign_assignments s ON s.id = x.assignment_id WHERE s.campaign_id = ? AND s.status = 'ACTIVA'", [$camp]);
check('A.7 Totales: asignados = bienes distintos con responsable; pendiente = universo − asignados; 0 conflictos', $st === 200 && ($sum['assigned'] ?? -1) === $distinct
    && ($sum['pending'] ?? -1) === ($sum['total'] ?? 0) - $distinct && ($sum['conflicts'] ?? -1) === 0, "asignados {$distinct} de " . ($sum['total'] ?? '?'));
check('A.7 Totales por responsable (A y B), con verificados y pendientes', ($byUser[$uA]['assets'] ?? 0) === count($mine($uA)) && ($byUser[$uB]['assets'] ?? 0) === count($mine($uB))
    && ($byUser[$uA]['verified'] ?? -1) === 0 && ($byUser[$uA]['pending_verification'] ?? -1) === count($mine($uA)));
[$st, $j] = web('GET', "/api/inventario/asignaciones/responsable?campaign_id={$camp}&user_id={$uA}", [], $uC);
check('A.7 «Bienes del responsable» muestra exactamente los de A', $st === 200 && array_column($j['data']['assets'] ?? [], 'id') == $mine($uA));
[$st, $j] = web('GET', "/api/inventario/asignaciones/historial?campaign_id={$camp}", [], $uC);
$hist = json_encode($j['data'] ?? [], JSON_UNESCAPED_UNICODE);
check('A.7 Historial con asignaciones activas y revocadas (con motivo)', $st === 200 && str_contains($hist, 'REVOCADA') && str_contains($hist, 'ACTIVA') && str_contains($hist, 'Prueba: revocación'), "status {$st}");
$actions = $col("SELECT COUNT(*) FROM audit_logs WHERE action IN ('ASSIGNMENT_ASSIGN','ASSIGNMENT_WITHDRAW','ASSIGNMENT_REASSIGN','ASSIGNMENT_REVOKE','ASSIGNMENT_ADD_RESPONSIBLE')");
check('A.7 Todo queda auditado (asignar, retirar, reasignar, revocar, responsables)', ($actions[0] ?? 0) >= 9, ($actions[0] ?? 0) . ' registros');

// ════════ B · API MÓVIL CON DOS USUARIOS ═════════════════════════════════════════════════════════════════════════
$login = function (string $user, ?string $device = null) use ($pass, $uuid): array {
    [$st, $j] = api('POST', '/api/mobile/auth/login', ['username' => $user, 'password' => $pass, 'device' => ['uuid' => $device ?? $uuid()]]);
    return [$st, $j['data']['session']['access_token'] ?? ''];
};
$download = function (string $token) use ($camp): array {
    [$st, $j] = api('GET', "/api/mobile/campaigns/{$camp}/download?per_page=500", [], $token);
    $ids = array_column($j['data']['assets'] ?? [], 'id');
    sort($ids);
    return [$st, $ids, $j['data']['assets'] ?? []];
};
$device = $uuid();   // EL MISMO teléfono para A y para B
[$st, $tA] = $login('ex_ana', $device);
check('B.1 Login de A (el servidor identifica al usuario por sus credenciales; devuelve un token)', $st === 200 && $tA !== '', "status {$st}");
[$st, $j] = api('GET', '/api/mobile/campaigns', [], $tA);
$listA = array_column($j['data']['campaigns'] ?? [], null, 'id');
check('B.1 A ve la campaña asignada con su número de bienes', $st === 200 && ($listA[$camp]['asset_count'] ?? 0) === count($mine($uA)));
[$st, $gotA, $assetsA] = $download($tA);
check('B.2 A descarga EXACTAMENTE sus bienes asignados (no el inventario completo)', $st === 200 && $gotA === $mine($uA) && count($gotA) < 50,
    count($gotA) . ' de ' . count($mine($uA)) . " (universo {$assetsTotal})");
check('B.2 Ningún bien de B en la descarga de A', !array_intersect($gotA, $mine($uB)));
[$st, $j] = api('GET', "/api/mobile/campaigns/{$camp}/download?per_page=500&user_id={$uB}", [], $tA);
$forged = array_column($j['data']['assets'] ?? [], 'id');
sort($forged);
check('B.2 Un user_id enviado por el cliente se ignora: el alcance es el del token', $st === 200 && $forged === $gotA);

// B.3 · Bien de B por código, QR (URL antigua) y petición directa: rechazado, sin datos y sin distinguirlo de uno inexistente
$bAsset = $mine($uB)[0];
$bCode = (string)$one('SELECT custom_code FROM assets WHERE id = ?', [$bAsset]);
$look = fn(string $code) => api('GET', "/api/mobile/campaigns/{$camp}/lookup?code=" . rawurlencode($code), [], $tA);
[$s1, $l1, $raw1] = $look($bCode);
[$s2, $l2, $raw2] = $look("http://servidor/invent/bienes/ficha/{$bAsset}");
[$s3, $l3] = $look('NO-EXISTE-EXCLUSIVA');
[$s4, $l4] = $look($discharged);
check('B.3 Código de un bien de B → OUT_OF_SCOPE sin datos del bien', $s1 === 200 && ($l1['data']['status'] ?? '') === 'OUT_OF_SCOPE' && !isset($l1['data']['asset'])
    && !str_contains($raw1, (string)$one('SELECT type FROM assets WHERE id = ?', [$bAsset])));
check('B.3 QR antiguo (URL con el id) de un bien de B → OUT_OF_SCOPE, sin revelar su código', ($l2['data']['status'] ?? '') === 'OUT_OF_SCOPE' && !str_contains($raw2, $bCode));
check('B.3 Un código inexistente y uno dado de baja reciben la MISMA respuesta (no se revela si el bien existe)',
    ($l3['data']['status'] ?? '') === 'OUT_OF_SCOPE' && ($l4['data']['status'] ?? '') === 'OUT_OF_SCOPE' && array_keys($l1['data']) === array_keys($l3['data']));
[$s5, $j5] = api('GET', "/api/mobile/campaigns/{$camp}/assets/{$bAsset}", [], $tA);
[$s6, $j6] = api('GET', "/api/mobile/campaigns/{$camp}/assets/99999999", [], $tA);
check('B.3 Petición directa al bien de B → 403 ASSET_OUT_OF_SCOPE, igual que un id inexistente', $s5 === 403 && ($j5['error_code'] ?? '') === 'ASSET_OUT_OF_SCOPE'
    && $s6 === 403 && $j5 == $j6, "{$s5}/{$s6}");
$opFor = function (array $a, array $data, ?string $u = null) use ($uuid, $camp): array {
    return ['op_uuid' => $u ?? $uuid(), 'type' => 'VERIFY', 'campaign_id' => $camp, 'asset_id' => $a['id'], 'device_created_at' => date(DATE_ATOM),
            'base_verification_token' => $a['verification']['token'] ?? '', 'base_asset_version' => $a['version'] ?? '',
            'base_asset' => array_intersect_key($a, array_flip(['asset_status', 'condition_reason_id', 'office_id', 'responsible_id', 'location_id', 'category_id', 'characteristics'])),
            'data' => $data];
};
$sync = fn(array $ops, string $t) => api('POST', '/api/mobile/sync/operations', ['operations' => $ops], $t);
$res = fn($j, int $i = 0) => $j['data']['results'][$i] ?? [];
[$st, $j] = $sync([$opFor(['id' => $bAsset], ['found' => 1, 'asset_status' => 'Bueno']), $opFor(['id' => 99999999], ['found' => 1, 'asset_status' => 'Bueno'])], $tA);
check('B.3 Operación de A sobre un bien de B → REJECTED ASSET_OUT_OF_SCOPE (igual que un id inexistente) y nada se registra',
    ($res($j, 0)['error_code'] ?? '') === 'ASSET_OUT_OF_SCOPE' && ($res($j, 1)['error_code'] ?? '') === 'ASSET_OUT_OF_SCOPE'
    && ($res($j, 0)['message'] ?? '') === ($res($j, 1)['message'] ?? '-') && (int)$one('SELECT COUNT(*) FROM inventory_verifications WHERE campaign_id = ?', [$camp]) === 0);

// B.4 / B.5 · Cerrar sesión e iniciar como B en el mismo teléfono
[$st] = api('POST', '/api/mobile/auth/logout', [], $tA);
[$stOld] = api('GET', '/api/mobile/campaigns', [], $tA);
check('B.4 Cierre de sesión de A: su token deja de servir', $st === 200 && $stOld === 401, "{$st}/{$stOld}");
[$st, $tB] = $login('ex_beto', $device);
[$st2, $gotB2] = $download($tB);
check('B.5 B (mismo teléfono) descarga sólo SUS bienes', $st === 200 && $st2 === 200 && $gotB2 === $mine($uB) && !array_intersect($gotB2, $mine($uA)));
[$s7, $l7] = api('GET', "/api/mobile/campaigns/{$camp}/lookup?code=" . rawurlencode((string)$one('SELECT custom_code FROM assets WHERE id = ?', [$gotA[0]])), [], $tB);
check('B.5 B tampoco consulta los bienes de A', ($l7['data']['status'] ?? '') === 'OUT_OF_SCOPE' && !isset($l7['data']['asset']));
[$st, $j] = api('GET', '/api/mobile/sync/operations/' . $uuid(), [], $tB);
check('B.5 B no consulta operaciones ajenas (estado de una operación desconocida → 404)', $st === 404, "status {$st}");
api('POST', '/api/mobile/auth/logout', [], $tB);

// B.6 · Revocar desde la web un bien de A → el servidor rechaza nuevas consultas y operaciones de A sobre él
[$st, $tA] = $login('ex_ana', $device);
[, , $assetsA] = $download($tA);
$byId = array_column($assetsA, null, 'id');
$revoked = $gotA[3];
$opPending = $opFor($byId[$revoked], ['found' => 1, 'asset_status' => 'Regular']);   // registrada SIN conexión antes del retiro
[$st] = web('POST', '/api/inventario/asignaciones/retirar', ['campaign_id' => $camp, 'user_id' => $uA, 'asset_ids' => [$revoked], 'reason' => 'Prueba: revocación móvil'], 1);
check('B.6 Retirar desde la web un bien de A', $st === 200 && !in_array($revoked, $mine($uA), true), "status {$st}");
[$s8, $j8] = api('GET', "/api/mobile/campaigns/{$camp}/assets/{$revoked}", [], $tA);
[, $l8] = api('GET', "/api/mobile/campaigns/{$camp}/lookup?code=" . rawurlencode($byId[$revoked]['custom_code']), [], $tA);
[, $gotA2] = $download($tA);
check('B.6 Tras el retiro: consulta directa 403, lookup OUT_OF_SCOPE y ya no está en la descarga', $s8 === 403 && ($l8['data']['status'] ?? '') === 'OUT_OF_SCOPE'
    && !in_array($revoked, $gotA2, true));

// B.7 · La operación pendiente (sin conexión) se conserva y recibe el rechazo definido; reintentos sin duplicados
[$st, $j] = $sync([$opPending], $tA);
$r1 = $res($j);
check('B.7 La operación pendiente sobre el bien retirado → REJECTED ASSET_OUT_OF_SCOPE, guardada como RECHAZADA (no se pierde)', ($r1['result'] ?? '') === 'REJECTED'
    && ($r1['error_code'] ?? '') === 'ASSET_OUT_OF_SCOPE' && $one('SELECT status FROM mobile_sync_operations WHERE op_uuid = ?', [$opPending['op_uuid']]) === 'RECHAZADA');
[$st, $j] = $sync([$opPending], $tA);
check('B.8 Reenvío de la misma operación → ALREADY_PROCESSED con el rechazo original; 1 sola fila', ($res($j)['result'] ?? '') === 'ALREADY_PROCESSED'
    && ($res($j)['original']['error_code'] ?? '') === 'ASSET_OUT_OF_SCOPE' && (int)$one('SELECT COUNT(*) FROM mobile_sync_operations WHERE op_uuid = ?', [$opPending['op_uuid']]) === 1);

// B.8 / B.9 · Verificación aceptada, reintentos, anulación web (B-2) y nueva verificación de otra persona
$target = $byId[$gotA2[0]];
$opOk = $opFor($target, ['found' => 1, 'asset_status' => 'Malo', 'observations' => 'Prueba exclusiva']);
[$st, $j] = $sync([$opOk], $tA);
$vId = (int)($res($j)['verification_id'] ?? 0);
check('B.8 Verificación de A sobre un bien suyo → ACCEPTED', ($res($j)['result'] ?? '') === 'ACCEPTED' && $vId > 0);
for ($i = 0; $i < 3; $i++) {
    [, $j] = $sync([$opOk], $tA);
}
check('B.8 Tres reintentos con el mismo UUID → ALREADY_PROCESSED; 1 operación y 1 verificación', ($res($j)['result'] ?? '') === 'ALREADY_PROCESSED'
    && (int)$one('SELECT COUNT(*) FROM mobile_sync_operations WHERE op_uuid = ?', [$opOk['op_uuid']]) === 1
    && (int)$one('SELECT COUNT(*) FROM inventory_verifications WHERE campaign_id = ? AND asset_id = ?', [$camp, $target['id']]) === 1);
[$st] = web('POST', '/api/inventario/revertir', ['campaign_id' => $camp, 'asset_id' => $target['id'], 'reason' => 'Prueba B-2'], 1);
[, $j] = $sync([$opOk], $tA);
check('B.9 B-2: tras anular en la web, el reintento informa ANNULLED y NO recrea la verificación', $st === 200 && ($res($j)['verification_status'] ?? '') === 'ANNULLED'
    && (int)$one('SELECT COUNT(*) FROM inventory_verifications WHERE campaign_id = ? AND asset_id = ?', [$camp, $target['id']]) === 0);
[, , $assetsA3] = $download($tA);
check('B.9 B-2: la nueva descarga trae el bien SIN verificación vigente', array_key_exists($target['id'], $m3 = array_column($assetsA3, null, 'id')) && $m3[$target['id']]['verification'] === null);
[$st] = web('POST', '/api/inventario/verificar', ['campaign_id' => $camp, 'asset_id' => $target['id'], 'found' => '1', 'asset_status' => 'Regular'], 1);
[, , $assetsA4] = $download($tA);
$v = array_column($assetsA4, null, 'id')[$target['id']]['verification'] ?? null;
[, $j] = $sync([$opOk], $tA);
check('B.9 B-2: otra persona verifica después → la descarga trae ESA verificación (otra ficha) y el reintento antiguo sigue ANNULLED',
    $st === 200 && $v !== null && !str_starts_with((string)$v['token'], "{$vId}|") && ($res($j)['verification_status'] ?? '') === 'ANNULLED');

// Revocación COMPLETA: A ya no ve la campaña ni opera en ella
$assignA = (int)$one("SELECT id FROM inventory_campaign_assignments WHERE campaign_id = ? AND user_id = ? AND status = 'ACTIVA' ORDER BY id DESC LIMIT 1", [$camp, $uA]);
web('POST', "/api/inventario/asignaciones/revocar/{$assignA}", ['reason' => 'Prueba: revocación completa'], 1);
[, $j] = api('GET', '/api/mobile/campaigns', [], $tA);
[$s9, $j9] = api('GET', "/api/mobile/campaigns/{$camp}/download", [], $tA);
[, $j10] = $sync([$opFor($byId[$gotA2[1]], ['found' => 1, 'asset_status' => 'Bueno'])], $tA);
check('Revocación completa: la campaña desaparece de la lista de A, la descarga da 403 CAMPAIGN_NOT_ASSIGNED y operar → REJECTED CAMPAIGN_NOT_ASSIGNED',
    !in_array($camp, array_column($j['data']['campaigns'] ?? [], 'id'), true) && $s9 === 403 && ($j9['error_code'] ?? '') === 'CAMPAIGN_NOT_ASSIGNED'
    && ($res($j10)['error_code'] ?? '') === 'CAMPAIGN_NOT_ASSIGNED');
check('Ningún bien se creó ni se borró', (int)$one('SELECT COUNT(*) FROM assets') === $assetsTotal);

// Limpieza: sólo los archivos que creó esta prueba en la carpeta de PRUEBAS (la base aislada se conserva como evidencia)
$new = array_diff(array_merge(glob("{$uploads}/*.*") ?: [], glob("{$uploads}/qrs/*.*") ?: []), $filesBefore);
foreach ($new as $f) {
    @unlink($f);
}
echo "\n" . ($fails === 0 ? 'Todas las pruebas de asignación y descarga exclusiva OK' : "{$fails} FALLA(S)") . ' (base ' . MOBILE_DB . ")\n";
exit($fails === 0 ? 0 : 1);
