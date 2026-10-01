<?php

namespace App\Core;

class Env
{
    /**
     * Cargar el archivo .env especificado e inyectar las variables de entorno
     *
     * @param string $path Ruta absoluta al archivo .env
     * @return bool True si se cargó exitosamente, false de lo contrario
     */
    public static function load(string $path): bool
    {
        if (!file_exists($path)) {
            return false;
        }

        if (!is_readable($path)) {
            return false;
        }

        $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        foreach ($lines as $line) {
            $line = trim($line);

            // Ignorar líneas vacías o comentarios
            if (empty($line) || strpos($line, '#') === 0) {
                continue;
            }

            // Separar por el primer signo '='
            $parts = explode('=', $line, 2);
            if (count($parts) !== 2) {
                continue;
            }

            $key = trim($parts[0]);
            $value = trim($parts[1]);

            // Limpiar comillas iniciales y finales si existen
            if (preg_match('/^"(.*)"$/', $value, $matches)) {
                $value = $matches[1];
            } elseif (preg_match('/^\'(.*)\'$/', $value, $matches)) {
                $value = $matches[1];
            }

            // Registrar en el entorno si no está predefinida por el servidor web
            putenv(sprintf('%s=%s', $key, $value));
            $_ENV[$key] = $value;
            $_SERVER[$key] = $value;
        }

        return true;
    }
}
