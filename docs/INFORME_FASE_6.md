# FASE 6 — REPORTES Y CONSULTAS PATRIMONIALES

- Fecha: 2026-10-07
- Rama: `fix/diagnostico-2026-10` (sin push)
- Árbol de trabajo: `C:\xampp\htdocs\invent`

**Fase 6 no modificó estructura ni datos de la base de datos.**

## 1. Objetivo

Consolidar el módulo existente de **Reportes** (`/reports`) para que permita consultar el patrimonio de forma confiable, filtrable, paginada, exportable e imprimible.

- Respeta los permisos y la visibilidad vigentes.
- No mezcla campañas ni años.
- No altera información patrimonial.

## 2. Alcance

**Dentro del alcance**

- Consulta general de bienes con filtros avanzados y combinados. Sirve también como consulta por oficina, responsable, ubicación y cuenta.
- Consulta de inventario por campaña.
- Consulta general de movimientos.
- Consulta de bajas.
- Totales del conjunto filtrado.
- Exportación CSV y PDF con los mismos filtros que la pantalla.

**Fuera del alcance:** Dashboard, decisiones contables, estado patrimonial frente a condición física, los 563 hallazgos, reglas de inventario, Transferencia y Reasignacion, cambios de BD, XLSX.

## 3. Módulos revisados

- **Reportes:** `ReportController`, `views/reports/index.php`, rutas y los permisos `REPORT_*`.
- **CSV de Bienes:** `AssetController::export`.
- **PDF:** la ficha (`AssetPdfService`).
- **Consultas reutilizadas:**
  - inventario: `InventoryCampaign::getCampaignStats`, `InventoryVerification::universeSql` (Fase 4);
  - movimientos: `Movement` (Fase 5).

## 4. Reportes existentes encontrados

| Reporte | Estado inicial |
|---|---|
| `/reports` y `POST /api/reports/buscar` | Filtros: texto, año, fechas de ingreso, oficina, local, responsable, grupo, fuente y condición. Problemas: **devolvía TODOS los bienes** (`SELECT a.*`, sin paginar), calculaba las estadísticas en PHP y usaba DataTables del lado del cliente. No tenía exportación ni consulta de inventario, movimientos o bajas. |
| `GET /bienes/exportar` (ASSET_EXPORT) | CSV de 52 columnas de todos los bienes visibles, sin filtros (módulo Bienes). |
| `GET /bienes/ficha/{id}` | Ficha PDF de un bien. |
| Permisos `REPORT_PDF` y `REPORT_EXCEL` | Existían y estaban asignados (rol 1), **pero ninguna ruta los usaba.** |

## 5. Reportes creados o corregidos

**Se fortaleció el módulo existente; no se creó uno paralelo.** La misma pantalla `/reports` ahora tiene 4 pestañas.

| Consulta | Ruta en pantalla (POST + CSRF) | Exportación (GET) | Permisos |
|---|---|---|---|
| **Bienes**: general y por oficina, responsable, ubicación, cuenta… | `/api/reports/buscar` (se conserva la ruta anterior) | `/reports/csv/bienes`, `/reports/pdf/bienes` | `REPORT_VIEW` |
| **Inventario por campaña** | `/api/reports/inventario` | `/reports/{csv\|pdf}/inventario` | `REPORT_VIEW` + `INVENTORY_VIEW` |
| **Movimientos** | `/api/reports/movimientos` | `/reports/{csv\|pdf}/movimientos` | `REPORT_VIEW` + `ASSET_VIEW` |
| **Bajas** | `/api/reports/bajas` | `/reports/{csv\|pdf}/bajas` | `REPORT_VIEW` + `ASSET_VIEW` |

**Estructura técnica**

- `App\Services\ReportService` concentra las consultas: filtros validados, `WHERE` parametrizado, orden por lista blanca, paginación y totales.
- La pantalla, el CSV y el PDF llaman al **mismo** método con los **mismos** parámetros, así que muestran el mismo conjunto.

**Pantalla**

- DataTables del lado del servidor.
- Filtros agrupados (identificación, clasificación y asignación, fechas y valor, estado).
- Botón «Limpiar filtros».
- **Chips de filtros activos**, descritos por el servidor.
- Panel de totales del filtro actual.
- Botones CSV y PDF según los permisos.
- El subgrupo se filtra según el grupo elegido.

## 6. Filtros implementados

**Todos se aplican en el servidor**, con parámetros PDO. Los valores inválidos responden **422** con el motivo y nunca se convierten en otro valor.

