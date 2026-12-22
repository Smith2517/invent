<?php

namespace App\Services;

use App\Models\User;

/**
 * Verificación de credenciales COMPARTIDA por el login web (AuthController::loginPost) y el login de la API móvil.
 * Extraída sin cambios de AuthController::loginPost (INVENT Mobile, Fase 2) para no duplicar las reglas:
 *   - usuario inexistente, desactivado (status 0) o bloqueado manualmente (status 2 sin blocked_until) → rechazo;
 *   - bloqueo temporal por intentos (status 2 con blocked_until): vigente → rechazo; vencido → se desbloquea;
 *   - contraseña bcrypt (password_verify) + compatibilidad §2.6 con contraseñas guardadas escapadas (re-hash);
 *   - intento fallido → User::incrementAttempts (5 → bloqueo de 10 min); acierto → User::resetAttempts.
 * No toca la sesión ni responde: devuelve el resultado y quien llama decide (flash web o JSON móvil).
 */
class CredentialVerifier
{
    public const OK = 'OK';
    public const MISSING = 'MISSING';
    public const INVALID = 'INVALID';   // inexistente, desactivado, bloqueado o contraseña incorrecta (§2.7: mismo trato)

    private User $userModel;

    public function __construct(?User $userModel = null)
    {
        $this->userModel = $userModel ?? new User();
    }

    /** @return array{0: string, 1: ?array} [resultado, fila del usuario (con role_name) si OK] */
    public function verify(string $username, string $password): array
    {
        if (empty($username) || empty($password)) {   // mismo criterio que el login web (empty)
            return [self::MISSING, null];
        }

        $user = $this->userModel->findByUsername($username);
        // §2.6 (transición): usuarios creados cuando la entrada se guardaba escapada (p.ej. "a&b" → "a&amp;b")
        // RETIRAR EN 2C (con la compatibilidad de contraseña de más abajo) una vez desplegado 2B y aplicada
        // decode_entidades.php: a partir de ahí ningún usuario queda guardado escapado.
        $legacyUsername = htmlspecialchars($username, ENT_QUOTES, 'UTF-8');
        if (!$user && $legacyUsername !== $username) {
            $user = $this->userModel->findByUsername($legacyUsername);
        }
        if (!$user) {
            return [self::INVALID, null];
        }

        // Cuenta desactivada (status = 0): rechazar antes de verificar la contraseña
        if ((int)$user['status'] === 0) {
            return [self::INVALID, null];
        }

        // Cuenta bloqueada (status = 2)
        if ((int)$user['status'] === 2) {
            // Bloqueo manual de un administrador (blocked_until NULL): indefinido, no se levanta solo.
            if (empty($user['blocked_until'])) {
                return [self::INVALID, null];
            }
            if (strtotime($user['blocked_until']) > time()) {
                return [self::INVALID, null];   // §2.7: sin revelar que la cuenta existe y está bloqueada
            }
            // El tiempo de bloqueo ya expiró, desbloquear
            $this->userModel->resetAttempts($user['id']);
            $user['status'] = 1;
        }

        // §2.6 (transición, RETIRAR EN 2C): si coincide la forma escapada de la contraseña, se acepta y se vuelve a calcular
        // el hash con la contraseña real (migración silenciosa).
        $passwordOk = password_verify($password, $user['password']);
        $legacyPassword = htmlspecialchars($password, ENT_QUOTES, 'UTF-8');
        if (!$passwordOk && $legacyPassword !== $password && password_verify($legacyPassword, $user['password'])) {
            $passwordOk = true;
            $this->userModel->update($user['id'], ['password' => password_hash($password, PASSWORD_BCRYPT)]);
        }

        if (!$passwordOk) {
            $this->userModel->incrementAttempts($user['id'], (int)$user['login_attempts']);
            return [self::INVALID, null];
        }

        $this->userModel->resetAttempts($user['id']);
        return [self::OK, $user];
    }
}
