<?php

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Session;
use App\Models\User;
use App\Services\CredentialVerifier;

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

        // INVENT Mobile (Fase 2): la verificación (usuario inexistente, desactivado o bloqueado, contraseña, intentos,
        // compatibilidad §2.6) se movió SIN CAMBIOS a CredentialVerifier, que comparte con la API móvil.
        [$result, $user] = (new CredentialVerifier($this->userModel))->verify($username, $password);

        if ($result === CredentialVerifier::OK) {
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
            // §2.7: el mismo mensaje para usuario inexistente, desactivado, bloqueado o clave errónea (sin "le quedan N
            // intentos"); los intentos fallidos los cuenta CredentialVerifier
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
