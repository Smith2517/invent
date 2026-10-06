<?php
/**
 * Fase 2 · Diagnóstico de calidad de datos patrimoniales. SÓLO LECTURA.
 *
 * Abre una transacción READ ONLY: no inserta, no actualiza, no borra. Sólo informa; cada hallazgo
 * debe revisarse y corregirse manualmente (o con una herramienta específica con --dry-run).
 *
 * Uso (por defecto sobre db_patrimonio_test, ver _guard.php):
 *   C:\xampp\php\php.exe database/tools/diagnostico_calidad.php
 *   C:\xampp\php\php.exe database/tools/diagnostico_calidad.php --target=real --confirmar-bd=db_patrimonio \
 *       --respaldo=C:\respaldos\patrimonio\<archivo>.sql --hash-respaldo=<sha256>
 *
 * Salida:
 *   - CSV (UTF-8 con BOM, ';') en database/tools/salida/diagnostico_calidad_<bd>_<fecha>.csv con columnas
 *     TIPO DE PROBLEMA;TABLA;ID;CAMPO;VALOR ACTUAL;PROBLEMA;RECOMENDACIÓN
 *   - Resumen por tipo de problema en la salida estándar.
 * La carpeta salida/ está en .gitignore (contiene datos personales: DNI, correos).
 */

require __DIR__ . '/_guard.php';

[$pdo, $dbName] = guard_connect($argv);
$pdo->exec('SET SESSION TRANSACTION READ ONLY');
$pdo->beginTransaction();

$rows = [];
/** Ejecuta una consulta que devuelve id, valor (y opcionalmente campo) y registra cada fila como hallazgo */
$check = function (string $tipo, string $tabla, string $campo, string $sql, string $problema, string $recom) use ($pdo, &$rows) {
    foreach ($pdo->query($sql) as $r) {
        $rows[] = [$tipo, $tabla, $r['id'], $r['campo'] ?? $campo, (string)($r['valor'] ?? ''), $problema, $recom];
    }
};

$activo = 'a.deleted_at IS NULL';

// 1. Referencias de bienes vigentes a catálogos dados de baja o inactivos (las FK impiden ids inexistentes)
$refs = ['subgroup_id' => 'subgroups', 'responsible_id' => 'responsibles', 'office_id' => 'offices',
         'location_id' => 'locations', 'funding_source_id' => 'funding_sources'];
foreach ($refs as $col => $tab) {
    $check('REFERENCIA_INACTIVA', 'assets', $col,
        "SELECT a.id, a.{$col} AS valor FROM assets a JOIN `{$tab}` t ON t.id = a.{$col}
         WHERE {$activo} AND (t.deleted_at IS NOT NULL OR t.status = 0)",
        "El bien vigente apunta a un registro de {$tab} dado de baja o inactivo.",
        'Reasignar el bien a un registro vigente o reactivar el catálogo, según corresponda.');
}

// 2. Huérfanos en inventario (además de las FK de la migración 004, por si se ejecuta antes de aplicarla)
foreach (['campaign_id' => 'inventory_campaigns', 'asset_id' => 'assets', 'office_id' => 'offices',
          'responsible_id' => 'responsibles', 'verified_by' => 'users'] as $col => $tab) {
    $check('REFERENCIA_HUERFANA', 'inventory_verifications', $col,
        "SELECT v.id, v.{$col} AS valor FROM inventory_verifications v LEFT JOIN `{$tab}` t ON t.id = v.{$col}
         WHERE v.{$col} IS NOT NULL AND t.id IS NULL",
        "La verificación apunta a un registro inexistente de {$tab}.",
        'No borrar: identificar el registro correcto con el acta de inventario y corregirlo manualmente.');
}
$check('REFERENCIA_HUERFANA', 'inventory_campaigns', 'created_by',
    'SELECT c.id, c.created_by AS valor FROM inventory_campaigns c LEFT JOIN users u ON u.id = c.created_by
     WHERE c.created_by IS NOT NULL AND u.id IS NULL',
    'La campaña apunta a un usuario inexistente.', 'Revisar manualmente; no borrar la campaña.');
