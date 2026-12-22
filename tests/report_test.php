<?php
/**
 * Fase 6 · Reportes y consultas patrimoniales: filtros en servidor (cada resultado se compara con un conteo SQL
 * independiente), combinación, fechas, paginación, totales, CSV, PDF, consistencia pantalla/CSV/PDF, campañas sin
 * mezclar, movimientos, bajas (≠ Chatarra), permisos, visibilidad, inyección SQL, XSS y parámetros inválidos.
 * Fase 8: padrón operativo (ACTIVO + ARCHIVADO) en lugar de deleted_at; sin filtros, columnas ni totales administrativos
 * (grupo, subgrupo, cuenta, costos); visibilidad institucional; CSV con las columnas operativas de CsvExport::ASSET_HEADER.
 * Contra db_patrimonio_test (vía smoke_runner). PHP CLI:
 *   C:\xampp\php\php.exe tests/report_test.php
 * Cambios temporales en la copia (se revierten al final): marca del bien 10, condición del bien 11, campaña 2093 con
 * una verificación y un rol temporal.
 */
$root = dirname(__DIR__);
require_once "{$root}/database/tools/_guard.php";
[$pdo] = guard_connect([__FILE__]);   // sólo db_patrimonio_test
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
    return [$meta['status'] ?? null, json_decode($raw, true), $raw, $meta];
}
/** Consulta en pantalla (POST) de un reporte */
$rep = fn(string $type, array $f = [], string $user = '1') => req('POST', $type === 'bienes' ? '/api/reports/buscar' : "/api/reports/{$type}", $f + ['length' => 200], $user);
$one = function (string $sql, array $p = []) use ($pdo) { $s = $pdo->prepare($sql); $s->execute($p); return $s->fetchColumn(); };
$col = function (string $sql, array $p = []) use ($pdo) { $s = $pdo->prepare($sql); $s->execute($p); return $s->fetchAll(PDO::FETCH_COLUMN); };
/** CSV → filas (sin BOM) */
$csv = function (string $raw): array {
    $fh = fopen('php://memory', 'w+');
    fwrite($fh, substr($raw, 3));
    rewind($fh);
    $rows = [];
    while (($r = fgetcsv($fh, 0, ';')) !== false) {
        $rows[] = $r;
    }
    return $rows;
};
/** Texto de un PDF de FPDF (streams gzcompress) y número de páginas */
$pdfText = function (string $pdf): array {
    preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $pdf, $m);
    $pages = 0;
    $txt = '';
    foreach ($m[1] as $s) {
        $t = @gzuncompress($s);
        if ($t === false || strpos($t, ' Tj') === false) {
            continue;
        }
        $pages++;
        preg_match_all('/\((.*?)\) Tj/s', $t, $tx);
        $txt .= implode("\n", array_map(fn($x) => mb_convert_encoding(stripcslashes($x), 'UTF-8', 'Windows-1252'), $tx[1])) . "\n";
    }
    return [$pages, $txt];
};
$okStatus = fn($st) => $st === 200 || $st === null;   // PDF/CSV no fijan código: en CLI http_response_code() es false

// ── Datos de referencia de la copia ──────────────────────────────────────────────────────────────
// Fase 8: padrón operativo = ACTIVO + ARCHIVADO (antes, deleted_at IS NULL)
$OPER = "operational_status IN ('ACTIVO', 'ARCHIVADO')";
$active = (int)$one("SELECT COUNT(*) FROM assets WHERE {$OPER}");
$office = (int)$one("SELECT office_id FROM assets WHERE {$OPER} GROUP BY office_id ORDER BY COUNT(*) DESC LIMIT 1");
$smallOffice = (int)$one("SELECT office_id FROM assets WHERE {$OPER} GROUP BY office_id HAVING COUNT(*) BETWEEN 2 AND 40 ORDER BY COUNT(*) DESC LIMIT 1");
$resp = (int)$one("SELECT responsible_id FROM assets WHERE {$OPER} GROUP BY responsible_id ORDER BY COUNT(*) DESC LIMIT 1");
$loc = (int)$one("SELECT location_id FROM assets WHERE {$OPER} GROUP BY location_id ORDER BY COUNT(*) DESC LIMIT 1");
$cnt = fn(string $where, array $p = []) => (int)$one("SELECT COUNT(*) FROM assets a WHERE a.{$OPER} AND {$where}", $p);
$ref10 = $pdo->query('SELECT * FROM assets WHERE id = 10')->fetch(PDO::FETCH_ASSOC);
$ref11 = $pdo->query('SELECT * FROM assets WHERE id = 11')->fetch(PDO::FETCH_ASSOC);
$u2Role = (int)$one('SELECT role_id FROM users WHERE id = 2');
$tmpRole = 0;
$camp93 = 0;

