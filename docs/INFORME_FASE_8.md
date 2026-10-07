# FASE 8 — SIMPLIFICACIÓN Y ADAPTACIÓN DEL MODELO DE BIENES

- Fecha: 2026-10-07
- Rama: `fix/diagnostico-2026-10` (sin push)
- Árbol de trabajo: `C:\xampp\htdocs\invent`
- Antecedente: `docs/REESTRUCTURACION_MODELO_BIENES.md` (análisis previo, sin commit)

## 1. Objetivo

Adaptar INVENT a su función: el **control físico y operativo** del patrimonio. Lo administrativo y contable sigue en AVALON.

1. **Código patrimonial**: es el identificador funcional. Es obligatorio, único, se guarda como texto y nunca se genera automáticamente.
2. **Datos administrativos**: se dejan de usar funcionalmente, sin borrar columnas, tablas, FKs ni datos.
3. **Nuevos conceptos**:
   - categoría operativa;
   - estado operativo (ACTIVO / ARCHIVADO / DADO DE BAJA), independiente de la condición física;
   - baja y archivamiento como operaciones explícitas.
4. **Visibilidad institucional** del padrón.
5. **QR**: contiene el código patrimonial y se genera localmente.

## 2. Alcance

**Incluido:**
- Migración 007, aditiva y reversible:
  - estado operativo, categorías, motivos de archivamiento y datos de archivamiento y de baja;
  - descripción y oficina en las ubicaciones;
  - dos tipos de movimiento nuevos y el permiso `ASSET_ARCHIVE`.
- Bienes:
  - formulario operativo, listado con filtro de estado y detalle;
  - baja, archivar y reactivar, cada una con movimiento, auditoría y transacción;
  - CSV y ficha PDF.
- Catálogos nuevos: categorías y motivos de archivamiento. Ubicaciones adaptadas. Responsable mostrado como «Código del responsable».
- Menú sin catálogos administrativos.
- Reportes y dashboard adaptados.
- QR local con lectura compatible de los QR antiguos.
- Inventario adaptado al estado operativo.
- Pruebas: actualización de la suite existente y una prueba nueva de la Fase 8.

**Excluido** (ver §21): importación desde Excel, retiro estructural de columnas, tablas o FKs, clasificación automática, rediseño del inventario, evidencia por campaña, Transferencia y Reasignación, y la limpieza de datos de prueba o demo.

## 3. Estado inicial (db_patrimonio, antes de la migración)

| Concepto | Valor |
|---|---|
| Bienes | 720 |
| Vigentes (`deleted_at IS NULL`) | 713 |
| Con `deleted_at` (bajas históricas) | 7 (demo y pruebas: PAT-0001…0004, `ejemplo`, `423423`, `740899500023`) |
| Códigos distintos | 720 (sin duplicados) |
| Con foto / con QR | 1 / 23 |
| Movimientos | 10 |
| Auditoría | 89 |
| Campañas / verificaciones | 1 / 0 |
| Ubicaciones / responsables / oficinas | 3 / 33 / 28 |

Huella de identidad (MD5 de id, código, nombre, responsable, oficina, ubicación, condición, foto y QR): `c19a1899e708b5ee0f12133cdbdcfe55`.

**Situación del modelo anterior:**
- la baja era un borrado lógico (`deleted_at`);
- la visibilidad dependía del registrador (salvo para el rol 1);
- el alta exigía subgrupo y fuente de financiamiento;
- el formulario tenía 9 pestañas con datos contables;
- el QR codificaba `BASE_URL/bienes/ficha/{id}` y se obtenía de `api.qrserver.com`, con la verificación TLS desactivada.

## 4. Decisiones funcionales aplicadas

