<?php
/** Panel web · Campañas de inventario: listado con indicadores reales, creación y acceso al detalle */
$h = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
?>
<div class="row mb-4">
    <div class="col-12 d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div>
            <h5 class="fw-bold text-dark m-0"><i class="fa-solid fa-calendar-check text-primary me-2"></i> Campañas de inventario</h5>
            <p class="text-muted small m-0">Planifique cada campaña y distribuya sus bienes entre los responsables que inventariarán desde la app Invent EPS.</p>
        </div>
        <div class="d-flex gap-2">
            <a href="<?= BASE_URL ?>/inventario" class="btn btn-outline-secondary rounded-3"><i class="fa-solid fa-qrcode me-1"></i> Toma de inventario</a>
            <?php if ($canManage): ?>
                <button type="button" class="btn btn-primary rounded-3" id="btnNewCampaign"><i class="fa-solid fa-plus me-1"></i> Nueva campaña</button>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php if (!$assignmentsAvailable): ?>
    <div class="alert alert-warning rounded-4 small" id="assignmentsUnavailable">
        <i class="fa-solid fa-triangle-exclamation me-1"></i> La asignación de bienes a la app móvil no está habilitada en este servidor (faltan las migraciones 014 y 015). Las campañas y su avance de verificación se consultan y gestionan igual.
    </div>
<?php endif; ?>

<div class="card border-0 shadow-sm rounded-4">
    <div class="card-body px-4 py-3">
        <div class="row g-2 mb-3">
            <div class="col-md-3">
                <label for="fStatus" class="form-label small fw-semibold text-secondary">Estado</label>
                <select class="form-select rounded-3" id="fStatus">
                    <option value="">Todas</option>
                    <option value="ABIERTA">Abiertas</option>
                    <option value="CERRADA">Cerradas</option>
                </select>
            </div>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle" id="campaignsTable" style="width:100%">
                <thead class="table-light">
                    <tr>
                        <th>Año</th><th>Campaña</th><th>Periodo</th><th class="text-center">Estado</th>
                        <th class="text-center">Bienes</th><th class="text-center">Verificados</th>
                        <th class="text-center">Asignados</th><th class="text-center">Sin asignar</th><th class="text-center">Responsables</th>
                        <th class="text-center" style="width:130px">Acciones</th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
    </div>
</div>

