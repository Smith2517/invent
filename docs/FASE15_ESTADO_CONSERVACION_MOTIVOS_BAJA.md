# FASE 15 · ESTADO DE CONSERVACIÓN Y MOTIVOS DE BAJA

- Fecha: 2026-10-09 · Rama `fix/diagnostico-2026-10` · **sin commit ni push**.

## 1. Funcionamiento implementado

### 1.1 Selector «Estado de conservación»

Disponible en el registro y la edición del bien. Ofrece exactamente:

| Opción visible | Valor guardado |
|---|---|
| NUEVO | `Nuevo` (nuevo) |
| BUENO | `Bueno` |
| REGULAR | `Regular` |
| MALO | `Malo` |
| PARA BAJA | `Para Baja` |

- Se conservan los **valores guardados** que ya existían (`Bueno`, `Regular`, `Malo`, `Para Baja`). Sólo cambia la etiqueta visible. Así **ningún bien tuvo que actualizarse**.
- Debajo del selector se aclara: «PARA BAJA es una propuesta: no da de baja ni archiva el bien».

### 1.2 Selector condicional «Motivo de baja»

**Aparece sólo con PARA BAJA:**
- se muestra, se habilita y es obligatorio (en el navegador y en el servidor);
- con cualquier otro estado se **oculta y se deshabilita**, por lo que el navegador no lo envía.

**El servidor también lo descarta.** Si el estado guardado no es PARA BAJA, el motivo queda en NULL aunque se envíe. Así no se guarda un motivo que ya no corresponde.

**Opciones y valor guardado:**
- las opciones son los **Motivos de Baja activos** de `discharge_reasons`, en la forma «código - nombre»;
- se guarda su **id**;
- los nombres se escapan en HTML (comprobado con un motivo que contiene `<img onerror>`).

**Sin motivos activos:** el formulario avisa «No hay Motivos de Baja activos…», con un enlace al catálogo, y no permite guardar PARA BAJA, porque el selector obligatorio queda vacío y el servidor lo rechaza.

### 1.3 Edición

- Se cargan el estado y el motivo guardados.
- Un motivo guardado que hoy esté **inactivo** se muestra como «(motivo actual)» y se conserva.
- Un **estado existente fuera de las cinco opciones** (`Para Reparación` o `Chatarra`, valores históricos) se muestra como «(estado actual)» y **se conserva** mientras el usuario no lo cambie. Cambiar a otro valor fuera de las opciones → 422.
- **Bienes que ya estaban PARA BAJA sin motivo**, por ejemplo los 39 que vienen de AVALON: el selector aparece **sin exigir** motivo («El bien ya figuraba PARA BAJA sin motivo registrado; puede indicarlo ahora»), para no obligar a inventarlo al editar otros datos.
  - Al **pasar** un bien a PARA BAJA (en el alta o en la edición), el motivo **sí** es obligatorio.
- **Pasar de PARA BAJA a otro estado:** el motivo de la condición se borra (NULL). El cambio queda en la auditoría.
- **Una edición que no envía el estado ni el motivo** los conserva exactamente.

### 1.4 Validación de servidor (`AssetController::validateAssetInput`)

| Regla | Resultado |
|---|---|
| Estado nuevo (alta o cambio) fuera de NUEVO/BUENO/REGULAR/MALO/PARA BAJA, incluidos «Baja», «Para Reparación» y «Chatarra» | 422 |
| PARA BAJA sin motivo al registrar o al pasar a ese estado | 422: «Seleccione el motivo de baja del estado de conservación PARA BAJA.» |
| Motivo inexistente, inactivo o eliminado | 422 (`Validator::reference('discharge_reasons', …)`, con consulta preparada). El motivo que el bien ya tiene se acepta aunque hoy esté inactivo |

**Se mantienen** CSRF, permisos (ASSET_CREATE / ASSET_EDIT), auditoría (los cambios de `asset_status` y `condition_reason_id` quedan registrados) y mensajes sin detalle SQL.

