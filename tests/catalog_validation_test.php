<?php
/**
 * Fase 2 · Validación de servidor en catálogos y usuarios. Contra db_patrimonio_test (vía smoke_runner).
 *   php tests/catalog_validation_test.php
 * Longitudes según el esquema, estado 0/1, DNI, correo, oficina existente, listas cerradas contables y
 * conservación de level / element_desc al editar una cuenta. Deja la copia como estaba.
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
function req(string $uri, array $post): array
{
    $p = proc_open([PHP_BINARY, __DIR__ . '/smoke_runner.php', 'POST', $uri, json_encode($post), '1'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    $out = stream_get_contents($pipes[1]);
    stream_get_contents($pipes[2]);
    proc_close($p);
    $meta = json_decode(substr($out, strrpos($out, '@@SMOKE@@') + 9), true) ?: [];
    return [$meta['status'] ?? null, json_decode(base64_decode($meta['output'] ?? ''), true)];
}
$one = function (string $sql, array $p = []) use ($pdo) { $s = $pdo->prepare($sql); $s->execute($p); return $s->fetchColumn(); };

$tag = 'ZZF2' . strtoupper(bin2hex(random_bytes(2)));
$tables = ['groups' => 'code', 'offices' => 'code', 'discharge_reasons' => 'code', 'responsibles' => 'dni', 'cost_centers' => 'code',
           'accounting_accounts' => 'code', 'users' => 'username'];
$created = fn() => array_sum(array_map(fn($t, $c) => (int)$one("SELECT COUNT(*) FROM `{$t}` WHERE `{$c}` LIKE :t", ['t' => "{$tag}%"]), array_keys($tables), $tables));
$office = (int)$one('SELECT id FROM offices WHERE deleted_at IS NULL AND status = 1 ORDER BY id LIMIT 1');
$account = $pdo->query("SELECT * FROM accounting_accounts WHERE level > 1 AND IFNULL(element_desc, '') <> '' AND deleted_at IS NULL ORDER BY id LIMIT 1")->fetch(PDO::FETCH_ASSOC);
$user1 = $pdo->query('SELECT * FROM users WHERE id = 1')->fetch(PDO::FETCH_ASSOC);
check('precondición: oficina activa, cuenta con nivel > 1 y descripción de elemento, usuario 1', $office > 0 && $account && $user1);

$resp = ['names' => 'PRUEBA', 'surnames' => 'FASE DOS', 'office_id' => $office, 'status' => 1];
$cases = [
    // [ruta, datos, descripción]
    ['/api/groups/guardar', ['code' => $tag . str_repeat('9', 50), 'description' => 'PRUEBA'], 'grupo con código de 58 caracteres (máx. 50)'],
    ['/api/groups/guardar', ['code' => $tag, 'description' => str_repeat('D', 151)], 'grupo con descripción de 151 (máx. 150)'],
    ['/api/groups/guardar', ['code' => $tag, 'description' => 'PRUEBA', 'status' => 5], 'grupo con estado 5'],
    ['/api/offices/guardar', ['code' => $tag, 'name' => str_repeat('N', 151)], 'oficina con nombre de 151 (máx. 150)'],
    ['/api/discharge-reasons/guardar', ['code' => $tag . str_repeat('X', 17), 'name' => 'PRUEBA'], 'motivo de baja con código de 25 (máx. 20)'],
    ['/api/responsibles/guardar', $resp + ['dni' => '1234567'], 'responsable con DNI numérico de 7 dígitos'],
    ['/api/responsibles/guardar', $resp + ['dni' => '12-345'], 'responsable con DNI con símbolos'],
    ['/api/responsibles/guardar', $resp + ['dni' => $tag, 'email' => 'no-es-correo'], 'responsable con correo inválido'],
    ['/api/responsibles/guardar', array_merge($resp, ['dni' => $tag, 'office_id' => 999999]), 'responsable con oficina inexistente'],
    ['/api/cost-centers/guardar', ['code' => $tag, 'name' => 'PRUEBA', 'cost_type' => 'X'], 'centro de costo con tipo X (I/D/R)'],
    ['/api/asset-accounts/guardar', ['code' => $tag, 'name' => 'PRUEBA', 'balance_type' => 'Z'], 'cuenta con tipo de saldo Z (D/H)'],
    ['/api/asset-accounts/guardar', ['code' => $tag, 'name' => 'PRUEBA', 'account_type' => 'Otro'], 'cuenta con tipo Otro (Movimiento/Título)'],
    ['/api/asset-accounts/guardar', ['code' => $tag, 'name' => 'PRUEBA', 'requires_cost_center' => 'Quizá'], 'cuenta con "requiere CC" Quizá (No/Sí)'],
    ['/api/users/guardar', ['username' => $tag, 'email' => 'correo-malo', 'password' => 'Prueba#2026x', 'full_name' => 'PRUEBA', 'role_id' => 2], 'usuario con correo inválido'],
    ['/api/users/guardar', ['username' => $tag, 'email' => 'zz@prueba.pe', 'password' => 'Prueba#2026x', 'full_name' => str_repeat('F', 151), 'role_id' => 2], 'usuario con nombre de 151 (máx. 150)'],
    ['/api/users/actualizar/1', ['username' => $user1['username'], 'email' => 'correo-malo', 'full_name' => $user1['full_name'],
        'role_id' => $user1['role_id'], 'status' => $user1['status']], 'editar usuario con correo inválido'],
];

try {
    foreach ($cases as [$uri, $data, $label]) {
        [$st, $j] = req($uri, $data);
        check("Fase 2 {$label} → 422", $st === 422 && ($j['success'] ?? null) === false, "status {$st}");
    }
    check('Fase 2 ningún registro inválido quedó guardado', $created() === 0);
    check('Fase 2 el correo del usuario 1 no cambió', $one('SELECT email FROM users WHERE id = 1') === $user1['email']);

    // Válidos: se aceptan
    [$st, $j] = req('/api/groups/guardar', ['code' => $tag, 'description' => 'PRUEBA FASE 2', 'status' => 1]);
    check('Fase 2 grupo válido → registrado', ($j['success'] ?? null) === true, "status {$st}");
    [$st, $j] = req('/api/responsibles/guardar', $resp + ['dni' => $tag, 'email' => 'prueba.fase2@epsrioja.com.pe']);
    check('Fase 2 responsable con código alfanumérico y correo válido → registrado', ($j['success'] ?? null) === true, "status {$st}");
    [$st, $j] = req('/api/cost-centers/guardar', ['code' => $tag, 'name' => 'PRUEBA', 'cost_type' => 'I']);
    check('Fase 2 centro de costo tipo I → registrado', ($j['success'] ?? null) === true, "status {$st}");

    // Editar una cuenta sin enviar level / element_desc (como el formulario) los conserva
    [$st, $j] = req("/api/asset-accounts/actualizar/{$account['id']}", ['code' => $account['code'], 'name' => $account['name'],
        'parent_code' => $account['parent_code'], 'balance_type' => $account['balance_type'] ?: 'D',
        'account_type' => $account['account_type'] ?: 'Movimiento', 'requires_cost_center' => $account['requires_cost_center'] ?: 'No',
        'status' => $account['status']]);
    $after = $pdo->query("SELECT level, element_desc FROM accounting_accounts WHERE id = {$account['id']}")->fetch(PDO::FETCH_ASSOC);
    check('Fase 2 editar cuenta sin level/element_desc → se conservan', ($j['success'] ?? null) === true
        && (int)$after['level'] === (int)$account['level'] && $after['element_desc'] === $account['element_desc'],
        "antes {$account['level']}/{$account['element_desc']}, después {$after['level']}/{$after['element_desc']}");
} finally {
    foreach ($tables as $t => $c) {
        $pdo->prepare("DELETE FROM `{$t}` WHERE `{$c}` LIKE :t")->execute(['t' => "{$tag}%"]);
    }
    $cols = array_keys($account);
    $pdo->prepare('UPDATE accounting_accounts SET ' . implode(', ', array_map(fn($c) => "`{$c}` = :{$c}", $cols)) . ' WHERE id = :id_ref')
        ->execute($account + ['id_ref' => $account['id']]);
}
check('final: sin registros de prueba', $created() === 0);
check('final: cuenta contable idéntica a la inicial', $pdo->query("SELECT * FROM accounting_accounts WHERE id = {$account['id']}")->fetch(PDO::FETCH_ASSOC) == $account);

echo $fails ? "\n{$fails} FALLA(S)\n" : "\nTodas las pruebas de validación de catálogos OK\n";
exit($fails ? 1 : 0);
