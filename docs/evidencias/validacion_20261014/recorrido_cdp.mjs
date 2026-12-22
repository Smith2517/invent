// TEMPORAL (validación 2026-10-14): recorrido del sistema web en Chrome sin interfaz (protocolo DevTools) contra tres
// servidores php -S AISLADOS (db_patrimonio_validacion_test): 8095 login real, 8097 administrador, 8096 usuario de consulta.
// Registra errores JS, respuestas HTTP >= 400 y capturas. Uso: node recorrido_cdp.mjs <carpeta>
import { spawn } from 'node:child_process';
import { writeFileSync, readFileSync, mkdirSync } from 'node:fs';

const DIR = process.argv[2];
const OUT = `${DIR}/capturas`;
mkdirSync(OUT, { recursive: true });
const ST = JSON.parse(readFileSync(`${DIR}/navegador_estado.json`, 'utf8'));
const SECRET = readFileSync(`${DIR}/navegador_secreto.txt`, 'utf8').trim();
const ADMIN = 'http://127.0.0.1:8097/invent', LOGIN = 'http://127.0.0.1:8095/invent', CONSULTA = 'http://127.0.0.1:8096/invent';
const CAMP = ST.campaign;
const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
const chrome = spawn('C:/Program Files/Google/Chrome/Application/chrome.exe', ['--headless=new', '--remote-debugging-port=9334',
  `--user-data-dir=${DIR}/chrome_perfil`, '--window-size=1400,1100', '--no-first-run', 'about:blank']);
let page;
for (let i = 0; i < 60 && !page; i++) {
  await sleep(250);
  try { page = (await (await fetch('http://127.0.0.1:9334/json')).json()).find((t) => t.type === 'page'); } catch {}
}
const ws = new WebSocket(page.webSocketDebuggerUrl);
await new Promise((r) => ws.addEventListener('open', r));
let seq = 0;
const pending = new Map();
const jsErrors = [];
const http = [];
ws.addEventListener('message', (m) => {
  const msg = JSON.parse(m.data);
  if (msg.id && pending.has(msg.id)) { pending.get(msg.id)(msg); pending.delete(msg.id); return; }
  if (msg.method === 'Runtime.exceptionThrown') jsErrors.push('EXCEPCIÓN: ' + (msg.params.exceptionDetails.exception?.description || msg.params.exceptionDetails.text));
  if (msg.method === 'Runtime.consoleAPICalled' && msg.params.type === 'error') jsErrors.push('console.error: ' + msg.params.args.map((a) => a.value ?? a.description).join(' '));
  if (msg.method === 'Network.responseReceived') {
    const { status, url } = msg.params.response;
    if (status >= 400 && !/cdn|fonts\.g|favicon/i.test(url)) http.push({ status, url: url.replace(/^http:\/\/127\.0\.0\.1:\d+/, '') });
  }
});
const send = (method, params = {}) => new Promise((r) => { const id = ++seq; pending.set(id, r); ws.send(JSON.stringify({ id, method, params })); });
const js = async (expr) => {
  const r = await send('Runtime.evaluate', { expression: expr, awaitPromise: true, returnByValue: true });
  if (r.result?.exceptionDetails) throw new Error('evaluate: ' + JSON.stringify(r.result.exceptionDetails.exception?.description || r.result.exceptionDetails.text));
  return r.result?.result?.value;
};
const waitFor = async (expr, label, ms = 15000) => {
  for (let t = 0; t < ms; t += 200) { if (await js(`(()=>{try{return !!(${expr})}catch(e){return false}})()`)) return; await sleep(200); }
  throw new Error('Tiempo agotado esperando: ' + label);
};
const go = async (url, needJq = true) => { await send('Page.navigate', { url }); await sleep(700); await waitFor(`document.readyState==="complete"${needJq ? ' && window.jQuery' : ''}`, 'carga ' + url); await sleep(700); };
const shot = async (name) => { const r = await send('Page.captureScreenshot', { format: 'png', captureBeyondViewport: true }); writeFileSync(`${OUT}/${name}.png`, Buffer.from(r.result.data, 'base64')); };
const swalText = async () => { await waitFor('document.querySelector(".swal2-popup.swal2-show")', 'diálogo'); return (await js('document.querySelector(".swal2-popup").innerText')).replace(/\s+/g, ' ').trim(); };
const swalOk = async () => { const t = await swalText(); await js('document.querySelector(".swal2-confirm").click()'); await sleep(800); return t; };
const csrfFetch = (path, data) => js(`(async()=>{const t=document.querySelector('#logoutForm [name=csrf_token]').value;const b=new URLSearchParams(Object.assign({csrf_token:t},${JSON.stringify(data)}));const r=await fetch(location.origin+'/invent'+${JSON.stringify(path)},{method:'POST',body:b,headers:{'X-Requested-With':'XMLHttpRequest'}});let j=null;try{j=await r.json()}catch(e){}return {status:r.status,success:j&&j.success,message:j&&j.message}})()`);
const results = [];
const step = (area, label, ok, detail = '') => { results.push({ area, label, ok, detail }); console.log(`${ok ? 'OK   ' : 'FALLA'} [${area}] ${label}${detail ? ' — ' + String(detail).slice(0, 220) : ''}`); };
const section = async (area, fn) => { try { await fn(); } catch (e) { step(area, 'Sección interrumpida', false, e.message); try { await shot(`99_error_${area}`); } catch {} } };
const tile = (k) => js(`$('[data-summary="${k}"]').first().text().trim()`);

