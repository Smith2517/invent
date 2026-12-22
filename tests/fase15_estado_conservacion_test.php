<?php
/**
 * Fase 15 · Estado de conservación (unificado: BUEN ESTADO, PARA REPARACION, MAL ESTADO, PARA BAJA, REGULAR) y motivo de baja de «PARA BAJA»
 * (assets.condition_reason_id → discharge_reasons, migración 013). «PARA BAJA» es una propuesta: no da de baja ni archiva.
 * Contra db_patrimonio_test (vía smoke_runner). PHP CLI:   C:\xampp\php\php.exe tests/fase15_estado_conservacion_test.php
 * La lógica del formulario (mostrar / ocultar / exigir el motivo) se ejecuta con Node sobre el JavaScript REAL de la página.
 * Sólo crea y limpia datos temporales propios (bienes ZZF15…, motivos ZZF15…, campaña 2082); restaura lo que toca.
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

// ── Instantánea ───────────────────────────────────────────────────────────────────────────────────
$snap = [];
foreach ($pdo->query('SELECT * FROM assets ORDER BY id') as $r) {
    $snap[(int)$r['id']] = $r;
}
$hash = fn() => md5(json_encode($pdo->query('SELECT * FROM assets ORDER BY id')->fetchAll()));
$hash0 = $hash();
$drRows = $pdo->query('SELECT * FROM discharge_reasons ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
$maxAudit = (int)$one('SELECT COALESCE(MAX(id), 0) FROM audit_logs');
$maxMov = (int)$one('SELECT COALESCE(MAX(id), 0) FROM movements');
require_once __DIR__ . '/bootstrap_uploads.php';
$uploads = test_uploads_dir();   // donde la app escribe durante las pruebas
$filesBefore = array_merge(glob("{$uploads}/*.*") ?: [], glob("{$uploads}/qrs/*.*") ?: []);
$tag = 'ZZF15';
$tmpCampaign = 0;
$movs = fn(int $id, string $type) => (int)$one("SELECT COUNT(*) FROM movements WHERE asset_id = ? AND movement_type = ? AND id > {$maxMov}", [$id, $type]);
$ref = $pdo->query("SELECT * FROM assets WHERE operational_status = 'ACTIVO' AND office_id IS NOT NULL AND location_id IS NOT NULL AND responsible_id IS NOT NULL ORDER BY id LIMIT 1")->fetch(PDO::FETCH_ASSOC);
$cat = (int)$one('SELECT id FROM asset_categories WHERE deleted_at IS NULL AND status = 1 ORDER BY id LIMIT 1');
$alta = fn(string $code, array $o = []) => $o + ['custom_code' => $code, 'type' => 'PRUEBA FASE 15', 'category_id' => $cat, 'entry_date' => '2026-10-01',
    'asset_status' => 'Bueno', 'responsible_id' => $ref['responsible_id'], 'office_id' => $ref['office_id'], 'location_id' => $ref['location_id']];
$editOf = fn(array $a, array $o = []) => $o + ['custom_code' => $a['custom_code'], 'type' => $a['type'], 'category_id' => $a['category_id'],
    'entry_date' => $a['entry_date'], 'asset_status' => $a['asset_status'], 'responsible_id' => $a['responsible_id'],
    'office_id' => $a['office_id'], 'location_id' => $a['location_id']];
$idOf = fn(string $code) => (int)$one('SELECT id FROM assets WHERE custom_code = ?', [$code]);
$PB = 'Para Baja';

try {
    $active = $pdo->query('SELECT id, code, name FROM discharge_reasons WHERE deleted_at IS NULL AND status = 1 ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
    $dr = (int)$active[0]['id'];
    $dr2 = (int)($active[1]['id'] ?? $active[0]['id']);
    // Motivos de prueba: uno inactivo y uno activo con HTML en el nombre (XSS)
    $pdo->exec("INSERT INTO discharge_reasons (code, name, status) VALUES ('{$tag}X', 'PRUEBA F15 INACTIVO', 0), ('{$tag}H', 'F15 <img src=x onerror=alert(1)> & \"c\"', 1)");
    $drInactive = (int)$one("SELECT id FROM discharge_reasons WHERE code = '{$tag}X'");
    $drHtml = (int)$one("SELECT id FROM discharge_reasons WHERE code = '{$tag}H'");

    // ── 1 · Las cinco opciones ───────────────────────────────────────────────────────────────────────
    [$st, , $html] = req('GET', '/bienes');
    preg_match('#<select[^>]*id="asset_status"[^>]*>(.*?)</select>#s', $html, $m);
    preg_match_all('#<option value="([^"]*)">([^<]*)</option>#', $m[1] ?? '', $opts, PREG_SET_ORDER);
    $pairs = array_map(fn($o) => [$o[1], html_entity_decode($o[2])], $opts);
    check('1 · «Estado de conservación» ofrece exactamente BUEN ESTADO, PARA REPARACION, MAL ESTADO, PARA BAJA y REGULAR', $okStatus($st)
        && strpos($html, '>Estado de conservación <span') !== false
        && $pairs === [['Bueno', 'BUEN ESTADO'], ['Para Reparación', 'PARA REPARACION'], ['Malo', 'MAL ESTADO'], ['Para Baja', 'PARA BAJA'], ['Regular', 'REGULAR']], json_encode($pairs, JSON_UNESCAPED_UNICODE));

    // ── 3 · Motivos desde discharge_reasons (activos), sin XSS ───────────────────────────────────────────
    preg_match('#<select[^>]*id="condition_reason_id"[^>]*>(.*?)</select>#s', $html, $m2);
    preg_match_all('#<option value="(\d+)">#', $m2[1] ?? '', $rid);
    $expected = array_map('intval', $pdo->query('SELECT id FROM discharge_reasons WHERE deleted_at IS NULL AND status = 1 ORDER BY name')->fetchAll(PDO::FETCH_COLUMN));
    $got = array_map('intval', $rid[1]);
    sort($expected);
    sort($got);
    check('3 · Los motivos son los de discharge_reasons activos (por id; los inactivos no se ofrecen)', $got === $expected && !in_array($drInactive, $got, true),
        count($got) . ' motivos');
    check('3 · Las descripciones de los motivos se escapan (sin XSS)', strpos($m2[1] ?? '', '<img src=x') === false && strpos($m2[1] ?? '', '&lt;img src=x onerror=alert(1)&gt;') !== false);
    check('2 · El selector de motivo nace oculto y deshabilitado', (bool)preg_match('#<div class="col-md-6 d-none" id="conditionReasonWrap">#', $html)
        && (bool)preg_match('#<select[^>]*id="condition_reason_id"[^>]*disabled#', $html));

    // ── 2, 4, 6 · Lógica del formulario (JavaScript real de la página, ejecutado con Node) ──────────────────────
    $start = strpos($html, '// Fase 15 · Estado de conservación y motivo de baja');
    $end = strpos($html, "statusSel.addEventListener('change', syncConditionReason);");
    $snippet = $start !== false && $end !== false ? substr($html, $start, $end - $start) : '';
    $harness = <<<'JS'
const mk = () => ({ value: '', disabled: false, required: false, textContent: '', options: [], hidden: true, dataset: {},
    classList: { toggle(c, on) { if (c === 'd-none') this.o.hidden = on; } }, appendChild(o) { this.options.push(o); } });
const els = { asset_status: mk(), condition_reason_id: mk(), conditionReasonWrap: mk(), conditionReasonHelp: mk() };
Object.values(els).forEach(e => { e.classList.o = e; });
const document = { getElementById: id => els[id], createElement: () => ({ dataset: {} }) };
const out = [];
const state = () => ({ visible: !els.conditionReasonWrap.hidden, enabled: !els.condition_reason_id.disabled,
    required: els.condition_reason_id.required, help: els.conditionReasonHelp.textContent !== '' });
JS;
    $scenario = <<<'JS'
const set = v => { els.asset_status.value = v; syncConditionReason(); return state(); };
out.push(['alta Bueno', set('Bueno')]);
out.push(['alta PARA BAJA', set('Para Baja')]);
out.push(['alta vuelve a Malo', set('Malo')]);
editCond = { status: 'Para Baja', reasonId: null };
out.push(['edición PARA BAJA sin motivo previo', set('Para Baja')]);
editCond = { status: 'Para Baja', reasonId: '3' };
out.push(['edición PARA BAJA con motivo', set('Para Baja')]);
editCond = { status: 'Regular', reasonId: null };
out.push(['edición cambia a PARA BAJA', set('Para Baja')]);
out.push(['edición vuelve a Regular', set('Regular')]);
console.log(JSON.stringify(out));
JS;
    $jsFile = sys_get_temp_dir() . '/f15_ui_' . getmypid() . '.js';
    file_put_contents($jsFile, $harness . "\n" . $snippet . "\n" . $scenario);
    $ui = json_decode((string)shell_exec('node ' . escapeshellarg($jsFile) . ' 2>&1'), true) ?: [];
    @unlink($jsFile);
    $u = array_column($ui, 1, 0);
    $is = fn(string $k, bool $vis, bool $req) => ($u[$k]['visible'] ?? null) === $vis && ($u[$k]['enabled'] ?? null) === $vis && ($u[$k]['required'] ?? null) === $req;
    check('2 · Al elegir PARA BAJA aparece el «Motivo de baja», habilitado y obligatorio', $snippet !== '' && $is('alta PARA BAJA', true, true));
    check('6 · Con otro estado se oculta, se deshabilita (no se envía) y deja de ser obligatorio', $is('alta Bueno', false, false) && $is('alta vuelve a Malo', false, false)
        && $is('edición vuelve a Regular', false, false));
    check('4 · Edición: pasar a PARA BAJA exige motivo; si ya tenía motivo también; si ya era PARA BAJA sin motivo (dato de origen) se muestra sin exigirlo',
        $is('edición cambia a PARA BAJA', true, true) && $is('edición PARA BAJA con motivo', true, true) && $is('edición PARA BAJA sin motivo previo', true, false)
        && ($u['edición PARA BAJA sin motivo previo']['help'] ?? false) === true, json_encode($ui));

    // ── 4, 5 · Validación de servidor en el alta ────────────────────────────────────────────────────────
    foreach (['PARA BAJA sin motivo' => [$PB, null], 'motivo inexistente' => [$PB, 999999], 'motivo inactivo' => [$PB, $drInactive],
              '«Baja» (no es un estado)' => ['Baja', null], '«Nuevo» (no es opción)' => ['Nuevo', null],
              '«Chatarra» (ya no es opción)' => ['Chatarra', null]] as $label => [$cond, $rid]) {
        $in = $alta("{$tag}X", ['asset_status' => $cond]) + ($rid !== null ? ['condition_reason_id' => $rid] : []);
        [$st, $j] = req('POST', '/api/bienes/guardar', $in);
        check("4/5 · Alta rechazada: {$label} → 422", $st === 422 && $idOf("{$tag}X") === 0 && strpos((string)($j['message'] ?? ''), 'SQL') === false, "status {$st}");
    }

    // ── 7, 9 · Alta con PARA BAJA y motivo válido: NO es una baja ni un archivamiento ─────────────────────────
    [$st, $j] = req('POST', '/api/bienes/guardar', $alta("{$tag}A", ['asset_status' => $PB, 'condition_reason_id' => $dr]));
    $A = (int)($j['data']['id'] ?? 0);
    $a = $A ? $row($A) : [];
    check('7 · Alta con PARA BAJA y motivo válido → registrada con el motivo (id de discharge_reasons)', ($j['success'] ?? null) === true
        && $a['asset_status'] === $PB && (int)$a['condition_reason_id'] === $dr, "status {$st}");
    check('9 · PARA BAJA no da de baja ni archiva: ACTIVO, sin datos de baja ni de archivo, sin movimiento de Baja ni Archivamiento',
        $a['operational_status'] === 'ACTIVO' && $a['discharge_date'] === null && $a['discharge_reason'] === null && $a['discharged_at'] === null
        && $a['archived_at'] === null && $a['archive_reason_id'] === null && $movs($A, 'Baja') === 0 && $movs($A, 'Archivamiento') === 0 && $movs($A, 'Alta') === 1);
    [$st, $j] = req('POST', '/api/bienes/guardar', $alta("{$tag}N", ['asset_status' => 'Bueno', 'condition_reason_id' => $dr]));
    $N = (int)($j['data']['id'] ?? 0);
    check('7 · Alta BUEN ESTADO → registrada; un motivo enviado con otro estado se descarta (NULL)', ($j['success'] ?? null) === true
        && $row($N)['asset_status'] === 'Bueno' && $row($N)['condition_reason_id'] === null, "status {$st}");
    [$st, $j] = req('GET', "/api/bienes/detalle/{$A}");
    check('Detalle: muestra el motivo de PARA BAJA (código y nombre del catálogo)', $st === 200 && (int)($j['data']['condition_reason_id'] ?? 0) === $dr
        && ($j['data']['condition_reason_name'] ?? '') === $active[0]['name']);

    // ── 7, 6 · Edición ──────────────────────────────────────────────────────────────────────────────────
    [$st] = req('POST', "/api/bienes/actualizar/{$N}", $editOf($row($N), ['asset_status' => $PB]));
    check('4 · Edición: pasar a PARA BAJA sin motivo → 422', $st === 422 && $row($N)['asset_status'] === 'Bueno', "status {$st}");
    [$st] = req('POST', "/api/bienes/actualizar/{$N}", $editOf($row($N), ['asset_status' => $PB, 'condition_reason_id' => 999999]));
    check('5 · Edición: motivo inexistente → 422', $st === 422 && $row($N)['condition_reason_id'] === null, "status {$st}");
    [$st, $j] = req('POST', "/api/bienes/actualizar/{$N}", $editOf($row($N), ['asset_status' => $PB, 'condition_reason_id' => $dr2]));
    check('7 · Edición: pasar a PARA BAJA con motivo válido → guardado, sigue ACTIVO', ($j['success'] ?? null) === true
        && $row($N)['asset_status'] === $PB && (int)$row($N)['condition_reason_id'] === $dr2 && $row($N)['operational_status'] === 'ACTIVO', "status {$st}");
    [$st, $j] = req('POST', "/api/bienes/actualizar/{$N}", $editOf($row($N), ['asset_status' => 'Regular', 'condition_reason_id' => $dr2]));
    check('6 · Edición: cambiar de PARA BAJA a otro estado → el motivo deja de guardarse (NULL), aunque se envíe', ($j['success'] ?? null) === true
        && $row($N)['asset_status'] === 'Regular' && $row($N)['condition_reason_id'] === null, "status {$st}");

    // ── 8 · La edición conserva lo existente ─────────────────────────────────────────────────────────────
    $a0 = $row($A);
    [$st, $j] = req('POST', "/api/bienes/actualizar/{$A}", ['type' => 'PRUEBA F15 EDITADA']);   // sin enviar estado ni motivo
    $a1 = $row($A);
    check('8 · Edición que no envía estado ni motivo: se conservan PARA BAJA y su motivo; sólo cambia lo enviado', ($j['success'] ?? null) === true
        && $a1['asset_status'] === $PB && (int)$a1['condition_reason_id'] === $dr
        && array_keys(array_diff_assoc(array_diff_key($a1, ['updated_at' => 1]), array_diff_key($a0, ['updated_at' => 1]))) === ['type'], "status {$st}");
    $P = (int)$ref['id'];
    $pdo->prepare("UPDATE assets SET asset_status = 'Chatarra', updated_at = updated_at WHERE id = ?")->execute([$P]);
    $p0 = $row($P);
    [$st, $j] = req('POST', "/api/bienes/actualizar/{$P}", $editOf($p0, ['observations' => 'F15']));
    check('8 · Un estado histórico fuera de las opciones («Chatarra») se conserva al editar otros datos', ($j['success'] ?? null) === true
        && $row($P)['asset_status'] === 'Chatarra' && $row($P)['condition_reason_id'] === null, "status {$st}");
    [$st] = req('POST', "/api/bienes/actualizar/{$P}", $editOf($row($P), ['asset_status' => 'Nuevo']));
    check('8 · …pero no se puede cambiar a otro valor fuera de las opciones (Nuevo → 422)', $st === 422 && $row($P)['asset_status'] === 'Chatarra', "status {$st}");
    $pdo->prepare("UPDATE assets SET asset_status = 'Para Baja', condition_reason_id = NULL, updated_at = updated_at WHERE id = ?")->execute([$P]);
    [$st, $j] = req('POST', "/api/bienes/actualizar/{$P}", $editOf($row($P), ['observations' => 'F15 B']));
    check('8 · Un bien que ya estaba PARA BAJA sin motivo (dato de origen) se edita sin inventarle motivo', ($j['success'] ?? null) === true
        && $row($P)['asset_status'] === $PB && $row($P)['condition_reason_id'] === null, "status {$st}");

    // ── 10 · Archivamiento y baja reales siguen funcionando y no se mezclan con el motivo de PARA BAJA ─────────────
    [$st, $j] = req('POST', "/bienes/archivar/{$A}", ['archive_reason_id' => $dr2]);
    $a = $row($A);
    check('10 · Archivar un bien PARA BAJA: archive_reason_id (archivo) y condition_reason_id (PARA BAJA) se conservan por separado',
        ($j['success'] ?? null) === true && $a['operational_status'] === 'ARCHIVADO' && (int)$a['archive_reason_id'] === $dr2
        && (int)$a['condition_reason_id'] === $dr && $movs($A, 'Archivamiento') === 1, "status {$st}");
    [$st, $j] = req('POST', "/bienes/reactivar/{$A}");
    check('10 · Reactivación: vuelve a ACTIVO y conserva el motivo de PARA BAJA', ($j['success'] ?? null) === true && $row($A)['operational_status'] === 'ACTIVO'
        && (int)$row($A)['condition_reason_id'] === $dr, "status {$st}");
    $today = (string)$one('SELECT CURDATE()');
    $code2 = $one('SELECT code FROM discharge_reasons WHERE id = ?', [$dr2]);
    [$st, $j] = req('POST', "/bienes/eliminar/{$A}", ['discharge_date' => $today, 'discharge_reason' => $code2, 'discharge_observations' => 'Baja F15']);
    $a = $row($A);
    check('10 · Baja real (proceso existente): DADO DE BAJA con su motivo y movimiento de Baja; el motivo de PARA BAJA no se sobrescribe',
        ($j['success'] ?? null) === true && $a['operational_status'] === 'DADO_DE_BAJA' && $a['discharge_reason'] === $code2
        && (int)$a['condition_reason_id'] === $dr && $movs($A, 'Baja') === 1, "status {$st}");

    // ── Inventario: NUEVO no es constatable; constatar otra condición quita el motivo de PARA BAJA ───────────────
    $pdo->exec("INSERT INTO inventory_campaigns (year, title, status, start_date) VALUES (2082, 'PRUEBA FASE 15', 'OPEN', '2082-01-01')");
    $tmpCampaign = (int)$pdo->lastInsertId();
    req('POST', "/api/bienes/actualizar/{$N}", $editOf($row($N), ['asset_status' => $PB, 'condition_reason_id' => $dr]));
    [$st, $j] = req('POST', '/api/inventario/verificar', ['campaign_id' => $tmpCampaign, 'asset_id' => $N, 'found' => '1']);
    check('Inventario «encontrado» sin cambiar la condición: PARA BAJA y su motivo se conservan', ($j['success'] ?? null) === true
        && $row($N)['asset_status'] === $PB && (int)$row($N)['condition_reason_id'] === $dr, "status {$st}");
    // Corrección Fase 15: el inventario ofrece BUEN ESTADO, PARA REPARACION, MAL ESTADO, PARA BAJA y REGULAR (no NUEVO)
    [$st] = req('POST', '/api/inventario/verificar', ['campaign_id' => $tmpCampaign, 'asset_id' => $N, 'found' => '1', 'asset_status' => 'Nuevo']);
    check('Inventario: NUEVO no es un estado constatable → 422', $st === 422 && $row($N)['asset_status'] === $PB, "status {$st}");
    [$st, $j] = req('POST', '/api/inventario/verificar', ['campaign_id' => $tmpCampaign, 'asset_id' => $N, 'found' => '1', 'asset_status' => 'Regular']);
    check('Inventario: constatar REGULAR quita el motivo de PARA BAJA (ya no aplica)', ($j['success'] ?? null) === true
        && $row($N)['asset_status'] === 'Regular' && $row($N)['condition_reason_id'] === null
        && $one('SELECT asset_status FROM inventory_verifications WHERE campaign_id = ? AND asset_id = ?', [$tmpCampaign, $N]) === 'Regular', "status {$st}");
    [$st, $j] = req('GET', '/api/dashboard/inventario?campaign_id=' . $tmpCampaign);
    check('Dashboard de inventario: cuenta la condición constatada (REGULAR)', $st === 200 && ($j['data']['by_condition']['Regular'] ?? -1) === 1, "status {$st}");

    // ── Seguridad ───────────────────────────────────────────────────────────────────────────────────────
    [$st] = req('POST', "/api/bienes/actualizar/{$N}", $editOf($row($N), ['asset_status' => $PB, 'condition_reason_id' => $dr]), '1', ['SMOKE_CSRF' => 'omitir']);
    check('Seguridad: sin token CSRF → 403 y nada cambia', $st === 403 && $row($N)['asset_status'] === 'Regular', "status {$st}");
    $audit = $pdo->query("SELECT details FROM audit_logs WHERE id > {$maxAudit} AND affected_table = 'assets' AND affected_record_id = {$N} AND action = 'UPDATE' ORDER BY id")->fetchAll(PDO::FETCH_COLUMN);
    check('Auditoría: los cambios de estado y de motivo quedan registrados', count($audit) >= 2
        && (bool)array_filter($audit, fn($d) => strpos((string)$d, 'condition_reason_id') !== false));
} finally {
    $created = array_map('intval', $pdo->query("SELECT id FROM assets WHERE custom_code LIKE '{$tag}%'")->fetchAll(PDO::FETCH_COLUMN));
    $steps = ["DELETE FROM movements WHERE id > {$maxMov}", "DELETE FROM audit_logs WHERE id > {$maxAudit}"];
    if ($tmpCampaign) {
        array_push($steps, "DELETE FROM inventory_verification_history WHERE campaign_id = {$tmpCampaign}",
            "DELETE FROM inventory_verifications WHERE campaign_id = {$tmpCampaign}", "DELETE FROM inventory_campaigns WHERE id = {$tmpCampaign}");
    }
    if ($created) {
        array_push($steps, 'DELETE FROM asset_photos WHERE asset_id IN (' . implode(',', $created) . ')', 'DELETE FROM assets WHERE id IN (' . implode(',', $created) . ')');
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
    $pdo->exec("DELETE FROM discharge_reasons WHERE code LIKE '{$tag}%'");
    foreach (array_diff(array_merge(glob("{$uploads}/*.*") ?: [], glob("{$uploads}/qrs/*.*") ?: []), $filesBefore) as $f) {
        $name = basename($f);
        if ((int)$one('SELECT COUNT(*) FROM db_patrimonio.assets WHERE qr_code LIKE ? OR main_photo LIKE ?', ["%{$name}", "%{$name}"]) === 0) {
            @unlink($f);
        }
    }
}
check('11 · final: bienes existentes idénticos; sin bienes, motivos, movimientos, auditoría ni campaña de prueba', $hash() === $hash0
    && $pdo->query('SELECT * FROM discharge_reasons ORDER BY id')->fetchAll(PDO::FETCH_ASSOC) == $drRows
    && (int)$one('SELECT COALESCE(MAX(id), 0) FROM movements') === $maxMov && (int)$one('SELECT COALESCE(MAX(id), 0) FROM audit_logs') === $maxAudit
    && (int)$one('SELECT COUNT(*) FROM inventory_campaigns WHERE year = 2082') === 0);

echo $fails ? "\n{$fails} FALLA(S)\n" : "\nTodas las pruebas de la Fase 15 OK\n";
exit($fails ? 1 : 0);
