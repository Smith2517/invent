<?php
/**
 * Prueba de autenticación (PHP CLI) contra db_patrimonio_test.
 *
 *   php tests/auth_test.php
 *
 * Usa el usuario 2 con una contraseña temporal conocida y comprueba:
 *   §2.1  un usuario desactivado (status = 0) no inicia sesión aunque la contraseña sea correcta;
 *   §2.3  el ID de sesión se regenera al iniciar sesión y la cookie/ini de sesión es segura.
 * El hash, estado e intentos originales del usuario se restauran siempre (bloque finally).
 */

const AUTH_DB = 'db_patrimonio_test';
$root = dirname(__DIR__);
require_once $root . '/app/Core/Env.php';
\App\Core\Env::load($root . '/.env');

$pdo = new PDO(
    'mysql:host=' . (getenv('DB_HOST') ?: 'localhost') . ';dbname=' . AUTH_DB . ';charset=utf8mb4',
    getenv('DB_USER') ?: 'root',
    getenv('DB_PASS') !== false ? getenv('DB_PASS') : '',
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
);
if ($pdo->query('SELECT DATABASE()')->fetchColumn() !== AUTH_DB) {
    exit("ABORTADO: no se está usando " . AUTH_DB . "\n");
}

function login(string $user, string $pass): array
{
    $cmd = [PHP_BINARY, __DIR__ . '/smoke_runner.php', 'POST', '/login', json_encode(['username' => $user, 'password' => $pass]), 'anon'];
    $p = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    $out = stream_get_contents($pipes[1]);
    proc_close($p);
    return json_decode(substr($out, strrpos($out, '@@SMOKE@@') + 9), true) ?: [];
}

$fails = 0;
function check(string $label, bool $ok, string $detail = ''): void
{
    global $fails;
    if (!$ok) {
        $fails++;
    }
    printf("%-6s %s%s\n", $ok ? 'OK' : 'FALLA', $label, $detail !== '' ? " — {$detail}" : '');
}

$orig = $pdo->query('SELECT username, password, status, login_attempts, blocked_until FROM users WHERE id = 2')->fetch();
$tmpPass = 'Prueba-Smoke-' . bin2hex(random_bytes(4));

try {
    $pdo->prepare('UPDATE users SET password = :p, status = 1, login_attempts = 0, blocked_until = NULL WHERE id = 2')
        ->execute(['p' => password_hash($tmpPass, PASSWORD_BCRYPT)]);

    // Usuario activo + contraseña correcta
    $r = login($orig['username'], $tmpPass);
    check('§2.1 usuario activo inicia sesión', ($r['session_user_id'] ?? null) == 2);
    check('§2.3 ID de sesión regenerado al iniciar sesión', ($r['session_id_changed'] ?? false) === true);
    $ini = $r['session_ini'] ?? [];
    check('§2.3 session.use_strict_mode = 1', ($ini['use_strict_mode'] ?? '') === '1');
    check('§2.3 session.use_only_cookies = 1', ($ini['use_only_cookies'] ?? '') === '1');
    check('§2.3 cookie HttpOnly', ($ini['cookie']['httponly'] ?? false) === true);
    check('§2.3 cookie SameSite=Lax', ($ini['cookie']['samesite'] ?? '') === 'Lax');
    check('§2.3 cookie sin Secure en HTTP (local)', ($ini['cookie']['secure'] ?? true) === false);

    // Usuario desactivado + contraseña correcta
    $pdo->exec('UPDATE users SET status = 0, login_attempts = 0 WHERE id = 2');
    $r = login($orig['username'], $tmpPass);
    $attempts = (int)$pdo->query('SELECT login_attempts FROM users WHERE id = 2')->fetchColumn();
    check('§2.1 usuario desactivado NO inicia sesión', ($r['session_user_id'] ?? null) === null);
    check('§2.1 rechazo no suma intentos fallidos', $attempts === 0, "intentos={$attempts}");

    // Contraseña incorrecta (control)
    $pdo->exec('UPDATE users SET status = 1, login_attempts = 0 WHERE id = 2');
    $r = login($orig['username'], 'incorrecta');
    check('control: contraseña incorrecta no inicia sesión', ($r['session_user_id'] ?? null) === null);
} finally {
    $pdo->prepare('UPDATE users SET password = :p, status = :s, login_attempts = :a, blocked_until = :b WHERE id = 2')
        ->execute(['p' => $orig['password'], 's' => $orig['status'], 'a' => $orig['login_attempts'], 'b' => $orig['blocked_until']]);
    $chk = $pdo->query('SELECT password, status, login_attempts, blocked_until FROM users WHERE id = 2')->fetch();
    check('usuario 2 restaurado', $chk['password'] === $orig['password'] && $chk['status'] == $orig['status']
        && $chk['login_attempts'] == $orig['login_attempts'] && $chk['blocked_until'] == $orig['blocked_until']);
}

echo $fails === 0 ? "\nTodas las pruebas de autenticación OK\n" : "\nFALLAS: {$fails}\n";
exit($fails > 0 ? 1 : 0);