await send('Runtime.enable'); await send('Page.enable'); await send('Network.enable');
await send('Emulation.setDeviceMetricsOverride', { width: 1400, height: 1100, deviceScaleFactor: 1, mobile: false });

// ── 1 · Inicio y cierre de sesión REALES (servidor 8095, sin sesión simulada) ──────────────────────────────────────
await section('sesión', async () => {
  await go(`${LOGIN}/bienes`, false);
  step('sesión', 'Sin sesión, /bienes redirige al login', /\/login/.test(await js('location.pathname')), await js('location.pathname'));
  await js(`document.getElementById('username').value='val_ana'; document.getElementById('password').value='contraseña-incorrecta'; document.querySelector('form').submit()`);
  await sleep(1500); await waitFor('document.readyState==="complete"', 'login fallido');
  const bad = (await js('document.body.innerText')).replace(/\s+/g, ' ');
  step('sesión', 'Contraseña incorrecta: permanece en el login con un mensaje', /\/login/.test(await js('location.pathname')) && /incorrect|inválid|no válid/i.test(bad), bad.match(/[^.]*(incorrect|inválid|no válid)[^.]*/i)?.[0] || '');
  await shot('01_login_fallido');
  await js(`document.getElementById('username').value='val_ana'; document.getElementById('password').value=${JSON.stringify(SECRET)}; document.querySelector('form').submit()`);
  await sleep(2000); await waitFor('document.readyState==="complete" && window.jQuery', 'tras login');
  const path = await js('location.pathname');
  step('sesión', 'Credenciales correctas: entra al sistema', !/\/login/.test(path), path);
  await go(`${LOGIN}/inventario/campanas`);
  const canCreate = await js('$("#btnNewCampaign").length');
  step('sesión', 'Rol Inventariador (sin INVENTORY_CREATE): ve campañas pero no el botón «Nueva campaña»', canCreate === 0);
  await js('document.querySelector("[data-logout]").click()');
  await sleep(1500); await waitFor('document.readyState==="complete"', 'logout');
  step('sesión', 'Cerrar sesión (POST + CSRF) vuelve al login', /\/login/.test(await js('location.pathname')));
  await go(`${LOGIN}/inventario/campanas`, false);
  step('sesión', 'Tras cerrar sesión, una página protegida vuelve a pedir login', /\/login/.test(await js('location.pathname')));
});

