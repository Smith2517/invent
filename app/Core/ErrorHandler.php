<?php

namespace App\Core;

/**
 * §2.12 · Manejador global de errores y excepciones.
 * El detalle (mensaje, archivo, línea) va SIEMPRE sólo al log de PHP (error_log); al cliente se le devuelve
 * un mensaje genérico, sin rutas ni SQL, sea cual sea APP_ENV (en producción el .env puede decir development).
 */
class ErrorHandler
{
    public const GENERIC = 'Ocurrió un error interno. Intente nuevamente o contacte al administrador.';
    private static bool $handling = false;

    public static function register(): void
    {
        ini_set('log_errors', '1');
        // Búfer de salida: si algo falla a mitad de una vista, lo ya impreso se descarta (no queda HTML a medias)
        ob_start();
        set_exception_handler([self::class, 'handleException']);
        register_shutdown_function([self::class, 'handleShutdown']);
    }

    public static function handleException(\Throwable $e): void
    {
        $ref = bin2hex(random_bytes(4));
        error_log(sprintf('[invent %s] %s: %s @ %s:%d', $ref, get_class($e), $e->getMessage(), $e->getFile(), $e->getLine()));
        self::respond($ref);
    }

    public static function handleShutdown(): void
    {
        $err = error_get_last();
        if (!$err || !in_array($err['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR], true)) {
            return;
        }
        $ref = bin2hex(random_bytes(4));
        error_log(sprintf('[invent %s] fatal: %s @ %s:%d', $ref, $err['message'], $err['file'], $err['line']));
        self::respond($ref);
    }

    private static function respond(string $ref): void
    {
        if (self::$handling) {
            return;
        }
        self::$handling = true;
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        $uri = $_SERVER['REQUEST_URI'] ?? '';
        $wantsJson = strpos($uri, '/api/') !== false
            || ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST'
            || stripos($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json') !== false
            || strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest';
        if (!headers_sent()) {
            http_response_code(500);
            header('Content-Type: ' . ($wantsJson ? 'application/json' : 'text/html') . '; charset=UTF-8');
        }
        if ($wantsJson) {
            echo json_encode(['success' => false, 'message' => self::GENERIC . " (ref. {$ref})"], JSON_UNESCAPED_UNICODE);
            return;
        }
        echo '<!DOCTYPE html><html lang="es"><head><meta charset="UTF-8"><title>Error interno</title></head>'
            . '<body style="font-family:sans-serif;padding:2rem"><h1>Error interno</h1><p>'
            . htmlspecialchars(self::GENERIC, ENT_QUOTES, 'UTF-8') . '</p><p><small>Referencia: '
            . htmlspecialchars($ref, ENT_QUOTES, 'UTF-8') . '</small></p></body></html>';
    }
}
