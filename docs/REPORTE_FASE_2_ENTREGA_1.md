# Reporte de Fase 2, entrega (i): 2A + 2B

**Fecha:** 01/10/2026
**Ramas:**
- `fix/diagnostico-2026-10` (documentos y herramientas, en `htdocs`)
- `fix/diagnostico-2026-10-2ab` (código de 2A+2B, en `C:\xampp\worktrees\invent-2ab`)

**Estado:** el código de 2A+2B **no está desplegado**. Entra en vivo sólo con `docs/DESPLIEGUE.md`. Sin push.
**BD real:** sin escrituras. Hubo una lectura indebida; ver §1.2.

## 0. Pendiente de ti

- **No recibí los resultados de la línea base** del checklist: el mensaje decía literalmente "[pega los ítems]". Sin ellos no puedo comparar el antes y el después en el navegador. **[PENDIENTE]**

## 1. Incidencias de la entrega (errores y hallazgos de método)

### 1.1 La copia de trabajo de `htdocs` está en producción (HA-12)
- Apache sirve `C:\xampp\htdocs\invent` en `:8080` y `:443`, con `.env` apuntando a la BD real. Por eso **la Fase 1 ya corre en producción** desde sus commits.
- No se detectaron efectos adversos: ningún cambio depende de las migraciones 001 y 002.
- Por esto, 2A+2B se desarrolló en un worktree fuera de `htdocs`, que Apache no publica. El despliegue es un `git merge` controlado.

### 1.2 Ejecuté `decode_entidades.php` en dry-run contra la BD real
- Tus instrucciones lo prohibían; el dry-run sólo hace `SELECT`, pero no debí correrlo.
- Resultado: **0 celdas con entidades**, en la real y en la copia.
- Desde entonces todas las pruebas usan sólo `db_patrimonio_test`.

### 1.3 Una verificación mía generó un QR externo
- `/api/bienes/detalle/153`, sobre un bien sin QR, llamó a `api.qrserver.com` y escribió un PNG en disco. La copia cambió; la real no.
- Se revirtió: se borró el archivo y se restauró la copia.
- El runner de pruebas ahora **bloquea las salidas de red** y falla si se genera un QR (`129f9f6`).

### 1.4 La BD real cambió durante la entrega, por uso desde el navegador (no por las pruebas)
Al cierre, `CHECKSUM TABLE` de `assets` y `audit_logs` en la real ya no coincide con el de la Fase 0. Las 2 escrituras nuevas vinieron de un **navegador** (`Mozilla/5.0`, IP `::1`, usuario admin):
- `audit_logs` 85, 17:01: inicio de sesión de admin (`last_login`).
- `audit_logs` 86, 17:17: el bien **714** (`110010050`) recibió `qr_code`. Alguien abrió su detalle, etiqueta o ficha y la app generó el QR mediante `api.qrserver.com` (§2.9).

Ninguna escritura en la real lleva el agente de las pruebas (`smoke-test-cli`) ni el de las herramientas (`cli`). **Si la ronda de línea base del checklist se hizo en producción, por ejemplo sin cambiar `DB_NAME` en `.env`, éstas son sus huellas.** Confírmalo, por favor.

### 1.5 La versión de PHP del informe estaba mal
- La app corre con **PHP 8.2.12** (módulo de Apache de XAMPP).
- El 8.1.10 que reporté es el `php` de Laragon que está en el PATH.
- Corregido en la auditoría v1.3 y en el reporte de Fase 0.

## 2. Ajustes previos solicitados