| Tema | Decisión |
|---|---|
| Código patrimonial | Obligatorio y único entre **todos** los bienes, incluidos archivados y dados de baja. Texto: conserva ceros a la izquierda. Se recortan los espacios accidentales. Formato `^[A-Za-z0-9][A-Za-z0-9._/-]{0,49}$` (los 720 existentes lo cumplen). Nunca se genera. **No se modifica en la edición**: su corrección queda como trámite pendiente de definir (§20). |
| Nombre del bien | La columna sigue siendo `type`. Toda la interfaz (formulario, tablas, reportes, CSV, PDF) dice «Nombre del bien». |
| Categoría operativa | Catálogo `asset_categories` con las 7 categorías iniciales. Obligatoria en el alta manual. En la edición, un bien heredado puede seguir SIN CATEGORÍA, pero una categoría ya asignada no puede quitarse. No se clasificó ningún bien existente. |
| Estado operativo | `assets.operational_status` VARCHAR(20) con CHECK y validación de servidor. Valores: `ACTIVO`, `ARCHIVADO`, `DADO_DE_BAJA` (la interfaz muestra «DADO DE BAJA»). No reutiliza `status`. Independiente de la condición física. |
| `deleted_at` | Deja de ser la baja. Se conserva en las 7 bajas históricas. Las bajas nuevas **no** lo llenan. El modelo `Asset` ya no aplica *soft delete*, y `Asset::delete()` lanza una excepción: un bien nunca se elimina. |
| Baja | Ruta conservada `POST /bienes/eliminar/{id}`, permiso existente `ASSET_DELETE`. **Fecha** obligatoria: válida, no futura y no anterior al ingreso. **Motivo** obligatorio, del catálogo de motivos de baja (antes «causales»). Documento y observación opcionales. Usuario y fecha/hora del registro. Todo en una transacción: actualización, movimiento `Baja` y auditoría `BAJA`. Una segunda baja → 422. La baja es definitiva: no se reactiva. |
| Edición de un dado de baja | **Regla provisional:** no se edita (422); sólo se consulta. |
| Archivamiento | Sólo un bien ACTIVO. Motivo obligatorio (catálogo `archive_reasons`) y observación opcional. Guarda fecha y usuario. Movimiento `Archivamiento` y auditoría `ARCHIVAR`. Permiso nuevo `ASSET_ARCHIVE`. Un bien archivado sigue en el padrón, se puede editar y se puede inventariar. |
| Reactivación | Sólo un bien ARCHIVADO → ACTIVO, con observación opcional. Movimiento `Reactivacion` y auditoría `REACTIVAR`. Conserva en el bien los datos del último archivamiento; cada archivamiento y reactivación queda en los movimientos. |
| Motivos de archivamiento | El catálogo **nace vacío**: los motivos los define el área usuaria, no se inventan. Hasta que se registre alguno no se puede archivar (la pantalla lo avisa). |
| Ubicación física | Se agregan `description` y `office_id` (relación **opcional** con la oficina). Se conservan las 3 ubicaciones, incluidas las 2 demo. |
| Responsable | Sigue separado de los usuarios. `responsibles.dni` se muestra como «Código del responsable» (no se renombró la columna). Se mantiene la validación: alfanumérico; si es sólo numérico, 8 dígitos. |
| Visibilidad | Institucional: con `ASSET_VIEW` se ve todo el padrón (bienes, detalle, historial, ficha, etiqueta y CSV); con `REPORT_VIEW` / `DASHBOARD_VIEW`, todos los datos de reportes y dashboard. Las escrituras dependen sólo de su permiso (`ASSET_CREATE`, `ASSET_EDIT`, `ASSET_DELETE`, `ASSET_ARCHIVE`); ya no del registrador. |
| Inventario | ACTIVO y ARCHIVADO son inventariables. DADO DE BAJA queda fuera: no aparece en el padrón de la campaña, no se escanea (422) ni se verifica (422), salvo verificaciones anteriores. **No cambió** la política de que una verificación «encontrado» actualice la condición, la oficina, el custodio y la foto del bien. |
| Movimientos | Se agregan `Archivamiento` y `Reactivacion` (ENUM y `Movement::TYPES`). Transferencia y Reasignación siguen sin uso ni reglas. El *snapshot* incluye `operational_status`, y `dado_de_baja` se deduce de él. |

## 5. Cambios de base de datos

**Migración** `database/migrations/007_modelo_operativo_bienes.sql`.

**Tabla `asset_categories`** (nueva):
- columnas: id, code (UNIQUE), name, description, status, created_at, updated_at, deleted_at;
- 7 filas: MOB, INF, IMP, COM, VEH, HER, OTR.

**Tabla `archive_reasons`** (nueva):
- mismo patrón que `discharge_reasons`;
- sin filas.

**`assets`, columnas nuevas:**
- `operational_status` (NOT NULL, DEFAULT 'ACTIVO', con CHECK);
- `category_id`;
- `discharged_at`, `discharged_by`;
- `archived_at`, `archived_by`, `archive_reason_id`, `archive_observations`.

**`assets`, otros cambios:**
- 5 índices nuevos;
- FKs RESTRICT hacia `asset_categories`, `users` (×2) y `archive_reasons`;
- `subgroup_id` y `funding_source_id` pasan a NULL (conservan sus valores y sus FKs).

