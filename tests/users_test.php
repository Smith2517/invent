<?php
/**
 * Fase 1 · Usuarios: propio rol/estado, validación de rol y estado, bloqueo manual coherente, CRUD básico.
 * Contra db_patrimonio_test (vía smoke_runner). PHP CLI:  php tests/users_test.php
 * Usa el usuario 2 con una contraseña temporal y lo restaura al final; borra los usuarios de prueba que crea.
 */
$root = dirname(__DIR__);
require_once "{$root}/database/tools/_guard.php";
[$pdo] = guard_connect([__FILE__]);   // sólo db_patrimonio_test
$fails = 0;
function check(string $label, bool $ok, string $detail = ''): void
{
    global $fails;
    $ok || $fails++;
    printf("%-6s %s%s\n", $ok ? 'OK' : 'FALLA', $label, $detail !== '' ? " — {$detail}" : '');
}
function req(string $method, string $uri, array $post = [], string $user = '1'): array
{
    $p = proc_open([PHP_BINARY, __DIR__ . '/smoke_runner.php', $method, $uri, json_encode($post ?: new stdClass()), $user], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    $out = stream_get_contents($pipes[1]);
    stream_get_contents($pipes[2]);
    proc_close($p);
    $meta = json_decode(substr($out, strrpos($out, '@@SMOKE@@') + 9), true) ?: [];
    return [$meta['status'] ?? null, json_decode(base64_decode($meta['output'] ?? ''), true), $meta];
}
$row = fn(int $id) => $pdo->query("SELECT * FROM users WHERE id = {$id}")->fetch(PDO::FETCH_ASSOC);
$orig1 = $row(1);
$orig2 = $row(2);
$tmpPass = 'Fase1-' . bin2hex(random_bytes(4));
$maxUser = (int)$pdo->query('SELECT MAX(id) FROM users')->fetchColumn();
$base2 = ['username' => $orig2['username'], 'email' => $orig2['email'], 'full_name' => $orig2['full_name'], 'role_id' => $orig2['role_id']];

try {
    $pdo->prepare('UPDATE users SET password = :p, status = 1, login_attempts = 0, blocked_until = NULL WHERE id = 2')
        ->execute(['p' => password_hash($tmpPass, PASSWORD_BCRYPT)]);

    // Propio rol y estado
    $self = ['username' => $orig1['username'], 'email' => $orig1['email'], 'full_name' => $orig1['full_name']];
    [$st, $j] = req('POST', '/api/users/actualizar/1', $self + ['role_id' => 2, 'status' => 1]);
    check('admin no puede cambiar su propio rol → 403', $st === 403 && (int)$row(1)['role_id'] === (int)$orig1['role_id'], "status {$st}");
    [$st] = req('POST', '/api/users/actualizar/1', $self + ['role_id' => $orig1['role_id'], 'status' => 0]);
    check('admin no puede desactivarse a sí mismo → 403', $st === 403 && (int)$row(1)['status'] === (int)$orig1['status'], "status {$st}");
    [$st, $j] = req('POST', '/api/users/actualizar/1', $self + ['role_id' => $orig1['role_id'], 'status' => $orig1['status']]);
    check('admin sí puede editar sus otros datos (mismo rol y estado)', ($j['success'] ?? null) === true, "status {$st}");

    // Validaciones
    [$st] = req('POST', '/api/users/actualizar/2', $base2 + ['status' => 9]);
    check('estado fuera de {0,1,2} → 422', $st === 422, "status {$st}");
    [$st] = req('POST', '/api/users/actualizar/2', array_merge($base2, ['role_id' => 999, 'status' => 1]));
    check('rol inexistente → 422 (sin error SQL)', $st === 422, "status {$st}");

    // Crear, editar, cambiar contraseña, desactivar (usuario de prueba)
    $u = 'zzfase1_' . bin2hex(random_bytes(3));
    [$st, $j] = req('POST', '/api/users/guardar', ['username' => $u, 'email' => "{$u}@prueba.local", 'password' => 'Clave&<x>"1\'', 'full_name' => 'Prueba <b>Fase1</b> & Cía', 'role_id' => 3, 'status' => 1]);
    $new = $pdo->query("SELECT * FROM users WHERE username = " . $pdo->quote($u))->fetch(PDO::FETCH_ASSOC);
    check('crear usuario', ($j['success'] ?? null) === true && $new, "status {$st}");
    check('el nombre se guarda tal cual (sin entidades HTML)', ($new['full_name'] ?? '') === 'Prueba <b>Fase1</b> & Cía');
    check('la contraseña se guarda con hash de la clave real', password_verify('Clave&<x>"1\'', $new['password'] ?? ''));
    [$st, $j] = req('POST', "/api/users/actualizar/{$new['id']}", ['username' => $u, 'email' => "{$u}@prueba.local", 'full_name' => 'Editado', 'role_id' => 3, 'status' => 1, 'password' => 'Nueva-Clave-2']);
    $ed = $row((int)$new['id']);
    check('editar usuario y cambiar contraseña', ($j['success'] ?? null) === true && $ed['full_name'] === 'Editado' && password_verify('Nueva-Clave-2', $ed['password']));
    [$st, $j] = req('POST', "/api/users/actualizar/{$new['id']}", ['username' => $u, 'email' => "{$u}@prueba.local", 'full_name' => 'Editado', 'role_id' => 3, 'status' => 0]);
    check('desactivar usuario', ($j['success'] ?? null) === true && (int)$row((int)$new['id'])['status'] === 0);
    $logs = (int)$pdo->query("SELECT COUNT(*) FROM audit_logs WHERE affected_table = 'users' AND affected_record_id = {$new['id']} AND details LIKE '%\$2y\$%'")->fetchColumn();
    check('la bitácora de alta y edición NO contiene el hash', $logs === 0, "{$logs} registros con hash");

    // Bloqueo manual coherente (usuario 2)
    [$st, $j] = req('POST', '/api/users/actualizar/2', $base2 + ['status' => 2]);
    $r2 = $row(2);
    check('bloqueo manual: status 2 con blocked_until NULL', ($j['success'] ?? null) === true && (int)$r2['status'] === 2 && $r2['blocked_until'] === null);
    [, , $m] = req('POST', '/login', ['username' => $orig2['username'], 'password' => $tmpPass], 'anon');
    $r2 = $row(2);
    check('bloqueado manualmente NO entra con la clave correcta', ($m['session_user_id'] ?? null) === null);
    check('…y el intento NO lo desbloquea (antes strtotime(NULL) lo desbloqueaba)', (int)$r2['status'] === 2 && $r2['blocked_until'] === null);
    [, , $m] = req('GET', '/bienes', [], '2');
    check('bloqueado manualmente: su sesión abierta se cierra', ($m['session_user_id'] ?? null) === null);
    [$st, $j] = req('POST', '/api/users/actualizar/2', $base2 + ['status' => 1]);
    $r2 = $row(2);
    check('reactivar: status 1, intentos en 0, sin blocked_until', (int)$r2['status'] === 1 && (int)$r2['login_attempts'] === 0 && $r2['blocked_until'] === null);
    [, , $m] = req('POST', '/login', ['username' => $orig2['username'], 'password' => $tmpPass], 'anon');
    check('reactivado: vuelve a entrar', ($m['session_user_id'] ?? null) == 2);

    // Bloqueo automático por intentos: no corta una sesión ya abierta
    $pdo->exec("UPDATE users SET status = 2, login_attempts = 5, blocked_until = NOW() + INTERVAL 10 MINUTE WHERE id = 2");
    [, , $m] = req('GET', '/bienes', [], '2');
    check('bloqueo automático por intentos: la sesión abierta sigue', ($m['session_user_id'] ?? null) == 2);
    [, , $m] = req('POST', '/login', ['username' => $orig2['username'], 'password' => $tmpPass], 'anon');
    check('bloqueo automático vigente: no entra', ($m['session_user_id'] ?? null) === null);
    $pdo->exec("UPDATE users SET blocked_until = NOW() - INTERVAL 1 MINUTE WHERE id = 2");
    [, , $m] = req('POST', '/login', ['username' => $orig2['username'], 'password' => $tmpPass], 'anon');
    check('bloqueo automático vencido: entra y se desbloquea', ($m['session_user_id'] ?? null) == 2 && (int)$row(2)['status'] === 1);
} finally {
    $pdo->exec("DELETE FROM audit_logs WHERE affected_table = 'users' AND affected_record_id > {$maxUser}");
    $pdo->exec("DELETE FROM users WHERE id > {$maxUser}");
    foreach ([1 => $orig1, 2 => $orig2] as $id => $o) {
        $pdo->prepare('UPDATE users SET username=:u, email=:e, full_name=:f, password=:p, role_id=:r, status=:s, login_attempts=:a, blocked_until=:b, last_login=:l, updated_at=:up WHERE id=:id')
            ->execute(['u' => $o['username'], 'e' => $o['email'], 'f' => $o['full_name'], 'p' => $o['password'], 'r' => $o['role_id'], 's' => $o['status'],
                       'a' => $o['login_attempts'], 'b' => $o['blocked_until'], 'l' => $o['last_login'], 'up' => $o['updated_at'], 'id' => $id]);
    }
}
check('usuarios 1 y 2 restaurados', $row(1) == $orig1 && $row(2) == $orig2);
check('usuarios de prueba eliminados', (int)$pdo->query("SELECT COUNT(*) FROM users WHERE id > {$maxUser}")->fetchColumn() === 0);
echo $fails ? "\n{$fails} FALLA(S)\n" : "\nTodas las pruebas de usuarios OK\n";
exit($fails ? 1 : 0);
