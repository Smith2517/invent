<?php
/**
 * INVENT Mobile · Disponibilidad de la API según el estado del esquema 014/015 (B-1, B-3 y M-1 de la validación
 * del 2026-10-14). SOLO contra una base aislada propia, que se reconstruye con preparar_bd_movil.php al empezar
 * (copia de db_patrimonio_test + 014 + 015). Nunca toca db_patrimonio ni la base del teléfono.
 *   set INVENT_MOBILE_TEST_DB=db_patrimonio_disponibilidad_test
 *   C:\xampp\php\php.exe tests/mobile/disponibilidad_test.php
 *
 * Escenarios: instalación completa · falta un disparador · falta un índice único · sobra la FK prohibida ·
 * sólo la 014 · 015 a medias · ninguna migración · de nuevo completa. En cada uno, sin autenticación válida:
 *   L  POST /api/mobile/auth/login {}            (prueba determinista: no consulta usuarios ni escribe)
 *   B  GET  /api/mobile/campaigns con token falso
 *   N  GET  /api/mobile/campaigns sin token
 *   W  GET  /api/inventario/asignaciones/resumen  (panel web de asignaciones, sesión de administrador)
 */
require_once __DIR__ . '/mobile_db.php';
if (MOBILE_DB === 'db_patrimonio_mobile_test') {
    exit("ABORTADO: esta prueba reconstruye la base; no se ejecuta sobre la del teléfono (db_patrimonio_mobile_test)\n");
}
$root = dirname(__DIR__, 2);
require_once $root . '/app/Core/Env.php';
\App\Core\Env::load($root . '/.env');
$user = getenv('DB_USER') ?: 'root';
$pass = getenv('DB_PASS') !== false ? (string)getenv('DB_PASS') : '';
$host = getenv('DB_HOST') ?: 'localhost';
$auth = ['-h' . $host, '-u' . $user];
if ($pass !== '') {
    $auth[] = '-p' . $pass;
}
$mig = fn(string $n) => $root . '/database/migrations/' . $n;

