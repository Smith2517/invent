<?php
/**
 * HA-02 · Corrige texto con codificación corrupta (mojibake) usando un MAPEO EXPLÍCITO por id.
 *
 * No busca ni adivina: sólo toca las celdas listadas abajo y sólo si su valor actual es EXACTAMENTE "antes".
 *   - valor actual = "antes"   → se corrige a "despues"
 *   - valor actual = "despues" → ya corregido, se omite
 *   - cualquier otro valor     → se ABORTA todo (nada se escribe) para revisar a mano
 *
 * Modos:
 *   php database/tools/corregir_mojibake.php --db=db_patrimonio_test                 (dry-run, por defecto)
 *   php database/tools/corregir_mojibake.php --db=db_patrimonio_test --apply --confirmo-respaldo
 *   php database/tools/corregir_mojibake.php --db=db_patrimonio_test --revertir --apply --confirmo-respaldo
 *
 * --apply escribe dentro de UNA transacción y registra cada cambio en audit_logs (acción
 * CORRECCION_MOJIBAKE / REVERSION_MOJIBAKE) con el valor antes/después. --confirmo-respaldo es obligatorio
 * para escribir: declara que existe un respaldo de la BD tomado justo antes.
 * Sin --db usa DB_NAME de .env. NO ejecutar contra la BD real sin autorización.
 */

if (PHP_SAPI !== 'cli') {
    exit("Sólo se ejecuta desde la línea de comandos.\n");
}

