# AJUSTE DE LA IMPLEMENTACIÓN (FASE 8) AL MODELO REAL DE INVENT

- Fecha: 2026-10-07 · Rama `fix/diagnostico-2026-10` · **sin commit ni push**.
- Regla rectora: INVENT **no inventa, interpreta, transforma ni supone** datos de AVALON. Respeta el estado inicial y permite actualizarlo en el registro y el inventario físico.

## 1. Qué se revisó

Se revisó **sólo** la implementación de la Fase 8 (commit `4fb76f9`) y los ajustes de la Fase 9, frente a las reglas de esta tarea. No hubo auditoría integral, nueva conciliación ni un nuevo análisis del Excel.

**Puntos revisados:**
- valores de condición en la base, en el Excel y en el catálogo de estados de AVALON (hoja «Catálogos», tabla `cpaf0030`);
- edición de bienes;
- verificación del inventario;
- archivamiento y sus motivos;
- foto de campo;
- QR;
- visibilidad;
- formularios y validaciones.

**Restricción respetada:** no se modificaron los 713 bienes de la base real, no se ejecutó ninguna migración y no se repitió la 008.

## 2. Qué ya estaba correctamente implementado

| Regla | Estado |
|---|---|
| Condiciones de AVALON conservadas | ✔ Las 5 condiciones del Excel existen en INVENT y la conciliación las cargó sin reinterpretar. Base real: Bueno 503 · Regular 98 · Malo 71 · Para Baja 39 · Para Reparación 2 (= Excel). Ninguna operación cambia la condición por sí sola: la edición la conserva si no se envía y el inventario la precarga con la actual |
| «PARA BAJA» ≠ baja | ✔ Es una condición; el bien sigue ACTIVO. Nada lo convierte en DADO DE BAJA ni en otra condición |
| Bienes dados de baja | ✔ Siguen dados de baja: no se editan, no se inventarían y no se reactivan |
| `030010114` y `060050079` | ✔ Siguen ACTIVOS con la fecha de baja 2016-01-04 de AVALON. No se tocaron |
| Categorías | ✔ Catálogo intacto (7). No hay reclasificación automática; la categoría se cambia en la edición |
| Oficina, ubicación y responsable | ✔ Separados. La ubicación no depende de la oficina. El responsable no es usuario del sistema. Los heredados admiten PENDIENTE; se completan y modifican en la edición |
| Código patrimonial | ✔ Obligatorio, único, texto, estable. No se modifica en la edición (422) |
| QR | ✔ Contiene el código patrimonial; no depende del id ni de una URL. Las etiquetas antiguas con URL se siguen leyendo |
| Visibilidad institucional | ✔ Por permiso, no por `created_by` |
| Datos administrativos de AVALON | ✔ No son obligatorios; conservados, sin eliminar |

**Estado operativo (ACTIVO / ARCHIVADO / DADO DE BAJA):** no sustituye ni reinterpreta ningún valor de AVALON.
- Es un dato propio de INVENT, separado de la condición.
- Los 713 están ACTIVOS porque AVALON los informa como **vigentes**: la extracción excluyó los 14 borrados.
- `EDO_ACT` no se usa.

## 3. Qué contradicciones se encontraron

| # | Contradicción | Regla |
|---|---|---|
| C1 | La foto tomada en el inventario **sobrescribía la foto principal** del bien (`main_photo`) | 11 |
| C2 | En el inventario sólo se podían actualizar la condición, la oficina y el responsable: **no la ubicación, la categoría ni las características** | 6 y 7 |
| C3 | El archivamiento usa un catálogo **propio** (`archive_reasons`, vacío) en lugar de los **Motivos de Baja** | 8 |

## 4. Qué correcciones se realizaron

