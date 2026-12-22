<?php
/**
 * Fase 2 · Validación de servidor en catálogos y usuarios. Contra db_patrimonio_test (vía smoke_runner).
 *   php tests/catalog_validation_test.php
 * Longitudes según el esquema, estado 0/1, DNI, correo y oficina existente. Deja la copia como estaba.
 * Fase 13: los catálogos administrativos de AVALON (grupos, centros de costo, plan de cuentas…) ya no tienen pantallas
 * ni APIs: sus casos se sustituyeron por un catálogo vigente (oficinas) y se comprueba que sus rutas ya no existen (404).
 * Fase 14: sus tablas se eliminaron (migraciones 010 y 012); se comprueba que ya no existen.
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
$tables = ['offices' => 'code', 'discharge_reasons' => 'code', 'responsibles' => 'dni', 'users' => 'username'];
$created = fn() => array_sum(array_map(fn($t, $c) => (int)$one("SELECT COUNT(*) FROM `{$t}` WHERE `{$c}` LIKE :t", ['t' => "{$tag}%"]), array_keys($tables), $tables));
$office = (int)$one('SELECT id FROM offices WHERE deleted_at IS NULL AND status = 1 ORDER BY id LIMIT 1');

$user1 = $pdo->query('SELECT * FROM users WHERE id = 1')->fetch(PDO::FETCH_ASSOC);
check('precondición: oficina activa y usuario 1', $office > 0 && $user1);
$adminTables = fn() => (int)$one("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN
    ('groups', 'subgroups', 'funding_sources', 'cost_centers', 'accounting_accounts', 'asset_accounts', 'sunass_classes', 'archive_reasons')");

$resp = ['names' => 'PRUEBA', 'surnames' => 'FASE DOS', 'office_id' => $office, 'status' => 1];
$cases = [
    // [ruta, datos, descripción]
    ['/api/offices/guardar', ['code' => $tag . str_repeat('9', 50), 'name' => 'PRUEBA'], 'oficina con código de 58 caracteres (máx. 50)'],
    ['/api/offices/guardar', ['code' => $tag, 'name' => 'PRUEBA', 'status' => 5], 'oficina con estado 5'],
    ['/api/offices/guardar', ['code' => $tag, 'name' => str_repeat('N', 151)], 'oficina con nombre de 151 (máx. 150)'],
    ['/api/discharge-reasons/guardar', ['code' => $tag . str_repeat('X', 17), 'name' => 'PRUEBA'], 'motivo de baja con código de 25 (máx. 20)'],
    ['/api/responsibles/guardar', $resp + ['dni' => '1234567'], 'responsable con DNI numérico de 7 dígitos'],
    ['/api/responsibles/guardar', $resp + ['dni' => '12-345'], 'responsable con DNI con símbolos'],
    ['/api/responsibles/guardar', $resp + ['dni' => $tag, 'email' => 'no-es-correo'], 'responsable con correo inválido'],
    ['/api/responsibles/guardar', array_merge($resp, ['dni' => $tag, 'office_id' => 999999]), 'responsable con oficina inexistente'],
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
    [$st, $j] = req('/api/offices/guardar', ['code' => $tag, 'name' => 'PRUEBA FASE 2', 'status' => 1]);
    check('Fase 2 oficina válida → registrada', ($j['success'] ?? null) === true, "status {$st}");
    [$st, $j] = req('/api/responsibles/guardar', $resp + ['dni' => $tag, 'email' => 'prueba.fase2@epsrioja.com.pe']);
    check('Fase 2 responsable con código alfanumérico y correo válido → registrado', ($j['success'] ?? null) === true, "status {$st}");

    // Fase 13: las APIs de los catálogos administrativos de AVALON se retiraron (404) y no escriben nada
    foreach (['/api/groups/guardar' => ['code' => $tag, 'description' => 'X'], '/api/subgroups/guardar' => ['code' => $tag, 'description' => 'X'],
              '/api/funding-sources/guardar' => ['code' => $tag, 'name' => 'X'], '/api/cost-centers/guardar' => ['code' => $tag, 'name' => 'X', 'cost_type' => 'I'],
              '/api/asset-accounts/actualizar/1' => ['code' => $tag, 'name' => 'X'],
              '/api/sunass-classes/guardar' => ['code' => $tag, 'name' => 'X'], '/api/archive-reasons/guardar' => ['code' => $tag, 'name' => 'X']] as $uri => $data) {
        [$st] = req($uri, $data);
        check("Fase 13 {$uri} retirada → 404", $st === 404, "status {$st}");
    }
    check('Fase 14 las tablas de los catálogos administrativos y archive_reasons ya no existen', $adminTables() === 0);
} finally {
    foreach ($tables as $t => $c) {
        $pdo->prepare("DELETE FROM `{$t}` WHERE `{$c}` LIKE :t")->execute(['t' => "{$tag}%"]);
    }

}
check('final: sin registros de prueba', $created() === 0);


echo $fails ? "\n{$fails} FALLA(S)\n" : "\nTodas las pruebas de validación de catálogos OK\n";
exit($fails ? 1 : 0);
