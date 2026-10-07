# Informe · Fase 5 — Movimientos e historial patrimonial

- Fecha: 2026-10-07
- Rama: `fix/diagnostico-2026-10` (sin push)
- Árbol de trabajo: `C:\xampp\htdocs\invent`
- BD real: `db_patrimonio`
- Copia de pruebas: `db_patrimonio_test`

Las cifras salen de consultas ejecutadas el 2026-10-07.

---

## 1. Resumen

Se **evolucionó la tabla existente `movements`**; no se creó una segunda tabla. El objetivo es que cada cambio patrimonial de un bien pueda reconstruirse.

**Cada movimiento registra ahora:**
- el **origen**: ADMINISTRATIVO o INVENTARIO, con la campaña cuando aplica;
- el **motivo** y el **documento de sustento**, ambos opcionales;
- el **estado del bien antes y después**, con los nombres vigentes en ese momento.

**Protección del historial**
- Es de **sólo inserción**: triggers en la BD y un modelo `Movement` sin actualización ni borrado.
- Las FKs de origen y destino pasaron de `SET NULL` a `RESTRICT`.

**Mejoras sobre el bien**
- Nueva **consulta del historial** desde la ficha del bien: sólo lectura, del más reciente al más antiguo, con filtros y paginación.
- Las ediciones concurrentes de un mismo bien ya no se pisan: bloqueo de fila más ficha de versión, con respuesta 409.

**Datos y pruebas**
- Los 10 movimientos existentes no se modificaron.
- Nueva suite: 53 comprobaciones.
- Regresión completa: **513 OK**, más 6 fallas de entorno ya conocidas.

## 2. Estado inicial

- **Tabla.** La única estructura de movimientos era `movements`, con 10 filas en la real: 3 Alta y 7 Baja, sin huérfanos y todas con usuario.
- **Escritura.** Desde 7 puntos, siempre con `INSERT` directo:
  - `AssetController`: alta, baja, y cambio de custodio y de ubicación al editar;
  - `InventoryController::registerFieldMovements`: verificación en campo con cambio de custodio u oficina.
- **Transacciones.** Esas operaciones ya iban en una transacción desde las Fases 2 a 4.
- **Lectura.** **Ninguna consulta ni pantalla la mostraba** (auditoría §17.4).
- **Bienes importados.** Los 713 bienes importados del Excel no tienen movimiento de Alta: se cargaron directamente en la base.

## 3. Estructura de movimientos existente

| Columna | Uso |
|---|---|
| `movement_type` | ENUM: Alta, Baja, Transferencia, Cambio Responsable, Cambio Ubicacion, Reasignacion |
| `asset_id` | FK `assets` RESTRICT |
| `origin_/target_responsible_id`, `origin_/target_office_id`, `origin_/target_location_id` | FKs a los catálogos con **ON DELETE SET NULL** |
| `movement_date` | DATE (fecha del movimiento; en el Alta, la fecha de ingreso) |
| `document_reference` | VARCHAR(150), **nunca se llenaba** |
| `observations` | Texto fijo según la operación |
| `created_by` | FK `users` RESTRICT |
| `created_at` | Fecha y hora del registro |

**Índices:** uno por cada FK, incluido `asset_id`.

**Lo que faltaba:**
- origen (inventario o administrativo);
- motivo;
- estados antes y después;
- protección contra UPDATE y DELETE.

## 4. Problemas encontrados

