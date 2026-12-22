<?php
// Vista de Toma de Inventario Físico Anual
$activeYear = $activeCampaign ? $activeCampaign['year'] : date('Y');
// Fase 4: campaña cerrada = histórica (sólo consulta). $invPerms lo calcula el controlador (el servidor revalida cada acción).
$campaignClosed = $activeCampaign && ($activeCampaign['status'] ?? '') === 'CLOSED';
$invPerms = $invPerms ?? ['manage' => false, 'verify' => false, 'annul' => false];
?>

<style>
/* Estilos modernos para Toma de Inventario Físico */
.inventory-hero-card {
    background: linear-gradient(135deg, #0d6efd 0%, #0b5ed7 100%);
    border-radius: 1rem;
    color: #fff;
    padding: 1.5rem;
    box-shadow: 0 10px 25px -5px rgba(13, 110, 253, 0.25);
}
.kpi-stat-card {
    background: #ffffff;
    border-radius: 0.85rem;
    border: 1px solid #e2e8f0;
    padding: 1.15rem;
    transition: transform 0.2s ease, box-shadow 0.2s ease;
    box-shadow: 0 2px 4px rgba(0,0,0,0.02);
}
.kpi-stat-card:hover {
    transform: translateY(-2px);
    box-shadow: 0 8px 16px -2px rgba(0,0,0,0.06);
}
.custom-inventory-tabs .nav-link {
    color: #475569;
    border: 1px solid transparent;
    transition: all 0.2s ease;
    background-color: transparent;
}
.custom-inventory-tabs .nav-link:hover {
    background-color: #f8fafc;
    color: #0f172a;
}
.custom-inventory-tabs .nav-link.active {
    background-color: #0f172a !important;
    color: #ffffff !important;
    box-shadow: 0 4px 12px rgba(15, 23, 42, 0.15);
}
.custom-inventory-tabs .nav-link.active i {
    color: #38bdf8 !important;
}
.custom-inventory-tabs .nav-link.active .badge {
    background-color: rgba(255, 255, 255, 0.2) !important;
    color: #ffffff !important;
    border: none !important;
}
.scan-input-box {
    border: 2px solid #0d6efd;
    box-shadow: 0 0 0 0.25rem rgba(13, 110, 253, 0.15);
    border-radius: 0.75rem;
    font-size: 1.1rem;
}
.asset-scan-card {
    border: 1px solid #e2e8f0;
    border-radius: 0.85rem;
    background: #ffffff;
    box-shadow: 0 4px 12px rgba(0,0,0,0.03);
}
.verification-badge-verified {
    background-color: rgba(25, 135, 84, 0.12);
    color: #198754;
    border: 1px solid rgba(25, 135, 84, 0.25);
}
.verification-badge-pending {
    background-color: rgba(255, 193, 7, 0.12);
    color: #b45309;
    border: 1px solid rgba(255, 193, 7, 0.25);
}
.verification-badge-missing {
    background-color: rgba(220, 53, 69, 0.12);
    color: #dc3545;
    border: 1px solid rgba(220, 53, 69, 0.25);
}
#qr-reader-container {
    width: 100%;
    max-width: 480px;
    margin: 0 auto;
    border-radius: 0.75rem;
    overflow: hidden;
}
</style>

<!-- ==========================================================================
   CABECERA PRINCIPAL Y SELECTOR DE AÑO FISCAL DE INVENTARIO
   ========================================================================== -->
<div class="row align-items-center mb-4 g-3">
    <div class="col-lg-7">
        <div class="d-flex align-items-center gap-3">
            <div class="bg-primary text-white rounded-3 p-3 d-flex align-items-center justify-content-center shadow-sm" style="width: 50px; height: 50px;">
                <i class="fa-solid fa-qrcode fa-xl"></i>
            </div>
            <div>
                <h4 class="fw-bold text-dark mb-0">Toma de Inventario Físico</h4>
                <p class="text-muted small mb-0">Constatación patrimonial en campo con lector QR e impresión térmica individual (1x1)</p>
            </div>
        </div>
    </div>
    
    <!-- Selector de Campaña / Año -->
    <div class="col-lg-5 text-lg-end">
        <div class="d-inline-flex align-items-center gap-2 bg-white p-2 rounded-3 border shadow-xs">
            <span class="text-muted small fw-semibold ps-2"><i class="fa-regular fa-calendar-check text-primary me-1"></i> AÑO:</span>
            <select class="form-select form-select-sm border-0 bg-light fw-bold text-primary rounded-2 pe-4" id="selectActiveCampaign" style="min-width: 180px;">
                <?php if (empty($campaigns)): ?>
                    <option value="">Sin campañas registradas</option>
                <?php else: ?>
                    <?php foreach ($campaigns as $camp): ?>
                        <option value="<?= $camp['id'] ?>" <?= ($activeCampaign && $activeCampaign['id'] == $camp['id']) ? 'selected' : '' ?>>
                            <?= htmlspecialchars($camp['title']) ?> (<?= $camp['year'] ?>) <?= $camp['status'] === 'OPEN' ? '🟢' : '🔒' ?>
                        </option>
                    <?php endforeach; ?>
                <?php endif; ?>
            </select>
            
            <?php if ($activeCampaign): ?>
                <!-- Fase 4: estado de la campaña activa -->
                <span class="badge rounded-pill <?= $campaignClosed ? 'bg-secondary' : 'bg-success' ?> text-nowrap" id="badgeCampaignStatus">
                    <i class="fa-solid <?= $campaignClosed ? 'fa-lock' : 'fa-circle-play' ?> me-1"></i><?= $campaignClosed ? 'Cerrada' : 'En ejecución' ?>
                </span>
            <?php endif; ?>
            <?php if (!empty($invPerms['manage'])): ?>
                <?php if ($activeCampaign && !$campaignClosed): ?>
                    <button type="button" class="btn btn-sm btn-outline-secondary rounded-2 text-nowrap" id="btnEditCampaign" title="Editar título, descripción y fechas de la campaña">
                        <i class="fa-solid fa-pen"></i>
                    </button>
                    <button type="button" class="btn btn-sm btn-outline-danger rounded-2 text-nowrap" id="btnCloseCampaign" title="Cerrar la campaña (queda como histórica)">
                        <i class="fa-solid fa-lock me-1"></i> Cerrar
                    </button>
                <?php endif; ?>
                <button type="button" class="btn btn-sm btn-outline-primary rounded-2 text-nowrap" data-bs-toggle="modal" data-bs-target="#newCampaignModal" title="Aperturar nuevo año de inventario">
                    <i class="fa-solid fa-plus me-1"></i> Nuevo Año
                </button>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php if ($campaignClosed): ?>
<!-- Fase 4: campaña histórica (sólo consulta) -->
<div class="alert alert-secondary d-flex align-items-center gap-2 py-2 mb-3" id="alertCampaignClosed">
    <i class="fa-solid fa-lock"></i>
    <div class="small">
        <strong>Campaña <?= (int)$activeYear ?> cerrada</strong>
        <?php if (!empty($activeCampaign['closed_at'])): ?>
            el <?= htmlspecialchars(date('d/m/Y H:i', strtotime($activeCampaign['closed_at']))) ?><?= !empty($closedByName) ? ' por ' . htmlspecialchars($closedByName) : '' ?>.
        <?php endif; ?>
        Es información histórica: puede consultar sus resultados, pero no registrar, modificar ni anular verificaciones.
    </div>
</div>
<?php endif; ?>

<!-- ==========================================================================
   MÉTRICAS KPI Y PROGRESO DE LA CAMPAÑA ACTIVA
   ========================================================================== -->
<div class="row g-3 mb-4">
    <!-- Total Padrón -->
    <div class="col-6 col-md-3">
        <div class="kpi-stat-card">
            <div class="d-flex align-items-center justify-content-between mb-2">
                <span class="text-muted fs-8 fw-semibold text-uppercase">PADRÓN DE ACTIVOS</span>
                <span class="badge bg-secondary bg-opacity-10 text-secondary rounded-pill p-1.5"><i class="fa-solid fa-boxes-stacked"></i></span>
            </div>
            <h3 class="fw-bold text-dark mb-0 font-monospace" id="kpiTotalAssets"><?= number_format($stats['total_assets']) ?></h3>
            <span class="text-muted fs-8">Bienes patrimoniales activos</span>
        </div>
    </div>

    <!-- Inventariados Este Año -->
    <div class="col-6 col-md-3">
        <div class="kpi-stat-card border-success border-opacity-25 bg-success bg-opacity-10">
            <div class="d-flex align-items-center justify-content-between mb-2">
                <span class="text-success fs-8 fw-bold text-uppercase">INVENTARIADOS (<?= $activeYear ?>)</span>
                <span class="badge bg-success text-white rounded-pill p-1.5"><i class="fa-solid fa-check"></i></span>
            </div>
            <h3 class="fw-bold text-success mb-0 font-monospace" id="kpiVerifiedCount"><?= number_format($stats['verified_count']) ?></h3>
            <span class="text-success fs-8 fw-semibold" id="kpiProgressPct"><?= $stats['progress_pct'] ?>% completado</span>
        </div>
    </div>

    <!-- Pendientes -->
    <div class="col-6 col-md-3">
        <div class="kpi-stat-card border-warning border-opacity-25 bg-warning bg-opacity-10">
            <div class="d-flex align-items-center justify-content-between mb-2">
                <span class="text-warning text-dark fs-8 fw-bold text-uppercase">PENDIENTES</span>
                <span class="badge bg-warning text-dark rounded-pill p-1.5"><i class="fa-regular fa-clock"></i></span>
            </div>
            <h3 class="fw-bold text-dark mb-0 font-monospace" id="kpiPendingCount"><?= number_format($stats['pending_count']) ?></h3>
            <span class="text-muted fs-8">Faltan por constatar</span>
        </div>
    </div>

    <!-- Faltantes / No Ubicados -->
    <div class="col-6 col-md-3">
        <div class="kpi-stat-card border-danger border-opacity-25 bg-danger bg-opacity-10">
            <div class="d-flex align-items-center justify-content-between mb-2">
                <span class="text-danger fs-8 fw-bold text-uppercase">NO UBICADOS / FALTANTES</span>
                <span class="badge bg-danger text-white rounded-pill p-1.5"><i class="fa-solid fa-triangle-exclamation"></i></span>
            </div>
            <h3 class="fw-bold text-danger mb-0 font-monospace" id="kpiMissingCount"><?= number_format($stats['missing_count']) ?></h3>
            <span class="text-danger fs-8">Bienes observados en campo</span>
        </div>
    </div>
</div>

<!-- Fase 4: detalle del avance de la campaña (encontrados, condición física constatada y observaciones) -->
<div class="d-flex flex-wrap align-items-center gap-2 small text-muted mb-4 mt-n2" id="kpiDetailRow">
    <div class="progress flex-grow-1" style="height: 6px; min-width: 160px;" title="Avance de la campaña">
        <div class="progress-bar bg-success" id="kpiProgressBar" role="progressbar" style="width: <?= (float)$stats['progress_pct'] ?>%"></div>
    </div>
    <span>Encontrados: <strong id="kpiFoundCount"><?= number_format($stats['found_count']) ?></strong></span>
    <span>· Bueno <strong id="kpiCondBueno"><?= (int)$stats['status_bueno'] ?></strong></span>
    <span>· Regular <strong id="kpiCondRegular"><?= (int)$stats['status_regular'] ?></strong></span>
    <span>· Malo <strong id="kpiCondMalo"><?= (int)$stats['status_malo'] ?></strong></span>
    <span>· Chatarra <strong id="kpiCondChatarra"><?= (int)$stats['status_chatarra'] ?></strong></span>
    <span>· Para reparación <strong id="kpiCondParaReparacion"><?= (int)($stats['status_para_reparacion'] ?? 0) ?></strong></span>
    <span>· Para baja <strong id="kpiCondParaBaja"><?= (int)($stats['status_para_baja'] ?? 0) ?></strong></span>
    <span>· Con observaciones <strong id="kpiWithObs"><?= (int)($stats['with_observations'] ?? 0) ?></strong></span>
