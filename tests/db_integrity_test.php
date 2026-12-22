<?php
/**
 * Fase 2 · Integridad referencial y migraciones. Contra db_patrimonio_test (directo por PDO).
 *   php tests/db_integrity_test.php
 * Cada intento de escritura se hace dentro de una transacción que se revierte: la copia no cambia.
 * Además compara (sólo lectura de information_schema) que la BD real tenga el mismo esquema migrado.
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
$one = function (string $sql, array $p = []) use ($pdo) { $s = $pdo->prepare($sql); $s->execute($p); return $s->fetchColumn(); };

/** Ejecuta $sql dentro de una transacción revertida; devuelve el código de error MySQL (0 si no falló) */
$tryWrite = function (string $sql, array $before = []) use ($pdo): int {
    $pdo->beginTransaction();
    try {
        foreach ($before as $b) {
            $pdo->exec($b);
        }
        $pdo->exec($sql);
        return 0;
    } catch (PDOException $e) {
        return (int)($e->errorInfo[1] ?? -1);
    } finally {
        $pdo->rollBack();
    }
};

$expectedFk = [
    'fk_campaigns_created_by' => ['inventory_campaigns', 'created_by', 'users'],
    'fk_verif_campaign'       => ['inventory_verifications', 'campaign_id', 'inventory_campaigns'],
    'fk_verif_asset'          => ['inventory_verifications', 'asset_id', 'assets'],
    'fk_verif_office'         => ['inventory_verifications', 'office_id', 'offices'],
    'fk_verif_responsible'    => ['inventory_verifications', 'responsible_id', 'responsibles'],
    'fk_verif_verified_by'    => ['inventory_verifications', 'verified_by', 'users'],
    'fk_assets_created_by'    => ['assets', 'created_by', 'users'],
];
$fkSql = "SELECT k.CONSTRAINT_NAME, k.TABLE_NAME, k.COLUMN_NAME, k.REFERENCED_TABLE_NAME, r.DELETE_RULE, r.UPDATE_RULE
          FROM information_schema.KEY_COLUMN_USAGE k
          JOIN information_schema.REFERENTIAL_CONSTRAINTS r ON r.CONSTRAINT_SCHEMA = k.CONSTRAINT_SCHEMA AND r.CONSTRAINT_NAME = k.CONSTRAINT_NAME
          WHERE k.CONSTRAINT_SCHEMA = :db AND k.CONSTRAINT_NAME LIKE 'fk\\_%'";
$colSql = "SELECT CONCAT(TABLE_NAME, '.', COLUMN_NAME), COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = :db
           AND ((TABLE_NAME = 'assets' AND COLUMN_NAME = 'type')
             OR (TABLE_NAME = 'inventory_verifications' AND COLUMN_NAME IN ('asset_status', 'asset_id', 'office_id', 'responsible_id', 'verified_by'))
             OR (TABLE_NAME = 'inventory_campaigns' AND COLUMN_NAME = 'created_by'))";
$expectedCols = [
    'assets.type' => 'varchar(255)',
    // Fase 9 (migración 008): + 'Para Reparación' y 'Para Baja'
    'inventory_verifications.asset_status' => "enum('Bueno','Regular','Malo','Chatarra','Para Reparación','Para Baja','Nuevo')",   // + 'Nuevo': migración 013 (Fase 15)
    'inventory_verifications.asset_id' => 'int(10) unsigned', 'inventory_verifications.office_id' => 'int(10) unsigned',
    'inventory_verifications.responsible_id' => 'int(10) unsigned', 'inventory_verifications.verified_by' => 'int(10) unsigned',
    'inventory_campaigns.created_by' => 'int(10) unsigned',
];

foreach (['db_patrimonio_test' => 'copia', 'db_patrimonio' => 'BD real'] as $db => $label) {
    $s = $pdo->prepare($fkSql);
    $s->execute(['db' => $db]);
    $fks = [];
    foreach ($s as $r) {
        $fks[$r['CONSTRAINT_NAME']] = $r;
    }
    foreach ($expectedFk as $name => [$t, $c, $ref]) {
        $f = $fks[$name] ?? null;
        check("[{$label}] FK {$name} ({$t}.{$c} → {$ref}) RESTRICT/RESTRICT", $f && $f['TABLE_NAME'] === $t && $f['COLUMN_NAME'] === $c
            && $f['REFERENCED_TABLE_NAME'] === $ref && $f['DELETE_RULE'] === 'RESTRICT' && $f['UPDATE_RULE'] === 'RESTRICT');
    }
    $s = $pdo->prepare($colSql);
    $s->execute(['db' => $db]);
    $cols = $s->fetchAll(PDO::FETCH_KEY_PAIR);
    ksort($cols);
    ksort($expectedCols);
    check("[{$label}] migraciones 001, 002 y 004 aplicadas (tipos de columnas)", $cols === $expectedCols, json_encode(array_diff_assoc($expectedCols, $cols)));
}

