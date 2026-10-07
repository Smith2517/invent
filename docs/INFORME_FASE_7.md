# FASE 7 — DASHBOARD E INDICADORES

- Fecha: 2026-10-07
- Rama: `fix/diagnostico-2026-10` (sin push)
- Árbol de trabajo: `C:\xampp\htdocs\invent`

**La Fase 7 no modificó estructura ni datos de la base de datos.**

## 1. Objetivo

Convertir el Dashboard (`/`) en una herramienta de consulta confiable:
- cada indicador tiene una definición y un **universo explícitos**;
- se corrige el **bug de mezcla de años**;
- se separan el padrón actual, el inventario por campaña y los movimientos por período.

## 2. Dashboard anterior

Todo se calculaba en `DashboardController::index()`, con 8 consultas en línea, y se pintaba al cargar la página. No había filtros ni endpoints AJAX.

| Elemento | Consulta | Observación |
|---|---|---|
| Tarjeta «Bienes Totales» | `COUNT` de vigentes (visibilidad por registrador) | Correcta |
| Tarjeta «Usuarios Activos» | `COUNT(users)` **global** | Visible incluso para los roles restringidos; no es un indicador patrimonial |
| Tarjeta «Responsables» | `COUNT(responsibles)` **global** | Ídem |
| Tarjeta «Bienes en Buen Estado» | `COUNT` con `asset_status = 'Bueno'` | Correcta |
| Gráfico «Estado Físico» | `GROUP BY asset_status` de vigentes | Correcto, pero no mostraba las condiciones con 0 bienes |
| Gráfico «Registro de Bienes por Mes (Último Año)» | `MONTHNAME(entry_date)`, ventana `entry_date >= NOW() − 1 año`, `GROUP BY MONTH(entry_date)` | **Mezclaba años** (§4) |
| Listas «Oficinas» y «Grupos» | Top 5 | Los porcentajes no sumaban 100 y no había «Otros» |
| Inventario y movimientos | — | **No existían** |

## 3. Problemas encontrados

1. **Mezcla de años** en el gráfico mensual (§4).
2. **Meses en inglés y orden indefinido:**
   - `MONTHNAME` daba nombres como «October»;
   - `ORDER BY entry_date` se aplicaba sobre filas agrupadas, así que el orden quedaba indefinido.
3. **Indicadores globales para roles restringidos:** usuarios y responsables.
4. **Distribuciones incompletas:** el top 5 sin «Otros» no cuadraba con el total y faltaban las condiciones con 0 bienes.
5. **Bloques ausentes:** no había inventario ni movimientos, ni estado de campaña.
6. **Sin aislamiento de errores:** un error en una consulta rompía la página completa.
7. **Comparación de rol estricta** (`=== 1`) y sin `authorize()` en el controlador. Sólo la ruta exigía `DASHBOARD_VIEW`.
8. **Bug latente de la Fase 6** (`ReportService`): con «estado del registro = todos» y sin ningún otro filtro, el WHERE quedaba vacío y la consulta fallaba con un error de SQL. Se corrigió (es indispensable para el Dashboard) y quedó cubierto por las pruebas.

## 4. Bug de mezcla de años

**Problema.** El gráfico «Registro de Bienes por Mes (Último Año)» usaba:

```sql
WHERE entry_date >= DATE_SUB(NOW(), INTERVAL 1 YEAR)
GROUP BY MONTH(entry_date)
```

**Por qué ocurría.** La ventana de 12 meses es **móvil**: hoy (07/10/2026) abarca desde el 07/10/2025.
- Al agrupar **sólo por número de mes**, octubre de 2025 y octubre de 2026 caían en la misma barra «October».
- Lo mismo pasa con el mes actual de cada año.
- El gráfico no decía de qué año eran los datos, y el orden de las barras era indefinido.

**Corrección**
- El gráfico pasó a ser «**Bienes ingresados por mes**» con un **selector de año propio**: siempre enero a diciembre de **un único año calendario**, filtrado con `entry_date BETWEEN 'AAAA-01-01' AND 'AAAA-12-31'`.
- Agrupa por mes con `ReportService::assetsGroup(…, 'entry_month')`.
- Devuelve 12 valores, con 0 en los meses sin ingresos, y nombres de mes en español.
- **El año es una dimensión separada:**
  - el año de ingreso del padrón no se aplica al inventario ni a los movimientos;
  - la campaña no cambia el padrón;
  - el período de movimientos es independiente.

