<?php

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Session;
use App\Models\User;

class AuthController extends Controller
{
    /** §2.7: un único mensaje para usuario inexistente, clave errónea, cuenta desactivada o bloqueada */
    private const GENERIC_LOGIN_ERROR = 'Credenciales de acceso incorrectas.';

    private User $userModel;

    public function __construct($request, $response)
    {
        parent::__construct($request, $response);
        $this->userModel = new User();
    }

    /**
     * Mostrar vista de inicio de sesión
     */
    public function login()
    {
        if (Session::has('user_id') && Session::get('app_uid') === 'invent_patrimonio') {
            $this->response->redirect('/');
            return;
        }

        $error = Session::getFlash('error');
        $success = Session::getFlash('success');

        $this->render('auth/login', [
            'title' => 'Iniciar Sesión',
            'error' => $error,
            'success' => $success
        ], 'auth');
    }

    /**
     * Procesar solicitud de inicio de sesión
     */
    public function loginPost()
    {
        $username = $this->request->input('username', '');
        $password = $this->request->input('password', '');

        if (empty($username) || empty($password)) {
            Session::setFlash('error', 'Por favor, ingrese su usuario y contraseña.');
            $this->response->redirect('/login');
            return;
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
            Session::setFlash('error', self::GENERIC_LOGIN_ERROR);
            $this->response->redirect('/login');
            return;
        }

        // Cuenta desactivada (status = 0): rechazar antes de verificar la contraseña,
        // con el mismo mensaje genérico que credenciales incorrectas
        if ((int)$user['status'] === 0) {
            Session::setFlash('error', self::GENERIC_LOGIN_ERROR);
            $this->response->redirect('/login');
            return;
        }

        // Validar si la cuenta está bloqueada temporalmente (status = 2)
        if ($user['status'] == 2) {
            // Bloqueo manual de un administrador (blocked_until NULL): indefinido, no se levanta solo.
            // Antes strtotime(NULL) se tomaba como "vencido" y el usuario quedaba desbloqueado al intentar entrar.
            if (empty($user['blocked_until'])) {
                Session::setFlash('error', self::GENERIC_LOGIN_ERROR);
                $this->response->redirect('/login');
                return;
            }
            $currentTime = time();
            $blockedUntil = strtotime($user['blocked_until']);

            if ($blockedUntil > $currentTime) {
                Session::setFlash('error', self::GENERIC_LOGIN_ERROR);   // §2.7: sin revelar que la cuenta existe y está bloqueada
                $this->response->redirect('/login');
                return;
            } else {
                // El tiempo de bloqueo ya expiró, desbloquear
                $this->userModel->resetAttempts($user['id']);
                $user['status'] = 1;
            }
        }

        // Verificar la contraseña
        // §2.6 (transición, RETIRAR EN 2C): hasta ahora la contraseña se escapaba antes de calcular el hash. Si coincide la
        // forma escapada, se acepta y se vuelve a calcular el hash con la contraseña real (migración silenciosa).
        $passwordOk = password_verify($password, $user['password']);
        $legacyPassword = htmlspecialchars($password, ENT_QUOTES, 'UTF-8');
        if (!$passwordOk && $legacyPassword !== $password && password_verify($legacyPassword, $user['password'])) {
            $passwordOk = true;
            $this->userModel->update($user['id'], ['password' => password_hash($password, PASSWORD_BCRYPT)]);
        }

        if ($passwordOk) {
            // Reiniciar intentos fallidos tras inicio exitoso
            $this->userModel->resetAttempts($user['id']);
            
            // Obtener los permisos asociados al rol
            $permissions = $this->userModel->getPermissions($user['role_id']);

            // §2.3: nuevo ID de sesión al autenticarse (evita fijación de sesión) y nuevo token CSRF
            Session::regenerate();
            Session::remove('csrf_token');

            // Guardar variables de sesión
            Session::set('user_id', $user['id']);
            Session::set('app_uid', 'invent_patrimonio');
            Session::set('user_name', $user['username']);
            Session::set('user_fullname', $user['full_name']);
            Session::set('user_role_id', $user['role_id']);
            Session::set('user_role_name', $user['role_name']);
            Session::set('user_permissions', $permissions);
            Session::set('last_activity', time());

            // Actualizar la última fecha de login
            $this->userModel->update($user['id'], [
                'last_login' => date('Y-m-d H:i:s')
            ]);

            $this->response->redirect('/');
        } else {
            // Incrementar los intentos fallidos
            $this->userModel->incrementAttempts($user['id'], $user['login_attempts']);
            // §2.7: el mismo mensaje que para un usuario inexistente (sin "le quedan N intentos")
            Session::setFlash('error', self::GENERIC_LOGIN_ERROR);
            $this->response->redirect('/login');
        }
    }

    /**
     * Cerrar sesión del usuario (§2.11: sólo por POST, con CSRF)
     */
    public function logout()
    {
        $reason = $this->request->input('reason', '');
        Session::destroy();
        Session::init();
        session_regenerate_id(true);   // HA-05: ID nuevo también al cerrar sesión
        if ($reason === 'timeout') {
            Session::setFlash('error', 'Su sesión ha expirado por inactividad. Por favor, ingrese de nuevo.');
        } else {
            Session::setFlash('success', 'Sesión cerrada correctamente.');
        }
        $this->response->redirect('/login');
    }

    /**
     * Mostrar página 403 - Acceso Prohibido
     */
    public function forbidden()
    {
        $this->render('errors/403', [
            'title' => 'Acceso Denegado'
        ], 'auth');
    }
}
