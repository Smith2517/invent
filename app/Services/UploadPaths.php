<?php

namespace App\Services;

/**
 * Ruta física de los archivos subidos o generados (fotos y QR). Se guardan en UPLOADS_DIR, que en producción es
 * public/assets/uploads (Config.php). Las pruebas la redefinen ANTES de cargar Config.php para escribir en una carpeta
 * temporal fuera del proyecto. En la base se siguen guardando las rutas públicas de siempre (/public/assets/uploads/…).
 */
final class UploadPaths
{
    private const PUBLIC_PREFIX = '/assets/uploads';

    /** Archivo físico de una ruta pública guardada en la base (p. ej. /public/assets/uploads/qrs/x.png) */
    public static function file(string $publicPath): string
    {
        // Las rutas guardadas llevan el prefijo de la estructura local (/public/assets/…). Con public_html (Hostinger)
        // el prefijo es '' y se quita igualmente el '/public' heredado: el archivo existente se sigue encontrando.
        $rel = preg_replace('#^/public(?=/assets/)#', '', $publicPath);
        $rel = ASSET_URL_PREFIX !== '' ? str_replace(ASSET_URL_PREFIX, '', $rel) : $rel;
        if (str_starts_with($rel, self::PUBLIC_PREFIX . '/')) {
            return UPLOADS_DIR . substr($rel, strlen(self::PUBLIC_PREFIX));
        }
        return PUBLIC_DIR . $rel;
    }

    /** Archivo físico de un nombre de archivo de la carpeta de subidas (para borrar subidas no confirmadas) */
    public static function uploaded(string $publicPath): string
    {
        return UPLOADS_DIR . '/' . basename($publicPath);
    }
}
