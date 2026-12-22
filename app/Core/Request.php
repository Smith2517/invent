<?php

namespace App\Core;

class Request
{
    /**
     * Obtener el método HTTP de la petición (GET, POST, etc.)
     */
    public function getMethod(): string
    {
        return strtoupper($_SERVER['REQUEST_METHOD']);
    }

    /**
     * Obtener la URI limpia de la petición, relativa a la carpeta raíz del proyecto
     */
    public function getUri(): string
    {
        $uri = $_SERVER['REQUEST_URI'] ?? '/';
        
        // Directorio base de la aplicación: la carpeta del front controller, sin el '/public' de la estructura local.
        //   local (XAMPP):       /invent/public/index.php → /invent
        //   Hostinger (raíz):    /index.php               → '' (public_html es la raíz del dominio)
        //   Hostinger (carpeta): /sub/index.php           → /sub
        $scriptName = $_SERVER['SCRIPT_NAME'] ?? '/index.php';
        $baseDir = rtrim(str_replace('\\', '/', dirname($scriptName)), '/');
        if (substr($baseDir, -7) === '/public') {
            $baseDir = substr($baseDir, 0, -7);
        }
        
        if (!empty($baseDir) && strpos($uri, $baseDir) === 0) {
            $uri = substr($uri, strlen($baseDir));
        }
        
        // Quitar parámetros query (?key=val)
        if (($pos = strpos($uri, '?')) !== false) {
            $uri = substr($uri, 0, $pos);
        }
        
        // Asegurar que comience con '/' y quitar barra final si no es la raíz
        $uri = '/' . trim($uri, '/');
        
        return $uri;
    }

    /**
     * Obtener un valor de $_GET sanitizado
     */
    public function query(string $key = null, $default = null)
    {
        if ($key === null) {
            return $this->sanitize($_GET);
        }
        return isset($_GET[$key]) ? $this->sanitize($_GET[$key]) : $default;
    }

    /**
     * Obtener un valor de entrada (POST o GET) sanitizado
     */
    public function input(string $key = null, $default = null)
    {
        if ($key === null) {
            $data = array_merge($_GET, $_POST);
            return $this->sanitize($data);
        }
        if (isset($_POST[$key])) {
            return $this->sanitize($_POST[$key]);
        }
        if (isset($_GET[$key])) {
            return $this->sanitize($_GET[$key]);
        }
        return $default;
    }

    /**
     * Obtener todos los parámetros de entrada fusionados y sanitizados
     */
    public function all(): array
    {
        $data = array_merge($_GET, $_POST);
        return $this->sanitize($data);
    }

    /**
     * Normalizar recursivamente la entrada: sólo recorta espacios (trim).
     *
     * §2.6: la entrada YA NO se escapa con htmlspecialchars(). Escapar al guardar corrompía los datos
     * (" → &quot; en BD, PDF y CSV) y daba una falsa sensación de seguridad. La protección contra XSS
     * se hace al imprimir: htmlspecialchars() en las vistas PHP y esc() en JavaScript.
     */
    private function sanitize($data)
    {
        if (is_array($data)) {
            foreach ($data as $key => $value) {
                $data[$key] = $this->sanitize($value);
            }
            return $data;
        }
        
        if (is_string($data)) {
            return trim($data);
        }
        
        return $data;
    }
    
    /**
     * Obtener datos en bruto de la petición (útil para JSON en peticiones AJAX)
     */
    public function getJson(): array
    {
        $raw = file_get_contents('php://input');
        $decoded = json_decode($raw, true);
        if (is_array($decoded)) {
            return $this->sanitize($decoded);
        }
        return [];
    }
}
