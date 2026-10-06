<div class="row mb-4">
    <div class="col-12 d-flex justify-content-between align-items-center">
        <div>
            <h5 class="fw-bold text-dark m-0"><i class="fa-solid fa-file-excel text-danger me-2"></i> Causales de Baja</h5>
            <p class="text-muted small m-0">Catálogo oficial de causales y motivos legales para la baja física y contable de bienes patrimoniales de EPS RIOJA.</p>
        </div>
    </div>
</div>

<div class="row">
    <div class="col-12">
        <div class="card border-0 shadow-sm rounded-4">
            <div class="card-header bg-white py-3 px-4 d-flex justify-content-between align-items-center border-0">
                <h6 class="fw-bold text-dark m-0"><i class="fa-solid fa-list-check me-2 text-secondary"></i> Listado de Causales de Baja (<?= count($reasons) ?>)</h6>
                <?php if (in_array('CATALOG_CREATE', $userPermissions) || in_array('CATALOG_EDIT', $userPermissions)): ?>
                    <button type="button" class="btn btn-primary rounded-3 btn-create-reason">
                        <i class="fa-solid fa-plus me-1"></i> Registrar Causal de Baja
                    </button>
                <?php endif; ?>
            </div>
            <div class="card-body pt-0 px-4">
                <div class="table-responsive">
                    <table class="table table-hover align-middle" id="reasonsTable" style="width:100%">
                        <thead class="table-light">
                            <tr>
                                <th style="width: 120px;">Código</th>
                                <th>Motivo / Denominación Legal</th>
                                <th style="width: 120px;">Correlativo</th>
                                <th class="text-center" style="width: 120px;">Estado</th>
                                <th class="text-center" style="width: 120px;">Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($reasons as $r): ?>
                                <tr id="reason_row_<?= $r['id'] ?>">
                                    <td class="fw-bold text-danger font-monospace"><?= htmlspecialchars($r['code']) ?></td>
                                    <td>
                                        <div class="fw-semibold text-dark"><?= htmlspecialchars($r['name']) ?></div>
                                    </td>
                                    <td>
                                        <span class="badge bg-light text-secondary border font-monospace"><?= htmlspecialchars($r['correlative'] ?: '-') ?></span>
                                    </td>
                                    <td class="text-center">
                                        <span class="badge py-1.5 px-2.5 rounded-pill fs-8 <?= $r['status'] == 1 ? 'bg-success text-success bg-opacity-10' : 'bg-danger text-danger bg-opacity-10' ?>">
                                            <?= $r['status'] == 1 ? 'Activo' : 'Inactivo' ?>
                                        </span>
                                    </td>
                                    <td class="text-center">
                                        <div class="d-flex justify-content-center gap-1">
                                            <?php if (in_array('CATALOG_EDIT', $userPermissions)): ?>
                                                <button type="button" class="btn btn-sm btn-light text-primary rounded-3 btn-edit-reason" data-id="<?= $r['id'] ?>" title="Editar">
                                                    <i class="fa-solid fa-pen"></i>
                                                </button>
                                            <?php endif; ?>
                                            <?php if (in_array('CATALOG_DELETE', $userPermissions)): ?>
                                                <button type="button" class="btn btn-sm btn-light text-danger rounded-3 btn-delete-reason" data-id="<?= $r['id'] ?>" data-code="<?= htmlspecialchars($r['code']) ?>" data-name="<?= htmlspecialchars($r['name']) ?>" title="Eliminar">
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
   MODAL PARA CAUSALES DE BAJA (REGISTRAR / EDITAR)
   ========================================================================== -->