**`locations`:**
- columnas `description` y `office_id`;
- índice y FK RESTRICT hacia `offices`.

**`movements.movement_type`:** ENUM + `Archivamiento`, `Reactivacion`. La DDL no dispara los *triggers* de sólo inserción.

**Permisos:** `ASSET_ARCHIVE` (módulo «Bienes»), asignado al rol 1.

**Datos modificados** (únicos): los 7 bienes con `deleted_at` pasaron a:
- `operational_status = 'DADO_DE_BAJA'`;
- `discharged_at = deleted_at`;
- `discharged_by` = usuario de su último movimiento `Baja`.

`deleted_at` **no** se tocó.

**Rollback** `007_modelo_operativo_bienes_rollback.sql`:
- **aborta** (SIGNAL) si ya hay datos del modelo nuevo que perdería: bienes archivados o con categoría, bajas sin `deleted_at`, altas sin subgrupo o fuente, movimientos de archivamiento o reactivación, ubicaciones con descripción u oficina, o motivos y categorías creados por los usuarios;
- si no aborta, deshace todo.

`database/schema.sql` se regeneró (el diff contiene sólo lo anterior).

## 6. Migraciones ejecutadas

| Paso | Base | Resultado |
|---|---|---|
| Aplicar 007 | `db_patrimonio_test` | OK: 719 bienes (713 ACTIVO, 6 DADO_DE_BAJA), 8 columnas y 2 tablas |
| Rollback 007 | `db_patrimonio_test` | OK: estructura anterior y 719 bienes |
| Reaplicar 007 | `db_patrimonio_test` | OK |
| Guardia del rollback: un bien con categoría | `db_patrimonio_test` | `ERROR 1644: Rollback 007 abortado…`; nada se modificó |
| Aplicar 007 (tras el respaldo) | `db_patrimonio` | OK, verificado en §18 |

htdocs es producción: la migración se aplicó a la real inmediatamente después de probarla en la copia y antes de publicar el código que la usa. Era compatible con el código anterior, porque es aditiva y tiene valores por defecto.

## 7. Cambios en backend

**`app/Models/Asset.php`:**
- constantes de estado y `CODE_PATTERN`; `useSoftDelete = false`; `delete()` prohibido;
- consultas con LEFT JOIN (sin subgrupo, grupo ni fuente obligatorios) y filtro de estado (`OPERATIVOS` por defecto);
- `findByScan()`: acepta el código o la URL antigua `…/bienes/ficha/{id}`;
- `changeOperationalStatus()`: UPDATE + auditoría con acción propia;
- `setQrCode()`: conserva `updated_at`, para que regenerar el QR no provoque un falso 409 de concurrencia.

**`app/Controllers/AssetController.php`** (reescrito):
- visibilidad institucional (sin `canAccess` ni `scopeUserId`);
- alta y edición operativas: los datos administrativos que lleguen se **ignoran**, no se validan ni se guardan;
- código inmutable; no se edita un bien dado de baja;
- `delete` (baja), `archive` y `reactivate`;
- consulta por código o QR; CSV con filtro de estado;
- historial con `operational_status`.

**Otros modelos:**
- `Movement`: tipos nuevos y *snapshot* con el estado operativo;
- `InventoryVerification::universeSql`: padrón = ACTIVO + ARCHIVADO; en campañas cerradas usa `discharged_at`;
- nuevos `AssetCategory` y `ArchiveReason`.

**Catálogos:**
- `OperationalCatalogController` (base común) con `AssetCategoryController` y `ArchiveReasonController`: mismo patrón y permisos que los catálogos existentes (CATALOG_VIEW / CATALOG_EDIT / CATALOG_DELETE); no se elimina un registro en uso;
- `LocationController`: descripción y oficina opcional (validada);
- Responsables: mensajes con «código del responsable».

**`InventoryController`:**
- el escaneo acepta código o URL antigua y responde 422 para un dado de baja;
- búsquedas por serie y en el catálogo dentro del padrón operativo;
- `ajaxVerify` rechaza los dados de baja.

**Comprobaciones «en uso» de los catálogos:**
- Oficina, Ubicación, Responsable y los administrativos: bienes del padrón operativo (antes, `deleted_at IS NULL`).
- Motivo de baja: **cualquier** bien. Antes nunca detectaba el uso, porque sólo miraba bienes sin `deleted_at`.

**`app/Config/Routes.php`:** rutas `/bienes/archivar/{id}`, `/bienes/reactivar/{id}` y CRUD de `/asset-categories` y `/archive-reasons`, más el comentario de rutas administrativas retiradas.

