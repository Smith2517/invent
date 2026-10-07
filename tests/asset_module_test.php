<?php
/**
 * Fase 3 · Módulo de bienes: alta, edición, baja, fotos, QR, PDF, CSV, auditoría, permisos y CSRF.
 * Contra db_patrimonio_test (vía smoke_runner, que bloquea la red). PHP CLI:
 *   C:\xampp\php\php.exe tests/asset_module_test.php
 * Crea bienes de prueba ZZF3…, los borra al final junto con sus movimientos, fotos, auditoría y archivos,
 * y deja el bien 10 idéntico al inicial.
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
/** Petición aislada; $env: variables para el runner (SMOKE_FILES, SMOKE_CSRF, SMOKE_SESSION_PERMS) */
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

// ── Imágenes de prueba ───────────────────────────────────────────────────────────────────────────
$fx = sys_get_temp_dir() . '/invent_f3_' . getmypid();
@mkdir($fx, 0700, true);
$img = imagecreatetruecolor(40, 30);
imagefill($img, 0, 0, imagecolorallocate($img, 20, 120, 200));
imagepng($img, "{$fx}/ok.png");
imagewebp($img, "{$fx}/ok.webp");
imagedestroy($img);
file_put_contents("{$fx}/falsa.jpg", "<?php echo 'x'; ?>");
file_put_contents("{$fx}/grande.jpg", str_repeat("\xFF", 5 * 1024 * 1024 + 10));
$files = fn(array $spec) => ['SMOKE_FILES' => json_encode($spec)];

$uploads = "{$root}/public/assets/uploads";
$listUploads = fn() => array_merge(glob("{$uploads}/*.*") ?: [], glob("{$uploads}/qrs/*.*") ?: []);
$uploadsBefore = $listUploads();

$ref = $row(10);
$maxMov = (int)$one('SELECT COALESCE(MAX(id), 0) FROM movements');
$maxAudit = (int)$one('SELECT COALESCE(MAX(id), 0) FROM audit_logs');
$tag = 'ZZF3' . strtoupper(bin2hex(random_bytes(2)));
$cc = $one("SELECT code FROM cost_centers WHERE deleted_at IS NULL AND status = 1 ORDER BY id LIMIT 1");
$acct = $one("SELECT code FROM accounting_accounts WHERE deleted_at IS NULL AND status = 1 ORDER BY id LIMIT 1");
$base = ['custom_code' => $tag, 'subgroup_id' => $ref['subgroup_id'], 'type' => str_repeat('DENOMINACION LARGA ', 13) . 'FIN',
         'entry_date' => '2026-10-01', 'responsible_id' => $ref['responsible_id'], 'office_id' => $ref['office_id'],
         'location_id' => $ref['location_id'], 'funding_source_id' => $ref['funding_source_id'], 'asset_status' => 'Bueno'];
$full = $base + ['brand' => '=HYPERLINK("http://x")', 'model' => 'M1', 'historical_cost' => '1500.50', 'net_value' => '-10.25',
                 'useful_life' => '10', 'cost_center_code' => $cc, 'asset_account' => $acct, 'is_insured' => '1',
                 'characteristics' => str_repeat('Característica extensa del bien. ', 40), 'observations' => str_repeat('Observación larga. ', 60),
                 'discharge_observations' => str_repeat('Detalle de baja. ', 30)];
// PDF, CSV y etiqueta no fijan el código HTTP: en CLI http_response_code() da false (= 200 por defecto bajo Apache)
$okStatus = fn($st) => $st === 200 || $st === null;
$idOf = fn(string $code) => (int)$one('SELECT id FROM assets WHERE custom_code = :c', ['c' => $code]);
$id = 0;

