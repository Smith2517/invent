<?php
/**
 * Fase 12 · Consolidación del modelo físico-operativo: pantallas, ficha PDF, etiqueta, reportes y permisos sin
 * dependencias administrativas de AVALON; los datos vacíos (PENDIENTES) se conservan si no se modifican.
 * Contra db_patrimonio_test (vía smoke_runner). PHP CLI:   C:\xampp\php\php.exe tests/fase12_consolidacion_test.php
 * Sólo crea y limpia datos temporales propios (bienes ZZF12…, campaña 2084, rol temporal); restaura lo que toca.
 */
$root = dirname(__DIR__);
require_once "{$root}/database/tools/_guard.php";
[$pdo] = guard_connect([__FILE__]);   // sólo db_patrimonio_test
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
    return [$meta['status'] ?? null, json_decode($raw, true), $raw, $meta];
}
$one = function (string $sql, array $p = []) use ($pdo) { $s = $pdo->prepare($sql); $s->execute($p); return $s->fetchColumn(); };
$row = fn(int $id) => $pdo->query("SELECT * FROM assets WHERE id = {$id}")->fetch(PDO::FETCH_ASSOC);
$okStatus = fn($st) => $st === 200 || $st === null;
$noWarn = fn(string $html) => !preg_match('/(Warning|Notice|Fatal error|Deprecated): /', $html);

// ── Instantánea (los bienes existentes deben quedar idénticos) ─────────────────────────────────────
$hash = fn() => md5(json_encode($pdo->query('SELECT * FROM assets ORDER BY id')->fetchAll()));
$hash0 = $hash();
$maxAudit = (int)$one('SELECT COALESCE(MAX(id), 0) FROM audit_logs');
$maxMov = (int)$one('SELECT COALESCE(MAX(id), 0) FROM movements');
$maxPhoto = (int)$one('SELECT COALESCE(MAX(id), 0) FROM asset_photos');
$u2Role = (int)$one('SELECT role_id FROM users WHERE id = 2');
require_once __DIR__ . '/bootstrap_uploads.php';
$uploads = test_uploads_dir();   // donde la app escribe durante las pruebas
$filesBefore = array_merge(glob("{$uploads}/*.*") ?: [], glob("{$uploads}/qrs/*.*") ?: []);
$fx = sys_get_temp_dir() . '/f12_' . getmypid();
@mkdir($fx, 0700, true);
foreach (['principal' => [30, 90, 200], 'evidencia' => [200, 60, 40]] as $n => [$r, $g, $b]) {
    $img = imagecreatetruecolor(40, 30);
    imagefill($img, 0, 0, imagecolorallocate($img, $r, $g, $b));
    imagepng($img, "{$fx}/{$n}.png");
    imagedestroy($img);
}
$file = fn(string $field, string $n) => ['SMOKE_FILES' => json_encode([$field => ['path' => "{$fx}/{$n}.png", 'name' => "{$n}.png"]])];
$tag = 'ZZF12';
$tmpCampaign = 0;
$tmpRole = 0;
$movs = fn(int $id, string $type) => (int)$one("SELECT COUNT(*) FROM movements WHERE asset_id = ? AND movement_type = ? AND id > {$maxMov}", [$id, $type]);
$audits = fn(int $id, string $action) => (int)$one("SELECT COUNT(*) FROM audit_logs WHERE id > {$maxAudit} AND affected_table = 'assets' AND affected_record_id = ? AND action = ?", [$id, $action]);
$other = fn(string $table, $current) => (int)$one("SELECT id FROM {$table} WHERE id <> :c AND deleted_at IS NULL AND status = 1 ORDER BY id LIMIT 1", ['c' => (int)$current]);
$ref = $pdo->query("SELECT * FROM assets WHERE operational_status = 'ACTIVO' AND office_id IS NOT NULL AND location_id IS NOT NULL AND responsible_id IS NOT NULL ORDER BY id LIMIT 1")->fetch(PDO::FETCH_ASSOC);
$cat = (int)$one('SELECT id FROM asset_categories WHERE deleted_at IS NULL AND status = 1 ORDER BY id LIMIT 1');
$alta = ['type' => 'PRUEBA FASE 12', 'category_id' => $cat, 'entry_date' => '2026-10-01', 'asset_status' => 'Bueno',
         'responsible_id' => $ref['responsible_id'], 'office_id' => $ref['office_id'], 'location_id' => $ref['location_id']];

