<?php
/**
 * Fase 4 · Inventario físico anual: ciclo de vida de campañas (crear, editar, cerrar), verificaciones, duplicados y
 * concurrencia, QR / manual, anulación con historial, estadísticas por campaña, auditoría, permisos y CSRF.
 * Contra db_patrimonio_test (vía smoke_runner, red bloqueada). PHP CLI:
 *   C:\xampp\php\php.exe tests/inventory_campaign_test.php
 * Usa campañas temporales de los años 2091-2092 y los bienes 11 y 12; al final borra lo creado en la copia y
 * restaura esos bienes.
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
function req(string $method, string $uri, array $post = [], string $user = '1', array $env = []): array
{
    foreach ($env as $k => $v) {
        putenv("{$k}={$v}");
    }
    $p = proc_open([PHP_BINARY, __DIR__ . '/smoke_runner.php', $method, $uri, json_encode($post ?: new stdClass()), $user], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    $out = stream_get_contents($pipes[1]);
    stream_get_contents($pipes[2]);
    proc_close($p);
    foreach (array_keys($env) as $k) {
        putenv($k);
    }
    $meta = json_decode(substr($out, strrpos($out, '@@SMOKE@@') + 9), true) ?: [];
    $raw = base64_decode($meta['output'] ?? '');
    return [$meta['status'] ?? null, json_decode($raw, true), $raw];
}
$one = function (string $sql, array $p = []) use ($pdo) { $s = $pdo->prepare($sql); $s->execute($p); return $s->fetchColumn(); };
$campaign = fn(int $year) => $pdo->query("SELECT * FROM inventory_campaigns WHERE year = {$year}")->fetch(PDO::FETCH_ASSOC);
$assetRow = fn(int $id) => $pdo->query("SELECT * FROM assets WHERE id = {$id}")->fetch(PDO::FETCH_ASSOC);

$A = 11;
$B = 12;
$snapA = $assetRow($A);
$snapB = $assetRow($B);
$maxMov = (int)$one('SELECT COALESCE(MAX(id), 0) FROM movements');
$maxAudit = (int)$one('SELECT COALESCE(MAX(id), 0) FROM audit_logs');
$otherOffice = (int)$one('SELECT id FROM offices WHERE id <> :o AND deleted_at IS NULL AND status = 1 ORDER BY id LIMIT 1', ['o' => $snapB['office_id']]);
check('precondición: bienes 11 y 12 vigentes y sin campañas 2091/2092', $snapA && $snapB && !$snapA['deleted_at'] && !$snapB['deleted_at'] && !$campaign(2091) && !$campaign(2092));
$u2Role = (int)$one('SELECT role_id FROM users WHERE id = 2');
$tmpRole = 0;

try {
    // ── CAMPAÑAS: creación ───────────────────────────────────────────────────────────────────────
    $bad = [
        'año vacío'                 => ['year' => ''],
        'año no numérico'           => ['year' => 'abcd'],
        'año con texto ("2091abc")' => ['year' => '2091abc'],
        'año imposible (1999)'      => ['year' => '1999'],
        'año imposible (2101)'      => ['year' => '2101'],
        'fecha de inicio imposible' => ['start_date' => '2091-02-30'],
        'fin anterior al inicio'    => ['end_date' => '2090-12-31'],
        'título de 151 caracteres'  => ['title' => str_repeat('T', 151)],
        'año ya existente (2026)'   => ['year' => '2026'],
    ];
    foreach ($bad as $label => $over) {
        [$st] = req('POST', '/api/inventario/campana/crear', array_merge(['year' => '2091', 'title' => 'PRUEBA F4', 'start_date' => '2091-01-02'], $over));
        check("CREAR campaña rechazada: {$label} → 422", $st === 422 && !$campaign(2091), "status {$st}");
    }
    [$st] = req('POST', '/api/inventario/campana/crear', ['year' => '2091', 'title' => 'PRUEBA F4', 'start_date' => '2091-01-02'], '2');
    check('CREAR campaña sin permiso INVENTORY_CREATE (usuario 2) → 403', $st === 403 && !$campaign(2091), "status {$st}");
    [$st, $j] = req('POST', '/api/inventario/campana/crear', ['year' => '2091', 'title' => 'PRUEBA F4', 'start_date' => '2091-01-02', 'end_date' => '2091-12-31', 'description' => 'Temporal']);
    $c = $campaign(2091);
    $cid = (int)($c['id'] ?? 0);
    check('CREAR campaña válida → OPEN (no existe estado borrador), creador y fechas', ($j['success'] ?? null) === true && $c && $c['status'] === 'OPEN'
        && (int)$c['created_by'] === 1 && $c['start_date'] === '2091-01-02' && $c['end_date'] === '2091-12-31' && $c['closed_at'] === null, "status {$st}");
    check('CREAR: auditoría CREATE_CAMPAIGN con la campaña', (int)$one("SELECT COUNT(*) FROM audit_logs WHERE action = 'CREATE_CAMPAIGN' AND affected_record_id = :id AND user_id = 1", ['id' => $cid]) === 1);

    // ── CAMPAÑAS: edición ────────────────────────────────────────────────────────────────────────
    [$st] = req('POST', "/api/inventario/campana/actualizar/{$cid}", ['title' => 'PRUEBA F4 EDITADA', 'start_date' => '2091-01-03', 'end_date' => '2091-01-01']);
    check('EDITAR campaña con fin anterior al inicio → 422', $st === 422 && $campaign(2091)['title'] === 'PRUEBA F4', "status {$st}");
    [$st] = req('POST', '/api/inventario/campana/actualizar/999999', ['title' => 'X', 'start_date' => '2091-01-03']);
    check('EDITAR campaña inexistente → 404', $st === 404, "status {$st}");
    [$st] = req('POST', "/api/inventario/campana/actualizar/{$cid}", ['title' => 'X', 'start_date' => '2091-01-03'], '2');
    check('EDITAR campaña sin permiso (usuario 2) → 403', $st === 403, "status {$st}");
    [$st, $j] = req('POST', "/api/inventario/campana/actualizar/{$cid}", ['title' => 'PRUEBA F4 EDITADA', 'description' => 'Editada', 'start_date' => '2091-01-03', 'end_date' => '2091-12-30', 'year' => '2099']);
    $c = $campaign(2091);
    check('EDITAR campaña abierta → título/fechas cambian; el año NO se edita', ($j['success'] ?? null) === true && $c['title'] === 'PRUEBA F4 EDITADA' && $c['end_date'] === '2091-12-30' && (int)$c['year'] === 2091, "status {$st}");
    check('EDITAR: auditoría UPDATE con estado anterior', (int)$one("SELECT COUNT(*) FROM audit_logs WHERE action = 'UPDATE' AND affected_table = 'inventory_campaigns' AND affected_record_id = :id AND JSON_VALUE(details, '$.old.title') = 'PRUEBA F4'", ['id' => $cid]) === 1);

    // ── VERIFICACIONES ───────────────────────────────────────────────────────────────────────────
    $v = ['campaign_id' => $cid, 'asset_id' => $A, 'found' => '1', 'asset_status' => $snapA['asset_status'], 'observations' => 'Constatado en prueba F4'];
    [$st] = req('POST', '/api/inventario/verificar', array_merge($v, ['asset_id' => 999999]));
    check('VERIFICAR bien inexistente → 404', $st === 404, "status {$st}");
    [$st] = req('POST', '/api/inventario/verificar', array_merge($v, ['campaign_id' => 999999]));
    check('VERIFICAR en campaña inexistente → 422', $st === 422, "status {$st}");
    [$st] = req('POST', '/api/inventario/verificar', array_merge($v, ['found' => 'si']));
    check('VERIFICAR con found inválido → 422', $st === 422, "status {$st}");
    [$st] = req('POST', '/api/inventario/verificar', array_merge($v, ['asset_status' => 'Dado de baja']));
    check('VERIFICAR con condición física inexistente → 422', $st === 422, "status {$st}");
    [$st] = req('POST', '/api/inventario/verificar', $v, '1', ['SMOKE_CSRF' => 'omitir']);
    check('VERIFICAR sin CSRF → 403', $st === 403, "status {$st}");
    check('VERIFICAR: ninguna petición inválida registró verificaciones', (int)$one('SELECT COUNT(*) FROM inventory_verifications WHERE campaign_id = :c', ['c' => $cid]) === 0);

    [$st, $j] = req('GET', "/api/inventario/buscar-bien?campaign_id={$cid}&asset_id={$A}");
    check('BUSCAR por id (manual) → bien, campaña OPEN y ficha vacía (pendiente)', ($j['data']['asset']['id'] ?? 0) == $A && ($j['data']['campaign']['status'] ?? '') === 'OPEN' && ($j['data']['verification_token'] ?? null) === '');
    [$st, $j] = req('POST', '/api/inventario/verificar', $v + ['verification_token' => '']);
    $verA = $pdo->query("SELECT * FROM inventory_verifications WHERE campaign_id = {$cid} AND asset_id = {$A}")->fetch(PDO::FETCH_ASSOC);
    check('VERIFICAR encontrado → verificación con campaña, bien, usuario, fecha, condición y observación', ($j['success'] ?? null) === true && $verA
        && (int)$verA['found'] === 1 && (int)$verA['verified_by'] === 1 && $verA['verified_at'] !== null && $verA['observations'] === 'Constatado en prueba F4'
        && (int)$verA['office_id'] === (int)$snapA['office_id'], "status {$st}");
    $aud = $pdo->query("SELECT details FROM audit_logs WHERE action = 'VERIFY_ASSET' AND id > {$maxAudit} ORDER BY id DESC LIMIT 1")->fetchColumn();
    $audJ = json_decode((string)$aud, true);
    check('VERIFICAR: auditoría con id de la verificación, campaña, bien y resultado', $audJ && ($audJ['campaign_id'] ?? 0) === $cid && ($audJ['asset_id'] ?? 0) === $A && ($audJ['resultado']['found'] ?? null) === 1
        && (int)$one("SELECT affected_record_id FROM audit_logs WHERE action = 'VERIFY_ASSET' AND id > {$maxAudit} ORDER BY id DESC LIMIT 1") === (int)$verA['id']);

    // No encontrado: registra el resultado y NO toca el bien
    [$st, $j] = req('POST', '/api/inventario/verificar', ['campaign_id' => $cid, 'asset_id' => $B, 'found' => '0', 'asset_status' => 'Malo',   // Corrección Fase 15: sin «Chatarra»
        'office_id' => $otherOffice, 'observations' => 'No ubicado en la oficina']);
    $b = $assetRow($B);
    check('NO ENCONTRADO → se registra la verificación (found=0)', ($j['success'] ?? null) === true && (int)$one("SELECT found FROM inventory_verifications WHERE campaign_id = {$cid} AND asset_id = {$B}") === 0, "status {$st}");
    // Fase 8: el QR de formato anterior (URL) se regenera con el código patrimonial al consultar el bien: no es un cambio del bien
    $noQr = fn($r) => array_diff_key((array)$r, ['qr_code' => 1]);
    check('NO ENCONTRADO → el bien no cambia (sin baja, condición, oficina, custodio, estado operativo ni status)', $noQr($b) == $noQr($snapB) && $b['operational_status'] === $snapB['operational_status']);
    check('NO ENCONTRADO / "MAL ESTADO" → sin movimientos ni baja automática', (int)$one('SELECT COUNT(*) FROM movements WHERE id > :m AND asset_id = :b', ['m' => $maxMov, 'b' => $B]) === 0 && $b['deleted_at'] === null);

    // Duplicado y concurrencia
    [$st, $j] = req('GET', "/api/inventario/buscar-bien?campaign_id={$cid}&asset_id={$A}");
    $token = $j['data']['verification_token'] ?? '';
    check('BUSCAR bien ya verificado → verificación vigente y su ficha', ($j['data']['current_verification']['id'] ?? 0) == $verA['id'] && $token === $verA['id'] . '|' . $verA['verified_at']);
    sleep(1);   // verified_at con resolución de segundos
    [$st, $j] = req('POST', '/api/inventario/verificar', array_merge($v, ['observations' => 'Segunda constatación', 'verification_token' => $token]));
    $cnt = (int)$one("SELECT COUNT(*) FROM inventory_verifications WHERE campaign_id = {$cid} AND asset_id = {$A}");
    $hist = $pdo->query("SELECT * FROM inventory_verification_history WHERE campaign_id = {$cid} AND asset_id = {$A}")->fetchAll(PDO::FETCH_ASSOC);
    check('RE-VERIFICAR el mismo bien → una sola verificación vigente (UNIQUE campaña+bien)', ($j['success'] ?? null) === true && $cnt === 1, "status {$st}");
    check('RE-VERIFICAR → la versión anterior queda en el historial (REEMPLAZADA, sin pérdida)', count($hist) === 1 && $hist[0]['action'] === 'REEMPLAZADA'
        && $hist[0]['observations'] === 'Constatado en prueba F4' && (int)$hist[0]['verification_id'] === (int)$verA['id'] && (int)$hist[0]['changed_by'] === 1);
    $now = $pdo->query("SELECT observations FROM inventory_verifications WHERE campaign_id = {$cid} AND asset_id = {$A}")->fetchColumn();
    [$st, $j] = req('POST', '/api/inventario/verificar', array_merge($v, ['observations' => 'Usuario con datos viejos', 'verification_token' => $token]));
    check('CONCURRENCIA: ficha desactualizada (otro usuario verificó entretanto) → 409 sin pisar el resultado', $st === 409
        && $pdo->query("SELECT observations FROM inventory_verifications WHERE campaign_id = {$cid} AND asset_id = {$A}")->fetchColumn() === $now, "status {$st}");
    [$st] = req('POST', '/api/inventario/verificar', array_merge($v, ['observations' => 'Creía que estaba pendiente', 'verification_token' => '']));
    check('CONCURRENCIA: "pendiente" visto pero ya verificado → 409', $st === 409, "status {$st}");

    // QR / búsqueda
    [$st, $j] = req('GET', '/api/inventario/buscar-bien?campaign_id=' . $cid . '&query=' . urlencode("http://localhost/invent/bienes/ficha/{$A}"));
    check('QR válido (URL de la ficha) → identifica el bien', ($j['data']['asset']['id'] ?? 0) == $A, "status {$st}");
    [$st, $j] = req('GET', '/api/inventario/buscar-bien?campaign_id=' . $cid . '&query=' . urlencode('QR-INVALIDO-SIN-BIEN-ZZ'));
    check('QR inválido → 404 con mensaje', $st === 404 && ($j['success'] ?? null) === false, "status {$st}");
    [$st] = req('GET', '/api/inventario/buscar-bien?campaign_id=' . $cid . '&query=' . urlencode('http://localhost/invent/bienes/ficha/999999'));
    check('QR de un bien inexistente → 404', $st === 404, "status {$st}");
    $dupSerial = $one("SELECT serial_number FROM assets WHERE deleted_at IS NULL AND IFNULL(serial_number,'') <> '' GROUP BY serial_number HAVING COUNT(*) > 1 LIMIT 1");
    if ($dupSerial) {
        [$st, $j] = req('GET', '/api/inventario/buscar-bien?campaign_id=' . $cid . '&query=' . urlencode($dupSerial));
        check('Serie repetida → "múltiples" (antes elegía uno cualquiera)', ($j['data']['multiple'] ?? false) === true, "serie {$dupSerial}");
    }
    [$st, $j] = req('GET', '/api/inventario/buscar-bien?campaign_id=' . $cid . '&query=' . urlencode($snapA['custom_code']));
    check('Lector USB / manual: código patrimonial exacto → el bien', ($j['data']['asset']['id'] ?? 0) == $A);
    [$st] = req('GET', "/api/inventario/buscar-bien?campaign_id={$cid}&asset_id={$B}", [], 'anon');
    check('Sin sesión → redirige al login', $st === 302, "status {$st}");

    // ── ANULACIÓN (revertir) ─────────────────────────────────────────────────────────────────────
    $pdo->exec("INSERT INTO roles (name, description, status) VALUES ('ZZ PRUEBA F4', 'temporal', 1)");
    $tmpRole = (int)$pdo->lastInsertId();
    $pdo->exec("INSERT INTO role_permissions (role_id, permission_id) SELECT {$tmpRole}, id FROM permissions WHERE code IN ('INVENTORY_VIEW', 'INVENTORY_EDIT')");
    $pdo->exec("UPDATE users SET role_id = {$tmpRole}, updated_at = updated_at WHERE id = 2");
    [$st] = req('POST', '/api/inventario/revertir', ['campaign_id' => $cid, 'asset_id' => $A], '2');
    check('ANULAR sin INVENTORY_DELETE (sólo VIEW+EDIT) → 403', $st === 403, "status {$st}");
    $pdo->exec("DELETE FROM role_permissions WHERE role_id = {$tmpRole}");   // el rol temporal queda sólo con INVENTORY_VIEW
    $pdo->exec("INSERT INTO role_permissions (role_id, permission_id) SELECT {$tmpRole}, id FROM permissions WHERE code IN ('INVENTORY_VIEW')");
    [$st] = req('POST', '/api/inventario/verificar', $v, '2');
    check('VERIFICAR sin INVENTORY_EDIT → 403', $st === 403, "status {$st}");
    $pdo->exec("UPDATE users SET role_id = {$u2Role}, updated_at = updated_at WHERE id = 2");

    $verAid = (int)$one("SELECT id FROM inventory_verifications WHERE campaign_id = {$cid} AND asset_id = {$A}");
    [$st, $j] = req('POST', '/api/inventario/revertir', ['campaign_id' => $cid, 'asset_id' => $A, 'reason' => str_repeat('m', 256)]);
    check('ANULAR con motivo de más de 255 caracteres → 422', $st === 422, "status {$st}");
    [$st, $j] = req('POST', '/api/inventario/revertir', ['campaign_id' => $cid, 'asset_id' => $A, 'reason' => 'Bien equivocado']);
    $ann = $pdo->query("SELECT * FROM inventory_verification_history WHERE campaign_id = {$cid} AND asset_id = {$A} AND action = 'ANULADA'")->fetch(PDO::FETCH_ASSOC);
    check('ANULAR → el bien vuelve a Pendiente', ($j['success'] ?? null) === true && (int)$one("SELECT COUNT(*) FROM inventory_verifications WHERE campaign_id = {$cid} AND asset_id = {$A}") === 0, "status {$st}");
    check('ANULAR → la verificación se conserva en el historial (ANULADA, motivo, usuario)', $ann && (int)$ann['verification_id'] === $verAid
        && $ann['reason'] === 'Bien equivocado' && (int)$ann['changed_by'] === 1 && $ann['observations'] === 'Segunda constatación');
    check('ANULAR → auditoría REVERT_VERIFY con lo anulado', (int)$one("SELECT COUNT(*) FROM audit_logs WHERE action = 'REVERT_VERIFY' AND id > {$maxAudit} AND JSON_VALUE(details, '$.motivo') = 'Bien equivocado'") === 1);
    [$st] = req('POST', '/api/inventario/revertir', ['campaign_id' => $cid, 'asset_id' => $A]);
    check('ANULAR un bien sin verificación vigente → 404', $st === 404, "status {$st}");
    [$st, $j] = req('GET', "/api/inventario/buscar-bien?campaign_id={$cid}&asset_id={$A}");
    check('BUSCAR tras anular → historial de la campaña con 2 versiones', count($j['data']['campaign_history'] ?? []) === 2 && array_key_exists('current_verification', $j['data'] ?? []) && $j['data']['current_verification'] === null);

    // ── ESTADÍSTICAS por campaña ─────────────────────────────────────────────────────────────────
    $active = (int)$one('SELECT COUNT(*) FROM assets WHERE deleted_at IS NULL');
    [$st, $j] = req('POST', "/api/inventario/campana/seleccionar/{$cid}");
    $s = $j['data']['stats'] ?? [];
    check('ESTADÍSTICAS: universo, verificados, encontrados, faltantes, pendientes y % de ESTA campaña', ($s['total_assets'] ?? -1) === $active && $s['verified_count'] === 1
        && $s['found_count'] === 0 && $s['missing_count'] === 1 && $s['pending_count'] === $active - 1 && $s['missing_pct'] == round(100 / $active, 1), json_encode($s));
    $pdo->exec("UPDATE assets SET deleted_at = NOW() WHERE id = {$B}");   // B se da de baja DESPUÉS de verificarse
    [$st, $j] = req('POST', "/api/inventario/campana/seleccionar/{$cid}");
    $s = $j['data']['stats'] ?? [];
    check('ESTADÍSTICAS: un bien verificado y luego dado de baja sigue contando en la campaña (pendientes no se desfasan)',
        ($s['total_assets'] ?? -1) === $active && $s['verified_count'] === 1 && $s['pending_count'] === $active - 1, json_encode($s));
    [$st, $j] = req('POST', '/api/inventario/datatable', ['campaign_id' => $cid, 'draw' => 1, 'start' => 0, 'length' => 10, 'verification_status' => 'MISSING']);
    check('PADRÓN de la campaña: el faltante dado de baja después sigue listado', ($j['recordsFiltered'] ?? 0) === 1 && ($j['recordsTotal'] ?? 0) === $active);
    $pdo->prepare('UPDATE assets SET deleted_at = NULL, updated_at = :u WHERE id = :id')->execute(['u' => $snapB['updated_at'], 'id' => $B]);
    $s2026 = req('POST', '/api/inventario/campana/seleccionar/1')[1]['data']['stats'] ?? [];
    check('ESTADÍSTICAS: otra campaña (2026) no mezcla las verificaciones de 2091', ($s2026['verified_count'] ?? -1) === (int)$one('SELECT COUNT(*) FROM inventory_verifications WHERE campaign_id = 1'));

    // ── CIERRE ───────────────────────────────────────────────────────────────────────────────────
    [$st] = req('POST', "/api/inventario/campana/cerrar/{$cid}", [], '2');
    check('CERRAR sin permiso (usuario 2) → 403', $st === 403 && $campaign(2091)['status'] === 'OPEN', "status {$st}");
    [$st] = req('POST', "/api/inventario/campana/cerrar/{$cid}", [], '1', ['SMOKE_CSRF' => 'incorrecto']);
    check('CERRAR con CSRF incorrecto → 403', $st === 403 && $campaign(2091)['status'] === 'OPEN', "status {$st}");
    [$st, $j] = req('POST', '/api/inventario/campana/cerrar/999999');
    check('CERRAR campaña inexistente → 404', $st === 404, "status {$st}");
    [$st, $j] = req('POST', "/api/inventario/campana/cerrar/{$cid}");
    check('CERRAR con bienes pendientes sin confirmar → 409 con el motivo; sigue abierta', $st === 409 && ($j['data']['requires_confirmation'] ?? false) === true
        && strpos($j['message'] ?? '', 'sin verificar') !== false && $campaign(2091)['status'] === 'OPEN', "status {$st}");
    [$st, $j] = req('POST', "/api/inventario/campana/cerrar/{$cid}", ['confirm_pending' => '1']);
    $c = $campaign(2091);
    check('CERRAR confirmado → CLOSED, con fecha/hora y usuario de cierre', ($j['success'] ?? null) === true && $c['status'] === 'CLOSED' && $c['closed_at'] !== null && (int)$c['closed_by'] === 1, "status {$st}");
    check('CERRAR: se conserva la fecha de fin prevista', $c['end_date'] === '2091-12-30');
    $closeAud = json_decode((string)$one("SELECT details FROM audit_logs WHERE action = 'CLOSE_CAMPAIGN' AND affected_record_id = :id", ['id' => $cid]), true);
    check('CERRAR: auditoría CLOSE_CAMPAIGN con las cifras al cierre', ($closeAud['cifras_al_cierre']['verified_count'] ?? -1) === 1 && ($closeAud['pendientes_confirmados'] ?? null) === true);

    // ── CAMPAÑA CERRADA: histórica, sin modificaciones normales ──────────────────────────────────
    $before = [$pdo->query("SELECT * FROM inventory_verifications WHERE campaign_id = {$cid}")->fetchAll(PDO::FETCH_ASSOC),
               $pdo->query("SELECT * FROM inventory_verification_history WHERE campaign_id = {$cid}")->fetchAll(PDO::FETCH_ASSOC), $campaign(2091)];
    [$st] = req('POST', '/api/inventario/verificar', $v);
    check('CERRADA: nueva verificación → 422', $st === 422, "status {$st}");
    [$st] = req('POST', '/api/inventario/verificar', ['campaign_id' => $cid, 'asset_id' => $B, 'found' => '1', 'asset_status' => 'Bueno']);
    check('CERRADA: modificar una verificación existente → 422', $st === 422, "status {$st}");
    [$st] = req('POST', '/api/inventario/revertir', ['campaign_id' => $cid, 'asset_id' => $B]);
    check('CERRADA: anular → 422', $st === 422, "status {$st}");
    [$st] = req('POST', "/api/inventario/campana/actualizar/{$cid}", ['title' => 'CAMBIO', 'start_date' => '2091-01-03']);
    check('CERRADA: editar la campaña → 422', $st === 422, "status {$st}");
    [$st] = req('POST', "/api/inventario/campana/cerrar/{$cid}", ['confirm_pending' => '1']);
    check('CERRADA: volver a cerrar → 422', $st === 422, "status {$st}");
    $after = [$pdo->query("SELECT * FROM inventory_verifications WHERE campaign_id = {$cid}")->fetchAll(PDO::FETCH_ASSOC),
              $pdo->query("SELECT * FROM inventory_verification_history WHERE campaign_id = {$cid}")->fetchAll(PDO::FETCH_ASSOC), $campaign(2091)];
    check('CERRADA: verificaciones, historial y campaña intactos', $after == $before);
    // Universo de una campaña cerrada: los bienes que existían al cierre (no se mezclan bienes posteriores)
    $statsOf = fn() => req('POST', "/api/inventario/campana/seleccionar/{$cid}")[1]['data']['stats'] ?? [];
    $s0 = $statsOf();
    $pdo->exec("UPDATE assets SET created_at = DATE_ADD((SELECT closed_at FROM inventory_campaigns WHERE id = {$cid}), INTERVAL 1 DAY) WHERE id = {$A}");
    $s1 = $statsOf();
    check('CERRADA: un bien registrado DESPUÉS del cierre no cuenta como pendiente de la campaña', ($s1['total_assets'] ?? 0) === ($s0['total_assets'] ?? 0) - 1 && $s1['pending_count'] === $s0['pending_count'] - 1, json_encode([$s0['total_assets'] ?? null, $s1['total_assets'] ?? null]));
    $pdo->prepare('UPDATE assets SET created_at = :c, deleted_at = DATE_ADD((SELECT closed_at FROM inventory_campaigns WHERE id = :cid), INTERVAL 1 DAY) WHERE id = :id')
        ->execute(['c' => $snapA['created_at'], 'cid' => $cid, 'id' => $A]);
    $s2 = $statsOf();
    check('CERRADA: un bien dado de baja DESPUÉS del cierre sigue en el universo de la campaña', ($s2['total_assets'] ?? 0) === ($s0['total_assets'] ?? 0));
    $pdo->prepare('UPDATE assets SET deleted_at = NULL, updated_at = :u WHERE id = :id')->execute(['u' => $snapA['updated_at'], 'id' => $A]);

    [$st, $j] = req('GET', "/api/inventario/buscar-bien?campaign_id={$cid}&asset_id={$B}");
    check('CERRADA: se puede consultar el resultado (estado CLOSED para la interfaz)', ($j['data']['campaign']['status'] ?? '') === 'CLOSED' && ($j['data']['current_verification']['found'] ?? null) == 0);
    [$st, , $raw] = req('POST', '/api/inventario/datatable', ['campaign_id' => $cid, 'draw' => 1, 'start' => 0, 'length' => 5]);
    check('CERRADA: el padrón muestra "Ver resultado" en lugar de "Constatar"', strpos($raw, 'campaña cerrada') !== false && strpos($raw, 'Constatar / Inventariar') === false);
    [$st, , $raw] = req('GET', '/inventario');
    check('Pantalla /inventario renderiza (campaña cerrada activa en la sesión del runner)', in_array($st, [200, null], true) && strpos($raw, 'selectActiveCampaign') !== false, "status {$st}");

    // Cierre sin fecha de fin: se registra la del cierre
    req('POST', '/api/inventario/campana/crear', ['year' => '2092', 'title' => 'PRUEBA F4 B', 'start_date' => '2092-01-01']);
    [$st, $j] = req('POST', '/api/inventario/campana/cerrar/' . (int)($campaign(2092)['id'] ?? 0), ['confirm_pending' => '1']);
    check('CERRAR campaña sin fecha de fin → end_date = fecha del cierre', ($j['success'] ?? null) === true && $campaign(2092)['end_date'] === $one('SELECT CURDATE()')   /* fecha del servidor de BD; la CLI usa otra zona horaria */, "status {$st}");

    // ── BASE DE DATOS (migración 005) en la copia y en la real ───────────────────────────────────
    foreach (['db_patrimonio_test' => 'copia', 'db_patrimonio' => 'BD real'] as $db => $label) {
        $fks = $pdo->query("SELECT CONSTRAINT_NAME, DELETE_RULE FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = '{$db}'
                            AND CONSTRAINT_NAME IN ('fk_campaigns_closed_by','fk_hist_campaign','fk_hist_asset','fk_hist_office','fk_hist_responsible','fk_hist_verified_by','fk_hist_changed_by')")->fetchAll(PDO::FETCH_KEY_PAIR);
        check("[{$label}] migración 005: 7 FKs RESTRICT (cierre e historial)", count($fks) === 7 && count(array_filter($fks, fn($r) => $r !== 'RESTRICT')) === 0, json_encode($fks));
    }
} finally {
    $pdo->exec("UPDATE users SET role_id = {$u2Role}, updated_at = updated_at WHERE id = 2");
    if ($tmpRole) {
        $pdo->exec("DELETE FROM role_permissions WHERE role_id = {$tmpRole}");
        $pdo->exec("DELETE FROM roles WHERE id = {$tmpRole}");
    }
    $ids = $pdo->query('SELECT id FROM inventory_campaigns WHERE year IN (2091, 2092)')->fetchAll(PDO::FETCH_COLUMN);
    if ($ids) {
        $in = implode(',', array_map('intval', $ids));
        $pdo->exec("DELETE FROM inventory_verification_history WHERE campaign_id IN ({$in})");
        $pdo->exec("DELETE FROM inventory_verifications WHERE campaign_id IN ({$in})");
        $pdo->exec("DELETE FROM inventory_campaigns WHERE id IN ({$in})");
    }
    $pdo->exec("DELETE FROM movements WHERE id > {$maxMov}");
    $pdo->exec("DELETE FROM audit_logs WHERE id > {$maxAudit} AND (module = 'Inventario' OR affected_table IN ('inventory_campaigns', 'assets'))");
    foreach ([$A => $snapA, $B => $snapB] as $id => $snap) {
        $cols = array_keys($snap);
        $pdo->prepare('UPDATE assets SET ' . implode(', ', array_map(fn($c) => "`{$c}` = :{$c}", $cols)) . ' WHERE id = :id_ref')->execute($snap + ['id_ref' => $id]);
    }
}
check('final: bienes 11 y 12 idénticos al inicio', $assetRow($A) == $snapA && $assetRow($B) == $snapB);
check('final: sin campañas, verificaciones ni historial de prueba', !$campaign(2091) && !$campaign(2092)
    && (int)$one('SELECT COUNT(*) FROM inventory_verification_history') === 0 && (int)$one("SELECT COUNT(*) FROM roles WHERE name LIKE 'ZZ%'") === 0);

echo $fails ? "\n{$fails} FALLA(S)\n" : "\nTodas las pruebas de campañas de inventario OK\n";
exit($fails ? 1 : 0);
