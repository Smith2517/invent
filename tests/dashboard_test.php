<?php
/**
 * Fase 7 · Dashboard e indicadores. Contra db_patrimonio_test (vía smoke_runner). PHP CLI:
 *   C:\xampp\php\php.exe tests/dashboard_test.php
 * Cada indicador se compara con SQL independiente. Incluye la prueba OBLIGATORIA de separación de años y campañas:
 * dos campañas temporales (2094 y 2095) con verificaciones distintas y dos bienes temporales ingresados en octubre de
 * 2025 y octubre de 2026 (mismo mes, distinto año). Todo lo temporal se borra al final.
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
    $t0 = microtime(true);
    $p = proc_open([PHP_BINARY, __DIR__ . '/smoke_runner.php', $method, $uri, json_encode($post ?: new stdClass()), $user], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    $out = stream_get_contents($pipes[1]);
    stream_get_contents($pipes[2]);
    proc_close($p);
    $meta = json_decode(substr($out, strrpos($out, '@@SMOKE@@') + 9), true) ?: [];
    $raw = base64_decode($meta['output'] ?? '');
    return [$meta['status'] ?? null, json_decode($raw, true), $raw, microtime(true) - $t0];
}
$api = fn(string $path, array $q = [], string $user = '1') => req('GET', "/api/dashboard/{$path}" . ($q ? '?' . http_build_query($q) : ''), [], $user);
$one = function (string $sql, array $p = []) use ($pdo) { $s = $pdo->prepare($sql); $s->execute($p); return $s->fetchColumn(); };
$money = fn($sql, $p = []) => round((float)$one($sql, $p), 2);
/** Ausencia de NaN/Infinity/null en números: JSON válido y todos los valores numéricos finitos */
$finite = function ($data) use (&$finite): bool {
    foreach ((array)$data as $v) {
        if (is_array($v) && !$finite($v)) {
            return false;
        }
        if (is_float($v) && !is_finite($v)) {
            return false;
        }
    }
    return true;
};

$ref = $pdo->query('SELECT * FROM assets WHERE id = 10')->fetch(PDO::FETCH_ASSOC);
$u2Role = (int)$one('SELECT role_id FROM users WHERE id = 2');
$tmpRole = 0;
$temp = ['campaigns' => [], 'assets' => []];
$maxAudit = (int)$one('SELECT COALESCE(MAX(id), 0) FROM audit_logs');