$fails = 0;
function check(string $label, bool $ok, string $detail = ''): void
{
    global $fails;
    $ok || $fails++;
    printf("%-6s %s%s\n", $ok ? 'OK' : 'FALLA', $label, $detail !== '' ? ' — ' . mb_substr($detail, 0, 240) : '');
}
/** Ejecuta un archivo SQL con el cliente mysql (como en producción). @return array{0:int,1:string} */
function sqlFile(string $file): array
{
    global $auth;
    $p = proc_open(array_merge(['C:/xampp/mysql/bin/mysql.exe'], $auth, [MOBILE_DB]), [0 => ['file', $file, 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    stream_get_contents($pipes[1]);
    $err = trim((string)stream_get_contents($pipes[2]));
    return [proc_close($p), $err];
}
/** API móvil en un proceso aislado. @return array{0:?int,1:?array,2:string} status, json, stderr (log de PHP) */
function api(string $method, string $uri, ?string $token = null): array
{
    $token !== null ? putenv("MOBILE_AUTH=Bearer {$token}") : putenv('MOBILE_AUTH');
    $p = proc_open([PHP_BINARY, __DIR__ . '/mobile_runner.php', $method, $uri, '{}'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    $out = stream_get_contents($pipes[1]);
    $err = (string)stream_get_contents($pipes[2]);
    proc_close($p);
    putenv('MOBILE_AUTH');
    $meta = json_decode(substr($out, (int)strrpos($out, '@@MOBILE@@') + 10), true) ?: [];
    return [$meta['status'] ?? null, json_decode(base64_decode($meta['output'] ?? ''), true), $err];
}
/** Panel web de asignaciones (smoke_runner, administrador) sobre la misma base aislada. @return ?int status */
function web(string $uri): ?int
{
    putenv('SMOKE_DB_NAME=' . MOBILE_DB);
    $p = proc_open([PHP_BINARY, dirname(__DIR__) . '/smoke_runner.php', 'GET', $uri, '{}', '1'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    $out = stream_get_contents($pipes[1]);
    stream_get_contents($pipes[2]);
    proc_close($p);
    putenv('SMOKE_DB_NAME');
    $meta = json_decode(substr($out, (int)strrpos($out, '@@SMOKE@@') + 9), true) ?: [];
    return $meta['status'] ?? null;
}

exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/preparar_bd_movil.php') . ' 2>&1', $out, $code);
check('base aislada ' . MOBILE_DB . ' preparada (copia de db_patrimonio_test + 014 + 015)', $code === 0, implode(' | ', array_slice($out, -2)));
if ($code !== 0) {
    exit(1);
}
$pdo = new PDO("mysql:host={$host};dbname=" . MOBILE_DB . ';charset=utf8mb4', $user, $pass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
if ($pdo->query('SELECT DATABASE()')->fetchColumn() !== MOBILE_DB) {
    exit("ABORTADO: no es la base aislada\n");
}
$one = fn(string $sql) => $pdo->query($sql)->fetchColumn();
$campaign = (int)$one('SELECT MIN(id) FROM inventory_campaigns');
$writes = fn() => $one('SELECT CONCAT(COALESCE(MAX(id), 0), "/", COUNT(*)) FROM audit_logs') . '/' . $one('SELECT COUNT(*) FROM users WHERE last_login IS NOT NULL');
$mobileRows = function () use ($one): string {
    $n = [];
    foreach (['mobile_devices', 'mobile_api_tokens', 'mobile_sync_operations'] as $t) {
        $n[] = (int)$one("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '{$t}'")
            ? (int)$one("SELECT COUNT(*) FROM `{$t}`") : '-';
    }
    return implode('/', $n);
};
// Nombres de objetos internos (en minúsculas, como en el esquema) en el MENSAJE: el error_code MOBILE_API_* es público
$internal = '/mobile_|inventory_|trg_|uq_|fk_|chk_|information_schema|SQLSTATE|T:|K:|G:/';
$messages = fn(array ...$js) => implode(' | ', array_map(fn($j) => (string)($j['message'] ?? ''), $js));

/**
 * Comprueba las cuatro respuestas para el estado esperado. $detail: nombre de objeto que debe figurar en el LOG (nunca en la respuesta).
 */
function scenario(string $name, string $state, ?string $detail = null): void
{
    global $campaign, $internal, $writes, $mobileRows, $messages;
    $before = $writes() . ' ' . $mobileRows();
    [$sl, $jl, $errL] = api('POST', '/api/mobile/auth/login');
    [$sb, $jb] = api('GET', '/api/mobile/campaigns', 'inv_at_' . str_repeat('0', 40));
    [$sn, $jn] = api('GET', '/api/mobile/campaigns');
    $sw = web("/api/inventario/asignaciones/resumen?campaign_id={$campaign}");
    $code = fn(?array $j) => (string)($j['error_code'] ?? '');
    $got = "L {$sl} {$code($jl)} · B {$sb} {$code($jb)} · N {$sn} {$code($jn)} · W {$sw}";
    switch ($state) {
        case 'READY':
            check("{$name}: lista → login {} 422 DEVICE_UUID_INVALID · token falso 401 TOKEN_INVALID · sin token 401 · web 200",
                $sl === 422 && $code($jl) === 'DEVICE_UUID_INVALID' && $sb === 401 && $code($jb) === 'TOKEN_INVALID'
                && $sn === 401 && $code($jn) === 'TOKEN_MISSING' && $sw === 200, $got);
            break;
        case 'INCOMPLETE':
            check("{$name}: incompleta → login {} y token falso 503 MOBILE_API_INCOMPLETE · sin token 401 · web 503",
                $sl === 503 && $code($jl) === 'MOBILE_API_INCOMPLETE' && $sb === 503 && $code($jb) === 'MOBILE_API_INCOMPLETE'
                && $sn === 401 && $code($jn) === 'TOKEN_MISSING' && $sw === 503, $got);
            check("{$name}: la respuesta no nombra objetos internos; el detalle va al log del servidor" . ($detail ? " ({$detail})" : ''),
                !preg_match($internal, $messages($jl, $jb)) && str_contains($errL, 'INCOMPLETO')
                && ($detail === null || str_contains($errL, $detail)), trim($errL) === '' ? 'log vacío' : '');
            break;
        case 'NOT_INSTALLED':
            check("{$name}: no instalada → login {} y token falso 503 MOBILE_API_UNAVAILABLE · sin token 401 · web 503",
                $sl === 503 && $code($jl) === 'MOBILE_API_UNAVAILABLE' && $sb === 503 && $code($jb) === 'MOBILE_API_UNAVAILABLE'
                && $sn === 401 && $code($jn) === 'TOKEN_MISSING' && $sw === 503, $got);
            check("{$name}: sin detalle interno en la respuesta ni aviso de instalación incompleta en el log",
                !preg_match($internal, $messages($jl, $jb)) && !str_contains($errL, 'INCOMPLETO'));
            break;
    }
    check("{$name}: ninguna de las peticiones escribió (auditoría, último acceso, dispositivos, tokens, operaciones)",
        $writes() . ' ' . $mobileRows() === $before, $before);
}

$blocker = false;
try {
    scenario('1 · 014 + 015 completas', 'READY');

    // 2 · Falta un disparador (tablas, columnas e índices presentes): antes se consideraba disponible
    $trg = $pdo->query('SHOW CREATE TRIGGER trg_assign_bu')->fetch(PDO::FETCH_ASSOC)['SQL Original Statement'];
    $pdo->exec('DROP TRIGGER trg_assign_bu');
    scenario('2 · Falta el disparador trg_assign_bu', 'INCOMPLETE', 'G:trg_assign_bu');
    $pdo->exec($trg);
    scenario('2b · Disparador restaurado', 'READY');

    // 3 · Falta un índice único (la idempotencia por op_uuid depende de él)
    $pdo->exec('ALTER TABLE mobile_sync_operations DROP INDEX uq_mobile_sync_op');
    scenario('3 · Falta el índice único uq_mobile_sync_op', 'INCOMPLETE', 'K:UNIQUE:uq_mobile_sync_op');
    $pdo->exec('ALTER TABLE mobile_sync_operations ADD UNIQUE KEY uq_mobile_sync_op (op_uuid)');

    // 4 · Sobra la FK de la versión anterior de la 015 (impedía anular verificaciones desde la web)
    $pdo->exec('ALTER TABLE mobile_sync_operations ADD CONSTRAINT fk_mobile_sync_verification FOREIGN KEY (verification_id) REFERENCES inventory_verifications (id)');
    scenario('4 · Existe la FK prohibida fk_mobile_sync_verification', 'INCOMPLETE', 'fk_mobile_sync_verification');
    $pdo->exec('ALTER TABLE mobile_sync_operations DROP FOREIGN KEY fk_mobile_sync_verification');
    scenario('4b · Índice y FK corregidos', 'READY');

    // 5 · Sólo la 014
    [$c, $e] = sqlFile($mig('015_movil_sincronizacion_rollback.sql'));
    check('rollback de la 015 (sin datos)', $c === 0, $e);
    scenario('5 · Sólo la 014', 'INCOMPLETE', 'T:mobile_sync_operations');

    // 6 · 015 a medias: nombre de FK ocupado al crear su última tabla (como en migracion_015_test.php)
    $pdo->exec('CREATE TABLE zz_bloqueo_prueba (id BIGINT(20) UNSIGNED NOT NULL, op BIGINT(20) UNSIGNED NOT NULL, PRIMARY KEY (id), KEY k (op),
                CONSTRAINT fk_mobile_sync_photo_op FOREIGN KEY (op) REFERENCES zz_bloqueo_prueba (id)) ENGINE=InnoDB');
    $blocker = true;
    [$c, $e] = sqlFile($mig('015_movil_sincronizacion.sql'));
    $parcial = (int)$one("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'mobile_sync_operations'")
        && !(int)$one("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'mobile_sync_photos'");
    check('015 falla a mitad de camino (queda PARCIAL)', $c !== 0 && $parcial, $e);
    scenario('6 · 015 a medias', 'INCOMPLETE', 'T:mobile_sync_photos');
    [$c, $e] = sqlFile($mig('015_movil_sincronizacion_rollback.sql'));
    check('rollback de la 015 sobre el estado parcial', $c === 0, $e);
    $pdo->exec('DROP TABLE zz_bloqueo_prueba');
    $blocker = false;

    // 7 · Ninguna migración móvil (estado actual de db_patrimonio)
    [$c, $e] = sqlFile($mig('014_movil_dispositivos_tokens_asignaciones_rollback.sql'));
    check('rollback de la 014 (sin datos)', $c === 0, $e);
    scenario('7 · Sin 014 ni 015', 'NOT_INSTALLED');

    // 8 · Se aplican de nuevo, completas
    [$c1, $e1] = sqlFile($mig('014_movil_dispositivos_tokens_asignaciones.sql'));
    [$c2, $e2] = sqlFile($mig('015_movil_sincronizacion.sql'));
    check('014 y 015 aplicadas de nuevo', $c1 === 0 && $c2 === 0, $e1 . $e2);
    scenario('8 · 014 + 015 completas otra vez', 'READY');
} finally {
    if ($blocker) {
        $pdo->exec('DROP TABLE IF EXISTS zz_bloqueo_prueba');
    }
}

echo $fails === 0 ? "\nTodas las pruebas de disponibilidad de la API móvil OK\n" : "\n{$fails} FALLA(S)\n";
exit($fails === 0 ? 0 : 1);
