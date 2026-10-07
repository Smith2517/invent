<?php

namespace App\Services;

use App\Models\Asset;

/**
 * Servicio centralizado de códigos QR de los bienes.
 *
 * Fase 8: el QR contiene SÓLO el código patrimonial (antes, la URL BASE_URL/bienes/ficha/{id}: dependía del dominio y
 * del id interno) y se genera localmente con QrEncoder (antes, con la API externa api.qrserver.com y la verificación TLS
 * desactivada). La lectura sigue aceptando los QR antiguos (Asset::findByScan).
 *
 * Archivo: /assets/uploads/qrs/qrc_{id}_{hash8}.png, donde hash8 = sha1(código). Si el registro apunta a un archivo
 * con otro nombre (formato anterior o código distinto) se genera el nuevo; los PNG anteriores no se borran.
 */
class QrService
{
    private const DIR = '/assets/uploads/qrs';

    /** Nombre esperado del PNG para un bien y su código actual */
    public static function fileName(int $assetId, string $customCode): string
    {
        return 'qrc_' . $assetId . '_' . substr(sha1($customCode), 0, 8) . '.png';
    }

    /** Contenido del QR: el código patrimonial tal cual (texto; conserva ceros a la izquierda) */
    public static function content(string $customCode): string
    {
        return $customCode;
    }

    /** ¿El QR registrado corresponde al formato y al código actuales y su archivo existe? */
    public static function isCurrent(int $assetId, string $customCode, ?string $qrCode): bool
    {
        if ($qrCode === null || $qrCode === '' || basename($qrCode) !== self::fileName($assetId, $customCode)) {
            return false;
        }
        $file = PUBLIC_DIR . str_replace(ASSET_URL_PREFIX, '', $qrCode);
        return is_file($file) && filesize($file) > 50;
    }

    /**
     * Asegura que el bien tenga su QR vigente (archivo + assets.qr_code). Lo genera si falta, si el archivo no existe o si
     * es del formato anterior (URL). Actualiza $asset['qr_code'] por referencia. Devuelve la ruta web o '' si falló.
     */
    public static function ensureQr(&$asset): string
    {
        $assetId = is_array($asset) ? (int)($asset['id'] ?? 0) : (int)($asset->id ?? 0);
        $customCode = (string)(is_array($asset) ? ($asset['custom_code'] ?? '') : ($asset->custom_code ?? ''));
        if ($assetId <= 0 || $customCode === '') {
            return '';
        }
        $currentQr = (string)(is_array($asset) ? ($asset['qr_code'] ?? '') : ($asset->qr_code ?? ''));
        if (self::isCurrent($assetId, $customCode, $currentQr)) {
            return $currentQr;
        }

        $newQrPath = self::generateAndSave($assetId, $customCode);
        if ($newQrPath === '') {
            return '';
        }
        try {
            (new Asset())->setQrCode($assetId, $newQrPath);
            if (is_array($asset)) {
                $asset['qr_code'] = $newQrPath;
            } else {
                $asset->qr_code = $newQrPath;
            }
        } catch (\Throwable $e) {
            error_log("Error actualizando QR en BD para bien {$assetId}: " . $e->getMessage());
        }
        return $newQrPath;
    }

    /**
     * Genera el PNG del QR (contenido = código patrimonial) en la carpeta pública. Devuelve la ruta web o '' si falló.
     */
    public static function generateAndSave(int $assetId, string $customCode): string
    {
        if ($assetId <= 0 || $customCode === '') {
            return '';
        }
        $uploadDir = PUBLIC_DIR . self::DIR;
        if (!is_dir($uploadDir)) {
            @mkdir($uploadDir, 0755, true);
        }
        $fileName = self::fileName($assetId, $customCode);
        try {
            $png = QrEncoder::png(self::content($customCode), 8);
        } catch (\Throwable $e) {
            error_log("QrService: no se pudo codificar el QR del bien {$assetId}: " . $e->getMessage());
            return '';
        }
        if (strlen($png) <= 50 || @file_put_contents($uploadDir . '/' . $fileName, $png) === false) {
            return '';
        }
        return ASSET_URL_PREFIX . self::DIR . '/' . $fileName;
    }

    /**
     * URL de la imagen del QR para <img src>. Usa el archivo vigente; si no existe, lo genera al vuelo como data URI
     * (sin servicios externos; antes se devolvía la URL de api.qrserver.com).
     */
    public static function getQrImageUrl(array $asset): string
    {
        $assetId = (int)($asset['id'] ?? 0);
        $customCode = (string)($asset['custom_code'] ?? '');
        if (self::isCurrent($assetId, $customCode, $asset['qr_code'] ?? null)) {
            return BASE_URL . $asset['qr_code'];
        }
        if ($customCode === '') {
            return '';
        }
        try {
            return 'data:image/png;base64,' . base64_encode(QrEncoder::png(self::content($customCode), 8));
        } catch (\Throwable $e) {
            error_log('QrService::getQrImageUrl: ' . $e->getMessage());
            return '';
        }
    }
}
