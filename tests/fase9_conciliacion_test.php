<?php
/**
 * Fase 9 · Conciliación del padrón contra AVALON (database/tools/conciliacion_fase9.php) y su efecto en la aplicación.
 * Contra db_patrimonio_test. PHP CLI:   C:\xampp\php\php.exe tests/fase9_conciliacion_test.php
 * Toma una instantánea de los bienes, ejecuta simulación, paradas de seguridad, rollback y aplicación sobre la copia,
 * verifica datos, auditoría, inventario, movimientos, reportes, detalle, PDF, QR, edición y baja, y al final RESTAURA
 * la copia (bienes, auditoría, movimientos, campañas y archivos QR creados por la prueba).
 */
$root = dirname(__DIR__);
require_once "{$root}/database/tools/_guard.php";
require_once __DIR__ . '/bootstrap_uploads.php';
test_tool_output_dir();   // los CSV de la herramienta de conciliación van a una carpeta temporal, no a database/tools/salida/
[$pdo] = guard_connect([__FILE__]);   // sólo db_patrimonio_test
$pdo->exec("SET @movimientos_mantenimiento = 'AUTORIZADO'");
$fails = 0;
function check(string $label, bool $ok, string $detail = ''): void
{
    global $fails;
    $ok || $fails++;
    printf("%-6s %s%s\n", $ok ? 'OK' : 'FALLA', $label, $detail !== '' ? " — {$detail}" : '');
}
/** Ejecuta la herramienta con --json; devuelve [código de salida, resumen JSON, salida completa] */
function tool(array $args): array
{
    $p = proc_open(array_merge([PHP_BINARY, dirname(__DIR__) . '/database/tools/conciliacion_fase9.php', '--json'], $args), [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    $out = stream_get_contents($pipes[1]);
    $err = stream_get_contents($pipes[2]);
    $rc = proc_close($p);
    $lines = array_values(array_filter(explode("\n", trim($out))));
    return [$rc, json_decode((string)end($lines), true), $out . $err];
}
function req(string $method, string $uri, array $post = [], string $user = '1'): array
{
    $p = proc_open([PHP_BINARY, __DIR__ . '/smoke_runner.php', $method, $uri, json_encode($post ?: new stdClass()), $user], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    $out = stream_get_contents($pipes[1]);
    stream_get_contents($pipes[2]);
    proc_close($p);
    $meta = json_decode(substr($out, strrpos($out, '@@SMOKE@@') + 9), true) ?: [];
    $raw = base64_decode($meta['output'] ?? '');
    return [$meta['status'] ?? null, json_decode($raw, true), $raw, $meta];
}
$one = function (string $sql, array $p = []) use ($pdo) { $s = $pdo->prepare($sql); $s->execute($p); return $s->fetchColumn(); };
$col = function (string $sql, array $p = []) use ($pdo) { $s = $pdo->prepare($sql); $s->execute($p); return $s->fetchAll(PDO::FETCH_COLUMN); };
$okStatus = fn($st) => $st === 200 || $st === null;
$P713 = "custom_code REGEXP '^[0-9]{9}\$'";

// ── Instantánea de la copia ─────────────────────────────────────────────────────────────────────
$snap = [];
foreach ($pdo->query('SELECT * FROM assets ORDER BY id') as $r) {
    $snap[(int)$r['id']] = $r;
}
$hash = fn() => md5(json_encode($pdo->query('SELECT * FROM assets ORDER BY id')->fetchAll()));
$hash0 = $hash();
$nullsBefore = count(array_filter($snap, fn($r) => preg_match('/^[0-9]{9}$/', $r['custom_code']) && $r['characteristics'] === null));
$maxAudit = (int)$one('SELECT COALESCE(MAX(id), 0) FROM audit_logs');
$maxMov = (int)$one('SELECT COALESCE(MAX(id), 0) FROM movements');
$movCount = (int)$one('SELECT COUNT(*) FROM movements');
$assetCount = count($snap);
require_once __DIR__ . '/bootstrap_uploads.php';
$qrDir = test_uploads_dir() . '/qrs';   // donde la app escribe durante las pruebas
$qrBefore = glob("{$qrDir}/*") ?: [];
$tmpCampaign = 0;
$tmpXlsx = sys_get_temp_dir() . '/f9_dup_' . getmypid() . '.xlsx';
$codeOf = fn(int $id) => $snap[$id]['custom_code'];
$idOf = array_flip(array_map(fn($r) => $r['custom_code'], $snap));
$xlsxCodes = null;

try {
    check('precondición: la copia aún no está conciliada (hay valores demo y «None»)', (int)$one("SELECT COUNT(*) FROM assets WHERE {$P713} AND characteristics LIKE '%None%'") > 0);

    // 1 · Simulación: conciliación por código
    [$rc, $j] = tool([]);
    check('1 · Simulación: Excel 713 · INVENT activos 713 · coincidencias 713 · sólo Excel 0 · sólo INVENT 0', $rc === 0 && $j['excel'] === 713
        && $j['invent_activos'] === 713 && $j['coincidencias'] === 713 && $j['solo_excel'] === 0 && $j['solo_invent_activos'] === 0 && $j['detenido'] === [], "rc {$rc}");
    $c = $j['cambios'] ?? [];
    check('1 · Cambios deterministas calculados por el sistema (24 / 124 / 4 / 98 / 579 / 39 / 2 / 2)', $c['nombres_truncados'] === 24 && $c['oficina_demo_retirada'] === 124
        && $c['responsable_demo_retirado'] === 4 && $c['ubicacion_demo_retirada'] === 98 && $c['caracteristicas_none_limpiadas'] === 579
        && $c['condicion_para_baja'] === 39 && $c['condicion_para_reparacion'] === 2 && $c['fecha_baja_restaurada'] === 2
        && $c['oficina_por_codigo'] === 0 && $c['responsable_por_codigo'] === 0 && $c['condicion_otra'] === 0, json_encode($c));
    $expected = $j['campos_a_modificar'];
    check('1 · La simulación no modifica nada', $hash() === $hash0 && (int)$one('SELECT MAX(id) FROM audit_logs') === $maxAudit);
    check('1 · Pendientes informados (ubicación física, oficina, responsable, bajas en AVALON, texto, series duplicadas)',
        ($j['pendientes_por_tipo']['UBICACION_FISICA_PENDIENTE'] ?? 0) === 713 && ($j['pendientes_por_tipo']['OFICINA_PENDIENTE'] ?? 0) === 124
        && ($j['pendientes_por_tipo']['RESPONSABLE_PENDIENTE'] ?? 0) === 4 && ($j['pendientes_por_tipo']['BAJA_EN_AVALON_BIEN_VIGENTE'] ?? 0) === 2
        && ($j['pendientes_por_tipo']['PENDIENTE_VERIFICACION_TEXTO'] ?? 0) === 103 && ($j['pendientes_por_tipo']['SERIE_DUPLICADA'] ?? 0) === 4);
    check('22 · EDO_ACT se informa pero no se usa para modificar', ($j['edo_act']['1'] ?? 0) === 552 && !isset($j['cambios']['edo_act']));

    // 3 · Protección contra duplicados y discrepancias: se detiene sin modificar
    copy("{$root}/PATRIMONIO-INVENTARIO-ACTIVOS-2026.xlsx", $tmpXlsx);
    $z = new ZipArchive();
    $z->open($tmpXlsx);
    $sheet = $z->getFromName('xl/worksheets/sheet1.xml');
    preg_match('#<c r="A5"[^>]*><v>(\d+)</v>#', $sheet, $m5);
    $dupSheet = preg_replace('#(<c r="A6"[^>]*><v>)\d+(</v>)#', '${1}' . $m5[1] . '${2}', $sheet, 1);
    $z->addFromString('xl/worksheets/sheet1.xml', $dupSheet);
    $z->close();
    [$rc, $j] = tool(["--excel={$tmpXlsx}", '--aplicar', '--usuario-id=1', "--confirmar-cambios={$expected}"]);
    check('3 · Excel con un código duplicado → DETENIDO (salida 3) y nada se modifica', $rc === 3 && $j['aplicado'] === false
        && str_contains(implode(' ', $j['detenido']), 'duplicados') && $hash() === $hash0, "rc {$rc}");
    $arch = (int)$one("SELECT id FROM assets WHERE {$P713} ORDER BY id LIMIT 1");
    $pdo->exec("UPDATE assets SET operational_status = 'ARCHIVADO', updated_at = updated_at WHERE id = {$arch}");
    [$rc, $j] = tool(['--aplicar', '--usuario-id=1', "--confirmar-cambios={$expected}"]);
    $pdo->exec("UPDATE assets SET operational_status = 'ACTIVO', updated_at = updated_at WHERE id = {$arch}");
    check('7 · Si no hay 713/713 (un bien no ACTIVO) → DETENIDO y nada se modifica', $rc === 3 && $j['coincidencias'] === 713 && $j['solo_invent_activos'] === 0
        && str_contains(implode(' ', $j['detenido']), 'no están ACTIVOS') && $hash() === $hash0, "rc {$rc}");

    // Confirmaciones obligatorias
    [$rc, , $o] = tool(['--aplicar', '--usuario-id=1', '--confirmar-cambios=1']);
    check('Aplicar con --confirmar-cambios distinto del calculado → abortado sin cambios', $rc === 2 && str_contains($o, "--confirmar-cambios debe ser {$expected}") && $hash() === $hash0, "rc {$rc}");
    [$rc, , $o] = tool(['--aplicar', '--usuario-id=999999', "--confirmar-cambios={$expected}"]);
    check('Aplicar sin un usuario activo responsable → abortado sin cambios', $rc === 2 && $hash() === $hash0, "rc {$rc}");
    [$rc, , $o] = tool(['--target=real', '--confirmar-bd=db_patrimonio']);
    check('La base real exige respaldo y su SHA-256 (_guard)', $rc === 2 && str_contains($o, '--respaldo'), "rc {$rc}");

    // 14 · Rollback
    [$rc, $j] = tool(['--aplicar', '--usuario-id=1', "--confirmar-cambios={$expected}", '--simular-fallo=300']);
    check('14 · Fallo a mitad de la aplicación (300 de 603 bienes) → rollback completo: ningún bien ni auditoría parcial', $rc === 4
        && $j['aplicado'] === false && $hash() === $hash0 && (int)$one('SELECT COALESCE(MAX(id), 0) FROM audit_logs') === $maxAudit, "rc {$rc}");

    // Aplicación
    [$rc, $j] = tool(['--aplicar', '--usuario-id=1', "--confirmar-cambios={$expected}"]);
    check('Aplicación: 603 bienes, 872 campos, 603 auditorías', $rc === 0 && $j['aplicado'] === true && $j['bienes_a_modificar'] === 603
        && $j['campos_a_modificar'] === 872 && $j['auditorias'] === 603 && $expected === 872, "rc {$rc}");

    // 2 · 3 · Códigos y cantidad de bienes
    $now = [];
    foreach ($pdo->query('SELECT * FROM assets ORDER BY id') as $r) {
        $now[(int)$r['id']] = $r;
    }
    check('2 · Ningún código patrimonial cambió (incluidos los 694 con ceros iniciales)', array_column($now, 'custom_code', 'id') === array_column($snap, 'custom_code', 'id')
        && (int)$one("SELECT COUNT(*) FROM assets WHERE {$P713} AND custom_code LIKE '0%'") === 694 && $one("SELECT custom_code FROM assets WHERE custom_code = '030010114'") === '030010114');
    check('3 · No se crearon ni eliminaron bienes; 0 códigos duplicados', count($now) === $assetCount && (int)$one('SELECT COUNT(DISTINCT custom_code) FROM assets') === $assetCount);

    // 4 · Nombres
    $trunc = array_filter($snap, fn($r) => preg_match('/^[0-9]{9}$/', $r['custom_code']) && mb_strlen($r['type']) === 50);
    $restored = array_filter($trunc, fn($r) => $now[(int)$r['id']]['type'] !== $r['type']);
    check('4 · 24 nombres truncados restaurados con el nombre completo (el anterior es prefijo del nuevo)', count($restored) === 24
        && count(array_filter($restored, fn($r) => str_starts_with($now[(int)$r['id']]['type'], $r['type']) && mb_strlen($now[(int)$r['id']]['type']) > 50)) === 24);
    check('4 · Ningún otro nombre cambió y los caracteres dañados se conservan tal cual (MOTOGUADA¥A)', count(array_filter($snap, fn($r) => $now[(int)$r['id']]['type'] !== $r['type'])) === 24
        && (int)$one("SELECT COUNT(*) FROM assets WHERE type = 'MOTOGUADA¥A STHIL'") === 2);

    // 5 · 6 · 7 · Demos retirados
    $demoOff = $col("SELECT id FROM offices WHERE code IN ('TI-001','CONT-001','RRHH-001','OFI-001')");
    check('5 · Oficina demo retirada: 124 bienes con oficina PENDIENTE (NULL) y ninguno de los 713 con oficina demo', (int)$one("SELECT COUNT(*) FROM assets WHERE {$P713} AND office_id IS NULL") === 124
        && (int)$one("SELECT COUNT(*) FROM assets WHERE {$P713} AND office_id IN (" . implode(',', $demoOff) . ')') === 0);
    check('5 · Las oficinas con código AVALON se conservan (589) y no se crearon ni modificaron oficinas', (int)$one("SELECT COUNT(*) FROM assets WHERE {$P713} AND office_id IS NOT NULL") === 589
        && (int)$one('SELECT COUNT(*) FROM offices') === 28);
    check('6 · Responsable demo retirado: 4 bienes PENDIENTES; 709 con responsable por código', (int)$one("SELECT COUNT(*) FROM assets WHERE {$P713} AND responsible_id IS NULL") === 4
        && (int)$one("SELECT COUNT(*) FROM assets a JOIN responsibles r ON r.id = a.responsible_id WHERE a.{$P713} AND r.dni IN ('11111111','22222222','33333333')") === 0
        && (int)$one('SELECT COUNT(*) FROM responsibles') === 33);
    check('7 · Ubicación demo retirada: 98 PENDIENTES; 615 conservan RIOJA (sede AVALON, no se convirtió en otra ubicación)',
        (int)$one("SELECT COUNT(*) FROM assets WHERE {$P713} AND location_id IS NULL") === 98
        && (int)$one("SELECT COUNT(*) FROM assets a JOIN locations l ON l.id = a.location_id WHERE a.{$P713} AND l.code = 'RIOJA'") === 615
        && (int)$one("SELECT COUNT(*) FROM assets a JOIN locations l ON l.id = a.location_id WHERE a.{$P713} AND l.code IN ('SEDE-CENTRAL','SEDE-ANEXO')") === 0
        && (int)$one('SELECT COUNT(*) FROM locations') === 3);

    // 8 · Características
    $noneLeft = (int)$one("SELECT COUNT(*) FROM assets WHERE {$P713} AND characteristics LIKE '%None%'");
    $nulls = (int)$one("SELECT COUNT(*) FROM assets WHERE {$P713} AND characteristics IS NULL");
    $motor = $one("SELECT characteristics FROM assets WHERE custom_code = '030010130'");
    check('8 · «None» limpiado: 0 restantes; los «None - None» (455) quedan NULL y «MOTOR - None» → «MOTOR»', $noneLeft === 0 && $nulls === 455 + $nullsBefore && $motor === 'MOTOR',
        "None {$noneLeft} · NULL {$nulls} · 030010130=" . json_encode($motor));
    check('8 · Características con contenido real sin «None» no se tocaron (134)', count(array_filter($snap, fn($r) => preg_match('/^[0-9]{9}$/', $r['custom_code'])
        && !str_contains((string)$r['characteristics'], 'None') && $now[(int)$r['id']]['characteristics'] === $r['characteristics'])) === 134);

    // 9 · 10 · Condiciones
    check('9 · Condición PARA BAJA conservada (39) y sigue ACTIVO (no es DADO DE BAJA)', (int)$one("SELECT COUNT(*) FROM assets WHERE asset_status = 'Para Baja' AND operational_status = 'ACTIVO'") === 39
        && (int)$one("SELECT COUNT(*) FROM assets WHERE {$P713} AND operational_status <> 'ACTIVO'") === 0);
    check('10 · Condición PARA REPARACIÓN conservada (2); Bueno 503 / Regular 98 / Malo 71', (int)$one("SELECT COUNT(*) FROM assets WHERE asset_status = 'Para Reparación'") === 2
        && (int)$one("SELECT COUNT(*) FROM assets WHERE {$P713} AND asset_status = 'Bueno'") === 503 && (int)$one("SELECT COUNT(*) FROM assets WHERE {$P713} AND asset_status = 'Regular'") === 98
        && (int)$one("SELECT COUNT(*) FROM assets WHERE {$P713} AND asset_status = 'Malo'") === 71);

    // 11 · 12 · Fechas
    check('11 · Fechas de ingreso conservadas (ninguna cambió; 259 siguen en 2006-01-04)', count(array_filter($snap, fn($r) => $now[(int)$r['id']]['entry_date'] !== $r['entry_date'])) === 0
        && (int)$one("SELECT COUNT(*) FROM assets WHERE {$P713} AND entry_date = '2006-01-04'") === 259);
    $b = $pdo->query("SELECT custom_code, discharge_date, discharge_reason, operational_status, discharged_at, deleted_at FROM assets WHERE custom_code IN ('030010114','060050079')")->fetchAll();
    check('12 · Los 2 bienes con fecha de baja en AVALON: fecha 2016-01-04 restaurada, siguen ACTIVOS (pendiente), sin baja ni usuario inventados',
        count($b) === 2 && count(array_filter($b, fn($r) => $r['discharge_date'] === '2016-01-04' && $r['discharge_reason'] === 'OB' && $r['operational_status'] === 'ACTIVO'
            && $r['discharged_at'] === null && $r['deleted_at'] === null)) === 2);

    // Ningún otro campo cambió
    $allowed = ['type', 'office_id', 'responsible_id', 'location_id', 'asset_status', 'characteristics', 'discharge_date', 'updated_at'];
    $other = [];
    foreach ($snap as $id => $r) {
        foreach (array_diff_key($r, array_flip($allowed)) as $k => $v) {
            if ($now[$id][$k] !== $v) {
                $other[] = "{$r['custom_code']}.{$k}";
            }
        }
    }
    check('Ninguna modificación no autorizada (código, marca, modelo, serie, foto, QR, datos AVALON, registrador…)', $other === [], implode(', ', array_slice($other, 0, 5)));
    check('Bienes no conciliados (bajas demo) intactos', $now == array_replace($now, array_filter($snap, fn($r) => !preg_match('/^[0-9]{9}$/', $r['custom_code']))));

    // 13 · Auditoría
    $aud = $pdo->query("SELECT * FROM audit_logs WHERE id > {$maxAudit} AND action = 'CONCILIACION_AVALON_FASE9'")->fetchAll();
    $d = json_decode($aud[0]['details'] ?? '{}', true);
    $fields = array_sum(array_map(fn($a) => count(json_decode($a['details'], true)['cambios'] ?? []), $aud));
    check('13 · Auditoría: 603 registros (uno por bien) con usuario, fecha, bien, código, campo, anterior, nuevo y motivo', count($aud) === 603 && $fields === 872
        && (int)$aud[0]['user_id'] === 1 && $aud[0]['created_at'] && $aud[0]['affected_table'] === 'assets' && ($d['motivo'] ?? '') === 'CONCILIACION_AVALON_FASE9'
        && isset($d['custom_code'], $d['cambios'][0]['campo'], $d['fuente']['sha256']) && array_key_exists('anterior', $d['cambios'][0]) && array_key_exists('nuevo', $d['cambios'][0]));
    check('13 · La auditoría no contiene contraseñas ni hashes', count(array_filter($aud, fn($a) => preg_match('/password|\$2y\$/i', $a['details']))) === 0);
    $truncAudit = array_values(array_filter($aud, fn($a) => str_contains($a['details'], 'NOMBRE_TRUNCADO_A_50')));
    $td = json_decode($truncAudit[0]['details'] ?? '{}', true)['cambios'][0] ?? [];
    check('13 · El registro de un nombre restaurado guarda el valor anterior (50) y el nuevo completo', mb_strlen((string)($td['anterior'] ?? '')) === 50 && mb_strlen((string)($td['nuevo'] ?? '')) > 50);

    // Idempotencia
    [$rc, $j] = tool([]);
    check('Validación posterior: nueva comparación 713/713 sin cambios pendientes de aplicar (idempotente)', $rc === 0 && $j['coincidencias'] === 713 && $j['campos_a_modificar'] === 0
        && ($j['pendientes_por_tipo']['OFICINA_PENDIENTE'] ?? 0) === 124, "rc {$rc}");

    // 16 · Movimientos
    check('16 · No se fabricaron movimientos (ni 713 «Alta»)', (int)$one('SELECT COUNT(*) FROM movements') === $movCount);
    $pendingOffice = (int)$one("SELECT id FROM assets WHERE {$P713} AND office_id IS NULL ORDER BY id LIMIT 1");
    $pendingLoc = (int)$one("SELECT id FROM assets WHERE {$P713} AND location_id IS NULL ORDER BY id LIMIT 1");
    [$st, $j] = req('GET', "/api/bienes/historial/{$pendingOffice}");
    [$st2, $j2] = req('POST', '/api/reports/movimientos', ['length' => 1]);
    check('16 · Historial y reporte de movimientos siguen funcionando', $st === 200 && ($j['success'] ?? null) === true && $st2 === 200 && ($j2['data']['recordsTotal'] ?? -1) === $movCount);

    // 17 · Reportes
    $rep = fn(array $f) => req('POST', '/api/reports/buscar', $f + ['length' => 5])[1]['data'] ?? [];
    $r = $rep([]);
    check('17 · Reporte de bienes: totales de pendientes y nuevas condiciones = SQL', ($r['totals']['sin_oficina'] ?? -1) === 124 && ($r['totals']['sin_ubicacion'] ?? -1) === 98
        && ($r['totals']['sin_responsable'] ?? -1) === 4 && ($r['totals']['by_condition']['Para Baja'] ?? -1) === 39 && ($r['totals']['by_condition']['Para Reparación'] ?? -1) === 2
        && array_sum($r['totals']['by_condition']) === $r['totals']['total']);
    check('17 · Filtros PENDIENTE (oficina 124, ubicación 98, responsable 4) y condición Para Baja (39)', ($rep(['office_id' => 'SIN'])['recordsFiltered'] ?? -1) === 124
        && ($rep(['location_id' => 'SIN'])['recordsFiltered'] ?? -1) === 98 && ($rep(['responsible_id' => 'SIN'])['recordsFiltered'] ?? -1) === 4
        && ($rep(['asset_status' => 'Para Baja'])['recordsFiltered'] ?? -1) === 39);
    [$st, , $raw] = req('GET', '/reports/csv/bienes?office_id=SIN');
    [$st2, , $pdf] = req('GET', '/reports/pdf/bienes?asset_status=Para+Baja');
    check('17 · CSV (125 líneas) y PDF de bienes con pendientes / Para Baja', $okStatus($st) && substr_count($raw, "\n") === 125 && $okStatus($st2) && strncmp($pdf, '%PDF', 4) === 0);
    [$st, $j] = req('GET', '/api/dashboard/padron');
    check('17 · Dashboard: condición con las 7 condiciones (Fase 15: + Nuevo) y suma = padrón operativo', $st === 200 && array_keys($j['data']['by_condition'] ?? []) === ['Nuevo', 'Bueno', 'Regular', 'Malo', 'Chatarra', 'Para Reparación', 'Para Baja']
        && array_sum($j['data']['by_condition']) === $j['data']['cards']['operational']);
    [$st, , $raw] = req('POST', '/api/bienes/datatable', ['draw' => 1, 'search' => ['value' => $codeOf($pendingOffice)]]);
    check('Listado de bienes: oficina pendiente se muestra como PENDIENTE', $st === 200 && str_contains($raw, 'PENDIENTE'));

    // Detalle, PDF y QR de un bien con oficina y ubicación pendientes
    [$st, $j] = req('GET', "/api/bienes/detalle/{$pendingLoc}");
    [$st2, , $pdf, $meta] = req('GET', "/bienes/ficha/{$pendingLoc}");
    [$st3, , $html] = req('GET', "/bienes/etiqueta/{$pendingLoc}");
    check('Detalle, ficha PDF y etiqueta con QR de un bien con ubicación PENDIENTE', $st === 200 && array_key_exists('location_id', $j['data'] ?? []) && $j['data']['location_id'] === null
        && $okStatus($st2) && strncmp($pdf, '%PDF', 4) === 0 && empty($meta['fatal']) && $okStatus($st3) && str_contains($html, $codeOf($pendingLoc)),
        "detalle {$st} loc=" . json_encode($j['data']['location_id'] ?? 'falta') . " · pdf {$st2} " . substr($pdf, 0, 4) . ' ' . ($meta['fatal'] ?? '') . " · etiqueta {$st3}");

    // 15 · Inventario
    $pdo->exec("INSERT INTO inventory_campaigns (year, title, status, start_date) VALUES (2087, 'PRUEBA F9', 'OPEN', '2087-01-01')");
    $tmpCampaign = (int)$pdo->lastInsertId();
    [$st, $j] = req('GET', '/api/inventario/buscar-bien?' . http_build_query(['query' => $codeOf($pendingOffice), 'campaign_id' => $tmpCampaign]));
    check('15 · Inventario: escanear por código un bien con oficina PENDIENTE', ($j['data']['asset']['id'] ?? 0) === $pendingOffice, "status {$st}");
    $off = (int)$one('SELECT id FROM offices WHERE code = ?', ['0085']);
    [$st, $j] = req('POST', '/api/inventario/verificar', ['campaign_id' => $tmpCampaign, 'asset_id' => $pendingOffice, 'found' => '1', 'asset_status' => 'Para Reparación', 'office_id' => $off]);
    check('15 · Inventario: verificar ese bien (condición Para Reparación, oficina constatada) funciona y registra el movimiento de inventario', ($j['success'] ?? null) === true
        && $one('SELECT asset_status FROM inventory_verifications WHERE campaign_id = ? AND asset_id = ?', [$tmpCampaign, $pendingOffice]) === 'Para Reparación'
        && (int)$one('SELECT COUNT(*) FROM movements WHERE asset_id = ? AND source = ?', [$pendingOffice, 'INVENTARIO']) === 1, "status {$st}");
    [$st, $j] = req('POST', '/api/reports/inventario', ['campaign_id' => $tmpCampaign, 'length' => 1]);
    check('15 · Padrón de la campaña = 713 operativos (incluye los pendientes)', ($j['data']['totals']['campaign_stats']['total_assets'] ?? -1) === (int)$one("SELECT COUNT(*) FROM assets WHERE operational_status IN ('ACTIVO','ARCHIVADO')")
        && ($j['data']['totals']['campaign_stats']['status_para_reparacion'] ?? -1) === 1);

    // Edición de un bien con asignaciones pendientes
    $e = $now[$pendingLoc];
    $form = ['custom_code' => $e['custom_code'], 'type' => $e['type'], 'entry_date' => $e['entry_date'], 'asset_status' => $e['asset_status'], 'model' => 'MODELO F9'];
    $movs0 = (int)$one('SELECT COUNT(*) FROM movements WHERE asset_id = ?', [$pendingLoc]);
    [$st] = req('POST', "/api/bienes/actualizar/{$pendingLoc}", $form);
    check('Edición: un bien con ubicación PENDIENTE puede editarse dejándola pendiente (sin movimientos falsos)', $st === 200
        && $one('SELECT location_id FROM assets WHERE id = ?', [$pendingLoc]) === null && $one('SELECT model FROM assets WHERE id = ?', [$pendingLoc]) === 'MODELO F9'
        && (int)$one('SELECT COUNT(*) FROM movements WHERE asset_id = ?', [$pendingLoc]) === $movs0, "status {$st}");
    $rioja = (int)$one("SELECT id FROM locations WHERE code = 'RIOJA'");
    [$st] = req('POST', "/api/bienes/actualizar/{$pendingLoc}", ['location_id' => $rioja] + $form);
    check('Edición: asignar la ubicación pendiente → se guarda con su movimiento Cambio Ubicacion', $st === 200 && (int)$one('SELECT location_id FROM assets WHERE id = ?', [$pendingLoc]) === $rioja
        && (int)$one("SELECT COUNT(*) FROM movements WHERE asset_id = ? AND movement_type = 'Cambio Ubicacion'", [$pendingLoc]) === 1, "status {$st}");
    [$st] = req('POST', "/api/bienes/actualizar/{$pendingLoc}", ['location_id' => ''] + $form);
    check('Edición: una ubicación ya asignada no se puede quitar (422)', $st === 422 && (int)$one('SELECT location_id FROM assets WHERE id = ?', [$pendingLoc]) === $rioja, "status {$st}");
    [$st] = req('POST', '/api/bienes/guardar', ['custom_code' => 'ZZF9X', 'type' => 'X', 'category_id' => 1, 'entry_date' => '2026-10-01', 'asset_status' => 'Bueno', 'office_id' => $off, 'responsible_id' => 1]);
    check('Alta: oficina, ubicación y responsable siguen obligatorios (sin ubicación → 422)', $st === 422 && (int)$one("SELECT COUNT(*) FROM assets WHERE custom_code = 'ZZF9X'") === 0, "status {$st}");

    // Baja de un bien conciliado
    $bajaId = (int)$one("SELECT id FROM assets WHERE {$P713} AND asset_status = 'Para Baja' AND responsible_id IS NOT NULL ORDER BY id LIMIT 1");
    [$st, $j] = req('POST', "/bienes/eliminar/{$bajaId}", ['discharge_date' => $one('SELECT CURDATE()'), 'discharge_reason' => 'OB']);
    check('Baja de un bien conciliado con condición Para Baja → DADO_DE_BAJA (la condición se conserva)', ($j['success'] ?? null) === true
        && $one('SELECT operational_status FROM assets WHERE id = ?', [$bajaId]) === 'DADO_DE_BAJA' && $one('SELECT asset_status FROM assets WHERE id = ?', [$bajaId]) === 'Para Baja', "status {$st}");
} finally {
    if (is_file($tmpXlsx)) {
        @unlink($tmpXlsx);
    }
    // Orden: primero los movimientos (referencian la campaña), luego verificaciones y campaña. Cada paso es
    // independiente: un error no impide restaurar los bienes.
    $steps = ["DELETE FROM movements WHERE id > {$maxMov}", "DELETE FROM audit_logs WHERE id > {$maxAudit}", "DELETE FROM assets WHERE custom_code = 'ZZF9X'"];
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
    // Restaurar la copia: cada bien exactamente como estaba (incluido updated_at)
    $cols = array_keys(reset($snap));
    $up = $pdo->prepare('UPDATE assets SET ' . implode(', ', array_map(fn($c) => "`{$c}` = :{$c}", $cols)) . ' WHERE id = :id_ref');
    foreach ($snap as $id => $r) {
        $up->execute($r + ['id_ref' => $id]);
    }
    // Archivos QR generados por esta prueba que ninguna base referencia
    foreach (array_diff(glob("{$qrDir}/*") ?: [], $qrBefore) as $f) {
        $name = basename($f);
        $ref = (int)$one('SELECT COUNT(*) FROM assets WHERE qr_code LIKE ?', ["%{$name}"]) + (int)$one('SELECT COUNT(*) FROM db_patrimonio.assets WHERE qr_code LIKE ?', ["%{$name}"]);
        if ($ref === 0) {
            @unlink($f);
        }
    }
}
check('final: copia restaurada (bienes idénticos, sin auditoría, movimientos ni campañas de prueba)', $hash() === $hash0
    && (int)$one('SELECT COALESCE(MAX(id), 0) FROM audit_logs') === $maxAudit && (int)$one('SELECT COUNT(*) FROM movements') === $movCount
    && (int)$one('SELECT COUNT(*) FROM inventory_campaigns WHERE year = 2087') === 0);

echo $fails ? "\n{$fails} FALLA(S)\n" : "\nTodas las pruebas de la Fase 9 OK\n";
exit($fails ? 1 : 0);
