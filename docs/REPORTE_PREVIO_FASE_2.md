# Reporte: ajustes previos a la Fase 2

**Fecha:** 01/10/2026 · **Rama:** `fix/diagnostico-2026-10` (sin push) · **Base:** `7734e55` (cierre de Fase 1)
La BD real no se modificó. Todas las pruebas se hicieron sobre `db_patrimonio_test`.

| # | Pedido | Commit | Resultado |
|---|---|---|---|
| 1 | `catch` de `Model.php:169` (§4.12) | `3c1baad` | **[VERIFICADO]** Se forzó un fallo de FK (`user_id` 99999) en la copia. **Antes:** en desarrollo, `die()` con el mensaje SQL completo; en producción, nada. **Después:** en ambos entornos, `error_log` con `accion`, `tabla`, `id`, `usuario` y `codigo=23000`, y la ejecución continúa. Los datos del registro (en la prueba se pasó un DNI) **no** aparecen en el log. Smoke 43/43 y auth 11/11 |
| 2 | Anexo A: las 2 "bajas" y v1.2 | `5dabf0c` | **[VERIFICADO]** Ver §2 |
| 3 | Escaneo de mojibake y charset/collation | `326fe50` | **[VERIFICADO]** Ver §3 |
| 4 | Editar sin cambiar el código no da falso duplicado | `cd17031` | **[VERIFICADO]** `tests/unique_edit_test.php`: **24/24 OK** en 12 módulos. Ver §4 |
| 5 | Estadística de Chatarra como primer ítem de 2E | — | Registrado en el plan (§5) y en HA-04 |
| — | Checklist de navegador | (este commit) | `docs/CHECKLIST_NAVEGADOR.md` + `tests/fixtures/navegador_seed*.sql` |

## 2. Fechas `0000-00-00` y las 2 "bajas"

- Los únicos 2 bienes con `discharge_date` no nula son el 153 (`030010114`) y el 366 (`060050079`). Ambos están **activos**, con fecha `0000-00-00` y causal `OB` (Obsolescencia). **No hay ninguna fecha de baja válida en la BD.**
- **Corrección a lo que dije en el chat de la Fase 1:** no se puede afirmar que "no sean bajas reales". Tienen causal de baja y la fecha pudo perderse en la importación. Queda **[PENDIENTE DE DECISIÓN]**, tras cotejarlo con el Excel.
- **¿Algún cálculo los trata como baja?** No. En `app/` ninguna consulta SQL usa `discharge_date`: Dashboard, Reportes, `getCampaignStats()` y el padrón de inventario los cuentan como activos e inventariables.
- **La presentación sí los trata como baja (no corregido):**

| Dónde | Qué pasa | Cómo se verificó |
|---|---|---|
| CSV `AssetController.php:361` | "Fecha Baja" = `30/11/-0001` | Exportación ejecutada en la copia |
| PDF `AssetPdfService.php:687,709` | Sección "8. INFORMACIÓN DE BAJA PATRIMONIAL (ACTIVO RETIRADO)" con fecha `30/11/-0001` | Lectura de código + `date('d/m/Y', strtotime('0000-00-00'))` en PHP 8.1 |
| Modal de detalle `assets/index.php:1733` | Cabecera de baja visible (`isDischarged` = fecha **o** causal); `fmtDate` da `00/00/0000` | Lectura de código + JSON real de `/api/bienes/detalle/153` |
| Formulario de edición `assets/index.php:1552` | `<input type=date>` no acepta `0000-00-00` y queda vacío; al guardar, la fecha pasa a `NULL` sin aviso | Lectura de código (se comprobará en B-5 del checklist) |

## 3. Mojibake y charset

Se usó `php database/tools/escanear_mojibake.php --db=db_patrimonio_test` (sesión READ ONLY; los checksums de la copia no cambiaron). Las salidas están en `database/tools/salida/`, **no versionada** porque puede contener datos personales.

**146 881 celdas de texto** en `assets`, `responsibles` y 10 catálogos. **Hallazgos: 13 celdas en 12 registros.**

