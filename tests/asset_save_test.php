<?php
/**
 * §3.4 / §3.5 · Alta y edición de bienes: validación de servidor y transacciones. Contra db_patrimonio_test.
 *   php tests/asset_save_test.php
 * Para probar el rollback se crea un trigger TEMPORAL en la copia que hace fallar el INSERT en `movements`;
 * se elimina al final. Deja la copia como estaba (bien 10, bienes y movimientos de prueba borrados).
 */
$root = dirname(__DIR__);
require_once "{$root}/database/tools/_guard.php";
[$pdo] = guard_connect([__FILE__]);   // sólo db_patrimonio_test
// Fase 5: el historial de movimientos es de sólo inserción (triggers); la limpieza de la copia usa la sesión de mantenimiento
$pdo->exec("SET @movimientos_mantenimiento = 'AUTORIZADO'");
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

$ref = $pdo->query('SELECT * FROM assets WHERE id = 10')->fetch(PDO::FETCH_ASSOC);
$otherResp = (int)$one('SELECT id FROM responsibles WHERE id <> :r AND deleted_at IS NULL ORDER BY id LIMIT 1', ['r' => $ref['responsible_id']]);
$maxMov = (int)$one('SELECT COALESCE(MAX(id), 0) FROM movements');
$maxAsset = (int)$one('SELECT COALESCE(MAX(id), 0) FROM assets');
$code = 'ZZTX' . bin2hex(random_bytes(3));
$base = ['custom_code' => $code, 'subgroup_id' => $ref['subgroup_id'], 'type' => 'PRUEBA TRANSACCION', 'entry_date' => '2026-10-02',
         'responsible_id' => $ref['responsible_id'], 'office_id' => $ref['office_id'], 'location_id' => $ref['location_id'],
         'funding_source_id' => $ref['funding_source_id'], 'asset_status' => 'Bueno'];
// Fase 2: oficina distinta de la del bien 10, marcada inactiva durante la prueba (se restaura en finally)
$inactiveOffice = (int)$one('SELECT id FROM offices WHERE id <> :o AND deleted_at IS NULL ORDER BY id LIMIT 1', ['o' => $ref['office_id']]);
$inactiveStatus = (int)$one('SELECT status FROM offices WHERE id = :o', ['o' => $inactiveOffice]);
$refOfficeStatus = (int)$one('SELECT status FROM offices WHERE id = :o', ['o' => $ref['office_id']]);
$pdo->exec("UPDATE offices SET status = 0 WHERE id = {$inactiveOffice}");
$noAsset = fn() => (int)$one('SELECT COUNT(*) FROM assets WHERE custom_code = :c', ['c' => $code]) === 0;

