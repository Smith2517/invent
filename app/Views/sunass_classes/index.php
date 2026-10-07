<?php /* Fase 8: catálogo administrativo de AVALON retirado del uso funcional de INVENT (ruta directa conservada; ver INFORME_FASE_8) */ ?>
<div class="alert alert-warning border small py-2 mb-3"><i class="fa-solid fa-triangle-exclamation me-1"></i> <strong>FUNCIONALIDAD ADMINISTRATIVA RETIRADA.</strong> Este catálogo pertenece a AVALON y ya no se utiliza en el registro, los reportes ni el dashboard de INVENT. Se conserva sólo como consulta hasta su retiro definitivo.</div>
<div class="row mb-4">
    <div class="col-12 d-flex justify-content-between align-items-center">
        <div>
            <h5 class="fw-bold text-dark m-0"><i class="fa-solid fa-water text-primary me-2"></i> Clases SUNASS</h5>
            <p class="text-muted small m-0">Clasificación técnica y regulatoria de la Superintendencia Nacional de Servicios de Saneamiento (SUNASS) para bienes patrimoniales.</p>
        </div>
    </div>
</div>

<div class="row">
    <div class="col-12">
        <div class="card border-0 shadow-sm rounded-4">
            <div class="card-header bg-white py-3 px-4 d-flex justify-content-between align-items-center border-0">
                <h6 class="fw-bold text-dark m-0"><i class="fa-solid fa-list-check me-2 text-secondary"></i> Catálogo de Clases SUNASS (<?= count($classes) ?>)</h6>
                <?php if (in_array('CATALOG_CREATE', $userPermissions) || in_array('CATALOG_EDIT', $userPermissions)): ?>
                    <button type="button" class="btn btn-primary rounded-3 btn-create-sunass">
                        <i class="fa-solid fa-plus me-1"></i> Registrar Clase SUNASS
                    </button>
                <?php endif; ?>
            </div>
            <div class="card-body pt-0 px-4">
                <div class="table-responsive">
                    <table class="table table-hover align-middle" id="sunassTable" style="width:100%">
                        <thead class="table-light">
                            <tr>
                                <th style="width: 120px;">Código</th>
                                <th>Denominación de la Clase SUNASS</th>
                                <th class="text-center" style="width: 120px;">En Uso</th>
                                <th class="text-center" style="width: 120px;">Estado</th>
                                <th class="text-center" style="width: 120px;">Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($classes as $cl): ?>
                                <tr id="sunass_row_<?= $cl['id'] ?>">
                                    <td class="fw-bold text-primary font-monospace"><?= htmlspecialchars($cl['code']) ?></td>
                                    <td>
                                        <div class="fw-semibold text-dark"><?= htmlspecialchars($cl['name']) ?></div>
                                    </td>
                                    <td class="text-center">
                                        <?php if ($cl['is_in_use'] == 1): ?>
                                            <span class="badge bg-info-subtle text-info border border-info-subtle px-2.5 py-1 rounded-pill">Sí</span>
                                        <?php else: ?>
                                            <span class="badge bg-light text-muted border px-2.5 py-1 rounded-pill">No</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-center">
                                        <span class="badge py-1.5 px-2.5 rounded-pill fs-8 <?= $cl['status'] == 1 ? 'bg-success text-success bg-opacity-10' : 'bg-danger text-danger bg-opacity-10' ?>">
                                            <?= $cl['status'] == 1 ? 'Activo' : 'Inactivo' ?>
                                        </span>
                                    </td>
                                    <td class="text-center">
                                        <div class="d-flex justify-content-center gap-1">
                                            <?php if (in_array('CATALOG_EDIT', $userPermissions)): ?>
                                                <button type="button" class="btn btn-sm btn-light text-primary rounded-3 btn-edit-sunass" data-id="<?= $cl['id'] ?>" title="Editar">
                                                    <i class="fa-solid fa-pen"></i>
                                                </button>
                                            <?php endif; ?>
                                            <?php if (in_array('CATALOG_DELETE', $userPermissions)): ?>
                                                <button type="button" class="btn btn-sm btn-light text-danger rounded-3 btn-delete-sunass" data-id="<?= $cl['id'] ?>" data-code="<?= htmlspecialchars($cl['code']) ?>" data-name="<?= htmlspecialchars($cl['name']) ?>" title="Eliminar">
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
   MODAL PARA CLASES SUNASS (REGISTRAR / EDITAR)
   ========================================================================== -->
