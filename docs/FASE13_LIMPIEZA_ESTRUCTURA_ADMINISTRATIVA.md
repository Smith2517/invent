# FASE 13 · LIMPIEZA CONTROLADA DE LA ESTRUCTURA ADMINISTRATIVA HEREDADA DE AVALON

- Fecha: 2026-10-09 · Rama `fix/diagnostico-2026-10` · **sin commit ni push**.
- **Base real `db_patrimonio`: sin ninguna modificación.** No se ejecutó ninguna migración ni operación destructiva sobre ella. Las dos migraciones preparadas (010 y 011) quedan **pendientes de autorización expresa**.

## 1. Elementos administrativos evaluados

Clasificación:
- (1) uso vigente;
- (2) se conserva por compatibilidad histórica;
- (3) obsoleto, sin dependencias reales;
- (4) su retiro afectaría información histórica.

### 1.1 Código: pantallas, APIs, controladores, modelos y vistas

| Elemento | Dependencias encontradas | Clase | Decisión |
|---|---|---|---|
| Grupos y subgrupos: `GroupController`, `SubgroupController`, modelos `Group` y `Subgroup`, vista `groups/`, rutas `/groups`, `/api/groups/*`, `/api/subgroups/*` (incluida `by-group`) | Ninguna desde el código operativo. Fuera del menú y del formulario desde la Fase 8 | 3 | **Retirado** |
| Fuentes de financiamiento: `FundingSourceController`, `FundingSource`, `funding_sources/`, `/funding-sources`, `/api/funding-sources/*` | Ninguna | 3 | **Retirado** |
| Centros de costo: `CostCenterController`, `CostCenter`, `cost_centers/`, `/cost-centers`, `/api/cost-centers/*` (incluido `lookup`) | Ninguna | 3 | **Retirado** |
| Plan de cuentas: `AssetAccountController` y `AssetAccount` (tabla `accounting_accounts`), `asset_accounts/`, `/asset-accounts`, `/api/asset-accounts/*` (incluidos `lookup` y `datatable`) | Ninguna | 3 | **Retirado** |
| Clases SUNASS: `SunassClassController`, `SunassClass`, `sunass_classes/`, `/sunass-classes`, `/api/sunass-classes/*` | Ninguna | 3 | **Retirado** |
| Motivos de archivamiento propios: `ArchiveReasonController`, `ArchiveReason`, `/archive-reasons`, `/api/archive-reasons/*` | Ninguna desde la migración 009 (el archivamiento usa `discharge_reasons`) | 3 | **Retirado** |
| `OperationalCatalogController` y `catalogs/operational.php` | Los usa **Categorías** (vigente) | 1 | Se conservan (sólo se actualizó su comentario) |
| `discharge_reasons` y `DischargeReasonController` | Baja y archivamiento | 1 | Sin cambios |
| `database/tools/diagnostico_calidad.php`, `escanear_mojibake.php`, `corregir_mojibake.php`, `listar_denominaciones_50.php`, `conciliacion_fase9.php` | Herramientas de diagnóstico y conciliación de uso manual, no la aplicación. Leen tablas y columnas que siguen existiendo | 2 | Se conservan |

**Evidencia de que las pantallas retiradas no tenían uso real:**
- **Código:** después de retirarlas no queda en `app/` ninguna referencia a esas clases, tablas ni rutas. Las únicas coincidencias son ajenas, como `groups` como resultado de agrupar en los reportes.
- **Menú y formularios:** sin enlaces desde la Fase 8 (`sidebar.php`) y sin llamadas desde las vistas ni el JavaScript vigentes.
- **Registro de accesos de Apache (`access.log`):**
  - La última **escritura** (guardar, actualizar o eliminar) en cualquiera de esos catálogos fue el **08/06/2026**.
  - Después, sólo hubo lecturas locales (`::1`) durante la remediación (01–07/10/2026): verificaciones del navegador y de `curl`. Las búsquedas `lookup` del 02/10 provenían del formulario de bienes anterior a la Fase 8.
  - `/api/archive-reasons/*` nunca se usó.

### 1.2 Base de datos: tablas, columnas y relaciones

