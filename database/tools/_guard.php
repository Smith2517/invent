<?php
/**
 * Salvaguarda común de las herramientas de database/tools.
 *
 * Por defecto TODAS las herramientas trabajan sólo sobre la copia `db_patrimonio_test`, sin importar
 * lo que diga DB_NAME en .env. Para operar sobre otra base (la real) se exige, por escrito:
 *
 *   --target=real
 *   --confirmar-bd=<nombre exacto de la BD>             (p.ej. db_patrimonio)
 *   --respaldo=<ruta del .sql de mysqldump>              (respaldo tomado antes de ejecutar)
 *   --hash-respaldo=<SHA-256 de ese archivo>             (certutil -hashfile <archivo> SHA256)
 *
 * Credenciales: se leen del .env del propio árbol. En el worktree de pruebas ese .env usa el usuario limitado
 * invent_pruebas, sin acceso a la real: con --target=real se debe indicar --env=<ruta del .env de producción>
 * (p.ej. C:\xampp\htdocs\invent\.env). --env sólo se acepta junto con --target=real.
 *
 * El respaldo debe existir, coincidir con el hash, ser un volcado completo ("-- Dump completed") y
 * corresponder a esa misma base ("-- Host: … Database: <nombre>"). Tras conectar se verifica DATABASE().
 */

const GUARD_TEST_DB = 'db_patrimonio_test';

function guard_fail(string $msg): void
{
    fwrite(STDERR, "ABORTADO: {$msg}\n");
    exit(2);
}

/** Valor de --nombre=valor en $argv (null si no está) */
function guard_opt(array $argv, string $name): ?string
{
    foreach ($argv as $a) {
        if (strpos($a, "--{$name}=") === 0) {
            return substr($a, strlen($name) + 3);
        }
    }
    return null;
}

/**
 * Resuelve y valida la base de destino. Devuelve ['db' => nombre, 'real' => bool].
 * No conecta: úsese guard_connect() o guard_verify_pdo() después.
 */
function guard_target(array $argv): array
{
    if (PHP_SAPI !== 'cli') {
        exit("Sólo se ejecuta desde la línea de comandos.\n");
    }
    $target = guard_opt($argv, 'target');
    $db = guard_opt($argv, 'db');

    if ($target === null) {
        if (guard_opt($argv, 'env') !== null) {
            guard_fail('--env sólo se admite con --target=real.');
        }
        if ($db !== null && $db !== GUARD_TEST_DB) {
            guard_fail("--db={$db} no permitido. Sin --target=real sólo se opera sobre " . GUARD_TEST_DB . '.');
        }
        return ['db' => GUARD_TEST_DB, 'real' => false];
    }
    if ($target !== 'real') {
        guard_fail("--target sólo admite el valor 'real'.");
    }

    $confirm = guard_opt($argv, 'confirmar-bd');
    $backup = guard_opt($argv, 'respaldo');
    $hash = guard_opt($argv, 'hash-respaldo');
    if ($confirm === null || $backup === null || $hash === null) {
        guard_fail('--target=real exige --confirmar-bd=<nombre>, --respaldo=<archivo.sql> y --hash-respaldo=<sha256>.');
    }
    if (!preg_match('/^[A-Za-z0-9_]+$/', $confirm) || $confirm === GUARD_TEST_DB) {
        guard_fail("--confirmar-bd no válido ('{$confirm}').");
    }
    if ($db !== null && $db !== $confirm) {
        guard_fail("--db={$db} no coincide con --confirmar-bd={$confirm}.");
    }
    if (!is_file($backup) || filesize($backup) < 1024) {
        guard_fail("el respaldo '{$backup}' no existe o está vacío.");
    }
    $hash = strtolower(str_replace(' ', '', $hash));
    if (!preg_match('/^[0-9a-f]{64}$/', $hash)) {
        guard_fail('--hash-respaldo debe ser un SHA-256 (64 caracteres hexadecimales).');
    }
    $real = hash_file('sha256', $backup);
    if (!hash_equals($real, $hash)) {
        guard_fail("el SHA-256 del respaldo no coincide (calculado {$real}).");
    }
    $fh = fopen($backup, 'rb');
    $head = fread($fh, 4096);
    fseek($fh, -512, SEEK_END);
    $tail = fread($fh, 512);
    fclose($fh);
    if (!preg_match('/^-- Host: .* Database: ' . preg_quote($confirm, '/') . '\s*$/m', $head)) {
        guard_fail("el respaldo no corresponde a la base '{$confirm}' (cabecera de mysqldump).");
    }
    if (strpos($tail, '-- Dump completed') === false) {
        guard_fail('el respaldo está incompleto (falta "-- Dump completed").');
    }
    fwrite(STDERR, "ATENCIÓN: operando sobre la BD REAL '{$confirm}'. Respaldo verificado: {$backup} (SHA-256 {$real}).\n");
    return ['db' => $confirm, 'real' => true];
}

/** Conecta con las credenciales de .env a la base resuelta por guard_target() y verifica DATABASE(). */
function guard_connect(array $argv): array
{
    $t = guard_target($argv);
    $root = dirname(__DIR__, 2);
    require_once $root . '/app/Core/Env.php';
    $envFile = $root . '/.env';
    if ($t['real'] && ($alt = guard_opt($argv, 'env')) !== null) {
        if (!is_file($alt)) {
            guard_fail("--env: no existe '{$alt}'.");
        }
        $envFile = $alt;
    }
    \App\Core\Env::load($envFile);
    $pdo = new PDO(
        sprintf('mysql:host=%s;dbname=%s;charset=utf8mb4', getenv('DB_HOST') ?: 'localhost', $t['db']),
        getenv('DB_USER') ?: 'root',
        getenv('DB_PASS') !== false ? getenv('DB_PASS') : '',
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
    );
    guard_verify_pdo($pdo, $t['db']);
    return [$pdo, $t['db'], $t['real']];
}

function guard_verify_pdo(PDO $pdo, string $expected): void
{
    $current = $pdo->query('SELECT DATABASE()')->fetchColumn();
    if ($current !== $expected) {
        guard_fail("conectado a '{$current}', se esperaba '{$expected}'.");
    }
}