### 1.5 PARA BAJA no ejecuta una baja real

Elegir PARA BAJA **sólo** guarda la condición y su motivo:
- no cambia `operational_status`;
- no llena los datos de baja (`discharge_*`) ni los de archivamiento (`archived_*`, `archive_reason_id`);
- no genera movimientos de Baja ni de Archivamiento.

Los procesos reales de **baja, archivamiento y reactivación** no cambiaron.
- Si un bien PARA BAJA se archiva o se da de baja después, `archive_reason_id` y `discharge_reason` se guardan aparte.
- El motivo de la condición **no se sobrescribe**.

### 1.6 Otros ajustes mínimos de coherencia

| Dónde | Cambio |
|---|---|
| Inventario (`InventoryController::ajaxVerify`, vista) | Se puede constatar **Nuevo**. Si la condición constatada deja de ser PARA BAJA, se borra el motivo de la condición (ya no aplica). Un «encontrado» sin cambio de condición lo conserva |
| Dashboard de inventario (`InventoryCampaign`, `DashboardController`) | Cuenta la condición Nuevo |
| Colores del dashboard, reportes y listado | Nuevo agregado |
| Detalle del bien | La etiqueta pasa a «Estado de conservación» y muestra el motivo de PARA BAJA («— Motivo: código - nombre») |

`Asset::CONDITIONS` (valores válidos) incluye ahora `Nuevo`, por lo que reportes y filtros lo reconocen.

## 2. Uso del catálogo `discharge_reasons`

- **No se creó otro catálogo.** Las opciones son los Motivos de Baja **activos**, la misma lista que usa el archivamiento.
- El motivo de PARA BAJA se guarda en el campo **nuevo e independiente** `assets.condition_reason_id`, con FK a `discharge_reasons.id` (RESTRICT).
- **No se reutilizó `archive_reason_id`**, que sigue siendo el motivo de un archivamiento real, ni `discharge_reason`, que es el motivo de la baja real.

## 3. Migración 013 (necesaria y aplicada)

**Por qué hizo falta:**
- no existía un campo independiente para el motivo de la condición;
- el ENUM de condición no admitía `Nuevo`.

| Aspecto | Detalle |
|---|---|
| Archivos | `database/migrations/013_estado_conservacion_motivo_baja.sql` y `_rollback.sql` |
| Cambio (**aditivo**) | `assets.asset_status`, `inventory_verifications.asset_status` e `inventory_verification_history.asset_status` admiten además `'Nuevo'`, **al final** del ENUM: los valores existentes no cambian. Además, `assets.condition_reason_id` INT UNSIGNED **NULL**, con índice y FK `fk_assets_condition_reason` → `discharge_reasons` (RESTRICT). **No se rellenó para ningún bien** |
| Guardias | Una segunda ejecución informa «ya aplicada». El rollback aborta si hay algún bien con motivo de condición o algún bien o verificación con «Nuevo». Si no los hay, quita la columna y el valor |
| Prueba en `db_patrimonio_test` | Aplicar → la segunda ejecución se negó → la guarda del rollback abortó con un dato de prueba → rollback (estructura **idéntica** a la inicial; mismo `CHECKSUM TABLE assets`) → aplicar de nuevo |
| Respaldo previo | `C:\respaldos\patrimonio\db_patrimonio_pre_fase15_20261009_094450.sql`: 724 385 bytes, «Dump completed on 2026-10-09 9:44:51», SHA-256 `80b4a9af1a0808daae9ac4bec8ad5fb5aa10bc5ca34d58b08c67994210d03996` (también en el `.sha256`) |
| Aplicación real | 2026-10-09 09:44:51, **antes** de publicar el código. Como el cambio es aditivo, el código anterior siguió funcionando y no hubo un intervalo en que el código nuevo esperara una columna inexistente |
| Registro | `database/migrations/README.md`; `database/schema.sql` regenerado |

## 4. Archivos modificados