</div>

<!-- ==========================================================================
   NAVEGACIÓN POR PESTAÑAS (TABS PRINCIPALES DEL MÓDULO)
   ========================================================================== -->
<div class="card border rounded-4 shadow-sm bg-white p-2 mb-4">
    <ul class="nav nav-pills custom-inventory-tabs gap-2" id="inventoryMainTabs" role="tablist">
        <li class="nav-item flex-sm-fill" role="presentation">
            <button class="nav-link active rounded-3 py-2.5 px-4 fw-bold fs-7 d-flex align-items-center justify-content-center gap-2 w-100" id="tab-scan-btn" data-bs-toggle="pill" data-bs-target="#tab-scan-pane" type="button" role="tab" aria-controls="tab-scan-pane" aria-selected="true">
                <i class="fa-solid fa-qrcode fs-6 text-primary"></i>
                <span>Toma de Inventario en Campo</span>
                <span class="badge bg-primary text-white rounded-pill px-2 py-0.5 fs-8">Verificación Física</span>
            </button>
        </li>
        <li class="nav-item flex-sm-fill" role="presentation">
            <button class="nav-link rounded-3 py-2.5 px-4 fw-bold fs-7 d-flex align-items-center justify-content-center gap-2 w-100" id="tab-padron-btn" data-bs-toggle="pill" data-bs-target="#tab-padron-pane" type="button" role="tab" aria-controls="tab-padron-pane" aria-selected="false">
                <i class="fa-solid fa-table-list fs-6 text-secondary"></i>
                <span>Padrón y Avance de Campaña (<?= $activeYear ?>)</span>
                <span class="badge bg-light text-dark border rounded-pill px-2 py-0.5 fs-8" id="badgePadronCount"><?= number_format($stats['total_assets']) ?> bienes</span>
            </button>
        </li>
    </ul>
</div>

