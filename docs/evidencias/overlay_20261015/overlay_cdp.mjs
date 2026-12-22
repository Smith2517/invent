// Overlay de carga: reproducción y verificación en Chrome (DevTools) contra php -S 127.0.0.1:8091 (base de PRUEBA).
//   node overlay_cdp.mjs <carpeta> <modo: reproducir|verificar> <contraseña admin>
import { spawn } from 'node:child_process';
import { writeFileSync, readFileSync, mkdirSync } from 'node:fs';

const [DIR, MODO, PASS] = process.argv.slice(2);
const OUT = `${DIR}/capturas_${MODO}`;
mkdirSync(OUT, { recursive: true });
const BASE = 'http://127.0.0.1:8091/invent';
const CSS_V1 = readFileSync(`${DIR}/style_v1.css`);
const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
const chrome = spawn('C:/Program Files/Google/Chrome/Application/chrome.exe', ['--headless=new', '--remote-debugging-port=9337',
  `--user-data-dir=${DIR}/chrome_${MODO}`, '--window-size=1400,900', '--no-first-run', 'about:blank']);
let page;
for (let i = 0; i < 60 && !page; i++) { await sleep(250); try { page = (await (await fetch('http://127.0.0.1:9337/json')).json()).find((t) => t.type === 'page'); } catch {} }
const ws = new WebSocket(page.webSocketDebuggerUrl);
await new Promise((r) => ws.addEventListener('open', r));
let seq = 0; const pending = new Map(); const jsErrors = []; const http = [];
let interceptCss = false, failSearch = false, delaySearch = 0;
const send = (method, params = {}) => new Promise((r) => { const id = ++seq; pending.set(id, r); ws.send(JSON.stringify({ id, method, params })); });
ws.addEventListener('message', async (m) => {
  const msg = JSON.parse(m.data);
  if (msg.id && pending.has(msg.id)) { pending.get(msg.id)(msg); pending.delete(msg.id); return; }
  if (msg.method === 'Runtime.exceptionThrown') jsErrors.push(msg.params.exceptionDetails.exception?.description || msg.params.exceptionDetails.text);
  if (msg.method === 'Runtime.consoleAPICalled' && msg.params.type === 'error') jsErrors.push('console.error: ' + msg.params.args.map((a) => a.value ?? a.description).join(' '));
  if (msg.method === 'Network.responseReceived' && msg.params.response.status >= 400) http.push(`${msg.params.response.status} ${msg.params.response.url.replace(/^http:\/\/127\.0\.0\.1:8091/, '')}`);
  if (msg.method === 'Fetch.requestPaused') {
    const { requestId, request } = msg.params;
    if (interceptCss && /style\.css/.test(request.url)) {
      return send('Fetch.fulfillRequest', { requestId, responseCode: 200, responseHeaders: [{ name: 'Content-Type', value: 'text/css' }], body: CSS_V1.toString('base64') });
    }
    if (/asignaciones\/bienes/.test(request.url) && (failSearch || delaySearch)) {
      if (delaySearch) { await sleep(delaySearch); return send('Fetch.continueRequest', { requestId }); }
      const body = Buffer.from(JSON.stringify({ success: false, message: 'Ocurrió un error interno. Intente nuevamente o contacte al administrador. (ref. prueba)' })).toString('base64');
      return send('Fetch.fulfillRequest', { requestId, responseCode: 500, responseHeaders: [{ name: 'Content-Type', value: 'application/json' }], body });
    }
    return send('Fetch.continueRequest', { requestId });
  }
});
const js = async (expr) => { const r = await send('Runtime.evaluate', { expression: expr, awaitPromise: true, returnByValue: true }); if (r.result?.exceptionDetails) throw new Error(JSON.stringify(r.result.exceptionDetails.exception?.description || r.result.exceptionDetails.text)); return r.result?.result?.value; };
const waitFor = async (expr, label, ms = 15000) => { for (let t = 0; t < ms; t += 150) { if (await js(`(()=>{try{return !!(${expr})}catch(e){return false}})()`)) return; await sleep(150); } throw new Error('Tiempo agotado: ' + label); };
const loaded = async (jq = true) => { await sleep(500); await waitFor(`document.readyState==="complete"${jq ? ' && window.jQuery' : ''}`, 'carga'); await sleep(800); };
const go = async (url, jq = true) => { await send('Page.navigate', { url }); await loaded(jq); };
const shot = async (n) => { const r = await send('Page.captureScreenshot', { format: 'png' }); writeFileSync(`${OUT}/${n}.png`, Buffer.from(r.result.data, 'base64')); };
// ¿El overlay bloquea la pantalla? (visible y capturando clics en el centro)
const overlayState = () => js(`(()=>{const o=document.getElementById('loading-overlay'); if(!o) return {existe:false}; const cs=getComputedStyle(o); const top=document.elementFromPoint(innerWidth/2, innerHeight/2);
  return {existe:true, clases:o.className, hidden:o.hidden, display:cs.display, opacity:cs.opacity, bloquea: !!top && (top===o || o.contains(top)), texto:document.getElementById('loading-message').textContent.trim()}})()`);