| Elemento | Datos en la base real | Dependencias | Clase | Decisión |
|---|---|---|---|---|
| `archive_reasons` | **0 filas** | Ninguna FK la referencia desde la 009. Ningún código desde esta fase | 3 | Retiro físico **preparado** (migración 010), no ejecutado |
| 37 columnas administrativas de `assets`: `previous_code`, `correlative`, `subgroup_id`, `acquisition_date`, `delivery_date`, `useful_life`, `cost_center_code`/`_desc`, `asset_account`/`_desc`, `accounting_class`, `historical_cost`, `improvements`, `book_value`, `residual_value`, `depreciation_account_39`/`_68`, `depreciation_percentage`, `accumulated_depreciation_prior`, `last_depreciation_date`, `current_depreciation`, `net_value`, `depreciation_cost_center`, `sunass_class`/`_desc`, `service_type`, `origin_modality`, `regulatory_type`, `snt_type_code`, `entry_type`, `entry_document`/`_number`, `is_insured`, `is_revalued`, `is_in_progress`, `is_excluded_abc`, `funding_source_id` | **Con datos históricos de AVALON**. Por ejemplo, `subgroup_id` y `funding_source_id` en 720 bienes, `correlative` y `is_in_progress` en 713, `historical_cost` en 697 y `net_value` en 509 | Ninguna operación de INVENT las lee ni escribe. Comprobado: 0 referencias en `app/` | 2 y 4 | Se conservan. Separación **preparada** (migración 011, sin pérdida de datos), no ejecutada |
| FK `assets_ibfk_1` (→ `subgroups`) y `assets_ibfk_5` (→ `funding_sources`) | — | Sólo protegen esas columnas | 2 | Se conservan. Su retiro forma parte de la 011 |
| `groups` (14), `subgroups` (49), `funding_sources` (9), `cost_centers` (57), `accounting_accounts` (13 991), `asset_accounts` (703), `sunass_classes` (15) | Catálogos de referencia de AVALON | Decodifican los códigos guardados en las columnas administrativas. `asset_accounts` nunca la usó la aplicación | 4 | **Se conservan.** No se prepara su retiro (§5) |

## 2. Dependencias obsoletas retiradas del código

1. **Rutas:** se retiraron 42 rutas de los catálogos administrativos y de `archive-reasons`. Ahora responden **404**. Se reemplazaron por un comentario que explica el retiro.
2. **Archivos eliminados** (siguen en el historial de git):
   - 7 controladores: `GroupController`, `SubgroupController`, `FundingSourceController`, `CostCenterController`, `AssetAccountController`, `SunassClassController` y `ArchiveReasonController`;
   - 7 modelos: `Group`, `Subgroup`, `FundingSource`, `CostCenter`, `AssetAccount`, `SunassClass` y `ArchiveReason`;
   - 5 vistas: `groups/`, `funding_sources/`, `cost_centers/`, `asset_accounts/` y `sunass_classes/`.
3. **Comentarios actualizados:** `sidebar.php`, `OperationalCatalogController.php` y `catalogs/operational.php`.

**Sin cambios en:** rutas, contratos JSON y columnas exportadas **vigentes**; permisos (los `CATALOG_*` siguen usándose en los catálogos operativos); roles; auditoría; arquitectura MVC.

## 3. Archivos modificados

| Archivo | Cambio |
|---|---|
| `app/Config/Routes.php` | Retiro de las rutas (§2.1) |
| `app/Views/components/sidebar.php`, `app/Controllers/OperationalCatalogController.php`, `app/Views/catalogs/operational.php` | Comentarios |
| 19 archivos de `app/Controllers`, `app/Models` y `app/Views` | **Eliminados** (§2.2) |
| `tests/authz_test.php` | Los casos de permisos usan `/offices` (vigente) en lugar de `/groups` |
| `tests/catalog_validation_test.php` | Validaciones con oficinas. Comprueba el **404** de las 7 APIs retiradas y que **los datos de los 8 catálogos siguen intactos** |
| `tests/unique_edit_test.php` | Sin los 6 catálogos retirados |
| `tests/smoke.php` | Sin las 12 pantallas y APIs retiradas; los permisos usan oficinas; se agregó la pantalla de categorías |
| `tests/fase8_model_test.php` | `/archive-reasons` ahora responde 404 |
| **Nuevos:** `database/migrations/010_retiro_archive_reasons.sql` y su `_rollback.sql`; `011_separar_datos_administrativos_avalon.sql` y su `_rollback.sql` | Preparadas, **no aplicadas** en la base real |
| **Nuevo:** este documento | — |

## 4. Tablas y columnas que permanecen

En la base real no se retiró nada:
- **24 tablas**, incluidas `archive_reasons` y los 7 catálogos administrativos;
- `assets` con sus **69 columnas** (las 37 administrativas con todos sus valores);
- todas las FK.

`database/schema.sql` coincide con el volcado de la base real.

## 5. Elementos que podrían retirarse físicamente y por qué

