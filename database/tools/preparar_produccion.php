<?php
/**
 * INVENT · Preparación de la base de PRODUCCIÓN (2026-10-14): respaldo esencial, verificación por restauración,
 * construcción reproducible desde cero con las migraciones 014 y 015, depuración de datos de prueba y exportación.
 *
 *   php database/tools/preparar_produccion.php respaldo  <carpeta>
 *       Lee db_patrimonio (SOLO LECTURA, --single-transaction) y genera, con fecha y hora en el nombre:
 *         db_patrimonio_completo_<ts>.sql            volcado completo (estrategia de recuperación)
 *         db_patrimonio_esencial_<ts>_estructura.sql estructura actual: tablas, claves, índices, restricciones, disparadores
 *         db_patrimonio_esencial_<ts>_datos.sql      datos esenciales: bienes, maestros relacionados, usuarios referenciados,
 *                                                    roles/permisos y la auditoría de conciliación AVALON (Fase 9)
 *       y un .sha256 por archivo.
 *   php database/tools/preparar_produccion.php verificar <estructura.sql> <datos.sql> <db_prueba>
 *       Restaura el respaldo en una base AISLADA (db_patrimonio_<x>_test) y lo compara con db_patrimonio: cantidades,
 *       CHECKSUM de cada tabla, huella de cada bien (todas sus columnas), claves foráneas sin huérfanos y disparadores.
 *   php database/tools/preparar_produccion.php preparar  <estructura.sql> <datos.sql> <db_destino> [--reemplazar]
 *       Construye la base de producción DESDE CERO: estructura + datos esenciales → migración 014 → migración 015 →
 *       depuración (bienes y maestros de prueba, usuarios distintos del administrador) → validación completa.
 *       Nunca acepta db_patrimonio como destino. Si el destino existe, sólo lo reemplaza con --reemplazar.
 *   php database/tools/preparar_produccion.php exportar  <db_origen> <carpeta>
 *       Genera invent_produccion_<ts>_estructura.sql e invent_produccion_<ts>_datos.sql (sin DEFINER) y sus .sha256.
 *
 * Decisiones del responsable (2026-10-14): se retiran los 7 bienes de PRUEBA dados de baja (PAT-0001…PAT-0004,
 * 423423, 740899500023, «ejemplo»; quedan los 713 importados), los maestros de demostración que sólo usaban ellos
 * (ubicaciones 1 y 2, responsables 1–3 ya borrados lógicamente) y todos los usuarios salvo el administrador. La
 * auditoría conserva sólo la conciliación AVALON. Los movimientos (10, todos de esos bienes de prueba) no se copian.
 * Nada de esto se hace en db_patrimonio: sólo en la base de destino.
 *
 * Corrección (2026-10-15): se conservan las CAMPAÑAS reales y lo que depende de ellas. En la primera versión
 * inventory_campaigns no estaba en el respaldo esencial (el recuento inicial con information_schema.TABLE_ROWS, que es
 * aproximado, indicaba 0) y la campaña «Inventario Físico Anual 2026» (id 1, del 01/10/2026) no llegó a producción.
 * Ahora el respaldo incluye inventory_campaigns, inventory_verifications e inventory_verification_history; cada campaña
 * debe estar clasificada como conservada (CAMPANAS_CONSERVADAS) o no cargada (CAMPANAS_PRUEBA: de prueba o retirada de la
 * carga inicial; desde el 2026-10-15 la producción inicia sin campañas): si aparece una sin
 * clasificar, o una de prueba con datos dependientes, el script se DETIENE en lugar de omitir registros en silencio.
 */
date_default_timezone_set('America/Lima');   // nombres de archivo con la hora local
const ORIGEN = 'db_patrimonio';
const BIN = 'C:/xampp/mysql/bin';
const TABLAS_ESENCIALES = ['roles', 'permissions', 'role_permissions', 'users', 'offices', 'locations', 'responsibles',
    'asset_categories', 'discharge_reasons', 'assets', 'asset_photos',
    'inventory_campaigns', 'inventory_verifications', 'inventory_verification_history'];