$check('REFERENCIA_INACTIVA', 'inventory_verifications', 'asset_id',
    'SELECT v.id, v.asset_id AS valor FROM inventory_verifications v JOIN assets a ON a.id = v.asset_id
     WHERE a.deleted_at IS NOT NULL',
    'Verificación de un bien que hoy figura dado de baja.', 'Informativo: confirmar si la baja fue posterior a la constatación.');

// 3. Códigos de texto de assets que no existen en su catálogo (no hay FK: son códigos, no ids)
$codes = [
    ['cost_center_code', "SELECT 1 FROM cost_centers c WHERE c.code = a.cost_center_code AND c.deleted_at IS NULL", 'centros de costo'],
    ['asset_account', "SELECT 1 FROM accounting_accounts c WHERE c.code = a.asset_account AND c.deleted_at IS NULL", 'plan de cuentas (accounting_accounts)'],
    ['depreciation_account_39', "SELECT 1 FROM accounting_accounts c WHERE c.code = a.depreciation_account_39 AND c.deleted_at IS NULL", 'plan de cuentas (accounting_accounts)'],
    ['depreciation_account_68', "SELECT 1 FROM accounting_accounts c WHERE c.code = a.depreciation_account_68 AND c.deleted_at IS NULL", 'plan de cuentas (accounting_accounts)'],
    ['sunass_class', "SELECT 1 FROM sunass_classes c WHERE c.code = a.sunass_class AND c.deleted_at IS NULL", 'clases SUNASS'],
    ['discharge_reason', "SELECT 1 FROM discharge_reasons c WHERE (c.code = a.discharge_reason OR c.name = a.discharge_reason) AND c.deleted_at IS NULL", 'motivos de baja'],
];
foreach ($codes as [$col, $exists, $cat]) {
    $check('CODIGO_SIN_CATALOGO', 'assets', $col,
        "SELECT a.id, a.{$col} AS valor FROM assets a WHERE {$activo} AND a.{$col} IS NOT NULL AND a.{$col} <> '' AND NOT EXISTS ({$exists})",
        "El código no existe (o está dado de baja) en {$cat}.",
        'Cotejar con el Excel de origen y corregir el código del bien o registrar el código en el catálogo.');
}

// 4. Campos obligatorios para la gestión patrimonial y contable vacíos
foreach (['type' => 'denominación', 'asset_account' => 'cuenta contable', 'accounting_class' => 'clase contable',
          'historical_cost' => 'costo histórico', 'acquisition_date' => 'fecha de adquisición'] as $col => $label) {
    $check($col === 'asset_account' || $col === 'accounting_class' ? 'CONTABILIDAD_INCOMPLETA' : 'CAMPO_VACIO', 'assets', $col,
        "SELECT a.id, a.{$col} AS valor FROM assets a WHERE {$activo} AND (a.{$col} IS NULL OR a.{$col} = '')",
        "El bien vigente no tiene {$label}.",
        'Completar desde la documentación de ingreso (no inventar valores).');
}
$check('CONTABILIDAD_INCOMPLETA', 'assets', 'depreciation_account_39',
    "SELECT a.id, CONCAT_WS(' / ', NULLIF(a.depreciation_account_39,''), NULLIF(a.depreciation_account_68,'')) AS valor FROM assets a
     WHERE {$activo} AND a.depreciation_percentage > 0 AND (IFNULL(a.depreciation_account_39,'') = '' OR IFNULL(a.depreciation_account_68,'') = '')",
    'El bien deprecia pero le falta la cuenta 39 o la 68.', 'Completar las cuentas de depreciación según la clase contable.');

// 5. Formatos
$check('FORMATO_INVALIDO', 'assets', 'custom_code',
    "SELECT a.id, a.custom_code AS valor FROM assets a WHERE a.custom_code = '' OR a.custom_code <> TRIM(a.custom_code)",
    'Código patrimonial vacío o con espacios al inicio o final.', 'Corregir manualmente el código.');
$check('DENOMINACION_TRUNCADA', 'assets', 'type',
    'SELECT a.id, a.type AS valor FROM assets a WHERE CHAR_LENGTH(a.type) = 50',
    'Denominación de exactamente 50 caracteres: probablemente truncada al importar (columna antes VARCHAR(50)).',
    'Cotejar con el Excel de origen y completar la denominación (ver listar_denominaciones_50.php).');
