<?php

namespace App\Core;

/**
 * Fase 2 · Validaciones de servidor reutilizables (integridad de datos patrimoniales).
 * Cada método devuelve null si el valor es válido, o el mensaje de error para el usuario.
 */
class Validator
{
    /** Valores permitidos de listas cerradas (coinciden con los datos existentes y con los ENUM de la BD) */
    public const COST_TYPES = ['I', 'D', 'R'];
    public const BALANCE_TYPES = ['D', 'H'];
    public const ACCOUNT_TYPES = ['Movimiento', 'Título'];
    public const YES_NO = ['No', 'Sí'];
    public const STATUS_FLAGS = [0, 1];

    private static array $lengthCache = [];

    /** Fecha AAAA-MM-DD real (rechaza 2026-02-30 y otros formatos), entre 1900 y 2100; opcionalmente no futura */
    public static function date(?string $value, string $label, bool $required = false, bool $notFuture = false): ?string
    {
        if ($value === null || $value === '') {
            return $required ? "La fecha de {$label} es obligatoria." : null;
        }
        $d = \DateTime::createFromFormat('!Y-m-d', $value);
        if ($d === false || $d->format('Y-m-d') !== $value || (int)$d->format('Y') < 1900 || (int)$d->format('Y') > 2100) {
            return "La fecha de {$label} no es válida (AAAA-MM-DD).";
        }
        if ($notFuture && $value > date('Y-m-d')) {
            return "La fecha de {$label} no puede ser futura.";
        }
        return null;
    }

