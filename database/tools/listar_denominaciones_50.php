<?php
/**
 * §1.9 · Lista en CSV los bienes cuya denominación (assets.type) mide exactamente 50 caracteres,
 * es decir, probablemente truncada por la importación desde Excel cuando la columna era VARCHAR(50).
 *
 * SÓLO LECTURA: abre una transacción READ ONLY y no escribe en la base de datos.
 *
 * Uso:
 *   php database/tools/listar_denominaciones_50.php                       (BD de .env)
 *   php database/tools/listar_denominaciones_50.php --db=db_patrimonio_test
 *   php database/tools/listar_denominaciones_50.php > denominaciones_50.csv
 *
 * Salida (UTF-8 con BOM, separador ';' para Excel): id;codigo_patrimonial;estado_registro;longitud;denominacion
 */

if (PHP_SAPI !== 'cli') {
    exit("Sólo se ejecuta desde la línea de comandos.\n");
}

$root = dirname(__DIR__, 2);
require_once $root . '/app/Core/Env.php';
\App\Core\Env::load($root . '/.env');

$dbName = getenv('DB_NAME') ?: 'db_patrimonio';
foreach ($argv as $arg) {
    if (strpos($arg, '--db=') === 0) {
        $dbName = substr($arg, 5);
    }
}
if (!preg_match('/^[A-Za-z0-9_]+$/', $dbName)) {
    fwrite(STDERR, "Nombre de base de datos no válido.\n");
    exit(2);
}

$pdo = new PDO(
    sprintf('mysql:host=%s;dbname=%s;charset=utf8mb4', getenv('DB_HOST') ?: 'localhost', $dbName),
    getenv('DB_USER') ?: 'root',
    getenv('DB_PASS') !== false ? getenv('DB_PASS') : '',
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
);
$pdo->exec('SET SESSION TRANSACTION READ ONLY');
$pdo->beginTransaction();

$stmt = $pdo->query("
    SELECT id, custom_code,
           IF(deleted_at IS NULL, 'activo', 'dado de baja') AS estado_registro,
           CHAR_LENGTH(type) AS longitud, type
    FROM assets
    WHERE CHAR_LENGTH(type) = 50
    ORDER BY custom_code
");

$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF");
fputcsv($out, ['id', 'codigo_patrimonial', 'estado_registro', 'longitud', 'denominacion'], ';');   // Fase 14: sin codigo_anterior (columna eliminada)
$n = 0;
foreach ($stmt as $row) {
    fputcsv($out, array_values($row), ';');
    $n++;
}
fclose($out);
$pdo->rollBack();

fwrite(STDERR, "Base: {$dbName} · bienes con denominación de 50 caracteres: {$n}\n");
