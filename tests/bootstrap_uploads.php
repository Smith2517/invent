<?php
/**
 * Carpeta de ARCHIVOS de las pruebas (fotos y QR que la aplicación genera durante una prueba), FUERA del proyecto.
 * Los runners (smoke_runner.php, mobile/mobile_runner.php, mobile/servidor_e2e.php) definen UPLOADS_DIR con esta
 * carpeta ANTES de cargar app/Config/Config.php; así ninguna prueba escribe, sobrescribe ni borra archivos de
 * public/assets/uploads. Las pruebas usan la misma función para revisar o limpiar lo que crearon.
 *   INVENT_TEST_UPLOADS_DIR (opcional): otra carpeta temporal. Nunca puede estar dentro de public/.
 */
function test_uploads_dir(): string
{
    $dir = getenv('INVENT_TEST_UPLOADS_DIR') ?: sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'invent_test_uploads';
    if (!is_dir($dir . DIRECTORY_SEPARATOR . 'qrs')) {
        @mkdir($dir . DIRECTORY_SEPARATOR . 'qrs', 0700, true);
    }
    $real = realpath($dir);
    $public = realpath(dirname(__DIR__) . '/public');
    $norm = fn($p) => strtolower(rtrim(str_replace('\\', '/', (string)$p), '/')) . '/';
    if ($real === false || ($public !== false && str_starts_with($norm($real), $norm($public)))) {
        fwrite(STDERR, "ABORTADO: la carpeta de archivos de prueba no existe o está dentro de public/ ({$dir}).\n");
        exit(4);
    }
    return str_replace('\\', '/', $real);
}

/**
 * Carpeta temporal para los CSV de database/tools/conciliacion_fase9.php durante las pruebas (variable
 * CONCILIACION_SALIDA_DIR, que heredan los procesos hijos). Antes quedaban en database/tools/salida/ del proyecto.
 */
function test_tool_output_dir(): string
{
    $dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'invent_test_salida';
    if (!is_dir($dir)) {
        @mkdir($dir, 0700, true);
    }
    putenv('CONCILIACION_SALIDA_DIR=' . $dir);
    return $dir;
}