**`app/Services`:** `ReportService`, `CsvExport`, `QrService` y `AssetPdfService` (§9–11). Nuevo `QrEncoder.php`.

## 8. Cambios en frontend

**`app/Views/assets/index.php`** (reescrita; la versión de la Fase 7, con 9 pestañas, queda en el historial de git):

| Parte | Contenido |
|---|---|
| Tarjetas | Activos, archivados, dados de baja y sin categoría. |
| Listado | Filtro de estado operativo. Columnas: código, nombre, categoría, responsable, oficina, ubicación, condición, estado. |
| Acciones por fila | Ver, editar, archivar, reactivar y dar de baja, según permiso y estado. |
| Formulario | Una sola pantalla: código, nombre, categoría, condición, fecha de ingreso, marca, modelo, serie, características, oficina, ubicación, responsable (con código), fotos y observaciones; motivo/documento del movimiento en la edición. **Sin campos administrativos.** |
| Detalle | Foto, QR con su código, datos operativos, situación (archivado / dado de baja con sus datos), galería e historial de movimientos. |
| Diálogos | Baja: fecha, motivo, documento, observación. Archivo: motivo, observación. |
| Escáner QR | Abre el **detalle** (antes, la edición). Permite escribir el código. |

**Otras vistas:**
- `app/Views/catalogs/operational.php`: vista común de los catálogos nuevos.
- `locations/index.php`: «Ubicaciones Físicas», con descripción y oficina relacionada.
- `responsibles/index.php`: «Código del Responsable».
- Menú (`sidebar.php`):
  - retirados: Grupos y Subgrupos, Fuentes de Financiamiento, Centros de Costo, Cuentas Contables, Clases SUNASS;
  - agregados: Categorías de Bienes y Motivos de Archivamiento;
  - renombrados: «Ubicaciones Físicas» y «Motivos de Baja».
- Las 5 vistas administrativas retiradas muestran el aviso «FUNCIONALIDAD ADMINISTRATIVA RETIRADA». Sus rutas directas se conservan (no destructivo) y quedan documentadas en `Routes.php`.

## 9. Cambios en reportes

**Pestaña Bienes:**
- **Filtros:** búsqueda; código; nombre; marca; modelo; serie; categoría (incluye «SIN CATEGORÍA»); oficina; ubicación; responsable; estado operativo (por defecto activos + archivados; o uno; o TODOS); condición; año y rango de ingreso; con/sin foto; con/sin QR.
- **Retirados:** grupo, subgrupo, cuenta, fuente, valor, adquisición. Enviados a la API se ignoran.
- **Columnas:** código, nombre, categoría, marca/modelo/serie, oficina, ubicación, responsable (y su código), estado operativo, condición, ingreso, fecha y motivo de baja o archivo, foto, observaciones.
- **Totales:** cantidad, por condición, por estado operativo, con/sin foto, con/sin QR, sin categoría. Agrupaciones: oficina, ubicación, responsable, categoría, condición, estado. **Sin importes.**

**Pestaña Bajas:**
- universo `operational_status = 'DADO_DE_BAJA'` (antes `deleted_at`);
- fecha de registro = `discharged_at`;
- motivo, documento y observación de la baja; usuario = `discharged_by` o, si falta, el del movimiento;
- sin costos.

**Movimientos:** tipos nuevos y estado operativo en el *snapshot*. Inventario: sin cambios de lógica.

**CSV y PDF:**
- CSV: columnas operativas (`CsvExport::ASSET_HEADER`, 22 columnas).
- PDF: columnas operativas y resumen por estado, condición, foto y QR.

**Seguridad de la Fase 6 intacta:** listas blancas, parámetros enlazados, validación 422, CSRF y permisos por pestaña. La visibilidad pasa a ser institucional.

## 10. Cambios en dashboard

**Padrón:**
- **Tarjetas:** registrados, activos, archivados, dados de baja (cada uno con %), con fotografía (y sin foto) y con QR (y sin QR). La tarjeta de registrados avisa cuántos están SIN CATEGORÍA.
- **Retirados:** costo de adquisición, depreciación y valor neto.
- **Gráfico de condición:** activos + archivados.
- **Distribuciones** (top 10 + «Otros»): oficina, ubicación, responsable, categoría y estado operativo. Retiradas: grupo y subgrupo.

**Se mantienen:**
- los 3 bloques independientes;
- el gráfico de ingresos por mes de **un solo año** (corrección de la Fase 7);
- el inventario por campaña y los movimientos por período, que ahora incluyen los tipos nuevos.

