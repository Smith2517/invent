<?php
/**
 * Reportes y consultas patrimoniales (Fase 6). Cuatro consultas de sólo lectura con filtros en servidor,
 * paginación del lado del servidor, totales del conjunto filtrado y exportación CSV / PDF con los mismos filtros.
 */
$opt = fn($v, $label) => '<option value="' . htmlspecialchars((string)$v) . '">' . htmlspecialchars((string)$label) . '</option>';
$respName = fn($r) => trim(($r['names'] ?? '') . ' ' . ($r['surnames'] ?? '')) . (!empty($r['dni']) ? ' (' . $r['dni'] . ')' : '');
$conditions = ['Bueno', 'Regular', 'Malo', 'Chatarra'];
?>
<style>
.report-chip { font-size: .72rem; }
.report-totals .tot-value { font-size: 1.15rem; font-weight: 700; }
.report-form .form-label { font-size: .75rem; margin-bottom: .2rem; }
.report-form .filter-group-title { font-size: .7rem; letter-spacing: .04em; text-transform: uppercase; color: #64748b; font-weight: 700; }
</style>

<div class="row mb-3">
    <div class="col-12">
        <h5 class="fw-bold text-dark m-0">Reportes y Consultas Patrimoniales</h5>
        <p class="text-muted small m-0">Consultas de sólo lectura. Los filtros se aplican en el servidor y la exportación CSV/PDF incluye exactamente los registros filtrados.</p>
    </div>
</div>

<ul class="nav nav-pills gap-2 mb-3" id="reportTabs" role="tablist">
    <li class="nav-item"><button class="nav-link active" data-bs-toggle="pill" data-bs-target="#pane-bienes" data-type="bienes" type="button"><i class="fa-solid fa-boxes-stacked me-1"></i> Bienes</button></li>
    <?php if ($repPerms['inventario']): ?>
    <li class="nav-item"><button class="nav-link" data-bs-toggle="pill" data-bs-target="#pane-inventario" data-type="inventario" type="button"><i class="fa-solid fa-clipboard-check me-1"></i> Inventario por campaña</button></li>
    <?php endif; ?>
    <?php if ($repPerms['movimientos']): ?>
    <li class="nav-item"><button class="nav-link" data-bs-toggle="pill" data-bs-target="#pane-movimientos" data-type="movimientos" type="button"><i class="fa-solid fa-right-left me-1"></i> Movimientos</button></li>
    <?php endif; ?>
    <?php if ($repPerms['bajas']): ?>
    <li class="nav-item"><button class="nav-link" data-bs-toggle="pill" data-bs-target="#pane-bajas" data-type="bajas" type="button"><i class="fa-solid fa-box-archive me-1"></i> Bajas</button></li>
    <?php endif; ?>
</ul>

<?php
// Barra de acciones común a cada consulta
$actions = function (string $type) use ($repPerms) { ?>
    <div class="d-flex flex-wrap gap-2 mt-2">
        <button type="submit" class="btn btn-primary btn-sm rounded-3 px-3"><i class="fa-solid fa-magnifying-glass me-1"></i> Consultar</button>
        <button type="button" class="btn btn-outline-secondary btn-sm rounded-3 btn-clear" data-type="<?= $type ?>"><i class="fa-solid fa-eraser me-1"></i> Limpiar filtros</button>
        <?php if ($repPerms['csv']): ?>
        <button type="button" class="btn btn-outline-success btn-sm rounded-3 btn-export" data-type="<?= $type ?>" data-format="csv"><i class="fa-solid fa-file-csv me-1"></i> CSV</button>
        <?php endif; ?>
        <?php if ($repPerms['pdf']): ?>
        <button type="button" class="btn btn-outline-danger btn-sm rounded-3 btn-export" data-type="<?= $type ?>" data-format="pdf"><i class="fa-solid fa-file-pdf me-1"></i> PDF</button>
        <?php endif; ?>
    </div>
<?php }; ?>

<div class="tab-content">
    <!-- ============================== BIENES ============================== -->
    <div class="tab-pane fade show active" id="pane-bienes">
        <div class="card border-0 shadow-sm mb-3"><div class="card-body">
            <form class="report-form" data-type="bienes" autocomplete="off">
                <div class="filter-group-title mb-1">Identificación</div>
                <div class="row g-2 mb-2">
                    <div class="col-md-3"><label class="form-label">Búsqueda general</label><input type="text" class="form-control form-control-sm" name="search_text" maxlength="100" placeholder="Código, denominación, marca, modelo, serie"></div>
                    <div class="col-md-2"><label class="form-label">Código (inicia con)</label><input type="text" class="form-control form-control-sm" name="custom_code" maxlength="100"></div>
                    <div class="col-md-3"><label class="form-label">Denominación</label><input type="text" class="form-control form-control-sm" name="type" maxlength="100"></div>
                    <div class="col-md-2"><label class="form-label">Marca</label><input type="text" class="form-control form-control-sm" name="brand" maxlength="100"></div>
                    <div class="col-md-1"><label class="form-label">Modelo</label><input type="text" class="form-control form-control-sm" name="model" maxlength="100"></div>
                    <div class="col-md-1"><label class="form-label">Serie</label><input type="text" class="form-control form-control-sm" name="serial_number" maxlength="100"></div>
                </div>
                <div class="filter-group-title mb-1">Clasificación y asignación</div>
                <div class="row g-2 mb-2">
                    <div class="col-md-2"><label class="form-label">Grupo</label><select class="form-select form-select-sm" name="group_id" id="bienes_group"><option value="">Todos</option><?php foreach ($groups as $g) echo $opt($g['id'], $g['description']); ?></select></div>
                    <div class="col-md-2"><label class="form-label">Subgrupo</label><select class="form-select form-select-sm" name="subgroup_id" id="bienes_subgroup"><option value="">Todos</option><?php foreach ($subgroups as $s): ?><option value="<?= (int)$s['id'] ?>" data-group="<?= (int)$s['group_id'] ?>"><?= htmlspecialchars($s['description']) ?></option><?php endforeach; ?></select></div>
                    <div class="col-md-2"><label class="form-label">Oficina</label><select class="form-select form-select-sm" name="office_id"><option value="">Todas</option><?php foreach ($offices as $o) echo $opt($o['id'], $o['name']); ?></select></div>
                    <div class="col-md-2"><label class="form-label">Responsable</label><select class="form-select form-select-sm" name="responsible_id"><option value="">Todos</option><?php foreach ($responsibles as $r) echo $opt($r['id'], $respName($r)); ?></select></div>
                    <div class="col-md-2"><label class="form-label">Ubicación (local)</label><select class="form-select form-select-sm" name="location_id"><option value="">Todas</option><?php foreach ($locations as $l) echo $opt($l['id'], $l['name']); ?></select></div>
                    <div class="col-md-2"><label class="form-label">Cuenta contable</label><select class="form-select form-select-sm" name="asset_account"><option value="">Todas</option><?php foreach ($accounts as $a) echo $opt($a['code'], $a['code'] . ($a['name'] ? ' - ' . $a['name'] : '')); ?></select></div>
                </div>
                <div class="filter-group-title mb-1">Fechas, valor y estado</div>
                <div class="row g-2">
                    <div class="col-md-1"><label class="form-label">Año ingreso</label><select class="form-select form-select-sm" name="year"><option value="">Todos</option><?php foreach ($years as $y) echo $opt($y, $y); ?></select></div>
                    <div class="col-md-2"><label class="form-label">Ingreso desde / hasta</label><div class="input-group input-group-sm"><input type="date" class="form-control" name="date_from"><input type="date" class="form-control" name="date_to"></div></div>
                    <div class="col-md-2"><label class="form-label">Adquisición desde / hasta</label><div class="input-group input-group-sm"><input type="date" class="form-control" name="acq_from"><input type="date" class="form-control" name="acq_to"></div></div>
                    <div class="col-md-2"><label class="form-label">Costo histórico desde / hasta</label><div class="input-group input-group-sm"><input type="text" inputmode="decimal" class="form-control" name="value_min" placeholder="0.00"><input type="text" inputmode="decimal" class="form-control" name="value_max" placeholder="0.00"></div></div>
                    <div class="col-md-1"><label class="form-label">Condición física</label><select class="form-select form-select-sm" name="asset_status"><option value="">Todas</option><?php foreach ($conditions as $c) echo $opt($c, $c); ?></select></div>
                    <div class="col-md-1"><label class="form-label">Fuente financ.</label><select class="form-select form-select-sm" name="funding_source_id"><option value="">Todas</option><?php foreach ($fundingSources as $f) echo $opt($f['id'], $f['name']); ?></select></div>
                    <div class="col-md-2"><label class="form-label">Estado del registro</label><select class="form-select form-select-sm" name="record_status"><option value="vigentes">Vigentes (no dados de baja)</option><option value="baja">Dados de baja</option><option value="todos">Todos</option></select></div>
                    <div class="col-md-1"><label class="form-label">Totales por</label><select class="form-select form-select-sm" name="group_by"><option value="">-</option><option value="office">Oficina</option><option value="responsible">Responsable</option><option value="location">Ubicación</option><option value="group">Grupo</option><option value="asset_status">Condición</option><option value="asset_account">Cuenta</option></select></div>
                </div>
                <?php $actions('bienes'); ?>
            </form>
        </div></div>
        <div class="report-chips mb-2" data-type="bienes"></div>
        <div class="card border-0 shadow-sm mb-3 report-totals d-none" data-type="bienes"><div class="card-body py-2"></div></div>
        <div class="card border-0 shadow-sm"><div class="card-body">
            <div class="table-responsive"><table class="table table-sm table-hover align-middle w-100 fs-7" id="table-bienes">
                <thead class="table-light"><tr><th>Código</th><th>Denominación</th><th>Grupo / Subgrupo</th><th>Oficina</th><th>Responsable</th><th>Ubicación</th><th>Cuenta</th><th>Condición</th><th>Ingreso</th><th>Adquisición</th><th class="text-end">Costo hist.</th><th class="text-end">Valor neto</th><th>Registro</th></tr></thead>
            </table></div>
        </div></div>
    </div>

    <?php if ($repPerms['inventario']): ?>
    <!-- ============================== INVENTARIO ============================== -->
    <div class="tab-pane fade" id="pane-inventario">
        <div class="card border-0 shadow-sm mb-3"><div class="card-body">
            <form class="report-form" data-type="inventario" autocomplete="off">
                <div class="row g-2">
                    <div class="col-md-3"><label class="form-label">Campaña (obligatoria)</label><select class="form-select form-select-sm" name="campaign_id" required>
                        <?php if (!$campaigns): ?><option value="">No hay campañas</option><?php endif; ?>
                        <?php foreach ($campaigns as $c) echo $opt($c['id'], $c['year'] . ' · ' . $c['title'] . ($c['status'] === 'CLOSED' ? ' (cerrada)' : ' (en ejecución)')); ?>
                    </select></div>
                    <div class="col-md-2"><label class="form-label">Resultado</label><select class="form-select form-select-sm" name="result"><option value="">Todos</option><option value="PENDIENTE">Pendiente</option><option value="ENCONTRADO">Encontrado</option><option value="NO_ENCONTRADO">No encontrado</option></select></div>
                    <div class="col-md-2"><label class="form-label">Condición constatada</label><select class="form-select form-select-sm" name="asset_status"><option value="">Todas</option><?php foreach ($conditions as $c) echo $opt($c, $c); ?></select></div>
                    <div class="col-md-2"><label class="form-label">Búsqueda</label><input type="text" class="form-control form-control-sm" name="search_text" maxlength="100" placeholder="Código, denominación, serie"></div>
                    <div class="col-md-1"><label class="form-label">Oficina</label><select class="form-select form-select-sm" name="office_id"><option value="">Todas</option><?php foreach ($offices as $o) echo $opt($o['id'], $o['name']); ?></select></div>
                    <div class="col-md-1"><label class="form-label">Responsable</label><select class="form-select form-select-sm" name="responsible_id"><option value="">Todos</option><?php foreach ($responsibles as $r) echo $opt($r['id'], $respName($r)); ?></select></div>
                    <div class="col-md-1"><label class="form-label">Ubicación</label><select class="form-select form-select-sm" name="location_id"><option value="">Todas</option><?php foreach ($locations as $l) echo $opt($l['id'], $l['name']); ?></select></div>
                </div>
                <?php $actions('inventario'); ?>
            </form>
        </div></div>
        <div class="report-chips mb-2" data-type="inventario"></div>
        <div class="card border-0 shadow-sm mb-3 report-totals d-none" data-type="inventario"><div class="card-body py-2"></div></div>
        <div class="card border-0 shadow-sm"><div class="card-body">
            <div class="table-responsive"><table class="table table-sm table-hover align-middle w-100 fs-7" id="table-inventario">
                <thead class="table-light"><tr><th>Código</th><th>Denominación</th><th>Oficina</th><th>Responsable</th><th>Ubicación</th><th>Resultado</th><th>Condición constatada</th><th>Verificado por</th><th>Fecha verificación</th><th>Anulaciones</th><th>Observaciones</th></tr></thead>
            </table></div>
        </div></div>
    </div>
    <?php endif; ?>

    <?php if ($repPerms['movimientos']): ?>
    <!-- ============================== MOVIMIENTOS ============================== -->
    <div class="tab-pane fade" id="pane-movimientos">
        <div class="card border-0 shadow-sm mb-3"><div class="card-body">
            <form class="report-form" data-type="movimientos" autocomplete="off">
                <div class="row g-2">
                    <div class="col-md-2"><label class="form-label">Tipo</label><select class="form-select form-select-sm" name="movement_type"><option value="">Todos</option><?php foreach ($movementTypes as $t) echo $opt($t, $t); ?></select></div>
                    <div class="col-md-2"><label class="form-label">Origen</label><select class="form-select form-select-sm" name="source"><option value="">Todos</option><option value="ADMINISTRATIVO">Administrativo</option><option value="INVENTARIO">Inventario</option><option value="SIN_REGISTRO">No registrado (anterior a Fase 5)</option></select></div>
                    <div class="col-md-2"><label class="form-label">Campaña</label><select class="form-select form-select-sm" name="campaign_id"><option value="">Todas</option><?php foreach ($campaigns as $c) echo $opt($c['id'], $c['year'] . ' · ' . $c['title']); ?></select></div>
                    <div class="col-md-2"><label class="form-label">Bien (código o denominación)</label><input type="text" class="form-control form-control-sm" name="search_text" maxlength="100"></div>
                    <div class="col-md-2"><label class="form-label">Fecha desde / hasta</label><div class="input-group input-group-sm"><input type="date" class="form-control" name="date_from"><input type="date" class="form-control" name="date_to"></div></div>
                    <?php if ($users): ?>
                    <div class="col-md-2"><label class="form-label">Usuario</label><select class="form-select form-select-sm" name="user_id"><option value="">Todos</option><?php foreach ($users as $u) echo $opt($u['id'], $u['full_name']); ?></select></div>
                    <?php endif; ?>
                    <div class="col-md-2"><label class="form-label">Oficina (origen o destino)</label><select class="form-select form-select-sm" name="office_id"><option value="">Todas</option><?php foreach ($offices as $o) echo $opt($o['id'], $o['name']); ?></select></div>
                    <div class="col-md-2"><label class="form-label">Responsable (origen o destino)</label><select class="form-select form-select-sm" name="responsible_id"><option value="">Todos</option><?php foreach ($responsibles as $r) echo $opt($r['id'], $respName($r)); ?></select></div>
                </div>
                <?php $actions('movimientos'); ?>
            </form>
        </div></div>
        <div class="report-chips mb-2" data-type="movimientos"></div>
        <div class="card border-0 shadow-sm mb-3 report-totals d-none" data-type="movimientos"><div class="card-body py-2"></div></div>
        <div class="card border-0 shadow-sm"><div class="card-body">
            <div class="table-responsive"><table class="table table-sm table-hover align-middle w-100 fs-7" id="table-movimientos">
                <thead class="table-light"><tr><th>Fecha</th><th>Tipo</th><th>Origen</th><th>Código</th><th>Denominación</th><th>Responsable (antes → después)</th><th>Oficina / Local (antes → después)</th><th>Condición</th><th>Motivo / Documento</th><th>Usuario</th></tr></thead>
            </table></div>
        </div></div>
    </div>
    <?php endif; ?>

    <?php if ($repPerms['bajas']): ?>
    <!-- ============================== BAJAS ============================== -->
    <div class="tab-pane fade" id="pane-bajas">
        <div class="alert alert-light border small py-2 mb-2"><i class="fa-solid fa-circle-info me-1 text-primary"></i>
            <strong>Bien dado de baja</strong> = baja registrada en el sistema. No equivale a la condición física <strong>"Chatarra"</strong>, que se consulta en la pestaña Bienes.</div>
        <div class="card border-0 shadow-sm mb-3"><div class="card-body">
            <form class="report-form" data-type="bajas" autocomplete="off">
                <div class="row g-2">
                    <div class="col-md-3"><label class="form-label">Bien (código o denominación)</label><input type="text" class="form-control form-control-sm" name="search_text" maxlength="100"></div>
                    <div class="col-md-2"><label class="form-label">Fecha de baja desde / hasta</label><div class="input-group input-group-sm"><input type="date" class="form-control" name="date_from"><input type="date" class="form-control" name="date_to"></div></div>
                    <div class="col-md-2"><label class="form-label">Causal</label><select class="form-select form-select-sm" name="discharge_reason"><option value="">Todas</option><?php foreach ($dischargeReasons as $d) echo $opt($d['code'], $d['code'] . ' - ' . $d['name']); ?></select></div>
                    <div class="col-md-2"><label class="form-label">Oficina</label><select class="form-select form-select-sm" name="office_id"><option value="">Todas</option><?php foreach ($offices as $o) echo $opt($o['id'], $o['name']); ?></select></div>
                    <div class="col-md-2"><label class="form-label">Responsable</label><select class="form-select form-select-sm" name="responsible_id"><option value="">Todos</option><?php foreach ($responsibles as $r) echo $opt($r['id'], $respName($r)); ?></select></div>
                    <?php if ($users): ?>
                    <div class="col-md-1"><label class="form-label">Usuario</label><select class="form-select form-select-sm" name="user_id"><option value="">Todos</option><?php foreach ($users as $u) echo $opt($u['id'], $u['full_name']); ?></select></div>
                    <?php endif; ?>
                </div>
                <?php $actions('bajas'); ?>
            </form>
        </div></div>
        <div class="report-chips mb-2" data-type="bajas"></div>
        <div class="card border-0 shadow-sm mb-3 report-totals d-none" data-type="bajas"><div class="card-body py-2"></div></div>
        <div class="card border-0 shadow-sm"><div class="card-body">
            <div class="table-responsive"><table class="table table-sm table-hover align-middle w-100 fs-7" id="table-bajas">
                <thead class="table-light"><tr><th>Código</th><th>Denominación</th><th>Fecha baja (sistema)</th><th>Fecha baja (documento)</th><th>Causal</th><th>Motivo / Documento</th><th>Responsable</th><th>Oficina</th><th>Ubicación</th><th>Condición física</th><th class="text-end">Costo hist.</th><th>Usuario</th></tr></thead>
            </table></div>
        </div></div>
    </div>
    <?php endif; ?>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const BASE = '<?= BASE_URL ?>';
    const CSRF = '<?= $csrf_token ?>';
    const money = v => (v === null || v === undefined || v === '') ? '-' : Number(v).toLocaleString('es-PE', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    // Fechas seguras: vacía, 0000-00-00 o inválida → "-" (el dato histórico no se altera)
    const fdate = s => { if (!s || s.startsWith('0000-00-00')) return '-'; const p = s.substring(0, 10).split('-'); return p.length === 3 ? `${p[2]}/${p[1]}/${p[0]}` : '-'; };
    const fdt = s => { const d = fdate(s); return d !== '-' && s.length >= 16 ? `${d} ${s.substring(11, 16)}` : d; };
    const e = v => esc(v === null || v === undefined ? '' : String(v));
    const arrow = (a, b) => { a = (a || '').trim(); b = (b || '').trim(); return !a && !b ? '' : `${e(a || '-')} → ${e(b || '-')}`; };
    const badge = (t, cls) => `<span class="badge rounded-pill ${cls}">${e(t)}</span>`;
    const condCls = { 'Bueno': 'bg-success', 'Regular': 'bg-info text-dark', 'Malo': 'bg-warning text-dark', 'Chatarra': 'bg-danger' };

    // Columnas y claves de orden (lista blanca del servidor) de cada consulta
    const CONFIG = {
        bienes: {
            url: '/api/reports/buscar',
            order: ['custom_code', 'type', 'group', 'office', 'responsible', 'location', 'asset_account', 'asset_status', 'entry_date', 'acquisition_date', 'historical_cost', 'net_value', null],
            row: a => [`<span class="fw-bold text-primary">${e(a.custom_code)}</span>`, e(a.type), `${e(a.group_name)}<div class="text-muted small">${e(a.subgroup_name)}</div>`,
                       e(a.office_name), e(a.responsible_name), e(a.location_name), e(a.asset_account), badge(a.asset_status, condCls[a.asset_status] || 'bg-secondary'),
                       fdate(a.entry_date), fdate(a.acquisition_date), `<div class="text-end">${money(a.historical_cost)}</div>`, `<div class="text-end">${money(a.net_value)}</div>`,
                       a.deleted_at ? badge('Dado de baja', 'bg-dark') : badge('Vigente', 'bg-light text-dark border')],
            totals: t => {
                let h = `<div class="d-flex flex-wrap gap-4"><div><div class="text-muted small">Bienes (filtro actual)</div><div class="tot-value">${t.total.toLocaleString()}</div></div>
                         <div><div class="text-muted small">Costo histórico</div><div class="tot-value">S/ ${money(t.historical_cost)}</div></div>
                         <div><div class="text-muted small">Valor neto</div><div class="tot-value">S/ ${money(t.net_value)}</div></div>
                         <div><div class="text-muted small">Condición física</div><div>${Object.entries(t.by_condition).map(([k, v]) => `${e(k)}: <strong>${v}</strong>`).join(' · ')}</div></div>
                         <div><div class="text-muted small">Registro</div><div>Vigentes <strong>${t.vigentes}</strong> · Dados de baja <strong>${t.dados_de_baja}</strong></div></div></div>`;
                if (t.groups && t.groups.length) {
                    h += `<div class="mt-2 small"><span class="text-muted">Totales del filtro por ${e({office:'oficina',responsible:'responsable',location:'ubicación',group:'grupo',asset_status:'condición',asset_account:'cuenta'}[t.group_by] || '')}:</span>
                          <div class="d-flex flex-wrap gap-2 mt-1">${t.groups.map(g => `<span class="badge bg-light text-dark border">${e(g.label)}: ${g.total} · S/ ${money(g.historical_cost)}</span>`).join('')}</div></div>`;
                }
                return h;
            }
        },
        inventario: {
            url: '/api/reports/inventario',
            order: ['custom_code', 'type', 'office', 'responsible', 'location', 'result', null, 'verified_by', 'verified_at', null, null],
            row: r => [`<span class="fw-bold text-primary">${e(r.custom_code)}</span>`, e(r.type), e(r.office_name), e(r.responsible_name), e(r.location_name),
                       badge(r.result, { 'Pendiente': 'bg-warning text-dark', 'Encontrado': 'bg-success', 'No encontrado': 'bg-danger' }[r.result]),
                       e(r.verified_status || ''), e(r.verified_by_name || ''), fdt(r.verified_at), r.annulled_count > 0 ? badge(r.annulled_count, 'bg-secondary') : '', e(r.observations || '')],
            totals: t => {
                const c = t.campaign, s = t.campaign_stats, f = t.filtered;
                return `<div class="small mb-1"><strong>${e(c.title)} (${e(c.year)})</strong> · ${c.status === 'CLOSED' ? 'Cerrada' : 'En ejecución'} · Inicio ${fdate(c.start_date)} · Cierre ${c.closed_at ? fdt(c.closed_at) : '-'}</div>
                        <div class="d-flex flex-wrap gap-4"><div><div class="text-muted small">Campaña completa</div><div>${s.total_assets} bienes · Encontrados <strong>${s.found_count}</strong> · No encontrados <strong>${s.missing_count}</strong> · Pendientes <strong>${s.pending_count}</strong> · Avance ${s.progress_pct}%</div></div>
                        <div><div class="text-muted small">Filtro actual</div><div><strong>${f.total}</strong> bienes · Encontrados ${f.encontrados} · No encontrados ${f.no_encontrados} · Pendientes ${f.pendientes}</div></div></div>`;
            }
        },
        movimientos: {
            url: '/api/reports/movimientos',
            order: ['date', 'type', null, 'custom_code', null, null, null, null, null, 'user'],
            row: m => [fdt(m.created_at) !== '-' ? fdt(m.created_at) : fdate(m.movement_date), e(m.movement_type),
                       m.source === null ? '<span class="text-muted">No registrado</span>' : (m.source === 'INVENTARIO' ? `Inventario ${e(m.campaign_year || '')}` : 'Administrativo'),
                       `<span class="fw-bold text-primary">${e(m.custom_code)}</span>`, e(m.type), arrow(m.origin_responsible_name, m.target_responsible_name),
                       arrow([m.origin_office_name, m.origin_location_name].filter(Boolean).join(' / '), [m.target_office_name, m.target_location_name].filter(Boolean).join(' / ')),
                       arrow(m.status_before, m.status_after), e(m.reason || m.observations || '') + (m.document_reference ? `<div class="text-muted small">Doc.: ${e(m.document_reference)}</div>` : ''), e(m.user_name || '')],
            totals: t => `<div class="d-flex flex-wrap gap-4"><div><div class="text-muted small">Movimientos (filtro actual)</div><div class="tot-value">${t.total}</div></div>
                          <div><div class="text-muted small">Por tipo</div><div>${Object.entries(t.by_type).map(([k, v]) => `${e(k)}: <strong>${v}</strong>`).join(' · ') || '-'}</div></div></div>`
        },
        bajas: {
            url: '/api/reports/bajas',
            order: ['custom_code', 'type', 'baja_date', null, null, null, null, null, null, null, 'historical_cost', null],
            row: b => [`<span class="fw-bold text-primary">${e(b.custom_code)}</span>`, e(b.type), fdt(b.deleted_at), fdate(b.discharge_date),
                       e((b.discharge_reason || '') + (b.discharge_reason_name && b.discharge_reason_name !== b.discharge_reason ? ' - ' + b.discharge_reason_name : '')),
                       e(b.movement_reason || '') + ((b.movement_document || b.discharge_document) ? `<div class="text-muted small">Doc.: ${e(b.movement_document || b.discharge_document)}</div>` : ''),
                       e(b.responsible_name), e(b.office_name), e(b.location_name), e(b.asset_status), `<div class="text-end">${money(b.historical_cost)}</div>`, e(b.user_name || '')],
            totals: t => `<div class="d-flex flex-wrap gap-4"><div><div class="text-muted small">Bienes dados de baja (filtro actual)</div><div class="tot-value">${t.total}</div></div>
                          <div><div class="text-muted small">Costo histórico</div><div class="tot-value">S/ ${money(t.historical_cost)}</div></div>
                          <div><div class="text-muted small">Valor neto</div><div class="tot-value">S/ ${money(t.net_value)}</div></div>
                          ${t.sin_movimiento ? `<div class="text-muted small">${t.sin_movimiento} sin movimiento de baja registrado</div>` : ''}</div>`
        }
    };

    const formOf = type => document.querySelector(`.report-form[data-type="${type}"]`);
    const params = type => {
        const p = {};
        new FormData(formOf(type)).forEach((v, k) => { if (String(v).trim() !== '') p[k] = String(v).trim(); });
        return p;
    };
    const tables = {};
    const lastOrder = {};

    function initTable(type) {
        if (tables[type]) return tables[type];
        const cfg = CONFIG[type];
        $.fn.dataTable.ext.errMode = 'none';
        tables[type] = $(`#table-${type}`).DataTable({
            serverSide: true, processing: true, searching: false, pageLength: 25, lengthMenu: [10, 25, 50, 100, 200],
            order: [], columnDefs: cfg.order.map((k, i) => ({ targets: i, orderable: k !== null })),
            language: { url: 'https://cdn.datatables.net/plug-ins/1.13.4/i18n/es-ES.json' },
            ajax: function (dt, callback) {
                const o = dt.order && dt.order.length ? dt.order[0] : null;
                const p = Object.assign(params(type), { csrf_token: CSRF, draw: dt.draw, start: dt.start, length: dt.length });
                if (o && cfg.order[o.column]) { p.order_by = cfg.order[o.column]; p.order_dir = o.dir; }
                lastOrder[type] = { order_by: p.order_by, order_dir: p.order_dir };
                $.ajax({ url: BASE + cfg.url, type: 'POST', data: p, dataType: 'json' })
                    .done(res => {
                        const d = res.data;
                        renderTotals(type, d.totals);
                        callback({ draw: d.draw, recordsTotal: d.recordsTotal, recordsFiltered: d.recordsFiltered, data: d.rows.map(cfg.row) });
                    })
                    .fail(xhr => {
                        Swal.fire({ titleText: 'No se pudo consultar', text: xhr.responseJSON?.message || 'Error al generar el reporte.', icon: xhr.status === 422 ? 'warning' : 'error' });
                        renderTotals(type, null);
                        callback({ draw: dt.draw, recordsTotal: 0, recordsFiltered: 0, data: [] });
                    });
            }
        });
        return tables[type];
    }

    // Filtros activos (descritos por el servidor) y totales del conjunto filtrado
    function renderTotals(type, t) {
        const box = document.querySelector(`.report-totals[data-type="${type}"]`);
        const chips = document.querySelector(`.report-chips[data-type="${type}"]`);
        if (!t) { box.classList.add('d-none'); chips.innerHTML = ''; return; }
        box.querySelector('.card-body').innerHTML = CONFIG[type].totals(t);
        box.classList.remove('d-none');
        const applied = Object.entries(t.applied || {});
        chips.innerHTML = applied.length
            ? '<span class="text-muted small me-1">Filtros activos:</span>' + applied.map(([k, v]) => `<span class="badge bg-primary bg-opacity-10 text-primary border report-chip me-1">${e(k)}: ${e(v)}</span>`).join('')
            : '<span class="text-muted small">Sin filtros: se muestran todos los registros visibles.</span>';
    }

    document.querySelectorAll('.report-form').forEach(f => f.addEventListener('submit', ev => {
        ev.preventDefault();
        initTable(f.dataset.type).ajax.reload();
    }));
    document.querySelectorAll('.btn-clear').forEach(b => b.addEventListener('click', () => {
        const f = formOf(b.dataset.type);
        f.reset();
        initTable(b.dataset.type).ajax.reload();
    }));
    // Exportar: mismos filtros y mismo orden que la tabla en pantalla
    document.querySelectorAll('.btn-export').forEach(b => b.addEventListener('click', () => {
        const type = b.dataset.type;
        const p = Object.assign(params(type), lastOrder[type] || {});
        Object.keys(p).forEach(k => p[k] === undefined && delete p[k]);
        window.open(`${BASE}/reports/${b.dataset.format}/${type}?${new URLSearchParams(p).toString()}`, '_blank');
    }));
    // Subgrupos según el grupo elegido
    const grp = document.getElementById('bienes_group'), sub = document.getElementById('bienes_subgroup');
    grp.addEventListener('change', () => {
        [...sub.options].forEach(o => { if (o.value) o.hidden = grp.value !== '' && o.dataset.group !== grp.value; });
        if (sub.selectedOptions[0]?.hidden) sub.value = '';
    });
    // Carga inicial de la pestaña visible y carga diferida de las demás
    initTable('bienes');
    document.querySelectorAll('#reportTabs [data-type]').forEach(btn => btn.addEventListener('shown.bs.tab', () => {
        const t = initTable(btn.dataset.type);
        t.columns.adjust();
    }));
});
</script>
