<?php

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Core\Model;

/**
 * Fase 8 · CRUD común de los catálogos operativos simples (código + nombre [+ descripción] + estado): categorías de
 * bienes (Fase 13: se retiró el de motivos de archivamiento). Mismo patrón y permisos que los catálogos existentes (p.ej. causales de baja):
 * CATALOG_VIEW consulta, CATALOG_EDIT registra y edita, CATALOG_DELETE da de baja (lógica) si no está en uso.
 */
abstract class OperationalCatalogController extends Controller
{
    /** Configuración del catálogo: model, table, view, title, label (singular), usage_column (assets), has_description */
    abstract protected function config(): array;

    private function model(): Model
    {
        $class = $this->config()['model'];
        return new $class();
    }

    public function index()
    {
        $this->authorize('CATALOG_VIEW');
        $cfg = $this->config();
        $items = Database::getConnection()->query("
            SELECT t.*, (SELECT COUNT(*) FROM `assets` a WHERE a.`{$cfg['usage_column']}` = t.id) AS assets_count
            FROM `{$cfg['table']}` t WHERE t.deleted_at IS NULL ORDER BY t.name
        ")->fetchAll();
        $this->render('catalogs/operational', ['title' => $cfg['title'], 'items' => $items, 'cfg' => $cfg]);
    }

    public function ajaxDetail(array $params)
    {
        $this->authorize('CATALOG_VIEW');
        $item = $this->model()->find((int)$params['id']);
        if (!$item) {
            $this->response->error("El registro no existe.", 404);
            return;
        }
        $this->response->success("Detalle obtenido", $item);
    }

    public function ajaxSave()
    {
        $this->authorize('CATALOG_EDIT');
        $this->persist(null);
    }

    public function ajaxUpdate(array $params)
    {
        $this->authorize('CATALOG_EDIT');
        $id = (int)$params['id'];
        if (!$this->model()->find($id)) {
            $this->response->error("El registro no existe.", 404);
            return;
        }
        $this->persist($id);
    }

    /** Alta o edición con las validaciones comunes de catálogos (Fase 2): obligatorios, longitudes, estado 0/1, código único */
    private function persist(?int $id): void
    {
        $cfg = $this->config();
        $code = strtoupper(trim((string)$this->request->input('code', '')));
        $name = mb_strtoupper(trim((string)$this->request->input('name', '')), 'UTF-8');   // multibyte: "í" → "Í"
        $statusRaw = (string)$this->request->input('status', '1');

        if ($code === '' || $name === '') {
            $this->response->error("Complete los campos obligatorios: Código y Nombre.", 422);
            return;
        }
        if (!preg_match('/^[A-Z0-9_-]{1,20}$/', $code)) {
            $this->response->error("El código sólo admite letras, números, guion y guion bajo (máximo 20 caracteres).", 422);
            return;
        }
        $record = ['code' => $code, 'name' => $name, 'status' => $statusRaw];
        if ($cfg['has_description']) {
            $description = trim((string)$this->request->input('description', ''));
            $record['description'] = $description !== '' ? $description : null;
        }
        if (($invalid = $this->validateCatalogData($cfg['table'], $record)) !== null) {
            $this->response->error($invalid, 422);
            return;
        }
        $record['status'] = (int)$record['status'];

        $model = $this->model();
        $conflict = $model->uniqueConflict(['code' => $code], $id);
        if ($conflict !== null) {
            $this->response->error($conflict === 'deleted'
                ? "El código ingresado ya existió y fue dado de baja; no puede reutilizarse."
                : "El código ya está registrado.", 422);
            return;
        }

        $ok = $id === null ? $model->create($record) > 0 : $model->update($id, $record);
        if ($ok) {
            $this->response->success($id === null ? "Registro guardado correctamente." : "Registro actualizado correctamente.");
        } else {
            $this->response->error("No se pudo guardar el registro.");
        }
    }

    public function ajaxDelete(array $params)
    {
        $this->authorize('CATALOG_DELETE');
        $cfg = $this->config();
        $id = (int)$params['id'];
        $model = $this->model();
        if (!$model->find($id)) {
            $this->response->error("El registro no existe.", 404);
            return;
        }
        // En uso por cualquier bien (incluidos archivados y dados de baja: su historial lo referencia)
        $stmt = Database::getConnection()->prepare("SELECT COUNT(*) FROM `assets` WHERE `{$cfg['usage_column']}` = :id");
        $stmt->execute(['id' => $id]);
        if ((int)$stmt->fetchColumn() > 0) {
            $this->response->error("No se puede eliminar porque hay bienes patrimoniales que usan este registro ({$cfg['label']}). Puede marcarlo como inactivo.", 422);
            return;
        }
        if ($model->delete($id)) {
            $this->response->success("Registro eliminado correctamente.");
        } else {
            $this->response->error("No se pudo eliminar el registro.");
        }
    }
}
