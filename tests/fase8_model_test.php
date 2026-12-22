<?php
/**
 * Fase 8 · Modelo operativo de bienes: código patrimonial, categoría, estado operativo (ACTIVO / ARCHIVADO / DADO_DE_BAJA),
 * baja y archivamiento explícitos, visibilidad institucional, reportes y dashboard sin datos contables, QR con el código,
 * inventario con el nuevo estado, catálogos nuevos y ubicaciones. Cubre los 36 casos del punto 26 del requerimiento.
 * Contra db_patrimonio_test (vía smoke_runner, red bloqueada). PHP CLI:
 *   C:\xampp\php\php.exe tests/fase8_model_test.php
 * Crea bienes ZZF8…, un motivo de archivamiento, una categoría, un rol y dos campañas temporales; todo se borra al final
 * (con sus movimientos, verificaciones, auditoría y archivos QR) y el bien 10 y la ubicación modificada quedan como estaban.
 */
$root = dirname(__DIR__);
require_once __DIR__ . '/bootstrap_uploads.php';   // carpeta de archivos de prueba (fotos y QR), fuera de public/
require_once "{$root}/database/tools/_guard.php";
[$pdo] = guard_connect([__FILE__]);   // sólo db_patrimonio_test
$pdo->exec("SET @movimientos_mantenimiento = 'AUTORIZADO'");   // limpieza de la copia (historial de sólo inserción)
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
    return [$meta['status'] ?? null, json_decode($raw, true), $raw, $meta];
}
$one = function (string $sql, array $p = []) use ($pdo) { $s = $pdo->prepare($sql); $s->execute($p); return $s->fetchColumn(); };
$row = fn(int $id) => $pdo->query("SELECT * FROM assets WHERE id = {$id}")->fetch(PDO::FETCH_ASSOC);
$movs = fn(int $id, string $type) => (int)$one('SELECT COUNT(*) FROM movements WHERE asset_id = ? AND movement_type = ?', [$id, $type]);
$audits = fn(int $id, string $action) => (int)$one("SELECT COUNT(*) FROM audit_logs WHERE affected_table = 'assets' AND affected_record_id = ? AND action = ?", [$id, $action]);
$okStatus = fn($st) => $st === 200 || $st === null;
$csvRows = function (string $raw): array {
    $fh = fopen('php://memory', 'w+');
    fwrite($fh, substr($raw, 3));
    rewind($fh);
    $rows = [];
    while (($r = fgetcsv($fh, 0, ';')) !== false) {
        $rows[] = $r;
    }
    return $rows;
};
$pdfText = function (string $pdf): string {
    preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $pdf, $m);
    $txt = '';
    foreach ($m[1] as $stream) {
        $d = @gzuncompress($stream);
        if ($d !== false && preg_match_all('/\((.*?)\)\s*Tj/s', $d, $t)) {
            $txt .= implode("\n", $t[1]) . "\n";
        }
    }
    return mb_convert_encoding($txt, 'UTF-8', 'ISO-8859-1');
};
define('ROOT_DIR', $root);
require_once "{$root}/app/Services/QrEncoder.php";

// ── Datos de referencia ─────────────────────────────────────────────────────────────────────────
$OPER = "operational_status IN ('ACTIVO', 'ARCHIVADO')";
$ref = $row(10);
$cat = (int)$one("SELECT id FROM asset_categories WHERE code = 'INF'");
$catName = (string)$one('SELECT name FROM asset_categories WHERE id = ?', [$cat]);
$maxMov = (int)$one('SELECT COALESCE(MAX(id), 0) FROM movements');
$maxAudit = (int)$one('SELECT COALESCE(MAX(id), 0) FROM audit_logs');
$auditBaseline = (int)$one('SELECT COUNT(*) FROM audit_logs');
$movBaseline = (int)$one('SELECT COUNT(*) FROM movements');
$u2Role = (int)$one('SELECT role_id FROM users WHERE id = 2');
$locRef = $pdo->query('SELECT * FROM locations WHERE id = ' . (int)$ref['location_id'])->fetch(PDO::FETCH_ASSOC);
$tag = 'ZZF8' . strtoupper(bin2hex(random_bytes(2)));
$zeros = '00' . random_int(1000000, 9999999);   // código con ceros iniciales
$base = ['type' => 'PRUEBA FASE 8', 'category_id' => $cat, 'entry_date' => '2026-10-01', 'asset_status' => 'Bueno',
         'responsible_id' => $ref['responsible_id'], 'office_id' => $ref['office_id'], 'location_id' => $ref['location_id'],
         'brand' => 'MARCA F8', 'model' => 'MOD F8', 'serial_number' => 'SER-F8', 'characteristics' => 'Detalle', 'observations' => 'Obs F8'];
$idOf = fn(string $code) => (int)$one('SELECT id FROM assets WHERE custom_code = ?', [$code]);
$tmpRole = 0;
$camps = [];
$reasonId = 0;
$inactiveReason = 0;
$tmpCat = 0;
$created = [];

