<?php
/**
 * Escanea columnas de texto en busca de codificación corrupta (mojibake) y reporta charset/collation.
 *
 * SÓLO LECTURA: sesión READ ONLY dentro de una transacción que se revierte. No modifica datos.
 * La conexión es la misma de la app (App\Core\Database con DB_CHARSET de Config.php).
 *
 * Uso:
 *   php database/tools/escanear_mojibake.php --db=db_patrimonio_test
 *   php database/tools/escanear_mojibake.php --db=db_patrimonio_test --out=database/tools/salida
 *
 * Genera en --out (por defecto database/tools/salida/, ignorada por git porque puede contener datos personales):
 *   mojibake_hallazgos.csv   tabla;columna;id;patron;posicion;fragmento;hex_fragmento;utf8_valido
 *   mojibake_charset.csv     ambito;tabla;columna;charset;collation  (tablas, columnas de texto y conexión)
 */

if (PHP_SAPI !== 'cli') {
    exit("Sólo se ejecuta desde la línea de comandos.\n");
}

$opts = ['db' => null, 'out' => null];
foreach (array_slice($argv, 1) as $arg) {
    if (preg_match('/^--(db|out)=(.+)$/', $arg, $m)) {
        $opts[$m[1]] = $m[2];
    }
}
$root = dirname(__DIR__, 2);
$outDir = $opts['out'] ?? ($root . '/database/tools/salida');

if ($opts['db'] !== null) {
    if (!preg_match('/^[A-Za-z0-9_]+$/', $opts['db'])) {
        exit("Nombre de base de datos no válido.\n");
    }
    // Config.php no redefine una constante ya definida
    error_reporting(E_ALL & ~E_WARNING);
    define('DB_NAME', $opts['db']);
}
$_SERVER['HTTP_HOST'] = $_SERVER['HTTP_HOST'] ?? 'localhost';
require_once $root . '/app/Config/Config.php';
spl_autoload_register(function ($class) use ($root) {
    if (strncmp('App\\', $class, 4) === 0) {
        $file = $root . '/app/' . str_replace('\\', '/', substr($class, 4)) . '.php';
        if (is_file($file)) {
            require_once $file;
        }
    }
});

$db = App\Core\Database::getConnection();
$db->exec('SET SESSION TRANSACTION READ ONLY');
$db->beginTransaction();
$schema = $db->query('SELECT DATABASE()')->fetchColumn();

// Tablas: bienes, responsables y catálogos
$tables = ['assets', 'responsibles', 'groups', 'subgroups', 'offices', 'locations', 'funding_sources',
           'cost_centers', 'accounting_accounts', 'asset_accounts', 'sunass_classes', 'discharge_reasons'];

// Patrones de mojibake. Se reporta el patrón: la revisión final es humana.
$patterns = [
    'Ã'        => '/Ã./u',                    // UTF-8 leído como latin1 (Ã³, Ã±, Ã‰ ...)
    'Â'        => '/Â[\x{0080}-\x{00BF}]/u',  // UTF-8 doble (Â°, Â¿, Â·)
    'à'        => '/à/u',                     // cp850 Ó (0xE0) leído como latin1
    '¥'        => '/¥/u',                     // cp850 Ñ (0xA5)
    '¤'        => '/¤/u',                     // cp850 ñ (0xA4)
    '¢'        => '/¢/u',                     // cp850 ó (0xA2)
    '¡ entre letras' => '/\p{L}¡\p{L}/u',       // cp850 í (0xA1); ¡ legítimo sólo va al inicio de frase
    '£'        => '/£/u',                     // cp850 ú (0xA3)
    'cp850/437 (otros)' => '/[‚ƒ„…†‡ˆ‰Š‹Œ]/u',  // é, â, ä, à… de cp850 vistos como windows-1252
    'caja ┬├─│' => '/[\x{2500}-\x{257F}]/u',  // caracteres de dibujo de cajas (cp437/850)
    '�'        => '/\x{FFFD}/u',              // carácter de reemplazo
    'control'  => '/[\x{0080}-\x{009F}]/u',   // controles C1 (bytes 0x80-0x9F mal decodificados)
];

if (!is_dir($outDir) && !mkdir($outDir, 0700, true)) {
    exit("No se pudo crear {$outDir}\n");
}
$findingsFile = $outDir . '/mojibake_hallazgos.csv';
$charsetFile  = $outDir . '/mojibake_charset.csv';

// --- Charset / collation -------------------------------------------------------------
$cs = fopen($charsetFile, 'w');
fwrite($cs, "\xEF\xBB\xBF");
fputcsv($cs, ['ambito', 'tabla', 'columna', 'charset', 'collation'], ';');

