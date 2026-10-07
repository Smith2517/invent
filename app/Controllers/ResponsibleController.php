<?php

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Session;
use App\Core\Validator;
use App\Models\Responsible;
use App\Models\Office;

class ResponsibleController extends Controller
{
    private Responsible $responsibleModel;
    private Office $officeModel;

    public function __construct($request, $response)
    {
        parent::__construct($request, $response);
        $this->responsibleModel = new Responsible();
        $this->officeModel = new Office();
    }

    /**
     * Vista principal del CRUD de Responsables
     */
    public function index()
    {
        $this->authorize('CATALOG_VIEW');

        $responsibles = $this->responsibleModel->allWithOffice();
        $offices = $this->officeModel->all();

        $this->render('responsibles/index', [
            'title' => 'Responsables de Custodio',
            'responsibles' => $responsibles,
            'offices' => $offices
        ]);
    }

    /**
     * API AJAX: Detalle de un responsable
     */
    public function ajaxDetail(array $params)
    {
        $this->authorize('CATALOG_VIEW');
        $id = (int)$params['id'];

        $responsible = $this->responsibleModel->find($id);

        if (!$responsible) {
            $this->response->error("El responsable no existe.", 404);
            return;
        }

        $this->response->success("Detalle de responsable obtenido", $responsible);
    }

    /**
     * API AJAX: Guardar nuevo responsable
     */
    public function ajaxSave()
    {
        $this->authorize('CATALOG_EDIT');

        $dni = trim($this->request->input('dni', ''));
        $names = trim($this->request->input('names', ''));
        $surnames = trim($this->request->input('surnames', ''));
        $position = trim($this->request->input('position', ''));
        $office_id_input = (int)$this->request->input('office_id', 0);
        $office_id = $office_id_input > 0 ? $office_id_input : null;
        $email = trim($this->request->input('email', ''));
        $phone = trim($this->request->input('phone', ''));
        $status = (int)$this->request->input('status', 1);

        if (empty($dni) || empty($names) || empty($surnames)) {
            $this->response->error("Complete todos los campos obligatorios (Código del responsable, Nombres y Apellidos).");
            return;
        }
        // Fase 2: formato de DNI/código, correo y oficina existente y activa
        $err = Validator::first(
            Validator::dni($dni),
            Validator::email($email),
            $office_id ? Validator::reference('offices', $office_id, 'oficina') : null
        );
        if ($err !== null) {
            $this->response->error($err, 422);
            return;
        }

        // Validar unicidad del DNI
        $conflict = $this->responsibleModel->uniqueConflict(['dni' => $dni]);
        if ($conflict !== null) {
            $this->response->error($conflict === 'deleted'
                ? "El código del responsable ya existió y fue dado de baja; no puede reutilizarse."
                : "El código del responsable ya se encuentra registrado.");
            return;
        }

        $record = [
            'dni' => $dni,
            'names' => $names,
            'surnames' => $surnames,
            'position' => !empty($position) ? $position : null,
            'office_id' => $office_id,
            'email' => !empty($email) ? $email : null,
            'phone' => !empty($phone) ? $phone : null,
            'status' => $status
        ];
        // Fase 2: longitudes según el esquema y estado 0/1 (evita truncamientos y valores fuera de rango)
        if (($invalid = $this->validateCatalogData('responsibles', $record)) !== null) {
            $this->response->error($invalid, 422);
            return;
        }
        $responsibleId = $this->responsibleModel->create($record);

        if ($responsibleId > 0) {
            $this->response->success("Responsable de custodio registrado correctamente.");
        } else {
            $this->response->error("No se pudo registrar el responsable de custodio.");
        }
    }

