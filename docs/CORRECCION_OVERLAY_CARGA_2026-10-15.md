# INVENT — Overlay «Procesando solicitud…» bloqueando el panel (2026-10-15)

## 1. Causa identificada

- **Cómo se ocultaba:** el indicador global (`#loading-overlay` en `app/Views/layouts/main.php`) se ocultaba **sólo** con la regla CSS `.loading-overlay.loader-hidden { opacity: 0; pointer-events: none }` de `public/assets/css/style.css`. El HTML nace con esa clase; ningún script del dashboard llama a `showLoader()`.
- **Antes y después:**
  - en la versión 1.0, el overlay se ocultaba con la clase `d-none` de Bootstrap y el CSS no tenía `.loader-hidden`;
  - desde la fase de seguridad, el layout usa `loader-hidden`;
  - `style.css` se enlazaba **sin versión en la URL**.
- **Consecuencia:** si el navegador, la caché del servidor o una CDN entregan el `style.css` anterior, o la hoja no carga, nada oculta el overlay. Queda fijo con fondo blanco, `blur(3px)` y `z-index: 9999` sobre el panel ya cargado. Exactamente el síntoma descrito, y **sin ninguna petición pendiente ni error de JavaScript**.
- **Reproducido en Chrome** (código actual + `style.css` de la v1.0, como una caché desactualizada): overlay visible y bloqueando el centro de la pantalla. Captura: `docs/evidencias/overlay_20261015/capturas_reproducir/02_actual_css_antiguo_REPRODUCE.png`. Con el CSS actual no ocurre.
- **Peticiones del dashboard:** usan `fetch` y no tocan el indicador. Las vistas que sí lo usan llaman a `showLoader()` antes de cada petición y a `hideLoader()` tanto en éxito como en error (pares equilibrados). La redirección HTTPS, las rutas y la sesión no intervienen: el overlay está visible desde que se dibuja la página.

## 2. Corrección (sin temporizadores ni desactivar el indicador)

| Archivo | Cambio |
|---|---|
| `app/Views/layouts/main.php` | **Oculto con el atributo `hidden`**, que no depende de `style.css`, además de la clase. **Contador de operaciones:** con varias simultáneas sigue visible hasta que termina la última, y un `hideLoader()` de más no lo deja negativo. **Red de seguridad por eventos:** un error de JavaScript no capturado o una promesa rechazada sin manejar con el indicador visible lo liberan y muestran «Ocurrió un error inesperado en la página…», sin detalles internos (el detalle va a la consola del navegador). Volver a la página desde la caché del navegador (`pageshow`) también lo libera. **`style.css?v=<fecha del archivo>`:** cada despliegue invalida la caché |
| `app/Views/layouts/auth.php` | `style.css?v=<fecha del archivo>` |
| `public/assets/css/style.css` | Regla explícita `.loading-overlay[hidden] { display: none !important; }` |

`showLoader()` y `hideLoader()` conservan su firma: las vistas no cambian. Los errores del servidor siguen registrándose en el log privado (`ERROR_LOG`), y al usuario sólo se le muestra el mensaje genérico con su referencia.

## 3. Pruebas (Chrome, servidor local de prueba sobre `db_patrimonio_hostinger_web_test`)

Resultado: **11/11 OK**. Log: `docs/evidencias/overlay_20261015/verificar.log`.

1. **Inicio de sesión y dashboard:** el overlay está oculto (`hidden`, `display:none`) y no bloquea; los componentes del panel cargan.
2. **`style.css` versionado:** la hoja se enlaza con `?v=…`.
3. **Mismo escenario del fallo** (`style.css` antiguo): el panel queda **utilizable**. Captura: `capturas_verificar/02_css_antiguo_corregido.png`.
4. **Dos operaciones simultáneas:** sigue visible tras la primera y se oculta tras la segunda; un cierre de más no rompe nada.
5. **Excepción JavaScript con el indicador visible:** se libera y aparece un mensaje comprensible, sin el texto interno.
6. **Operación real** (búsqueda de bienes en «Asignar bienes», con la respuesta demorada 1,5 s): el indicador «Buscando…» aparece durante la petición y desaparece al terminar.
7. **HTTP 500 forzado** en esa petición: la interfaz se recupera y muestra «Ocurrió un error interno… (ref. …)». Después, la pantalla sigue utilizable.
8. **Volver atrás** tras navegar con el indicador visible: no queda bloqueada.
9. **Sin errores JavaScript inesperados.**

**Regresión:** `smoke` 34, `dashboard_test` 63 y `auth_test` 24. No se modificó ninguna base de datos, bien, asignación, migración ni la configuración de Android.

## 4. Publicación en Hostinger

Archivos en `C:\respaldos\patrimonio\hostinger_20261015\`:

- **Parche:** `parche_overlay_carga_20261015_111531.zip`, sólo los 3 archivos, con la estructura del servidor (SHA-256 `94584101…329d21bb`; manifiesto en `.manifiesto.sha256`):
  - `app/Views/layouts/main.php`;
  - `app/Views/layouts/auth.php`;
  - `public_html/assets/css/style.css`.
- **Paquete completo actualizado:** `invent_hostinger_20261015_111531.zip` (SHA-256 `b989794c…e9cc1421`). Se diferencia del anterior **sólo** en esos 3 archivos (comparado con su manifiesto).

**Pasos:**

1. **Respaldar** en hPanel (**Archivos → Administrador de archivos**) los 3 archivos actuales. Por ejemplo, descárguelos o renómbrelos con `.bak`; el `.htaccess` impide servirlos.
2. **Subir y extraer** `parche_overlay_carga_20261015_111531.zip` en la **carpeta del dominio**, la que contiene `app/` y `public_html/`. Sustituya los 3 archivos.
3. **Purgar la caché** si el sitio tiene activa la caché del servidor o la CDN de Hostinger (en hPanel, sección de rendimiento o CDN; el nombre depende del plan).
4. **Recargar en el navegador** con caché vacía (Ctrl+F5) y comprobar:
   - el panel queda utilizable tras iniciar sesión;
   - en el código de la página, `style.css?v=` lleva un número;
   - una operación con indicador (p. ej. buscar bienes) lo muestra y lo oculta.

## 5. Si el problema persistiera: datos a revisar en el navegador

No hace falta enviar ningún secreto. En la página afectada abra las herramientas de desarrollador (F12):

1. **Pestaña Red (Network)**, filtro `style.css`, recargue con Ctrl+F5. Facilíteme:
   - la **URL completa** del archivo: debe ser `https://inventario.epsrioja.com.pe/assets/css/style.css?v=…`;
   - el **código de estado**;
   - si figura «(disk cache)» o «(memory cache)»;
   - las cabeceras de respuesta `Cache-Control`, `Last-Modified`, `Age`, `X-LiteSpeed-Cache` y `Server`;
   - si el contenido de la respuesta contiene el texto `loading-overlay[hidden]`.
2. **Pestaña Consola (Console):** los mensajes en rojo que aparezcan al cargar el panel (texto y archivo:línea).
3. **Pestaña Elementos (Elements):** en `<div id="loading-overlay">`, si tiene el atributo `hidden` y qué clases muestra.
4. **Pestaña Red, filtro `Fetch/XHR`:** las peticiones a `/api/dashboard/…` con su código de estado (por ejemplo, 200, 401 o 500).

Si hubiera un 500, facilíteme el número de **referencia** que muestra el mensaje. El detalle está en `storage/logs/php-errores.log` del servidor, con esa misma referencia: puede buscarla allí y enviarme esa línea sin credenciales.