## 11. Cambios en QR

**Contenido:** el **código patrimonial** tal cual: texto, con ceros a la izquierda. No incluye URL, dominio ni id.

**Generación local:** `app/Services/QrEncoder.php`, generador propio de 354 líneas: ISO/IEC 18004, modo byte, nivel M, versiones 1–6, Reed-Solomon, máscara por penalización, PNG con GD.
- **Justificación:** el proyecto no tenía librería de QR ni Composer. Incorporar una dependencia externa para codificar ≤ 50 caracteres no se justificaba.
- **Verificación:** con el decodificador independiente jsQR (instalado **sólo** en el *scratchpad*, no es dependencia del proyecto), 15/15 muestras se leen exactamente:
  - el PNG real que generó la aplicación para el bien 10 (`010010012`);
  - 5 códigos reales al azar;
  - `PAT-0001`, `ejemplo`, `740899500023`, texto UTF-8 y textos de 30 caracteres (versiones 1, 2, 4 y 6).
- **Sin servicios externos:** se eliminó la llamada a `api.qrserver.com` (y su TLS sin verificar), incluido el *fallback* de `getQrImageUrl`, que ahora genera un *data URI* local.

**Archivo** `qrs/qrc_{id}_{sha1(código)[0..7]}.png`.
- `ensureQr` regenera el QR cuando el registro apunta a un archivo del formato anterior o de otro código.
- Lo hace al abrir el detalle, la ficha o la etiqueta, al escanear o verificar en el inventario, y en el alta.
- Los **PNG anteriores no se borran**.
- La actualización conserva `updated_at` y queda auditada (`UPDATE` con `qr_code` antes y después).

**Compatibilidad de lectura:** `Asset::findByScan` acepta el código o una URL antigua `…/bienes/ficha/{id}` de **cualquier** dominio. La usan el escáner de Bienes (`/api/bienes/buscar-por-codigo`) y el de Inventario (`/api/inventario/buscar-bien`). Las etiquetas impresas con el QR viejo siguen sirviendo.

**Estado en la real:** 23 bienes con QR. Ya se regeneró uno (el bien 10, al abrirlo un administrador en el navegador a las 11:15, auditoría 96); los 22 restantes se regeneran al consultarse.

## 12. Cambios en permisos y visibilidad

| Acción | Permiso | Cambio |
|---|---|---|
| Ver padrón, detalle, historial | `ASSET_VIEW` | Antes: rol 1 todo, los demás sólo lo propio. **Ahora: todo el padrón.** |
| Ficha / etiqueta / CSV | `ASSET_PRINT` / `ASSET_EXPORT` | Ídem (institucional) |
| Alta | `ASSET_CREATE` | Sin cambio |
| Editar | `ASSET_EDIT` | Ya no depende del registrador |
| Baja | `ASSET_DELETE` (descripción en la BD: «Eliminar bienes (Baja lógica)», sin cambiar) | Ya no depende del registrador; exige fecha y motivo |
| Archivar / reactivar | **`ASSET_ARCHIVE` (nuevo)** | Asignado sólo al rol 1; los demás roles deben recibirlo desde «Roles y Permisos» |
| Categorías / motivos de archivamiento | `CATALOG_VIEW` / `CATALOG_EDIT` / `CATALOG_DELETE` | Igual que los catálogos existentes |
| Reportes / dashboard | `REPORT_VIEW` (+ módulo) / `DASHBOARD_VIEW` | Visibilidad institucional |

Roles actuales:
- el rol 2 (Inventariador) tiene ASSET_VIEW, ASSET_CREATE y ASSET_EDIT; no tiene ASSET_DELETE ni ASSET_ARCHIVE;
- el rol 3 (Consulta) sólo consulta.

No se modificaron las asignaciones existentes.

## 13. Compatibilidad con datos anteriores

- Las 7 bajas históricas (`deleted_at`) se ven como DADO DE BAJA, con su fecha (`discharged_at = deleted_at`) y su `deleted_at` intacto. Se consultan en búsqueda, reporte de bajas y detalle. Sus códigos no pueden reutilizarse.
- Los 713 bienes vigentes quedaron ACTIVO y **SIN CATEGORÍA**. Sus datos administrativos (subgrupo, fuente, costos, cuentas…) se conservan y no se alteran al editar el bien en INVENT.
- Los movimientos y la auditoría históricos se conservan y se consultan igual.
- Los QR viejos se siguen leyendo (§11).
- **Cambio de formato del CSV:** `/bienes/exportar` y `/reports/csv/bienes` pasan de 52 (o 53) columnas administrativas a **22 operativas**. Quien consuma el CSV anterior debe ajustarse.
- La API `/bienes/eliminar/{id}` ahora exige `discharge_date` y `discharge_reason`, y una baja repetida responde 422 (antes 404).