try {
    // §3.5 validación de servidor (alta)
    $bad = [
        'estado inexistente'          => ['asset_status' => 'Excelente'],
        'fecha imposible 2026-02-30'  => ['entry_date' => '2026-02-30'],
        'fecha con otro formato'      => ['entry_date' => '02/10/2026'],
        'fecha opcional inválida'     => ['acquisition_date' => '2026-13-01'],
        'oficina inexistente'         => ['office_id' => 999999],
        'subgrupo inexistente'        => ['subgroup_id' => 999999],
        'costo histórico negativo'    => ['historical_cost' => '-10'],
        'importe no numérico'         => ['book_value' => 'abc'],
        'porcentaje 150'              => ['depreciation_percentage' => '150'],
        'vida útil 500'               => ['useful_life' => 500],
        'serie de 101 caracteres'     => ['serial_number' => str_repeat('S', 101)],
        // Fase 2
        'importe con 3 decimales'     => ['historical_cost' => '10.125'],
        'importe fuera de DECIMAL(15,2)' => ['historical_cost' => '99999999999999'],
        'valor neto no numérico'      => ['net_value' => '1e5'],
        'porcentaje con 3 decimales'  => ['depreciation_percentage' => '10.555'],
        'fecha de ingreso futura'     => ['entry_date' => '2099-01-01'],
        'fecha de adquisición 1850'   => ['acquisition_date' => '1850-01-01'],
        'fecha de baja futura'        => ['discharge_date' => '2099-01-01'],
        'entrega antes de adquisición' => ['acquisition_date' => '2026-05-01', 'delivery_date' => '2026-04-01'],
        'baja antes del ingreso'      => ['discharge_date' => '2026-01-01'],
        'estado vacío'                => ['asset_status' => ''],
        'denominación de 256'         => ['type' => str_repeat('D', 256)],
        'oficina inactiva'            => ['office_id' => $inactiveOffice],
        'local inexistente'           => ['location_id' => 999999],
        'fuente inexistente'          => ['funding_source_id' => 999999],
    ];
    foreach ($bad as $label => $override) {
        [$st, $j] = req('/api/bienes/guardar', array_merge($base, $override));
        check("§3.5 alta rechazada: {$label} → 422", $st === 422 && ($j['success'] ?? null) === false && $noAsset(), "status {$st}");
    }
    [$st, $j] = req('/api/bienes/guardar', $base + ['net_value' => '-52.89', 'historical_cost' => '1500.50']);
    $newId = (int)$one('SELECT id FROM assets WHERE custom_code = :c', ['c' => $code]);
    check('§3.5 alta válida (valor neto negativo admitido) → registrada', ($j['success'] ?? null) === true && $newId > 0, "status {$st}");
    check('§3.4 alta válida → movimiento de Alta', (int)$one("SELECT COUNT(*) FROM movements WHERE asset_id = :a AND movement_type = 'Alta'", ['a' => $newId]) === 1);
    if ($newId) {
        $pdo->exec("DELETE FROM movements WHERE asset_id = {$newId}");
        $pdo->exec("DELETE FROM assets WHERE id = {$newId}");
    }

    // §3.4 transacción del alta: si falla el movimiento, no queda el bien
    $pdo->exec("CREATE TRIGGER zz_prueba_tx BEFORE INSERT ON movements FOR EACH ROW
                BEGIN IF NEW.observations LIKE 'Registro inicial%' OR NEW.observations LIKE 'Reasignación%' THEN
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'fallo forzado (prueba)'; END IF; END");
    [$st, $j] = req('/api/bienes/guardar', $base);
    check('§3.4 alta con fallo en el movimiento → error controlado', ($j['success'] ?? null) === false, "status {$st}");
    check('§3.4 alta con fallo → el bien NO queda registrado (rollback)', $noAsset());
    check('§3.4 el error no expone el detalle SQL', strpos(json_encode($j), 'fallo forzado') === false);

    // §3.4 transacción de la edición: cambio de custodio con fallo en el movimiento → nada cambia
    $edit = array_intersect_key($ref, array_flip(['custom_code', 'subgroup_id', 'type', 'entry_date', 'useful_life', 'asset_status',
        'office_id', 'location_id', 'funding_source_id'])) + ['responsible_id' => $otherResp];
    [$st, $j] = req('/api/bienes/actualizar/10', $edit);
    $now = $pdo->query('SELECT responsible_id, updated_at FROM assets WHERE id = 10')->fetch(PDO::FETCH_ASSOC);
    check('§3.4 edición con fallo en el movimiento → error controlado', ($j['success'] ?? null) === false, "status {$st}");
    check('§3.4 edición con fallo → el bien NO cambia (rollback)', (int)$now['responsible_id'] === (int)$ref['responsible_id'] && $now['updated_at'] === $ref['updated_at']);
    $pdo->exec('DROP TRIGGER IF EXISTS zz_prueba_tx');

    // §3.5 validación de servidor (edición)
    [$st] = req('/api/bienes/actualizar/10', array_merge($edit, ['responsible_id' => $ref['responsible_id'], 'entry_date' => '2026-02-31']));
    check('§3.5 edición con fecha inválida → 422', $st === 422, "status {$st}");
    [$st] = req('/api/bienes/actualizar/10', array_merge($edit, ['responsible_id' => 999999]));
    check('§3.5 edición con custodio inexistente → 422', $st === 422, "status {$st}");
    // Fase 2 · edición: reglas nuevas sólo para valores que cambian
    [$st] = req('/api/bienes/actualizar/10', array_merge($edit, ['responsible_id' => $ref['responsible_id'], 'office_id' => $inactiveOffice]));
    check('Fase 2 edición: cambiar a oficina inactiva → 422', $st === 422, "status {$st}");
    [$st] = req('/api/bienes/actualizar/10', array_merge($edit, ['responsible_id' => $ref['responsible_id'], 'entry_date' => '2099-12-31']));
    check('Fase 2 edición: fecha de ingreso futura → 422', $st === 422, "status {$st}");
    [$st] = req('/api/bienes/actualizar/10', array_merge($edit, ['responsible_id' => $ref['responsible_id'], 'historical_cost' => '1.999']));
    check('Fase 2 edición: importe con 3 decimales → 422', $st === 422, "status {$st}");
    $pdo->exec("UPDATE offices SET status = 0 WHERE id = {$ref['office_id']}");
    [$st, $j] = req('/api/bienes/actualizar/10', array_merge($edit, ['responsible_id' => $ref['responsible_id']]));
    $pdo->exec("UPDATE offices SET status = {$refOfficeStatus} WHERE id = {$ref['office_id']}");
    check('Fase 2 edición: conservar su oficina aunque hoy esté inactiva → se acepta', ($j['success'] ?? null) === true, "status {$st}");
    check('ningún movimiento de prueba quedó registrado', (int)$one('SELECT COUNT(*) FROM movements WHERE id > :m', ['m' => $maxMov]) === 0);
} finally {
    $pdo->exec('DROP TRIGGER IF EXISTS zz_prueba_tx');
    $pdo->exec("UPDATE offices SET status = {$inactiveStatus} WHERE id = {$inactiveOffice}");
    $pdo->exec("UPDATE offices SET status = {$refOfficeStatus} WHERE id = {$ref['office_id']}");
    $pdo->exec("DELETE FROM movements WHERE id > {$maxMov}");
    $pdo->prepare('DELETE FROM assets WHERE custom_code = :c')->execute(['c' => $code]);
    $cols = array_keys($ref);
    $pdo->prepare('UPDATE assets SET ' . implode(', ', array_map(fn($c) => "`{$c}` = :{$c}", $cols)) . ' WHERE id = :id_ref')
        ->execute($ref + ['id_ref' => 10]);
}
check('final: bien 10 idéntico al inicial', $pdo->query('SELECT * FROM assets WHERE id = 10')->fetch(PDO::FETCH_ASSOC) == $ref);
check('final: sin triggers de prueba', (int)$one("SELECT COUNT(*) FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = DATABASE() AND TRIGGER_NAME = 'zz_prueba_tx'") === 0);

echo $fails ? "\n{$fails} FALLA(S)\n" : "\nTodas las pruebas de alta y edición OK\n";
exit($fails ? 1 : 0);
