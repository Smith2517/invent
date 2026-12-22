<?php
/**
 * Dashboard (Fase 7; Fase 8: modelo operativo, sin costos ni depreciación). Tres bloques independientes, cada uno con
 * su universo y sus filtros:
 *   A. Padrón actual · B. Inventario de una campaña · C. Movimientos de un período.
 * Los datos llegan por AJAX desde /api/dashboard/* (validados y calculados en el servidor); si un bloque falla,
 * los demás se siguen mostrando.
 */
$currentYear = (int)date('Y');
?>
<!-- Importar Chart.js para inicialización de gráficos -->
<script src="<?= BASE_URL . ASSET_URL_PREFIX ?>/assets/vendor/chartjs-4.6.1/chart.umd.min.js"></script>
<style>
.dash-universe { font-size: .75rem; color: #64748b; }
.dash-block-error { font-size: .85rem; }
.kpi-card .kpi-sub { font-size: .72rem; color: #64748b; }
</style>

<!-- Fila de Banner de Bienvenida -->
<div class="row mb-4">
    <div class="col-12">
        <div class="card bg-primary text-white border-0 overflow-hidden shadow-sm position-relative" style="border-radius: 16px;">
            <div class="card-body p-4">
                <div class="row align-items-center position-relative z-index-1">
                    <div class="col-lg-8">
                        <h2 class="fw-bold mb-2">¡Hola, <?= htmlspecialchars($currentUserFullName) ?>!</h2>
                        <p class="mb-3 opacity-75">Panel de consulta del patrimonio de EPS RIOJA. Cada bloque indica qué universo de datos representa.</p>
                        <a href="<?= BASE_URL ?>/bienes" class="btn btn-light text-primary fw-medium px-4 py-2 rounded-3">
                            <i class="fa-solid fa-laptop me-2"></i> Ir a Bienes Patrimoniales
                        </a>
                    </div>
                </div>
            </div>
            <div class="position-absolute end-0 bottom-0 opacity-10 translate-middle-y me-5 d-none d-lg-block">
                <i class="fa-solid fa-boxes-stacked" style="font-size: 8rem;"></i>
            </div>
        </div>
    </div>
</div>

<!-- =============================== A. PADRÓN ACTUAL =============================== -->
<section class="mb-4" id="blockPadron">
    <div class="d-flex flex-wrap align-items-end justify-content-between gap-2 mb-2">
        <div>
            <h5 class="fw-bold text-dark m-0"><i class="fa-solid fa-boxes-stacked text-primary me-2"></i>Padrón actual de bienes</h5>
            <div class="dash-universe">
                Universo: padrón completo de bienes en su estado actual. No depende de las campañas de inventario.
            </div>
        </div>
        <form class="d-flex flex-wrap gap-2 align-items-end" id="padronFilters" autocomplete="off">
            <div><label class="form-label small mb-0">Año de ingreso</label>
                <select class="form-select form-select-sm" name="year"><option value="">Todos</option>
                    <?php foreach ($years as $y): ?><option value="<?= (int)$y ?>"><?= (int)$y ?></option><?php endforeach; ?></select></div>
            <div><label class="form-label small mb-0">Oficina</label>
                <select class="form-select form-select-sm" name="office_id" style="max-width: 220px"><option value="">Todas</option>
                    <?php foreach ($offices as $o): ?><option value="<?= (int)$o['id'] ?>"><?= htmlspecialchars($o['name']) ?></option><?php endforeach; ?></select></div>
            <div><label class="form-label small mb-0">Condición física</label>
                <select class="form-select form-select-sm" name="asset_status"><option value="">Todas</option>
                    <?php foreach ($conditions as $c): ?><option><?= htmlspecialchars($c) ?></option><?php endforeach; ?></select></div>
            <button type="button" class="btn btn-sm btn-outline-secondary" id="padronClear"><i class="fa-solid fa-eraser me-1"></i>Limpiar</button>
        </form>
    </div>
    <div class="small text-primary mb-2" id="padronApplied"></div>
    <div class="dash-block-error alert alert-warning d-none" id="padronError"></div>

    <div class="row g-3 mb-3" id="padronCards">
        <?php
        $cards = [
            ['registered', 'Bienes registrados', 'fa-box-open', 'primary', 'Activos + archivados + dados de baja'],
            ['activos', 'Activos', 'fa-circle-check', 'success', 'En uso operativo'],
            ['archivados', 'Archivados', 'fa-box-archive', 'secondary', 'En el padrón, sin uso operativo'],
            ['dados_de_baja', 'Dados de baja', 'fa-ban', 'dark', 'Sólo histórico (no es "Chatarra")'],
            ['con_foto', 'Con fotografía', 'fa-image', 'info', 'Activos y archivados'],
            ['con_qr', 'Con QR', 'fa-qrcode', 'warning', 'Activos y archivados'],
        ];
        foreach ($cards as [$key, $label, $icon, $color, $sub]): ?>
        <div class="col-6 col-md-4 col-xl-2">
            <div class="card border-0 shadow-sm h-100"><div class="card-body kpi-card">
                <div>
                    <span class="text-muted small fw-medium"><?= $label ?></span>
                    <h4 class="fw-bold text-dark mt-1 mb-0" data-card="<?= $key ?>">…</h4>
                    <div class="kpi-sub" data-card-sub="<?= $key ?>"><?= $sub ?></div>
                </div>
                <div class="kpi-icon bg-<?= $color ?> bg-opacity-10 text-<?= $color ?>"><i class="fa-solid <?= $icon ?>"></i></div>
            </div></div>
        </div>
        <?php endforeach; ?>
    </div>

    <div class="row g-3">
        <div class="col-lg-4">
            <div class="card border-0 shadow-sm h-100"><div class="card-body">
                <h6 class="fw-bold text-dark mb-0">Condición física (activos y archivados)</h6>
                <div class="dash-universe mb-2">Suma = padrón operativo del filtro. "Chatarra" es una condición física, no una baja.</div>
                <div style="height: 230px"><canvas id="chartCondition"></canvas></div>
                <div class="text-muted small text-center d-none" id="conditionEmpty">Sin datos para el filtro seleccionado.</div>
            </div></div>
        </div>
        <div class="col-lg-4">
            <div class="card border-0 shadow-sm h-100"><div class="card-body">
                <div class="d-flex justify-content-between align-items-center">
                    <h6 class="fw-bold text-dark mb-0">Distribución</h6>
                    <select class="form-select form-select-sm w-auto" id="distSelect">
                        <option value="office">Por oficina</option><option value="location">Por ubicación</option>
                        <option value="responsible">Por responsable</option><option value="category">Por categoría</option>
                        <option value="operational_status">Por estado operativo</option>
                    </select>
                </div>
                <div class="dash-universe mb-2" id="distUniverse">Los <?= 10 ?> mayores; el resto se agrupa en "Otros" (la suma es igual al padrón operativo del filtro).</div>
                <div id="distList" class="d-flex flex-column gap-2"></div>
            </div></div>
        </div>
        <div class="col-lg-4">
            <div class="card border-0 shadow-sm h-100"><div class="card-body">
                <div class="d-flex justify-content-between align-items-center">
                    <h6 class="fw-bold text-dark mb-0">Bienes ingresados por mes</h6>
                    <select class="form-select form-select-sm w-auto" id="entriesYear">
                        <?php $ys = $years ?: [$currentYear]; if (!in_array($currentYear, $ys, true)) array_unshift($ys, $currentYear);
                        foreach ($ys as $y): ?><option value="<?= (int)$y ?>" <?= (int)$y === $currentYear ? 'selected' : '' ?>><?= (int)$y ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div class="dash-universe mb-2">Enero a diciembre de UN solo año, por fecha de ingreso (cualquier estado operativo actual). Aplica oficina y condición del padrón.</div>
                <div style="height: 210px"><canvas id="chartEntries"></canvas></div>
                <div class="dash-block-error text-danger d-none" id="entriesError"></div>
            </div></div>
        </div>
    </div>
</section>

<!-- =============================== B. INVENTARIO =============================== -->
<?php if ($dashPerms['inventory']): ?>
<section class="mb-4" id="blockInventory">
    <div class="d-flex flex-wrap align-items-end justify-content-between gap-2 mb-2">
        <div>
            <h5 class="fw-bold text-dark m-0"><i class="fa-solid fa-clipboard-check text-success me-2"></i>Inventario físico</h5>
            <div class="dash-universe">Universo: el padrón de <strong>la campaña seleccionada</strong> (nunca mezcla campañas). Avance = verificaciones vigentes ÷ padrón de la campaña × 100; las anulaciones no cuentan.</div>
        </div>
        <div><label class="form-label small mb-0">Campaña</label>
            <select class="form-select form-select-sm" id="campaignSelect" style="min-width: 260px">
                <?php if (!$campaigns): ?><option value="">Sin campañas registradas</option><?php endif; ?>
                <?php foreach ($campaigns as $c): ?>
                <option value="<?= (int)$c['id'] ?>" <?= (int)$c['id'] === $defaultCampaign ? 'selected' : '' ?>><?= (int)$c['year'] ?> · <?= htmlspecialchars($c['title']) ?> (<?= $c['status'] === 'CLOSED' ? 'cerrada' : 'abierta' ?>)</option>
                <?php endforeach; ?>
            </select></div>
    </div>
    <div class="dash-block-error alert alert-warning d-none" id="inventoryError"></div>
    <div class="card border-0 shadow-sm" id="inventoryBody"><div class="card-body">
        <div class="d-flex flex-wrap gap-3 align-items-center small mb-3" id="campaignInfo"></div>
        <div class="row g-3">
            <div class="col-lg-8">
                <div class="row g-2 text-center" id="inventoryCards">
                    <?php foreach ([['padron', 'Padrón de la campaña'], ['verified', 'Verificados'], ['found', 'Encontrados'], ['missing', 'No encontrados'], ['pending', 'Pendientes'], ['annulled', 'Anulaciones']] as [$k, $l]): ?>
                    <div class="col-4 col-md-2"><div class="border rounded-3 p-2 h-100">
                        <div class="text-muted small"><?= $l ?></div><div class="fw-bold fs-5" data-inv="<?= $k ?>">…</div><div class="kpi-sub" data-inv-pct="<?= $k ?>"></div>
                    </div></div>
                    <?php endforeach; ?>
                </div>
                <div class="mt-3">
                    <div class="d-flex justify-content-between small"><span class="fw-semibold">Avance de la campaña</span><span id="invProgressText">…</span></div>
                    <div class="progress" style="height: 10px"><div class="progress-bar bg-success" id="invProgressBar" style="width: 0%"></div></div>
                </div>
            </div>
            <div class="col-lg-4">
                <h6 class="fw-bold text-dark mb-0 small">Condición constatada (encontrados)</h6>
                <div style="height: 170px"><canvas id="chartInventoryCondition"></canvas></div>
                <div class="text-muted small text-center d-none" id="invConditionEmpty">Esta campaña no tiene verificaciones.</div>
            </div>
        </div>
    </div></div>
</section>
<?php endif; ?>

<!-- =============================== C. MOVIMIENTOS =============================== -->
<?php if ($dashPerms['movements']): ?>
<section class="mb-4" id="blockMovements">
    <div class="d-flex flex-wrap align-items-end justify-content-between gap-2 mb-2">
        <div>
            <h5 class="fw-bold text-dark m-0"><i class="fa-solid fa-right-left text-warning me-2"></i>Movimientos patrimoniales</h5>
            <div class="dash-universe">Universo: movimientos con fecha de movimiento dentro del período. El origen distingue administrativo e inventario.</div>
        </div>
        <form class="d-flex flex-wrap gap-2 align-items-end" id="movFilters" autocomplete="off">
            <div><label class="form-label small mb-0">Desde</label><input type="date" class="form-control form-control-sm" name="date_from" value="<?= $currentYear ?>-01-01"></div>
            <div><label class="form-label small mb-0">Hasta</label><input type="date" class="form-control form-control-sm" name="date_to" value="<?= date('Y-m-d') ?>"></div>
            <div><label class="form-label small mb-0">Origen</label>
                <select class="form-select form-select-sm" name="source"><option value="">Todos</option><option value="ADMINISTRATIVO">Administrativo</option>
                    <option value="INVENTARIO">Inventario</option><option value="SIN_REGISTRO">No registrado (anteriores a la Fase 5)</option></select></div>
            <button type="button" class="btn btn-sm btn-outline-secondary" id="movClear"><i class="fa-solid fa-eraser me-1"></i>Año en curso</button>
        </form>
    </div>
    <div class="dash-block-error alert alert-warning d-none" id="movementsError"></div>
    <div class="card border-0 shadow-sm" id="movementsBody"><div class="card-body">
        <div class="row g-3 align-items-center">
            <div class="col-md-3 text-center">
                <div class="text-muted small">Movimientos del período</div>
                <div class="fw-bold display-6" id="movTotal">…</div>
                <div class="kpi-sub" id="movPeriod"></div>
                <div class="small mt-2" id="movSources"></div>
            </div>
            <div class="col-md-9">
                <div style="height: 200px"><canvas id="chartMovements"></canvas></div>
                <div class="text-muted small text-center d-none" id="movEmpty">Sin datos para el período seleccionado.</div>
            </div>
        </div>
    </div></div>
</section>
<?php endif; ?>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const BASE = '<?= BASE_URL ?>';
    const COND_COLORS = { 'Nuevo': '#20c997', 'Bueno': '#198754', 'Regular': '#0dcaf0', 'Malo': '#ffc107', 'Chatarra': '#dc3545', 'Para Reparación': '#6f42c1', 'Para Baja': '#343a40' };
    const MONTHS = ['Ene', 'Feb', 'Mar', 'Abr', 'May', 'Jun', 'Jul', 'Ago', 'Sep', 'Oct', 'Nov', 'Dic'];
    // Números seguros: nunca NaN / Infinity / undefined en pantalla
    const num = v => Number.isFinite(Number(v)) ? Number(v) : 0;
    const int = v => num(v).toLocaleString('es-PE');
    const pct = v => `${num(v).toLocaleString('es-PE', { maximumFractionDigits: 1 })}%`;
    const fdate = s => { if (!s || String(s).startsWith('0000-00-00')) return '-'; const p = String(s).substring(0, 10).split('-'); return p.length === 3 ? `${p[2]}/${p[1]}/${p[0]}` : '-'; };
    const qs = form => new URLSearchParams([...new FormData(form)].filter(([, v]) => String(v).trim() !== '')).toString();
    const charts = {};
    function drawChart(id, config) {
        if (charts[id]) charts[id].destroy();
        charts[id] = new Chart(document.getElementById(id), config);
    }
    // Petición de un bloque: los errores se muestran en ese bloque sin afectar a los demás
    function load(url, errorBox, onData) {
        const box = document.getElementById(errorBox);
        return fetch(BASE + url, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
            .then(r => r.json().then(j => ({ ok: r.ok, j })).catch(() => ({ ok: false, j: {} })))
            .then(({ ok, j }) => {
                if (!ok || !j.success) throw new Error(j.message || 'No se pudo cargar este bloque.');
                box.classList.add('d-none');
                onData(j.data);
            })
            .catch(err => { box.textContent = err.message || 'No se pudo cargar este bloque.'; box.classList.remove('d-none'); });
    }

    // ---------------- A. Padrón ----------------
    const padronForm = document.getElementById('padronFilters');
    let padronData = null;
    function renderDist() {
        const list = document.getElementById('distList');
        const key = document.getElementById('distSelect').value;
        const rows = (padronData?.distributions || {})[key] || [];
        document.getElementById('distUniverse').textContent = key === 'operational_status'
            ? 'Todos los bienes registrados del filtro, por estado operativo.'
            : 'Los 10 mayores; el resto se agrupa en "Otros" (la suma es igual al padrón operativo del filtro: activos y archivados).';
        if (!rows.length) { list.innerHTML = '<div class="text-muted small">Sin datos para el filtro seleccionado.</div>'; return; }
        list.innerHTML = rows.map(r => `
            <div><div class="d-flex justify-content-between small"><span class="text-truncate fw-semibold" style="max-width: 70%" title="${esc(r.label)}">${esc(r.label)}</span>
                <span class="text-muted">${int(r.total)} (${pct(r.pct)})</span></div>
            <div class="progress" style="height: 5px"><div class="progress-bar ${r.others ? 'bg-secondary' : 'bg-primary'}" style="width: ${Math.min(100, num(r.pct))}%"></div></div></div>`).join('');
    }
    function loadPadron() {
        const q = qs(padronForm);
        load(`/api/dashboard/padron?${q}`, 'padronError', d => {
            padronData = d;
            const c = d.cards;
            const set = (k, v) => { document.querySelector(`[data-card="${k}"]`).textContent = v; };
            set('registered', int(c.registered)); set('activos', int(c.activos)); set('archivados', int(c.archivados)); set('dados_de_baja', int(c.dados_de_baja));
            set('con_foto', int(c.con_foto)); set('con_qr', int(c.con_qr));
            const sub = (k, t) => { document.querySelector(`[data-card-sub="${k}"]`).textContent = t; };
            sub('registered', c.sin_categoria > 0 ? `${int(c.sin_categoria)} activos/archivados SIN CATEGORÍA` : 'Activos + archivados + dados de baja');
            sub('activos', `${pct(c.activos_pct)} de los registrados`);
            sub('archivados', `${pct(c.archivados_pct)} de los registrados`);
            sub('dados_de_baja', `${pct(c.baja_pct)} · sólo histórico (no es "Chatarra")`);
            sub('con_foto', `${pct(c.con_foto_pct)} · sin foto: ${int(c.sin_foto)}`);
            sub('con_qr', `${pct(c.con_qr_pct)} · sin QR: ${int(c.sin_qr)}`);
            const applied = Object.entries(d.applied || {});
            document.getElementById('padronApplied').innerHTML = applied.length ? 'Filtros activos: ' + applied.map(([k, v]) => `<span class="badge bg-primary bg-opacity-10 text-primary border me-1">${esc(k)}: ${esc(v)}</span>`).join('') : '';
            const cond = d.by_condition || {};
            const total = Object.values(cond).reduce((a, b) => a + num(b), 0);
            document.getElementById('conditionEmpty').classList.toggle('d-none', total > 0);
            drawChart('chartCondition', { type: 'doughnut',
                data: { labels: Object.keys(cond), datasets: [{ data: Object.values(cond).map(num), backgroundColor: Object.keys(cond).map(k => COND_COLORS[k] || '#6c757d'), borderWidth: 0 }] },
                options: { maintainAspectRatio: false, cutout: '65%', plugins: { legend: { position: 'bottom', labels: { boxWidth: 10 } },
                    tooltip: { callbacks: { label: x => `${x.label}: ${int(x.raw)} bienes (${pct(total ? x.raw * 100 / total : 0)})` } } } } });
            renderDist();
        });
        loadEntries();
    }
    function loadEntries() {
        const year = document.getElementById('entriesYear').value;
        const f = new URLSearchParams(qs(padronForm)); f.delete('year'); f.set('year', year);
        load(`/api/dashboard/ingresos?${f.toString()}`, 'entriesError', d => {
            drawChart('chartEntries', { type: 'bar',
                data: { labels: MONTHS, datasets: [{ label: `Bienes ingresados en ${d.year}`, data: (d.months || []).map(num), backgroundColor: '#0d6efd' }] },
                options: { maintainAspectRatio: false, plugins: { legend: { display: false }, title: { display: true, text: `${int(d.total)} bienes ingresados en ${d.year}` } },
                    scales: { y: { beginAtZero: true, ticks: { precision: 0 }, title: { display: true, text: 'Bienes' } } } } });
        });
    }
    padronForm.addEventListener('change', loadPadron);
    document.getElementById('padronClear').addEventListener('click', () => { padronForm.reset(); loadPadron(); });
    document.getElementById('distSelect').addEventListener('change', renderDist);
    document.getElementById('entriesYear').addEventListener('change', loadEntries);
    loadPadron();

    // ---------------- B. Inventario ----------------
    const campaignSelect = document.getElementById('campaignSelect');
    function loadInventory() {
        if (!campaignSelect.value) {
            document.getElementById('inventoryError').textContent = 'Sin campaña seleccionada.';
            document.getElementById('inventoryError').classList.remove('d-none');
            document.getElementById('inventoryBody').classList.add('d-none');
            return;
        }
        load(`/api/dashboard/inventario?campaign_id=${encodeURIComponent(campaignSelect.value)}`, 'inventoryError', d => {
            document.getElementById('inventoryBody').classList.remove('d-none');
            const c = d.campaign, k = d.cards;
            document.getElementById('campaignInfo').innerHTML =
                `<span class="fw-bold">${esc(c.title)}</span><span>Año ${esc(c.year)}</span>`
                + `<span class="badge ${c.status === 'CLOSED' ? 'bg-secondary' : 'bg-success'}">${c.status === 'CLOSED' ? 'CERRADA' : 'ABIERTA'}</span>`
                + `<span>Inicio: ${fdate(c.start_date)}</span><span>Cierre: ${c.closed_at ? fdate(c.closed_at) + ' ' + esc(String(c.closed_at).substring(11, 16)) + (c.closed_by_name ? ' por ' + esc(c.closed_by_name) : '') : '-'}</span>`;
            const set = (key, v, p) => { document.querySelector(`[data-inv="${key}"]`).textContent = v; document.querySelector(`[data-inv-pct="${key}"]`).textContent = p ?? ''; };
            if (!d.has_padron) {
                ['padron', 'verified', 'found', 'missing', 'pending', 'annulled'].forEach(x => set(x, '-', ''));
                document.getElementById('invProgressText').textContent = 'Sin padrón';
                document.getElementById('invProgressBar').style.width = '0%';
            } else {
                set('padron', int(k.padron)); set('verified', int(k.verified), pct(k.progress_pct)); set('found', int(k.found), pct(k.found_pct));
                set('missing', int(k.missing), pct(k.missing_pct)); set('pending', int(k.pending), pct(k.pending_pct));
                set('annulled', int(k.annulled), k.annulled ? `${int(k.annulled_assets)} bien(es)` : '');
                document.getElementById('invProgressText').textContent = `${pct(k.progress_pct)} · ${int(k.verified)} de ${int(k.padron)}`;
                document.getElementById('invProgressBar').style.width = `${Math.min(100, Math.max(0, num(k.progress_pct)))}%`;
            }
            const cond = d.by_condition || {};
            const total = Object.values(cond).reduce((a, b) => a + num(b), 0);
            document.getElementById('invConditionEmpty').classList.toggle('d-none', total > 0);
            drawChart('chartInventoryCondition', { type: 'bar',
                data: { labels: Object.keys(cond), datasets: [{ label: 'Bienes encontrados', data: Object.values(cond).map(num), backgroundColor: Object.keys(cond).map(x => COND_COLORS[x]) }] },
                options: { maintainAspectRatio: false, plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true, ticks: { precision: 0 } } } } });
        });
    }
    if (campaignSelect) { campaignSelect.addEventListener('change', loadInventory); loadInventory(); }

    // ---------------- C. Movimientos ----------------
    const movForm = document.getElementById('movFilters');
    function loadMovements() {
        load(`/api/dashboard/movimientos?${qs(movForm)}`, 'movementsError', d => {
            document.getElementById('movTotal').textContent = int(d.total);
            document.getElementById('movPeriod').textContent = `del ${fdate(d.period.from)} al ${fdate(d.period.to)}`;
            const s = d.by_source || {};
            document.getElementById('movSources').innerHTML = `Administrativo: <strong>${int(s.ADMINISTRATIVO)}</strong><br>Inventario: <strong>${int(s.INVENTARIO)}</strong><br><span class="text-muted">No registrado: ${int(s.NO_REGISTRADO)}</span>`;
            document.getElementById('movEmpty').classList.toggle('d-none', num(d.total) > 0);
            drawChart('chartMovements', { type: 'bar',
                data: { labels: Object.keys(d.by_type), datasets: [{ label: 'Movimientos', data: Object.values(d.by_type).map(num), backgroundColor: '#fd7e14' }] },
                options: { indexAxis: 'y', maintainAspectRatio: false, plugins: { legend: { display: false } }, scales: { x: { beginAtZero: true, ticks: { precision: 0 }, title: { display: true, text: 'Movimientos' } } } } });
        });
    }
    if (movForm) {
        movForm.addEventListener('change', loadMovements);
        document.getElementById('movClear').addEventListener('click', () => { movForm.reset(); loadMovements(); });
        loadMovements();
    }
});
</script>