    /** Importe compatible con DECIMAL(15,2): numérico, máximo 2 decimales, |valor| < 10^13; negativos sólo si se permiten */
    public static function money($value, string $label, bool $allowNegative = false): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        $v = trim((string)$value);
        if (!preg_match('/^-?\d+(\.\d{1,2})?$/', $v)) {
            return "El importe '{$label}' debe ser un número con hasta 2 decimales.";
        }
        if (!$allowNegative && $v[0] === '-') {
            return "El importe '{$label}' no puede ser negativo.";
        }
        if (abs((float)$v) >= 1e13) {
            return "El importe '{$label}' excede el máximo permitido.";
        }
        return null;
    }

    /** Porcentaje DECIMAL(5,2) entre 0 y 100 */
    public static function percentage($value, string $label): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        $v = trim((string)$value);
        if (!preg_match('/^\d{1,3}(\.\d{1,2})?$/', $v) || (float)$v > 100) {
            return "El {$label} debe estar entre 0 y 100 con hasta 2 decimales.";
        }
        return null;
    }

    /** Valor dentro de una lista cerrada (comparación estricta como texto) */
    public static function inList($value, array $allowed, string $label): ?string
    {
        return in_array((string)$value, array_map('strval', $allowed), true) ? null : "Valor no permitido para '{$label}'.";
    }

    /** Longitudes según el esquema real (CHARACTER_MAXIMUM_LENGTH); evita truncamientos silenciosos */
    public static function maxLengths(string $table, array $data): ?string
    {
        if (!preg_match('/^[a-z_]+$/', $table)) {
            throw new \InvalidArgumentException('Tabla no válida');
        }
        if (!isset(self::$lengthCache[$table])) {
            $st = Database::getConnection()->prepare('SELECT COLUMN_NAME, CHARACTER_MAXIMUM_LENGTH FROM information_schema.COLUMNS
                WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND CHARACTER_MAXIMUM_LENGTH IS NOT NULL');
            $st->execute(['t' => $table]);
            self::$lengthCache[$table] = $st->fetchAll(\PDO::FETCH_KEY_PAIR);
        }
        foreach ($data as $col => $val) {
            $max = self::$lengthCache[$table][$col] ?? null;
            if ($max !== null && is_string($val) && mb_strlen($val) > (int)$max) {
                return "El campo '{$col}' admite como máximo {$max} caracteres.";
            }
        }
        return null;
    }

    /**
     * La referencia existe, no está dada de baja y (si la tabla tiene `status` y $activeOnly) está activa.
     * $currentId: valor que el registro ya tenía; si no cambió se acepta aunque hoy esté inactivo (no bloquea ediciones).
     */
    public static function reference(string $table, $id, string $label, bool $activeOnly = true, $currentId = null): ?string
    {
        if (!preg_match('/^[a-z_]+$/', $table)) {
            throw new \InvalidArgumentException('Tabla no válida');
        }
        $id = (int)$id;
        if ($id <= 0) {
            return "Debe seleccionar un valor válido para '{$label}'.";
        }
        if ($currentId !== null && (int)$currentId === $id) {
            return null;
        }
        $db = Database::getConnection();
        $cols = $db->query("SHOW COLUMNS FROM `{$table}`")->fetchAll(\PDO::FETCH_COLUMN);
        $where = '`id` = :id';
        if (in_array('deleted_at', $cols, true)) {
            $where .= ' AND `deleted_at` IS NULL';
        }
        if ($activeOnly && in_array('status', $cols, true)) {
            $where .= ' AND `status` = 1';
        }
        $st = $db->prepare("SELECT COUNT(*) FROM `{$table}` WHERE {$where}");
        $st->execute(['id' => $id]);
        return (int)$st->fetchColumn() === 1 ? null : "El valor seleccionado para '{$label}' no existe o no está activo.";
    }

    /**
     * Fase 3 · Código de texto que debe existir en su catálogo (los bienes guardan códigos, no ids, para cuentas,
     * centros de costo, clases SUNASS y causales de baja). Vacío = sin valor (válido). Exige no dado de baja y status=1.
     */
    public static function code(string $table, ?string $value, string $label, string $column = 'code'): ?string
    {
        if (!preg_match('/^[a-z_]+$/', $table) || !preg_match('/^[a-z_0-9]+$/', $column)) {
            throw new \InvalidArgumentException('Tabla o columna no válida');
        }
        if ($value === null || $value === '') {
            return null;
        }
        $db = Database::getConnection();
        $cols = $db->query("SHOW COLUMNS FROM `{$table}`")->fetchAll(\PDO::FETCH_COLUMN);
        $where = "`{$column}` = :v";
        if (in_array('deleted_at', $cols, true)) {
            $where .= ' AND `deleted_at` IS NULL';
        }
        if (in_array('status', $cols, true)) {
            $where .= ' AND `status` = 1';
        }
        $st = $db->prepare("SELECT COUNT(*) FROM `{$table}` WHERE {$where}");
        $st->execute(['v' => $value]);
        return (int)$st->fetchColumn() > 0 ? null : "El código '{$value}' de {$label} no existe o no está activo en el catálogo.";
    }

    /**
     * Documento del responsable. El campo `responsibles.dni` contiene DNI peruanos y también códigos internos
     * (p.ej. "C036"): se exige alfanumérico sin espacios y, si es sólo numérico, exactamente 8 dígitos (DNI).
     */
    public static function dni(string $value): ?string
    {
        if (!preg_match('/^[A-Za-z0-9]{1,20}$/', $value)) {
            return 'El código del responsable sólo admite letras y números, sin espacios (máximo 20).';
        }
        if (ctype_digit($value) && strlen($value) !== 8) {
            return 'Un código del responsable sólo numérico se trata como DNI y debe tener exactamente 8 dígitos.';
        }
        return null;
    }

    /** Correo electrónico (opcional salvo $required) */
    public static function email(?string $value, bool $required = false, int $max = 150): ?string
    {
        if ($value === null || $value === '') {
            return $required ? 'El correo electrónico es obligatorio.' : null;
        }
        if (mb_strlen($value) > $max || filter_var($value, FILTER_VALIDATE_EMAIL) === false) {
            return 'El correo electrónico no tiene un formato válido.';
        }
        return null;
    }

    /** Primer error de una lista de resultados (null si todos son válidos) */
    public static function first(?string ...$results): ?string
    {
        foreach ($results as $r) {
            if ($r !== null) {
                return $r;
            }
        }
        return null;
    }
}