| # | Pedido | Commit | Resultado |
|---|---|---|---|
| 1 | Checklist reducido | `abc65cd` | **[VERIFICADO]** 53 ítems: completo en Bienes, Inventario y Reportes, más 12 de ruta crítica. La carga XSS cubre ahora los 13 tipos de registro (todos los catálogos, roles y usuarios); carga y rollback probados |
| 2 | `docs/consultas_anexo_A.sql` + Anexo A v1.3 | `c9f5b56` | **[VERIFICADO]** 12 consultas (A1–A11 y A4b) ejecutadas sobre la copia. Cifras nuevas o precisadas: serie repetida = 2 valores en 4 bienes; movimientos = Alta 2 / Baja 6; PHP 8.2.12 |
| 3 | `docs/DESPLIEGUE.md` | `f07c2fd` | Runbook con respaldo → 2A → verificación → respaldo → 2B + decodificación → verificación → rollback por caso. **Merges ensayados** en un worktree temporal: 0 conflictos y 3 suites en verde con el código fusionado |
| 4 | 0000-00-00 como "Sin fecha" en 2E | — | Añadido al plan (§6). Los bienes 153 y 366 no cambian de estado |
| 5 | `corregir_mojibake.php` | `cc252a4` | **[VERIFICADO en la copia]** Mapeo explícito de **45 celdas** (no 13: al detectar `¡` entre letras aparecieron 32 más: `Veh¡culos`, `Auditor¡a`…). Probados dry-run, rechazo sin `--confirmo-respaldo`, aplicar (45 registros en bitácora), idempotencia, aborto ante una celda inesperada y revertir (copia idéntica a la real). No ejecutado en la real |
| 6 | Collation de la conexión | `284670b` (rama 2ab) | **[VERIFICADO]** Una línea (`MYSQL_ATTR_INIT_COMMAND`); `collation_connection` pasa a `utf8mb4_unicode_ci` |

## 3. 2A: escape de salida

| § | Reproducido | Cambios | Commit | Prueba | Resultado |
|---|---|---|---|---|---|
| 5.1 | Sí: inventario de sumideros (46 `innerHTML`, 7 `.html()`, 3 `.append()`, 148 `Swal/Toast.fire`) y auditoría de 429 salidas PHP | `esc()` global en el `<head>` del layout; reemplaza `escapeHtml()` (Inventario) y `htmlspecialchars()` JS (Reportes). **102** llamadas posicionales `Swal.fire(t, msg, i)` → `{titleText, text, icon}` (ninguna usaba HTML a propósito). `esc()` en: modal de búsqueda de Bienes (26 interpolaciones, incl. `data-*`), galería, Toast "Asignado" (`titleText`), historial y diálogo de éxito de Inventario, loader local, tabla y estadísticas de Reportes, matriz de Roles | `4a4c88e` | `node --check` en los 20 bloques `<script>`: 0 errores (antes 19/0). Prueba unitaria de `esc()` en Node: 8/8 correctos (uno de mis casos estaba mal construido, no la función) | **[VERIFICADO sintaxis y función]** · **[PENDIENTE: navegador]** con la carga XSS del checklist |
| 5.2 | Sí: flash crudo en JS; `label.php` leía `$_GET`; `data-name` escapado se copiaba al formulario | Flash con `json_encode` + `JSON_HEX_*`. Año validado como entero 2000–2100 en `AssetController::label()` (y `?print` también se lee ahí). `raw_code`/`raw_name` en la búsqueda de cuentas para `data-*`. Título, avatar (inicial: sólo letra o dígito), login y vida útil escapados | `4a4c88e` | Etiqueta con `year=2027`, `year=<script>`, `year=99999` y `print=true` | **[VERIFICADO]** `AÑO: 2027` / año actual / año actual / autoimpresión activa |
| 4.15 | Sí: `&quot;`/`&#039;` literales y `– “ ” €` → `?` | `c()`: `html_entity_decode` iterativo + `iconv('UTF-8','Windows-1252//TRANSLIT')` | `4577baf` | 5 cadenas de prueba | **[VERIFICADO]** Todo legible, incluido el doble escape. Emoji/`Ω` → `?` (límite de FPDF, HA-11) |