// tabla, id, columna, antes (valor corrupto exacto), despues (valor corregido)
// Origen: database/tools/escanear_mojibake.php sobre db_patrimonio_test (01/10/2026): 45 celdas en 44 registros.
// Patrón cp850/cp437 leído como latin1/cp1252: ¡→í, ¢→ó, ¥→Ñ, à→Ó, U+0085→Ó.
const MAPEO = [
    ['assets', 44, 'type', 'REMODELACION DE LA LINEA DE IMPULSIàN; EN LA RED D', 'REMODELACION DE LA LINEA DE IMPULSIÓN; EN LA RED D'],
    ['assets', 475, 'type', "LECTOR OPTICOS (C\u{0085}DIGO DE BARRAS)", 'LECTOR OPTICOS (CÓDIGO DE BARRAS)'],
    ['assets', 517, 'type', 'MOTOGUADA¥A STHIL', 'MOTOGUADAÑA STHIL'],
    ['assets', 518, 'type', 'MOTOGUADA¥A STHIL', 'MOTOGUADAÑA STHIL'],
    ['assets', 28, 'characteristics', "RIOJA - AMPLIACI\u{0085}N", 'RIOJA - AMPLIACIÓN'],
    ['cost_centers', 12, 'debit_account_desc', 'Log¡stica (Adquisici¢n de bienes, vigila', 'Logística (Adquisición de bienes, vigila'],
    ['cost_centers', 17, 'debit_account_desc', 'Log¡stica (Adquisici¢n de bienes, vigila', 'Logística (Adquisición de bienes, vigila'],
    ['cost_centers', 24, 'debit_account_desc', 'Pozos de Observaci¢n', 'Pozos de Observación'],
    ['cost_centers', 26, 'debit_account_desc', 'Facturaci¢n', 'Facturación'],
    ['cost_centers', 40, 'debit_account_desc', 'Conducci¢n de agua cruda', 'Conducción de agua cruda'],
    ['cost_centers', 41, 'debit_account_desc', 'Conducci¢n de agua potable', 'Conducción de agua potable'],
    ['cost_centers', 42, 'debit_account_desc', 'Linea de implusi¢n', 'Linea de implusión'],
    ['cost_centers', 47, 'debit_account_desc', 'Operaci¢n y Mantenimiento', 'Operación y Mantenimiento'],
    // Ampliación (patrón ¡ = í de cp850, detectado al agregar "¡ entre letras" al escáner)
    ['assets', 184, 'asset_account_desc', 'Veh¡culos motorizados', 'Vehículos motorizados'],
    ['assets', 185, 'asset_account_desc', 'Veh¡culos motorizados', 'Vehículos motorizados'],
    ['assets', 186, 'asset_account_desc', 'Veh¡culos motorizados', 'Vehículos motorizados'],
    ['assets', 187, 'asset_account_desc', 'Veh¡culos motorizados', 'Vehículos motorizados'],
    ['assets', 188, 'asset_account_desc', 'Veh¡culos motorizados', 'Vehículos motorizados'],
    ['assets', 189, 'asset_account_desc', 'Veh¡culos motorizados', 'Vehículos motorizados'],
    ['assets', 190, 'asset_account_desc', 'Veh¡culos motorizados', 'Vehículos motorizados'],
    ['assets', 191, 'asset_account_desc', 'Veh¡culos motorizados', 'Vehículos motorizados'],
    ['assets', 192, 'asset_account_desc', 'Veh¡culos motorizados', 'Vehículos motorizados'],
    ['assets', 193, 'asset_account_desc', 'Veh¡culos motorizados', 'Vehículos motorizados'],
    ['assets', 194, 'asset_account_desc', 'Veh¡culos motorizados', 'Vehículos motorizados'],
    ['assets', 195, 'asset_account_desc', 'Veh¡culos motorizados', 'Vehículos motorizados'],
    ['assets', 196, 'asset_account_desc', 'Veh¡culos motorizados', 'Vehículos motorizados'],
    ['assets', 197, 'asset_account_desc', 'Veh¡culos motorizados', 'Vehículos motorizados'],
    ['assets', 198, 'asset_account_desc', 'Veh¡culos motorizados', 'Vehículos motorizados'],
    ['assets', 199, 'asset_account_desc', 'Veh¡culos motorizados', 'Vehículos motorizados'],
    ['assets', 200, 'asset_account_desc', 'Veh¡culos motorizados', 'Vehículos motorizados'],
    ['assets', 201, 'asset_account_desc', 'Veh¡culos motorizados', 'Vehículos motorizados'],
    ['assets', 202, 'asset_account_desc', 'Veh¡culos motorizados', 'Vehículos motorizados'],
    ['assets', 203, 'asset_account_desc', 'Veh¡culos motorizados', 'Vehículos motorizados'],
    ['assets', 204, 'asset_account_desc', 'Veh¡culos motorizados', 'Vehículos motorizados'],
    ['assets', 205, 'asset_account_desc', 'Veh¡culos no motorizados', 'Vehículos no motorizados'],
    ['cost_centers', 5, 'debit_account_desc', 'Auditor¡a Interna', 'Auditoría Interna'],
    ['cost_centers', 6, 'debit_account_desc', 'Auditor¡a Externa', 'Auditoría Externa'],
    ['cost_centers', 7, 'debit_account_desc', 'Asesor¡a Legal', 'Asesoría Legal'],
    ['cost_centers', 8, 'debit_account_desc', 'Asesor¡a Legal', 'Asesoría Legal'],
    ['cost_centers', 19, 'debit_account_desc', 'Ingenier¡a (Gerencia de ingenier¡a, proy', 'Ingeniería (Gerencia de ingeniería, proy'],
    ['cost_centers', 20, 'debit_account_desc', 'Ingenier¡a (Gerencia de ingenier¡a, proy', 'Ingeniería (Gerencia de ingeniería, proy'],
    ['cost_centers', 23, 'debit_account_desc', 'Ingenier¡a (Gerencia de ingenier¡a, proy', 'Ingeniería (Gerencia de ingeniería, proy'],
    ['cost_centers', 33, 'debit_account_desc', 'Agua de r¡o', 'Agua de río'],
    ['cost_centers', 34, 'debit_account_desc', 'Agua de r¡o', 'Agua de río'],
    ['cost_centers', 35, 'debit_account_desc', 'Agua de r¡o', 'Agua de río'],
];
const TOOL = 'database/tools/corregir_mojibake.php';

$args = array_slice($argv, 1);
$apply   = in_array('--apply', $args, true);
$revert  = in_array('--revertir', $args, true);
$confirm = in_array('--confirmo-respaldo', $args, true);
$dbName  = null;
foreach ($args as $a) {
    if (strpos($a, '--db=') === 0) {
        $dbName = substr($a, 5);
    }
}
if ($apply && !$confirm) {
    exit("Para escribir se requiere --confirmo-respaldo (declara que hay un respaldo reciente de la BD).\n");
}