// ── 2 · Bienes: listado, búsqueda, paginación y detalle (administrador) ───────────────────────────────────────────
let code = '';
await section('bienes', async () => {
  await go(`${ADMIN}/bienes`);
  await waitFor('$("#assetsTable tbody tr").length > 1', 'filas de bienes');
  const info = await js('$(".dataTables_info").first().text()');
  const rows = await js('$("#assetsTable tbody tr").length');
  step('bienes', 'Listado paginado por servidor (25 por página)', rows === 25, info);
  const first = await js('$("#assetsTable tbody tr:first td").map((i,td)=>td.innerText.trim()).get().join(" | ")');
  await js('$(".paginate_button.next, .page-item.next a").first().click()');
  await waitFor(`$("#assetsTable tbody tr:first td").map((i,td)=>td.innerText.trim()).get().join(" | ") !== ${JSON.stringify(first)}`, 'página 2');
  step('bienes', 'Paginación: la página 2 muestra otros bienes', true, await js('$(".dataTables_info").first().text()'));
  code = await js('$("#assetsTable tbody tr:first td").map((i,td)=>td.innerText.trim()).get().find(t=>/^\\d{6,}$/.test(t)) || ""');
  await js(`$("#assetsTable").DataTable().search(${JSON.stringify(code)}).draw()`);
  await waitFor(`$("#assetsTable tbody tr").length === 1 && $("#assetsTable tbody").text().includes(${JSON.stringify(code)})`, 'búsqueda por código');
  step('bienes', 'Búsqueda por código patrimonial devuelve exactamente ese bien', true, code);
  await shot('02_bienes_busqueda');
  const btn = await js('$("#assetsTable tbody tr:first").find("button,a").filter((i,b)=>/detalle|ver/i.test((b.title||"")+(b.getAttribute("aria-label")||"")+b.innerText+b.className)).length');
  if (btn) {
    await js('$("#assetsTable tbody tr:first").find("button,a").filter((i,b)=>/detalle|ver/i.test((b.title||"")+(b.getAttribute("aria-label")||"")+b.innerText+b.className)).first().click()');
    await waitFor('$("#detailAssetModal").hasClass("show") && $("#detailAssetModal").text().length > 200', 'detalle');
    await sleep(800);
    step('bienes', 'Detalle del bien: muestra el mismo código patrimonial (sin alterarlo)', (await js('$("#detailAssetModal").text()')).includes(code), code);
    await shot('03_bien_detalle');
    await js('bootstrap.Modal.getInstance(document.getElementById("detailAssetModal")).hide()');
    await sleep(500);
  } else {
    step('bienes', 'Detalle del bien: botón de detalle localizado en la fila', false, 'no se encontró el botón');
  }
  await js(`$("#assetsTable").DataTable().search("ZZZ-NO-EXISTE-9999").draw()`);
  await waitFor('$("#assetsTable .dataTables_empty").length === 1', 'búsqueda vacía');
  step('bienes', 'Búsqueda sin coincidencias: tabla vacía controlada', true);
});