<?php if ($canManage): ?>
<div class="modal fade" id="campaignModal" tabindex="-1" aria-labelledby="campaignModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-4">
            <div class="modal-header border-bottom py-3 px-4">
                <h6 class="modal-title fw-bold text-dark m-0" id="campaignModalLabel">Nueva campaña</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <form id="campaignForm" autocomplete="off">
                <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                <div class="modal-body p-4">
                    <div class="row g-3">
                        <div class="col-4" id="yearBlock">
                            <label for="cYear" class="form-label small fw-semibold text-secondary">Año <span class="text-danger">*</span></label>
                            <input type="text" class="form-control rounded-3" id="cYear" name="year" inputmode="numeric" maxlength="4" pattern="\d{4}">
                        </div>
                        <div class="col-8" id="titleBlock">
                            <label for="cTitle" class="form-label small fw-semibold text-secondary">Título</label>
                            <input type="text" class="form-control rounded-3" id="cTitle" name="title" maxlength="150" placeholder="Inventario Físico Anual (año)">
                        </div>
                        <div class="col-12">
                            <label for="cDescription" class="form-label small fw-semibold text-secondary">Descripción</label>
                            <textarea class="form-control rounded-3" id="cDescription" name="description" rows="2"></textarea>
                        </div>
                        <div class="col-6">
                            <label for="cStart" class="form-label small fw-semibold text-secondary">Inicio <span class="text-danger">*</span></label>
                            <input type="date" class="form-control rounded-3" id="cStart" name="start_date">
                        </div>
                        <div class="col-6">
                            <label for="cEnd" class="form-label small fw-semibold text-secondary">Fin</label>
                            <input type="date" class="form-control rounded-3" id="cEnd" name="end_date">
                        </div>
                    </div>
                    <div class="form-text mt-2">Una campaña por año. Nace ABIERTA; al cerrarla queda como información histórica de sólo consulta.</div>
                </div>
                <div class="modal-footer border-top bg-light py-3 px-4 rounded-bottom-4">
                    <button type="button" class="btn btn-outline-secondary rounded-3" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary rounded-3 px-4"><i class="fa-solid fa-floppy-disk me-2"></i> Guardar</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<script>
    document.addEventListener("DOMContentLoaded", function() {
        const base = `<?= BASE_URL ?>`;
        const csrf = <?= json_encode($csrf_token) ?>;
        const canManage = <?= json_encode((bool)$canManage) ?>;
        const esc = (v) => $('<div>').text(v == null ? '' : String(v)).html();
        // Bootstrap ignora hide() durante la animación de apertura: en ese caso se cierra al terminar de abrirse
        const hideModal = (m) => { if (m._isTransitioning) { m._element.addEventListener('shown.bs.modal', () => m.hide(), { once: true }); } else { m.hide(); } };
        const num = (v) => v == null ? '<span class="text-muted">—</span>' : v;
        const fail = (xhr, def) => Swal.fire({ titleText: 'Error', text: (xhr.responseJSON && xhr.responseJSON.message) || def, icon: 'error' });
        let rows = {};

        const table = $('#campaignsTable').DataTable({
            language: window.DT_ES,
            order: [[0, 'desc']],
            ajax: { url: `${base}/api/inventario/campanas`, dataSrc: (r) => { rows = {}; (r.data.campaigns || []).forEach(c => rows[c.id] = c); return r.data.campaigns || []; } },
            columns: [
                { data: 'year' },
                { data: 'title', render: (d, t, c) => `<a href="${base}/inventario/campanas/${c.id}" class="fw-semibold text-decoration-none">${esc(d)}</a>` + (c.description ? `<br><span class="small text-muted">${esc(c.description)}</span>` : '') },
                { data: 'start_date', render: (d, t, c) => `${esc(d)}${c.end_date ? ' → ' + esc(c.end_date) : ''}` },
                { data: 'status', className: 'text-center', render: (d, t) => {
                    const label = d === 'OPEN' ? 'ABIERTA' : 'CERRADA';
                    return t === 'display' ? `<span class="badge rounded-pill ${d === 'OPEN' ? 'bg-success text-success' : 'bg-secondary text-secondary'} bg-opacity-10">${label}</span>` : label;
                } },
                { data: 'total', className: 'text-center' },
                { data: 'verified', className: 'text-center', render: (d, t, c) => `${d} <span class="small text-muted">(${c.progress_pct}%)</span>` },
                { data: 'assigned', className: 'text-center', render: num },
                { data: 'pending_assignment', className: 'text-center', render: num },
                { data: 'responsibles', className: 'text-center', render: num },
                { data: null, orderable: false, className: 'text-center', render: (d, t, c) => `<div class="d-flex justify-content-center gap-1">
                    <a href="${base}/inventario/campanas/${c.id}" class="btn btn-sm btn-light text-primary rounded-3" title="Detalle"><i class="fa-solid fa-eye"></i></a>
                    ${canManage && c.status === 'OPEN' && c.assigned !== null ? `<a href="${base}/inventario/asignaciones?campaign_id=${c.id}" class="btn btn-sm btn-light text-success rounded-3 btn-assign" title="Asignar bienes"><i class="fa-solid fa-people-arrows"></i></a>` : ''}
                    ${canManage && c.status === 'OPEN' ? `<button type="button" class="btn btn-sm btn-light text-secondary rounded-3 btn-edit" data-id="${c.id}" title="Editar"><i class="fa-solid fa-pen"></i></button>
                    <button type="button" class="btn btn-sm btn-light text-danger rounded-3 btn-close-campaign" data-id="${c.id}" title="Cerrar"><i class="fa-solid fa-lock"></i></button>` : ''}</div>` },
            ],
        });
        $('#fStatus').on('change', function() { table.column(3).search(this.value ? '^' + this.value + '$' : '', true, false).draw(); });

        if (!canManage) return;
        const modal = new bootstrap.Modal(document.getElementById('campaignModal'));
        let editId = 0;
        $('#btnNewCampaign').on('click', function() {
            editId = 0;
            document.getElementById('campaignForm').reset();
            $('#cYear').prop('disabled', false).val(new Date().getFullYear());
            $('#cStart').val(new Date().toISOString().slice(0, 10));
            $('#campaignModalLabel').text('Nueva campaña');
            modal.show();
        });
        $(document).on('click', '.btn-edit', function() {
            const c = rows[$(this).data('id')];
            editId = c.id;
            $('#cYear').prop('disabled', true).val(c.year);
            $('#cTitle').val(c.title);
            $('#cDescription').val(c.description || '');
            $('#cStart').val(c.start_date);
            $('#cEnd').val(c.end_date || '');
            $('#campaignModalLabel').text(`Editar campaña ${c.year}`);
            modal.show();
        });
        $('#campaignForm').on('submit', function(e) {
            e.preventDefault();
            const url = editId ? `${base}/api/inventario/campana/actualizar/${editId}` : `${base}/api/inventario/campana/crear`;
            showLoader('Guardando...');
            $.ajax({ url, type: 'POST', data: $(this).serialize(), dataType: 'json',
                success: function(r) {
                    hideLoader();
                    hideModal(modal);
                    table.ajax.reload(null, false);
                    const id = editId || (r.data && r.data.campaign_id);
                    Swal.fire({ icon: 'success', title: 'Operación exitosa', text: r.message, showCancelButton: !editId,
                        confirmButtonText: editId ? 'Aceptar' : 'Ir al detalle para asignar', cancelButtonText: 'Quedarme aquí' })
                        .then((res) => { if (!editId && res.isConfirmed && id) location.href = `${base}/inventario/campanas/${id}`; });
                },
                error: function(xhr) { hideLoader(); fail(xhr, 'No se pudo guardar la campaña.'); }
            });
        });
        $(document).on('click', '.btn-close-campaign', function() { closeCampaign(rows[$(this).data('id')], false); });
        function closeCampaign(c, confirmPending) {
            const go = () => {
                showLoader('Cerrando...');
                $.ajax({ url: `${base}/api/inventario/campana/cerrar/${c.id}`, type: 'POST', dataType: 'json', data: { csrf_token: csrf, confirm_pending: confirmPending ? '1' : '0' },
                    success: function(r) { hideLoader(); table.ajax.reload(null, false); Swal.fire({ icon: 'success', text: r.message }); },
                    error: function(xhr) {
                        hideLoader();
                        if (xhr.status === 409 && xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.requires_confirmation) {
                            Swal.fire({ icon: 'warning', title: 'Quedan bienes sin verificar', text: xhr.responseJSON.message, showCancelButton: true,
                                confirmButtonText: 'Cerrar de todos modos', cancelButtonText: 'Cancelar', confirmButtonColor: '#dc3545' })
                                .then((res) => { if (res.isConfirmed) closeCampaign(c, true); });
                            return;
                        }
                        fail(xhr, 'No se pudo cerrar la campaña.');
                    }
                });
            };
            if (confirmPending) { go(); return; }
            Swal.fire({ icon: 'question', title: `¿Cerrar la campaña ${c.year}?`, text: 'Una campaña cerrada no admite verificaciones, asignaciones ni cambios.',
                showCancelButton: true, confirmButtonText: 'Cerrar campaña', cancelButtonText: 'Cancelar', confirmButtonColor: '#dc3545' }).then((res) => { if (res.isConfirmed) go(); });
        }
    });
</script>