| Archivo | Cambio |
|---|---|
| `app/Models/Asset.php` | `CONDITIONS` + Nuevo; `CONDITION_OPTIONS`, `CONDITION_LABELS`, `CONDITION_FOR_DISCHARGE`; `findWithRelations` devuelve el código y el nombre del motivo de la condición |
| `app/Controllers/AssetController.php` | Opciones y etiquetas para la vista; `collectAssetData` (motivo sólo con PARA BAJA); `validateAssetInput` (reglas del §1.4); color de Nuevo en el listado |
| `app/Views/assets/index.php` | Selector «Estado de conservación», selector condicional «Motivo de baja», lógica JavaScript del alta y la edición, detalle |
| `app/Controllers/InventoryController.php`, `app/Views/inventories/index.php` | §1.6 |
| `app/Models/InventoryCampaign.php`, `app/Controllers/DashboardController.php`, `app/Views/dashboard/index.php`, `app/Views/reports/index.php` | Condición Nuevo en conteos y colores |
| `database/migrations/013_*.sql` (nuevos), `database/migrations/README.md`, `database/schema.sql` | §3 |
| `tests/fase15_estado_conservacion_test.php` (nuevo) | §5 |
| `tests/dashboard_test.php`, `db_integrity_test.php`, `fase9_conciliacion_test.php` | Esperan 7 condiciones y el ENUM con Nuevo |
| `tests/fase8_model_test.php`, `fase11_modelo_fisico_test.php` | Al **cambiar** la condición usan una opción permitida (MALO / REGULAR) en lugar de «Chatarra» / «Para Reparación» |
| `tests/fase12_consolidacion_test.php` | Al pasar a PARA BAJA envía un motivo válido |

## 5. Pruebas

**Nueva:** `tests/fase15_estado_conservacion_test.php`, **34 OK y 0 fallas**.
- La lógica de mostrar, ocultar y exigir el motivo se comprueba **ejecutando con Node el JavaScript real de la página** sobre un DOM mínimo, en 7 escenarios de alta y edición.

| # | Requisito | Resultado |
|---|---|---|
| 1 | Las cinco opciones | OK: exactamente NUEVO, BUENO, REGULAR, MALO, PARA BAJA |
| 2 | El motivo aparece con PARA BAJA | OK: nace oculto y deshabilitado; con PARA BAJA se muestra, se habilita y es obligatorio |
| 3 | Motivos desde `discharge_reasons` | OK: los ids coinciden con los activos; los inactivos no se ofrecen; sin XSS |
| 4 | Obligatorio cuando corresponde | OK, en la interfaz y en el servidor (alta y edición); el caso «ya era PARA BAJA sin motivo» no lo exige |
| 5 | Motivo inexistente rechazado | OK: inexistente e inactivo → 422 |
| 6 | Otro estado oculta y no exige | OK; además el servidor descarta el motivo (NULL) |
| 7 | Registro y edición | OK |
| 8 | La edición conserva lo existente | OK: sin enviar el estado o el motivo nada cambia; «Para Reparación» se conserva; «Chatarra» como cambio → 422 |
| 9 | PARA BAJA no da de baja ni archiva | OK: ACTIVO, sin datos ni movimientos de baja o archivo |
| 10 | Baja y archivamiento reales funcionan | OK: archivar, reactivar y dar de baja un bien PARA BAJA; cada motivo en su campo |
| 11 | No se modifican los bienes reales | OK: la prueba usa la copia y la deja idéntica (bienes, motivos, movimientos, auditoría, campaña) |
| — | Inventario | OK: acepta Nuevo y quita el motivo al cambiar de condición |
| — | Dashboard | OK: cuenta Nuevo |
| — | Seguridad | OK: sin CSRF → 403; auditoría registrada |

