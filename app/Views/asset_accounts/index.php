<?php /* Fase 8: catálogo administrativo de AVALON retirado del uso funcional de INVENT (ruta directa conservada; ver INFORME_FASE_8) */ ?>
<div class="alert alert-warning border small py-2 mb-3"><i class="fa-solid fa-triangle-exclamation me-1"></i> <strong>FUNCIONALIDAD ADMINISTRATIVA RETIRADA.</strong> Este catálogo pertenece a AVALON y ya no se utiliza en el registro, los reportes ni el dashboard de INVENT. Se conserva sólo como consulta hasta su retiro definitivo.</div>
<div class="row mb-4">
    <div class="col-12 d-flex justify-content-between align-items-center">
        <div>
            <h5 class="fw-bold text-dark m-0"><i class="fa-solid fa-calculator text-primary me-2"></i> Plan Contable Institucional (Cuentas 10 a 97)</h5>
            <p class="text-muted small m-0">Catálogo oficial completo del Plan de Cuentas (Elementos 1 al 9: Activo, Pasivo, Patrimonio, Gastos, Ingresos y Costos) de EPS RIOJA.</p>
        </div>
        <div class="text-end">
            <span class="badge bg-primary bg-opacity-10 text-primary py-2 px-3 rounded-pill fw-bold">
                <i class="fa-solid fa-database me-1"></i> Total en Catálogo: <?= number_format($totalAccounts) ?> cuentas
            </span>
        </div>
    </div>
</div>

<!-- Filtros Rápidos por Elemento Contable -->
<div class="row mb-3">
    <div class="col-12">
        <div class="card border-0 shadow-sm rounded-4 p-2 bg-light">
            <div class="d-flex flex-wrap gap-1 align-items-center">
                <span class="small fw-bold text-secondary me-2 ms-2"><i class="fa-solid fa-filter me-1"></i> Elemento:</span>
                <button type="button" class="btn btn-sm rounded-pill px-3 btn-elem-filter <?= $selectedElement === '3' ? 'btn-primary shadow-sm' : 'btn-white bg-white text-dark border' ?>" data-element="3">
                    <strong>Elem 3</strong> - Activo Inmovilizado
                </button>
                <button type="button" class="btn btn-sm rounded-pill px-3 btn-elem-filter <?= $selectedElement === '6' ? 'btn-primary shadow-sm' : 'btn-white bg-white text-dark border' ?>" data-element="6">
                    <strong>Elem 6</strong> - Gastos Naturaleza
                </button>
                <button type="button" class="btn btn-sm rounded-pill px-3 btn-elem-filter <?= $selectedElement === '9' ? 'btn-primary shadow-sm' : 'btn-white bg-white text-dark border' ?>" data-element="9">
                    <strong>Elem 9</strong> - Analítica / Costos
                </button>
                <button type="button" class="btn btn-sm rounded-pill px-3 btn-elem-filter <?= $selectedElement === '1' ? 'btn-primary shadow-sm' : 'btn-white bg-white text-dark border' ?>" data-element="1">
                    <strong>Elem 1</strong> - Disponible/Exigible
                </button>
                <button type="button" class="btn btn-sm rounded-pill px-3 btn-elem-filter <?= $selectedElement === '2' ? 'btn-primary shadow-sm' : 'btn-white bg-white text-dark border' ?>" data-element="2">
                    <strong>Elem 2</strong> - Realizable
                </button>
                <button type="button" class="btn btn-sm rounded-pill px-3 btn-elem-filter <?= $selectedElement === '4' ? 'btn-primary shadow-sm' : 'btn-white bg-white text-dark border' ?>" data-element="4">
                    <strong>Elem 4</strong> - Pasivo
                </button>
                <button type="button" class="btn btn-sm rounded-pill px-3 btn-elem-filter <?= $selectedElement === '5' ? 'btn-primary shadow-sm' : 'btn-white bg-white text-dark border' ?>" data-element="5">
                    <strong>Elem 5</strong> - Patrimonio
                </button>
                <button type="button" class="btn btn-sm rounded-pill px-3 btn-elem-filter <?= $selectedElement === '7' ? 'btn-primary shadow-sm' : 'btn-white bg-white text-dark border' ?>" data-element="7">
                    <strong>Elem 7</strong> - Ingresos
                </button>
                <button type="button" class="btn btn-sm rounded-pill px-3 btn-elem-filter <?= $selectedElement === 'all' ? 'btn-primary shadow-sm' : 'btn-white bg-white text-dark border' ?>" data-element="all">
                    Todas las Cuentas
                </button>
            </div>
        </div>
    </div>
</div>

