<?php
/**
 * §1.8 · Editar un registro SIN cambiar su código/DNI/usuario no debe dar falso duplicado.
 *
 *   php tests/unique_edit_test.php
 *
 * Para cada módulo, contra db_patrimonio_test:
 *   1. toma un registro activo, PREFIRIENDO uno con & < > " ' en los campos enviados (desde §2.6 la entrada\n *      se guarda tal cual, así que reenviar el mismo valor no debe alterarlo);
 *   2. envía su edición con exactamente los valores actuales → debe responder success=true;
 *   3. compara la fila completa antes/después (excepto updated_at) → debe ser idéntica;
 *   4. control negativo: cambia el código por el de OTRO registro activo → debe rechazarse sin escribir.
 * Si alguna fila cambiara, se restaura desde la copia tomada en el paso 1.
 */

const T_DB = 'db_patrimonio_test';
$root = dirname(__DIR__);
require_once $root . '/app/Core/Env.php';
\App\Core\Env::load($root . '/.env');
$pdo = new PDO(
    'mysql:host=' . (getenv('DB_HOST') ?: 'localhost') . ';dbname=' . T_DB . ';charset=utf8mb4',
    getenv('DB_USER') ?: 'root',
    getenv('DB_PASS') !== false ? getenv('DB_PASS') : '',
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
);
if ($pdo->query('SELECT DATABASE()')->fetchColumn() !== T_DB) {
    exit("ABORTADO: no se está usando " . T_DB . "\n");
}

$assetExtra = ['previous_code', 'correlative', 'cost_center_code', 'cost_center_desc', 'asset_account', 'asset_account_desc',
    'accounting_class', 'historical_cost', 'improvements', 'book_value', 'residual_value', 'depreciation_account_39',
    'depreciation_account_68', 'depreciation_percentage', 'accumulated_depreciation_prior', 'last_depreciation_date',
    'current_depreciation', 'net_value', 'depreciation_cost_center', 'sunass_class', 'sunass_class_desc', 'service_type',
    'origin_modality', 'regulatory_type', 'snt_type_code', 'entry_type', 'entry_document', 'entry_document_number',
    'discharge_date', 'discharge_reason', 'discharge_document', 'discharge_observations', 'is_insured', 'is_revalued',
    'is_in_progress', 'is_excluded_abc'];

// módulo => [tabla, ruta de actualización, campo único, campos que lee ajaxUpdate, condición extra de selección]
$modules = [
    'Bienes' => ['assets', '/api/bienes/actualizar/%d', 'custom_code', array_merge(['custom_code', 'subgroup_id', 'type', 'entry_date',
        'acquisition_date', 'delivery_date', 'useful_life', 'asset_status', 'serial_number', 'brand', 'model', 'characteristics',
        'responsible_id', 'office_id', 'location_id', 'funding_source_id', 'observations'], $assetExtra),
        // fechas válidas (HA-03: 0000-00-00 no pasa por el formulario)
        "AND (discharge_date IS NULL OR discharge_date <> '0000-00-00')"],
    'Responsables' => ['responsibles', '/api/responsibles/actualizar/%d', 'dni', ['dni', 'names', 'surnames', 'position', 'office_id', 'email', 'phone', 'status'], ''],
    'Usuarios' => ['users', '/api/users/actualizar/%d', 'username', ['username', 'email', 'full_name', 'role_id', 'status'], ''],
    'Grupos' => ['groups', '/api/groups/actualizar/%d', 'code', ['code', 'description', 'status'], ''],
    'Subgrupos' => ['subgroups', '/api/subgroups/actualizar/%d', 'code', ['group_id', 'code', 'description', 'status'], ''],
    'Oficinas' => ['offices', '/api/offices/actualizar/%d', 'code', ['code', 'name', 'status'], ''],
    'Locales' => ['locations', '/api/locations/actualizar/%d', 'code', ['code', 'name', 'address', 'status'], ''],
    'Fuentes' => ['funding_sources', '/api/funding-sources/actualizar/%d', 'code', ['code', 'name', 'source_type', 'status'], ''],
    'Centros de costo' => ['cost_centers', '/api/cost-centers/actualizar/%d', 'code', ['code', 'name', 'status', 'cost_type', 'level_cog',
        'level_coe', 'level_ccp', 'level_cca', 'debit_account', 'debit_account_desc', 'credit_account', 'credit_account_desc', 'sunass_class', 'branch'], ''],
    'Clases SUNASS' => ['sunass_classes', '/api/sunass-classes/actualizar/%d', 'code', ['code', 'name', 'status'], ''],
    'Causales de baja' => ['discharge_reasons', '/api/discharge-reasons/actualizar/%d', 'code', ['code', 'name', 'correlative', 'status'], ''],
    'Cuentas' => ['accounting_accounts', '/api/asset-accounts/actualizar/%d', 'code', ['code', 'name', 'element', 'element_desc', 'level',
        'parent_code', 'balance_type', 'account_type', 'requires_cost_center', 'status'], ''],
];

