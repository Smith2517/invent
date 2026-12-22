# FASE 14 · ELIMINACIÓN DEFINITIVA DE LA ESTRUCTURA ADMINISTRATIVA DE AVALON

- Fecha: 2026-10-09 · Rama `fix/diagnostico-2026-10` · **sin commit ni push**.
- Eliminación física **autorizada por el usuario** en la base real `db_patrimonio`.

## 1. Elementos eliminados

### 1.1 Tablas (8)

| Tabla | Filas en el respaldo | Contenido |
|---|---|---|
| `archive_reasons` | 0 | Motivos de archivamiento propios (Fase 8); reemplazados por `discharge_reasons` (migración 009) |
| `groups` | 14 | Grupos administrativos de AVALON |
| `subgroups` | 49 | Subgrupos administrativos (FK `subgroups_ibfk_1` → `groups`) |
| `funding_sources` | 9 | Fuentes de financiamiento |
| `cost_centers` | 57 | Centros de costo |
| `accounting_accounts` | 13 991 | Plan de cuentas contable |
| `asset_accounts` | 703 | Cuentas del activo (nunca usada por la aplicación) |
| `sunass_classes` | 15 | Clases SUNASS |

### 1.2 Columnas de `assets` (37)

Pasa de 69 a 32 columnas:
- `previous_code`, `correlative`, `subgroup_id`;
- `acquisition_date`, `delivery_date`, `useful_life`;
- `cost_center_code`, `cost_center_desc`, `asset_account`, `asset_account_desc`, `accounting_class`;
- `historical_cost`, `improvements`, `book_value`, `residual_value`;
- `depreciation_account_39`, `depreciation_account_68`, `depreciation_percentage`, `accumulated_depreciation_prior`, `last_depreciation_date`, `current_depreciation`, `net_value`, `depreciation_cost_center`;
- `sunass_class`, `sunass_class_desc`;
- `service_type`, `origin_modality`, `regulatory_type`, `snt_type_code`;
- `entry_type`, `entry_document`, `entry_document_number`;
- `is_insured`, `is_revalued`, `is_in_progress`, `is_excluded_abc`;
- `funding_source_id`.

### 1.3 Claves foráneas e índices

- FK `assets_ibfk_1` (→ `subgroups`) y `assets_ibfk_5` (→ `funding_sources`). Se eliminaron antes que las tablas.
- `subgroups_ibfk_1` (→ `groups`) desapareció con `subgroups`.
- Índices `subgroup_id` y `funding_source_id` de `assets`.
- FK de la base: 40 → 37.

### 1.4 Qué se conserva

**Las 32 columnas de `assets`:**
- `id`, `custom_code`, `type`, `category_id`, `entry_date`, `asset_status`, `operational_status`;
- `serial_number`, `brand`, `model`, `characteristics`;
- `responsible_id`, `office_id`, `location_id`;
- `discharge_date`, `discharge_reason`, `discharge_document`, `discharge_observations`, `discharged_at`, `discharged_by`;
- `archived_at`, `archived_by`, `archive_reason_id`, `archive_observations`;
- `observations`, `qr_code`, `main_photo`, `created_by`, `status`, `created_at`, `updated_at`, `deleted_at`.

**Las 16 tablas operativas:** `assets`, `asset_categories`, `asset_photos`, `audit_logs`, `discharge_reasons`, `inventory_campaigns`, `inventory_verifications`, `inventory_verification_history`, `locations`, `movements`, `offices`, `permissions`, `responsibles`, `roles`, `role_permissions` y `users`.

## 2. Migraciones aplicadas

Aplicadas en la base real el **2026-10-09 a las 09:18:04**, en este orden:

| Migración | Efecto | Guardias |
|---|---|---|
| `010_retiro_archive_reasons.sql` (Fase 13, sin cambios) | `DROP TABLE archive_reasons` | «Ya aplicada» si no existe. Aborta si tiene filas o alguna FK la referencia |
| `011_separar_datos_administrativos_avalon.sql` (**reescrita** en la Fase 14) | Quita las FK `assets_ibfk_1` y `assets_ibfk_5`, sus índices y las 37 columnas. **Ya no copia** los datos a `assets_avalon_admin`; esa versión de la Fase 13 nunca se aplicó en `db_patrimonio` ni en `db_patrimonio_test` | «Ya aplicada» si no queda ninguna de las 37. Aborta si sólo existen algunas |
| `012_eliminar_catalogos_administrativos.sql` (nueva) | `DROP TABLE` de los 7 catálogos (`subgroups` antes que `groups`) | «Ya aplicada» si no existe ninguno. Aborta si otra tabla aún los referencia (impide aplicarla antes que la 011) |