| # | Corrección (sólo código; sin cambios de estructura) | Archivo |
|---|---|---|
| C1 | La foto de campo es **evidencia**. Se guarda como fotografía adicional del bien (`asset_photos`) y su ruta queda en la auditoría de la verificación (`VERIFY_ASSET.resultado.evidencia_foto`, con la campaña). **`main_photo` ya no se modifica.** Si el bien no fue hallado, la foto se descarta | `InventoryController::ajaxVerify` |
| C2 | La verificación acepta **ubicación física, categoría y características**, además de oficina, responsable y condición. Validación de servidor: deben existir y estar activas, salvo que sean las actuales; longitud máxima. No enviado = no se modifica. Un cambio de oficina y/o ubicación genera **un** movimiento «Cambio Ubicacion» de origen INVENTARIO con ambos destinos. Todo queda en la auditoría | `InventoryController` (`ajaxVerify`, `registerFieldMovements`, `index`) |
| C2 | Formulario de constatación: selectores de ubicación física y categoría y campo de características, **precargados con los valores actuales** (no se cambia nada sin intervención del usuario). Aviso: «la foto es evidencia, no reemplaza la principal» | `app/Views/inventories/index.php` |
| C3 (parcial) | El catálogo propio «Motivos de Archivamiento» **se retiró del menú**, para que no se empiece a usar. El diálogo de archivar informa que usará los Motivos de Baja y que está pendiente de habilitar. **La reutilización efectiva requiere un ajuste de estructura que NO se ejecutó** (ver abajo) | `sidebar.php`, `app/Views/assets/index.php` |

### C3 · Ajuste de estructura propuesto (aprobado después por el usuario y aplicado: ver «Migración 009»)

| Aspecto | Detalle |
|---|---|
| Problema | `assets.archive_reason_id` tiene una FK (`fk_assets_archive_reason`) hacia `archive_reasons`. No se puede guardar allí un id de `discharge_reasons`: la FK lo rechaza |
| Por qué no se resuelve con código | No hay otra columna donde guardar el motivo de archivamiento sin mezclarlo con la baja (`discharge_reason` es el motivo de baja). Copiar los motivos de baja a `archive_reasons` crearía el catálogo duplicado que la regla 8 prohíbe |
| Cambio | `ALTER TABLE assets DROP FOREIGN KEY fk_assets_archive_reason; ALTER TABLE assets ADD CONSTRAINT fk_assets_archive_reason FOREIGN KEY (archive_reason_id) REFERENCES discharge_reasons (id) ON DELETE RESTRICT ON UPDATE RESTRICT;` La tabla `archive_reasons` (vacía) se conserva sin uso hasta la fase de limpieza |
| Datos afectados | **Ninguno**: hoy 0 bienes archivados y 0 con `archive_reason_id` (verificado en la real). Guardia: abortar si existiera alguno |
| Código a ajustar tras aprobarlo | `AssetController::archive` (validar contra `discharge_reasons`); el diálogo de archivar con los motivos de baja; los JOIN `archive_reasons` → `discharge_reasons` en `Asset` y `ReportService`; la comprobación «en uso» del catálogo de motivos de baja (también por `archive_reason_id`); las pruebas de archivamiento de la Fase 8 |
| Riesgo | Bajo: ningún dato que migrar. Mientras no se apruebe, el archivamiento sigue sin poder usarse (como hoy: el catálogo propio está vacío) |
| Rollback | Guardia: abortar si algún `archive_reason_id` no es NULL. Después, devolver la FK a `archive_reasons` |

## 5. Qué NO se modificó

- La base de datos: sin migraciones, sin cambios de columnas, tablas ni ENUM.
- Los datos de los 713 bienes, ni ningún otro dato de la base real.
- El catálogo de categorías.
- El catálogo de motivos de baja.
- Los permisos y la visibilidad.
- El QR.
- La edición de bienes (ya cumplía).
- La baja.
- Los reportes y el dashboard.
- Los datos administrativos de AVALON.
- Los 2 bienes con fecha de baja.
- La conciliación de la Fase 9 y la migración 008.