try {
    // ── 16 · Sin dependencias administrativas en el código de las pantallas físicas ──────────────────────
    $adminRe = '/\b(group_name|subgroup_name|funding_name|useful_life|historical_cost|book_value|net_value|current_depreciation|cost_center_code|sunass_class|asset_account|accounting_class|improvements|is_revalued|funding_source_id|subgroup_id)\b/';
    $hits = [];
    foreach (['app/Views/assets/index.php', 'app/Views/assets/label.php', 'app/Services/AssetPdfService.php', 'app/Services/CsvExport.php',
              'app/Controllers/InventoryController.php', 'app/Views/inventories/index.php', 'app/Views/reports/index.php', 'app/Views/dashboard/index.php'] as $f) {
        if (preg_match_all($adminRe, (string)file_get_contents("{$root}/{$f}"), $m)) {
            $hits[$f] = array_unique($m[1]);
        }
    }
    check('16 · Pantallas, ficha, etiqueta, CSV e inventario sin campos administrativos de AVALON', $hits === [], json_encode($hits));
    check('16 · La vista sin uso assets/print.php (grupo, subgrupo, vida útil, fuente) fue retirada', !is_file("{$root}/app/Views/assets/print.php"));

    // ── 2 · Registro de un bien de prueba (sólo datos físicos) y 6 · código único ─────────────────────────
    [$st, $j] = req('POST', '/api/bienes/guardar', ['custom_code' => "{$tag}A"] + $alta);
    $A = (int)($j['data']['id'] ?? 0);
    check('2 · Registro de un bien de prueba sin datos administrativos', ($j['success'] ?? null) === true && $A > 0 && $row($A)['operational_status'] === 'ACTIVO'
        && $movs($A, 'Alta') === 1, "status {$st}");
    [$st] = req('POST', '/api/bienes/guardar', ['custom_code' => "{$tag}A"] + $alta);
    [$s2] = req('POST', '/api/bienes/guardar', ['custom_code' => $ref['custom_code']] + $alta);
    check('6 · Código patrimonial único: repetir el de prueba o uno del padrón → 422', $st === 422 && $s2 === 422
        && (int)$one('SELECT COUNT(*) FROM assets WHERE custom_code = ?', ["{$tag}A"]) === 1, "{$st}/{$s2}");

    // ── 1 · Listado ──────────────────────────────────────────────────────────────────────────────────────
    [$st, , $html] = req('GET', '/bienes');
    [$s2, $j] = req('POST', '/api/bienes/datatable', ['draw' => 1, 'start' => 0, 'length' => 10, 'search' => ['value' => "{$tag}A"]]);
    $r0 = $j['data'][0] ?? $j['rows'][0] ?? [];
    check('1 · Listado de bienes: pantalla sin errores y búsqueda por código con los datos físicos', $okStatus($st) && $noWarn((string)$html) && $s2 === 200
        && ($j['recordsFiltered'] ?? -1) === 1, "{$st}/{$s2}");

    // ── 3 · Edición y 5 · actualización manual autorizada ────────────────────────────────────────────────
    $a0 = $row($A);
    $newCat = $other('asset_categories', $a0['category_id']);
    $newResp = $other('responsibles', $a0['responsible_id']);
    $newOff = $other('offices', $a0['office_id']);
    $newLoc = $other('locations', $a0['location_id']);
    $edit = ['custom_code' => "{$tag}A", 'type' => 'PRUEBA F12 EDITADO', 'category_id' => $newCat, 'entry_date' => '2026-10-01', 'asset_status' => 'Para Baja',
             'condition_reason_id' => (int)$one('SELECT id FROM discharge_reasons WHERE deleted_at IS NULL AND status = 1 ORDER BY id LIMIT 1'),   // Fase 15: PARA BAJA exige motivo
             'responsible_id' => $newResp, 'office_id' => $newOff, 'location_id' => $newLoc, 'characteristics' => 'Caract F12'];
    [$st, $j] = req('POST', "/api/bienes/actualizar/{$A}", $edit);
    $a = $row($A);
    check('3 · Edición de un bien de prueba', ($j['success'] ?? null) === true && $a['type'] === 'PRUEBA F12 EDITADO' && $a['characteristics'] === 'Caract F12', "status {$st}");
    check('5 · Actualización manual de ubicación, responsable, oficina, categoría y condición («Para Baja» sigue siendo condición, no baja)',
        (int)$a['location_id'] === $newLoc && (int)$a['responsible_id'] === $newResp && (int)$a['office_id'] === $newOff && (int)$a['category_id'] === $newCat
        && $a['asset_status'] === 'Para Baja' && $a['operational_status'] === 'ACTIVO');
    [$st] = req('POST', "/api/bienes/actualizar/{$A}", ['custom_code' => "{$tag}B"] + $edit);
    check('6 · Código patrimonial estable: no cambia en la edición (422)', $st === 422 && $row($A)['custom_code'] === "{$tag}A", "status {$st}");

    // ── 4 · Preservación de campos vacíos (bien con asignación PENDIENTE, como los de AVALON sin dato) ─────────────
    [$st, $j] = req('POST', '/api/bienes/guardar', ['custom_code' => "{$tag}P"] + $alta);
    $P = (int)($j['data']['id'] ?? 0);
    $pdo->prepare('UPDATE assets SET office_id = NULL, location_id = NULL, responsible_id = NULL, characteristics = NULL, brand = NULL, updated_at = updated_at WHERE id = ?')->execute([$P]);
    [$st, $j] = req('POST', "/api/bienes/actualizar/{$P}", ['type' => 'PENDIENTE F12']);
    $p = $row($P);
    check('4 · Edición que no envía oficina, ubicación, responsable ni características: siguen vacíos (no se completan ni se inventan)',
        ($j['success'] ?? null) === true && $p['type'] === 'PENDIENTE F12' && $p['office_id'] === null && $p['location_id'] === null
        && $p['responsible_id'] === null && $p['characteristics'] === null && $p['brand'] === null && $movs($P, 'Cambio Ubicacion') + $movs($P, 'Cambio Responsable') === 0, "status {$st}");
    [$st, $j] = req('POST', "/api/bienes/actualizar/{$P}", ['type' => 'PENDIENTE F12', 'office_id' => '', 'location_id' => '', 'responsible_id' => '', 'characteristics' => '']);
    $p = $row($P);
    check('4 · Formulario con los selectores vacíos: los pendientes siguen pendientes', ($j['success'] ?? null) === true && $p['office_id'] === null
        && $p['location_id'] === null && $p['responsible_id'] === null && $p['characteristics'] === null, "status {$st}");
    $pdo->exec("INSERT INTO inventory_campaigns (year, title, status, start_date) VALUES (2084, 'PRUEBA FASE 12', 'OPEN', '2084-01-01')");
    $tmpCampaign = (int)$pdo->lastInsertId();
    [$st, $j] = req('POST', '/api/inventario/verificar', ['campaign_id' => $tmpCampaign, 'asset_id' => $P, 'found' => '1']);
    $p2 = $row($P);
    check('4 · Inventario «encontrado» sin cambios: los vacíos siguen vacíos y la condición no cambia', ($j['success'] ?? null) === true
        && $p2['office_id'] === null && $p2['location_id'] === null && $p2['responsible_id'] === null && $p2['asset_status'] === $p['asset_status'], "status {$st}");

    // ── 8 · Fotografía principal y 9 · evidencias del inventario ─────────────────────────────────────────
    $a1 = $row($A);
    [$st, $j] = req('POST', "/api/bienes/actualizar/{$A}", $edit + ['expected_updated_at' => $a1['updated_at']], '1', $file('main_photo', 'principal'));
    $main = (string)$row($A)['main_photo'];
    check('8 · Fotografía principal por edición explícita', ($j['success'] ?? null) === true && $main !== '' && is_file("{$uploads}/" . basename($main)), "status {$st}");
    [$st, $j] = req('POST', '/api/inventario/verificar', ['campaign_id' => $tmpCampaign, 'asset_id' => $A, 'found' => '1'], '1', $file('photo', 'evidencia'));
    check('9 · Evidencia del inventario: foto adicional, la principal no cambia', ($j['success'] ?? null) === true && $row($A)['main_photo'] === $main
        && (int)$one("SELECT COUNT(*) FROM asset_photos WHERE asset_id = ? AND id > {$maxPhoto}", [$A]) === 1, "status {$st}");

    // ── 7 · QR (detalle y etiqueta) y 15 · ficha PDF ─────────────────────────────────────────────────────
    define('ROOT_DIR', $root);
    require_once "{$root}/app/Services/QrEncoder.php";
    [$st, $j] = req('GET', "/api/bienes/detalle/{$A}");
    $qrPath = (string)($j['data']['qr_code'] ?? '');
    $qrFile = "{$uploads}/qrs/" . basename($qrPath);
    check('7 · QR generado con el código patrimonial y mostrado en el detalle', $st === 200 && is_file($qrFile)
        && file_get_contents($qrFile) === \App\Services\QrEncoder::png("{$tag}A", 8));
    [$st, , $html] = req('GET', "/bienes/etiqueta/{$A}");
    check('7 · Etiqueta imprimible: código patrimonial y su QR, sin errores', $okStatus($st) && strpos((string)$html, "{$tag}A") !== false
        && strpos((string)$html, basename($qrPath)) !== false && $noWarn((string)$html), "status {$st}");
    [$st, , $raw, $meta] = req('GET', "/bienes/ficha/{$A}");
    check('15 · Ficha PDF (ruta activa de impresión) generada', $okStatus($st) && strncmp((string)$raw, '%PDF', 4) === 0 && strlen((string)$raw) > 1000,
        'status ' . var_export($st, true) . ', ' . strlen((string)$raw) . ' bytes');

    // ── 10 · Archivamiento y reactivación; 11 · movimientos y auditoría ─────────────────────────────────
    $dr = (int)$one('SELECT id FROM discharge_reasons WHERE deleted_at IS NULL AND status = 1 ORDER BY id LIMIT 1');
    [$st, $j] = req('POST', "/bienes/archivar/{$A}", ['archive_reason_id' => $dr]);
    [$s2, $j2] = req('POST', "/bienes/reactivar/{$A}");
    check('10 · Archivamiento (Motivo de Baja) y reactivación', ($j['success'] ?? null) === true && ($j2['success'] ?? null) === true
        && $row($A)['operational_status'] === 'ACTIVO' && (int)$row($A)['archive_reason_id'] === $dr, "{$st}/{$s2}");
    check('11 · Movimientos (Alta, Cambio Responsable, Cambio Ubicacion, Archivamiento, Reactivacion) y auditoría registrados',
        $movs($A, 'Alta') === 1 && $movs($A, 'Cambio Responsable') === 1 && $movs($A, 'Cambio Ubicacion') === 1 && $movs($A, 'Archivamiento') === 1
        && $movs($A, 'Reactivacion') === 1 && $audits($A, 'ARCHIVAR') === 1 && $audits($A, 'REACTIVAR') === 1 && $audits($A, 'UPDATE') >= 1);

    // ── 12 · Consultas y reportes ────────────────────────────────────────────────────────────────────────
    [$st, $j] = req('POST', '/api/reports/buscar', ['search_text' => $tag, 'length' => 20]);
    check('12 · Reporte de bienes: encuentra los bienes de prueba con sus datos físicos', ($j['success'] ?? null) === true
        && ($j['data']['totals']['total'] ?? -1) === 2, "status {$st}");
    [$st, $j] = req('POST', '/api/reports/movimientos', ['user_id' => 1, 'length' => 5]);
    [$s2, $j2] = req('POST', '/api/reports/movimientos', ['campaign_id' => $tmpCampaign, 'length' => 5]);
    check('12 · Reporte de movimientos filtrado por usuario y por campaña (antes: error 500)', $st === 200 && $s2 === 200
        && ($j['data']['totals']['applied']['Usuario'] ?? '') === (string)$one('SELECT full_name FROM users WHERE id = 1')
        && ($j2['data']['totals']['applied']['Campaña'] ?? '') === '2084 · PRUEBA FASE 12', "{$st}/{$s2}");
    [$st] = req('POST', '/api/reports/bajas', ['user_id' => 1, 'length' => 5]);
    [$s2, , $raw] = req('GET', '/reports/csv/movimientos?user_id=1');
    [$s3, , $html] = req('GET', '/reports');
    check('12 · Reporte de bajas por usuario, CSV de movimientos por usuario y pantalla de reportes', $st === 200 && $okStatus($s2) && $okStatus($s3)
        && $noWarn((string)$html), "{$st}/{$s2}/{$s3}");

    // ── 13 · Dashboard ───────────────────────────────────────────────────────────────────────────────────
    [$st, $j] = req('GET', '/api/dashboard/padron');
    [$s2, , $html] = req('GET', '/');
    check('13 · Dashboard: indicadores físicos del padrón y pantalla sin errores', $st === 200 && ($j['data']['cards']['registered'] ?? -1) === (int)$one('SELECT COUNT(*) FROM assets')
        && $okStatus($s2) && $noWarn((string)$html), "{$st}/{$s2}");

    // ── 14 · Permisos ────────────────────────────────────────────────────────────────────────────────────
    $pdo->exec("INSERT INTO roles (name, description, status) VALUES ('ZZ PRUEBA F12', 'temporal', 1)");
    $tmpRole = (int)$pdo->lastInsertId();
    $pdo->exec("INSERT INTO role_permissions (role_id, permission_id) SELECT {$tmpRole}, id FROM permissions WHERE code IN ('ASSET_VIEW')");
    $pdo->exec("UPDATE users SET role_id = {$tmpRole}, updated_at = updated_at WHERE id = 2");
    [$s1, $j1] = req('POST', '/api/bienes/datatable', ['draw' => 1, 'length' => 5], '2');
    [$s2] = req('POST', '/api/bienes/guardar', ['custom_code' => "{$tag}X"] + $alta, '2');
    [$s3] = req('POST', "/api/bienes/actualizar/{$A}", ['type' => 'INTRUSO'] + $edit, '2');
    [$s4] = req('POST', "/bienes/archivar/{$A}", ['archive_reason_id' => $dr], '2');
    [$s5] = req('POST', "/bienes/eliminar/{$A}", ['discharge_date' => (string)$one('SELECT CURDATE()'), 'discharge_reason' => 'OB'], '2');
    [$s6] = req('POST', '/api/inventario/verificar', ['campaign_id' => $tmpCampaign, 'asset_id' => $A, 'found' => '0'], '2');
    [$s7] = req('GET', "/bienes/ficha/{$A}", [], '2');
    check('14 · Sólo ASSET_VIEW: consulta el padrón institucional; registrar, editar, archivar, dar de baja, inventariar e imprimir → denegado',
        $s1 === 200 && ($j1['recordsTotal'] ?? -1) === (int)$one("SELECT COUNT(*) FROM assets WHERE operational_status IN ('ACTIVO','ARCHIVADO')")
        && $s2 === 403 && $s3 === 403 && $s4 === 403 && $s5 === 403 && in_array($s6, [302, 403], true) && in_array($s7, [302, 403], true)
        && $row($A)['type'] === 'PRUEBA F12 EDITADO' && $row($A)['operational_status'] === 'ACTIVO' && (int)$one('SELECT COUNT(*) FROM assets WHERE custom_code = ?', ["{$tag}X"]) === 0,
        "{$s1}/{$s2}/{$s3}/{$s4}/{$s5}/{$s6}/{$s7}");
} finally {
    $pdo->exec("UPDATE users SET role_id = {$u2Role}, updated_at = updated_at WHERE id = 2");
    $created = array_map('intval', $pdo->query("SELECT id FROM assets WHERE custom_code LIKE '{$tag}%'")->fetchAll(PDO::FETCH_COLUMN));
    $steps = ["DELETE FROM movements WHERE id > {$maxMov}", "DELETE FROM asset_photos WHERE id > {$maxPhoto}", "DELETE FROM audit_logs WHERE id > {$maxAudit}"];
    if ($tmpCampaign) {
        array_push($steps, "DELETE FROM inventory_verification_history WHERE campaign_id = {$tmpCampaign}",
            "DELETE FROM inventory_verifications WHERE campaign_id = {$tmpCampaign}", "DELETE FROM inventory_campaigns WHERE id = {$tmpCampaign}");
    }
    if ($created) {
        $steps[] = 'DELETE FROM assets WHERE id IN (' . implode(',', $created) . ')';
    }
    if ($tmpRole) {
        array_push($steps, "DELETE FROM role_permissions WHERE role_id = {$tmpRole}", "DELETE FROM roles WHERE id = {$tmpRole}");
    }
    foreach ($steps as $sql) {
        try {
            $pdo->exec($sql);
        } catch (Throwable $e) {
            check('limpieza: ' . $sql, false, $e->getMessage());
        }
    }
    foreach (array_diff(array_merge(glob("{$uploads}/*.*") ?: [], glob("{$uploads}/qrs/*.*") ?: []), $filesBefore) as $f) {
        $name = basename($f);
        if ((int)$one('SELECT COUNT(*) FROM db_patrimonio.assets WHERE qr_code LIKE ? OR main_photo LIKE ?', ["%{$name}", "%{$name}"]) === 0
            && (int)$one('SELECT COUNT(*) FROM db_patrimonio.asset_photos WHERE photo_path LIKE ?', ["%{$name}"]) === 0) {
            @unlink($f);
        }
    }
    array_map('unlink', glob("{$fx}/*") ?: []);
    @rmdir($fx);
}
check('final: bienes existentes idénticos; sin bienes, movimientos, auditoría, fotos, campaña ni rol de prueba', $hash() === $hash0
    && (int)$one('SELECT COALESCE(MAX(id), 0) FROM movements') === $maxMov && (int)$one('SELECT COALESCE(MAX(id), 0) FROM audit_logs') === $maxAudit
    && (int)$one('SELECT COALESCE(MAX(id), 0) FROM asset_photos') === $maxPhoto && (int)$one('SELECT COUNT(*) FROM inventory_campaigns WHERE year = 2084') === 0
    && (int)$one("SELECT COUNT(*) FROM roles WHERE name = 'ZZ PRUEBA F12'") === 0 && (int)$one('SELECT role_id FROM users WHERE id = 2') === $u2Role);

echo $fails ? "\n{$fails} FALLA(S)\n" : "\nTodas las pruebas de la Fase 12 OK\n";
exit($fails ? 1 : 0);
