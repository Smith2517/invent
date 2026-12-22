<?php
/**
 * Panel web · Detalle de campaña: datos, avance de verificación, responsables y asignación EXCLUSIVA de bienes
 * (un bien, un responsable por campaña). La asignación sólo restringe la app móvil.
 */
$canManage = in_array('INVENTORY_CREATE', $userPermissions);
$h = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$isOpen = $campaign && $campaign['status'] === 'OPEN';
$focusAssign = !empty($focusAssign);
$st = $stats ?? ['total_assets' => 0, 'verified_count' => 0, 'pending_count' => 0, 'progress_pct' => 0];
?>
<div class="row mb-4">
    <div class="col-12 d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div>
            <h5 class="fw-bold text-dark m-0"><i class="fa-solid fa-user-check text-primary me-2"></i> Campaña y asignaciones</h5>
            <p class="text-muted small m-0">Cada bien tiene como máximo un responsable por campaña. Cada responsable descarga en la app sólo sus bienes. No cambia el acceso web.</p>
        </div>
        <div class="d-flex gap-2">
            <?php if ($available && $canManage && $isOpen): ?>
                <a href="#assignCard" class="btn btn-primary rounded-3" id="btnGoAssign"><i class="fa-solid fa-people-arrows me-1"></i> Asignar bienes</a>
            <?php endif; ?>
            <a href="<?= BASE_URL ?>/inventario/campanas" class="btn btn-outline-secondary rounded-3"><i class="fa-solid fa-list me-1"></i> Campañas</a>
            <a href="<?= BASE_URL ?>/inventario" class="btn btn-outline-secondary rounded-3"><i class="fa-solid fa-qrcode me-1"></i> Toma de inventario</a>
        </div>
    </div>
</div>

<?php if (!$campaign): ?>
    <div class="alert alert-info rounded-4">No hay campañas registradas. Créelas desde <a href="<?= BASE_URL ?>/inventario/campanas">Campañas</a>.</div>
<?php return; endif; ?>

<!-- Datos de la campaña -->
<div class="card border-0 shadow-sm rounded-4 mb-4" id="campaignCard">
    <div class="card-body px-4 py-3">
        <div class="row g-3 align-items-center">
            <div class="col-md-5">
                <label for="campaign_id" class="form-label small fw-semibold text-secondary">Campaña</label>
                <select class="form-select rounded-3" id="campaign_id" onchange="location.href='<?= BASE_URL ?><?= $focusAssign ? '/inventario/asignaciones?campaign_id=' : '/inventario/campanas/' ?>' + this.value">
                    <?php foreach ($campaigns as $c): ?>
                        <option value="<?= (int)$c['id'] ?>" <?= (int)$c['id'] === $campaignId ? 'selected' : '' ?>>
                            <?= $h($c['year'] . ' · ' . $c['title']) ?> — <?= $c['status'] === 'OPEN' ? 'ABIERTA' : 'CERRADA' ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-5 small">
                <div><span class="badge rounded-pill <?= $isOpen ? 'bg-success text-success' : 'bg-secondary text-secondary' ?> bg-opacity-10" id="campaignStatus"><?= $isOpen ? 'ABIERTA' : 'CERRADA' ?></span>
                    <span class="fw-semibold ms-1" id="campaignTitle"><?= $h($campaign['title']) ?></span></div>
                <div class="text-muted" id="campaignPeriod">Del <?= $h($campaign['start_date']) ?><?= $campaign['end_date'] ? ' al ' . $h($campaign['end_date']) : '' ?></div>
                <div class="text-muted" id="campaignDescription"><?= $h($campaign['description'] ?? '') ?></div>
                <?php if (!$isOpen && $campaign['closed_at']): ?><div class="text-muted">Cerrada el <?= $h($campaign['closed_at']) ?></div><?php endif; ?>
            </div>
            <div class="col-md-2 text-md-end">
                <?php if ($canManage && $isOpen): ?>
                    <div class="d-flex gap-1 justify-content-md-end">
                        <button type="button" class="btn btn-sm btn-outline-primary rounded-3" id="btnEditCampaign"><i class="fa-solid fa-pen me-1"></i> Editar</button>
                        <button type="button" class="btn btn-sm btn-outline-danger rounded-3" id="btnCloseCampaign"><i class="fa-solid fa-lock me-1"></i> Cerrar</button>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Indicadores reales: verificación (inventory_verifications) y asignación (bienes distintos) -->
<?php $s = $summary ?? null; ?>
<div class="row g-3 mb-2" id="assignmentSummary">
    <?php foreach ([
        ['total', 'Bienes de la campaña', 'fa-boxes-stacked', 'primary', $st['total_assets']],
        ['verified', 'Verificados', 'fa-clipboard-check', 'success', $st['verified_count']],
        ['pending_verification', 'Pendientes de verificar', 'fa-hourglass-half', 'warning', $st['pending_count']],
        ['assigned', 'Asignados', 'fa-user-check', 'info', $s['assigned'] ?? null],
        ['pending', 'Sin asignar', 'fa-circle-exclamation', 'secondary', $s['pending'] ?? null],
        ['conflicts', 'Con más de un responsable', 'fa-triangle-exclamation', ($s['conflicts'] ?? 0) > 0 ? 'danger' : 'secondary', $s['conflicts'] ?? null],
    ] as [$key, $label, $icon, $tone, $value]): ?>
        <div class="col-6 col-lg-2">
            <div class="card border-0 shadow-sm rounded-4 h-100">
                <div class="card-body px-3 py-3">
                    <div class="small text-muted"><i class="fa-solid <?= $icon ?> text-<?= $tone ?> me-1"></i> <?= $label ?></div>
                    <div class="fs-4 fw-bold text-dark" data-summary="<?= $key ?>"><?= $value === null ? '—' : (int)$value ?></div>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
</div>
<div class="small text-muted mb-4" id="progressNote">
    Avance de verificación: <b data-summary="progress_pct"><?= $h($st['progress_pct']) ?></b>%. Un bien cuenta como verificado sólo cuando su verificación está registrada en el servidor
    (web o sincronizada desde el teléfono); descargarlo no cuenta.
    <?php if ($s): ?>Asignados ya verificados: <b data-summary="assigned_verified"><?= (int)$s['assigned_verified'] ?></b> · verificados sin responsable: <b data-summary="unassigned_verified"><?= (int)$s['unassigned_verified'] ?></b>.<?php endif; ?>
