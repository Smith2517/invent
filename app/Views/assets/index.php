<script src="https://unpkg.com/html5-qrcode" type="text/javascript"></script>

<style>
/* ==========================================================================
   ESTILOS PARA EL MODAL TABS DE REGISTRO/EDICIÓN DE BIEN PATRIMONIAL (DISEÑO PREMIUM AZUL)
   ========================================================================== */
@media (min-width: 768px) {
    #assetModal .modal-body {
        display: flex;
        overflow: hidden;
        padding: 0 !important;
        height: 630px;
    }
    
    #assetModal .modal-sidebar {
        width: 260px;
        flex-shrink: 0;
        background: linear-gradient(180deg, #f0f7ff 0%, #edf5ff 100%);
        border-right: 1px solid rgba(37, 99, 235, 0.12);
        display: flex;
        flex-direction: column;
        justify-content: space-between;
        padding: 24px 16px;
    }
    
    #assetModalTabs {
        flex: 1;
        flex-wrap: nowrap;
        overflow-y: auto;
        overflow-x: hidden;
        padding-right: 5px;
    }
    
    #assetModalTabs::-webkit-scrollbar {
        width: 4px;
    }
    #assetModalTabs::-webkit-scrollbar-track {
        background: rgba(0, 0, 0, 0.02);
    }
    #assetModalTabs::-webkit-scrollbar-thumb {
        background: rgba(37, 99, 235, 0.2);
        border-radius: 4px;
    }
    #assetModalTabs::-webkit-scrollbar-thumb:hover {
        background: rgba(37, 99, 235, 0.4);
    }
    
    #assetModal .tab-content {
        flex-grow: 1;
        padding: 28px 32px;
        overflow-y: auto;
        height: 100%;
        background-color: #ffffff;
    }
}

@media (max-width: 767.98px) {
    #assetModal .modal-body {
        display: flex;
        flex-direction: column;
        overflow: hidden;
        padding: 0 !important;
        height: 500px;
        max-height: calc(100vh - 160px);
    }
    
    #assetModal .modal-sidebar {
        width: 100%;
        flex-shrink: 0;
        background: linear-gradient(90deg, #f0f7ff 0%, #edf5ff 100%);
        border-bottom: 1px solid rgba(37, 99, 235, 0.12);
        padding: 12px 16px;
    }
    
    #assetModal .tab-content {
        flex-grow: 1;
        padding: 20px 16px;
        overflow-y: auto;
        height: 100%;
        background-color: #ffffff;
    }
    
    #assetModalTabs {
        flex-direction: row !important;
        overflow-x: auto;
        flex-wrap: nowrap;
        white-space: nowrap;
        gap: 8px;
        padding-bottom: 8px;
        scrollbar-width: none;
    }
    
    #assetModalTabs::-webkit-scrollbar {
        display: none;
    }
    
    #assetModalTabs .nav-link {
        flex: 0 0 auto;
        padding: 8px 16px !important;
    }
}

#assetModalTabs .nav-link {
    background: transparent;
    border: 1px solid transparent;
    color: #475569;
    border-radius: 12px;
    transition: all 0.25s cubic-bezier(0.4, 0, 0.2, 1);
    text-align: left;
    margin-bottom: 4px;
    font-size: 0.85rem;
}

#assetModalTabs .nav-link:hover {
    background-color: rgba(37, 99, 235, 0.06);
    color: var(--primary-color);
}

#assetModalTabs .nav-link.active {
    background: linear-gradient(135deg, #3b82f6, #1d4ed8) !important;
    color: #ffffff !important;
    border-color: rgba(37, 99, 235, 0.1) !important;
    box-shadow: 0 4px 12px rgba(37, 99, 235, 0.25) !important;
    font-weight: 600;
}

#assetModalTabs .nav-link.active i {
    color: #ffffff !important;
}

#assetModalTabs .nav-link.active .text-muted {
    color: rgba(255, 255, 255, 0.8) !important;
}

#assetModalTabs .nav-link i {
    transition: transform 0.25s ease;
}

#assetModalTabs .nav-link:hover i {
    transform: scale(1.1);
}

#assetModal .form-label {
    margin-bottom: 4px;
    font-size: 0.78rem !important;
    letter-spacing: 0.1px;
}

#assetModal .tab-pane h6.text-primary {
    color: #1e3a8a !important;
    font-size: 1rem !important;
    letter-spacing: -0.2px;
}

#assetModal .input-group-text {
    background-color: #f8fafc;
    border-color: #cbd5e1;
    color: #3b82f6;
    border-radius: 10px 0 0 10px;
}

#assetModal .form-control, #assetModal .form-select {
    border-color: #cbd5e1;
}

#assetModal .form-control:focus, #assetModal .form-select:focus {
    border-color: #3b82f6;
    box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.15);
}

#assetModal .modal-header {
    background-color: #ffffff;
}

#assetModal .modal-footer {
    background-color: #f8fafc !important;
}

/* ==========================================================================
   ESTILOS PARA EL MODAL DE DETALLE DEL BIEN (DISEÑO PREMIUM)
   ========================================================================== */
#detailAssetModal .custom-detail-tabs .nav-link {
    color: #475569;
    background-color: #f8fafc;
    border: 1px solid #e2e8f0;
    transition: all 0.2s ease;
}
#detailAssetModal .custom-detail-tabs .nav-link:hover {
    color: #0d6efd;
    background-color: #e0f2fe;
    border-color: #bae6fd;
}
#detailAssetModal .custom-detail-tabs .nav-link.active {
    color: #ffffff !important;
    background-color: #0d6efd !important;
    border-color: #0d6efd !important;
    box-shadow: 0 4px 12px rgba(13, 110, 253, 0.25);
}
#detailAssetModal .custom-detail-tabs .nav-link.active i {
    color: #ffffff !important;
}
#detailAssetModal .border-end-md {
    border-right: 1px solid #e2e8f0;
}
@media (max-width: 767.98px) {
    #detailAssetModal .border-end-md {
        border-right: none;
        border-bottom: 1px solid #e2e8f0;
    }
}
</style>

<div class="row mb-4">
    <div class="col-12 d-flex justify-content-between align-items-center">
        <div>
            <h5 class="fw-bold text-dark m-0">Inventario de Bienes Patrimoniales</h5>
            <p class="text-muted small m-0">Consulte, exporte y gestione el catálogo general de activos del patrimonio institucional.</p>
        </div>
        <div>
            <button type="button" class="btn btn-outline-primary rounded-3 btn-scan-qr me-2">
                <i class="fa-solid fa-qrcode me-2"></i> Escanear QR
            </button>
            <?php if (in_array('ASSET_EXPORT', $userPermissions)): ?>
                <a href="<?= BASE_URL ?>/bienes/exportar" class="btn btn-outline-success rounded-3 me-2">
                    <i class="fa-solid fa-file-excel me-2"></i> Exportar Excel
                </a>
            <?php endif; ?>
            <?php if (in_array('ASSET_CREATE', $userPermissions)): ?>
                <button type="button" class="btn btn-primary rounded-3 btn-create-asset">
                    <i class="fa-solid fa-plus me-2"></i> Registrar Bien
                </button>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Fila de Tarjetas de Estadísticas del Bienes (Cards) -->
