<?php
/** Fase 8 · Vista común de los catálogos operativos simples (categorías de bienes, motivos de archivamiento) */
$route = $cfg['route'];
$hasDesc = $cfg['has_description'];
$canEdit = in_array('CATALOG_EDIT', $userPermissions);
$canDelete = in_array('CATALOG_DELETE', $userPermissions);
?>
<div class="row mb-4">
    <div class="col-12 d-flex justify-content-between align-items-center">
        <div>
            <h5 class="fw-bold text-dark m-0"><i class="fa-solid <?= htmlspecialchars($cfg['icon']) ?> text-primary me-2"></i> <?= htmlspecialchars($cfg['title']) ?></h5>
            <p class="text-muted small m-0"><?= htmlspecialchars($cfg['intro']) ?></p>
        </div>
    </div>
</div>

<div class="row">
    <div class="col-12">
        <div class="card border-0 shadow-sm rounded-4">
            <div class="card-header bg-white py-3 px-4 d-flex justify-content-between align-items-center border-0">
                <h6 class="fw-bold text-dark m-0"><i class="fa-solid fa-list-check me-2 text-secondary"></i> Registros (<?= count($items) ?>)</h6>
                <?php if (in_array('CATALOG_CREATE', $userPermissions) || $canEdit): ?>
                    <button type="button" class="btn btn-primary rounded-3 btn-create-item"><i class="fa-solid fa-plus me-1"></i> Registrar</button>
                <?php endif; ?>
            </div>
            <div class="card-body pt-0 px-4">
                <div class="table-responsive">
                    <table class="table table-hover align-middle" id="catalogTable" style="width:100%">
                        <thead class="table-light">
                            <tr>
                                <th style="width: 120px;">Código</th>
                                <th>Nombre</th>
                                <?php if ($hasDesc): ?><th>Descripción</th><?php endif; ?>
                                <th class="text-center" style="width: 110px;">Bienes</th>
                                <th class="text-center" style="width: 110px;">Estado</th>
                                <th class="text-center" style="width: 110px;">Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($items as $r): ?>
                                <tr>
                                    <td class="fw-bold text-primary font-monospace"><?= htmlspecialchars($r['code']) ?></td>
                                    <td class="fw-semibold text-dark"><?= htmlspecialchars($r['name']) ?></td>
                                    <?php if ($hasDesc): ?><td class="small text-muted"><?= htmlspecialchars($r['description'] ?? '') ?></td><?php endif; ?>
                                    <td class="text-center"><?= (int)$r['assets_count'] ?></td>
                                    <td class="text-center">
                                        <span class="badge py-1.5 px-2.5 rounded-pill fs-8 <?= $r['status'] == 1 ? 'bg-success text-success bg-opacity-10' : 'bg-danger text-danger bg-opacity-10' ?>"><?= $r['status'] == 1 ? 'Activo' : 'Inactivo' ?></span>
                                    </td>
                                    <td class="text-center">
                                        <div class="d-flex justify-content-center gap-1">
                                            <?php if ($canEdit): ?>
                                                <button type="button" class="btn btn-sm btn-light text-primary rounded-3 btn-edit-item" data-id="<?= (int)$r['id'] ?>" title="Editar"><i class="fa-solid fa-pen"></i></button>
                                            <?php endif; ?>
                                            <?php if ($canDelete): ?>
                                                <button type="button" class="btn btn-sm btn-light text-danger rounded-3 btn-delete-item" data-id="<?= (int)$r['id'] ?>" data-name="<?= htmlspecialchars($r['code'] . ' - ' . $r['name']) ?>" title="Eliminar"><i class="fa-solid fa-trash-can"></i></button>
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