</div>
<div class="alert alert-danger rounded-4 small <?= ($s['conflicts'] ?? 0) > 0 ? '' : 'd-none' ?>" id="conflictWarning">
    <i class="fa-solid fa-triangle-exclamation me-1"></i> Hay bienes cubiertos por más de un responsable (asignaciones antiguas por oficina o ubicación). Retírelos de uno de ellos.
</div>

<?php if (!$available): ?>
    <div class="alert alert-warning rounded-4" role="alert" id="assignmentsUnavailable">
        <div class="fw-bold mb-1"><i class="fa-solid fa-triangle-exclamation me-2"></i>No se pueden asignar responsables ni bienes en este servidor</div>
        <div class="small">
            La base de datos conectada <?= ($schemaState ?? '') === 'INCOMPLETE' ? 'tiene una instalación <b>incompleta</b> de' : '<b>no tiene</b>' ?> las tablas de asignación
            (migraciones <b>014</b> y <b>015</b> de INVENT Mobile). Sin ellas no hay dónde guardar qué bienes corresponden a cada responsable, por eso el
            formulario de asignación no se muestra.
            Para habilitarlo, un administrador del sistema debe aplicar ambas migraciones con un respaldo previo, siguiendo
            <code>docs/INVENT_MOBILE_ASIGNACION_EXCLUSIVA.md</code> (§9.5) y <code>database/migrations/README.md</code>.
            Mientras tanto se muestran los datos y el avance de la campaña.
        </div>
    </div>
<?php else: ?>

<!-- Responsables -->
<div class="card border-0 shadow-sm rounded-4 mb-4">
    <div class="card-header bg-white py-3 px-4 border-0 d-flex justify-content-between align-items-center flex-wrap gap-2">
        <h6 class="fw-bold text-dark m-0"><i class="fa-solid fa-people-group me-2 text-secondary"></i> Responsables (<span id="byUserCount"><?= count($s['by_user']) ?></span>)</h6>
        <?php if ($canManage && $isOpen): ?>
            <button type="button" class="btn btn-sm btn-primary rounded-3" id="btnAddResponsibles"><i class="fa-solid fa-user-plus me-1"></i> Agregar responsables</button>
        <?php endif; ?>
    </div>
    <div class="card-body pt-0 px-4">
        <div class="table-responsive">
            <table class="table align-middle" id="byUserTable">
                <thead class="table-light"><tr><th>Responsable</th><th class="text-center">Bienes</th><th class="text-center">Verificados</th><th class="text-center">Pendientes</th><th style="min-width:140px">Avance</th><th class="text-center" style="width:140px">Acciones</th></tr></thead>
                <tbody></tbody>
            </table>
        </div>
        <p class="small text-muted m-0" id="byUserEmpty">Aún no hay responsables en esta campaña.</p>
    </div>
</div>

<?php if ($canManage && $isOpen): ?>
<!-- Asignar: las oficinas y ubicaciones son FILTROS; lo que se guarda es la selección explícita -->
<div class="card border-0 shadow-sm rounded-4 mb-4" id="assignCard">
    <div class="card-header bg-white py-3 px-4 border-0">
        <h6 class="fw-bold text-dark m-0"><i class="fa-solid fa-hand-pointer me-2 text-secondary"></i> Asignar bienes a un responsable</h6>
        <div class="small my-1" id="assignCampaign">Campaña: <b><?= $h($campaign['year'] . ' · ' . $campaign['title']) ?></b>
            <a href="#campaign_id" class="ms-1" onclick="document.getElementById('campaignCard').scrollIntoView({behavior:'smooth'}); document.getElementById('campaign_id').focus(); return false;">Cambiar</a></div>
        <p class="small text-muted m-0">Elija el responsable (cualquier usuario activo autorizado; con «Agregar responsables» puede incorporar varios a la campaña de una vez). Filtre por una o varias oficinas, ubicación o texto y marque los bienes (también los que no tienen oficina o ubicación). La selección se conserva entre búsquedas. Antes de guardar verá exactamente qué se asignará.</p>
    </div>
    <div class="card-body pt-0 px-4">
        <div class="row g-2 align-items-end mb-3">
            <div class="col-md-4">
                <label for="assignUser" class="form-label small fw-semibold text-secondary">Responsable <span class="text-danger">*</span></label>
                <select class="form-select rounded-3" id="assignUser">
                    <option value="">Seleccione…</option>
                    <?php foreach ($users as $u): ?>
                        <option value="<?= (int)$u['id'] ?>"><?= $h($u['full_name'] . ' (' . $u['username'] . ')') ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-8">
                <label for="assignNotes" class="form-label small fw-semibold text-secondary">Nota <span class="text-muted">(opcional)</span></label>
                <input type="text" class="form-control rounded-3" id="assignNotes" maxlength="255">
            </div>
        </div>
        <form class="row g-2 align-items-end mb-2" id="searchForm" autocomplete="off">
            <div class="col-md-4">
                <label for="fOffices" class="form-label small fw-semibold text-secondary">Oficinas <span class="text-muted">(Ctrl+clic: varias; ninguna = todas)</span></label>
                <select class="form-select rounded-3" id="fOffices" multiple size="4">
                    <option value="none">Sin oficina</option>
                    <?php foreach ($offices as $o): ?><option value="<?= (int)$o['id'] ?>"><?= $h($o['name']) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label for="fLocation" class="form-label small fw-semibold text-secondary">Ubicación</label>
                <select class="form-select rounded-3" id="fLocation">
                    <option value="">Todas</option>
                    <option value="none">Sin ubicación</option>
                    <?php foreach ($locations as $l): ?><option value="<?= (int)$l['id'] ?>"><?= $h($l['name']) ?></option><?php endforeach; ?>
                </select>
                <label for="fQuery" class="form-label small fw-semibold text-secondary mt-2">Código o denominación</label>
                <input type="text" class="form-control rounded-3" id="fQuery">
            </div>
            <div class="col-md-3">
                <label for="fState" class="form-label small fw-semibold text-secondary">Mostrar</label>
                <select class="form-select rounded-3" id="fState">
                    <option value="unassigned">Sin asignar</option>
                    <option value="all">Todos</option>
                    <option value="assigned">Asignados</option>
                </select>
            </div>
            <div class="col-md-2 d-grid">
                <button type="submit" class="btn btn-outline-primary rounded-3" id="btnSearch"><i class="fa-solid fa-magnifying-glass me-1"></i> Buscar</button>
            </div>
        </form>
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
            <span class="small text-muted" id="searchInfo">Use los filtros para buscar bienes.</span>
            <div class="d-flex gap-2">
                <button type="button" class="btn btn-sm btn-light rounded-3" id="btnToggleVisible" disabled>Marcar / desmarcar los visibles</button>
                <button type="button" class="btn btn-sm btn-outline-secondary rounded-3" id="btnSelectAll" disabled>Seleccionar todo el resultado</button>
            </div>
        </div>
        <div class="table-responsive" style="max-height: 420px; overflow:auto">
            <table class="table table-sm align-middle" id="searchTable">
                <thead class="table-light sticky-top"><tr><th style="width:36px"></th><th>Código</th><th>Denominación</th><th>Oficina</th><th>Ubicación</th><th>Estado</th><th>Responsable actual</th></tr></thead>
                <tbody></tbody>
            </table>
        </div>
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 border-top pt-3 mt-2">
            <span class="fw-semibold" id="selectionInfo">Seleccionados: 0</span>
            <div class="d-flex gap-2">
                <button type="button" class="btn btn-outline-secondary rounded-3" id="btnClearSelection" disabled>Limpiar selección</button>
                <button type="button" class="btn btn-primary rounded-3" id="btnPreview" disabled><i class="fa-solid fa-list-check me-1"></i> Revisar y asignar</button>
            </div>
        </div>
    </div>
