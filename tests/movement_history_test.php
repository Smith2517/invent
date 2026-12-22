<?php
/**
 * Fase 5 · Movimientos e historial patrimonial: alta, cambios de custodio/oficina/local, baja, inventario, consulta
 * del historial (orden, filtros, paginación), concurrencia, auditoría, permisos, CSRF e integridad (FK y triggers).
 * Contra db_patrimonio_test (vía smoke_runner, red bloqueada). PHP CLI:
 *   C:\xampp\php\php.exe tests/movement_history_test.php
 * Trabaja sobre bienes de prueba ZZF5… que crea y borra al final (con sus movimientos, verificaciones y auditoría).
 */
$root = dirname(__DIR__);
require_once __DIR__ . '/bootstrap_uploads.php';   // carpeta de archivos de prueba (fotos y QR), fuera de public/
require_once "{$root}/database/tools/_guard.php";
[$pdo] = guard_connect([__FILE__]);   // sólo db_patrimonio_test
// El historial es de sólo inserción (triggers): la limpieza de la copia usa la sesión de mantenimiento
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
$row = fn(int $id) => $pdo->query("SELECT * FROM assets WHERE id = {$id}")->fetch(PDO::FETCH_ASSOC);
$movs = fn(int $assetId) => $pdo->query("SELECT * FROM movements WHERE asset_id = {$assetId} ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
/** Ejecuta SQL directo SIN la sesión de mantenimiento, dentro de una transacción revertida; devuelve el código MySQL */
$raw = function (string $sql) use ($pdo): int {
    $pdo->exec('SET @movimientos_mantenimiento = NULL');
    $pdo->beginTransaction();
    try {
        $pdo->exec($sql);
        return 0;
    } catch (PDOException $e) {
        return (int)($e->errorInfo[1] ?? -1);
    } finally {
        $pdo->rollBack();
        $pdo->exec("SET @movimientos_mantenimiento = 'AUTORIZADO'");
    }
};

$ref = $row(10);
$maxAudit = (int)$one('SELECT COALESCE(MAX(id), 0) FROM audit_logs');
$maxVer = (int)$one('SELECT COALESCE(MAX(id), 0) FROM inventory_verifications');
$maxHist = (int)$one('SELECT COALESCE(MAX(id), 0) FROM inventory_verification_history');
$resp2 = (int)$one('SELECT id FROM responsibles WHERE id <> :r AND deleted_at IS NULL AND status = 1 ORDER BY id LIMIT 1', ['r' => $ref['responsible_id']]);
$resp3 = (int)$one('SELECT id FROM responsibles WHERE id NOT IN (:r, :r2) AND deleted_at IS NULL AND status = 1 ORDER BY id LIMIT 1', ['r' => $ref['responsible_id'], 'r2' => $resp2]);
$office2 = (int)$one('SELECT id FROM offices WHERE id <> :o AND deleted_at IS NULL AND status = 1 ORDER BY id LIMIT 1', ['o' => $ref['office_id']]);
$loc2 = (int)$one('SELECT id FROM locations WHERE id <> :l AND deleted_at IS NULL AND status = 1 ORDER BY id LIMIT 1', ['l' => $ref['location_id']]);
$openCampaign = (int)$one("SELECT id FROM inventory_campaigns WHERE status = 'OPEN' ORDER BY id LIMIT 1");
check('precondición: catálogos alternativos y una campaña abierta en la copia', $resp2 && $resp3 && $office2 && $loc2 && $openCampaign);
$u2Role = (int)$one('SELECT role_id FROM users WHERE id = 2');
$tmpRole = 0;

$tag = 'ZZF5' . strtoupper(bin2hex(random_bytes(2)));
$base = ['category_id' => (int)$pdo->query("SELECT id FROM asset_categories WHERE code = 'OTR'")->fetchColumn(), 'custom_code' => $tag, 'type' => 'PRUEBA MOVIMIENTOS', 'entry_date' => '2026-10-01',
         'responsible_id' => $ref['responsible_id'], 'office_id' => $ref['office_id'], 'location_id' => $ref['location_id'],
         'asset_status' => 'Bueno', 'historical_cost' => '100.00'];   // Fase 14: historical_cost ya no existe; se envía para comprobar que se ignora
$idOf = fn(string $code) => (int)$one('SELECT id FROM assets WHERE custom_code = :c', ['c' => $code]);

try {
    // ── ALTA ─────────────────────────────────────────────────────────────────────────────────────
    // Trigger temporal que hace fallar el INSERT del movimiento de Alta (prueba de la transacción)
    $pdo->exec("CREATE TRIGGER zz_prueba_mov BEFORE INSERT ON movements FOR EACH ROW
                BEGIN IF NEW.movement_type = 'Alta' AND NEW.observations LIKE 'Registro inicial%' THEN
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'fallo forzado (prueba)'; END IF; END");
    [$st, $j] = req('POST', '/api/bienes/guardar', $base);
    $pdo->exec('DROP TRIGGER IF EXISTS zz_prueba_mov');
    check('ALTA con fallo al registrar el movimiento → rollback: no queda el bien sin historial', ($j['success'] ?? null) === false && $idOf($tag) === 0, "status {$st}");

    [$st, $j] = req('POST', '/api/bienes/guardar', $base);
    $id = $idOf($tag);
    $m = $movs($id);
    $after = json_decode((string)($m[0]['snapshot_after'] ?? ''), true);
    check('ALTA → un movimiento "Alta" de origen ADMINISTRATIVO con destino y usuario', ($j['success'] ?? null) === true && count($m) === 1
        && $m[0]['movement_type'] === 'Alta' && $m[0]['source'] === 'ADMINISTRATIVO' && (int)$m[0]['created_by'] === 1
        && (int)$m[0]['target_responsible_id'] === (int)$ref['responsible_id'] && $m[0]['movement_date'] === '2026-10-01', "status {$st}");
    check('ALTA → estado posterior guardado con nombres (custodio, oficina, local) y sin estado anterior',
        $m && $m[0]['snapshot_before'] === null && ($after['responsible']['id'] ?? 0) === (int)$ref['responsible_id']
        && !empty($after['office']['name']) && !empty($after['location']['name']) && ($after['dado_de_baja'] ?? true) === false);
    check('ALTA → auditoría CREATE del bien (acción del usuario) además del movimiento', (int)$one("SELECT COUNT(*) FROM audit_logs WHERE affected_table = 'assets' AND affected_record_id = {$id} AND action = 'CREATE' AND user_id = 1") === 1);

    // ── CAMBIO DE RESPONSABLE ────────────────────────────────────────────────────────────────────
    $edit = $base;
    [$st, $j] = req('POST', "/api/bienes/actualizar/{$id}", array_merge($edit, ['responsible_id' => $resp2, 'movement_reason' => 'Rotación de personal',
        'movement_document' => 'MEMO-012-2026', 'expected_updated_at' => $row($id)['updated_at']]));
    $m = $movs($id);
    $last = end($m);
    $b = json_decode((string)$last['snapshot_before'], true);
    $a = json_decode((string)$last['snapshot_after'], true);
    check('CAMBIO DE RESPONSABLE → movimiento con origen y destino', ($j['success'] ?? null) === true && count($m) === 2 && $last['movement_type'] === 'Cambio Responsable'
        && (int)$last['origin_responsible_id'] === (int)$ref['responsible_id'] && (int)$last['target_responsible_id'] === $resp2, "status {$st}");
    check('CAMBIO DE RESPONSABLE → motivo, documento, usuario y estados antes/después', $last['reason'] === 'Rotación de personal' && $last['document_reference'] === 'MEMO-012-2026'
        && (int)$last['created_by'] === 1 && ($b['responsible']['id'] ?? 0) === (int)$ref['responsible_id'] && ($a['responsible']['id'] ?? 0) === $resp2);
    check('CAMBIO DE RESPONSABLE → auditoría UPDATE', (int)$one("SELECT COUNT(*) FROM audit_logs WHERE affected_table = 'assets' AND affected_record_id = {$id} AND action = 'UPDATE'") >= 1);

    // ── CAMBIO DE OFICINA Y LOCAL ────────────────────────────────────────────────────────────────
    [$st, $j] = req('POST', "/api/bienes/actualizar/{$id}", array_merge($edit, ['responsible_id' => $resp2, 'office_id' => $office2, 'location_id' => $loc2]));
    $m = $movs($id);
    $last = end($m);
    $b = json_decode((string)$last['snapshot_before'], true);
    $a = json_decode((string)$last['snapshot_after'], true);
    check('CAMBIO DE OFICINA Y LOCAL → movimiento "Cambio Ubicacion" con origen y destino de ambos', ($j['success'] ?? null) === true && count($m) === 3
        && $last['movement_type'] === 'Cambio Ubicacion' && (int)$last['origin_office_id'] === (int)$ref['office_id'] && (int)$last['target_office_id'] === $office2
        && (int)$last['origin_location_id'] === (int)$ref['location_id'] && (int)$last['target_location_id'] === $loc2, "status {$st}");
    check('CAMBIO DE UBICACIÓN → estados antes/después de oficina y local; sin motivo si no se indicó', ($b['office']['id'] ?? 0) === (int)$ref['office_id']
        && ($a['location']['id'] ?? 0) === $loc2 && $last['reason'] === null);
    [$st, $j] = req('POST', "/api/bienes/actualizar/{$id}", array_merge($edit, ['responsible_id' => $resp2, 'office_id' => $office2, 'location_id' => $ref['location_id']]));
    $last = $movs($id)[3] ?? [];
    check('CAMBIO SÓLO DE LOCAL → "Cambio Ubicacion" (la oficina no cambia)', ($last['movement_type'] ?? '') === 'Cambio Ubicacion'
        && (int)$last['origin_office_id'] === $office2 && (int)$last['target_office_id'] === $office2 && (int)$last['target_location_id'] === (int)$ref['location_id']);

    // ── CAMBIOS QUE NO SON MOVIMIENTOS ───────────────────────────────────────────────────────────
    $n = count($movs($id));
    [$st, $j] = req('POST', "/api/bienes/actualizar/{$id}", array_merge($edit, ['responsible_id' => $resp2, 'office_id' => $office2, 'historical_cost' => '250.75', 'asset_status' => 'Regular']));
    check('CAMBIO DE CONDICIÓN → sin movimiento patrimonial (queda en la auditoría)', ($j['success'] ?? null) === true && count($movs($id)) === $n
        && (int)$one("SELECT COUNT(*) FROM audit_logs WHERE affected_table = 'assets' AND affected_record_id = {$id} AND action = 'UPDATE' AND JSON_VALUE(details, '$.new.asset_status') = 'Regular'") === 1);
    check('Fase 14 · Un dato administrativo enviado (costo) en la edición se ignora: assets no tiene esa columna', !array_key_exists('historical_cost', $row($id)));
    req('GET', "/api/bienes/detalle/{$id}");
    check('CONSULTA del detalle (y eventual regeneración del QR) → sin movimientos', count($movs($id)) === $n);

    // ── VALIDACIONES Y CONCURRENCIA ──────────────────────────────────────────────────────────────
    [$st] = req('POST', "/api/bienes/actualizar/{$id}", array_merge($edit, ['responsible_id' => $resp3, 'movement_reason' => str_repeat('x', 256)]));
    check('Motivo de más de 255 caracteres → 422 sin cambios', $st === 422 && (int)$row($id)['responsible_id'] === $resp2, "status {$st}");
    [$st] = req('POST', "/api/bienes/actualizar/{$id}", array_merge($edit, ['responsible_id' => $resp3, 'movement_document' => str_repeat('d', 151)]));
    check('Documento de más de 150 caracteres → 422', $st === 422, "status {$st}");
    $stale = '2000-01-01 00:00:00';
    [$st, $j] = req('POST', "/api/bienes/actualizar/{$id}", array_merge($edit, ['responsible_id' => $resp3, 'office_id' => $office2, 'expected_updated_at' => $stale]));
    check('CONCURRENCIA: el bien cambió desde que se abrió la edición → 409, sin cambios ni movimiento', $st === 409
        && (int)$row($id)['responsible_id'] === $resp2 && count($movs($id)) === $n, "status {$st}");
    [$st] = req('POST', "/api/bienes/actualizar/{$id}", array_merge($edit, ['responsible_id' => $resp3, 'office_id' => $office2]), '1', ['SMOKE_CSRF' => 'omitir']);
    check('CSRF ausente → 403 sin movimiento', $st === 403 && count($movs($id)) === $n, "status {$st}");
    [$st] = req('POST', '/api/bienes/actualizar/999999', $edit);
    check('Bien inexistente → 404', $st === 404, "status {$st}");
    [$st] = req('POST', "/api/bienes/actualizar/{$id}", array_merge($edit, ['responsible_id' => 999999]));
    check('Responsable inexistente → 422 sin movimiento', $st === 422 && count($movs($id)) === $n, "status {$st}");

    // ── INVENTARIO ───────────────────────────────────────────────────────────────────────────────
    [$st, $j] = req('POST', '/api/inventario/verificar', ['campaign_id' => $openCampaign, 'asset_id' => $id, 'found' => '0', 'asset_status' => 'Malo', 'responsible_id' => $resp3]);
    check('INVENTARIO no encontrado → sin movimiento', ($j['success'] ?? null) === true && count($movs($id)) === $n, "status {$st}");
    [$st, $j] = req('POST', '/api/inventario/verificar', ['campaign_id' => $openCampaign, 'asset_id' => $id, 'found' => '1', 'asset_status' => 'Bueno', 'responsible_id' => $resp3]);
    $m = $movs($id);
    $last = end($m);
    $a = json_decode((string)$last['snapshot_after'], true);
    check('INVENTARIO encontrado con otro custodio → "Cambio Responsable" de origen INVENTARIO y su campaña', ($j['success'] ?? null) === true && count($m) === $n + 1
        && $last['source'] === 'INVENTARIO' && (int)$last['campaign_id'] === $openCampaign && $last['movement_type'] === 'Cambio Responsable'
        && (int)$last['origin_responsible_id'] === $resp2 && (int)$last['target_responsible_id'] === $resp3 && ($a['responsible']['id'] ?? 0) === $resp3, "status {$st}");
    $n = count($m);

    // ── CONSULTA DEL HISTORIAL ───────────────────────────────────────────────────────────────────
    [$st, $j] = req('GET', "/api/bienes/historial/{$id}?per_page=50");
    $rows = $j['data']['rows'] ?? [];
    $ids = array_map(fn($r) => (int)$r['id'], $rows);
    $sorted = $ids;
    rsort($sorted);
    check('HISTORIAL → todos los movimientos del bien, del más reciente al más antiguo', ($j['success'] ?? null) === true && ($j['data']['total'] ?? 0) === $n && $ids === $sorted, "status {$st}");
    check('HISTORIAL → nombres de usuario, origen/destino y estados decodificados', ($rows[0]['user_name'] ?? '') !== '' && is_array($rows[0]['snapshot_after'] ?? null)
        && ($rows[count($rows) - 1]['movement_type'] ?? '') === 'Alta' && ($rows[0]['campaign_year'] ?? null) !== null);
    [$st, $j] = req('GET', "/api/bienes/historial/{$id}?type=" . urlencode('Cambio Ubicacion'));
    check('HISTORIAL filtrado por tipo', ($j['data']['total'] ?? 0) === 2 && count(array_filter($j['data']['rows'] ?? [], fn($r) => $r['movement_type'] !== 'Cambio Ubicacion')) === 0);
    [$st, $j] = req('GET', "/api/bienes/historial/{$id}?source=INVENTARIO");
    check('HISTORIAL filtrado por origen (inventario)', ($j['data']['total'] ?? 0) === 1);
    [$st, $j] = req('GET', "/api/bienes/historial/{$id}?from=2026-10-01&to=2026-10-01");
    check('HISTORIAL filtrado por fecha (sólo el Alta del 01/10/2026)', ($j['data']['total'] ?? 0) === 1 && ($j['data']['rows'][0]['movement_type'] ?? '') === 'Alta');
    [$st, $j] = req('GET', "/api/bienes/historial/{$id}?user_id=2");
    check('HISTORIAL filtrado por usuario', ($j['data']['total'] ?? -1) === 0);
    [$st, $j] = req('GET', "/api/bienes/historial/{$id}?per_page=2&page=2");
    check('HISTORIAL paginado', count($j['data']['rows'] ?? []) === 2 && (int)($j['data']['rows'][0]['id'] ?? 0) === $ids[2]);
    foreach (['type=Robo' => 'tipo inexistente', 'source=OTRO' => 'origen inexistente', 'from=2026-02-30' => 'fecha imposible'] as $qs => $label) {
        [$st] = req('GET', "/api/bienes/historial/{$id}?{$qs}");
        check("HISTORIAL con {$label} → 422", $st === 422, "status {$st}");
    }
    [$st] = req('GET', '/api/bienes/historial/999999');
    check('HISTORIAL de un bien inexistente → 404', $st === 404, "status {$st}");
    [$st, , $rawOut] = req('GET', "/api/bienes/historial/{$id}", [], 'anon');
    check('HISTORIAL sin sesión → redirige al login, sin datos', $st === 302 && strpos($rawOut, $tag) === false, "status {$st}");
    [$st] = req('GET', "/api/bienes/historial/{$id}", [], '2');
    check('Fase 8 · HISTORIAL de un bien registrado por otro usuario (usuario 2, con ASSET_VIEW) → visible (padrón institucional)', $st === 200, "status {$st}");
    $pdo->exec("INSERT INTO roles (name, description, status) VALUES ('ZZ PRUEBA F5', 'temporal', 1)");
    $tmpRole = (int)$pdo->lastInsertId();
    $pdo->exec("INSERT INTO role_permissions (role_id, permission_id) SELECT {$tmpRole}, id FROM permissions WHERE code IN ('DASHBOARD_VIEW')");
    $pdo->exec("UPDATE users SET role_id = {$tmpRole}, updated_at = updated_at WHERE id = 2");
    [$st] = req('GET', "/api/bienes/historial/{$id}", [], '2');
    $pdo->exec("UPDATE users SET role_id = {$u2Role}, updated_at = updated_at WHERE id = 2");
    check('HISTORIAL sin permiso ASSET_VIEW → 403', $st === 403, "status {$st}");
    [$st] = req('POST', "/api/bienes/historial/{$id}", []);
    check('HISTORIAL no admite escritura (POST → sin ruta)', $st === 404, "status {$st}");

    // ── BAJA ─────────────────────────────────────────────────────────────────────────────────────
    $pdo->exec("CREATE TRIGGER zz_prueba_mov BEFORE INSERT ON movements FOR EACH ROW
                BEGIN IF NEW.movement_type = 'Baja' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'fallo forzado (prueba)'; END IF; END");
    $bajaIn = ['discharge_date' => $one('SELECT CURDATE()'), 'discharge_reason' => 'OB', 'discharge_document' => 'INF-TEC-07', 'discharge_observations' => 'Prueba F5/F8'];
    [$st, $j] = req('POST', "/bienes/eliminar/{$id}", $bajaIn);
    $pdo->exec('DROP TRIGGER IF EXISTS zz_prueba_mov');
    check('BAJA con fallo al registrar el movimiento → rollback: el bien sigue ACTIVO', ($j['success'] ?? null) === false && $row($id)['operational_status'] === 'ACTIVO' && $row($id)['discharge_reason'] === null && count($movs($id)) === $n, "status {$st}");
    [$st, $j] = req('POST', "/bienes/eliminar/{$id}", $bajaIn);
    $m = $movs($id);
    $last = end($m);
    $b = json_decode((string)$last['snapshot_before'], true);
    $a = json_decode((string)$last['snapshot_after'], true);
    check('BAJA → movimiento "Baja" con origen, motivo, documento y usuario', ($j['success'] ?? null) === true && $last['movement_type'] === 'Baja'
        && $last['source'] === 'ADMINISTRATIVO' && $last['reason'] === 'OB - OBSOLESCENCIA' && $last['document_reference'] === 'INF-TEC-07'
        && (int)$last['origin_responsible_id'] === $resp3 && (int)$last['created_by'] === 1, "status {$st}");
    check('BAJA → estado anterior vigente y posterior dado de baja', ($b['dado_de_baja'] ?? true) === false && ($a['dado_de_baja'] ?? false) === true && ($a['responsible']['id'] ?? 0) === $resp3);
    check('BAJA → auditoría BAJA (Fase 8; antes DELETE)', (int)$one("SELECT COUNT(*) FROM audit_logs WHERE affected_table = 'assets' AND affected_record_id = {$id} AND action = 'BAJA'") === 1);
    [$st, $j] = req('GET', "/api/bienes/historial/{$id}");
    check('HISTORIAL de un bien dado de baja → sigue disponible', ($j['data']['asset']['dado_de_baja'] ?? false) === true && ($j['data']['total'] ?? 0) === count($m));
    [$st] = req('POST', "/bienes/eliminar/{$id}");
    check('BAJA repetida → 422 sin un segundo movimiento (Fase 8; antes 404)', $st === 422 && count($movs($id)) === count($m), "status {$st}");

    // ── INTEGRIDAD: sólo inserción, FK y migración 006 ───────────────────────────────────────────
    $mid = (int)$m[0]['id'];
    check('UPDATE directo de un movimiento (sin mantenimiento) → rechazado por trigger (1644)', $raw("UPDATE movements SET reason = 'alterado' WHERE id = {$mid}") === 1644);
    check('DELETE directo de un movimiento (sin mantenimiento) → rechazado por trigger (1644)', $raw("DELETE FROM movements WHERE id = {$mid}") === 1644);
    $insert = fn(array $over) => "INSERT INTO movements (movement_type, source, asset_id, movement_date, created_by, target_office_id, campaign_id) VALUES ('Alta', 'ADMINISTRATIVO', "
        . ($over['asset'] ?? $id) . ", CURDATE(), " . ($over['user'] ?? 1) . ', ' . ($over['office'] ?? 'NULL') . ', ' . ($over['campaign'] ?? 'NULL') . ')';
    check('Movimiento de un bien inexistente → FK (1452)', $raw($insert(['asset' => 999999])) === 1452);
    check('Movimiento con usuario inexistente → FK (1452)', $raw($insert(['user' => 999999])) === 1452);
    check('Movimiento con oficina inexistente → FK (1452)', $raw($insert(['office' => 999999])) === 1452);
    check('Movimiento con campaña inexistente → FK (1452)', $raw($insert(['campaign' => 999999])) === 1452);
    // Nota: un origen fuera del ENUM por SQL directo se guarda como '' con advertencia 1265 (sql_mode no estricto de la BD,
    // hallazgo de la Fase 2); la aplicación lo impide en Movement::record(). Documentado en INFORME_FASE_5 §27.
    check('Borrar físicamente un bien con historial → impedido (1451)', in_array($raw("DELETE FROM assets WHERE id = {$id}"), [1451], true));
    foreach (['db_patrimonio_test' => 'copia', 'db_patrimonio' => 'BD real'] as $db => $label) {
        $rules = $pdo->query("SELECT CONSTRAINT_NAME, DELETE_RULE FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = '{$db}' AND TABLE_NAME = 'movements'")->fetchAll(PDO::FETCH_KEY_PAIR);
        $trg = (int)$one("SELECT COUNT(*) FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = '{$db}' AND EVENT_OBJECT_TABLE = 'movements' AND TRIGGER_NAME IN ('trg_movements_sin_update', 'trg_movements_sin_delete')");
        $cols = (int)$one("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = '{$db}' AND TABLE_NAME = 'movements' AND COLUMN_NAME IN ('source', 'campaign_id', 'reason', 'snapshot_before', 'snapshot_after')");
        check("[{$label}] migración 006: 9 FKs RESTRICT, 2 triggers de sólo inserción y 5 columnas", count($rules) === 9
            && count(array_filter($rules, fn($r) => $r !== 'RESTRICT')) === 0 && $trg === 2 && $cols === 5, json_encode($rules));
    }
} finally {
    $pdo->exec('DROP TRIGGER IF EXISTS zz_prueba_mov');
    $pdo->exec("UPDATE users SET role_id = {$u2Role}, updated_at = updated_at WHERE id = 2");
    if ($tmpRole) {
        $pdo->exec("DELETE FROM role_permissions WHERE role_id = {$tmpRole}");
        $pdo->exec("DELETE FROM roles WHERE id = {$tmpRole}");
    }
    $ids = $pdo->query("SELECT id FROM assets WHERE custom_code LIKE '{$tag}%'")->fetchAll(PDO::FETCH_COLUMN);
    if ($ids) {
        $in = implode(',', array_map('intval', $ids));
        $pdo->exec("DELETE FROM inventory_verification_history WHERE asset_id IN ({$in})");
        $pdo->exec("DELETE FROM inventory_verifications WHERE asset_id IN ({$in})");
        $pdo->exec("DELETE FROM movements WHERE asset_id IN ({$in})");
        $pdo->exec("DELETE FROM asset_photos WHERE asset_id IN ({$in})");
        $pdo->exec("DELETE FROM audit_logs WHERE id > {$maxAudit} AND (affected_table = 'assets' AND affected_record_id IN ({$in}) OR module = 'Inventario')");
        foreach (explode(",", $in) as $qid) { array_map("unlink", glob(test_uploads_dir() . "/qrs/qrc_" . (int)$qid . "_*.png") ?: []); }   // Fase 8: QR locales de los bienes de prueba
        $pdo->exec("DELETE FROM assets WHERE id IN ({$in})");
    }
    $pdo->exec("DELETE FROM inventory_verification_history WHERE id > {$maxHist}");
}
check('final: sin bienes, movimientos, verificaciones ni roles de prueba', (int)$one("SELECT COUNT(*) FROM assets WHERE custom_code LIKE '{$tag}%'") === 0
    && (int)$one('SELECT COUNT(*) FROM inventory_verifications WHERE id > :v', ['v' => $maxVer]) === 0 && (int)$one("SELECT COUNT(*) FROM roles WHERE name LIKE 'ZZ%'") === 0
    && (int)$one("SELECT COUNT(*) FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = DATABASE() AND TRIGGER_NAME LIKE 'zz_%'") === 0);
check('final: bien 10 intacto', $row(10) == $ref);

echo $fails ? "\n{$fails} FALLA(S)\n" : "\nTodas las pruebas de movimientos e historial OK\n";
exit($fails ? 1 : 0);