## 14. Pruebas ejecutadas

Todas se corrieron contra `db_patrimonio_test`, vía `tests/smoke_runner.php` (red bloqueada).

**Nueva: `tests/fase8_model_test.php`** (88 comprobaciones). Cubre los **36 casos** del requerimiento:

| # | Caso | Resultado |
|---|---|---|
| 1 | Alta sin código | 422 |
| 2 | Código duplicado (también el de un dado de baja) | 422 |
| 3 | Ceros iniciales y espacios accidentales | Se conserva el texto |
| 4 | Sin categoría | 422 |
| 5 | Categoría válida | OK + ACTIVO + movimiento Alta, sin datos administrativos ficticios |
| 6 | Usuario autorizado no creador | Ve el padrón completo y el detalle |
| 7 | Sin ASSET_VIEW | 403 / redirección |
| 8 | Editar sin permiso (también baja, archivar y alta) | 403, nada cambia |
| 9 | Baja | DADO DE BAJA con fecha, motivo, documento, observación y usuario; consultable en búsqueda, reporte de bajas y detalle |
| 10 | Segunda baja | 422 |
| 11 | Baja: movimiento `Baja` | Motivo, documento, fecha, origen, antes/después |
| 12 | Baja: auditoría `BAJA` | Estado anterior y nuevo |
| 13 | Baja en transacción (*trigger* forzado) | Nada cambia, sin auditoría |
| 14 | Archivar | ARCHIVADO, con validaciones de motivo |
| 15 | Archivar: movimiento | `Archivamiento` |
| 16 | Archivar: auditoría | `ARCHIVAR` |
| 17 | Reactivar | ACTIVO, con movimiento y auditoría |
| 18 | Historial tras reactivar | Se conserva |
| 19 | `deleted_at` en una baja nueva | No se usa |
| 20 | Bajas antiguas con `deleted_at` | DADO DE BAJA con `discharged_at = deleted_at` |
| 21 | Condición ≠ estado | Chatarra sigue ACTIVO |
| 22 | Reportes | Sin campos administrativos |
| 23 | Dashboard | Sin valores contables |
| 24 | Dashboard: activos / archivados / bajas | = SQL |
| 25 | Distribución por ubicación y categoría | Correcta |
| 26 | QR nuevo | El PNG es exactamente el del código, incluidos los ceros |
| 27 | QR sin URL ni id | Consulta por código y por URL antigua de otro dominio |
| 28 | Inyección SQL en filtros | Bloqueada |
| 29 | XSS | Escapado |
| 30 | CSRF en archivar, baja y reactivar | 403 |
| 31 | Permisos | ASSET_ARCHIVE separado; catálogos con permisos de catálogo |
| 32 | CSV / PDF de reportes y ficha | Una página, sin secciones contables |
| 33 | Inventario | Escaneo por código y por URL antigua; ARCHIVADO verificable; DADO DE BAJA no |
| 34 | Campaña cerrada | Protegida |
| 35 | Movimientos históricos | Visibles e intactos |
| 36 | Auditoría histórica | Visible e intacta |

La misma prueba cubre además:
- catálogos de categorías y motivos: alta, duplicado, formato, «en uso»;
- ubicación con descripción y oficina;
- pantalla de bienes sin campos administrativos;
- menú sin catálogos retirados;
- limpieza final.

**Suite existente, actualizada al modelo nuevo:**
- `asset_module_test`, `asset_save_test` y `movement_history_test`: categoría en el alta; datos administrativos ignorados; baja explícita; visibilidad institucional; QR local; CSV de 22 columnas.
- `report_test` y `dashboard_test`: padrón operativo; filtros y totales sin importes; tipos nuevos de movimiento.
- `inventory_campaign_test`: el QR regenerado no es un cambio del bien.
- Las pruebas que crean bienes borran también sus PNG de QR.

**Otras verificaciones:**
- Apache sin sesión: todas las rutas nuevas y modificadas redirigen al login sin datos; cabeceras de seguridad presentes.
- `php -l` de todos los PHP modificados.
- `node --check` del JavaScript de las vistas modificadas.

## 15. Resultados