| Consulta | Filtros |
|---|---|
| Bienes | Texto general (código, denominación, marca, modelo, serie, características); código (comienza con); denominación; marca; modelo; serie; grupo; subgrupo; oficina; responsable; ubicación; **cuenta contable**; fuente; **condición física**; **estado del registro** (vigentes por defecto, dados de baja o todos); año de ingreso; ingreso desde/hasta; adquisición desde/hasta; costo histórico desde/hasta; «totales por» (oficina, responsable, ubicación, grupo, condición o cuenta) |
| Inventario | **Campaña (obligatoria)**; resultado (Pendiente, Encontrado, No encontrado); condición constatada; texto; oficina; responsable; ubicación |
| Movimientos | Tipo (los 6 del ENUM); origen (Administrativo, Inventario o «no registrado» para los anteriores a la Fase 5); campaña; bien (texto o id); usuario (lista visible sólo para el rol 1); fecha desde/hasta; oficina y responsable de origen **o** destino |
| Bajas | Texto; fecha de baja desde/hasta; causal; oficina; responsable; usuario |

**Combinables:** todos los filtros se suman con AND.

**Validación de los ids:** deben ser enteros positivos y existir; si no, 422. Se admiten catálogos inactivos o dados de baja, porque los reportes consultan datos históricos.

**Fechas**

- Se validan con formato real (se rechazan `2026-02-30` y `31/12/2026`).
- `desde` ≤ `hasta`.
- `desde` no puede ser futura, porque no hay datos posibles; `hasta` sí puede serlo, por ejemplo fin de año.
- Las fechas `0000-00-00` heredadas quedan fuera de cualquier rango y se muestran como `-`. **No se alteran.**
- El año de ingreso se filtra con `BETWEEN` en lugar de `YEAR()`.

**Lo que no hay:** en este modelo «Tipo» y «Denominación» son el mismo dato (`assets.type`). La clasificación del bien se filtra por grupo y subgrupo.

**Bienes en estado «Chatarra»:** se consultan con el filtro de **condición**, nunca con «dados de baja».

## 7. Exportaciones

**CSV** (permiso `REPORT_EXCEL`)

- Mantiene las características vigentes:
  - UTF-8 con BOM y separador `;`;
  - **neutralización de fórmulas** (`'=`, `'+`, `'-`, `'@`);
  - números sin formato;
  - fechas `d/m/Y` seguras.
- Los helpers pasaron de privados en `AssetController` a `App\Services\CsvExport`, compartido.
- **El CSV de Bienes (`/bienes/exportar`) sigue idéntico**: 52 columnas en el mismo orden, verificado por la suite de la Fase 3.
- **CSV del reporte de bienes:** las mismas 52 columnas en el mismo orden, más «Estado del Registro» al final.
- **Inventario, movimientos y bajas:** tienen las columnas de la pantalla.
- **Respeta exactamente los filtros y el orden de la pantalla:** el botón envía los mismos parámetros.
- **Un filtro inválido devuelve 422 y no descarga nada**, así nunca se exporta «todo» por error.
- **Se escribe fila a fila** (generador) para no cargar el conjunto completo en memoria.

**XLSX: no implementado.** El proyecto no tiene una infraestructura XLSX estable, y no se agregó PhpSpreadsheet ni otra dependencia pesada. El CSV es la exportación principal; XLSX queda para una fase posterior (por ejemplo, para conservar los ceros iniciales de los códigos al abrir en Excel).

## 8. PDF

**Servicio:** `App\Services\ReportPdfService`, en A4 horizontal (permiso `REPORT_PDF`).

**Reutilización sin duplicar.** Extiende `AssetPdfService`, de modo que hereda de la ficha:
- `c()`: texto en la codificación de FPDF;
- `Cell()`: reduce la fuente o recorta con «...» en lugar de solaparse;
- `safeImage()` (logo) y `fmtDate()`.

Sólo redefine el encabezado, el pie y la tabla. **La ficha PDF no cambió** (sus pruebas siguen en verde).

**Contenido**

- Encabezado institucional en cada página: logo, EPS RIOJA y OAF-Control Patrimonial.
- Título del reporte.
- **Fecha y hora de generación** y **usuario que lo genera**.
- Líneas de contexto: la campaña con sus fechas, o los **filtros aplicados**.
- Resumen con los totales del filtro.
- Tabla con **el encabezado repetido en cada página** y paginación «Pág. X de N».
- Filas alternadas.
- Textos largos ajustados a su columna, sin solaparse ni cortar columnas.
- Etiquetas cortas en las columnas angostas.