| Tabla.columna | Id | Patrón | Fragmento |
|---|---|---|---|
| assets.type | 44 | `à` (Ó) | `IMPULSIàN` |
| assets.type | 517, 518 | `¥` (Ñ) | `MOTOGUADA¥A STHIL` |
| assets.type | 475 | control U+0085 (Ó) | `C\u0085DIGO DE BARRAS` |
| assets.characteristics | 28 | control U+0085 (Ó) | `AMPLIACI\u0085N` |
| cost_centers.debit_account_desc | 12, 17, 24, 26, 40, 41, 42, 47 | `¢` (ó) | `Adquisici¢n`, `Facturaci¢n`, `Conducci¢n`… |

Responsables y los demás catálogos no tienen hallazgos. Patrón: cp850/cp437 leído como latin1/cp1252. **No se corrigió ningún dato.**

**Charset/collation** (`mojibake_charset.csv`):
- Las 12 tablas y sus **98 columnas de texto** usan `utf8mb4` / `utf8mb4_unicode_ci`, sin excepciones.
- La conexión de la app (`Database.php`, DSN `charset=utf8mb4` = `DB_CHARSET`) usa `utf8mb4` en client, connection y results.
- Única diferencia: `collation_connection` es `utf8mb4_general_ci`. Es inocua hoy y queda anotada como HA-07.

## 4. Edición sin cambio de código (§1.8)

`php tests/unique_edit_test.php` → **24/24 OK**.

| Módulo | Mismo código → | Código de otro → |
|---|---|---|
| Bienes (10), Responsables (1), Usuarios (1), Grupos (1), Subgrupos (1), Oficinas (1), Locales (1), Fuentes (7), Centros de costo (1), Clases SUNASS (1), Causales (1), Cuentas (1) | `success=true` y **fila idéntica** antes/después (todas las columnas excepto `updated_at`) | Rechazo con el mensaje de "ya registrado", sin escribir |

Además, `movements` siguió en 8 → 8: editar sin cambios no generó movimientos.

Limitación declarada: la prueba elige registros **sin** `& < > " '` en los campos enviados, porque hoy `Request::sanitize()` los re-escaparía y cambiaría el dato (§2.6). Esa interacción se probará al cerrar 2B.

## 5. Plan de la Fase 2 (tres entregas con parada)

| Entrega | Contenido | Parada |
|---|---|---|
| **(i) 2A + 2B** | §5.1 `esc()` global + `text:`/`titleText:` en SweetAlert · §5.2 flash con `json_encode`, `year` entero, CSRF en meta · §4.15 PDF · §2.6 `sanitize()` sólo `trim()` + `decode_entidades.php --dry-run` · §2.5 `hiddenInLog` + `redactar_password_bitacora.php --dry-run` | Reporte + checklist de navegador (ronda 2A+2B) |
| **(ii) 2C** | §2.2 permisos `CATALOG_*` · §2.4 revalidar usuario en cada petición · §2.7 mensaje genérico y política de clave · verificación de CSRF, `ORDER BY`/`LIMIT`, `/bienes/ficha` y logout por POST | Reporte |
| **(iii) 2D + 2E** | **2E-1: estadísticas de campaña con *Chatarra* (HA-04)** · §2.8 subidas · §5.4/§2.14 `.htaccess` · §2.11 cabeceras · §2.12 manejador de excepciones · §2.13/§4.14 `.env` y `docs/DESPLIEGUE.md` · §3.2 campaña abierta, límite `length`, movimientos desde campo con transacción · §3.4 · §3.5 | Reporte de Fase 2 |

Restricciones vigentes: `decode_entidades.php` y `redactar_password_bitacora.php` **no se ejecutan en la BD real** (sólo `--dry-run` en la copia). No push.

## 6. Antes de empezar 2A: lo que necesito de ti

1. Ejecutar la **ronda de línea base** de `docs/CHECKLIST_NAVEGADOR.md` (P-1 a P-6), con `.env` apuntando temporalmente a `db_patrimonio_test`, y compartir los ítems con FALLA u OBS. Los ítems **[conocido]** deberían fallar; si alguno no falla, también conviene saberlo.
2. Escribir `continúa` para iniciar la entrega (i) 2A+2B.