// ── 3 · Campañas: listado, creación y validación ──────────────────────────────────────────────────────────────────
await section('campañas', async () => {
  await go(`${ADMIN}/inventario/campanas`);
  await waitFor('$("#campaignsTable tbody tr").length > 0 && !$("#campaignsTable .dataTables_empty").length', 'listado');
  step('campañas', 'Listado de campañas por AJAX con indicadores', true, await js('$("#campaignsTable tbody tr:first td").map((i,td)=>td.innerText.trim()).get().join(" | ")'));
  await js('$("#btnNewCampaign").click()');
  await waitFor('$("#campaignModal").hasClass("show")', 'formulario');
  await js('$("#cYear").val("2083"); $("#cStart").val("2083-05-01"); $("#cEnd").val("2083-01-01"); $("#campaignForm").trigger("submit")');
  const err = await swalOk();
  step('campañas', 'Crear con fin anterior al inicio: rechazado por el servidor', /anterior/i.test(err), err);
  await js('$("#cYear").val("2082"); $("#cTitle").val("Campaña PRUEBA validación"); $("#cStart").val("2082-01-05"); $("#cEnd").val("2082-03-31"); $("#campaignForm").trigger("submit")');
  const created = await swalText();
  await js('(document.querySelector(".swal2-cancel")||document.querySelector(".swal2-confirm")).click()');
  await waitFor('$("#campaignsTable tbody tr").filter((i,tr)=>tr.innerText.includes("2082")).length === 1', 'fila 2082');
  step('campañas', 'Crear campaña 2082: aparece en el listado sin recargar', /apertur|cread/i.test(created), created);
  await js('$("#btnNewCampaign").click()');
  await waitFor('$("#campaignModal").hasClass("show")', 'formulario 3');
  await js('$("#cYear").val("2082"); $("#cTitle").val("Duplicada"); $("#cStart").val("2082-01-05"); $("#cEnd").val("2082-03-31"); $("#campaignForm").trigger("submit")');
  const dup = await swalOk();
  step('campañas', 'Segunda campaña del mismo año: rechazada', /ya existe|existe una|duplic/i.test(dup), dup);
  try { await js('bootstrap.Modal.getInstance(document.getElementById("campaignModal")).hide()'); } catch {}
  await sleep(400);
  await shot('04_campanas');
});