| # | Problema | Estado |
|---|---|---|
| M1 | No había consulta ni pantalla del historial de un bien. | Corregido |
| M2 | Un movimiento de inventario sólo se distinguía por el texto de la observación; no se guardaba la campaña. | Corregido (`source`, `campaign_id`) |
| M3 | Sin motivo ni documento: `document_reference` existía pero ninguna operación lo llenaba. | Corregido (opcionales) |
| M4 | Sin estado anterior ni posterior: el historial dependía de ids cuyo nombre puede cambiar. En la Baja sólo había origen. | Corregido (`snapshot_before` / `snapshot_after`) |
| M5 | Nada impedía modificar o borrar movimientos. | Corregido (triggers y modelo) |
| M6 | FKs de catálogos con `ON DELETE SET NULL`: borrar físicamente un catálogo vaciaba el origen o destino del historial. | Corregido (RESTRICT) |
| M7 | Edición concurrente del mismo bien: el formulario envía todos los campos, así que el usuario B podía devolver el custodio que el usuario A acababa de cambiar, y el movimiento se calculaba sobre una lectura sin bloqueo. | Corregido (FOR UPDATE + 409) |
| M8 | La verificación en campo calculaba los movimientos sobre una lectura del bien hecha fuera de la transacción. | Corregido (relectura con bloqueo) |
| M9 | Baja doble en paralelo: la segunda petición podía registrar un segundo movimiento «Baja». | Corregido (bloqueo; la segunda recibe 404) |
| M10 | Los 713 bienes importados no tienen movimiento de Alta. | Documentado: no se inventa historial (§26) |
| M11 | Por SQL directo, un `source` fuera del ENUM se guarda como `''`, porque el `sql_mode` de la BD no es estricto (hallazgo de la Fase 2). | Documentado: la aplicación lo valida (§27) |

## 5. Cambios implementados

**Modelo nuevo `App\Models\Movement`**
- `record()` valida el tipo y el origen y hace el INSERT.
- `snapshot()` arma el estado patrimonial con los nombres de custodio, oficina y local, la condición y si está dado de baja.
- `getByAsset()` devuelve el historial con filtros y paginación.
- `update()` y `delete()` lanzan una excepción: el historial es de sólo inserción.

**Escritura**
- Todos los `INSERT INTO movements` de los controladores pasan por `Movement::record()`.

**`AssetController`**
- Alta y baja con origen y estados.
- Baja con motivo y documento opcionales, y la fila bloqueada.
- Edición:
  - fila bloqueada;
  - movimientos calculados sobre el estado real;
  - motivo y documento opcionales;
  - ficha de concurrencia `expected_updated_at`, que devuelve 409.
- Endpoint nuevo `GET /api/bienes/historial/{id}`.

**`InventoryController`**
- Movimientos con origen `INVENTARIO` y la campaña.
- El bien se relee bloqueado dentro de la transacción.

**`Asset`**
- Nuevo `findForUpdate()`.

**Vista de bienes**
- Sección «Historial de Movimientos» en la ficha, con filtros y paginación.
- Campos «Motivo» y «Documento de sustento» en la edición.
- Motivo y documento en el diálogo de baja.
- Ficha de concurrencia.

**Migración 006** y las pruebas.

## 6. Tipos de movimiento

**Se conservaron los del ENUM existente; no se inventaron tipos.**

| Tipo | Operación que lo genera |
|---|---|
| Alta | Registro del bien |
| Baja | Baja lógica |
| Cambio Responsable | Cambio de custodio, por edición o por inventario |
| Cambio Ubicacion | Cambio de oficina y/o local, por edición; cambio de oficina por inventario |
| Transferencia, Reasignacion | **No los usa ninguna operación.** Se conservan en el ENUM; definir cuándo corresponden es una decisión de negocio (§26) |

**El origen es una columna aparte** (`source`: ADMINISTRATIVO o INVENTARIO), no un tipo nuevo. Así se distinguen el movimiento administrativo, el de inventario y el de baja (que es un tipo).

**No generan movimiento,** porque no son cambios de custodia o ubicación (quedan en la auditoría):
- cambios económicos;
- cambios de condición física;
- cambios de foto;
- regeneración del QR.

Si alguno debiera generar movimiento, es una regla no definida (§26).

## 7. Historial

**Endpoint:** `GET /api/bienes/historial/{id}`.

- Sólo lectura; no hay ruta POST.
- Orden: del **más reciente al más antiguo** (`created_at DESC, id DESC`).
- **Filtros:** tipo, origen, rango de fechas del movimiento y usuario. Los inválidos dan 422.
- **Paginación:** hasta 100 por página.

**Cada fila incluye:**
- fecha y hora;
- tipo;
- origen (con el año de la campaña si es de inventario);
- usuario;
- origen y destino con nombres;
- motivo, documento y observación;
- estados antes y después.