<div class="modal fade" id="itemModal" tabindex="-1" aria-labelledby="itemModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-4">
            <div class="modal-header border-bottom py-3 px-4">
                <h6 class="modal-title fw-bold text-dark m-0" id="itemModalLabel"><?= htmlspecialchars($cfg['title']) ?></h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <form id="itemForm" autocomplete="off">
                <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                <div class="modal-body p-4">
                    <div class="mb-3">
                        <label for="item_code" class="form-label small fw-semibold text-secondary">Código <span class="text-danger">*</span></label>
                        <input type="text" class="form-control rounded-3 font-monospace text-uppercase" id="item_code" name="code" maxlength="20" required>
                    </div>
                    <div class="mb-3">
                        <label for="item_name" class="form-label small fw-semibold text-secondary">Nombre <span class="text-danger">*</span></label>
                        <input type="text" class="form-control rounded-3 text-uppercase" id="item_name" name="name" maxlength="<?= $route === 'asset-categories' ? 100 : 150 ?>" required>
                    </div>
                    <?php if ($hasDesc): ?>
                        <div class="mb-3">
                            <label for="item_description" class="form-label small fw-semibold text-secondary">Descripción</label>
                            <input type="text" class="form-control rounded-3" id="item_description" name="description" maxlength="255">
                        </div>
                    <?php endif; ?>
                    <div>
                        <label for="item_status" class="form-label small fw-semibold text-secondary">Estado</label>
                        <select class="form-select rounded-3" id="item_status" name="status">
                            <option value="1">Activo</option>
                            <option value="0">Inactivo</option>
                        </select>
                    </div>
                </div>
                <div class="modal-footer border-top bg-light py-3 px-4 rounded-bottom-4">
                    <button type="button" class="btn btn-outline-secondary rounded-3" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary rounded-3 px-4"><i class="fa-solid fa-floppy-disk me-2"></i> Guardar</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
    document.addEventListener("DOMContentLoaded", function() {
        const base = `<?= BASE_URL ?>/api/<?= $route ?>`;
        $('#catalogTable').DataTable({ language: { url: 'https://cdn.datatables.net/plug-ins/1.13.4/i18n/es-ES.json' }, order: [[1, 'asc']] });

        const modal = new bootstrap.Modal(document.getElementById('itemModal'));
        const form = document.getElementById('itemForm');
        let actionUrl = '';
        const fail = (xhr, def) => Swal.fire({ titleText: 'Error', text: (xhr.responseJSON && xhr.responseJSON.message) || def, icon: 'error' });
        const done = (response) => Swal.fire({ icon: 'success', title: 'Operación exitosa', text: response.message, timer: 1500, showConfirmButton: false }).then(() => location.reload());

        $(document).on('click', '.btn-create-item', function() {
            form.reset();
            document.getElementById('item_status').value = '1';
            actionUrl = `${base}/guardar`;
            modal.show();
        });

        $(document).on('click', '.btn-edit-item', function() {
            const id = $(this).data('id');
            form.reset();
            showLoader('Obteniendo información...');
            $.ajax({ url: `${base}/detalle/${id}`, type: 'GET', dataType: 'json',
                success: function(response) {
                    hideLoader();
                    const d = response.data || {};
                    document.getElementById('item_code').value = d.code || '';
                    document.getElementById('item_name').value = d.name || '';
                    const desc = document.getElementById('item_description');
                    if (desc) desc.value = d.description || '';
                    document.getElementById('item_status').value = d.status ?? 1;
                    actionUrl = `${base}/actualizar/${id}`;
                    modal.show();
                },
                error: function(xhr) { hideLoader(); fail(xhr, 'No se pudo cargar la información.'); }
            });
        });

        form.addEventListener('submit', function(e) {
            e.preventDefault();
            showLoader('Guardando...');
            $.ajax({ url: actionUrl, type: 'POST', data: $(this).serialize(), dataType: 'json',
                success: function(response) { hideLoader(); modal.hide(); done(response); },
                error: function(xhr) { hideLoader(); fail(xhr, 'No se pudo guardar la información.'); }
            });
        });

        $(document).on('click', '.btn-delete-item', function() {
            const id = $(this).data('id');
            Swal.fire({ title: '¿Eliminar el registro?', text: String($(this).data('name')), icon: 'warning', showCancelButton: true,
                confirmButtonColor: '#dc3545', confirmButtonText: 'Sí, eliminar', cancelButtonText: 'Cancelar'
            }).then((result) => {
                if (!result.isConfirmed) return;
                showLoader('Eliminando...');
                $.ajax({ url: `${base}/eliminar/${id}`, type: 'POST', data: { csrf_token: '<?= $csrf_token ?>' }, dataType: 'json',
                    success: function(response) { hideLoader(); done(response); },
                    error: function(xhr) { hideLoader(); fail(xhr, 'No se pudo eliminar el registro.'); }
                });
            });
        });
    });
</script>
