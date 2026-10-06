<?php

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Session;
use App\Core\Validator;
use App\Models\User;
use App\Models\Role;

class UserController extends Controller
{
    private User $userModel;
    private Role $roleModel;

    public function __construct($request, $response)
    {
        parent::__construct($request, $response);
        $this->userModel = new User();
        $this->roleModel = new Role();
    }

    /**
     * Listar todos los usuarios
     */
    public function index()
    {
        $this->authorize('USER_VIEW');
        
        $db = \App\Core\Database::getConnection();
        $stmt = $db->query("
            SELECT u.*, r.name as role_name 
            FROM `users` u 
            JOIN `roles` r ON u.role_id = r.id 
            WHERE u.deleted_at IS NULL
            ORDER BY u.created_at DESC
        ");
        $users = $stmt->fetchAll();
        $roles = $this->roleModel->all();

        $this->render('users/index', [
            'title' => 'Gestión de Usuarios',
            'users' => $users,
            'roles' => $roles
        ]);
    }

    /**
     * API AJAX: Detalle de un usuario
     */
    public function ajaxDetail(array $params)
    {
        $this->authorize('USER_VIEW');
        $id = (int)$params['id'];

        $user = $this->userModel->find($id);

        if (!$user) {
            $this->response->error("El usuario no existe.", 404);
            return;
        }

        // Ocultar password por seguridad
        unset($user['password']);

        $this->response->success("Detalle de usuario obtenido", $user);
    }

    /**
     * API AJAX: Guardar nuevo usuario
     */
    public function ajaxSave()
    {
        $this->authorize('USER_CREATE');

        $username  = trim($this->request->input('username', ''));
        $email     = trim($this->request->input('email', ''));
        $password  = $this->request->input('password', '');
        $fullName  = trim($this->request->input('full_name', ''));
        $roleId    = (int)$this->request->input('role_id', 0);
        $status    = (int)$this->request->input('status', 1);

        // §2.2: sólo el rol 1 asigna el rol 1 o modifica a un usuario del rol 1
        if ((int)Session::get('user_role_id') !== 1 && ($roleId === 1)) {
            $this->response->error("Sólo el Super Administrador puede asignar o modificar ese rol.", 403);
            return;
        }

        if (empty($username) || empty($email) || empty($password) || empty($fullName) || $roleId <= 0) {
            $this->response->error("Por favor, complete todos los campos obligatorios.");
            return;
        }
        if (($invalid = $this->validateRoleAndStatus($roleId, $status)) !== null) {
            $this->response->error($invalid, 422);
            return;
        }
        // Fase 2: formato de correo y longitudes según el esquema
        $invalid = Validator::first(
            Validator::email($email, true),
            Validator::maxLengths('users', ['username' => $username, 'full_name' => $fullName])
        );
        if ($invalid !== null) {
            $this->response->error($invalid, 422);
            return;
        }

        
        // Validar username único
        $conflict = $this->userModel->uniqueConflict(['username' => $username]);
        if ($conflict !== null) {
            $this->response->error($conflict === 'deleted'
                ? "El nombre de usuario ingresado ya existió y fue dado de baja; no puede reutilizarse."
                : "El nombre de usuario ya se encuentra registrado.");
            return;
        }

        // Validar email único
        $conflict = $this->userModel->uniqueConflict(['email' => $email]);
        if ($conflict !== null) {
            $this->response->error($conflict === 'deleted'
                ? "El correo electrónico ingresado ya existió y fue dado de baja; no puede reutilizarse."
                : "El correo electrónico ya se encuentra registrado.");
            return;
        }

        // Crear el usuario
        $passwordHash = password_hash($password, PASSWORD_BCRYPT);
        
        $userId = $this->userModel->create([
            'username' => $username,
            'email' => $email,
            'password' => $passwordHash,
            'full_name' => $fullName,
            'role_id' => $roleId,
            'status' => $status
        ]);

        if ($userId > 0) {
            $this->response->success("Usuario registrado correctamente.");
        } else {
            $this->response->error("No se pudo registrar el usuario.");
        }
    }

    /**
     * API AJAX: Actualizar usuario existente
     */
    public function ajaxUpdate(array $params)
    {
        $this->authorize('USER_EDIT');
        $id = (int)$params['id'];

        $user = $this->userModel->find($id);
        if (!$user) {
            $this->response->error("El usuario no existe.", 404);
            return;
        }

        $username  = trim($this->request->input('username', ''));
        $email     = trim($this->request->input('email', ''));
        $password  = $this->request->input('password', '');
        $fullName  = trim($this->request->input('full_name', ''));
        $roleId    = (int)$this->request->input('role_id', 0);
        $status    = (int)$this->request->input('status', 1);

        // §2.2: sólo el rol 1 asigna el rol 1 o modifica a un usuario del rol 1
        if ((int)Session::get('user_role_id') !== 1 && ($roleId === 1 || (int)$user['role_id'] === 1)) {
            $this->response->error("Sólo el Super Administrador puede asignar o modificar ese rol.", 403);
            return;
        }

        if (empty($username) || empty($email) || empty($fullName) || $roleId <= 0) {
            $this->response->error("Por favor, complete todos los campos obligatorios.");
            return;
        }

        // Fase 1: nadie cambia su propio rol ni su propio estado (evita autoescalamiento y autobloqueo)
        if ($id === (int)Session::get('user_id')
            && ($roleId !== (int)$user['role_id'] || $status !== (int)$user['status'])) {
            $this->response->error("No puede cambiar su propio rol ni su propio estado. Solicítelo a otro administrador.", 403);
            return;
        }
        if (($invalid = $this->validateRoleAndStatus($roleId, $status)) !== null) {
            $this->response->error($invalid, 422);
            return;
        }
        // Fase 2: formato de correo (sólo si cambia, para no bloquear registros previos) y longitudes
        $invalid = Validator::first(
            $email !== (string)$user['email'] ? Validator::email($email, true) : null,
            Validator::maxLengths('users', ['username' => $username, 'full_name' => $fullName])
        );
        if ($invalid !== null) {
            $this->response->error($invalid, 422);
            return;
        }

        // Validar username único excluyendo al actual
        $conflict = $this->userModel->uniqueConflict(['username' => $username], $id);
        if ($conflict !== null) {
            $this->response->error($conflict === 'deleted'
                ? "El nombre de usuario ingresado ya existió y fue dado de baja; no puede reutilizarse."
                : "El nombre de usuario ya está registrado por otro usuario.");
            return;
        }

        // Validar email único excluyendo al actual
        $conflict = $this->userModel->uniqueConflict(['email' => $email], $id);
        if ($conflict !== null) {
            $this->response->error($conflict === 'deleted'
                ? "El correo electrónico ingresado ya existió y fue dado de baja; no puede reutilizarse."
                : "El correo electrónico ya está registrado por otro usuario.");
            return;
        }

        $updateData = [
            'username' => $username,
            'email' => $email,
            'full_name' => $fullName,
            'role_id' => $roleId,
            'status' => $status
        ];

        // Bloqueo manual coherente: status 2 puesto por un administrador = bloqueo indefinido (blocked_until NULL);
        // al reactivar se reinician los intentos. Un bloqueo automático vigente (status 2 sin cambio) se conserva.
        if ($status !== (int)$user['status']) {
            if ($status === 2) {
                $updateData['blocked_until'] = null;
            } elseif ($status === 1) {
                $updateData['login_attempts'] = 0;
                $updateData['blocked_until'] = null;
            }
        }

        // Hashear password solo si se ingresó uno nuevo
        if (!empty($password)) {
            $updateData['password'] = password_hash($password, PASSWORD_BCRYPT);
        }

        $updated = $this->userModel->update($id, $updateData);

        if ($updated) {
            $this->response->success("Usuario actualizado correctamente.");
        } else {
            $this->response->error("No se detectaron cambios o no se pudo actualizar.");
        }
    }

    /**
     * API AJAX: Eliminar usuario (Baja lógica con validación de auto-eliminación)
     */
    public function ajaxDelete(array $params)
    {
        $this->authorize('USER_DELETE');
        $id = (int)$params['id'];

        $user = $this->userModel->find($id);
        if (!$user) {
            $this->response->error("El usuario no existe.", 404);
            return;
        }

        // Validación de Seguridad: Evitar que el usuario se elimine a sí mismo
        $currentUserId = (int)Session::get('user_id');
        if ($id === $currentUserId) {
            $this->response->error("Acción denegada: No puede eliminar su propia cuenta de usuario en sesión.");
            return;
        }

        if ($this->userModel->delete($id)) {
            $this->response->success("Usuario eliminado correctamente.");
        } else {
            $this->response->error("No se pudo eliminar el usuario.");
        }
    }

    /** Fase 1: el rol debe existir (y no estar dado de baja) y el estado debe ser 0, 1 o 2 */
    private function validateRoleAndStatus(int $roleId, int $status): ?string
    {
        if (!in_array($status, [0, 1, 2], true)) {
            return "Estado de usuario no válido.";
        }
        $st = \App\Core\Database::getConnection()->prepare("SELECT COUNT(*) FROM `roles` WHERE `id` = :id AND `deleted_at` IS NULL");
        $st->execute(["id" => $roleId]);
        if ((int)$st->fetchColumn() !== 1) {
            return "El rol seleccionado no existe.";
        }
        return null;
    }
}