La auditoría de la real pasó de 694 a 695 por una consulta desde el navegador (bien 361, 16:15, IP `::1`) que regeneró su QR. Es el comportamiento normal de la Fase 8, ajeno a esta tarea.

## 6. Estado/condiciones utilizados

**Condición física.** Equivalencia **nominal** con el catálogo de estados de AVALON (`cpaf0030`, tabla 3). Es el mismo concepto con la misma redacción abreviada; no hay reinterpretación.

| AVALON (código · texto del Excel) | INVENT | Bienes (real) |
|---|---|---|
| BE · BUEN ESTADO | Bueno | 503 |
| RE · REGULAR | Regular | 98 |
| ME · MAL ESTADO | Malo | 71 |
| PB · PARA BAJA | Para Baja | 39 |
| PR · PARA REPARACION | Para Reparación | 2 |
| — | Chatarra | 0 (valor histórico de INVENT; se conserva) |

- **«BAJA» no es una condición** ni en el Excel ni en el catálogo de AVALON (que tiene exactamente los 5 valores de arriba). Por eso no se agregó ningún valor «BAJA», conforme a la regla 4: sólo se agregan valores que existan realmente.
- La baja en INVENT es el estado operativo **DADO DE BAJA**.

**Estado operativo:** ACTIVO / ARCHIVADO / DADO DE BAJA (§2), independiente de la condición.

## 7. Categorías

Sin cambios: MOBILIARIO, EQUIPOS INFORMÁTICOS, EQUIPOS DE IMPRESIÓN, EQUIPOS DE COMUNICACIÓN, VEHÍCULOS, HERRAMIENTAS, OTROS.
- No se reclasificó ningún bien.
- La categoría se puede modificar en el alta (obligatoria), en la edición y **ahora también en el inventario físico**.

## 8. Oficina/responsable/ubicación

- Son conceptos separados.
- Los tres pueden quedar **PENDIENTES** en bienes de AVALON y se completan o modifican en la **edición** y en el **inventario físico** (ubicación agregada en esta tarea).
- En el alta manual son obligatorios.
- La ubicación no depende de la oficina.
- El responsable no necesita usuario.

## 9. Archivamiento y motivos

- Debe usar los **Motivos de Baja** existentes (OB, PE, RD, RE, RO, SI).
- No se creó ningún catálogo nuevo; el propio de la Fase 8 se retiró del menú.
- **Resuelto con la migración 009** (ver sección final): el archivamiento ya funciona con los Motivos de Baja activos.

## 10. QR

- Sin cambios: contiene el **código patrimonial**.
- La lectura acepta el código o la URL de las etiquetas antiguas (`…/bienes/ficha/{id}`, de cualquier servidor), en Bienes y en Inventario.

## 11. Fotografías

| Tipo | Dónde |
|---|---|
| Foto principal permanente | `assets.main_photo`; sólo cambia por edición explícita del bien |
| Evidencia del inventario | Fotografía adicional del bien (`asset_photos`) + referencia en la auditoría de la verificación, con la campaña y el usuario. **No sobrescribe la principal** |

**Mejora futura (no implementada):** una tabla de evidencia por campaña y verificación. Requiere estructura y no es necesaria para cumplir la regla.

## 12. Pruebas

**Nueva:** `tests/fase10_ajuste_test.php`, **35 OK y 0 fallas** tras la migración 009 (antes: 23 OK y 1 PEND). Se ejecuta sobre la copia y la restaura.