**Suite completa (2026-10-09 09:53): 906 OK y 6 fallas.**
- Las 6 son **las fallas de cabeceras de seguridad ya documentadas** (`errors_test`, entorno de pruebas).
- **No hay fallas nuevas.**
- Las 27 fallas que aparecieron en la primera ejecución eran pruebas anteriores que **elegían** «Chatarra» o «Para Reparación», pasaban a PARA BAJA sin motivo o esperaban 6 condiciones. Eso ya no corresponde a la regla pedida, y se adaptaron como indica el §4.

**Producción (Apache):** `/login` → 200, `/bienes` → 302.

## 6. Datos iniciales

**No se alteraron.** La instantánea de la base real antes del respaldo y de la migración, y la de después de la suite completa, son **idénticas**:
- las 720 filas de `assets` en todas sus columnas físicas;
- códigos;
- condiciones: Bueno 506 · Regular 99 · Malo 74 · Para Reparación 2 · Para Baja 39;
- estados;
- ubicaciones: RIOJA 615, 98 vacías;
- oficinas y responsables;
- las 15 tablas operativas.

Tras la migración, **ningún** bien tiene `Nuevo` ni un motivo de condición. No hubo actualizaciones masivas ni se reimportó el Excel.

**Auditoría:** el único registro nuevo durante la fase (id 725, 09:43:51) es la generación automática del QR del bien 642 al abrir su detalle un usuario en el navegador. Es el comportamiento de la Fase 8, anterior a la migración y ajeno a esta fase.

## 7. Confirmación

**PARA BAJA es sólo un estado de conservación con su motivo.** No cambia el estado operativo, no ejecuta la baja, no archiva el bien, no registra una baja administrativa y no genera movimientos (§1.5, prueba 9).

## 8. Corrección: formulario de verificación del inventario (`/inventario`)

El requerimiento corresponde al **formulario de verificación del inventario físico**. Se corrigió ese formulario y el guardado de la verificación (`/api/inventario/verificar`).

**Sin cambios:** el formulario general de registro y edición de bienes, el catálogo, la estructura de la base de datos y las demás pantallas.

**No hizo falta otra migración.** La columna `assets.condition_reason_id` de la migración 013 ya permite guardar el motivo.

### 8.1 Selector «Estado de conservación» del inventario

Muestra exactamente estas cinco opciones, en este orden, sin paréntesis ni opciones adicionales:

| Texto | Valor guardado (sin cambios) |
|---|---|
| BUEN ESTADO | `Bueno` |
| PARA REPARACION | `Para Reparación` |
| MAL ESTADO | `Malo` |
| PARA BAJA | `Para Baja` |
| REGULAR | `Regular` |

- Las opciones salen de `Asset::INVENTORY_CONDITION_OPTIONS`.
- **Servidor:** un estado **distinto del actual** del bien debe ser una de esas cinco. «Nuevo», «Chatarra» o cualquier otro → 422. El estado actual del bien se acepta tal cual, de modo que un bien sin cambios se puede verificar.

### 8.2 «Motivo de baja» condicional

**Al elegir PARA BAJA:**
- aparece de inmediato, sin recargar la página;
- se habilita y es **obligatorio** si el bien fue «Hallado en campo».

**Opciones:** los **nombres** de los Motivos de Baja **activos** de `discharge_reasons`, escapados. Se envía el **id**.

**Sin motivos activos:** el formulario muestra «No hay motivos de baja registrados: no se puede guardar el estado PARA BAJA». El selector obligatorio queda vacío y el servidor también lo rechaza.

**Con otro estado:** se oculta y se deshabilita, por lo que no se envía ni se exige.

**«Faltante» con PARA BAJA:** el selector se ve pero **no es obligatorio**. Un bien no hallado no cambia (regla de la Fase 4), así que no se le guarda condición ni motivo. Exigirlo impediría registrar como faltantes los bienes que ya figuran PARA BAJA.

**Al cargar el bien en el formulario,** el motivo se precarga con el que el bien ya tiene.