const results = []; const step = (l, ok, d = '') => { results.push({ l, ok, d }); console.log(`${ok ? 'OK   ' : 'FALLA'} ${l}${d ? ' — ' + (typeof d === 'string' ? d : JSON.stringify(d)) : ''}`); };
const section = async (n, fn) => { try { await fn(); } catch (e) { step(`${n}: interrumpida`, false, e.message); try { await shot('99_' + n); } catch {} } };

await send('Runtime.enable'); await send('Page.enable'); await send('Network.enable');
await send('Network.setCacheDisabled', { cacheDisabled: true });
await send('Fetch.enable', { patterns: [{ urlPattern: '*' }] });
await send('Emulation.setDeviceMetricsOverride', { width: 1400, height: 900, deviceScaleFactor: 1, mobile: false });

const login = async () => {
  await go(`${BASE}/login`, false);
  await js(`document.getElementById('username').value='admin'; document.getElementById('password').value=${JSON.stringify(PASS)}; document.querySelector('form[action$="/login"] button[type=submit]').click(); true`);
  await loaded();
};

if (MODO === 'reproducir') {
  await section('normal', async () => {
    await login();
    const s = await overlayState();
    step('Código ACTUAL + CSS actual: tras el login el dashboard carga y el overlay NO bloquea', !s.bloquea, s);
    await shot('01_actual_css_actual');
  });
  await section('css_v1', async () => {
    interceptCss = true;
    await go(`${BASE}/`);
    const s = await overlayState();
    step('Código ACTUAL + style.css ANTIGUO (v1.0, como una caché desactualizada): el overlay queda visible y BLOQUEA (reproduce el fallo)', s.bloquea, s);
    await shot('02_actual_css_antiguo_REPRODUCE');
    interceptCss = false;
  });
} else {
  await section('login', async () => {
    await login();
    await waitFor(`document.querySelector('[data-kpi], .card') !== null`, 'componentes del panel');
    const s = await overlayState();
    step('Login y dashboard: overlay oculto y sin bloquear', !s.bloquea && s.hidden === true, s);
    const css = await js(`[...document.querySelectorAll('link[rel=stylesheet]')].map(l=>l.href).find(h=>h.includes('style.css'))`);
    step('style.css con versión en la URL (?v=…) para que un despliegue invalide la caché', /style\.css\?v=\d+/.test(css || ''), css);
    await sleep(2500);
    const kpis = await js(`document.body.innerText.includes('Error') ? 'con texto Error' : 'ok'`);
    step('Componentes del panel cargados (sin errores visibles)', kpis === 'ok', kpis);
    await shot('01_dashboard');
  });
  await section('css_v1', async () => {
    interceptCss = true;
    await go(`${BASE}/`);
    const s = await overlayState();
    step('Con un style.css ANTIGUO (caché desactualizada) el overlay ya NO bloquea (atributo hidden, independiente del CSS)', !s.bloquea && s.display === 'none', s);
    await shot('02_css_antiguo_corregido');
    interceptCss = false;
  });
  await section('concurrencia', async () => {
    await go(`${BASE}/`);
    const r = await js(`(()=>{const st=()=>!document.getElementById('loading-overlay').hidden; const out=[]; showLoader('A'); showLoader('B'); out.push(st()); hideLoader(); out.push(st()); hideLoader(); out.push(st()); hideLoader(); out.push(st()); return out;})()`);
    step('Dos operaciones simultáneas: al terminar la primera sigue visible; al terminar la segunda se oculta; un hide de más no rompe', JSON.stringify(r) === '[true,true,false,false]', r);
  });
  await section('excepcion', async () => {
    await js(`showLoader('X'); setTimeout(()=>{ throw new Error('fallo de prueba controlado'); }, 0); true`);
    await sleep(800);
    const s = await overlayState();
    const swal = await js(`(document.querySelector('.swal2-popup.swal2-show')||{innerText:''}).innerText.replace(/\\s+/g,' ').trim()`);
    step('Una excepción JavaScript con el indicador visible: se libera y se muestra un mensaje comprensible (sin detalles internos)', !s.bloquea && /error inesperado/i.test(swal) && !/fallo de prueba/.test(swal), { overlay: s.hidden, mensaje: swal });
    await shot('03_excepcion_recuperada');
    await js(`(document.querySelector('.swal2-confirm')||{click(){}}).click(); true`); await sleep(500);
    jsErrors.splice(jsErrors.findIndex((e) => /fallo de prueba controlado/.test(e)), 1);
  });
  await section('operacion_real', async () => {
    await go(`${BASE}/inventario/asignaciones`);
    await waitFor(`document.getElementById('searchForm')`, 'formulario de asignación');
    delaySearch = 1500;
    await js(`$('#fOffices').val(['39']); $('#searchForm').trigger('submit'); true`);
    await sleep(500);
    const durante = await overlayState();
    await waitFor(`/bien\\(es\\)/.test($('#searchInfo').text())`, 'resultado');
    await sleep(300);
    const despues = await overlayState();
    step('Operación real (búsqueda de bienes): el indicador aparece mientras dura la petición y desaparece al terminar', durante.bloquea && /Buscando/.test(durante.texto) && !despues.bloquea, { durante: durante.texto, despues: despues.hidden });
    delaySearch = 0;
  });
  await section('error_http', async () => {
    failSearch = true;
    await js(`$('#searchInfo').text(''); $('#searchForm').trigger('submit'); true`);
    await waitFor(`document.querySelector('.swal2-popup.swal2-show')`, 'mensaje de error');
    await sleep(400);
    const s = await overlayState();
    const swal = await js(`document.querySelector('.swal2-popup').innerText.replace(/\\s+/g,' ').trim()`);
    step('Petición con HTTP 500: la interfaz se recupera (overlay oculto) y muestra un mensaje comprensible', !s.bloquea && /error interno/i.test(swal), { overlay: s.hidden, mensaje: swal });
    await shot('04_error_500_recuperado');
    await js(`document.querySelector('.swal2-confirm').click(); true`); await sleep(500);
    failSearch = false;
    const ok = await js(`(()=>{const top=document.elementFromPoint(innerWidth/2, innerHeight/2); return !document.getElementById('loading-overlay').contains(top);})()`);
    step('Después del error la pantalla sigue utilizable', ok);
  });
  await section('bfcache', async () => {
    await go(`${BASE}/`);
    await js(`showLoader('Saliendo'); true`);
    await go(`${BASE}/inventario/campanas`);
    await send('Page.navigateToHistoryEntry', { entryId: (await send('Page.getNavigationHistory')).result.entries.at(-2).id });
    await loaded();
    const s = await overlayState();
    step('Volver atrás tras navegar con el indicador visible (caché del navegador): la página no queda bloqueada', !s.bloquea, s);
  });
}
const inesperados = jsErrors.filter((e) => !/fallo de prueba controlado/.test(e));
step('Sin errores JavaScript inesperados (se excluye sólo el error provocado a propósito en la prueba de excepción)', inesperados.length === 0, inesperados.join(' | '));
console.log('HTTP ≥400:', http.join(', ') || 'ninguna');
writeFileSync(`${DIR}/resultado_${MODO}.json`, JSON.stringify({ results, jsErrors, http }, null, 1));
chrome.kill();
process.exit(results.every((r) => r.ok) ? 0 : 1);