    /**
     * API AJAX: Actualizar responsable existente
     */
    public function ajaxUpdate(array $params)
    {
        $this->authorize('CATALOG_EDIT');
        $id = (int)$params['id'];

        $responsible = $this->responsibleModel->find($id);
        if (!$responsible) {
            $this->response->error("El responsable no existe.", 404);
            return;
        }

        $dni = trim($this->request->input('dni', ''));
        $names = trim($this->request->input('names', ''));
        $surnames = trim($this->request->input('surnames', ''));
        $position = trim($this->request->input('position', ''));
        $office_id_input = (int)$this->request->input('office_id', 0);
        $office_id = $office_id_input > 0 ? $office_id_input : null;
        $email = trim($this->request->input('email', ''));
        $phone = trim($this->request->input('phone', ''));
        $status = (int)$this->request->input('status', 1);

        if (empty($dni) || empty($names) || empty($surnames)) {
            $this->response->error("Complete todos los campos obligatorios (Código del responsable, Nombres y Apellidos).");
            return;
        }
        // Fase 2: las reglas se aplican a los valores que cambian (hay códigos internos y oficinas históricas)
        $err = Validator::first(
            $dni !== (string)$responsible['dni'] ? Validator::dni($dni) : null,
            $email !== (string)$responsible['email'] ? Validator::email($email) : null,
            $office_id ? Validator::reference('offices', $office_id, 'oficina', true, $responsible['office_id']) : null
        );
        if ($err !== null) {
            $this->response->error($err, 422);
            return;
        }

        // Validar unicidad del DNI excluyendo al actual
        $conflict = $this->responsibleModel->uniqueConflict(['dni' => $dni], $id);
        if ($conflict !== null) {
            $this->response->error($conflict === 'deleted'
                ? "El código del responsable ya existió y fue dado de baja; no puede reutilizarse."
                : "El código del responsable ya está registrado por otro responsable.");
            return;
        }

        $record = [
            'dni' => $dni,
            'names' => $names,
            'surnames' => $surnames,
            'position' => !empty($position) ? $position : null,
            'office_id' => $office_id,
            'email' => !empty($email) ? $email : null,
            'phone' => !empty($phone) ? $phone : null,
            'status' => $status
        ];
        // Fase 2: longitudes según el esquema y estado 0/1 (evita truncamientos y valores fuera de rango)
        if (($invalid = $this->validateCatalogData('responsibles', $record)) !== null) {
            $this->response->error($invalid, 422);
            return;
        }
        $updated = $this->responsibleModel->update($id, $record);

        if ($updated) {
            $this->response->success("Responsable de custodio actualizado correctamente.");
        } else {
            $this->response->error("No se detectaron cambios o no se pudo actualizar.");
        }
    }

    /**
     * API AJAX: Eliminar responsable (Baja lógica con validación de integridad)
     */
    public function ajaxDelete(array $params)
    {
        $this->authorize('CATALOG_EDIT');
        $id = (int)$params['id'];

        $responsible = $this->responsibleModel->find($id);
        if (!$responsible) {
            $this->response->error("El responsable no existe.", 404);
            return;
        }

        // Validación de integridad relacional: no debe estar asignado a ningún bien patrimonial activo
        $db = \App\Core\Database::getConnection();
        $stmt = $db->prepare("SELECT COUNT(*) FROM `assets` WHERE `responsible_id` = :id AND `operational_status` IN ('ACTIVO', 'ARCHIVADO')");
        $stmt->execute(['id' => $id]);
        if ($stmt->fetchColumn() > 0) {
            $this->response->error("No se puede eliminar el responsable porque tiene bienes patrimoniales asignados bajo su custodia.");
            return;
        }

        if ($this->responsibleModel->delete($id)) {
            $this->response->success("Responsable eliminado correctamente.");
        } else {
            $this->response->error("No se pudo eliminar el responsable.");
        }
    }

    /**
     * API AJAX: Búsqueda rápida para el selector modal de Bienes
     */
    public function ajaxLookup()
    {
        $this->authorize('ASSET_VIEW');
        $term = trim($this->request->input('term', ''));
        $data = $this->responsibleModel->search($term, 200);
        $this->response->json(['success' => true, 'data' => $data]);
    }
}
