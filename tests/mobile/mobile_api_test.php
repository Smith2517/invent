<?php
/**
 * INVENT Mobile · pruebas de la API móvil (Fase 2) contra la base AISLADA db_patrimonio_mobile_test.
 *   C:\xampp\php\php.exe tests/mobile/preparar_bd_movil.php   (una vez: crea la base aislada y aplica la 014)
 *   C:\xampp\php\php.exe tests/mobile/mobile_api_test.php
 * Crea usuarios, rol, campañas, asignaciones y un bien temporales SÓLO en la base aislada y los elimina al terminar.
 */
require_once __DIR__ . '/mobile_db.php';   // db_patrimonio_mobile_test o INVENT_MOBILE_TEST_DB
$root = dirname(__DIR__, 2);
require_once $root . '/app/Core/Env.php';
\App\Core\Env::load($root . '/.env');
$pdo = new PDO('mysql:host=' . (getenv('DB_HOST') ?: 'localhost') . ';dbname=' . MOBILE_DB . ';charset=utf8mb4',
    getenv('DB_USER') ?: 'root', getenv('DB_PASS') !== false ? getenv('DB_PASS') : '',
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
if ($pdo->query('SELECT DATABASE()')->fetchColumn() !== MOBILE_DB) {
    exit("ABORTADO: no es la base aislada\n");
}
if ((int)$pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'mobile_api_tokens'")->fetchColumn() !== 1) {
    exit("Falta la migración 014 en la base aislada: ejecute tests/mobile/preparar_bd_movil.php\n");
}
$pdo->exec("SET @movimientos_mantenimiento = 'AUTORIZADO'");
// Estas pruebas (Fase 2) ejercitan también los alcances antiguos OFICINA/UBICACION/CAMPANA, que desde la 015 sólo se
// crean con mantenimiento autorizado (la aplicación ya no los crea)
$pdo->exec("SET @asignaciones_mantenimiento = 'AUTORIZADO'");

$fails = 0;
function check(string $label, bool $ok, string $detail = ''): void
{
    global $fails;
    $ok || $fails++;
    printf("%-6s %s%s\n", $ok ? 'OK' : 'FALLA', $label, $detail !== '' ? " — {$detail}" : '');
}
/** @return array{0: ?int, 1: ?array, 2: string} [status, json, raw] */
function api(string $method, string $uri, array $body = [], ?string $token = null): array
{
    if ($token !== null) {
        putenv("MOBILE_AUTH=Bearer {$token}");
    } else {
        putenv('MOBILE_AUTH');
    }
    $p = proc_open([PHP_BINARY, __DIR__ . '/mobile_runner.php', $method, $uri, json_encode($body ?: new stdClass())], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    $out = stream_get_contents($pipes[1]);
    stream_get_contents($pipes[2]);
    proc_close($p);
    putenv('MOBILE_AUTH');
    $meta = json_decode(substr($out, strrpos($out, '@@MOBILE@@') + 10), true) ?: [];
    $raw = base64_decode($meta['output'] ?? '');
    if (!empty($meta['fatal'])) {
        fwrite(STDERR, "FATAL: {$meta['fatal']}\n");
    }
    return [$meta['status'] ?? null, json_decode($raw, true), $raw];
}
$one = function (string $sql, array $p = []) use ($pdo) { $s = $pdo->prepare($sql); $s->execute($p); return $s->fetchColumn(); };
$uuid = function (): string { $b = random_bytes(16); $b[6] = chr((ord($b[6]) & 0x0f) | 0x40); $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4)); };
$isErr = fn($j, string $code) => is_array($j) && ($j['success'] ?? null) === false && ($j['error_code'] ?? '') === $code && is_string($j['message'] ?? null);

// ── Datos temporales (sólo en la base aislada) ─────────────────────────────────────────────────────────────
$tag = 'zzmov' . bin2hex(random_bytes(2));
$pass = 'Prueba#Movil2026';
$maxAudit = (int)$one('SELECT COALESCE(MAX(id), 0) FROM audit_logs');
$created = ['users' => [], 'campaigns' => [], 'role' => 0, 'asset' => 0];
$mkUser = function (string $suffix, int $roleId, int $status = 1) use ($pdo, $tag, $pass, &$created): int {
    $pdo->prepare('INSERT INTO users (username, password, email, full_name, role_id, status) VALUES (?, ?, ?, ?, ?, ?)')
        ->execute(["{$tag}_{$suffix}", password_hash($pass, PASSWORD_BCRYPT), "{$tag}_{$suffix}@prueba.invalid", "Prueba Móvil {$suffix}", $roleId, $status]);
    return $created['users'][] = (int)$pdo->lastInsertId();
};

