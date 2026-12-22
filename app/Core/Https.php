<?php

namespace App\Core;

/**
 * Despliegue en producción (Hostinger, 2026-10-15) · detección de HTTPS y aplicación de la conexión segura.
 *
 *  - isSecure(): la petición llegó por HTTPS. Se confía en $_SERVER['HTTPS'] / el puerto 443 que fija el servidor web.
 *    La cabecera X-Forwarded-Proto sólo se acepta con TRUST_PROXY=1 en el .env (detrás de un proxy propio): un cliente
 *    puede enviarla en una conexión HTTP para aparentar HTTPS.
 *  - enforce(): con FORCE_HTTPS=1 (activar SÓLO cuando el certificado esté instalado y verificado) las peticiones HTTP
 *    se redirigen a HTTPS (GET/HEAD, 301) o se rechazan (otros métodos: el cuerpo ya viajó en claro, no se procesa).
 *    Con HSTS_MAX_AGE=<segundos> (opcional, tras verificar HTTPS) se envía Strict-Transport-Security bajo HTTPS.
 */
final class Https
{
    public static function isSecure(): bool
    {
        $https = strtolower((string)($_SERVER['HTTPS'] ?? ''));
        if ($https !== '' && $https !== 'off') {
            return true;
        }
        if ((string)($_SERVER['SERVER_PORT'] ?? '') === '443') {
            return true;
        }
        return getenv('TRUST_PROXY') === '1' && strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
    }

    public static function enforce(): void
    {
        if (headers_sent()) {
            return;
        }
        if (self::isSecure()) {
            $maxAge = (int)getenv('HSTS_MAX_AGE');
            if ($maxAge > 0) {
                header('Strict-Transport-Security: max-age=' . $maxAge);
            }
            return;
        }
        if (getenv('FORCE_HTTPS') !== '1' || PHP_SAPI === 'cli') {
            return;
        }
        $host = preg_replace('/[^A-Za-z0-9.\-:]/', '', (string)($_SERVER['HTTP_HOST'] ?? ''));
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        if ($host !== '' && in_array($method, ['GET', 'HEAD'], true)) {
            header('Location: https://' . $host . ($_SERVER['REQUEST_URI'] ?? '/'), true, 301);
            exit;
        }
        http_response_code(403);
        header('Content-Type: text/plain; charset=UTF-8');
        echo 'Este sitio sólo acepta conexiones seguras (HTTPS).';
        exit;
    }
}