// Campañas (id => título esperado). Conservadas: campañas reales. De prueba: se retiran (sólo si nada depende de ellas).
// Decisión del responsable (2026-10-15, despliegue en Hostinger): la producción INICIA SIN CAMPAÑAS. La campaña real
// «Inventario Físico Anual 2026» se retira de la carga inicial (se creará en producción); queda en los respaldos.
const CAMPANAS_CONSERVADAS = [];
// Campañas que NO se cargan (id => título esperado): de prueba o retiradas de la carga inicial. Sólo si nada depende de ellas.
const CAMPANAS_PRUEBA = [1 => 'Inventario Físico Anual 2026'];
const AUDITORIA_CONSERVADA = "action = 'CONCILIACION_AVALON_FASE9'";
// Bienes de PRUEBA (id => código esperado): si el código no coincide, no se borra nada (se aborta)
const BIENES_PRUEBA = [1 => 'PAT-0001', 2 => 'PAT-0002', 3 => 'PAT-0003', 4 => 'PAT-0004', 5 => '423423', 6 => '740899500023', 723 => 'ejemplo'];
const UBICACIONES_DEMO = [1 => 'Av. Larco 123', 2 => 'Calle Lima 456'];
const RESPONSABLES_DEMO = [1, 2, 3];

$root = dirname(__DIR__, 2);
require_once $root . '/app/Core/Env.php';
\App\Core\Env::load($root . '/.env');
$host = getenv('DB_HOST') ?: 'localhost';
$user = getenv('DB_USER') ?: 'root';
$pass = getenv('DB_PASS') !== false ? (string)getenv('DB_PASS') : '';
$auth = ['-h' . $host, '-u' . $user];
if ($pass !== '') {
    $auth[] = '-p' . $pass;
}
$fails = 0;