**Límite:** 3 000 filas. Si el filtro supera ese número, aparece una página clara: «aplique más filtros o use CSV». El PDF se genera con el mismo conjunto y orden que la pantalla.

**Errores:** página HTML legible sin rutas, SQL ni trazas.

## 9. Reportes de inventario

**Una campaña por vez.** El reporte exige `campaign_id`; sin campaña o con una inexistente, responde 422.

**Sin mezclar campañas.**
- Todas las consultas usan `v.campaign_id = :campaña` y el universo de **esa** campaña (`universeSql`, Fase 4): bienes vigentes, más los verificados en ella, más el corte al cierre si está cerrada.
- Probado con una campaña 2093 temporal: sus cifras no aparecen en la de 2026 ni al revés.

**Columnas:** código, denominación, oficina, responsable, ubicación, **resultado**, condición constatada, usuario que verificó, fecha de verificación, **anulaciones**, observaciones.

**Resultados:** se usan los estados reales (Pendiente, Encontrado, No encontrado).
- «Anulado» no es un estado de la verificación vigente (Fase 4): se informa como **cantidad de anulaciones** del bien en esa campaña, tomada del historial.

**Totales separados**
- los de la **campaña completa**: total, encontrados, no encontrados, pendientes y avance;
- los del **filtro actual**.

**PDF:** nombre de la campaña, año, estado, inicio, cierre, totales de la campaña y del filtro, y luego el detalle.

## 10. Reportes de movimientos

**Sobre el historial de la Fase 5.**

**Columnas:** fecha y hora, tipo, origen (con el año si es de inventario), código, denominación, responsable antes → después, oficina/local antes → después, condición antes → después (según el estado guardado), motivo/documento/observación y usuario.

**Tipos:** se muestran los existentes. Transferencia y Reasignacion se filtran, pero su comportamiento no se modificó.

**Paginación** en el servidor, del más reciente al más antiguo.

**Visibilidad:** un usuario que no es del rol 1 sólo ve los movimientos de los bienes que registró (misma regla que Bienes).

## 11. Reportes de bajas

**Universo:** bienes con `deleted_at` (baja registrada en el sistema).

**Columnas**

- código y denominación;
- **fecha de baja (sistema)** y **fecha de baja (documento)**, con la `0000-00-00` mostrada como `-`;
- causal, motivo y documento;
- responsable, oficina y ubicación **al momento de la baja** (del movimiento «Baja»);
- **condición física**, como dato aparte;
- costo histórico y valor neto;
- usuario.

**Movimiento relacionado:** el último movimiento «Baja» del bien. Los totales indican cuántas bajas no tienen movimiento registrado.

**Baja ≠ Chatarra**
- El reporte y su PDF aclaran: *«Bien dado de baja = baja registrada en el sistema. No equivale a la condición física "Chatarra"»*.
- Probado: un bien vigente en Chatarra **no** aparece en Bajas, y sí en Bienes con condición Chatarra.

## 12. Seguridad

**Consultas**
- Todas son PDO preparadas.
- Los valores del usuario **nunca** se concatenan en SQL.
- ORDER BY: lista blanca de columnas y `ASC`/`DESC`.
- `LIMIT`/`OFFSET`: enteros acotados.
- Única interpolación: el id de campaña ya validado como entero en una subconsulta.

**Validación de entrada**
- Ids enteros que deben existir.
- Fechas, importes y listas cerradas validados; el texto se limita a 100 caracteres.

**Salida**
- La pantalla escapa todas las celdas y chips con `esc()`.
- Los errores de descarga se escapan con `htmlspecialchars`.
- No se exponen warnings, trazas, SQL ni rutas.

**Peticiones:** CSRF en las consultas POST; las exportaciones son GET de sólo lectura con los mismos permisos.

**Probado:** inyección por texto, id y ORDER BY; XSS en filtros; parámetros inválidos; CSRF ausente.

## 13. Rendimiento

**Eliminado**
- `SELECT a.*` sin límite y el cálculo de estadísticas en PHP del reporte anterior.

**Ahora**
- Columnas explícitas en pantalla y PDF.
- `COUNT`/`SUM`/`GROUP BY` en SQL.
- Paginación con `LIMIT`/`OFFSET`.
- CSV en streaming.
- El PDF está acotado.

**EXPLAIN en la real**

| Consulta | Índice usado |
|---|---|
| Bienes por oficina | `office_id` (ref) |
| Bajas | `idx_asset_deleted` (range) |
| Inventario | `unique_campaign_asset` (eq_ref) e `idx_hist_campaign_asset` para las anulaciones |
| Movimientos | `asset_id` y las PK de los catálogos |

