<?php
/**
 * Fase 3 · Diagnóstico de archivos de bienes (fotos y QR). SÓLO LECTURA: no borra, no mueve y no escribe en la BD.
 *
 * Compara public/assets/uploads (y uploads/qrs) con las referencias de la base:
 *   assets.main_photo, assets.qr_code y asset_photos.photo_path.
 * Informa:
 *   - ARCHIVO_HUERFANO: archivo en disco que ningún registro referencia (p.ej. foto principal reemplazada, que no se borra
 *     automáticamente, o QR regenerado). Decidir manualmente si se conserva o se elimina.
 *   - REFERENCIA_SIN_ARCHIVO: registro que apunta a un archivo inexistente (el QR se regenera solo; las fotos no).
 *   - ARCHIVO_NO_IMAGEN: archivo en uploads que no es una imagen válida.
 *
 * Uso (por defecto sobre db_patrimonio_test; ver _guard.php para --target=real):
 *   C:\xampp\php\php.exe database/tools/diagnostico_archivos.php
 * Salida: CSV (UTF-8 con BOM, ';') en database/tools/salida/diagnostico_archivos_<bd>_<fecha>.csv y resumen por pantalla.
 */

require __DIR__ . '/_guard.php';

[$pdo, $dbName] = guard_connect($argv);
$pdo->exec('SET SESSION TRANSACTION READ ONLY');
$pdo->beginTransaction();

$uploads = dirname(__DIR__, 2) . '/public/assets/uploads';
$rel = function (?string $p): ?string {   // ruta pública → ruta relativa a uploads (qrs/x.png, asset_x.jpg)
    if ($p === null || $p === '' || ($pos = strpos($p, 'assets/uploads/')) === false) {
        return null;
    }
    return substr($p, $pos + strlen('assets/uploads/'));
};

// Referencias en la BD
$refs = [];   // relativa => [tabla, id, campo, estado]
$add = function (string $table, $id, string $field, ?string $path, string $estado) use (&$refs, $rel) {
    if ($path === null || $path === '') {
        return;
    }
    $refs[$rel($path) ?? "?{$path}"][] = [$table, $id, $field, $path, $estado];
};
foreach ($pdo->query('SELECT id, main_photo, qr_code, IF(deleted_at IS NULL, "vigente", "dado de baja") AS estado FROM assets') as $r) {
    $add('assets', $r['id'], 'main_photo', $r['main_photo'], $r['estado']);
    $add('assets', $r['id'], 'qr_code', $r['qr_code'], $r['estado']);
}
foreach ($pdo->query('SELECT p.id, p.photo_path, IF(a.deleted_at IS NULL, "vigente", "dado de baja") AS estado FROM asset_photos p JOIN assets a ON a.id = p.asset_id') as $r) {
    $add('asset_photos', $r['id'], 'photo_path', $r['photo_path'], $r['estado']);
}
$pdo->rollBack();

// Archivos en disco (sin .htaccess ni .gitkeep)
$files = [];
foreach (['', 'qrs/'] as $sub) {
    foreach (glob("{$uploads}/{$sub}*") ?: [] as $f) {
        if (is_file($f) && !in_array(basename($f), ['.htaccess', '.gitkeep'], true)) {
            $files[$sub . basename($f)] = $f;
        }
    }
}

$rows = [];
foreach ($files as $relPath => $f) {
    $info = @getimagesize($f);
    if (!$info) {
        $rows[] = ['ARCHIVO_NO_IMAGEN', $relPath, filesize($f), date('Y-m-d H:i', filemtime($f)), '', '', 'El archivo no es una imagen válida.', 'Revisar su origen; no lo sirve ninguna vista.'];
    }
    if (!isset($refs[$relPath])) {
        $rows[] = ['ARCHIVO_HUERFANO', $relPath, filesize($f), date('Y-m-d H:i', filemtime($f)), '', '',
            'Ningún bien ni foto adicional lo referencia (foto reemplazada, QR regenerado o alta revertida).',
            'Conservar o eliminar manualmente previa verificación; la aplicación no lo borra.'];
    }
}
foreach ($refs as $relPath => $list) {
    if (!isset($files[$relPath])) {
        foreach ($list as [$table, $id, $field, $path, $estado]) {
            $rows[] = ['REFERENCIA_SIN_ARCHIVO', $path, '', '', "{$table}#{$id}.{$field}", $estado,
                'El registro apunta a un archivo que no existe.',
                $field === 'qr_code' ? 'Se regenera solo al abrir el detalle, la ficha o la etiqueta del bien.' : 'Volver a subir la foto desde la edición del bien.'];
        }
    }
}

$dir = __DIR__ . '/salida';
if (!is_dir($dir) && !mkdir($dir, 0775, true)) {
    guard_fail("no se pudo crear {$dir}");
}
$out = sprintf('%s/diagnostico_archivos_%s_%s.csv', $dir, $dbName, date('Ymd_His'));
$fh = fopen($out, 'w');
fwrite($fh, "\xEF\xBB\xBF");
fputcsv($fh, ['TIPO', 'ARCHIVO', 'BYTES', 'MODIFICADO', 'REGISTRO', 'ESTADO DEL BIEN', 'PROBLEMA', 'RECOMENDACIÓN'], ';');
foreach ($rows as $r) {
    fputcsv($fh, $r, ';');
}
fclose($fh);

$byType = array_count_values(array_column($rows, 0));
ksort($byType);
printf("Base: %s · archivos en disco: %d · referencias en BD: %d · hallazgos: %d\nCSV: %s\n", $dbName, count($files),
    array_sum(array_map('count', $refs)), count($rows), $out);
foreach ($byType as $t => $n) {
    echo "{$t};{$n}\n";
}