**Validación de servidor** (`InventoryController::ajaxVerify`): PARA BAJA con «Hallado en campo» exige un motivo existente, activo y no eliminado (`Validator::reference`, consulta preparada).
- Sin motivo, con uno inexistente o con uno inactivo → **422**: no se registra la verificación y el bien no cambia.
- El motivo que el bien ya tiene se acepta aunque hoy esté inactivo.
- Si la petición no envía el motivo, se conserva el que el bien ya tiene, como con los demás datos constatados. Un bien PARA BAJA **sin** motivo previo (dato de origen) constatado en campo debe elegir uno.

### 8.3 Persistencia (flujo real de inventario)

Una verificación «Hallado en campo» guarda:
- en `inventory_verifications.asset_status`, la condición constatada (como antes);
- en `assets.asset_status`, la condición;
- en **`assets.condition_reason_id`**, el **motivo elegido**, sólo con PARA BAJA;
- en la auditoría `VERIFY_ASSET` (`resultado.asset_status` y `resultado.condition_reason_id`), ambos datos.

**Con otro estado** se **limpia** el motivo (NULL), aunque se envíe, para que no quede desactualizado.

**No se tocan:**
- `archive_reason_id` (comprobado también con un bien ARCHIVADO);
- los datos de la baja real (`discharge_*`);
- el estado operativo.

**No se generan movimientos de Baja ni de Archivamiento.** PARA BAJA no da de baja ni archiva. Los procesos reales de baja y archivamiento no cambiaron.

### 8.4 Archivos modificados en la corrección

| Archivo | Cambio |
|---|---|
| `app/Models/Asset.php` | `INVENTORY_CONDITION_OPTIONS` (las cinco opciones del inventario) |
| `app/Controllers/InventoryController.php` | `index`: opciones y motivos activos para la vista. `ajaxVerify`: validación del estado y del motivo; guardado de `condition_reason_id`; motivo en la auditoría |
| `app/Views/inventories/index.php` | Selector de estado con las cinco opciones; selector «Motivo de baja»; función `syncVerifyReason` (al cambiar el estado o «Hallado / Faltante», al cargar un bien y al limpiar el formulario) |
| `tests/fase15_inventario_test.php` (nuevo) | §8.5 |
| `tests/inventory_test.php`, `inventory_campaign_test.php` | Constataban «Chatarra», que ya no es un estado del inventario: usan PARA REPARACION / MAL ESTADO |
| `tests/fase10_ajuste_test.php`, `fase11_modelo_fisico_test.php` | Los bienes de prueba PARA BAJA «encontrados» tienen un motivo válido. `condition_reason_id` se considera columna operativa |
| `tests/fase15_estado_conservacion_test.php` | El inventario ya no acepta NUEVO (→ 422); la constatación usa REGULAR |

### 8.5 Pruebas

**Nueva:** `tests/fase15_inventario_test.php`, **25 OK y 0 fallas**, sobre el flujo real (`GET /inventario` y `POST /api/inventario/verificar`). La lógica del selector se ejecuta con Node sobre el JavaScript **real** de la página.

| # | Requisito | Resultado |
|---|---|---|
| 1 | Exactamente las cinco opciones | OK (texto y valor, en orden) |
| 2 | Sin paréntesis ni opciones adicionales | OK; además NUEVO y Chatarra → 422 en el servidor |
| 3 | PARA BAJA muestra el motivo | OK: nace oculto y deshabilitado; con PARA BAJA se muestra, se habilita y es obligatorio |
| 4 | Motivos desde `discharge_reasons` | OK: ids y nombres = motivos activos; sin inactivos; sin XSS |
| 5 | No se guarda PARA BAJA sin motivo válido | OK (422; no se registra la verificación) |
| 6 | Inexistente o inactivo rechazado | OK (422) |
| 7 | Otro estado oculta el motivo | OK |
| 8 | Se guardan la condición y el motivo | OK (bien, verificación y auditoría); al re-verificar sin enviarlo se conserva |
| 9 | Motivo en `condition_reason_id`, `archive_reason_id` intacto | OK (también con un bien ARCHIVADO) |
| 10 | No es una baja ni un archivamiento | OK: sigue ACTIVO, sin movimientos de Baja ni Archivamiento |
| 11 | Otros estados funcionan | OK: BUEN ESTADO, PARA REPARACION, MAL ESTADO y REGULAR; MAL ESTADO limpia el motivo; «Faltante» con PARA BAJA sin motivo se registra y el bien no cambia |
| 12 | No se alteran bienes reales | OK: la prueba usa la copia y la deja idéntica |