**Verificación** (`tests/dashboard_test.php`, prueba obligatoria)
- Se insertaron dos bienes temporales en la copia, uno con ingreso el 15/10/2025 y otro el 02/10/2026.
- La consulta antigua, **reproducida**, devuelve en «octubre» la suma de ambos años.
- El endpoint nuevo devuelve, para 2026 y para 2025, los 12 meses de **ese** año. Cada mes coincide con un conteo SQL independiente de ese año, y el octubre de un año no incluye el bien del otro.
- La misma prueba demuestra que **la campaña X no contamina la campaña Y** (§11).

## 5. Indicadores implementados

### A. Padrón actual

| Indicador | Definición | Universo | Fuente | Filtros aplicables |
|---|---|---|---|---|
| Bienes registrados | Cantidad de bienes (vigentes + dados de baja) | Maestro de bienes **visible** para el usuario | `assets` | Año de ingreso, oficina, condición |
| Vigentes (y % de registrados) | `deleted_at IS NULL` | Ídem | `assets` | Ídem |
| Dados de baja (y %) | `deleted_at IS NOT NULL`, **no** la condición «Chatarra» | Ídem | `assets` | Ídem |
| Valor de adquisición | `SUM(historical_cost)` de los vigentes; NULL cuenta como 0 y se indica cuántos no tienen costo | Vigentes | `assets.historical_cost` | Ídem |
| Depreciación acumulada | `SUM(accumulated_depreciation_prior + current_depreciation)` de los vigentes, tal como están registrados (no se recalcula) | Vigentes | `assets` | Ídem |
| Valor neto | `SUM(net_value)` de los vigentes, tal como está registrado | Vigentes | `assets.net_value` | Ídem |
| Condición física (gráfico) | Vigentes por Bueno, Regular, Malo y Chatarra, incluidos los ceros; suma = vigentes | Vigentes | `assets.asset_status` | Ídem |
| Distribución por oficina, grupo, subgrupo o responsable | Los 10 mayores y «Otros» = vigentes − suma de esos 10; suma = vigentes | Vigentes | `assets` y catálogos | Ídem |
| Bienes ingresados por mes | Ingresos por `entry_date` en cada mes de **un** año, incluidos los dados de baja después | Bienes visibles de ese año | `assets.entry_date` | Su propio año, más oficina y condición del padrón |

### B. Inventario (una campaña)

| Indicador | Definición | Universo | Fuente |
|---|---|---|---|
| Padrón de la campaña | Universo de la campaña según la Fase 4: vigentes más los verificados en ella; si está cerrada, los que existían al cierre | **Sólo la campaña seleccionada** | `InventoryVerification::universeSql` |
| Verificados | Verificaciones **vigentes** de la campaña. Las anuladas pasaron al historial y no cuentan | Ídem | `inventory_verifications` |
| Encontrados, No encontrados | `found = 1` y `found = 0` | Ídem | Ídem |
| Pendientes | Padrón − verificados | Ídem | Ídem |
| Anulaciones | Cantidad de anulaciones y bienes afectados en la campaña | Ídem | `inventory_verification_history` (`ANULADA`) |
| Avance | Verificados ÷ padrón de la campaña × 100, acotado a 0–100. Padrón 0 → «Sin padrón» | Ídem | — |
| Condición constatada | Encontrados por condición | Ídem | `inventory_verifications.asset_status` |
| Estado | ABIERTA / CERRADA, inicio, cierre y quién cerró (`closed_at`, `closed_by`) | La campaña | `inventory_campaigns` |

### C. Movimientos (período)

| Indicador | Definición | Universo | Fuente | Filtros |
|---|---|---|---|---|
| Movimientos del período | Cantidad con `movement_date` en el rango | Movimientos de los bienes visibles | `movements` | Desde, hasta, origen |
| Por tipo | Los 6 tipos del ENUM, con 0 cuando no hay | Ídem | Ídem | Ídem |
| Por origen | Administrativo, Inventario y No registrado (anteriores a la Fase 5) | Ídem | `movements.source` | Ídem |

## 6. Definición de cada indicador

Ver las tablas del §5. Además, **en la pantalla** cada bloque y cada gráfico muestra su universo («Universo: …») y una nota sobre la suma: «Suma = bienes vigentes del filtro», o «Chatarra es una condición física, no una baja».

