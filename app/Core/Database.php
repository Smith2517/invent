<?php

namespace App\Core;

use PDO;
use PDOException;

class Database
{
    private static ?PDO $instance = null;

    /**
     * Obtener la instancia única de conexión PDO (Singleton)
     */
    public static function getConnection(): PDO
    {
        if (self::$instance === null) {
            try {
                $dsn = sprintf(
                    "mysql:host=%s;dbname=%s;charset=%s",
                    DB_HOST,
                    DB_NAME,
                    DB_CHARSET
                );

                $options = [
                    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES   => false,
                    // Misma collation que las tablas (HA-07) y hora de Perú en la sesión MySQL: NOW()/CURRENT_TIMESTAMP deben
                    // coincidir con date() de PHP (America/Lima). El servidor MySQL de producción puede estar en UTC; se usa el
                    // desfase fijo -05:00 (Perú no tiene horario de verano y no exige tablas de zonas horarias en MySQL).
                    PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci, time_zone = '-05:00'",
                ];

                self::$instance = new PDO($dsn, DB_USER, DB_PASS, $options);
            } catch (PDOException $e) {
                // §2.12: el detalle va al log (ErrorHandler); el cliente recibe un mensaje genérico
                throw new \RuntimeException('Error de conexión a la base de datos: ' . $e->getMessage(), 0, $e);
            }
        }

        return self::$instance;
    }
}
