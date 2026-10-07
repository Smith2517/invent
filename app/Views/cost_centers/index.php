<?php /* Fase 8: catálogo administrativo de AVALON retirado del uso funcional de INVENT (ruta directa conservada; ver INFORME_FASE_8) */ ?>
<div class="alert alert-warning border small py-2 mb-3"><i class="fa-solid fa-triangle-exclamation me-1"></i> <strong>FUNCIONALIDAD ADMINISTRATIVA RETIRADA.</strong> Este catálogo pertenece a AVALON y ya no se utiliza en el registro, los reportes ni el dashboard de INVENT. Se conserva sólo como consulta hasta su retiro definitivo.</div>
<div class="row mb-4">
    <div class="col-12 d-flex justify-content-between align-items-center">
        <div>
            <h5 class="fw-bold text-dark m-0"><i class="fa-solid fa-sitemap text-primary me-2"></i> Centros de Costo</h5>
            <p class="text-muted small m-0">Maestro de centros de costo para imputación contable y asignación presupuestal de los bienes patrimoniales de EPS RIOJA.</p>
        </div>
    </div>
</div>

<div class="row">
    <div class="col-12">
        <div class="card border-0 shadow-sm rounded-4">
            <div class="card-header bg-white py-3 px-4 d-flex justify-content-between align-items-center border-0">
                <h6 class="fw-bold text-dark m-0"><i class="fa-solid fa-list-check me-2 text-secondary"></i> Catálogo de Centros de Costo (<?= count($costCenters) ?>)</h6>
                <?php if (in_array('CATALOG_CREATE', $userPermissions) || in_array('CATALOG_EDIT', $userPermissions)): ?>
                    <button type="button" class="btn btn-primary rounded-3 btn-create-cc">
                        <i class="fa-solid fa-plus me-1"></i> Registrar Centro de Costo
                    </button>
                <?php endif; ?>
            </div>
            <div class="card-body pt-0 px-4">
                <div class="table-responsive">
                    <table class="table table-hover align-middle" id="costCentersTable" style="width:100%">
                        <thead class="table-light">
                            <tr>
                                <th style="width: 110px;">Código</th>
                                <th>Descripción / Denominación</th>
                                <th style="width: 100px;">Sucursal</th>
                                <th style="width: 140px;">Cta. Debe (9)</th>
                                <th style="width: 140px;">Cta. Haber (79)</th>
                                <th class="text-center" style="width: 90px;">En Uso</th>
                                <th class="text-center" style="width: 90px;">Estado</th>
                                <th class="text-center" style="width: 110px;">Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($costCenters as $cc): ?>
                                <tr id="cc_row_<?= $cc['id'] ?>">
                                    <td class="fw-bold text-primary"><?= htmlspecialchars($cc['code']) ?></td>
                                    <td>
                                        <div class="fw-semibold text-dark"><?= htmlspecialchars($cc['name']) ?></div>
                                        <?php if (!empty($cc['sunass_class'])): ?>
                                            <small class="text-muted"><i class="fa-solid fa-tag me-1"></i>Clase SUNASS: <?= htmlspecialchars($cc['sunass_class']) ?></small>
                                        <?php endif; ?>
                                    </td>
                                    <td><span class="badge bg-light text-secondary border"><?= htmlspecialchars($cc['branch'] ?: '0101') ?></span></td>
                                    <td>
                                        <?php if (!empty($cc['debit_account'])): ?>
                                            <div class="font-monospace small fw-bold text-dark"><?= htmlspecialchars($cc['debit_account']) ?></div>
                                            <small class="text-muted text-truncate d-block" style="max-width: 140px;" title="<?= htmlspecialchars($cc['debit_account_desc'] ?? '') ?>"><?= htmlspecialchars($cc['debit_account_desc'] ?? '') ?></small>
                                        <?php else: ?>
                                            <span class="text-muted small">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if (!empty($cc['credit_account'])): ?>
                                            <div class="font-monospace small fw-bold text-dark"><?= htmlspecialchars($cc['credit_account']) ?></div>
                                            <small class="text-muted text-truncate d-block" style="max-width: 140px;" title="<?= htmlspecialchars($cc['credit_account_desc'] ?? '') ?>"><?= htmlspecialchars($cc['credit_account_desc'] ?? '') ?></small>
                                        <?php else: ?>
                                            <span class="text-muted small">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-center">
                                        <?php if ($cc['is_in_use'] == 1): ?>
                                            <span class="badge bg-info-subtle text-info border border-info-subtle px-2 py-1 rounded-pill">Sí</span>
                                        <?php else: ?>
                                            <span class="badge bg-light text-muted border px-2 py-1 rounded-pill">No</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-center">
                                        <span class="badge py-1.5 px-2.5 rounded-pill fs-8 <?= $cc['status'] == 1 ? 'bg-success text-success bg-opacity-10' : 'bg-danger text-danger bg-opacity-10' ?>">
                                            <?= $cc['status'] == 1 ? 'Activo' : 'Inactivo' ?>
                                        </span>
                                    </td>
                                    <td class="text-center">
                                        <div class="d-flex justify-content-center gap-1">
                                            <?php if (in_array('CATALOG_EDIT', $userPermissions)): ?>
                                                <button type="button" class="btn btn-sm btn-light text-primary rounded-3 btn-edit-cc" data-id="<?= $cc['id'] ?>" title="Editar">
                                                    <i class="fa-solid fa-pen"></i>
                                                </button>
                                            <?php endif; ?>
                                            <?php if (in_array('CATALOG_DELETE', $userPermissions)): ?>
                                                <button type="button" class="btn btn-sm btn-light text-danger rounded-3 btn-delete-cc" data-id="<?= $cc['id'] ?>" data-code="<?= htmlspecialchars($cc['code']) ?>" data-name="<?= htmlspecialchars($cc['name']) ?>" title="Eliminar">
                                                    <i class="fa-solid fa-trash-can"></i>
                                                </button>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- ==========================================================================
   MODAL PARA CENTROS DE COSTO (REGISTRAR / EDITAR)
   ========================================================================== -->