try {
    // ── ALTA ─────────────────────────────────────────────────────────────────────────────────────
    $bad = [
        'foto con PHP disfrazada de .jpg'   => [[], ['main_photo' => ['path' => "{$fx}/falsa.jpg", 'name' => 'foto.jpg']]],
        'foto de más de 5 MB'               => [[], ['main_photo' => ['path' => "{$fx}/grande.jpg", 'name' => 'g.jpg']]],
        'foto rechazada por PHP (INI_SIZE)'  => [[], ['main_photo' => ['path' => '', 'name' => 'x.jpg', 'error' => UPLOAD_ERR_INI_SIZE, 'size' => 0]]],
        'foto adicional inválida'           => [[], ['photos' => [['path' => "{$fx}/ok.png"], ['path' => "{$fx}/falsa.jpg"]]]],
        '11 fotos adicionales'              => [[], ['photos' => array_fill(0, 11, ['path' => "{$fx}/ok.png"])]],
        'centro de costo inexistente'       => [['cost_center_code' => 'NOEXISTE-F3'], []],
        'cuenta contable inexistente'       => [['asset_account' => '9.9.9.NOEXISTE'], []],
        'cuenta 39 inexistente'             => [['depreciation_account_39' => '39NOEXISTE'], []],
        'clase SUNASS inexistente'          => [['sunass_class' => 'ZZ-NO'], []],
        'causal de baja inexistente'        => [['discharge_reason' => 'XX'], []],
        'vida útil no numérica'             => [['useful_life' => 'abc'], []],
        'vida útil decimal'                 => [['useful_life' => '2.5'], []],
    ];
    foreach ($bad as $label => [$over, $f]) {
        [$st, $j] = req('POST', '/api/bienes/guardar', array_merge($base, $over), '1', $f ? $files($f) : []);
        check("ALTA rechazada: {$label} → 422", $st === 422 && ($j['success'] ?? null) === false && $idOf($tag) === 0, "status {$st} " . ($j['message'] ?? ''));
    }
    check('ALTA rechazada: no quedaron archivos nuevos en uploads', count($listUploads()) === count($uploadsBefore));
    [$st, $j] = req('POST', '/api/bienes/guardar', array_merge($base, ['custom_code' => $ref['custom_code']]));
    check('ALTA rechazada: código patrimonial duplicado', ($j['success'] ?? null) === false && (int)$one('SELECT COUNT(*) FROM assets WHERE custom_code = :c', ['c' => $ref['custom_code']]) === 1, "status {$st}");
    $deletedCode = $one('SELECT custom_code FROM assets WHERE deleted_at IS NOT NULL LIMIT 1');
    if ($deletedCode) {
        [$st, $j] = req('POST', '/api/bienes/guardar', array_merge($base, ['custom_code' => $deletedCode]));
        check('ALTA rechazada: código de un bien dado de baja no se reutiliza', ($j['success'] ?? null) === false && strpos($j['message'] ?? '', 'dado de baja') !== false, "status {$st}");
    }

    [$st, $j, , $meta] = req('POST', '/api/bienes/guardar', $full, '1',
        $files(['main_photo' => ['path' => "{$fx}/ok.webp", 'name' => 'foto.webp'], 'photos' => [['path' => "{$fx}/ok.png", 'name' => 'extra.png']]]));
    $id = $idOf($tag);
    $a = $id ? $row($id) : [];
    check('ALTA válida con foto WebP y foto adicional → registrada', ($j['success'] ?? null) === true && $id > 0, "status {$st} " . ($j['message'] ?? ''));
    check('ALTA: foto principal re-codificada (.webp) y presente en disco', $a && str_ends_with((string)$a['main_photo'], '.webp') && is_file($uploads . '/' . basename($a['main_photo'])));
    check('ALTA: foto adicional registrada', $id && (int)$one('SELECT COUNT(*) FROM asset_photos WHERE asset_id = :a', ['a' => $id]) === 1);
    check('ALTA: importes, códigos de catálogo y marca guardados tal cual', $a && $a['historical_cost'] === '1500.50' && $a['net_value'] === '-10.25'
        && $a['cost_center_code'] === $cc && $a['asset_account'] === $acct && (int)$a['is_insured'] === 1 && (int)$a['useful_life'] === 10);
    check('ALTA: registrador = usuario de la sesión; status = 1', $a && (int)$a['created_by'] === 1 && (int)$a['status'] === 1);
    check('ALTA: movimiento de Alta', $id && (int)$one("SELECT COUNT(*) FROM movements WHERE asset_id = :a AND movement_type = 'Alta' AND created_by = 1", ['a' => $id]) === 1);
    check('QR: sin red (API externa bloqueada) el alta igual se confirma y el QR queda pendiente', $a && (string)$a['qr_code'] === '' && !($meta['qr_generated'] ?? true));

    // ── EDICIÓN ──────────────────────────────────────────────────────────────────────────────────
    $ref10Before = $row(10);
    [$st] = req('POST', '/api/bienes/actualizar/999999', $base);
    check('EDICIÓN de bien inexistente → 404', $st === 404, "status {$st}");
    [$st] = req('POST', "/api/bienes/actualizar/{$id}", array_merge($base, ['office_id' => 999999]));
    check('EDICIÓN con oficina inexistente → 422', $st === 422, "status {$st}");
    [$st] = req('POST', "/api/bienes/actualizar/{$id}", array_merge($base, ['acquisition_date' => '2026-02-30']));
    check('EDICIÓN con fecha inválida → 422', $st === 422, "status {$st}");
    [$st] = req('POST', "/api/bienes/actualizar/{$id}", array_merge($base, ['sunass_class' => 'ZZ-NO']));
    check('EDICIÓN con clase SUNASS inexistente → 422', $st === 422, "status {$st}");

    $before = $row($id);
    [$st, $j] = req('POST', "/api/bienes/actualizar/{$id}", array_merge($base, ['model' => 'M2']));   // sólo obligatorios + modelo
    $after = $row($id);
    $diff = array_keys(array_diff_assoc(array_diff_key($after, ['updated_at' => 1]), array_diff_key($before, ['updated_at' => 1])));
    check('EDICIÓN válida que no envía los demás campos → sólo cambia lo enviado', ($j['success'] ?? null) === true && $diff === ['model'], 'cambiaron: ' . implode(',', $diff));
    check('EDICIÓN: no modifica otro bien (bien 10 intacto)', $row(10) == $ref10Before);

    [$st, $j] = req('POST', "/api/bienes/actualizar/{$id}", array_merge($base, ['brand' => '', 'is_insured' => '0']));
    $after = $row($id);
    check('EDICIÓN: campo enviado vacío → NULL; casilla enviada en 0 → 0', ($j['success'] ?? null) === true && $after['brand'] === null && (int)$after['is_insured'] === 0);
    check('EDICIÓN: los importes no enviados no pasan a 0 ni a NULL', $after['historical_cost'] === '1500.50' && $after['net_value'] === '-10.25');

    // Datos históricos de la Fase 2 (fecha 0000-00-00, clase SUNASS "0") no bloquean ni se alteran al editar
    $pdo->exec("UPDATE assets SET discharge_date = '0000-00-00', sunass_class = '0' WHERE id = {$id}");
    [$st, $j] = req('POST', "/api/bienes/actualizar/{$id}", array_merge($base, ['discharge_date' => '', 'sunass_class' => '0', 'model' => 'M3']));
    $after = $row($id);
    check('EDICIÓN de bien con fecha 0000-00-00 y clase SUNASS "0" heredadas → se acepta', ($j['success'] ?? null) === true, "status {$st} " . ($j['message'] ?? ''));
    check('EDICIÓN: la fecha 0000-00-00 y la clase "0" se conservan (sin corrección automática)', $after['discharge_date'] === '0000-00-00' && $after['sunass_class'] === '0' && $after['model'] === 'M3');

    $oldPhoto = $after['main_photo'];
    [$st, $j] = req('POST', "/api/bienes/actualizar/{$id}", $base, '1', $files(['main_photo' => ['path' => "{$fx}/ok.png", 'name' => 'nueva.png']]));
    $after = $row($id);
    check('EDICIÓN con nueva foto principal → reemplazada', ($j['success'] ?? null) === true && $after['main_photo'] !== $oldPhoto && str_ends_with($after['main_photo'], '.png'));
    check('EDICIÓN: la foto anterior no se borra del disco (sin eliminación automática)', is_file($uploads . '/' . basename($oldPhoto)));
    [$st] = req('POST', "/api/bienes/actualizar/{$id}", $base, '1', $files(['main_photo' => ['path' => "{$fx}/falsa.jpg", 'name' => 'x.jpg']]));
    check('EDICIÓN con foto falsa → 422 y la foto actual se mantiene', $st === 422 && $row($id)['main_photo'] === $after['main_photo'], "status {$st}");

    // ── SEGURIDAD ────────────────────────────────────────────────────────────────────────────────
    $snap = $row($id);
    [$st, $j] = req('POST', "/api/bienes/actualizar/{$id}", array_merge($base, ['model' => 'CSRF']), '1', ['SMOKE_CSRF' => 'omitir']);
    check('CSRF: edición sin token → 403 y sin cambios', $st === 403 && $row($id) == $snap, "status {$st}");
    [$st] = req('POST', "/bienes/eliminar/{$id}", [], '1', ['SMOKE_CSRF' => 'incorrecto']);
    check('CSRF: baja con token incorrecto → 403 y el bien sigue vigente', $st === 403 && $row($id)['deleted_at'] === null, "status {$st}");
    [$st] = req('POST', "/api/bienes/actualizar/{$id}", array_merge($base, ['model' => 'OTRO']), '2');
    check('Usuario 2 (con ASSET_EDIT) edita un bien registrado por otro → 403', $st === 403 && $row($id) == $snap, "status {$st}");
    [$st] = req('GET', "/api/bienes/detalle/{$id}", [], '2');
    check('Usuario 2 consulta el detalle de un bien ajeno → 403', $st === 403, "status {$st}");
    [$st] = req('POST', "/bienes/eliminar/{$id}", [], '2');
    check('Usuario 2 (rol sin ASSET_DELETE) → baja rechazada (403)', $st === 403 && $row($id)['deleted_at'] === null, "status {$st}");

    // Permisos por ruta: rol temporal sólo con ASSET_VIEW (los permisos se releen de la BD en cada petición, §2.4)
    $u2 = $pdo->query('SELECT role_id FROM users WHERE id = 2')->fetchColumn();
    $pdo->exec("INSERT INTO roles (name, description, status) VALUES ('ZZ PRUEBA F3', 'temporal', 1)");
    $tmpRole = (int)$pdo->lastInsertId();
    try {
        $pdo->exec("INSERT INTO role_permissions (role_id, permission_id) SELECT {$tmpRole}, id FROM permissions WHERE code IN ('ASSET_VIEW', 'DASHBOARD_VIEW')");
        $pdo->exec("UPDATE users SET role_id = {$tmpRole}, updated_at = updated_at WHERE id = 2");
        foreach ([['POST', '/api/bienes/guardar', 'ASSET_CREATE'], ['POST', "/api/bienes/actualizar/{$id}", 'ASSET_EDIT'],
                  ['POST', "/bienes/eliminar/{$id}", 'ASSET_DELETE']] as [$m, $u, $perm]) {
            [$st] = req($m, $u, $base, '2');
            check("Sin permiso {$perm} → 403", $st === 403, "status {$st}");
        }
        foreach ([['/bienes/exportar', 'ASSET_EXPORT'], ["/bienes/ficha/{$id}", 'ASSET_PRINT'], ["/bienes/etiqueta/{$id}", 'ASSET_PRINT']] as [$u, $perm]) {
            [$st, , $raw] = req('GET', $u, [], '2');
            check("Sin permiso {$perm}: GET {$u} → redirige a /forbidden", $st === 302 && strncmp($raw, '%PDF', 4) !== 0 && strpos($raw, $tag) === false, "status {$st}");
        }
        check('Sin permisos: el bien no cambió', $row($id) == $snap);
    } finally {
        $pdo->exec("UPDATE users SET role_id = " . (int)$u2 . ", updated_at = updated_at WHERE id = 2");
        $pdo->exec("DELETE FROM role_permissions WHERE role_id = {$tmpRole}");
        $pdo->exec("DELETE FROM roles WHERE id = {$tmpRole}");
    }
    [$st, , $raw] = req('GET', "/api/bienes/detalle/{$id}", [], 'anon');
    check('Acceso anónimo directo al endpoint → redirige al login sin datos', $st === 302 && strpos($raw, $tag) === false, "status {$st}");
    [$st, $j] = req('GET', "/api/bienes/detalle/{$id}");
    check('Detalle (admin) → JSON con el bien y sus fotos', ($j['success'] ?? null) === true && ($j['data']['custom_code'] ?? '') === $tag && count($j['data']['additional_photos'] ?? []) === 1);

    // ── QR existente: se reutiliza, no se regenera ──────────────────────────────────────────────
    @mkdir("{$uploads}/qrs", 0755, true);
    $qrName = "qr_{$id}_f3test.png";
    copy("{$fx}/ok.png", "{$uploads}/qrs/{$qrName}");
    $qrPath = $one("SELECT qr_code FROM assets WHERE qr_code <> '' LIMIT 1");
    $prefix = $qrPath ? substr($qrPath, 0, strpos($qrPath, '/assets/uploads/')) : '/public';
    $pdo->prepare('UPDATE assets SET qr_code = :q WHERE id = :id')->execute(['q' => "{$prefix}/assets/uploads/qrs/{$qrName}", 'id' => $id]);
    [$st, $j, , $meta] = req('GET', "/api/bienes/detalle/{$id}");
    check('QR: si el archivo existe se reutiliza (misma ruta, sin regenerar)', ($j['data']['qr_code'] ?? '') === "{$prefix}/assets/uploads/qrs/{$qrName}" && !($meta['qr_generated'] ?? true));

    // ── PDF / etiqueta ───────────────────────────────────────────────────────────────────────────
    [$st, , $raw, $meta] = req('GET', "/bienes/ficha/{$id}");
    check('PDF: ficha de un bien con foto PNG, QR, textos largos y fecha 0000-00-00 → PDF válido', $okStatus($st) && strncmp($raw, '%PDF', 4) === 0 && empty($meta['fatal']), "status {$st}, " . strlen($raw) . ' bytes ' . ($meta['fatal'] ?? ''));
    $pdo->prepare('UPDATE assets SET main_photo = :p, discharge_reason = :r WHERE id = :id')->execute(['p' => $oldPhoto, 'r' => 'OB', 'id' => $id]);
    [$st, , $raw, $meta] = req('GET', "/bienes/ficha/{$id}");
    check('PDF: con foto principal WebP → PDF válido (antes: error de FPDF)', $okStatus($st) && strncmp($raw, '%PDF', 4) === 0 && empty($meta['fatal']), "status {$st} " . ($meta['fatal'] ?? ''));
    [$st, , $raw] = req('GET', '/bienes/ficha/10');
    check('PDF: ficha del bien 10 → PDF válido', $okStatus($st) && strncmp($raw, '%PDF', 4) === 0, "status {$st}");
    [$st, , , $meta] = req('GET', "/bienes/ficha/{$id}", [], '2');
    check('PDF: usuario 2 no obtiene la ficha de un bien ajeno (redirige)', $st === 302, "status {$st}");
    [$st, , $raw] = req('GET', "/bienes/etiqueta/{$id}");
    check('Etiqueta: HTML con el código del bien', $okStatus($st) && strpos($raw, $tag) !== false, "status {$st}");
    define('ROOT_DIR', $root);
    require_once "{$root}/app/Services/AssetPdfService.php";
    $fd = ['0000-00-00' => '-', '' => '-', '2026-02-30' => '-', '2026-10-01' => '01/10/2026'];
    check('PDF: fechas vacías, 0000-00-00 o imposibles se muestran "-" (antes 30/11/-0001)',
        array_map(fn($d) => \App\Services\AssetPdfService::fmtDate($d), array_keys($fd)) === array_values($fd));

    $pdo->prepare('UPDATE assets SET brand = :b WHERE id = :id')->execute(['b' => '=HYPERLINK("http://x")', 'id' => $id]);
    // ── CSV ──────────────────────────────────────────────────────────────────────────────────────
    [$st, , $raw] = req('GET', '/bienes/exportar');
    check('CSV: UTF-8 con BOM', $okStatus($st) && strncmp($raw, "\xEF\xBB\xBF", 3) === 0, "status {$st}");
    $fh = fopen('php://memory', 'w+');
    fwrite($fh, substr($raw, 3));
    rewind($fh);
    $head = fgetcsv($fh, 0, ';');
    $rows = [];
    while (($r = fgetcsv($fh, 0, ';')) !== false) {
        $rows[] = $r;
    }
    fclose($fh);
    check('CSV: 52 columnas (48 originales en su posición + 4 al final)', count($head) === 52 && $head[0] === 'Código Patrimonial' && $head[47] === 'Excluido ABC' && $head[48] === 'Fecha Adquisición', count($head) . ' columnas');
    check('CSV: una fila por bien vigente, todas con 52 columnas', count($rows) === (int)$one('SELECT COUNT(*) FROM assets WHERE deleted_at IS NULL')
        && count(array_filter($rows, fn($r) => count($r) !== 52)) === 0, count($rows) . ' filas');
    $mine = array_values(array_filter($rows, fn($r) => $r[0] === $tag))[0] ?? [];
    $col = array_flip($head);
    check('CSV: fórmula neutralizada en la marca (apóstrofo inicial)', $mine && $mine[$col['Marca']] === "'=HYPERLINK(\"http://x\")", $mine[$col['Marca']] ?? '');
    check('CSV: importes con punto decimal y negativo intacto', $mine && $mine[$col['Costo Histórico']] === '1500.50' && $mine[$col['Valor Neto']] === '-10.25');
    check('CSV: fecha d/m/Y y fecha 0000-00-00 vacía (antes 30/11/-0001)', $mine && $mine[$col['Fecha de Ingreso']] === '01/10/2026' && $mine[$col['Fecha Baja']] === '' && strpos($raw, '-0001') === false);
    check('CSV: relaciones como texto (responsable, oficina)', $mine && $mine[$col['Responsable Custodio']] !== '' && $mine[$col['Área / Oficina']] !== '');

    // ── BAJA ─────────────────────────────────────────────────────────────────────────────────────
    [$st] = req('POST', '/bienes/eliminar/999999');
    check('BAJA de bien inexistente → 404', $st === 404, "status {$st}");
    $auditBefore = (int)$one("SELECT COUNT(*) FROM audit_logs WHERE affected_table = 'assets' AND affected_record_id = :a", ['a' => $id]);
    $pdo->exec("CREATE TRIGGER zz_prueba_baja BEFORE INSERT ON movements FOR EACH ROW
                BEGIN IF NEW.movement_type = 'Baja' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'fallo forzado (prueba)'; END IF; END");
    [$st, $j] = req('POST', "/bienes/eliminar/{$id}");
    $pdo->exec('DROP TRIGGER IF EXISTS zz_prueba_baja');
    check('BAJA con fallo al registrar el movimiento → error controlado sin detalle SQL', ($j['success'] ?? null) === false && strpos(json_encode($j), 'fallo forzado') === false, "status {$st}");
    check('BAJA con fallo → rollback: el bien sigue vigente y sin auditoría de DELETE', $row($id)['deleted_at'] === null
        && (int)$one("SELECT COUNT(*) FROM audit_logs WHERE affected_table = 'assets' AND affected_record_id = :a", ['a' => $id]) === $auditBefore);
    [$st, $j] = req('POST', "/bienes/eliminar/{$id}");
    $a = $pdo->query("SELECT deleted_at FROM assets WHERE id = {$id}")->fetchColumn();
    check('BAJA válida → borrado lógico (el registro se conserva)', ($j['success'] ?? null) === true && $a !== null, "status {$st}");
    check('BAJA: movimiento "Baja" con usuario y ubicación de origen', (int)$one("SELECT COUNT(*) FROM movements WHERE asset_id = :a AND movement_type = 'Baja' AND created_by = 1 AND origin_office_id = :o", ['a' => $id, 'o' => $ref['office_id']]) === 1);
    [$st] = req('POST', "/bienes/eliminar/{$id}");
    check('BAJA repetida → 404', $st === 404, "status {$st}");
    [$st] = req('POST', "/api/bienes/actualizar/{$id}", $base);
    check('EDICIÓN de un bien dado de baja → 404', $st === 404, "status {$st}");

    // ── AUDITORÍA ────────────────────────────────────────────────────────────────────────────────
    $logs = $pdo->query("SELECT action, user_id, ip_address, created_at, details FROM audit_logs WHERE affected_table = 'assets' AND affected_record_id = {$id} ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
    $actions = array_column($logs, 'action');
    check('AUDITORÍA: alta, ediciones y baja registradas (CREATE, UPDATE, DELETE)', in_array('CREATE', $actions, true) && in_array('UPDATE', $actions, true) && in_array('DELETE', $actions, true), implode(',', array_unique($actions)));
    check('AUDITORÍA: quién (usuario), cuándo y desde dónde', $logs && count(array_filter($logs, fn($l) => (int)$l['user_id'] !== 1 || !$l['created_at'] || !$l['ip_address'])) === 0);
    $del = array_values(array_filter($logs, fn($l) => $l['action'] === 'DELETE'))[0] ?? null;
    check('AUDITORÍA: la baja guarda el estado anterior del bien', $del && (json_decode($del['details'], true)['old']['custom_code'] ?? '') === $tag);
    check('AUDITORÍA: sin contraseñas ni hashes en el detalle', count(array_filter($logs, fn($l) => preg_match('/password|\$2y\$/i', (string)$l['details']))) === 0);
} finally {
    $pdo->exec('DROP TRIGGER IF EXISTS zz_prueba_baja');
    $ids = $pdo->query("SELECT id FROM assets WHERE custom_code LIKE '{$tag}%'")->fetchAll(PDO::FETCH_COLUMN);
    if ($ids) {
        $in = implode(',', array_map('intval', $ids));
        $pdo->exec("DELETE FROM movements WHERE asset_id IN ({$in})");
        $pdo->exec("DELETE FROM asset_photos WHERE asset_id IN ({$in})");
        $pdo->exec("DELETE FROM audit_logs WHERE affected_table = 'assets' AND affected_record_id IN ({$in}) AND id > {$maxAudit}");
        $pdo->exec("DELETE FROM assets WHERE id IN ({$in})");
    }
    $pdo->exec("DELETE FROM movements WHERE id > {$maxMov}");
    $cols = array_keys($ref);
    $pdo->prepare('UPDATE assets SET ' . implode(', ', array_map(fn($c) => "`{$c}` = :{$c}", $cols)) . ' WHERE id = :id_ref')->execute($ref + ['id_ref' => 10]);
    foreach (array_diff($listUploads(), $uploadsBefore) as $f) {   // sólo archivos creados por esta prueba
        @unlink($f);
    }
    array_map('unlink', glob("{$fx}/*") ?: []);
    @rmdir($fx);
}
check('final: sin bienes de prueba ni triggers', (int)$one("SELECT COUNT(*) FROM assets WHERE custom_code LIKE '{$tag}%'") === 0
    && (int)$one("SELECT COUNT(*) FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = DATABASE() AND TRIGGER_NAME LIKE 'zz_%'") === 0);
check('final: bien 10 idéntico al inicial', $row(10) == $ref);
check('final: uploads sin archivos de prueba', count($listUploads()) === count($uploadsBefore));

echo $fails ? "\n{$fails} FALLA(S)\n" : "\nTodas las pruebas del módulo de bienes OK\n";
exit($fails ? 1 : 0);
