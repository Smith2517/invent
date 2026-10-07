<?php

namespace App\Models;

use App\Core\Model;

/**
 * Fase 8 · Categorías operativas de INVENT (tabla asset_categories, migración 007). No son los grupos ni los subgrupos
 * contables de AVALON. Los bienes existentes quedan "sin categoría" hasta que alguien los clasifique.
 */
class AssetCategory extends Model
{
    protected string $table = 'asset_categories';

    /** Categorías vigentes y activas, para selectores */
    public function active(): array
    {
        return $this->db->query("SELECT `id`, `code`, `name` FROM `asset_categories` WHERE `deleted_at` IS NULL AND `status` = 1 ORDER BY `name`")->fetchAll();
    }
}