<div class="modal fade" id="costCenterModal" tabindex="-1" aria-labelledby="costCenterModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-4">
            <div class="modal-header border-bottom py-3 px-4">
                <h6 class="modal-title fw-bold text-dark m-0" id="costCenterModalLabel"><i class="fa-solid fa-sitemap text-primary me-2"></i> Registrar Centro de Costo</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="costCenterForm" autocomplete="off">
                <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                <div class="modal-body p-4">
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label for="cc_code" class="form-label small fw-semibold text-secondary">Código Centro Costo <span class="text-danger">*</span></label>
                            <input type="text" class="form-control rounded-3 font-monospace" id="cc_code" name="code" placeholder="Ej. 90111101" required>
                        </div>
                        <div class="col-md-8">
                            <label for="cc_name" class="form-label small fw-semibold text-secondary">Descripción / Denominación <span class="text-danger">*</span></label>
                            <input type="text" class="form-control rounded-3" id="cc_name" name="name" placeholder="Ej. GERENCIA GENERAL" required>
                        </div>

                        <div class="col-md-4">
                            <label for="cc_status" class="form-label small fw-semibold text-secondary">Estado</label>
                            <select class="form-select rounded-3" id="cc_status" name="status">
                                <option value="1">Activo</option>
                                <option value="0">Inactivo</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label for="cc_cost_type" class="form-label small fw-semibold text-secondary">Tipo de Costo</label>
                            <select class="form-select rounded-3" id="cc_cost_type" name="cost_type">
                                <option value="">(Sin definir)</option>
                                <option value="I">I - Indirecto</option>
                                <option value="D">D - Directo</option>
                                <option value="R">R - Retribución</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label for="cc_branch" class="form-label small fw-semibold text-secondary">Sucursal</label>
                            <input type="text" class="form-control rounded-3" id="cc_branch" name="branch" placeholder="Ej. 0101" value="0101">
                        </div>

                        <div class="col-md-3">
                            <label for="cc_sunass_class" class="form-label small fw-semibold text-secondary">Clase SUNASS</label>
                            <input type="text" class="form-control rounded-3" id="cc_sunass_class" name="sunass_class" placeholder="Ej. 301">
                        </div>
                        <div class="col-md-9">
                            <label class="form-label small fw-semibold text-secondary">Niveles Jerárquicos</label>
                            <div class="input-group">
                                <span class="input-group-text small text-muted">COG</span>
                                <input type="text" class="form-control text-center" id="cc_level_cog" name="level_cog" placeholder="1" maxlength="5">
                                <span class="input-group-text small text-muted">COE</span>
                                <input type="text" class="form-control text-center" id="cc_level_coe" name="level_coe" placeholder="1" maxlength="5">
                                <span class="input-group-text small text-muted">CCP</span>
                                <input type="text" class="form-control text-center" id="cc_level_ccp" name="level_ccp" placeholder="3" maxlength="5">
                                <span class="input-group-text small text-muted">CCA</span>
                                <input type="text" class="form-control text-center" id="cc_level_cca" name="level_cca" placeholder="01" maxlength="5">
                            </div>
                        </div>

                        <!-- Cuentas Contables Vinculadas -->
                        <div class="col-12 mt-4">
                            <h6 class="fw-bold text-dark border-bottom pb-2 mb-3"><i class="fa-solid fa-receipt text-primary me-2"></i> Cuentas Contables Destino Asociadas</h6>
                        </div>

                        <div class="col-md-4">
                            <label for="cc_debit_account" class="form-label small fw-semibold text-secondary">Cuenta Debe (Elemento 9)</label>
                            <input type="text" class="form-control rounded-3 font-monospace" id="cc_debit_account" name="debit_account" placeholder="Ej. 952111101">
                        </div>
                        <div class="col-md-8">
                            <label for="cc_debit_account_desc" class="form-label small fw-semibold text-secondary">Descripción Cuenta Debe</label>
                            <input type="text" class="form-control rounded-3" id="cc_debit_account_desc" name="debit_account_desc" placeholder="Ej. Gerencia General">
                        </div>

                        <div class="col-md-4">
                            <label for="cc_credit_account" class="form-label small fw-semibold text-secondary">Cuenta Haber (Elemento 79)</label>
                            <input type="text" class="form-control rounded-3 font-monospace" id="cc_credit_account" name="credit_account" placeholder="Ej. 791111109">
                        </div>
                        <div class="col-md-8">
                            <label for="cc_credit_account_desc" class="form-label small fw-semibold text-secondary">Descripción Cuenta Haber</label>
                            <input type="text" class="form-control rounded-3" id="cc_credit_account_desc" name="credit_account_desc" placeholder="Ej. Gastos Administrativos">
                        </div>
                    </div>
                </div>
                <div class="modal-footer border-top bg-light py-3 px-4 rounded-bottom-4">
                    <button type="button" class="btn btn-outline-secondary rounded-3" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary rounded-3 px-4" id="btnSaveCostCenter">
                        <i class="fa-solid fa-floppy-disk me-2"></i> Guardar Centro de Costo
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
    document.addEventListener("DOMContentLoaded", function() {
        $('#costCentersTable').DataTable({
            language: {
                url: 'https://cdn.datatables.net/plug-ins/1.13.4/i18n/es-ES.json'
            },
            order: [[0, 'asc']],
            pageLength: 25
        });

        const costCenterModal = new bootstrap.Modal(document.getElementById('costCenterModal'));
        const costCenterForm = document.getElementById('costCenterForm');
        let actionUrl = '';

        // Registrar
        $(document).on('click', '.btn-create-cc', function() {
            document.getElementById('costCenterModalLabel').innerHTML = '<i class="fa-solid fa-sitemap text-primary me-2"></i> Registrar Centro de Costo';
            costCenterForm.reset();
            document.getElementById('cc_status').value = "1";
            document.getElementById('cc_branch').value = "0101";
            actionUrl = `<?= BASE_URL ?>/api/cost-centers/guardar`;
            costCenterModal.show();
        });

        // Editar
        $(document).on('click', '.btn-edit-cc', function() {
            const id = $(this).data('id');
            document.getElementById('costCenterModalLabel').innerHTML = '<i class="fa-solid fa-pen text-primary me-2"></i> Editar Centro de Costo';
            costCenterForm.reset();

            showLoader('Obteniendo información...');

            $.ajax({
                url: `<?= BASE_URL ?>/api/cost-centers/detalle/${id}`,
                type: 'GET',
                dataType: 'json',
                success: function(response) {
                    hideLoader();
                    if (response.success) {
                        const d = response.data;
                        document.getElementById('cc_code').value = d.code || '';
                        document.getElementById('cc_name').value = d.name || '';
                        document.getElementById('cc_status').value = d.status ?? 1;
                        document.getElementById('cc_cost_type').value = d.cost_type || '';
                        document.getElementById('cc_branch').value = d.branch || '0101';
                        document.getElementById('cc_sunass_class').value = d.sunass_class || '';
                        document.getElementById('cc_level_cog').value = d.level_cog || '';
                        document.getElementById('cc_level_coe').value = d.level_coe || '';
                        document.getElementById('cc_level_ccp').value = d.level_ccp || '';
                        document.getElementById('cc_level_cca').value = d.level_cca || '';
                        document.getElementById('cc_debit_account').value = d.debit_account || '';
                        document.getElementById('cc_debit_account_desc').value = d.debit_account_desc || '';
                        document.getElementById('cc_credit_account').value = d.credit_account || '';
                        document.getElementById('cc_credit_account_desc').value = d.credit_account_desc || '';

                        actionUrl = `<?= BASE_URL ?>/api/cost-centers/actualizar/${id}`;
                        costCenterModal.show();
                    } else {
                        Swal.fire({ titleText: 'Error', text: response.message, icon: 'error' });
                    }
                },
                error: function() {
                    hideLoader();
                    Swal.fire({ titleText: 'Error', text: 'No se pudo cargar la información.', icon: 'error' });
                }
            });
        });

        // Submit Form
        costCenterForm.addEventListener('submit', function(e) {
            e.preventDefault();
            const formData = $(this).serialize();

            showLoader('Guardando cambios...');

            $.ajax({
                url: actionUrl,
                type: 'POST',
                data: formData,
                dataType: 'json',
                success: function(response) {
                    hideLoader();
                    if (response.success) {
                        costCenterModal.hide();
                        Swal.fire({
                            icon: 'success',
                            title: '¡Operación Exitosa!',
                            text: response.message,
                            timer: 1500,
                            showConfirmButton: false
                        }).then(() => {
                            location.reload();
                        });
                    } else {
                        Swal.fire({ titleText: 'Error', text: response.message, icon: 'error' });
                    }
                },
                error: function(xhr) {
                    hideLoader();
                    let msg = 'No se pudo guardar la información.';
                    if (xhr.responseJSON && xhr.responseJSON.message) {
                        msg = xhr.responseJSON.message;
                    }
                    Swal.fire({ titleText: 'Error', text: msg, icon: 'error' });
                }
            });
        });

        // Eliminar
        $(document).on('click', '.btn-delete-cc', function() {
            const id = $(this).data('id');
            const code = $(this).data('code');
            const name = $(this).data('name');

            Swal.fire({
                title: '¿Está seguro de eliminar?',
                text: `El centro de costo "${code}" - ${name} será dado de baja.`,
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#dc3545',
                cancelButtonColor: '#6c757d',
                confirmButtonText: 'Sí, eliminar',
                cancelButtonText: 'Cancelar'
            }).then((result) => {
                if (result.isConfirmed) {
                    showLoader('Eliminando registro...');
                    $.ajax({
                        url: `<?= BASE_URL ?>/api/cost-centers/eliminar/${id}`,
                        type: 'POST',
                        data: {
                            csrf_token: '<?= $csrf_token ?>'
                        },
                        dataType: 'json',
                        success: function(response) {
                            hideLoader();
                            if (response.success) {
                                Swal.fire({
                                    icon: 'success',
                                    title: 'Eliminado',
                                    text: response.message,
                                    timer: 1500,
                                    showConfirmButton: false
                                }).then(() => {
                                    location.reload();
                                });
                            } else {
                                Swal.fire({ titleText: 'Error', text: response.message, icon: 'error' });
                            }
                        },
                        error: function(xhr) {
                            hideLoader();
                            let msg = 'No se pudo eliminar el registro.';
                            if (xhr.responseJSON && xhr.responseJSON.message) {
                                msg = xhr.responseJSON.message;
                            }
                            Swal.fire({ titleText: 'Error', text: msg, icon: 'error' });
                        }
                    });
                }
            });
        });
    });
</script>
