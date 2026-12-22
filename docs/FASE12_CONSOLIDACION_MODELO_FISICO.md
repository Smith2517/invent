# FASE 12 · CONSOLIDACIÓN DEL MODELO FÍSICO-OPERATIVO DE INVENT

- Fecha: 2026-10-09 · Rama `fix/diagnostico-2026-10` · **sin commit ni push**.
- Base real `db_patrimonio`: **no se modificó**. Sin migraciones ni escrituras de datos, por eso no hubo respaldo.

## 1. Objetivo y alcance ejecutado

**Objetivo:** consolidar INVENT como control físico de bienes, quitando las dependencias operativas innecesarias de AVALON sin borrar columnas, tablas ni datos.

**Cómo se ejecutó:** sin auditoría general. Se inspeccionaron sólo las pantallas y los servicios del modelo físico (§3). Ya cumplían casi todo desde las Fases 8, 10 y 11. Las correcciones se limitaron a lo comprobado:

| # | Cambio | Motivo |
|---|---|---|
| 1 | Se retiró `app/Views/assets/print.php` | Código muerto con campos administrativos (§4) |
| 2 | `ReportService::label()`: se quitó la rama `'groups', 'subgroups'` | Sin llamadas desde la Fase 8 (los filtros por grupo y subgrupo se retiraron). Era el último resto administrativo en los reportes |
| 3 | `ReportService::label()`: campañas → `CONCAT(year, ' · ', title)`; usuarios → `full_name` | **Defecto real**: el reporte de movimientos filtrado por **usuario** o por **campaña**, filtros visibles en la pantalla de Reportes, respondía **error 500**. La consulta usaba una columna `name` que esas tablas no tienen. Reproducido antes de corregir; ahora responde 200 y el CSV también funciona |
| 4 | Nueva prueba `tests/fase12_consolidacion_test.php` | Los 16 puntos obligatorios |

Sin cambios en: rutas, endpoints, parámetros, formato JSON, columnas exportadas, permisos, catálogos, base de datos y fotografías.

## 2. Archivos modificados

| Archivo | Estado |
|---|---|
| `app/Views/assets/print.php` | **Eliminado** (código muerto; queda en el historial de git) |
| `app/Services/ReportService.php` | Modificado: `label()` (cambios 2 y 3). Ya tenía cambios de las Fases 9 y 10 y de la migración 009 |
| `tests/fase12_consolidacion_test.php` | Nuevo |
| `docs/FASE12_CONSOLIDACION_MODELO_FISICO.md` | Nuevo |

## 3. Pantallas y servicios revisados

| Componente | Resultado |
|---|---|
| Listado de bienes: `Asset::getDatatable`, búsqueda y columnas | Sólo datos físicos. Sin cambios |
| Formulario de registro y edición: `assets/index.php`, `AssetController::collectAssetData` y `validateAssetInput` | Sólo campos físicos (Fase 11). No lee, escribe ni valida datos administrativos. Sin cambios |
| Detalle del bien: modal, `/api/bienes/detalle` | Datos físicos, situación de baja o archivo, fotos, QR e historial. Sin cambios |
| Ficha PDF: `AssetPdfService::generateFicha`, ruta `/bienes/ficha/{id}` | Ficha operativa (Fase 8). Sin cambios |
| Etiqueta: `assets/label.php` | Código, nombre, marca, modelo, serie, oficina y fecha de ingreso, más el QR. Sin cambios |
| Ficha HTML antigua: `assets/print.php` | Muerta. Retirada (§4) |
| Inventario: `InventoryController::ajaxVerify` y la vista | Sin dependencias administrativas. Conserva lo no modificado. Sin cambios |
| Reportes: `ReportService`, `ReportController`, `CsvExport` y la vista | Columnas y filtros físicos. Se corrigieron `label()` y el filtro usuario/campaña (§1) |
| Dashboard: `DashboardController` y la vista | Indicadores físicos. Sin cambios |
| Modelo `Asset`: `JOINS`, `allWithRelations`, `findWithRelations` | Sólo une categoría, responsable, oficina, ubicación y motivos de baja. Sin cambios |