<div class="modal fade" id="sunassModal" tabindex="-1" aria-labelledby="sunassModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-4">
            <div class="modal-header border-bottom py-3 px-4">
                <h6 class="modal-title fw-bold text-dark m-0" id="sunassModalLabel"><i class="fa-solid fa-water text-primary me-2"></i> Registrar Clase SUNASS</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="sunassForm" autocomplete="off">
                <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                <div class="modal-body p-4">
                    <div class="mb-3">
                        <label for="sunass_code" class="form-label small fw-semibold text-secondary">Código de Clase SUNASS <span class="text-danger">*</span></label>
                        <input type="text" class="form-control rounded-3 font-monospace" id="sunass_code" name="code" placeholder="Ej. 1" required>
                    </div>
                    <div class="mb-3">
                        <label for="sunass_name" class="form-label small fw-semibold text-secondary">Denominación / Descripción <span class="text-danger">*</span></label>
                        <input type="text" class="form-control rounded-3" id="sunass_name" name="name" placeholder="Ej. CAPTACION DE AGUA CRUDA" required>
                    </div>
                    <div>
                        <label for="sunass_status" class="form-label small fw-semibold text-secondary">Estado</label>
                        <select class="form-select rounded-3" id="sunass_status" name="status">
                            <option value="1">Activo</option>
                            <option value="0">Inactivo</option>
                        </select>
                    </div>
                </div>
                <div class="modal-footer border-top bg-light py-3 px-4 rounded-bottom-4">
                    <button type="button" class="btn btn-outline-secondary rounded-3" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary rounded-3 px-4" id="btnSaveSunass">
                        <i class="fa-solid fa-floppy-disk me-2"></i> Guardar Clase SUNASS
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
    document.addEventListener("DOMContentLoaded", function() {
        $('#sunassTable').DataTable({
            language: {
                url: 'https://cdn.datatables.net/plug-ins/1.13.4/i18n/es-ES.json'
            },
            order: [[0, 'asc']]
        });

        const sunassModal = new bootstrap.Modal(document.getElementById('sunassModal'));
        const sunassForm = document.getElementById('sunassForm');
        let actionUrl = '';

        // Registrar
        $(document).on('click', '.btn-create-sunass', function() {
            document.getElementById('sunassModalLabel').innerHTML = '<i class="fa-solid fa-water text-primary me-2"></i> Registrar Clase SUNASS';
            sunassForm.reset();
            document.getElementById('sunass_status').value = "1";
            actionUrl = `<?= BASE_URL ?>/api/sunass-classes/guardar`;
            sunassModal.show();
        });

        // Editar
        $(document).on('click', '.btn-edit-sunass', function() {
            const id = $(this).data('id');
            document.getElementById('sunassModalLabel').innerHTML = '<i class="fa-solid fa-pen text-primary me-2"></i> Editar Clase SUNASS';
            sunassForm.reset();

            showLoader('Obteniendo información...');

            $.ajax({
                url: `<?= BASE_URL ?>/api/sunass-classes/detalle/${id}`,
                type: 'GET',
                dataType: 'json',
                success: function(response) {
                    hideLoader();
                    if (response.success) {
                        const d = response.data;
                        document.getElementById('sunass_code').value = d.code || '';
                        document.getElementById('sunass_name').value = d.name || '';
                        document.getElementById('sunass_status').value = d.status ?? 1;

                        actionUrl = `<?= BASE_URL ?>/api/sunass-classes/actualizar/${id}`;
                        sunassModal.show();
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
        sunassForm.addEventListener('submit', function(e) {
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
                        sunassModal.hide();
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
        $(document).on('click', '.btn-delete-sunass', function() {
            const id = $(this).data('id');
            const code = $(this).data('code');
            const name = $(this).data('name');

            Swal.fire({
                title: '¿Está seguro de eliminar?',
                text: `La clase SUNASS "${code}" - ${name} será dada de baja.`,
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
                        url: `<?= BASE_URL ?>/api/sunass-classes/eliminar/${id}`,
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
                                    title: 'Eliminada',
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