**Bienes dados de baja:** su historial también se puede consultar.

**Interfaz.** La ficha del bien muestra el historial paginado (10 por página) con filtros.
- Los 10 movimientos anteriores a la Fase 5 aparecen con «(no registrado)» en origen y estado guardado.
- En su lugar se muestran el origen y el destino que sí registraron.

**Filtros por oficina o responsable** a nivel de todos los bienes: no se implementaron, porque no existe un módulo general de movimientos y eso sería un reporte nuevo (§26). Dentro de un bien, el origen y el destino ya se ven en cada fila.

## 8. Alta

- El movimiento «Alta» se registra **en la misma transacción** que el bien; ya era así desde la Fase 3.
- Ahora incluye:
  - origen ADMINISTRATIVO;
  - destino (custodio, oficina y local);
  - `movement_date` = fecha de ingreso;
  - `snapshot_after` con nombres;
  - sin estado anterior.
- **Probado:** si el INSERT del movimiento falla (trigger forzado), el bien **no** queda registrado (rollback).
- **Auditoría:** CREATE en `audit_logs` (acción del usuario).

## 9. Cambios de responsable

Un movimiento «Cambio Responsable» registra:
- custodio anterior y nuevo;
- usuario;
- fecha;
- motivo y documento, si se indicaron;
- estados antes y después.

**Concurrencia**
- Se calcula sobre la fila **bloqueada** (`SELECT … FOR UPDATE`).
- Si la pantalla envía el `updated_at` que mostró y el bien cambió entretanto, la respuesta es **409** y no se guarda nada. Antes, el usuario B devolvía el custodio que el usuario A acababa de cambiar.

**No se impuso ninguna relación responsable → oficina:** 709 de los 713 responsables no tienen oficina (Fase 3).

## 10. Cambios de oficina

«Cambio Ubicacion» registra:
- oficina de origen y destino (y local de origen y destino);
- usuario, fecha, motivo y documento;
- estados antes y después.

Se genera cuando cambia la oficina, el local o ambos; ese era el comportamiento vigente.

## 11. Cambios de ubicación

**Cambio de local por edición.** Queda en el mismo tipo «Cambio Ubicacion», con local de origen y destino; la oficina de origen y destino aparece igual si no cambió. Se probó el cambio sólo de local.

**Desde inventario.** No se puede cambiar el local (auditoría §18.5); el movimiento repite el local actual.

Los movimientos anteriores no se modifican.

## 12. Baja

**Contenido del movimiento «Baja»** (dentro de la transacción de la Fase 2):
- origen (custodio, oficina y local);
- usuario y fecha;
- **motivo y documento opcionales**, pedidos en el diálogo;
- estado anterior (vigente) y posterior (dado de baja).

**Bloqueo.** Una baja simultánea del mismo bien ya no puede registrar dos movimientos: la segunda petición recibe 404.

**Probado:** rollback ante un fallo del movimiento, con el bien todavía vigente.

**Sin cambios en el concepto:**
- no se resolvió estado patrimonial frente a condición física;
- «Chatarra» no da de baja.

## 13. Inventario

**Comportamiento vigente de la Fase 4, conservado y documentado.** Una verificación «encontrado» con otro custodio u oficina:
- actualiza el bien;
- genera «Cambio Responsable» o «Cambio Ubicacion».

**Nuevo**
- Esos movimientos llevan `source='INVENTARIO'` y `campaign_id`.
- Se calculan sobre la fila del bien **releída con bloqueo** dentro de la transacción de la verificación.

**Sin movimiento**
- Un bien «no encontrado» no genera movimiento.
- La condición física y la foto constatadas no generan movimiento.

**No se cambió la regla de negocio** de si el inventario debe modificar el maestro (pendiente de la Fase 4).

## 14. Auditoría

**Movimiento y auditoría responden preguntas distintas:**

| Registro | Responde | Dónde |
|---|---|---|
| Movimiento | Qué le pasó al bien | `movements` |
| Auditoría | Qué hizo el usuario | `audit_logs` |