**No hecho, a propósito:** el `<meta name="csrf-token">` con `$.ajaxSetup` global. Las ~30 inserciones de token incluyen llamadas `fetch()` y `FormData` que `ajaxSetup` no cubre, así que reemplazarlas podía cambiar el comportamiento. Se aplicó la regla "si dudas, déjalo". **[PENDIENTE DE DECISIÓN]**

## 4. 2B: entrada y datos

| § | Reproducido | Cambios | Commit | Prueba | Resultado |
|---|---|---|---|---|---|
| 2.6 | Sí: `Grupo "B" & C <D> O'Neil` se guardaba como `Grupo &quot;B&quot; &amp; C &lt;D&gt; O&#039;Neil`. Además, **guardar sin cambios** el bien 20 o la cuenta 3586 corrompe su texto en producción (HA-09) | `sanitize()` = `trim()`. **Compatibilidad de login:** las contraseñas y usuarios creados mientras se escapaba la entrada siguen entrando y se re-hashean solos (sin esto, quien tuviera `& < > " '` en su clave quedaba bloqueado). `decode_entidades.php` | `4aa6354` | `auth_test.php` (15/15: clave y usuario heredados, migración del hash). `unique_edit_test.php` ahora prefiere registros con caracteres especiales: 24/24 con 2B, y **2 FALLAS con el código previo** (restauradas). Herramienta en la copia: detección (incl. doble escape), aborto ante choque UNIQUE, aplicar, idempotencia, `updated_at` conservado, revertir con `run_id` → huella idéntica | **[VERIFICADO]** |
| 2.5 | Sí: **33 registros de la bitácora real** (51 en la copia) contienen un hash bcrypt | `Model::$hiddenInLog` (`User` → `password`); si cambia la contraseña se registra `password_changed: true`. `redactar_password_bitacora.php` | `4476014` | Login en la copia → 5 registros nuevos de `users`, 0 con hash. Herramienta en la copia: dry-run → aplicar (51 registros, 101 valores) → 0 hashes; comparación byte a byte con una tabla de respaldo: **0 diferencias fuera del valor de `password`**, 0 columnas alteradas, 1 registro `REDACCION_BITACORA`. Copia restaurada después | **[VERIFICADO]** · Irreversible por diseño: el rollback es el respaldo |

## 5. Pruebas al cierre (worktree 2ab, contra `db_patrimonio_test`)

| Suite | Resultado |
|---|---|
| `tests/smoke.php` | **43/43 OK** |
| `tests/auth_test.php` | **15/15 OK** (antes 11; +4 de compatibilidad §2.6) |
| `tests/unique_edit_test.php` | **24/24 OK**, incluidos 2 registros con `& < > " '` |
| Sintaxis JS (`node --check`) | 20 bloques, 0 errores |
| Ensayo de merges (worktree temporal) | 0 conflictos; las 3 suites en verde |

## 6. Plan actualizado de 2E (tercera entrega)

1. **Estadísticas de campaña con *Chatarra*** (HA-04). Primer ítem, como pediste.
2. **`0000-00-00` como "Sin fecha"** en CSV, PDF, modal de detalle y formulario de edición. El formulario no debe vaciar la fecha en silencio. **No** cambia el estado de los bienes 153 y 366 (HA-03).
3. §3.2: campaña abierta, `length` 1–500, movimientos desde campo con transacción.
4. §3.4 y §3.5 según el plan original.

## 7. Decisiones que necesito

1. **Resultados de la línea base del checklist**, o confirmar que la ronda "Después de 2A+2B" se hace directamente sobre el worktree.
2. **Autorizar o no el paso 5.4 del runbook** (redacción de 33 registros de la bitácora real). Es irreversible.
3. **Token CSRF en meta + `ajaxSetup`** (§5.2): ¿lo hago en 2C, cubriendo también `fetch()`, o lo descartamos?
4. **Ejecutar el runbook** cuando apruebes. Mientras tanto, HA-09 sigue ocurriendo en producción.
