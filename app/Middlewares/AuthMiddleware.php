<?php

namespace App\Middlewares;

use App\Core\Middleware;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Database;
use App\Models\User;

class AuthMiddleware extends Middleware
{
    public function handle(Request $request, Response $response, array $permissions, callable $next)
    {
        // Si no existe el usuario o la sesión es de otra app local, redirigir al login
        if (!Session::has('user_id') || Session::get('app_uid') !== 'invent_patrimonio') {
            Session::destroy();
            Session::init();
            Session::setFlash('error', 'Por favor, inicie sesión para acceder al sistema.');
            $response->redirect('/login');
            return;
        }

        // Verificar el tiempo de inactividad de la sesión
        $lastActivity = Session::get('last_activity', 0);
        $currentTime = time();

        if ($lastActivity > 0 && ($currentTime - $lastActivity) > SESSION_TIMEOUT) {
            // La sesión ha expirado
            Session::destroy();
            Session::init(); // Inicializar una nueva sesión para almacenar el mensaje flash
            Session::setFlash('error', 'Su sesión ha expirado por inactividad. Por favor, ingrese de nuevo.');
            $response->redirect('/login');
            return;
        }

        // §2.4: revalidar en cada petición el usuario, su estado, su rol y sus permisos (no confiar en la sesión).
        // El bloqueo temporal por intentos de login (status 2 con blocked_until) no cierra una sesión ya abierta.
        $stmt = Database::getConnection()->prepare(
            'SELECT u.id, u.username, u.full_name, u.role_id, u.status, u.blocked_until, r.name AS role_name
             FROM `users` u JOIN `roles` r ON r.id = u.role_id
             WHERE u.id = :id AND u.deleted_at IS NULL'
        );
        $stmt->execute(['id' => (int)Session::get('user_id')]);
        $user = $stmt->fetch(\PDO::FETCH_ASSOC);
        // Se cierra la sesión si el usuario fue eliminado, desactivado o bloqueado MANUALMENTE (status 2 sin
        // blocked_until). El bloqueo automático por intentos fallidos (con blocked_until) no corta sesiones abiertas.
        $manualBlock = $user && (int)$user['status'] === 2 && empty($user['blocked_until']);
        if (!$user || (int)$user['status'] === 0 || $manualBlock) {
            Session::destroy();
            Session::init();
            session_regenerate_id(true);
            Session::setFlash('error', 'Su cuenta ya no está habilitada. Contacte al administrador.');
            $response->redirect('/login');
            return;
        }
        Session::set('user_name', $user['username']);
        Session::set('user_fullname', $user['full_name']);
        Session::set('user_role_id', (int)$user['role_id']);
        Session::set('user_role_name', $user['role_name']);
        Session::set('user_permissions', (new User())->getPermissions((int)$user['role_id']));

        // Actualizar la marca de tiempo de última actividad
        Session::set('last_activity', $currentTime);

        // Continuar con la petición
        $next();
    }
}
