<?php

namespace App\Services;

/**
 * §2.8 · Validación real de imágenes subidas (fotos de bienes y de inventario).
 *
 * - Contenido, no extensión: finfo (MIME) + getimagesize() deben coincidir en JPEG, PNG o WebP.
 * - Límite de 5 MB y de 8000 px por lado.
 * - Se re-codifica con GD: el archivo guardado es una imagen nueva (sin metadatos/EXIF/GPS ni bytes extra).
 * - Nombre aleatorio (random_bytes), sin colisiones ni partes controladas por el usuario.
 */
class ImageUploadService
{
    public const MAX_BYTES = 5 * 1024 * 1024;
    public const MAX_SIDE = 8000;
    private const TYPES = [
        'image/jpeg' => ['ext' => 'jpg',  'gd' => IMAGETYPE_JPEG],
        'image/png'  => ['ext' => 'png',  'gd' => IMAGETYPE_PNG],
        'image/webp' => ['ext' => 'webp', 'gd' => IMAGETYPE_WEBP],
    ];

    /** Archivo de $_FILES (un elemento). Devuelve la ruta pública o null si no es una imagen válida. */
    public static function fromUpload(array $file, string $prefix): ?string
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !(is_uploaded_file($file['tmp_name'] ?? '') || self::isTestUpload($file['tmp_name'] ?? ''))) {
            return null;
        }
        if (($file['size'] ?? 0) > self::MAX_BYTES || filesize($file['tmp_name']) > self::MAX_BYTES) {
            return null;
        }
        $bytes = file_get_contents($file['tmp_name']);
        return $bytes === false ? null : self::fromBytes($bytes, $prefix);
    }

    /**
     * Fase 3 · Sólo pruebas automáticas: tests/smoke_runner.php (CLI) simula $_FILES y define SMOKE_TEST_UPLOAD_DIR.
     * Se aceptan únicamente archivos dentro de esa carpeta temporal. Bajo Apache nunca se cumple (no es CLI).
     */
    private static function isTestUpload(string $tmp): bool
    {
        if (PHP_SAPI !== 'cli' || !defined('SMOKE_TEST_UPLOAD_DIR') || $tmp === '') {
            return false;
        }
        $dir = realpath(SMOKE_TEST_UPLOAD_DIR);
        $real = realpath($tmp);
        return $dir !== false && $real !== false && strncmp($real, $dir . DIRECTORY_SEPARATOR, strlen($dir) + 1) === 0;
    }

    /** Data URI "data:image/...;base64,..." (captura de cámara). */
    public static function fromDataUri(string $dataUri, string $prefix): ?string
    {
        if (!preg_match('/^data:image\/[a-z]+;base64,/i', $dataUri)) {
            return null;
        }
        $payload = substr($dataUri, strpos($dataUri, ',') + 1);
        if (strlen($payload) > (int)ceil(self::MAX_BYTES * 4 / 3) + 4) {
            return null;
        }
        $bytes = base64_decode($payload, true);
        return $bytes === false ? null : self::fromBytes($bytes, $prefix);
    }

    /** Valida el contenido y guarda una copia re-codificada en public/assets/uploads. */
    public static function fromBytes(string $bytes, string $prefix): ?string
    {
        if ($bytes === '' || strlen($bytes) > self::MAX_BYTES) {
            return null;
        }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
        $info = @getimagesizefromstring($bytes);
        if (!isset(self::TYPES[$mime]) || !$info || $info[2] !== self::TYPES[$mime]['gd']) {
            return null;
        }
        if ($info[0] < 1 || $info[1] < 1 || $info[0] > self::MAX_SIDE || $info[1] > self::MAX_SIDE) {
            return null;
        }
        $img = @imagecreatefromstring($bytes);
        if ($img === false) {
            return null;
        }

        $dir = PUBLIC_DIR . '/assets/uploads';
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        $prefix = preg_replace('/[^a-z0-9_]/i', '', $prefix) ?: 'img';
        $name = $prefix . '_' . bin2hex(random_bytes(8)) . '.' . self::TYPES[$mime]['ext'];
        $target = $dir . '/' . $name;

        switch ($mime) {
            case 'image/jpeg':
                $ok = imagejpeg($img, $target, 85);
                break;
            case 'image/png':
                imagesavealpha($img, true);
                $ok = imagepng($img, $target, 6);
                break;
            default:
                imagesavealpha($img, true);
                $ok = imagewebp($img, $target, 85);
        }
        imagedestroy($img);
        if (!$ok) {
            @unlink($target);
            return null;
        }
        return ASSET_URL_PREFIX . '/assets/uploads/' . $name;
    }
}
