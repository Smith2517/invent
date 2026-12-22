<?php
/**
 * Corrección Fase 15 · Formulario de verificación del INVENTARIO (/inventario): estados BUEN ESTADO, PARA REPARACION,
 * MAL ESTADO, PARA BAJA y REGULAR; con PARA BAJA, «Motivo de baja» (discharge_reasons) obligatorio y guardado en
 * assets.condition_reason_id. PARA BAJA no da de baja ni archiva.
 * Contra db_patrimonio_test (vía smoke_runner). PHP CLI:   C:\xampp\php\php.exe tests/fase15_inventario_test.php
 * La lógica del selector se ejecuta con Node sobre el JavaScript REAL de la página.
 * Sólo crea y limpia datos temporales propios (campaña 2081, motivos ZZF15I…); restaura los bienes que toca.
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
$hash = fn() => md5(json_encode($pdo->query('SELECT * FROM assets ORDER BY id')->fetchAll()));
$hash0 = $hash();
$snap = [];
foreach ($pdo->query('SELECT * FROM assets ORDER BY id') as $r) {
    $snap[(int)$r['id']] = $r;
}
$drRows = $pdo->query('SELECT * FROM discharge_reasons ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
$maxAudit = (int)$one('SELECT COALESCE(MAX(id), 0) FROM audit_logs');
$maxMov = (int)$one('SELECT COALESCE(MAX(id), 0) FROM movements');
$verifs0 = (int)$one('SELECT COUNT(*) FROM inventory_verifications');
require_once __DIR__ . '/bootstrap_uploads.php';
$uploads = test_uploads_dir();   // donde la app escribe durante las pruebas
$filesBefore = array_merge(glob("{$uploads}/*.*") ?: [], glob("{$uploads}/qrs/*.*") ?: []);
$tag = 'ZZF15I';
$tmpCampaign = 0;
$PB = 'Para Baja';
$movs = fn(int $id, string $type) => (int)$one("SELECT COUNT(*) FROM movements WHERE asset_id = ? AND movement_type = ? AND id > {$maxMov}", [$id, $type]);
$ids = array_map('intval', $pdo->query("SELECT id FROM assets WHERE operational_status = 'ACTIVO' AND custom_code REGEXP '^[0-9]{9}\$' ORDER BY id LIMIT 3 OFFSET 40")->fetchAll(PDO::FETCH_COLUMN));
[$A, $B, $C] = $ids;

try {
    // Campaña abierta de prueba: si ya hay una abierta en la copia, la página la usa; se crea una sólo para la API
    $pdo->exec("INSERT INTO inventory_campaigns (year, title, status, start_date) VALUES (2081, 'PRUEBA F15 INVENTARIO', 'OPEN', '2081-01-01')");
    $tmpCampaign = (int)$pdo->lastInsertId();
    $verify = fn(int $id, array $o = []) => req('POST', '/api/inventario/verificar', $o + ['campaign_id' => $tmpCampaign, 'asset_id' => $id, 'found' => '1']);
    $active = $pdo->query('SELECT id, name FROM discharge_reasons WHERE deleted_at IS NULL AND status = 1 ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
    $dr = (int)$active[0]['id'];
    $pdo->exec("INSERT INTO discharge_reasons (code, name, status) VALUES ('{$tag}X', 'PRUEBA F15 INACTIVO', 0), ('{$tag}H', 'F15 <img src=x onerror=alert(1)>', 1)");
    $drInactive = (int)$one("SELECT id FROM discharge_reasons WHERE code = '{$tag}X'");

    // ── 1, 2 · Selector de estado: exactamente cinco opciones, sin paréntesis ni opciones adicionales ─────────────
    [$st, , $html] = req('GET', '/inventario');
    preg_match('#<select[^>]*id="verifyAssetStatus"[^>]*>(.*?)</select>#s', (string)$html, $m);
    preg_match_all('#<option value="([^"]*)">([^<]*)</option>#', $m[1] ?? '', $o, PREG_SET_ORDER);
    $pairs = array_map(fn($x) => [html_entity_decode($x[1]), html_entity_decode(trim($x[2]))], $o);
    check('1 · El selector del inventario muestra exactamente BUEN ESTADO, PARA REPARACION, MAL ESTADO, PARA BAJA, REGULAR', $okStatus($st)
        && array_column($pairs, 1) === ['BUEN ESTADO', 'PARA REPARACION', 'MAL ESTADO', 'PARA BAJA', 'REGULAR']
        && array_column($pairs, 0) === ['Bueno', 'Para Reparación', 'Malo', 'Para Baja', 'Regular'], json_encode($pairs, JSON_UNESCAPED_UNICODE));
    check('2 · Sin textos entre paréntesis ni opciones NUEVO, BUENO, MALO o Chatarra', strpos($m[1] ?? '', '(') === false
        && !preg_match('/>\s*(NUEVO|BUENO|MALO|Nuevo|Chatarra)\s*</', $m[1] ?? ''));

    // ── 4 · Motivos desde discharge_reasons (activos), con su nombre, escapados ────────────────────────────
    preg_match('#<select[^>]*id="verifyConditionReasonId"[^>]*>(.*?)</select>#s', (string)$html, $m2);
    preg_match_all('#<option value="(\d+)">([^<]*)</option>#', $m2[1] ?? '', $ro, PREG_SET_ORDER);
    $shown = [];
    foreach ($ro as $x) {
        $shown[(int)$x[1]] = html_entity_decode(trim($x[2]));
    }
    $expected = $pdo->query('SELECT id, name FROM discharge_reasons WHERE deleted_at IS NULL AND status = 1')->fetchAll(PDO::FETCH_KEY_PAIR);
    ksort($shown);
    ksort($expected);
    check('4 · «Motivo de baja» ofrece los motivos activos de discharge_reasons (valor = id, texto = nombre; sin inactivos)',
        $shown == $expected && !isset($shown[$drInactive]), count($shown) . ' motivos');
    check('4 · Los nombres se escapan (sin XSS)', strpos($m2[1] ?? '', '<img src=x') === false && strpos($m2[1] ?? '', '&lt;img') !== false);
    check('3 · El selector de motivo nace oculto y deshabilitado', (bool)preg_match('#<div class="col-md-6 d-none" id="verifyReasonWrap">#', (string)$html)
        && (bool)preg_match('#<select[^>]*id="verifyConditionReasonId"[^>]*disabled#', (string)$html));

    // ── 3, 7 · Lógica del selector (JavaScript real de la página, con Node) ───────────────────────────────────
    $start = strpos((string)$html, 'function syncVerifyReason() {');
    $end = $start !== false ? strpos((string)$html, "\n    }\n", $start) : false;
    $fn = ($start !== false && $end !== false) ? substr((string)$html, $start, $end - $start + 6) : '';
    $js = <<<'JS'
const st = { '#verifyAssetStatus': { value: 'Bueno' }, '#foundYes': { checked: true }, '#verifyReasonWrap': { hidden: true },
             '#verifyConditionReasonId': { disabled: true, required: false } };
const $ = sel => { const e = st[sel] || {}; const api = {
    val: () => e.value, toggleClass: (c, on) => { if (c === 'd-none') e.hidden = on; return api; },
    prop: (n, v) => { if (v === undefined) return e[n]; e[n] = v; return api; } }; return api; };
JS;
    $js .= "\n" . $fn . "\n" . <<<'JS'
const out = {};
const run = (k, status, found) => { st['#verifyAssetStatus'].value = status; st['#foundYes'].checked = found; syncVerifyReason();
    out[k] = { visible: !st['#verifyReasonWrap'].hidden, enabled: !st['#verifyConditionReasonId'].disabled, required: st['#verifyConditionReasonId'].required }; };
run('bueno', 'Bueno', true); run('pb', 'Para Baja', true); run('reg', 'Regular', true); run('pbFaltante', 'Para Baja', false); run('rep', 'Para Reparación', true);
console.log(JSON.stringify(out));
JS;
    $jsFile = sys_get_temp_dir() . '/f15i_' . getmypid() . '.js';
    file_put_contents($jsFile, $js);
    $ui = json_decode((string)shell_exec('node ' . escapeshellarg($jsFile) . ' 2>&1'), true) ?: [];
    @unlink($jsFile);
    $is = fn($k, $v, $e, $r) => ($ui[$k]['visible'] ?? null) === $v && ($ui[$k]['enabled'] ?? null) === $e && ($ui[$k]['required'] ?? null) === $r;
    check('3 · Al elegir PARA BAJA aparece «Motivo de baja», habilitado y obligatorio', $fn !== '' && $is('pb', true, true, true), json_encode($ui));
    check('7 · Con otro estado se oculta y se deshabilita (no se envía ni se exige)', $is('bueno', false, false, false) && $is('reg', false, false, false) && $is('rep', false, false, false));
    check('PARA BAJA con «Faltante»: visible pero no obligatorio (el bien no cambia)', $is('pbFaltante', true, true, false));

    // ── 5, 6 · El servidor exige un motivo válido ──────────────────────────────────────────────────────────
    $a0 = $row($A);
    foreach (['sin motivo' => [], 'motivo inexistente' => ['condition_reason_id' => 999999], 'motivo inactivo' => ['condition_reason_id' => $drInactive]] as $label => $o) {
        [$st, $j] = $verify($A, ['asset_status' => $PB] + $o);
        check("5/6 · PARA BAJA {$label} → 422; no se registra la verificación ni cambia el bien", $st === 422 && $row($A) == $a0
            && (int)$one('SELECT COUNT(*) FROM inventory_verifications WHERE campaign_id = ?', [$tmpCampaign]) === 0
            && strpos((string)($j['message'] ?? ''), 'SQL') === false, "status {$st}");
    }
    [$st] = $verify($A, ['asset_status' => 'Nuevo']);
    [$s2] = $verify($A, ['asset_status' => 'Chatarra']);
    check('2 · NUEVO y Chatarra no se aceptan como estado constatado (422)', $st === 422 && $s2 === 422 && $row($A) == $a0, "{$st}/{$s2}");

    // ── 8, 9, 10 · Guardado real de la condición y el motivo ─────────────────────────────────────────────────
    [$st, $j] = $verify($A, ['asset_status' => $PB, 'condition_reason_id' => $dr, 'observations' => 'F15 inventario']);
    $a = $row($A);
    $v = $pdo->query("SELECT * FROM inventory_verifications WHERE campaign_id = {$tmpCampaign} AND asset_id = {$A}")->fetch(PDO::FETCH_ASSOC);
    $aud = json_decode((string)$one("SELECT details FROM audit_logs WHERE id > {$maxAudit} AND action = 'VERIFY_ASSET' ORDER BY id DESC LIMIT 1"), true);
    check('8 · La verificación guarda la condición PARA BAJA (bien y verificación) y el motivo elegido', ($j['success'] ?? null) === true
        && $a['asset_status'] === $PB && $v['asset_status'] === $PB && (int)$v['found'] === 1, "status {$st}");
    check('9 · El motivo queda en assets.condition_reason_id; archive_reason_id no cambia', (int)$a['condition_reason_id'] === $dr
        && $a['archive_reason_id'] === $a0['archive_reason_id'] && $a['discharge_reason'] === $a0['discharge_reason']);
    check('8 · La auditoría de la verificación registra la condición y el motivo', (int)($aud['resultado']['condition_reason_id'] ?? 0) === $dr
        && ($aud['resultado']['asset_status'] ?? '') === $PB);
    check('10 · No es una baja ni un archivamiento: sigue ACTIVO, sin datos de baja, sin movimientos de Baja ni Archivamiento',
        $a['operational_status'] === 'ACTIVO' && $a['discharged_at'] === null && $a['archived_at'] === null
        && $movs($A, 'Baja') === 0 && $movs($A, 'Archivamiento') === 0);
    $a1 = $row($A);
    [$st, $j] = $verify($A, ['asset_status' => $PB]);   // cliente que no envía el motivo: se conserva el que el bien ya tiene
    check('8 · Re-verificar PARA BAJA sin enviar el motivo conserva el motivo ya guardado', ($j['success'] ?? null) === true
        && (int)$row($A)['condition_reason_id'] === $dr, "status {$st}");

    // Un bien ARCHIVADO (inventariable) conserva su motivo de archivamiento al constatarse PARA BAJA
    $pdo->prepare("UPDATE assets SET operational_status = 'ARCHIVADO', archived_at = NOW(), archived_by = 1, archive_reason_id = ?, updated_at = updated_at WHERE id = ?")
        ->execute([(int)($active[1]['id'] ?? $dr), $C]);
    [$st, $j] = $verify($C, ['asset_status' => $PB, 'condition_reason_id' => $dr]);
    $c = $row($C);
    check('9 · Bien ARCHIVADO constatado PARA BAJA: condition_reason_id = motivo elegido y archive_reason_id intacto; sigue ARCHIVADO',
        ($j['success'] ?? null) === true && (int)$c['condition_reason_id'] === $dr && (int)$c['archive_reason_id'] === (int)($active[1]['id'] ?? $dr)
        && $c['operational_status'] === 'ARCHIVADO', "status {$st}");

    // ── 11 · Otros estados ──────────────────────────────────────────────────────────────────────────────────
    [$st, $j] = $verify($A, ['asset_status' => 'Malo', 'condition_reason_id' => $dr]);
    check('11 · Constatar MAL ESTADO: guarda la condición y limpia el motivo (aunque se envíe)', ($j['success'] ?? null) === true
        && $row($A)['asset_status'] === 'Malo' && $row($A)['condition_reason_id'] === null, "status {$st}");
    foreach (['Bueno', 'Para Reparación', 'Regular'] as $cond) {
        [$st, $j] = $verify($B, ['asset_status' => $cond]);
        check("11 · Constatar {$cond} → guardado", ($j['success'] ?? null) === true && $row($B)['asset_status'] === $cond, "status {$st}");
    }
    $b0 = $row($B);
    [$st, $j] = $verify($B, ['found' => '0', 'asset_status' => $PB]);
    check('11 · «Faltante» con PARA BAJA sin motivo → se registra; el bien no cambia', ($j['success'] ?? null) === true && $row($B) == $b0
        && (int)$one('SELECT found FROM inventory_verifications WHERE campaign_id = ? AND asset_id = ?', [$tmpCampaign, $B]) === 0, "status {$st}");
    $legacy = $row($C);
    $pdo->prepare("UPDATE assets SET operational_status = 'ACTIVO', archived_at = NULL, archived_by = NULL, archive_reason_id = NULL, condition_reason_id = NULL, updated_at = updated_at WHERE id = ?")->execute([$C]);
    [$st] = $verify($C, ['asset_status' => $PB]);
    check('5 · Un bien PARA BAJA sin motivo previo (dato de origen) constatado en campo exige elegir el motivo (422)', $st === 422, "status {$st}");
} finally {
    $steps = ["DELETE FROM movements WHERE id > {$maxMov}", "DELETE FROM audit_logs WHERE id > {$maxAudit}"];
    if ($tmpCampaign) {
        array_push($steps, "DELETE FROM inventory_verification_history WHERE campaign_id = {$tmpCampaign}",
            "DELETE FROM inventory_verifications WHERE campaign_id = {$tmpCampaign}", "DELETE FROM inventory_campaigns WHERE id = {$tmpCampaign}");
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
    foreach ([$A, $B, $C] as $id) {
        $up->execute($snap[$id] + ['id_ref' => $id]);
    }
    $pdo->exec("DELETE FROM discharge_reasons WHERE code LIKE '{$tag}%'");
    foreach (array_diff(array_merge(glob("{$uploads}/*.*") ?: [], glob("{$uploads}/qrs/*.*") ?: []), $filesBefore) as $f) {
        $name = basename($f);
        if ((int)$one('SELECT COUNT(*) FROM db_patrimonio.assets WHERE qr_code LIKE ? OR main_photo LIKE ?', ["%{$name}", "%{$name}"]) === 0) {
            @unlink($f);
        }
    }
}
check('12 · final: bienes idénticos; sin verificaciones, motivos, movimientos, auditoría ni campaña de prueba', $hash() === $hash0
    && $pdo->query('SELECT * FROM discharge_reasons ORDER BY id')->fetchAll(PDO::FETCH_ASSOC) == $drRows
    && (int)$one('SELECT COUNT(*) FROM inventory_verifications') === $verifs0 && (int)$one('SELECT COALESCE(MAX(id), 0) FROM movements') === $maxMov
    && (int)$one('SELECT COALESCE(MAX(id), 0) FROM audit_logs') === $maxAudit && (int)$one('SELECT COUNT(*) FROM inventory_campaigns WHERE year = 2081') === 0);

echo $fails ? "\n{$fails} FALLA(S)\n" : "\nTodas las pruebas de la corrección del inventario OK\n";
exit($fails ? 1 : 0);
