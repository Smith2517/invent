<?php
/**
 * Fase 15 · Unificación final del estado de conservación: registro, edición e inventario usan la MISMA definición
 * (Asset::CONDITION_OPTIONS): BUEN ESTADO, PARA REPARACION, MAL ESTADO, PARA BAJA, REGULAR, con los valores guardados de
 * siempre (Bueno, Para Reparación, Malo, Para Baja, Regular).
 * Contra db_patrimonio_test (vía smoke_runner). PHP CLI:   C:\xampp\php\php.exe tests/fase15_unificacion_test.php
 * Sólo crea y limpia datos temporales propios (bienes ZZF15U…, campaña 2080); restaura lo que toca.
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
function req(string $method, string $uri, array $post = [], string $user = '1'): array
{
    $p = proc_open([PHP_BINARY, __DIR__ . '/smoke_runner.php', $method, $uri, json_encode($post ?: new stdClass()), $user], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    $out = stream_get_contents($pipes[1]);
    stream_get_contents($pipes[2]);
    proc_close($p);
    $meta = json_decode(substr($out, strrpos($out, '@@SMOKE@@') + 9), true) ?: [];
    $raw = base64_decode($meta['output'] ?? '');
    return [$meta['status'] ?? null, json_decode($raw, true), $raw];
}
$one = function (string $sql, array $p = []) use ($pdo) { $s = $pdo->prepare($sql); $s->execute($p); return $s->fetchColumn(); };
$row = fn(int $id) => $pdo->query("SELECT * FROM assets WHERE id = {$id}")->fetch(PDO::FETCH_ASSOC);
$okStatus = fn($st) => $st === 200 || $st === null;
$options = function (string $html, string $selectId): array {
    preg_match('#<select[^>]*id="' . $selectId . '"[^>]*>(.*?)</select>#s', $html, $m);
    preg_match_all('#<option value="([^"]*)">([^<]*)</option>#', $m[1] ?? '', $o, PREG_SET_ORDER);
    return array_map(fn($x) => [html_entity_decode($x[1]), html_entity_decode(trim($x[2]))], $o);
};
$EXPECTED = [['Bueno', 'BUEN ESTADO'], ['Para Reparación', 'PARA REPARACION'], ['Malo', 'MAL ESTADO'], ['Para Baja', 'PARA BAJA'], ['Regular', 'REGULAR']];

$hash = fn() => md5(json_encode($pdo->query('SELECT * FROM assets ORDER BY id')->fetchAll()));
$hash0 = $hash();
$snap = [];
foreach ($pdo->query('SELECT * FROM assets ORDER BY id') as $r) {
    $snap[(int)$r['id']] = $r;
}
$maxAudit = (int)$one('SELECT COALESCE(MAX(id), 0) FROM audit_logs');
$maxMov = (int)$one('SELECT COALESCE(MAX(id), 0) FROM movements');
require_once __DIR__ . '/bootstrap_uploads.php';
$uploads = test_uploads_dir();   // donde la app escribe durante las pruebas
$filesBefore = array_merge(glob("{$uploads}/*.*") ?: [], glob("{$uploads}/qrs/*.*") ?: []);
$tag = 'ZZF15U';
$tmpCampaign = 0;
$ref = $pdo->query("SELECT * FROM assets WHERE operational_status = 'ACTIVO' AND office_id IS NOT NULL AND location_id IS NOT NULL AND responsible_id IS NOT NULL ORDER BY id LIMIT 1")->fetch(PDO::FETCH_ASSOC);
$cat = (int)$one('SELECT id FROM asset_categories WHERE deleted_at IS NULL AND status = 1 ORDER BY id LIMIT 1');
$dr = (int)$one('SELECT id FROM discharge_reasons WHERE deleted_at IS NULL AND status = 1 ORDER BY id LIMIT 1');
$alta = fn(string $code, string $cond) => ['custom_code' => $code, 'type' => 'PRUEBA UNIFICACION', 'category_id' => $cat, 'entry_date' => '2026-10-01',
    'asset_status' => $cond, 'responsible_id' => $ref['responsible_id'], 'office_id' => $ref['office_id'], 'location_id' => $ref['location_id']]
    + ($cond === 'Para Baja' ? ['condition_reason_id' => $dr] : []);

try {
    // ── 1, 2, 3 · Mismas cinco opciones, mismo orden y textos, en registro/edición e inventario ─────────────────
    [$s1, , $bienes] = req('GET', '/bienes');
    [$s2, , $invHtml] = req('GET', '/inventario');
    $fa = $options((string)$bienes, 'asset_status');   // el mismo formulario sirve para registrar y editar
    $fi = $options((string)$invHtml, 'verifyAssetStatus');
    check('1 · Registro/edición e inventario presentan las mismas cinco opciones', $okStatus($s1) && $okStatus($s2) && $fa === $fi, json_encode($fa, JSON_UNESCAPED_UNICODE));
    check('2 · Orden y textos exactos: BUEN ESTADO, PARA REPARACION, MAL ESTADO, PARA BAJA, REGULAR (valores guardados de siempre)', $fa === $EXPECTED && $fi === $EXPECTED);
    $allText = implode('|', array_merge(array_column($fa, 1), array_column($fi, 1)));
    check('3 · Sin NUEVO, BUENO, MALO ni otras opciones; sin paréntesis', !preg_match('/\b(NUEVO|BUENO|MALO|CHATARRA)\b|\(/u', $allText) && count($fa) === 5 && count($fi) === 5);
    check('Registro y edición usan el mismo selector (un solo formulario) y la edición no agrega aclaraciones al valor actual',
        substr_count((string)$bienes, 'id="asset_status"') === 1 && strpos((string)$bienes, '(estado actual)') === false);

    // ── 4 · La edición carga los valores existentes ────────────────────────────────────────────────────────
    $stored = $pdo->query("SELECT DISTINCT asset_status FROM assets")->fetchAll(PDO::FETCH_COLUMN);
    $values = array_column($fa, 0);
    check('4 · Todo valor guardado hoy en los bienes tiene su opción en el selector (la edición lo carga seleccionado)',
        array_diff($stored, $values) === [], 'guardados: ' . implode(', ', $stored));
    preg_match('#const COND_LABELS = (\{.*?\});#', (string)$bienes, $cl);
    $labels = json_decode($cl[1] ?? '{}', true) ?: [];
    check('4 · Un valor histórico fuera de las cinco (Nuevo, Chatarra) se muestra con su texto y se conserva',
        ($labels['Chatarra'] ?? '') === 'CHATARRA' && ($labels['Nuevo'] ?? '') === 'NUEVO' && ($labels['Bueno'] ?? '') === 'BUEN ESTADO');

    // ── 5 · Registro y edición guardan los valores internos correctos ───────────────────────────────────────
    $ids = [];
    foreach ($EXPECTED as $i => [$value, $text]) {
        [$st, $j] = req('POST', '/api/bienes/guardar', $alta("{$tag}{$i}", $value));
        $ids[$value] = (int)($j['data']['id'] ?? 0);
        check("5 · Registro con «{$text}» → se guarda «{$value}»", ($j['success'] ?? null) === true && $row($ids[$value])['asset_status'] === $value, "status {$st}");
    }
    $id = $ids['Bueno'];
    foreach (['Para Reparación', 'Malo', 'Regular', 'Bueno'] as $value) {
        $a = $row($id);
        [$st, $j] = req('POST', "/api/bienes/actualizar/{$id}", $alta($a['custom_code'], $value));
        check("5 · Edición a «{$value}» → guardado con su valor interno", ($j['success'] ?? null) === true && $row($id)['asset_status'] === $value, "status {$st}");
    }
    [$st] = req('POST', '/api/bienes/guardar', $alta("{$tag}X", 'Nuevo'));
    check('3 · El servidor rechaza NUEVO como estado nuevo (422)', $st === 422, "status {$st}");
    [$st] = req('POST', '/api/bienes/guardar', ['custom_code' => "{$tag}Y"] + array_diff_key($alta("{$tag}Y", 'Para Baja'), ['condition_reason_id' => 1]));
    check('PARA BAJA en el registro sigue exigiendo motivo (422 sin motivo)', $st === 422, "status {$st}");

    // ── 6 · Motivo condicional de PARA BAJA en el inventario ───────────────────────────────────────────────
    $pdo->exec("INSERT INTO inventory_campaigns (year, title, status, start_date) VALUES (2080, 'PRUEBA UNIFICACION', 'OPEN', '2080-01-01')");
    $tmpCampaign = (int)$pdo->lastInsertId();
    $inv = $ids['Regular'];
    [$st] = req('POST', '/api/inventario/verificar', ['campaign_id' => $tmpCampaign, 'asset_id' => $inv, 'found' => '1', 'asset_status' => 'Para Baja']);
    check('6 · Inventario: PARA BAJA sin motivo → 422', $st === 422 && $row($inv)['asset_status'] === 'Regular', "status {$st}");
    [$st, $j] = req('POST', '/api/inventario/verificar', ['campaign_id' => $tmpCampaign, 'asset_id' => $inv, 'found' => '1', 'asset_status' => 'Para Baja', 'condition_reason_id' => $dr]);
    $a = $row($inv);
    check('6 · Inventario: PARA BAJA con motivo → guardado en condition_reason_id; sigue ACTIVO; archive_reason_id intacto', ($j['success'] ?? null) === true
        && $a['asset_status'] === 'Para Baja' && (int)$a['condition_reason_id'] === $dr && $a['operational_status'] === 'ACTIVO' && $a['archive_reason_id'] === null, "status {$st}");
    check('6 · El selector «Motivo de baja» del inventario sigue presente, oculto y deshabilitado hasta elegir PARA BAJA',
        (bool)preg_match('#<div class="col-md-6 d-none" id="verifyReasonWrap">#', (string)$invHtml)
        && (bool)preg_match('#<select[^>]*id="verifyConditionReasonId"[^>]*disabled#', (string)$invHtml) && strpos((string)$invHtml, 'function syncVerifyReason()') !== false);

    // ── 8 · Reportes y dashboard interpretan los valores guardados ──────────────────────────────────────────
    [$st, $j] = req('GET', '/api/dashboard/padron');
    $bc = $j['data']['by_condition'] ?? [];
    $okDash = $st === 200;
    foreach ($EXPECTED as [$value]) {
        $sql = (int)$one("SELECT COUNT(*) FROM assets WHERE asset_status = ? AND operational_status IN ('ACTIVO','ARCHIVADO')", [$value]);
        $okDash = $okDash && (int)($bc[$value] ?? -1) === $sql;
    }
    check('8 · Dashboard: cuenta cada estado guardado igual que la base', $okDash, json_encode($bc, JSON_UNESCAPED_UNICODE));
    $okRep = true;
    foreach ($EXPECTED as [$value]) {
        [$st, $j] = req('POST', '/api/reports/buscar', ['asset_status' => $value, 'length' => 1]);
        $sql = (int)$one("SELECT COUNT(*) FROM assets WHERE asset_status = ? AND operational_status IN ('ACTIVO','ARCHIVADO')", [$value]);
        $okRep = $okRep && $st === 200 && ($j['data']['totals']['total'] ?? -1) === $sql;
    }
    check('8 · Reporte de bienes: el filtro por cada estado devuelve lo mismo que la base', $okRep);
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
    foreach (array_diff(array_merge(glob("{$uploads}/*.*") ?: [], glob("{$uploads}/qrs/*.*") ?: []), $filesBefore) as $f) {
        $name = basename($f);
        if ((int)$one('SELECT COUNT(*) FROM db_patrimonio.assets WHERE qr_code LIKE ? OR main_photo LIKE ?', ["%{$name}", "%{$name}"]) === 0) {
            @unlink($f);
        }
    }
}
check('7 · final: los bienes existentes quedan idénticos; sin bienes, movimientos, auditoría ni campaña de prueba', $hash() === $hash0
    && (int)$one('SELECT COALESCE(MAX(id), 0) FROM movements') === $maxMov && (int)$one('SELECT COALESCE(MAX(id), 0) FROM audit_logs') === $maxAudit
    && (int)$one('SELECT COUNT(*) FROM inventory_campaigns WHERE year = 2080') === 0);

echo $fails ? "\n{$fails} FALLA(S)\n" : "\nTodas las pruebas de la unificación de estados OK\n";
exit($fails ? 1 : 0);
