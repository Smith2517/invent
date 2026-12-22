<?php

namespace App\Services;

/**
 * Rechazo de una verificación con su código HTTP (404, 409, 422), un código estable para la API móvil y, en los
 * conflictos (409), la verificación vigente en el servidor.
 */
class VerificationError extends \DomainException
{
    public function __construct(string $message, public readonly int $status, public readonly string $errorCode, public readonly ?array $conflict = null)
    {
        parent::__construct($message);
    }

    public static function conflict(?array $current, string $errorCode): self
    {
        return new self('conflicto', 409, $errorCode, $current ?? []);
    }

    public function isConflict(): bool
    {
        return $this->status === 409;
    }
}