foreach ($db->query("SHOW VARIABLES WHERE Variable_name IN
    ('character_set_client','character_set_connection','character_set_results','character_set_database','character_set_server','collation_connection','collation_database','collation_server')") as $v) {
    $isColl = strpos($v['Variable_name'], 'collation') === 0;
    fputcsv($cs, ['conexion_app', '', $v['Variable_name'], $isColl ? '' : $v['Value'], $isColl ? $v['Value'] : ''], ';');
}
fputcsv($cs, ['config', '', 'Database.php DSN charset (DB_CHARSET)', DB_CHARSET, ''], ';');

$in = implode(',', array_fill(0, count($tables), '?'));
$st = $db->prepare("SELECT t.TABLE_NAME, c.CHARACTER_SET_NAME, t.TABLE_COLLATION
                    FROM information_schema.TABLES t
                    JOIN information_schema.COLLATION_CHARACTER_SET_APPLICABILITY c ON c.COLLATION_NAME = t.TABLE_COLLATION
                    WHERE t.TABLE_SCHEMA = ? AND t.TABLE_NAME IN ($in) ORDER BY t.TABLE_NAME");
$st->execute(array_merge([$schema], $tables));
foreach ($st as $r) {
    fputcsv($cs, ['tabla', $r['TABLE_NAME'], '', $r['CHARACTER_SET_NAME'], $r['TABLE_COLLATION']], ';');
}

$st = $db->prepare("SELECT TABLE_NAME, COLUMN_NAME, CHARACTER_SET_NAME, COLLATION_NAME
                    FROM information_schema.COLUMNS
                    WHERE TABLE_SCHEMA = ? AND TABLE_NAME IN ($in) AND DATA_TYPE IN ('char','varchar','tinytext','text','mediumtext','longtext')
                    ORDER BY TABLE_NAME, ORDINAL_POSITION");
$st->execute(array_merge([$schema], $tables));
$textColumns = [];
foreach ($st as $r) {
    $textColumns[$r['TABLE_NAME']][] = $r['COLUMN_NAME'];
    fputcsv($cs, ['columna', $r['TABLE_NAME'], $r['COLUMN_NAME'], $r['CHARACTER_SET_NAME'], $r['COLLATION_NAME']], ';');
}
fclose($cs);

// --- Escaneo de datos ---------------------------------------------------------------
$fh = fopen($findingsFile, 'w');
fwrite($fh, "\xEF\xBB\xBF");
fputcsv($fh, ['tabla', 'columna', 'id', 'patron', 'posicion', 'fragmento', 'hex_fragmento', 'utf8_valido'], ';');

$summary = [];
$scanned = 0;
foreach ($tables as $table) {
    if (empty($textColumns[$table])) {
        continue;
    }
    $cols = $textColumns[$table];
    $select = '`id`, ' . implode(', ', array_map(fn($c) => "`{$c}`", $cols));
    foreach ($db->query("SELECT {$select} FROM `{$table}`") as $row) {
        foreach ($cols as $col) {
            $val = $row[$col];
            if ($val === null || $val === '') {
                continue;
            }
            $scanned++;
            $valid = mb_check_encoding($val, 'UTF-8');
            $hits = [];
            if (!$valid) {
                $hits[] = ['UTF-8 inválido', 0];
            } else {
                foreach ($patterns as $name => $re) {
                    if (preg_match($re, $val, $m, PREG_OFFSET_CAPTURE)) {
                        $hits[] = [$name, mb_strlen(substr($val, 0, $m[0][1]), 'UTF-8')];
                    }
                }
            }
            foreach ($hits as [$name, $pos]) {
                $frag = $valid ? mb_substr($val, max(0, $pos - 15), 40, 'UTF-8') : substr($val, 0, 40);
                fputcsv($fh, [$table, $col, $row['id'], $name, $pos, $frag, bin2hex($frag), $valid ? 'sí' : 'no'], ';');
                $key = "{$table}.{$col} [{$name}]";
                $summary[$key] = ($summary[$key] ?? 0) + 1;
            }
        }
    }
}
fclose($fh);
$db->rollBack();

fwrite(STDERR, "Base: {$schema} · celdas de texto revisadas: {$scanned}\n");
fwrite(STDERR, "Hallazgos: " . array_sum($summary) . ($summary ? '' : ' (ninguno)') . "\n");
ksort($summary);
foreach ($summary as $k => $n) {
    fwrite(STDERR, sprintf("  %-55s %d\n", $k, $n));
}
fwrite(STDERR, "CSV: {$findingsFile}\n     {$charsetFile}\n");
