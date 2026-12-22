<?php

namespace App\Services;

/**
 * Rechazo de una operación sobre asignaciones de campañas, con su código HTTP (422 por defecto) y, si corresponde, el
 * detalle (por ejemplo, los bienes que ya están asignados a otro responsable).
 */
class AssignmentError extends \DomainException
{
    public function __construct(string $message, public readonly int $status = 422, public readonly array $data = [])
    {
        parent::__construct($message);
    }
}