| # | Requisito | Resultado |
|---|---|---|
| 1 | BAJA permanece BAJA | OK: un bien DADO DE BAJA no se edita, inventaría ni reactiva; los 2 bienes con fecha de baja de AVALON siguen ACTIVOS y sin tocar |
| 2–6 | REGULAR, BUENO, MALO, PARA BAJA, PARA REPARACION permanecen | OK, cada uno (y Chatarra) tras edición e inventario «encontrado» y «no encontrado». Además, en la **base real**, mediante la simulación de sólo lectura de la conciliación: 713/713 y **0 diferencias** con el Excel |
| 7 | Sin transformaciones automáticas | OK: «Para Baja» sigue igual y ACTIVO; condiciones inventadas → 422 |
| 8–11 | Categoría, responsable, oficina y ubicación modificables | OK en la edición y en el inventario (también características y condición); con movimientos; bien con datos pendientes completado en campo |
| 12 | Código no cambia accidentalmente | OK: edición → 422; el inventario ignora el parámetro |
| 13 | Motivos de baja para archivar | OK tras la migración 009 (ver la sección final). El catálogo propio ya no está en el menú |
| 14 | Foto de inventario no sobrescribe la principal | OK: evidencia en fotos adicionales y en la auditoría; bien no hallado → la foto se descarta |
| 15 | QR por código | OK: PNG = código; las etiquetas con URL antigua se leen |
| 16 | Visibilidad institucional | OK |

**Suite completa:**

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
| **fase10_ajuste** | **35** | **0** |
| fase8_model | 88 | 0 |
| fase9_conciliacion | 50 | 0 |
| inventory_campaign | 76 | 0 |
| inventory | 32 | 0 |
| movement_history | 54 | 0 |
| report | 85 | 0 |
| unique_edit | 37 | 0 |
| upload | 20 | 0 |
| users | 22 | 0 |
| smoke | 46 | 0 |
| **Total** | **841** | **6\*** |

\* Las 6 de `errors_test` son las cabeceras de seguridad, conocidas: dependen del entorno `php -S` de la prueba y están verificadas en Apache.

`fase8_model_test` se ajustó en una línea: el menú ya no debe mostrar «Motivos de Archivamiento». También se ejecutaron `php -l` y `node --check` sobre la vista de inventario.

## 13. Archivos modificados

**En esta tarea:**

| Archivo | Cambio |
|---|---|
| `app/Controllers/InventoryController.php` | C1 y C2 (ya tenía cambios de la Fase 9) |
| `app/Views/inventories/index.php` | C2 y aviso de evidencia (ya tenía cambios de la Fase 9) |
| `app/Views/components/sidebar.php` | C3: menú |
| `app/Views/assets/index.php` | C3: aviso del diálogo de archivar (ya tenía cambios de la Fase 9) |
| `tests/fase8_model_test.php` | Expectativa del menú |
| `tests/fase10_ajuste_test.php` | Nuevo |
| `docs/FASE10_AJUSTE_IMPLEMENTACION.md` | Este documento |

**Heredados de la Fase 9** (sin commit; en esta tarea sólo se tocaron los tres marcados arriba):
`AssetController.php`, `DashboardController.php`, `ReportController.php`, `Asset.php`, `InventoryCampaign.php`, `ReportService.php`, las vistas `dashboard` y `reports`, `schema.sql`, `dashboard_test.php`, `db_integrity_test.php`, la migración 008, `conciliacion_fase9.php`, `fase9_conciliacion_test.php` y `FASE9_CONCILIACION_AVALON.md`.

## 14. Pendientes

1. ~~Aprobar el ajuste de FK del archivamiento~~: **hecho** con la migración 009.
2. **Historial de AVALON** (422 bienes): conservarlo como antecedente, separado de las observaciones de INVENT.
   - Hoy se conserva **intacto en el Excel original** (SHA-256 `e30cc9c7…`); la herramienta de la Fase 9 lo informa como `HISTORIAL_NO_MIGRADO`. No se mezcló con nada.
   - Incorporarlo a INVENT requiere una columna o tabla nueva y escribir datos en 422 bienes: ambas cosas están fuera de esta tarea (reglas 17 y 18).
   - Los caracteres dañados no se corrigen.