// Huérfanos: la base debe rechazarlos (1452) en vez de guardarlos
$camp = (int)$one('SELECT id FROM inventory_campaigns ORDER BY id LIMIT 1');
$asset = (int)$one('SELECT id FROM assets ORDER BY id LIMIT 1');
check('precondición: hay una campaña y un bien en la copia', $camp > 0 && $asset > 0);
$ins = function (array $over) use ($camp, $asset): string {
    $v = array_merge(['campaign_id' => $camp, 'asset_id' => $asset, 'office_id' => 'NULL', 'responsible_id' => 'NULL', 'verified_by' => 'NULL'], $over);
    return 'INSERT INTO inventory_verifications (' . implode(', ', array_keys($v)) . ', found, asset_status) VALUES (' . implode(', ', $v) . ", 1, 'Bueno')";
};
$orphans = ['campaña inexistente' => ['campaign_id' => 999999], 'bien inexistente' => ['asset_id' => 999999], 'oficina inexistente' => ['office_id' => 999999],
            'responsable inexistente' => ['responsible_id' => 999999], 'usuario inexistente' => ['verified_by' => 999999]];
foreach ($orphans as $label => $over) {
    $code = $tryWrite($ins($over));
    check("verificación con {$label} → rechazada por FK (1452)", $code === 1452, "código {$code}");
}
check('verificación válida → se acepta (dentro de transacción revertida)', $tryWrite($ins([])) === 0);
$code = $tryWrite("INSERT INTO inventory_campaigns (year, title, status, start_date, created_by) VALUES (2096, 'PRUEBA FK', 'OPEN', '2096-01-01', 999999)");
check('campaña con creador inexistente → rechazada por FK (1452)', $code === 1452, "código {$code}");
$code = $tryWrite("UPDATE assets SET created_by = 999999 WHERE id = {$asset}");
check('bien con registrador inexistente → rechazado por FK (1452)', $code === 1452, "código {$code}");

// RESTRICT: no se puede borrar físicamente un padre con hijos (1451), ni hay borrado en cascada
$code = $tryWrite("DELETE FROM inventory_campaigns WHERE id = {$camp}", [$ins([])]);
check('borrar una campaña con verificaciones → impedido (1451, sin CASCADE)', $code === 1451, "código {$code}");
// se quitan antes (dentro de la misma transacción revertida) los movimientos del bien, para que sólo actúe la FK nueva
$code = $tryWrite("DELETE FROM assets WHERE id = {$asset}", ["DELETE FROM movements WHERE asset_id = {$asset}", $ins([])]);
check('borrar físicamente un bien verificado → impedido (1451)', $code === 1451, "código {$code}");
$creator = (int)$one('SELECT created_by FROM assets WHERE created_by IS NOT NULL LIMIT 1');
if ($creator) {
    $code = $tryWrite("DELETE FROM users WHERE id = {$creator}", ["DELETE FROM movements WHERE created_by = {$creator}"]);
    check('borrar físicamente un usuario que registró bienes → impedido (1451)', $code === 1451, "código {$code}");
}

// Huérfanos existentes: ninguno
$orphanSql = [
    'inventory_verifications.campaign_id' => 'SELECT COUNT(*) FROM inventory_verifications v LEFT JOIN inventory_campaigns c ON c.id = v.campaign_id WHERE c.id IS NULL',
    'inventory_verifications.asset_id' => 'SELECT COUNT(*) FROM inventory_verifications v LEFT JOIN assets a ON a.id = v.asset_id WHERE a.id IS NULL',
    'inventory_verifications.verified_by' => 'SELECT COUNT(*) FROM inventory_verifications v LEFT JOIN users u ON u.id = v.verified_by WHERE v.verified_by IS NOT NULL AND u.id IS NULL',
    'assets.created_by' => 'SELECT COUNT(*) FROM assets a LEFT JOIN users u ON u.id = a.created_by WHERE a.created_by IS NOT NULL AND u.id IS NULL',
];
foreach ($orphanSql as $label => $sql) {
    check("sin huérfanos en {$label}", (int)$one($sql) === 0);
}
check('final: transacciones revertidas (sin campaña 2096)', (int)$one('SELECT COUNT(*) FROM inventory_campaigns WHERE year = 2096') === 0);

echo $fails ? "\n{$fails} FALLA(S)\n" : "\nTodas las pruebas de integridad de la BD OK\n";
exit($fails ? 1 : 0);