try {
    // 1 · General sin filtros
    [$st, $j] = $rep('bienes');
    $d = $j['data'] ?? [];
    check('1 · General sin filtros → todos los bienes vigentes, paginado', ($j['success'] ?? null) === true && $d['recordsFiltered'] === $active
        && $d['recordsTotal'] === $active && count($d['rows']) === min(200, $active), "status {$st}");
    check('22 · Totales = conjunto filtrado (cantidad, estado operativo, foto y QR iguales a SQL)', ($d['totals']['total'] ?? -1) === $active
        && array_sum($d['totals']['by_condition'] ?? []) === $active && array_sum($d['totals']['by_operational'] ?? []) === $active
        && ($d['totals']['con_qr'] ?? -1) === (int)$one("SELECT COUNT(*) FROM assets WHERE {$OPER} AND NULLIF(qr_code, '') IS NOT NULL")
        && ($d['totals']['con_foto'] ?? -1) === (int)$one("SELECT COUNT(*) FROM assets WHERE {$OPER} AND NULLIF(main_photo, '') IS NOT NULL"));
    check('Fase 8 · Totales sin importes ni depreciación', !array_intersect_key($d['totals'] ?? [], array_flip(['historical_cost', 'net_value', 'depreciation', 'sin_costo'])));
    check('Fase 8 · Filas sin columnas administrativas', $d['rows'] && !array_intersect_key($d['rows'][0], array_flip(['group_name', 'subgroup_name', 'historical_cost', 'net_value', 'asset_account', 'funding_name'])));

    // 2-8 · Filtros individuales (cada uno contra SQL)
    $single = [
        '2 · Oficina' => [['office_id' => $office], 'a.office_id = ?', [$office]],
        '3 · Responsable' => [['responsible_id' => $resp], 'a.responsible_id = ?', [$resp]],
        '4 · Ubicación' => [['location_id' => $loc], 'a.location_id = ?', [$loc]],
        '5 · Categoría: SIN CATEGORÍA' => [['category_id' => 'SIN'], 'a.category_id IS NULL', []],
        '6 · Con QR' => [['qr' => 'CON'], "NULLIF(a.qr_code, '') IS NOT NULL", []],
        '7 · Sin foto' => [['photo' => 'SIN'], "NULLIF(a.main_photo, '') IS NULL", []],
        '8 · Condición física' => [['asset_status' => 'Malo'], "a.asset_status = 'Malo'", []],
        '9 · Rango de fecha de ingreso' => [['date_from' => '2015-01-01', 'date_to' => '2020-12-31'], "a.entry_date BETWEEN '2015-01-01' AND '2020-12-31'", []],
        '9 · Sólo fecha "desde"' => [['date_from' => '2020-01-01'], "a.entry_date >= '2020-01-01'", []],
        '9 · Sólo fecha "hasta"' => [['date_to' => '2010-12-31'], "a.entry_date <= '2010-12-31'", []],
        'Marca (contiene)' => [['brand' => 'HP'], "a.brand LIKE '%HP%'", []],
    ];
    foreach ($single as $label => [$f, $where, $p]) {
        [$st, $j] = $rep('bienes', $f);
        $expected = $cnt($where, $p);
        check("{$label} → {$expected} bienes (igual a SQL)", ($j['data']['recordsFiltered'] ?? -1) === $expected && $expected > 0
            && ($j['data']['totals']['total'] ?? -1) === $expected, "pantalla " . ($j['data']['recordsFiltered'] ?? '?') . " / status {$st}");
    }
    [$st, $j] = $rep('bienes', ['office_id' => $office]);
    $offName = (string)$one('SELECT name FROM offices WHERE id = ?', [$office]);
    check('2 · Oficina: todas las filas devueltas son de esa oficina', count(array_filter($j['data']['rows'], fn($r) => $r['office_name'] !== $offName)) === 0);

    // 10 · Combinados
    $year = (string)$one("SELECT YEAR(entry_date) FROM assets WHERE {$OPER} AND office_id = ? AND asset_status = 'Bueno' GROUP BY 1 ORDER BY COUNT(*) DESC LIMIT 1", [$office]);
    [$st, $j] = $rep('bienes', ['office_id' => $office, 'asset_status' => 'Bueno', 'year' => $year]);
    $exp = $cnt("a.office_id = ? AND a.asset_status = 'Bueno' AND YEAR(a.entry_date) = ?", [$office, $year]);
    $rows = $j['data']['rows'] ?? [];
    check("10 · Oficina + condición + año {$year} → {$exp} (igual a SQL) y ninguna fila fuera del filtro", ($j['data']['recordsFiltered'] ?? -1) === $exp
        && count(array_filter($rows, fn($r) => $r['office_name'] !== $offName || $r['asset_status'] !== 'Bueno' || substr($r['entry_date'], 0, 4) !== $year)) === 0);
    [$st, $j] = $rep('bienes', ['office_id' => $office, 'responsible_id' => $resp, 'asset_status' => 'Bueno', 'group_by' => 'location']);
    $exp = $cnt("a.office_id = ? AND a.responsible_id = ? AND a.asset_status = 'Bueno'", [$office, $resp]);
    check('10 · Oficina + responsable + condición, con totales por ubicación que suman el total filtrado', ($j['data']['recordsFiltered'] ?? -1) === $exp
        && array_sum(array_column($j['data']['totals']['groups'] ?? [], 'total')) === $exp);
    check('24 · Año de ingreso: sólo bienes de ese año (sin mezclar años)', count(array_filter($rep('bienes', ['year' => $year])[1]['data']['rows'] ?? [], fn($r) => substr($r['entry_date'], 0, 4) !== $year)) === 0);

    // 11-12 · Sin resultados / id inexistente
    [$st, $j] = $rep('bienes', ['custom_code' => 'ZZNOEXISTE']);
    check('11 · Sin resultados → 0 filas y totales en 0', ($j['data']['recordsFiltered'] ?? -1) === 0 && ($j['data']['rows'] ?? [1]) === [] && ($j['data']['totals']['total'] ?? -1) === 0);
    [$st, $j] = $rep('bienes', ['office_id' => 999999]);
    check('12 · Oficina inexistente → 422 con mensaje', $st === 422 && strpos($j['message'] ?? '', 'no existe') !== false, "status {$st}");
    [$st] = $rep('inventario', ['campaign_id' => 999999]);
    check('12 · Campaña inexistente → 422', $st === 422, "status {$st}");
    [$st] = $rep('inventario', []);
    check('12 · Inventario sin campaña → 422 (nunca se mezclan campañas)', $st === 422, "status {$st}");
    [$st] = req('GET', '/reports/csv/inexistente');
    check('12 · Tipo de reporte inexistente → 404', $st === 404, "status {$st}");

    // 21 · Paginación
    [, $p1] = $rep('bienes', ['start' => 0, 'length' => 10, 'order_by' => 'custom_code', 'order_dir' => 'asc']);
    [, $p2] = $rep('bienes', ['start' => 10, 'length' => 10, 'order_by' => 'custom_code', 'order_dir' => 'asc']);
    $c1 = array_column($p1['data']['rows'] ?? [], 'custom_code');
    $c2 = array_column($p2['data']['rows'] ?? [], 'custom_code');
    $sorted = $col("SELECT custom_code FROM assets WHERE {$OPER} ORDER BY custom_code, id LIMIT 20");
    check('21 · Paginación: páginas de 10, sin repetirse, en el orden pedido', count($c1) === 10 && count($c2) === 10 && array_merge($c1, $c2) === $sorted);
    [, $j] = $rep('bienes', ['length' => -5]);
    check('27 · length inválido → página por defecto (25), sin error', count($j['data']['rows'] ?? []) === 25);

    // 25 · Inyección SQL / 29 · ORDER BY manipulado
    [$st, $j] = $rep('bienes', ['search_text' => "' OR 1=1 -- "]);
    check("25 · search_text con ' OR 1=1 → 0 resultados (parámetro, no SQL)", $st === 200 && ($j['data']['recordsFiltered'] ?? -1) === 0, "status {$st}");
    [$st] = $rep('bienes', ['office_id' => '1 OR 1=1']);
    check('25 · office_id "1 OR 1=1" → 422', $st === 422, "status {$st}");
    [$st, $j] = $rep('bienes', ['order_by' => 'custom_code; DROP TABLE assets', 'order_dir' => 'desc; DELETE FROM assets']);
    check('29 · ORDER BY manipulado → se ignora (lista blanca), sin error y la tabla sigue intacta', $st === 200 && ($j['data']['recordsFiltered'] ?? -1) === $active
        && (int)$one("SELECT COUNT(*) FROM assets WHERE {$OPER}") === $active, "status {$st}");
    [$st, $j] = $rep('movimientos', ['order_by' => '(SELECT SLEEP(5))']);
    check('29 · ORDER BY con subconsulta → ignorado', $st === 200, "status {$st}");

    // 26 · XSS
    $xss = '<script>alert(1)</script>';
    [$st, $j, $raw] = $rep('bienes', ['search_text' => $xss]);
    check('26 · XSS en filtro → JSON (sin HTML ejecutable); el texto sólo vuelve como dato', $st === 200 && json_decode($raw) !== null && ($j['data']['totals']['applied']['Texto'] ?? '') === $xss);
    [$st, , $raw] = req('GET', '/reports/pdf/bienes?office_id=' . urlencode($xss));
    check('26 · XSS en filtro de PDF → 422 sin reflejar el script', $st === 422 && stripos($raw, '<script>alert') === false, "status {$st}");
    check('26 · La vista escapa filas y filtros activos con esc()', substr_count((string)file_get_contents("{$root}/app/Views/reports/index.php"), 'e(') > 40);

    // 27-28 · Parámetros y fechas inválidos
    $badF = [
        'estado operativo inválido' => ['operational_status' => 'xx'], 'condición inválida' => ['asset_status' => 'Excelente'],
        'agrupación inválida' => ['group_by' => 'password'], 'agrupación administrativa retirada (grupo)' => ['group_by' => 'group'],
        'año inválido' => ['year' => '20x6'], 'foto inválida' => ['photo' => 'TAL VEZ'], 'categoría inexistente' => ['category_id' => 999999],
        'categoría no numérica' => ['category_id' => '1 OR 1=1'],
        'fecha imposible' => ['date_from' => '2026-02-30'], 'fecha con otro formato' => ['date_to' => '31/12/2026'],
        '"desde" posterior a "hasta"' => ['date_from' => '2020-01-01', 'date_to' => '2019-01-01'], '"desde" futura' => ['date_from' => '2099-01-01'],
    ];
    foreach ($badF as $label => $f) {
        [$st] = $rep('bienes', $f);
        check("27/28 · {$label} → 422", $st === 422, "status {$st}");
    }
    [$st] = $rep('movimientos', ['movement_type' => 'Robo']);
    check('27 · tipo de movimiento inexistente → 422', $st === 422, "status {$st}");
    [$st] = $rep('inventario', ['campaign_id' => 1, 'result' => 'ANULADO']);
    check('27 · resultado de inventario inventado → 422', $st === 422, "status {$st}");

    // 14-16 · CSV
    $pdo->prepare('UPDATE assets SET brand = :b WHERE id = 10')->execute(['b' => '=HYPERLINK("http://x")']);
    [$st, , $raw] = req('GET', '/reports/csv/bienes');
    $rows = $csv($raw);
    $H = array_flip($rows[0] ?? []);
    check('14 · CSV de bienes: BOM, 22 columnas operativas (las del CSV de Bienes), una fila por bien', $okStatus($st) && strncmp($raw, "\xEF\xBB\xBF", 3) === 0
        && count($rows[0]) === 22 && $rows[0][0] === 'Código Patrimonial' && $rows[0][1] === 'Nombre del Bien' && isset($H['Estado Operativo']) && count($rows) - 1 === $active, count($rows) - 1 . ' filas');
    check('Fase 8 · CSV sin columnas administrativas', !array_intersect($rows[0], ['Grupo', 'Subgrupo', 'Costo Histórico', 'Valor Neto', 'Cuenta Activo', 'Fuente de Financiamiento', 'Clase SUNASS']));
    $r10 = array_values(array_filter($rows, fn($r) => $r[0] === $ref10['custom_code']))[0] ?? [];
    check('16 · CSV neutraliza fórmulas (apóstrofo) y conserva el código con ceros iniciales', ($r10[$H['Marca']] ?? '') === "'=HYPERLINK(\"http://x\")" && $r10[0] === $ref10['custom_code'] && $r10[0][0] === '0');
    // 2026-11-11 · Excel (.xlsx) con formato: mismas filas que el CSV, fórmulas nunca ejecutables, códigos como texto
    [$st, , $raw, $meta] = req('GET', '/reports/excel/bienes');
    $tmpX = tempnam(sys_get_temp_dir(), 'rt');
    file_put_contents($tmpX, $raw);
    $zx = new ZipArchive();
    $okZip = $zx->open($tmpX) === true;
    $sheet = $okZip ? (string)$zx->getFromName('xl/worksheets/sheet1.xml') : '';
    $parts = $okZip ? [$zx->getFromName('xl/workbook.xml'), $zx->getFromName('xl/styles.xml'), $zx->getFromName('xl/worksheets/sheet2.xml'), $sheet] : [];
    $wellFormed = $okZip && count(array_filter($parts, fn($p) => is_string($p) && @simplexml_load_string($p) !== false)) === 4;
    if ($okZip) { $zx->close(); }
    @unlink($tmpX);
    preg_match_all('#<row r="(\d+)"#', $sheet, $mRows);
    preg_match('#<row r="(\d+)"[^>]*>(?:(?!</row>).)*Código Patrimonial#s', $sheet, $mHead);
    $headRow = (int)($mHead[1] ?? 0);
    $dataRows = count(array_filter($mRows[1], fn($r) => (int)$r > $headRow)) - 1;   // menos «Total de registros»
    check('Excel de bienes: .xlsx válido (2 hojas bien formadas), mismas 22 columnas y una fila por bien',
        $okStatus($st) && strncmp($raw, 'PK', 2) === 0 && $wellFormed && $headRow > 0 && $dataRows === $active
        && substr_count($sheet, 'Total de registros: ' . $active) === 1, "{$dataRows} filas de {$active}; encabezado en fila {$headRow}");
    check('Excel: una «fórmula» guardada es TEXTO (sin <f>) y el código con ceros iniciales se conserva',
        strpos($sheet, '<f>') === false && strpos($sheet, '=HYPERLINK(&quot;http://x&quot;)') !== false
        && strpos($sheet, '<t xml:space="preserve">' . $ref10['custom_code'] . '</t>') !== false);
    check('Excel: autofiltro, encabezado inmovilizado y fechas como fechas de Excel',
        strpos($sheet, '<autoFilter ref="A' . $headRow . ':V') !== false && strpos($sheet, 'state="frozen"') !== false && preg_match('#<c r="N\d+" s="(6|10)"><v>\d+</v>#', $sheet) === 1);
    [$st, , $raw] = req('GET', '/reports/excel/bienes?date_from=2026-02-30');
    check('Excel con filtro inválido → 422 (no exporta "todo")', $st === 422 && strncmp($raw, 'PK', 2) !== 0, "status {$st}");
    $pdo->prepare('UPDATE assets SET brand = :b WHERE id = 10')->execute(['b' => $ref10['brand']]);
    [, , $raw] = req('GET', '/reports/csv/bienes?asset_status=Malo&office_id=' . $office);
    $rows = $csv($raw);
    $exp = $cnt("a.asset_status = 'Malo' AND a.office_id = ?", [$office]);
    check("15 · CSV respeta los filtros (Malo + oficina → {$exp} filas, todas Malo)", count($rows) - 1 === $exp && count(array_filter(array_slice($rows, 1), fn($r) => $r[12] !== 'Malo')) === 0);
    [$st, , $raw] = req('GET', '/reports/csv/bienes?date_from=2026-02-30');
    check('CSV con filtro inválido → 422 (no exporta "todo")', $st === 422 && strpos($raw, 'Código Patrimonial') === false, "status {$st}");

    // 17 · PDF respeta filtros / 30 · consistencia pantalla-CSV-PDF
    $f = ['office_id' => $smallOffice, 'order_by' => 'custom_code', 'order_dir' => 'asc'];
    [, $j] = $rep('bienes', $f);
    $screen = array_column($j['data']['rows'] ?? [], 'custom_code');
    [, , $raw] = req('GET', '/reports/csv/bienes?' . http_build_query($f));
    $csvCodes = array_column(array_slice($csv($raw), 1), 0);
    [$st, , $raw] = req('GET', '/reports/pdf/bienes?' . http_build_query($f));
    [$pages, $txt] = $pdfText($raw);
    $inPdf = array_values(array_filter($col("SELECT custom_code FROM assets WHERE {$OPER} ORDER BY custom_code"), fn($c) => preg_match('/^' . preg_quote($c, '/') . '$/m', $txt)));
    $expCodes = $col("SELECT custom_code FROM assets WHERE {$OPER} AND office_id = ? ORDER BY custom_code, id", [$smallOffice]);
    check('17 · PDF: válido, con título, filtros aplicados, fecha y usuario', $okStatus($st) && strncmp($raw, '%PDF', 4) === 0 && strpos($txt, 'REPORTE GENERAL DE BIENES') !== false
        && strpos($txt, 'Filtros aplicados: Oficina:') !== false && strpos($txt, 'Generado:') !== false && strpos($txt, 'Por: ') !== false);
    check('30 · Consistencia: pantalla, CSV y PDF contienen exactamente los mismos bienes', $screen === $expCodes && $csvCodes === $expCodes && $inPdf === $expCodes,
        count($screen) . '/' . count($csvCodes) . '/' . count($inPdf) . ' de ' . count($expCodes));
    [, , $raw] = req('GET', '/reports/pdf/bienes');
    [$pages, $txt] = $pdfText($raw);
    check('19/PDF · Varias páginas con el encabezado de la tabla repetido en cada una', $pages > 1 && substr_count($txt, "Nombre del bien\nCategoría") === $pages, "{$pages} páginas");
    check('Fase 8 · PDF de bienes sin importes ni columnas administrativas', strpos($txt, 'Costo hist') === false && strpos($txt, 'Valor neto') === false && strpos($txt, "\nGrupo\n") === false && strpos($txt, 'Estado') !== false);

    // 18 · 23 · Inventario por campaña: sin mezclar campañas
    $pdo->exec("INSERT INTO inventory_campaigns (year, title, status, start_date) VALUES (2093, 'PRUEBA F6', 'OPEN', '2093-01-01')");
    $camp93 = (int)$pdo->lastInsertId();
    $pdo->exec("INSERT INTO inventory_verifications (campaign_id, asset_id, found, asset_status, verified_by, observations) VALUES ({$camp93}, 10, 0, 'Malo', 1, 'No ubicado F6')");
    $c1Found = (int)$one('SELECT COUNT(*) FROM inventory_verifications WHERE campaign_id = 1');
    [$st, $j] = $rep('inventario', ['campaign_id' => $camp93]);
    $t = $j['data']['totals'] ?? [];
    check('23 · Inventario 2093: sólo su verificación (1 no encontrado), resto pendientes', ($t['campaign']['year'] ?? 0) === 2093 && ($t['campaign_stats']['verified_count'] ?? -1) === 1
        && ($t['filtered']['no_encontrados'] ?? -1) === 1 && ($t['filtered']['pendientes'] ?? -1) === $active - 1, "status {$st}");
    [, $j] = $rep('inventario', ['campaign_id' => 1]);
    check('23 · Inventario 2026: no incluye la verificación de 2093', ($j['data']['totals']['campaign_stats']['verified_count'] ?? -1) === $c1Found
        && count(array_filter($j['data']['rows'] ?? [], fn($r) => ($r['observations'] ?? '') === 'No ubicado F6')) === 0);
    [, $j] = $rep('inventario', ['campaign_id' => $camp93, 'result' => 'NO_ENCONTRADO']);
    check('9 · Inventario filtrado por resultado: el bien no encontrado, con usuario, fecha y condición', ($j['data']['recordsFiltered'] ?? -1) === 1
        && ($j['data']['rows'][0]['result'] ?? '') === 'No encontrado' && ($j['data']['rows'][0]['verified_status'] ?? '') === 'Malo' && !empty($j['data']['rows'][0]['verified_by_name']));
    [$st, , $raw] = req('GET', "/reports/pdf/inventario?campaign_id={$camp93}&result=NO_ENCONTRADO");
    [, $txt] = $pdfText($raw);
    check('18 · PDF de campaña: campaña, año, estado, fechas y totales de esa campaña; sin datos de otra', $okStatus($st) && strpos($txt, 'CAMPAÑA 2093') !== false
        && strpos($txt, 'PRUEBA F6 (2093)') !== false && strpos($txt, 'Estado: En ejecución') !== false && strpos($txt, 'Inicio: 01/01/2093') !== false
        && strpos($txt, 'No encontrados 1') !== false && strpos($txt, 'No ubicado F6') !== false && strpos($txt, 'Inventario Físico Anual 2026') === false);
    [, , $raw] = req('GET', "/reports/csv/inventario?campaign_id={$camp93}&result=NO_ENCONTRADO");
    $rows = $csv($raw);
    check('CSV de campaña: sólo los registros de la campaña filtrada', count($rows) === 2 && ($rows[1][5] ?? '') === 'No encontrado' && ($rows[1][10] ?? '') === 'No ubicado F6');

    // 19 · Movimientos
    $movTotal = (int)$one('SELECT COUNT(*) FROM movements');
    [$st, $j] = $rep('movimientos');
    check('19 · Movimientos sin filtros = total de movimientos (más reciente primero)', ($j['data']['recordsFiltered'] ?? -1) === $movTotal
        && ($j['data']['totals']['total'] ?? -1) === $movTotal, "status {$st}");
    [, $j] = $rep('movimientos', ['movement_type' => 'Baja']);
    check('19 · Movimientos filtrados por tipo', ($j['data']['recordsFiltered'] ?? -1) === (int)$one("SELECT COUNT(*) FROM movements WHERE movement_type = 'Baja'")
        && count(array_filter($j['data']['rows'] ?? [], fn($r) => $r['movement_type'] !== 'Baja')) === 0);
    [, $j] = $rep('movimientos', ['source' => 'SIN_REGISTRO']);
    check('19 · Movimientos sin origen registrado (anteriores a la Fase 5)', ($j['data']['recordsFiltered'] ?? -1) === (int)$one('SELECT COUNT(*) FROM movements WHERE source IS NULL'));
    $mOffice = (int)$one('SELECT COALESCE(origin_office_id, target_office_id) FROM movements WHERE COALESCE(origin_office_id, target_office_id) IS NOT NULL LIMIT 1');
    [, $j] = $rep('movimientos', ['office_id' => $mOffice, 'date_from' => '2020-01-01']);
    check('19 · Movimientos por oficina (origen o destino) y fecha', ($j['data']['recordsFiltered'] ?? -1) === (int)$one(
        "SELECT COUNT(*) FROM movements WHERE (origin_office_id = ? OR target_office_id = ?) AND movement_date >= '2020-01-01'", [$mOffice, $mOffice]));

    // 20 · Bajas ≠ Chatarra
    $pdo->exec("UPDATE assets SET asset_status = 'Chatarra' WHERE id = 11");
    $bajas = (int)$one("SELECT COUNT(*) FROM assets WHERE operational_status = 'DADO_DE_BAJA'");
    [$st, $j] = $rep('bajas');
    check('20 · Bajas = bienes con estado operativo DADO_DE_BAJA (incluye las bajas históricas con deleted_at)', ($j['data']['recordsFiltered'] ?? -1) === $bajas && $bajas > 0
        && $bajas === (int)$one('SELECT COUNT(*) FROM assets WHERE deleted_at IS NOT NULL OR discharged_at IS NOT NULL')
        && count(array_filter($j['data']['rows'] ?? [], fn($r) => $r['discharged_at'] === null)) === 0, "status {$st}");
    check('Fase 8 · Bajas sin importes', !array_intersect_key($j['data']['totals'] ?? [], array_flip(['historical_cost', 'net_value'])) && $j['data']['rows'] && !array_key_exists('historical_cost', $j['data']['rows'][0]));
    check('20 · Un bien vigente en "Chatarra" NO aparece en Bajas', count(array_filter($j['data']['rows'] ?? [], fn($r) => (int)$r['id'] === 11)) === 0);
    [, $j] = $rep('bienes', ['asset_status' => 'Chatarra']);
    check('20 · …y sí en Bienes con condición "Chatarra" (estado operativo: ACTIVO)', count(array_filter($j['data']['rows'] ?? [], fn($r) => (int)$r['id'] === 11 && $r['operational_status'] === 'ACTIVO')) === 1);
    [, $j] = $rep('bienes', ['operational_status' => 'DADO_DE_BAJA']);
    check('Bienes con estado operativo "dado de baja" = mismas cifras que Bajas (búsqueda general de bajas)', ($j['data']['recordsFiltered'] ?? -1) === $bajas);
    [, $j] = $rep('bienes', ['operational_status' => 'TODOS']);
    check('Fase 8 · Bienes con estado TODOS = todos los registros', ($j['data']['recordsFiltered'] ?? -1) === (int)$one('SELECT COUNT(*) FROM assets'));
    [$st, , $raw] = req('GET', '/reports/pdf/bajas');
    [, $txt] = $pdfText($raw);
    check('20 · PDF de bajas aclara que baja ≠ Chatarra', $okStatus($st) && strpos($txt, 'No equivale a la condición física "Chatarra"') !== false);

    // 13 · Permisos y visibilidad
    $pdo->exec("INSERT INTO roles (name, description, status) VALUES ('ZZ PRUEBA F6', 'temporal', 1)");
    $tmpRole = (int)$pdo->lastInsertId();
    $setPerms = function (array $codes) use ($pdo, $tmpRole) {
        $pdo->exec("DELETE FROM role_permissions WHERE role_id = {$tmpRole}");
        $in = implode(',', array_map(fn($c) => $pdo->quote($c), $codes));
        $pdo->exec("INSERT INTO role_permissions (role_id, permission_id) SELECT {$tmpRole}, id FROM permissions WHERE code IN ({$in})");
    };
    $pdo->exec("UPDATE users SET role_id = {$tmpRole}, updated_at = updated_at WHERE id = 2");
    $setPerms(['DASHBOARD_VIEW']);
    [$st] = $rep('bienes', [], '2');
    check('13 · Sin REPORT_VIEW → 403', $st === 403, "status {$st}");
    [$st] = req('GET', '/reports', [], '2');
    check('13 · Sin REPORT_VIEW → la pantalla redirige a /forbidden', $st === 302, "status {$st}");
    $setPerms(['DASHBOARD_VIEW', 'REPORT_VIEW']);
    foreach (['inventario' => ['campaign_id' => 1], 'movimientos' => [], 'bajas' => []] as $type => $f) {
        [$st] = $rep($type, $f, '2');
        check("13 · REPORT_VIEW sin el permiso del módulo → {$type} 403", $st === 403, "status {$st}");
    }
    [$st] = req('GET', '/reports/csv/bienes', [], '2');
    check('13 · Sin REPORT_EXCEL → CSV denegado', $st === 302, "status {$st}");
    [$st] = req('GET', '/reports/pdf/bienes', [], '2');
    check('13 · Sin REPORT_PDF → PDF denegado', $st === 302, "status {$st}");
    [$st, $j] = $rep('bienes', [], '2');
    check('Fase 8 · 13 · Visibilidad institucional: un usuario no administrador con REPORT_VIEW ve todo el padrón', ($j['data']['recordsTotal'] ?? -1) === $active && ($j['data']['recordsFiltered'] ?? -1) === $active);
    $pdo->exec("UPDATE users SET role_id = {$u2Role}, updated_at = updated_at WHERE id = 2");
    [$st] = $rep('bienes', [], 'anon');
    check('13 · Sin sesión → login', $st === 302, "status {$st}");
    putenv('SMOKE_CSRF=omitir');
    [$st] = $rep('bienes');
    putenv('SMOKE_CSRF');
    check('Consulta POST sin CSRF → 403', $st === 403, "status {$st}");

    // Compatibilidad
    [$st, $j] = req('POST', '/api/reports/buscar', ['search_text' => 'silla']);
    check('Compatibilidad: /api/reports/buscar con search_text sigue respondiendo', ($j['success'] ?? null) === true && isset($j['data']['totals']), "status {$st}");
    [$st, , $raw] = req('GET', '/reports');
    check('Pantalla de reportes con sus 4 pestañas', $okStatus($st) && substr_count($raw, 'data-bs-toggle="pill"') === 4 && !preg_match('/(Warning|Notice|Deprecated|Fatal error): /', $raw));
} finally {
    $pdo->prepare('UPDATE assets SET brand = :b, asset_status = :s10, updated_at = :u WHERE id = 10')->execute(['b' => $ref10['brand'], 's10' => $ref10['asset_status'], 'u' => $ref10['updated_at']]);
    $pdo->prepare('UPDATE assets SET asset_status = :s, updated_at = :u WHERE id = 11')->execute(['s' => $ref11['asset_status'], 'u' => $ref11['updated_at']]);
    if ($camp93) {
        $pdo->exec("DELETE FROM inventory_verifications WHERE campaign_id = {$camp93}");
        $pdo->exec("DELETE FROM inventory_campaigns WHERE id = {$camp93}");
    }
    $pdo->exec("UPDATE users SET role_id = {$u2Role}, updated_at = updated_at WHERE id = 2");
    if ($tmpRole) {
        $pdo->exec("DELETE FROM role_permissions WHERE role_id = {$tmpRole}");
        $pdo->exec("DELETE FROM roles WHERE id = {$tmpRole}");
    }
}
check('final: bienes 10 y 11 restaurados, sin campaña ni rol de prueba', $pdo->query('SELECT * FROM assets WHERE id = 10')->fetch(PDO::FETCH_ASSOC) == $ref10
    && $pdo->query('SELECT * FROM assets WHERE id = 11')->fetch(PDO::FETCH_ASSOC) == $ref11 && (int)$one("SELECT COUNT(*) FROM inventory_campaigns WHERE year = 2093") === 0
    && (int)$one("SELECT COUNT(*) FROM roles WHERE name LIKE 'ZZ%'") === 0);

echo $fails ? "\n{$fails} FALLA(S)\n" : "\nTodas las pruebas de reportes OK\n";
exit($fails ? 1 : 0);