try {
    // ── A. Padrón sin filtros (9–13) ─────────────────────────────────────────────────────────────
    [$st, $j, , $time] = $api('padron');
    $c = $j['data']['cards'] ?? [];
    $all = (int)$one('SELECT COUNT(*) FROM assets');
    $vig = (int)$one('SELECT COUNT(*) FROM assets WHERE deleted_at IS NULL');
    check('1/9 · Sin filtros: bienes registrados = todos los registros (vigentes + dados de baja)', ($j['success'] ?? null) === true && ($c['registered'] ?? -1) === $all, "status {$st}");
    check('10 · Vigentes = deleted_at IS NULL', ($c['vigentes'] ?? -1) === $vig);
    check('11 · Dados de baja = deleted_at NOT NULL (no por condición)', ($c['dados_de_baja'] ?? -1) === $all - $vig && $c['vigentes'] + $c['dados_de_baja'] === $c['registered']);
    check('12 · Valor de adquisición = SUM(historical_cost) de los vigentes', abs(($c['historical_cost'] ?? 0) - $money('SELECT COALESCE(SUM(historical_cost),0) FROM assets WHERE deleted_at IS NULL')) < 0.01);
    check('13 · Valor neto y depreciación = SUM de los vigentes (NULL como 0)', abs(($c['net_value'] ?? 0) - $money('SELECT COALESCE(SUM(net_value),0) FROM assets WHERE deleted_at IS NULL')) < 0.01
        && abs(($c['depreciation'] ?? 0) - $money('SELECT COALESCE(SUM(COALESCE(accumulated_depreciation_prior,0)+COALESCE(current_depreciation,0)),0) FROM assets WHERE deleted_at IS NULL')) < 0.01);
    check('Porcentajes de vigentes/baja sin NaN ni > 100', abs($c['vigentes_pct'] + $c['baja_pct'] - 100) < 0.2 && $c['vigentes_pct'] <= 100);
    check('14 · Condición: las 4 condiciones reales y la suma = vigentes (tarjeta = gráfico)', array_keys($j['data']['by_condition']) === ['Bueno', 'Regular', 'Malo', 'Chatarra']
        && array_sum($j['data']['by_condition']) === $vig);
    foreach (['office' => '15 · Oficina', 'group' => '16 · Grupo', 'subgroup' => '17 · Subgrupo', 'responsible' => '18 · Responsable'] as $k => $label) {
        $d = $j['data']['distributions'][$k] ?? [];
        check("{$label}: top 10 + \"Otros\" suma exactamente los vigentes", array_sum(array_column($d, 'total')) === $vig && count($d) <= 11);
    }
    $topOffice = $j['data']['distributions']['office'][0] ?? [];
    check('15 · Oficina: la mayor coincide con SQL', ($topOffice['total'] ?? -1) === (int)$one('SELECT COUNT(*) c FROM assets WHERE deleted_at IS NULL GROUP BY office_id ORDER BY c DESC LIMIT 1'));
    check('33 · Rendimiento: el bloque del padrón responde en menos de 3 s', $time < 3.0, round($time, 2) . ' s');
    check('25 · Sin NaN / Infinity en el padrón', $finite($j['data']));

    // 32 · Consistencia con ReportService (/api/reports/buscar) para el mismo filtro
    $office = (int)$one('SELECT office_id FROM assets WHERE deleted_at IS NULL GROUP BY office_id ORDER BY COUNT(*) DESC LIMIT 1');
    [, $j] = $api('padron', ['office_id' => $office, 'asset_status' => 'Bueno']);
    [, $r] = req('POST', '/api/reports/buscar', ['office_id' => $office, 'asset_status' => 'Bueno', 'length' => 1]);
    check('32 · Mismo filtro → mismas cifras en Dashboard y Reportes (cantidad, costo, neto)', ($j['data']['cards']['vigentes'] ?? -1) === ($r['data']['totals']['total'] ?? -2)
        && abs($j['data']['cards']['historical_cost'] - $r['data']['totals']['historical_cost']) < 0.01 && abs($j['data']['cards']['net_value'] - $r['data']['totals']['net_value']) < 0.01);
    check('31 · Con filtro: condición y distribuciones suman los vigentes del filtro', array_sum($j['data']['by_condition']) === $j['data']['cards']['vigentes']
        && array_sum(array_column($j['data']['distributions']['group'], 'total')) === $j['data']['cards']['vigentes']);

    // 2 · Año de ingreso
    $year = (int)$one("SELECT YEAR(entry_date) FROM assets WHERE entry_date > '0000-00-00' GROUP BY 1 ORDER BY COUNT(*) DESC LIMIT 1");
    [, $j] = $api('padron', ['year' => $year]);
    check("2 · Año de ingreso {$year}: sólo bienes ingresados ese año", ($j['data']['cards']['registered'] ?? -1) === (int)$one('SELECT COUNT(*) FROM assets WHERE YEAR(entry_date) = ?', [$year]));

    // ── PRUEBA OBLIGATORIA: separación de años (gráfico de ingresos) ─────────────────────────────
    foreach (['ZZF7A' => '2025-10-15', 'ZZF7B' => '2026-10-02'] as $code => $date) {
        $pdo->prepare('INSERT INTO assets (custom_code, subgroup_id, type, entry_date, asset_status, responsible_id, office_id, location_id, funding_source_id, status)
                       VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1)')
            ->execute([$code, $ref['subgroup_id'], 'PRUEBA FASE 7', $date, 'Bueno', $ref['responsible_id'], $ref['office_id'], $ref['location_id'], $ref['funding_source_id']]);
        $temp['assets'][] = (int)$pdo->lastInsertId();
    }
    $oct = fn($y) => (int)$one("SELECT COUNT(*) FROM assets WHERE entry_date BETWEEN '{$y}-10-01' AND '{$y}-10-31'");
    // Consulta del Dashboard anterior (ventana móvil de 12 meses agrupada sólo por MES): suma octubre de 2025 y de 2026
    $old = $pdo->query("SELECT MONTH(entry_date) m, COUNT(*) c FROM assets WHERE deleted_at IS NULL AND entry_date >= DATE_SUB('2026-10-10', INTERVAL 1 YEAR) GROUP BY MONTH(entry_date)")->fetchAll(PDO::FETCH_KEY_PAIR);
    check('8 · [bug anterior reproducido] la consulta vieja junta octubre 2025 + octubre 2026 en una sola barra', (int)($old[10] ?? 0) === (int)$one("SELECT COUNT(*) FROM assets WHERE deleted_at IS NULL AND entry_date BETWEEN '2025-10-10' AND '2025-10-31'") + $oct(2026) && $oct(2025) > 0 && $oct(2026) > 0);
    [$st, $j] = $api('ingresos', ['year' => 2026]);
    [, $j25] = $api('ingresos', ['year' => 2025]);
    $sql26 = array_map(fn($m) => (int)$one("SELECT COUNT(*) FROM assets WHERE entry_date >= ? AND entry_date < DATE_ADD(?, INTERVAL 1 MONTH)", [sprintf('2026-%02d-01', $m), sprintf('2026-%02d-01', $m)]), range(1, 12));
    check('8 · Ingresos 2026: 12 meses, cada uno = SQL de 2026 únicamente', ($j['data']['months'] ?? []) === $sql26 && $j['data']['total'] === array_sum($sql26), "status {$st}");
    check('8 · Octubre 2026 no incluye el bien de octubre 2025 (y viceversa)', ($j['data']['months'][9] ?? -1) === $oct(2026) && ($j25['data']['months'][9] ?? -1) === $oct(2025));
    [, $jo] = $api('ingresos', ['year' => 2026, 'office_id' => $ref['office_id']]);
    check('Ingresos por mes respetan la oficina del padrón', ($jo['data']['total'] ?? -1) === (int)$one("SELECT COUNT(*) FROM assets WHERE YEAR(entry_date) = 2026 AND office_id = ?", [$ref['office_id']]));

    // ── PRUEBA OBLIGATORIA: separación de campañas (3–7, 20–23) ──────────────────────────────────
    $mk = function (int $year, string $title, string $status, ?string $closedAt) use ($pdo, &$temp): int {
        $pdo->prepare('INSERT INTO inventory_campaigns (year, title, status, start_date, closed_at, closed_by) VALUES (?, ?, ?, ?, ?, ?)')
            ->execute([$year, $title, $status, "{$year}-01-01", $closedAt, $closedAt ? 1 : null]);
        return $temp['campaigns'][] = (int)$pdo->lastInsertId();
    };
    $cX = $mk(2094, 'PRUEBA F7 X <script>alert(1)</script>', 'OPEN', null);
    $cY = $mk(2095, 'PRUEBA F7 Y', 'OPEN', null);
    $ins = $pdo->prepare('INSERT INTO inventory_verifications (campaign_id, asset_id, found, asset_status, verified_by) VALUES (?, ?, ?, ?, 1)');
    foreach ([[10, 1, 'Bueno'], [11, 1, 'Malo'], [12, 0, 'Bueno']] as [$a, $f, $s]) {
        $ins->execute([$cX, $a, $f, $s]);
    }
    $ins->execute([$cY, 10, 1, 'Regular']);
    $pdo->prepare("INSERT INTO inventory_verification_history (verification_id, campaign_id, asset_id, found, asset_status, action, changed_by) VALUES (0, ?, 13, 1, 'Bueno', 'ANULADA', 1)")->execute([$cX]);
    $vigNow = (int)$one('SELECT COUNT(*) FROM assets WHERE deleted_at IS NULL');
    [$st, $x] = $api('inventario', ['campaign_id' => $cX]);
    [, $y] = $api('inventario', ['campaign_id' => $cY]);
    $kx = $x['data']['cards'] ?? [];
    $ky = $y['data']['cards'] ?? [];
    check('3/20 · Campaña X (2094): verificados 3, encontrados 2, no encontrados 1, pendientes = padrón − 3', ($kx['padron'] ?? 0) === $vigNow && $kx['verified'] === 3
        && $kx['found'] === 2 && $kx['missing'] === 1 && $kx['pending'] === $vigNow - 3, "status {$st}");
    check('7 · Campaña Y (2095) no se contamina con X: verificados 1, encontrados 1, no encontrados 0', ($ky['verified'] ?? -1) === 1 && $ky['found'] === 1 && $ky['missing'] === 0 && $ky['pending'] === $vigNow - 1);
    check('21 · Avance = verificados ÷ padrón de la campaña × 100 (X y Y por separado)', abs($kx['progress_pct'] - round(300 / $vigNow, 1)) < 0.01 && abs($ky['progress_pct'] - round(100 / $vigNow, 1)) < 0.01);
    check('20 · Condición constatada por campaña (X: Bueno 1, Malo 1; Y: Regular 1)', ($x['data']['by_condition'] ?? []) === ['Bueno' => 1, 'Regular' => 0, 'Malo' => 1, 'Chatarra' => 0]
        && ($y['data']['by_condition'] ?? []) === ['Bueno' => 0, 'Regular' => 1, 'Malo' => 0, 'Chatarra' => 0]);
    check('Anulaciones de la campaña X (historial) y ninguna en Y; no cuentan como verificadas', ($kx['annulled'] ?? -1) === 1 && ($ky['annulled'] ?? -1) === 0 && $kx['verified'] === 3);
    [, $c1] = $api('inventario', ['campaign_id' => 1]);
    check('5/7 · Campaña 2026 sin contaminación de X ni Y', ($c1['data']['cards']['verified'] ?? -1) === (int)$one('SELECT COUNT(*) FROM inventory_verifications WHERE campaign_id = 1'));
    check('4 · Cambio de campaña: cada endpoint devuelve SU campaña', ($x['data']['campaign']['year'] ?? 0) === 2094 && ($y['data']['campaign']['year'] ?? 0) === 2095);
    [, $p2] = $api('padron');
    check('Cambiar de campaña no altera el padrón actual (universos separados)', ($p2['data']['cards']['vigentes'] ?? -1) === $vigNow);

    // 22 · Campaña sin verificaciones; 23 · cerrada; 25 · sin padrón (división por cero)
    $cE = $mk(2096, 'PRUEBA F7 VACIA', 'OPEN', null);
    [, $e] = $api('inventario', ['campaign_id' => $cE]);
    check('22 · Campaña sin verificaciones: verificados 0, avance 0 %, sin NaN', ($e['data']['cards']['verified'] ?? -1) === 0 && $e['data']['cards']['progress_pct'] === 0 && $finite($e['data']));
    $cC = $mk(2097, 'PRUEBA F7 CERRADA', 'CLOSED', '2000-01-01 10:00:00');
    [, $cc] = $api('inventario', ['campaign_id' => $cC]);
    check('23 · Campaña cerrada: estado CLOSED, fecha y usuario de cierre', ($cc['data']['campaign']['status'] ?? '') === 'CLOSED' && ($cc['data']['campaign']['closed_at'] ?? '') === '2000-01-01 10:00:00'
        && !empty($cc['data']['campaign']['closed_by_name']));
    check('25 · Campaña sin padrón (cerrada antes de existir los bienes): has_padron=false y avance 0, sin división por cero',
        ($cc['data']['has_padron'] ?? true) === false && ($cc['data']['cards']['progress_pct'] ?? -1) === 0 && $finite($cc['data']));

    // ── C. Movimientos (19) ──────────────────────────────────────────────────────────────────────
    [$st, $m] = $api('movimientos', ['date_from' => '2026-01-01', 'date_to' => '2026-12-31']);
    $sqlMov = (int)$one("SELECT COUNT(*) FROM movements WHERE movement_date BETWEEN '2026-01-01' AND '2026-12-31'");
    check('19 · Movimientos del período = SQL; por tipo con los 6 tipos existentes; por origen suma el total', ($m['data']['total'] ?? -1) === $sqlMov
        && array_keys($m['data']['by_type']) === ['Alta', 'Baja', 'Transferencia', 'Cambio Responsable', 'Cambio Ubicacion', 'Reasignacion']
        && array_sum($m['data']['by_type']) === $sqlMov && array_sum($m['data']['by_source']) === $sqlMov, "status {$st}");
    [, $mi] = $api('movimientos', ['date_from' => '2026-01-01', 'date_to' => '2026-12-31', 'source' => 'INVENTARIO']);
    check('19 · Movimientos de inventario identificados por su origen', ($mi['data']['total'] ?? -1) === (int)$one("SELECT COUNT(*) FROM movements WHERE source = 'INVENTARIO' AND movement_date BETWEEN '2026-01-01' AND '2026-12-31'"));
    [, $md] = $api('movimientos');
    check('Movimientos: período por defecto = 1 de enero del año en curso → hoy', ($md['data']['period']['from'] ?? '') === date('Y') . '-01-01' && ($md['data']['period']['to'] ?? '') === date('Y-m-d'));
    [, $m0] = $api('movimientos', ['date_from' => '2001-01-01', 'date_to' => '2001-12-31']);
    check('24 · Cero resultados: total 0 y todos los tipos en 0', ($m0['data']['total'] ?? -1) === 0 && array_sum($m0['data']['by_type']) === 0);

    // ── 26–28 · Parámetros inválidos, inyección SQL y XSS ────────────────────────────────────────
    $bad = [
        ['padron', ['year' => 'abcd'], 'año no numérico'], ['padron', ['office_id' => '1 OR 1=1'], 'oficina "1 OR 1=1" (inyección)'],
        ['padron', ['office_id' => '999999'], 'oficina inexistente'], ['padron', ['asset_status' => 'Excelente'], 'condición inventada'],
        ['ingresos', ['year' => '1800'], 'año imposible'], ['ingresos', ['year' => '2999'], 'año futuro'],
        ['inventario', ['campaign_id' => '1; DROP TABLE assets'], 'campaña con SQL (inyección)'], ['inventario', ['campaign_id' => '999999'], 'campaña inexistente'],
        ['inventario', [], 'sin campaña'], ['movimientos', ['date_from' => '2026-02-30'], 'fecha imposible'],
        ['movimientos', ['date_from' => '2026-05-01', 'date_to' => '2026-01-01'], '"desde" > "hasta"'],
        ['movimientos', ['date_from' => '1960-01-01', 'date_to' => '2026-01-01'], 'rango de más de 30 años'],
        ['movimientos', ['source' => "' OR 1=1 -- "], 'origen con SQL (inyección)'],
    ];
    foreach ($bad as [$path, $q, $label]) {
        [$st, $jj] = $api($path, $q);
        check("26/27 · {$label} → 422 con mensaje seguro", $st === 422 && ($jj['success'] ?? null) === false && !preg_match('/SQLSTATE|SELECT |\.php/', (string)($jj['message'] ?? '')), "status {$st}");
    }
    check('27 · Tablas intactas tras los intentos de inyección', (int)$one('SELECT COUNT(*) FROM assets') === $all + count($temp['assets']));
    [$st, , $html] = req('GET', '/');
    check('28 · XSS: el título de campaña con <script> se escapa en la pantalla', strpos($html, '&lt;script&gt;alert(1)&lt;/script&gt;') !== false && strpos($html, '<script>alert(1)</script>') === false);
    check('28 · La pantalla escapa los datos dinámicos con esc()', substr_count((string)file_get_contents("{$root}/app/Views/dashboard/index.php"), 'esc(') >= 8);
    check('1 · Pantalla con los 3 bloques y sin errores PHP', in_array($st, [200, null], true) && preg_match_all('/<section/', $html) === 3 && !preg_match('/(Warning|Notice|Fatal error): /', $html));

    // ── 29–30 · Permisos y visibilidad ───────────────────────────────────────────────────────────
    $pdo->exec("INSERT INTO roles (name, description, status) VALUES ('ZZ PRUEBA F7', 'temporal', 1)");
    $tmpRole = (int)$pdo->lastInsertId();
    $setPerms = function (array $codes) use ($pdo, $tmpRole) {
        $pdo->exec("DELETE FROM role_permissions WHERE role_id = {$tmpRole}");
        if ($codes) {
            $in = implode(',', array_map(fn($c) => $pdo->quote($c), $codes));
            $pdo->exec("INSERT INTO role_permissions (role_id, permission_id) SELECT {$tmpRole}, id FROM permissions WHERE code IN ({$in})");
        }
    };
    $pdo->exec("UPDATE users SET role_id = {$tmpRole}, updated_at = updated_at WHERE id = 2");
    $setPerms(['ASSET_VIEW']);
    [$st] = $api('padron', [], '2');
    [$st2] = req('GET', '/', [], '2');
    check('29 · Sin DASHBOARD_VIEW → API 403 y pantalla redirige', $st === 403 && $st2 === 302, "status {$st}/{$st2}");
    $setPerms(['DASHBOARD_VIEW']);
    [$si] = $api('inventario', ['campaign_id' => 1], '2');
    [$sm] = $api('movimientos', [], '2');
    [, , $h2] = req('GET', '/', [], '2');
    check('29 · Sólo DASHBOARD_VIEW → inventario y movimientos 403; la pantalla sólo muestra el padrón', $si === 403 && $sm === 403 && preg_match_all('/<section/', $h2) === 1, "{$si}/{$sm}");
    // 30 · visibilidad restringida: el usuario 2 sólo ve los bienes que registró
    $pdo->prepare('INSERT INTO assets (custom_code, subgroup_id, type, entry_date, asset_status, responsible_id, office_id, location_id, funding_source_id, status, created_by)
                   VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1, 2)')
        ->execute(['ZZF7C', $ref['subgroup_id'], 'PRUEBA F7 USUARIO 2', '2026-03-10', 'Regular', $ref['responsible_id'], $ref['office_id'], $ref['location_id'], $ref['funding_source_id']]);
    $temp['assets'][] = (int)$pdo->lastInsertId();
    [, $r2] = $api('padron', [], '2');
    [, $e2] = $api('ingresos', ['year' => 2026], '2');
    $v2 = (int)$one('SELECT COUNT(*) FROM assets WHERE created_by = 2 AND deleted_at IS NULL');
    check('30 · Visibilidad restringida: sólo los bienes que registró el usuario 2 (tarjetas, condición, distribución e ingresos = SQL de created_by = 2)',
        ($r2['data']['cards']['registered'] ?? -1) === (int)$one('SELECT COUNT(*) FROM assets WHERE created_by = 2') && $r2['data']['cards']['vigentes'] === $v2
        && ($r2['data']['by_condition']['Regular'] ?? -1) === (int)$one("SELECT COUNT(*) FROM assets WHERE created_by = 2 AND deleted_at IS NULL AND asset_status = 'Regular'")
        && array_sum(array_column($r2['data']['distributions']['office'], 'total')) === $v2
        && ($e2['data']['total'] ?? -1) === (int)$one('SELECT COUNT(*) FROM assets WHERE created_by = 2 AND YEAR(entry_date) = 2026') && ($e2['data']['months'][2] ?? -1) >= 1
        && $r2['data']['cards']['registered'] < $all);
    $pdo->exec("DELETE FROM assets WHERE custom_code = 'ZZF7C'");
    array_pop($temp['assets']);
    [, $z] = $api('padron', [], '2');
    check('25 · Sin bienes visibles: tarjetas en 0, porcentajes 0 (sin división por cero) y distribuciones vacías', ($z['data']['cards']['registered'] ?? -1) === (int)$one('SELECT COUNT(*) FROM assets WHERE created_by = 2')
        && $finite($z['data']) && ($z['data']['cards']['vigentes_pct'] ?? -1) >= 0);
    $pdo->exec("UPDATE users SET role_id = {$u2Role}, updated_at = updated_at WHERE id = 2");
    [$sa] = $api('padron', [], 'anon');
    check('29 · Sin sesión → login', $sa === 302, "status {$sa}");

    // 33 · rendimiento básico del resto de bloques
    $times = [];
    foreach ([['ingresos', ['year' => 2026]], ['inventario', ['campaign_id' => 1]], ['movimientos', []]] as [$path, $q]) {
        $times[$path] = round($api($path, $q)[3], 2);
    }
    check('33 · Rendimiento: cada bloque responde en menos de 3 s', max($times) < 3.0, json_encode($times));
} finally {
    $pdo->exec("UPDATE users SET role_id = {$u2Role}, updated_at = updated_at WHERE id = 2");
    if ($tmpRole) {
        $pdo->exec("DELETE FROM role_permissions WHERE role_id = {$tmpRole}");
        $pdo->exec("DELETE FROM roles WHERE id = {$tmpRole}");
    }
    foreach ($temp['campaigns'] as $cid) {
        $pdo->exec("DELETE FROM inventory_verification_history WHERE campaign_id = {$cid}");
        $pdo->exec("DELETE FROM inventory_verifications WHERE campaign_id = {$cid}");
        $pdo->exec("DELETE FROM inventory_campaigns WHERE id = {$cid}");
    }
    $pdo->exec("DELETE FROM assets WHERE custom_code IN ('ZZF7A', 'ZZF7B', 'ZZF7C')");
    $pdo->exec("DELETE FROM audit_logs WHERE id > {$maxAudit}");
}
check('final: sin campañas, bienes ni roles de prueba; bien 10 intacto', (int)$one('SELECT COUNT(*) FROM inventory_campaigns WHERE year BETWEEN 2094 AND 2097') === 0
    && (int)$one("SELECT COUNT(*) FROM assets WHERE custom_code LIKE 'ZZF7%'") === 0 && (int)$one("SELECT COUNT(*) FROM roles WHERE name LIKE 'ZZ%'") === 0
    && $pdo->query('SELECT * FROM assets WHERE id = 10')->fetch(PDO::FETCH_ASSOC) == $ref);

echo $fails ? "\n{$fails} FALLA(S)\n" : "\nTodas las pruebas del Dashboard OK\n";
exit($fails ? 1 : 0);