| Elemento | ¿Retirable? | Motivo |
|---|---|---|
| `archive_reasons` | **Sí** (migración 010) | Vacía, sin FK que la referencien, sin código. El rollback la recrea idéntica |
| 37 columnas administrativas de `assets` | **Sí, sólo trasladándolas** (migración 011) | Contienen datos históricos de AVALON: no pueden borrarse. La 011 los **copia literalmente** a `assets_avalon_admin` (1:1 por bien), verifica la copia campo por campo y sólo después los quita de `assets`. Reversible |
| Catálogos administrativos (`groups`, `subgroups`, `funding_sources`, `cost_centers`, `accounting_accounts`, `asset_accounts`, `sunass_classes`) | **No en esta fase** | Contienen datos de referencia (13 991 cuentas, por ejemplo) que decodifican los códigos administrativos históricos. Su retiro perdería información no reproducible desde INVENT. Requiere una decisión expresa y, en su caso, una exportación previa |

## 6. Migraciones preparadas (NO ejecutadas en la base real)

### 010 · `010_retiro_archive_reasons.sql`

| Aspecto | Detalle |
|---|---|
| Elimina | `DROP TABLE archive_reasons` |
| Verifica antes | Que la tabla exista (si no, informa «migración ya aplicada»), que **ninguna FK** la referencie y que tenga **0 filas**. Si algo falla, aborta |
| Rollback | `010_retiro_archive_reasons_rollback.sql`: la recrea vacía con la misma definición (columnas, índices, cotejamiento y comentario). Aborta si ya existe |

### 011 · `011_separar_datos_administrativos_avalon.sql`

| Aspecto | Detalle |
|---|---|
| Crea | `assets_avalon_admin`: PK `asset_id`, FK → `assets.id` RESTRICT, código patrimonial de referencia y las 37 columnas con su **misma definición** |
| Copia | Los valores de los 37 campos de todos los bienes, sin transformarlos |
| Verifica | Mismo número de filas y **cada campo** igual (`<=>`). Si no, aborta **sin tocar `assets`** |
| Elimina de `assets` | FK `assets_ibfk_1` y `assets_ibfk_5`; índices `subgroup_id` y `funding_source_id`; las 37 columnas |
| No toca | Ningún dato operativo de los bienes, movimientos, verificaciones, fotos, auditoría ni catálogos |
| Guardias | Aborta si `assets_avalon_admin` ya existe (aplicada o intento previo) o si `assets` no tiene exactamente las 37 columnas |
| Rollback | `011_…_rollback.sql`: re-crea las 37 columnas **en su posición original**, restaura los valores **sin cambiar `updated_at`**, re-crea índices y FK, verifica campo por campo y sólo entonces elimina la copia. Aborta si no hay copia o si las columnas ya existen |

### Prueba en una base aislada

La prueba se hizo en **`db_patrimonio_f13`**, creada para esto a partir de `db_patrimonio_test`, nunca de la real, y **eliminada al terminar**.

| Paso | Resultado |
|---|---|
| Guardia 010 con una fila en `archive_reasons` | Abortó |
| Guardia 010 con una FK que la referencia (009 revertida temporalmente) | Abortó |
| Aplicar 010 | OK. Reaplicar → informa «ya aplicada» |
| Aplicar 011 | OK. `assets` pasa de 69 a 32 columnas. La copia de los datos administrativos es **idéntica** al original (MD5 de 719 bienes × 37 campos). Los datos operativos de `assets` no cambian. Las demás tablas mantienen el mismo `CHECKSUM`. Reaplicar → abortó |
| **La aplicación con 010 y 011 aplicadas** (ejecutada contra esa base) | **29/29 OK**: dashboard, bienes, inventario, reportes, categorías, motivos de baja, etiqueta, ficha PDF, detalle, listado, 4 reportes, 3 CSV, PDF de reporte, exportación, 4 bloques del dashboard, alta, edición, archivar, reactivar, verificación de inventario, baja e historial |
| Rollback 011 y 010 | OK. Repetirlos → abortaron |
| Comparación con el estado inicial | **Idéntica**: tablas, columnas (orden, tipos y valores por defecto), índices, FK, filas, `CHECKSUM TABLE` de 18 tablas y datos administrativos. `archive_reasons` es igual a la de la base real |
| Aplicar de nuevo 010 y 011 | OK, con el mismo resultado que la primera aplicación |

Los datos temporales de la prueba de la aplicación (un bien, una campaña y su QR) se limpiaron. El archivo QR se eliminó tras comprobar que la base real no lo referencia.

## 7. Riesgos y dependencias detectadas

1. **Respuesta de `/api/bienes/detalle`:**
   - Hoy devuelve también las columnas administrativas (consulta `a.*`); ninguna pantalla las usa.
   - Con la 011 dejarían de aparecer. Es el único cambio de contrato y no tiene consumidores en la aplicación.
