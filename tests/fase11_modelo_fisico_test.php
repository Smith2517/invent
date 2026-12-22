<?php
/**
 * Fase 11 · Módulo de bienes como control FÍSICO-OPERATIVO: las operaciones no dependen de los datos administrativos de
 * AVALON (que se conservan sin cambios) y los datos no modificados se conservan exactamente.
 * Contra db_patrimonio_test (vía smoke_runner). PHP CLI:   C:\xampp\php\php.exe tests/fase11_modelo_fisico_test.php
 * Deja la copia como estaba (bienes, movimientos, auditoría, fotos, campaña y archivos generados).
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
$P713 = "custom_code REGEXP '^[0-9]{9}\$'";

// Columnas administrativas de AVALON = todas las de assets menos las operativas de INVENT
$OPERATIONAL = ['id', 'custom_code', 'type', 'category_id', 'entry_date', 'asset_status', 'operational_status', 'serial_number', 'brand', 'model',
    'characteristics', 'responsible_id', 'office_id', 'location_id', 'discharge_date', 'discharge_reason', 'discharge_document',
    'discharge_observations', 'discharged_at', 'discharged_by', 'archived_at', 'archived_by', 'archive_reason_id', 'archive_observations',
    'observations', 'qr_code', 'main_photo', 'created_by', 'status', 'created_at', 'updated_at', 'deleted_at',
    'condition_reason_id'];   // Fase 15: motivo de la condición PARA BAJA (operativo)
$colDefaults = $pdo->query("SELECT COLUMN_NAME, COLUMN_DEFAULT FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'assets'")->fetchAll(PDO::FETCH_KEY_PAIR);
$ADMIN = array_values(array_diff(array_keys($colDefaults), $OPERATIONAL));
$adminOf = fn(array $r) => array_intersect_key($r, array_flip($ADMIN));

// ── Instantánea ─────────────────────────────────────────────────────────────────────────────────
$snap = [];
foreach ($pdo->query('SELECT * FROM assets ORDER BY id') as $r) {
    $snap[(int)$r['id']] = $r;
}
$hash = fn() => md5(json_encode($pdo->query('SELECT * FROM assets ORDER BY id')->fetchAll()));
$hash0 = $hash();
$maxAudit = (int)$one('SELECT COALESCE(MAX(id), 0) FROM audit_logs');
$maxMov = (int)$one('SELECT COALESCE(MAX(id), 0) FROM movements');
$maxPhoto = (int)$one('SELECT COALESCE(MAX(id), 0) FROM asset_photos');
require_once __DIR__ . '/bootstrap_uploads.php';
$uploads = test_uploads_dir();   // donde la app escribe durante las pruebas
$filesBefore = array_merge(glob("{$uploads}/*.*") ?: [], glob("{$uploads}/qrs/*.*") ?: []);
$fx = sys_get_temp_dir() . '/f11_' . getmypid();
@mkdir($fx, 0700, true);
foreach (['principal' => [30, 90, 200], 'evidencia' => [200, 60, 40]] as $n => [$r, $g, $b]) {
    $img = imagecreatetruecolor(40, 30);
    imagefill($img, 0, 0, imagecolorallocate($img, $r, $g, $b));
    imagepng($img, "{$fx}/{$n}.png");
    imagedestroy($img);
}
$file = fn(string $field, string $n) => ['SMOKE_FILES' => json_encode([$field => ['path' => "{$fx}/{$n}.png", 'name' => "{$n}.png"]])];
$tmpCampaign = 0;
$tag = 'ZZF11';

$A = (int)$one("SELECT id FROM assets WHERE {$P713} AND operational_status = 'ACTIVO' AND office_id IS NOT NULL AND location_id IS NOT NULL ORDER BY id LIMIT 1 OFFSET 30");
$B = (int)$one("SELECT id FROM assets WHERE {$P713} AND operational_status = 'ACTIVO' AND office_id IS NOT NULL AND location_id IS NOT NULL ORDER BY id LIMIT 1 OFFSET 31");
$other = fn(string $table, $current) => (int)$one("SELECT id FROM {$table} WHERE id <> :c AND deleted_at IS NULL AND status = 1 ORDER BY id LIMIT 1", ['c' => (int)$current]);
$movs = fn(int $id, string $type) => (int)$one("SELECT COUNT(*) FROM movements WHERE asset_id = ? AND movement_type = ? AND id > {$maxMov}", [$id, $type]);
$audits = fn(int $id, string $action) => (int)$one("SELECT COUNT(*) FROM audit_logs WHERE id > {$maxAudit} AND affected_table = 'assets' AND affected_record_id = ? AND action = ?", [$id, $action]);
$ref = $row($A);
$cat = (int)$one('SELECT id FROM asset_categories WHERE deleted_at IS NULL AND status = 1 ORDER BY id LIMIT 1');
$alta = ['type' => 'PRUEBA FASE 11', 'category_id' => $cat, 'entry_date' => '2026-10-01', 'asset_status' => 'Regular',
         'responsible_id' => $ref['responsible_id'], 'office_id' => $ref['office_id'], 'location_id' => $ref['location_id']];

try {
    // ── 1 · Alta sin datos contables / administrativos de AVALON ──────────────────────────────────────────
    foreach (['custom_code' => 'código', 'type' => 'nombre', 'category_id' => 'categoría', 'office_id' => 'oficina',
              'location_id' => 'ubicación', 'responsible_id' => 'responsable'] as $f => $label) {
        $in = ['custom_code' => "{$tag}X"] + $alta;
        $in[$f] = '';
        [$st] = req('POST', '/api/bienes/guardar', $in);
        check("1 · Alta sin {$label} → 422 (mínimo físico obligatorio)", $st === 422 && (int)$one("SELECT COUNT(*) FROM assets WHERE custom_code LIKE '{$tag}%'") === 0, "status {$st}");
    }
    [$st] = req('POST', '/api/bienes/guardar', ['custom_code' => "{$tag}X", 'asset_status' => 'Baja'] + $alta);
    check('1 · Alta con una condición inexistente («Baja») → 422', $st === 422, "status {$st}");
    // Datos administrativos enviados a mano: se ignoran (no se capturan ni se escriben desde INVENT)
    [$st, $j] = req('POST', '/api/bienes/guardar', ['custom_code' => "{$tag}A", 'historical_cost' => '999', 'subgroup_id' => '1',
        'funding_source_id' => '1', 'cost_center_code' => 'X', 'asset_account' => 'X', 'sunass_class' => 'X'] + $alta);
    $N = (int)($j['data']['id'] ?? 0);
    $n = $N ? $row($N) : [];
    $adminIsDefault = $N > 0;
    foreach ($ADMIN as $c) {
        $d = $colDefaults[$c];
        $expected = ($d === null || $d === 'NULL') ? null : trim($d, "'");
        if (!($expected === null ? $n[$c] === null : (string)(float)$n[$c] === (string)(float)$expected || (string)$n[$c] === $expected)) {
            $adminIsDefault = false;
        }
    }
    check('1 · Alta sólo con datos físicos: se registra ACTIVA, con el código tal cual, Alta en movimientos y auditoría', ($j['success'] ?? null) === true
        && $n['custom_code'] === "{$tag}A" && $n['operational_status'] === 'ACTIVO' && $n['asset_status'] === 'Regular' && $movs($N, 'Alta') === 1
        && $audits($N, 'CREATE') + $audits($N, 'INSERT') >= 1, "status {$st}");
    check('1 · Alta: ningún dato administrativo de AVALON se exige ni se escribe (' . count($ADMIN) . ' columnas con su valor por defecto, aunque se envíen)', $adminIsDefault);

    // ── 2–7 · Edición de los datos físicos (bien del padrón AVALON) ──────────────────────────────────────
    $a0 = $row($A);
    $newCat = $other('asset_categories', $a0['category_id']);
    $newResp = $other('responsibles', $a0['responsible_id']);
    $newOff = $other('offices', $a0['office_id']);
    $newLoc = $other('locations', $a0['location_id']);
    $newCond = $a0['asset_status'] === 'Malo' ? 'Regular' : 'Malo';   // Fase 15: sólo NUEVO, BUENO, REGULAR, MALO o PARA BAJA (con motivo)
    $edit = ['custom_code' => $a0['custom_code'], 'type' => 'NOMBRE F11', 'category_id' => $newCat, 'entry_date' => $a0['entry_date'],
             'asset_status' => $newCond, 'responsible_id' => $newResp, 'office_id' => $newOff, 'location_id' => $newLoc,
             'brand' => 'MARCA F11', 'model' => 'MOD F11', 'serial_number' => 'SER-F11', 'characteristics' => "Características F11\nDimensiones: 1 x 2",
             'observations' => 'Obs F11', 'expected_updated_at' => $a0['updated_at']];
    [$st, $j] = req('POST', "/api/bienes/actualizar/{$A}", $edit);
    $a = $row($A);
    check('2 · Edición de categoría', ($j['success'] ?? null) === true && (int)$a['category_id'] === $newCat, "status {$st}");
    check('3 · Edición de responsable (con movimiento Cambio Responsable)', (int)$a['responsible_id'] === $newResp && $movs($A, 'Cambio Responsable') === 1);
    check('4–5 · Edición de oficina y ubicación (un movimiento Cambio Ubicacion)', (int)$a['office_id'] === $newOff && (int)$a['location_id'] === $newLoc
        && $movs($A, 'Cambio Ubicacion') === 1);
    check('6 · Edición de características (y nombre, marca, modelo, serie, observaciones)', $a['characteristics'] === "Características F11\nDimensiones: 1 x 2"
        && $a['type'] === 'NOMBRE F11' && $a['brand'] === 'MARCA F11' && $a['model'] === 'MOD F11' && $a['serial_number'] === 'SER-F11' && $a['observations'] === 'Obs F11');
    check("7 · Edición de condición ({$a0['asset_status']} → {$newCond}), sin cambiar el estado operativo", $a['asset_status'] === $newCond && $a['operational_status'] === 'ACTIVO');
    check('2–7 · La edición conserva TODOS los datos administrativos de AVALON y queda en la auditoría', $adminOf($a) === $adminOf($a0) && $audits($A, 'UPDATE') >= 1);
    [$st] = req('POST', "/api/bienes/actualizar/{$A}", ['custom_code' => $a0['custom_code']] + $edit, '1', ['SMOKE_CSRF' => 'omitir']);
    check('Seguridad: edición sin token CSRF → 403', $st === 403, "status {$st}");
    $u2 = (int)$one('SELECT role_id FROM users WHERE id = 2');
    $u2CanEdit = (int)$one("SELECT COUNT(*) FROM role_permissions rp JOIN permissions p ON p.id = rp.permission_id WHERE rp.role_id = ? AND p.code = 'ASSET_EDIT'", [$u2]);
    if (!$u2CanEdit) {
        [$st] = req('POST', "/api/bienes/actualizar/{$A}", ['type' => 'INTRUSO'] + $edit, '2');
        check('Seguridad: un usuario sin ASSET_EDIT no edita (403)', $st === 403 && $row($A)['type'] === 'NOMBRE F11', "status {$st}");
    }

    // ── 8 · Código patrimonial inmutable ─────────────────────────────────────────────────────────────────
    [$st] = req('POST', "/api/bienes/actualizar/{$A}", ['custom_code' => $a0['custom_code'] . 'X'] + $edit);
    check('8 · El código patrimonial no se modifica en la edición (422)', $st === 422 && $row($A)['custom_code'] === $a0['custom_code'], "status {$st}");

    // ── 12 · Fotografía principal (edición explícita) ────────────────────────────────────────────────────
    $a1 = $row($A);
    [$st, $j] = req('POST', "/api/bienes/actualizar/{$A}", array_merge($edit, ['expected_updated_at' => $a1['updated_at']]), '1', $file('main_photo', 'principal'));
    $main = (string)$row($A)['main_photo'];
    check('12 · La fotografía principal se cambia por edición explícita del bien', ($j['success'] ?? null) === true && $main !== ''
        && $main !== (string)$a1['main_photo'] && is_file("{$uploads}/" . basename($main)), "status {$st}");

    // ── 18 · Inventario: lo no modificado se conserva EXACTAMENTE ────────────────────────────────────────
    $pdo->exec("INSERT INTO inventory_campaigns (year, title, status, start_date) VALUES (2085, 'PRUEBA FASE 11', 'OPEN', '2085-01-01')");
    $tmpCampaign = (int)$pdo->lastInsertId();
    $verify = fn(int $id, array $o = [], array $env = []) => req('POST', '/api/inventario/verificar', $o + ['campaign_id' => $tmpCampaign, 'asset_id' => $id, 'found' => '1'], '1', $env);
    // Corrección Fase 15: un bien PARA BAJA constatado necesita su motivo (condition_reason_id); se le asigna uno válido
    $pdo->prepare("UPDATE assets SET asset_status = 'Para Baja', condition_reason_id = (SELECT id FROM discharge_reasons WHERE deleted_at IS NULL AND status = 1 ORDER BY id LIMIT 1), updated_at = updated_at WHERE id = ?")->execute([$B]);
    $b0 = $row($B);
    // El QR se genera (con el código) la primera vez que el bien se consulta si aún no lo tenía: no es un dato sobrescrito
    $same = fn(array $x) => array_diff_key($x, ['updated_at' => 1, 'qr_code' => 1]) == array_diff_key($b0, ['updated_at' => 1, 'qr_code' => 1])
        && ($x['qr_code'] === $b0['qr_code'] || ($b0['qr_code'] === null || strpos((string)$b0['qr_code'], '/qr_') !== false) && strpos((string)$x['qr_code'], "/qrc_{$B}_") !== false);
    $mv0 = (int)$one('SELECT COUNT(*) FROM movements WHERE asset_id = ?', [$B]);
    [$st, $j] = $verify($B);
    $b1 = $row($B);
    check('18 · Inventario «encontrado» sin cambios: todos los datos del bien se conservan exactamente (condición Para Baja incluida), sin movimientos',
        ($j['success'] ?? null) === true && $same($b1)
        && (int)$one('SELECT COUNT(*) FROM movements WHERE asset_id = ?', [$B]) === $mv0, "status {$st}");
    [$st, $j] = $verify($B, ['office_id' => '', 'responsible_id' => '', 'location_id' => '', 'category_id' => '', 'asset_status' => '']);
    $b2 = $row($B);
    check('18 · Inventario con selectores vacíos: no se sobrescribe con NULL ni con valores por defecto', ($j['success'] ?? null) === true
        && $same($b2), "status {$st}");
    $nr = $other('responsibles', $b0['responsible_id']);
    [$st, $j] = $verify($B, ['responsible_id' => $nr, 'asset_status' => 'Regular', 'characteristics' => (string)$b0['characteristics']]);
    $b3 = $row($B);
    check('18 · Inventario: cambia sólo lo constatado (responsable y condición); el resto se conserva', ($j['success'] ?? null) === true
        && (int)$b3['responsible_id'] === $nr && $b3['asset_status'] === 'Regular' && (int)$b3['office_id'] === (int)$b0['office_id']
        && (int)$b3['location_id'] === (int)$b0['location_id'] && $b3['category_id'] === $b0['category_id'] && $adminOf($b3) === $adminOf($b0)
        && $movs($B, 'Cambio Responsable') === 1 && $movs($B, 'Cambio Ubicacion') === 0, "status {$st}");

    // ── 13 · Evidencia de inventario ─────────────────────────────────────────────────────────────────────
    $photos0 = (int)$one('SELECT COUNT(*) FROM asset_photos WHERE asset_id = ?', [$A]);
    [$st, $j] = $verify($A, [], $file('photo', 'evidencia'));
    check('13 · La evidencia del inventario no reemplaza la fotografía principal (queda como foto adicional)', ($j['success'] ?? null) === true
        && $row($A)['main_photo'] === $main && (int)$one('SELECT COUNT(*) FROM asset_photos WHERE asset_id = ?', [$A]) === $photos0 + 1, "status {$st}");

    // ── 9–10 · Archivamiento con Motivos de Baja y reactivación ──────────────────────────────────────────
    $dr = (int)$one("SELECT id FROM discharge_reasons WHERE deleted_at IS NULL AND status = 1 ORDER BY id LIMIT 1");
    [$st, $j] = req('POST', "/bienes/archivar/{$N}", ['archive_reason_id' => $dr, 'archive_observations' => 'F11']);
    $n = $row($N);
    check('9 · Archivamiento con un Motivo de Baja: motivo, fecha, usuario, movimiento y auditoría', ($j['success'] ?? null) === true
        && $n['operational_status'] === 'ARCHIVADO' && (int)$n['archive_reason_id'] === $dr && $n['archived_at'] !== null && (int)$n['archived_by'] === 1
        && $movs($N, 'Archivamiento') === 1 && $audits($N, 'ARCHIVAR') === 1, "status {$st}");
    [$st, $j] = req('POST', "/bienes/reactivar/{$N}");
    check('10 · Reactivación: vuelve a ACTIVO con movimiento y auditoría', ($j['success'] ?? null) === true && $row($N)['operational_status'] === 'ACTIVO'
        && $movs($N, 'Reactivacion') === 1 && $audits($N, 'REACTIVAR') === 1, "status {$st}");

    // ── 11 · Baja ────────────────────────────────────────────────────────────────────────────────────────
    $today = (string)$one('SELECT CURDATE()');
    [$st, $j] = req('POST', "/bienes/eliminar/{$N}", ['discharge_date' => $today, 'discharge_reason' => 'RO', 'discharge_document' => 'DOC F11', 'discharge_observations' => 'Baja F11']);
    $n = $row($N);
    check('11 · Baja: fecha, motivo, documento, observación, usuario, movimiento Baja y auditoría', ($j['success'] ?? null) === true
        && $n['operational_status'] === 'DADO_DE_BAJA' && $n['discharge_date'] === $today && $n['discharge_reason'] === 'RO' && $n['discharge_document'] === 'DOC F11'
        && $n['discharge_observations'] === 'Baja F11' && (int)$n['discharged_by'] === 1 && $movs($N, 'Baja') === 1, "status {$st}");
    [$s1] = req('POST', "/api/bienes/actualizar/{$N}", ['type' => 'X'] + $alta);
    [$s2] = req('POST', "/bienes/reactivar/{$N}");
    check('11 · Un bien dado de baja no se edita ni se reactiva (422)', $s1 === 422 && $s2 === 422 && $row($N)['operational_status'] === 'DADO_DE_BAJA', "{$s1}/{$s2}");

    // ── 14 · QR por código patrimonial ───────────────────────────────────────────────────────────────────
    define('ROOT_DIR', $root);
    require_once "{$root}/app/Services/QrEncoder.php";
    [$st, $j] = req('GET', "/api/bienes/detalle/{$A}");
    $qr = "{$uploads}/qrs/" . basename((string)($j['data']['qr_code'] ?? ''));
    check('14 · El QR contiene el código patrimonial', $st === 200 && is_file($qr) && file_get_contents($qr) === \App\Services\QrEncoder::png($a0['custom_code'], 8));

    // ── 15 · Visibilidad institucional ───────────────────────────────────────────────────────────────────
    [$st, $j] = req('POST', '/api/bienes/datatable', ['draw' => 1, 'length' => 5], '2');
    check('15 · Visibilidad institucional: el usuario 2 ve el padrón operativo completo', $st === 200
        && ($j['recordsTotal'] ?? -1) === (int)$one("SELECT COUNT(*) FROM assets WHERE operational_status IN ('ACTIVO','ARCHIVADO')"), "status {$st}");

    // ── 16 · Reportes ────────────────────────────────────────────────────────────────────────────────────
    [$st, $j] = req('POST', '/api/reports/buscar', ['office_id' => $newOff, 'length' => 200]);
    $rows = $j['data']['rows'] ?? [];
    $rA = array_values(array_filter($rows, fn($r) => (int)($r['id'] ?? 0) === $A))[0] ?? [];
    $physical = ['custom_code', 'type', 'category_name', 'office_name', 'location_name', 'responsible_name', 'asset_status', 'entry_date', 'discharge_date'];
    check('16 · Reporte de bienes: filtra por oficina y entrega los datos físicos (código, nombre, categoría, oficina, ubicación, responsable, condición, fechas)',
        ($j['success'] ?? null) === true && $rA !== [] && array_diff($physical, array_keys($rA)) === [] && $rA['type'] === 'NOMBRE F11', "status {$st}");
    check('16 · Reporte de bienes: sin columnas contables de AVALON', array_intersect(array_keys($rA), ['historical_cost', 'book_value', 'net_value',
        'current_depreciation', 'asset_account', 'cost_center_code', 'sunass_class', 'subgroup_id', 'funding_source_id']) === []);
    [$st, , $raw] = req('GET', '/reports/csv/bienes');
    $head = strtok(ltrim((string)$raw, "\xEF\xBB\xBF"), "\n");
    check('16 · CSV de bienes: encabezado operativo (sin costos, depreciación, cuentas ni SUNASS)', $okStatus($st) && stripos($head, 'Código Patrimonial') !== false
        && !preg_match('/costo|deprecia|cuenta|sunass|subgrupo|financiamiento/iu', $head), substr($head, 0, 80));
    [$st, $j] = req('POST', '/api/reports/bajas', ['search_text' => $tag, 'length' => 20]);
    check('16 · Reporte de bajas: incluye el bien dado de baja con su fecha y motivo', ($j['success'] ?? null) === true
        && in_array("{$tag}A", array_column($j['data']['rows'] ?? [], 'custom_code'), true), "status {$st}");

    // ── 17 · Dashboard ───────────────────────────────────────────────────────────────────────────────────
    [$st, $j, $raw] = req('GET', '/api/dashboard/padron');
    $c = $j['data']['cards'] ?? [];
    $byCond = array_column($j['data']['by_condition'] ?? [], null, 'label') ?: ($j['data']['by_condition'] ?? []);
    check('17 · Dashboard: totales, archivados, bajas, con/sin foto y QR, y distribución por oficina, ubicación, responsable y categoría', $st === 200
        && ($c['registered'] ?? -1) === (int)$one('SELECT COUNT(*) FROM assets') && ($c['dados_de_baja'] ?? -1) === (int)$one("SELECT COUNT(*) FROM assets WHERE operational_status = 'DADO_DE_BAJA'")
        && isset($c['archivados'], $c['con_foto'], $c['sin_foto'], $c['con_qr'], $c['sin_qr'])
        && array_diff(['office', 'location', 'responsible', 'category'], array_keys($j['data']['distributions'] ?? [])) === [], "status {$st}");
    check('17 · Dashboard: sin indicadores contables de AVALON', !preg_match('/historical_cost|book_value|net_value|deprecia|valor_neto|costo/iu', (string)$raw));
    [$st, $j] = req('GET', '/api/dashboard/inventario?campaign_id=' . $tmpCampaign);
    check('17 · Dashboard: bloque de inventario (avance de la campaña)', $st === 200 && ($j['data']['cards']['verified'] ?? -1) === 2, "status {$st}");
    [$st, $j] = req('GET', '/api/dashboard/movimientos');
    check('17 · Dashboard: bloque de movimientos', $st === 200 && isset($j['data']['by_type']), "status {$st}");

    // ── Formulario ───────────────────────────────────────────────────────────────────────────────────────
    [$st, , $html] = req('GET', '/bienes');
    $pos = array_map(fn($s) => strpos($html, "<div class=\"section-title\">{$s}</div>"), ['Identificación', 'Asignación física', 'Estado', 'Fotografía y QR', 'Observaciones']);
    check('Formulario: secciones Identificación · Asignación física · Estado · Fotografía y QR · Observaciones, sin campos administrativos', $okStatus($st)
        && !in_array(false, $pos, true) && $pos === array_values(array_unique($pos)) && $pos == array_values((function ($p) { sort($p); return $p; })($pos))
        && !preg_match('/name="(subgroup_id|funding_source_id|historical_cost|cost_center_code|asset_account|sunass_class|useful_life)"/', $html));
} finally {
    $newPhotos = $pdo->query("SELECT photo_path FROM asset_photos WHERE id > {$maxPhoto}")->fetchAll(PDO::FETCH_COLUMN);
    $created = array_map('intval', $pdo->query("SELECT id FROM assets WHERE custom_code LIKE '{$tag}%'")->fetchAll(PDO::FETCH_COLUMN));
    $steps = ["DELETE FROM movements WHERE id > {$maxMov}", "DELETE FROM asset_photos WHERE id > {$maxPhoto}", "DELETE FROM audit_logs WHERE id > {$maxAudit}"];
    if ($tmpCampaign) {
        array_push($steps, "DELETE FROM inventory_verification_history WHERE campaign_id = {$tmpCampaign}",
            "DELETE FROM inventory_verifications WHERE campaign_id = {$tmpCampaign}", "DELETE FROM inventory_campaigns WHERE id = {$tmpCampaign}");
    }
    if ($created) {
        $steps[] = 'DELETE FROM assets WHERE id IN (' . implode(',', $created) . ')';
    }
    foreach ($steps as $sql) {
        try {
            $pdo->exec($sql);
        } catch (Throwable $e) {
            check('limpieza: ' . $sql, false, $e->getMessage());
        }
    }
    $cols = array_keys(reset($snap));
    $up = $pdo->prepare('UPDATE assets SET ' . implode(', ', array_map(fn($c) => "`{$c}` = :{$c}", $cols)) . ' WHERE id = :id_ref');
    foreach ($snap as $id => $r) {
        $up->execute($r + ['id_ref' => $id]);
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
check('final: copia restaurada (bienes, movimientos, auditoría, fotos y campaña)', $hash() === $hash0 && (int)$one('SELECT COALESCE(MAX(id), 0) FROM movements') === $maxMov
    && (int)$one('SELECT COALESCE(MAX(id), 0) FROM audit_logs') === $maxAudit && (int)$one('SELECT COUNT(*) FROM inventory_campaigns WHERE year = 2085') === 0
    && (int)$one("SELECT COUNT(*) FROM assets WHERE custom_code LIKE '{$tag}%'") === 0);

echo $fails ? "\n{$fails} FALLA(S)\n" : "\nTodas las pruebas de la Fase 11 OK\n";
exit($fails ? 1 : 0);