**Qué genera cada operación**
- **Alta, edición y baja:** movimiento (si es patrimonial) y CREATE, UPDATE o DELETE en `audit_logs` con las filas antes y después.
- **Verificación:** VERIFY_ASSET más UPDATE del bien más el movimiento.
- **Cambios económicos, de condición o de foto, y regeneración del QR:** sólo auditoría.

**Sin duplicación.** El movimiento guarda únicamente el estado patrimonial (custodio, oficina, local, condición y baja), no la fila completa.

**Sin auditoría propia para los movimientos.** `Movement::record()` no escribe en `audit_logs`; la operación que lo origina ya se audita.

## 15. Transacciones

Todas en una transacción con rollback; se mantienen las de las Fases 2 a 4.

| Operación | Contenido |
|---|---|
| Alta | Bien, fotos, movimiento y auditoría |
| Edición | Bloqueo, movimientos, UPDATE, fotos y auditoría |
| Baja | Bloqueo, baja lógica, movimiento y auditoría |
| Verificación | Bloqueo de campaña y verificación, historial, bloqueo del bien, movimientos, UPDATE y auditoría |

**Probado:** un fallo forzado en el movimiento revierte el alta y la baja. No quedan bienes sin movimiento ni movimientos sin cambio.

## 16. Integridad referencial

**FKs de `movements`, todas `ON DELETE RESTRICT`**
- `asset_id` y `created_by`, que ya lo eran;
- las 6 de origen y destino de custodio, oficina y local, **antes SET NULL**;
- `campaign_id` (nueva).

**Por qué RESTRICT:** un bien o un catálogo no puede desaparecer llevándose su historial. Los catálogos y los bienes usan borrado lógico, así que el comportamiento de la aplicación no cambia.

**Sólo inserción**
- `trg_movements_sin_update` y `trg_movements_sin_delete` rechazan UPDATE y DELETE con SIGNAL 45000.
- **Única excepción explícita:** una sesión que haga `SET @movimientos_mantenimiento = 'AUTORIZADO'`. La aplicación nunca la usa; sirve para limpiar la copia de pruebas o para una corrección supervisada fuera de la aplicación.

**Probado, por SQL directo:**
- UPDATE y DELETE → 1644;
- bien, usuario, oficina o campaña inexistentes → 1452;
- borrar físicamente un bien con historial → 1451.

## 17. Rendimiento

- La consulta del historial usa el índice `asset_id` (EXPLAIN en la real: `ref`, con filesort sólo sobre los movimientos de ese bien).
- Es paginada (`LIMIT` y `OFFSET` acotados).
- Las relaciones se resuelven con LEFT JOIN por PK.
- **No se agregaron índices.** Sólo `idx_mov_campaign`, que es el de la FK nueva.
- Un índice compuesto `(asset_id, created_at)` sólo convendría si un bien llegara a tener cientos de movimientos.
- La ficha del bien carga únicamente el historial de ese bien, de 10 en 10.

## 18. Permisos

No se crearon permisos ni roles.

| Acción | Permiso |
|---|---|
| Consultar el historial | `ASSET_VIEW`, más el mismo aislamiento por registrador que el detalle (Fase 3) |
| Operaciones patrimoniales | `ASSET_CREATE`, `ASSET_EDIT`, `ASSET_DELETE`; `INVENTORY_EDIT` en campo |
| Administrar o corregir el historial | **No existe** en la aplicación (§26) |

**Probado:**
- sin sesión → 302;
- sin `ASSET_VIEW` → 403;
- bien de otro usuario → 403;
- CSRF ausente → 403;
- bien inexistente → 404;
- POST al historial → sin ruta.

## 19. Pruebas

**Suite nueva `tests/movement_history_test.php`** (53 comprobaciones)