<div class="tab-content" id="inventoryMainTabContent">
    <!-- ======================================================================
       PESTAÑA 1: TOMA DE INVENTARIO Y VERIFICACIÓN EN CAMPO (ANCHO COMPLETO)
       ====================================================================== -->
    <div class="tab-pane fade show active" id="tab-scan-pane" role="tabpanel" aria-labelledby="tab-scan-btn">
        <!-- Buscador Superior de la Estación -->
        <div class="card border rounded-4 shadow-sm bg-white mb-4">
            <div class="card-header border-bottom py-3 px-4 bg-light d-flex align-items-center justify-content-between flex-wrap gap-2">
                <div class="d-flex align-items-center gap-2">
                    <div class="bg-primary bg-opacity-10 text-primary rounded-3 p-2 d-flex align-items-center justify-content-center" style="width: 36px; height: 36px;">
                        <i class="fa-solid fa-barcode fs-6"></i>
                    </div>
                    <div>
                        <h6 class="fw-bold text-dark m-0 fs-7">Estación de Toma de Inventario Físico - Campaña <?= $activeYear ?></h6>
                        <span class="text-muted fs-8">Escanee el código QR o busque por denominación para verificar el bien en campo</span>
                    </div>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <button type="button" class="btn btn-sm btn-primary rounded-pill px-3 shadow-xs" id="btnOpenCatalogModal">
                        <i class="fa-solid fa-magnifying-glass me-1.5"></i> Buscar por Nombre en Catálogo
                    </button>
                    <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-3 shadow-xs" id="btnStartCameraScan" title="Escanear con Cámara">
                        <i class="fa-solid fa-camera me-1.5"></i> Escanear con Cámara QR
                    </button>
                </div>
            </div>

            <div class="card-body p-4">
                <div class="row justify-content-center">
                    <div class="col-lg-10 col-xl-9">
                        <label for="scanInput" class="form-label small fw-bold text-secondary mb-1">
                            Escanear QR o Buscar por Nombre, Marca, Modelo o Código:
                        </label>
                        <div class="input-group input-group-lg shadow-xs">
                            <span class="input-group-text bg-white border-primary border-end-0 text-primary">
                                <i class="fa-solid fa-qrcode fa-lg"></i>
                            </span>
                            <input type="text" class="form-control scan-input-box border-start-0 border-end-0 fs-6" id="scanInput" placeholder="Ej. Escritorio, Silla, Camioneta, HP o 010010012" autofocus autocomplete="off">
                            <button class="btn btn-white border-primary border-start-0 border-end-0 text-muted px-3" type="button" id="btnClearScanInput" title="Limpiar texto">
                                <i class="fa-solid fa-xmark"></i>
                            </button>
                            <button class="btn btn-primary px-4 rounded-end-3 fw-bold" type="button" id="btnSearchScan" title="Buscar o Escanear">
                                <i class="fa-solid fa-magnifying-glass me-1.5"></i> Buscar
                            </button>
                        </div>
                        <div class="d-flex align-items-center justify-content-between mt-2 flex-wrap gap-2">
                            <span class="form-text fs-8 text-muted">
                                <i class="fa-solid fa-keyboard me-1"></i> Escriba el nombre o use lector láser. Presione <strong>Enter</strong> para buscar.
                            </span>
                            <button type="button" class="btn btn-link text-primary p-0 text-decoration-none fs-8 fw-semibold" id="btnLinkCatalogModal">
                                <i class="fa-solid fa-list-check me-1"></i> ¿No sabe el código? Abrir Catálogo con Filtros Avanzados
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Contenedor del Resultado / Ficha de Inspección en Campo -->
        <div id="scanResultContainer">
            <!-- Estado Inicial Vacío -->
            <div class="card border rounded-4 shadow-sm bg-white p-5 text-center" id="scanEmptyState">
                <div class="py-4">
                    <div class="bg-light rounded-circle d-inline-flex p-4 mb-3 text-muted">
                        <i class="fa-solid fa-qrcode fa-3x opacity-50 text-primary"></i>
                    </div>
                    <h5 class="fw-bold text-dark mb-2">Estación Lista para Constatación Física</h5>
                    <p class="text-muted fs-7 mb-4 mx-auto" style="max-width: 580px;">
                        Escanee el sticker QR del bien o búsquelo por nombre en el catálogo. Podrá tomarle foto, asignarle su oficina y custodio real, y al confirmar, imprimir su etiqueta térmica (1x1) con su QR generado al instante.
                    </p>
                    <div class="row g-3 justify-content-center text-start mx-auto" style="max-width: 800px;">
                        <div class="col-md-4">
                            <div class="p-3 bg-light rounded-3 border h-100">
                                <div class="badge bg-primary rounded-pill mb-2">Paso 1</div>
                                <h6 class="fw-bold text-dark fs-8 mb-1">Buscar o Escanear</h6>
                                <p class="text-muted fs-8 mb-0">Use lector láser, cámara web o busque por nombre en el catálogo.</p>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="p-3 bg-light rounded-3 border h-100">
                                <div class="badge bg-success rounded-pill mb-2">Paso 2</div>
                                <h6 class="fw-bold text-dark fs-8 mb-1">Constatar y Actualizar</h6>
                                <p class="text-muted fs-8 mb-0">Tome foto física, actualice custodio u oficina si fue trasladado.</p>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="p-3 bg-light rounded-3 border h-100">
                                <div class="badge bg-dark rounded-pill mb-2">Paso 3</div>
                                <h6 class="fw-bold text-dark fs-8 mb-1">Confirmar e Imprimir</h6>
                                <p class="text-muted fs-8 mb-0">Guarde el inventario y el sistema le ofrecerá imprimir su etiqueta térmica.</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Ficha de Verificación Activa (Se muestra al encontrar o seleccionar un bien) -->
            <div class="card border rounded-4 shadow-sm bg-white overflow-hidden d-none" id="scanActiveCard">
                <div class="card-header border-bottom py-3 px-4 bg-light d-flex align-items-center justify-content-between flex-wrap gap-2">
                    <div class="d-flex align-items-center gap-2">
                        <span class="badge bg-primary text-white py-1.5 px-3 rounded-pill fs-7 font-monospace" id="scanAssetCode">-</span>
                        <h6 class="fw-bold text-dark m-0 fs-6 text-truncate" id="scanAssetType">-</h6>
                    </div>
                    <div class="d-flex align-items-center gap-2">
                        <span id="scanAssetStatusBadge" class="badge py-1.5 px-3 rounded-pill fs-8">-</span>
                        <button type="button" class="btn btn-sm btn-outline-danger rounded-pill px-3 py-1 fs-8 fw-semibold" id="btnCancelScanCard" title="Quitar selección y buscar otro bien">
                            <i class="fa-solid fa-xmark me-1"></i> Quitar Bien
                        </button>
                    </div>
                </div>

                <div class="card-body p-4">
                    <!-- Alerta si YA fue inventariado en esta campaña -->
                    <div id="alreadyVerifiedAlert" class="alert alert-success border-success border-opacity-25 rounded-3 p-3 mb-4 fs-7 d-none shadow-xs">
                        <div class="d-flex align-items-center justify-content-between flex-wrap gap-2">
                            <div class="d-flex align-items-center gap-2">
                                <i class="fa-solid fa-circle-check fs-4 text-success"></i>
                                <div>
                                    <strong class="d-block text-success">ESTE BIEN YA FUE INVENTARIADO EN EL AÑO <?= $activeYear ?></strong>
                                    <span id="alreadyVerifiedDetails" class="text-muted fs-8">-</span>
                                </div>
                            </div>
                            <button type="button" class="btn btn-sm btn-outline-danger rounded-pill px-3 py-1" id="btnRevertScan">
                                <i class="fa-solid fa-rotate-left me-1"></i> Revertir a Pendiente
                            </button>
                        </div>
                    </div>

                    <div class="row g-4">
                        <!-- COLUMNA IZQUIERDA: FOTO Y DATOS DE IDENTIFICACIÓN -->
                        <div class="col-lg-5 col-xl-4">
                            <!-- Marco de Fotografía -->
                            <div class="border rounded-3 p-2 bg-light text-center mb-2 position-relative" style="height: 240px; display: flex; align-items: center; justify-content: center; overflow: hidden;">
                                <img id="scanAssetPhoto" src="" class="img-fluid rounded-2" style="max-height: 100%; max-width: 100%; object-fit: contain;" alt="Foto del Bien">
                                <span id="badgeNewPhoto" class="badge bg-primary position-absolute top-0 start-0 m-2 shadow-xs d-none">
                                    <i class="fa-solid fa-camera me-1"></i> Evidencia lista
                                </span>
                                <button type="button" class="btn btn-sm btn-danger position-absolute top-0 end-0 m-2 rounded-circle p-0 lh-1 d-none shadow-sm" id="btnResetPhoto" title="Deshacer cambio de foto" style="width: 26px; height: 26px;">
                                    <i class="fa-solid fa-xmark"></i>
                                </button>
                            </div>

                            <!-- Ajuste Fase 10: la foto de campo es EVIDENCIA; no reemplaza la foto principal del bien -->
                            <div class="form-text fs-9 text-muted text-center mb-1">La foto tomada aquí se guarda como evidencia (fotografía adicional); no reemplaza la foto principal del bien.</div>
                            <!-- Botones para Tomar / Cambiar Foto -->
                            <div class="d-flex gap-2 justify-content-center mb-3">
                                <button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-3 py-1.5 fs-8" id="btnTriggerFileInput">
                                    <i class="fa-solid fa-camera me-1.5"></i> Tomar / Subir Foto
                                </button>
                                <button type="button" class="btn btn-sm btn-outline-dark rounded-pill px-3 py-1.5 fs-8" id="btnOpenWebcamModal">
                                    <i class="fa-solid fa-video me-1.5"></i> Webcam PC
                                </button>
                            </div>

                            <!-- Datos Técnicos / Ficha -->
                            <div class="p-3 bg-light rounded-3 border mb-3 fs-8">
                                <div class="mb-1.5">
                                    <span class="text-secondary fw-semibold">Marca / Modelo:</span>
                                    <strong class="text-dark d-block text-truncate" id="scanAssetBrandModel">-</strong>
                                </div>
                                <div class="mb-1.5">
                                    <span class="text-secondary fw-semibold">Oficina Registrada:</span>
                                    <span class="text-dark d-block text-truncate" id="scanAssetOfficeText">-</span>
                                </div>
                                <div>
                                    <span class="text-secondary fw-semibold">Custodio Registrado:</span>
                                    <span class="text-dark d-block text-truncate" id="scanAssetResponsibleText">-</span>
                                </div>
                            </div>

                            <!-- Historial Previo de Años Anteriores -->
                            <div class="border rounded-3 p-3 bg-light">
                                <span class="text-secondary fs-8 fw-bold d-block mb-2">
                                    <i class="fa-solid fa-timeline text-primary me-1.5"></i> Historial de Años Anteriores:
                                </span>
                                <div id="scanHistoryList" class="fs-8">
                                    <!-- Poblado por JS -->
                                </div>
                            </div>
                        </div>

                        <!-- COLUMNA DERECHA: FORMULARIO DE CONSTATACIÓN Y REASIGNACIÓN EN CAMPO -->
                        <div class="col-lg-7 col-xl-8">
                            <form id="formVerifyAsset" enctype="multipart/form-data">
                                <input type="hidden" id="verifyAssetId" name="asset_id" value="">
                                <input type="hidden" id="verifyCampaignId" name="campaign_id" value="<?= $activeCampaign['id'] ?? '' ?>">
                                <input type="hidden" id="verifyPhotoBase64" name="photo_base64" value="">
                                <input type="file" id="fieldPhotoInput" name="photo" accept="image/*" capture="environment" class="d-none">

                                <!-- Tarjeta de Reasignación en Campo -->
                                <div class="p-3.5 bg-light bg-opacity-75 rounded-3 border mb-3">
                                    <h6 class="fw-bold text-dark fs-7 mb-3 d-flex align-items-center gap-1.5">
                                        <i class="fa-solid fa-map-location-dot text-primary"></i> Ubicación y Custodia Constatada en Campo:
                                    </h6>
                                    <div class="row g-3">
                                        <!-- Oficina Actual en Campo -->
                                        <div class="col-md-6">
                                            <label for="verifyOfficeId" class="form-label fs-8 fw-bold text-secondary mb-1">
                                                <i class="fa-solid fa-building text-primary me-1"></i> Oficina / Área Física:
                                            </label>
                                            <select class="form-select rounded-3 fs-8" id="verifyOfficeId" name="office_id">
                                                <option value="">-- Sin Asignar / En Almacén --</option>
                                                <?php foreach ($offices as $off): ?>
                                                    <option value="<?= $off['id'] ?>"><?= htmlspecialchars($off['name']) ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                            <span class="form-text fs-9 text-muted d-block mt-1">Si el bien fue reubicado, cámbielo aquí para actualizar el padrón.</span>
                                        </div>

                                        <!-- Responsable Actual en Campo -->
                                        <div class="col-md-6">
                                            <label for="verifyResponsibleId" class="form-label fs-8 fw-bold text-secondary mb-1">
                                                <i class="fa-solid fa-user-shield text-success me-1"></i> Responsable / Custodio:
                                            </label>
                                            <select class="form-select rounded-3 fs-8" id="verifyResponsibleId" name="responsible_id">
                                                <option value="">-- Sin Custodio Asignado --</option>
                                                <?php foreach ($responsibles as $resp): ?>
                                                    <option value="<?= $resp['id'] ?>"><?= htmlspecialchars($resp['names'] . ' ' . $resp['surnames']) ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                            <span class="form-text fs-9 text-muted d-block mt-1">Persona física responsable de la custodia del bien.</span>
                                        </div>

                                        <!-- Ajuste Fase 10: ubicación física, categoría y características constatadas en campo -->
                                        <div class="col-md-6">
                                            <label for="verifyLocationId" class="form-label fs-8 fw-bold text-secondary mb-1"><i class="fa-solid fa-location-dot text-danger me-1"></i> Ubicación física:</label>
                                            <select class="form-select rounded-3 fs-8" id="verifyLocationId" name="location_id">
                                                <option value="">-- Pendiente (sin dato) --</option>
                                                <?php foreach ($locations as $loc): ?>
                                                    <option value="<?= (int)$loc['id'] ?>"><?= htmlspecialchars($loc['name']) ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                        <div class="col-md-6">
                                            <label for="verifyCategoryId" class="form-label fs-8 fw-bold text-secondary mb-1"><i class="fa-solid fa-tags text-secondary me-1"></i> Categoría:</label>
                                            <select class="form-select rounded-3 fs-8" id="verifyCategoryId" name="category_id">
                                                <option value="">-- Sin categoría --</option>
                                                <?php foreach ($categories as $cat): ?>
                                                    <option value="<?= (int)$cat['id'] ?>"><?= htmlspecialchars($cat['name']) ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                        <div class="col-12">
                                            <label for="verifyCharacteristics" class="form-label fs-8 fw-bold text-secondary mb-1">Características del bien:</label>
                                            <textarea class="form-control rounded-3 fs-8" id="verifyCharacteristics" name="characteristics" rows="2"></textarea>
                                        </div>
                                    </div>
                                </div>

                                <!-- Tarjeta de Inspección Física -->
                                <div class="p-3.5 bg-light bg-opacity-75 rounded-3 border mb-3">
                                    <h6 class="fw-bold text-dark fs-7 mb-3 d-flex align-items-center gap-1.5">
                                        <i class="fa-solid fa-clipboard-check text-success"></i> Inspección y Estado Físico:
                                    </h6>
                                    <div class="row g-3">
                                        <!-- ¿Fue hallado físicamente? -->
                                        <div class="col-md-6">
                                            <label class="form-label fs-8 fw-bold text-secondary mb-1">¿Constatado Físicamente?</label>
                                            <div class="d-flex gap-3 align-items-center p-2 bg-white rounded-3 border">
                                                <div class="form-check form-check-inline m-0">
                                                    <input class="form-check-input" type="radio" name="found" id="foundYes" value="1" checked>
                                                    <label class="form-check-label fs-8 fw-bold text-success" for="foundYes">✓ Hallado en Campo</label>
                                                </div>
                                                <div class="form-check form-check-inline m-0">
                                                    <input class="form-check-input" type="radio" name="found" id="foundNo" value="0">
                                                    <label class="form-check-label fs-8 fw-bold text-danger" for="foundNo">✗ Faltante</label>
                                                </div>
                                            </div>
                                        </div>

                                        <!-- Estado de Conservación Observado -->
                                        <div class="col-md-6">
                                            <label for="verifyAssetStatus" class="form-label fs-8 fw-bold text-secondary mb-1">Estado de Conservación:</label>
                                            <select class="form-select rounded-3 fs-8 fw-bold" id="verifyAssetStatus" name="asset_status">
                                                <?php foreach ($inventoryConditions as $value => $text): ?>
                                                    <option value="<?= htmlspecialchars($value) ?>"><?= htmlspecialchars($text) ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>

                                        <!-- Corrección Fase 15: motivo de baja del estado PARA BAJA (discharge_reasons; se guarda su id) -->
                                        <div class="col-md-6 d-none" id="verifyReasonWrap">
                                            <label for="verifyConditionReasonId" class="form-label fs-8 fw-bold text-secondary mb-1">Motivo de baja:</label>
                                            <select class="form-select rounded-3 fs-8 fw-bold" id="verifyConditionReasonId" name="condition_reason_id" disabled>
                                                <option value="">-- Seleccione --</option>
                                                <?php foreach ($conditionReasons as $r): ?>
                                                    <option value="<?= (int)$r['id'] ?>"><?= htmlspecialchars($r['name']) ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                            <?php if (!$conditionReasons): ?>
                                                <div class="alert alert-warning fs-8 py-1 px-2 mt-2 mb-0">No hay motivos de baja registrados: no se puede guardar el estado PARA BAJA.</div>
                                            <?php endif; ?>
                                        </div>
                                    </div>

                                    <!-- Observaciones -->
                                    <div class="mt-3">
                                        <label for="verifyObservations" class="form-label fs-8 fw-bold text-secondary mb-1">Observaciones de Inspección en Campo:</label>
                                        <textarea class="form-control rounded-3 fs-8" id="verifyObservations" name="observations" rows="2" placeholder="Detalles de la constatación física (ej. operativo, pantalla intacta, ubicado en escritorio 3)..."></textarea>
                                    </div>
                                </div>

                                <!-- Botones de Acción -->
                                <div class="d-flex flex-wrap gap-2 pt-2">
                                    <button type="submit" class="btn btn-success rounded-3 py-2.5 px-4 fw-bold fs-7 shadow-sm flex-grow-1" id="btnSubmitVerify">
                                        <i class="fa-solid fa-check-circle me-2"></i> Confirmar como Inventariado <?= $activeYear ?>
                                    </button>
                                    <a href="#" id="btnScanThermalPrint" target="_blank" class="btn btn-outline-dark rounded-3 py-2.5 px-3 fs-8" title="Imprimir Etiqueta Térmica">
                                        <i class="fa-solid fa-print me-1.5"></i> Imprimir Etiqueta (1x1)
                                    </a>
                                    <button type="button" class="btn btn-outline-danger rounded-3 py-2.5 px-3 fs-8 fw-semibold" id="btnDiscardAsset" title="Quitar selección actual y buscar otro bien">
                                        <i class="fa-solid fa-rotate-left me-1"></i> Quitar Bien
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- ======================================================================
       PESTAÑA 2: PADRÓN Y AVANCE GENERAL DE LA CAMPAÑA (ANCHO COMPLETO)
       ====================================================================== -->
    <div class="tab-pane fade" id="tab-padron-pane" role="tabpanel" aria-labelledby="tab-padron-btn">
        <div class="card border rounded-4 shadow-sm bg-white">
            <div class="card-header border-bottom py-3 px-4 bg-light">
                <div class="d-flex align-items-center justify-content-between flex-wrap gap-2">
                    <span class="fw-bold text-dark fs-7">
                        <i class="fa-solid fa-table-list text-primary me-2"></i> Padrón de Bienes de la Campaña <?= $activeYear ?>
                    </span>
                    
                    <!-- Pestañas Rápidas de Filtrado -->
                    <ul class="nav nav-pills custom-filter-tabs gap-1" id="filterStatusTabs">
                        <li class="nav-item">
                            <button class="nav-link active py-1 px-3 fs-8 rounded-pill" data-status="">Todos</button>
                        </li>
                        <li class="nav-item">
                            <button class="nav-link py-1 px-3 fs-8 rounded-pill" data-status="VERIFIED">✓ Inventariados</button>
                        </li>
                        <li class="nav-item">
                            <button class="nav-link py-1 px-3 fs-8 rounded-pill" data-status="PENDING">⌛ Pendientes</button>
                        </li>
                        <li class="nav-item">
                            <button class="nav-link py-1 px-3 fs-8 rounded-pill" data-status="MISSING">✗ Faltantes</button>
                        </li>
                    </ul>
                </div>
            </div>

            <div class="card-body p-4">
                <!-- Filtros Auxiliares -->
                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <select class="form-select form-select-sm rounded-3 fs-8" id="filterOffice">
                            <option value="">-- Filtrar por Oficina / Área --</option>
                            <?php foreach ($offices as $off): ?>
                                <option value="<?= $off['id'] ?>"><?= htmlspecialchars($off['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <select class="form-select form-select-sm rounded-3 fs-8" id="filterResponsible">
                            <option value="">-- Filtrar por Custodio / Responsable --</option>
                            <?php foreach ($responsibles as $resp): ?>
                                <option value="<?= $resp['id'] ?>"><?= htmlspecialchars($resp['names'] . ' ' . $resp['surnames']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <!-- Tabla de Bienes en Campaña -->
                <div class="table-responsive">
                    <table class="table table-hover align-middle w-100" id="inventoryTable">
                        <thead class="table-light fs-8 text-secondary">
                            <tr>
                                <th style="width: 120px;">CÓDIGO</th>
                                <th>DESCRIPCIÓN DEL BIEN</th>
                                <th>CUSTODIO / ÁREA</th>
                                <th class="text-center" style="width: 120px;">ESTADO <?= $activeYear ?></th>
                                <th class="text-center" style="width: 110px;">ACCIONES</th>
                            </tr>
                        </thead>
                        <tbody class="fs-8">
                            <!-- DataTable AJAX -->
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- ==========================================================================
   MODAL DE CAPTURA CON CÁMARA / WEBCAM
   ========================================================================== -->
<div class="modal fade" id="webcamModal" tabindex="-1" aria-labelledby="webcamModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
            <div class="modal-header border-bottom py-2.5 px-3 bg-dark text-white d-flex align-items-center justify-content-between">
                <h6 class="modal-title fs-7 fw-bold mb-0">
                    <i class="fa-solid fa-camera me-1.5 text-warning"></i> Capturar Foto con Cámara / Webcam
                </h6>
                <button type="button" class="btn-close btn-close-white shadow-none" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-3 text-center bg-black position-relative">
                <video id="webcamVideo" autoplay playsinline class="rounded-3 w-100 shadow-sm" style="max-height: 320px; object-fit: cover;"></video>
                <canvas id="webcamCanvas" class="d-none"></canvas>
            </div>
            <div class="modal-footer border-top py-2.5 px-3 bg-light justify-content-between">
                <button type="button" class="btn btn-outline-secondary rounded-3 fs-8" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-primary rounded-3 fs-8 px-4" id="btnSnapWebcam">
                    <i class="fa-solid fa-camera me-1.5"></i> Usar Foto Capturada
                </button>
            </div>
        </div>
    </div>
</div>

<!-- ==========================================================================
   MODAL DE APERTURA DE NUEVO AÑO / CAMPAÑA DE INVENTARIO
   ========================================================================== -->
<div class="modal fade" id="newCampaignModal" tabindex="-1" aria-labelledby="newCampaignModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-4">
            <div class="modal-header border-bottom py-3 px-4 bg-light">
                <h6 class="modal-title fw-bold text-dark m-0" id="newCampaignModalLabel">
                    <i class="fa-regular fa-calendar-plus text-primary me-2"></i> Aperturar Nuevo Año de Inventario
                </h6>
                <button type="button" class="btn-close shadow-none" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="formNewCampaign">
                <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                <div class="modal-body p-4">
                    <div class="mb-3">
                        <label for="campaignYear" class="form-label small fw-bold text-secondary">Año Fiscal del Inventario <span class="text-danger">*</span></label>
                        <input type="number" class="form-control rounded-3 font-monospace fw-bold fs-6" id="campaignYear" name="year" value="<?= date('Y') + 1 ?>" min="2020" max="2099" required>
                    </div>
                    <div class="mb-3">
                        <label for="campaignTitle" class="form-label small fw-bold text-secondary">Nombre de la Campaña <span class="text-danger">*</span></label>
                        <input type="text" class="form-control rounded-3" id="campaignTitle" name="title" placeholder="Ej. Inventario Físico Anual 2027" required>
                    </div>
                    <div class="mb-3">
                        <label for="campaignStartDate" class="form-label small fw-bold text-secondary">Fecha de Inicio</label>
                        <input type="date" class="form-control rounded-3" id="campaignStartDate" name="start_date" value="<?= date('Y-m-d') ?>" required>
                    </div>
                    <div class="mb-3">
                        <label for="campaignEndDate" class="form-label small fw-bold text-secondary">Fecha de Fin prevista (opcional)</label>
                        <input type="date" class="form-control rounded-3" id="campaignEndDate" name="end_date">
                        <div class="form-text">Si se deja vacía, al cerrar la campaña se registra la fecha del cierre.</div>
                    </div>
                    <div class="mb-2">
                        <label for="campaignDescription" class="form-label small fw-bold text-secondary">Observaciones / Directiva</label>
                        <textarea class="form-control rounded-3" id="campaignDescription" name="description" rows="2" placeholder="Ej. Según Resolución de Comisión de Toma de Inventario"></textarea>
                    </div>
                </div>
                <div class="modal-footer border-top bg-light py-2.5 px-4 justify-content-between">
                    <button type="button" class="btn btn-outline-secondary rounded-3" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary rounded-3 px-4 shadow-sm" id="btnSaveCampaign">
                        <i class="fa-solid fa-floppy-disk me-1.5"></i> Crear Campaña
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- ==========================================================================
   MODAL DE BÚSQUEDA AVANZADA EN CATÁLOGO PATRIMONIAL
   ========================================================================== -->
<div class="modal fade" id="catalogSearchModal" tabindex="-1" aria-labelledby="catalogSearchModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
            <!-- Encabezado del Modal -->
            <div class="modal-header border-bottom py-3 px-4 bg-light d-flex align-items-center justify-content-between">
                <div>
                    <h5 class="modal-title fw-bold text-dark m-0 fs-6" id="catalogSearchModalLabel">
                        <i class="fa-solid fa-boxes-stacked text-primary me-2"></i> Búsqueda en Catálogo de Bienes Patrimoniales
                    </h5>
                    <span class="text-muted fs-8">Busque el bien por nombre para generar su etiqueta térmica y verificarlo en el Inventario <?= $activeYear ?></span>
                </div>
                <button type="button" class="btn-close shadow-none" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <!-- Barra de Filtros y Búsqueda -->
            <div class="p-3 bg-light border-bottom">
                <div class="row g-2 align-items-center">
                    <div class="col-lg-5 col-md-12">
                        <div class="input-group shadow-xs">
                            <span class="input-group-text bg-white border-end-0 text-primary">
                                <i class="fa-solid fa-magnifying-glass"></i>
                            </span>
                            <input type="text" class="form-control border-start-0" id="catalogSearchQuery" placeholder="Nombre (ej. Escritorio, Silla, Laptop), serie, marca, código..." autocomplete="off">
                            <button class="btn btn-outline-secondary" type="button" id="catalogBtnClearSearch" title="Limpiar texto">
                                <i class="fa-solid fa-xmark"></i>
                            </button>
                        </div>
                    </div>
                    <div class="col-lg-3 col-md-6 col-6">
                        <select class="form-select rounded-3 fs-8" id="catalogFilterOffice">
                            <option value="">-- Todas las Oficinas --</option>
                            <?php foreach ($offices as $off): ?>
                                <option value="<?= $off['id'] ?>"><?= htmlspecialchars($off['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-lg-4 col-md-6 col-6">
                        <select class="form-select rounded-3 fs-8" id="catalogFilterResponsible">
                            <option value="">-- Todos los Custodios --</option>
                            <?php foreach ($responsibles as $resp): ?>
                                <option value="<?= $resp['id'] ?>"><?= htmlspecialchars($resp['names'] . ' ' . $resp['surnames']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <!-- Segunda fila: Filtro de Estado de Inventario y Contador -->
                <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mt-2.5 pt-2 border-top border-secondary border-opacity-10">
                    <div class="btn-group btn-group-sm" role="group" id="catalogStatusFilterGroup">
                        <button type="button" class="btn btn-outline-primary active py-1 px-3 fs-8" data-status="">Todos</button>
                        <button type="button" class="btn btn-outline-warning text-dark py-1 px-3 fs-8" data-status="PENDING">⌛ Solo Pendientes <?= $activeYear ?></button>
                        <button type="button" class="btn btn-outline-success py-1 px-3 fs-8" data-status="VERIFIED">✓ Ya Inventariados <?= $activeYear ?></button>
                    </div>

                    <div class="d-flex align-items-center gap-2">
                        <span id="catalogResultsCount" class="badge bg-white text-secondary border py-1.5 px-3 fs-8 fw-semibold">
                            Cargando catálogo...
                        </span>
                    </div>
                </div>
            </div>

            <!-- Cuerpo del Modal: Resultados -->
            <div class="modal-body p-3 bg-white" style="min-height: 380px; max-height: 520px; overflow-y: auto;">
                <div id="catalogLoadingIndicator" class="text-center py-5 d-none">
                    <div class="spinner-border text-primary mb-2" role="status">
                        <span class="visually-hidden">Buscando...</span>
                    </div>
                    <p class="text-muted fs-7 mb-0">Consultando catálogo patrimonial...</p>
                </div>

                <div id="catalogEmptyState" class="text-center py-5 d-none">
                    <i class="fa-solid fa-box-open fa-3x text-muted opacity-25 mb-2 d-block"></i>
                    <h6 class="fw-semibold text-secondary fs-7">No se encontraron bienes</h6>
                    <p class="text-muted fs-8 mb-0">Intente buscar con otra denominación, número de serie o cambie los filtros de oficina.</p>
                </div>

                <!-- Lista de Resultados Dinámica -->
                <div id="catalogResultsList" class="d-flex flex-column gap-2">
                    <!-- Poblado vía AJAX -->
                </div>
            </div>

            <!-- Pie del Modal -->
            <div class="modal-footer bg-light py-2 px-4 justify-content-between">
                <span class="text-muted fs-8">
                    <i class="fa-solid fa-lightbulb text-warning me-1"></i> Haga clic en <strong>"Seleccionar"</strong> para cargar los datos en la ficha de inspección e imprimir su etiqueta.
                </span>
                <button type="button" class="btn btn-secondary rounded-3 px-3 py-1.5 fs-8" data-bs-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>

<!-- ==========================================================================
   MODAL PARA ESCANEAR CON CÁMARA WEB / CELULAR
   ========================================================================== -->
<div class="modal fade" id="cameraScanModal" tabindex="-1" aria-labelledby="cameraScanModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
            <div class="modal-header border-bottom py-3 px-4 bg-light">
                <h6 class="modal-title fw-bold text-dark m-0" id="cameraScanModalLabel">
                    <i class="fa-solid fa-camera text-primary me-2"></i> Escanear Código QR con Cámara
                </h6>
                <button type="button" class="btn-close shadow-none" data-bs-dismiss="modal" aria-label="Close" id="btnCloseCameraScan"></button>
            </div>
            <div class="modal-body p-3 text-center bg-dark text-white">
                <div id="qr-reader" style="width: 100%; border-radius: 8px; overflow: hidden;"></div>
                <p class="small text-white-50 mt-2 mb-0">Apunte la cámara hacia el código QR impreso en el sticker del bien.</p>
            </div>
            <div class="modal-footer bg-dark border-top border-secondary border-opacity-25 py-2.5 px-3 justify-content-between">
                <button type="button" class="btn btn-sm btn-outline-light rounded-pill px-3" id="btnSwitchToCatalogModal">
                    <i class="fa-solid fa-magnifying-glass me-1.5"></i> ¿No tiene QR? Buscar por Nombre
                </button>
                <button type="button" class="btn btn-sm btn-secondary rounded-pill px-3" data-bs-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>

<!-- Biblioteca html5-qrcode para lectura nativa por cámara -->
<script src="<?= BASE_URL . ASSET_URL_PREFIX ?>/assets/vendor/html5-qrcode-2.3.8/html5-qrcode.min.js"></script>

<script>
document.addEventListener("DOMContentLoaded", function() {
    let activeCampaignId = <?= $activeCampaign ? (int)$activeCampaign['id'] : 0 ?>;
    let activeYear = '<?= $activeYear ?>';
    // Fase 4: datos de la campaña activa, si está cerrada (sólo consulta) y qué puede hacer el usuario (el servidor revalida)
    const activeCampaign = <?= json_encode($activeCampaign ? array_intersect_key($activeCampaign, array_flip(['id', 'year', 'title', 'description', 'start_date', 'end_date', 'status'])) : null, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    const campaignClosed = <?= $campaignClosed ? 'true' : 'false' ?>;
    const invPerms = <?= json_encode($invPerms) ?>;
    let currentVerificationToken = null;   // ficha de concurrencia de la verificación mostrada (id|verified_at)
    let currentFilterStatus = '';
    let html5QrCode = null;

    // Configurar cabecera CSRF para todas las solicitudes AJAX
    $.ajaxSetup({
        headers: {
            'X-CSRF-TOKEN': '<?= $csrf_token ?>'
        }
    });

    // 1. Inicializar DataTable de Inventario
    // Fase 4: un error del servidor se muestra con un aviso propio (antes, la alerta genérica de DataTables)
    $.fn.dataTable.ext.errMode = 'none';
    $('#inventoryTable').on('error.dt', function(e, settings, techNote, message) {
        console.error('DataTables:', message);
        Swal.fire({ titleText: 'Padrón no disponible', text: 'No se pudieron cargar los datos del padrón. Intente nuevamente.', icon: 'error' });
    }).on('xhr.dt', function(e, settings, json) {
        if (json && json.error) {
            Swal.fire({ titleText: 'Padrón no disponible', text: json.error, icon: 'error' });
        }
    });
    const inventoryTable = $('#inventoryTable').DataTable({
        processing: true,
        serverSide: true,
        ajax: {
            url: `<?= BASE_URL ?>/api/inventario/datatable`,
            type: 'POST',
            data: function(d) {
                d.csrf_token = '<?= $csrf_token ?>';
                d.campaign_id = activeCampaignId;
                d.verification_status = currentFilterStatus;
                d.office_id = $('#filterOffice').val();
                d.responsible_id = $('#filterResponsible').val();
            }
        },
        columns: [
            { data: 'custom_code' },
            { data: 'type_info' },
            { data: 'assignment' },
            { data: 'status_badge', className: 'text-center' },
            { data: 'actions', className: 'text-center', orderable: false, searchable: false }
        ],
        order: [[0, 'asc']],
        pageLength: 25,
        language: {
            processing: "Cargando bienes...",
            search: "Buscar en tabla:",
            lengthMenu: "Mostrar _MENU_ bienes",
            info: "Mostrando _START_ a _END_ de _TOTAL_ bienes",
            infoEmpty: "Mostrando 0 a 0 de 0 bienes",
            infoFiltered: "(filtrado de _MAX_ bienes en total)",
            infoPostFix: "",
            loadingRecords: "Cargando...",
            zeroRecords: "No se encontraron bienes en este filtro",
            emptyTable: "No hay bienes registrados para esta campaña",
            paginate: {
                first: "Primero",
                previous: "Anterior",
                next: "Siguiente",
                last: "Último"
            },
            aria: {
                sortAscending: ": activar para ordenar columna ascendente",
                sortDescending: ": activar para ordenar columna descendente"
            }
        }
    });

    // Filtros rápidos por botones de estado
    $('#filterStatusTabs button').on('click', function() {
        $('#filterStatusTabs button').removeClass('active');
        $(this).addClass('active');
        currentFilterStatus = $(this).data('status');
        inventoryTable.ajax.reload();
    });

    // Filtros selectores (Oficina y Responsable)
    $('#filterOffice, #filterResponsible').on('change', function() {
        inventoryTable.ajax.reload();
    });

    // 2. Cambio de Campaña / Año
    $('#selectActiveCampaign').on('change', function() {
        const campId = $(this).val();
        if (!campId) return;

        showLoader('Cambiando año de inventario...');
        $.ajax({
            url: `<?= BASE_URL ?>/api/inventario/campana/seleccionar/${campId}`,
            type: 'POST',
            dataType: 'json',
            success: function(res) {
                hideLoader();
                if (res.success) {
                    location.reload();
                } else {
                    Swal.fire({ titleText: 'Error', text: res.message, icon: 'error' });
                }
            },
            error: function(xhr) {
                hideLoader();
                Swal.fire({ titleText: 'Error', text: xhr.responseJSON?.message || 'No se pudo cambiar la campaña activa.', icon: 'error' });
            }
        });
    });

    // 3.1 Fase 4 · Editar campaña abierta (título, descripción y fechas; el año no se edita)
    $('#btnEditCampaign').on('click', function() {
        const c = activeCampaign;
        Swal.fire({
            title: `Editar campaña ${c.year}`,
            html: `<div class="text-start small">
                     <label class="form-label fw-semibold mb-1">Título</label>
                     <input id="swEditTitle" class="form-control form-control-sm mb-2" maxlength="150" value="${esc(c.title || '')}">
                     <label class="form-label fw-semibold mb-1">Descripción</label>
                     <textarea id="swEditDesc" class="form-control form-control-sm mb-2" rows="2">${esc(c.description || '')}</textarea>
                     <div class="row g-2">
                       <div class="col"><label class="form-label fw-semibold mb-1">Inicio</label><input id="swEditStart" type="date" class="form-control form-control-sm" value="${esc(c.start_date || '')}"></div>
                       <div class="col"><label class="form-label fw-semibold mb-1">Fin (opcional)</label><input id="swEditEnd" type="date" class="form-control form-control-sm" value="${esc(c.end_date || '')}"></div>
                     </div>
                   </div>`,
            showCancelButton: true,
            confirmButtonText: 'Guardar cambios',
            cancelButtonText: 'Cancelar',
            preConfirm: () => ({
                title: document.getElementById('swEditTitle').value,
                description: document.getElementById('swEditDesc').value,
                start_date: document.getElementById('swEditStart').value,
                end_date: document.getElementById('swEditEnd').value,
            })
        }).then(result => {
            if (!result.isConfirmed) return;
            showLoader('Guardando campaña...');
            $.ajax({
                url: `<?= BASE_URL ?>/api/inventario/campana/actualizar/${c.id}`,
                type: 'POST',
                data: Object.assign({ csrf_token: '<?= $csrf_token ?>' }, result.value),
                dataType: 'json',
                success: function(res) {
                    hideLoader();
                    Swal.fire({ titleText: 'Campaña actualizada', text: res.message, icon: 'success' }).then(() => location.reload());
                },
                error: function(xhr) {
                    hideLoader();
                    Swal.fire({ titleText: 'No se pudo guardar', text: xhr.responseJSON?.message || 'Error al actualizar la campaña.', icon: 'error' });
                }
            });
        });
    });

    // 3.2 Fase 4 · Cerrar campaña. Si quedan pendientes, el servidor responde 409 y se pide una confirmación explícita.
    function closeCampaign(confirmPending) {
        showLoader('Cerrando campaña...');
        $.ajax({
            url: `<?= BASE_URL ?>/api/inventario/campana/cerrar/${activeCampaignId}`,
            type: 'POST',
            data: { csrf_token: '<?= $csrf_token ?>', confirm_pending: confirmPending ? 1 : 0 },
            dataType: 'json',
            success: function(res) {
                hideLoader();
                Swal.fire({ titleText: 'Campaña cerrada', text: res.message, icon: 'success' }).then(() => location.reload());
            },
            error: function(xhr) {
                hideLoader();
                const r = xhr.responseJSON || {};
                if (xhr.status === 409 && r.data?.requires_confirmation) {
                    Swal.fire({
                        title: 'Quedan bienes pendientes',
                        text: r.message,
                        icon: 'warning',
                        showCancelButton: true,
                        confirmButtonText: 'Cerrar de todas formas',
                        cancelButtonText: 'Seguir inventariando',
                        confirmButtonColor: '#dc3545'
                    }).then(c => { if (c.isConfirmed) closeCampaign(true); });
                    return;
                }
                Swal.fire({ titleText: 'No se pudo cerrar', text: r.message || 'Error al cerrar la campaña.', icon: 'error' });
            }
        });
    }
    $('#btnCloseCampaign').on('click', function() {
        Swal.fire({
            title: `¿Cerrar la campaña ${activeYear}?`,
            text: 'Una campaña cerrada queda como información histórica: ya no admite verificaciones, anulaciones ni cambios.',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Sí, cerrar campaña',
            cancelButtonText: 'Cancelar',
            confirmButtonColor: '#dc3545'
        }).then(r => { if (r.isConfirmed) closeCampaign(false); });
    });

    // 3. Crear Nueva Campaña / Año
    $('#formNewCampaign').on('submit', function(e) {
        e.preventDefault();
        showLoader('Aperturando campaña...');
        $.ajax({
            url: `<?= BASE_URL ?>/api/inventario/campana/crear`,
            type: 'POST',
            data: $(this).serialize(),
            dataType: 'json',
            success: function(res) {
                hideLoader();
                if (res.success) {
                    Swal.fire({ titleText: '¡Campaña Creada!', text: res.message, icon: 'success' }).then(() => {
                        location.reload();
                    });
                } else {
                    Swal.fire({ titleText: 'Error', text: res.message, icon: 'error' });
                }
            },
            error: function(xhr) {
                hideLoader();
                Swal.fire({ titleText: 'Error', text: xhr.responseJSON?.message || 'Error al crear campaña.', icon: 'error' });
            }
        });
    });

    // 4. Búsqueda por Escáner, Código o Selección Directa
    let searchInFlight = false;   // Fase 4: un lector USB que repite Enter no dispara búsquedas en paralelo
    function searchAsset(query, assetId = null) {
        query = (query === null || query === undefined) ? '' : String(query);   // un código puede llegar como número
        if (!assetId && !query.trim()) return;
        if (searchInFlight) return;
        query = query ? query.trim() : '';

        searchInFlight = true;
        showLoader('Buscando bien patrimonial...');
        const params = { campaign_id: activeCampaignId };
        if (assetId) {
            params.asset_id = assetId;
        } else {
            params.query = query;
        }

        $.ajax({
            url: `<?= BASE_URL ?>/api/inventario/buscar-bien`,
            type: 'GET',
            data: params,
            dataType: 'json',
            success: function(res) {
                hideLoader();
                if (res.success) {
                    if (res.data.multiple) {
                        // Múltiples coincidencias -> abrir modal del catálogo automáticamente
                        openCatalogModal(res.data.query);
                        Swal.fire({
                            icon: 'info',
                            title: 'Múltiples Bienes Encontrados',
                            text: `Se encontraron ${res.data.count} bienes que coinciden con "${res.data.query}". Elija el correspondiente en el catálogo.`,
                            timer: 2200,
                            showConfirmButton: false
                        });
                    } else {
                        populateScanCard(res.data);
                        $('#scanInput').val(res.data.asset.custom_code);
                    }
                } else {
                    if (assetId) {
                        Swal.fire({ titleText: 'No encontrado', text: res.message || 'No se encontró el bien seleccionado.', icon: 'warning' });
                    } else {
                        promptCatalogSearch(query);
                    }
                }
            },
            error: function(xhr) {
                hideLoader();
                // Fase 4: sólo un 404 ofrece el catálogo; otros errores (403 sin permiso, 500) muestran el mensaje del servidor
                if (assetId || xhr.status !== 404) {
                    Swal.fire({ titleText: 'Error', text: xhr.responseJSON?.message || 'No se pudo cargar el bien seleccionado.', icon: 'error' });
                } else {
                    promptCatalogSearch(query);
                }
            },
            complete: function() { searchInFlight = false; }
        });
    }

    function promptCatalogSearch(query) {
        Swal.fire({
            title: 'Bien no encontrado',
            text: `No se encontró ningún bien con el código o criterio "${query}". ¿Desea buscarlo por nombre en el catálogo general?`,
            icon: 'question',
            showCancelButton: true,
            confirmButtonText: '<i class="fa-solid fa-magnifying-glass me-1"></i> Abrir Catálogo',
            cancelButtonText: 'Cancelar'
        }).then((result) => {
            if (result.isConfirmed) {
                openCatalogModal(query);
            }
        });
    }

    $('#btnSearchScan').on('click', function() {
        searchAsset($('#scanInput').val());
    });

    $('#scanInput').on('keypress', function(e) {
        if (e.which === 13) {
            e.preventDefault();
            searchAsset($(this).val());
        }
    });

    // Variable para recordar la foto original del bien seleccionado
    let currentAssetOriginalPhoto = '';
    let webcamStream = null;

    // 4.1. Limpiar/Descartar bien seleccionado y volver al estado inicial
    function clearScanCard() {
        $('#formVerifyAsset')[0].reset();
        $('#verifyAssetId').val('');
        $('#verifyPhotoBase64').val('');
        $('#fieldPhotoInput').val('');
        $('#badgeNewPhoto').addClass('d-none');
        $('#btnResetPhoto').addClass('d-none');
        currentAssetOriginalPhoto = '';

        $('#scanAssetCode').text('-');
        $('#scanAssetType').text('-');
        $('#scanAssetBrandModel').text('-');
        $('#scanAssetOfficeText').text('-');
        $('#scanAssetResponsibleText').text('-');
        $('#verifyOfficeId').val('');
        $('#verifyResponsibleId').val('');
        $('#verifyLocationId').val('');
        $('#verifyCategoryId').val('');
        $('#verifyCharacteristics').val('');
        $('#verifyAssetStatus').val('Bueno');
        $('#verifyConditionReasonId').val('');
        syncVerifyReason();
        $('#verifyObservations').val('');
        $('#scanAssetPhoto').attr('src', `<?= BASE_URL ?>/assets/logo.png`);
        $('#alreadyVerifiedAlert').addClass('d-none');
        $('#scanHistoryList').empty();

        // Ocultar tarjeta y mostrar estado vacío
        $('#scanActiveCard').addClass('d-none');
        $('#scanEmptyState').removeClass('d-none');

        // Limpiar caja de texto y enfocar
        $('#scanInput').val('').focus();
    }

    // Botones para descartar o quitar selección
    $('#btnDiscardAsset, #btnCancelScanCard').on('click', function() {
        clearScanCard();
    });

    // Botón para limpiar texto del buscador
    $('#btnClearScanInput').on('click', function() {
        $('#scanInput').val('').focus();
    });

    // 5. Poblar Tarjeta de Verificación en Campo
    function populateScanCard(data) {
        const asset = data.asset;
        const verif = data.current_verification;
        const history = data.history || [];

        $('#scanEmptyState').addClass('d-none');
        $('#scanActiveCard').removeClass('d-none');

        $('#verifyAssetId').val(asset.id);
        $('#verifyPhotoBase64').val('');
        $('#fieldPhotoInput').val('');
        $('#badgeNewPhoto').addClass('d-none');
        $('#btnResetPhoto').addClass('d-none');

        $('#scanAssetCode').text(asset.custom_code);
        $('#scanAssetType').text(asset.type);
        $('#scanAssetBrandModel').text(`Marca: ${asset.brand || 'S/M'} | Mod: ${asset.model || 'S/M'} | S/N: ${asset.serial_number || 'S/N'}`);
        $('#scanAssetOfficeText').text(asset.office_name || 'Sin Asignar');
        $('#scanAssetResponsibleText').text(asset.responsible_name || 'Sin Asignar');

        // Foto actual del bien
        currentAssetOriginalPhoto = asset.main_photo || '';
        if (asset.main_photo) {
            $('#scanAssetPhoto').attr('src', `<?= BASE_URL ?>${asset.main_photo}`).show();
        } else {
            $('#scanAssetPhoto').attr('src', `<?= BASE_URL ?>/assets/logo.png`).show();
        }

        // Badge de conservación original
        const statusBadge = $('#scanAssetStatusBadge');
        statusBadge.text(asset.asset_status);
        statusBadge.attr('class', 'badge py-1.5 px-2.5 rounded-pill fs-8 ' + (asset.asset_status === 'Bueno' ? 'bg-success' : (asset.asset_status === 'Regular' ? 'bg-warning text-dark' : 'bg-danger')));

        // Preseleccionar Oficina y Custodio
        if (verif && verif.office_id) {
            $('#verifyOfficeId').val(verif.office_id);
        } else if (asset.office_id) {
            $('#verifyOfficeId').val(asset.office_id);
        } else {
            $('#verifyOfficeId').val('');
        }

        if (verif && verif.responsible_id) {
            $('#verifyResponsibleId').val(verif.responsible_id);
        } else if (asset.responsible_id) {
            $('#verifyResponsibleId').val(asset.responsible_id);
        } else {
            $('#verifyResponsibleId').val('');
        }

        // Ajuste Fase 10: ubicación física, categoría y características actuales del bien (se pueden completar o corregir)
        $('#verifyLocationId').val(asset.location_id || '');
        $('#verifyCategoryId').val(asset.category_id || '');
        $('#verifyCharacteristics').val(asset.characteristics || '');

        // Enlace para Impresión Térmica 1x1 manual
        $('#btnScanThermalPrint').attr('href', `<?= BASE_URL ?>/bienes/etiqueta/${asset.id}?print=true&year=${activeYear}`);

        // Si ya fue verificado este año
        if (verif) {
            $('#alreadyVerifiedAlert').removeClass('d-none');
            $('#alreadyVerifiedDetails').text(`Verificado el ${fmtDateTime(verif.verified_at)} por ${verif.verified_by_name || 'Usuario'}`);
            $('#verifyAssetStatus').val(verif.asset_status);
            $('#verifyObservations').val(verif.observations || '');
            if (verif.found == 1) {
                $('#foundYes').prop('checked', true);
            } else {
                $('#foundNo').prop('checked', true);
            }
            $('#btnSubmitVerify').html('<i class="fa-solid fa-pen me-2"></i> Actualizar Verificación ' + activeYear);
        } else {
            $('#alreadyVerifiedAlert').addClass('d-none');
            $('#verifyAssetStatus').val(asset.asset_status || 'Bueno');
            $('#verifyObservations').val('');
            $('#foundYes').prop('checked', true);
            $('#btnSubmitVerify').html('<i class="fa-solid fa-check-circle me-2"></i> Confirmar como Inventariado ' + activeYear);
        }
        // Corrección Fase 15: motivo de baja guardado del bien (condition_reason_id) y visibilidad del selector
        $('#verifyConditionReasonId').val(asset.condition_reason_id ? String(asset.condition_reason_id) : '');
        syncVerifyReason();

        // Fase 4: ficha de concurrencia (si otro usuario verifica el bien entretanto, el servidor responde 409)
        currentVerificationToken = data.verification_token ?? '';
        // Fase 4: versiones anteriores de esta verificación en la campaña (reemplazadas o anuladas, no se borran)
        const prev = data.campaign_history || [];
        $('#verifyPrevVersions').remove();
        if (prev.length > 0) {
            const last = prev[0];
            $('#alreadyVerifiedAlert').after($('<div id="verifyPrevVersions" class="small text-muted mb-3"></div>').text(
                `Historial en esta campaña: ${prev.length} versión(es) anterior(es). Última: ${last.action === 'ANULADA' ? 'anulada' : 'reemplazada'} `
                + `el ${fmtDateTime(last.changed_at)} por ${last.changed_by_name || 'usuario'}${last.reason ? ' (motivo: ' + last.reason + ')' : ''}.`));
        }
        // Fase 4: campaña cerrada o sin permiso → sólo consulta (el servidor también lo rechaza)
        const readOnly = campaignClosed || (data.campaign && data.campaign.status !== 'OPEN') || !invPerms.verify;
        $('#formVerifyAsset').find('input, select, textarea, button[type="submit"]').not('#verifyAssetId, #verifyCampaignId').prop('disabled', readOnly);
        $('#btnSubmitVerify').toggleClass('d-none', readOnly);
        $('#btnRevertScan').toggleClass('d-none', readOnly || !invPerms.annul);

        // Historial de años anteriores
        const historyContainer = $('#scanHistoryList');
        historyContainer.empty();
        if (history.length > 0) {
            history.forEach(h => {
                const item = $(`
                    <div class="d-flex align-items-center justify-content-between py-1.5 px-2 mb-1.5 bg-white rounded-2 border">
                        <div>
                            <span class="badge bg-secondary-subtle text-secondary border me-1.5 font-monospace">AÑO ${esc(h.campaign_year)}</span>
                            <strong class="text-dark">${esc(h.asset_status)}</strong>
                            ${h.found == 1 ? '<span class="text-success ms-1.5 fs-9">✓ Hallado</span>' : '<span class="text-danger ms-1.5 fs-9">✗ Faltante</span>'}
                        </div>
                        <span class="text-muted fs-9">${esc(fmtDateTime(h.verified_at))}</span>
                    </div>
                `);
                historyContainer.append(item);
            });
        } else {
            historyContainer.html('<span class="text-muted fst-italic">Sin registros de verificaciones de años anteriores.</span>');
        }
    }

    // 5.1. Manejo de Foto desde Archivo / Cámara de Celular
    $('#btnTriggerFileInput').on('click', function() {
        $('#fieldPhotoInput').trigger('click');
    });

    $('#fieldPhotoInput').on('change', function(e) {
        const file = e.target.files[0];
        if (file) {
            const reader = new FileReader();
            reader.onload = function(evt) {
                $('#scanAssetPhoto').attr('src', evt.target.result);
                $('#verifyPhotoBase64').val(''); // Limpiar base64
                $('#badgeNewPhoto').removeClass('d-none');
                $('#btnResetPhoto').removeClass('d-none');
            };
            reader.readAsDataURL(file);
        }
    });

    // 5.2. Manejo de Webcam PC
    $('#btnOpenWebcamModal').on('click', function() {
        $('#webcamModal').modal('show');
        if (navigator.mediaDevices && navigator.mediaDevices.getUserMedia) {
            navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment', width: { ideal: 1280 }, height: { ideal: 720 } } })
                .then(stream => {
                    webcamStream = stream;
                    const video = document.getElementById('webcamVideo');
                    video.srcObject = stream;
                })
                .catch(err => {
                    Swal.fire({ titleText: 'Cámara no detectada', text: 'No se pudo acceder a la webcam en este equipo. Puede usar el botón "Tomar / Subir Foto" para cargar una imagen desde su dispositivo.', icon: 'warning' });
                    $('#webcamModal').modal('hide');
                });
        } else {
            Swal.fire({ titleText: 'No compatible', text: 'El navegador no soporta captura de webcam nativa. Use "Tomar / Subir Foto".', icon: 'info' });
            $('#webcamModal').modal('hide');
        }
    });

    $('#webcamModal').on('hidden.bs.modal', function() {
        if (webcamStream) {
            webcamStream.getTracks().forEach(track => track.stop());
            webcamStream = null;
        }
    });

    $('#btnSnapWebcam').on('click', function() {
        const video = document.getElementById('webcamVideo');
        const canvas = document.getElementById('webcamCanvas');
        canvas.width = video.videoWidth || 640;
        canvas.height = video.videoHeight || 480;
        const ctx = canvas.getContext('2d');
        ctx.drawImage(video, 0, 0, canvas.width, canvas.height);
        const dataUrl = canvas.toDataURL('image/jpeg', 0.85);

        $('#scanAssetPhoto').attr('src', dataUrl);
        $('#verifyPhotoBase64').val(dataUrl);
        $('#fieldPhotoInput').val(''); // Limpiar file input
        $('#badgeNewPhoto').removeClass('d-none');
        $('#btnResetPhoto').removeClass('d-none');

        $('#webcamModal').modal('hide');
    });

    $('#btnResetPhoto').on('click', function() {
        $('#fieldPhotoInput').val('');
        $('#verifyPhotoBase64').val('');
        $('#badgeNewPhoto').addClass('d-none');
        $(this).addClass('d-none');
        if (currentAssetOriginalPhoto) {
            $('#scanAssetPhoto').attr('src', `<?= BASE_URL ?>${currentAssetOriginalPhoto}`);
        } else {
            $('#scanAssetPhoto').attr('src', `<?= BASE_URL ?>/assets/logo.png`);
        }
    });

    // Corrección Fase 15 · «Motivo de baja»: visible, habilitado y obligatorio sólo con PARA BAJA. Deshabilitado no se
    // envía; el servidor además lo valida y lo descarta con otro estado.
    // Con «Faltante» el bien no cambia (Fase 4): el motivo no se exige.
    function syncVerifyReason() {
        const isPB = $('#verifyAssetStatus').val() === 'Para Baja';
        const found = $('#foundYes').prop('checked');
        $('#verifyReasonWrap').toggleClass('d-none', !isPB);
        $('#verifyConditionReasonId').prop('disabled', !isPB).prop('required', isPB && found);
    }
    $('#verifyAssetStatus').on('change', syncVerifyReason);
    $('input[name="found"]').on('change', syncVerifyReason);

    // 6. Enviar Verificación Física y Confirmar Inventario
    let verifySubmitting = false;   // Fase 4: evita el doble envío (doble clic o Enter repetido)
    $('#formVerifyAsset').on('submit', function(e) {
        e.preventDefault();
        if (verifySubmitting || campaignClosed) return;
        verifySubmitting = true;
        $('#btnSubmitVerify').prop('disabled', true);
        showLoader('Registrando inventario y generando QR...');

        const formEl = this;
        const formData = new FormData(formEl);
        formData.append('csrf_token', '<?= $csrf_token ?>');
        if (currentVerificationToken !== null) {
            formData.append('verification_token', currentVerificationToken);   // Fase 4: control de concurrencia
        }

        $.ajax({
            url: `<?= BASE_URL ?>/api/inventario/verificar`,
            type: 'POST',
            data: formData,
            processData: false,
            contentType: false,
            dataType: 'json',
            success: function(res) {
                hideLoader();
                if (res.success) {
                    // Actualizar KPIs de avance
                    if (res.data?.stats) {
                        updateKpis(res.data.stats);
                    }
                    inventoryTable.ajax.reload(null, false);

                    const assetCode = $('#scanAssetCode').text();
                    const assetType = $('#scanAssetType').text();
                    const officeName = $('#verifyOfficeId option:selected').text();
                    const respName = $('#verifyResponsibleId option:selected').text();
                    const assetStatus = $('#verifyAssetStatus').val();
                    const labelUrl = res.data?.label_url;

                    // Cuadro de confirmación para imprimir la etiqueta con QR recién generado
                    Swal.fire({
                        title: '¡Bien Inventariado con Éxito!',
                        html: `
                            <div class="p-3 bg-light rounded-3 border text-start mb-3 fs-8">
                                <div class="d-flex align-items-center justify-content-between mb-2 pb-1 border-bottom">
                                    <span class="font-monospace fw-bold text-primary fs-7">${esc(assetCode)}</span>
                                    <span class="badge bg-success py-1 px-2.5 rounded-pill">✓ Inventariado ${activeYear}</span>
                                </div>
                                <div class="text-dark fw-bold mb-1">${esc(assetType)}</div>
                                <div class="text-secondary mb-1"><i class="fa-solid fa-building me-1.5 text-primary"></i> <strong>Oficina:</strong> ${esc(officeName)}</div>
                                <div class="text-secondary mb-1"><i class="fa-solid fa-user-shield me-1.5 text-success"></i> <strong>Custodio:</strong> ${esc(respName)}</div>
                                <div class="text-secondary"><i class="fa-solid fa-circle-check me-1.5 text-info"></i> <strong>Estado:</strong> ${esc(assetStatus)}</div>
                            </div>
                            <p class="fw-bold text-dark mb-0 fs-7">
                                ¿Desea imprimir la etiqueta térmica (1x1) con su código QR ahora?
                            </p>
                        `,
                        icon: 'success',
                        showCancelButton: true,
                        confirmButtonColor: '#0f172a',
                        cancelButtonColor: '#6c757d',
                        confirmButtonText: '<i class="fa-solid fa-print me-1.5"></i> Sí, Imprimir Etiqueta',
                        cancelButtonText: '<i class="fa-solid fa-arrow-right me-1"></i> Siguiente Bien (Sin Imprimir)',
                        allowOutsideClick: false
                    }).then((result) => {
                        if (result.isConfirmed && labelUrl) {
                            window.open(labelUrl, '_blank');
                        }
                        // Limpiar la tarjeta y preparar la estación para el próximo bien
                        clearScanCard();
                    });
                } else {
                    Swal.fire({ titleText: 'Error', text: res.message, icon: 'error' });
                }
            },
            error: function(xhr) {
                hideLoader();
                if (xhr.status === 409) {
                    // Fase 4: otro usuario verificó el bien entretanto; se recarga la tarjeta con el resultado vigente
                    const id = $('#verifyAssetId').val();
                    Swal.fire({ titleText: 'Verificación modificada por otro usuario', text: xhr.responseJSON?.message, icon: 'warning' })
                        .then(() => { if (id) searchAsset(null, id); });
                    return;
                }
                Swal.fire({ titleText: 'Error', text: xhr.responseJSON?.message || 'Error al guardar verificación.', icon: 'error' });
            },
            complete: function() {
                verifySubmitting = false;
                $('#btnSubmitVerify').prop('disabled', false);
            }
        });
    });

    // 7. Revertir Verificación desde Escáner
    $('#btnRevertScan').on('click', function() {
        const assetId = $('#verifyAssetId').val();
        if (!assetId) return;

        Swal.fire({
            title: '¿Revertir verificación?',
            text: `El bien volverá a 'Pendiente' en el inventario ${activeYear}. La verificación actual se conserva en el historial como anulada.`,
            input: 'text',
            inputPlaceholder: 'Motivo de la anulación (opcional)',
            inputAttributes: { maxlength: 255 },
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#dc3545',
            cancelButtonColor: '#6c757d',
            confirmButtonText: '<i class="fa-solid fa-rotate-left me-1"></i> Sí, revertir a Pendiente',
            cancelButtonText: 'Cancelar'
        }).then((result) => {
            if (result.isConfirmed) {
                showLoader('Revirtiendo verificación...');
                $.ajax({
                    url: `<?= BASE_URL ?>/api/inventario/revertir`,
                    type: 'POST',
                    data: { 
                        csrf_token: '<?= $csrf_token ?>',
                        campaign_id: activeCampaignId,
                        asset_id: assetId,
                        reason: result.value || ''
                    },
                    dataType: 'json',
                    success: function(res) {
                        hideLoader();
                        if (res.success) {
                            if (res.data?.stats) {
                                updateKpis(res.data.stats);
                            }
                            inventoryTable.ajax.reload(null, false);
                            // Fase 4: primero se muestra el resultado y después se recarga la tarjeta (antes el cargador lo tapaba)
                            Swal.fire({ titleText: 'Verificación anulada', text: res.message, icon: 'success' })
                                .then(() => searchAsset(null, assetId));
                        } else {
                            Swal.fire({ titleText: 'Error', text: res.message, icon: 'error' });
                        }
                    },
                    error: function(xhr) {
                        hideLoader();
                        Swal.fire({ titleText: 'Error', text: xhr.responseJSON?.message || 'No se pudo revertir la verificación.', icon: 'error' });
                    }
                });
            }
        });
    });

    // 8. Botón rápido de verificación desde la tabla del Padrón
    $(document).on('click', '.btn-quick-verify', function() {
        const id = $(this).data('id');
        // .attr y no .data: jQuery convierte a número los códigos numéricos sin cero inicial (y .trim() fallaba)
        const code = $(this).attr('data-code');
        // Cambiar a la pestaña de Toma de Inventario si no está activa
        const tabEl = document.querySelector('#tab-scan-btn');
        if (tabEl) {
            bootstrap.Tab.getOrCreateInstance(tabEl).show();
        }
        searchAsset(code, id);
        $('html, body').animate({ scrollTop: $('#scanResultContainer').offset().top - 80 }, 300);
    });

    // 9. Escaneo con Cámara Interactiva (html5-qrcode)
    // Fase 4: una sola instancia del modal (antes se creaba una por clic), sin arranques dobles de la cámara,
    // sin procesar dos veces la misma lectura y sin reemplazar el contenedor del lector al fallar
    let cameraStarting = false;
    let qrHandled = false;
    $('#btnStartCameraScan').on('click', function() {
        const cameraModal = bootstrap.Modal.getOrCreateInstance(document.getElementById('cameraScanModal'));
        cameraModal.show();
        if (cameraStarting || (html5QrCode && html5QrCode.isScanning)) return;
        cameraStarting = true;
        qrHandled = false;
        $('#qr-reader-error').remove();

        setTimeout(() => {
            if (!html5QrCode) {
                html5QrCode = new Html5Qrcode("qr-reader");
            }
            html5QrCode.start(
                { facingMode: "environment" },
                { fps: 10, qrbox: { width: 250, height: 250 } },
                (decodedText) => {
                    if (qrHandled) return;   // lecturas encoladas antes de detener la cámara
                    qrHandled = true;
                    html5QrCode.stop().catch(e => console.error(e)).finally(() => {
                        cameraModal.hide();
                        $('#scanInput').val(decodedText);
                        searchAsset(decodedText);
                    });
                },
                (errorMessage) => {
                    // ignorar errores de frame
                }
            ).catch(err => {
                console.error("Error al acceder a la cámara:", err);
                $('#qr-reader').after('<div id="qr-reader-error" class="alert alert-warning p-2 small mt-2">No se pudo inicializar la cámara. Verifique los permisos de cámara en su navegador o que use HTTPS. También puede usar el lector USB o la búsqueda manual.</div>');
            }).finally(() => { cameraStarting = false; });
        }, 400);
    });

    $('#cameraScanModal').on('hidden.bs.modal', function() {
        if (html5QrCode && html5QrCode.isScanning) {
            html5QrCode.stop().catch(e => console.error(e));
        }
    });

    // -------------------------------------------------------------
    // 10. LÓGICA DE BÚSQUEDA AVANZADA EN CATÁLOGO PATRIMONIAL (MODAL)
    // -------------------------------------------------------------
    const catalogModalEl = document.getElementById('catalogSearchModal');
    const catalogModal = new bootstrap.Modal(catalogModalEl);
    let catalogDebounceTimer = null;
    let currentCatalogFilterStatus = '';

    function openCatalogModal(prefillQuery = '') {
        catalogModal.show();
        if (prefillQuery !== undefined) {
            $('#catalogSearchQuery').val(prefillQuery);
        }
        searchCatalog();
    }

    $('#catalogSearchModal').on('shown.bs.modal', function () {
        $('#catalogSearchQuery').focus().select();
    });

    function searchCatalog() {
        const query         = $('#catalogSearchQuery').val();
        const officeId      = $('#catalogFilterOffice').val();
        const responsibleId = $('#catalogFilterResponsible').val();

        $('#catalogLoadingIndicator').removeClass('d-none');
        $('#catalogEmptyState').addClass('d-none');
        $('#catalogResultsList').addClass('d-none').empty();
        $('#catalogResultsCount').text('Buscando...');

        $.ajax({
            url: `<?= BASE_URL ?>/api/inventario/buscar-catalogo`,
            type: 'GET',
            data: {
                query: query,
                office_id: officeId,
                responsible_id: responsibleId,
                status_filter: currentCatalogFilterStatus,
                campaign_id: activeCampaignId
            },
            dataType: 'json',
            success: function(res) {
                $('#catalogLoadingIndicator').addClass('d-none');

                if (res.success && res.data.results && res.data.results.length > 0) {
                    const results = res.data.results;
                    $('#catalogResultsCount').text(`${results.length} bienes encontrados`);
                    $('#catalogResultsList').removeClass('d-none');

                    results.forEach(item => {
                        const isVerified = !!item.verification_id;
                        const statusBadgeClass = item.asset_status === 'Bueno' ? 'bg-success' : (item.asset_status === 'Regular' ? 'bg-warning text-dark' : 'bg-danger');
                        const photoUrl = item.main_photo ? `<?= BASE_URL ?>${item.main_photo}` : `<?= BASE_URL ?>/assets/logo.png`;

                        const itemHtml = `
                            <div class="card border rounded-3 p-3 transition-all hover-shadow ${isVerified ? 'border-success border-opacity-25 bg-success bg-opacity-10' : 'bg-white'}">
                                <div class="d-flex align-items-start gap-3">
                                    <div class="border rounded-3 p-1 bg-white text-center shadow-xs" style="width: 65px; height: 65px; flex-shrink: 0;">
                                        <img src="${esc(photoUrl)}" 
                                             class="img-fluid rounded-2" 
                                             style="max-height: 100%; max-width: 100%; object-fit: cover;" 
                                             alt="Foto"
                                             onerror="this.src='<?= BASE_URL ?>/assets/logo.png'">
                                    </div>

                                    <div class="flex-grow-1 overflow-hidden">
                                        <div class="d-flex align-items-center justify-content-between flex-wrap gap-1 mb-1">
                                            <div class="d-flex align-items-center gap-2">
                                                <span class="font-monospace fw-bold text-primary fs-7 bg-primary bg-opacity-10 px-2 py-0.5 rounded-2">
                                                    ${esc(item.custom_code || 'S/C')}
                                                </span>
                                                <span class="badge ${statusBadgeClass} py-1 px-2 rounded-pill fs-8">
                                                    ${esc(item.asset_status || 'Bueno')}
                                                </span>
                                            </div>

                                            <div>
                                                ${isVerified ? `
                                                    <span class="badge bg-success text-white py-1 px-2.5 rounded-pill fs-8">
                                                        <i class="fa-solid fa-circle-check me-1"></i> Inventariado ${activeYear}
                                                    </span>
                                                ` : `
                                                    <span class="badge bg-warning text-dark py-1 px-2.5 rounded-pill fs-8">
                                                        <i class="fa-solid fa-clock me-1"></i> Pendiente ${activeYear}
                                                    </span>
                                                `}
                                            </div>
                                        </div>

                                        <h6 class="fw-bold text-dark mb-1 fs-7">${esc(item.type || 'Sin Denominación')}</h6>

                                        <div class="text-secondary fs-8 mb-2 d-flex flex-wrap gap-x-3 gap-y-1">
                                            <span><strong>Marca:</strong> ${esc(item.brand || 'S/M')}</span>
                                            <span class="mx-1">•</span>
                                            <span><strong>Modelo:</strong> ${esc(item.model || 'S/M')}</span>
                                            <span class="mx-1">•</span>
                                            <span><strong>Serie:</strong> <span class="font-monospace">${esc(item.serial_number || 'S/N')}</span></span>
                                            ${item.color ? `<span class="mx-1">•</span><span><strong>Color:</strong> ${esc(item.color)}</span>` : ''}
                                        </div>

                                        <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 pt-2 border-top border-light fs-8">
                                            <div class="text-muted text-truncate" style="max-width: 60%;">
                                                <i class="fa-solid fa-building text-secondary me-1"></i> <strong>${esc(item.office_name || 'Sin Área')}</strong>
                                                <span class="mx-1">•</span>
                                                <i class="fa-solid fa-user-shield text-success me-1"></i> ${esc(item.responsible_name || 'Sin Asignar')}
                                            </div>

                                            <div class="d-flex align-items-center gap-2">
                                                <a href="<?= BASE_URL ?>/bienes/etiqueta/${esc(item.id)}?print=true&year=${esc(activeYear)}" 
                                                   target="_blank" 
                                                   class="btn btn-sm btn-outline-dark rounded-pill px-2.5 py-1 fs-8" 
                                                   title="Imprimir Etiqueta Térmica 1x1">
                                                    <i class="fa-solid fa-print me-1"></i> Etiqueta
                                                </a>
                                                <button type="button" 
                                                        class="btn btn-sm btn-primary rounded-pill px-3 py-1 fs-8 fw-bold btn-select-catalog-asset" 
                                                        data-id="${esc(item.id)}"
                                                        data-code="${esc(item.custom_code)}">
                                                    <i class="fa-solid fa-check me-1"></i> Seleccionar
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        `;
                        $('#catalogResultsList').append(itemHtml);
                    });
                } else {
                    $('#catalogResultsCount').text('0 bienes encontrados');
                    $('#catalogEmptyState').removeClass('d-none');
                }
            },
            error: function(xhr) {
                $('#catalogLoadingIndicator').addClass('d-none');
                $('#catalogEmptyState').removeClass('d-none');
                $('#catalogResultsCount').text(xhr.responseJSON?.message || 'Error al cargar');   // Fase 4
            }
        });
    }

    // Buscador interactivo en modal con debounce
    $('#catalogSearchQuery').on('input', function() {
        clearTimeout(catalogDebounceTimer);
        catalogDebounceTimer = setTimeout(searchCatalog, 250);
    });

    $('#catalogBtnClearSearch').on('click', function() {
        $('#catalogSearchQuery').val('').focus();
        searchCatalog();
    });

    $('#catalogFilterOffice, #catalogFilterResponsible').on('change', function() {
        searchCatalog();
    });

    $('#catalogStatusFilterGroup button').on('click', function() {
        $('#catalogStatusFilterGroup button').removeClass('active');
        $(this).addClass('active');
        currentCatalogFilterStatus = $(this).data('status');
        searchCatalog();
    });

    // Botón Seleccionar Bien del catálogo (Cambia a la pestaña de Toma de Inventario)
    $(document).on('click', '.btn-select-catalog-asset', function() {
        const assetId = $(this).data('id');
        catalogModal.hide();

        // Cambiar a la pestaña de Toma de Inventario si no está activa
        const tabEl = document.querySelector('#tab-scan-btn');
        if (tabEl) {
            bootstrap.Tab.getOrCreateInstance(tabEl).show();
        }
        searchAsset(null, assetId);
        $('html, body').animate({ scrollTop: $('#scanResultContainer').offset().top - 80 }, 300);
    });

    // Fase 4: aquí había un segundo manejador de .btn-quick-verify (un clic hacía dos búsquedas); queda sólo el de la sección 8


    // Reajustar columnas del DataTable al cambiar a la pestaña de Padrón
    $('button[data-bs-toggle="pill"]').on('shown.bs.tab', function(e) {
        if (e.target.id === 'tab-padron-btn') {
            if (inventoryTable) {
                inventoryTable.columns.adjust().draw(false);
            }
        }
    });

    // Abrir Modal de Catálogo desde los distintos botones
    $('#btnOpenCatalogModal, #btnLinkCatalogModal').on('click', function() {
        openCatalogModal($('#scanInput').val());
    });

    // Cambiar desde Escaneo con Cámara a Búsqueda por Nombre
    $('#btnSwitchToCatalogModal').on('click', function() {
        const camModal = bootstrap.Modal.getInstance(document.getElementById('cameraScanModal'));
        if (html5QrCode && html5QrCode.isScanning) {
            html5QrCode.stop().then(() => {
                if (camModal) camModal.hide();
                openCatalogModal($('#scanInput').val());
            }).catch(() => {
                if (camModal) camModal.hide();
                openCatalogModal($('#scanInput').val());
            });
        } else {
            if (camModal) camModal.hide();
            openCatalogModal($('#scanInput').val());
        }
    });

    // Auxiliares
    function updateKpis(stats) {
        $('#kpiTotalAssets').text(Number(stats.total_assets).toLocaleString());
        $('#kpiVerifiedCount').text(Number(stats.verified_count).toLocaleString());
        $('#kpiPendingCount').text(Number(stats.pending_count).toLocaleString());
        $('#kpiMissingCount').text(Number(stats.missing_count).toLocaleString());
        $('#kpiProgressPct').text(`${stats.progress_pct}% completado`);
        // Fase 4: barra de avance, encontrados, condición física, observaciones y contador del padrón
        $('#kpiProgressBar').css('width', `${stats.progress_pct}%`);
        $('#kpiFoundCount').text(Number(stats.found_count ?? 0).toLocaleString());
        $('#kpiCondBueno').text(stats.status_bueno ?? 0);
        $('#kpiCondRegular').text(stats.status_regular ?? 0);
        $('#kpiCondMalo').text(stats.status_malo ?? 0);
        $('#kpiCondChatarra').text(stats.status_chatarra ?? 0);
        $('#kpiCondParaReparacion').text(stats.status_para_reparacion ?? 0);
        $('#kpiCondParaBaja').text(stats.status_para_baja ?? 0);
        $('#kpiWithObs').text(stats.with_observations ?? 0);
        $('#badgePadronCount').text(`${Number(stats.total_assets).toLocaleString()} bienes`);
    }

    function fmtDate(dt) {
        if (!dt) return '-';
        const d = dt.substring(0, 10).split('-');
        return d.length === 3 ? `${d[2]}/${d[1]}/${d[0]}` : dt;
    }

    function fmtDateTime(dt) {
        if (!dt) return '-';
        const p = dt.split(' ');
        return fmtDate(p[0]) + (p[1] ? ' ' + p[1].substring(0, 5) : '');
    }

    function showLoader(msg = 'Cargando...') {
        Swal.fire({
            titleText: msg,
            allowOutsideClick: false,
            didOpen: () => {
                Swal.showLoading();
            }
        });
    }

    function hideLoader() {
        Swal.close();
    }
});
</script>