| Prueba | OK | Falla |
|---|---|---|
| asset_module_test | 86 | 0 |
| asset_save_test | 38 | 0 |
| auth_test | 24 | 0 |
| authz_test | 19 | 0 |
| catalog_validation_test | 25 | 0 |
| dashboard_test | 63 | 0 |
| db_integrity_test | 33 | 0 |
| errors_test | 8 | **6 (entorno)** |
| **fase8_model_test** | **88** | 0 |
| inventory_campaign_test | 76 | 0 |
| inventory_test | 32 | 0 |
| movement_history_test | 54 | 0 |
| report_test | 85 | 0 |
| unique_edit_test | 37 | 0 |
| upload_test | 20 | 0 |
| users_test | 22 | 0 |
| smoke | 46 | 0 |
| **Total** | **756** | **6** |

**Errores reales:** ninguno pendiente. Durante la fase se corrigió uno: `strtoupper` no pasaba a mayúsculas las vocales acentuadas en el catálogo nuevo; ahora se usa `mb_strtoupper`.

**Errores de entorno:** los 6 de `errors_test` son las comprobaciones de cabeceras de seguridad, ya conocidas desde la Fase 3: el `php -S` de la prueba necesita un `.env` de prueba. Se verificaron directamente en Apache (`/login`):
- `X-Frame-Options: SAMEORIGIN`;
- `X-Content-Type-Options: nosniff`;
- `Referrer-Policy`;
- CSP con `frame-ancestors 'self'`;
- `Permissions-Policy` con `camera=(self)`;
- sin `X-Powered-By`.

**Pruebas manuales A–Q:** **PENDIENTES**. No hay credenciales de un usuario real ni un navegador operado por una persona en esta sesión, así que no se dan por realizadas. Cada una tiene cobertura automática de servidor equivalente:

| | Prueba manual | Estado | Cobertura automática de servidor |
|---|---|---|---|
| A | Crear bien manual | PENDIENTE | casos 1–5 |
| B | Buscar por código | PENDIENTE | búsqueda, filtro de estado, `buscar-por-codigo` |
| C | Editar responsable | PENDIENTE | movement_history_test (Cambio Responsable) |
| D | Editar ubicación | PENDIENTE | movement_history_test (Cambio Ubicacion) |
| E | Cambiar condición | PENDIENTE | caso 21 |
| F | Archivar | PENDIENTE | casos 14–16; requiere registrar antes un motivo |
| G | Reactivar | PENDIENTE | casos 17–18 |
| H | Dar baja | PENDIENTE | casos 9–13 |
| I | Consultar bien dado de baja | PENDIENTE | casos 9 y 20 |
| J | Generar QR | PENDIENTE | casos 26–27; QR real del bien 10 decodificado con jsQR |
| K | Escanear/consultar QR | PENDIENTE | caso 33; **la cámara requiere prueba manual** |
| L | Ver ficha PDF | PENDIENTE | caso 32 |
| M | Generar CSV | PENDIENTE | caso 32 y asset_module_test |
| N | Consultar dashboard | PENDIENTE | casos 23–25 y dashboard_test |
| O | Consultar reporte | PENDIENTE | casos 22 y 32 y report_test |
| P | Consultar inventario | PENDIENTE | casos 33–34 |
| Q | Consultar movimientos | PENDIENTE | caso 35 y movement_history_test |

## 16. Backup utilizado

- `C:\respaldos\patrimonio\db_patrimonio_pre_fase8_20261007_104851.sql`
- 3.371.931 bytes; termina con «-- Dump completed».
- Se tomó **antes** de aplicar la migración 007 a la real.

## 17. SHA-256

`107719a27286c3b0321d8ee48dbf923e7c73a565c904fe6d7c704a795f4be21d`

## 18. Conteos antes / después (db_patrimonio)

| Concepto | Antes | Después | Comentario |
|---|---|---|---|
| Bienes | 720 | 720 | |
| Vigentes / ACTIVO | 713 | 713 ACTIVO | |
| Archivados | — | 0 | |
| Bajas | 7 (`deleted_at`) | 7 DADO_DE_BAJA (7 con `deleted_at`, 7 con `discharged_at`) | |
| Códigos distintos / duplicados | 720 / 0 | 720 / 0 | Sin espacios accidentales; 0 estados inválidos |
| Con foto / con QR | 1 / 23 | 1 / 23 | Todos los archivos existen en disco |
| Movimientos | 10 | 10 | |
| Auditoría | 89 | 90 | +1: regeneración del QR del bien 10 desde el navegador (§11) |
| Campañas / verificaciones | 1 / 0 | 1 / 0 | |
| Ubicaciones / responsables / oficinas | 3 / 33 / 28 | 3 / 33 / 28 | |
| Categorías / motivos de archivamiento | — | 7 / 0 | |
| Huérfanos (responsable, oficina, ubicación, categoría, movimientos) | — | 0 | |
| Huella de identidad | `c19a1899…` | `c19a1899…` | Recalculada con la ruta de QR anterior del bien 10 (registrada en la auditoría 96): **ningún otro dato de los bienes cambió** |