// ── 4 · Detalle de campaña: responsables, asignación, exclusividad, reasignación, retiro, indicadores ──────────────
let anaId = String(ST.ids.val_ana), betoId = String(ST.ids.val_beto);
await section('asignaciones', async () => {
  await go(`${ADMIN}/inventario/campanas/${CAMP}`);
  await waitFor('$("#assignmentsTable").length && $("#btnAddResponsibles").length', 'detalle');
  const t0 = { total: await tile('total'), assigned: await tile('assigned'), unassigned: await tile('pending'), pending_verification: await tile('pending_verification'), verified: await tile('verified') };
  step('asignaciones', 'Indicadores iniciales (total, verificados, pendientes, asignados)', Number(t0.total) > 0 && t0.assigned === '0', JSON.stringify(t0));
  await js('$("#btnAddResponsibles").click()');
  await waitFor('$("#responsiblesModal").hasClass("show")', 'modal responsables');
  await js('$("#userFilter").val("PRUEBA VALIDACION").trigger("input")');
  const names = await js('$(".user-choice:not(.d-none)").map((i,e)=>e.innerText.trim()).get().join(" / ")');
  step('asignaciones', 'Sólo se ofrecen usuarios activos con INVENTORY_EDIT (Ana y Beto; no Carla «consulta» ni Dora inactiva)',
    /Ana/.test(names) && /Beto/.test(names) && !/Carla/.test(names) && !/Dora/.test(names), names);
  await js('$(".user-choice:not(.d-none) .user-pick").prop("checked", true).trigger("change"); $("#btnConfirmResponsibles").click()');
  const addMsg = await swalOk();
  await waitFor('$("#byUserTable tbody tr").filter((i,tr)=>/Ana|Beto/.test(tr.innerText)).length === 2', 'dos responsables');
  await waitFor('$(".modal.show").length === 0', 'modal cerrado');
  step('asignaciones', 'Incorporar varios responsables a la vez', /2 responsable/.test(addMsg), addMsg);

  // Varias oficinas + «seleccionar todo el resultado» → Ana
  await js(`$("#fOffices").val(${JSON.stringify(ST.offices)}); $("#fState").val("unassigned"); $("#searchForm").trigger("submit")`);
  await waitFor('$("#searchTable tbody tr").length > 0 && !$("#searchTable .dataTables_empty").length', 'resultados');
  const info = await js('$("#searchInfo").text()');
  await js('$("#btnSelectAll").click()');
  await sleep(600);
  await js(`$("#assignUser").val("${anaId}"); $("#btnPreview").click()`);
  await waitFor('$("#previewModal").hasClass("show")', 'revisión');
  const counts = await js('$("#previewCounts").text()');
  const n = Number((counts.match(/Se asignará: (\d+)/) || [])[1] || 0);
  await shot('05_revision_asignacion');
  await js('$("#btnConfirmAssign").click()');
  const msg = await swalOk();
  await waitFor(`$('[data-summary="assigned"]').first().text().trim() === "${n}"`, `asignados = ${n}`);
  await waitFor('$(".modal.show").length === 0', 'modal cerrado');
  step('asignaciones', `Asignación por varias oficinas a Ana (${ST.offices.join('+')})`, n > 0, `${info} · ${counts} · ${msg}`);

  // Exclusividad: un bien de Ana no puede asignarse a Beto
  await js(`$("#btnClearSelection").click(); $("#fOffices").val(${JSON.stringify([ST.offices[0]])}); $("#fState").val("all"); $("#searchForm").trigger("submit")`);
  await waitFor('$("#searchTable tbody tr").length > 0 && !$("#searchTable .dataTables_empty").length', 'oficina');
  await js('$("#searchTable tbody tr:first .pick").prop("checked", true).trigger("change")');
  await js(`$("#assignUser").val("${betoId}"); $("#btnPreview").click()`);
  await waitFor('$("#previewModal").hasClass("show")', 'revisión 2');
  const dup = { counts: await js('$("#previewCounts").text()'), disabled: await js('$("#btnConfirmAssign").prop("disabled")') };
  await shot('06_exclusividad');
  step('asignaciones', 'Bien ya asignado a Ana: la revisión lo marca «De otro responsable» y no se puede confirmar para Beto', /De otro responsable: 1/.test(dup.counts) && dup.disabled, JSON.stringify(dup));
  await js('$("#btnDropConflicts").click()');
  await sleep(900);
  try { await js('bootstrap.Modal.getInstance(document.getElementById("previewModal"))?.hide()'); } catch {}
  await sleep(500);

  // El servidor también lo rechaza aunque se salte la interfaz
  const anaAsset = await js(`(async()=>{const r=await fetch(location.origin+'/invent/api/inventario/asignaciones/responsable?campaign_id=${CAMP}&user_id=${anaId}');const j=await r.json();const l=(j.data&&(j.data.assets||j.data))||[];return l[0]&&l[0].id})()`);
  const before = await tile('assigned');
  const forced = await csrfFetch('/api/inventario/asignaciones/asignar', { campaign_id: CAMP, user_id: betoId, 'asset_ids[]': anaAsset });
  step('asignaciones', 'Petición directa para asignar a Beto un bien de Ana → rechazada (sin pasar por la interfaz)', forced.status >= 400 && forced.status < 500 && !forced.success, JSON.stringify(forced));
  // Peticiones inválidas
  const noCsrf = await js(`(async()=>{const r=await fetch(location.origin+'/invent/api/inventario/asignaciones/asignar',{method:'POST',body:new URLSearchParams({campaign_id:'${CAMP}',user_id:'${betoId}'}),headers:{'X-Requested-With':'XMLHttpRequest'}});return r.status})()`);
  step('asignaciones', 'POST sin token CSRF → rechazado', noCsrf === 403 || noCsrf === 419, `HTTP ${noCsrf}`);
  const inval = [
    await csrfFetch('/api/inventario/asignaciones/asignar', { campaign_id: CAMP, user_id: betoId }),
    await csrfFetch('/api/inventario/asignaciones/asignar', { campaign_id: CAMP, user_id: betoId, 'asset_ids[]': '999999999' }),
    await csrfFetch('/api/inventario/asignaciones/asignar', { campaign_id: CAMP, user_id: String(ST.ids.val_carla), 'asset_ids[]': anaAsset }),
    await csrfFetch('/api/inventario/asignaciones/asignar', { campaign_id: '999999', user_id: betoId, 'asset_ids[]': anaAsset }),
    await csrfFetch('/api/inventario/asignaciones/asignar', { campaign_id: 'abc', user_id: 'x', 'asset_ids[]': 'y' }),
  ];
  step('asignaciones', 'Peticiones inválidas (sin bienes, bien inexistente, usuario sin permiso, campaña inexistente, tipos erróneos) → 4xx JSON controlado',
    inval.every((r) => r.status >= 400 && r.status < 500 && r.success === false), inval.map((r) => `${r.status}:${(r.message || '').slice(0, 40)}`).join(' | '));
  await go(`${ADMIN}/inventario/campanas/${CAMP}`);
  step('asignaciones', 'Tras los rechazos, el total asignado no cambió (sin datos parciales)', (await tile('assigned')) === before, `${before} → ${await tile('assigned')}`);

  // Selección individual → Beto
  await js('$("#fOffices").val([]); $("#fState").val("unassigned"); $("#searchForm").trigger("submit")');
  await waitFor('$("#searchTable tbody tr").length > 0 && !$("#searchTable .dataTables_empty").length', 'sin asignar');
  await js(`$("#searchTable tbody tr").slice(0,2).find(".pick").prop("checked", true).trigger("change"); $("#assignUser").val("${betoId}"); $("#btnPreview").click()`);
  await waitFor('$("#previewModal").hasClass("show") && !$("#btnConfirmAssign").prop("disabled")', 'revisión 3');
  await js('$("#btnConfirmAssign").click()');
  await swalOk();
  await waitFor(`$('[data-summary="assigned"]').first().text().trim() === "${n + 2}"`, 'asignados + 2');
  await waitFor('$(".modal.show").length === 0', 'modal cerrado');
  step('asignaciones', 'Selección individual de 2 bienes → Beto', true, `asignados ${n + 2}`);

  // Reasignar 1 de Ana a Beto
  await js(`$('.btn-user-assets[data-user="${anaId}"]').click()`);
  await waitFor(`$("#userAssetsModal").hasClass("show") && $(".ua-pick").length === ${n}`, 'bienes de Ana');
  await js('$(".ua-pick:first").prop("checked", true).trigger("change"); $("#btnReassign").click()');
  await waitFor('document.getElementById("swTo")', 'diálogo reasignar');
  await js(`document.getElementById("swTo").value = "${betoId}"; document.getElementById("swReason").value = "Validación: reasignación"; document.querySelector(".swal2-confirm").click()`);
  const re = await swalOk();
  await waitFor('$(".modal.show").length === 0', 'modal cerrado');
  await waitFor(`$("#byUserTable tbody tr").filter((i,tr)=>tr.innerText.includes("Beto")).find("td").eq(1).text().trim() === "3"`, 'Beto con 3');
  step('asignaciones', 'Reasignar 1 bien de Ana a Beto con motivo: total asignado sin cambios', (await tile('assigned')) === String(n + 2), re);

  // Retirar 1 de Beto con motivo
  await js(`$('.btn-user-assets[data-user="${betoId}"]').click()`);
  await waitFor('$("#userAssetsModal").hasClass("show") && $(".ua-pick").length === 3', 'bienes de Beto');
  await js('$(".ua-pick:first").prop("checked", true).trigger("change"); $("#btnWithdraw").click()');
  await waitFor('document.querySelector(".swal2-input")', 'diálogo retirar');
  await js('document.querySelector(".swal2-confirm").click()');
  await sleep(500);
  const val = await js('(document.querySelector(".swal2-validation-message")||{}).innerText||""');
  await js('document.querySelector(".swal2-input").value = "Validación: retiro"; document.querySelector(".swal2-confirm").click()');
  const wd = await swalOk();
  await waitFor('$(".modal.show").length === 0', 'modal cerrado');
  await waitFor(`$('[data-summary="assigned"]').first().text().trim() === "${n + 1}"`, 'asignados - 1');
  step('asignaciones', 'Retirar 1 bien de Beto: el motivo es obligatorio y el total asignado baja en 1', /motivo/i.test(val), `${val} · ${wd}`);

  // Coherencia de indicadores y del historial
  const byUser = await js('$("#byUserTable tbody tr").map((i,tr)=>Number($(tr).find("td").eq(1).text())||0).get().reduce((a,b)=>a+b,0)');
  const tiles = { total: await tile('total'), assigned: await tile('assigned'), unassigned: await tile('pending'), conflicts: await tile('conflicts'), verified: await tile('verified'), pending_verification: await tile('pending_verification') };
  step('asignaciones', 'Indicadores coherentes: asignados = suma por responsable; asignados + sin asignar = total',
    Number(tiles.assigned) === byUser && (tiles.unassigned === '' || Number(tiles.assigned) + Number(tiles.unassigned) === Number(tiles.total)), JSON.stringify({ ...tiles, byUser }));
  await waitFor('$("#assignmentsTable tbody").text().includes("Validación: reasignación") && $("#assignmentsTable tbody").text().includes("Validación: retiro")', 'historial', 10000).catch(() => {});
  const hist = await js('$("#assignmentsTable tbody").text()');
  step('asignaciones', 'Historial de asignaciones muestra las revocaciones con su motivo', hist.includes('Validación: reasignación') && hist.includes('Validación: retiro'));
  await shot('07_detalle_final');

  // Editar
  await js('$("#btnEditCampaign").click()');
  await waitFor('$("#editCampaignModal").hasClass("show")', 'editar');
  await js('$("#eDescription").val("Descripción editada en la validación"); $("#editCampaignForm").trigger("submit")');
  await swalOk();
  step('asignaciones', 'Editar campaña desde el detalle', /editada en la validación/.test(await js('$("#campaignDescription").text()')));
});