**Índices:** no se agregaron. Con 720 bienes no hay beneficio medible, y la consigna pide no agregarlos por intuición.

**Selectores:** los años y las cuentas se calculan una sola vez al abrir la página.

## 14. Permisos

Se usan los permisos **existentes**; no se crearon permisos ni roles.

| Acción | Permiso |
|---|---|
| Sección de reportes | `REPORT_VIEW` |
| Inventario | `REPORT_VIEW` + `INVENTORY_VIEW` |
| Movimientos y bajas | `REPORT_VIEW` + `ASSET_VIEW` (como el historial de la Fase 5) |
| CSV | `REPORT_EXCEL` |
| PDF | `REPORT_PDF` |

- Cada endpoint autoriza en el servidor (ruta más `authorize()`); los botones se muestran según los permisos.
- **Visibilidad:** los roles distintos del 1 sólo consultan los bienes que registraron. Afecta a bienes, movimientos y bajas, igual que antes. El inventario es institucional, como en su módulo.
- **Con los roles actuales**, sólo el rol 1 tiene `REPORT_EXCEL` y `REPORT_PDF`, así que sólo él ve los botones de exportación. Es la asignación vigente; no se cambió.

## 15. Pruebas realizadas

**Suite nueva `tests/report_test.php`** (78 comprobaciones). Cubre los 30 puntos pedidos y compara cada resultado con un conteo SQL independiente sobre la copia.

| Puntos | Qué se prueba |
|---|---|
| 1 | Reporte general sin filtros |
| 2 a 9 | Filtros por oficina, responsable, ubicación, grupo, subgrupo, cuenta, condición, rangos de ingreso (ambos extremos, sólo desde, sólo hasta), adquisición y valor |
| 10 | Combinados: oficina + condición + año, y oficina + responsable + condición con totales por ubicación |
| 11, 12 | Sin resultados; oficina, campaña o tipo inexistente |
| 13 | Sin `REPORT_VIEW`, sin el permiso del módulo, sin `REPORT_EXCEL` o `REPORT_PDF`, visibilidad del rol 2, sin sesión, sin CSRF |
| 14 a 16 | CSV: estructura, respeto de filtros, fórmula neutralizada; filtro inválido sin descarga |
| 17 | PDF: título, filtros, fecha, usuario y encabezado repetido en cada página |
| 18, 23 | PDF y CSV de campaña; campañas sin mezclar |
| 19 | Movimientos: total, tipo, origen «no registrado», oficina y fecha |
| 20 | Bajas, con baja ≠ Chatarra |
| 21 | Paginación ordenada sin repetir filas |
| 22 | Totales iguales al filtro, por condición y por grupo |
| 24 | Año sin mezclar |
| 25, 29 | Inyección SQL en texto, id y ORDER BY |
| 26 | XSS |
| 27, 28 | Parámetros y fechas inválidos |
| 30 | **Consistencia: pantalla, CSV y PDF con exactamente los mismos bienes** |

El PDF se verifica descomprimiendo sus streams. También se prueba la compatibilidad de `/api/reports/buscar` y de la pantalla.

**Regresión**
- Todas las suites de las Fases 1 a 5.
- El CSV de Bienes sigue idéntico.

**Apache** (`http://localhost:8080/invent/`)
- Las rutas nuevas y la pantalla redirigen al login sin sesión.
- Las cabeceras de seguridad están presentes.
- No hay errores nuevos en el log de Apache.

**Pruebas manuales autenticadas en el navegador: pendientes**
- Iniciar sesión en Apache usa la BD real y no se dispone de credenciales.
- Lista para hacer con un usuario del rol 1:
  1. Abrir Reportes.
  2. Filtrar por oficina y condición, y comprobar los chips.
  3. Limpiar los filtros.
  4. Paginar.
  5. Exportar CSV y PDF con filtros.
  6. Consultar las pestañas Inventario (campaña 2026), Movimientos y Bajas.
  7. Repetir con un usuario del rol 2 y comprobar que no ve los botones de exportación ni otros bienes.
- Todas las consultas son de sólo lectura.

## 16. Resultados

