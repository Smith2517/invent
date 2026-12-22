<?php

namespace App\Services\Mobile;

use App\Core\Database;
use PDO;

/**
 * INVENT Mobile · tokens de la API móvil (tabla mobile_api_tokens, migración 014).
 *
 * - Token = 32 bytes de random_bytes() (CSPRNG) en base64url con prefijo (inv_at_ acceso, inv_rt_ renovación).
 *   En la base sólo se guarda su SHA-256: un volcado de la base no permite usar los tokens.
 * - Acceso: 60 min. Renovación: 7 días, ROTATIVO (cada uso lo revoca y emite otro de la misma «familia» = sesión móvil).
 * - Reutilización de un token de renovación ya rotado ⇒ posible robo ⇒ se revoca TODA la familia.
 * - online_auth_at: última autenticación válida en línea (login o renovación). Ancla del plazo offline de 7 días.
 */
final class MobileTokenService
{
    public const ACCESS_TTL = 3600;                 // 60 minutos
    public const REFRESH_TTL = 7 * 24 * 3600;       // 7 días
    public const OFFLINE_MAX = 7 * 24 * 3600;       // trabajo sin conexión: 7 días desde online_auth_at

    private PDO $db;

    public function __construct()
    {
        $this->db = Database::getConnection();
    }

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    private static function newToken(string $prefix): string
    {
        return $prefix . rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    }

    public static function uuid4(): string
    {
        $b = random_bytes(16);
        $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
        $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
    }

    /**
     * Emite un par acceso + renovación para el dispositivo. $familyId null = nueva sesión (login).
     * @return array{access_token:string, access_expires_at:string, refresh_token:string, refresh_expires_at:string, family_id:string, online_auth_at:string, offline_valid_until:string}
     */
    public function issuePair(int $userId, int $deviceId, ?string $familyId = null): array
    {
        $familyId ??= self::uuid4();
        $now = time();
        $onlineAuthAt = date('Y-m-d H:i:s', $now);
        $access = self::newToken('inv_at_');
        $refresh = self::newToken('inv_rt_');
        $accessExp = date('Y-m-d H:i:s', $now + self::ACCESS_TTL);
        $refreshExp = date('Y-m-d H:i:s', $now + self::REFRESH_TTL);
        $ins = $this->db->prepare(
            'INSERT INTO `mobile_api_tokens` (`user_id`, `device_id`, `token_type`, `token_hash`, `family_id`, `online_auth_at`, `expires_at`)
             VALUES (:u, :d, :t, :h, :f, :o, :e)'
        );
        $ins->execute(['u' => $userId, 'd' => $deviceId, 't' => 'ACCESS', 'h' => self::hash($access), 'f' => $familyId, 'o' => $onlineAuthAt, 'e' => $accessExp]);
        $ins->execute(['u' => $userId, 'd' => $deviceId, 't' => 'REFRESH', 'h' => self::hash($refresh), 'f' => $familyId, 'o' => $onlineAuthAt, 'e' => $refreshExp]);
        return [
            'access_token' => $access,
            'access_expires_at' => MobileApi::iso($accessExp),
            'refresh_token' => $refresh,
            'refresh_expires_at' => MobileApi::iso($refreshExp),
            'family_id' => $familyId,
            'online_auth_at' => MobileApi::iso($onlineAuthAt),
            'offline_valid_until' => MobileApi::iso(date('Y-m-d H:i:s', $now + self::OFFLINE_MAX)),
        ];
    }

    /** Fila del token (por hash) y de su dispositivo; null si no existe. $forUpdate: bloquea la fila (rotación) */
    public function find(string $token, string $type, bool $forUpdate = false): ?array
    {
        $st = $this->db->prepare(
            'SELECT t.*, d.device_uuid, d.status AS device_status FROM `mobile_api_tokens` t
             JOIN `mobile_devices` d ON d.id = t.device_id
             WHERE t.token_hash = :h AND t.token_type = :t' . ($forUpdate ? ' FOR UPDATE' : '')
        );
        $st->execute(['h' => self::hash($token), 't' => $type]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public function revokeFamily(string $familyId, string $reason): void
    {
        $this->db->prepare('UPDATE `mobile_api_tokens` SET `revoked_at` = NOW(), `revoke_reason` = :r WHERE `family_id` = :f AND `revoked_at` IS NULL')
            ->execute(['r' => $reason, 'f' => $familyId]);
    }

    public function revokeDevice(int $deviceId, string $reason): int
    {
        $st = $this->db->prepare('UPDATE `mobile_api_tokens` SET `revoked_at` = NOW(), `revoke_reason` = :r WHERE `device_id` = :d AND `revoked_at` IS NULL');
        $st->execute(['r' => $reason, 'd' => $deviceId]);
        return $st->rowCount();
    }

    public function revokeToken(int $tokenId, string $reason): void
    {
        $this->db->prepare('UPDATE `mobile_api_tokens` SET `revoked_at` = NOW(), `revoke_reason` = :r WHERE `id` = :id AND `revoked_at` IS NULL')
            ->execute(['r' => $reason, 'id' => $tokenId]);
    }

    public function touch(int $tokenId, int $deviceId): void
    {
        $this->db->prepare('UPDATE `mobile_api_tokens` SET `last_used_at` = NOW() WHERE `id` = :id')->execute(['id' => $tokenId]);
        $this->db->prepare('UPDATE `mobile_devices` SET `last_seen_at` = NOW() WHERE `id` = :id')->execute(['id' => $deviceId]);
    }
}