</div>
<?php elseif (!$isOpen): ?>
    <div class="alert alert-secondary rounded-4 small">Campaña cerrada: los responsables y las asignaciones sólo se consultan.</div>
<?php endif; ?>

<div class="card border-0 shadow-sm rounded-4">
    <div class="card-header bg-white py-3 px-4 border-0">
        <h6 class="fw-bold text-dark m-0"><i class="fa-solid fa-clock-rotate-left me-2 text-secondary"></i> Historial de asignaciones</h6>
        <p class="small text-muted m-0">Nada se borra: al retirar o reasignar bienes, la asignación anterior queda revocada con su motivo y se crea otra con los bienes restantes.</p>
    </div>
    <div class="card-body pt-0 px-4">
        <div class="table-responsive">
            <table class="table table-hover align-middle" id="assignmentsTable" style="width:100%">
                <thead class="table-light">
                    <tr><th>Responsable</th><th>Asignación</th><th class="text-center">Bienes</th><th class="text-center">Estado</th><th>Registro</th><th class="text-center" style="width: 90px;">Acciones</th></tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
    </div>
</div>

<!-- Revisión antes de guardar -->
<div class="modal fade" id="previewModal" tabindex="-1" aria-labelledby="previewModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
        <div class="modal-content border-0 shadow-lg rounded-4">
            <div class="modal-header border-bottom py-3 px-4">
                <h6 class="modal-title fw-bold text-dark m-0" id="previewModalLabel">Revisar la asignación</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body p-4">
                <p class="mb-2" id="previewTitle"></p>
                <div class="d-flex gap-2 flex-wrap mb-3" id="previewCounts"></div>
                <div class="alert alert-danger small d-none" id="previewConflicts">
                    Hay bienes que ya tienen otro responsable en esta campaña: <b>no se asignarán ni se reasignarán en silencio</b>. Quítelos de la selección o, si corresponde, reasígnelos desde «Responsables».
                </div>
                <div class="table-responsive" style="max-height: 360px; overflow:auto">
                    <table class="table table-sm align-middle" id="previewTable">
                        <thead class="table-light sticky-top"><tr><th>Código</th><th>Denominación</th><th>Oficina</th><th>Situación</th></tr></thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer border-top bg-light py-3 px-4 rounded-bottom-4">
                <button type="button" class="btn btn-outline-danger rounded-3 d-none" id="btnDropConflicts">Quitar los de otro responsable</button>
                <button type="button" class="btn btn-outline-secondary rounded-3" data-bs-dismiss="modal">Volver</button>
                <button type="button" class="btn btn-primary rounded-3 px-4" id="btnConfirmAssign" disabled><i class="fa-solid fa-floppy-disk me-2"></i> Confirmar asignación</button>
            </div>
        </div>
    </div>
</div>

<!-- Bienes de un responsable: retirar o reasignar -->
<div class="modal fade" id="userAssetsModal" tabindex="-1" aria-labelledby="userAssetsLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
        <div class="modal-content border-0 shadow-lg rounded-4">
            <div class="modal-header border-bottom py-3 px-4">
                <h6 class="modal-title fw-bold text-dark m-0" id="userAssetsLabel">Bienes del responsable</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body p-4">
                <p class="small text-muted" id="userAssetsInfo"></p>
                <div class="table-responsive" style="max-height: 400px; overflow:auto">
                    <table class="table table-sm align-middle" id="userAssetsTable">
                        <thead class="table-light sticky-top"><tr><?php if ($canManage && $isOpen): ?><th style="width:36px"><input type="checkbox" class="form-check-input" id="uaAll" aria-label="Marcar todos"></th><?php endif; ?><th>Código</th><th>Denominación</th><th>Oficina</th><th>Ubicación</th><th class="text-center">Verificado</th></tr></thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>
            <?php if ($canManage && $isOpen): ?>
            <div class="modal-footer border-top bg-light py-3 px-4 rounded-bottom-4">
                <span class="me-auto small" id="uaSelected">Seleccionados: 0</span>
                <button type="button" class="btn btn-outline-danger rounded-3" id="btnWithdraw" disabled><i class="fa-solid fa-user-minus me-1"></i> Retirar</button>
                <button type="button" class="btn btn-outline-primary rounded-3" id="btnReassign" disabled><i class="fa-solid fa-right-left me-1"></i> Reasignar</button>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php if ($canManage && $isOpen): ?>