**Prueba de que no se aplican dos veces:** después de aplicarlas, cada una respondió en la base real «… (migración ya aplicada)» y no hizo nada.

**Registro:** tabla «Registro de aplicación» en `database/migrations/README.md`.

**Rollbacks** (actualizados para que sean coherentes):
- `011_…_rollback.sql` y `012_…_rollback.sql` re-crean la estructura **vacía**, en su posición y con su definición original. Los **datos** sólo se recuperan del respaldo (§3).
- Orden de reversión: 012 → 011 → 010.
- La guarda del rollback de la 011 exige revertir antes la 012.
- `009_…_rollback.sql` tiene ahora una guarda: se niega si `archive_reasons` no existe. Sin ella habría quitado la FK del archivamiento sin poder volver a crearla.

**Validación previa** en `db_patrimonio_test`, que debe tener la misma estructura que la real para que las pruebas sigan siendo válidas:
- se aplicaron las tres;
- se comprobaron las guardias (la 012 antes que la 011 aborta) y la segunda ejecución;
- se ejecutaron los rollbacks: devolvieron **exactamente** la estructura de la base real (24 tablas, firma de columnas de `assets` y 40 FK idénticas);
- se volvieron a aplicar.

## 3. Respaldo

| Dato | Valor |
|---|---|
| Archivo | `C:\respaldos\patrimonio\db_patrimonio_pre_fase14_20261009_091742.sql` |
| Fecha y hora | 2026-10-09 09:17:43 (`-- Dump completed on 2026-10-09 9:17:43`) |
| Tamaño | 3 770 289 bytes; 24 `CREATE TABLE` (incluye las 8 tablas y las 37 columnas eliminadas con sus datos) |
| SHA-256 | `96627e9d69a922fd5c6e39f11e9d5eaf8f664bf330d4749563257221cdc9e057` (también en el archivo `.sha256` junto al respaldo) |
| Método | `mysqldump --single-transaction --routines --triggers --events` |

**Recuperar un dato eliminado:** restaurar el respaldo en una base aparte y consultarlo allí. Para volver a la estructura anterior completa, restaurar el respaldo.

## 4. Código y herramientas adaptados

**Aplicación:** no hizo falta cambiarla.
- Desde las Fases 8 y 13 no lee ni escribe ninguna de las columnas o tablas eliminadas.
- Comprobado: 0 referencias en `app/`. Las coincidencias de texto restantes son ajenas: `correlative` de `discharge_reasons`, que se conserva, y `groups` como resultado de agrupar en los reportes.
- Rutas, formatos de respuesta y permisos: sin cambios.
- Las pantallas administrativas retiradas en la Fase 13 no se restauraron.

**Pruebas** (sólo donde leían o escribían columnas o tablas eliminadas):

| Archivo | Cambio |
|---|---|
| `tests/asset_module_test.php`, `asset_save_test.php`, `movement_history_test.php` | Los datos administrativos enviados se siguen enviando para comprobar que **se ignoran**; ahora se verifica que esas columnas no existen en el bien |
| `tests/dashboard_test.php` | Los `INSERT` de prueba sin `subgroup_id` ni `funding_source_id` |
| `tests/unique_edit_test.php` | Sin las columnas administrativas en la lista de campos del bien |
| `tests/catalog_validation_test.php` | Ya no lee `accounting_accounts`. Comprueba el 404 de las APIs retiradas y que **las 8 tablas ya no existen** |
| `tests/fase8_model_test.php` | Una comprobación: las columnas `subgroup_id` y `funding_source_id` no existen |
| `tests/fase10_ajuste_test.php` | Ya **no ejecuta** el ciclo rollback/aplicar de la 009 (dejó de ser aplicable). Comprueba el estado definitivo: FK → `discharge_reasons`, sin `archive_reasons` |
| `tests/fixtures/navegador_seed.sql` y `_rollback.sql` | Sin los catálogos eliminados. Probados en la copia: carga y retiro correctos |

**Herramientas de mantenimiento** (`database/tools/`):
- `diagnostico_calidad.php`: sin las comprobaciones sobre columnas y catálogos eliminados.
- `escanear_mojibake.php`: sin las tablas eliminadas; agrega `asset_categories`.
- `corregir_mojibake.php` (HA-02, uso único): se retiraron del mapeo las 40 celdas de tablas o columnas eliminadas.
- `listar_denominaciones_50.php`: sin `codigo_anterior`.