<div class="row mb-4">
    <div class="col-md-4 mb-3 mb-md-0">
        <div class="card border-0 shadow-sm" style="background: linear-gradient(135deg, #eff6ff, #dbeafe); border-left: 4px solid var(--primary-color) !important;">
            <div class="card-body py-3 d-flex align-items-center justify-content-between">
                <div>
                    <span class="text-secondary small fw-semibold text-uppercase">Bienes Totales</span>
                    <h3 class="fw-bold text-dark m-0 mt-1"><?= $totalAssets ?></h3>
                </div>
                <div class="bg-primary bg-opacity-10 text-primary p-2.5 rounded-3">
                    <i class="fa-solid fa-boxes-stacked fa-lg"></i>
                </div>
            </div>
        </div>
    </div>
    <div class="col-md-4 mb-3 mb-md-0">
        <div class="card border-0 shadow-sm" style="background: linear-gradient(135deg, #f0fdf4, #dcfce7); border-left: 4px solid #22c55e !important;">
            <div class="card-body py-3 d-flex align-items-center justify-content-between">
                <div>
                    <span class="text-secondary small fw-semibold text-uppercase">Estado Bueno</span>
                    <h3 class="fw-bold text-dark m-0 mt-1"><?= $goodAssets ?></h3>
                </div>
                <div class="bg-success bg-opacity-10 text-success p-2.5 rounded-3">
                    <i class="fa-solid fa-circle-check fa-lg"></i>
                </div>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card border-0 shadow-sm" style="background: linear-gradient(135deg, #fffbeb, #fef3c7); border-left: 4px solid #eab308 !important;">
            <div class="card-body py-3 d-flex align-items-center justify-content-between">
                <div>
                    <span class="text-secondary small fw-semibold text-uppercase">Regular / Malo</span>
                    <h3 class="fw-bold text-dark m-0 mt-1"><?= $otherAssets ?></h3>
                </div>
                <div class="bg-warning bg-opacity-10 text-warning p-2.5 rounded-3">
                    <i class="fa-solid fa-triangle-exclamation fa-lg"></i>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="row">
    <div class="col-12">
        <div class="card border-0 shadow-sm">
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-hover align-middle" id="assetsTable" style="width:100%">
                        <thead class="table-light">
                            <tr>
                                <th>Código Patr.</th>
                                <th>Bien / Modelo</th>
                                <th>Grupo</th>
                                <th>Responsable</th>
                                <th>Área / Oficina</th>
                                <th>Estado</th>
                                <th class="text-center" style="width: 130px;">Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- ==========================================================================
   MODAL PARA REGISTRAR / EDITAR BIEN PATRIMONIAL (AJAX)
   ========================================================================== -->
<div class="modal fade" id="assetModal" tabindex="-1" aria-labelledby="assetModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered">
        <form id="assetForm" class="modal-content border-0 shadow-lg rounded-4" enctype="multipart/form-data" autocomplete="off">
            <div class="modal-header border-bottom py-3 px-4">
                <h6 class="modal-title fw-bold text-dark m-0" id="assetModalLabel"><i class="fa-solid fa-boxes-stacked text-primary me-2"></i> Registrar Bien Patrimonial</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
            
            <div class="modal-body p-0">
                <!-- Barra Lateral de Pestañas -->
                <div class="modal-sidebar">
                    <div class="nav flex-column nav-pills gap-1" id="assetModalTabs" role="tablist" aria-orientation="vertical">
                        <button class="nav-link active d-flex align-items-center gap-2 py-2.5 px-3 border-0 text-start rounded-3" id="tab-identificacion-btn" data-bs-toggle="pill" data-bs-target="#tab-identificacion" type="button" role="tab" aria-controls="tab-identificacion" aria-selected="true">
                            <i class="fa-solid fa-tags fs-5"></i>
                            <div>
                                <span class="d-block fw-semibold" style="font-size: 0.85rem;">Clasificación</span>
                                <span class="text-muted d-none d-lg-inline" style="font-size: 0.7rem;">Código y Grupo</span>
                            </div>
                        </button>
                        <button class="nav-link d-flex align-items-center gap-2 py-2.5 px-3 border-0 text-start rounded-3" id="tab-caracteristicas-btn" data-bs-toggle="pill" data-bs-target="#tab-caracteristicas" type="button" role="tab" aria-controls="tab-caracteristicas" aria-selected="false">
                            <i class="fa-solid fa-circle-info fs-5"></i>
                            <div>
                                <span class="d-block fw-semibold" style="font-size: 0.85rem;">Características</span>
                                <span class="text-muted d-none d-lg-inline" style="font-size: 0.7rem;">Marca y Estado</span>
                            </div>
                        </button>
                        <button class="nav-link d-flex align-items-center gap-2 py-2.5 px-3 border-0 text-start rounded-3" id="tab-custodia-btn" data-bs-toggle="pill" data-bs-target="#tab-custodia" type="button" role="tab" aria-controls="tab-custodia" aria-selected="false">
                            <i class="fa-solid fa-location-dot fs-5"></i>
                            <div>
                                <span class="d-block fw-semibold" style="font-size: 0.85rem;">Asignación</span>
                                <span class="text-muted d-none d-lg-inline" style="font-size: 0.7rem;">Custodio y Área</span>
                            </div>
                        </button>
                        <button class="nav-link d-flex align-items-center gap-2 py-2.5 px-3 border-0 text-start rounded-3" id="tab-multimedia-btn" data-bs-toggle="pill" data-bs-target="#tab-multimedia" type="button" role="tab" aria-controls="tab-multimedia" aria-selected="false">
                            <i class="fa-solid fa-image fs-5"></i>
                            <div>
                                <span class="d-block fw-semibold" style="font-size: 0.85rem;">Multimedia</span>
                                <span class="text-muted d-none d-lg-inline" style="font-size: 0.7rem;">Fotos y Ficha</span>
                            </div>
                        </button>
                        
                        <button class="nav-link d-flex align-items-center gap-2 py-2.5 px-3 border-0 text-start rounded-3" id="tab-contabilidad-btn" data-bs-toggle="pill" data-bs-target="#tab-contabilidad" type="button" role="tab" aria-controls="tab-contabilidad" aria-selected="false">
                            <i class="fa-solid fa-calculator fs-5"></i>
                            <div>
                                <span class="d-block fw-semibold" style="font-size: 0.85rem;">Contabilidad</span>
                                <span class="text-muted d-none d-lg-inline" style="font-size: 0.7rem;">Cuentas y Valores</span>
                            </div>
                        </button>
                        <button class="nav-link d-flex align-items-center gap-2 py-2.5 px-3 border-0 text-start rounded-3" id="tab-depreciacion-btn" data-bs-toggle="pill" data-bs-target="#tab-depreciacion" type="button" role="tab" aria-controls="tab-depreciacion" aria-selected="false">
                            <i class="fa-solid fa-chart-line fs-5"></i>
                            <div>
                                <span class="d-block fw-semibold" style="font-size: 0.85rem;">Depreciación</span>
                                <span class="text-muted d-none d-lg-inline" style="font-size: 0.7rem;">Cálculos al mes</span>
                            </div>
                        </button>
                        <button class="nav-link d-flex align-items-center gap-2 py-2.5 px-3 border-0 text-start rounded-3" id="tab-clasificacion-btn" data-bs-toggle="pill" data-bs-target="#tab-clasificacion" type="button" role="tab" aria-controls="tab-clasificacion" aria-selected="false">
                            <i class="fa-solid fa-sitemap fs-5"></i>
                            <div>
                                <span class="d-block fw-semibold" style="font-size: 0.85rem;">Específica</span>
                                <span class="text-muted d-none d-lg-inline" style="font-size: 0.7rem;">SUNASS y Tipos</span>
                            </div>
                        </button>
                        <button class="nav-link d-flex align-items-center gap-2 py-2.5 px-3 border-0 text-start rounded-3" id="tab-ingreso-baja-btn" data-bs-toggle="pill" data-bs-target="#tab-ingreso-baja" type="button" role="tab" aria-controls="tab-ingreso-baja" aria-selected="false">
                            <i class="fa-solid fa-file-signature fs-5"></i>
                            <div>
                                <span class="d-block fw-semibold" style="font-size: 0.85rem;">Ingreso / Baja</span>
                                <span class="text-muted d-none d-lg-inline" style="font-size: 0.7rem;">Documentos y flags</span>
                            </div>
                        </button>
<button class="nav-link d-flex align-items-center gap-2 py-2.5 px-3 border-0 text-start rounded-3" id="tab-observaciones-btn" data-bs-toggle="pill" data-bs-target="#tab-observaciones" type="button" role="tab" aria-controls="tab-observaciones" aria-selected="false">
                            <i class="fa-solid fa-align-left fs-5"></i>
                            <div>
                                <span class="d-block fw-semibold" style="font-size: 0.85rem;">Notas</span>
                                <span class="text-muted d-none d-lg-inline" style="font-size: 0.7rem;">Observaciones</span>
                            </div>
                        </button>
                    </div>
                    
                    <div class="mt-4 p-3 rounded-3 border d-none d-md-block" style="background: rgba(59, 130, 246, 0.04); border-color: rgba(59, 130, 246, 0.15) !important;">
                        <span class="fw-semibold small d-block mb-1" style="color: #1d4ed8;"><i class="fa-solid fa-shield-halved me-1"></i> Formulario Seguro</span>
                        <span class="fs-8" style="color: #475569;">Toda la información es encriptada y registrada en el inventario patrimonial.</span>
                    </div>
                </div>
                
                <!-- Panel de Contenido de Pestañas -->
                <div class="tab-content" id="assetModalTabsContent">
                    <!-- PESTAÑA 1: Clasificación y Código -->
                    <div class="tab-pane fade show active" id="tab-identificacion" role="tabpanel" aria-labelledby="tab-identificacion-btn" tabindex="0">
                        <h6 class="fw-bold text-primary mb-1"><i class="fa-solid fa-tags me-1"></i> Clasificación y Código</h6>
                        <p class="text-muted small mb-4">Registre el código patrimonial único e identifique la clasificación genérica del bien.</p>
                        
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label for="custom_code" class="form-label small fw-semibold text-secondary">Código Patrimonial <span class="text-danger">*</span></label>
                                <div class="input-group">
                                    <span class="input-group-text bg-light border-end-0 text-muted"><i class="fa-solid fa-barcode"></i></span>
                                    <input type="text" class="form-control rounded-3 border-start-0 ps-0" id="custom_code" name="custom_code" placeholder="Ej. PAT-00123" required>
                                </div>
                            </div>
                            
                            <div class="col-md-6 mb-3">
                                <label for="type" class="form-label small fw-semibold text-secondary">Tipo de Activo / Nombre <span class="text-danger">*</span></label>
                                <div class="input-group">
                                    <span class="input-group-text bg-light border-end-0 text-muted"><i class="fa-solid fa-box"></i></span>
                                    <input type="text" class="form-control rounded-3 border-start-0 ps-0" id="type" name="type" placeholder="Ej. Equipo de Cómputo" required>
                                </div>
                            </div>
                            
                            <div class="col-md-12 mb-3">
                                <label for="group_id" class="form-label small fw-semibold text-secondary">Grupo Genérico <span class="text-danger">*</span></label>
                                <select class="form-select rounded-3" id="group_id" required>
                                    <option value="" disabled selected>Seleccione grupo...</option>
                                    <?php foreach ($groups as $group): ?>
                                        <option value="<?= $group['id'] ?>"><?= htmlspecialchars($group['code']) ?> - <?= htmlspecialchars($group['description']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="col-md-12 mb-3">
                                <label for="subgroup_id" class="form-label small fw-semibold text-secondary">Subgrupo de Bien <span class="text-danger">*</span></label>
                                <select class="form-select rounded-3" id="subgroup_id" name="subgroup_id" required disabled>
                                    <option value="" disabled selected>Seleccione grupo primero...</option>
                                </select>
                            </div>
                        </div>
                    </div>

                    <!-- PESTAÑA 2: Características y Fechas -->
                    <div class="tab-pane fade" id="tab-caracteristicas" role="tabpanel" aria-labelledby="tab-caracteristicas-btn" tabindex="0">
                        <h6 class="fw-bold text-primary mb-1"><i class="fa-solid fa-circle-info me-1"></i> Características y Fechas</h6>
                        <p class="text-muted small mb-4">Detalle la información física del bien patrimonial, su estado y las fechas clave.</p>
                        
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label for="brand" class="form-label small fw-semibold text-secondary">Marca</label>
                                <input type="text" class="form-control rounded-3" id="brand" name="brand" placeholder="Ej. Dell, HP, Lenovo">
                            </div>
                            <div class="col-md-6 mb-3">
                                <label for="model" class="form-label small fw-semibold text-secondary">Modelo</label>
                                <input type="text" class="form-control rounded-3" id="model" name="model" placeholder="Ej. Latitude 5420">
                            </div>
                            <div class="col-md-6 mb-3">
                                <label for="serial_number" class="form-label small fw-semibold text-secondary">Número de Serie</label>
                                <input type="text" class="form-control rounded-3" id="serial_number" name="serial_number" placeholder="Ej. S/N 9D8F7G">
                            </div>
                            <div class="col-md-6 mb-3">
                                <label for="asset_status" class="form-label small fw-semibold text-secondary">Estado de Conservación <span class="text-danger">*</span></label>
                                <select class="form-select rounded-3" id="asset_status" name="asset_status" required>
                                    <option value="Bueno">Bueno</option>
                                    <option value="Regular">Regular</option>
                                    <option value="Malo">Malo</option>
                                    <option value="Chatarra">Chatarra</option>
                                </select>
                            </div>
                        </div>
                    </div>

                    <!-- PESTAÑA 3: Asignación, Área y Custodia -->
                    <div class="tab-pane fade" id="tab-custodia" role="tabpanel" aria-labelledby="tab-custodia-btn" tabindex="0">
                        <h6 class="fw-bold text-primary mb-1"><i class="fa-solid fa-location-dot me-1"></i> Asignación y Custodia</h6>
                        <p class="text-muted small mb-4">Especifique a qué persona, área física y fuente de financiamiento pertenece el bien patrimonial.</p>
                        
                        <div class="row">
                            <div class="col-md-12 mb-3">
                                <label class="form-label small fw-semibold text-secondary">Responsable Custodio <span class="text-danger">*</span></label>
                                <div class="input-group">
                                    <input type="hidden" id="responsible_id" name="responsible_id" required>
                                    <input type="text" class="form-control rounded-start-3 bg-light" id="responsible_name_display" placeholder="Haga clic en 'Buscar' para seleccionar al custodio..." readonly style="cursor: pointer;" onclick="$('#btnLookupResponsible').click()">
                                    <button type="button" class="btn btn-primary btn-open-lookup px-3" id="btnLookupResponsible" data-lookup-type="responsible" title="Buscar en catálogo de Responsables">
                                        <i class="fa-solid fa-magnifying-glass me-1"></i> Buscar
                                    </button>
                                </div>
                                <div class="form-text small text-muted"><i class="fa-solid fa-circle-info me-1"></i> Haga clic en <strong>Buscar</strong> para abrir la ventana de selección interactiva por DNI, Nombre o Cargo.</div>
                            </div>
                            
                            <div class="col-md-12 mb-3">
                                <label for="office_id" class="form-label small fw-semibold text-secondary">Unidad Orgánica / Área <span class="text-danger">*</span></label>
                                <select class="form-select rounded-3" id="office_id" name="office_id" required>
                                    <option value="" disabled selected>Seleccione área...</option>
                                    <?php foreach ($offices as $office): ?>
                                        <option value="<?= $office['id'] ?>"><?= htmlspecialchars($office['name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="col-md-12 mb-3">
                                <label for="location_id" class="form-label small fw-semibold text-secondary">Localidad / Sede <span class="text-danger">*</span></label>
                                <select class="form-select rounded-3" id="location_id" name="location_id" required>
                                    <option value="" disabled selected>Seleccione sede...</option>
                                    <?php foreach ($locations as $loc): ?>
                                        <option value="<?= $loc['id'] ?>"><?= htmlspecialchars($loc['name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="col-md-12 mb-3">
                                <label for="funding_source_id" class="form-label small fw-semibold text-secondary">Fuente de Financiamiento <span class="text-danger">*</span></label>
                                <select class="form-select rounded-3" id="funding_source_id" name="funding_source_id" required>
                                    <option value="" disabled selected>Seleccione fuente...</option>
                                    <?php foreach ($fundings as $funding): ?>
                                        <option value="<?= $funding['id'] ?>"><?= htmlspecialchars($funding['code']) ?> - <?= htmlspecialchars($funding['name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                    </div>

                    <!-- PESTAÑA 4: Fotografías y Multimedia -->
                    <div class="tab-pane fade" id="tab-multimedia" role="tabpanel" aria-labelledby="tab-multimedia-btn" tabindex="0">
                        <h6 class="fw-bold text-primary mb-1"><i class="fa-solid fa-image me-1"></i> Ficha y Galería de Imágenes</h6>
                        <p class="text-muted small mb-4">Suba la fotografía del bien patrimonial para la ficha técnica e imágenes adicionales de soporte.</p>
                        
                        <div class="row align-items-center">
                            <div class="col-md-12 mb-4">
                                <div class="p-3 border rounded-3 bg-light d-flex align-items-center justify-content-between">
                                    <div class="flex-grow-1">
                                        <label for="main_photo" class="form-label small fw-semibold text-dark mb-1 d-block">Fotografía Principal (Ficha)</label>
                                        <span class="text-muted fs-7 d-block mb-2">Formatos soportados: JPG, JPEG, PNG, WEBP.</span>
                                        <input type="file" class="form-control rounded-3" id="main_photo" name="main_photo" accept="image/*">
                                    </div>
                                    <div id="current_photo_container" class="ms-3 d-none text-center" style="min-width: 100px;">
                                        <span class="text-secondary small d-block mb-1" style="font-size:0.75rem;">Imagen Actual:</span>
                                        <img id="current_photo_preview" src="" class="rounded-3 shadow-xs img-thumbnail" style="max-height: 80px; max-width: 120px;" alt="Bien">
                                    </div>
                                </div>
                            </div>
                            
                            <div class="col-md-12">
                                <div class="p-3 border rounded-3 bg-light">
                                    <label for="photos" class="form-label small fw-semibold text-dark mb-1 d-block">Fotografías Adicionales (Opcional)</label>
                                    <span class="text-muted fs-7 d-block mb-2">Puede seleccionar múltiples imágenes de soporte simultáneamente.</span>
                                    <input type="file" class="form-control rounded-3" id="photos" name="photos[]" accept="image/*" multiple>
                                </div>
                            </div>
                        </div>
                    </div>

                    
                    <!-- PESTAÑA 6: Contabilidad -->
                    <div class="tab-pane fade" id="tab-contabilidad" role="tabpanel" aria-labelledby="tab-contabilidad-btn" tabindex="0">
                        <h6 class="fw-bold text-primary mb-1"><i class="fa-solid fa-calculator me-1"></i> Contabilidad y Valores</h6>
                        <p class="text-muted small mb-4">Información contable y centros de costo del bien patrimonial.</p>
                        <div class="row">
                            <div class="col-md-4 mb-3">
                                <label class="form-label small fw-semibold text-secondary">Código Anterior</label>
                                <input type="text" class="form-control rounded-3" id="previous_code" name="previous_code">
                            </div>
                            <div class="col-md-4 mb-3">
                                <label class="form-label small fw-semibold text-secondary">Correlativo</label>
                                <input type="text" class="form-control rounded-3" id="correlative" name="correlative">
                            </div>
                            <div class="col-md-4 mb-3">
                                <label class="form-label small fw-semibold text-secondary">Clase Contable</label>
                                <input type="text" class="form-control rounded-3" id="accounting_class" name="accounting_class">
                            </div>
                            
                            <div class="col-md-5 mb-3">
                                <label class="form-label small fw-semibold text-secondary">Cód. Centro Costo</label>
                                <div class="input-group">
                                    <input type="text" class="form-control rounded-start-3 font-monospace" id="cost_center_code" name="cost_center_code" placeholder="Código">
                                    <button type="button" class="btn btn-outline-primary btn-open-lookup" data-lookup-type="cost_center" title="Buscar en catálogo de Centros de Costo">
                                        <i class="fa-solid fa-magnifying-glass"></i>
                                    </button>
                                </div>
                            </div>
                            <div class="col-md-7 mb-3">
                                <label class="form-label small fw-semibold text-secondary">Desc. Centro Costo</label>
                                <input type="text" class="form-control rounded-3 bg-light" id="cost_center_desc" name="cost_center_desc" placeholder="Descripción del centro de costo">
                            </div>
                            
                            <div class="col-md-5 mb-3">
                                <label class="form-label small fw-semibold text-secondary">Cuenta del Activo (33)</label>
                                <div class="input-group">
                                    <input type="text" class="form-control rounded-start-3 font-monospace" id="asset_account" name="asset_account" placeholder="Cuenta 33">
                                    <button type="button" class="btn btn-outline-primary btn-open-lookup" data-lookup-type="asset_account" title="Buscar en catálogo de Cuentas Contables">
                                        <i class="fa-solid fa-magnifying-glass"></i>
                                    </button>
                                </div>
                            </div>
                            <div class="col-md-7 mb-3">
                                <label class="form-label small fw-semibold text-secondary">Desc. Cuenta del Activo</label>
                                <input type="text" class="form-control rounded-3 bg-light" id="asset_account_desc" name="asset_account_desc" placeholder="Descripción de la cuenta contable">
                            </div>

                            <div class="col-md-3 mb-3">
                                <label class="form-label small fw-semibold text-secondary">Costo Histórico</label>
                                <input type="number" step="0.01" class="form-control rounded-3" id="historical_cost" name="historical_cost" value="0.00">
                            </div>
                            <div class="col-md-3 mb-3">
                                <label class="form-label small fw-semibold text-secondary">Mejoras/Ajustes</label>
                                <input type="number" step="0.01" class="form-control rounded-3" id="improvements" name="improvements" value="0.00">
                            </div>
                            <div class="col-md-3 mb-3">
                                <label class="form-label small fw-semibold text-secondary">Valor Libros</label>
                                <input type="number" step="0.01" class="form-control rounded-3" id="book_value" name="book_value" value="0.00">
                            </div>
                            <div class="col-md-3 mb-3">
                                <label class="form-label small fw-semibold text-secondary">Valor Residual</label>
                                <input type="number" step="0.01" class="form-control rounded-3" id="residual_value" name="residual_value" value="0.00">
                            </div>
                        </div>
                    </div>

                    <!-- PESTAÑA 7: Depreciación -->
                    <div class="tab-pane fade" id="tab-depreciacion" role="tabpanel" aria-labelledby="tab-depreciacion-btn" tabindex="0">
                        <h6 class="fw-bold text-primary mb-1"><i class="fa-solid fa-chart-line me-1"></i> Depreciación</h6>
                        <p class="text-muted small mb-4">Parámetros y cuentas contables para depreciación.</p>
                        <div class="row">
                            <div class="col-md-4 mb-3">
                                <label class="form-label small fw-semibold text-secondary">Vida Útil (Años)</label>
                                <input type="number" class="form-control rounded-3" id="useful_life" name="useful_life" min="0" value="0">
                            </div>
                            <div class="col-md-4 mb-3">
                                <label class="form-label small fw-semibold text-secondary">% Dep. Anual</label>
                                <input type="number" step="0.01" class="form-control rounded-3" id="depreciation_percentage" name="depreciation_percentage" value="0.00">
                            </div>
                            <div class="col-md-4 mb-3">
                                <label class="form-label small fw-semibold text-secondary">C.C. Imputación Dep.</label>
                                <div class="input-group">
                                    <input type="text" class="form-control rounded-start-3 font-monospace" id="depreciation_cost_center" name="depreciation_cost_center" placeholder="Centro de Costo">
                                    <button type="button" class="btn btn-outline-primary btn-open-lookup" data-lookup-type="depreciation_cost_center" title="Buscar en catálogo de Centros de Costo">
                                        <i class="fa-solid fa-magnifying-glass"></i>
                                    </button>
                                </div>
                            </div>

                            <div class="col-md-6 mb-3">
                                <label class="form-label small fw-semibold text-secondary">Cuenta Dep. Acum. (39)</label>
                                <input type="text" class="form-control rounded-3" id="depreciation_account_39" name="depreciation_account_39">
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label small fw-semibold text-secondary">Cuenta Gasto Dep. (68)</label>
                                <input type="text" class="form-control rounded-3" id="depreciation_account_68" name="depreciation_account_68">
                            </div>

                            <div class="col-md-4 mb-3">
                                <label class="form-label small fw-semibold text-secondary">Dep. Acumulada Previa</label>
                                <input type="number" step="0.01" class="form-control rounded-3" id="accumulated_depreciation_prior" name="accumulated_depreciation_prior" value="0.00">
                            </div>
                            <div class="col-md-4 mb-3">
                                <label class="form-label small fw-semibold text-secondary">Fecha Última Dep.</label>
                                <input type="date" class="form-control rounded-3" id="last_depreciation_date" name="last_depreciation_date">
                            </div>
                            <div class="col-md-4 mb-3">
                                <label class="form-label small fw-semibold text-secondary">Dep. Ejercicio Actual</label>
                                <input type="number" step="0.01" class="form-control rounded-3" id="current_depreciation" name="current_depreciation" value="0.00">
                            </div>

                            <div class="col-md-4 mb-3">
                                <label class="form-label small fw-semibold text-secondary">Valor Neto</label>
                                <input type="number" step="0.01" class="form-control rounded-3" id="net_value" name="net_value" value="0.00">
                            </div>
                        </div>
                    </div>

                    <!-- PESTAÑA 8: Clasificación Específica -->
                    <div class="tab-pane fade" id="tab-clasificacion" role="tabpanel" aria-labelledby="tab-clasificacion-btn" tabindex="0">
                        <h6 class="fw-bold text-primary mb-1"><i class="fa-solid fa-sitemap me-1"></i> Clasificación Específica e Institucional</h6>
                        <p class="text-muted small mb-4">Información propia de normativas SUNASS y regulatorios.</p>
                        <div class="row">
                            <div class="col-md-4 mb-3">
                                <label class="form-label small fw-semibold text-secondary">Clase SUNASS</label>
                                <div class="input-group">
                                    <input type="text" class="form-control rounded-start-3 font-monospace" id="sunass_class" name="sunass_class" placeholder="Código">
                                    <button type="button" class="btn btn-outline-primary btn-open-lookup" data-lookup-type="sunass_class" title="Buscar en catálogo de Clases SUNASS">
                                        <i class="fa-solid fa-magnifying-glass"></i>
                                    </button>
                                </div>
                            </div>
                            <div class="col-md-8 mb-3">
                                <label class="form-label small fw-semibold text-secondary">Descripción Clase SUNASS</label>
                                <input type="text" class="form-control rounded-3 bg-light" id="sunass_class_desc" name="sunass_class_desc" placeholder="Descripción cargada automáticamente">
                            </div>

                            <div class="col-md-6 mb-3">
                                <label class="form-label small fw-semibold text-secondary">Servicio</label>
                                <input type="text" class="form-control rounded-3" id="service_type" name="service_type">
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label small fw-semibold text-secondary">Modalidad de Origen</label>
                                <input type="text" class="form-control rounded-3" id="origin_modality" name="origin_modality">
                            </div>

                            <div class="col-md-6 mb-3">
                                <label class="form-label small fw-semibold text-secondary">Tipo Regulatorio</label>
                                <input type="text" class="form-control rounded-3" id="regulatory_type" name="regulatory_type">
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label small fw-semibold text-secondary">Cód. Tipo SNT</label>
                                <input type="text" class="form-control rounded-3" id="snt_type_code" name="snt_type_code">
                            </div>
                        </div>
                    </div>

                    <!-- PESTAÑA 9: Ingreso y Baja -->
                    <div class="tab-pane fade" id="tab-ingreso-baja" role="tabpanel" aria-labelledby="tab-ingreso-baja-btn" tabindex="0">
                        <h6 class="fw-bold text-primary mb-1"><i class="fa-solid fa-file-signature me-1"></i> Documentación de Ingreso y Baja</h6>
                        <p class="text-muted small mb-4">Controle los documentos que sustentan la entrada y salida, así como banderas especiales.</p>
                        <div class="row">
                            <div class="col-md-4 mb-3">
                                <label class="form-label small fw-semibold text-secondary">Fecha Ingreso <span class="text-danger">*</span></label>
                                <input type="date" class="form-control rounded-3" id="entry_date" name="entry_date" required>
                            </div>
                            <div class="col-md-4 mb-3">
                                <label class="form-label small fw-semibold text-secondary">Fecha Alta</label>
                                <input type="date" class="form-control rounded-3" id="acquisition_date" name="acquisition_date">
                            </div>
                            <div class="col-md-4 mb-3">
                                <label class="form-label small fw-semibold text-secondary">Fecha Entrega</label>
                                <input type="date" class="form-control rounded-3" id="delivery_date" name="delivery_date">
                            </div>

                            <div class="col-md-4 mb-3">
                                <label class="form-label small fw-semibold text-secondary">Tipo Ingreso</label>
                                <input type="text" class="form-control rounded-3" id="entry_type" name="entry_type">
                            </div>
                            <div class="col-md-4 mb-3">
                                <label class="form-label small fw-semibold text-secondary">Doc. Ingreso</label>
                                <input type="text" class="form-control rounded-3" id="entry_document" name="entry_document">
                            </div>
                            <div class="col-md-4 mb-3">
                                <label class="form-label small fw-semibold text-secondary">N° Doc. Ingreso</label>
                                <input type="text" class="form-control rounded-3" id="entry_document_number" name="entry_document_number">
                            </div>

                            <div class="col-12 mt-2 mb-3 border-top pt-3">
                                <h6 class="small fw-bold text-dark">Información de Baja</h6>
                            </div>
                            
                            <div class="col-md-4 mb-3">
                                <label class="form-label small fw-semibold text-secondary">Fecha Baja</label>
                                <input type="date" class="form-control rounded-3" id="discharge_date" name="discharge_date">
                            </div>
                            <div class="col-md-8 mb-3">
                                <label class="form-label small fw-semibold text-secondary">Motivo / Causal de Baja</label>
                                <div class="input-group">
                                    <select class="form-select rounded-start-3" id="discharge_reason" name="discharge_reason">
                                        <option value="">(Sin causal / Activo no dado de baja)</option>
                                        <?php if (!empty($dischargeReasons)): ?>
                                            <?php foreach ($dischargeReasons as $dr): ?>
                                                <option value="<?= htmlspecialchars($dr['code']) ?>"><?= htmlspecialchars($dr['code']) ?> - <?= htmlspecialchars($dr['name']) ?></option>
                                            <?php endforeach; ?>
                                        <?php else: ?>
                                            <option value="OB">OB - OBSOLESCENCIA</option>
                                            <option value="PE">PE - PERDIDA</option>
                                            <option value="RD">RD - RESOLUCION DE DIRECTORIO</option>
                                            <option value="RE">RE - RESPONSABILIDAD</option>
                                            <option value="RO">RO - ROBO</option>
                                            <option value="SI">SI - SINIESTRO</option>
                                        <?php endif; ?>
                                    </select>
                                    <button type="button" class="btn btn-outline-danger btn-open-lookup" data-lookup-type="discharge_reason" title="Buscar en catálogo de Causales de Baja">
                                        <i class="fa-solid fa-magnifying-glass"></i>
                                    </button>
                                </div>
                            </div>
                            <div class="col-md-4 mb-3">
                                <label class="form-label small fw-semibold text-secondary">Doc. Baja</label>
                                <input type="text" class="form-control rounded-3" id="discharge_document" name="discharge_document">
                            </div>
                            <div class="col-md-8 mb-3">
                                <label class="form-label small fw-semibold text-secondary">Obs. Baja</label>
                                <input type="text" class="form-control rounded-3" id="discharge_observations" name="discharge_observations">
                            </div>

                            <div class="col-12 mt-2 border-top pt-3">
                                <div class="form-check form-check-inline">
                                    <input type="hidden" name="is_insured" value="0"><!-- Fase 3: desmarcado se envía 0; si falta, el servidor conserva el valor -->
                                    <input class="form-check-input" type="checkbox" id="is_insured" name="is_insured" value="1">
                                    <label class="form-check-label small" for="is_insured">Asegurado (SGR_ACT)</label>
                                </div>
                                <div class="form-check form-check-inline">
                                    <input type="hidden" name="is_revalued" value="0"><!-- Fase 3: desmarcado se envía 0; si falta, el servidor conserva el valor -->
                                    <input class="form-check-input" type="checkbox" id="is_revalued" name="is_revalued" value="1">
                                    <label class="form-check-label small" for="is_revalued">Revaluado</label>
                                </div>
                                <div class="form-check form-check-inline">
                                    <input type="hidden" name="is_in_progress" value="0"><!-- Fase 3: desmarcado se envía 0; si falta, el servidor conserva el valor -->
                                    <input class="form-check-input" type="checkbox" id="is_in_progress" name="is_in_progress" value="1">
                                    <label class="form-check-label small" for="is_in_progress">Activo en curso</label>
                                </div>
                                <div class="form-check form-check-inline">
                                    <input type="hidden" name="is_excluded_abc" value="0"><!-- Fase 3: desmarcado se envía 0; si falta, el servidor conserva el valor -->
                                    <input class="form-check-input" type="checkbox" id="is_excluded_abc" name="is_excluded_abc" value="1">
                                    <label class="form-check-label small" for="is_excluded_abc">Excluido ABC</label>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- PESTAÑA 5: Notas y Observaciones -->
                    <div class="tab-pane fade" id="tab-observaciones" role="tabpanel" aria-labelledby="tab-observaciones-btn" tabindex="0">
                        <h6 class="fw-bold text-primary mb-1"><i class="fa-solid fa-align-left me-1"></i> Características y Observaciones</h6>
                        <p class="text-muted small mb-4">Agregue notas detalladas de apariencia física u observaciones generales sobre el bien patrimonial.</p>
                        
                        <div class="row">
                            <div class="col-md-12 mb-3">
                                <label for="characteristics" class="form-label small fw-semibold text-secondary">Características Particulares</label>
                                <textarea class="form-control rounded-3" id="characteristics" name="characteristics" rows="4" placeholder="Ej. Color negro, carcasa metálica, pantalla de 14 pulgadas..."></textarea>
                            </div>
                            <div class="col-md-12 mb-3">
                                <label for="observations" class="form-label small fw-semibold text-secondary">Observaciones Generales</label>
                                <textarea class="form-control rounded-3" id="observations" name="observations" rows="4" placeholder="Ej. Entregado con cargador y maletín..."></textarea>
                            </div>
                        </div>
                        <!-- Fase 5: datos del movimiento (sólo se registran si la edición cambia custodio, oficina o local) -->
                        <div class="row" id="movementFieldsRow">
                            <div class="col-md-8 mb-3">
                                <label for="movement_reason" class="form-label small fw-semibold text-secondary">Motivo del cambio de custodio / ubicación (opcional)</label>
                                <input type="text" class="form-control rounded-3" id="movement_reason" name="movement_reason" maxlength="255" placeholder="Ej. Rotación de personal, traslado de oficina...">
                            </div>
                            <div class="col-md-4 mb-3">
                                <label for="movement_document" class="form-label small fw-semibold text-secondary">Documento de sustento (opcional)</label>
                                <input type="text" class="form-control rounded-3" id="movement_document" name="movement_document" maxlength="150" placeholder="Ej. Memorándum N° 012-2026">
                            </div>
                        </div>
                        <input type="hidden" id="expected_updated_at" name="expected_updated_at" value="">
                    </div>
                </div>
            </div>
            
            <div class="modal-footer border-top bg-light py-3 px-4 rounded-bottom-4 justify-content-between w-100">
                <button type="button" class="btn btn-outline-secondary rounded-3" data-bs-dismiss="modal">Cancelar</button>
                <div class="d-flex gap-2">
                    <button type="button" id="btnPrevTab" class="btn btn-outline-primary rounded-3 d-none">
                        <i class="fa-solid fa-arrow-left me-2"></i> Anterior
                    </button>
                    <button type="button" id="btnNextTab" class="btn btn-primary rounded-3">
                        Siguiente <i class="fa-solid fa-arrow-right ms-2"></i>
                    </button>
                    <button type="submit" class="btn btn-success rounded-3 px-4" id="btnSaveAsset">
                        <i class="fa-solid fa-floppy-disk me-2"></i> Guardar Bien
                    </button>
                </div>
            </div>
        </form>
    </div>
</div><!-- /assetModal -->

<!-- ==========================================================================
   MODAL PARA VER DETALLE Y QR (AJAX) - DISEÑO EJECUTIVO REORGANIZADO
   ========================================================================== -->
<div class="modal fade" id="detailAssetModal" tabindex="-1" aria-labelledby="detailAssetModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
            <!-- Encabezado del Modal -->
            <div class="modal-header border-bottom py-3 px-4 bg-light bg-opacity-75">
                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <div class="d-flex align-items-center gap-2">
                        <div class="bg-primary text-white rounded-3 p-2 d-flex align-items-center justify-content-center shadow-xs" style="width: 38px; height: 38px;">
                            <i class="fa-solid fa-file-invoice fs-6"></i>
                        </div>
                        <div>
                            <h6 class="modal-title fw-bold text-dark m-0 fs-6">Expediente y Ficha Técnica del Bien</h6>
                            <span class="text-muted fs-8">EPS RIOJA S.A. &bull; Sistema de Control Patrimonial</span>
                        </div>
                    </div>
                    <span id="detail_header_code" class="badge bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25 font-monospace fs-7 px-3 py-1.5 rounded-pill ms-2">-</span>
                    <span id="detail_header_status" class="badge rounded-pill fs-8 px-2.5 py-1.5">-</span>
                    <span id="detail_header_discharge" class="badge bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25 rounded-pill fs-8 px-2.5 py-1.5 d-none">
                        <i class="fa-solid fa-ban me-1"></i> DADO DE BAJA
                    </span>
                </div>
                <button type="button" class="btn-close shadow-none" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <!-- Cuerpo del Modal -->
            <div class="modal-body p-4 bg-light bg-opacity-25">
                <div class="row g-4">
                    <!-- COLUMNA IZQUIERDA: Panel de Identidad, Foto, QR y Custodio -->
                    <div class="col-lg-4 col-md-5">
                        <!-- Fotografía Principal con badge de estado -->
                        <div class="card border rounded-4 shadow-xs overflow-hidden mb-3 bg-white">
                            <div class="position-relative bg-light text-center p-2 d-flex align-items-center justify-content-center" style="min-height: 200px; max-height: 230px;">
                                <img id="detail_photo_preview" src="" class="img-fluid rounded-3" style="max-height: 215px; width: 100%; object-fit: contain;" alt="Foto Bien">
                                <div id="detail_photo_placeholder" class="text-muted py-4 d-none">
                                    <i class="fa-solid fa-camera fa-3x opacity-30 mb-2 d-block"></i>
                                    <span class="fs-8 fw-semibold text-secondary">Sin fotografía registrada</span>
                                </div>
                            </div>
                            <!-- Denominación e Identificadores -->
                            <div class="card-body p-3 border-top">
                                <span class="text-secondary small fw-semibold text-uppercase tracking-wider fs-8 d-block mb-1">Denominación del Activo</span>
                                <h6 id="detail_hero_title" class="fw-bold text-dark mb-2 lh-base fs-6">-</h6>
                                
                                <div class="d-flex align-items-center justify-content-between p-2 bg-light rounded-3 mb-2 border">
                                    <div class="d-flex align-items-center gap-2">
                                        <div class="border rounded-2 p-1 bg-white shadow-xs" style="width: 44px; height: 44px;">
                                            <img id="detail_qr_preview" src="" class="img-fluid" style="width: 100%; height: 100%; object-fit: contain;" alt="QR">
                                        </div>
                                        <div>
                                            <span class="text-muted d-block fs-8 fw-semibold">CÓDIGO ÚNICO</span>
                                            <span class="font-monospace text-primary fw-bold fs-7" id="detail_custom_code_sub">-</span>
                                        </div>
                                    </div>
                                    <span id="detail_status_badge" class="badge py-1 px-2.5 rounded-pill fs-8">-</span>
                                </div>

                                <!-- Ficha de Custodia Inmediata -->
                                <div class="border rounded-3 p-2.5 bg-white shadow-xs">
                                    <span class="text-secondary d-block fs-8 fw-bold text-uppercase mb-1.5">
                                        <i class="fa-solid fa-user-shield text-success me-1"></i> Custodio Actual
                                    </span>
                                    <div class="d-flex align-items-center gap-2 mb-1">
                                        <div class="rounded-circle bg-success bg-opacity-10 text-success p-2 d-flex align-items-center justify-content-center" style="width: 32px; height: 32px; font-size: 13px;">
                                            <i class="fa-solid fa-user"></i>
                                        </div>
                                        <div class="overflow-hidden">
                                            <strong id="detail_hero_responsible" class="d-block text-truncate fs-7 text-dark">-</strong>
                                            <span id="detail_resp_position" class="text-muted fs-8 d-block text-truncate">-</span>
                                        </div>
                                    </div>
                                    <div class="pt-1.5 border-top border-dashed fs-8 text-secondary">
                                        <div class="d-flex align-items-center mb-0.5">
                                            <i class="fa-solid fa-building text-secondary me-1.5" style="width: 14px;"></i>
                                            <span id="detail_hero_office" class="text-truncate">-</span>
                                        </div>
                                        <div class="d-flex align-items-center">
                                            <i class="fa-solid fa-location-dot text-danger me-1.5" style="width: 14px;"></i>
                                            <span id="detail_hero_location" class="text-truncate">-</span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Mini KPIs Financieros -->
                        <div class="row g-2 mb-3">
                            <div class="col-6">
                                <div class="card border rounded-3 p-2 bg-white text-center shadow-xs">
                                    <span class="text-muted d-block fw-semibold fs-8">VALOR NETO</span>
                                    <strong class="text-success fs-6 font-monospace" id="detail_kpi_net_value">S/. 0.00</strong>
                                </div>
                            </div>
                            <div class="col-6">
                                <div class="card border rounded-3 p-2 bg-white text-center shadow-xs">
                                    <span class="text-muted d-block fw-semibold fs-8">COSTO HISTÓRICO</span>
                                    <strong class="text-primary fs-6 font-monospace" id="detail_kpi_historical_cost">S/. 0.00</strong>
                                </div>
                            </div>
                        </div>

                        <!-- Banderas de Condiciones Especiales -->
                        <div class="card border rounded-3 p-2.5 bg-white shadow-xs">
                            <span class="text-secondary d-block fs-8 fw-bold text-uppercase mb-1.5">Banderas de Control</span>
                            <div class="d-flex flex-wrap gap-1.5">
                                <span id="detail_flag_insured" class="badge rounded-pill py-1 px-2 fs-8 border">Asegurado</span>
                                <span id="detail_flag_revalued" class="badge rounded-pill py-1 px-2 fs-8 border">Revaluado</span>
                                <span id="detail_flag_in_progress" class="badge rounded-pill py-1 px-2 fs-8 border">Activo en Curso</span>
                                <span id="detail_flag_excluded_abc" class="badge rounded-pill py-1 px-2 fs-8 border">Excluido ABC</span>
                            </div>
                        </div>

                        <!-- Elementos de enlace ocultos para compatibilidad JS -->
                        <span id="detail_hero_group" class="d-none"></span>
                        <span id="detail_hero_subgroup" class="d-none"></span>
                        <span id="detail_hero_brand_model" class="d-none"></span>
                        <span id="detail_hero_serial" class="d-none"></span>
                        <span id="detail_kpi_depreciation" class="d-none"></span>
                        <span id="detail_kpi_useful_life" class="d-none"></span>
                    </div>

                    <!-- COLUMNA DERECHA: Pestañas de Contenido Consolidado -->
                    <div class="col-lg-8 col-md-7">
                        <!-- Navegación de 3 Pestañas Consolidadas -->
                        <ul class="nav nav-pills custom-detail-tabs border-bottom pb-2 mb-3 gap-2" id="detailAssetTabs" role="tablist">
                            <li class="nav-item flex-fill" role="presentation">
                                <button class="nav-link active rounded-3 py-2.5 px-3 fs-7 fw-semibold text-center w-100" id="tab-det-tecnico-btn" data-bs-toggle="pill" data-bs-target="#tab-det-tecnico" type="button" role="tab" aria-selected="true">
                                    <i class="fa-solid fa-cube me-1.5 text-primary"></i> Datos Técnicos
                                </button>
                            </li>
                            <li class="nav-item flex-fill" role="presentation">
                                <button class="nav-link rounded-3 py-2.5 px-3 fs-7 fw-semibold text-center w-100" id="tab-det-contabilidad-btn" data-bs-toggle="pill" data-bs-target="#tab-det-contabilidad" type="button" role="tab" aria-selected="false">
                                    <i class="fa-solid fa-calculator me-1.5 text-success"></i> Contabilidad y Depreciación
                                </button>
                            </li>
                            <li class="nav-item flex-fill" role="presentation">
                                <button class="nav-link rounded-3 py-2.5 px-3 fs-7 fw-semibold text-center w-100" id="tab-det-custodia-btn" data-bs-toggle="pill" data-bs-target="#tab-det-custodia" type="button" role="tab" aria-selected="false">
                                    <i class="fa-solid fa-sitemap me-1.5 text-info"></i> Ubicación, SUNASS y Bajas
                                </button>
                            </li>
                        </ul>

                        <!-- CONTENIDO DE LAS PESTAÑAS -->
                        <div class="tab-content" id="detailAssetTabsContent">
                            <!-- ==============================================
                               PESTAÑA 1: DATOS TÉCNICOS, CATÁLOGO Y FOTOGRAFÍAS
                               ============================================== -->
                            <div class="tab-pane fade show active" id="tab-det-tecnico" role="tabpanel" tabindex="0">
                                <!-- Clasificación de Catálogo -->
                                <div class="card border rounded-3 p-3 bg-white mb-3 shadow-xs">
                                    <h6 class="fw-bold text-primary mb-3 fs-7 border-bottom pb-2">
                                        <i class="fa-solid fa-tags me-1.5"></i> Identificación y Clasificación Institucional
                                    </h6>
                                    <div class="row g-3">
                                        <div class="col-sm-4">
                                            <span class="text-secondary d-block fs-8 fw-semibold">Código Patrimonial:</span>
                                            <strong id="detail_custom_code" class="text-primary font-monospace fs-6">-</strong>
                                        </div>
                                        <div class="col-sm-4">
                                            <span class="text-secondary d-block fs-8 fw-semibold">Código Anterior:</span>
                                            <span id="detail_previous_code" class="font-monospace text-dark fw-bold">-</span>
                                        </div>
                                        <div class="col-sm-4">
                                            <span class="text-secondary d-block fs-8 fw-semibold">N° Correlativo:</span>
                                            <span id="detail_correlative" class="font-monospace text-dark">-</span>
                                        </div>
                                        <div class="col-sm-6">
                                            <span class="text-secondary d-block fs-8 fw-semibold">Grupo Genérico:</span>
                                            <span id="detail_group" class="fw-semibold text-dark fs-7">-</span>
                                        </div>
                                        <div class="col-sm-6">
                                            <span class="text-secondary d-block fs-8 fw-semibold">Subgrupo Específico:</span>
                                            <span id="detail_subgroup" class="fw-semibold text-dark fs-7">-</span>
                                        </div>
                                    </div>
                                </div>

                                <!-- Especificaciones Físicas -->
                                <div class="card border rounded-3 p-3 bg-white mb-3 shadow-xs">
                                    <h6 class="fw-bold text-primary mb-3 fs-7 border-bottom pb-2">
                                        <i class="fa-solid fa-sliders me-1.5"></i> Especificaciones Físicas del Activo
                                    </h6>
                                    <div class="row g-3">
                                        <div class="col-sm-4">
                                            <span class="text-secondary d-block fs-8 fw-semibold">Marca:</span>
                                            <span id="detail_brand" class="fw-semibold text-dark fs-7">-</span>
                                        </div>
                                        <div class="col-sm-4">
                                            <span class="text-secondary d-block fs-8 fw-semibold">Modelo:</span>
                                            <span id="detail_model" class="fw-semibold text-dark fs-7">-</span>
                                        </div>
                                        <div class="col-sm-4">
                                            <span class="text-secondary d-block fs-8 fw-semibold">Número de Serie:</span>
                                            <span id="detail_serial_number" class="font-monospace text-dark fw-bold fs-7">-</span>
                                        </div>
                                        <div class="col-12">
                                            <span class="text-secondary d-block fs-8 fw-semibold mb-1">Características Particulares:</span>
                                            <div id="detail_characteristics" class="small bg-light p-2.5 rounded-3 mb-0 text-dark border">-</div>
                                        </div>
                                        <div class="col-12">
                                            <span class="text-secondary d-block fs-8 fw-semibold mb-1">Observaciones Generales:</span>
                                            <div id="detail_observations" class="small bg-light p-2.5 rounded-3 mb-0 text-dark border">-</div>
                                        </div>
                                    </div>
                                </div>

                                <!-- Galería de Fotografías de Soporte -->
                                <div class="card border rounded-3 p-3 bg-white shadow-xs">
                                    <h6 class="fw-bold text-primary mb-2 fs-7 border-bottom pb-2">
                                        <i class="fa-solid fa-images me-1.5"></i> Fotografías Adicionales de Soporte
                                    </h6>
                                    <div id="detail_additional_photos_grid" class="row g-2 pt-1">
                                        <!-- Poblado dinámicamente -->
                                    </div>
                                    <div id="detail_no_additional_photos" class="text-muted text-center py-3 fs-8 d-none">
                                        <i class="fa-solid fa-image opacity-40 me-1"></i> No se registraron fotografías adicionales para este bien.
                                    </div>
                                    <!-- Elementos fotográficos ocultos para compatibilidad -->
                                    <img id="detail_main_photo_large" src="" class="d-none" alt="">
                                    <div id="detail_main_photo_large_placeholder" class="d-none"></div>
                                </div>
                            </div>

                            <!-- ==============================================
                               PESTAÑA 2: CONTABILIDAD, VALORES Y DEPRECIACIÓN
                               ============================================== -->
                            <div class="tab-pane fade" id="tab-det-contabilidad" role="tabpanel" tabindex="0">
                                <!-- Tabla de Valores Financieros -->
                                <div class="card border rounded-3 p-3 bg-white mb-3 shadow-xs">
                                    <h6 class="fw-bold text-primary mb-3 fs-7 border-bottom pb-2">
                                        <i class="fa-solid fa-coins me-1.5"></i> Cuadro de Valores Financieros (S/.)
                                    </h6>
                                    <div class="table-responsive">
                                        <table class="table table-bordered align-middle text-center mb-0">
                                            <thead class="table-light">
                                                <tr class="fs-8 text-secondary">
                                                    <th>COSTO HISTÓRICO</th>
                                                    <th>MEJORAS / ADICIONES</th>
                                                    <th>VALOR EN LIBROS</th>
                                                    <th>VALOR RESIDUAL</th>
                                                    <th class="table-primary text-primary">VALOR NETO</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <tr class="font-monospace fs-7 fw-bold">
                                                    <td id="detail_val_historical">S/. 0.00</td>
                                                    <td id="detail_val_improvements">S/. 0.00</td>
                                                    <td id="detail_val_book">S/. 0.00</td>
                                                    <td id="detail_val_residual">S/. 0.00</td>
                                                    <td id="detail_val_net" class="text-success fs-6 bg-success bg-opacity-10">S/. 0.00</td>
                                                </tr>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>

                                <!-- Imputación Contable -->
                                <div class="card border rounded-3 p-3 bg-white mb-3 shadow-xs">
                                    <h6 class="fw-bold text-primary mb-3 fs-7 border-bottom pb-2">
                                        <i class="fa-solid fa-book-bookmark me-1.5"></i> Imputación Contable y Centro de Costo
                                    </h6>
                                    <div class="row g-3">
                                        <div class="col-sm-6">
                                            <span class="text-secondary d-block fs-8 fw-semibold">Centro de Costo:</span>
                                            <span id="detail_cost_center" class="fw-semibold text-dark fs-7">-</span>
                                        </div>
                                        <div class="col-sm-6">
                                            <span class="text-secondary d-block fs-8 fw-semibold">Cuenta del Activo (Cta 33):</span>
                                            <span id="detail_asset_account" class="fw-semibold text-dark fs-7">-</span>
                                        </div>
                                        <div class="col-12">
                                            <span class="text-secondary d-block fs-8 fw-semibold">Clase Contable:</span>
                                            <span id="detail_accounting_class" class="text-dark fs-7">-</span>
                                        </div>
                                    </div>
                                </div>

                                <!-- Parámetros de Depreciación -->
                                <div class="card border rounded-3 p-3 bg-white shadow-xs">
                                    <h6 class="fw-bold text-primary mb-3 fs-7 border-bottom pb-2">
                                        <i class="fa-solid fa-chart-line me-1.5"></i> Parámetros y Cuentas de Depreciación
                                    </h6>
                                    <div class="row g-3">
                                        <div class="col-sm-4">
                                            <span class="text-secondary d-block fs-8 fw-semibold">Vida Útil Estimada:</span>
                                            <strong id="detail_dep_useful_life" class="fs-6 text-dark">-</strong>
                                        </div>
                                        <div class="col-sm-4">
                                            <span class="text-secondary d-block fs-8 fw-semibold">% Depreciación Anual:</span>
                                            <strong id="detail_dep_percentage" class="fs-6 text-primary font-monospace">-</strong>
                                        </div>
                                        <div class="col-sm-4">
                                            <span class="text-secondary d-block fs-8 fw-semibold">C.C. Depreciación:</span>
                                            <span id="detail_dep_cost_center" class="text-dark fs-7">-</span>
                                        </div>
                                        <div class="col-sm-6">
                                            <span class="text-secondary d-block fs-8 fw-semibold">Cta. Deprec. Acumulada (39):</span>
                                            <span id="detail_dep_account_39" class="font-monospace text-dark fw-bold">-</span>
                                        </div>
                                        <div class="col-sm-6">
                                            <span class="text-secondary d-block fs-8 fw-semibold">Cta. Gasto Depreciación (68):</span>
                                            <span id="detail_dep_account_68" class="font-monospace text-dark fw-bold">-</span>
                                        </div>
                                        <div class="col-sm-4">
                                            <span class="text-secondary d-block fs-8 fw-semibold">Dep. Acumulada Previa:</span>
                                            <strong id="detail_dep_accumulated_prior" class="text-danger font-monospace fs-7">S/. 0.00</strong>
                                        </div>
                                        <div class="col-sm-4">
                                            <span class="text-secondary d-block fs-8 fw-semibold">Dep. Ejercicio Actual:</span>
                                            <strong id="detail_dep_current" class="text-danger font-monospace fs-7">S/. 0.00</strong>
                                        </div>
                                        <div class="col-sm-4">
                                            <span class="text-secondary d-block fs-8 fw-semibold">Fecha Última Deprec.:</span>
                                            <span id="detail_dep_last_date" class="text-dark fw-semibold fs-7">-</span>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- ==============================================
                               PESTAÑA 3: CUSTODIA, UBICACIÓN, SUNASS, INGRESO Y BAJA
                               ============================================== -->
                            <div class="tab-pane fade" id="tab-det-custodia" role="tabpanel" tabindex="0">
                                <!-- Custodia y Ubicación Física -->
                                <div class="card border rounded-3 p-3 bg-white mb-3 shadow-xs">
                                    <h6 class="fw-bold text-primary mb-3 fs-7 border-bottom pb-2">
                                        <i class="fa-solid fa-building me-1.5"></i> Ubicación Física y Dependencia
                                    </h6>
                                    <div class="row g-3">
                                        <div class="col-sm-6">
                                            <span class="text-secondary d-block fs-8 fw-semibold">Custodio Asignado:</span>
                                            <strong id="detail_responsible" class="fs-7 text-dark">-</strong>
                                        </div>
                                        <div class="col-sm-6">
                                            <span class="text-secondary d-block fs-8 fw-semibold">DNI del Custodio:</span>
                                            <span id="detail_resp_dni" class="font-monospace text-dark fw-bold">-</span>
                                        </div>
                                        <div class="col-sm-6">
                                            <span class="text-secondary d-block fs-8 fw-semibold">Correo Electrónico:</span>
                                            <span id="detail_resp_email" class="text-dark fs-8">-</span>
                                        </div>
                                        <div class="col-sm-6">
                                            <span class="text-secondary d-block fs-8 fw-semibold">Teléfono / Anexo:</span>
                                            <span id="detail_resp_phone" class="text-dark fs-8">-</span>
                                        </div>
                                        <div class="col-sm-6">
                                            <span class="text-secondary d-block fs-8 fw-semibold">Unidad Orgánica / Oficina:</span>
                                            <span id="detail_office" class="fw-semibold text-dark fs-7">-</span>
                                        </div>
                                        <div class="col-sm-6">
                                            <span class="text-secondary d-block fs-8 fw-semibold">Sede / Localidad:</span>
                                            <span id="detail_location" class="fw-semibold text-dark fs-7">-</span>
                                        </div>
                                        <div class="col-sm-6">
                                            <span class="text-secondary d-block fs-8 fw-semibold">Dirección de la Sede:</span>
                                            <span id="detail_location_address" class="text-dark fs-8">-</span>
                                        </div>
                                        <div class="col-sm-6">
                                            <span class="text-secondary d-block fs-8 fw-semibold">Fuente de Financiamiento:</span>
                                            <span id="detail_funding" class="fw-semibold text-dark fs-7">-</span>
                                        </div>
                                    </div>
                                </div>

                                <!-- SUNASS y Normativa Regulatoria -->
                                <div class="card border rounded-3 p-3 bg-white mb-3 shadow-xs">
                                    <h6 class="fw-bold text-primary mb-3 fs-7 border-bottom pb-2">
                                        <i class="fa-solid fa-sitemap me-1.5"></i> Clasificación y Normativas SUNASS
                                    </h6>
                                    <div class="row g-3">
                                        <div class="col-12">
                                            <span class="text-secondary d-block fs-8 fw-semibold">Clase SUNASS:</span>
                                            <span id="detail_sunass_class" class="fw-semibold text-dark fs-7">-</span>
                                        </div>
                                        <div class="col-sm-6">
                                            <span class="text-secondary d-block fs-8 fw-semibold">Tipo de Servicio:</span>
                                            <span id="detail_service_type" class="text-dark fs-7">-</span>
                                        </div>
                                        <div class="col-sm-6">
                                            <span class="text-secondary d-block fs-8 fw-semibold">Modalidad de Origen:</span>
                                            <span id="detail_origin_modality" class="text-dark fs-7">-</span>
                                        </div>
                                        <div class="col-sm-6">
                                            <span class="text-secondary d-block fs-8 fw-semibold">Tipo Regulatorio:</span>
                                            <span id="detail_regulatory_type" class="text-dark fs-7">-</span>
                                        </div>
                                        <div class="col-sm-6">
                                            <span class="text-secondary d-block fs-8 fw-semibold">Código Tipo SNT:</span>
                                            <span id="detail_snt_type_code" class="text-dark fs-7">-</span>
                                        </div>
                                    </div>
                                </div>

                                <!-- Datos de Ingreso y Situación de Baja -->
                                <div class="card border rounded-3 p-3 bg-white shadow-xs">
                                    <h6 class="fw-bold text-primary mb-3 fs-7 border-bottom pb-2">
                                        <i class="fa-solid fa-file-import me-1.5"></i> Movimiento de Ingreso Institucional
                                    </h6>
                                    <div class="row g-3 mb-3">
                                        <div class="col-sm-4">
                                            <span class="text-secondary d-block fs-8 fw-semibold">Fecha de Ingreso:</span>
                                            <strong id="detail_entry_date" class="text-dark fs-7">-</strong>
                                        </div>
                                        <div class="col-sm-4">
                                            <span class="text-secondary d-block fs-8 fw-semibold">Fecha de Alta/Adquisición:</span>
                                            <span id="detail_acquisition_date" class="text-dark fs-7">-</span>
                                        </div>
                                        <div class="col-sm-4">
                                            <span class="text-secondary d-block fs-8 fw-semibold">Fecha de Entrega:</span>
                                            <span id="detail_delivery_date" class="text-dark fs-7">-</span>
                                        </div>
                                        <div class="col-sm-4">
                                            <span class="text-secondary d-block fs-8 fw-semibold">Tipo de Ingreso:</span>
                                            <span id="detail_entry_type" class="text-dark fs-7">-</span>
                                        </div>
                                        <div class="col-sm-4">
                                            <span class="text-secondary d-block fs-8 fw-semibold">Documento de Ingreso:</span>
                                            <span id="detail_entry_document" class="text-dark fs-7">-</span>
                                        </div>
                                        <div class="col-sm-4">
                                            <span class="text-secondary d-block fs-8 fw-semibold">N° Doc. Ingreso:</span>
                                            <span id="detail_entry_document_number" class="font-monospace text-dark fw-bold fs-7">-</span>
                                        </div>
                                    </div>

                                    <!-- Bloque Condicional de Baja -->
                                    <div id="detail_discharge_container" class="card border-danger border-opacity-50 rounded-3 p-3 bg-danger bg-opacity-10 d-none">
                                        <h6 class="fw-bold text-danger mb-2 fs-7">
                                            <i class="fa-solid fa-ban me-1.5"></i> Información de Baja Patrimonial (Activo Retirado)
                                        </h6>
                                        <div class="row g-2">
                                            <div class="col-sm-4">
                                                <span class="text-danger text-opacity-75 d-block fs-8 fw-semibold">Fecha de Baja:</span>
                                                <strong id="detail_discharge_date" class="text-danger fs-6">-</strong>
                                            </div>
                                            <div class="col-sm-8">
                                                <span class="text-danger text-opacity-75 d-block fs-8 fw-semibold">Causal / Motivo Legal:</span>
                                                <span id="detail_discharge_reason" class="text-dark fw-bold">-</span>
                                            </div>
                                            <div class="col-sm-4">
                                                <span class="text-danger text-opacity-75 d-block fs-8 fw-semibold">Documento de Baja:</span>
                                                <span id="detail_discharge_document" class="text-dark">-</span>
                                            </div>
                                            <div class="col-sm-8">
                                                <span class="text-danger text-opacity-75 d-block fs-8 fw-semibold">Observaciones:</span>
                                                <span id="detail_discharge_observations" class="text-dark">-</span>
                                            </div>
                                        </div>
                                    </div>

                                    <div id="detail_active_container" class="alert alert-success border-success border-opacity-25 rounded-3 py-2 px-3 m-0 d-flex align-items-center gap-2">
                                        <i class="fa-solid fa-circle-check text-success fs-5"></i>
                                        <div>
                                            <strong class="text-success fs-8 d-block">ACTIVO OPERATIVO VIGENTE</strong>
                                            <span class="text-muted fs-8">El bien no registra resoluciones de baja y está activo en el patrimonio institucional.</span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <!-- Fase 5: historial de movimientos patrimoniales (sólo lectura) -->
                <div class="card border rounded-3 p-3 bg-white shadow-xs mt-3" id="movementHistoryCard">
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 border-bottom pb-2 mb-2">
                        <h6 class="fw-bold text-primary mb-0 fs-7"><i class="fa-solid fa-clock-rotate-left me-1.5"></i> Historial de Movimientos</h6>
                        <div class="d-flex flex-wrap gap-1">
                            <select class="form-select form-select-sm" id="mvFilterType" style="width:auto">
                                <option value="">Todos los tipos</option>
                                <option>Alta</option><option>Baja</option><option>Cambio Responsable</option><option>Cambio Ubicacion</option>
                                <option>Transferencia</option><option>Reasignacion</option>
                            </select>
                            <select class="form-select form-select-sm" id="mvFilterSource" style="width:auto">
                                <option value="">Todo origen</option><option value="ADMINISTRATIVO">Administrativo</option><option value="INVENTARIO">Inventario</option>
                            </select>
                            <input type="date" class="form-control form-control-sm" id="mvFilterFrom" style="width:auto" title="Desde">
                            <input type="date" class="form-control form-control-sm" id="mvFilterTo" style="width:auto" title="Hasta">
                        </div>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-1 fs-8">
                            <thead class="table-light">
                                <tr><th>Fecha</th><th>Tipo</th><th>Origen</th><th>Antes</th><th>Después</th><th>Motivo / Documento</th><th>Usuario</th></tr>
                            </thead>
                            <tbody id="mvHistoryBody"><tr><td colspan="7" class="text-muted text-center">-</td></tr></tbody>
                        </table>
                    </div>
                    <div class="d-flex align-items-center justify-content-between fs-8 text-muted">
                        <span id="mvHistoryInfo"></span>
                        <div class="btn-group btn-group-sm">
                            <button type="button" class="btn btn-outline-secondary" id="mvPrev" disabled>&laquo; Anterior</button>
                            <button type="button" class="btn btn-outline-secondary" id="mvNext" disabled>Siguiente &raquo;</button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Pie del Modal con Trazabilidad y Botones de Acción -->
            <div class="modal-footer border-top bg-light py-2.5 px-4 rounded-bottom-4 justify-content-between flex-wrap gap-2">
                <div class="d-flex align-items-center text-muted fs-8">
                    <i class="fa-regular fa-clock me-1 text-secondary"></i> Registrado: <span id="detail_audit_created" class="fw-semibold ms-1 me-2 text-dark">-</span> | 
                    <i class="fa-solid fa-user-pen ms-2 me-1 text-secondary"></i> Usuario: <span id="detail_audit_user" class="fw-semibold ms-1 text-dark">-</span>
                </div>
                <div class="d-flex gap-2">
                    <a href="#" id="btnPrintLabel" target="_blank" class="btn btn-outline-secondary rounded-3">
                        <i class="fa-solid fa-print me-1.5"></i> Imprimir Etiqueta
                    </a>
                    <a href="#" id="btnPrintFicha" target="_blank" class="btn btn-primary rounded-3 px-3 shadow-sm">
                        <i class="fa-solid fa-file-pdf me-2"></i> Generar Ficha (PDF)
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
    document.addEventListener("DOMContentLoaded", function() {
        // Inicializar DataTable en español con Server-Side Processing
        const assetsTable = $('#assetsTable').DataTable({
            processing: true,
            serverSide: true,
            ajax: {
                url: `<?= BASE_URL ?>/api/bienes/datatable`,
                type: 'POST',
                data: function(d) {
                    d.csrf_token = '<?= $csrf_token ?>';
                }
            },
            columns: [
                { data: 'custom_code', className: 'fw-bold text-primary font-monospace' },
                { data: 'type_info' },
                { data: 'group_name' },
                { data: 'responsible_name', className: 'small' },
                { data: 'office_name', className: 'small' },
                { data: 'status_badge', className: 'text-center' },
                { data: 'actions', className: 'text-center', orderable: false, searchable: false }
            ],
            order: [[0, 'desc']],
            pageLength: 25,
            lengthMenu: [10, 25, 50, 100],
            language: {
                url: 'https://cdn.datatables.net/plug-ins/1.13.4/i18n/es-ES.json'
            }
        });

        // Configuración de Modales y Formulario
        const assetModal = new bootstrap.Modal(document.getElementById('assetModal'));
        const assetForm = document.getElementById('assetForm');
        let currentActionUrl = '';

        // Lógica de navegación por pestañas en el modal de bienes patrimoniales
        const assetModalEl = document.getElementById('assetModal');
        const assetTabs = document.querySelectorAll('#assetModalTabs .nav-link');
        const prevBtn = document.getElementById('btnPrevTab');
        const nextBtn = document.getElementById('btnNextTab');

        function updateTabNavigationButtons(activeTabEl) {
            const activeId = activeTabEl.getAttribute('id');
            const tabCount = assetTabs.length;
            let activeIndex = 0;
            
            assetTabs.forEach((tab, index) => {
                if (tab.getAttribute('id') === activeId) {
                    activeIndex = index;
                }
            });
            
            if (activeIndex === 0) {
                prevBtn.classList.add('d-none');
            } else {
                prevBtn.classList.remove('d-none');
            }
            
            if (activeIndex === tabCount - 1) {
                nextBtn.classList.add('d-none');
            } else {
                nextBtn.classList.remove('d-none');
            }
        }

        // Registrar escuchadores de eventos para los botones de pestañas
        assetTabs.forEach(tab => {
            tab.addEventListener('shown.bs.tab', function (e) {
                updateTabNavigationButtons(e.target);
            });
        });

        // Evento Botón Anterior
        prevBtn.addEventListener('click', function() {
            const activeTab = document.querySelector('#assetModalTabs .nav-link.active');
            const prevTab = activeTab.previousElementSibling;
            if (prevTab && prevTab.classList.contains('nav-link')) {
                bootstrap.Tab.getOrCreateInstance(prevTab).show();
            }
        });

        // Evento Botón Siguiente
        nextBtn.addEventListener('click', function() {
            const activeTab = document.querySelector('#assetModalTabs .nav-link.active');
            const nextTab = activeTab.nextElementSibling;
            if (nextTab && nextTab.classList.contains('nav-link')) {
                bootstrap.Tab.getOrCreateInstance(nextTab).show();
            }
        });

        // Forzar siempre la primera pestaña al abrir el modal (Crear/Editar)
        assetModalEl.addEventListener('show.bs.modal', function () {
            const firstTab = document.getElementById('tab-identificacion-btn');
            if (firstTab) {
                bootstrap.Tab.getOrCreateInstance(firstTab).show();
            }
        });

        // Combos cascada de Grupo a Subgrupo
        const groupSelect = document.getElementById("group_id");
        const subgroupSelect = document.getElementById("subgroup_id");

        function loadSubgroups(groupId, selectedSubgroupId = null) {
            if (!groupId) {
                subgroupSelect.innerHTML = '<option value="" disabled selected>Seleccione un grupo primero...</option>';
                subgroupSelect.disabled = true;
                return;
            }

            subgroupSelect.disabled = true;
            subgroupSelect.innerHTML = '<option value="" disabled selected>Cargando subgrupos...</option>';

            fetch(`<?= BASE_URL ?>/api/subgroups/by-group/${groupId}`)
                .then(response => response.json())
                .then(data => {
                    subgroupSelect.innerHTML = '<option value="" disabled selected>Seleccione subgrupo...</option>';
                    
                    if (data.length === 0) {
                        subgroupSelect.innerHTML = '<option value="" disabled>Sin subgrupos registrados</option>';
                    } else {
                        data.forEach(sub => {
                            const option = document.createElement("option");
                            option.value = sub.id;
                            option.textContent = `${sub.code} - ${sub.description}`;
                            if (selectedSubgroupId && sub.id == selectedSubgroupId) {
                                option.selected = true;
                            }
                            subgroupSelect.appendChild(option);
                        });
                        subgroupSelect.disabled = false;
                    }
                })
                .catch(error => {
                    console.error("Error al cargar subgrupos:", error);
                    subgroupSelect.innerHTML = '<option value="" disabled>Error al cargar subgrupos</option>';
                });
        }

        groupSelect.addEventListener("change", function() {
            loadSubgroups(this.value);
        });

        // Evento Registrar Bien (Crear)
        $(document).on('click', '.btn-create-asset', function() {
            document.getElementById('assetModalLabel').innerHTML = '<i class="fa-solid fa-boxes-stacked text-primary me-2"></i> Registrar Bien Patrimonial';
            assetForm.reset();
            
            // Resetear selects a opciones default
            groupSelect.value = "";
            subgroupSelect.innerHTML = '<option value="" disabled selected>Seleccione un grupo primero...</option>';
            subgroupSelect.disabled = true;
            document.getElementById('responsible_id').value = "";
            document.getElementById('responsible_name_display').value = "";
            document.getElementById('office_id').value = "";
            document.getElementById('location_id').value = "";
            document.getElementById('funding_source_id').value = "";
            document.getElementById('asset_status').value = "Bueno";
            
            // Resetear foto preview
            document.getElementById('current_photo_container').classList.add('d-none');
            document.getElementById('current_photo_preview').src = "";
            
            currentActionUrl = `<?= BASE_URL ?>/api/bienes/guardar`;
            document.getElementById('expected_updated_at').value = '';
            document.getElementById('movementFieldsRow').classList.add('d-none');   // Fase 5: sólo en edición
            assetModal.show();
        });

        // Evento Editar Bien (Fase 3: reutiliza openEditAssetModal; antes el mismo código estaba duplicado)
        $(document).on('click', '.btn-edit-asset', function() {
            window.openEditAssetModal($(this).data('id'));
        });

        // Evento Enviar Formulario (Submit con FormData para soporte de subida de archivos)
        assetForm.addEventListener('submit', function(e) {
            e.preventDefault();
            
            let formData = new FormData(this);
            showLoader('Guardando cambios en el bien patrimonial...');
            
            $.ajax({
                url: currentActionUrl,
                type: 'POST',
                data: formData,
                contentType: false,
                processData: false,
                dataType: 'json',
                success: function(response) {
                    hideLoader();
                    if (response.success) {
                        assetModal.hide();
                        Swal.fire({
                            icon: 'success',
                            title: '¡Operación Exitosa!',
                            text: response.message,
                            timer: 1500,
                            showConfirmButton: false
                        });
                        assetsTable.ajax.reload(null, false);
                    } else {
                        Swal.fire({ titleText: 'Error', text: response.message, icon: 'error' });
                    }
                },
                error: function(xhr) {
                    hideLoader();
                    let errorMsg = 'No se pudo guardar la información del bien patrimonial.';
                    if (xhr.responseJSON && xhr.responseJSON.message) {
                        errorMsg = xhr.responseJSON.message;
                    }
                    Swal.fire({ titleText: 'Error', text: errorMsg, icon: 'error' });
                }
            });
        });

        // Manejar eliminación AJAX con SweetAlert2
        $(document).on('click', '.btn-delete-asset', function() {
            const assetId = $(this).data('id');
            const assetCode = $(this).data('code');

            Swal.fire({
                title: '¿Está seguro de eliminar?',
                html: `<p class="mb-2">El bien patrimonial con código "<strong>${esc(String(assetCode))}</strong>" será dado de baja lógica del inventario activo.</p>
                       <input id="swDischargeReason" class="form-control form-control-sm mb-2" maxlength="255" placeholder="Motivo de la baja (opcional)">
                       <input id="swDischargeDoc" class="form-control form-control-sm" maxlength="150" placeholder="Documento de sustento (opcional)">`,
                preConfirm: () => ({
                    reason: document.getElementById('swDischargeReason').value,
                    document: document.getElementById('swDischargeDoc').value
                }),
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#dc3545',
                cancelButtonColor: '#6c757d',
                confirmButtonText: 'Sí, dar de baja',
                cancelButtonText: 'Cancelar'
            }).then((result) => {
                if (result.isConfirmed) {
                    showLoader('Registrando baja del bien patrimonial...');
                    $.ajax({
                        url: `<?= BASE_URL ?>/bienes/eliminar/${assetId}`,
                        type: 'POST',
                        data: {
                            csrf_token: '<?= $csrf_token ?>',
                            movement_reason: result.value?.reason || '',      // Fase 5
                            movement_document: result.value?.document || ''
                        },
                        dataType: 'json',
                        success: function(response) {
                            hideLoader();
                            if (response.success) {
                                Swal.fire({
                                    icon: 'success',
                                    title: 'Dado de Baja',
                                    text: response.message,
                                    timer: 1500,
                                    showConfirmButton: false
                                });
                                assetsTable.ajax.reload(null, false);
                            } else {
                                Swal.fire({ titleText: 'Error', text: response.message, icon: 'error' });
                            }
                        },
                        error: function(xhr) {
                            hideLoader();
                            // Fase 3: mostrar el mensaje del servidor (403, 404, error al registrar la baja)
                            Swal.fire({ titleText: 'Error', text: xhr.responseJSON?.message || 'No se pudo completar la solicitud de baja. Verifique sus permisos.', icon: 'error' });
                        }
                    });
                }
            });
        });

        // Configuración de Modal de Detalle
        const detailAssetModal = new bootstrap.Modal(document.getElementById('detailAssetModal'));

        // ------------------------------------------------------------------
        // Fase 5 · Historial de movimientos del bien (sólo lectura, paginado)
        // ------------------------------------------------------------------
        let mvAssetId = null;
        let mvPage = 1;
        const mvPerPage = 10;
        const mvPlace = (s, part) => {
            if (!s || !s[part]) return '';
            return s[part].name || (s[part].id ? `#${s[part].id}` : '');
        };
        const mvState = (s) => {
            if (!s) return '<span class="text-muted">(no registrado)</span>';
            const lines = [
                ['Custodio', mvPlace(s, 'responsible')], ['Oficina', mvPlace(s, 'office')],
                ['Local', mvPlace(s, 'location')], ['Condición', s.asset_status || '']
            ].filter(x => x[1]).map(x => `<div><span class="text-muted">${x[0]}:</span> ${esc(String(x[1]))}</div>`);
            if (s.dado_de_baja) lines.push('<div class="text-danger fw-semibold">Dado de baja</div>');
            return lines.join('') || '-';
        };
        // Movimientos anteriores a la Fase 5 no tienen estado guardado: se muestran origen/destino registrados
        const mvLegacy = (m, side) => {
            const r = side === 'o' ? m.origin_responsible_name : m.target_responsible_name;
            const o = side === 'o' ? m.origin_office_name : m.target_office_name;
            const l = side === 'o' ? m.origin_location_name : m.target_location_name;
            const parts = [['Custodio', r], ['Oficina', o], ['Local', l]].filter(x => x[1] && x[1].trim())
                .map(x => `<div><span class="text-muted">${x[0]}:</span> ${esc(x[1].trim())}</div>`);
            return parts.join('') || '<span class="text-muted">-</span>';
        };
        function loadMovementHistory(assetId, page) {
            mvAssetId = assetId;
            mvPage = page;
            $('#mvHistoryBody').html('<tr><td colspan="7" class="text-center text-muted">Cargando...</td></tr>');
            $.ajax({
                url: `<?= BASE_URL ?>/api/bienes/historial/${assetId}`,
                type: 'GET',
                dataType: 'json',
                data: {
                    page: page, per_page: mvPerPage,
                    type: $('#mvFilterType').val(), source: $('#mvFilterSource').val(),
                    from: $('#mvFilterFrom').val(), to: $('#mvFilterTo').val()
                },
                success: function(res) {
                    const d = res.data || {};
                    const rows = d.rows || [];
                    if (rows.length === 0) {
                        $('#mvHistoryBody').html('<tr><td colspan="7" class="text-center text-muted">Sin movimientos registrados con estos filtros.</td></tr>');
                    } else {
                        $('#mvHistoryBody').html(rows.map(m => `
                            <tr>
                                <td class="text-nowrap">${esc(fmtMovementDate(m))}</td>
                                <td><span class="badge bg-light text-dark border">${esc(m.movement_type)}</span></td>
                                <td>${m.source ? esc(m.source === 'INVENTARIO' ? 'Inventario' + (m.campaign_year ? ' ' + m.campaign_year : '') : 'Administrativo') : '<span class="text-muted">(no registrado)</span>'}</td>
                                <td>${m.snapshot_before !== null ? mvState(m.snapshot_before) : mvLegacy(m, 'o')}</td>
                                <td>${m.snapshot_after !== null ? mvState(m.snapshot_after) : mvLegacy(m, 't')}</td>
                                <td>${esc(m.reason || m.observations || '-')}${m.document_reference ? '<div class="text-muted">Doc.: ' + esc(m.document_reference) + '</div>' : ''}</td>
                                <td>${esc(m.user_name || '-')}</td>
                            </tr>`).join(''));
                    }
                    const total = d.total || 0;
                    const pages = Math.max(1, Math.ceil(total / mvPerPage));
                    $('#mvHistoryInfo').text(`${total} movimiento(s) · página ${d.page || 1} de ${pages}`);
                    $('#mvPrev').prop('disabled', (d.page || 1) <= 1);
                    $('#mvNext').prop('disabled', (d.page || 1) >= pages);
                },
                error: function(xhr) {
                    $('#mvHistoryBody').html(`<tr><td colspan="7" class="text-center text-danger">${esc(xhr.responseJSON?.message || 'No se pudo cargar el historial.')}</td></tr>`);
                    $('#mvPrev, #mvNext').prop('disabled', true);
                }
            });
        }
        function fmtMovementDate(m) {
            const d = (m.movement_date || '').split('-');
            const t = (m.created_at || '').substring(11, 16);
            return (d.length === 3 ? `${d[2]}/${d[1]}/${d[0]}` : '-') + (t ? ` ${t}` : '');
        }
        $('#mvFilterType, #mvFilterSource, #mvFilterFrom, #mvFilterTo').on('change', function() {
            if (mvAssetId) loadMovementHistory(mvAssetId, 1);
        });
        $('#mvPrev').on('click', function() { if (mvAssetId && mvPage > 1) loadMovementHistory(mvAssetId, mvPage - 1); });
        $('#mvNext').on('click', function() { if (mvAssetId) loadMovementHistory(mvAssetId, mvPage + 1); });

        $(document).on('click', '.btn-detail-asset', function() {
            const assetId = $(this).data('id');
            
            showLoader('Cargando detalle del bien patrimonial...');
            
            $.ajax({
                url: `<?= BASE_URL ?>/api/bienes/detalle/${assetId}`,
                type: 'GET',
                dataType: 'json',
                timeout: 15000,
                success: function(response) {
                    try {
                        if (response.success) {
                            const asset = response.data;

                            // Funciones auxiliares seguras
                            const emptyText = (val) => val === null || val === undefined || val === '';
                            const setTxt = (id, val) => {
                                const el = document.getElementById(id);
                                if (el) el.textContent = (!emptyText(val)) ? val : '-';
                            };
                            const setHtml = (id, html) => {
                                const el = document.getElementById(id);
                                if (el) el.innerHTML = html;
                            };
                            const fmtMoney = (val) => {
                                const num = parseFloat(val);
                                return isNaN(num) ? 'S/. 0.00' : 'S/. ' + num.toLocaleString('es-PE', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                            };
                            const fmtDate = (val) => {
                                if (!val) return '-';
                                const parts = val.substring(0, 10).split('-');
                                return parts.length === 3 ? `${parts[2]}/${parts[1]}/${parts[0]}` : val;
                            };

                            // 1. CABECERA DEL MODAL
                            setTxt('detail_header_code', asset.custom_code);
                            
                            const headerStatus = document.getElementById('detail_header_status');
                            if (headerStatus) {
                                headerStatus.textContent = asset.asset_status || 'Sin estado';
                                headerStatus.className = 'badge rounded-pill fs-8 px-2.5 py-1.5 ';
                                if (asset.asset_status === 'Bueno') {
                                    headerStatus.classList.add('bg-success', 'bg-opacity-10', 'text-success', 'border', 'border-success', 'border-opacity-25');
                                } else if (asset.asset_status === 'Regular') {
                                    headerStatus.classList.add('bg-primary', 'bg-opacity-10', 'text-primary', 'border', 'border-primary', 'border-opacity-25');
                                } else if (asset.asset_status === 'Malo') {
                                    headerStatus.classList.add('bg-warning', 'bg-opacity-10', 'text-warning', 'border', 'border-warning', 'border-opacity-25');
                                } else {
                                    headerStatus.classList.add('bg-danger', 'bg-opacity-10', 'text-danger', 'border', 'border-danger', 'border-opacity-25');
                                }
                            }

                            const isDischarged = !!(asset.discharge_date || asset.discharge_reason);
                            const headerDischarge = document.getElementById('detail_header_discharge');
                            if (headerDischarge) {
                                if (isDischarged) {
                                    headerDischarge.classList.remove('d-none');
                                } else {
                                    headerDischarge.classList.add('d-none');
                                }
                            }

                            // 2. HERO CARD VISUAL Y KPIS
                            setTxt('detail_custom_code_sub', asset.custom_code);
                            setTxt('detail_hero_title', asset.type);
                            setTxt('detail_hero_group', (!emptyText(asset.group_code) ? `[${asset.group_code}] ` : '') + (asset.group_name || '-'));
                            setTxt('detail_hero_subgroup', (!emptyText(asset.subgroup_code) ? `[${asset.subgroup_code}] ` : '') + (asset.subgroup_name || '-'));
                            setTxt('detail_hero_brand_model', `${asset.brand || 'S/M'} / ${asset.model || 'S/M'}`);
                            setTxt('detail_hero_serial', asset.serial_number ? `S/N: ${asset.serial_number}` : 'S/N: No reg.');
                            setTxt('detail_hero_location', asset.location_name || '-');
                            setTxt('detail_hero_office', asset.office_name || '-');
                            setTxt('detail_hero_responsible', asset.responsible_name ? asset.responsible_name.trim() : 'Sin Asignar');

                            setTxt('detail_kpi_net_value', fmtMoney(asset.net_value));
                            setTxt('detail_kpi_historical_cost', fmtMoney(asset.historical_cost));
                            setTxt('detail_kpi_depreciation', fmtMoney(asset.accumulated_depreciation_prior));
                            setTxt('detail_kpi_useful_life', `${asset.useful_life || 0} años`);

                            // Banderas de estado
                            const updateFlagBadge = (elementId, isActive, activeText, inactiveText) => {
                                const el = document.getElementById(elementId);
                                if (!el) return;
                                if (isActive) {
                                    el.textContent = activeText;
                                    el.className = 'badge rounded-pill py-1 px-2.5 fs-8 bg-success bg-opacity-10 text-success border border-success border-opacity-25';
                                } else {
                                    el.textContent = inactiveText;
                                    el.className = 'badge rounded-pill py-1 px-2.5 fs-8 bg-light text-muted border border-secondary border-opacity-25';
                                }
                            };
                            updateFlagBadge('detail_flag_insured', asset.is_insured == 1, '✓ Asegurado', '✗ No Asegurado');
                            updateFlagBadge('detail_flag_revalued', asset.is_revalued == 1, '✓ Revaluado', '✗ No Revaluado');
                            updateFlagBadge('detail_flag_in_progress', asset.is_in_progress == 1, '✓ En Curso', '✗ Fuera de Curso');
                            updateFlagBadge('detail_flag_excluded_abc', asset.is_excluded_abc == 1, '✓ Excluido ABC', '✗ No Excluido');

                            // Foto Principal Preview
                            const photoPreview = document.getElementById('detail_photo_preview');
                            const photoPlaceholder = document.getElementById('detail_photo_placeholder');
                            const photoLarge = document.getElementById('detail_main_photo_large');
                            const photoLargePlaceholder = document.getElementById('detail_main_photo_large_placeholder');

                            if (asset.main_photo) {
                                const photoUrl = `<?= BASE_URL ?>${asset.main_photo}`;
                                if (photoPreview) {
                                    photoPreview.src = photoUrl;
                                    photoPreview.classList.remove('d-none');
                                }
                                if (photoPlaceholder) photoPlaceholder.classList.add('d-none');

                                if (photoLarge) {
                                    photoLarge.src = photoUrl;
                                    photoLarge.classList.remove('d-none');
                                }
                                if (photoLargePlaceholder) photoLargePlaceholder.classList.add('d-none');
                            } else {
                                if (photoPreview) {
                                    photoPreview.src = "";
                                    photoPreview.classList.add('d-none');
                                }
                                if (photoPlaceholder) photoPlaceholder.classList.remove('d-none');

                                if (photoLarge) {
                                    photoLarge.src = "";
                                    photoLarge.classList.add('d-none');
                                }
                                if (photoLargePlaceholder) photoLargePlaceholder.classList.remove('d-none');
                            }

                            // Código QR Preview
                            const qrPreview = document.getElementById('detail_qr_preview');
                            if (qrPreview) {
                                qrPreview.src = asset.qr_code ? `<?= BASE_URL ?>${asset.qr_code}` : '';
                            }

                            // 3. PESTAÑA 1: DATOS TÉCNICOS
                            setTxt('detail_custom_code', asset.custom_code);
                            setTxt('detail_previous_code', asset.previous_code || 'Ninguno');
                            setTxt('detail_correlative', asset.correlative || '-');
                            setTxt('detail_group', (!emptyText(asset.group_code) ? `[${asset.group_code}] ` : '') + (asset.group_name || '-'));
                            setTxt('detail_subgroup', (!emptyText(asset.subgroup_code) ? `[${asset.subgroup_code}] ` : '') + (asset.subgroup_name || '-'));
                            setTxt('detail_brand', asset.brand || 'S/M');
                            setTxt('detail_model', asset.model || 'S/M');
                            setTxt('detail_serial_number', asset.serial_number || 'S/N');

                            const statusBadge = document.getElementById('detail_status_badge');
                            if (statusBadge) {
                                statusBadge.textContent = asset.asset_status || '-';
                                statusBadge.className = 'badge py-1 px-2.5 rounded-pill fs-8 ';
                                if (asset.asset_status === 'Bueno') {
                                    statusBadge.classList.add('bg-success', 'bg-opacity-10', 'text-success');
                                } else if (asset.asset_status === 'Regular') {
                                    statusBadge.classList.add('bg-primary', 'bg-opacity-10', 'text-primary');
                                } else if (asset.asset_status === 'Malo') {
                                    statusBadge.classList.add('bg-warning', 'bg-opacity-10', 'text-warning');
                                } else {
                                    statusBadge.classList.add('bg-danger', 'bg-opacity-10', 'text-danger');
                                }
                            }

                            setTxt('detail_characteristics', asset.characteristics || 'Ninguna característica particular registrada.');
                            setTxt('detail_observations', asset.observations || 'Ninguna observación registrada.');

                            // 4. PESTAÑA 2: UBICACIÓN Y CUSTODIA
                            setTxt('detail_responsible', asset.responsible_name ? asset.responsible_name.trim() : 'No asignado');
                            setTxt('detail_resp_dni', asset.responsible_dni || '-');
                            setTxt('detail_resp_position', asset.responsible_position || 'No especificado');
                            setTxt('detail_resp_email', asset.responsible_email || '-');
                            setTxt('detail_resp_phone', asset.responsible_phone || '-');
                            setTxt('detail_office', (!emptyText(asset.office_code) ? `[${asset.office_code}] ` : '') + (asset.office_name || '-'));
                            setTxt('detail_location', (!emptyText(asset.location_code) ? `[${asset.location_code}] ` : '') + (asset.location_name || '-'));
                            setTxt('detail_location_address', asset.location_address || 'Sin dirección registrada');
                            setTxt('detail_funding', (!emptyText(asset.funding_code) ? `[${asset.funding_code}] ` : '') + (asset.funding_name || '-'));

                            // 5. PESTAÑA 3: CONTABILIDAD Y VALORES
                            setTxt('detail_cost_center', (!emptyText(asset.cost_center_code) ? `[${asset.cost_center_code}] ` : '') + (asset.cost_center_desc || '-'));
                            setTxt('detail_asset_account', (!emptyText(asset.asset_account) ? `[${asset.asset_account}] ` : '') + (asset.asset_account_desc || '-'));
                            setTxt('detail_accounting_class', asset.accounting_class || '-');
                            setTxt('detail_val_historical', fmtMoney(asset.historical_cost));
                            setTxt('detail_val_improvements', fmtMoney(asset.improvements));
                            setTxt('detail_val_book', fmtMoney(asset.book_value));
                            setTxt('detail_val_residual', fmtMoney(asset.residual_value));
                            setTxt('detail_val_net', fmtMoney(asset.net_value));

                            // 6. PESTAÑA 4: DEPRECIACIÓN
                            setTxt('detail_dep_useful_life', `${asset.useful_life || 0} años`);
                            setTxt('detail_dep_percentage', `${parseFloat(asset.depreciation_percentage || 0).toFixed(2)} %`);
                            setTxt('detail_dep_cost_center', asset.depreciation_cost_center || '-');
                            setTxt('detail_dep_account_39', asset.depreciation_account_39 || '-');
                            setTxt('detail_dep_account_68', asset.depreciation_account_68 || '-');
                            setTxt('detail_dep_accumulated_prior', fmtMoney(asset.accumulated_depreciation_prior));
                            setTxt('detail_dep_current', fmtMoney(asset.current_depreciation));
                            setTxt('detail_dep_last_date', fmtDate(asset.last_depreciation_date));

                            // 7. PESTAÑA 5: SUNASS Y REGULATORIO
                            setTxt('detail_sunass_class', (!emptyText(asset.sunass_class) ? `[${asset.sunass_class}] ` : '') + (asset.sunass_class_desc || '-'));
                            setTxt('detail_service_type', asset.service_type || '-');
                            setTxt('detail_origin_modality', asset.origin_modality || '-');
                            setTxt('detail_regulatory_type', asset.regulatory_type || '-');
                            setTxt('detail_snt_type_code', asset.snt_type_code || '-');

                            // 8. PESTAÑA 6: INGRESO Y BAJA
                            setTxt('detail_entry_date', fmtDate(asset.entry_date));
                            setTxt('detail_acquisition_date', fmtDate(asset.acquisition_date));
                            setTxt('detail_delivery_date', fmtDate(asset.delivery_date));
                            setTxt('detail_entry_type', asset.entry_type || '-');
                            setTxt('detail_entry_document', asset.entry_document || '-');
                            setTxt('detail_entry_document_number', asset.entry_document_number || '-');

                            const dischargeContainer = document.getElementById('detail_discharge_container');
                            const activeContainer = document.getElementById('detail_active_container');
                            if (dischargeContainer && activeContainer) {
                                if (isDischarged) {
                                    dischargeContainer.classList.remove('d-none');
                                    activeContainer.classList.add('d-none');
                                    setTxt('detail_discharge_date', fmtDate(asset.discharge_date));
                                    const disR = (!emptyText(asset.discharge_reason) ? `[${asset.discharge_reason}] ` : '') + (asset.discharge_reason_name || '');
                                    setTxt('detail_discharge_reason', disR || 'Causal no especificada');
                                    setTxt('detail_discharge_document', asset.discharge_document || '-');
                                    setTxt('detail_discharge_observations', asset.discharge_observations || 'Sin observaciones registradas');
                                } else {
                                    dischargeContainer.classList.add('d-none');
                                    activeContainer.classList.remove('d-none');
                                }
                            }

                            // 9. PESTAÑA 7: GALERÍA DE FOTOS ADICIONALES
                            const galleryGrid = document.getElementById('detail_additional_photos_grid');
                            const noPhotosText = document.getElementById('detail_no_additional_photos');
                            if (galleryGrid) {
                                galleryGrid.innerHTML = '';
                                if (asset.additional_photos && asset.additional_photos.length > 0) {
                                    if (noPhotosText) noPhotosText.classList.add('d-none');
                                    asset.additional_photos.forEach((photo, idx) => {
                                        const col = document.createElement('div');
                                        col.className = 'col-6 col-md-4 col-lg-3';
                                        col.innerHTML = `
                                            <div class="border rounded-3 p-1 bg-light text-center shadow-xs position-relative">
                                                <a href="<?= BASE_URL ?>${esc(photo.photo_path)}" target="_blank">
                                                    <img src="<?= BASE_URL ?>${esc(photo.photo_path)}" class="img-fluid rounded-2" style="height: 110px; width: 100%; object-fit: cover;" alt="Foto Soporte ${idx + 1}">
                                                </a>
                                                <span class="fs-8 text-muted d-block mt-1">Foto #${idx + 1}</span>
                                            </div>
                                        `;
                                        galleryGrid.appendChild(col);
                                    });
                                } else {
                                    if (noPhotosText) noPhotosText.classList.remove('d-none');
                                }
                            }

                            // 10. AUDITORÍA Y BOTONES DEL PIE
                            setTxt('detail_audit_created', fmtDate(asset.created_at));
                            setTxt('detail_audit_user', asset.registered_by_name || 'Sistema');

                            const btnFicha = document.getElementById('btnPrintFicha');
                            if (btnFicha) btnFicha.href = `<?= BASE_URL ?>/bienes/ficha/${asset.id}`;

                            const btnLabel = document.getElementById('btnPrintLabel');
                            if (btnLabel) btnLabel.href = `<?= BASE_URL ?>/bienes/etiqueta/${asset.id}?print=true`;

                            // Botón de Edición Rápida
                            const btnEdit = document.getElementById('detailBtnEdit');
                            if (btnEdit) {
                                btnEdit.onclick = function() {
                                    detailAssetModal.hide();
                                    setTimeout(() => {
                                        openEditAssetModal(asset.id);
                                    }, 300);
                                };
                            }

                            // Restablecer a la primera pestaña
                            $('#detailAssetTabs button:first').tab('show');

                            // Ocultar loader ANTES de mostrar el modal para evitar conflictos de z-index
                            hideLoader();
                            $('.modal-backdrop').remove();
                            $('body').removeClass('modal-open').css('overflow', '');

                            // Pequeño delay para asegurar que el DOM se actualice antes de abrir el modal
                            setTimeout(function() {
                                detailAssetModal.show();
                            }, 50);
                            loadMovementHistory(asset.id, 1);   // Fase 5

                        } else {
                            hideLoader();
                            Swal.fire({ titleText: 'Error', text: response.message || 'No se pudo cargar el detalle.', icon: 'error' });
                        }
                    } catch(jsErr) {
                        hideLoader();
                        console.error('Error al poblar modal de detalle:', jsErr);
                        Swal.fire({ titleText: 'Error', text: 'Ocurrió un error al mostrar el detalle del bien: ' + jsErr.message, icon: 'error' });
                    }
                },
                error: function(xhr) {
                    hideLoader();
                    $('.modal-backdrop').remove();
                    $('body').removeClass('modal-open').css('overflow', '');
                    let errorMsg = 'No se pudo cargar el detalle del bien patrimonial.';
                    if (xhr.responseJSON && xhr.responseJSON.message) {
                        errorMsg = xhr.responseJSON.message;
                    } else if (xhr.status === 0) {
                        errorMsg = 'No se pudo conectar al servidor (Posible bloqueo por Mixed Content o Timeout). Verifique su conexión y que esté usando HTTPS.';
                    } else if (xhr.status === 403) {
                        errorMsg = 'No tiene permisos para ver este bien patrimonial.';
                    } else if (xhr.status === 500) {
                        errorMsg = 'Error interno del servidor en Hostinger al intentar generar el QR o procesar los datos.';
                    }
                    Swal.fire({ titleText: 'Error', text: errorMsg, icon: 'error' });
                },
                complete: function() {
                    // Garantía: siempre ocultar el loader al terminar
                    hideLoader();
                }
            });
        });

        // ==========================================================================
        // SISTEMA DE ESCANEO DE CÓDIGO QR DE BIEN PATRIMONIAL (NUEVO)
        // ==========================================================================

        window.openEditAssetModal = function(assetId) {
            document.getElementById('assetModalLabel').innerHTML = '<i class="fa-solid fa-pen-to-square text-primary me-2"></i> Editar Bien Patrimonial';
            assetForm.reset();
            
            showLoader('Cargando información del bien...');
            
            // Cargar datos por AJAX
            $.ajax({
                url: `<?= BASE_URL ?>/api/bienes/detalle/${assetId}`,
                type: 'GET',
                dataType: 'json',
                success: function(response) {
                    hideLoader();
                    if (response.success) {
                        const asset = response.data;
                        
                        document.getElementById('custom_code').value = asset.custom_code;
                        document.getElementById('type').value = asset.type;
                        document.getElementById('brand').value = asset.brand || '';
                        document.getElementById('model').value = asset.model || '';
                        document.getElementById('serial_number').value = asset.serial_number || '';
                        document.getElementById('asset_status').value = asset.asset_status;
                        document.getElementById('entry_date').value = asset.entry_date;
                        document.getElementById('acquisition_date').value = asset.acquisition_date || '';
                        document.getElementById('delivery_date').value = asset.delivery_date || '';
                        document.getElementById('useful_life').value = asset.useful_life ?? '';
                        document.getElementById('responsible_id').value = asset.responsible_id || '';
                        const respFullName2 = ((asset.responsible_names || '') + (asset.responsible_surnames ? ' ' + asset.responsible_surnames : '')).trim();
                        document.getElementById('responsible_name_display').value = respFullName2 || (asset.responsible_id ? `Responsable #${asset.responsible_id}` : '');
                        document.getElementById('office_id').value = asset.office_id;
                        document.getElementById('location_id').value = asset.location_id;
                        document.getElementById('funding_source_id').value = asset.funding_source_id;
                        document.getElementById('characteristics').value = asset.characteristics || '';
                        document.getElementById('observations').value = asset.observations || '';
                        // Nuevos campos contables y atributos extendidos
                        document.getElementById('previous_code').value = asset.previous_code || '';
                        document.getElementById('correlative').value = asset.correlative || '';
                        document.getElementById('accounting_class').value = asset.accounting_class || '';
                        document.getElementById('cost_center_code').value = asset.cost_center_code || '';
                        document.getElementById('cost_center_desc').value = asset.cost_center_desc || '';
                        document.getElementById('asset_account').value = asset.asset_account || '';
                        document.getElementById('asset_account_desc').value = asset.asset_account_desc || '';
                        document.getElementById('historical_cost').value = asset.historical_cost ?? '';  // Fase 3: vacío se mantiene vacío (antes NULL pasaba a 0.00)
                        document.getElementById('improvements').value = asset.improvements ?? '';  // Fase 3: vacío se mantiene vacío (antes NULL pasaba a 0.00)
                        document.getElementById('book_value').value = asset.book_value ?? '';  // Fase 3: vacío se mantiene vacío (antes NULL pasaba a 0.00)
                        document.getElementById('residual_value').value = asset.residual_value ?? '';  // Fase 3: vacío se mantiene vacío (antes NULL pasaba a 0.00)
                        
                        document.getElementById('depreciation_account_39').value = asset.depreciation_account_39 || '';
                        document.getElementById('depreciation_account_68').value = asset.depreciation_account_68 || '';
                        document.getElementById('depreciation_percentage').value = asset.depreciation_percentage ?? '';  // Fase 3: vacío se mantiene vacío (antes NULL pasaba a 0.00)
                        document.getElementById('accumulated_depreciation_prior').value = asset.accumulated_depreciation_prior ?? '';  // Fase 3: vacío se mantiene vacío (antes NULL pasaba a 0.00)
                        document.getElementById('last_depreciation_date').value = asset.last_depreciation_date || '';
                        document.getElementById('current_depreciation').value = asset.current_depreciation ?? '';  // Fase 3: vacío se mantiene vacío (antes NULL pasaba a 0.00)
                        document.getElementById('net_value').value = asset.net_value ?? '';  // Fase 3: vacío se mantiene vacío (antes NULL pasaba a 0.00)
                        document.getElementById('depreciation_cost_center').value = asset.depreciation_cost_center || '';
                        
                        document.getElementById('sunass_class').value = asset.sunass_class || '';
                        document.getElementById('sunass_class_desc').value = asset.sunass_class_desc || '';
                        document.getElementById('service_type').value = asset.service_type || '';
                        document.getElementById('origin_modality').value = asset.origin_modality || '';
                        document.getElementById('regulatory_type').value = asset.regulatory_type || '';
                        document.getElementById('snt_type_code').value = asset.snt_type_code || '';
                        
                        document.getElementById('entry_type').value = asset.entry_type || '';
                        document.getElementById('entry_document').value = asset.entry_document || '';
                        document.getElementById('entry_document_number').value = asset.entry_document_number || '';
                        document.getElementById('discharge_date').value = asset.discharge_date || '';
                        // Fase 3: si la causal guardada no está en la lista (dada de baja en el catálogo o valor histórico),
                        // se agrega como opción; antes el select quedaba en "" y al guardar se borraba la causal
                        const drSelect = document.getElementById('discharge_reason');
                        drSelect.querySelectorAll('option[data-historico]').forEach(o => o.remove());
                        if (asset.discharge_reason && ![...drSelect.options].some(o => o.value === asset.discharge_reason)) {
                            const opt = new Option(`${asset.discharge_reason} (valor registrado)`, asset.discharge_reason);
                            opt.dataset.historico = '1';
                            drSelect.add(opt);
                        }
                        drSelect.value = asset.discharge_reason || '';
                        document.getElementById('discharge_document').value = asset.discharge_document || '';
                        document.getElementById('discharge_observations').value = asset.discharge_observations || '';
                        
                        document.getElementById('is_insured').checked = asset.is_insured == 1;
                        document.getElementById('is_revalued').checked = asset.is_revalued == 1;
                        document.getElementById('is_in_progress').checked = asset.is_in_progress == 1;
                        document.getElementById('is_excluded_abc').checked = asset.is_excluded_abc == 1;

                        
                        // Cargar grupo y subgrupos
                        groupSelect.value = asset.group_id;
                        loadSubgroups(asset.group_id, asset.subgroup_id);
                        
                        // Mostrar vista previa foto principal
                        if (asset.main_photo) {
                            document.getElementById('current_photo_preview').src = `<?= BASE_URL ?>${asset.main_photo}`;
                            document.getElementById('current_photo_container').classList.remove('d-none');
                        } else {
                            document.getElementById('current_photo_container').classList.add('d-none');
                        }
                        
                        currentActionUrl = `<?= BASE_URL ?>/api/bienes/actualizar/${assetId}`;
                        // Fase 5: si otro usuario modifica el bien mientras se edita, el servidor responde 409
                        document.getElementById('expected_updated_at').value = asset.updated_at || '';
                        document.getElementById('movementFieldsRow').classList.remove('d-none');
                        assetModal.show();
                    } else {
                        Swal.fire({ titleText: 'Error', text: response.message, icon: 'error' });
                    }
                },
                error: function(xhr) {
                    hideLoader();
                    // Fase 3: mostrar el mensaje del servidor (p.ej. 403 sin permiso, 404 inexistente)
                    Swal.fire({ titleText: 'Error', text: xhr.responseJSON?.message || 'No se pudo cargar la información del bien.', icon: 'error' });
                }
            });
        };

        let html5QrcodeScanner = null;

        $(document).on('click', '.btn-scan-qr', function() {
            const qrModal = bootstrap.Modal.getOrCreateInstance(document.getElementById('qrScannerModal'));   // Fase 3: antes se creaba una instancia por clic
            qrModal.show();
            
            document.getElementById('qrScannerModal').addEventListener('shown.bs.modal', function onModalShown() {
                document.getElementById('qrScannerModal').removeEventListener('shown.bs.modal', onModalShown);
                
                html5QrcodeScanner = new Html5Qrcode("reader");
                const qrCodeSuccessCallback = (decodedText, decodedResult) => {
                    document.getElementById('scannerFeedback').classList.remove('d-none');
                    
                    html5QrcodeScanner.stop().then(() => {
                        qrModal.hide();
                        document.getElementById('scannerFeedback').classList.add('d-none');
                        processScannedQr(decodedText);
                    }).catch(err => {
                        console.error("Error al detener cámara:", err);
                        qrModal.hide();
                        document.getElementById('scannerFeedback').classList.add('d-none');
                        processScannedQr(decodedText);
                    });
                };
                
                const config = { fps: 10, qrbox: { width: 250, height: 250 } };
                
                if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
                    document.getElementById('reader').innerHTML = `
                        <div class="alert alert-danger rounded-3 py-3 px-3 m-0 text-start">
                            <i class="fa-solid fa-shield-halved me-2"></i> El navegador ha bloqueado el acceso a la cámara. Para usar el escáner en producción (Hostinger), asegúrese de acceder mediante una conexión segura (<b>HTTPS</b>).
                        </div>
                    `;
                    return;
                }

                html5QrcodeScanner.start({ facingMode: "environment" }, config, qrCodeSuccessCallback)
                    .catch(err => {
                        console.error("Error al iniciar cámara:", err);
                        document.getElementById('reader').innerHTML = `
                            <div class="alert alert-danger rounded-3 py-3 px-3 m-0 text-start">
                                <i class="fa-solid fa-triangle-exclamation me-2"></i> No se pudo acceder a la cámara. Asegúrese de otorgar permisos en su navegador o verificar que está usando una conexión segura (HTTPS).
                            </div>
                        `;
                    });
            });
            
            document.getElementById('qrScannerModal').addEventListener('hidden.bs.modal', function onModalHidden() {
                document.getElementById('qrScannerModal').removeEventListener('hidden.bs.modal', onModalHidden);
                if (html5QrcodeScanner && html5QrcodeScanner.isScanning) {
                    html5QrcodeScanner.stop().catch(console.error);
                }
                document.getElementById('reader').innerHTML = '';
            });
        });

        function processScannedQr(decodedText) {
            // Caso 1: Si es una URL del formato /bienes/ficha/ID
            const match = decodedText.match(/\/bienes\/ficha\/(\d+)/);
            if (match) {
                const assetId = parseInt(match[1]);
                openEditAssetModal(assetId);
                return;
            }

            // Caso 2: Buscar el código en el backend directamente
            showLoader('Buscando bien patrimonial...');
            $.ajax({
                url: `<?= BASE_URL ?>/api/bienes/buscar-por-codigo`,
                type: 'GET',
                data: { code: decodedText },
                dataType: 'json',
                success: function(response) {
                    hideLoader();
                    if (response.success) {
                        openEditAssetModal(response.data.id);
                    } else {
                        Swal.fire({ titleText: 'No encontrado', text: response.message, icon: 'warning' });
                    }
                },
                error: function(xhr) {
                    hideLoader();
                    let msg = 'No se pudo encontrar el bien con el código escaneado.';
                    if (xhr.responseJSON && xhr.responseJSON.message) {
                        msg = xhr.responseJSON.message;
                    }
                    Swal.fire({ titleText: 'Error', text: msg, icon: 'error' });
                }
            });
        }

        // ==========================================================================
        // CONTROLADOR DE MODAL LOOKUP PARA CATÁLOGOS CON DOBLE CLIC (NUEVO)
        // ==========================================================================
        let currentLookupType = null;
        const catalogLookupModalEl = document.getElementById('catalogLookupModal');
        const catalogLookupModal = new bootstrap.Modal(catalogLookupModalEl);

        // Mantener el scroll del modal de bien al cerrar el lookup modal
        catalogLookupModalEl.addEventListener('hidden.bs.modal', function() {
            if ($('#assetModal').hasClass('show')) {
                $('body').addClass('modal-open');
            }
        });

        $(document).on('click', '.btn-open-lookup', function() {
            currentLookupType = $(this).data('lookup-type');
            
            let title = '';
            let subtitle = '';
            let iconClass = 'fa-solid fa-magnifying-glass';
            let url = '';
            
            if (currentLookupType === 'cost_center' || currentLookupType === 'depreciation_cost_center') {
                title = 'Catálogo Oficial de Centros de Costo';
                subtitle = 'Maestro contable de centros de costo y cuentas de destino (Elementos 9 y 79)';
                iconClass = 'fa-solid fa-sitemap';
                url = `<?= BASE_URL ?>/api/cost-centers/lookup`;
            } else if (currentLookupType === 'asset_account') {
                title = 'Plan Contable Institucional (Cuentas 10 a 97)';
                subtitle = 'Catálogo general de cuentas contables (Activos, Pasivos, Patrimonio, Gastos, Ingresos y Costos)';
                iconClass = 'fa-solid fa-calculator';
                url = `<?= BASE_URL ?>/api/asset-accounts/lookup`;
            } else if (currentLookupType === 'sunass_class') {
                title = 'Catálogo de Clases SUNASS';
                subtitle = 'Normativa regulatoria de la Superintendencia Nacional de Servicios de Saneamiento';
                iconClass = 'fa-solid fa-water';
                url = `<?= BASE_URL ?>/api/sunass-classes/lookup`;
            } else if (currentLookupType === 'discharge_reason') {
                title = 'Catálogo Oficial de Causales de Baja';
                subtitle = 'Motivos y causales legales para la baja física y contable del bien patrimonial';
                iconClass = 'fa-solid fa-file-excel text-danger';
                url = `<?= BASE_URL ?>/api/discharge-reasons/lookup`;
            } else if (currentLookupType === 'responsible') {
                title = 'Directorio Oficial de Responsables de Custodio';
                subtitle = 'Personal administrativo y técnico asignado a la custodia de bienes patrimoniales';
                iconClass = 'fa-solid fa-user-tie text-primary';
                url = `<?= BASE_URL ?>/api/responsibles/lookup`;
            }

            document.getElementById('catalogLookupModalLabel').textContent = title;
            document.getElementById('lookupModalSubtitle').textContent = subtitle;
            document.getElementById('lookupModalIcon').className = `${iconClass} fs-5`;

            // Destruir DataTable previa si existe
            if ($.fn.DataTable.isDataTable('#catalogLookupTable')) {
                $('#catalogLookupTable').DataTable().destroy();
            }
            $('#lookupTableHead').empty();
            $('#lookupTableBody').empty();

            $('#lookupLoadingState').removeClass('d-none');
            $('#lookupTableContainer').addClass('d-none');
            $('#lookupStatusText').text('Consultando catálogo oficial...');

            // Si es Plan de Cuentas (13,991 registros), procesar 100% en Servidor (Server-Side)
            if (currentLookupType === 'asset_account') {
                $('#lookupTableHead').html(`
                    <tr>
                        <th style="width: 130px;">Código Cuenta</th>
                        <th>Descripción de Cuenta</th>
                        <th style="width: 100px;">Elemento</th>
                        <th style="width: 100px;">Tipo</th>
                        <th class="text-center" style="width: 80px;">Saldo</th>
                        <th class="text-center" style="width: 100px;">Acción</th>
                    </tr>
                `);
                $('#lookupTableContainer').removeClass('d-none');
                $('#lookupLoadingState').addClass('d-none');
                $('#lookupStatusText').text('Catálogo Oficial de 13,991 Cuentas Contables (Búsqueda en Servidor)');

                catalogLookupModal.show();

                $('#catalogLookupTable').DataTable({
                    processing: true,
                    serverSide: true,
                    ajax: {
                        url: `<?= BASE_URL ?>/api/asset-accounts/lookup-datatable`,
                        type: 'POST',
                        data: function(d) {
                            d.csrf_token = '<?= $csrf_token ?>';
                        }
                    },
                    columns: [
                        { data: 'code', className: 'fw-bold text-primary font-monospace' },
                        { data: 'name', className: 'fw-semibold text-dark' },
                        { data: 'element', render: function(d) { return `<span class="badge bg-light text-secondary border font-monospace">Elem ${esc(d)}</span>`; } },
                        { data: 'account_type' },
                        { data: 'balance_type', className: 'text-center' },
                        { data: 'action', className: 'text-center', orderable: false, searchable: false }
                    ],
                    createdRow: function(row, data) {
                        $(row).addClass('lookup-row').css('cursor', 'pointer')
                              .attr('data-code', data.raw_code ?? data.code)
                              .attr('data-name', data.raw_name ?? data.name)
                              .attr('title', 'Haga doble clic para transferir al bien');
                    },
                    order: [[0, 'asc']],
                    pageLength: 15,
                    lengthMenu: [10, 15, 25, 50],
                    language: {
                        url: 'https://cdn.datatables.net/plug-ins/1.13.4/i18n/es-ES.json'
                    }
                });
                return;
            }

            catalogLookupModal.show();

            $.ajax({
                url: url,
                type: 'GET',
                dataType: 'json',
                success: function(response) {
                    $('#lookupLoadingState').addClass('d-none');
                    $('#lookupTableContainer').removeClass('d-none');

                    if (response.success && response.data) {
                        const data = response.data;
                        $('#lookupStatusText').text(`Total de registros en catálogo: ${data.length}`);

                        let headHtml = '';
                        let rowsHtml = '';

                        if (currentLookupType === 'cost_center' || currentLookupType === 'depreciation_cost_center') {
                            headHtml = `
                                <tr>
                                    <th style="width: 120px;">Código</th>
                                    <th>Descripción / Denominación</th>
                                    <th style="width: 100px;">Sucursal</th>
                                    <th style="width: 130px;">Cta. Debe (9)</th>
                                    <th style="width: 130px;">Cta. Haber (79)</th>
                                    <th class="text-center" style="width: 100px;">Acción</th>
                                </tr>
                            `;
                            data.forEach(item => {
                                rowsHtml += `
                                    <tr class="lookup-row" style="cursor: pointer;" 
                                        data-code="${esc(item.code || '')}" 
                                        data-name="${esc(item.name || '')}" 
                                        title="Haga doble clic para transferir al bien">
                                        <td class="fw-bold text-primary font-monospace">${esc(item.code || '')}</td>
                                        <td class="fw-semibold text-dark">${esc(item.name || '')}</td>
                                        <td><span class="badge bg-light text-secondary border">${esc(item.branch || '0101')}</span></td>
                                        <td><span class="font-monospace small text-dark">${esc(item.debit_account || '-')}</span></td>
                                        <td><span class="font-monospace small text-dark">${esc(item.credit_account || '-')}</span></td>
                                        <td class="text-center">
                                            <button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-2.5 btn-select-lookup">
                                                <i class="fa-solid fa-check me-1"></i>Elegir
                                            </button>
                                        </td>
                                    </tr>
                                `;
                            });
                        } else if (currentLookupType === 'sunass_class') {
                            headHtml = `
                                <tr>
                                    <th style="width: 120px;">Código</th>
                                    <th>Denominación de la Clase SUNASS</th>
                                    <th class="text-center" style="width: 100px;">En Uso</th>
                                    <th class="text-center" style="width: 100px;">Acción</th>
                                </tr>
                            `;
                            data.forEach(item => {
                                rowsHtml += `
                                    <tr class="lookup-row" style="cursor: pointer;" 
                                        data-code="${esc(item.code || '')}" 
                                        data-name="${esc(item.name || '')}"
                                        title="Haga doble clic para transferir al bien">
                                        <td class="fw-bold text-primary font-monospace">${esc(item.code || '')}</td>
                                        <td class="fw-semibold text-dark">${esc(item.name || '')}</td>
                                        <td class="text-center">
                                            <span class="badge ${item.is_in_use == 1 ? 'bg-info-subtle text-info border' : 'bg-light text-muted border'} rounded-pill">
                                                ${item.is_in_use == 1 ? 'Sí' : 'No'}
                                            </span>
                                        </td>
                                        <td class="text-center">
                                            <button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-2.5 btn-select-lookup">
                                                <i class="fa-solid fa-check me-1"></i>Elegir
                                            </button>
                                        </td>
                                    </tr>
                                `;
                            });
                        } else if (currentLookupType === 'discharge_reason') {
                            headHtml = `
                                <tr>
                                    <th style="width: 120px;">Código</th>
                                    <th>Motivo / Denominación Legal</th>
                                    <th style="width: 120px;">Correlativo</th>
                                    <th class="text-center" style="width: 100px;">Acción</th>
                                </tr>
                            `;
                            data.forEach(item => {
                                rowsHtml += `
                                    <tr class="lookup-row" style="cursor: pointer;" 
                                        data-code="${esc(item.code || '')}" 
                                        data-name="${esc(item.name || '')}"
                                        title="Haga doble clic para transferir al bien">
                                        <td class="fw-bold text-danger font-monospace">${esc(item.code || '')}</td>
                                        <td class="fw-semibold text-dark">${esc(item.name || '')}</td>
                                        <td><span class="badge bg-light text-secondary border font-monospace">${esc(item.correlative || '-')}</span></td>
                                        <td class="text-center">
                                            <button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-2.5 btn-select-lookup">
                                                <i class="fa-solid fa-check me-1"></i>Elegir
                                            </button>
                                        </td>
                                    </tr>
                                `;
                            });
                        } else if (currentLookupType === 'responsible') {
                            headHtml = `
                                <tr>
                                    <th style="width: 120px;">DNI / Cód.</th>
                                    <th>Nombres y Apellidos</th>
                                    <th style="width: 170px;">Cargo / Puesto</th>
                                    <th style="width: 200px;">Área / Oficina</th>
                                    <th class="text-center" style="width: 90px;">Acción</th>
                                </tr>
                            `;
                            data.forEach(item => {
                                const fullName = `${item.names || ''} ${item.surnames || ''}`.trim(); // texto plano: se escapa al insertarlo
                                rowsHtml += `
                                    <tr class="lookup-row" style="cursor: pointer;" 
                                        data-id="${esc(item.id)}"
                                        data-code="${esc(item.dni || '')}" 
                                        data-name="${esc(fullName)}"
                                        data-office-id="${esc(item.office_id || '')}"
                                        title="Haga doble clic para transferir al bien">
                                        <td class="fw-bold text-primary font-monospace">${esc(item.dni || 'S/DNI')}</td>
                                        <td class="fw-semibold text-dark">${esc(fullName)}</td>
                                        <td><span class="badge bg-light text-secondary border font-monospace">${esc(item.position || 'Custodio')}</span></td>
                                        <td><small class="text-muted">${esc(item.office_name || 'Sin área asignada')}</small></td>
                                        <td class="text-center">
                                            <button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-2.5 btn-select-lookup">
                                                <i class="fa-solid fa-check me-1"></i>Elegir
                                            </button>
                                        </td>
                                    </tr>
                                `;
                            });
                        }

                        $('#lookupTableHead').html(headHtml);
                        $('#lookupTableBody').html(rowsHtml);

                        $('#catalogLookupTable').DataTable({
                            language: {
                                url: 'https://cdn.datatables.net/plug-ins/1.13.4/i18n/es-ES.json'
                            },
                            order: [[0, 'asc']],
                            pageLength: 15,
                            lengthMenu: [10, 15, 25, 50, 100]
                        });
                    } else {
                        $('#lookupStatusText').text('Error al obtener datos');
                        Swal.fire({ titleText: 'Error', text: response.message || 'No se pudieron cargar los registros.', icon: 'error' });
                    }
                },
                error: function() {
                    $('#lookupLoadingState').addClass('d-none');
                    $('#lookupStatusText').text('Fallo de conexión');
                    Swal.fire({ titleText: 'Error', text: 'No se pudo conectar con el catálogo.', icon: 'error' });
                }
            });
        });

        // Función centralizada para aplicar la selección
        function applyLookupSelection($row) {
            const code = $row.data('code') || '';
            const name = $row.data('name') || '';

            if (currentLookupType === 'cost_center') {
                $('#cost_center_code').val(code).trigger('change');
                $('#cost_center_desc').val(name).trigger('change');
            } else if (currentLookupType === 'depreciation_cost_center') {
                $('#depreciation_cost_center').val(code).trigger('change');
            } else if (currentLookupType === 'asset_account') {
                $('#asset_account').val(code).trigger('change');
                $('#asset_account_desc').val(name).trigger('change');
            } else if (currentLookupType === 'sunass_class') {
                $('#sunass_class').val(code).trigger('change');
                $('#sunass_class_desc').val(name).trigger('change');
            } else if (currentLookupType === 'discharge_reason') {
                $('#discharge_reason').val(code).trigger('change');
            } else if (currentLookupType === 'responsible') {
                const id = $row.data('id');
                const name = $row.data('name') || '';
                const officeId = $row.data('office-id');

                $('#responsible_id').val(id).trigger('change');
                $('#responsible_name_display').val(name).trigger('change');

                if (officeId && !$('#office_id').val()) {
                    $('#office_id').val(officeId).trigger('change');
                }
            }

            catalogLookupModal.hide();

            const Toast = Swal.mixin({
                toast: true,
                position: 'top-end',
                showConfirmButton: false,
                timer: 2000,
                timerProgressBar: true
            });
            Toast.fire({
                icon: 'success',
                titleText: `Asignado: ${code} - ${name}`
            });
        }

        // Doble Clic en la fila
        $(document).on('dblclick', '#catalogLookupTable tbody tr.lookup-row', function() {
            applyLookupSelection($(this));
        });

        // Clic en botón Elegir
        $(document).on('click', '.btn-select-lookup', function(e) {
            e.stopPropagation();
            const $row = $(this).closest('tr.lookup-row');
            applyLookupSelection($row);
        });
    });
</script>

<!-- ==========================================================================
   MODAL PARA ESCANEAR CÓDIGO QR CON CÁMARA (NUEVO)
   ========================================================================== -->
<div class="modal fade" id="qrScannerModal" tabindex="-1" aria-labelledby="qrScannerModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-4">
            <div class="modal-header border-bottom py-3 px-4">
                <h6 class="modal-title fw-bold text-dark m-0" id="qrScannerModalLabel">
                    <i class="fa-solid fa-qrcode text-primary me-2"></i> Escáner de Código QR
                </h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4 text-center">
                <p class="text-muted small mb-3">Enfoque el código QR impreso en el bien con la cámara de su dispositivo móvil o computadora.</p>
                <div id="reader" style="width: 100%; max-width: 400px; margin: 0 auto; border-radius: 12px; overflow: hidden; background: #f8fafc;" class="border"></div>
                <div id="scannerFeedback" class="mt-3 text-primary fw-semibold small d-none">
                    <i class="fa-solid fa-circle-notch fa-spin me-2"></i> Procesando código escaneado...
                </div>
            </div>
            <div class="modal-footer border-top bg-light py-2 px-4 rounded-bottom-4">
                <button type="button" class="btn btn-outline-secondary rounded-3" data-bs-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>

<!-- ==========================================================================
   MODAL DE BÚSQUEDA Y SELECCIÓN DE CATÁLOGOS (LOOKUP MODAL CON DOBLE CLIC)
   ========================================================================== -->
<div class="modal fade" id="catalogLookupModal" tabindex="-1" aria-labelledby="catalogLookupModalLabel" aria-hidden="true" style="z-index: 1065;">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0 shadow-lg rounded-4">
            <div class="modal-header border-bottom py-3 px-4 bg-light">
                <div class="d-flex align-items-center">
                    <div class="rounded-3 bg-primary text-white p-2 me-3 d-flex align-items-center justify-content-center" style="width: 42px; height: 42px;">
                        <i class="fa-solid fa-magnifying-glass fs-5" id="lookupModalIcon"></i>
                    </div>
                    <div>
                        <h6 class="modal-title fw-bold text-dark m-0" id="catalogLookupModalLabel">Catálogo de Referencia</h6>
                        <small class="text-muted" id="lookupModalSubtitle">Búsqueda rápida en el catálogo institucional</small>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <div class="alert alert-primary py-2.5 px-3 small d-flex align-items-center mb-3 rounded-3 border-0 bg-primary bg-opacity-10 text-primary">
                    <i class="fa-solid fa-circle-info me-2 fs-5"></i>
                    <div>
                        <strong>Instrucción rápida:</strong> Haga <u class="fw-bold">doble clic</u> sobre cualquier fila para transferir los datos inmediatamente al formulario, o selecciónela y presione el botón <strong>Elegir</strong>.
                    </div>
                </div>
                
                <div id="lookupLoadingState" class="text-center py-5 d-none">
                    <div class="spinner-border text-primary" role="status">
                        <span class="visually-hidden">Cargando datos...</span>
                    </div>
                    <div class="mt-2 text-muted fw-semibold">Consultando catálogo oficial...</div>
                </div>

                <div class="table-responsive" id="lookupTableContainer">
                    <table class="table table-hover align-middle w-100" id="catalogLookupTable">
                        <thead class="table-light" id="lookupTableHead">
                        </thead>
                        <tbody id="lookupTableBody">
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer border-top bg-light py-2.5 px-4 rounded-bottom-4 d-flex justify-content-between">
                <span class="small text-muted" id="lookupStatusText">Listo</span>
                <button type="button" class="btn btn-outline-secondary rounded-3 px-4" data-bs-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>