try {
    $pdo->exec("INSERT INTO roles (name, description, status) VALUES ('ZZ MOVIL {$tag}', 'temporal', 1)");
    $created['role'] = $roleNoPerm = (int)$pdo->lastInsertId();
    $uA = $mkUser('a', 2);          // Inventariador
    $uB = $mkUser('b', 2);          // Inventariador
    $uC = $mkUser('c', 3);          // Consulta (INVENTORY_VIEW, sin USER_EDIT)
    $uD = $mkUser('d', $roleNoPerm); // sin permisos
    $uE = $mkUser('e', 1);          // Super Administrador (USER_EDIT)
    $uF = $mkUser('f', 2, 0);       // desactivado
    $devA = $uuid();

    // ── 1 · Login ───────────────────────────────────────────────────────────────────────────────────────
    [$st, $j] = api('POST', '/api/mobile/auth/login', ['username' => '', 'password' => '', 'device' => ['uuid' => $devA]]);
    check('Login sin credenciales → 422 CREDENTIALS_REQUIRED', $st === 422 && $isErr($j, 'CREDENTIALS_REQUIRED'), "status {$st}");
    [$st, $j] = api('POST', '/api/mobile/auth/login', ['username' => "{$tag}_a", 'password' => $pass, 'device' => ['uuid' => 'no-es-uuid']]);
    check('Login con identificador de dispositivo inválido → 422 DEVICE_UUID_INVALID', $st === 422 && $isErr($j, 'DEVICE_UUID_INVALID'), "status {$st}");
    $att0 = (int)$one('SELECT login_attempts FROM users WHERE id = ?', [$uA]);
    [$st, $j] = api('POST', '/api/mobile/auth/login', ['username' => "{$tag}_a", 'password' => 'incorrecta', 'device' => ['uuid' => $devA]]);
    [$st2, $j2] = api('POST', '/api/mobile/auth/login', ['username' => "{$tag}_noexiste", 'password' => 'x', 'device' => ['uuid' => $devA]]);
    [$st3, $j3] = api('POST', '/api/mobile/auth/login', ['username' => "{$tag}_f", 'password' => $pass, 'device' => ['uuid' => $devA]]);
    check('Login incorrecto, usuario inexistente o desactivado → 401 con el MISMO mensaje genérico', $st === 401 && $st2 === 401 && $st3 === 401
        && $isErr($j, 'INVALID_CREDENTIALS') && ($j['message'] ?? '') === ($j2['message'] ?? '-') && ($j2['message'] ?? '') === ($j3['message'] ?? '-'), "{$st}/{$st2}/{$st3}");
    check('Login incorrecto suma un intento fallido (misma regla que la web)', (int)$one('SELECT login_attempts FROM users WHERE id = ?', [$uA]) === $att0 + 1);
    [$st, $j] = api('POST', '/api/mobile/auth/login', ['username' => "{$tag}_d", 'password' => $pass, 'device' => ['uuid' => $uuid()]]);
    check('Usuario sin INVENTORY_VIEW → 403 MOBILE_ACCESS_DENIED', $st === 403 && $isErr($j, 'MOBILE_ACCESS_DENIED'), "status {$st}");

    $login = fn(string $u, string $dev) => api('POST', '/api/mobile/auth/login', ['username' => "{$tag}_{$u}", 'password' => $pass,
        'device' => ['uuid' => $dev, 'name' => 'Teléfono de prueba', 'model' => 'Modelo X', 'os_version' => 'Android 14', 'app_version' => '0.1.0']]);
    [$st, $j, $raw] = $login('a', $devA);
    $s = $j['data']['session'] ?? [];
    check('Login correcto → 200 con usuario, permisos, capacidades, dispositivo y tokens con vencimientos', $st === 200 && ($j['success'] ?? null) === true
        && ($j['data']['user']['id'] ?? 0) === $uA && in_array('INVENTORY_VIEW', $j['data']['permissions'] ?? [], true)
        && ($j['data']['capabilities']['can_verify'] ?? null) === true && ($j['data']['device']['uuid'] ?? '') === $devA
        && str_starts_with($s['access_token'] ?? '', 'inv_at_') && str_starts_with($s['refresh_token'] ?? '', 'inv_rt_')
        && isset($s['access_expires_at'], $s['refresh_expires_at'], $s['offline_valid_until']), "status {$st}");
    $accA = $s['access_token'] ?? '';
    $refA = $s['refresh_token'] ?? '';
    $ttlA = strtotime($s['access_expires_at'] ?? 'now') - time();
    $ttlR = strtotime($s['refresh_expires_at'] ?? 'now') - time();
    $ttlO = strtotime($s['offline_valid_until'] ?? 'now') - time();
    check('Vencimientos: acceso 60 min; renovación 7 días; trabajo offline 7 días', abs($ttlA - 3600) < 120 && abs($ttlR - 604800) < 120 && abs($ttlO - 604800) < 120,
        "acceso {$ttlA}s, renovación {$ttlR}s, offline {$ttlO}s");
    check('La respuesta no expone contraseña, hash ni datos internos del usuario', !preg_match('/password|\$2y\$|login_attempts|blocked_until|"email"/i', $raw));
    check('En el servidor sólo se guarda el hash de los tokens (no el token en claro)',
        (int)$one('SELECT COUNT(*) FROM mobile_api_tokens WHERE token_hash = ?', [hash('sha256', $accA)]) === 1
        && (int)$one('SELECT COUNT(*) FROM mobile_api_tokens WHERE token_hash IN (?, ?)', [$accA, $refA]) === 0);
    check('Login: dispositivo registrado (ACTIVO) y auditoría MOBILE_LOGIN', (int)$one("SELECT COUNT(*) FROM mobile_devices WHERE device_uuid = ? AND user_id = ? AND status = 'ACTIVO'", [$devA, $uA]) === 1
        && (int)$one("SELECT COUNT(*) FROM audit_logs WHERE id > {$maxAudit} AND action = 'MOBILE_LOGIN' AND user_id = ?", [$uA]) === 1);

    // ── 2 · Token de acceso ─────────────────────────────────────────────────────────────────────────────
    [$st, $j] = api('GET', '/api/mobile/me', [], $accA);
    check('GET /me con token → 200 (usuario, capacidades, sesión, estados oficiales)', $st === 200 && ($j['data']['user']['username'] ?? '') === "{$tag}_a"
        && count($j['data']['conditions'] ?? []) === 5 && ($j['data']['conditions'][0]['label'] ?? '') === 'BUEN ESTADO', "status {$st}");
    [$st, $j] = api('GET', '/api/mobile/me');
    check('Sin token → 401 TOKEN_MISSING', $st === 401 && $isErr($j, 'TOKEN_MISSING'), "status {$st}");
    [$st, $j] = api('GET', '/api/mobile/me', [], 'inv_at_' . str_repeat('A', 43));
    check('Token inexistente → 401 TOKEN_INVALID', $st === 401 && $isErr($j, 'TOKEN_INVALID'), "status {$st}");
    [$st, $j] = api('GET', '/api/mobile/me', [], $refA);
    check('Un token de RENOVACIÓN no sirve como token de acceso → 401', $st === 401 && $isErr($j, 'TOKEN_INVALID'), "status {$st}");
    $pdo->prepare('UPDATE mobile_api_tokens SET expires_at = NOW() - INTERVAL 1 MINUTE WHERE token_hash = ?')->execute([hash('sha256', $accA)]);
    [$st, $j] = api('GET', '/api/mobile/me', [], $accA);
    check('Token de acceso vencido → 401 TOKEN_EXPIRED', $st === 401 && $isErr($j, 'TOKEN_EXPIRED'), "status {$st}");

    // ── 3 · Renovación (rotación y reutilización) ──────────────────────────────────────────────────────────
    [$st, $j] = api('POST', '/api/mobile/auth/refresh', ['refresh_token' => $refA, 'device_uuid' => $uuid()]);
    check('Renovar con otro dispositivo → 401 TOKEN_INVALID', $st === 401 && $isErr($j, 'TOKEN_INVALID'), "status {$st}");
    [$st, $j] = api('POST', '/api/mobile/auth/refresh', ['refresh_token' => $refA, 'device_uuid' => $devA]);
    $acc2 = $j['data']['session']['access_token'] ?? '';
    $ref2 = $j['data']['session']['refresh_token'] ?? '';
    check('Renovación → 200 con un par nuevo, distinto del anterior', $st === 200 && $acc2 !== '' && $ref2 !== '' && $ref2 !== $refA && $acc2 !== $accA, "status {$st}");
    [$st] = api('GET', '/api/mobile/me', [], $acc2);
    check('El nuevo token de acceso funciona', $st === 200, "status {$st}");
    [$st, $j] = api('POST', '/api/mobile/auth/refresh', ['refresh_token' => $refA, 'device_uuid' => $devA]);
    check('Reutilizar un token de renovación ya rotado → 401 TOKEN_REUSED (posible robo)', $st === 401 && $isErr($j, 'TOKEN_REUSED'), "status {$st}");
    [$st, $j] = api('GET', '/api/mobile/me', [], $acc2);
    [$st2, $j2] = api('POST', '/api/mobile/auth/refresh', ['refresh_token' => $ref2, 'device_uuid' => $devA]);
    check('…y se revoca TODA la sesión: el acceso y la renovación nuevos dejan de servir', $st === 401 && $isErr($j, 'TOKEN_REVOKED') && $st2 === 401 && $isErr($j2, 'TOKEN_REVOKED'), "{$st}/{$st2}");

    [$st, $j] = $login('a', $devA);
    $accA = $j['data']['session']['access_token'] ?? '';
    $refA = $j['data']['session']['refresh_token'] ?? '';
    $pdo->prepare('UPDATE mobile_api_tokens SET expires_at = NOW() - INTERVAL 1 MINUTE WHERE token_hash = ?')->execute([hash('sha256', $refA)]);
    [$st, $j] = api('POST', '/api/mobile/auth/refresh', ['refresh_token' => $refA, 'device_uuid' => $devA]);
    check('Token de renovación vencido (7 días) → 401 TOKEN_EXPIRED', $st === 401 && $isErr($j, 'TOKEN_EXPIRED'), "status {$st}");

    // ── 4 · Logout ──────────────────────────────────────────────────────────────────────────────────────
    [$st, $j] = $login('a', $devA);
    $accA = $j['data']['session']['access_token'] ?? '';
    $refA = $j['data']['session']['refresh_token'] ?? '';
    [$st, $j] = api('POST', '/api/mobile/auth/logout', [], $accA);
    [$st2] = api('GET', '/api/mobile/me', [], $accA);
    [$st3, $j3] = api('POST', '/api/mobile/auth/refresh', ['refresh_token' => $refA, 'device_uuid' => $devA]);
    check('Logout → 200; el acceso y la renovación de esa sesión quedan revocados', $st === 200 && $st2 === 401 && $st3 === 401 && $isErr($j3, 'TOKEN_REVOKED'), "{$st}/{$st2}/{$st3}");
    check('No hace falta CSRF en la API móvil (se autentica sólo con el token)', $st === 200);

    // ── 5 · Usuario desactivado con sesión abierta ─────────────────────────────────────────────────────────
    [$st, $j] = $login('b', $devB = $uuid());
    $accB = $j['data']['session']['access_token'] ?? '';
    $pdo->prepare('UPDATE users SET status = 0 WHERE id = ?')->execute([$uB]);
    [$st, $j] = api('GET', '/api/mobile/me', [], $accB);
    check('Usuario desactivado después del login → 401 USER_DISABLED', $st === 401 && $isErr($j, 'USER_DISABLED'), "status {$st}");
    $pdo->prepare('UPDATE users SET status = 1 WHERE id = ?')->execute([$uB]);

    // ── 6 · Dispositivos ────────────────────────────────────────────────────────────────────────────────
    [$st, $j] = $login('a', $devA);
    $accA = $j['data']['session']['access_token'] ?? '';
    $refA = $j['data']['session']['refresh_token'] ?? '';
    $devAId = (int)($j['data']['device']['id'] ?? 0);
    [$st, $j] = api('POST', '/api/mobile/devices/register', ['name' => 'Equipo de campo 1', 'app_version' => '0.1.1'], $accA);
    check('Actualizar datos del dispositivo autenticado → 200', $st === 200 && ($j['data']['device']['name'] ?? '') === 'Equipo de campo 1'
        && ($j['data']['device']['model'] ?? '') === 'Modelo X', "status {$st}");
    [$st, $j] = api('POST', '/api/mobile/devices/register', ['name' => str_repeat('x', 101)], $accA);
    check('Datos de dispositivo inválidos → 422', $st === 422 && $isErr($j, 'DEVICE_DATA_INVALID'), "status {$st}");
    [$st, $j] = api('GET', '/api/mobile/devices', [], $accA);
    $mine = $j['data']['devices'] ?? [];
    check('Listar dispositivos propios (sólo los del usuario)', $st === 200 && count($mine) === 1 && ($mine[0]['is_current'] ?? false) === true, "status {$st}");
    [$st, $j] = api('GET', '/api/mobile/devices?scope=all', [], $accA);
    check('Listar dispositivos de todos sin USER_EDIT → 403', $st === 403 && $isErr($j, 'FORBIDDEN'), "status {$st}");
    [$st, $j] = $login('c', $devC = $uuid());
    $accC = $j['data']['session']['access_token'] ?? '';
    [$st, $j] = api('POST', "/api/mobile/devices/{$devAId}/revoke", [], $accC);
    check('Revocar el dispositivo de otro usuario sin USER_EDIT → 404 (no se revela)', $st === 404 && $isErr($j, 'DEVICE_NOT_FOUND')
        && $one('SELECT status FROM mobile_devices WHERE id = ?', [$devAId]) === 'ACTIVO', "status {$st}");
    [$st, $j] = $login('e', $devE = $uuid());
    $accE = $j['data']['session']['access_token'] ?? '';
    [$st, $j] = api('GET', '/api/mobile/devices?scope=all', [], $accE);
    check('Con USER_EDIT se listan los dispositivos de todos', $st === 200 && count($j['data']['devices'] ?? []) >= 4, "status {$st}");
    [$st, $j] = api('POST', "/api/mobile/devices/{$devAId}/revoke", ['reason' => 'Teléfono extraviado (prueba)'], $accE);
    check('Con USER_EDIT se revoca el dispositivo de otro usuario → 200; sus tokens quedan revocados', $st === 200 && ($j['data']['device']['status'] ?? '') === 'REVOCADO'
        && ($j['data']['tokens_revoked'] ?? 0) >= 2 && (int)$one('SELECT COUNT(*) FROM mobile_api_tokens WHERE device_id = ? AND revoked_at IS NULL', [$devAId]) === 0, "status {$st}");
    [$st, $j] = api('GET', '/api/mobile/me', [], $accA);
    [$st2, $j2] = api('POST', '/api/mobile/auth/refresh', ['refresh_token' => $refA, 'device_uuid' => $devA]);
    check('Dispositivo revocado: su acceso y su renovación responden 401 DEVICE_REVOKED (la app debe bloquearse y borrar sus datos)',
        $st === 401 && $isErr($j, 'DEVICE_REVOKED') && $st2 === 401 && $isErr($j2, 'DEVICE_REVOKED'), "{$st}/{$st2}");
    [$st, $j] = $login('a', $devA);
    check('Volver a iniciar sesión desde un dispositivo revocado → 403 DEVICE_REVOKED', $st === 403 && $isErr($j, 'DEVICE_REVOKED'), "status {$st}");
    [$st, $j] = api('POST', "/api/mobile/devices/{$devAId}/revoke", [], $accE);
    check('Revocar un dispositivo ya revocado → 409', $st === 409 && $isErr($j, 'DEVICE_ALREADY_REVOKED'), "status {$st}");
    check('Revocación auditada (MOBILE_DEVICE_REVOKE)', (int)$one("SELECT COUNT(*) FROM audit_logs WHERE id > {$maxAudit} AND action = 'MOBILE_DEVICE_REVOKE' AND affected_record_id = ?", [$devAId]) === 1);
    [$st, $j] = $login('a', $devA2 = $uuid());
    $accA = $j['data']['session']['access_token'] ?? '';
    check('El usuario puede entrar desde otro dispositivo (nuevo registro)', $st === 200 && $accA !== '', "status {$st}");

    // ── 7 · Campañas asignadas ──────────────────────────────────────────────────────────────────────────
    $open = (int)$one("SELECT id FROM inventory_campaigns WHERE status = 'OPEN' ORDER BY id LIMIT 1");
    $pdo->exec("INSERT INTO inventory_campaigns (year, title, status, start_date, closed_at) VALUES (2079, 'PRUEBA MOVIL CERRADA', 'CLOSED', '2079-01-01', NOW())");
    $created['campaigns'][] = $closed = (int)$pdo->lastInsertId();
    [$st, $j] = api('GET', '/api/mobile/campaigns', [], $accA);
    check('Sin asignaciones: la campaña ABIERTA no aparece (abierta ≠ asignada)', $st === 200 && ($j['data']['campaigns'] ?? null) === [], "status {$st}");
    [$st, $j] = api('GET', "/api/mobile/campaigns/{$open}/download", [], $accA);
    check('Descargar una campaña no asignada → 403 CAMPAIGN_NOT_ASSIGNED', $st === 403 && $isErr($j, 'CAMPAIGN_NOT_ASSIGNED'), "status {$st}");

    $assign = function (int $campaign, int $user, string $type, ?int $office = null, ?int $location = null) use ($pdo, $uE): int {
        $pdo->prepare('INSERT INTO inventory_campaign_assignments (campaign_id, user_id, scope_type, office_id, location_id, notes, assigned_by) VALUES (?, ?, ?, ?, ?, ?, ?)')
            // 015: el alcance CAMPANA exige una nota con la autorización expresa
            ->execute([$campaign, $user, $type, $office, $location, $type === 'CAMPANA' ? 'Autorización de prueba' : null, $uE]);
        return (int)$pdo->lastInsertId();
    };
    $office = (int)$one("SELECT office_id FROM assets WHERE operational_status IN ('ACTIVO','ARCHIVADO') AND office_id IS NOT NULL GROUP BY office_id ORDER BY COUNT(*) LIMIT 1");
    $aOffice = $assign($open, $uA, 'OFICINA', $office);
    $assign($closed, $uA, 'CAMPANA');
    $universe = "(a.operational_status IN ('ACTIVO','ARCHIVADO') OR v.id IS NOT NULL)";
    $expOffice = (int)$one("SELECT COUNT(*) FROM assets a LEFT JOIN inventory_verifications v ON v.asset_id = a.id AND v.campaign_id = ? WHERE {$universe} AND a.office_id = ?", [$open, $office]);
    [$st, $j] = api('GET', '/api/mobile/campaigns', [], $accA);
    $camps = $j['data']['campaigns'] ?? [];
    check('Con asignación de OFICINA: aparece sólo la campaña abierta asignada (no la cerrada), con su alcance y cantidad', $st === 200 && count($camps) === 1
        && ($camps[0]['id'] ?? 0) === $open && ($camps[0]['assignments'][0]['scope_type'] ?? '') === 'OFICINA' && ($camps[0]['asset_count'] ?? -1) === $expOffice, "status {$st}");
    [$st, $j] = api('GET', "/api/mobile/campaigns/{$closed}/download", [], $accA);
    check('Descargar una campaña asignada pero CERRADA → 409 CAMPAIGN_CLOSED', $st === 409 && $isErr($j, 'CAMPAIGN_CLOSED'), "status {$st}");
    [$st, $j] = api('GET', "/api/mobile/campaigns/999999/download", [], $accA);
    [$st2, $j2] = api('GET', "/api/mobile/campaigns/abc/download", [], $accA);
    check('Campaña inexistente o id no numérico → 404', $st === 404 && $st2 === 404 && $isErr($j, 'CAMPAIGN_NOT_FOUND'), "{$st}/{$st2}");

    [$st, $j, $raw] = api('GET', "/api/mobile/campaigns/{$open}/download", [], $accA);
    $d = $j['data'] ?? [];
    $assets = $d['assets'] ?? [];
    check('Descarga: total = bienes de la oficina asignada dentro del universo de la campaña; todos de esa oficina', $st === 200
        && ($d['pagination']['total'] ?? -1) === $expOffice && $assets && count(array_filter($assets, fn($a) => $a['office_id'] !== $office)) === 0, "status {$st}, total " . ($d['pagination']['total'] ?? '?'));
    $allowed = ['id', 'custom_code', 'type', 'category_id', 'brand', 'model', 'serial_number', 'characteristics', 'office_id', 'location_id',
                'responsible_id', 'asset_status', 'condition_reason_id', 'operational_status', 'entry_date', 'version', 'verification'];
    check('Descarga: cada bien trae sólo campos físicos + versión (sin datos administrativos ni de auditoría)', $assets && array_keys($assets[0]) === $allowed
        && !preg_match('/created_by|qr_code|main_photo|discharge_|archive_|password/', json_encode($assets)));
    $cat = $d['catalogs'] ?? [];
    $activeReasons = (int)$one('SELECT COUNT(*) FROM discharge_reasons WHERE status = 1 AND deleted_at IS NULL');
    check('Página 1: catálogos (5 estados oficiales, motivos de baja ACTIVOS, oficinas, ubicaciones, categorías, responsables sin datos personales)',
        array_column($cat['conditions'] ?? [], 'label') === ['BUEN ESTADO', 'PARA REPARACION', 'MAL ESTADO', 'PARA BAJA', 'REGULAR']
        && array_column($cat['conditions'] ?? [], 'value') === ['Bueno', 'Para Reparación', 'Malo', 'Para Baja', 'Regular']
        && count($cat['discharge_reasons'] ?? []) === $activeReasons && isset($cat['offices'], $cat['locations'], $cat['categories'], $cat['responsibles'])
        && array_keys($cat['responsibles'][0] ?? []) === ['id', 'name', 'office_id']);
    check('Descarga: versión de datos y hora del servidor', strlen($d['data_version'] ?? '') === 32 && isset($d['generated_at']));
    check('Descarga auditada (MOBILE_CAMPAIGN_DOWNLOAD)', (int)$one("SELECT COUNT(*) FROM audit_logs WHERE id > {$maxAudit} AND action = 'MOBILE_CAMPAIGN_DOWNLOAD' AND user_id = ?", [$uA]) >= 1);

    // Paginación consistente
    $per = max(1, (int)ceil($expOffice / 3));
    $ids = [];
    $versions = [];
    $pages = 0;
    for ($p = 1; $p <= 10; $p++) {
        [$st, $j] = api('GET', "/api/mobile/campaigns/{$open}/download?page={$p}&per_page={$per}", [], $accA);
        if ($st !== 200) {
            break;
        }
        $pages = $j['data']['pagination']['pages'];
        $versions[] = $j['data']['data_version'];
        $ids = array_merge($ids, array_column($j['data']['assets'], 'id'));
        check("Página {$p}: catálogos sólo en la primera", ($p === 1) === isset($j['data']['catalogs']));
        if ($p >= $pages) {
            break;
        }
    }
    check('Paginación: todas las páginas suman el total, sin duplicados y con la misma versión', count($ids) === $expOffice && count(array_unique($ids)) === $expOffice
        && count(array_unique($versions)) === 1, count($ids) . " de {$expOffice} en {$pages} páginas");
    [$st, $j] = api('GET', "/api/mobile/campaigns/{$open}/download?per_page=501", [], $accA);
    [$st2] = api('GET', "/api/mobile/campaigns/{$open}/download?page=0", [], $accA);
    [$st3, $j3] = api('GET', "/api/mobile/campaigns/{$open}/download?page=999", [], $accA);
    check('Paginación inválida → 422 (per_page > 500, page 0, página inexistente)', $st === 422 && $isErr($j, 'PAGINATION_INVALID') && $st2 === 422
        && $st3 === 422 && $isErr($j3, 'PAGE_OUT_OF_RANGE'), "{$st}/{$st2}/{$st3}");

    // Bienes fuera del alcance
    $inScope = $assets[0]['id'] ?? 0;
    $outScope = (int)$one("SELECT id FROM assets WHERE operational_status = 'ACTIVO' AND (office_id IS NULL OR office_id <> ?) ORDER BY id LIMIT 1", [$office]);
    [$st, $j] = api('GET', "/api/mobile/campaigns/{$open}/assets/{$inScope}", [], $accA);
    [$st2, $j2] = api('GET', "/api/mobile/campaigns/{$open}/assets/{$outScope}", [], $accA);
    [$st3, $j3] = api('GET', "/api/mobile/campaigns/{$open}/assets/99999999", [], $accA);
    check('Bien dentro del alcance → 200; fuera del alcance e inexistente → la MISMA respuesta 403 ASSET_OUT_OF_SCOPE (no se revela si existe)', $st === 200 && ($j['data']['asset']['id'] ?? 0) === $inScope
        && $st2 === 403 && $isErr($j2, 'ASSET_OUT_OF_SCOPE') && $st3 === 403 && $isErr($j3, 'ASSET_OUT_OF_SCOPE') && $j2 == $j3, "{$st}/{$st2}/{$st3}");

    // LISTA (incluye un bien SIN oficina ni ubicación, sin asignarle una artificial) + UBICACION
    $pdo->prepare("INSERT INTO assets (custom_code, type, entry_date, asset_status, status) VALUES (?, 'BIEN DE PRUEBA SIN OFICINA', CURDATE(), 'Bueno', 1)")->execute([strtoupper($tag) . 'X']);
    $created['asset'] = $noOffice = (int)$pdo->lastInsertId();
    $aList = $assign($open, $uA, 'LISTA');
    $pdo->prepare('INSERT INTO inventory_campaign_assignment_assets (assignment_id, asset_id) VALUES (?, ?), (?, ?)')->execute([$aList, $noOffice, $aList, $outScope]);
    [$st, $j] = api('GET', "/api/mobile/campaigns/{$open}/assets/{$noOffice}", [], $accA);
    [$st2] = api('GET', "/api/mobile/campaigns/{$open}/assets/{$outScope}", [], $accA);
    $la = $j['data']['asset'] ?? [];
    check('LISTA: incluye un bien sin oficina ni ubicación (siguen NULL) y otro de otra oficina', $st === 200
        && array_key_exists('office_id', $la) && $la['office_id'] === null && array_key_exists('location_id', $la) && $la['location_id'] === null
        && $st2 === 200, "{$st}/{$st2}");
    $location = (int)$one("SELECT location_id FROM assets WHERE operational_status = 'ACTIVO' AND location_id IS NOT NULL GROUP BY location_id ORDER BY COUNT(*) LIMIT 1");
    $assign($open, $uA, 'UBICACION', null, $location);
    $expUnion = (int)$one("SELECT COUNT(*) FROM assets a LEFT JOIN inventory_verifications v ON v.asset_id = a.id AND v.campaign_id = ? WHERE {$universe}
        AND (a.office_id = ? OR a.location_id = ? OR a.id IN (?, ?))", [$open, $office, $location, $noOffice, $outScope]);
    [$st, $j] = api('GET', "/api/mobile/campaigns/{$open}/download?per_page=1", [], $accA);
    check('Varias asignaciones: el alcance es la UNIÓN (oficina ∪ ubicación ∪ lista), sin duplicados', $st === 200 && ($j['data']['pagination']['total'] ?? -1) === $expUnion
        && count($j['data']['campaign']['assignments'] ?? []) === 3, "status {$st}, total " . ($j['data']['pagination']['total'] ?? '?') . " / esperado {$expUnion}");
    check('El CHECK de la tabla impide un alcance incoherente (OFICINA sin oficina)', (function () use ($pdo, $open, $uA, $uE) {
        try {
            $pdo->prepare("INSERT INTO inventory_campaign_assignments (campaign_id, user_id, scope_type, assigned_by) VALUES (?, ?, 'OFICINA', ?)")->execute([$open, $uA, $uE]);
            return false;
        } catch (PDOException $e) {
            return true;
        }
    })());

    // Asignación revocada y permiso retirado
    $pdo->exec("UPDATE inventory_campaign_assignments SET status = 'REVOCADA', revoked_at = NOW(), revoked_by = {$uE} WHERE user_id = {$uA}");
    [$st, $j] = api('GET', "/api/mobile/campaigns/{$open}/download", [], $accA);
    check('Asignaciones revocadas → 403 CAMPAIGN_NOT_ASSIGNED', $st === 403 && $isErr($j, 'CAMPAIGN_NOT_ASSIGNED'), "status {$st}");
    $pdo->exec("UPDATE inventory_campaign_assignments SET status = 'ACTIVA', revoked_at = NULL, revoked_by = NULL WHERE id = {$aOffice}");
    $pdo->prepare('UPDATE users SET role_id = ? WHERE id = ?')->execute([$roleNoPerm, $uA]);
    [$st, $j] = api('GET', '/api/mobile/campaigns', [], $accA);
    check('Permiso INVENTORY_VIEW retirado después del login → 403 en cada endpoint de campañas', $st === 403 && $isErr($j, 'FORBIDDEN'), "status {$st}");
    $pdo->prepare('UPDATE users SET role_id = 2 WHERE id = ?')->execute([$uA]);

    // ── 8 · Formato y rutas ─────────────────────────────────────────────────────────────────────────────
    [$st, $j] = api('GET', '/api/mobile/no-existe', [], $accA);
    check('Ruta móvil inexistente → 404 JSON', $st === 404 && ($j['success'] ?? null) === false, "status {$st}");
    [$st, $j] = api('GET', '/api/mobile/auth/login');
    check('Método no permitido en login (GET) → 404 JSON', $st === 404 && ($j['success'] ?? null) === false, "status {$st}");
} finally {
    // Limpieza (orden por FK). La base es aislada, pero se deja como estaba para que la prueba sea repetible.
    $u = implode(',', $created['users'] ?: [0]);
    $steps = [
        "DELETE x FROM inventory_campaign_assignment_assets x JOIN inventory_campaign_assignments s ON s.id = x.assignment_id WHERE s.user_id IN ({$u})",
        "DELETE FROM inventory_campaign_assignments WHERE user_id IN ({$u})",
        "DELETE FROM mobile_api_tokens WHERE user_id IN ({$u})",
        "DELETE FROM mobile_devices WHERE user_id IN ({$u})",
        "DELETE FROM audit_logs WHERE id > {$maxAudit}",
        'DELETE FROM assets WHERE id = ' . (int)$created['asset'],
        'DELETE FROM inventory_campaigns WHERE id IN (' . implode(',', $created['campaigns'] ?: [0]) . ')',
        "DELETE FROM users WHERE id IN ({$u})",
        'DELETE FROM role_permissions WHERE role_id = ' . (int)$created['role'],
        'DELETE FROM roles WHERE id = ' . (int)$created['role'],
    ];
    foreach ($steps as $sql) {
        try {
            $pdo->exec($sql);
        } catch (Throwable $e) {
            check('limpieza: ' . $sql, false, $e->getMessage());
        }
    }
}
check('final: base aislada sin datos de prueba (usuarios, dispositivos, tokens, asignaciones, campañas, bien, auditoría)',
    (int)$one("SELECT COUNT(*) FROM users WHERE username LIKE ?", ["{$tag}%"]) === 0 && (int)$one('SELECT COUNT(*) FROM mobile_devices') === 0
    && (int)$one('SELECT COUNT(*) FROM mobile_api_tokens') === 0 && (int)$one('SELECT COUNT(*) FROM inventory_campaign_assignments') === 0
    && (int)$one('SELECT COALESCE(MAX(id), 0) FROM audit_logs') === $maxAudit);

echo $fails ? "\n{$fails} FALLA(S)\n" : "\nTodas las pruebas de la API móvil OK\n";
exit($fails ? 1 : 0);