## 4. Código obsoleto retirado y evidencia

**`app/Views/assets/print.php`**, la ficha HTML antigua. Mostraba grupo, subgrupo, vida útil, fuente de financiamiento y responsable como datos del bien.

Evidencia de que no se usaba:
1. Ningún archivo de `app/` ni de `public/` la referencia. Los únicos `render` de `assets/` son `assets/index` y `assets/label`.
2. La ruta de impresión `/bienes/ficha/{id}` → `AssetController::print()` genera el PDF con `AssetPdfService::generateFicha()`.
3. Ya figuraba como código muerto en `AUDITORIA_TECNICA_INTEGRAL.md` (línea 892: «ningún controlador la renderiza») y en `docs/HALLAZGOS_ADICIONALES.md`, HA-10, que recomendaba eliminarla.
4. Además, leía `group_name`, `subgroup_name` y `funding_name`, que `findWithRelations` ya no devuelve desde la Fase 8. Si se hubiera usado, habría fallado.
5. Sin cambios en el historial de git desde la Fase 1 (`8c8b6b3`).

**Tras retirarla:** la ficha PDF y la etiqueta funcionan (pruebas 15 y 7).

## 5. Dependencias administrativas retiradas de las operaciones físicas

Ya no quedaba ninguna dependencia **obligatoria**. Desde la Fase 8 no se capturan ni validan datos administrativos, y la Fase 11 lo comprobó. Se retiraron los dos últimos restos en el código operativo:
- la vista de impresión antigua;
- la rama de grupos y subgrupos de `ReportService::label()`.

**Comprobación automática:** las pantallas de bienes, la etiqueta, la ficha PDF, el CSV, el inventario, los reportes y el dashboard no contienen ninguno de estos campos: grupo, subgrupo, fuente, vida útil, costos, depreciación, centro de costo, SUNASS, cuentas, clase contable, mejoras y revaluación.

**Se conservan sin cambios**, a la espera de la fase de limpieza:
- las columnas administrativas de `assets` y sus datos;
- los catálogos administrativos con sus pantallas y rutas (fuera del menú desde la Fase 8);
- `archive_reasons` y `ArchiveReasonController`.

## 6. Pruebas ejecutadas y resultados

**Nueva:** `tests/fase12_consolidacion_test.php`, **24 OK y 0 fallas**. Se ejecuta en `db_patrimonio_test`. Crea sólo bienes `ZZF12…`, la campaña 2084 y un rol temporal, y los limpia. Los bienes existentes quedan con un hash idéntico.

| # | Requisito | Resultado |
|---|---|---|
| 1 | Listado de bienes | OK: pantalla sin advertencias; búsqueda por código |
| 2 | Registro de un bien de prueba | OK, sin datos administrativos |
| 3 | Edición de un bien de prueba | OK |
| 4 | Preservación de campos vacíos | OK, 3 casos: edición que no envía los campos, formulario con selectores vacíos e inventario «encontrado». Oficina, ubicación, responsable y características vacías **siguen vacías**; nada se completa ni se inventa |
| 5 | Actualización manual de ubicación, responsable, oficina, categoría y condición | OK. «Para Baja» sigue siendo una condición; el bien sigue ACTIVO |
| 6 | Código único y estable | OK: duplicado → 422; cambio en la edición → 422 |
| 7 | QR | OK: PNG = código patrimonial; visible en el detalle y en la etiqueta |
| 8 | Fotografía principal | OK, por edición |
| 9 | Evidencia del inventario | OK: foto adicional; la principal no cambia |
| 10 | Archivamiento y reactivación | OK, con Motivo de Baja |
| 11 | Movimientos y auditoría | OK: Alta, Cambio Responsable, Cambio Ubicacion, Archivamiento, Reactivacion, ARCHIVAR, REACTIVAR y UPDATE |
| 12 | Consultas y reportes | OK: bienes; movimientos por usuario y por campaña (**antes 500**); bajas por usuario; CSV; pantalla |
| 13 | Dashboard | OK |
| 14 | Permisos | OK: con sólo ASSET_VIEW consulta el padrón completo. Registrar, editar, archivar y dar de baja → 403; inventariar → 403; imprimir → 302. Nada cambia |
| 15 | Ficha PDF | OK: PDF válido (`%PDF`, 79 KB) por la ruta activa |
| 16 | Sin dependencias administrativas | OK: análisis del código de las pantallas y servicios, y `print.php` retirada |

