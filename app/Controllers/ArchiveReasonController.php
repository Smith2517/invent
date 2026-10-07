<?php

namespace App\Controllers;

/** Fase 8 · Catálogo de motivos de archivamiento (/archive-reasons) */
class ArchiveReasonController extends OperationalCatalogController
{
    protected function config(): array
    {
        return [
            'model' => \App\Models\ArchiveReason::class, 'table' => 'archive_reasons', 'title' => 'Motivos de Archivamiento',
            'label' => 'motivo de archivamiento', 'usage_column' => 'archive_reason_id', 'has_description' => false,
            'route' => 'archive-reasons', 'icon' => 'fa-box-archive',
            'intro' => 'Motivos por los que un bien se archiva (sigue en el padrón y es inventariable, pero no está en uso operativo). Los define el área usuaria.',
        ];
    }
}
