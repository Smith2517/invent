<?php
/**
 * INVENT Mobile · Pruebas de las migraciones 014 y 015 (aplicación, salvaguardas, fallo PARCIAL y recuperación).
 * SOLO contra una base aislada propia (por defecto db_patrimonio_migracion_test; INVENT_MOBILE_TEST_DB para otra), que
 * se reconstruye con preparar_bd_movil.php al empezar. Nunca toca db_patrimonio ni la base del teléfono.
 *   set INVENT_MOBILE_TEST_DB=db_patrimonio_migracion_test
 *   C:\xampp\php\php.exe tests/mobile/migracion_015_test.php
 * El fallo parcial se provoca con un nombre de restricción ocupado (en InnoDB los nombres de FK son únicos por base):
 * la migración avanza hasta la tabla que lo usa y se detiene ahí, como ocurriría con un error real a mitad de camino.
 */
if (!getenv('INVENT_MOBILE_TEST_DB')) {
    putenv('INVENT_MOBILE_TEST_DB=db_patrimonio_migracion_test');
}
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
    printf("%-6s %s%s\n", $ok ? 'OK' : 'FALLA', $label, $detail !== '' ? ' — ' . mb_substr($detail, 0, 220) : '');
}
/** Ejecuta un archivo SQL con el cliente mysql (como en producción). @return array{0:int,1:string} código y error */
function sqlFile(string $file): array
{
    global $auth;
    $p = proc_open(array_merge(['C:/xampp/mysql/bin/mysql.exe'], $auth, [MOBILE_DB]), [0 => ['file', $file, 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    stream_get_contents($pipes[1]);
    $err = trim((string)stream_get_contents($pipes[2]));
    return [proc_close($p), $err];
}

exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/preparar_bd_movil.php') . ' 2>&1', $out, $code);
check('base aislada ' . MOBILE_DB . ' preparada (014 y 015 aplicadas, segunda ejecución y rollback probados por el preparador)', $code === 0, implode(' | ', array_slice($out, -3)));
$pdo = new PDO("mysql:host={$host};dbname=" . MOBILE_DB . ';charset=utf8mb4', $user, $pass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
if ($pdo->query('SELECT DATABASE()')->fetchColumn() !== MOBILE_DB) {
    exit("ABORTADO: no es la base aislada\n");
}
$one = fn(string $sql) => $pdo->query($sql)->fetchColumn();
$t014 = fn() => (int)$one("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('mobile_devices','mobile_api_tokens','inventory_campaign_assignments','inventory_campaign_assignment_assets')");
$o015 = fn() => (int)$one("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('mobile_sync_operations','mobile_sync_photos')")
    + (int)$one("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND ((TABLE_NAME = 'inventory_campaign_assignments' AND COLUMN_NAME IN ('updated_by','updated_at','revoke_reason')) OR (TABLE_NAME = 'inventory_campaign_assignment_assets' AND COLUMN_NAME = 'active_campaign_id'))")
    + (int)$one("SELECT COUNT(*) FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = DATABASE() AND TRIGGER_NAME LIKE 'trg\\_assign\\_%'");
$baseRows = fn() => $one('SELECT CONCAT((SELECT COUNT(*) FROM assets), "/", (SELECT COUNT(*) FROM users), "/", (SELECT COUNT(*) FROM inventory_campaigns), "/", (SELECT COUNT(*) FROM inventory_verifications), "/", (SELECT COUNT(*) FROM audit_logs))');

try {
    // ── 1 · Estado tras aplicar ─────────────────────────────────────────────────────────────────────────────
    check('015 completa: 2 tablas + 4 columnas + 5 disparadores', $o015() === 11, (string)$o015());
    check('015: índice único de exclusividad, FK compuesta y SIN FK en mobile_sync_operations.verification_id (sólo índice)',
        (int)$one("SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND INDEX_NAME = 'uq_assign_asset_active' AND NON_UNIQUE = 0") === 2
        && (int)$one("SELECT COUNT(*) FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND CONSTRAINT_NAME = 'fk_assign_asset_campaign'") === 1
        && (int)$one("SELECT COUNT(*) FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND CONSTRAINT_NAME = 'fk_mobile_sync_verification'") === 0
        && (int)$one("SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'mobile_sync_operations' AND INDEX_NAME = 'idx_mobile_sync_verification'") === 1);
    $rowsBefore = $baseRows();

    // ── 2 · Salvaguardas del rollback de la 015: no pierde datos ─────────────────────────────────────────────
    $pdo->exec("INSERT INTO mobile_devices (device_uuid, user_id) VALUES (UUID(), 1)");
    $dev = (int)$pdo->lastInsertId();
    $asset = (int)$one("SELECT MIN(id) FROM assets");
    $camp = (int)$one('SELECT MIN(id) FROM inventory_campaigns');
    $pdo->exec("INSERT INTO mobile_sync_operations (op_uuid, user_id, device_id, campaign_id, asset_id, payload_hash, status, http_code, error_code, result_json)
                VALUES (UUID(), 1, {$dev}, {$camp}, {$asset}, REPEAT('a', 64), 'RECHAZADA', 403, 'X', '{}')");
    [$c, $err] = sqlFile($mig('015_movil_sincronizacion_rollback.sql'));
    check('Rollback 015 con operaciones sincronizadas → se niega y no cambia nada', $c !== 0 && str_contains($err, 'hay operaciones sincronizadas') && $o015() === 11, $err);
    $pdo->exec('DELETE FROM mobile_sync_operations');
    $pdo->exec("INSERT INTO inventory_campaign_assignments (campaign_id, user_id, scope_type, assigned_by) VALUES ({$camp}, 1, 'LISTA', 1)");
    $sid = (int)$pdo->lastInsertId();
    $pdo->exec("UPDATE inventory_campaign_assignments SET status = 'REVOCADA', revoked_at = NOW(), revoked_by = 1, revoke_reason = 'motivo' WHERE id = {$sid}");
    [$c, $err] = sqlFile($mig('015_movil_sincronizacion_rollback.sql'));
    check('Rollback 015 con una asignación revocada con motivo → se niega (se perdería el motivo)', $c !== 0 && str_contains($err, 'revocadas con motivo') && $o015() === 11, $err);
    $pdo->exec("DELETE FROM inventory_campaign_assignments WHERE id = {$sid}");
    $pdo->exec("DELETE FROM mobile_devices WHERE id = {$dev}");

    // ── 3 · Fallo PARCIAL de la 015 y recuperación ───────────────────────────────────────────────────────────
    [$c, $err] = sqlFile($mig('015_movil_sincronizacion_rollback.sql'));
    check('Rollback 015 (sin datos) → sin objetos de la 015; la 014 intacta', $c === 0 && $o015() === 0 && $t014() === 4, $err);
    $pdo->exec('CREATE TABLE zz_bloqueo_prueba (id BIGINT(20) UNSIGNED NOT NULL, op BIGINT(20) UNSIGNED NOT NULL, PRIMARY KEY (id), KEY k (op),
                CONSTRAINT fk_mobile_sync_photo_op FOREIGN KEY (op) REFERENCES zz_bloqueo_prueba (id)) ENGINE=InnoDB');
    [$c, $err] = sqlFile($mig('015_movil_sincronizacion.sql'));
    $partial = $o015();
    check('Fallo a mitad de la 015 (nombre de FK ocupado al crear la última tabla): error y estado PARCIAL (columnas, disparadores y una tabla sí; la otra no)',
        $c !== 0 && $partial > 0 && $partial < 11 && (int)$one("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'mobile_sync_photos'") === 0,
        "objetos={$partial}; {$err}");
    [$c, $err] = sqlFile($mig('015_movil_sincronizacion.sql'));
    check('Segunda ejecución sobre el estado parcial → se NIEGA con un mensaje claro (no intenta «completar» a ciegas)', $c !== 0 && str_contains($err, 'aplicada EN PARTE') && $o015() === $partial, $err);
    [$c, $err] = sqlFile($mig('015_movil_sincronizacion_rollback.sql'));
    check('Recuperación: el rollback de la 015 limpia el estado parcial (0 objetos de la 015) sin tocar la 014', $c === 0 && $o015() === 0 && $t014() === 4, $err);
    $pdo->exec('DROP TABLE zz_bloqueo_prueba');
    [$c, $err] = sqlFile($mig('015_movil_sincronizacion.sql'));
    check('Tras quitar la causa, la 015 se aplica completa', $c === 0 && $o015() === 11, $err);

    // ── 4 · Fallo PARCIAL de la 014 y recuperación (procedimiento manual documentado) ───────────────────────
    [$c] = sqlFile($mig('015_movil_sincronizacion_rollback.sql'));
    [$c2, $err] = sqlFile($mig('014_movil_dispositivos_tokens_asignaciones_rollback.sql'));
    check('Rollback 015 y 014 (sin datos) → sin tablas móviles', $c === 0 && $c2 === 0 && $t014() === 0 && $o015() === 0, $err);
    $pdo->exec('CREATE TABLE zz_bloqueo_prueba (id INT UNSIGNED NOT NULL, a INT UNSIGNED NOT NULL, PRIMARY KEY (id), KEY k (a),
                CONSTRAINT fk_assign_asset_asset FOREIGN KEY (a) REFERENCES zz_bloqueo_prueba (id)) ENGINE=InnoDB');
    [$c, $err] = sqlFile($mig('014_movil_dispositivos_tokens_asignaciones.sql'));
    check('Fallo a mitad de la 014 (FK ocupada en la 4.ª tabla): 3 tablas creadas, la 4.ª no', $c !== 0 && $t014() === 3, $err);
    [$c, $err] = sqlFile($mig('014_movil_dispositivos_tokens_asignaciones.sql'));
    check('Segunda ejecución de la 014 sobre el estado parcial → se niega («ya existen»): NO se recupera sola', $c !== 0 && str_contains($err, 'ya existen') && $t014() === 3, $err);
    [$c, $err] = sqlFile($mig('014_movil_dispositivos_tokens_asignaciones_rollback.sql'));
    check('El rollback de la 014 NO sirve para el estado parcial (consulta una tabla que no existe): hay que recuperar a mano', $c !== 0 && $t014() === 3, $err);
    // Procedimiento manual documentado: borrar SOLO las tablas móviles creadas (vacías), hijas antes que padres
    foreach (['inventory_campaign_assignment_assets', 'inventory_campaign_assignments', 'mobile_api_tokens', 'mobile_devices'] as $t) {
        $pdo->exec("DROP TABLE IF EXISTS `{$t}`");
    }
    $pdo->exec('DROP TABLE zz_bloqueo_prueba');
    check('Recuperación manual de la 014 (DROP TABLE IF EXISTS de las 4 tablas vacías) → estado limpio', $t014() === 0);
    [$c, $err] = sqlFile($mig('014_movil_dispositivos_tokens_asignaciones.sql'));
    [$c2, $err2] = sqlFile($mig('015_movil_sincronizacion.sql'));
    check('Tras la recuperación, 014 y 015 se aplican completas', $c === 0 && $c2 === 0 && $t014() === 4 && $o015() === 11, $err . $err2);
    check('Ningún paso alteró datos existentes (bienes, usuarios, campañas, verificaciones, auditoría)', $baseRows() === $rowsBefore, $baseRows() . ' vs ' . $rowsBefore);
} finally {
    try {
        $pdo->exec('DROP TABLE IF EXISTS zz_bloqueo_prueba');
    } catch (Throwable $e) {
    }
}
echo $fails ? "\n{$fails} FALLA(S)\n" : "\nTodas las pruebas de las migraciones 014/015 OK\n";
exit($fails ? 1 : 0);
