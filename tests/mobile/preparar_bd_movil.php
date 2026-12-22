<?php
/**
 * INVENT Mobile · Prepara la base AISLADA de pruebas de la API móvil: db_patrimonio_mobile_test.
 *   C:\xampp\php\php.exe tests/mobile/preparar_bd_movil.php
 *
 * 1. (Re)crea db_patrimonio_mobile_test a partir de un volcado de db_patrimonio_test (nunca de la base real).
 * 2. Aplica la migración 014 (tablas móviles), comprueba que una segunda ejecución se niega y prueba su rollback.
 * Sólo opera sobre el nombre fijo db_patrimonio_mobile_test: no toca db_patrimonio ni db_patrimonio_test.
 */
const SOURCE_DB = 'db_patrimonio_test';
require_once __DIR__ . '/mobile_db.php';   // db_patrimonio_mobile_test o INVENT_MOBILE_TEST_DB

$root = dirname(__DIR__, 2);
$bin = 'C:/xampp/mysql/bin';
require_once $root . '/app/Core/Env.php';
\App\Core\Env::load($root . '/.env');
$user = getenv('DB_USER') ?: 'root';
$pass = getenv('DB_PASS') !== false ? (string)getenv('DB_PASS') : '';
$host = getenv('DB_HOST') ?: 'localhost';
$auth = ['-h' . $host, '-u' . $user];
if ($pass !== '') {
    $auth[] = '-p' . $pass;
}