2. **Pruebas y herramientas que leen columnas administrativas de `assets`.** Habría que adaptarlas **al aplicar la 011**:
   - pruebas: `asset_module_test`, `asset_save_test`, `unique_edit_test` (lista `assetExtra`), `fase8_model_test` y `movement_history_test`;
   - fixture `tests/fixtures/navegador_seed.sql`;
   - herramientas `diagnostico_calidad.php` y `listar_denominaciones_50.php`.

   Otras pruebas (`fase11`, `fase12`, `report`, `dashboard`) sólo comprueban que esas columnas **no** aparecen y seguirían pasando.
3. **Herramienta de la Fase 9 (`conciliacion_fase9.php`):** no debe volver a ejecutarse. Con la 011 aplicada dejaría de funcionar.
4. **Antes de aplicar 010 u 011 en la base real:**
   - respaldo completo con SHA-256;
   - aplicar primero en `db_patrimonio_test`;
   - regenerar `database/schema.sql`.
5. **Datos de los catálogos administrativos:** ya no se pueden consultar desde la interfaz de INVENT; siguen en la base de datos. AVALON es su sistema de referencia.

## 8. Pruebas ejecutadas y resultados

**Suite completa (2026-10-09 08:59): 874 OK y 6 fallas.**

| Prueba | OK | Falla |
|---|---|---|
| asset_module | 86 | 0 |
| asset_save | 38 | 0 |
| auth | 24 | 0 |
| authz | 19 | 0 |
| catalog_validation | 26 | 0 |
| dashboard | 63 | 0 |
| db_integrity | 33 | 0 |
| errors | 8 | 6\* |
| fase8_model | 88 | 0 |
| fase9_conciliacion | 50 | 0 |
| fase10_ajuste | 35 | 0 |
| fase11_modelo_fisico | 38 | 0 |
| fase12_consolidacion | 24 | 0 |
| inventory_campaign | 76 | 0 |
| inventory | 32 | 0 |
| movement_history | 54 | 0 |
| report | 85 | 0 |
| unique_edit | 19 | 0 |
| upload | 20 | 0 |
| users | 22 | 0 |
| smoke | 34 | 0 |

- **Diferencia con la Fase 12 (903):** son los casos que probaban las pantallas retiradas: −18 en `unique_edit`, −12 en `smoke`, +1 neto en `catalog_validation`, que ahora comprueba su 404 y la integridad de sus datos. No hay **ninguna falla nueva**.
- \* **Preexistente, del entorno:** las cabeceras de seguridad no las aplica el servidor de pruebas. En Apache están verificadas (Fase 12, `curl -I`).
- **Cobertura de los 14 puntos pedidos:**
  - auth y authz: inicio de sesión, roles y permisos;
  - asset_module, asset_save, fase11 y fase12: bienes, campos vacíos, código, QR, fotos, evidencias, ficha PDF;
  - inventory e inventory_campaign: campañas y verificaciones;
  - movement_history: movimientos;
  - fase8, fase10 y fase12: baja, archivo y reactivación;
  - report y dashboard;
  - auditoría: en todas.
- **Consultas afectadas por la limpieza:** la prueba de la aplicación contra el esquema con 010 y 011 (§6, 29/29).
- **Producción (Apache, sin sesión):** `/login` → 200; `/` y `/bienes` → 302 (login); `/groups` y `/api/cost-centers/lookup` → 404.

## 9. Integridad de los datos

**Datos iniciales intactos.** La instantánea de `db_patrimonio` al final de esta fase es **idéntica** a la tomada tras la migración 009 (2026-10-07):
- 720 bienes, con el mismo hash completo y el mismo `CHECKSUM TABLE`;
- mismos códigos, condiciones (Bueno 506 · Regular 99 · Malo 74 · Para Reparación 2 · Para Baja 39) y estados (ACTIVO 713 · DADO DE BAJA 7);
- oficinas, responsables y ubicaciones sin cambios: los vacíos siguen vacíos;
- 10 movimientos; 695 registros de auditoría; mismos catálogos; 0 huérfanos.

**Datos administrativos intactos:** MD5 de los 37 campos en los 720 bienes = `bf1c84cce14716467d27f4498004e709`. Los 7 catálogos administrativos y `archive_reasons` conservan sus filas.

**No se ejecutaron operaciones destructivas sobre la base real:** ni DROP, TRUNCATE ni DELETE, ni migraciones, ni actualizaciones masivas. No se reimportó ni se concilió el Excel.

## 10. Pendientes que requieren autorización

1. **Migración 010** (retiro de `archive_reasons`, vacía). Riesgo bajo.
2. **Migración 011** (separar las 37 columnas administrativas en `assets_avalon_admin`, sin pérdida de datos). Antes de aplicarla:
   - respaldo;
   - prueba en `db_patrimonio_test`;
   - adaptación de las pruebas y herramientas del §7.2.
3. **Catálogos administrativos de AVALON:** decidir si se conservan como referencia (situación actual) o si se exportan y retiran en una fase posterior.
