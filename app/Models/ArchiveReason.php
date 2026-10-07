<?php

namespace App\Models;

use App\Core\Model;

/**
 * Fase 8 · Motivos de archivamiento (tabla archive_reasons, migración 007). El catálogo nace vacío: los motivos los
 * define el área usuaria (no se inventan).
 */
class ArchiveReason extends Model
{
    protected string $table = 'archive_reasons';

    /** Motivos vigentes y activos, para selectores */
    public function active(): array
    {
        return $this->db->query("SELECT `id`, `code`, `name` FROM `archive_reasons` WHERE `deleted_at` IS NULL AND `status` = 1 ORDER BY `name`")->fetchAll();
    }
}