$check('FORMATO_INVALIDO', 'responsibles', 'dni',
    "SELECT r.id, r.dni AS valor FROM responsibles r WHERE r.deleted_at IS NULL AND r.dni REGEXP '^[0-9]+$' AND CHAR_LENGTH(r.dni) <> 8",
    'DNI numérico que no tiene 8 dígitos.', 'Verificar el documento de identidad (puede faltar un cero inicial o ser otro tipo de documento).');
$check('FORMATO_INVALIDO', 'responsibles', 'dni',
    "SELECT r.id, r.dni AS valor FROM responsibles r WHERE r.deleted_at IS NULL AND r.dni NOT REGEXP '^[0-9]+$'",
    'Documento no numérico (código interno u otro documento).', 'Informativo: confirmar si corresponde a un carné de extranjería, código interno o un error.');
foreach (['responsibles' => 'r', 'users' => 'u'] as $tab => $al) {
    foreach ($pdo->query("SELECT {$al}.id, {$al}.email FROM `{$tab}` {$al} WHERE {$al}.deleted_at IS NULL AND {$al}.email IS NOT NULL AND {$al}.email <> ''") as $r) {
        if (filter_var($r['email'], FILTER_VALIDATE_EMAIL) === false) {
            $rows[] = ['FORMATO_INVALIDO', $tab, $r['id'], 'email', $r['email'], 'Correo electrónico con formato inválido.', 'Corregir el correo con el interesado.'];
        }
    }
}

// 6. Fechas
$dates = ['entry_date', 'acquisition_date', 'delivery_date', 'last_depreciation_date', 'discharge_date'];
foreach ($dates as $col) {
    $check('FECHA_CERO', 'assets', $col,
        "SELECT a.id, '0000-00-00' AS valor FROM assets a WHERE a.{$col} = '0000-00-00'",
        'Fecha 0000-00-00 heredada de la importación (no es una fecha real).', 'Reemplazar por la fecha real documentada o dejarla vacía (NULL) previa autorización.');
    $check('FECHA_INCOHERENTE', 'assets', $col,
        "SELECT a.id, a.{$col} AS valor FROM assets a WHERE a.{$col} > CURDATE()",
        'Fecha futura.', 'Verificar con la documentación.');
    $check('FECHA_INCOHERENTE', 'assets', $col,
        "SELECT a.id, a.{$col} AS valor FROM assets a WHERE a.{$col} > '0000-00-00' AND a.{$col} < '1900-01-01'",
        'Fecha anterior a 1900.', 'Verificar con la documentación.');
}
$check('FECHA_INCOHERENTE', 'assets', 'acquisition_date',
    "SELECT a.id, CONCAT('adquisición ', a.acquisition_date, ' > ingreso ', a.entry_date) AS valor FROM assets a
     WHERE a.acquisition_date > '0000-00-00' AND a.acquisition_date > a.entry_date",
    'La fecha de adquisición es posterior a la de ingreso.', 'Confirmar cuál de las dos es la correcta (la aplicación no lo bloquea: requiere decisión de negocio).');
$check('FECHA_INCOHERENTE', 'assets', 'delivery_date',
    "SELECT a.id, CONCAT('entrega ', a.delivery_date, ' < adquisición ', a.acquisition_date) AS valor FROM assets a
     WHERE a.delivery_date > '0000-00-00' AND a.acquisition_date > '0000-00-00' AND a.delivery_date < a.acquisition_date",
    'La fecha de entrega es anterior a la de adquisición.', 'Verificar con la documentación.');
$check('FECHA_INCOHERENTE', 'assets', 'discharge_date',
    "SELECT a.id, CONCAT('baja ', a.discharge_date, ' < ingreso ', a.entry_date) AS valor FROM assets a
     WHERE a.discharge_date > '0000-00-00' AND a.discharge_date < a.entry_date",
    'La fecha de baja es anterior a la de ingreso.', 'Verificar con la resolución de baja.');

// 7. Importes y porcentajes
foreach (['historical_cost', 'improvements', 'book_value', 'residual_value', 'accumulated_depreciation_prior', 'current_depreciation'] as $col) {
    $check('VALOR_INVALIDO', 'assets', $col,
        "SELECT a.id, a.{$col} AS valor FROM assets a WHERE a.{$col} < 0",
        'Importe negativo.', 'Verificar con contabilidad.');
}
$check('VALOR_INVALIDO', 'assets', 'net_value',
    "SELECT a.id, a.net_value AS valor FROM assets a WHERE {$activo} AND a.net_value < 0",
    'Valor neto negativo (depreciación acumulada mayor que el valor en libros).', 'Revisar el cálculo de depreciación con contabilidad.');