| Suite | OK | Fallas |
|---|---|---|
| smoke | 46 | 0 |
| auth | 24 | 0 |
| authz | 19 | 0 |
| unique_edit | 37 | 0 |
| users | 22 | 0 |
| upload | 20 | 0 |
| errors | 8 | 6 |
| asset_save | 41 | 0 |
| inventory | 32 | 0 |
| db_integrity | 33 | 0 |
| catalog_validation | 25 | 0 |
| asset_module | 77 | 0 |
| inventory_campaign | 76 | 0 |
| movement_history | 53 | 0 |
| **report (nueva)** | **78** | 0 |
| **Total** | **591** | **6** |

**Las 6 fallas son de entorno, no de código.** Son las cabeceras de `errors_test` (`X-Frame-Options`, `X-Content-Type-Options`, `Referrer-Policy`, CSP, `Permissions-Policy` y `X-Powered-By`).
- Causa: su servidor `php -S` necesita un `.env` de la copia (igual que en las Fases 1 a 5).
- En Apache las cabeceras están presentes.

**Problemas de la propia prueba corregidos durante la fase:** «Warning» coincidía con la clase CSS `bg-warning`.

## 17. Archivos modificados

| Archivo | Cambio |
|---|---|
| `app/Controllers/ReportController.php` | Cuatro consultas, CSV, PDF, permisos y errores legibles |
| `app/Views/reports/index.php` | Pestañas, filtros agrupados, chips, totales, DataTables del servidor y exportación |
| `app/Controllers/AssetController.php` | `export()` usa `CsvExport`, con salida idéntica; se quitaron los helpers privados movidos |
| `app/Config/Routes.php` | 3 rutas POST y 2 GET de exportación |

**Creados**
- `app/Services/ReportService.php`
- `app/Services/ReportPdfService.php`
- `app/Services/CsvExport.php`
- `tests/report_test.php`
- `docs/INFORME_FASE_6.md`

## 18. Migraciones, si existieran

Ninguna.

## 19. Backup, si existiera

No se realizó: **la Fase 6 no modificó estructura ni datos de la base de datos.** Los respaldos anteriores se conservan; el último es `db_patrimonio_pre_fase5_20261007_080534.sql`.

## 20. Problemas fuera de alcance

- **Dashboard mezcla años en gráficos:** pendiente de la **Fase 7**. No se tocó.
- **Fuera de alcance — Fase 6.** Estos puntos se detectaron pero no se corrigieron:
  - **`GET /bienes/exportar`** (módulo Bienes) exporta todos los bienes visibles sin filtros. Se conservó por compatibilidad; la exportación filtrada está en Reportes.
  - **Excel y ceros iniciales:** el CSV pierde los ceros iniciales del código al abrirse con doble clic en Excel. Requiere XLSX o importar como texto.
  - **`sql_mode` no estricto** de la BD (Fase 2).
- **Decisiones pendientes que se mantienen:**
  - fuente contable: el reporte usa `assets.asset_account`, la fuente que hoy usa el módulo de bienes, sin decidir entre `accounting_accounts` y `asset_accounts`;
  - estado patrimonial frente a condición física;
  - Transferencia y Reasignacion;
  - los 563 hallazgos (se muestran tal cual; las fechas cero aparecen como `-`).
- **Exportaciones según los permisos asignados.** Los roles 2 y 3 no exportan reportes porque hoy no tienen `REPORT_EXCEL` ni `REPORT_PDF`. Cambiarlo es una decisión de asignación de permisos.

## 21. Riesgos pendientes

- **Pruebas manuales autenticadas** en Apache: pendientes de ejecutar con credenciales reales (§15).
- **Límite del PDF:** 3 000 filas. Con el padrón actual (713) no se alcanza; si crece, hay que usar filtros o CSV.
- **Volumen:** sin índices en fechas, cuenta o condición. Si el padrón crece mucho, conviene medir con EXPLAIN y crear índices con migración.
- **Visibilidad por registrador:** un usuario de otro rol que no registró bienes verá reportes vacíos. Es la regla vigente del sistema, no de esta fase.
- **Herencia en el PDF:** `ReportPdfService` hereda de `AssetPdfService`. Si se cambia la ficha, hay que volver a ejecutar `report_test` (cubre el PDF).

## 22. Recomendaciones para Fase 7

1. Corregir el Dashboard que mezcla años, reutilizando `ReportService` y el universo por campaña de la Fase 4.
2. Indicadores ejecutivos basados en los totales del filtro ya disponibles (`assetsTotals`, `inventoryTotals`).
3. Evaluar XLSX con una dependencia liviana, si se requiere conservar formatos.
4. Definir qué roles exportan (`REPORT_EXCEL`/`REPORT_PDF`).
5. Agregar índices sólo si el volumen lo justifica, medido con EXPLAIN.