<div class="row">
    <div class="col-12">
        <div class="card border-0 shadow-sm rounded-4">
            <div class="card-header bg-white py-3 px-4 d-flex justify-content-between align-items-center border-0">
                <h6 class="fw-bold text-dark m-0">
                    <i class="fa-solid fa-list-check me-2 text-secondary"></i>
                    Maestro General de Cuentas Contables (Procesamiento en Servidor)
                </h6>
                <?php if (in_array('CATALOG_CREATE', $userPermissions) || in_array('CATALOG_EDIT', $userPermissions)): ?>
                    <button type="button" class="btn btn-primary rounded-3 btn-create-account">
                        <i class="fa-solid fa-plus me-1"></i> Registrar Cuenta Contable
                    </button>
                <?php endif; ?>
            </div>
            <div class="card-body pt-0 px-4">
                <div class="table-responsive">
                    <table class="table table-hover align-middle" id="accountsTable" style="width:100%">
                        <thead class="table-light">
                            <tr>
                                <th style="width: 130px;">Código Cuenta</th>
                                <th>Descripción de Cuenta</th>
                                <th style="width: 100px;">Elemento</th>
                                <th style="width: 110px;">Tipo</th>
                                <th class="text-center" style="width: 80px;">Saldo</th>
                                <th class="text-center" style="width: 100px;">Exige C.C.</th>
                                <th class="text-center" style="width: 80px;">Estado</th>
                                <th class="text-center" style="width: 100px;">Acciones</th>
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
   MODAL PARA CUENTAS CONTABLES (REGISTRAR / EDITAR)
   ========================================================================== -->