// ── 5 · Cierre de campaña y bloqueo posterior (campaña 2082 de prueba) ─────────────────────────────────────────────
await section('cierre', async () => {
  await go(`${ADMIN}/inventario/campanas`);
  await waitFor('$("#campaignsTable tbody tr").filter((i,tr)=>tr.innerText.includes("2082")).length === 1', 'fila 2082');
  const href = await js('$("#campaignsTable tbody tr").filter((i,tr)=>tr.innerText.includes("2082")).find("a[href*=\'/inventario/campanas/\']").attr("href")');
  const id2082 = (href || '').split('/').pop();
  await go(`${ADMIN}/inventario/campanas/${id2082}`);
  await js('$("#btnAddResponsibles").click()');
  await waitFor('$("#responsiblesModal").hasClass("show")', 'responsables 2082');
  await js('$("#userFilter").val("Beto PRUEBA").trigger("input"); $(".user-choice:not(.d-none) .user-pick").prop("checked", true).trigger("change"); $("#btnConfirmResponsibles").click()');
  await swalOk();
  await waitFor('$(".modal.show").length === 0', 'modal cerrado');
  await js('$("#btnCloseCampaign").click()');
  await swalText(); await js('document.querySelector(".swal2-confirm").click()');
  await sleep(1000);
  const warn = await swalText();
  await js('document.querySelector(".swal2-confirm").click()');
  await sleep(1000);
  const closed = await swalOk();
  await sleep(1500); await waitFor('document.readyState==="complete" && window.jQuery', 'recarga');
  step('cierre', 'Cerrar campaña con pendientes pide confirmación explícita y luego cierra', /sin verificar|pendiente/i.test(warn) && /cerr/i.test(closed), `${warn} · ${closed}`);
  const asset = await js(`(async()=>{const r=await fetch(location.origin+'/invent/api/inventario/asignaciones/bienes?campaign_id=${id2082}&state=all&start=0&length=1');const j=await r.json().catch(()=>({}));const l=(j.data&&(j.data.assets||j.data.rows||j.data))||[];return Array.isArray(l)&&l[0]?l[0].id:1})()`);
  const r = await csrfFetch('/api/inventario/asignaciones/asignar', { campaign_id: id2082, user_id: betoId, 'asset_ids[]': asset });
  step('cierre', 'Asignar en una campaña cerrada → rechazado', r.status >= 400 && r.status < 500 && !r.success, JSON.stringify(r));
  step('cierre', 'La campaña cerrada no muestra controles de asignación', (await js('$("#btnPreview:visible, #btnAddResponsibles:visible").length')) === 0);
  await shot('08_campana_cerrada');
});