| Área | Qué se prueba |
|---|---|
| Alta | Rollback si falla el movimiento; movimiento con origen, destino, usuario, fecha y estado posterior con nombres; auditoría CREATE. |
| Responsable | Origen y destino, motivo, documento, usuario y estados; auditoría UPDATE. |
| Oficina y local | Ambos; sólo local. |
| Sin movimiento | Cambio económico o de condición (sólo auditoría); consulta del detalle. |
| Validaciones | Motivo de más de 255 caracteres, documento de más de 150, responsable inexistente, bien inexistente, CSRF. |
| Concurrencia | Ficha desactualizada → 409, sin cambio ni movimiento. |
| Inventario | No encontrado sin movimiento; encontrado con otro custodio → movimiento INVENTARIO con su campaña y estados. |
| Historial | Completo y ordenado; nombres y estados; filtros por tipo, origen, fecha y usuario; paginación; filtros inválidos (422); inexistente (404); sin sesión; bien ajeno; sin permiso; POST. |
| Baja | Rollback; movimiento con motivo, documento, origen, usuario y estados; auditoría DELETE; historial del bien dado de baja; baja repetida sin un segundo movimiento. |
| Integridad | Triggers (UPDATE y DELETE); FKs (bien, usuario, oficina, campaña); borrado físico de un bien con historial; migración 006 en la copia y en la real (9 FKs RESTRICT, 2 triggers, 5 columnas). |
| Limpieza | Sin bienes, movimientos, verificaciones, roles ni triggers de prueba; bien 10 intacto. |

**Ajuste de las suites existentes**
- `asset_save`, `asset_module`, `inventory`, `inventory_campaign` y `db_integrity` limpian sus movimientos de prueba con la sesión de mantenimiento, porque ahora los triggers lo impiden sin ella.
- Además: regresión completa, `node --check` del JavaScript de la vista y comprobaciones en Apache.

## 20. Resultado de pruebas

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
| **movement_history (nueva)** | **53** | 0 |
| **Total** | **513** | **6** |

**Las 6 fallas son de entorno, no de código.** Son las cabeceras de `errors_test`:

- `X-Frame-Options`;
- `X-Content-Type-Options`;
- `Referrer-Policy`;
- CSP;
- `Permissions-Policy`;
- `X-Powered-By`.

Causa: el servidor `php -S` de esa parte de la suite necesita un `.env` que apunte a la copia (igual que en las Fases 1 a 4). En Apache las cabeceras están presentes.

**Durante la fase se descartó una comprobación de la nueva suite:** «origen inválido por SQL directo → error». No falla por un defecto del código, sino por el `sql_mode` no estricto de la BD (§27).

## 21. Base de datos

**Migración `006_movimientos_historial.sql`** y su `_rollback.sql`.

**`movements`, columnas nuevas**, todas NULL:
- `source` ENUM('ADMINISTRATIVO','INVENTARIO');
- `campaign_id` INT, con FK a `inventory_campaigns` RESTRICT e índice `idx_mov_campaign`;
- `reason` VARCHAR(255);
- `snapshot_before` y `snapshot_after` LONGTEXT con CHECK `JSON_VALID`.

**FKs:** las 6 de origen y destino pasan de SET NULL a RESTRICT.

**Triggers:** `trg_movements_sin_update` y `trg_movements_sin_delete`.

**Datos existentes**
- Los 10 movimientos no se modificaron: el hash de las columnas originales es idéntico antes y después.
- Las columnas nuevas quedan en NULL («no registrado antes de la Fase 5»).

**Rollback**
- **Aborta** si algún movimiento ya tiene datos en las columnas nuevas, para no destruir historial.
- Probado en la copia:
  - aplicar → rollback → aplicar;
  - los triggers bloquean UPDATE y DELETE, y la sesión de mantenimiento los habilita;
  - el rollback aborta cuando hay datos.

**Aplicación en la real:** después del respaldo. Se regeneró `database/schema.sql`.

## 22. Archivos modificados