## 7. Universo de cada indicador

**Padrón actual**
- Maestro de bienes en su estado actual, restringido a los bienes que el usuario puede ver: todos para el rol 1, sólo los que registró para los demás.
- Es independiente de las campañas.

**Inventario**
- Exclusivamente la campaña seleccionada.
- Se relacionan `inventory_campaigns` e `inventory_verifications` por `campaign_id`; nunca se usa `YEAR(fecha)`.

**Movimientos**
- `movement_date` dentro del período, de los bienes visibles.
- El origen se muestra por separado; los movimientos de inventario nunca se mezclan sin indicarlo.

## 8. Filtros

| Bloque | Filtros | Valores por defecto | Validación |
|---|---|---|---|
| Padrón | Año de ingreso, oficina, condición física | Sin filtros | `ReportService`: id existente, condición en lista, año de 4 dígitos |
| Ingresos por mes | Año propio | Año en curso | 1900–año actual |
| Inventario | Campaña | La abierta más reciente; si no hay, la más reciente | Obligatoria y existente |
| Movimientos | Desde, hasta, origen | 1 de enero del año en curso → hoy | Fechas reales, desde ≤ hasta, máximo 30 años, origen en lista |

- **Cada filtro afecta sólo a su bloque.** Cambiar la campaña no cambia el padrón, y viceversa (probado).
- **Errores:** los valores inválidos responden 422 con un mensaje seguro.
- **Limpieza:** hay botones «Limpiar» y «Año en curso».

## 9. Campañas

- **Selector:** muestra año, título y estado.
- **Bloque:** nombre, año, ABIERTA o CERRADA, inicio, cierre y quién cerró.
- **Sin acciones:** desde el Dashboard no se puede cerrar ni reabrir.

## 10. Gráficos

Chart.js (el existente):

| Gráfico | Tipo |
|---|---|
| Condición física de los vigentes | Dona, con un color por condición |
| Ingresos por mes de un año | Barras, con título «N bienes ingresados en AAAA» y eje «Bienes» |
| Condición constatada de la campaña | Barras |
| Movimientos por tipo | Barras horizontales, con eje «Movimientos» |

**Listas de distribución:** barras de progreso con cantidad y %.

**Estados vacíos**
- «Sin datos para el filtro seleccionado»;
- «Esta campaña no tiene verificaciones»;
- «Sin padrón»;
- «Sin campaña seleccionada»;
- «Sin datos para el período seleccionado».

**Valores seguros.** Las funciones `num`/`int`/`pct` convierten cualquier valor no finito en 0, así que nunca se muestra NaN, Infinity, `undefined` ni `null`. Los porcentajes del servidor están acotados a 0–100.

## 11. Inventario

**Sin mezcla de campañas.** Se reutiliza `ReportService::inventoryTotals` (Fase 6), que a su vez usa `getCampaignStats` y el universo de la campaña (Fase 4). Se agregaron las anulaciones de la campaña.

**Prueba obligatoria con dos campañas temporales**

| Campaña | Verificaciones cargadas |
|---|---|
| 2094 | 3: encontrados 2 (Bueno y Malo), no encontrado 1, más 1 anulación en el historial |
| 2095 | 1: encontrado, Regular |

**Se comprobó para cada campaña, por separado:**
- totales, encontrados, no encontrados y pendientes;
- avance (3 ÷ padrón y 1 ÷ padrón);
- condición constatada y anulaciones;
- que la campaña 2026 no se ve afectada.

**Casos límite**
- **Campaña sin verificaciones:** avance 0 %.
- **Campaña cerrada:** muestra CERRADA con la fecha y el usuario de cierre.
- **Campaña sin padrón** (cerrada antes de existir los bienes): «Sin padrón» y avance 0, sin división por cero.

## 12. Movimientos

- Se reutiliza `ReportService::movementsTotals`, al que se agregó el desglose por origen.
- Se muestran los 6 tipos existentes; no se inventan tipos y no se tocó el comportamiento de Transferencia ni Reasignacion.
- Los movimientos de inventario se identifican por su origen.

## 13. Seguridad