3. **Dimensiones de AVALON** (54 bienes): se manejarán como parte de las características. Hoy están en el Excel; agregarlas modifica datos de bienes (regla 17). Pendiente de autorización, en la forma «Dimensiones: …» sin interpretar.
4. **Evidencia por campaña** con tabla propia (mejora; la regla ya se cumple).
5. Los 2 bienes con fecha de baja en AVALON: decisión posterior.
6. Retirar la tabla `archive_reasons` y su controlador en la fase de limpieza, una vez reasignada la FK.

## Migración 009

Aprobada por el usuario y aplicada el 2026-10-07. Sin commit ni push.

| Aspecto | Detalle |
|---|---|
| Motivo | El archivamiento debe reutilizar el catálogo existente de **Motivos de Baja**, sin catálogo nuevo ni duplicado. La FK anterior sólo admitía ids del catálogo propio `archive_reasons`, que está vacío |
| Archivos | `database/migrations/009_archivamiento_motivos_baja.sql` y `…_rollback.sql` |
| Tabla afectada | `assets`: sólo la restricción `fk_assets_archive_reason`. No cambia ninguna columna, índice ni dato |
| FK anterior | `assets.archive_reason_id` → `archive_reasons.id` (ON DELETE RESTRICT, ON UPDATE RESTRICT) |
| FK nueva | `assets.archive_reason_id` → `discharge_reasons.id` (ON DELETE RESTRICT, ON UPDATE RESTRICT: la misma política que todas las FK de `assets`) |
| Tabla `archive_reasons` | **No se eliminó**: la integridad no lo exige. Queda vacía y sin uso hasta la fase de limpieza |
| Guardias | La migración aborta si algún bien tiene `archive_reason_id` o si la FK ya apunta a `discharge_reasons`. El rollback aborta si algún bien tiene `archive_reason_id` |
| Bienes archivados | Antes **0** (y 0 con `archive_reason_id`). Después **0** |
| Backup | `C:\respaldos\patrimonio\db_patrimonio_pre_fase10_migracion009_20261007_164528.sql`: 2026-10-07 16:45:29, 3.753.787 bytes, `mysqldump --single-transaction --routines --triggers --events` |
| SHA-256 | `63375ec0f59c47db4086a600e55e3fb4ea22ea126829b476919544c508aaf6be` (también en el archivo `.sha256` junto al respaldo) |
| Aplicación real | 2026-10-07 16:45:38 en `db_patrimonio` |

### Prueba en la copia (`db_patrimonio_test`), antes de la real

| Paso | Resultado |
|---|---|
| 1. Estado inicial | FK → `archive_reasons`. Instantánea de integridad tomada |
| 2. Aplicar 009 | OK |
| 3. Verificar FK | → `discharge_reasons`, RESTRICT/RESTRICT |
| 4. Integridad | Única diferencia: la FK. Hash de los bienes y `CHECKSUM TABLE` iguales; 0 huérfanos |
| 5. Motivo de baja como motivo de archivamiento | `archive_reason_id = 1` (OB · OBSOLESCENCIA) aceptado y unido por JOIN, dentro de una transacción revertida. Un id inexistente se rechaza (error 1452). Volver a aplicar la 009 aborta por la guardia |
| 6. Rollback | OK |
| 7. Estructura anterior | Instantánea **idéntica** a la inicial |
| 8. Aplicar de nuevo | OK; idéntica a la primera aplicación |

Además, `SHOW CREATE TABLE assets` de la copia y de la real sólo difería en esa línea de la FK.

### Validación de integridad en la base real (antes → después)