| Archivo | Cambio |
|---|---|
| `app/Controllers/AssetController.php` | Alta, edición y baja vía `Movement`, con origen, estados, motivo y documento; bloqueo y 409 en la edición; bloqueo en la baja; `movementInputs()`; `ajaxHistory()` |
| `app/Controllers/InventoryController.php` | `registerFieldMovements` con origen INVENTARIO, campaña y estados; el bien se relee bloqueado |
| `app/Models/Asset.php` | `findForUpdate()` |
| `app/Config/Routes.php` | `GET /api/bienes/historial/{id}` (`ASSET_VIEW`) |
| `app/Views/assets/index.php` | Historial en la ficha (filtros y paginación); motivo y documento en la edición y la baja; ficha de concurrencia |
| `database/schema.sql` | Regenerado |
| `tests/asset_save_test.php`, `tests/asset_module_test.php`, `tests/inventory_test.php`, `tests/inventory_campaign_test.php`, `tests/db_integrity_test.php` | Sesión de mantenimiento para su limpieza en la copia |

## 23. Archivos creados

- `app/Models/Movement.php`
- `database/migrations/006_movimientos_historial.sql`
- `database/migrations/006_movimientos_historial_rollback.sql`
- `tests/movement_history_test.php`
- `docs/INFORME_FASE_5.md`

## 24. Backup

**Respaldo previo a la migración 006**
- Archivo: `C:\respaldos\patrimonio\db_patrimonio_pre_fase5_20261007_080534.sql` (3 368 191 bytes; termina en `-- Dump completed`).
- Fecha: 2026-10-07 08:05.
- SHA-256: `6931ed4919fd34c0dd5a1feada71eb2da3f4b9be79aa76db46dddd69f42c6889` (también en `.sha256`).

**Respaldos anteriores:** se conservan los de las Fases 1 a 4.

## 25. Commit

Commit local en `fix/diagnostico-2026-10`, sin push. El hash se indica en la respuesta final.

## 26. Pendientes

Requieren una decisión funcional; no se implementaron.

1. **Corrección de un movimiento erróneo.** Definir si se hace con un movimiento posterior de «regularización», quién la autoriza y con qué permiso. Hoy no hay una vía en la aplicación, sólo la sesión de mantenimiento fuera de ella.
2. **Transferencia y Reasignacion.** Existen en el ENUM sin uso. Hay que definir qué operación las genera y si una transferencia requiere aprobación o un documento.
3. **Motivo y documento obligatorios.** Hoy son opcionales. Hay que definir para qué movimientos se exigen.
4. **Qué cambios generan movimiento.** Por ejemplo, cambios de condición física o datos contables. Hoy sólo quedan en la auditoría.
5. **Alta de los 713 bienes importados.** No tienen movimiento de Alta. Se podría registrar un Alta de «regularización», pero no se inventa historial sin decisión.
6. **Consulta general de movimientos** de todos los bienes, con filtros por oficina, responsable o usuario. Sería un reporte nuevo (otra fase).
7. **Si el inventario debe modificar el maestro** (pendiente de la Fase 4).
8. **Estado patrimonial frente a condición física** (pendiente desde la Fase 2).

## 27. Riesgos

- **`sql_mode` no estricto.** Un INSERT por SQL directo con un origen o tipo fuera del ENUM se guarda como `''` con una advertencia. La aplicación lo impide (`Movement::record()`), pero los scripts externos deben usar modo estricto (hallazgo de la Fase 2).
- **Sesión de mantenimiento.** `@movimientos_mantenimiento = 'AUTORIZADO'` permite modificar o borrar movimientos por SQL. Es intencional y explícita, pero quien tenga acceso a la BD con ese privilegio puede usarla. Conviene restringir el usuario de la aplicación a INSERT y SELECT sobre `movements` (infraestructura).
- **Concurrencia por `updated_at`.** Tiene resolución de segundos: dos ediciones dentro del mismo segundo no se distinguen con la ficha, aunque el bloqueo de fila sigue actuando. Una pantalla abierta antes de esta versión no envía la ficha y mantiene el comportamiento anterior.
- **RESTRICT en las FKs de catálogos.** Un borrado físico de un catálogo con movimientos ahora falla. Es lo buscado, pero lo deberá tener en cuenta cualquier limpieza futura.
- **Prueba en navegador.** La vista se verificó con `node --check` y con los endpoints. Conviene una prueba manual: abrir la ficha de un bien con movimientos, editarlo cambiando el custodio con un motivo y dar de baja un bien de prueba.
