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

function runAs(string $method, string $uri, string $user): array
{
    $cmd = [PHP_BINARY, __DIR__ . '/smoke_runner.php', $method, $uri, '{}', $user];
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

    // §2.6 (transición): contraseña y usuario guardados en su forma escapada (como hacía Request::sanitize)
    $specialPass = 'Clave&<2026>"x\'';
    $legacyHash = password_hash(htmlspecialchars($specialPass, ENT_QUOTES, 'UTF-8'), PASSWORD_BCRYPT);
    $pdo->prepare('UPDATE users SET password = :p, status = 1, login_attempts = 0 WHERE id = 2')->execute(['p' => $legacyHash]);
    check('§2.6 (precondición) el hash heredado NO valida la clave real', !password_verify($specialPass, $legacyHash));
    $r = login($orig['username'], $specialPass);
    $newHash = $pdo->query('SELECT password FROM users WHERE id = 2')->fetchColumn();
    check('§2.6 contraseña heredada (escapada) sigue funcionando', ($r['session_user_id'] ?? null) == 2);
    check('§2.6 el login re-hashea: el hash guardado cambió', $newHash !== $legacyHash);
    check('§2.6 hash migrado a la contraseña real', password_verify($specialPass, $newHash));
    check('§2.6 la forma escapada ya no valida contra el hash nuevo', !password_verify(htmlspecialchars($specialPass, ENT_QUOTES, 'UTF-8'), $newHash));
    $r = login($orig['username'], 'Clave&amp;<2026>');
    check('§2.6 control: una clave distinta sigue rechazada', ($r['session_user_id'] ?? null) === null);
    $pdo->exec('UPDATE users SET login_attempts = 0 WHERE id = 2');
    $r = login($orig['username'], $specialPass);
    check('§2.6 login con el hash migrado', ($r['session_user_id'] ?? null) == 2);

    $pdo->exec("UPDATE users SET username = 'zz&amp;usuario', login_attempts = 0 WHERE id = 2");
    $r = login('zz&usuario', $specialPass);
    check('§2.6 usuario heredado (guardado escapado) inicia sesión', ($r['session_user_id'] ?? null) == 2);
    $pdo->prepare('UPDATE users SET username = :u WHERE id = 2')->execute(['u' => $orig['username']]);

    // Contraseña incorrecta (control)
    $pdo->exec('UPDATE users SET status = 1, login_attempts = 0 WHERE id = 2');
    $r = login($orig['username'], 'incorrecta');
    check('control: contraseña incorrecta no inicia sesión', ($r['session_user_id'] ?? null) === null);

    // §2.7: el mismo mensaje en todos los rechazos (no se puede saber si el usuario existe ni si está bloqueado)
    $msgs = [];
    $pdo->exec('UPDATE users SET status = 1, login_attempts = 0, blocked_until = NULL WHERE id = 2');
    $msgs['usuario inexistente'] = login('zz_no_existe_' . bin2hex(random_bytes(3)), 'x')['flash']['error'] ?? null;
    $msgs['clave errónea (1.er intento)'] = login($orig['username'], 'incorrecta')['flash']['error'] ?? null;
    $pdo->exec('UPDATE users SET login_attempts = 4 WHERE id = 2');
    $msgs['clave errónea que bloquea la cuenta'] = login($orig['username'], 'incorrecta')['flash']['error'] ?? null;
    $pdo->exec('UPDATE users SET status = 2, blocked_until = NOW() + INTERVAL 10 MINUTE WHERE id = 2');
    $msgs['cuenta bloqueada'] = login($orig['username'], $specialPass)['flash']['error'] ?? null;
    $pdo->exec('UPDATE users SET status = 0, blocked_until = NULL, login_attempts = 0 WHERE id = 2');
    $msgs['cuenta desactivada'] = login($orig['username'], $specialPass)['flash']['error'] ?? null;
    $distinct = array_unique($msgs);
    check('§2.7 mensaje idéntico en los 5 rechazos', count($distinct) === 1 && reset($distinct) !== null, json_encode($distinct, JSON_UNESCAPED_UNICODE));
    check('§2.7 sin "intentos" ni "bloqueada" en el mensaje', !preg_match('/intento|bloquead/i', (string)reset($distinct)));

    // §2.11: logout sólo por POST (con CSRF); GET /logout ya no cierra la sesión
    $pdo->exec('UPDATE users SET status = 1, login_attempts = 0 WHERE id = 2');
    $r = runAs('GET', '/logout', '2');
    check('§2.11 GET /logout NO cierra la sesión', ($r['session_user_id'] ?? null) == 2);
    $r = runAs('POST', '/logout', '2');
    check('§2.11 POST /logout cierra la sesión', ($r['session_user_id'] ?? null) === null);
    check('HA-05 ID de sesión nuevo al cerrar sesión', ($r['session_id_changed'] ?? false) === true);
} finally {
    $pdo->prepare('UPDATE users SET password = :p, status = :s, login_attempts = :a, blocked_until = :b WHERE id = 2')
        ->execute(['p' => $orig['password'], 's' => $orig['status'], 'a' => $orig['login_attempts'], 'b' => $orig['blocked_until']]);
    $chk = $pdo->query('SELECT password, status, login_attempts, blocked_until FROM users WHERE id = 2')->fetch();
    check('usuario 2 restaurado', $chk['password'] === $orig['password'] && $chk['status'] == $orig['status']
        && $chk['login_attempts'] == $orig['login_attempts'] && $chk['blocked_until'] == $orig['blocked_until']);
}

echo $fails === 0 ? "\nTodas las pruebas de autenticación OK\n" : "\nFALLAS: {$fails}\n";
exit($fails > 0 ? 1 : 0);