| Dato | Antes | Después |
|---|---|---|
| Bienes | 720 | 720 |
| Hash de los bienes (códigos, estados, condiciones, oficina, responsable, ubicación, categoría, fotos, QR, baja, archivamiento, `updated_at`, etc.) | `ed2a1589…` | `ed2a1589…` |
| `CHECKSUM TABLE assets` | 3327569335 | 3327569335 |
| Hash de los códigos patrimoniales | `eaacf990…` | `eaacf990…` |
| Movimientos | 10 | 10 |
| Auditoría | 695 | 695 |
| Oficinas / responsables / ubicaciones | 28 / 33 / 3 | 28 / 33 / 3 |
| Categorías | 7 (hash igual) | 7 (hash igual) |
| Motivos de baja | 6 (hash igual) | 6 (hash igual) |
| Condiciones | Bueno 506 · Regular 99 · Malo 74 · Para Reparación 2 · Para Baja 39 | Igual |
| Estados | ACTIVO 713 · DADO DE BAJA 7 | Igual |
| Archivados | 0 | 0 |
| Huérfanos (motivo de archivamiento, oficina, responsable, ubicación, categoría) | 0 | 0 |
| FK | → `archive_reasons` | → `discharge_reasons` |

**Única diferencia: la FK.** No se modificó ningún registro. `database/schema.sql` se actualizó en esa línea y coincide con el volcado de la real.

### Código ajustado (sólo lo necesario)

| Archivo | Cambio |
|---|---|
| `app/Controllers/AssetController.php` | `archive` valida contra `discharge_reasons` (debe existir, estar activo y no eliminado) y toma de ahí el nombre del motivo para el movimiento. El diálogo recibe los Motivos de Baja activos. Se quitó el `use` de `ArchiveReason`, ya sin uso |
| `app/Views/assets/index.php` | El diálogo de archivar lista «código - nombre» de los Motivos de Baja (valor = id). Si no hay motivos activos, remite al catálogo de Motivos de Baja |
| `app/Models/Asset.php`, `app/Services/ReportService.php` | El nombre del motivo de archivamiento (`archive_reason_name`) sale de `discharge_reasons`. Ficha, PDF, CSV y reportes usan ese mismo alias |
| `app/Controllers/DischargeReasonController.php` | No se elimina un motivo de baja usado como motivo de archivamiento |

`ArchiveReasonController` y su ruta siguen sin enlace en el menú. Se retiran en la fase de limpieza.

### Pruebas

`tests/fase10_ajuste_test.php` pasó de **23 OK + 1 PEND** a **35 OK y 0 fallas**. El requisito 13 queda resuelto:

| # | Comprobación | Resultado |
|---|---|---|
| — | FK → `discharge_reasons`; motivo inexistente o motivo de baja inactivo → 422; el diálogo ofrece los motivos activos | OK |
| 1–3 | Archivar con un Motivo de Baja existente (OB): ARCHIVADO, con el motivo, la observación, la fecha y el usuario guardados | OK |
| 4–5 | Conserva el código patrimonial; sólo cambian el estado operativo, los datos del archivamiento y `updated_at` | OK |
| 6 | Movimiento «Archivamiento» con el nombre del motivo de baja y auditoría ARCHIVAR | OK |
| 7 | El detalle muestra ARCHIVADO y el nombre del motivo; el historial incluye el archivamiento | OK |
| 8 | Reactivación (ya existía, Fase 8): vuelve a ACTIVO, conserva el motivo del último archivamiento y genera el movimiento | OK |
| 9 | Rollback: se niega mientras haya un bien con el motivo. Sin bienes archivados: rollback → FK a `archive_reasons` → aplicar → FK a `discharge_reasons`, con los datos intactos | OK |
| — | Un motivo de baja usado para archivar no se puede eliminar | OK |

**Otras pruebas:**
- `tests/fase8_model_test.php` crea sus motivos de prueba en `discharge_reasons` en lugar de `archive_reasons` y comprueba que no se elimina un motivo de baja usado para archivar: **88 OK**.
- **Suite completa: 841 OK.** Fallan las 6 cabeceras de `errors_test`, conocidas y propias del entorno. Smoke: 46 OK.
- `fase10_ajuste_test` deja la copia como estaba: datos restaurados y FK otra vez → `discharge_reasons`.
