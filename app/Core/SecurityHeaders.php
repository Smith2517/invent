<?php

namespace App\Core;

/**
 * §2.11 · Cabeceras de seguridad en todas las respuestas de la aplicación.
 * La CSP se limita a directivas que no rompen las vistas actuales (scripts y estilos en línea y de CDN):
 * prohíbe incrustar el sitio en marcos ajenos, cambiar <base>, plugins y enviar formularios fuera del sitio.
 */
class SecurityHeaders
{
    public static function send(): void
    {
        if (headers_sent()) {
            return;
        }
        header_remove('X-Powered-By');
        header('X-Frame-Options: SAMEORIGIN');
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header("Content-Security-Policy: frame-ancestors 'self'; base-uri 'self'; object-src 'none'; form-action 'self'");
        // La cámara se usa en Inventario (lector de QR); el resto de sensores, no
        header('Permissions-Policy: camera=(self), microphone=(), geolocation=(), payment=(), usb=()');
    }
}