**Suite completa (2026-10-09 10:19): 932 OK y 6 fallas.**
- Las 6 son las **fallas de cabeceras de seguridad ya documentadas** del entorno de pruebas.
- **No hay fallas nuevas.**
- Durante el desarrollo fallaron las pruebas anteriores que constataban «Chatarra» o «Nuevo», o que verificaban un bien PARA BAJA sin motivo. Se adaptaron como indica el §8.4, porque esa regla cambió por este requerimiento.

### 8.6 Datos iniciales

- La instantánea de la base real es **idéntica** antes de la Fase 15 y después de esta corrección: 720 bienes en todas sus columnas físicas, condiciones, ubicaciones (RIOJA, vacías), oficinas, responsables y las 15 tablas operativas.
- Ningún bien tiene motivo de condición ni «Nuevo».
- No hay verificaciones de inventario nuevas en la base real.
- La auditoría sigue en 725 registros.
- No hubo actualizaciones masivas ni se reimportó el Excel.

### 8.7 Pendiente para decisión

El formulario **general** de registro y edición de bienes, que no se tocó en esta corrección, ofrece NUEVO, BUENO, REGULAR, MALO y PARA BAJA. El del **inventario** ofrece BUEN ESTADO, PARA REPARACION, MAL ESTADO, PARA BAJA y REGULAR.

- Las dos listas difieren.
- Un bien registrado como «Nuevo» desde el formulario general aparece en el inventario sin opción seleccionada. Se puede verificar sin cambiar su estado: el servidor conserva «Nuevo».
- Si se desea **una sola lista**, hay que decidir cuál.

**Resuelto en la sección 9:** el usuario eligió la lista del inventario para todos los formularios.

## 9. Unificación final de los estados de conservación

### 9.1 Una sola definición para los tres formularios

**Definición única:** `Asset::CONDITION_OPTIONS` (valor guardado → texto visible), en este orden:

| # | Texto visible | Valor guardado (sin cambios) |
|---|---|---|
| 1 | BUEN ESTADO | `Bueno` |
| 2 | PARA REPARACION | `Para Reparación` |
| 3 | MAL ESTADO | `Malo` |
| 4 | PARA BAJA | `Para Baja` |
| 5 | REGULAR | `Regular` |

**Uso:**
- **Registro y edición de bienes** (`/bienes`, un mismo formulario): `AssetController` → `$conditionOptions`.
- **Inventario físico** (`/inventario`): `InventoryController` → `$inventoryConditions`, que es **la misma** constante. Se eliminó `INVENTORY_CONDITION_OPTIONS`.
- **Validación de servidor de ambos flujos:** un estado **nuevo o distinto del actual** debe ser una de estas cinco claves. «Nuevo», «Chatarra» o cualquier otro → 422.
- **Etiquetas:** `Asset::CONDITION_LABELS` = las cinco opciones + los textos de los valores históricos (`Nuevo` → NUEVO, `Chatarra` → CHATARRA). Las usa el detalle del bien.

**Sin cambios en:**
- los selectores: **ni NUEVO, BUENO o MALO, ni paréntesis o aclaraciones** en las opciones;
- la base de datos: sin catálogo ni tabla nuevos y **sin migración**. El ENUM ya contiene los cinco valores; `Nuevo` y `Chatarra` siguen siendo válidos sólo como valores existentes;
- reportes, dashboard y consultas: siguen trabajando con los valores guardados, que no cambiaron.

### 9.2 Datos existentes