<div class="modal fade" id="reasonModal" tabindex="-1" aria-labelledby="reasonModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-4">
            <div class="modal-header border-bottom py-3 px-4">
                <h6 class="modal-title fw-bold text-dark m-0" id="reasonModalLabel"><i class="fa-solid fa-file-excel text-danger me-2"></i> Registrar Causal de Baja</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="reasonForm" autocomplete="off">
                <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                <div class="modal-body p-4">
                    <div class="mb-3">
                        <label for="reason_code" class="form-label small fw-semibold text-secondary">Código de Causal (2-5 letras) <span class="text-danger">*</span></label>
                        <input type="text" class="form-control rounded-3 font-monospace text-uppercase" id="reason_code" name="code" placeholder="Ej. OB, RO, PE" maxlength="10" required>
                    </div>
                    <div class="mb-3">
                        <label for="reason_name" class="form-label small fw-semibold text-secondary">Motivo / Denominación Legal <span class="text-danger">*</span></label>
                        <input type="text" class="form-control rounded-3 text-uppercase" id="reason_name" name="name" placeholder="Ej. OBSOLESCENCIA TÉCNICA" required>
                    </div>
                    <div class="mb-3">
                        <label for="reason_correlative" class="form-label small fw-semibold text-secondary">Correlativo / Código Origen</label>
                        <input type="text" class="form-control rounded-3 font-monospace" id="reason_correlative" name="correlative" placeholder="Ej. 10">
                    </div>
                    <div>
                        <label for="reason_status" class="form-label small fw-semibold text-secondary">Estado</label>
                        <select class="form-select rounded-3" id="reason_status" name="status">
                            <option value="1">Activo</option>
                            <option value="0">Inactivo</option>
                        </select>
                    </div>
                </div>
                <div class="modal-footer border-top bg-light py-3 px-4 rounded-bottom-4">
                    <button type="button" class="btn btn-outline-secondary rounded-3" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary rounded-3 px-4" id="btnSaveReason">
                        <i class="fa-solid fa-floppy-disk me-2"></i> Guardar Causal
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
    document.addEventListener("DOMContentLoaded", function() {
        $('#reasonsTable').DataTable({
            language: {
                url: 'https://cdn.datatables.net/plug-ins/1.13.4/i18n/es-ES.json'
            },
            order: [[0, 'asc']]
        });

        const reasonModal = new bootstrap.Modal(document.getElementById('reasonModal'));
        const reasonForm = document.getElementById('reasonForm');
        let actionUrl = '';

        // Registrar
        $(document).on('click', '.btn-create-reason', function() {
            document.getElementById('reasonModalLabel').innerHTML = '<i class="fa-solid fa-file-excel text-danger me-2"></i> Registrar Causal de Baja';
            reasonForm.reset();
            document.getElementById('reason_status').value = "1";
            actionUrl = `<?= BASE_URL ?>/api/discharge-reasons/guardar`;
            reasonModal.show();
        });

        // Editar
        $(document).on('click', '.btn-edit-reason', function() {
            const id = $(this).data('id');
            document.getElementById('reasonModalLabel').innerHTML = '<i class="fa-solid fa-pen text-primary me-2"></i> Editar Causal de Baja';
            reasonForm.reset();

            showLoader('Obteniendo información...');

            $.ajax({
                url: `<?= BASE_URL ?>/api/discharge-reasons/detalle/${id}`,
                type: 'GET',
                dataType: 'json',
                success: function(response) {
                    hideLoader();
                    if (response.success) {
                        const d = response.data;
                        document.getElementById('reason_code').value = d.code || '';
                        document.getElementById('reason_name').value = d.name || '';
                        document.getElementById('reason_correlative').value = d.correlative || '';
                        document.getElementById('reason_status').value = d.status ?? 1;

                        actionUrl = `<?= BASE_URL ?>/api/discharge-reasons/actualizar/${id}`;
                        reasonModal.show();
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
        reasonForm.addEventListener('submit', function(e) {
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
                        reasonModal.hide();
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
        $(document).on('click', '.btn-delete-reason', function() {
            const id = $(this).data('id');
            const code = $(this).data('code');
            const name = $(this).data('name');

            Swal.fire({
                title: '¿Está seguro de eliminar?',
                text: `La causal de baja "${code}" - ${name} será dada de baja.`,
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
                        url: `<?= BASE_URL ?>/api/discharge-reasons/eliminar/${id}`,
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
