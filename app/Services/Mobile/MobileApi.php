<?php

namespace App\Services\Mobile;

use App\Core\Database;

/**
 * INVENT Mobile · utilidades comunes de la API /api/mobile/*: respuestas JSON uniformes, cuerpo de la petición,
 * disponibilidad (migración 014 aplicada), auditoría y fechas.
 *
 * Formato de respuesta:
 *   éxito: {"success": true, "data": {...}}
 *   error: {"success": false, "error_code": "CODIGO", "message": "texto para el usuario"}
 */
final class MobileApi
{
    /**
     * ¿Están aplicadas las migraciones 014 y 015 en la base conectada, COMPLETAS? (tablas, columnas, índices únicos, FK,
     * CHECK y disparadores: MobileSchema; se consulta una vez por petición)
     */
    public static function isAvailable(): bool
    {
        return MobileSchema::state() === MobileSchema::READY;
    }

    public static function ok(array $data, int $status = 200): never
    {
        self::send(['success' => true, 'data' => $data], $status);
    }

    public static function fail(int $status, string $code, string $message): never
    {
        self::send(['success' => false, 'error_code' => $code, 'message' => $message], $status);
    }

    /**
     * Producción (APP_ENV=production): la API móvil SÓLO se atiende por HTTPS. Se comprueba antes de leer credenciales o
     * tokens; si el certificado aún no está operativo, la API queda cerrada (403 HTTPS_REQUIRED) en lugar de recibir
     * contraseñas o tokens en claro. En desarrollo no se exige (pruebas locales por HTTP).
     */
    public static function requireHttps(): void
    {
        if (APP_ENV === 'production' && !\App\Core\Https::isSecure()) {
            self::fail(403, 'HTTPS_REQUIRED', 'La API móvil sólo acepta conexiones seguras (HTTPS).');
        }
    }

    /**
     * 503 si el esquema móvil no está instalado (estado actual de db_patrimonio) o está incompleto. Los dos casos se
     * distinguen por error_code; la respuesta no nombra objetos internos (el detalle queda en el log del servidor).
     */
    public static function requireAvailable(): void
    {
        $state = MobileSchema::state();
        if ($state === MobileSchema::NOT_INSTALLED) {
            self::fail(503, 'MOBILE_API_UNAVAILABLE', 'La API móvil todavía no está habilitada en este servidor.');
        }
        if ($state !== MobileSchema::READY) {
            self::fail(503, 'MOBILE_API_INCOMPLETE', 'La instalación de la API móvil en este servidor está incompleta. Contacte al administrador del sistema.');
        }
    }

    private static function send(array $payload, int $status): never
    {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        http_response_code($status);
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    /**
     * Cuerpo de la petición: JSON (Content-Type: application/json) o formulario. Sólo se recortan espacios, como
     * Request::sanitize (§2.6: nada de escapar la entrada).
     */
    public static function body(): array
    {
        $raw = file_get_contents('php://input');
        $json = $raw !== '' && $raw !== false ? json_decode($raw, true) : null;
        $data = is_array($json) ? $json : $_POST;
        array_walk_recursive($data, function (&$v) {
            if (is_string($v)) {
                $v = trim($v);
            }
        });
        unset($data['csrf_token']);
        return $data;
    }

    /** Token Bearer de la cabecera Authorization (Apache puede dejarla en REDIRECT_HTTP_AUTHORIZATION) */
    public static function bearerToken(): ?string
    {
        $header = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? null;
        if ($header === null && function_exists('getallheaders')) {
            foreach (getallheaders() as $k => $v) {
                if (strcasecmp($k, 'Authorization') === 0) {
                    $header = $v;
                    break;
                }
            }
        }
        if (!is_string($header) || !preg_match('/^Bearer\s+([A-Za-z0-9._~\-]{20,200})$/', trim($header), $m)) {
            return null;
        }
        return $m[1];
    }

    public static function isUuid(mixed $v): bool
    {
        return is_string($v) && (bool)preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $v);
    }

    /** Fecha y hora del servidor en ISO 8601 con zona (la app usa la hora del servidor, no la del teléfono) */
    public static function iso(?string $mysqlDatetime): ?string
    {
        if ($mysqlDatetime === null || $mysqlDatetime === '') {
            return null;
        }
        return (new \DateTimeImmutable($mysqlDatetime))->format(DATE_ATOM);
    }

    public static function now(): string
    {
        return date('Y-m-d H:i:s');
    }

    /**
     * Auditoría (audit_logs) con el usuario explícito (la API no usa la sesión PHP). Mismo formato que
     * InventoryController::logAudit: details JSON (CHECK json_valid).
     */
    public static function audit(?int $userId, string $action, ?string $table, ?int $recordId, array $details): void
    {
        $details['canal'] = 'API_MOVIL';
        Database::getConnection()->prepare(
            "INSERT INTO `audit_logs` (`user_id`, `action`, `module`, `affected_table`, `affected_record_id`, `ip_address`, `user_agent`, `details`)
             VALUES (:user_id, :action, 'Movil', :tbl, :rid, :ip, :ua, :details)"
        )->execute([
            'user_id' => $userId,
            'action' => $action,
            'tbl' => $table,
            'rid' => $recordId,
            'ip' => $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1',
            'ua' => substr($_SERVER['HTTP_USER_AGENT'] ?? 'Unknown', 0, 255),
            'details' => json_encode($details, JSON_UNESCAPED_UNICODE),
        ]);
    }
}
