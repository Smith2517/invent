<?php
/**
 * §2.2 · Separación CATALOG_* / ROLE_* y guardias de escalamiento. Contra db_patrimonio_test (vía smoke_runner).
 *   php tests/authz_test.php
 * Da permisos TEMPORALES al rol 2 en la copia (ROLE_VIEW, ROLE_EDIT, USER_VIEW, USER_EDIT) y los quita al final.
 */
$root = dirname(__DIR__);
require_once "{$root}/database/tools/_guard.php";
[$pdo] = guard_connect([__FILE__]);   // sólo db_patrimonio_test
$runner = __DIR__ . '/smoke_runner.php';
$fails = 0;
function check(string $label, bool $ok, string $detail = ''): void
{
    global $fails;
    $ok || $fails++;
    printf("%-6s %s%s\n", $ok ? 'OK' : 'FALLA', $label, $detail !== '' ? " — {$detail}" : '');
}
function req(string $method, string $uri, array $post = [], string $user = '2'): array
{
    global $runner;
    $p = proc_open([PHP_BINARY, $runner, $method, $uri, json_encode($post ?: new stdClass()), $user], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    $out = stream_get_contents($pipes[1]);
    stream_get_contents($pipes[2]);
    proc_close($p);
    $pos = strrpos($out, '@@SMOKE@@');
    $meta = $pos === false ? [] : (json_decode(substr($out, $pos + 9), true) ?: []);
    $body = base64_decode($meta['output'] ?? '');
    return [$meta['status'] ?? null, json_decode($body, true), $body, $meta];
}
$perms = fn(int $role) => $pdo->query("SELECT permission_id FROM role_permissions WHERE role_id = {$role} ORDER BY permission_id")->fetchAll(PDO::FETCH_COLUMN);
$ids = $pdo->query("SELECT code, id FROM permissions")->fetchAll(PDO::FETCH_KEY_PAIR);
check('migración 003 aplicada en la copia', isset($ids['CATALOG_VIEW'], $ids['CATALOG_EDIT'], $ids['CATALOG_DELETE'], $ids['CATALOG_CREATE']));
$before2 = $perms(2);
$before3 = $perms(3);
$role2User = $pdo->query('SELECT role_id FROM users WHERE id = 1')->fetchColumn();
$grant = ['ROLE_VIEW', 'ROLE_EDIT', 'USER_VIEW', 'USER_EDIT'];
try {
    $ins = $pdo->prepare('INSERT IGNORE INTO role_permissions (role_id, permission_id) VALUES (2, :p)');
    foreach ($grant as $g) {
        $ins->execute(['p' => $ids[$g]]);
    }
    [$st] = req('GET', '/offices');   // Fase 13: /groups se retiró; se usa un catálogo vigente
    check('ROLE_VIEW sin CATALOG_VIEW: /offices no accesible', !in_array($st, [null, 200], true), "status {$st}");
    [$st, $j] = req('POST', '/api/offices/guardar', ['code' => 'ZZ', 'name' => 'ZZ']);
    check('ROLE_EDIT sin CATALOG_EDIT: guardar oficina → 403', $st === 403 && ($j['success'] ?? null) === false, "status {$st}");
    [$st, $j] = req('POST', '/api/roles/actualizar/2', ['permissions' => array_merge($perms(2), [$ids['USER_CREATE']])]);
    check('editar la matriz de su propio rol → 403', $st === 403 && $perms(2) === array_values(array_unique(array_merge($before2, array_map(fn($g) => $ids[$g], $grant)))) || ($st === 403 && !in_array($ids['USER_CREATE'], $perms(2))), "status {$st}");
    [$st] = req('POST', '/api/roles/actualizar/1', ['permissions' => [1]]);
    check('editar la matriz del rol 1 → 403', $st === 403, "status {$st}");
    [$st, $j] = req('POST', '/api/roles/actualizar/3', ['permissions' => $before3]);
    check('editar la matriz de otro rol (3) con ROLE_EDIT → permitido', ($j['success'] ?? null) === true && $perms(3) === $before3, "status {$st}");
    [$st] = req('POST', '/api/users/actualizar/1', ['username' => 'admin', 'email' => 'admin@invent.com', 'full_name' => 'X', 'role_id' => 1, 'status' => 1]);
    check('modificar a un usuario del rol 1 → 403', $st === 403, "status {$st}");
    [$st] = req('POST', '/api/users/actualizar/2', ['username' => '123456789', 'email' => 'x@x.com', 'full_name' => 'X', 'role_id' => 1, 'status' => 1]);
    check('asignarse el rol 1 → 403', $st === 403 && (int)$pdo->query('SELECT role_id FROM users WHERE id = 2')->fetchColumn() === 2, "status {$st}");
    [$st, , $html] = req('GET', '/offices', [], '1');
    check('rol 1 sigue entrando a catálogos', in_array($st, [null, 200], true) && stripos($html, '</html>') !== false, "status {$st}");
    [$st, $j] = req('GET', '/api/responsibles/lookup?q=a');
    check('rol 2 sigue usando las búsquedas del formulario de bienes', $st === 200 && is_array($j), "status {$st}");
} finally {
    $pdo->exec('DELETE FROM role_permissions WHERE role_id = 2');
    $re = $pdo->prepare('INSERT INTO role_permissions (role_id, permission_id) VALUES (2, :p)');
    foreach ($before2 as $p) {
        $re->execute(['p' => $p]);
    }
}
// §2.4 · el usuario, su estado y sus permisos se revalidan en cada petición
$u2 = $pdo->query('SELECT role_id, status, deleted_at, updated_at FROM users WHERE id = 2')->fetch(PDO::FETCH_ASSOC);
$setU2 = fn(string $set) => $pdo->exec("UPDATE users SET {$set}, updated_at = updated_at WHERE id = 2");
try {
    putenv('SMOKE_SESSION_PERMS=DASHBOARD_VIEW,ASSET_VIEW,CATALOG_VIEW');
    [$st] = req('GET', '/offices');   // Fase 13: /groups se retiró; se usa un catálogo vigente
    check('§2.4 sesión con CATALOG_VIEW que el rol ya no tiene → sin acceso', !in_array($st, [null, 200], true), "status {$st}");
    putenv('SMOKE_SESSION_PERMS=DASHBOARD_VIEW,ASSET_VIEW,ASSET_CREATE');
    $setU2('role_id = 3');
    [$st] = req('POST', '/api/bienes/guardar', ['custom_code' => 'ZZ-AUTHZ']);
    check('§2.4 cambio de rol (2 → 3, sin ASSET_CREATE) rige de inmediato → 403', $st === 403, "status {$st}");
    putenv('SMOKE_SESSION_PERMS');
    $setU2('role_id = ' . (int)$u2['role_id']);
    [$st, , $body, $meta] = req('GET', '/bienes');
    check('§2.4 usuario activo sigue entrando', in_array($st, [null, 200], true) && ($meta['session_user_id'] ?? null) == 2, "status {$st}");
    $setU2('status = 0');
    [$st, , $body, $meta] = req('GET', '/bienes');
    check('§2.4 usuario desactivado con sesión abierta → fuera', $body === '' && ($meta['session_user_id'] ?? null) === null, "status {$st}");
    $setU2('status = ' . (int)$u2['status'] . ', deleted_at = NOW()');
    [$st, , $body, $meta] = req('GET', '/api/bienes/detalle/10');
    check('§2.4 usuario eliminado con sesión abierta → fuera', ($meta['session_user_id'] ?? null) === null, "status {$st}");
} finally {
    putenv('SMOKE_SESSION_PERMS');
    $pdo->prepare('UPDATE users SET role_id = :r, status = :s, deleted_at = :d, updated_at = :u WHERE id = 2')
        ->execute(['r' => $u2['role_id'], 's' => $u2['status'], 'd' => $u2['deleted_at'], 'u' => $u2['updated_at']]);
}
check('usuario 2 restaurado', $pdo->query('SELECT role_id, status, deleted_at, updated_at FROM users WHERE id = 2')->fetch(PDO::FETCH_ASSOC) == $u2);

check('permisos del rol 2 restaurados', $perms(2) === $before2);
check('permisos del rol 3 intactos', $perms(3) === $before3);
check('rol del usuario 1 intacto', (int)$pdo->query('SELECT role_id FROM users WHERE id = 1')->fetchColumn() === (int)$role2User);
echo $fails ? "\n{$fails} FALLA(S)\n" : "\nTodas las pruebas de autorización OK\n";
exit($fails ? 1 : 0);