function request(string $uri, array $post): array
{
    $p = proc_open([PHP_BINARY, __DIR__ . '/smoke_runner.php', 'POST', $uri, json_encode($post), '1'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    $out = stream_get_contents($pipes[1]);
    proc_close($p);
    $r = json_decode(substr($out, strrpos($out, '@@SMOKE@@') + 9), true) ?: [];
    return json_decode(base64_decode($r['output'] ?? ''), true) ?: ['success' => null, 'message' => 'respuesta no JSON'];
}

function snapshot(PDO $pdo, string $table, int $id): array
{
    $row = $pdo->query("SELECT * FROM `{$table}` WHERE id = {$id}")->fetch();
    unset($row['updated_at']);
    return $row;
}

function restore(PDO $pdo, string $table, int $id, array $row): void
{
    $sets = implode(', ', array_map(fn($c) => "`{$c}` = :{$c}", array_keys($row)));
    $pdo->prepare("UPDATE `{$table}` SET {$sets} WHERE id = :id_restore")->execute($row + ['id_restore' => $id]);
}

$fails = 0;
$movementsBefore = (int)$pdo->query('SELECT COUNT(*) FROM movements')->fetchColumn();

foreach ($modules as $name => [$table, $route, $uniqueCol, $fields, $extraWhere]) {
    $hasSpecial = implode(' OR ', array_map(fn($f) => "IFNULL(`{$f}` REGEXP '[&<>\"\\']', 0)", $fields));
    $row = $pdo->query("SELECT *, ({$hasSpecial}) AS zz_special FROM `{$table}` WHERE deleted_at IS NULL {$extraWhere} ORDER BY zz_special DESC, id LIMIT 1")->fetch();
    $special = (int)$row['zz_special'] === 1;
    unset($row['zz_special']);
    if (!$row) {
        printf("OMITIDO %-17s sin registro apto\n", $name);
        continue;
    }
    $id = (int)$row['id'];
    $before = snapshot($pdo, $table, $id);
    $post = [];
    foreach ($fields as $f) {
        $post[$f] = $row[$f] === null ? '' : (string)$row[$f];
    }

    // 1) Edición con los mismos valores
    $res = request(sprintf($route, $id), $post);
    $after = snapshot($pdo, $table, $id);
    $diff = array_keys(array_diff_assoc(array_map('strval', $before), array_map('strval', $after)));
    $ok = ($res['success'] ?? null) === true && $diff === [];
    if (!$ok) {
        $fails++;
        if ($diff) {
            restore($pdo, $table, $id, $before);
        }
    }
    printf("%-6s %-17s id=%-5d%s mismo %s → %s%s\n", $ok ? 'OK' : 'FALLA', $name, $id, $special ? ' [con & < > " \']' : '', $uniqueCol,
        mb_substr((string)($res['message'] ?? ''), 0, 60), $diff ? ' · cambió: ' . implode(',', $diff) . ' (restaurado)' : '');

    // 2) Control negativo: código de OTRO registro activo
    $otherSql = "SELECT `{$uniqueCol}` FROM `{$table}` WHERE deleted_at IS NULL AND id <> {$id}" . ($table === 'subgroups' ? " AND group_id = " . (int)$row['group_id'] : '') . " ORDER BY id LIMIT 1";
    $other = $pdo->query($otherSql)->fetchColumn();
    if ($other !== false) {
        $res2 = request(sprintf($route, $id), [$uniqueCol => (string)$other] + $post);
        $after2 = snapshot($pdo, $table, $id);
        $ok2 = ($res2['success'] ?? null) === false && $after2 == $before;
        if (!$ok2) {
            $fails++;
            restore($pdo, $table, $id, $before);
        }
        printf("%-6s %-17s id=%-5d %s de otro → %s\n", $ok2 ? 'OK' : 'FALLA', '', $id, $uniqueCol, mb_substr((string)($res2['message'] ?? ''), 0, 60));
    }
}

// 3) Registros SEMBRADOS con & < > " ' en TODOS los módulos (§2.6): se clona un registro, se le pone un texto
//    especial guardado en crudo, se edita con los mismos valores y se verifica que no cambie. Luego se elimina.
$special = 'ZZ Prueba "comillas" & <b>negrita</b> O\'Neil';
$textCol = ['Bienes' => 'type', 'Responsables' => 'names', 'Usuarios' => 'full_name', 'Grupos' => 'description',
    'Subgrupos' => 'description', 'Oficinas' => 'name', 'Locales' => 'name', 'Fuentes' => 'name', 'Centros de costo' => 'name',
    'Clases SUNASS' => 'name', 'Causales de baja' => 'name', 'Cuentas' => 'name'];
echo "\nRegistros sembrados con caracteres especiales:\n";
foreach ($modules as $name => [$table, $route, $uniqueCol, $fields, $extraWhere]) {
    $src = $pdo->query("SELECT * FROM `{$table}` WHERE deleted_at IS NULL {$extraWhere} ORDER BY id LIMIT 1")->fetch();
    unset($src['id'], $src['created_at'], $src['updated_at'], $src['deleted_at']);
    $tag = 'ZZESP' . substr(bin2hex(random_bytes(3)), 0, 5);
    $src[$uniqueCol] = $tag;
    if ($table === 'users') {
        $src['email'] = strtolower($tag) . '@prueba.invalid';
    }
    if (isset($src['qr_code'])) {
        $src['qr_code'] = '/public/assets/uploads/qrs/qr_10_1790883602.png';   // evita que se genere un QR (red bloqueada)
    }
    // Causales: el controlador normaliza código y nombre con strtoupper() (regla de negocio, no escape)
    $expected = $table === 'discharge_reasons' ? strtoupper($special) : $special;
    if ($table === 'discharge_reasons') {
        $src[$uniqueCol] = strtoupper($tag);
    }
    $src[$textCol[$name]] = $expected;
    $cols = array_keys($src);
    $pdo->prepare("INSERT INTO `{$table}` (`" . implode('`,`', $cols) . "`) VALUES (:" . implode(',:', $cols) . ")")->execute($src);
    $newId = (int)$pdo->lastInsertId();
    try {
        $row = $pdo->query("SELECT * FROM `{$table}` WHERE id = {$newId}")->fetch();
        $before = snapshot($pdo, $table, $newId);
        $post = [];
        foreach ($fields as $f) {
            $post[$f] = $row[$f] === null ? '' : (string)$row[$f];
        }
        $res = request(sprintf($route, $newId), $post);
        $after = snapshot($pdo, $table, $newId);
        $diff = array_keys(array_diff_assoc(array_map('strval', $before), array_map('strval', $after)));
        $ok = ($res['success'] ?? null) === true && $diff === [] && $after[$textCol[$name]] === $expected;
        $ok || $fails++;
        printf("%-6s %-17s id=%-5d %s=%s → %s%s\n", $ok ? 'OK' : 'FALLA', $name, $newId, $textCol[$name],
            json_encode($after[$textCol[$name]], JSON_UNESCAPED_UNICODE), mb_substr((string)($res['message'] ?? ''), 0, 40),
            $diff ? ' · cambió: ' . implode(',', $diff) : '');
    } finally {
        $pdo->exec("DELETE FROM audit_logs WHERE affected_table = '{$table}' AND affected_record_id = {$newId}");
        $pdo->exec("DELETE FROM `{$table}` WHERE id = {$newId}");
    }
}

$movementsAfter = (int)$pdo->query('SELECT COUNT(*) FROM movements')->fetchColumn();
$okMov = $movementsAfter === $movementsBefore;
$okMov || $fails++;
printf("%-6s movements sin cambios (%d → %d)\n", $okMov ? 'OK' : 'FALLA', $movementsBefore, $movementsAfter);

echo $fails === 0 ? "\nTodas las pruebas de edición OK\n" : "\nFALLAS: {$fails}\n";
exit($fails > 0 ? 1 : 0);