- **Consultas:** las mismas de `ReportService`, preparadas y con listas blancas para agrupaciones y órdenes.
- **Validación en el servidor:** ids, años, campaña, fechas y origen se revalidan.
- **Errores:**
  - van al log con `error_log`;
  - el usuario recibe un mensaje genérico, sin SQL, rutas ni trazas;
  - cada bloque falla de forma aislada.
- **Salida escapada:** `htmlspecialchars` en el servidor y `esc()` en JavaScript.
- **Probado:**
  - inyección en oficina, campaña y origen → 422, y las tablas quedan intactas;
  - XSS con el título de una campaña que contiene `<script>` → se muestra escapado.

## 14. Permisos

| Bloque | Permiso |
|---|---|
| Página y padrón | `DASHBOARD_VIEW` (ruta más `authorize()`) |
| Inventario | `DASHBOARD_VIEW` + `INVENTORY_VIEW` |
| Movimientos | `DASHBOARD_VIEW` + `ASSET_VIEW` (como su consulta en Reportes y el historial) |

- Un bloque sin permiso **no se muestra**, y su endpoint responde 403.
- **Visibilidad:** los roles distintos del 1 sólo ven indicadores de los bienes que registraron (padrón, ingresos y movimientos). El inventario es institucional, como su módulo.
- **Se quitaron** las tarjetas globales de usuarios y responsables.
- Se usa `(int)` en la comparación del rol.
- **No hay ruta alternativa** que dé acceso a más datos: los endpoints usan el mismo servicio y el mismo alcance que los Reportes.

## 15. Rendimiento

- **Agregados en SQL** (`COUNT`, `SUM`, `GROUP BY`); no se carga ningún listado de bienes en PHP ni en JavaScript.
- **Padrón:** 2 consultas de totales y 4 de agrupación limitadas a 10, gracias al nuevo `assetsGroup`, que **no** repite la consulta de totales.
- **Ingresos:** 1 consulta. **Inventario:** 3. **Movimientos:** 2.
- Las consultas son las mismas de la Fase 6, ya revisadas con EXPLAIN (índices `office_id`, `idx_asset_deleted`, `unique_campaign_asset`, `idx_hist_campaign_asset`).
- Cada bloque respondió en menos de 3 s en las pruebas.
- **Sin caché ni infraestructura nueva.** No se agregaron índices.

## 16. Pruebas

**Suite nueva `tests/dashboard_test.php`** (60 comprobaciones). Cubre los 33 puntos pedidos y la prueba obligatoria de años y campañas.

| Puntos | Qué se prueba |
|---|---|
| 1 | Pantalla con los 3 bloques y sin errores PHP |
| 2 | Año de ingreso |
| 3 a 7 | Campañas X, Y y 2026, cambio de campaña, sin contaminación |
| 8 | Años: consulta antigua reproducida frente a la corregida |
| 9 a 13 | Registrados, vigentes, bajas, valor de adquisición, depreciación y valor neto contra SQL |
| 14 a 18 | Condición, oficina, grupo, subgrupo y responsable suman los vigentes |
| 19 | Movimientos por período, tipo y origen; período por defecto |
| 20, 21 | Inventario y avance |
| 22 | Campaña sin verificaciones |
| 23 | Campaña cerrada |
| 24 | Cero resultados |
| 25 | División por cero: sin padrón, sin bienes visibles, sin NaN ni Infinity |
| 26 a 28 | 13 parámetros inválidos o inyecciones → 422; XSS |
| 29 | Sin `DASHBOARD_VIEW`; sólo `DASHBOARD_VIEW`; sin sesión |
| 30 | Visibilidad restringida |
| 31, 32 | Tarjeta = gráfico; Dashboard = Reportes para el mismo filtro |
| 33 | Rendimiento básico |

**Regresión:** todas las suites de las Fases 1 a 6.

**Apache** (`http://localhost:8080/invent/`)
- `/` y los 4 endpoints redirigen al login sin sesión.
- Las cabeceras de seguridad están presentes.
- No hay errores nuevos en el log de Apache.
- `node --check` del JavaScript de la vista: sin errores.

