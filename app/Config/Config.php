<?php
/**
 * Configuración global de la aplicación
 */

// Cargar cargador de variables de entorno (.env) de forma manual (antes de registrar el autoloader)
require_once dirname(__DIR__) . '/Core/Env.php';
\App\Core\Env::load(dirname(dirname(__DIR__)) . '/.env');

// Definición de zona horaria
date_default_timezone_set('America/Lima');

// Configuración de la base de datos (con fallback seguro)
define('DB_HOST', getenv('DB_HOST') ?: 'localhost');
define('DB_USER', getenv('DB_USER') ?: 'root');
define('DB_PASS', getenv('DB_PASS') !== false ? getenv('DB_PASS') : '');
define('DB_NAME', getenv('DB_NAME') ?: 'db_patrimonio');
define('DB_CHARSET', 'utf8mb4');

// URL Base del Sistema
if (getenv('BASE_URL')) {
    define('BASE_URL', getenv('BASE_URL'));
} else {
    // Detectar dinámicamente protocolo, host y puerto
    $protocol = (isset($_SERVER['HTTPS']) && ($_SERVER['HTTPS'] === 'on' || $_SERVER['HTTPS'] === 1) || isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https') ? 'https://' : 'http://';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    define('BASE_URL', $protocol . $host . '/invent');
}

// Directorio Raíz del Servidor
define('ROOT_DIR', dirname(dirname(__DIR__)));

// Detectar dinámicamente el directorio público (public_html en Hostinger, public en local)
define('PUBLIC_DIR_NAME', is_dir(ROOT_DIR . '/public_html') ? 'public_html' : 'public');
define('PUBLIC_DIR', ROOT_DIR . '/' . PUBLIC_DIR_NAME);

// Prefijo de URL para los recursos estáticos (CSS, JS, uploads)
define('ASSET_URL_PREFIX', (PUBLIC_DIR_NAME === 'public') ? '/public' : '');

// Duración máxima de la sesión por inactividad (en segundos: 45 minutos = 2700s)
define('SESSION_TIMEOUT', 2700);

// Nivel de entorno: development o production
define('APP_ENV', getenv('APP_ENV') ?: 'development');

// §2.12: los errores se registran siempre en el log y NUNCA se muestran al cliente, salvo que se pida
// explícitamente APP_DEBUG=1 en un entorno de desarrollo (el .env de producción puede decir "development").
error_reporting(E_ALL);
ini_set('log_errors', 1);
$appDebug = APP_ENV === 'development' && getenv('APP_DEBUG') === '1';
ini_set('display_errors', $appDebug ? 1 : 0);
ini_set('display_startup_errors', $appDebug ? 1 : 0);
unset($appDebug);