**En la base real**, los 720 bienes tienen uno de los cinco valores: Bueno 506 · Regular 99 · Malo 74 · Para Reparación 2 · Para Baja 39. La edición carga siempre el valor actual seleccionado.

**Un bien con un valor histórico fuera de las cinco** (hoy no hay ninguno en la base real) se trata así:
- en la edición, su valor se muestra sólo para ese bien, con su texto y **sin aclaraciones** (por ejemplo «CHATARRA»);
- se conserva mientras el usuario no lo cambie expresamente;
- en el inventario, el selector queda sin opción elegida y el servidor conserva el valor si no se cambia.

**El motivo de PARA BAJA no cambia** (§8): se elige en `discharge_reasons`, es obligatorio al quedar PARA BAJA y se guarda en `condition_reason_id`, no en `archive_reason_id`. No da de baja, no archiva y no genera movimientos.

### 9.3 Archivos modificados

| Archivo | Cambio |
|---|---|
| `app/Models/Asset.php` | `CONDITION_OPTIONS` pasa a ser la única definición (valor → texto); `CONDITION_LABELS` se deriva de ella; se retira `INVENTORY_CONDITION_OPTIONS` |
| `app/Controllers/AssetController.php` | La validación usa las claves de `CONDITION_OPTIONS` |
| `app/Controllers/InventoryController.php` | El selector y la validación del inventario usan `CONDITION_OPTIONS` |
| `app/Views/assets/index.php` | El selector recorre valor → texto; el valor histórico de un bien se muestra sin «(estado actual)» |
| `tests/fase15_unificacion_test.php` (nuevo) | §9.4 |
| `tests/fase15_estado_conservacion_test.php` | Espera las cinco opciones unificadas: NUEVO → 422, PARA REPARACION permitido; el valor histórico de prueba es «Chatarra» |

### 9.4 Pruebas

**Nueva:** `tests/fase15_unificacion_test.php`, **23 OK y 0 fallas**.

| # | Requisito | Resultado |
|---|---|---|
| 1 | Los tres formularios presentan las mismas cinco opciones | OK: el selector de `/bienes` (registro y edición) y el de `/inventario` son idénticos |
| 2 | Orden y textos exactos | OK |
| 3 | Sin NUEVO ni opciones adicionales | OK: sin NUEVO, BUENO, MALO, CHATARRA ni paréntesis; NUEVO → 422 en el servidor |
| 4 | La edición carga los valores existentes | OK: todos los valores guardados tienen su opción. En la base real los 5 valores presentes son las cinco opciones (comprobado con una consulta de sólo lectura) |
| 5 | Se guardan los valores internos correctos | OK: registro con las cinco opciones y edición entre ellas |
| 6 | El motivo de PARA BAJA del inventario sigue funcionando | OK: sin motivo → 422; con motivo → `condition_reason_id`, sigue ACTIVO, `archive_reason_id` intacto; el selector sigue presente |
| 7 | Datos físicos sin alterar | OK: la copia de pruebas queda idéntica; la base real también (§9.5) |
| 8 | Reportes y dashboard | OK: los conteos por estado del dashboard y del reporte coinciden con la base |

También pasan `fase15_inventario_test` (25 OK) y `fase15_estado_conservacion_test` (35 OK).

**Suite completa (2026-10-09 10:26): 955 OK y 6 fallas.** Las 6 son las **fallas de cabeceras de seguridad ya conocidas** del entorno de pruebas. **No hay fallas nuevas.**

**Producción (Apache):** `/login` → 200; `/bienes` y `/inventario` → 302 (inicio de sesión).

### 9.5 Datos iniciales

**No se alteraron.** La instantánea de la base real (720 bienes en todas sus columnas físicas, condiciones, ubicaciones RIOJA y vacías, oficinas, responsables, categorías y las 15 tablas operativas) es **idéntica** a la del inicio de la Fase 15.

- Auditoría: sigue en 725 registros.
- Sin actualizaciones masivas ni reimportación del Excel.
- Sin migraciones nuevas.