**Pruebas manuales autenticadas: pendientes.** Iniciar sesión en Apache usa la BD real y no se dispone de credenciales; no se inventaron. Lista para hacer:
1. Iniciar sesión como rol 1 y abrir el Dashboard.
2. Elegir un año de ingreso, una oficina y una condición, y comprobar que tarjetas y gráficos cambian juntos.
3. Cambiar el año del gráfico mensual.
4. Elegir la campaña 2026 y otra (si existe), y comprobar que el padrón no cambia.
5. Cambiar el período y el origen de movimientos.
6. Usar «Limpiar».
7. Repetir con roles 2 y 3. Los tres roles tienen hoy `DASHBOARD_VIEW`, `ASSET_VIEW` e `INVENTORY_VIEW`, así que ven los 3 bloques. Los roles 2 y 3 sólo ven en el padrón y en movimientos los bienes que registraron; el inventario es institucional.

## 17. Resultados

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
| report | 78 | 0 |
| **dashboard (nueva)** | **60** | 0 |
| **Total** | **651** | **6** |

**Las 6 fallas son de entorno, no de código.** Son las cabeceras de `errors_test`. Su servidor `php -S` necesita un `.env` de la copia, igual que en las Fases 1 a 6; en Apache las cabeceras están presentes.

**Problemas de la propia prueba corregidos durante la fase**
- La ventana de la consulta antigua reproducida excluía la fecha de control.
- El conteo esperado de visibilidad del usuario 2 no tenía en cuenta otro bien suyo dado de baja; ahora se compara con SQL.

## 18. Archivos modificados

| Archivo | Cambio |
|---|---|
| `app/Controllers/DashboardController.php` | Reescrito: `index()` con `authorize()`, más los endpoints `ajaxPadron`, `ajaxEntries`, `ajaxInventory` y `ajaxMovements` |
| `app/Views/dashboard/index.php` | Tres bloques con universo, filtros, tarjetas, gráficos, estados vacíos y errores por bloque |
| `app/Services/ReportService.php` | Agrupaciones `subgroup` y `entry_month`; depreciación y conteos de NULL en `assetsTotals`; `assetsGroup()`; `by_source` en movimientos; anulaciones en inventario; corrección del WHERE vacío |
| `app/Config/Routes.php` | 4 rutas GET `/api/dashboard/*` |

**Creados:** `tests/dashboard_test.php` y `docs/INFORME_FASE_7.md`.

**Los cambios en `ReportService` sólo agregan datos o corrigen un error:** los reportes de la Fase 6 siguen dando los mismos resultados (`report_test` sigue en verde).

## 19. Base de datos

**Sin cambios.** No hay migraciones ni modificación de datos, y no se realizó backup porque no hubo cambios.

Las pruebas crean datos temporales sólo en `db_patrimonio_test` y los eliminan al terminar: campañas 2094 a 2097, bienes ZZF7 y un rol temporal.

## 20. Problemas fuera de alcance

- **Valores contables:** el Dashboard muestra los valores registrados en `assets`, la fuente que usan Bienes y Reportes, sin decidir entre `accounting_accounts` y `asset_accounts`. Tampoco recalcula la depreciación: algunos bienes tienen el valor neto en 0 o negativo (hallazgos de la Fase 2).
- **Responsables sin oficina:** 709 de 713 no la tienen. La distribución por responsable no la usa ni la infiere.
- **Exportaciones del rol 3:** sólo el rol 1 tiene permisos de exportación (Fase 6).
- **`sql_mode` no estricto** y el **CSV con ceros iniciales** (fases anteriores).

## 21. Riesgos

- **Pruebas manuales autenticadas** en Apache: pendientes (§16).
- **Visibilidad por registrador.** Un usuario de otro rol que no registró bienes verá el padrón y los movimientos vacíos. Es la regla vigente del sistema.
- **Dependencia externa.** Chart.js se carga desde un CDN (jsdelivr), como antes. Sin conexión a Internet, los gráficos no se dibujan, pero las tarjetas y las listas sí.
- **Universo de una campaña abierta.** Sigue el padrón vigente (Fase 4), así que el avance de una campaña abierta varía si se registran o dan de baja bienes.

## 22. Recomendaciones para Fase 8

1. Servir Chart.js y las demás librerías desde el propio servidor, sin depender de un CDN.
2. Centralizar en un helper la regla de visibilidad (`scopeUserId`), hoy repetida en Bienes, Reportes y Dashboard.
3. Si el volumen crece, medir con EXPLAIN y evaluar índices en `entry_date` y `asset_status`.
4. Evaluar un endpoint único de indicadores para reducir las peticiones del Dashboard, si el uso lo justifica.
