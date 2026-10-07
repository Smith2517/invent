<?php

namespace App\Controllers;

/** Fase 8 · Catálogo de categorías operativas de bienes (/asset-categories) */
class AssetCategoryController extends OperationalCatalogController
{
    protected function config(): array
    {
        return [
            'model' => \App\Models\AssetCategory::class, 'table' => 'asset_categories', 'title' => 'Categorías de Bienes',
            'label' => 'categoría', 'usage_column' => 'category_id', 'has_description' => true,
            'route' => 'asset-categories', 'icon' => 'fa-tags',
            'intro' => 'Clasificación operativa de INVENT (no son los grupos ni subgrupos contables de AVALON). Los bienes heredados figuran como SIN CATEGORÍA hasta que se clasifiquen.',
        ];
    }
}