<div class="modal fade" id="accountModal" tabindex="-1" aria-labelledby="accountModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-4">
            <div class="modal-header border-bottom py-3 px-4">
                <h6 class="modal-title fw-bold text-dark m-0" id="accountModalLabel"><i class="fa-solid fa-calculator text-primary me-2"></i> Registrar Cuenta Contable</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="accountForm" autocomplete="off">
                <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                <div class="modal-body p-4">
                    <div class="row g-3">
                        <div class="col-md-5">
                            <label for="acc_code" class="form-label small fw-semibold text-secondary">Código de Cuenta <span class="text-danger">*</span></label>
                            <input type="text" class="form-control rounded-3 font-monospace" id="acc_code" name="code" placeholder="Ej. 331111101" required>
                        </div>
                        <div class="col-md-7">
                            <label for="acc_name" class="form-label small fw-semibold text-secondary">Descripción de la Cuenta <span class="text-danger">*</span></label>
                            <input type="text" class="form-control rounded-3" id="acc_name" name="name" placeholder="Ej. Terrenos Urbanos" required>
                        </div>

                        <div class="col-md-4">
                            <label for="acc_element" class="form-label small fw-semibold text-secondary">Elemento (1 al 9)</label>
                            <select class="form-select rounded-3" id="acc_element" name="element">
                                <option value="1">1 - Activo disponible y exigible</option>
                                <option value="2">2 - Activo realizable</option>
                                <option value="3" selected>3 - Activo inmovilizado</option>
                                <option value="4">4 - Pasivo</option>
                                <option value="5">5 - Patrimonio neto</option>
                                <option value="6">6 - Gastos por naturaleza</option>
                                <option value="7">7 - Ingresos</option>
                                <option value="8">8 - Saldos intermediarios</option>
                                <option value="9">9 - Contabilidad analítica / Costos</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label for="acc_parent_code" class="form-label small fw-semibold text-secondary">Cuenta Padre (Prefijo)</label>
                            <input type="text" class="form-control rounded-3 font-monospace" id="acc_parent_code" name="parent_code" placeholder="Ej. 331111">
                        </div>
                        <div class="col-md-4">
                            <label for="acc_account_type" class="form-label small fw-semibold text-secondary">Tipo de Cuenta</label>
                            <select class="form-select rounded-3" id="acc_account_type" name="account_type">
                                <option value="Movimiento">Movimiento</option>
                                <option value="Título">Título</option>
                            </select>
                        </div>

                        <div class="col-md-4">
                            <label for="acc_balance_type" class="form-label small fw-semibold text-secondary">Naturaleza de Saldo</label>
                            <select class="form-select rounded-3" id="acc_balance_type" name="balance_type">
                                <option value="D">D - Deudor</option>
                                <option value="H">H - Acreedor</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label for="acc_requires_cost_center" class="form-label small fw-semibold text-secondary">¿Exige Centro de Costo?</label>
                            <select class="form-select rounded-3" id="acc_requires_cost_center" name="requires_cost_center">
                                <option value="No">No</option>
                                <option value="Sí">Sí</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label for="acc_status" class="form-label small fw-semibold text-secondary">Estado</label>
                            <select class="form-select rounded-3" id="acc_status" name="status">
                                <option value="1">Activo</option>
                                <option value="0">Inactivo</option>
                            </select>
                        </div>
                    </div>
                </div>
                <div class="modal-footer border-top bg-light py-3 px-4 rounded-bottom-4">
                    <button type="button" class="btn btn-outline-secondary rounded-3" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary rounded-3 px-4" id="btnSaveAccount">
                        <i class="fa-solid fa-floppy-disk me-2"></i> Guardar Cuenta Contable
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
    document.addEventListener("DOMContentLoaded", function() {
        let currentElement = '<?= htmlspecialchars($selectedElement) ?>';

        const accountsTable = $('#accountsTable').DataTable({
            processing: true,
            serverSide: true,
            ajax: {
                url: `<?= BASE_URL ?>/api/asset-accounts/datatable`,
                type: 'POST',
                data: function(d) {
                    d.element = currentElement;
                    d.csrf_token = '<?= $csrf_token ?>';
                }
            },
            columns: [
                { data: 'code', className: 'fw-bold text-primary font-monospace' },
                { data: 'name_formatted' },
                { data: 'element_badge' },
                { data: 'type_badge' },
                { data: 'balance_badge', className: 'text-center' },
                { data: 'cc_badge', className: 'text-center' },
                { data: 'status_badge', className: 'text-center' },
                { data: 'actions', className: 'text-center', orderable: false, searchable: false }
            ],
            order: [[0, 'asc']],
            pageLength: 25,
            lengthMenu: [10, 25, 50, 100],
            language: {
                url: 'https://cdn.datatables.net/plug-ins/1.13.4/i18n/es-ES.json'
            }
        });

        // Filtrado dinámico por elemento contable sin recargar página
        $('.btn-elem-filter').on('click', function(e) {
            e.preventDefault();
            $('.btn-elem-filter').removeClass('btn-primary shadow-sm').addClass('btn-white bg-white text-dark border');
            $(this).removeClass('btn-white bg-white text-dark border').addClass('btn-primary shadow-sm');
            currentElement = $(this).data('element');
            accountsTable.ajax.reload();
        });

        const accountModal = new bootstrap.Modal(document.getElementById('accountModal'));
        const accountForm = document.getElementById('accountForm');
        let actionUrl = '';

        // Registrar
        $(document).on('click', '.btn-create-account', function() {
            document.getElementById('accountModalLabel').innerHTML = '<i class="fa-solid fa-calculator text-primary me-2"></i> Registrar Cuenta Contable';
            accountForm.reset();
            document.getElementById('acc_status').value = "1";
            document.getElementById('acc_element').value = "3";
            actionUrl = `<?= BASE_URL ?>/api/asset-accounts/guardar`;
            accountModal.show();
        });

        // Editar
        $(document).on('click', '.btn-edit-account', function() {
            const id = $(this).data('id');
            document.getElementById('accountModalLabel').innerHTML = '<i class="fa-solid fa-pen text-primary me-2"></i> Editar Cuenta Contable';
            accountForm.reset();

            showLoader('Obteniendo información...');

            $.ajax({
                url: `<?= BASE_URL ?>/api/asset-accounts/detalle/${id}`,
                type: 'GET',
                dataType: 'json',
                success: function(response) {
                    hideLoader();
                    if (response.success) {
                        const d = response.data;
                        document.getElementById('acc_code').value = d.code || '';
                        document.getElementById('acc_name').value = d.name || '';
                        document.getElementById('acc_element').value = d.element || '3';
                        document.getElementById('acc_parent_code').value = d.parent_code || '';
                        document.getElementById('acc_account_type').value = d.account_type || 'Movimiento';
                        document.getElementById('acc_balance_type').value = d.balance_type || 'D';
                        document.getElementById('acc_requires_cost_center').value = d.requires_cost_center || 'No';
                        document.getElementById('acc_status').value = d.status ?? 1;

                        actionUrl = `<?= BASE_URL ?>/api/asset-accounts/actualizar/${id}`;
                        accountModal.show();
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
        accountForm.addEventListener('submit', function(e) {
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
                        accountModal.hide();
                        Swal.fire({
                            icon: 'success',
                            title: '¡Operación Exitosa!',
                            text: response.message,
                            timer: 1500,
                            showConfirmButton: false
                        });
                        accountsTable.ajax.reload(null, false);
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
        $(document).on('click', '.btn-delete-account', function() {
            const id = $(this).data('id');
            const code = $(this).data('code');
            const name = $(this).data('name');

            Swal.fire({
                title: '¿Está seguro de eliminar?',
                text: `La cuenta "${code}" - ${name} será dada de baja.`,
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
                        url: `<?= BASE_URL ?>/api/asset-accounts/eliminar/${id}`,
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
                                });
                                accountsTable.ajax.reload(null, false);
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