**Suite completa (2026-10-09 08:34): 903 OK y 6 fallas.**

| Prueba | OK | Falla |
|---|---|---|
| asset_module | 86 | 0 |
| asset_save | 38 | 0 |
| auth | 24 | 0 |
| authz | 19 | 0 |
| catalog_validation | 25 | 0 |
| dashboard | 63 | 0 |
| db_integrity | 33 | 0 |
| errors | 8 | 6\* |
| fase8_model | 88 | 0 |
| fase9_conciliacion | 50 | 0 |
| fase10_ajuste | 35 | 0 |
| fase11_modelo_fisico | 38 | 0 |
| **fase12_consolidacion** | **24** | **0** |
| inventory_campaign | 76 | 0 |
| inventory | 32 | 0 |
| movement_history | 54 | 0 |
| report | 85 | 0 |
| unique_edit | 37 | 0 |
| upload | 20 | 0 |
| users | 22 | 0 |
| smoke | 46 | 0 |

\* **Falla preexistente del entorno, no del sistema.** `errors_test` comprueba las cabeceras de seguridad con el servidor de la prueba (`php -S`), que no aplica `.htaccess`.

Evidencia en Apache: `curl -I http://localhost:8080/invent/login` devuelve `X-Frame-Options: SAMEORIGIN`, `X-Content-Type-Options: nosniff`, `Referrer-Policy`, `Content-Security-Policy` con `frame-ancestors 'self'` y `Permissions-Policy` con `camera=(self)`, y **no** devuelve `X-Powered-By`.

`dashboard_test` pasó esta vez (63/63): la falla de zona horaria de la Fase 11 sólo ocurre de noche.

## 7. Problemas pendientes que impiden avanzar

**Ninguno** que impida operar con el modelo físico.

Siguen abiertas, sin bloquear, las decisiones ya documentadas en la Fase 11:
- Historial y Dimensiones de AVALON;
- la fase de limpieza de la estructura administrativa.

## 8. Integridad de los datos

**No se alteraron los datos iniciales** de la base real. La instantánea de `db_patrimonio` tomada tras la migración 009 (2026-10-07) es **idéntica** a la del final de esta fase:
- 720 bienes;
- hash completo de los bienes y `CHECKSUM TABLE assets` iguales;
- mismos códigos, condiciones (Bueno 506 · Regular 99 · Malo 74 · Para Reparación 2 · Para Baja 39) y estados (ACTIVO 713 · DADO DE BAJA 7);
- 10 movimientos; 695 registros de auditoría;
- mismos catálogos: oficinas, responsables, ubicaciones, categorías y motivos;
- 0 huérfanos;
- último `updated_at` de los bienes: 2026-10-07 15:45:11.

**Las condiciones se guardan tal como se conciliaron en la Fase 9** («Para Baja», «Para Reparación»). Es la equivalencia nominal con los valores del Excel ya documentada y aprobada en la Fase 10. No se transformó ni se agregó ningún valor.

**No se eliminaron** columnas, tablas, catálogos, relaciones ni datos históricos: ni bienes, movimientos, verificaciones, fotografías ni auditoría. No se ejecutaron migraciones ni actualizaciones masivas, no se regeneraron QR de forma masiva y no se reimportó el Excel.