function run(array $cmd, ?string $stdinFile = null, ?string $stdoutFile = null): array
{
    $spec = [1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
    if ($stdinFile !== null) {
        $spec[0] = ['file', $stdinFile, 'r'];
    }
    if ($stdoutFile !== null) {
        $spec[1] = ['file', $stdoutFile, 'w'];
    }
    $p = proc_open($cmd, $spec, $pipes);
    $out = $stdoutFile === null ? stream_get_contents($pipes[1]) : '';
    $err = stream_get_contents($pipes[2]);
    return [proc_close($p), trim((string)$out), trim((string)$err)];
}
function step(string $label, bool $ok, string $detail = ''): void
{
    printf("%-6s %s%s\n", $ok ? 'OK' : 'FALLA', $label, $detail !== '' ? " — {$detail}" : '');
    if (!$ok) {
        exit(1);
    }
}

$pdo = new PDO("mysql:host={$host};charset=utf8mb4", $user, $pass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
step('origen ' . SOURCE_DB . ' disponible', (int)$pdo->query("SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = '" . SOURCE_DB . "'")->fetchColumn() === 1);

$dump = sys_get_temp_dir() . '/invent_mobile_src_' . getmypid() . '.sql';
[$code, , $err] = run(array_merge([$bin . '/mysqldump.exe'], $auth, ['--single-transaction', '--routines', '--triggers', SOURCE_DB]), null, $dump);
step('volcado de ' . SOURCE_DB, $code === 0 && filesize($dump) > 1000, $err);

$pdo->exec('DROP DATABASE IF EXISTS `' . MOBILE_DB . '`');   // sólo la base aislada de pruebas móviles
$pdo->exec('CREATE DATABASE `' . MOBILE_DB . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
[$code, , $err] = run(array_merge([$bin . '/mysql.exe'], $auth, [MOBILE_DB]), $dump);
@unlink($dump);
step(MOBILE_DB . ' creada desde ' . SOURCE_DB, $code === 0, $err);

$mig = $root . '/database/migrations/014_movil_dispositivos_tokens_asignaciones.sql';
$rb = $root . '/database/migrations/014_movil_dispositivos_tokens_asignaciones_rollback.sql';
$tables = fn() => (int)$pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = '" . MOBILE_DB . "' AND TABLE_NAME IN ('mobile_devices','mobile_api_tokens','inventory_campaign_assignments','inventory_campaign_assignment_assets')")->fetchColumn();

[$code, , $err] = run(array_merge([$bin . '/mysql.exe'], $auth, [MOBILE_DB]), $mig);
step('migración 014 aplicada', $code === 0 && $tables() === 4, $err);
[$code, , $err] = run(array_merge([$bin . '/mysql.exe'], $auth, [MOBILE_DB]), $mig);
step('segunda ejecución de la 014 se niega («ya aplicada»)', $code !== 0 && str_contains($err, 'ya aplicada'), $err);
[$code, , $err] = run(array_merge([$bin . '/mysql.exe'], $auth, [MOBILE_DB]), $rb);
step('rollback 014 (tablas vacías)', $code === 0 && $tables() === 0, $err);
[$code, , $err] = run(array_merge([$bin . '/mysql.exe'], $auth, [MOBILE_DB]), $mig);
step('014 aplicada de nuevo', $code === 0 && $tables() === 4, $err);

// Fase 3 · 015: ajustes de asignaciones y tablas de sincronización (requiere la 014)
$mig15 = $root . '/database/migrations/015_movil_sincronizacion.sql';
$rb15 = $root . '/database/migrations/015_movil_sincronizacion_rollback.sql';
$t15 = fn() => (int)$pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = '" . MOBILE_DB . "' AND TABLE_NAME IN ('mobile_sync_operations','mobile_sync_photos')")->fetchColumn()
    + (int)$pdo->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = '" . MOBILE_DB . "' AND TABLE_NAME = 'inventory_campaign_assignments' AND COLUMN_NAME IN ('updated_by','updated_at','revoke_reason')")->fetchColumn();
[$code, , $err] = run(array_merge([$bin . '/mysql.exe'], $auth, [MOBILE_DB]), $mig15);
step('migración 015 aplicada (2 tablas + 3 columnas)', $code === 0 && $t15() === 5, $err);
[$code, , $err] = run(array_merge([$bin . '/mysql.exe'], $auth, [MOBILE_DB]), $mig15);
step('segunda ejecución de la 015 se niega («ya aplicada»)', $code !== 0 && str_contains($err, 'ya aplicada'), $err);
[$code, , $err] = run(array_merge([$bin . '/mysql.exe'], $auth, [MOBILE_DB]), $rb15);
step('rollback 015 (sin operaciones)', $code === 0 && $t15() === 0, $err);
[$code, , $err] = run(array_merge([$bin . '/mysql.exe'], $auth, [MOBILE_DB]), $mig15);
step('015 aplicada de nuevo', $code === 0 && $t15() === 5, $err);
$pdo->exec('USE `' . MOBILE_DB . '`');
$camp = (int)$pdo->query("SELECT id FROM inventory_campaigns ORDER BY id LIMIT 1")->fetchColumn();
$u = (int)$pdo->query("SELECT id FROM users ORDER BY id LIMIT 1")->fetchColumn();
try {
    $pdo->exec("INSERT INTO inventory_campaign_assignments (campaign_id, user_id, scope_type, notes, assigned_by) VALUES ({$camp}, {$u}, 'OFICINA', 'x', {$u})");
    step('Disparador: una asignación dinámica (no LISTA) se rechaza sin mantenimiento autorizado', false);
} catch (PDOException $e) {
    step('Disparador: una asignación dinámica (no LISTA) se rechaza sin mantenimiento autorizado', str_contains($e->getMessage(), 'solo se crean por lista'), $e->getMessage());
}
$pdo->exec("SET @asignaciones_mantenimiento = 'AUTORIZADO'");
try {
    $pdo->exec("INSERT INTO inventory_campaign_assignments (campaign_id, user_id, scope_type, assigned_by) VALUES ({$camp}, {$u}, 'CAMPANA', {$u})");
    $pdo->exec('DELETE FROM inventory_campaign_assignments WHERE id = ' . (int)$pdo->lastInsertId());
    step('CHECK: CAMPANA sin nota de autorización se rechaza (aun con mantenimiento)', false);
} catch (PDOException $e) {
    step('CHECK: CAMPANA sin nota de autorización se rechaza (aun con mantenimiento)', str_contains($e->getMessage(), 'chk_assign_campana_autorizada'), $e->getMessage());
}
$pdo->exec('SET @asignaciones_mantenimiento = NULL');

echo "\nBase aislada lista: " . MOBILE_DB . "\n";