Se ejecutaron todas sobre la copia sin errores.

`database/schema.sql` se regeneró desde la base real (16 tablas).

## 5. Resultado de las pruebas

**Suite completa (2026-10-09 09:20, con las dos bases ya migradas): 872 OK y 6 fallas.**

| Prueba | OK | Falla |
|---|---|---|
| asset_module | 85 | 0 |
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
| fase12_consolidacion | 24 | 0 |
| inventory_campaign | 76 | 0 |
| inventory | 32 | 0 |
| movement_history | 54 | 0 |
| report | 85 | 0 |
| unique_edit | 19 | 0 |
| upload | 20 | 0 |
| users | 22 | 0 |
| smoke | 34\*\* | 0 |

\* **Las 6 fallas preexistentes del entorno** (cabeceras de seguridad que el servidor de pruebas no aplica). Verificadas en Apache en la Fase 12. **No hay ninguna falla nueva.**

\*\* `smoke` ya tenía 34 casos desde la Fase 13. Las demás diferencias con la Fase 13:
- `asset_module` −1: dos comprobaciones administrativas se unieron en una;
- `catalog_validation` −1: ya no se compara la cuenta contable de referencia.

**Cobertura:**
- listado, registro y edición;
- campos vacíos, código y QR;
- foto principal y evidencias;
- campañas y verificaciones, actualizaciones en inventario;
- movimientos e historial;
- baja, archivamiento y reactivación;
- reportes y CSV, dashboard, ficha PDF;
- auditoría, autenticación y permisos.

**Producción (Apache), después de la migración:**
- `/login` → 200, `/bienes` → 302, `/groups` → 404;
- **ningún error 500** ni de SQL;
- una persona que estaba usando la aplicación en ese momento siguió trabajando en Inventario sin errores (`buscar-bien` y `datatable` → 200).

## 6. Conservación de los datos físicos e históricos operativos

**Instantánea de la base real inmediatamente antes (09:18) y después de las migraciones: idéntica.** La comprobación cubrió:
- **720 bienes**, con el hash de **las 32 columnas que se conservan** igual;
- **720 códigos patrimoniales**, 720 distintos (sin duplicados nuevos), mismo hash;
- condiciones: Bueno 506 · Regular 99 · Malo 74 · Para Reparación 2 · Para Baja 39;
- estados: ACTIVO 713 · DADO DE BAJA 7;
- ubicaciones: **RIOJA 615**, Sede Central 4, Sede Anexo 3 y **98 vacías**; oficina vacía 124; responsable vacío 4; sin categoría 720. **Todo igual**;
- `CHECKSUM TABLE` idéntico en 15 tablas: `movements` (**10**), `audit_logs`, `inventory_campaigns` (1), `inventory_verifications`, `inventory_verification_history`, `asset_photos`, `users`, `roles`, `permissions`, `role_permissions`, `discharge_reasons`, `asset_categories`, `offices`, `responsibles` y `locations`;
- 0 huérfanos.

**Se repitió la comparación después de ejecutar la suite:** sigue idéntica. Las pruebas no tocan la base real.

**Auditoría:** hay 724 registros (ids hasta 724). Los 23 posteriores al cierre de la Fase 13 (ids 702–724, de 09:08 a 09:17) son de **un usuario real** (usuario 1, navegador) que estaba editando responsables. No son de esta fase. Se conservan todos.

**No se eliminó** ningún bien, movimiento, campaña, verificación, fotografía, registro de auditoría, usuario, rol ni permiso. No se reimportó ni se concilió el Excel. No hubo actualizaciones masivas de datos.

## 7. Problemas que impiden utilizar el sistema

**Ninguno.**

Observaciones, sin impacto en el uso:
1. Los valores administrativos eliminados ya no se pueden consultar en INVENT. Sólo están en el respaldo de la Fase 14 y, como fuente oficial, en AVALON.
2. El rollback de la 009 ya no es aplicable por sí solo; requiere revertir antes la 010.
3. Al ejecutar `escanear_mojibake.php` sobre la copia de pruebas se sobrescribieron dos archivos de salida anteriores, que no están en git: `database/tools/salida/mojibake_hallazgos.csv` y `mojibake_charset.csv`. Contienen ahora el resultado sobre la copia ya migrada.