## 19. Riesgos

1. **htdocs es producción:** el código nuevo está activo desde que se guardó. La migración se aplicó antes, y la aplicación ya funciona con el modelo nuevo (§11, auditoría 96).
2. **Archivar requiere preparación:**
   - el catálogo de motivos está vacío;
   - sólo el rol 1 tiene `ASSET_ARCHIVE`.
3. **Consumidores del CSV anterior** (52 columnas) dejarán de encontrar los datos contables, que ahora están en AVALON.
4. **QR:**
   - la compatibilidad con los QR de URL depende de `findByScan`; retirarla invalidaría las etiquetas viejas;
   - la regeneración diferida escribe archivos y auditoría al consultar.
5. **Pruebas en htdocs:** las pruebas que consultan, escanean o imprimen generan PNG de QR de los bienes de la copia en `public/assets/uploads/qrs`. Son idénticos a los que produciría la aplicación (mismo id y código), y las pruebas que crean bienes borran los suyos.
6. **Rutas administrativas** directas siguen accesibles con `CATALOG_VIEW`. Quedan marcadas como retiradas y su retiro definitivo es la fase de limpieza.
7. **Concurrencia en archivar / reactivar / baja:** hay bloqueo de fila y validación de estado (sin doble operación), pero no ficha `expected_updated_at`. Una edición en curso del mismo bien recibirá 409 al guardar, porque cambió `updated_at`, como corresponde.
8. **Rollback de 007:** después del primer uso real (una categoría, un archivo, una baja nueva) abortará por diseño. Revertir exigiría decidir qué hacer con esos datos.

## 20. Pendientes

**Decisiones del área usuaria:**
- motivos de archivamiento;
- roles que reciben `ASSET_ARCHIVE` (y `ASSET_DELETE`);
- trámite para corregir un código patrimonial;
- si un bien DADO DE BAJA podrá corregirse.

**Datos:**
- clasificar los 713 bienes SIN CATEGORÍA (manualmente o en la importación desde Excel);
- limpieza controlada de los datos demo y de prueba (PAT-0001…0004, `ejemplo`, `423423`, `740899500023`, 2 ubicaciones y 4 oficinas demo).

**Pruebas manuales A–Q** con un usuario real en el navegador, incluida la cámara del escáner.

**Técnicos:**
- adaptar `database/tools/diagnostico_calidad.php` (Fase 2) al estado operativo; hoy sigue usando `deleted_at` como «vigente». No afecta a la aplicación;
- orientar los PNG de QR generados por las pruebas a una carpeta temporal;
- retiro estructural de columnas, tablas, FKs y rutas administrativas en una fase posterior, con respaldo.

## 21. Qué NO se hizo

- Importación masiva desde Excel.
- Eliminación de columnas, tablas, FKs, rutas o código administrativos.
- Clasificación automática por nombre.
- Generación de códigos.
- Limpieza de `deleted_at` o de datos demo y de prueba.
- Rediseño del inventario o cambio de la política de actualización al verificar.
- Evidencia fotográfica por campaña.
- Reglas de Transferencia y Reasignación.
- Auditoría integral nueva.
- Cambio de arquitectura, Laravel o refactorización masiva.
- Push.

## 22. Recomendación para la Fase 9

1. **Importación controlada desde el Excel de AVALON** (`PATRIMONIO-INVENTARIO-ACTIVOS-2026.xlsx`, 65 columnas, encabezado en la fila 3):
   - código patrimonial como clave (texto);
   - nombre, marca, modelo, serie;
   - oficina, ubicación y responsable por código, con catálogo de correspondencias;
   - **asignación de categoría**;
   - modo simulación con reporte de diferencias antes de escribir;
   - respaldo previo;
   - sin sobrescribir datos operativos de INVENT sin regla explícita.
2. Antes de importar: definir los motivos de archivamiento y los permisos; y la limpieza de datos demo y de prueba con respaldo.
3. A continuación: evidencia fotográfica por campaña y, cuando se definan sus reglas, Transferencia y Reasignación.
