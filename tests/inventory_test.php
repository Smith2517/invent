<?php
/**
 * §3.2 / §1.7 / HA-04 · Toma de inventario. Contra db_patrimonio_test (vía smoke_runner). PHP CLI.
 *   php tests/inventory_test.php
 * Campaña abierta obligatoria, movimientos desde campo, Faltante sin tocar el padrón, Chatarra en
 * estadísticas y length acotado. Deja la copia como estaba (bien 10, verificaciones, movimientos, campaña temporal).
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
function req(string $method, string $uri, array $post = [], string $user = '1'): array
{
    $p = proc_open([PHP_BINARY, __DIR__ . '/smoke_runner.php', $method, $uri, json_encode($post ?: new stdClass()), $user], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    $out = stream_get_contents($pipes[1]);
    stream_get_contents($pipes[2]);
    proc_close($p);
    $meta = json_decode(substr($out, strrpos($out, '@@SMOKE@@') + 9), true) ?: [];
    return [$meta['status'] ?? null, json_decode(base64_decode($meta['output'] ?? ''), true)];
}
$one = function (string $sql, array $p = []) use ($pdo) { $s = $pdo->prepare($sql); $s->execute($p); return $s->fetchColumn(); };

$assetId = 10;
$asset0 = $pdo->query("SELECT office_id, responsible_id, location_id, asset_status, main_photo, updated_at FROM assets WHERE id = {$assetId}")->fetch(PDO::FETCH_ASSOC);
$otherOffice = (int)$one('SELECT id FROM offices WHERE id <> :o AND deleted_at IS NULL ORDER BY id LIMIT 1', ['o' => $asset0['office_id']]);
$otherResp = (int)$one('SELECT id FROM responsibles WHERE id <> :r AND deleted_at IS NULL ORDER BY id LIMIT 1', ['r' => $asset0['responsible_id']]);
$maxMov = (int)$one('SELECT COALESCE(MAX(id), 0) FROM movements');
$maxVer = (int)$one('SELECT COALESCE(MAX(id), 0) FROM inventory_verifications');
$maxHist = (int)$one('SELECT COALESCE(MAX(id), 0) FROM inventory_verification_history');   // Fase 4
$verBefore = $pdo->query("SELECT * FROM inventory_verifications WHERE asset_id = {$assetId}")->fetchAll(PDO::FETCH_ASSOC);
$openId = (int)$one("SELECT id FROM inventory_campaigns WHERE status = 'OPEN' ORDER BY id LIMIT 1");
check('precondición: hay una campaña abierta en la copia', $openId > 0);
$closedId = null;

try {
    $pdo->exec("INSERT INTO inventory_campaigns (year, title, status, start_date, end_date) VALUES (2098, 'PRUEBA CERRADA', 'CLOSED', '2098-01-01', '2098-12-31')");
    $closedId = (int)$pdo->lastInsertId();
    $base = ['asset_id' => $assetId, 'found' => 1, 'asset_status' => 'Bueno'];

    [$st, $j] = req('POST', '/api/inventario/verificar', $base + ['campaign_id' => $closedId]);
    check('§3.2 verificar en campaña CERRADA → 422', $st === 422 && ($j['success'] ?? null) === false, "status {$st}");
    [$st] = req('POST', '/api/inventario/verificar', $base + ['campaign_id' => 999999]);
    check('§3.2 verificar en campaña INEXISTENTE → 422', $st === 422, "status {$st}");
    [$st] = req('POST', '/api/inventario/revertir', ['campaign_id' => $closedId, 'asset_id' => $assetId]);
    check('§3.2 revertir en campaña CERRADA → 422', $st === 422, "status {$st}");
    check('§3.2 nada registrado en campañas no abiertas', (int)$one('SELECT COUNT(*) FROM inventory_verifications WHERE campaign_id IN (:a, 999999)', ['a' => $closedId]) === 0);

    // Faltante con otra oficina: no toca el padrón ni registra movimientos
    [$st, $j] = req('POST', '/api/inventario/verificar', ['campaign_id' => $openId, 'asset_id' => $assetId, 'found' => 0,
        'asset_status' => 'Malo', 'office_id' => $otherOffice, 'responsible_id' => $otherResp]);
    $a = $pdo->query("SELECT office_id, responsible_id, asset_status FROM assets WHERE id = {$assetId}")->fetch(PDO::FETCH_ASSOC);
    check('§3.2 FALTANTE: se registra la verificación', ($j['success'] ?? null) === true, "status {$st}");
    check('§3.2 FALTANTE: el padrón no cambia (oficina, custodio, estado)', (int)$a['office_id'] === (int)$asset0['office_id']
        && (int)$a['responsible_id'] === (int)$asset0['responsible_id'] && $a['asset_status'] === $asset0['asset_status']);
    check('§3.2 FALTANTE: sin movimientos', (int)$one('SELECT COUNT(*) FROM movements WHERE id > :m', ['m' => $maxMov]) === 0);

    // Encontrado, PARA REPARACION, con cambio de custodio y de oficina (Corrección Fase 15: «Chatarra» ya no es constatable)
    $chat0 = (int)($j['data']['stats']['status_para_reparacion'] ?? -1);
    [$st, $j] = req('POST', '/api/inventario/verificar', ['campaign_id' => $openId, 'asset_id' => $assetId, 'found' => 1,
        'asset_status' => 'Para Reparación', 'office_id' => $otherOffice, 'responsible_id' => $otherResp]);
    $movs = $pdo->query("SELECT movement_type, origin_responsible_id, target_responsible_id, origin_office_id, target_office_id, observations
                         FROM movements WHERE id > {$maxMov} ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
    $types = array_column($movs, 'movement_type');
    check('§3.2 cambio de custodio en campo → movimiento "Cambio Responsable"', in_array('Cambio Responsable', $types, true));
    check('§3.2 cambio de oficina en campo → movimiento "Cambio Ubicacion"', in_array('Cambio Ubicacion', $types, true));
    $mr = $movs[array_search('Cambio Responsable', $types, true)] ?? [];
    check('§3.2 movimiento con origen y destino correctos', (int)($mr['origin_responsible_id'] ?? 0) === (int)$asset0['responsible_id'] && (int)($mr['target_responsible_id'] ?? 0) === $otherResp
        && strpos((string)($mr['observations'] ?? ''), "campaña {$openId}") !== false);
    check('§1.7 PARA REPARACION cuenta en las estadísticas', (int)($j['data']['stats']['status_para_reparacion'] ?? -1) === $chat0 + 1, "antes {$chat0}, ahora " . ($j['data']['stats']['status_para_reparacion'] ?? '?'));
    $again = count($movs);
    req('POST', '/api/inventario/verificar', ['campaign_id' => $openId, 'asset_id' => $assetId, 'found' => 1,
        'asset_status' => 'Para Reparación', 'office_id' => $otherOffice, 'responsible_id' => $otherResp]);
    check('§3.2 re-verificar sin cambios no duplica movimientos', (int)$one('SELECT COUNT(*) FROM movements WHERE id > :m', ['m' => $maxMov]) === $again);

    // Fase 2 · verificación con valores inválidos o referencias inexistentes: 422 y nada registrado
    $verAntes = (int)$one('SELECT COUNT(*) FROM inventory_verifications');
    $invalid = [
        'found no numérico'          => ['found' => 'abc'],
        'found fuera de 0/1'         => ['found' => 2],
        'estado inexistente'         => ['asset_status' => 'Excelente'],
        'oficina inexistente'        => ['office_id' => 999999],
        'responsable inexistente'    => ['responsible_id' => 999999],
    ];
    foreach ($invalid as $label => $override) {
        [$st] = req('POST', '/api/inventario/verificar', array_merge(['campaign_id' => $openId, 'asset_id' => $assetId, 'found' => 1, 'asset_status' => 'Bueno'], $override));
        check("Fase 2 verificar con {$label} → 422", $st === 422, "status {$st}");
    }
    [$st, $j] = req('POST', '/api/inventario/verificar', ['campaign_id' => $openId, 'asset_id' => 999999, 'found' => 1, 'asset_status' => 'Bueno']);
    check('Fase 2 verificar un bien inexistente → error controlado', ($j['success'] ?? null) === false, "status {$st}");
    check('Fase 2 ninguna verificación inválida quedó registrada', (int)$one('SELECT COUNT(*) FROM inventory_verifications') === $verAntes);

    // Fase 2 · creación de campaña
    foreach (['sin fecha de inicio' => ['start_date' => ''], 'fecha imposible' => ['start_date' => '2097-02-30'],
              'título de 151 caracteres' => ['title' => str_repeat('T', 151)]] as $label => $override) {
        [$st] = req('POST', '/api/inventario/campana/crear', array_merge(['year' => 2097, 'title' => 'PRUEBA FASE 2', 'start_date' => '2097-01-01'], $override));
        check("Fase 2 crear campaña {$label} → 422", $st === 422, "status {$st}");
    }
    check('Fase 2 campañas inválidas no se registran', (int)$one('SELECT COUNT(*) FROM inventory_campaigns WHERE year = 2097') === 0);
    [$st, $j] = req('POST', '/api/inventario/campana/crear', ['year' => 2097, 'title' => 'PRUEBA FASE 2', 'start_date' => '2097-01-01']);
    $camp = $pdo->query('SELECT status, start_date, created_by FROM inventory_campaigns WHERE year = 2097')->fetch(PDO::FETCH_ASSOC);
    check('Fase 2 crear campaña válida → OPEN con fecha y creador', ($j['success'] ?? null) === true && $camp
        && $camp['status'] === 'OPEN' && $camp['start_date'] === '2097-01-01' && (int)$camp['created_by'] === 1, "status {$st}");
    [$st, $j] = req('POST', '/api/inventario/campana/crear', ['year' => 2097, 'title' => 'DUPLICADA', 'start_date' => '2097-01-01']);
    check('Fase 2 segunda campaña del mismo año → rechazada', ($j['success'] ?? null) === false && (int)$one('SELECT COUNT(*) FROM inventory_campaigns WHERE year = 2097') === 1);

    // length del padrón de inventario
    foreach ([-1, 0, 100000] as $len) {
        [$st, $j] = req('GET', "/api/inventario/datatable?campaign_id={$openId}&draw=1&start=-5&length={$len}");
        check("§3.2 length={$len}, start=-5 → respuesta válida acotada a 500", is_array($j) && !isset($j['error']) && isset($j['data']) && count($j['data']) <= 500, 'filas ' . (is_array($j['data'] ?? null) ? count($j['data']) : '?'));
    }
    [$st, $j] = req('GET', "/api/inventario/datatable?campaign_id={$openId}&draw=1&start=0&length=10");
    check('§3.2 length=10 → 10 filas', is_array($j['data'] ?? null) && count($j['data']) === 10);
} finally {
    $pdo->exec("DELETE FROM movements WHERE id > {$maxMov}");
    $pdo->exec("DELETE FROM inventory_verification_history WHERE id > {$maxHist}");   // Fase 4: versiones creadas por esta prueba
    $pdo->exec("DELETE FROM inventory_verifications WHERE id > {$maxVer} OR asset_id = {$assetId}");
    $ins = $pdo->prepare('INSERT INTO inventory_verifications (' . implode(',', array_map(fn($k) => "`{$k}`", array_keys($verBefore[0] ?? ['id' => 0]))) . ') VALUES (' . implode(',', array_map(fn($k) => ":{$k}", array_keys($verBefore[0] ?? ['id' => 0]))) . ')');
    foreach ($verBefore as $v) {
        $ins->execute($v);
    }
    $pdo->prepare('UPDATE assets SET office_id = :o, responsible_id = :r, location_id = :l, asset_status = :s, main_photo = :p, updated_at = :u WHERE id = :id')
        ->execute(['o' => $asset0['office_id'], 'r' => $asset0['responsible_id'], 'l' => $asset0['location_id'], 's' => $asset0['asset_status'],
                   'p' => $asset0['main_photo'], 'u' => $asset0['updated_at'], 'id' => $assetId]);
    if ($closedId) {
        $pdo->exec("DELETE FROM inventory_campaigns WHERE id = {$closedId}");
    }
    $pdo->exec('DELETE FROM inventory_campaigns WHERE year = 2097');
}
$a = $pdo->query("SELECT office_id, responsible_id, location_id, asset_status, main_photo, updated_at FROM assets WHERE id = {$assetId}")->fetch(PDO::FETCH_ASSOC);
check('final: bien 10 restaurado', $a == $asset0);
check('final: verificaciones y movimientos restaurados', (int)$one('SELECT COUNT(*) FROM movements WHERE id > :m', ['m' => $maxMov]) === 0
    && $pdo->query("SELECT * FROM inventory_verifications WHERE asset_id = {$assetId}")->fetchAll(PDO::FETCH_ASSOC) == $verBefore);

echo $fails ? "\n{$fails} FALLA(S)\n" : "\nTodas las pruebas de toma de inventario OK\n";
exit($fails ? 1 : 0);