// ── 6 · Otros módulos (regresión visual) ───────────────────────────────────────────────────────────────────────────
await section('regresión', async () => {
  for (const [p, sel, label] of [['/', 'canvas, .card', 'Dashboard'], ['/inventario', '#inventoryTable, #btnSearchScan', 'Toma de inventario'],
    ['/reports', 'form, .card', 'Reportes'], ['/users', 'table', 'Usuarios'], ['/offices', 'table', 'Oficinas'], ['/responsibles', 'table', 'Responsables'], ['/roles', 'table, .card', 'Roles']]) {
    await go(`${ADMIN}${p}`);
    const ok = await js(`!!document.querySelector(${JSON.stringify(sel)}) && !/Fatal error|Warning:|Notice:|Uncaught/.test(document.body.innerText)`);
    const title = await js('document.title');
    step('regresión', `${label} (${p}) carga sin errores PHP visibles`, ok, title);
  }
  await shot('09_dashboard');
});

// ── 7 · Usuario de consulta (servidor 8096, rol Consulta) ──────────────────────────────────────────────────────────
await section('permisos', async () => {
  await go(`${CONSULTA}/inventario/campanas/${CAMP}`);
  await waitFor('$("#assignmentsTable").length', 'detalle consulta');
  step('permisos', 'Rol Consulta: ve el detalle sin controles de asignación', (await js('$("#btnAddResponsibles, #btnPreview, #btnCloseCampaign, #btnEditCampaign").length')) === 0);
  const r = await csrfFetch('/api/inventario/asignaciones/asignar', { campaign_id: CAMP, user_id: betoId, 'asset_ids[]': '1' });
  step('permisos', 'Rol Consulta: POST de asignación → 403', r.status === 403, JSON.stringify(r));
  const c = await csrfFetch('/api/inventario/campana/cerrar/' + CAMP, { confirm_pending: '1' });
  step('permisos', 'Rol Consulta: cerrar campaña → 403', c.status === 403, JSON.stringify(c));
  await go(`${CONSULTA}/users`, false);
  const body = (await js('document.body.innerText')).slice(0, 200).replace(/\s+/g, ' ');
  step('permisos', 'Rol Consulta: /users denegado', /403|permiso|acceso/i.test(body) || /\/login|\/$/.test(await js('location.pathname')), body.slice(0, 100));
  await shot('10_consulta');
});

const expected = (h) => /asignaciones\/asignar|campana\/cerrar|campana\/crear|\/users$|\/forbidden/.test(h.url) && h.status < 500;
const unexpected = http.filter((h) => !expected(h));
step('navegador', 'Sin errores de JavaScript', jsErrors.length === 0, jsErrors.slice(0, 5).join(' || '));
step('navegador', 'Sin respuestas HTTP >= 400 inesperadas (las 4xx provocadas a propósito se excluyen)', unexpected.length === 0, JSON.stringify(unexpected.slice(0, 8)));
writeFileSync(`${DIR}/recorrido_resultado.json`, JSON.stringify({ results, jsErrors, http }, null, 2));
ws.close();
chrome.kill();
console.log(`\nTotal: ${results.length}  OK: ${results.filter((r) => r.ok).length}  FALLA: ${results.filter((r) => !r.ok).length}`);
process.exit(results.every((r) => r.ok) ? 0 : 1);