$check('VALOR_INVALIDO', 'assets', 'depreciation_percentage',
    'SELECT a.id, a.depreciation_percentage AS valor FROM assets a WHERE a.depreciation_percentage > 100 OR a.depreciation_percentage < 0',
    'Porcentaje de depreciación fuera de 0–100.', 'Corregir según la clase contable.');
$check('VALOR_INVALIDO', 'assets', 'useful_life',
    'SELECT a.id, a.useful_life AS valor FROM assets a WHERE a.useful_life > 100',
    'Vida útil mayor a 100 años.', 'Corregir según la clase contable.');

// 8. Estados
$check('ESTADO_INVALIDO', 'assets', 'asset_status',
    "SELECT a.id, a.asset_status AS valor FROM assets a WHERE a.asset_status NOT IN ('Bueno','Regular','Malo','Chatarra') OR a.asset_status = ''",
    'Estado de conservación vacío o fuera de la lista.', 'Constatar físicamente el bien y registrar su condición.');
$check('ESTADO_INVALIDO', 'inventory_verifications', 'asset_status',
    "SELECT v.id, v.asset_status AS valor FROM inventory_verifications v WHERE v.asset_status = ''",
    "Estado constatado vacío (antes de la migración 001 'Chatarra' se guardaba como '').", 'Volver a constatar el bien.');
$check('ESTADO_PATRIMONIAL_AMBIGUO', 'assets', 'discharge_date',
    "SELECT a.id, CONCAT_WS(' | ', a.discharge_date, a.discharge_reason, a.discharge_document) AS valor FROM assets a
     WHERE {$activo} AND ((a.discharge_date IS NOT NULL AND a.discharge_date > '0000-00-00') OR IFNULL(a.discharge_reason,'') <> '' OR IFNULL(a.discharge_document,'') <> '')",
    'Bien vigente (sin baja lógica) que tiene datos de baja registrados.', 'Decisión de negocio: confirmar si el bien fue dado de baja y registrar la baja desde la aplicación.');
$check('ESTADO_PATRIMONIAL_AMBIGUO', 'assets', 'deleted_at',
    "SELECT a.id, a.deleted_at AS valor FROM assets a
     WHERE a.deleted_at IS NOT NULL AND (a.discharge_date IS NULL OR a.discharge_date = '0000-00-00') AND IFNULL(a.discharge_reason,'') = ''",
    'Bien dado de baja en el sistema sin fecha ni motivo de baja.', 'Completar los datos de la resolución de baja.');

// 9. Duplicados (sólo se informan; no hay UNIQUE automático ni borrado)
$dups = [
    ['assets', 'custom_code', "SELECT a.id, a.custom_code AS valor FROM assets a JOIN (SELECT custom_code FROM assets GROUP BY custom_code HAVING COUNT(*) > 1) d ON d.custom_code = a.custom_code"],
    ['assets', 'serial_number', "SELECT a.id, a.serial_number AS valor FROM assets a JOIN (SELECT serial_number FROM assets WHERE deleted_at IS NULL AND serial_number NOT IN ('', 'S/N', 'SN', 'S/S', '-', 'NO TIENE', 'N/A') GROUP BY serial_number HAVING COUNT(*) > 1) d ON d.serial_number = a.serial_number WHERE {$activo}"],
    ['assets', 'previous_code', "SELECT a.id, a.previous_code AS valor FROM assets a JOIN (SELECT previous_code FROM assets WHERE deleted_at IS NULL AND IFNULL(previous_code,'') <> '' GROUP BY previous_code HAVING COUNT(*) > 1) d ON d.previous_code = a.previous_code WHERE {$activo}"],
    ['responsibles', 'dni', "SELECT r.id, r.dni AS valor FROM responsibles r JOIN (SELECT dni FROM responsibles WHERE deleted_at IS NULL GROUP BY dni HAVING COUNT(*) > 1) d ON d.dni = r.dni WHERE r.deleted_at IS NULL"],
    ['accounting_accounts', 'code', "SELECT c.id, c.code AS valor FROM accounting_accounts c JOIN (SELECT code FROM accounting_accounts WHERE deleted_at IS NULL GROUP BY code HAVING COUNT(*) > 1) d ON d.code = c.code WHERE c.deleted_at IS NULL"],
    ['asset_accounts', 'code', "SELECT c.id, c.code AS valor FROM asset_accounts c JOIN (SELECT code FROM asset_accounts WHERE deleted_at IS NULL GROUP BY code HAVING COUNT(*) > 1) d ON d.code = c.code WHERE c.deleted_at IS NULL"],
];
foreach ($dups as [$tab, $col, $sql]) {
    $check('POSIBLE_DUPLICADO', $tab, $col, $sql, "Valor de {$col} repetido en varios registros.",
        'Revisar caso por caso; no eliminar ni unificar sin autorización (pueden ser bienes distintos mal codificados).');
}