function say(string $m): void { echo $m, "\n"; }
function check(string $label, bool $ok, string $detail = ''): bool
{
    global $fails;
    $ok || $fails++;
    printf("%-6s %s%s\n", $ok ? 'OK' : 'FALLA', $label, $detail !== '' ? " — {$detail}" : '');
    return $ok;
}
function abortar(string $m): never { fwrite(STDERR, "ABORTADO: {$m}\n"); exit(1); }
function pdo(?string $db = null): PDO
{
    global $host, $user, $pass;
    return new PDO("mysql:host={$host};charset=utf8mb4" . ($db ? ";dbname={$db}" : ''), $user, $pass,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
}
/** Ejecuta un binario de MariaDB; stdin/stdout opcionalmente desde/hacia archivos. @return array{0:int,1:string} */
function run(array $cmd, ?string $in = null, ?string $out = null, bool $append = false): array
{
    $spec = [1 => $out ? ['file', $out, $append ? 'a' : 'w'] : ['pipe', 'w'], 2 => ['pipe', 'w']];
    if ($in) {
        $spec[0] = ['file', $in, 'r'];
    }
    $p = proc_open($cmd, $spec, $pipes);
    if (!$out) {
        stream_get_contents($pipes[1]);
    }
    $err = stream_get_contents($pipes[2]);
    return [proc_close($p), trim((string)$err)];
}
function dump(array $args, string $file, bool $append = false): void
{
    global $auth;
    [$c, $e] = run(array_merge([BIN . '/mysqldump.exe'], $auth, ['--default-character-set=utf8mb4'], $args), null, $file, $append);
    if ($c !== 0) {
        abortar("mysqldump: {$e}");
    }
}
function load(string $db, string $file): void
{
    global $auth;
    [$c, $e] = run(array_merge([BIN . '/mysql.exe'], $auth, ['--default-character-set=utf8mb4', $db]), $file);
    if ($c !== 0) {
        abortar('carga de ' . basename($file) . ": {$e}");
    }
}
/** Quita DEFINER (portabilidad: los disparadores se crean con el usuario que restaura) */
function sinDefiner(string $file): void
{
    file_put_contents($file, preg_replace('/\/\*!50017 DEFINER=`[^`]*`@`[^`]*`\s*\*\/\s*/', '', file_get_contents($file)));
}
function sha(string $file): string
{
    $h = hash_file('sha256', $file);
    file_put_contents($file . '.sha256', "{$h} *" . basename($file) . "\n");
    return $h;
}
function aislada(string $db): void
{
    if ($db === ORIGEN || !preg_match('/^db_patrimonio_[a-z0-9_]+$/', $db)) {
        abortar("base de destino no permitida: {$db}");
    }
}
function recrear(string $db, bool $reemplazar): PDO
{
    aislada($db);
    $p = pdo();
    $existe = (int)$p->query("SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = " . $p->quote($db))->fetchColumn();
    if ($existe && !$reemplazar) {
        abortar("la base {$db} ya existe (use --reemplazar para reconstruirla)");
    }
    $p->exec("DROP DATABASE IF EXISTS `{$db}`");
    $p->exec("CREATE DATABASE `{$db}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    return pdo($db);
}
function tablas(PDO $p): array { return $p->query("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE' ORDER BY 1")->fetchAll(PDO::FETCH_COLUMN); }
function cuenta(PDO $p, string $t, string $where = '1'): int { return (int)$p->query("SELECT COUNT(*) FROM `{$t}` WHERE {$where}")->fetchColumn(); }
function checksum(PDO $p, string $t): string { return (string)$p->query("CHECKSUM TABLE `{$t}`")->fetch(PDO::FETCH_NUM)[1]; }
/** Huella de cada fila con TODAS sus columnas (por defecto, los bienes), en orden de id: [id => md5] */
function huellas(PDO $p, string $tabla = 'assets'): array
{
    $cols = $p->query("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = " . $p->quote($tabla) . " ORDER BY ORDINAL_POSITION")->fetchAll(PDO::FETCH_COLUMN);
    $expr = 'MD5(CONCAT_WS(0x1F, ' . implode(', ', array_map(fn($c) => "IFNULL(CAST(`{$c}` AS CHAR), 0x00)", $cols)) . '))';
    return $p->query("SELECT id, {$expr} AS h FROM `{$tabla}` ORDER BY id")->fetchAll(PDO::FETCH_KEY_PAIR);
}
/** Claves foráneas sin padre (con FOREIGN_KEY_CHECKS=0 al cargar podrían colarse): [descripción => cantidad > 0] */
function huerfanos(PDO $p): array
{
    $fks = $p->query("SELECT TABLE_NAME t, COLUMN_NAME c, REFERENCED_TABLE_NAME rt, REFERENCED_COLUMN_NAME rc, CONSTRAINT_NAME n
                      FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND REFERENCED_TABLE_NAME IS NOT NULL")->fetchAll();
    $out = [];
    foreach ($fks as $f) {
        $n = (int)$p->query("SELECT COUNT(*) FROM `{$f['t']}` x LEFT JOIN `{$f['rt']}` y ON y.`{$f['rc']}` = x.`{$f['c']}`
                             WHERE x.`{$f['c']}` IS NOT NULL AND y.`{$f['rc']}` IS NULL")->fetchColumn();
        if ($n > 0) {
            $out["{$f['n']} ({$f['t']}.{$f['c']} → {$f['rt']})"] = $n;
        }
    }
    return [count($fks), $out];
}
function inventarioEsquema(PDO $p): array
{
    return [
        'tablas' => count(tablas($p)),
        'fk' => (int)$p->query("SELECT COUNT(*) FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE()")->fetchColumn(),
        'unicos' => (int)$p->query("SELECT COUNT(DISTINCT TABLE_NAME, INDEX_NAME) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND NON_UNIQUE = 0")->fetchColumn(),
        'indices' => (int)$p->query("SELECT COUNT(DISTINCT TABLE_NAME, INDEX_NAME) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE()")->fetchColumn(),
        'check' => (int)$p->query("SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND CONSTRAINT_TYPE = 'CHECK'")->fetchColumn(),
        'disparadores' => $p->query("SELECT TRIGGER_NAME FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = DATABASE() ORDER BY 1")->fetchAll(PDO::FETCH_COLUMN),
    ];
}

$cmd = $argv[1] ?? '';
switch ($cmd) {
    // ── 1 · Respaldo (sólo lectura de db_patrimonio) ───────────────────────────────────────────────────────────
    case 'respaldo':
        $dir = rtrim((string)($argv[2] ?? ''), '/\\');
        if ($dir === '' || !is_dir($dir)) {
            abortar('indique una carpeta existente');
        }
        $ts = date('Ymd_His');
        $completo = "{$dir}/db_patrimonio_completo_{$ts}.sql";
        $estructura = "{$dir}/db_patrimonio_esencial_{$ts}_estructura.sql";
        $datos = "{$dir}/db_patrimonio_esencial_{$ts}_datos.sql";
        dump(['--single-transaction', '--routines', '--triggers', '--events', '--hex-blob', ORIGEN], $completo);
        dump(['--single-transaction', '--no-data', '--routines', '--triggers', ORIGEN], $estructura);
        sinDefiner($estructura);
        // Datos esenciales: sin disparadores (están en la estructura) y con inserciones completas por columna
        dump(['--single-transaction', '--no-create-info', '--skip-triggers', '--complete-insert', '--hex-blob', ORIGEN, ...TABLAS_ESENCIALES], $datos);
        dump(['--single-transaction', '--no-create-info', '--skip-triggers', '--complete-insert', '--where=' . AUDITORIA_CONSERVADA, ORIGEN, 'audit_logs'], $datos, true);
        foreach ([$completo, $estructura, $datos] as $f) {
            say(sprintf('%s  %s  (%s bytes)', sha($f), $f, number_format(filesize($f), 0, ',', '.')));
        }
        break;

    // ── 2 · Verificar el respaldo restaurándolo en una base aislada ──────────────────────────────────────────
    case 'verificar':
        [, , $estructura, $datos, $db] = array_pad($argv, 5, null);
        if (!$estructura || !$datos || !preg_match('/^db_patrimonio_[a-z0-9_]+_test$/', (string)$db)) {
            abortar('uso: verificar <estructura.sql> <datos.sql> <db_patrimonio_x_test>');
        }
        foreach ([$estructura, $datos] as $f) {
            $esperado = is_file("{$f}.sha256") ? strtok(file_get_contents("{$f}.sha256"), ' ') : '';
            check('SHA-256 de ' . basename($f), $esperado !== '' && hash_file('sha256', $f) === $esperado);
        }
        $r = recrear($db, true);
        load($db, $estructura);
        load($db, $datos);
        $o = pdo(ORIGEN);
        check("Restaurado en {$db}", $r->query('SELECT DATABASE()')->fetchColumn() === $db);
        $eo = inventarioEsquema($o);
        $er = inventarioEsquema($r);
        check('Estructura idéntica: tablas, claves foráneas, índices, únicos, CHECK y disparadores', $eo == $er, json_encode($er));
        foreach (TABLAS_ESENCIALES as $t) {
            check("Tabla {$t}: cantidad y CHECKSUM iguales al original", cuenta($o, $t) === cuenta($r, $t) && checksum($o, $t) === checksum($r, $t), cuenta($r, $t) . ' filas');
        }
        $ao = $o->query('SELECT id, MD5(CONCAT_WS(0x1F, user_id, action, module, affected_table, affected_record_id, details, created_at)) FROM audit_logs WHERE ' . AUDITORIA_CONSERVADA . ' ORDER BY id')->fetchAll(PDO::FETCH_KEY_PAIR);
        $ar = $r->query('SELECT id, MD5(CONCAT_WS(0x1F, user_id, action, module, affected_table, affected_record_id, details, created_at)) FROM audit_logs ORDER BY id')->fetchAll(PDO::FETCH_KEY_PAIR);
        check('Auditoría de conciliación AVALON: mismas filas y contenido', $ao === $ar && count($ar) > 0, count($ar) . ' filas');
        $ho = huellas($o);
        $hr = huellas($r);
        check('Bienes: los ' . count($ho) . ' con las mismas columnas y valores (huella por bien)', $ho === $hr, count($hr) . ' restaurados');
        $co = $o->query('SELECT custom_code FROM assets ORDER BY custom_code')->fetchAll(PDO::FETCH_COLUMN);
        check('Códigos patrimoniales idénticos y sin duplicados', $co === $r->query('SELECT custom_code FROM assets ORDER BY custom_code')->fetchAll(PDO::FETCH_COLUMN)
            && count($co) === count(array_unique($co)));
        [$nfk, $orf] = huerfanos($r);
        check("Claves foráneas: {$nfk} revisadas, sin registros huérfanos", !$orf, json_encode($orf, JSON_UNESCAPED_UNICODE));
        break;

    // ── 3 · Construir la base de producción desde cero ───────────────────────────────────────────────────────
    case 'preparar':
        [, , $estructura, $datos, $db] = array_pad($argv, 5, null);
        $reemplazar = in_array('--reemplazar', $argv, true);
        if (!$estructura || !$datos || !$db) {
            abortar('uso: preparar <estructura.sql> <datos.sql> <db_destino> [--reemplazar]');
        }
        foreach ([$estructura, $datos] as $f) {
            $esperado = is_file("{$f}.sha256") ? strtok(file_get_contents("{$f}.sha256"), ' ') : '';
            if ($esperado === '' || hash_file('sha256', $f) !== $esperado) {
                abortar('el SHA-256 de ' . basename($f) . ' no coincide: no se usa un respaldo alterado');
            }
        }
        $p = recrear($db, $reemplazar);
        say("1. Estructura y datos esenciales → {$db}");
        load($db, $estructura);
        load($db, $datos);
        $huellasRespaldo = huellas($p);
        $adminAntes = $p->query("SELECT u.id, u.password, u.role_id FROM users u JOIN roles r ON r.id = u.role_id WHERE u.username = 'admin' AND u.status = 1 AND u.deleted_at IS NULL")->fetch();
        if (!$adminAntes || (int)$adminAntes['role_id'] !== 1) {
            abortar('no se encontró el administrador válido (usuario admin, activo, rol 1)');
        }
        // Campañas: todas deben estar clasificadas; si no, se detiene (no se omite nada en silencio)
        $campanas = $p->query('SELECT id, title FROM inventory_campaigns ORDER BY id')->fetchAll(PDO::FETCH_KEY_PAIR);
        foreach ($campanas as $id => $titulo) {
            $clase = CAMPANAS_CONSERVADAS[$id] ?? CAMPANAS_PRUEBA[$id] ?? null;
            if ($clase === null || $clase !== $titulo) {
                abortar("la campaña {$id} «{$titulo}» no está clasificada como conservada ni de prueba (o su título no coincide): decida antes de continuar");
            }
        }
        foreach (CAMPANAS_CONSERVADAS as $id => $titulo) {
            if (!isset($campanas[$id])) {
                abortar("falta en el respaldo la campaña conservada {$id} «{$titulo}»");
            }
        }
        $huellasCampanas = array_intersect_key(huellas($p, 'inventory_campaigns'), CAMPANAS_CONSERVADAS);
        $verifAntes = cuenta($p, 'inventory_verifications');
        $histAntes = cuenta($p, 'inventory_verification_history');

        say('2. Migraciones 014 y 015 (en orden)');
        foreach (['014_movil_dispositivos_tokens_asignaciones.sql', '015_movil_sincronizacion.sql'] as $m) {
            load($db, "{$root}/database/migrations/{$m}");
            say("   aplicada {$m}");
        }

        say('3. Depuración de datos de prueba (sólo en ' . $db . ')');
        foreach (BIENES_PRUEBA as $id => $code) {
            $real = $p->query('SELECT custom_code FROM assets WHERE id = ' . (int)$id)->fetchColumn();
            if ($real !== $code) {
                abortar("el bien {$id} no es el de prueba esperado ({$code}); no se borra nada");
            }
        }
        $ids = implode(',', array_keys(BIENES_PRUEBA));
        foreach (['movements', 'inventory_verifications', 'inventory_verification_history', 'asset_photos'] as $t) {
            if (cuenta($p, $t, "asset_id IN ({$ids})") > 0) {
                abortar("{$t} tiene registros de los bienes de prueba: revisar antes de borrar");
            }
        }
        $campPrueba = implode(',', array_map('intval', array_keys(CAMPANAS_PRUEBA))) ?: '0';
        foreach (['movements', 'inventory_verifications', 'inventory_verification_history'] as $t) {
            if (cuenta($p, $t, "campaign_id IN ({$campPrueba})") > 0) {
                abortar("{$t} tiene registros de una campaña de prueba: revisar antes de borrar");
            }
        }
        $p->beginTransaction();
        $camp = $p->exec("DELETE FROM inventory_campaigns WHERE id IN ({$campPrueba})");
        $n = $p->exec("DELETE FROM assets WHERE id IN ({$ids})");
        $ubic = 0;
        foreach (UBICACIONES_DEMO as $id => $texto) {
            $ubic += $p->exec("DELETE FROM locations WHERE id = {$id} AND name LIKE " . $p->quote("%{$texto}%")
                . " AND NOT EXISTS (SELECT 1 FROM assets WHERE location_id = {$id})");
        }
        $resp = $p->exec('DELETE FROM responsibles WHERE id IN (' . implode(',', RESPONSABLES_DEMO) . ') AND deleted_at IS NOT NULL
                          AND NOT EXISTS (SELECT 1 FROM assets a WHERE a.responsible_id = responsibles.id)');
        $usr = $p->exec('DELETE FROM users WHERE id <> ' . (int)$adminAntes['id']);
        $p->commit();
        say("   bienes de prueba: {$n} · campañas no cargadas: {$camp} · ubicaciones demo: {$ubic} · responsables demo: {$resp} · usuarios no administradores: {$usr}");

        say('4. Validación');
        $esq = inventarioEsquema($p);
        check('Migraciones 014 y 015: 6 tablas móviles y de asignación', (int)$p->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN
            ('mobile_devices','mobile_api_tokens','inventory_campaign_assignments','inventory_campaign_assignment_assets','mobile_sync_operations','mobile_sync_photos')")->fetchColumn() === 6);
        check('Disparadores: movimientos inmutables (2) + asignación exclusiva (5)', count($esq['disparadores']) === 7, implode(',', $esq['disparadores']));
        check('015: clave única de exclusividad (active_campaign_id + asset_id) presente', (int)$p->query("SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE()
            AND TABLE_NAME = 'inventory_campaign_assignment_assets' AND NON_UNIQUE = 0 AND COLUMN_NAME = 'active_campaign_id'")->fetchColumn() === 1);
        check('015: sin la FK prohibida de verificación (la anulación web no rompe el historial)', (int)$p->query("SELECT COUNT(*) FROM information_schema.REFERENTIAL_CONSTRAINTS
            WHERE CONSTRAINT_SCHEMA = DATABASE() AND CONSTRAINT_NAME = 'fk_mobile_sync_verification'")->fetchColumn() === 0);
        $h = huellas($p);
        $esperadas = array_diff_key($huellasRespaldo, BIENES_PRUEBA);
        check('Bienes: ' . count($h) . ' (los ' . count($huellasRespaldo) . ' del respaldo menos ' . count(BIENES_PRUEBA) . ' de prueba), idénticos columna por columna', $h === $esperadas && count($h) === 713);
        $codes = $p->query('SELECT custom_code FROM assets')->fetchAll(PDO::FETCH_COLUMN);
        check('Códigos patrimoniales únicos y sin códigos de prueba', count($codes) === count(array_unique($codes)) && !array_intersect($codes, BIENES_PRUEBA));
        [$nfk, $orf] = huerfanos($p);
        check("Claves foráneas: {$nfk} revisadas, sin registros huérfanos", !$orf, json_encode($orf, JSON_UNESCAPED_UNICODE));
        $admin = $p->query('SELECT id, username, password, role_id FROM users')->fetchAll();
        check('Un solo usuario: el administrador, con su id, rol y contraseña almacenada sin cambios', count($admin) === 1 && (int)$admin[0]['id'] === (int)$adminAntes['id']
            && $admin[0]['password'] === $adminAntes['password'] && (int)$admin[0]['role_id'] === 1 && password_get_info($admin[0]['password'])['algo'] !== null);
        $perm = $p->query('SELECT p.code FROM role_permissions rp JOIN permissions p ON p.id = rp.permission_id WHERE rp.role_id = 1')->fetchAll(PDO::FETCH_COLUMN);
        $faltan = array_diff(['USER_VIEW', 'USER_CREATE', 'USER_EDIT', 'INVENTORY_VIEW', 'INVENTORY_CREATE', 'INVENTORY_EDIT', 'INVENTORY_DELETE', 'CATALOG_VIEW', 'CATALOG_EDIT'], $perm);
        check('El administrador gestiona usuarios, campañas, responsables y asignaciones (permisos del rol 1)', !$faltan, $faltan ? 'faltan ' . implode(',', $faltan) : count($perm) . ' permisos');
        foreach (['roles', 'permissions', 'role_permissions', 'offices', 'locations', 'responsibles', 'asset_categories', 'discharge_reasons'] as $t) {
            check("Maestro {$t} presente", cuenta($p, $t) > 0, cuenta($p, $t) . ' filas');
        }
        $huellasCampanasFin = huellas($p, 'inventory_campaigns');
        check('Campañas: sólo las conservadas (' . (CAMPANAS_CONSERVADAS ? '' : 'ninguna: la producción inicia sin campañas') . implode(', ', array_map(fn($i, $t) => "{$i} «{$t}»", array_keys(CAMPANAS_CONSERVADAS), CAMPANAS_CONSERVADAS)) . '), idénticas columna por columna al respaldo (estado y fechas incluidos)',
            $huellasCampanasFin === $huellasCampanas && count($huellasCampanasFin) === count(CAMPANAS_CONSERVADAS),
            implode(' · ', array_map(fn($r) => "{$r['id']} {$r['year']} {$r['status']} creada {$r['created_at']}", $p->query('SELECT id, year, status, created_at FROM inventory_campaigns')->fetchAll())));
        check('Verificaciones e historial de verificaciones: se conservan todos los del respaldo', cuenta($p, 'inventory_verifications') === $verifAntes
            && cuenta($p, 'inventory_verification_history') === $histAntes, "{$verifAntes} y {$histAntes}");
        foreach (['movements', 'asset_photos', 'mobile_devices', 'mobile_api_tokens',
                  'inventory_campaign_assignments', 'inventory_campaign_assignment_assets', 'mobile_sync_operations', 'mobile_sync_photos'] as $t) {
            check("Sin datos de prueba: {$t} vacía", cuenta($p, $t) === 0);
        }
        check('Auditoría: sólo la conciliación AVALON', cuenta($p, 'audit_logs') === cuenta($p, 'audit_logs', AUDITORIA_CONSERVADA) && cuenta($p, 'audit_logs') > 0, cuenta($p, 'audit_logs') . ' filas');
        say("\n" . ($fails === 0 ? "Base {$db} preparada y validada." : "{$fails} FALLA(S): revise antes de usar {$db}."));
        break;

    // ── 4 · Exportar la base preparada ────────────────────────────────────────────────────────────────────────
    case 'exportar':
        [, , $db, $dir] = array_pad($argv, 4, null);
        aislada((string)$db);
        $dir = rtrim((string)$dir, '/\\');
        if (!is_dir($dir)) {
            abortar('indique una carpeta existente');
        }
        $ts = date('Ymd_His');
        $estructura = "{$dir}/invent_produccion_{$ts}_estructura.sql";
        $datos = "{$dir}/invent_produccion_{$ts}_datos.sql";
        dump(['--single-transaction', '--no-data', '--routines', '--triggers', '--skip-add-drop-table', $db], $estructura);
        sinDefiner($estructura);
        dump(['--single-transaction', '--no-create-info', '--skip-triggers', '--complete-insert', '--hex-blob', $db], $datos);
        foreach ([$estructura, $datos] as $f) {
            say(sprintf('%s  %s  (%s bytes)', sha($f), $f, number_format(filesize($f), 0, ',', '.')));
        }
        break;

    default:
        say('Uso: php database/tools/preparar_produccion.php respaldo|verificar|preparar|exportar … (ver la cabecera del archivo)');
        exit(2);
}
exit($fails === 0 ? 0 : 1);