try {
    // Migración 009: el motivo de archivamiento es un Motivo de Baja (discharge_reasons)
    $pdo->exec("INSERT INTO discharge_reasons (code, name, status) VALUES ('ZZAR', 'PRUEBA F8 EN DESUSO', 1), ('ZZAX', 'PRUEBA F8 INACTIVO', 0)");
    $reasonId = (int)$one("SELECT id FROM discharge_reasons WHERE code = 'ZZAR'");
    $inactiveReason = (int)$one("SELECT id FROM discharge_reasons WHERE code = 'ZZAX'");

    // ── 1–5 · Alta ──────────────────────────────────────────────────────────────────────────────
    [$st, $j] = req('POST', '/api/bienes/guardar', ['custom_code' => ''] + $base);
    check('1 · Alta sin código patrimonial → 422 (no se genera uno automático)', $st === 422 && ($j['success'] ?? null) === false
        && (int)$one("SELECT COUNT(*) FROM assets WHERE type = 'PRUEBA FASE 8'") === 0, "status {$st}");
    [$st, $j] = req('POST', '/api/bienes/guardar', ['custom_code' => $ref['custom_code']] + $base);
    check('2 · Alta con código duplicado → 422', $st === 422 && (int)$one('SELECT COUNT(*) FROM assets WHERE custom_code = ?', [$ref['custom_code']]) === 1, "status {$st}");
    $bajaCode = (string)$one("SELECT custom_code FROM assets WHERE operational_status = 'DADO_DE_BAJA' AND deleted_at IS NOT NULL ORDER BY id LIMIT 1");
    [$st, $j] = req('POST', '/api/bienes/guardar', ['custom_code' => $bajaCode] + $base);
    check('2 · Alta con el código de un bien DADO DE BAJA → 422 (los códigos no se reutilizan)', $st === 422 && strpos($j['message'] ?? '', 'dado de baja') !== false, "status {$st}");
    [$st, $j] = req('POST', '/api/bienes/guardar', ['custom_code' => strtolower($ref['custom_code'] . '')] + $base);
    check('2 · Alta con el código duplicado en otra capitalización → 422', ctype_digit($ref['custom_code']) || $st === 422, "status {$st}");
    [$st, $j] = req('POST', '/api/bienes/guardar', ['custom_code' => "  {$tag}A  ", 'category_id' => ''] + $base);
    check('4 · Alta sin categoría → 422', $st === 422 && $idOf("{$tag}A") === 0, "status {$st}");
    [$st, $j] = req('POST', '/api/bienes/guardar', ['custom_code' => "  {$zeros}  "] + $base);
    $Z = $idOf($zeros);
    $created[] = $Z;
    check('3 · Alta con ceros iniciales → se conserva el código como texto (y sin espacios accidentales)', ($j['success'] ?? null) === true && $Z > 0
        && $one('SELECT custom_code FROM assets WHERE id = ?', [$Z]) === $zeros, "status {$st}");
    $z = $Z ? $row($Z) : [];
    check('5 · Alta con categoría válida → OK, estado ACTIVO, movimiento de Alta y sin datos administrativos ficticios', $z && (int)$z['category_id'] === $cat
        && $z['operational_status'] === 'ACTIVO' && $z['deleted_at'] === null && $movs($Z, 'Alta') === 1 && !array_key_exists('subgroup_id', $z) && !array_key_exists('funding_source_id', $z));   // Fase 14: columnas eliminadas
    [$st, $j] = req('POST', '/api/bienes/guardar', ['custom_code' => "{$tag}A"] + $base);
    $A = $idOf("{$tag}A");
    $created[] = $A;
    [$st, $j] = req('POST', '/api/bienes/guardar', ['custom_code' => "{$tag}B", 'type' => '<script>alert(1)</script>', 'asset_status' => 'Malo'] + $base);
    $B = $idOf("{$tag}B");
    $created[] = $B;
    check('precondición: bienes de prueba A y B registrados', $A > 0 && $B > 0);

    // ── 6–8 · Visibilidad y permisos ────────────────────────────────────────────────────────────
    [$st, $j] = req('POST', '/api/bienes/datatable', ['draw' => 1, 'start' => 0, 'length' => 10], '2');
    check('6 · Usuario autorizado NO creador (usuario 2) ve el padrón institucional completo', $st === 200
        && ($j['recordsTotal'] ?? -1) === (int)$one("SELECT COUNT(*) FROM assets WHERE {$OPER}") && (int)$one('SELECT COUNT(*) FROM assets WHERE created_by = 2') < ($j['recordsTotal'] ?? 0), "status {$st}");
    [$st, $j] = req('GET', "/api/bienes/detalle/{$A}", [], '2');
    check('6 · …y el detalle de un bien registrado por otro usuario', $st === 200 && ($j['data']['custom_code'] ?? '') === "{$tag}A", "status {$st}");
    $pdo->exec("INSERT INTO roles (name, description, status) VALUES ('ZZ PRUEBA F8', 'temporal', 1)");
    $tmpRole = (int)$pdo->lastInsertId();
    $setPerms = function (array $codes) use ($pdo, $tmpRole) {
        $pdo->exec("DELETE FROM role_permissions WHERE role_id = {$tmpRole}");
        if ($codes) {
            $in = implode(',', array_map(fn($c) => $pdo->quote($c), $codes));
            $pdo->exec("INSERT INTO role_permissions (role_id, permission_id) SELECT {$tmpRole}, id FROM permissions WHERE code IN ({$in})");
        }
    };
    $pdo->exec("UPDATE users SET role_id = {$tmpRole}, updated_at = updated_at WHERE id = 2");
    $setPerms(['DASHBOARD_VIEW']);
    [$s1] = req('POST', '/api/bienes/datatable', ['draw' => 1], '2');
    [$s2] = req('GET', "/api/bienes/detalle/{$A}", [], '2');
    [$s3] = req('GET', '/bienes', [], '2');
    check('7 · Usuario sin ASSET_VIEW → 403 en listado y detalle; la pantalla redirige', $s1 === 403 && $s2 === 403 && $s3 === 302, "{$s1}/{$s2}/{$s3}");
    $setPerms(['ASSET_VIEW']);
    $snapA = $row($A);
    [$s1] = req('POST', "/api/bienes/actualizar/{$A}", ['custom_code' => "{$tag}A", 'model' => 'X'] + $base, '2');
    [$s2] = req('POST', "/bienes/eliminar/{$A}", ['discharge_date' => $one('SELECT CURDATE()'), 'discharge_reason' => 'OB'], '2');
    [$s3] = req('POST', "/bienes/archivar/{$A}", ['archive_reason_id' => $reasonId], '2');
    [$s4] = req('POST', '/api/bienes/guardar', ['custom_code' => "{$tag}C"] + $base, '2');
    check('8 · Editar sin ASSET_EDIT → 403 (también baja, archivar y alta sin su permiso) y nada cambia', $s1 === 403 && $s2 === 403 && $s3 === 403 && $s4 === 403
        && $row($A) == $snapA && $idOf("{$tag}C") === 0, "{$s1}/{$s2}/{$s3}/{$s4}");
    $setPerms(['ASSET_VIEW', 'ASSET_EDIT', 'ASSET_DELETE']);
    [$s1] = req('POST', "/bienes/archivar/{$A}", ['archive_reason_id' => $reasonId], '2');
    [$s2] = req('POST', "/bienes/reactivar/{$A}", [], '2');
    check('31 · ASSET_EDIT y ASSET_DELETE no alcanzan para archivar / reactivar (ASSET_ARCHIVE)', $s1 === 403 && $s2 === 403 && $row($A)['operational_status'] === 'ACTIVO', "{$s1}/{$s2}");
    $setPerms(['ASSET_VIEW']);
    [$s1] = req('GET', '/asset-categories', [], '2');
    [$s2] = req('POST', '/api/asset-categories/guardar', ['code' => 'ZZC', 'name' => 'X'], '2');
    [$s3] = req('GET', '/archive-reasons', [], '2');   // Fase 13: pantalla retirada (404)
    check('31 · Catálogos nuevos con los permisos de catálogos existentes (sin CATALOG_VIEW / CATALOG_EDIT → denegado)', $s1 === 302 && $s2 === 403 && $s3 === 404, "{$s1}/{$s2}/{$s3}");
    $pdo->exec("UPDATE users SET role_id = {$u2Role}, updated_at = updated_at WHERE id = 2");

    // ── 9–13, 19 · Baja ─────────────────────────────────────────────────────────────────────────
    $baja = ['discharge_date' => $one('SELECT CURDATE()'), 'discharge_reason' => 'RO', 'discharge_document' => 'DENUNCIA F8', 'discharge_observations' => 'Sustraído'];
    $pdo->exec("CREATE TRIGGER zz_prueba_f8 BEFORE INSERT ON movements FOR EACH ROW
                BEGIN IF NEW.movement_type = 'Baja' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'fallo forzado (prueba)'; END IF; END");
    $auditsBefore = (int)$one("SELECT COUNT(*) FROM audit_logs WHERE affected_table = 'assets' AND affected_record_id = ?", [$Z]);
    [$st, $j] = req('POST', "/bienes/eliminar/{$Z}", $baja);
    $pdo->exec('DROP TRIGGER IF EXISTS zz_prueba_f8');
    $z = $row($Z);
    check('13 · Baja en transacción: si falla el movimiento, el bien sigue ACTIVO, sin datos de baja ni auditoría', ($j['success'] ?? null) === false && $st === 500
        && $z['operational_status'] === 'ACTIVO' && $z['discharged_at'] === null && $z['discharge_reason'] === null && $movs($Z, 'Baja') === 0
        && (int)$one("SELECT COUNT(*) FROM audit_logs WHERE affected_table = 'assets' AND affected_record_id = ?", [$Z]) === $auditsBefore
        && strpos(json_encode($j), 'fallo forzado') === false, "status {$st}");
    [$st, $j] = req('POST', "/bienes/eliminar/{$Z}", $baja);
    $z = $row($Z);
    check('9 · Dar de baja → estado DADO DE BAJA con fecha, motivo, documento, observación y usuario', ($j['success'] ?? null) === true && $z['operational_status'] === 'DADO_DE_BAJA'
        && $z['discharge_date'] === $baja['discharge_date'] && $z['discharge_reason'] === 'RO' && $z['discharge_document'] === 'DENUNCIA F8'
        && $z['discharge_observations'] === 'Sustraído' && (int)$z['discharged_by'] === 1 && $z['discharged_at'] !== null, "status {$st}");
    check('19 · La nueva baja NO usa deleted_at', $z['deleted_at'] === null);
    $mv = $pdo->query("SELECT * FROM movements WHERE asset_id = {$Z} AND movement_type = 'Baja'")->fetch(PDO::FETCH_ASSOC);
    $after = json_decode((string)($mv['snapshot_after'] ?? ''), true);
    check('11 · La baja genera movimiento BAJA (motivo, documento, fecha, origen, antes/después)', $movs($Z, 'Baja') === 1 && $mv['reason'] === 'RO - ROBO'
        && $mv['document_reference'] === 'DENUNCIA F8' && $mv['movement_date'] === $baja['discharge_date'] && (int)$mv['origin_office_id'] === (int)$ref['office_id']
        && ($after['operational_status'] ?? '') === 'DADO_DE_BAJA' && ($after['dado_de_baja'] ?? false) === true);
    $aud = json_decode((string)$one("SELECT details FROM audit_logs WHERE affected_table = 'assets' AND affected_record_id = ? AND action = 'BAJA'", [$Z]), true);
    check('12 · La baja genera auditoría BAJA con el estado anterior y el nuevo', $audits($Z, 'BAJA') === 1 && ($aud['old']['operational_status'] ?? '') === 'ACTIVO'
        && ($aud['new']['operational_status'] ?? '') === 'DADO_DE_BAJA' && ($aud['new']['discharge_reason'] ?? '') === 'RO');
    [$st, $j] = req('POST', "/bienes/eliminar/{$Z}", $baja);
    check('10 · Dar de baja dos veces → 422, sin segundo movimiento ni auditoría', $st === 422 && $movs($Z, 'Baja') === 1 && $audits($Z, 'BAJA') === 1, "status {$st}");
    check('9 · El bien dado de baja conserva código, QR y registro', $z['custom_code'] === $zeros && (string)$z['qr_code'] !== '' && $row($Z) !== false);
    [$st, $j] = req('POST', '/api/bienes/datatable', ['draw' => 1, 'operational_status' => 'DADO_DE_BAJA', 'search' => ['value' => $zeros]]);
    [$st2, $j2] = req('POST', '/api/bienes/datatable', ['draw' => 1, 'search' => ['value' => $zeros]]);
    check('9 · El dado de baja se consulta en la búsqueda (filtro DADO DE BAJA) y sale del padrón operativo por defecto', ($j['recordsFiltered'] ?? -1) === 1 && ($j2['recordsFiltered'] ?? -1) === 0);
    [$st, $j] = req('POST', '/api/reports/bajas', ['search_text' => $zeros]);
    check('9 · …y en el reporte de bajas, con usuario y motivo', ($j['data']['recordsFiltered'] ?? -1) === 1 && ($j['data']['rows'][0]['discharge_reason_name'] ?? '') === 'ROBO'
        && !empty($j['data']['rows'][0]['user_name']));
    [$st, $j] = req('GET', "/api/bienes/detalle/{$Z}");
    check('9 · …y en el detalle histórico', ($j['data']['operational_status'] ?? '') === 'DADO_DE_BAJA' && ($j['data']['discharged_by_name'] ?? '') !== '');
    [$st] = req('POST', "/api/bienes/actualizar/{$Z}", ['custom_code' => $zeros] + $base);
    check('Un bien dado de baja no se edita (sólo consulta) → 422', $st === 422, "status {$st}");
    foreach (['sin motivo' => ['discharge_reason' => ''], 'fecha futura' => ['discharge_date' => '2099-01-01'], 'fecha inválida' => ['discharge_date' => '2026-13-01'],
              'motivo inexistente' => ['discharge_reason' => 'ZZ'], 'documento de 151' => ['discharge_document' => str_repeat('x', 151)]] as $label => $over) {
        [$st] = req('POST', "/bienes/eliminar/{$A}", array_merge($baja, $over));
        check("Baja rechazada por validación de servidor: {$label} → 422", $st === 422 && $row($A)['operational_status'] === 'ACTIVO', "status {$st}");
    }

    // ── 14–18 · Archivamiento y reactivación ────────────────────────────────────────────────────
    foreach (['sin motivo' => [], 'motivo inactivo' => ['archive_reason_id' => $inactiveReason], 'motivo inexistente' => ['archive_reason_id' => 999999],
              'observación de 2001' => ['archive_reason_id' => $reasonId, 'archive_observations' => str_repeat('o', 2001)]] as $label => $in) {
        [$st] = req('POST', "/bienes/archivar/{$A}", $in);
        check("Archivar rechazado: {$label} → 422", $st === 422 && $row($A)['operational_status'] === 'ACTIVO', "status {$st}");
    }
    [$st] = req('POST', "/bienes/archivar/{$A}", ['archive_reason_id' => $reasonId], '1', ['SMOKE_CSRF' => 'omitir']);
    [$st2] = req('POST', "/bienes/eliminar/{$A}", $baja, '1', ['SMOKE_CSRF' => 'incorrecto']);
    [$st3] = req('POST', "/bienes/reactivar/{$A}", [], '1', ['SMOKE_CSRF' => 'omitir']);
    check('30 · CSRF: archivar, dar de baja y reactivar sin token válido → 403 y nada cambia', $st === 403 && $st2 === 403 && $st3 === 403 && $row($A)['operational_status'] === 'ACTIVO', "{$st}/{$st2}/{$st3}");
    [$st, $j] = req('POST', "/bienes/archivar/{$A}", ['archive_reason_id' => $reasonId, 'archive_observations' => 'Guardado en almacén']);
    $a = $row($A);
    check('14 · Archivar → ARCHIVADO con fecha, motivo, usuario y observación', ($j['success'] ?? null) === true && $a['operational_status'] === 'ARCHIVADO'
        && (int)$a['archive_reason_id'] === $reasonId && (int)$a['archived_by'] === 1 && $a['archived_at'] !== null && $a['archive_observations'] === 'Guardado en almacén'
        && $a['deleted_at'] === null, "status {$st}");
    $mv = $pdo->query("SELECT * FROM movements WHERE asset_id = {$A} AND movement_type = 'Archivamiento'")->fetch(PDO::FETCH_ASSOC);
    check('15 · Archivar genera movimiento ARCHIVAMIENTO (motivo, observación, antes/después)', $movs($A, 'Archivamiento') === 1 && $mv['reason'] === 'PRUEBA F8 EN DESUSO'
        && $mv['observations'] === 'Guardado en almacén' && (json_decode($mv['snapshot_after'], true)['operational_status'] ?? '') === 'ARCHIVADO');
    check('16 · Archivar genera auditoría ARCHIVAR', $audits($A, 'ARCHIVAR') === 1);
    [$st] = req('POST', "/bienes/archivar/{$A}", ['archive_reason_id' => $reasonId]);
    check('Archivar un bien ya ARCHIVADO → 422', $st === 422 && $movs($A, 'Archivamiento') === 1, "status {$st}");
    [$st] = req('POST', "/bienes/reactivar/{$B}");
    check('Reactivar un bien ACTIVO → 422', $st === 422 && $movs($B, 'Reactivacion') === 0, "status {$st}");
    [$st, $j] = req('POST', "/api/bienes/actualizar/{$A}", ['custom_code' => "{$tag}A", 'model' => 'MOD ARCH'] + $base);
    check('Un bien ARCHIVADO sí puede editarse (sigue en el padrón)', ($j['success'] ?? null) === true && $row($A)['operational_status'] === 'ARCHIVADO' && $row($A)['model'] === 'MOD ARCH', "status {$st}");

    // ── 21 · Condición física ≠ estado operativo ───────────────────────────────────────────────
    // Fase 15: «Chatarra» ya no se ofrece como estado nuevo; se usa MALO (sigue siendo una condición, no un estado operativo)
    [$st, $j] = req('POST', "/api/bienes/actualizar/{$B}", ['custom_code' => "{$tag}B", 'type' => '<script>alert(1)</script>', 'asset_status' => 'Malo'] + $base);
    $b = $row($B);
    check('21 · Condición MALO no cambia el estado operativo (sigue ACTIVO) y una baja no cambia la condición', ($j['success'] ?? null) === true
        && $b['asset_status'] === 'Malo' && $b['operational_status'] === 'ACTIVO' && $row($Z)['asset_status'] === 'Bueno');
    [$st] = req('POST', '/api/bienes/datatable', ['draw' => 1, 'operational_status' => 'Chatarra']);
    check('21 · Un valor de condición no es un estado operativo válido → 422', $st === 422, "status {$st}");

    // ── 22–25 · Reportes y dashboard ────────────────────────────────────────────────────────────
    [$st, $j] = req('POST', '/api/reports/buscar', ['search_text' => $tag, 'operational_status' => 'TODOS', 'length' => 50]);
    $keys = array_keys($j['data']['rows'][0] ?? []);
    check('22 · Reporte de bienes sin campos administrativos (grupo, subgrupo, cuenta, costos, depreciación, fuente, SUNASS)', $keys
        && !array_intersect($keys, ['group_name', 'subgroup_name', 'asset_account', 'historical_cost', 'net_value', 'accumulated_depreciation_prior', 'funding_name', 'sunass_class'])
        && array_intersect(['custom_code', 'type', 'category_name', 'operational_status', 'asset_status', 'location_name'], $keys) === ['custom_code', 'type', 'category_name', 'operational_status', 'asset_status', 'location_name']);
    $t = $j['data']['totals'] ?? [];
    check('22 · Totales del reporte por estado operativo (filtro del bien de prueba: 1 activo, 1 archivado)', ($t['by_operational']['ACTIVO'] ?? -1) === 1
        && ($t['by_operational']['ARCHIVADO'] ?? -1) === 1 && !isset($t['historical_cost']));
    [$st] = req('POST', '/api/reports/buscar', ['group_id' => 1, 'value_min' => 'abc']);
    check('22 · Los filtros administrativos retirados se ignoran (no filtran ni fallan)', $st === 200, "status {$st}");
    [$st, $j] = req('GET', '/api/dashboard/padron');
    $c = $j['data']['cards'] ?? [];
    check('23 · Dashboard sin valores contables (costo, depreciación, valor neto)', $st === 200 && $c && !array_intersect_key($c, array_flip(['historical_cost', 'depreciation', 'net_value'])), "status {$st}");
    check('24 · Dashboard muestra activos / archivados / bajas = SQL', ($c['activos'] ?? -1) === (int)$one("SELECT COUNT(*) FROM assets WHERE operational_status = 'ACTIVO'")
        && ($c['archivados'] ?? -1) === (int)$one("SELECT COUNT(*) FROM assets WHERE operational_status = 'ARCHIVADO'") && $c['archivados'] >= 1
        && ($c['dados_de_baja'] ?? -1) === (int)$one("SELECT COUNT(*) FROM assets WHERE operational_status = 'DADO_DE_BAJA'"));
    $dist = $j['data']['distributions'] ?? [];
    $catRow = array_values(array_filter($dist['category'] ?? [], fn($r) => $r['label'] === $catName))[0] ?? [];
    check('25 · Dashboard con distribución por ubicación y por categoría (incluye la categoría de los bienes de prueba)', isset($dist['location'], $dist['category'])
        && array_sum(array_column($dist['location'], 'total')) === (int)$one("SELECT COUNT(*) FROM assets WHERE {$OPER}")
        && ($catRow['total'] ?? -1) === (int)$one("SELECT COUNT(*) FROM assets WHERE {$OPER} AND category_id = ?", [$cat]));
    [$st, , $html] = req('GET', '/');
    check('23 · Pantalla del dashboard sin "Valor neto" ni "Depreciación"', $okStatus($st) && stripos($html, 'Valor neto') === false && stripos($html, 'Depreciación acumulada') === false
        && strpos($html, 'Archivados') !== false);

    // ── 26–27 · QR con el código patrimonial ────────────────────────────────────────────────────
    $b = $row($B);
    $qrFile = test_uploads_dir() . '/qrs/' . basename((string)$b['qr_code']);
    check('26 · QR nuevo generado localmente al dar de alta (archivo qrc_{id}_{hash}.png)', preg_match("#/qrs/qrc_{$B}_[0-9a-f]{8}\\.png\$#", (string)$b['qr_code']) === 1 && is_file($qrFile));
    check('26 · El PNG del QR codifica EXACTAMENTE el código patrimonial', is_file($qrFile) && file_get_contents($qrFile) === \App\Services\QrEncoder::png("{$tag}B", 8));
    $zq = test_uploads_dir() . '/qrs/' . basename((string)$row($Z)['qr_code']);
    check('26 · Con ceros iniciales: el QR conserva el código como texto', is_file($zq) && file_get_contents($zq) === \App\Services\QrEncoder::png($zeros, 8)
        && \App\Services\QrEncoder::matrix($zeros) !== \App\Services\QrEncoder::matrix(ltrim($zeros, '0')));
    check('27 · El QR no depende de la URL ni del id: distinto del QR de la URL de la ficha y sin "http"', file_get_contents($qrFile) !== \App\Services\QrEncoder::png("http://localhost/invent/bienes/ficha/{$B}", 8)
        && strpos($b['qr_code'], 'http') === false);
    [$st, $j] = req('GET', '/api/bienes/buscar-por-codigo?code=' . urlencode("{$tag}B"));
    [$st2, $j2] = req('GET', '/api/bienes/buscar-por-codigo?code=' . urlencode("https://otro-dominio.pe/invent/bienes/ficha/{$B}"));
    [$st3] = req('GET', '/api/bienes/buscar-por-codigo?code=' . urlencode($zeros));
    check('27 · Consulta por QR: por código (nuevo) y por URL antigua de otro dominio (compatibilidad); incluye dados de baja', ($j['data']['id'] ?? 0) === $B && ($j2['data']['id'] ?? 0) === $B && $st3 === 200);

    // ── 28–29 · Inyección y XSS ─────────────────────────────────────────────────────────────────
    $total = (int)$one('SELECT COUNT(*) FROM assets');
    [$s1] = req('POST', '/api/bienes/datatable', ['draw' => 1, 'operational_status' => "ACTIVO' OR '1'='1"]);
    [$s2, $j2] = req('POST', '/api/bienes/datatable', ['draw' => 1, 'search' => ['value' => "' OR 1=1 -- "]]);
    [$s3] = req('POST', '/api/reports/buscar', ['category_id' => '1 OR 1=1']);
    [$s4] = req('GET', '/api/bienes/buscar-por-codigo?code=' . urlencode("' OR '1'='1"));
    [$s5] = req('POST', '/api/reports/buscar', ['order_by' => 'custom_code; DROP TABLE assets']);
    check('28 · SQL injection en filtros bloqueada (estado → 422, búsqueda → 0, categoría → 422, código → 404, ORDER BY ignorado)', $s1 === 422 && $s2 === 200
        && ($j2['recordsFiltered'] ?? -1) === 0 && $s3 === 422 && $s4 === 404 && $s5 === 200 && (int)$one('SELECT COUNT(*) FROM assets') === $total, "{$s1}/{$s2}/{$s3}/{$s4}/{$s5}");
    [$st, , $raw] = req('POST', '/api/bienes/datatable', ['draw' => 1, 'search' => ['value' => "{$tag}B"]]);
    $dt = json_decode($raw, true);
    check('29 · XSS: el nombre con <script> sale escapado en el listado', strpos($dt['data'][0]['type_info'] ?? '', '&lt;script&gt;') !== false && strpos($raw, '<script>') === false);
    check('29 · XSS: la vista de bienes inserta los datos dinámicos con esc()/textContent', substr_count((string)file_get_contents("{$root}/app/Views/assets/index.php"), 'esc(') >= 15);

    // ── 32 · Reportes CSV / PDF ─────────────────────────────────────────────────────────────────
    [$st, , $raw] = req('GET', '/reports/csv/bienes?' . http_build_query(['search_text' => $tag, 'operational_status' => 'TODOS']));
    $rows = $csvRows($raw);
    $H = array_flip($rows[0] ?? []);
    $rb = array_values(array_filter($rows, fn($r) => $r[0] === "{$tag}B"))[0] ?? [];
    $ra = array_values(array_filter($rows, fn($r) => $r[0] === "{$tag}A"))[0] ?? [];
    check('32 · CSV de reportes: columnas operativas, filas del filtro, nombre con fórmula/HTML como texto', $okStatus($st) && count($rows) === 3 && count($rows[0]) === 22
        && ($rb[$H['Nombre del Bien']] ?? '') === '<script>alert(1)</script>' && ($rb[$H['Categoría']] ?? '') === $catName
        && ($ra[$H['Estado Operativo']] ?? '') === 'ARCHIVADO' && ($ra[$H['Motivo de Archivamiento']] ?? '') === 'PRUEBA F8 EN DESUSO' && ($ra[$H['Fecha de Archivamiento']] ?? '') !== '');
    [$st, , $raw] = req('GET', '/reports/csv/bajas?' . http_build_query(['search_text' => $zeros]));
    $rows = $csvRows($raw);
    check('32 · CSV de bajas: el bien dado de baja con fecha, motivo y documento', count($rows) === 2 && $rows[1][0] === $zeros && strpos($rows[1][4], 'ROBO') !== false && strpos($rows[1][5], 'DENUNCIA F8') !== false);
    [$st, , $raw] = req('GET', '/reports/pdf/bienes?' . http_build_query(['search_text' => $tag, 'operational_status' => 'TODOS']));
    $txt = $pdfText($raw);
    check('32 · PDF de reportes: válido, con estado operativo, sin importes', $okStatus($st) && strncmp($raw, '%PDF', 4) === 0 && strpos($txt, 'ARCHIVADO') !== false
        && strpos($txt, 'Costo') === false && strpos($txt, 'S/ ') === false);
    [$st, , $raw] = req('GET', "/bienes/ficha/{$A}");
    $txt = $pdfText($raw);
    check('Ficha PDF operativa: una página, con situación ARCHIVADO y sin secciones contables', $okStatus($st) && strncmp($raw, '%PDF', 4) === 0 && substr_count($raw, '/Type /Page') - substr_count($raw, '/Type /Pages') === 1
        && strpos($txt, 'ARCHIVADO') !== false && strpos($txt, 'DEPRECIACI') === false && strpos($txt, 'SUNASS') === false && strpos($txt, 'Grupo Gen') === false);
    [$st, , $raw] = req('GET', '/bienes/exportar?operational_status=DADO_DE_BAJA');
    $rows = $csvRows($raw);
    check('CSV de Bienes filtrado por estado DADO DE BAJA', count($rows) - 1 === (int)$one("SELECT COUNT(*) FROM assets WHERE operational_status = 'DADO_DE_BAJA'")
        && count(array_filter(array_slice($rows, 1), fn($r) => $r[11] !== 'DADO DE BAJA')) === 0);

    // ── 33–34 · Inventario ──────────────────────────────────────────────────────────────────────
    $pdo->exec("INSERT INTO inventory_campaigns (year, title, status, start_date) VALUES (2089, 'PRUEBA F8 ABIERTA', 'OPEN', '2089-01-01')");
    $cOpen = $camps[] = (int)$pdo->lastInsertId();
    $pdo->exec("INSERT INTO inventory_campaigns (year, title, status, start_date, closed_at, closed_by) VALUES (2088, 'PRUEBA F8 CERRADA', 'CLOSED', '2088-01-01', NOW(), 1)");
    $cClosed = $camps[] = (int)$pdo->lastInsertId();
    [$st, $j] = req('GET', '/api/inventario/buscar-bien?' . http_build_query(['query' => "{$tag}A", 'campaign_id' => $cOpen]));
    check('33 · Inventario: escanear el código (contenido del QR nuevo) encuentra el bien ARCHIVADO (inventariable)', ($j['data']['asset']['id'] ?? 0) === $A, "status {$st}");
    [$st, $j] = req('GET', '/api/inventario/buscar-bien?' . http_build_query(['query' => "http://192.168.1.5/invent/bienes/ficha/{$B}", 'campaign_id' => $cOpen]));
    check('33 · Inventario: un QR antiguo (URL de ficha) sigue funcionando', ($j['data']['asset']['id'] ?? 0) === $B, "status {$st}");
    [$st, $j] = req('GET', '/api/inventario/buscar-bien?' . http_build_query(['query' => $zeros, 'campaign_id' => $cOpen]));
    check('33 · Inventario: un bien DADO DE BAJA no es inventariable (422 con mensaje)', $st === 422 && strpos($j['message'] ?? '', 'DADO DE BAJA') !== false, "status {$st}");
    [$st, $j] = req('POST', '/api/inventario/verificar', ['campaign_id' => $cOpen, 'asset_id' => $A, 'found' => '1', 'asset_status' => 'Regular']);
    check('33 · Inventario: se verifica un bien ARCHIVADO (la verificación actualiza su condición, como antes)', ($j['success'] ?? null) === true && $row($A)['asset_status'] === 'Regular'
        && $row($A)['operational_status'] === 'ARCHIVADO', "status {$st}");
    [$st] = req('POST', '/api/inventario/verificar', ['campaign_id' => $cOpen, 'asset_id' => $Z, 'found' => '1', 'asset_status' => 'Bueno']);
    check('33 · Inventario: verificar un bien DADO DE BAJA → 422', $st === 422 && (int)$one('SELECT COUNT(*) FROM inventory_verifications WHERE campaign_id = ? AND asset_id = ?', [$cOpen, $Z]) === 0, "status {$st}");
    [$st, $j] = req('POST', '/api/reports/inventario', ['campaign_id' => $cOpen, 'length' => 1]);
    check('33 · Padrón de la campaña abierta = activos + archivados (sin dados de baja)', ($j['data']['totals']['campaign_stats']['total_assets'] ?? -1) === (int)$one("SELECT COUNT(*) FROM assets WHERE {$OPER}"));
    [$st] = req('POST', '/api/inventario/verificar', ['campaign_id' => $cClosed, 'asset_id' => $B, 'found' => '1', 'asset_status' => 'Bueno']);
    check('34 · Campaña cerrada sigue protegida: no admite verificaciones (422)', $st === 422 && (int)$one('SELECT COUNT(*) FROM inventory_verifications WHERE campaign_id = ?', [$cClosed]) === 0, "status {$st}");

    // ── 17–18 · Reactivar ───────────────────────────────────────────────────────────────────────
    [$st, $j] = req('POST', "/bienes/reactivar/{$A}", ['observations' => 'Vuelve a uso']);
    $a = $row($A);
    check('17 · Reactivar → ACTIVO, con movimiento REACTIVACIÓN y auditoría REACTIVAR', ($j['success'] ?? null) === true && $a['operational_status'] === 'ACTIVO'
        && $movs($A, 'Reactivacion') === 1 && $audits($A, 'REACTIVAR') === 1, "status {$st}");
    [$st, $j] = req('GET', "/api/bienes/historial/{$A}");
    $types = array_column($j['data']['rows'] ?? [], 'movement_type');
    check('18 · Reactivar conserva el historial: Alta, Archivamiento y Reactivacion en el historial; datos del último archivamiento conservados',
        in_array('Archivamiento', $types, true) && in_array('Reactivacion', $types, true) && in_array('Alta', $types, true)
        && (int)$a['archive_reason_id'] === $reasonId && $a['archived_at'] !== null && $audits($A, 'ARCHIVAR') === 1);
    [$st] = req('POST', "/bienes/reactivar/{$Z}");
    check('Reactivar un bien DADO DE BAJA → 422 (la baja es definitiva)', $st === 422 && $row($Z)['operational_status'] === 'DADO_DE_BAJA', "status {$st}");
    [$st, $j] = req('POST', '/api/reports/movimientos', ['search_text' => $tag, 'length' => 50]);
    check('Reporte de movimientos con los tipos nuevos (Archivamiento, Reactivacion)', ($j['data']['totals']['by_type']['Archivamiento'] ?? 0) === 1 && ($j['data']['totals']['by_type']['Reactivacion'] ?? 0) === 1);

    // ── 20 · Bajas históricas (deleted_at) ──────────────────────────────────────────────────────
    $hist = (int)$one('SELECT COUNT(*) FROM assets WHERE deleted_at IS NOT NULL');
    check('20 · Todo bien antiguo con deleted_at está representado como DADO DE BAJA (con discharged_at = deleted_at)', $hist > 0
        && (int)$one("SELECT COUNT(*) FROM assets WHERE deleted_at IS NOT NULL AND operational_status = 'DADO_DE_BAJA' AND discharged_at = deleted_at") === $hist);
    $histId = (int)$one('SELECT id FROM assets WHERE deleted_at IS NOT NULL ORDER BY id LIMIT 1');
    [$st, $j] = req('GET', "/api/bienes/detalle/{$histId}");
    check('20 · …y su detalle se consulta como DADO DE BAJA (deleted_at conservado)', ($j['data']['operational_status'] ?? '') === 'DADO_DE_BAJA' && ($j['data']['deleted_at'] ?? null) !== null);

    // ── 35–36 · Historial anterior visible ──────────────────────────────────────────────────────
    $histMov = (int)$one("SELECT asset_id FROM movements WHERE id <= {$maxMov} ORDER BY id LIMIT 1");
    [$st, $j] = req('GET', "/api/bienes/historial/{$histMov}");
    [$st2, $j2] = req('POST', '/api/reports/movimientos', ['length' => 1]);
    check('35 · Movimientos históricos siguen visibles (historial del bien y reporte; ninguno se modificó)', ($j['data']['total'] ?? 0) >= 1
        && ($j2['data']['recordsTotal'] ?? -1) === (int)$one('SELECT COUNT(*) FROM movements') && (int)$one("SELECT COUNT(*) FROM movements WHERE id <= {$maxMov}") === $movBaseline);
    check('36 · Auditoría histórica sigue visible e intacta (ningún registro anterior borrado)', (int)$one("SELECT COUNT(*) FROM audit_logs WHERE id <= {$maxAudit}") === $auditBaseline);

    // ── Catálogos nuevos y ubicaciones ──────────────────────────────────────────────────────────
    [$st, $j] = req('POST', '/api/asset-categories/guardar', ['code' => 'zzf8', 'name' => 'Prueba categoría', 'description' => 'temporal', 'status' => '1']);
    $tmpCat = (int)$one("SELECT id FROM asset_categories WHERE code = 'ZZF8'");
    check('Categorías: alta con código y nombre en mayúsculas', ($j['success'] ?? null) === true && $tmpCat > 0 && $one('SELECT name FROM asset_categories WHERE id = ?', [$tmpCat]) === 'PRUEBA CATEGORÍA', "status {$st}");
    [$st] = req('POST', '/api/asset-categories/guardar', ['code' => 'ZZF8', 'name' => 'Otra']);
    [$st2] = req('POST', '/api/asset-categories/guardar', ['code' => 'ZZ F8', 'name' => 'Otra']);
    [$st3] = req('POST', '/api/asset-categories/guardar', ['code' => 'ZZF9', 'name' => 'Otra', 'status' => '7']);
    check('Categorías: código duplicado, código con espacio y estado fuera de rango → 422', $st === 422 && $st2 === 422 && $st3 === 422, "{$st}/{$st2}/{$st3}");
    [$st] = req('POST', "/api/asset-categories/eliminar/{$cat}");
    check('Categorías: no se elimina una categoría asignada a bienes', $st === 422 && (int)$one('SELECT COUNT(*) FROM asset_categories WHERE id = ? AND deleted_at IS NULL', [$cat]) === 1, "status {$st}");
    [$st, , $html] = req('GET', '/asset-categories');
    check('Categorías: pantalla con las 7 categorías iniciales', $okStatus($st) && strpos($html, 'EQUIPOS INFORMÁTICOS') !== false && strpos($html, 'VEHÍCULOS') !== false);
    [$st] = req('POST', "/api/discharge-reasons/eliminar/{$reasonId}");
    check('Motivos de baja: no se elimina un motivo usado para archivar un bien (migración 009)', $st === 400
        && (int)$one('SELECT COUNT(*) FROM discharge_reasons WHERE id = ? AND deleted_at IS NULL', [$reasonId]) === 1, "status {$st}");
    [$st, $j] = req('POST', "/api/locations/actualizar/{$ref['location_id']}", ['code' => $locRef['code'], 'name' => $locRef['name'], 'address' => (string)$locRef['address'],
        'status' => (string)$locRef['status'], 'description' => 'Ambiente de prueba F8', 'office_id' => $ref['office_id']]);
    $l = $pdo->query('SELECT * FROM locations WHERE id = ' . (int)$ref['location_id'])->fetch(PDO::FETCH_ASSOC);
    check('Ubicación física: descripción y oficina relacionada (opcional)', ($j['success'] ?? null) === true && $l['description'] === 'Ambiente de prueba F8' && (int)$l['office_id'] === (int)$ref['office_id'], "status {$st}");
    [$st] = req('POST', "/api/locations/actualizar/{$ref['location_id']}", ['code' => $locRef['code'], 'name' => $locRef['name'], 'office_id' => 999999]);
    check('Ubicación física: oficina inexistente → 422', $st === 422, "status {$st}");
    [$st, , $html] = req('GET', '/bienes');
    check('Pantalla de bienes: formulario operativo sin campos administrativos', $okStatus($st) && strpos($html, 'name="category_id"') !== false && strpos($html, 'name="subgroup_id"') === false
        && strpos($html, 'name="historical_cost"') === false && strpos($html, 'name="funding_source_id"') === false && strpos($html, 'Nombre del bien') !== false
        && !preg_match('/(Warning|Notice|Fatal error): /', $html));
    [$st, , $html] = req('GET', '/');
    check('Menú: sin catálogos administrativos ni motivos de archivamiento propios; con categorías', strpos($html, '/funding-sources"') === false && strpos($html, '/groups"') === false
        && strpos($html, '/sunass-classes"') === false && strpos($html, '/asset-categories"') !== false && strpos($html, '/archive-reasons"') === false);   // Ajuste Fase 10: el archivamiento reutiliza «Motivos de Baja»
} finally {
    $pdo->exec('DROP TRIGGER IF EXISTS zz_prueba_f8');
    $pdo->exec("UPDATE users SET role_id = {$u2Role}, updated_at = updated_at WHERE id = 2");
    if ($tmpRole) {
        $pdo->exec("DELETE FROM role_permissions WHERE role_id = {$tmpRole}");
        $pdo->exec("DELETE FROM roles WHERE id = {$tmpRole}");
    }
    foreach ($camps as $cid) {
        $pdo->exec("DELETE FROM inventory_verification_history WHERE campaign_id = {$cid}");
        $pdo->exec("DELETE FROM inventory_verifications WHERE campaign_id = {$cid}");
        $pdo->exec("DELETE FROM inventory_campaigns WHERE id = {$cid}");
    }
    $ids = array_map('intval', $pdo->query("SELECT id FROM assets WHERE custom_code LIKE '{$tag}%' OR custom_code = " . $pdo->quote($zeros))->fetchAll(PDO::FETCH_COLUMN));
    if ($ids) {
        $in = implode(',', $ids);
        $pdo->exec("DELETE FROM movements WHERE asset_id IN ({$in})");
        $pdo->exec("DELETE FROM asset_photos WHERE asset_id IN ({$in})");
        foreach ($ids as $qid) {
            array_map('unlink', glob(test_uploads_dir() . "/qrs/qrc_{$qid}_*.png") ?: []);
        }
        $pdo->exec("DELETE FROM assets WHERE id IN ({$in})");
    }
    $pdo->exec("DELETE FROM movements WHERE id > {$maxMov}");
    $pdo->exec("DELETE FROM audit_logs WHERE id > {$maxAudit}");
    $pdo->exec("DELETE FROM asset_categories WHERE code LIKE 'ZZ%'");
    $pdo->exec("DELETE FROM discharge_reasons WHERE code LIKE 'ZZ%'");
    $pdo->prepare('UPDATE locations SET description = :d, office_id = :o, updated_at = :u WHERE id = :id')
        ->execute(['d' => $locRef['description'], 'o' => $locRef['office_id'], 'u' => $locRef['updated_at'], 'id' => $locRef['id']]);
    $cols = array_keys($ref);
    $pdo->prepare('UPDATE assets SET ' . implode(', ', array_map(fn($c) => "`{$c}` = :{$c}", $cols)) . ' WHERE id = :id_ref')->execute($ref + ['id_ref' => 10]);
}
check('final: sin bienes, campañas, catálogos, roles ni triggers de prueba; bien 10 y ubicación como estaban',
    (int)$one("SELECT COUNT(*) FROM assets WHERE custom_code LIKE 'ZZF8%' OR custom_code = ?", [$zeros]) === 0
    && (int)$one('SELECT COUNT(*) FROM inventory_campaigns WHERE year IN (2088, 2089)') === 0
    && (int)$one("SELECT COUNT(*) FROM discharge_reasons WHERE code LIKE 'ZZ%'") + (int)$one("SELECT COUNT(*) FROM asset_categories WHERE code LIKE 'ZZ%'") === 0
    && (int)$one("SELECT COUNT(*) FROM roles WHERE name LIKE 'ZZ%'") === 0
    && (int)$one("SELECT COUNT(*) FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = DATABASE() AND TRIGGER_NAME LIKE 'zz_%'") === 0
    && $row(10) == $ref && $pdo->query('SELECT * FROM locations WHERE id = ' . (int)$ref['location_id'])->fetch(PDO::FETCH_ASSOC) == $locRef
    && (int)$one('SELECT COUNT(*) FROM movements') === $movBaseline && (int)$one('SELECT COUNT(*) FROM audit_logs') === $auditBaseline);

echo $fails ? "\n{$fails} FALLA(S)\n" : "\nTodas las pruebas de la Fase 8 OK\n";
exit($fails ? 1 : 0);