// 10. Contabilidad: asset_accounts (catálogo no usado por la aplicación) frente al plan de cuentas
$check('CONTABILIDAD_INCOMPLETA', 'asset_accounts', 'code',
    "SELECT c.id, c.code AS valor FROM asset_accounts c WHERE c.deleted_at IS NULL
     AND NOT EXISTS (SELECT 1 FROM accounting_accounts p WHERE p.code = c.code AND p.deleted_at IS NULL)",
    'La cuenta de activo no existe en el plan de cuentas (accounting_accounts).', 'Decisión contable: confirmar la cuenta vigente.');

// 11. Archivos de QR y fotos referenciados que no existen en disco
$uploads = dirname(__DIR__, 2) . '/public/assets/uploads/';
$fileOf = function (?string $p) use ($uploads): ?string {
    if ($p === null || $p === '' || ($pos = strpos($p, 'assets/uploads/')) === false) {
        return null;
    }
    return $uploads . substr($p, $pos + strlen('assets/uploads/'));
};
foreach ($pdo->query("SELECT a.id, a.qr_code, a.main_photo FROM assets a WHERE {$activo}") as $r) {
    foreach (['qr_code', 'main_photo'] as $col) {
        $f = $fileOf($r[$col]);
        if ($r[$col] !== null && $r[$col] !== '' && ($f === null || !is_file($f))) {
            $rows[] = ['ARCHIVO_FALTANTE', 'assets', $r['id'], $col, $r[$col], 'El archivo referenciado no existe en public/assets/uploads.',
                $col === 'qr_code' ? 'Regenerar el QR desde la ficha del bien.' : 'Volver a subir la foto o limpiar la referencia previa autorización.'];
        }
    }
}
foreach ($pdo->query('SELECT p.id, p.photo_path FROM asset_photos p') as $r) {
    $f = $fileOf($r['photo_path']);
    if ($f === null || !is_file($f)) {
        $rows[] = ['ARCHIVO_FALTANTE', 'asset_photos', $r['id'], 'photo_path', $r['photo_path'], 'La foto adicional no existe en disco.', 'Volver a subir la foto o retirar la referencia previa autorización.'];
    }
}

$pdo->rollBack();

// Salida
$dir = __DIR__ . '/salida';
if (!is_dir($dir) && !mkdir($dir, 0775, true)) {
    guard_fail("no se pudo crear {$dir}");
}
$file = sprintf('%s/diagnostico_calidad_%s_%s.csv', $dir, $dbName, date('Ymd_His'));
$fh = fopen($file, 'w');
fwrite($fh, "\xEF\xBB\xBF");
fputcsv($fh, ['TIPO DE PROBLEMA', 'TABLA', 'ID', 'CAMPO', 'VALOR ACTUAL', 'PROBLEMA', 'RECOMENDACIÓN'], ';');
foreach ($rows as $row) {
    fputcsv($fh, $row, ';');
}
fclose($fh);

$summary = [];
foreach ($rows as [$tipo, $tabla, , $campo]) {
    $k = "{$tipo};{$tabla};{$campo}";
    $summary[$k] = ($summary[$k] ?? 0) + 1;
}
ksort($summary);
echo "Base: {$dbName} · hallazgos: " . count($rows) . "\nCSV: {$file}\n\nTIPO;TABLA;CAMPO;CANTIDAD\n";
foreach ($summary as $k => $n) {
    echo "{$k};{$n}\n";
}
