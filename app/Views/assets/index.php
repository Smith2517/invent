<?php
/**
 * Bienes patrimoniales · Fase 8: formulario y detalle OPERATIVOS (código, nombre, categoría, marca, modelo, serie,
 * características, oficina, ubicación, responsable, condición, fecha de ingreso, fotos, observaciones, estado operativo).
 * Los datos administrativos (grupo, subgrupo, fuente, cuentas, costos, depreciación, SUNASS, documentos de ingreso…) se
 * gestionan en AVALON: ya no se capturan ni se muestran aquí; sus valores se conservan en la base de datos.
 * La vista anterior (Fase 7, con 9 pestañas administrativas) está en el historial de git.
 */
$perm = fn(string $p) => in_array($p, $userPermissions, true) || (int)\App\Core\Session::get('user_role_id') === 1;
$can = [
    'create' => $perm('ASSET_CREATE'), 'edit' => $perm('ASSET_EDIT'), 'discharge' => $perm('ASSET_DELETE'),
    'archive' => $perm('ASSET_ARCHIVE'), 'print' => $perm('ASSET_PRINT'), 'export' => $perm('ASSET_EXPORT'),
];
$respLabel = fn($r) => trim(($r['names'] ?? '') . ' ' . ($r['surnames'] ?? '')) . (!empty($r['dni']) ? ' (' . $r['dni'] . ')' : '');
$h = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
?>
<script src="<?= BASE_URL . ASSET_URL_PREFIX ?>/assets/vendor/html5-qrcode-2.3.8/html5-qrcode.min.js" type="text/javascript"></script>
<style>
#assetForm .section-title { font-size: .72rem; letter-spacing: .05em; text-transform: uppercase; color: #2563eb; font-weight: 700; border-bottom: 1px solid #e2e8f0; padding-bottom: .25rem; margin: 1rem 0 .6rem; }
#assetForm .section-title:first-child { margin-top: 0; }
#assetForm .form-label { font-size: .78rem; font-weight: 600; color: #475569; margin-bottom: .2rem; }
.detail-label { font-size: .72rem; color: #64748b; font-weight: 600; text-transform: uppercase; letter-spacing: .03em; }
.detail-value { font-size: .88rem; color: #0f172a; }
.detail-photo { width: 100%; height: 220px; object-fit: contain; background: #f8fafc; border-radius: 12px; border: 1px solid #e2e8f0; }
.detail-qr { width: 130px; height: 130px; image-rendering: pixelated; border: 1px solid #e2e8f0; border-radius: 8px; background: #fff; }
</style>

<div class="row mb-4">
    <div class="col-12 d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div>
            <h5 class="fw-bold text-dark m-0">Bienes Patrimoniales</h5>
            <p class="text-muted small m-0">Control físico y operativo del patrimonio. Los datos administrativos y contables se gestionan en AVALON.</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <button type="button" class="btn btn-outline-primary rounded-3 btn-scan-qr"><i class="fa-solid fa-qrcode me-2"></i> Escanear QR</button>
            <?php if ($can['export']): ?>
                <a href="<?= BASE_URL ?>/bienes/exportar" class="btn btn-excel rounded-3" id="btnExportExcel" title="Descargar el padrón en Excel (.xlsx) con el estado operativo seleccionado"><i class="fa-solid fa-file-excel me-2"></i> Exportar Excel</a>
            <?php endif; ?>
            <?php if ($can['create']): ?>
                <button type="button" class="btn btn-primary rounded-3 btn-create-asset"><i class="fa-solid fa-plus me-2"></i> Registrar Bien</button>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Tarjetas por estado operativo -->
<div class="row g-3 mb-4">
    <?php foreach ([
        ['activos', 'Activos', 'fa-circle-check', 'success', 'ACTIVO'],
        ['archivados', 'Archivados', 'fa-box-archive', 'secondary', 'ARCHIVADO'],
        ['bajas', 'Dados de baja', 'fa-ban', 'dark', 'DADO_DE_BAJA'],
        ['sin_categoria', 'Sin categoría', 'fa-tags', 'warning', null],
    ] as [$k, $label, $icon, $color, $filter]): ?>
    <div class="col-6 col-md-3">
        <div class="card border-0 shadow-sm h-100 <?= $filter ? 'card-status-filter' : '' ?>" <?= $filter ? 'role="button" data-filter="' . $filter . '"' : '' ?>>
            <div class="card-body py-3 d-flex align-items-center justify-content-between">
                <div>
                    <span class="text-secondary small fw-semibold text-uppercase"><?= $label ?></span>
                    <h3 class="fw-bold text-dark m-0 mt-1"><?= (int)($counts[$k] ?? 0) ?></h3>
                    <?php if ($k === 'sin_categoria'): ?><span class="text-muted" style="font-size:.7rem">activos y archivados</span><?php endif; ?>
                </div>
                <div class="bg-<?= $color ?> bg-opacity-10 text-<?= $color ?> p-2.5 rounded-3"><i class="fa-solid <?= $icon ?> fa-lg"></i></div>
            </div>
        </div>
    </div>
    <?php endforeach; ?>
</div>

<div class="row">
    <div class="col-12">
        <div class="card border-0 shadow-sm">
            <div class="card-body">
                <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                    <label for="statusFilter" class="small fw-semibold text-secondary mb-0">Estado operativo:</label>
                    <select class="form-select form-select-sm w-auto" id="statusFilter">
                        <option value="OPERATIVOS">Activos y archivados</option>
                        <?php foreach ($statusLabels as $k => $v): ?><option value="<?= $h($k) ?>"><?= $h($v) ?></option><?php endforeach; ?>
                        <option value="TODOS">Todos (incluye dados de baja)</option>
                    </select>
                    <?php if (!empty($inventoryCampaign)): ?>
                    <label for="inventoryFilter" class="small fw-semibold text-secondary mb-0 ms-md-3">Inventario <?= (int)$inventoryCampaign['year'] ?>:</label>
                    <select class="form-select form-select-sm w-auto" id="inventoryFilter" title="Resultado en la campaña «<?= $h($inventoryCampaign['title']) ?>»">
                        <option value="">Todos</option>
                        <option value="ENCONTRADO">Encontrado</option>
                        <option value="NO_ENCONTRADO">No encontrado</option>
                        <option value="PENDIENTE">Pendiente</option>
                    </select>
                    <?php endif; ?>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover align-middle" id="assetsTable" style="width:100%">
                        <thead class="table-light">
                            <tr>
                                <th>Código</th>
                                <th>Nombre del Bien</th>
                                <th>Categoría</th>
                                <th>Responsable</th>
                                <th>Oficina</th>
                                <th>Ubicación</th>
                                <th class="text-center">Condición</th>
                                <th class="text-center">Estado</th>
                                <th class="text-center">Inventario<?= !empty($inventoryCampaign) ? ' ' . (int)$inventoryCampaign['year'] : '' ?></th>
                                <th class="text-center" style="width: 150px;">Acciones</th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- ==========================================================================
     ALTA / EDICIÓN
     ========================================================================== -->
<div class="modal fade" id="assetModal" tabindex="-1" aria-labelledby="assetModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <form id="assetForm" class="modal-content border-0 shadow-lg rounded-4" enctype="multipart/form-data" autocomplete="off">
            <div class="modal-header border-bottom py-3 px-4">
                <h6 class="modal-title fw-bold text-dark m-0" id="assetModalLabel">Registrar Bien</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body px-4 py-3">
                <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                <input type="hidden" name="expected_updated_at" id="expected_updated_at" value="">

                <div class="section-title">Identificación</div>
                <div class="row g-2">
                    <div class="col-md-4">
                        <label for="custom_code" class="form-label">Código patrimonial <span class="text-danger">*</span></label>
                        <input type="text" class="form-control rounded-3 font-monospace" id="custom_code" name="custom_code" maxlength="50" required
                               pattern="[A-Za-z0-9][A-Za-z0-9._\/\-]{0,49}" title="Letras, números y . _ - / (sin espacios), hasta 50 caracteres">
                        <div class="form-text" id="custom_code_help">Tal como figura en AVALON (se conservan los ceros a la izquierda).</div>
                    </div>
                    <div class="col-md-8">
                        <label for="type" class="form-label">Nombre del bien <span class="text-danger">*</span></label>
                        <input type="text" class="form-control rounded-3" id="type" name="type" maxlength="255" required>
                    </div>
                    <div class="col-md-6">
                        <label for="category_id" class="form-label">Categoría <span class="text-danger">*</span></label>
                        <select class="form-select rounded-3" id="category_id" name="category_id">
                            <option value="">— Seleccione —</option>
                            <?php foreach ($categories as $c): ?><option value="<?= (int)$c['id'] ?>"><?= $h($c['name']) ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6"><label for="brand" class="form-label">Marca</label><input type="text" class="form-control rounded-3" id="brand" name="brand" maxlength="100"></div>
                    <div class="col-md-6"><label for="model" class="form-label">Modelo</label><input type="text" class="form-control rounded-3" id="model" name="model" maxlength="100"></div>
                    <div class="col-md-6"><label for="serial_number" class="form-label">Número de serie</label><input type="text" class="form-control rounded-3" id="serial_number" name="serial_number" maxlength="100"></div>
                    <div class="col-12"><label for="characteristics" class="form-label">Características</label><textarea class="form-control rounded-3" id="characteristics" name="characteristics" rows="2"></textarea></div>
                </div>

                <!-- Fase 11: secciones del modelo físico-operativo (Identificación · Asignación física · Estado · Fotografía · Observaciones) -->
                <div class="section-title">Asignación física</div>
                <div class="row g-2">
                    <div class="col-md-6">
                        <label for="office_id" class="form-label">Oficina <span class="text-danger">*</span></label>
                        <select class="form-select rounded-3" id="office_id" name="office_id" required>
                            <option value="">— Seleccione —</option>
                            <?php foreach ($offices as $o): ?><option value="<?= (int)$o['id'] ?>"><?= $h($o['name']) ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label for="location_id" class="form-label">Ubicación física <span class="text-danger">*</span></label>
                        <select class="form-select rounded-3" id="location_id" name="location_id" required>
                            <option value="">— Seleccione —</option>
                            <?php foreach ($locations as $l): ?><option value="<?= (int)$l['id'] ?>"><?= $h($l['name']) ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-12">
                        <label for="responsible_id" class="form-label">Responsable <span class="text-danger">*</span></label>
                        <select class="form-select rounded-3" id="responsible_id" name="responsible_id" required>
                            <option value="">— Seleccione —</option>
                            <?php foreach ($responsibles as $r): ?><option value="<?= (int)$r['id'] ?>"><?= $h($respLabel($r)) ?></option><?php endforeach; ?>
                        </select>
                        <div class="form-text">Entre paréntesis, el código del responsable.</div>
                    </div>
                </div>

                <div class="section-title">Estado</div>
                <div class="row g-2">
                    <div class="col-md-6">
                        <label for="asset_status" class="form-label">Estado de conservación <span class="text-danger">*</span></label>
                        <select class="form-select rounded-3" id="asset_status" name="asset_status" required>
                            <?php foreach ($conditionOptions as $value => $text): ?><option value="<?= $h($value) ?>"><?= $h($text) ?></option><?php endforeach; ?>
                        </select>
                        <div class="form-text">PARA BAJA es una propuesta: no da de baja ni archiva el bien.</div>
                    </div>
                    <!-- Fase 15: motivo de baja del estado PARA BAJA (catálogo discharge_reasons; se guarda su id) -->
                    <div class="col-md-6 d-none" id="conditionReasonWrap">
                        <label for="condition_reason_id" class="form-label">Motivo de baja <span class="text-danger">*</span></label>
                        <select class="form-select rounded-3" id="condition_reason_id" name="condition_reason_id" disabled>
                            <option value="">— Seleccione —</option>
                            <?php foreach ($archiveReasons as $r): ?><option value="<?= (int)$r['id'] ?>"><?= $h($r['code'] . ' - ' . $r['name']) ?></option><?php endforeach; ?>
                        </select>
                        <?php if (!$archiveReasons): ?>
                            <div class="alert alert-warning small py-2 mt-2 mb-0">No hay <strong>Motivos de Baja</strong> activos: regístrelos en
                                <a href="<?= BASE_URL ?>/discharge-reasons">Motivos de Baja</a> antes de usar el estado PARA BAJA.</div>
                        <?php endif; ?>
                        <div class="form-text" id="conditionReasonHelp"></div>
                    </div>
                    <div class="col-md-6">
                        <label for="entry_date" class="form-label">Fecha de ingreso <span class="text-danger">*</span></label>
                        <input type="date" class="form-control rounded-3" id="entry_date" name="entry_date" max="<?= date('Y-m-d') ?>" required>
                    </div>
                </div>

                <div class="section-title">Fotografía y QR</div>
                <div class="row g-2">
                    <div class="col-md-6">
                        <label for="main_photo" class="form-label">Fotografía principal</label>
                        <input type="file" class="form-control rounded-3" id="main_photo" name="main_photo" accept="image/jpeg,image/png,image/webp">
                        <img id="current_photo_preview" src="" alt="" class="mt-2 rounded-3 border d-none" style="max-height: 90px;">
                    </div>
                    <div class="col-md-6">
                        <label for="photos" class="form-label">Fotografías adicionales (hasta 10)</label>
                        <input type="file" class="form-control rounded-3" id="photos" name="photos[]" accept="image/jpeg,image/png,image/webp" multiple>
                    </div>
                    <div class="col-12 form-text">El código QR se genera automáticamente con el código patrimonial. Las fotos de evidencia del inventario no reemplazan la fotografía principal.</div>
                </div>

                <div class="section-title">Observaciones</div>
                <div class="row g-2">
                    <div class="col-12"><label for="observations" class="form-label">Observaciones</label><textarea class="form-control rounded-3" id="observations" name="observations" rows="2"></textarea></div>
                </div>

                <div id="movementFields" class="d-none">
                    <div class="section-title">Sustento del movimiento (si cambia responsable, oficina o ubicación)</div>
                    <div class="row g-2">
                        <div class="col-md-7"><label for="movement_reason" class="form-label">Motivo</label><input type="text" class="form-control rounded-3" id="movement_reason" name="movement_reason" maxlength="255"></div>
                        <div class="col-md-5"><label for="movement_document" class="form-label">Documento de sustento</label><input type="text" class="form-control rounded-3" id="movement_document" name="movement_document" maxlength="150"></div>
                    </div>
                </div>
            </div>
            <div class="modal-footer border-top bg-light py-3 px-4 rounded-bottom-4">
                <span class="me-auto small text-muted"><span class="text-danger">*</span> Obligatorio</span>
                <button type="button" class="btn btn-outline-secondary rounded-3" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-primary rounded-3 px-4"><i class="fa-solid fa-floppy-disk me-2"></i> Guardar</button>
            </div>
        </form>
    </div>
</div>

<!-- ==========================================================================
     DETALLE
     ========================================================================== -->
<div class="modal fade" id="detailAssetModal" tabindex="-1" aria-labelledby="detailAssetModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0 shadow-lg rounded-4">
            <div class="modal-header border-bottom py-3 px-4">
                <div>
                    <h6 class="modal-title fw-bold text-dark m-0" id="detailAssetModalLabel">Detalle del bien</h6>
                    <span class="font-monospace text-primary fw-bold" id="d_code"></span>
                    <span id="d_status_badge" class="ms-2"></span>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body p-4">
                <div class="row g-4">
                    <div class="col-md-4">
                        <img id="d_photo" class="detail-photo d-none" alt="Fotografía principal">
                        <div id="d_photo_empty" class="detail-photo d-flex align-items-center justify-content-center text-muted small">Sin fotografía principal</div>
                        <div class="d-flex align-items-center gap-3 mt-3">
                            <img id="d_qr" class="detail-qr" alt="QR">
                            <div class="small text-muted">El QR contiene el código patrimonial <strong class="font-monospace" id="d_qr_code"></strong>.</div>
                        </div>
                    </div>
                    <div class="col-md-8">
                        <div class="row g-3">
                            <div class="col-12"><div class="detail-label">Nombre del bien</div><div class="detail-value fw-semibold fs-6" id="d_type"></div></div>
                            <div class="col-md-4"><div class="detail-label">Categoría</div><div class="detail-value" id="d_category"></div></div>
                            <div class="col-md-4"><div class="detail-label">Estado de conservación</div><div class="detail-value" id="d_condition"></div></div>
                            <div class="col-md-4"><div class="detail-label">Fecha de ingreso</div><div class="detail-value" id="d_entry"></div></div>
                            <div class="col-md-4"><div class="detail-label">Marca</div><div class="detail-value" id="d_brand"></div></div>
                            <div class="col-md-4"><div class="detail-label">Modelo</div><div class="detail-value" id="d_model"></div></div>
                            <div class="col-md-4"><div class="detail-label">Serie</div><div class="detail-value font-monospace" id="d_serial"></div></div>
                            <div class="col-12"><div class="detail-label">Características</div><div class="detail-value" id="d_characteristics"></div></div>
                            <div class="col-md-6"><div class="detail-label">Responsable</div><div class="detail-value" id="d_responsible"></div></div>
                            <div class="col-md-6"><div class="detail-label">Código del responsable</div><div class="detail-value font-monospace" id="d_responsible_code"></div></div>
                            <div class="col-md-6"><div class="detail-label">Oficina</div><div class="detail-value" id="d_office"></div></div>
                            <div class="col-md-6"><div class="detail-label">Ubicación física</div><div class="detail-value" id="d_location"></div></div>
                            <div class="col-12"><div class="detail-label">Observaciones</div><div class="detail-value" id="d_observations"></div></div>
                            <div class="col-12" id="d_situation"></div>
                        </div>
                    </div>
                </div>

                <div class="mt-3" id="d_gallery_wrap">
                    <div class="detail-label mb-1">Fotografías adicionales</div>
                    <div class="row g-2" id="d_gallery"></div>
                </div>

                <!-- Fase 5: historial de movimientos (sólo lectura) -->
                <div class="card border rounded-3 p-3 bg-white mt-3">
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 border-bottom pb-2 mb-2">
                        <h6 class="fw-bold text-primary mb-0 fs-7"><i class="fa-solid fa-clock-rotate-left me-1"></i> Historial de movimientos</h6>
                        <div class="d-flex flex-wrap gap-1">
                            <select class="form-select form-select-sm" id="mvFilterType" style="width:auto">
                                <option value="">Todos los tipos</option>
                                <option>Alta</option><option>Baja</option><option>Cambio Responsable</option><option>Cambio Ubicacion</option>
                                <option>Archivamiento</option><option>Reactivacion</option><option>Transferencia</option><option>Reasignacion</option>
                            </select>
                            <select class="form-select form-select-sm" id="mvFilterSource" style="width:auto">
                                <option value="">Todo origen</option><option value="ADMINISTRATIVO">Administrativo</option><option value="INVENTARIO">Inventario</option>
                            </select>
                            <input type="date" class="form-control form-control-sm" id="mvFilterFrom" style="width:auto" title="Desde">
                            <input type="date" class="form-control form-control-sm" id="mvFilterTo" style="width:auto" title="Hasta">
                        </div>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-1" style="font-size:.78rem">
                            <thead class="table-light"><tr><th>Fecha</th><th>Tipo</th><th>Origen</th><th>Antes</th><th>Después</th><th>Motivo / Documento</th><th>Usuario</th></tr></thead>
                            <tbody id="mvHistoryBody"><tr><td colspan="7" class="text-muted text-center">-</td></tr></tbody>
                        </table>
                    </div>
                    <div class="d-flex align-items-center justify-content-between small text-muted">
                        <span id="mvHistoryInfo"></span>
                        <div class="btn-group btn-group-sm">
                            <button type="button" class="btn btn-outline-secondary" id="mvPrev" disabled>&laquo; Anterior</button>
                            <button type="button" class="btn btn-outline-secondary" id="mvNext" disabled>Siguiente &raquo;</button>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer border-top bg-light py-2 px-4 rounded-bottom-4 justify-content-between flex-wrap gap-2">
                <div class="text-muted small">Registrado: <span id="d_created" class="fw-semibold text-dark">-</span> · Usuario: <span id="d_created_by" class="fw-semibold text-dark">-</span></div>
                <div class="d-flex flex-wrap gap-2" id="d_actions"></div>
            </div>
        </div>
    </div>
</div>

<!-- ==========================================================================
     BAJA
     ========================================================================== -->
<div class="modal fade" id="dischargeModal" tabindex="-1" aria-labelledby="dischargeModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form id="dischargeForm" class="modal-content border-0 shadow-lg rounded-4" autocomplete="off">
            <div class="modal-header border-bottom py-3 px-4">
                <h6 class="modal-title fw-bold text-danger m-0" id="dischargeModalLabel"><i class="fa-solid fa-ban me-2"></i> Dar de baja el bien <span class="font-monospace" id="dischargeCode"></span></h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body p-4">
                <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                <div class="alert alert-warning small py-2">La baja es definitiva: el bien queda como histórico (consultable) y sale del padrón inventariable.</div>
                <div class="mb-2">
                    <label for="discharge_date" class="form-label small fw-semibold">Fecha de baja <span class="text-danger">*</span></label>
                    <input type="date" class="form-control rounded-3" id="discharge_date" name="discharge_date" max="<?= date('Y-m-d') ?>" required>
                </div>
                <div class="mb-2">
                    <label for="discharge_reason" class="form-label small fw-semibold">Motivo <span class="text-danger">*</span></label>
                    <select class="form-select rounded-3" id="discharge_reason" name="discharge_reason" required>
                        <option value="">— Seleccione —</option>
                        <?php foreach ($dischargeReasons as $d): if ((int)$d['status'] !== 1) continue; ?><option value="<?= $h($d['code']) ?>"><?= $h($d['code'] . ' - ' . $d['name']) ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div class="mb-2">
                    <label for="discharge_document" class="form-label small fw-semibold">Documento</label>
                    <input type="text" class="form-control rounded-3" id="discharge_document" name="discharge_document" maxlength="150" placeholder="Ej. Resolución N° …">
                </div>
                <div>
                    <label for="discharge_observations" class="form-label small fw-semibold">Observación</label>
                    <textarea class="form-control rounded-3" id="discharge_observations" name="discharge_observations" rows="2" maxlength="2000"></textarea>
                </div>
            </div>
            <div class="modal-footer border-top bg-light py-3 px-4 rounded-bottom-4">
                <button type="button" class="btn btn-outline-secondary rounded-3" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-danger rounded-3 px-4"><i class="fa-solid fa-ban me-2"></i> Registrar baja</button>
            </div>
        </form>
    </div>
</div>

<!-- ==========================================================================
     ARCHIVAMIENTO
     ========================================================================== -->
<div class="modal fade" id="archiveModal" tabindex="-1" aria-labelledby="archiveModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form id="archiveForm" class="modal-content border-0 shadow-lg rounded-4" autocomplete="off">
            <div class="modal-header border-bottom py-3 px-4">
                <h6 class="modal-title fw-bold text-dark m-0" id="archiveModalLabel"><i class="fa-solid fa-box-archive me-2"></i> Archivar el bien <span class="font-monospace" id="archiveCode"></span></h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body p-4">
                <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                <p class="small text-muted">El bien archivado sigue en el padrón y es inventariable, pero no está en uso operativo. Puede reactivarse.</p>
                <?php if (!$archiveReasons): ?>
                    <div class="alert alert-warning small py-2">No hay <strong>Motivos de Baja</strong> activos. El archivamiento usa ese catálogo: regístrelos en <a href="<?= BASE_URL ?>/discharge-reasons">Motivos de Baja</a>.</div>
                <?php endif; ?>
                <div class="mb-2">
                    <label for="archive_reason_id" class="form-label small fw-semibold">Motivo <span class="text-danger">*</span></label>
                    <select class="form-select rounded-3" id="archive_reason_id" name="archive_reason_id" required>
                        <option value="">— Seleccione —</option>
                        <?php foreach ($archiveReasons as $a): ?><option value="<?= (int)$a['id'] ?>"><?= $h($a['code'] . ' - ' . $a['name']) ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label for="archive_observations" class="form-label small fw-semibold">Observación</label>
                    <textarea class="form-control rounded-3" id="archive_observations" name="archive_observations" rows="2" maxlength="2000"></textarea>
                </div>
            </div>
            <div class="modal-footer border-top bg-light py-3 px-4 rounded-bottom-4">
                <button type="button" class="btn btn-outline-secondary rounded-3" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-secondary rounded-3 px-4"><i class="fa-solid fa-box-archive me-2"></i> Archivar</button>
            </div>
        </form>
    </div>
</div>

<!-- ==========================================================================
     ESCÁNER QR
     ========================================================================== -->
<div class="modal fade" id="qrScannerModal" tabindex="-1" aria-labelledby="qrScannerModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-4">
            <div class="modal-header border-bottom py-3 px-4">
                <h6 class="modal-title fw-bold text-dark m-0" id="qrScannerModalLabel"><i class="fa-solid fa-qrcode text-primary me-2"></i> Escáner de Código QR</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body p-4 text-center">
                <p class="text-muted small mb-3">Enfoque el QR del bien. Se aceptan los QR nuevos (código patrimonial) y los anteriores (enlace a la ficha).</p>
                <div id="reader" style="width: 100%; max-width: 400px; margin: 0 auto; border-radius: 12px; overflow: hidden; background: #f8fafc;" class="border"></div>
                <div class="input-group input-group-sm mt-3" style="max-width: 400px; margin: 0 auto;">
                    <input type="text" class="form-control" id="manualCode" placeholder="O escriba el código patrimonial" maxlength="200">
                    <button type="button" class="btn btn-outline-primary" id="btnManualCode">Buscar</button>
                </div>
            </div>
            <div class="modal-footer border-top bg-light py-2 px-4 rounded-bottom-4">
                <button type="button" class="btn btn-outline-secondary rounded-3" data-bs-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const BASE = '<?= BASE_URL ?>';
    const CSRF = '<?= $csrf_token ?>';
    const CAN = <?= json_encode($can) ?>;
    const ST = <?= json_encode($statusLabels, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
    const ST_CLS = { ACTIVO: 'bg-success', ARCHIVADO: 'bg-secondary', DADO_DE_BAJA: 'bg-dark' };
    const fdate = s => { if (!s || String(s).startsWith('0000-00-00')) return '-'; const p = String(s).substring(0, 10).split('-'); return p.length === 3 ? `${p[2]}/${p[1]}/${p[0]}` : '-'; };
    const fdt = s => { const d = fdate(s); return d !== '-' && String(s).length >= 16 ? `${d} ${String(s).substring(11, 16)}` : d; };
    const val = v => (v === null || v === undefined || String(v).trim() === '') ? '-' : String(v);
    const fail = (xhr, def) => Swal.fire({ titleText: xhr.status === 409 ? 'Conflicto' : 'No se pudo completar', text: (xhr.responseJSON && xhr.responseJSON.message) || def, icon: xhr.status === 422 || xhr.status === 409 ? 'warning' : 'error' });
    const ok = (msg) => Swal.fire({ icon: 'success', title: 'Operación exitosa', text: msg, timer: 1600, showConfirmButton: false });

    // ---------------- Listado ----------------
    const statusFilter = document.getElementById('statusFilter');
    const inventoryFilter = document.getElementById('inventoryFilter');   // 2026-12-02 (no existe si no hay campañas)
    const invValue = () => inventoryFilter ? inventoryFilter.value : '';
    const assetsTable = $('#assetsTable').DataTable({
        processing: true, serverSide: true,
        ajax: { url: `${BASE}/api/bienes/datatable`, type: 'POST', data: d => { d.csrf_token = CSRF; d.operational_status = statusFilter.value; d.inventory_result = invValue(); } },
        columns: [
            { data: 'custom_code', className: 'fw-bold text-primary font-monospace' },
            { data: 'type_info' },
            { data: 'category_name', className: 'small' },
            { data: 'responsible_name', className: 'small' },
            { data: 'office_name', className: 'small' },
            { data: 'location_name', className: 'small' },
            { data: 'status_badge', className: 'text-center' },
            { data: 'operational_badge', className: 'text-center' },
            { data: 'inventory_badge', className: 'text-center', orderable: false, searchable: false },
            { data: 'actions', className: 'text-center', orderable: false, searchable: false }
        ],
        order: [[0, 'asc']], pageLength: 25, lengthMenu: [10, 25, 50, 100],
        language: window.DT_ES
    });
    const exportLink = document.getElementById('btnExportExcel');
    const syncExport = () => { if (exportLink) exportLink.href = `${BASE}/bienes/exportar?operational_status=${encodeURIComponent(statusFilter.value)}&inventory_result=${encodeURIComponent(invValue())}`; };
    statusFilter.addEventListener('change', () => { syncExport(); assetsTable.ajax.reload(); });
    if (inventoryFilter) inventoryFilter.addEventListener('change', () => { syncExport(); assetsTable.ajax.reload(); });
    document.querySelectorAll('.card-status-filter').forEach(c => c.addEventListener('click', () => { statusFilter.value = c.dataset.filter; syncExport(); assetsTable.ajax.reload(); }));
    syncExport();
    const reloadTable = () => assetsTable.ajax.reload(null, false);

    // ---------------- Alta / edición ----------------
    const assetModalEl = document.getElementById('assetModal');
    const assetModal = new bootstrap.Modal(assetModalEl);
    const assetForm = document.getElementById('assetForm');
    let actionUrl = '';
    const categorySelect = document.getElementById('category_id');
    const setField = (id, v) => { const el = document.getElementById(id); if (el) el.value = v ?? ''; };

    // Fase 15 · Estado de conservación y motivo de baja de «PARA BAJA» (catálogo discharge_reasons)
    const COND_LABELS = <?= json_encode($conditionLabels, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    const FOR_DISCHARGE = 'Para Baja';
    const statusSel = document.getElementById('asset_status');
    const reasonSel = document.getElementById('condition_reason_id');
    const reasonWrap = document.getElementById('conditionReasonWrap');
    const reasonHelp = document.getElementById('conditionReasonHelp');
    let editCond = { status: null, reasonId: null };   // valores guardados del bien en edición (null en el alta)
    const addTempOption = (sel, value, text) => {
        const o = document.createElement('option');
        o.value = value; o.textContent = text; o.dataset.temp = '1';
        sel.appendChild(o);
    };
    function syncConditionReason() {
        const isPB = statusSel.value === FOR_DISCHARGE;
        // Un bien que YA estaba «Para Baja» sin motivo (dato de origen) puede guardarse sin inventarle uno
        const legacyWithout = editCond.status === FOR_DISCHARGE && !editCond.reasonId;
        reasonWrap.classList.toggle('d-none', !isPB);
        reasonSel.disabled = !isPB;          // deshabilitado: no se envía (el servidor guarda NULL si el estado no es «Para Baja»)
        reasonSel.required = isPB && !legacyWithout;
        reasonHelp.textContent = isPB && legacyWithout
            ? 'El bien ya figuraba PARA BAJA sin motivo registrado; puede indicarlo ahora.' : '';
    }
    statusSel.addEventListener('change', syncConditionReason);

    function resetAssetForm() {
        assetForm.reset();
        document.querySelectorAll('#asset_status option[data-temp], #condition_reason_id option[data-temp]').forEach(o => o.remove());
        editCond = { status: null, reasonId: null };
        syncConditionReason();
        setField('expected_updated_at', '');
        document.getElementById('custom_code').readOnly = false;
        document.getElementById('custom_code_help').textContent = 'Tal como figura en AVALON (se conservan los ceros a la izquierda).';
        categorySelect.required = true;
        categorySelect.options[0].textContent = '— Seleccione —';
        ['office_id', 'location_id', 'responsible_id'].forEach(f => { const s = document.getElementById(f); s.required = true; s.options[0].textContent = '— Seleccione —'; });
        document.getElementById('current_photo_preview').classList.add('d-none');
        document.getElementById('movementFields').classList.add('d-none');
    }

    $(document).on('click', '.btn-create-asset', function () {
        resetAssetForm();
        document.getElementById('assetModalLabel').textContent = 'Registrar Bien';
        setField('entry_date', new Date(Date.now() - new Date().getTimezoneOffset() * 60000).toISOString().substring(0, 10));
        actionUrl = `${BASE}/api/bienes/guardar`;
        assetModal.show();
    });

    function openEdit(id) {
        showLoader('Cargando información del bien...');
        $.ajax({ url: `${BASE}/api/bienes/detalle/${id}`, type: 'GET', dataType: 'json' })
            .done(res => {
                hideLoader();
                const a = res.data;
                if (a.operational_status === 'DADO_DE_BAJA') { Swal.fire({ titleText: 'Sólo consulta', text: 'El bien está DADO DE BAJA: no puede editarse.', icon: 'info' }); return; }
                resetAssetForm();
                document.getElementById('assetModalLabel').textContent = `Editar Bien ${a.custom_code}`;
                ['custom_code', 'type', 'brand', 'model', 'serial_number', 'characteristics', 'observations', 'office_id', 'location_id', 'responsible_id'].forEach(f => setField(f, a[f]));
                // Fase 15: un estado existente fuera de las opciones (p. ej. «Para Reparación») se muestra y se conserva
                if (![...statusSel.options].some(o => o.value === a.asset_status)) {
                    addTempOption(statusSel, a.asset_status, COND_LABELS[a.asset_status] || a.asset_status);
                }
                setField('asset_status', a.asset_status);
                editCond = { status: a.asset_status, reasonId: a.condition_reason_id ? String(a.condition_reason_id) : null };
                if (editCond.reasonId && ![...reasonSel.options].some(o => o.value === editCond.reasonId)) {   // motivo hoy inactivo
                    addTempOption(reasonSel, editCond.reasonId, `${a.condition_reason_code || ''} - ${a.condition_reason_name || ''} (motivo actual)`);
                }
                setField('condition_reason_id', editCond.reasonId);
                syncConditionReason();
                setField('entry_date', a.entry_date && !String(a.entry_date).startsWith('0000') ? a.entry_date : '');
                setField('category_id', a.category_id);
                document.getElementById('custom_code').readOnly = true;
                document.getElementById('custom_code_help').textContent = 'El código patrimonial no se modifica.';
                // Fase 9: oficina, ubicación y responsable PENDIENTES (sin dato en AVALON) pueden seguir pendientes al editar
                ['office_id', 'location_id', 'responsible_id'].forEach(f => {
                    const sel = document.getElementById(f);
                    sel.required = !!a[f];
                    sel.options[0].textContent = a[f] ? '— Seleccione —' : 'PENDIENTE (puede asignarlo ahora)';
                });
                // Un bien heredado puede seguir SIN CATEGORÍA; una categoría asignada no se puede quitar
                categorySelect.required = !!a.category_id;
                categorySelect.options[0].textContent = a.category_id ? '— Seleccione —' : 'SIN CATEGORÍA (puede asignarla ahora)';
                setField('expected_updated_at', a.updated_at);
                if (a.main_photo) { const p = document.getElementById('current_photo_preview'); p.src = BASE + a.main_photo; p.classList.remove('d-none'); }
                document.getElementById('movementFields').classList.remove('d-none');
                actionUrl = `${BASE}/api/bienes/actualizar/${a.id}`;
                bootstrap.Modal.getInstance(document.getElementById('detailAssetModal'))?.hide();
                assetModal.show();
            })
            .fail(xhr => { hideLoader(); fail(xhr, 'No se pudo cargar la información del bien.'); });
    }
    $(document).on('click', '.btn-edit-asset', function () { openEdit($(this).data('id')); });

    assetForm.addEventListener('submit', function (e) {
        e.preventDefault();
        showLoader('Guardando...');
        $.ajax({ url: actionUrl, type: 'POST', data: new FormData(assetForm), processData: false, contentType: false, dataType: 'json' })
            .done(res => { hideLoader(); assetModal.hide(); ok(res.message).then(() => location.reload()); })
            .fail(xhr => { hideLoader(); fail(xhr, 'No se pudo guardar el bien.'); });
    });

    // ---------------- Baja ----------------
    const dischargeModal = new bootstrap.Modal(document.getElementById('dischargeModal'));
    const dischargeForm = document.getElementById('dischargeForm');
    let dischargeId = null;
    $(document).on('click', '.btn-discharge-asset', function () {
        dischargeId = $(this).data('id');
        dischargeForm.reset();
        document.getElementById('dischargeCode').textContent = $(this).data('code');
        setField('discharge_date', new Date(Date.now() - new Date().getTimezoneOffset() * 60000).toISOString().substring(0, 10));
        bootstrap.Modal.getInstance(document.getElementById('detailAssetModal'))?.hide();
        dischargeModal.show();
    });
    dischargeForm.addEventListener('submit', function (e) {
        e.preventDefault();
        Swal.fire({ title: '¿Confirmar la baja?', text: 'El bien quedará DADO DE BAJA (sólo histórico).', icon: 'warning', showCancelButton: true, confirmButtonColor: '#dc3545', confirmButtonText: 'Sí, dar de baja', cancelButtonText: 'Cancelar' })
            .then(r => {
                if (!r.isConfirmed) return;
                showLoader('Registrando baja...');
                $.ajax({ url: `${BASE}/bienes/eliminar/${dischargeId}`, type: 'POST', data: $(dischargeForm).serialize(), dataType: 'json' })
                    .done(res => { hideLoader(); dischargeModal.hide(); ok(res.message).then(() => location.reload()); })
                    .fail(xhr => { hideLoader(); fail(xhr, 'No se pudo registrar la baja.'); });
            });
    });

    // ---------------- Archivar / reactivar ----------------
    const archiveModal = new bootstrap.Modal(document.getElementById('archiveModal'));
    const archiveForm = document.getElementById('archiveForm');
    let archiveId = null;
    $(document).on('click', '.btn-archive-asset', function () {
        archiveId = $(this).data('id');
        archiveForm.reset();
        document.getElementById('archiveCode').textContent = $(this).data('code');
        bootstrap.Modal.getInstance(document.getElementById('detailAssetModal'))?.hide();
        archiveModal.show();
    });
    archiveForm.addEventListener('submit', function (e) {
        e.preventDefault();
        showLoader('Archivando...');
        $.ajax({ url: `${BASE}/bienes/archivar/${archiveId}`, type: 'POST', data: $(archiveForm).serialize(), dataType: 'json' })
            .done(res => { hideLoader(); archiveModal.hide(); ok(res.message).then(() => location.reload()); })
            .fail(xhr => { hideLoader(); fail(xhr, 'No se pudo archivar el bien.'); });
    });
    $(document).on('click', '.btn-reactivate-asset', function () {
        const id = $(this).data('id');
        Swal.fire({ title: `¿Reactivar el bien ${$(this).data('code')}?`, text: 'Volverá a estado ACTIVO.', input: 'textarea', inputPlaceholder: 'Observación (opcional)',
                    inputAttributes: { maxlength: 2000 }, showCancelButton: true, confirmButtonText: 'Reactivar', cancelButtonText: 'Cancelar' })
            .then(r => {
                if (!r.isConfirmed) return;
                bootstrap.Modal.getInstance(document.getElementById('detailAssetModal'))?.hide();
                showLoader('Reactivando...');
                $.ajax({ url: `${BASE}/bienes/reactivar/${id}`, type: 'POST', data: { csrf_token: CSRF, observations: r.value || '' }, dataType: 'json' })
                    .done(res => { hideLoader(); ok(res.message).then(() => location.reload()); })
                    .fail(xhr => { hideLoader(); fail(xhr, 'No se pudo reactivar el bien.'); });
            });
    });

    // ---------------- Detalle ----------------
    const detailModal = new bootstrap.Modal(document.getElementById('detailAssetModal'));
    const setText = (id, v) => { document.getElementById(id).textContent = val(v); };
    function situationHtml(a) {
        if (a.operational_status === 'DADO_DE_BAJA') {
            const reason = [a.discharge_reason, a.discharge_reason_name !== a.discharge_reason ? a.discharge_reason_name : ''].filter(Boolean).join(' - ');
            return `<div class="alert alert-dark py-2 mb-0 small"><div class="fw-bold mb-1"><i class="fa-solid fa-ban me-1"></i> DADO DE BAJA (sólo histórico)</div>
                Fecha: <strong>${esc(fdate(a.discharge_date) !== '-' ? fdate(a.discharge_date) : fdate(a.discharged_at))}</strong> · Motivo: <strong>${esc(val(reason))}</strong>
                · Documento: ${esc(val(a.discharge_document))}<br>Observación: ${esc(val(a.discharge_observations))}
                <br><span class="text-muted">Registrada por ${esc(val(a.discharged_by_name))} el ${esc(fdt(a.discharged_at))}</span></div>`;
        }
        if (a.operational_status === 'ARCHIVADO') {
            return `<div class="alert alert-secondary py-2 mb-0 small"><div class="fw-bold mb-1"><i class="fa-solid fa-box-archive me-1"></i> ARCHIVADO</div>
                Desde: <strong>${esc(fdt(a.archived_at))}</strong> · Motivo: <strong>${esc(val(a.archive_reason_name))}</strong> · Por: ${esc(val(a.archived_by_name))}
                <br>Observación: ${esc(val(a.archive_observations))}</div>`;
        }
        return '';
    }
    function actionsHtml(a) {
        const st = a.operational_status, code = esc(a.custom_code), id = Number(a.id);
        let h = '';
        if (CAN.print) {
            h += `<a href="${BASE}/bienes/etiqueta/${id}" target="_blank" class="btn btn-outline-secondary btn-sm rounded-3"><i class="fa-solid fa-print me-1"></i> Etiqueta</a>`;
            h += `<a href="${BASE}/bienes/ficha/${id}" target="_blank" class="btn btn-outline-primary btn-sm rounded-3"><i class="fa-solid fa-file-pdf me-1"></i> Ficha PDF</a>`;
        }
        if (CAN.edit && st !== 'DADO_DE_BAJA') h += `<button type="button" class="btn btn-primary btn-sm rounded-3 btn-edit-asset" data-id="${id}"><i class="fa-solid fa-pen-to-square me-1"></i> Editar</button>`;
        if (CAN.archive && st === 'ACTIVO') h += `<button type="button" class="btn btn-secondary btn-sm rounded-3 btn-archive-asset" data-id="${id}" data-code="${code}"><i class="fa-solid fa-box-archive me-1"></i> Archivar</button>`;
        if (CAN.archive && st === 'ARCHIVADO') h += `<button type="button" class="btn btn-success btn-sm rounded-3 btn-reactivate-asset" data-id="${id}" data-code="${code}"><i class="fa-solid fa-rotate-left me-1"></i> Reactivar</button>`;
        if (CAN.discharge && st !== 'DADO_DE_BAJA') h += `<button type="button" class="btn btn-danger btn-sm rounded-3 btn-discharge-asset" data-id="${id}" data-code="${code}"><i class="fa-solid fa-ban me-1"></i> Dar de baja</button>`;
        return h;
    }
    function openDetail(id) {
        showLoader('Cargando detalle del bien...');
        $.ajax({ url: `${BASE}/api/bienes/detalle/${id}`, type: 'GET', dataType: 'json' })
            .done(res => {
                hideLoader();
                const a = res.data;
                document.getElementById('d_code').textContent = a.custom_code;
                document.getElementById('d_qr_code').textContent = a.custom_code;
                document.getElementById('d_status_badge').innerHTML = `<span class="badge ${ST_CLS[a.operational_status] || 'bg-light text-dark'}">${esc(ST[a.operational_status] || a.operational_status)}</span>`;
                setText('d_type', a.type); setText('d_category', a.category_name || 'SIN CATEGORÍA'); setText('d_condition', (COND_LABELS[a.asset_status] || a.asset_status)
                    + (a.asset_status === FOR_DISCHARGE && a.condition_reason_name ? ` — Motivo: ${a.condition_reason_code} - ${a.condition_reason_name}` : ''));   // Fase 15
                setText('d_entry', fdate(a.entry_date)); setText('d_brand', a.brand); setText('d_model', a.model); setText('d_serial', a.serial_number);
                const PEND = 'PENDIENTE (sin dato en AVALON)';   // Fase 9
                setText('d_characteristics', a.characteristics); setText('d_responsible', (a.responsible_name || '').trim() || PEND); setText('d_responsible_code', a.responsible_code);
                setText('d_office', a.office_name || PEND);
                setText('d_location', [a.location_name, a.location_description].filter(Boolean).join(' - ') || PEND);
                setText('d_observations', a.observations); setText('d_created', fdt(a.created_at)); setText('d_created_by', a.registered_by_name);
                document.getElementById('d_situation').innerHTML = situationHtml(a);
                const photo = document.getElementById('d_photo'), empty = document.getElementById('d_photo_empty');
                if (a.main_photo) { photo.src = BASE + a.main_photo; photo.classList.remove('d-none'); empty.classList.add('d-none'); empty.classList.remove('d-flex'); }
                else { photo.classList.add('d-none'); empty.classList.remove('d-none'); empty.classList.add('d-flex'); }
                document.getElementById('d_qr').src = a.qr_code ? BASE + a.qr_code : '';
                const photos = a.additional_photos || [];
                document.getElementById('d_gallery_wrap').classList.toggle('d-none', photos.length === 0);
                document.getElementById('d_gallery').innerHTML = photos.map((p, i) => `<div class="col-4 col-md-2"><a href="${BASE}${esc(p.photo_path)}" target="_blank">
                    <img src="${BASE}${esc(p.photo_path)}" class="img-fluid rounded-2 border" style="height: 90px; width: 100%; object-fit: cover;" alt="Foto ${i + 1}"></a></div>`).join('');
                document.getElementById('d_actions').innerHTML = actionsHtml(a);
                ['mvFilterType', 'mvFilterSource', 'mvFilterFrom', 'mvFilterTo'].forEach(f => setField(f, ''));
                loadMovementHistory(a.id, 1);
                detailModal.show();
            })
            .fail(xhr => { hideLoader(); fail(xhr, 'No se pudo cargar el detalle del bien.'); });
    }
    $(document).on('click', '.btn-detail-asset', function () { openDetail($(this).data('id')); });

    // Historial de movimientos (Fase 5), con el estado operativo de la Fase 8
    let mvAssetId = null, mvPage = 1;
    const mvPerPage = 10;
    const mvPlace = (s, part) => (!s || !s[part]) ? '' : (s[part].name || (s[part].id ? `#${s[part].id}` : ''));
    const mvState = s => {
        if (!s) return '<span class="text-muted">(no registrado)</span>';
        const lines = [['Custodio', mvPlace(s, 'responsible')], ['Oficina', mvPlace(s, 'office')], ['Ubicación', mvPlace(s, 'location')], ['Condición', s.asset_status || '']]
            .filter(x => x[1]).map(x => `<div><span class="text-muted">${x[0]}:</span> ${esc(String(x[1]))}</div>`);
        const op = s.operational_status || (s.dado_de_baja ? 'DADO_DE_BAJA' : '');
        if (op && op !== 'ACTIVO') lines.push(`<div class="fw-semibold ${op === 'DADO_DE_BAJA' ? 'text-danger' : 'text-secondary'}">${esc(ST[op] || op)}</div>`);
        return lines.join('') || '-';
    };
    const mvLegacy = (m, side) => {
        const r = side === 'o' ? m.origin_responsible_name : m.target_responsible_name;
        const o = side === 'o' ? m.origin_office_name : m.target_office_name;
        const l = side === 'o' ? m.origin_location_name : m.target_location_name;
        return [['Custodio', r], ['Oficina', o], ['Ubicación', l]].filter(x => x[1] && x[1].trim())
            .map(x => `<div><span class="text-muted">${x[0]}:</span> ${esc(x[1].trim())}</div>`).join('') || '<span class="text-muted">-</span>';
    };
    const mvDate = m => { const d = (m.movement_date || '').split('-'); const t = (m.created_at || '').substring(11, 16); return (d.length === 3 ? `${d[2]}/${d[1]}/${d[0]}` : '-') + (t ? ` ${t}` : ''); };
    function loadMovementHistory(assetId, page) {
        mvAssetId = assetId; mvPage = page;
        $('#mvHistoryBody').html('<tr><td colspan="7" class="text-center text-muted">Cargando...</td></tr>');
        $.ajax({ url: `${BASE}/api/bienes/historial/${assetId}`, type: 'GET', dataType: 'json',
                 data: { page: page, per_page: mvPerPage, type: $('#mvFilterType').val(), source: $('#mvFilterSource').val(), from: $('#mvFilterFrom').val(), to: $('#mvFilterTo').val() } })
            .done(res => {
                const d = res.data || {}, rows = d.rows || [];
                $('#mvHistoryBody').html(rows.length === 0 ? '<tr><td colspan="7" class="text-center text-muted">Sin movimientos registrados con estos filtros.</td></tr>' : rows.map(m => `
                    <tr><td class="text-nowrap">${esc(mvDate(m))}</td><td><span class="badge bg-light text-dark border">${esc(m.movement_type)}</span></td>
                        <td>${m.source ? esc(m.source === 'INVENTARIO' ? 'Inventario' + (m.campaign_year ? ' ' + m.campaign_year : '') : 'Administrativo') : '<span class="text-muted">(no registrado)</span>'}</td>
                        <td>${m.snapshot_before !== null ? mvState(m.snapshot_before) : mvLegacy(m, 'o')}</td>
                        <td>${m.snapshot_after !== null ? mvState(m.snapshot_after) : mvLegacy(m, 't')}</td>
                        <td>${esc(m.reason || m.observations || '-')}${m.document_reference ? '<div class="text-muted">Doc.: ' + esc(m.document_reference) + '</div>' : ''}</td>
                        <td>${esc(m.user_name || '-')}</td></tr>`).join(''));
                const total = d.total || 0, pages = Math.max(1, Math.ceil(total / mvPerPage));
                $('#mvHistoryInfo').text(`${total} movimiento(s) · página ${d.page || 1} de ${pages}`);
                $('#mvPrev').prop('disabled', (d.page || 1) <= 1);
                $('#mvNext').prop('disabled', (d.page || 1) >= pages);
            })
            .fail(xhr => {
                $('#mvHistoryBody').html(`<tr><td colspan="7" class="text-center text-danger">${esc(xhr.responseJSON?.message || 'No se pudo cargar el historial.')}</td></tr>`);
                $('#mvPrev, #mvNext').prop('disabled', true);
            });
    }
    $('#mvFilterType, #mvFilterSource, #mvFilterFrom, #mvFilterTo').on('change', () => { if (mvAssetId) loadMovementHistory(mvAssetId, 1); });
    $('#mvPrev').on('click', () => { if (mvAssetId && mvPage > 1) loadMovementHistory(mvAssetId, mvPage - 1); });
    $('#mvNext').on('click', () => { if (mvAssetId) loadMovementHistory(mvAssetId, mvPage + 1); });

    // ---------------- Escáner QR ----------------
    // Fase 8: el QR contiene el código patrimonial; los QR anteriores contienen la URL de la ficha. El servidor acepta
    // ambos (/api/bienes/buscar-por-codigo) y se abre el DETALLE del bien (antes se abría la edición).
    const qrModalEl = document.getElementById('qrScannerModal');
    const qrModal = bootstrap.Modal.getOrCreateInstance(qrModalEl);
    let scanner = null;
    function lookupCode(text) {
        showLoader('Buscando bien patrimonial...');
        $.ajax({ url: `${BASE}/api/bienes/buscar-por-codigo`, type: 'GET', data: { code: String(text).trim() }, dataType: 'json' })
            .done(res => { hideLoader(); qrModal.hide(); openDetail(res.data.id); })
            .fail(xhr => { hideLoader(); fail(xhr, 'No se encontró el bien con el código indicado.'); });
    }
    $(document).on('click', '.btn-scan-qr', () => qrModal.show());
    qrModalEl.addEventListener('shown.bs.modal', () => {
        document.getElementById('manualCode').value = '';
        if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia || typeof Html5Qrcode === 'undefined') {
            document.getElementById('reader').innerHTML = '<div class="alert alert-warning small m-0 text-start">La cámara no está disponible (se requiere HTTPS y permiso del navegador). Puede escribir el código.</div>';
            return;
        }
        scanner = new Html5Qrcode('reader');
        scanner.start({ facingMode: 'environment' }, { fps: 10, qrbox: { width: 250, height: 250 } }, text => {
            scanner.stop().catch(() => {}).finally(() => lookupCode(text));
        }).catch(() => {
            document.getElementById('reader').innerHTML = '<div class="alert alert-warning small m-0 text-start">No se pudo acceder a la cámara. Otorgue el permiso o escriba el código.</div>';
        });
    });
    qrModalEl.addEventListener('hidden.bs.modal', () => {
        if (scanner && scanner.isScanning) scanner.stop().catch(() => {});
        scanner = null;
        document.getElementById('reader').innerHTML = '';
    });
    document.getElementById('btnManualCode').addEventListener('click', () => {
        const v = document.getElementById('manualCode').value.trim();
        if (v) lookupCode(v);
    });
    document.getElementById('manualCode').addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); document.getElementById('btnManualCode').click(); } });
});
</script>