<!-- Agregar responsables: búsqueda y selección de usuarios existentes habilitados para la app -->
<div class="modal fade" id="responsiblesModal" tabindex="-1" aria-labelledby="responsiblesLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0 shadow-lg rounded-4">
            <div class="modal-header border-bottom py-3 px-4">
                <h6 class="modal-title fw-bold text-dark m-0" id="responsiblesLabel">Agregar responsables</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body p-4">
                <p class="small text-muted">Usuarios activos con permiso para registrar verificaciones (INVENTORY_EDIT). Verán la campaña en la app; descargarán sólo los bienes que se les asignen.</p>
                <input type="search" class="form-control rounded-3 mb-2" id="userFilter" placeholder="Buscar por nombre o usuario" aria-label="Buscar usuario">
                <div class="list-group" id="userChoices" style="max-height: 320px; overflow:auto">
                    <?php foreach ($users as $u): ?>
                        <label class="list-group-item d-flex gap-2 align-items-center user-choice" data-search="<?= $h(mb_strtolower($u['full_name'] . ' ' . $u['username'])) ?>">
                            <input class="form-check-input m-0 user-pick" type="checkbox" value="<?= (int)$u['id'] ?>">
                            <span><?= $h($u['full_name']) ?> <span class="small text-muted">(<?= $h($u['username']) ?> · <?= $h($u['role_name']) ?>)</span></span>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>
            <div class="modal-footer border-top bg-light py-3 px-4 rounded-bottom-4">
                <span class="me-auto small" id="userPickedInfo">Seleccionados: 0</span>
                <button type="button" class="btn btn-outline-secondary rounded-3" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-primary rounded-3" id="btnConfirmResponsibles" disabled><i class="fa-solid fa-user-plus me-1"></i> Agregar</button>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>
<?php endif; // $available ?>

<?php if ($canManage && $isOpen): ?>
<div class="modal fade" id="editCampaignModal" tabindex="-1" aria-labelledby="editCampaignLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-4">
            <div class="modal-header border-bottom py-3 px-4">
                <h6 class="modal-title fw-bold text-dark m-0" id="editCampaignLabel">Editar campaña <?= (int)$campaign['year'] ?></h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <form id="editCampaignForm" autocomplete="off">
                <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                <div class="modal-body p-4">
                    <div class="mb-3"><label for="eTitle" class="form-label small fw-semibold text-secondary">Título <span class="text-danger">*</span></label>
                        <input type="text" class="form-control rounded-3" id="eTitle" name="title" maxlength="150" value="<?= $h($campaign['title']) ?>"></div>
                    <div class="mb-3"><label for="eDescription" class="form-label small fw-semibold text-secondary">Descripción</label>
                        <textarea class="form-control rounded-3" id="eDescription" name="description" rows="2"><?= $h($campaign['description'] ?? '') ?></textarea></div>
                    <div class="row g-3">
                        <div class="col-6"><label for="eStart" class="form-label small fw-semibold text-secondary">Inicio <span class="text-danger">*</span></label>
                            <input type="date" class="form-control rounded-3" id="eStart" name="start_date" value="<?= $h($campaign['start_date']) ?>"></div>
                        <div class="col-6"><label for="eEnd" class="form-label small fw-semibold text-secondary">Fin</label>
                            <input type="date" class="form-control rounded-3" id="eEnd" name="end_date" value="<?= $h($campaign['end_date'] ?? '') ?>"></div>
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
<?php endif; ?>

