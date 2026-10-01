<?php

namespace App\Services;

use App\Models\Asset;

/**
 * Servicio centralizado para generación y validación de Códigos QR
 */
class QrService
{
    /**
     * Asegura que el bien patrimonial cuente con su código QR físico y registrado en base de datos.
     * Si no existe o el archivo físico fue eliminado, lo genera y actualiza el registro en la BD.
     *
     * @param array|object &$asset Referencia al arreglo u objeto del bien
     * @return string Ruta relativa web del QR (ej: /public/assets/uploads/qrs/qr_1_xxx.png)
     */
    public static function ensureQr(&$asset): string
    {
        $assetId = is_array($asset) ? (int)($asset['id'] ?? 0) : (int)($asset->id ?? 0);
        if ($assetId <= 0) {
            return '';
        }

        $currentQr = is_array($asset) ? ($asset['qr_code'] ?? '') : ($asset->qr_code ?? '');
        $qrPhysicalPath = !empty($currentQr) 
            ? PUBLIC_DIR . str_replace(ASSET_URL_PREFIX, '', $currentQr)
            : '';

        // Si ya existe el registro y el archivo físico existe en disco
        if (!empty($currentQr) && file_exists($qrPhysicalPath) && filesize($qrPhysicalPath) > 50) {
            return $currentQr;
        }

        // Generar archivo físico
        $customCode = is_array($asset) ? ($asset['custom_code'] ?? '') : ($asset->custom_code ?? '');
        $newQrPath = self::generateAndSave($assetId, (string)$customCode);

        if (!empty($newQrPath)) {
            try {
                $assetModel = new Asset();
                $assetModel->update($assetId, ['qr_code' => $newQrPath]);
                if (is_array($asset)) {
                    $asset['qr_code'] = $newQrPath;
                } else {
                    $asset->qr_code = $newQrPath;
                }
            } catch (\Exception $e) {
                error_log("Error actualizando QR en BD para bien {$assetId}: " . $e->getMessage());
            }
            return $newQrPath;
        }

        return '';
    }

    /**
     * Genera la imagen del QR vía API y la descarga físicamente a la carpeta pública
     *
     * @param int $assetId
     * @param string $customCode
     * @return string Ruta relativa web o cadena vacía si falló
     */
    public static function generateAndSave(int $assetId, string $customCode = ''): string
    {
        $qrData = BASE_URL . "/bienes/ficha/" . $assetId;
        $qrUrl = "https://api.qrserver.com/v1/create-qr-code/?size=250x250&data=" . urlencode($qrData);

        $uploadDir = PUBLIC_DIR . '/assets/uploads/qrs';
        if (!is_dir($uploadDir)) {
            @mkdir($uploadDir, 0755, true);
        }

        $fileName = 'qr_' . $assetId . '_' . time() . '.png';
        $savePath = $uploadDir . '/' . $fileName;

        $imgContent = null;

        // Intentar con cURL
        if (function_exists('curl_init')) {
            $ch = curl_init();
            curl_setopt($ch, CURLOPT_URL, $qrUrl);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_TIMEOUT, 6);
            curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
            curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
            $imgContent = curl_exec($ch);
            curl_close($ch);
        }

        // Fallback a file_get_contents
        if (!$imgContent) {
            $ctx = stream_context_create([
                'http' => [
                    'timeout' => 6,
                    'user_agent' => 'EPS-Patrimonio/1.0'
                ],
                'ssl' => [
                    'verify_peer' => false,
                    'verify_peer_name' => false,
                ]
            ]);
            $imgContent = @file_get_contents($qrUrl, false, $ctx);
        }

        if ($imgContent !== false && strlen($imgContent) > 50) {
            @file_put_contents($savePath, $imgContent);
            return ASSET_URL_PREFIX . '/assets/uploads/qrs/' . $fileName;
        }

        return '';
    }

    /**
     * Retorna la URL directa de la imagen del QR para visualización/impresión.
     * Usa el archivo local si existe; de lo contrario genera la URL directa a la API en vivo.
     *
     * @param array $asset
     * @return string URL válida para <img src="...">
     */
    public static function getQrImageUrl(array $asset): string
    {
        $currentQr = $asset['qr_code'] ?? '';
        $qrPhysicalPath = !empty($currentQr) 
            ? PUBLIC_DIR . str_replace(ASSET_URL_PREFIX, '', $currentQr)
            : '';

        if (!empty($currentQr) && file_exists($qrPhysicalPath) && filesize($qrPhysicalPath) > 50) {
            return BASE_URL . $currentQr;
        }

        // Si no existe físicamente, retornar la URL de la API directa para garantizar que NUNCA salga vacío
        $target = BASE_URL . "/bienes/ficha/" . ($asset['id'] ?? 0);
        return "https://api.qrserver.com/v1/create-qr-code/?size=250x250&data=" . urlencode($target);
    }
}