$root = dirname(__DIR__, 2);
require_once $root . '/app/Core/Env.php';
\App\Core\Env::load($root . '/.env');
$dbName = $dbName ?? (getenv('DB_NAME') ?: 'db_patrimonio');
if (!preg_match('/^[A-Za-z0-9_]+$/', $dbName)) {
    exit("Nombre de base de datos no válido.\n");
}
$pdo = new PDO(
    sprintf('mysql:host=%s;dbname=%s;charset=utf8mb4', getenv('DB_HOST') ?: 'localhost', $dbName),
    getenv('DB_USER') ?: 'root',
    getenv('DB_PASS') !== false ? getenv('DB_PASS') : '',
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
);

$modo = $revert ? 'REVERSIÓN' : 'CORRECCIÓN';
printf("Base: %s · modo: %s · %s\n\n", $dbName, $modo, $apply ? 'APLICAR' : 'DRY-RUN (no escribe)');

$plan = [];
$abort = false;
foreach (MAPEO as [$table, $id, $col, $before, $after]) {
    [$from, $to] = $revert ? [$after, $before] : [$before, $after];
    $current = $pdo->query("SELECT `{$col}` FROM `{$table}` WHERE id = " . (int)$id)->fetchColumn();
    if ($current === false) {
        $estado = 'NO EXISTE';
        $abort = true;
    } elseif ($current === $from) {
        $estado = 'CAMBIAR';
        $plan[] = [$table, $id, $col, $from, $to];
    } elseif ($current === $to) {
        $estado = 'YA ESTÁ';
    } else {
        $estado = 'DISTINTO (revisar)';
        $abort = true;
    }
    printf("%-18s %-13s id=%-5d %-19s %s\n   antes : %s\n   despues: %s\n",
        $estado, $table, $id, $col, '', json_encode($from, JSON_UNESCAPED_UNICODE), json_encode($to, JSON_UNESCAPED_UNICODE));
}

printf("\nCeldas a cambiar: %d de %d.%s\n", count($plan), count(MAPEO), $abort ? ' HAY CELDAS NO ESPERADAS: no se escribe nada.' : '');
if ($abort) {
    exit(1);
}
if (!$apply || !$plan) {
    echo $apply ? "Nada que hacer.\n" : "Dry-run: no se escribió nada. Use --apply --confirmo-respaldo para aplicar.\n";
    exit(0);
}

$pdo->beginTransaction();
try {
    $log = $pdo->prepare("INSERT INTO audit_logs (user_id, action, module, affected_table, affected_record_id, ip_address, user_agent, details)
                          VALUES (NULL, :action, 'Mantenimiento', :tbl, :id, 'cli', :ua, :details)");
    foreach ($plan as [$table, $id, $col, $from, $to]) {
        $upd = $pdo->prepare("UPDATE `{$table}` SET `{$col}` = :to WHERE id = :id AND `{$col}` = :from");
        $upd->execute(['to' => $to, 'id' => $id, 'from' => $from]);
        if ($upd->rowCount() !== 1) {
            throw new RuntimeException("La celda {$table}.{$col} id={$id} cambió durante la ejecución");
        }
        $log->execute([
            'action'  => $revert ? 'REVERSION_MOJIBAKE' : 'CORRECCION_MOJIBAKE',
            'tbl'     => $table,
            'id'      => $id,
            'ua'      => TOOL,
            'details' => json_encode(['columna' => $col, 'antes' => $from, 'despues' => $to, 'hallazgo' => 'HA-02', 'herramienta' => TOOL], JSON_UNESCAPED_UNICODE),
        ]);
    }
    $pdo->commit();
    printf("Aplicado (%s): %d celdas modificadas y %d registros en audit_logs.\n", $modo, count($plan), count($plan));
} catch (Throwable $e) {
    $pdo->rollBack();
    fwrite(STDERR, "ERROR, se revirtió la transacción: " . $e->getMessage() . "\n");
    exit(1);
}