<script>
    document.addEventListener("DOMContentLoaded", function() {
        const root = `<?= BASE_URL ?>`;
        const base = `${root}/api/inventario/asignaciones`;
        const csrf = <?= json_encode($csrf_token) ?>;
        const campaignId = <?= (int)$campaignId ?>;
        const available = <?= json_encode((bool)$available) ?>;
        const manage = <?= json_encode($canManage && $isOpen) ?>;
        const users = <?= json_encode(array_map(fn($u) => ['id' => (int)$u['id'], 'name' => $u['full_name']], $users), JSON_UNESCAPED_UNICODE) ?>;
        const esc = (v) => $('<div>').text(v == null ? '' : String(v)).html();
        // Entrada por «Asignar bienes» (menú o lista de campañas): se lleva al formulario de asignación
        const assignCard = document.getElementById('assignCard');
        if (assignCard && (<?= json_encode($focusAssign) ?> || location.hash === '#assignCard')) {
            setTimeout(() => { assignCard.scrollIntoView({ behavior: 'smooth', block: 'start' }); $('#assignUser').trigger('focus'); }, 150);
        }
        $('#btnGoAssign').on('click', function(e) {
            if (!assignCard) return;
            e.preventDefault();
            assignCard.scrollIntoView({ behavior: 'smooth', block: 'start' });
            $('#assignUser').trigger('focus');
        });
        // Bootstrap ignora hide() durante la animación de apertura: en ese caso se cierra al terminar de abrirse
        const hideModal = (m) => { if (m._isTransitioning) { m._element.addEventListener('shown.bs.modal', () => m.hide(), { once: true }); } else { m.hide(); } };
        function conflictList(xhr) {
            const c = xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.conflicts;
            if (!c || !c.length) return '';
            return '<ul class="text-start small mt-2">' + c.slice(0, 30).map(x => `<li>${esc(x.custom_code)} → ${esc(x.assignees.join(', '))}</li>`).join('') + '</ul>';
        }
        const fail = (xhr, def) => Swal.fire({ titleText: 'Error', html: esc((xhr.responseJSON && xhr.responseJSON.message) || def) + conflictList(xhr), icon: 'error' });
        const ok = (r) => Swal.fire({ icon: 'success', title: 'Operación exitosa', text: r.message, timer: 1600, showConfirmButton: false });

        // ── Edición y cierre (endpoints existentes de campañas) ────────────────────────────────────────
        if (manage) {
            const editModal = new bootstrap.Modal(document.getElementById('editCampaignModal'));
            $('#btnEditCampaign').on('click', () => editModal.show());
            $('#editCampaignForm').on('submit', function(e) {
                e.preventDefault();
                showLoader('Guardando...');
                $.ajax({ url: `${root}/api/inventario/campana/actualizar/${campaignId}`, type: 'POST', data: $(this).serialize(), dataType: 'json',
                    success: function(r) {
                        hideLoader(); hideModal(editModal); ok(r);
                        const c = r.data.campaign;
                        $('#campaignTitle').text(c.title);
                        $('#campaignPeriod').text(`Del ${c.start_date}` + (c.end_date ? ` al ${c.end_date}` : ''));
                        $('#campaignDescription').text(c.description || '');
                    },
                    error: function(xhr) { hideLoader(); fail(xhr, 'No se pudo actualizar la campaña.'); }
                });
            });
            function closeCampaign(confirmPending) {
                showLoader('Cerrando...');
                $.ajax({ url: `${root}/api/inventario/campana/cerrar/${campaignId}`, type: 'POST', dataType: 'json', data: { csrf_token: csrf, confirm_pending: confirmPending ? '1' : '0' },
                    success: function(r) { hideLoader(); Swal.fire({ icon: 'success', text: r.message }).then(() => location.reload()); },
                    error: function(xhr) {
                        hideLoader();
                        if (xhr.status === 409 && xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.requires_confirmation) {
                            Swal.fire({ icon: 'warning', title: 'Quedan bienes sin verificar', text: xhr.responseJSON.message, showCancelButton: true,
                                confirmButtonText: 'Cerrar de todos modos', cancelButtonText: 'Cancelar', confirmButtonColor: '#dc3545' })
                                .then((res) => { if (res.isConfirmed) closeCampaign(true); });
                            return;
                        }
                        fail(xhr, 'No se pudo cerrar la campaña.');
                    }
                });
            }
            $('#btnCloseCampaign').on('click', () => Swal.fire({ icon: 'question', title: '¿Cerrar la campaña?', text: 'Una campaña cerrada no admite verificaciones, asignaciones ni cambios.',
                showCancelButton: true, confirmButtonText: 'Cerrar campaña', cancelButtonText: 'Cancelar', confirmButtonColor: '#dc3545' }).then((res) => { if (res.isConfirmed) closeCampaign(false); }));
        }
        if (!available) return;

        // ── Indicadores, responsables e historial (se refrescan sin recargar la página) ───────────────
        const history = $('#assignmentsTable').DataTable({ language: window.DT_ES, order: [[3, 'asc'], [0, 'asc']], columns: [null, null, null, null, null, { orderable: false }] });
        function renderUsers(s) {
            $('#byUserCount').text(s.by_user.length);
            $('#byUserEmpty').toggleClass('d-none', s.by_user.length > 0);
            $('#byUserTable').toggleClass('d-none', s.by_user.length === 0);
            $('#byUserTable tbody').html(s.by_user.map(u => `<tr data-user="${u.user_id}"><td><span class="fw-semibold">${esc(u.full_name)}</span><br><span class="small text-muted">${esc(u.username)}</span></td>
                <td class="text-center">${u.assets}</td><td class="text-center">${u.verified}</td><td class="text-center">${u.pending_verification}</td>
                <td><div class="progress" style="height:8px" role="progressbar" aria-label="Avance de ${esc(u.full_name)}" aria-valuenow="${u.progress_pct}" aria-valuemin="0" aria-valuemax="100"><div class="progress-bar bg-success" style="width:${u.progress_pct}%"></div></div><span class="small text-muted">${u.progress_pct}%</span></td>
                <td class="text-center"><div class="d-flex justify-content-center gap-1">
                    <button type="button" class="btn btn-sm btn-outline-primary rounded-3 btn-user-assets" data-user="${u.user_id}" data-name="${esc(u.full_name)}" title="Ver sus bienes"><i class="fa-solid fa-list"></i></button>
                    ${manage ? `<button type="button" class="btn btn-sm btn-outline-danger rounded-3 btn-remove-user" data-user="${u.user_id}" data-name="${esc(u.full_name)}" title="Quitar responsable"><i class="fa-solid fa-user-xmark"></i></button>` : ''}
                </div></td></tr>`).join(''));
        }
        function refreshSummary() {
            return $.ajax({ url: `${root}/api/inventario/campanas/${campaignId}/resumen`, type: 'GET', dataType: 'json' }).done(function(r) {
                const st = r.data.stats, s = r.data.summary;
                const vals = { total: st.total_assets, verified: st.verified_count, pending_verification: st.pending_count, progress_pct: st.progress_pct,
                    assigned: s.assigned, pending: s.pending, conflicts: s.conflicts, assigned_verified: s.assigned_verified, unassigned_verified: s.unassigned_verified };
                Object.keys(vals).forEach(k => $(`[data-summary="${k}"]`).text(vals[k]));
                $('#conflictWarning').toggleClass('d-none', s.conflicts === 0);
                renderUsers(s);
            });
        }
        function refreshHistory() {
            return $.ajax({ url: `${base}/historial`, data: { campaign_id: campaignId }, type: 'GET', dataType: 'json' }).done(function(r) {
                const scopes = r.data.scopes;
                history.clear();
                r.data.assignments.forEach(a => {
                    const legacy = { OFICINA: `: ${a.office_name} (antigua)`, UBICACION: `: ${a.location_name} (antigua)`, CAMPANA: ' (antigua)' }[a.scope_type] || '';
                    const active = a.status === 'ACTIVA';
                    history.row.add([
                        `<span class="fw-semibold">${esc(a.user_name)}</span><br><span class="small text-muted">${esc(a.username)}</span>`,
                        `#${a.id} · ${esc(scopes[a.scope_type] + legacy)}` + (a.notes ? `<br><span class="small text-muted">${esc(a.notes)}</span>` : ''),
                        `<div class="text-center">${a.asset_count}</div>`,
                        `<div class="text-center"><span class="badge rounded-pill ${active ? 'bg-success text-success' : 'bg-danger text-danger'} bg-opacity-10">${a.status}</span></div>`,
                        `<span class="small">Creada: ${esc(a.assigned_by_name)} · ${esc(a.assigned_at)}` + (a.updated_by ? `<br>Modificada: ${esc(a.updated_by_name)} · ${esc(a.updated_at)}` : '')
                            + (!active ? `<br>Revocada: ${esc(a.revoked_by_name)} · ${esc(a.revoked_at)}${a.revoke_reason ? ' — ' + esc(a.revoke_reason) : ''}` : '') + '</span>',
                        manage && active ? `<div class="text-center"><button type="button" class="btn btn-sm btn-light text-danger rounded-3 btn-revoke" data-id="${a.id}" data-name="${esc(a.user_name)}" title="Revocar toda la asignación"><i class="fa-solid fa-ban"></i></button></div>` : '',
                    ]);
                });
                history.draw(false);
            });
        }
        function refreshAll() {
            refreshSummary();
            refreshHistory();
            if (lastQuery) runSearch(lastQuery);
        }
        renderUsers(<?= json_encode($summary, JSON_UNESCAPED_UNICODE) ?>);
        refreshHistory();

        // ── Agregar y quitar responsables ──────────────────────────────────────────────────────────────
        if (manage) {
            const respModal = new bootstrap.Modal(document.getElementById('responsiblesModal'));
            const pickedUsers = () => $('.user-pick:checked').map(function() { return Number(this.value); }).get();
            $('#btnAddResponsibles').on('click', function() { $('.user-pick').prop('checked', false); $('#userFilter').val('').trigger('input'); $('#userPickedInfo').text('Seleccionados: 0'); $('#btnConfirmResponsibles').prop('disabled', true); respModal.show(); });
            $('#userFilter').on('input', function() { const q = this.value.toLowerCase().trim(); $('.user-choice').each(function() { $(this).toggleClass('d-none', q !== '' && !String($(this).data('search')).includes(q)); }); });
            $(document).on('change', '.user-pick', function() { const n = pickedUsers().length; $('#userPickedInfo').text(`Seleccionados: ${n}`); $('#btnConfirmResponsibles').prop('disabled', n === 0); });
            $('#btnConfirmResponsibles').on('click', function() {
                showLoader('Agregando...');
                $.ajax({ url: `${base}/responsables`, type: 'POST', dataType: 'json', data: { csrf_token: csrf, campaign_id: campaignId, user_ids: pickedUsers() },
                    success: function(r) { hideLoader(); hideModal(respModal); ok(r); refreshAll(); },
                    error: function(xhr) { hideLoader(); fail(xhr, 'No se pudieron agregar los responsables.'); }
                });
            });
            $(document).on('click', '.btn-remove-user', function() {
                const userId = $(this).data('user'), name = $(this).data('name');
                Swal.fire({ title: 'Quitar responsable', html: `<b>${esc(name)}</b> deja de ser responsable: todos sus bienes quedan sin asignar. Sus verificaciones ya registradas no se borran; lo pendiente en su teléfono será rechazado al sincronizar.`,
                    input: 'text', inputLabel: 'Motivo (obligatorio)', inputAttributes: { maxlength: 200 }, icon: 'warning', showCancelButton: true,
                    confirmButtonText: 'Quitar', cancelButtonText: 'Cancelar', confirmButtonColor: '#dc3545', inputValidator: (v) => !v || !v.trim() ? 'Indique el motivo' : undefined
                }).then((res) => {
                    if (!res.isConfirmed) return;
                    showLoader('Quitando...');
                    $.ajax({ url: `${base}/quitar-responsable`, type: 'POST', dataType: 'json', data: { csrf_token: csrf, campaign_id: campaignId, user_id: userId, reason: res.value },
                        success: function(r) { hideLoader(); ok(r); refreshAll(); },
                        error: function(xhr) { hideLoader(); fail(xhr, 'No se pudo quitar el responsable.'); }
                    });
                });
            });
        }

        // ── Búsqueda y selección explícita (se conserva entre búsquedas) ───────────────────────────────
        const selected = new Map();
        let lastResults = [], lastAllIds = [], lastQuery = null;
        function refreshSelection() {
            $('#selectionInfo').text(`Seleccionados: ${selected.size}`);
            $('#btnPreview, #btnClearSelection').prop('disabled', selected.size === 0);
        }
        function renderResults(data) {
            lastResults = data.assets || [];
            lastAllIds = data.all_ids || [];
            $('#searchInfo').text(`${data.total} bien(es)` + (data.truncated ? ` — se muestran los primeros ${lastResults.length}; «Seleccionar todo el resultado» incluye los ${data.total}` : ''));
            $('#btnToggleVisible').prop('disabled', lastResults.length === 0);
            $('#btnSelectAll').prop('disabled', lastAllIds.length === 0).text(`Seleccionar todo el resultado (${lastAllIds.length})`);
            $('#searchTable tbody').html(lastResults.map(a => {
                const who = a.assignees.length ? a.assignees.map(u => `<span class="badge bg-secondary bg-opacity-10 text-secondary">${esc(u.name)}</span>`).join(' ') : '<span class="text-muted small">Sin asignar</span>';
                return `<tr><td><input type="checkbox" class="form-check-input pick" data-id="${a.id}" ${selected.has(a.id) ? 'checked' : ''} aria-label="Seleccionar ${esc(a.custom_code)}"></td>
                        <td class="font-monospace">${esc(a.custom_code)}</td><td>${esc(a.type)}</td><td>${a.office_name ? esc(a.office_name) : '<span class="text-muted small">Sin oficina</span>'}</td>
                        <td>${a.location_name ? esc(a.location_name) : '<span class="text-muted small">Sin ubicación</span>'}</td><td class="small">${esc(a.condition || '—')}</td><td>${who}</td></tr>`;
            }).join(''));
        }
        function runSearch(q) {
            lastQuery = q;
            $.ajax({ url: `${base}/bienes`, type: 'GET', dataType: 'json', data: q,
                success: function(r) { hideLoader(); renderResults(r.data || {}); },
                error: function(xhr) { hideLoader(); fail(xhr, 'No se pudo buscar.'); }
            });
        }
        $('#searchForm').on('submit', function(e) {
            e.preventDefault();
            showLoader('Buscando...');
            runSearch({ campaign_id: campaignId, offices: $('#fOffices').val() || [], location: $('#fLocation').val(), q: $('#fQuery').val(), state: $('#fState').val() });
        });
        $(document).on('change', '.pick', function() {
            const id = Number($(this).data('id'));
            this.checked ? selected.set(id, true) : selected.delete(id);
            refreshSelection();
        });
        $('#btnToggleVisible').on('click', function() {
            const allOn = lastResults.every(a => selected.has(a.id));
            lastResults.forEach(a => allOn ? selected.delete(a.id) : selected.set(a.id, true));
            $('.pick').prop('checked', !allOn);
            refreshSelection();
        });
        $('#btnSelectAll').on('click', function() {
            lastAllIds.forEach(id => selected.set(id, true));
            $('.pick').prop('checked', true);
            refreshSelection();
        });
        $('#btnClearSelection').on('click', function() { selected.clear(); $('.pick').prop('checked', false); refreshSelection(); });

        // ── Revisión antes de guardar ──────────────────────────────────────────────────────────────────
        const previewEl = document.getElementById('previewModal');
        const previewModal = previewEl ? new bootstrap.Modal(previewEl) : null;
        let conflicts = [], lastPreview = [], dropped = [];
        const label = { NUEVO: ['Se asignará', 'success'], YA_ES_SUYO: ['Ya es suyo (sin cambios)', 'secondary'], DE_OTRO: ['De otro responsable', 'danger'] };
        function preview() {
            const userId = $('#assignUser').val();
            if (!userId) { Swal.fire({ icon: 'warning', text: 'Seleccione el responsable.' }); return; }
            showLoader('Revisando...');
            $.ajax({ url: `${base}/revisar`, type: 'POST', dataType: 'json', data: { csrf_token: csrf, campaign_id: campaignId, user_id: userId, asset_ids: Array.from(selected.keys()) },
                success: function(r) {
                    hideLoader();
                    const d = r.data;
                    lastPreview = d.assets;
                    conflicts = d.assets.filter(a => a.status === 'DE_OTRO').map(a => a.id);
                    $('#previewTitle').html(`Responsable: <b>${esc($('#assignUser option:selected').text())}</b> · ${d.assets.length} bien(es) seleccionado(s)`);
                    $('#previewCounts').html(Object.keys(label).map(k => `<span class="badge bg-${label[k][1]} bg-opacity-10 text-${label[k][1]} border">${label[k][0]}: ${d.counts[k]}</span>`).join(''));
                    $('#previewConflicts, #btnDropConflicts').toggleClass('d-none', conflicts.length === 0);
                    $('#btnConfirmAssign').prop('disabled', conflicts.length > 0 || d.counts.NUEVO === 0);
                    $('#previewTable tbody').html(d.assets.map(a => `<tr data-status="${a.status}"><td class="font-monospace">${esc(a.custom_code)}</td><td>${esc(a.type)}</td><td>${esc(a.office_name || 'Sin oficina')}</td>
                        <td><span class="badge bg-${label[a.status][1]} bg-opacity-10 text-${label[a.status][1]}">${label[a.status][0]}</span>${a.assignees.length ? ' <span class="small">' + esc(a.assignees.join(', ')) + '</span>' : ''}</td></tr>`).join(''));
                    previewModal.show();
                },
                error: function(xhr) { hideLoader(); fail(xhr, 'No se pudo revisar la selección.'); }
            });
        }
        $('#btnPreview').on('click', preview);
        $('#btnDropConflicts').on('click', function() {
            lastPreview.filter(a => a.status === 'DE_OTRO').forEach(a => { if (!dropped.some(x => x.id === a.id)) dropped.push(a); });
            conflicts.forEach(id => selected.delete(id));
            $('.pick').each(function() { this.checked = selected.has(Number($(this).data('id'))); });
            refreshSelection();
            hideModal(previewModal);
            if (selected.size) setTimeout(preview, 300);
        });
        $('#btnConfirmAssign').on('click', function() {
            showLoader('Guardando...');
            const who = $('#assignUser option:selected').text();
            const reviewed = lastPreview.slice();
            $.ajax({ url: `${base}/asignar`, type: 'POST', dataType: 'json',
                data: { csrf_token: csrf, campaign_id: campaignId, user_id: $('#assignUser').val(), notes: $('#assignNotes').val(), asset_ids: Array.from(selected.keys()) },
                success: function(r) {
                    hideLoader(); hideModal(previewModal);
                    // Resultado: lo asignado y lo que NO se asignó (ya era suyo, o de otro responsable quitado de la selección)
                    const added = reviewed.filter(a => a.status === 'NUEVO');
                    const kept = reviewed.filter(a => a.status === 'YA_ES_SUYO');
                    const codes = (list) => list.map(a => `<span class="badge bg-light text-dark border font-monospace">${esc(a.custom_code)}</span>`).join(' ');
                    let html = `<div class="text-start small"><p class="mb-2">Responsable: <b>${esc(who)}</b></p>`
                        + `<p class="mb-1 text-success fw-semibold">Asignados: ${added.length}</p><div class="mb-2">${codes(added) || '—'}</div>`;
                    if (kept.length) html += `<p class="mb-1 text-secondary fw-semibold">No cambiaron (ya eran suyos): ${kept.length}</p><div class="mb-2">${codes(kept)}</div>`;
                    if (dropped.length) html += `<p class="mb-1 text-danger fw-semibold">No asignados (son de otro responsable): ${dropped.length}</p><div>${codes(dropped)}</div>`;
                    Swal.fire({ icon: 'success', title: 'Asignación guardada', html: html + '</div>', confirmButtonText: 'Entendido' });
                    selected.clear(); dropped = []; refreshSelection(); refreshAll();
                    if (lastQuery) runSearch(lastQuery);   // la tabla muestra ya el nuevo responsable
                },
                error: function(xhr) { hideLoader(); fail(xhr, 'No se pudo guardar la asignación. No se guardó ningún bien.'); }
            });
        });

        // ── Bienes de un responsable: consultar, retirar, reasignar ────────────────────────────────────
        const uaModal = new bootstrap.Modal(document.getElementById('userAssetsModal'));
        let uaUser = 0, uaName = '';
        const uaPicked = () => $('.ua-pick:checked').map(function() { return Number($(this).data('id')); }).get();
        function uaRefresh() {
            const n = uaPicked().length;
            $('#uaSelected').text(`Seleccionados: ${n}`);
            $('#btnWithdraw, #btnReassign').prop('disabled', n === 0);
        }
        $(document).on('click', '.btn-user-assets', function() {
            uaUser = Number($(this).data('user'));
            uaName = String($(this).data('name'));
            showLoader('Obteniendo bienes...');
            $.ajax({ url: `${base}/responsable`, type: 'GET', dataType: 'json', data: { campaign_id: campaignId, user_id: uaUser },
                success: function(r) {
                    hideLoader();
                    const list = (r.data && r.data.assets) || [];
                    $('#userAssetsLabel').text(`Bienes de ${uaName}`);
                    $('#userAssetsInfo').text(`${list.length} bien(es) asignado(s) en esta campaña.` + (manage ? ' Retirar o reasignar exige motivo y queda auditado. Las verificaciones ya registradas no se borran; lo pendiente en el teléfono se valida con la asignación vigente al sincronizar.' : ''));
                    $('#uaAll').prop('checked', false);
                    $('#userAssetsTable tbody').html(list.map(a => `<tr>${manage ? `<td><input type="checkbox" class="form-check-input ua-pick" data-id="${a.id}" aria-label="Seleccionar ${esc(a.custom_code)}"></td>` : ''}
                        <td class="font-monospace">${esc(a.custom_code)}</td><td>${esc(a.type)}</td><td>${esc(a.office_name || 'Sin oficina')}</td><td>${esc(a.location_name || 'Sin ubicación')}</td>
                        <td class="text-center">${a.verified ? '<i class="fa-solid fa-check text-success" title="Verificado"></i>' : ''}</td></tr>`).join(''));
                    uaRefresh();
                    uaModal.show();
                },
                error: function(xhr) { hideLoader(); fail(xhr, 'No se pudieron obtener los bienes.'); }
            });
        });
        $(document).on('change', '.ua-pick', uaRefresh);
        $('#uaAll').on('change', function() { $('.ua-pick').prop('checked', this.checked); uaRefresh(); });
        $('#btnWithdraw').on('click', function() {
            const ids = uaPicked();
            Swal.fire({ title: 'Retirar bienes', html: `${ids.length} bien(es) de <b>${esc(uaName)}</b> quedarán sin asignar.`, input: 'text', inputLabel: 'Motivo (obligatorio)',
                inputAttributes: { maxlength: 200 }, icon: 'warning', showCancelButton: true, confirmButtonText: 'Retirar', cancelButtonText: 'Cancelar', confirmButtonColor: '#dc3545',
                inputValidator: (v) => !v || !v.trim() ? 'Indique el motivo' : undefined
            }).then((res) => {
                if (!res.isConfirmed) return;
                showLoader('Retirando...');
                $.ajax({ url: `${base}/retirar`, type: 'POST', dataType: 'json', data: { csrf_token: csrf, campaign_id: campaignId, user_id: uaUser, asset_ids: ids, reason: res.value },
                    success: function(r) { hideLoader(); hideModal(uaModal); ok(r); refreshAll(); },
                    error: function(xhr) { hideLoader(); fail(xhr, 'No se pudo retirar.'); }
                });
            });
        });
        $('#btnReassign').on('click', function() {
            const ids = uaPicked();
            const options = users.filter(u => u.id !== uaUser).map(u => `<option value="${u.id}">${esc(u.name)}</option>`).join('');
            Swal.fire({ title: 'Reasignar bienes', icon: 'question', showCancelButton: true, confirmButtonText: 'Reasignar', cancelButtonText: 'Cancelar',
                html: `${ids.length} bien(es) de <b>${esc(uaName)}</b> pasarán a:<select id="swTo" class="form-select mt-2" aria-label="Nuevo responsable"><option value="">Seleccione…</option>${options}</select>
                       <input id="swReason" class="form-control mt-2" maxlength="200" placeholder="Motivo (obligatorio)" aria-label="Motivo">`,
                preConfirm: () => {
                    const to = document.getElementById('swTo').value, reason = document.getElementById('swReason').value.trim();
                    if (!to || !reason) { Swal.showValidationMessage('Elija el nuevo responsable e indique el motivo'); return false; }
                    return { to, reason };
                }
            }).then((res) => {
                if (!res.isConfirmed) return;
                showLoader('Reasignando...');
                $.ajax({ url: `${base}/reasignar`, type: 'POST', dataType: 'json',
                    data: { csrf_token: csrf, campaign_id: campaignId, user_id: uaUser, to_user_id: res.value.to, asset_ids: ids, reason: res.value.reason },
                    success: function(r) { hideLoader(); hideModal(uaModal); ok(r); refreshAll(); },
                    error: function(xhr) { hideLoader(); fail(xhr, 'No se pudo reasignar.'); }
                });
            });
        });

        // ── Revocar una asignación completa ────────────────────────────────────────────────────────────
        $(document).on('click', '.btn-revoke', function() {
            const id = $(this).data('id');
            Swal.fire({ title: 'Revocar asignación', html: `Responsable: <b>${esc($(this).data('name'))}</b><br><small>Los bienes de esta asignación quedarán sin asignar. Lo pendiente en el teléfono será rechazado por el servidor al sincronizar.</small>`,
                input: 'text', inputLabel: 'Motivo (obligatorio)', inputAttributes: { maxlength: 200 }, icon: 'warning',
                showCancelButton: true, confirmButtonText: 'Revocar', cancelButtonText: 'Cancelar', confirmButtonColor: '#dc3545',
                inputValidator: (v) => !v || !v.trim() ? 'Indique el motivo' : undefined
            }).then((res) => {
                if (!res.isConfirmed) return;
                showLoader('Revocando...');
                $.ajax({ url: `${base}/revocar/${id}`, type: 'POST', data: { csrf_token: csrf, reason: res.value }, dataType: 'json',
                    success: function(r) { hideLoader(); ok(r); refreshAll(); },
                    error: function(xhr) { hideLoader(); fail(xhr, 'No se pudo revocar.'); }
                });
            });
        });
    });
</script>
