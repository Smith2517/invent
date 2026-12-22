<?php
/**
 * Ajuste Fase 10 · INVENT respeta los datos de AVALON y permite actualizarlos en el registro / inventario físico.
 * Contra db_patrimonio_test (vía smoke_runner); además, lectura de la base real SÓLO mediante la simulación de la
 * herramienta de conciliación (no escribe). PHP CLI:   C:\xampp\php\php.exe tests/fase10_ajuste_test.php
 * Deja la copia como estaba (bienes, movimientos, auditoría, fotos, campañas y archivos generados).
 */
$root = dirname(__DIR__);
require_once "{$root}/database/tools/_guard.php";
require_once __DIR__ . '/bootstrap_uploads.php';
test_tool_output_dir();   // los CSV de la herramienta de conciliación van a una carpeta temporal, no a database/tools/salida/
[$pdo, $dbName] = guard_connect([__FILE__]);   // sólo db_patrimonio_test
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
$P713 = "custom_code REGEXP '^[0-9]{9}\$'";
$fk = fn() => $one("SELECT REFERENCED_TABLE_NAME FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND CONSTRAINT_NAME = 'fk_assets_archive_reason'");
/** Ejecuta un archivo de migración con el cliente mysql SÓLO sobre la copia de pruebas → [código de salida, stderr] */
$runSql = function (string $file) use ($dbName): array {
    if ($dbName !== 'db_patrimonio_test') {
        throw new RuntimeException('La migración sólo se prueba en db_patrimonio_test');
    }
    $cmd = ['C:/xampp/mysql/bin/mysql.exe', '-h' . (getenv('DB_HOST') ?: 'localhost'), '-u' . (getenv('DB_USER') ?: 'root')];
    if ((string)getenv('DB_PASS') !== '') {
        $cmd[] = '-p' . getenv('DB_PASS');
    }
    $cmd[] = $dbName;
    $p = proc_open($cmd, [0 => ['file', $file, 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    stream_get_contents($pipes[1]);
    $err = stream_get_contents($pipes[2]);
    return [proc_close($p), (string)$err];
};

// ── Instantánea ─────────────────────────────────────────────────────────────────────────────────
$snap = [];
foreach ($pdo->query('SELECT * FROM assets ORDER BY id') as $r) {
    $snap[(int)$r['id']] = $r;
}
$hash = fn() => md5(json_encode($pdo->query('SELECT * FROM assets ORDER BY id')->fetchAll()));
$hash0 = $hash();
$drRows = $pdo->query('SELECT * FROM discharge_reasons ORDER BY id')->fetchAll();
$maxAudit = (int)$one('SELECT COALESCE(MAX(id), 0) FROM audit_logs');
$maxMov = (int)$one('SELECT COALESCE(MAX(id), 0) FROM movements');
$maxPhoto = (int)$one('SELECT COALESCE(MAX(id), 0) FROM asset_photos');
require_once __DIR__ . '/bootstrap_uploads.php';
$uploads = test_uploads_dir();   // donde la app escribe durante las pruebas
$filesBefore = array_merge(glob("{$uploads}/*.*") ?: [], glob("{$uploads}/qrs/*.*") ?: []);
$fx = sys_get_temp_dir() . '/f10_' . getmypid();
@mkdir($fx, 0700, true);
$img = imagecreatetruecolor(40, 30);
imagefill($img, 0, 0, imagecolorallocate($img, 200, 60, 40));
imagepng($img, "{$fx}/evidencia.png");
imagedestroy($img);
$tmpCampaign = 0;

// Bienes de prueba de la copia (del padrón AVALON, ACTIVOS)
$A = (int)$one("SELECT id FROM assets WHERE {$P713} AND operational_status = 'ACTIVO' AND office_id IS NOT NULL AND location_id IS NOT NULL ORDER BY id LIMIT 1 OFFSET 20");
$B = (int)$one("SELECT id FROM assets WHERE {$P713} AND operational_status = 'ACTIVO' AND office_id IS NOT NULL AND location_id IS NOT NULL ORDER BY id LIMIT 1 OFFSET 21");
$baja = (int)$one("SELECT id FROM assets WHERE operational_status = 'DADO_DE_BAJA' ORDER BY id LIMIT 1");
$other = fn(string $table, $current) => (int)$one("SELECT id FROM {$table} WHERE id <> :c AND deleted_at IS NULL AND status = 1 ORDER BY id LIMIT 1", ['c' => (int)$current]);
$form = fn(array $a, array $o = []) => $o + ['custom_code' => $a['custom_code'], 'type' => $a['type'], 'entry_date' => $a['entry_date']];

try {
    $pdo->exec("INSERT INTO inventory_campaigns (year, title, status, start_date) VALUES (2086, 'PRUEBA AJUSTE F10', 'OPEN', '2086-01-01')");
    $tmpCampaign = (int)$pdo->lastInsertId();
    $verify = fn(int $id, array $o = [], array $env = []) => req('POST', '/api/inventario/verificar', $o + ['campaign_id' => $tmpCampaign, 'asset_id' => $id, 'found' => '1'], '1', $env);

    // ── 1–7 · Las condiciones se conservan: ninguna operación de INVENT las transforma por sí sola ─────────────
    $labels = ['Bueno' => '3 · BUENO', 'Regular' => '2 · REGULAR', 'Malo' => '4 · MALO', 'Para Baja' => '5 · PARA BAJA',
               'Para Reparación' => '6 · PARA REPARACION', 'Chatarra' => 'CHATARRA (valor histórico de INVENT)'];
    foreach ($labels as $cond => $label) {
        // Corrección Fase 15: PARA BAJA constatado exige motivo; el bien de prueba lo tiene (los demás estados, sin motivo)
        $pdo->prepare('UPDATE assets SET asset_status = :c, condition_reason_id = :r, updated_at = updated_at WHERE id = :id')
            ->execute(['c' => $cond, 'r' => $cond === 'Para Baja' ? (int)$one('SELECT id FROM discharge_reasons WHERE deleted_at IS NULL AND status = 1 ORDER BY id LIMIT 1') : null, 'id' => $A]);
        $a = $row($A);
        [$s1] = req('POST', "/api/bienes/actualizar/{$A}", $form($a, ['model' => "MOD {$cond}"]));   // edición sin enviar la condición
        [$s2] = $verify($A, ['found' => '0']);                                                     // inventario: no encontrado
        [$s3] = $verify($A);                                                                       // inventario: encontrado sin indicar condición
        $now = $row($A);
        check("{$label} permanece {$cond} (edición, inventario «no encontrado» y «encontrado» sin cambiarla) y el estado sigue ACTIVO",
            $s1 === 200 && $s2 === 200 && $s3 === 200 && $now['asset_status'] === $cond && $now['operational_status'] === 'ACTIVO', "{$s1}/{$s2}/{$s3} → {$now['asset_status']}");
        $pdo->exec("DELETE FROM inventory_verification_history WHERE campaign_id = {$tmpCampaign}");
        $pdo->exec("DELETE FROM inventory_verifications WHERE campaign_id = {$tmpCampaign}");
    }
    $b = $row($baja);
    [$s1] = req('POST', "/api/bienes/actualizar/{$baja}", $form($b, ['model' => 'X']));
    [$s2] = $verify($baja);
    [$s3] = req('POST', "/bienes/reactivar/{$baja}");
    check('1 · Un bien DADO DE BAJA permanece DADO DE BAJA (no se edita, no se inventaría, no se reactiva)', $s1 === 422 && $s2 === 422 && $s3 === 422 && $row($baja) == $b, "{$s1}/{$s2}/{$s3}");
    $two = $pdo->query("SELECT * FROM assets WHERE custom_code IN ('030010114', '060050079') ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
    check('5 · Los 2 bienes con fecha de baja en AVALON siguen ACTIVOS y no fueron tocados por esta tarea', count($two) === 2
        && count(array_filter($two, fn($r) => $r['operational_status'] === 'ACTIVO' && $r == $snap[(int)$r['id']])) === 2);
    // Corrección Fase 15: PARA BAJA constatado exige motivo (condition_reason_id); el bien de prueba lo tiene
    $pdo->prepare('UPDATE assets SET asset_status = :c, condition_reason_id = (SELECT id FROM discharge_reasons WHERE deleted_at IS NULL AND status = 1 ORDER BY id LIMIT 1), updated_at = updated_at WHERE id = :id')->execute(['c' => 'Para Baja', 'id' => $A]);
    [$st] = $verify($A, ['asset_status' => 'Para Baja']);
    check('7 · «Para Baja» no se convierte en baja ni en otra condición al inventariar (sin transformaciones automáticas)', $st === 200
        && $row($A)['asset_status'] === 'Para Baja' && $row($A)['operational_status'] === 'ACTIVO' && $row($A)['discharge_date'] === $snap[$A]['discharge_date']);
    [$st] = $verify($A, ['asset_status' => 'Excelente']);
    check('7 · No se aceptan condiciones inventadas (422)', $st === 422 && $row($A)['asset_status'] === 'Para Baja', "status {$st}");

    // Base real (sólo lectura, mediante la simulación): las condiciones del Excel se conservan tal cual en INVENT
    $bk = glob('C:/respaldos/patrimonio/db_patrimonio_pre_fase9_*.sql') ?: [];
    if ($bk) {
        $p = proc_open([PHP_BINARY, "{$root}/database/tools/conciliacion_fase9.php", '--json', '--target=real', '--confirmar-bd=db_patrimonio',
            '--respaldo=' . $bk[0], '--hash-respaldo=' . hash_file('sha256', $bk[0])], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        $lines = array_values(array_filter(explode("\n", trim(stream_get_contents($pipes[1])))));
        stream_get_contents($pipes[2]);
        proc_close($p);
        $j = json_decode((string)end($lines), true);
        check('1–6 · Base real: las condiciones de AVALON (BUEN ESTADO, REGULAR, MAL ESTADO, PARA BAJA, PARA REPARACION) están en INVENT sin cambios (0 diferencias, 713/713)',
            ($j['coincidencias'] ?? 0) === 713 && ($j['campos_a_modificar'] ?? -1) === 0 && ($j['aplicado'] ?? true) === false);
    } else {
        check('1–6 · Base real: respaldo pre-Fase 9 disponible para la simulación de sólo lectura', false, 'no se encontró el respaldo');
    }

    // ── 8–11 · Categoría, responsable, oficina y ubicación se pueden modificar ─────────────────────────────────
    $a = $row($A);
    $cat = (int)$one("SELECT id FROM asset_categories WHERE code = 'MOB'");
    $resp = $other('responsibles', $a['responsible_id']);
    $off = $other('offices', $a['office_id']);
    $loc = $other('locations', $a['location_id']);
    $m0 = (int)$one('SELECT COUNT(*) FROM movements WHERE asset_id = ?', [$A]);
    [$st] = req('POST', "/api/bienes/actualizar/{$A}", $form($a, ['category_id' => $cat, 'responsible_id' => $resp, 'office_id' => $off, 'location_id' => $loc]));
    $n = $row($A);
    check('8–11 · Edición: categoría, responsable, oficina y ubicación modificables (con sus movimientos)', $st === 200 && (int)$n['category_id'] === $cat
        && (int)$n['responsible_id'] === $resp && (int)$n['office_id'] === $off && (int)$n['location_id'] === $loc
        && (int)$one('SELECT COUNT(*) FROM movements WHERE asset_id = ?', [$A]) === $m0 + 2, "status {$st}");
    $b = $row($B);
    $cat2 = (int)$one("SELECT id FROM asset_categories WHERE code = 'INF'");
    $resp2 = $other('responsibles', $b['responsible_id']);
    $off2 = $other('offices', $b['office_id']);
    $loc2 = $other('locations', $b['location_id']);
    $m0 = (int)$one('SELECT COUNT(*) FROM movements WHERE asset_id = ?', [$B]);
    [$st, $j] = $verify($B, ['category_id' => $cat2, 'responsible_id' => $resp2, 'office_id' => $off2, 'location_id' => $loc2,
        'characteristics' => 'Constatado en campo F10', 'asset_status' => 'Regular']);
    $n = $row($B);
    $mv = $pdo->query("SELECT * FROM movements WHERE asset_id = {$B} AND id > {$maxMov} AND movement_type = 'Cambio Ubicacion'")->fetch(PDO::FETCH_ASSOC);
    check('8–11 · Inventario físico: categoría, responsable, oficina, ubicación, características y condición actualizables', ($j['success'] ?? null) === true
        && (int)$n['category_id'] === $cat2 && (int)$n['responsible_id'] === $resp2 && (int)$n['office_id'] === $off2 && (int)$n['location_id'] === $loc2
        && $n['characteristics'] === 'Constatado en campo F10' && $n['asset_status'] === 'Regular', "status {$st}");
    check('11 · Inventario: el cambio de oficina y ubicación genera UN movimiento «Cambio Ubicacion» de origen INVENTARIO con ambos destinos',
        $mv && $mv['source'] === 'INVENTARIO' && (int)$mv['target_office_id'] === $off2 && (int)$mv['target_location_id'] === $loc2
        && (int)$mv['origin_location_id'] === (int)$b['location_id'] && (int)$one('SELECT COUNT(*) FROM movements WHERE asset_id = ?', [$B]) === $m0 + 2);
    [$st] = $verify($B, ['location_id' => 999999]);
    check('11 · Inventario: ubicación inexistente → 422', $st === 422 && (int)$row($B)['location_id'] === $loc2, "status {$st}");
    $pend = (int)$one("SELECT id FROM assets WHERE {$P713} AND operational_status = 'ACTIVO' ORDER BY id DESC LIMIT 1");
    $pdo->exec("UPDATE assets SET location_id = NULL, office_id = NULL, updated_at = updated_at WHERE id = {$pend}");
    [$st] = $verify($pend, ['location_id' => $loc2, 'office_id' => $off2]);
    check('Inventario: un bien con ubicación y oficina PENDIENTES (sin dato en AVALON) se completa al constatarlo', $st === 200
        && (int)$row($pend)['location_id'] === $loc2 && (int)$row($pend)['office_id'] === $off2, "status {$st}");

    // ── 12 · Código patrimonial ─────────────────────────────────────────────────────────────────────────────
    $a = $row($A);
    [$s1] = req('POST', "/api/bienes/actualizar/{$A}", $form($a, ['custom_code' => $a['custom_code'] . '9']));
    [$s2] = $verify($A, ['custom_code' => 'OTRO-CODIGO']);
    check('12 · El código patrimonial no cambia accidentalmente (edición → 422; el inventario lo ignora)', $s1 === 422 && $s2 === 200
        && $row($A)['custom_code'] === $snap[$A]['custom_code'], "{$s1}/{$s2}");

    // ── 13 · Archivamiento con los motivos de baja ─────────────────────────────────────────────────────────
    // Migración 009: assets.archive_reason_id → discharge_reasons
    check('13 · Migración 009: la FK del motivo de archivamiento apunta a discharge_reasons', $fk() === 'discharge_reasons', (string)$fk());
    $dr = (int)$one("SELECT id FROM discharge_reasons WHERE code = 'OB'");
    $drName = (string)$one('SELECT name FROM discharge_reasons WHERE id = ?', [$dr]);
    $pdo->exec("INSERT INTO discharge_reasons (code, name, status) VALUES ('ZZF10X', 'PRUEBA F10 INACTIVO', 0)");
    $drInactive = (int)$pdo->lastInsertId();
    foreach (['motivo inexistente (ni motivo de baja)' => 999999, 'motivo de baja inactivo' => $drInactive] as $label => $rid) {
        [$st] = req('POST', "/bienes/archivar/{$A}", ['archive_reason_id' => $rid]);
        check("13 · Archivar rechazado: {$label} → 422", $st === 422 && $row($A)['operational_status'] === 'ACTIVO', "status {$st}");
    }
    [$st, , $html] = req('GET', '/bienes');
    check('13 · El diálogo de archivar ofrece los Motivos de Baja activos (por id)', in_array($st, [200, null], true)
        && strpos($html, '<option value="' . $dr . '">OB - ' . $drName . '</option>') !== false && strpos($html, 'PRUEBA F10 INACTIVO') === false);
    $a0 = $row($A);
    [$st, $j] = req('POST', "/bienes/archivar/{$A}", ['archive_reason_id' => $dr, 'archive_observations' => 'Prueba F10 · motivo de baja']);
    $a = $row($A);
    check('13.1–13.3 · Un bien se archiva con un Motivo de Baja existente y el motivo queda guardado', ($j['success'] ?? null) === true
        && $a['operational_status'] === 'ARCHIVADO' && (int)$a['archive_reason_id'] === $dr && $a['archive_observations'] === 'Prueba F10 · motivo de baja'
        && $a['archived_at'] !== null && (int)$a['archived_by'] === 1, "status {$st}");
    $changed = array_keys(array_diff_assoc(array_map('strval', $a), array_map('strval', $a0)));
    sort($changed);
    check('13.4–13.5 · Conserva su código patrimonial y no cambia ningún otro dato (sólo estado operativo y datos del archivamiento)',
        $a['custom_code'] === $snap[$A]['custom_code'] && $a['asset_status'] === $a0['asset_status'] && $a['discharge_reason'] === $a0['discharge_reason']
        && array_diff($changed, ['archive_observations', 'archive_reason_id', 'archived_at', 'archived_by', 'operational_status', 'updated_at']) === [],
        implode(',', $changed));
    $mv = $pdo->query("SELECT * FROM movements WHERE asset_id = {$A} AND movement_type = 'Archivamiento' AND id > {$maxMov}")->fetchAll(PDO::FETCH_ASSOC);
    $auditArch = (int)$one("SELECT COUNT(*) FROM audit_logs WHERE id > {$maxAudit} AND affected_table = 'assets' AND affected_record_id = ? AND action = 'ARCHIVAR'", [$A]);
    check('13.6 · Historial y auditoría: un movimiento Archivamiento con el nombre del motivo de baja y la auditoría ARCHIVAR', count($mv) === 1
        && $mv[0]['reason'] === $drName && $mv[0]['observations'] === 'Prueba F10 · motivo de baja' && $auditArch === 1);
    [$st, $j] = req('GET', "/api/bienes/detalle/{$A}");
    [$s2, $j2] = req('GET', "/api/bienes/historial/{$A}");
    check('13.7 · El bien archivado se consulta con su motivo (nombre del motivo de baja) y su historial', $st === 200
        && ($j['data']['operational_status'] ?? '') === 'ARCHIVADO' && ($j['data']['archive_reason_name'] ?? '') === $drName
        && in_array('Archivamiento', array_column($j2['data']['rows'] ?? [], 'movement_type'), true), "{$st}/{$s2}");
    [$st] = req('POST', "/api/discharge-reasons/eliminar/{$dr}");
    check('13 · Un motivo de baja usado para archivar no se puede eliminar', $st === 400
        && (int)$one('SELECT COUNT(*) FROM discharge_reasons WHERE id = ? AND deleted_at IS NULL', [$dr]) === 1, "status {$st}");
    $out = $runSql("{$root}/database/migrations/009_archivamiento_motivos_baja_rollback.sql");
    check('13.9 · El rollback de la 009 se niega (bienes archivados con un motivo de baja; desde la Fase 14, además, archive_reasons ya no existe)', $out[0] !== 0
        && strpos($out[1], 'Rollback 009 abortado') !== false && $fk() === 'discharge_reasons', trim($out[1]));
    [$st, $j] = req('POST', "/bienes/reactivar/{$A}", ['observations' => 'Prueba F10 · reactivación']);
    $a = $row($A);
    check('13.8 · Reactivación (ya existente): vuelve a ACTIVO, conserva el motivo del último archivamiento y queda en el historial',
        ($j['success'] ?? null) === true && $a['operational_status'] === 'ACTIVO' && (int)$a['archive_reason_id'] === $dr
        && (int)$one("SELECT COUNT(*) FROM movements WHERE asset_id = {$A} AND movement_type = 'Reactivacion' AND id > {$maxMov}") === 1
        && $a['custom_code'] === $snap[$A]['custom_code'], "status {$st}");
    [$s1, , $html] = req('GET', '/');
    check('13 · El catálogo propio «Motivos de Archivamiento» ya no aparece en el menú (no se usa)', in_array($s1, [200, null], true)
        && strpos($html, '/archive-reasons"') === false && strpos($html, '/discharge-reasons"') !== false);

    // ── 14 · La foto de inventario no sobrescribe la foto principal ────────────────────────────────────────
    $pdo->prepare('UPDATE assets SET main_photo = :p, updated_at = updated_at WHERE id = :id')->execute(['p' => '/public/assets/uploads/principal_f10.png', 'id' => $A]);
    $photos0 = (int)$one('SELECT COUNT(*) FROM asset_photos WHERE asset_id = ?', [$A]);
    [$st, $j] = $verify($A, [], ['SMOKE_FILES' => json_encode(['photo' => ['path' => "{$fx}/evidencia.png", 'name' => 'evidencia.png']])]);
    $ev = $one('SELECT photo_path FROM asset_photos WHERE asset_id = ? ORDER BY id DESC LIMIT 1', [$A]);
    $aud = json_decode((string)$one("SELECT details FROM audit_logs WHERE action = 'VERIFY_ASSET' AND id > {$maxAudit} ORDER BY id DESC LIMIT 1"), true);
    check('14 · Foto de inventario: la foto principal NO cambia; la evidencia queda como fotografía adicional y en la auditoría de la verificación',
        ($j['success'] ?? null) === true && $row($A)['main_photo'] === '/public/assets/uploads/principal_f10.png'
        && (int)$one('SELECT COUNT(*) FROM asset_photos WHERE asset_id = ?', [$A]) === $photos0 + 1 && is_file("{$uploads}/" . basename((string)$ev))
        && ($aud['resultado']['evidencia_foto'] ?? null) === $ev && ($aud['campaign_id'] ?? 0) === $tmpCampaign, "status {$st}");
    $filesNow = count(glob("{$uploads}/*.*") ?: []);
    [$st] = $verify($B, ['found' => '0'], ['SMOKE_FILES' => json_encode(['photo' => ['path' => "{$fx}/evidencia.png", 'name' => 'evidencia.png']])]);
    check('14 · Bien NO encontrado: la foto no se registra como evidencia ni queda huérfana', $st === 200 && count(glob("{$uploads}/*.*") ?: []) === $filesNow
        && (int)$one('SELECT COUNT(*) FROM asset_photos WHERE asset_id = ? AND id > ?', [$B, $maxPhoto]) === 0, "status {$st}");

    // ── 15 · QR por código patrimonial ─────────────────────────────────────────────────────────────────────
    define('ROOT_DIR', $root);
    require_once "{$root}/app/Services/QrEncoder.php";
    [$st, $j] = req('GET', "/api/bienes/detalle/{$B}");
    $qr = "{$uploads}/qrs/" . basename((string)($j['data']['qr_code'] ?? ''));
    [$s2, $j2] = req('GET', '/api/inventario/buscar-bien?' . http_build_query(['query' => "http://servidor-antiguo/invent/bienes/ficha/{$B}", 'campaign_id' => $tmpCampaign]));
    check('15 · El QR contiene el código patrimonial (no el id ni una URL) y las etiquetas antiguas con URL se siguen leyendo', $st === 200 && is_file($qr)
        && file_get_contents($qr) === \App\Services\QrEncoder::png($snap[$B]['custom_code'], 8) && ($j2['data']['asset']['id'] ?? 0) === $B);

    // ── 16 · Visibilidad institucional ─────────────────────────────────────────────────────────────────────
    [$st, $j] = req('POST', '/api/bienes/datatable', ['draw' => 1, 'length' => 5], '2');
    [$s2] = req('GET', "/api/bienes/detalle/{$B}", [], '2');
    check('16 · Visibilidad institucional: el usuario 2 ve el padrón completo y el detalle de bienes de AVALON (created_by NULL)', $st === 200
        && ($j['recordsTotal'] ?? -1) === (int)$one("SELECT COUNT(*) FROM assets WHERE operational_status IN ('ACTIVO','ARCHIVADO')") && $s2 === 200
        && $snap[$B]['created_by'] === null, "{$st}/{$s2}");
} finally {
    // Orden: movimientos antes que la campaña (FK); cada paso independiente
    $newPhotos = $pdo->query("SELECT photo_path FROM asset_photos WHERE id > {$maxPhoto}")->fetchAll(PDO::FETCH_COLUMN);
    $steps = ["DELETE FROM movements WHERE id > {$maxMov}", "DELETE FROM asset_photos WHERE id > {$maxPhoto}", "DELETE FROM audit_logs WHERE id > {$maxAudit}"];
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
    foreach ($snap as $id => $r) {
        $up->execute($r + ['id_ref' => $id]);
    }
    foreach (array_diff(array_merge(glob("{$uploads}/*.*") ?: [], glob("{$uploads}/qrs/*.*") ?: []), $filesBefore) as $f) {
        $name = basename($f);
        if ((int)$one('SELECT COUNT(*) FROM db_patrimonio.assets WHERE qr_code LIKE ? OR main_photo LIKE ?', ["%{$name}", "%{$name}"]) === 0) {
            @unlink($f);
        }
    }
    array_map('unlink', glob("{$fx}/*") ?: []);
    @rmdir($fx);
    // Motivos de baja: se elimina el de prueba y se restauran los existentes tal como estaban
    $pdo->exec("DELETE FROM discharge_reasons WHERE code LIKE 'ZZF10%'");
    $upDr = $pdo->prepare('UPDATE discharge_reasons SET deleted_at = :d, status = :s, updated_at = :u WHERE id = :id');
    foreach ($drRows as $d) {
        $upDr->execute(['d' => $d['deleted_at'], 's' => $d['status'], 'u' => $d['updated_at'], 'id' => $d['id']]);
    }
}

// ── 13.9 · Fase 14: la migración 010 eliminó archive_reasons, por lo que el rollback de la 009 (que re-apunta la FK a esa
// tabla) ya no es aplicable y NO se ejecuta aquí. Se comprueba el estado definitivo: FK → discharge_reasons y sin archive_reasons.
check('13.9 · Estado definitivo: FK del motivo de archivamiento → discharge_reasons; archive_reasons eliminada (migración 010)',
    $fk() === 'discharge_reasons' && (int)$one("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'archive_reasons'") === 0
    && $hash() === $hash0, (string)$fk());
check('final: copia restaurada (bienes, movimientos, auditoría, fotos y campaña)', $hash() === $hash0 && (int)$one('SELECT COALESCE(MAX(id), 0) FROM movements') === $maxMov
    && (int)$one('SELECT COALESCE(MAX(id), 0) FROM audit_logs') === $maxAudit && (int)$one('SELECT COUNT(*) FROM inventory_campaigns WHERE year = 2086') === 0
    && $pdo->query('SELECT * FROM discharge_reasons ORDER BY id')->fetchAll() == $drRows);

echo $fails ? "\n{$fails} FALLA(S)\n" : "\nTodas las pruebas del ajuste de la Fase 10 OK\n";
exit($fails ? 1 : 0);
