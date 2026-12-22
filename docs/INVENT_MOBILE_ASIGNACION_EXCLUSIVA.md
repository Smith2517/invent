# Invent EPS — Campañas y asignación exclusiva de bienes

Fecha: 2026-10-12 · Rama `fix/diagnostico-2026-10` · **Sin commit, push ni despliegue. Sin migraciones aplicadas.**

> **Secciones:**
> - **§1 a §7:** regla de asignación exclusiva.
> - **§8:** módulo web de campañas y responsables (listado, detalle, responsables, indicadores, verificación en navegador real).

## 1. Situación encontrada

Las asignaciones vivían en las tablas de las migraciones **014 y 015**:
- `inventory_campaign_assignments`;
- `inventory_campaign_assignment_assets`.

Esas migraciones están **preparadas pero NO aplicadas** en `db_patrimonio`. En producción la pantalla dice «no habilitado»; sólo existen en las bases de prueba.

**Modelo anterior:** cada asignación tenía un alcance dinámico (CAMPANA, OFICINA o UBICACION) o una LISTA de bienes.

**Lo que fallaba en la regla de exclusividad:**
- Dos trabajadores podían cubrir el mismo bien: la misma oficina asignada a varios, o una oficina y una lista que la incluyera.
- Nada lo impedía: ni el servidor ni la base.
- Un alcance dinámico tampoco garantiza exclusividad en el tiempo: si un bien cambia de oficina, cambia de responsable.

**Lo que ya se cumplía:**
- **Regla 7:** la sincronización valida cada operación contra las asignaciones **vigentes** en el servidor (`SyncService`: `ASSET_OUT_OF_SCOPE`, `CAMPAIGN_NOT_ASSIGNED`).
- **Regla 8:** todo es por campaña.

## 2. Decisión: sin cambios de estructura

Todas las reglas se implementaron **con el esquema existente** (014 + 015). No hizo falta ninguna migración nueva.

| Necesidad | Cómo se resolvió con las tablas existentes |
|---|---|
| Unidad (campaña, responsable, bienes concretos) | Asignación de tipo **LISTA**: una por responsable y campaña, con sus bienes en `inventory_campaign_assignment_assets`. Las oficinas y ubicaciones sólo **filtran** la búsqueda |
| Exclusividad ante concurrencia | Toda escritura se hace en una transacción cuya **primera** lectura es `SELECT … FROM inventory_campaigns WHERE id = ? FOR UPDATE`. Las escrituras sobre una campaña se ejecutan de a una, y la segunda ve lo confirmado por la primera (InnoDB, REPEATABLE READ: la instantánea se toma después del bloqueo). Probado con procesos simultáneos y con un bloqueo retenido (§5) |
| Retirar o reasignar sin borrar | La asignación afectada queda **REVOCADA**, con motivo, autor y fecha. Si le quedan bienes, se crea otra con los restantes. No se borra ninguna fila |
| Auditoría | `audit_logs` (módulo Inventario): `ASSIGNMENT_ASSIGN`, `ASSIGNMENT_WITHDRAW`, `ASSIGNMENT_REASSIGN` y `ASSIGNMENT_REVOKE`, con los códigos de los bienes, el origen, el destino y el motivo |

> **Actualización 2026-10-13:** la defensa adicional en la base que se proponía aquí **ya está implementada** en la migración 015 revisada (aún no aplicada en `db_patrimonio`). Ver §9.

### Propuesta original (superada por §9): defensa adicional en la base

La garantía actual depende de que **todas** las escrituras pasen por `CampaignAssignmentAdmin`. Si se quisiera que la propia base rechace un duplicado escrito por otra vía (SQL manual), haría falta una columna nueva, por ejemplo:
- `inventory_campaign_assignment_assets.active_campaign_id`: igual a `campaign_id` mientras la asignación está activa, y `NULL` al revocarla;
- con `UNIQUE (active_campaign_id, asset_id)`.

Es un **cambio de estructura**. **No es imprescindible** para las reglas pedidas y requiere su autorización. Si se aprueba, se prepararía como migración 016, con su reversión y su prueba.

## 3. Reglas implementadas (`app/Services/CampaignAssignmentAdmin.php`)

| # | Regla | Implementación |
|---|---|---|
| 1 | Máximo un responsable por bien y campaña, comprobado en el servidor y protegido ante concurrencia | `assign()` y `reassign()` bajo el bloqueo de la campaña. Si **algún** bien ya es de otro, se rechaza **toda** la operación (409, con la lista `conflicts`) y no se guarda nada. Se cuentan también las asignaciones antiguas por OFICINA, UBICACION o CAMPANA |
| 2 | Bienes de varias oficinas por trabajador | La lista admite bienes de cualquier oficina |
| 3 | Oficinas como filtros y selección explícita | `searchAssets()` filtra por oficina («Sin oficina»), ubicación («Sin ubicación»), texto y estado (sin asignar, todos, asignados), y muestra el responsable actual de cada bien. La selección se acumula entre búsquedas |
| 4 | Bienes sin oficina o sin ubicación | Filtros «Sin oficina» y «Sin ubicación», y selección individual |
| 5 | Revisión antes de guardar, sin reasignar en silencio | `preview()` clasifica cada bien: **NUEVO**, **YA_ES_SUYO** o **DE_OTRO** (con el nombre). En la pantalla, «Confirmar» queda deshabilitado mientras haya bienes DE_OTRO; se pueden quitar con un botón. El servidor vuelve a comprobarlo al guardar |
| 6 | Consultar, retirar y reasignar de forma controlada y auditada | `userAssets()`; `withdraw()` y `reassign()` con motivo obligatorio. `revoke()` revoca una asignación completa |
| 7 | Respetar las operaciones offline | No se borra nada en el servidor ni en el teléfono. Lo pendiente en el teléfono se valida al sincronizar contra la asignación **vigente**: si el bien fue retirado, el servidor la rechaza con `ASSET_OUT_OF_SCOPE`, queda guardada como RECHAZADA y auditada, y no se pierde |
| 8 | Mismo bien en otras campañas | La exclusividad es por `campaign_id` |
| 9 | Panel con datos reales | `summary()`: total del universo de la campaña (misma regla que la web y la app), asignados (bienes distintos), pendientes, bienes con más de un responsable (debe ser 0) y desglose por responsable (bienes y cuántos ya están verificados) |
| 10 | Descarga móvil sólo de lo autorizado | Sin cambios en la API: la descarga es la unión de las asignaciones activas del usuario. Probado con dos trabajadores (§5) |

**Otras reglas que se mantienen:**
- sólo campañas ABIERTAS;
- asignables: usuarios activos con `INVENTORY_EDIT`;
- consultar requiere `INVENTORY_VIEW`; asignar, retirar, reasignar y revocar requieren `INVENTORY_CREATE`;
- la asignación sólo restringe la app; el acceso web no cambia.

**Asignaciones antiguas por OFICINA, UBICACION o CAMPANA:**
- ya **no se crean**;
- las existentes (sólo en bases de prueba) se respetan: cuentan para la exclusividad y el panel;
- si se solapan, el panel las muestra como «con más de un responsable»;
- al retirar uno de sus bienes, se convierten en LISTA con los restantes.

## 4. Interfaz web (Inventario › Asignaciones)

- **Panel:**
  - bienes de la campaña, asignados, pendientes y con más de un responsable;
  - tabla de responsables con bienes, verificados y «Ver».
- **Asignar bienes:**
  - responsable y nota;
  - filtros: oficina, ubicación, código o denominación, «Mostrar»;
  - tabla con casillas y responsable actual; «Marcar o desmarcar los visibles»;
  - contador de seleccionados;
  - **Revisar y asignar**: ventana con la situación de cada bien y el botón «Quitar los de otro responsable».
- **Bienes de un responsable:** lista con casillas, **Retirar** (motivo) y **Reasignar** (nuevo responsable y motivo).
- **Historial:**
  - todas las asignaciones, activas y revocadas, con autor, modificación, revocación y motivo;
  - revocar una asignación completa.

**Endpoints:**
- consulta (`INVENTORY_VIEW`): `GET /api/inventario/asignaciones/resumen`, `/bienes`, `/responsable`, `/detalle/{id}`;
- escritura (`INVENTORY_CREATE`): `POST /revisar`, `/asignar`, `/retirar`, `/reasignar`, `/revocar/{id}`.

Se retiraron los endpoints del modelo anterior: `crear`, `actualizar`, `reemplazar` y `sin-ubicacion`.

## 5. Pruebas

**Base aislada nueva `db_patrimonio_asignacion_test`.** Es una copia de `db_patrimonio_test` con las migraciones 014 y 015, y se reconstruye en cada prueba.
- **Cómo se elige:** la variable `INVENT_MOBILE_TEST_DB` (`tests/mobile/mobile_db.php`), que sólo acepta nombres `db_patrimonio_<algo>_test`.
- **Por qué:** así no se reconstruye la base del entorno del teléfono (`db_patrimonio_mobile_test`).

| Prueba | Resultado |
|---|---|
| `tests/mobile/mobile_fase3_test.php` (reescrita la sección de asignaciones; adaptadas la descarga, la revocación y el retiro) | **Todas OK** |
| `tests/mobile/mobile_api_test.php` | **58 OK** |
| `tests/mobile/e2e_movil.php` (app Flutter real contra `php -S`: asignación desde la web → descarga → verificación offline → sincronización → conflicto → revocación) | **OK** |
| Suite web (`tests/*_test.php` + `smoke.php`) | **955 OK + las 6 fallas de entorno de siempre** (`errors_test`) |
| `flutter analyze` / `flutter test` | Sin problemas / **130 OK** (la app no cambió) |

**Lo verificado en las pruebas nuevas** (`mobile_fase3_test.php`, sección 1):
- **Pantalla:** panel y selección para el administrador; sólo el panel para quien tiene `INVENTORY_VIEW`; sin las migraciones, «no habilitado» y 503.
- **Filtros:** oficina, «Sin oficina» y «Sin ubicación», y código.
- **Permisos y validaciones:**
  - un inventariador sin `INVENTORY_CREATE` recibe 403;
  - un responsable sin `INVENTORY_EDIT`, una selección vacía, un bien inexistente, un bien dado de baja o una campaña cerrada dan 422.
- **Revisión previa:** todo NUEVO y no se guarda nada.
- **Asignación de A:** bienes de dos oficinas y uno sin oficina, en una sola LISTA, con auditoría con los códigos. Repetir la asignación da 422 y no duplica.
- **Exclusividad:**
  - la revisión para B detecta el bien de A (DE_OTRO, con su nombre);
  - asignárselo a B da **409 con el detalle**, y no se guarda nada, ni siquiera los bienes libres;
  - asignarle sólo bienes libres da 200.
- **Concurrencia 1:** dos procesos **simultáneos** piden el mismo bien libre para A y para B. Resultado: **una 200 y otra 409**, con un solo responsable.
- **Concurrencia 2:** otra conexión retiene el bloqueo de la campaña.
  - InnoDB informa que la solicitud **está esperando** (`INNODB_LOCK_WAITS`);
  - la otra conexión asigna el bien y confirma;
  - la solicitud continúa y responde **409**, sin duplicado.
- **Panel:** total = universo real (713), asignados = bienes distintos reales, pendientes = diferencia, 0 conflictos y desglose que suma lo asignado.
- **Retiro:** sin motivo da 422; retirar a A un bien de B da 409.
- **Reasignación de A a B:** la asignación anterior queda REVOCADA con motivo y otra conserva los bienes restantes; no se borra ninguna fila; queda auditado (`ASSIGNMENT_REASSIGN`); el panel cambia el desglose y mantiene el total.
- **Asignación antigua por OFICINA que se solapa:** el panel la cuenta como conflicto y bloquea asignar esos bienes; revocarla con motivo elimina el solape.
- **Descargas móviles:**
  - A descarga **exactamente** sus bienes, incluido el que no tiene oficina y excluido el que se reasignó;
  - B descarga sólo los suyos, ninguno de A;
  - sin asignaciones vigentes, B recibe 403 y su sincronización `CAMPAIGN_NOT_ASSIGNED`.
- **Regla 7:** una operación registrada offline **antes** de retirar el bien se rechaza al sincronizar (`ASSET_OUT_OF_SCOPE`), queda RECHAZADA y auditada, y los demás bienes siguen asignados.

## 6. Archivos

**Modificados:**
- `app/Services/CampaignAssignmentAdmin.php`: reescrito (exclusividad, búsqueda, revisión, panel, retiro, reasignación).
- `app/Services/AssignmentError.php`: detalle opcional (`data`).
- `app/Controllers/CampaignAssignmentController.php`: endpoints nuevos.
- `app/Config/Routes.php`: rutas de asignaciones.
- `app/Views/inventories/assignments.php`: pantalla nueva.
- Pruebas:
  - `tests/smoke_runner.php`: acepta cualquier base `db_patrimonio_<algo>_test`;
  - `tests/mobile/preparar_bd_movil.php`, `mobile_runner.php`, `mobile_api_test.php`, `servidor_e2e.php`: base configurable;
  - `tests/mobile/mobile_fase3_test.php`, `e2e_movil.php`, `entorno_dispositivo.php`: asignación por bienes;
  - `mobile/test_e2e/e2e_api_test.dart`: etiqueta de alcance.

**Nuevos:**
- `tests/mobile/mobile_db.php`;
- este documento.

**Sin cambios:**
- la API móvil (`CampaignAssignmentService`, `SyncService`);
- la app Flutter (`lib/`);
- las migraciones;
- `db_patrimonio`.

## 7. Incidencias y pendientes

- **Entorno del teléfono:**
  - al iniciar esta tarea, el entorno aislado (`entorno_dispositivo.php`, puerto 8099 y túnel ADB) **ya estaba detenido**: se cerró con la sesión anterior;
  - el teléfono **no está conectado** por USB;
  - no se reinició, porque al arrancar reconstruye la base del teléfono;
  - por eso **no se probó en el teléfono**; la descarga móvil se verificó con la API y con la app Flutter real en la prueba de extremo a extremo.
- **Error durante las pruebas:** una vez se ejecutó `mobile_api_test.php` **sin** la variable de la base aislada nueva, así que corrió contra `db_patrimonio_mobile_test`.
  - Esa prueba sólo crea y borra **sus propios** registros temporales (usuarios, rol, campañas, bien, tokens y auditoría), y su limpieza terminó bien.
  - Comprobado: los usuarios `movil_prueba` y `movil_sin_asignar`, sus asignaciones, su dispositivo y sus tokens están intactos.
  - Efecto: sólo avanzaron los contadores de autoincremento.
- **Al volver a usar el teléfono:** el entorno debe arrancarse de nuevo con `entorno_dispositivo.php`, que ya crea las asignaciones con el modelo nuevo. Eso reconstruye su base, y la sesión `movil_prueba` deberá iniciarse otra vez.
- **Base `db_patrimonio_asignacion_test`:** queda creada (es aislada y sirve para repetir las pruebas). Puede eliminarse si no se usa.
- **Producción:** sigue requiriendo autorización para aplicar las migraciones **014 y 015**; sin ellas, el módulo está deshabilitado.

---

## 8. Módulo web de campañas y responsables (2026-10-12)

### 8.1 Qué se reutilizó

| Existente | Uso |
|---|---|
| `InventoryController` (`/api/inventario/campana/crear`, `actualizar/{id}`, `cerrar/{id}`) | Crear, editar y cerrar campañas, sin cambios. Validación en el servidor: año de 4 dígitos (2000–2100), una campaña por año (`UNIQUE(year)`), fechas válidas y fin ≥ inicio, longitudes máximas. Sólo se editan las ABIERTAS. El cierre con bienes sin verificar exige confirmación (409) y registra `closed_by` y `closed_at`. Auditoría `CREATE_CAMPAIGN`, `CLOSE_CAMPAIGN` y la del modelo en la edición |
| Estados `OPEN` y `CLOSED` (ENUM existente) | No se agregaron estados. Una campaña nace abierta y, una vez cerrada, no se reabre ni se modifica (regla vigente) |
| `InventoryCampaign::getCampaignStats()` | Indicadores de verificación: universo, verificados y pendientes |
| `CampaignAssignmentAdmin` (§3) | Asignación exclusiva con bloqueo de la campaña, revisión previa, retiro, reasignación, panel y auditoría |
| API móvil (`MobileCampaignController`, `SyncService`) | **Sin cambios.** La descarga es la unión de las asignaciones activas del usuario y la sincronización valida la autorización vigente |

### 8.2 Qué se implementó

**Listado de campañas** (`/inventario/campanas`, `CampaignController@index` + `GET /api/inventario/campanas`):
- **Datos por AJAX:** DataTable con búsqueda y filtro por estado.
- **Columnas:** año, campaña, periodo, estado, bienes, verificados (%), asignados, sin asignar y responsables.
- **Acciones:** **Nueva campaña** (formulario en modal) y, para campañas abiertas, **Editar** y **Cerrar**. Todo se refresca sin recargar.
- **Sin las migraciones 014 y 015** (la base real hoy): el listado funciona. Las columnas de asignación muestran «—» (la API devuelve `null`), sin inventar cifras.

**Detalle de campaña** (`/inventario/campanas/{id}`, `CampaignController@show`). Es la misma pantalla de asignaciones, ampliada; `/inventario/asignaciones` muestra este mismo detalle, así que no hay dos módulos.
- **Cabecera:** selector de campaña, estado, título, periodo y descripción; **Editar** y **Cerrar** con los endpoints existentes.
- **Indicadores reales:**
  - bienes de la campaña;
  - **verificados** y **pendientes de verificar**, según `inventory_verifications`: lo registrado en la web y lo **sincronizado** desde el teléfono; **descargar no cuenta**;
  - **asignados** y **sin asignar**: bienes distintos, sin duplicar aunque haya alcances antiguos;
  - con más de un responsable;
  - avance %, asignados ya verificados y verificados sin responsable.
- **Responsables:**
  - tabla con bienes, verificados, pendientes y barra de avance por responsable;
  - **Agregar responsables:** búsqueda por nombre o usuario y selección múltiple de **usuarios existentes**. El servidor exige que el usuario esté activo y tenga `INVENTORY_EDIT`; no se crean cuentas ni se dan permisos;
  - **Ver bienes**, con Retirar o Reasignar;
  - **Quitar responsable**, con motivo: revoca sus asignaciones y sus bienes quedan sin asignar.
- **Asignar bienes:**
  - filtro por **una o varias oficinas** (con «Sin oficina»), ubicación (con «Sin ubicación»), código o denominación, y Mostrar (sin asignar, todos, asignados);
  - tabla con código (texto, conserva los ceros a la izquierda), denominación, oficina, ubicación, **estado de conservación** y responsable actual;
  - selección múltiple, «Marcar los visibles» y «**Seleccionar todo el resultado**»;
  - contador de seleccionados;
  - **Revisar y asignar**: revisión previa; no se puede confirmar si hay bienes de otro responsable.
- **Historial:** todas las asignaciones, activas y revocadas, con autor, modificación, revocación y motivo. Se carga por AJAX.
- **Campaña cerrada:** sólo consulta (sin agregar, asignar, editar ni cerrar).

**Métodos de asignación (§4 del pedido):**

| Método | Implementación |
|---|---|
| **A · Por oficinas** | Una o varias oficinas **filtran** la búsqueda y se marcan los bienes concretos. Seleccionar una oficina no asigna nada por sí sola |
| **B · Individual** | Tabla con búsqueda, filtros y selección múltiple |
| **C · Alcance completo** | «Seleccionar todo el resultado» con el filtro deseado (por ejemplo, todas las oficinas y «Sin asignar»): se guarda como **lista explícita** después de la revisión. **No** se usa el alcance dinámico CAMPANA, porque cubriría solo los bienes que se agreguen después y podría duplicar responsables. Las asignaciones dinámicas antiguas se respetan y no se convierten de forma automática; sólo pasan a lista cuando se les retira un bien de forma expresa (§3) |
| **D · Sin oficina o ubicación** | Filtros «Sin oficina» y «Sin ubicación». No se modifican sus datos |

**Endpoints nuevos:**
- consulta (`INVENTORY_VIEW`): `GET /api/inventario/campanas`, `GET /api/inventario/campanas/{id}/resumen`, `GET /api/inventario/asignaciones/historial`;
- escritura (`INVENTORY_CREATE`): `POST /api/inventario/asignaciones/responsables`, `POST /api/inventario/asignaciones/quitar-responsable`.

En la búsqueda se agregó el parámetro `offices[]` (varias oficinas), y en cada resultado la `condition` y `all_ids`.

**Auditoría nueva:** `ASSIGNMENT_ADD_RESPONSIBLE` y `ASSIGNMENT_REMOVE_RESPONSIBLE`, además de las de §2.

**Menú:** «Campañas y asignaciones» (`/inventario/campanas`), visible con `INVENTORY_VIEW` aunque falten las migraciones, porque las campañas existen igual.

### 8.3 Integración con la app (verificada)

- **Campaña creada en la web:** la app la ve sólo cuando el usuario tiene una asignación activa en ella.
- **Responsable agregado sin bienes:** ve la campaña y su descarga trae **0 bienes**.
- **Al quitarlo:** recibe 403 (prueba de la fase 3).
- **Descarga de cada trabajador:** exactamente sus bienes; ninguno de otro.
- **Retiro o revocación:** la operación offline pendiente se rechaza al sincronizar (`ASSET_OUT_OF_SCOPE` o `CAMPAIGN_NOT_ASSIGNED`). Queda guardada como RECHAZADA y auditada, y no se pierde.
- **Idempotencia y conflictos:** sin cambios (pruebas de la fase 3 y de extremo a extremo).
- **Panel:** refleja las verificaciones **sincronizadas** reales, por campaña y por responsable (prueba «Indicadores tras sincronizar»).

### 8.4 Pruebas ejecutadas (2026-10-12)

| Prueba | Resultado |
|---|---|
| `tests/mobile/mobile_fase3_test.php` (`INVENT_MOBILE_TEST_DB=db_patrimonio_asignacion_test`) | **108 OK, 0 fallas** |
| `tests/mobile/mobile_api_test.php` (misma base aislada) | **58 OK** |
| `tests/mobile/e2e_movil.php` (app Flutter real + `php -S`) | **OK** |
| Suite web (`tests/*_test.php` + `smoke.php`) | **955 OK + las 6 fallas de entorno de siempre** (`errors_test`) |
| `flutter analyze` / `flutter test` | Sin problemas / **130 OK** (la app no cambió) |
| Sintaxis del JavaScript de las páginas (`node --check` sobre el HTML renderizado) | OK (listado, detalle y detalle sin módulo) |
| **Recorrido en navegador real** (Chrome sin interfaz controlado por DevTools, contra un `php -S` temporal sobre la base aislada, con clics en la interfaz) | **12/12 OK, sin excepciones de JavaScript** |

**Cubierto en la prueba de la fase 3:**
- **Campañas:**
  - listado y API, también sin el módulo;
  - crear: 403 sin permiso; 422 con fechas incoherentes, año inválido o año repetido; OK y auditado;
  - editar: 422 con fechas incoherentes; OK;
  - detalle;
  - cerrar: 409 que pide confirmación; luego cerrada;
  - campaña cerrada: no se edita ni admite responsables, y su detalle es de sólo consulta.
- **Responsables:**
  - agregar varios: 403 sin permiso; 422 para un usuario sin `INVENTORY_EDIT`; los que ya lo eran no cambian;
  - la app ve la campaña con 0 bienes;
  - quitar: 422 sin motivo; revoca, audita y la app recibe 403.
- **Asignación:**
  - varias oficinas a la vez = unión; `all_ids`; estado de conservación;
  - bienes de distintas oficinas al mismo trabajador y bienes distintos a varios trabajadores;
  - duplicado: 409, sin guardar nada; dos solicitudes simultáneas: una 200 y otra 409; bloqueo retenido: la solicitud espera y luego da 409;
  - bienes sin oficina ni ubicación;
  - modificar, reasignar y revocar; campaña cerrada; permisos;
  - descarga por trabajador; operación offline pendiente después de un retiro;
  - indicadores frente a los datos reales, también después de sincronizar;
  - historial por AJAX.

**Recorrido en el navegador:**
1. Listado con indicadores.
2. Crear una campaña con el formulario (aparece sin recargar); rechazo del servidor a fechas incoherentes.
3. Indicadores del detalle.
4. Agregar 2 responsables con la búsqueda.
5. Filtrar dos oficinas (10 + 6), «seleccionar todo el resultado» y revisión con 16 NUEVOS; se asignan a Ana.
6. Duplicado: un bien de Ana aparece como «De otro responsable» para Beto, y Confirmar queda deshabilitado; «Quitar los de otro» funciona.
7. Bien sin oficina ni ubicación asignado a Beto.
8. Reasignación de Ana a Beto: el historial muestra la revocada con su motivo, sin recargar.
9. Editar desde el detalle.

En cada paso se comprobó que no quedara ningún modal abierto.

**Corregido durante la prueba en navegador:** un modal quedaba abierto si la respuesta llegaba durante su animación de apertura (Bootstrap ignora `hide()` en ese momento). Ahora se cierra al terminar de abrirse.

**Capturas:** `docs/evidencias/campanas_web/01…05_*.png`, de la base aislada con usuarios de prueba.

### 8.5 Limitaciones

- **Avance individual:** «verificados» de un responsable = sus bienes con verificación en la campaña, **la haya registrado quien la haya registrado** (el modelo guarda `verified_by`, pero el panel mide avance de bienes, no autoría).
- **Una campaña por año:** sigue vigente (`UNIQUE(year)` en la base).
- **Exclusividad sólo en la aplicación:** se garantiza en el servidor de la aplicación (bloqueo de la campaña). La restricción equivalente en la base es la **propuesta opcional** de §2, no preparada como archivo y sujeta a autorización.
- **En producción:** el listado y el detalle funcionan ya con `db_patrimonio` (sólo lectura y los endpoints existentes de campañas). La asignación requiere aplicar las migraciones **014 y 015**, pendientes de autorización.
- **Teléfono:** el entorno del teléfono sigue detenido y el teléfono desconectado (§7). No se probó en el teléfono; la integración se verificó con la API y con la app Flutter real en la prueba de extremo a extremo.
- **Base de prueba:** `db_patrimonio_asignacion_test` quedó reconstruida por la última prueba (sin datos de prueba del panel).

### 8.6 Archivos de esta etapa

**Nuevos:**
- `app/Controllers/CampaignController.php`;
- `app/Views/inventories/campaigns.php`;
- `docs/evidencias/campanas_web/*.png`.

**Modificados:**
- `app/Services/CampaignAssignmentAdmin.php`: indicadores de verificación, responsables con 0 bienes, varias oficinas, estado del bien, `all_ids`, agregar y quitar responsables.
- `app/Controllers/CampaignAssignmentController.php`: el índice delega en el detalle; historial; responsables; `offices[]`.
- `app/Views/inventories/assignments.php`: detalle de campaña.
- `app/Config/Routes.php`.
- `app/Views/components/sidebar.php`.
- `tests/mobile/mobile_fase3_test.php`.
- Este documento.

---

## 9. Corrección de la 015 y exclusividad en la base (2026-10-13)

La 015 **nunca se aplicó en `db_patrimonio`**, por eso se pudo corregir el mismo archivo. La regla del README sólo prohíbe editar migraciones ya aplicadas. La 014 no cambió.

### 9.1 Cambio exacto de la 015

| Antes | Ahora |
|---|---|
| `mobile_sync_operations.verification_id` con `fk_mobile_sync_verification` → `inventory_verifications(id)` **ON DELETE RESTRICT** | **Sin clave foránea.** Índice `idx_mobile_sync_verification (verification_id)`. El CHECK `chk_mobile_sync_aceptada` se mantiene |
| `inventory_campaign_assignment_assets` sin campaña propia | + `active_campaign_id INT(11) NULL`; + `UNIQUE uq_assign_asset_active (active_campaign_id, asset_id)`; + FK compuesta `fk_assign_asset_campaign (assignment_id, active_campaign_id)` → `inventory_campaign_assignments (id, campaign_id)` |
| — | `inventory_campaign_assignments`: + `UNIQUE uq_assign_id_campaign (id, campaign_id)`, destino de la FK compuesta |
| — | 5 disparadores (§9.2) |
| Comprobación previa: sólo «ya aplicada» | También detecta una aplicación **PARCIAL** (sale «aplicada EN PARTE…») y pide ejecutar el rollback. Comprueba antes que no haya bienes en dos listas activas de una misma campaña |
| Rollback: fallaba en estados parciales | **Tolera estados parciales** (`IF EXISTS` en cada paso) y conserva las salvaguardas: se niega si hay operaciones, evidencias o asignaciones modificadas o revocadas con motivo |

**Por qué no hubo que cambiar la anulación:**
- `InventoryVerification::annul` sigue igual: archiva la verificación en `inventory_verification_history` con el **mismo `verification_id`**, el motivo y el autor, y la borra.
- La operación móvil (`mobile_sync_operations`) se conserva con su `verification_id`, que se rastrea en el historial.

**Único cambio de código relacionado** (`SyncService::photo`): una evidencia para una operación cuya verificación fue anulada respondía «Un bien no hallado no lleva evidencia» (422), que era falso. Ahora responde **409 `VERIFICATION_ANNULLED`**. Para la app sigue siendo un rechazo 4xx definitivo, igual que antes.

### 9.2 Diseño final de la restricción única

- **Qué protege:** un bien tiene **como máximo una fila activa por campaña** (`UNIQUE(active_campaign_id, asset_id)`).
- **Cuándo una fila deja de contar:** al revocar la asignación su `active_campaign_id` pasa a `NULL`, y en MariaDB las filas con `NULL` no participan en un índice único. Así el bien puede volver a asignarse, y el historial se conserva.
- **El valor lo calcula la base**, no la aplicación:
  - `trg_assign_assets_bi` y `trg_assign_assets_bu` fijan `active_campaign_id` desde la asignación padre: su campaña si está ACTIVA, `NULL` si está revocada. Se ignora cualquier valor enviado.
  - `trg_assign_au`: al cambiar el estado de una asignación, actualiza sus bienes. Reactivar una asignación que chocaría falla **entera**, sin cambios.
- **La campaña del bien no puede diferir de la de su asignación:** lo impide la FK compuesta a `(id, campaign_id)`. Tampoco se puede cambiar la campaña de una asignación con bienes activos.
- **Asignaciones dinámicas:** OFICINA, UBICACION y CAMPANA no se pueden proteger con un índice, porque no tienen filas por bien. Por eso `trg_assign_bi` y `trg_assign_bu` **impiden crearlas o pasar a ellas**, salvo con `SET @asignaciones_mantenimiento = 'AUTORIZADO'` (mismo patrón que `@movimientos_mantenimiento`). La aplicación ya no las crea.
- **Alcance de la garantía:**
  - En `db_patrimonio` las tablas estarán **vacías** al aplicarse, así que todo lo que se cree después será por lista y quedará **protegido por la base**, aunque se escriba con SQL fuera de la aplicación.
  - Las asignaciones dinámicas antiguas sólo existen en bases de prueba; su exclusividad sigue a cargo del servicio, que las incluye en la cobertura.
- **El servicio no cambia de papel:** sigue bloqueando la campaña (`FOR UPDATE`) y validando antes de escribir, con mensajes claros.
  - `insertList` ya **no usa `INSERT IGNORE`**, que habría descartado en silencio una colisión. Un rechazo de la base (1062) se convierte en un **409** comprensible y la transacción se deshace completa.
  - **Orden de las operaciones:** primero se revoca y después se reinserta. Así la fila revocada deja de contar antes de volver a listar el bien.

### 9.3 Solapamiento entre una asignación antigua por oficina y una lista del mismo responsable

`doWithdraw` ahora:
1. toma **todas** las asignaciones del responsable que cubren algún bien retirado;
2. reúne lo que le queda en **una sola** lista nueva;
3. **excluye** los bienes que el responsable sigue teniendo en otra asignación suya no afectada (por ejemplo, la oficina antigua);
4. revoca primero y lista después.

Así no hay filas duplicadas para el mismo responsable ni colisiones de unicidad, y revocar la oficina antigua sigue siendo posible.

### 9.4 Pruebas ejecutadas (bases aisladas; resultados reales)

| Prueba | Resultado |
|---|---|
| `tests/mobile/migracion_015_test.php` (nueva; base `db_patrimonio_migracion_test`) | **18 OK** |
| `tests/mobile/mobile_fase3_test.php` (`db_patrimonio_asignacion_test`) | **126 OK, 0 fallas** |
| `tests/mobile/preparar_bd_movil.php` | 014 y 015: aplicar, segunda ejecución negada, rollback y volver a aplicar; disparador de alcance dinámico; CHECK de CAMPANA (con mantenimiento) |
| `tests/mobile/mobile_api_test.php` | **58 OK** |
| `tests/mobile/e2e_movil.php` (app Flutter real) | **OK** |
| Recorrido en navegador real (panel web, Chrome sin interfaz + DevTools) | **12/12 OK**, sin errores de JavaScript; 0 filas activas duplicadas al final |
| Suite web | **955 OK + las 6 fallas de entorno de siempre** (`errors_test`) |
| `flutter test` | **130 OK** |
| Sonda SQL directa | Duplicado entre asignaciones → 1062; valor manipulado → recalculado; revocar → `NULL` (disparador anidado); reasignar tras revocar → OK; reactivar en conflicto → 1062, sin cambios; otra campaña → OK; cambiar la campaña de una asignación con bienes → 1451; asignación dinámica sin mantenimiento → rechazada |

**Prueba de migraciones** (`migracion_015_test.php`):
- objetos de la 015 completos (11), índice único, FK compuesta y ausencia de la FK de `verification_id`;
- el rollback se niega con operaciones sincronizadas o con asignaciones revocadas con motivo;
- **fallo parcial de la 015**, provocado con un nombre de FK ocupado en la última tabla: queda a medias (10 de 11 objetos). La segunda ejecución se **niega** («aplicada EN PARTE»); el rollback la **limpia** sin tocar la 014; quitada la causa, se aplica completa;
- **fallo parcial de la 014**, en la 4.ª tabla: la segunda ejecución se niega y **su rollback no sirve** (consulta una tabla que no existe). Se recupera a mano (§9.5) y luego se aplican 014 y 015 completas;
- los datos existentes no cambiaron (bienes, usuarios, campañas, verificaciones y auditoría).

**Prueba de la fase 3** (`mobile_fase3_test.php`, nuevas):
- **exclusividad en la base:** aun saltándose la aplicación, un bien de A no entra en la lista de B (UNIQUE); la campaña del bien no puede diferir de la de su asignación;
- **mismo bien en otra campaña:** permitido;
- **varias asignaciones al mismo responsable:** se suman a su lista; repetir la misma solicitud da 422 sin duplicar;
- **dos responsables y dos solicitudes simultáneas por el mismo bien:** las pruebas anteriores siguen pasando;
- **reasignar tras revocar:** OK;
- **fallo a mitad de una reasignación** (simulado con un disparador temporal en el alta del destino): error y **nada cambia**, ni revocaciones, ni filas, ni auditoría;
- **solapamiento de oficina y lista del mismo responsable:** retirar un bien cubierto por ambas deja una lista sin duplicados; retirar el que sólo estaba en la lista no vuelve a listar lo que cubre la oficina; revocar la oficina sigue siendo posible; 0 filas duplicadas al final;
- **anulación web de una verificación sincronizada desde el teléfono:**
  - 200;
  - historial ANULADA con el mismo `verification_id` y el motivo, auditoría `REVERT_VERIFY`, y la operación móvil conservada con su referencia;
  - **repetir la anulación** da 404, sin cambios;
  - **evidencia** de esa operación: 409 `VERIFICATION_ANNULLED`;
  - **reenviar** la operación: `ALREADY_PROCESSED`, sin recrear la verificación;
  - **operación offline pendiente** cuya base era la verificación anulada: `CONFLICT VERIFICATION_CHANGED`, guardada como CONFLICTO, sin aplicarse;
  - **verificación nueva** sobre el bien releído: aceptada, una sola vez.

### 9.5 Respaldo, aplicación, recuperación y verificación de la 014 y la 015 en `db_patrimonio` (sólo con autorización)

Se ejecuta con el cliente `C:\xampp\mysql\bin\mysql.exe`, porque las migraciones usan `DELIMITER`. **Ante cualquier resultado inesperado, detenerse:** no improvisar, y restaurar el respaldo si hace falta.

#### Paso 0 · Decisiones previas

- **Al aplicar ambas migraciones, la API móvil `/api/mobile/*` queda activa:** el inicio de sesión deja de responder 503 y los teléfonos pueden autenticarse. Antes hay que decidir su exposición (HTTPS). Si todavía no se usará, bloquearla en Apache antes de migrar.
- **Cómo saber en qué estado está la API sin credenciales:** ver «Comprobación HTTP de disponibilidad» al final de esta sección. Una petición **sin token** responde 401 `TOKEN_MISSING` en **todos** los estados, así que no sirve para saber si las migraciones están aplicadas.
- **Ventana de poca actividad:** al crear las claves foráneas se bloquean un instante las tablas referenciadas.

#### Paso 1 · Respaldo en `C:\respaldos\patrimonio\` (misma práctica que los respaldos anteriores)

1. **Volcado consistente.** Nombre: `db_patrimonio_pre_movil_AAAAMMDD_HHMMSS.sql`.
   ```
   C:\xampp\mysql\bin\mysqldump.exe -uroot --single-transaction --routines --triggers --events --hex-blob ^
     --default-character-set=utf8mb4 db_patrimonio > C:\respaldos\patrimonio\db_patrimonio_pre_movil_AAAAMMDD_HHMMSS.sql
   ```
2. **Integridad:** la última línea del archivo debe ser `-- Dump completed on …`, y debe contener los 2 disparadores de `movements` (`trg_movements_sin_update`, `trg_movements_sin_delete`).
3. **SHA-256:** guardarlo junto al respaldo en `….sql.sha256`, con el formato de los anteriores (`<hash> *<ruta>`). Por ejemplo, con `certutil -hashfile <archivo> SHA256` o `Get-FileHash -Algorithm SHA256`.
4. **Conteos y `CHECKSUM TABLE` de las 16 tablas**, guardados en `…_conteos.txt` junto al respaldo:
   ```sql
   SELECT DATABASE();   -- debe decir db_patrimonio
   SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = 'db_patrimonio' AND TABLE_TYPE = 'BASE TABLE' ORDER BY 1;
   CHECKSUM TABLE `assets`, `asset_categories`, `asset_photos`, `audit_logs`, `discharge_reasons`, `inventory_campaigns`,
     `inventory_verifications`, `inventory_verification_history`, `locations`, `movements`, `offices`, `permissions`,
     `responsibles`, `roles`, `role_permissions`, `users`;
   -- y SELECT COUNT(*) de cada una de esas 16 tablas
   ```
5. **Restauración de prueba en una base aislada nueva** `db_patrimonio_restauracion_test`. Antes, comprobar que no existe: `SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = 'db_patrimonio_restauracion_test'` debe dar 0.
   - Crearla, importar el respaldo y comparar las 16 tablas: mismos conteos y mismo `CHECKSUM TABLE`, los 2 disparadores y las 38 claves foráneas. Validado el 2026-10-13 con un volcado de ensayo: idéntica.
   - **Eliminarla después:** contiene datos reales.
6. **Si alguna comprobación de este paso falla, no se migra.**

#### Paso 2 · Comprobaciones antes de aplicar

```sql
SELECT DATABASE();   -- en la sesión de mysql que se usará: db_patrimonio
-- Ninguna tabla ni disparador de la 014/015 (debe dar 0 y 0)
SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = 'db_patrimonio' AND TABLE_NAME IN
  ('mobile_devices','mobile_api_tokens','inventory_campaign_assignments','inventory_campaign_assignment_assets','mobile_sync_operations','mobile_sync_photos');
SELECT COUNT(*) FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = 'db_patrimonio' AND TRIGGER_NAME LIKE 'trg\_assign\_%';
```

Por HTTP, `POST /api/mobile/auth/login` con el cuerpo `{}` debe responder **503 `MOBILE_API_UNAVAILABLE`** (no instalada).

#### Paso 3 · Aplicación (primero la 014; la 015 sólo si la 014 terminó sin error)

```
C:\xampp\mysql\bin\mysql.exe -uroot db_patrimonio < database\migrations\014_movil_dispositivos_tokens_asignaciones.sql
C:\xampp\mysql\bin\mysql.exe -uroot db_patrimonio < database\migrations\015_movil_sincronizacion.sql
```

#### Paso 4 · Si falla la 015 a mitad de camino

1. **No volver a ejecutarla.** Se negará con «Migracion 015: aplicada EN PARTE». Mientras tanto la API queda cerrada sin riesgo: responde **503 `MOBILE_API_INCOMPLETE`** y el panel web de asignaciones no se habilita.
2. **Ejecutar `015_movil_sincronizacion_rollback.sql`.** Tolera estados parciales y se niega si hay datos que se perderían.
   - **Elimina:** `mobile_sync_photos`, `mobile_sync_operations`, los disparadores `trg_assign_bu`, `trg_assign_bi`, `trg_assign_au`, `trg_assign_assets_bu` y `trg_assign_assets_bi`, `fk_assign_asset_campaign`, `uq_assign_asset_active`, `active_campaign_id`, `chk_assign_campana_autorizada`, `fk_assign_updated_by`, `uq_assign_id_campaign`, `revoke_reason`, `updated_at` y `updated_by`.
   - **No toca las tablas de la 014.**
3. **Comprobar que no queda ningún objeto de la 015** (consulta del paso 5, punto b): debe dar 0.
4. **Corregir la causa y volver a aplicar la 015.** Probado: `tests/mobile/migracion_015_test.php`.

#### Paso 5 · Si falla la 014 a mitad de camino (recuperación MANUAL)

Su rollback **no sirve** en un estado parcial (probado: consulta una tabla que no existe). La API responde 503 `MOBILE_API_INCOMPLETE` mientras tanto. Antes de borrar nada, hacer **todas** estas comprobaciones en orden. **Si alguna falla, no borrar nada y restaurar el respaldo del paso 1.**

```sql
-- a) Base activa
SELECT DATABASE();   -- debe ser db_patrimonio

-- b) Ningún objeto de la 015: si existiera, mobile_sync_operations.device_id (fk_mobile_sync_device) referenciaría a
--    mobile_devices y los disparadores trg_assign_* estarían sobre tablas de la 014. Debe dar 0; si no, ejecutar antes
--    015_movil_sincronizacion_rollback.sql y repetir esta comprobación.
SELECT (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('mobile_sync_operations','mobile_sync_photos'))
     + (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
          AND ((TABLE_NAME = 'inventory_campaign_assignments' AND COLUMN_NAME IN ('updated_by','updated_at','revoke_reason'))
            OR (TABLE_NAME = 'inventory_campaign_assignment_assets' AND COLUMN_NAME = 'active_campaign_id')))
     + (SELECT COUNT(*) FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = DATABASE() AND TRIGGER_NAME LIKE 'trg\_assign\_%')
     + (SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND INDEX_NAME = 'uq_assign_id_campaign') AS objetos_015;

-- c) Qué tablas de la 014 existen (entre 1 y 3 si quedó a medias) y que CADA una tenga 0 filas.
--    El COUNT se hace sólo sobre las que aparecen en la primera consulta.
SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME IN ('mobile_devices','mobile_api_tokens','inventory_campaign_assignments','inventory_campaign_assignment_assets');
SELECT COUNT(*) FROM `mobile_devices`;                        -- 0 (si existe)
SELECT COUNT(*) FROM `mobile_api_tokens`;                     -- 0 (si existe)
SELECT COUNT(*) FROM `inventory_campaign_assignments`;        -- 0 (si existe)
SELECT COUNT(*) FROM `inventory_campaign_assignment_assets`;  -- 0 (si existe)

-- d) Claves foráneas EXTERNAS que dependan de esas tablas: debe devolver 0 filas. Las únicas referencias permitidas son
--    las internas de la 014: fk_assign_asset_assignment (inventory_campaign_assignment_assets → inventory_campaign_assignments)
--    y fk_mobile_token_device (mobile_api_tokens → mobile_devices)
SELECT TABLE_NAME, CONSTRAINT_NAME, REFERENCED_TABLE_NAME FROM information_schema.REFERENTIAL_CONSTRAINTS
 WHERE CONSTRAINT_SCHEMA = DATABASE()
   AND REFERENCED_TABLE_NAME IN ('mobile_devices','mobile_api_tokens','inventory_campaign_assignments','inventory_campaign_assignment_assets')
   AND TABLE_NAME NOT IN ('mobile_devices','mobile_api_tokens','inventory_campaign_assignments','inventory_campaign_assignment_assets');
```

**e) Sólo si a)–d) dieron lo esperado:** eliminar en este orden, hijas antes que padres:

```sql
DROP TABLE IF EXISTS `inventory_campaign_assignment_assets`;  -- referencia a inventory_campaign_assignments
DROP TABLE IF EXISTS `inventory_campaign_assignments`;
DROP TABLE IF EXISTS `mobile_api_tokens`;                     -- referencia a mobile_devices
DROP TABLE IF EXISTS `mobile_devices`;
```

**f) Comprobar el resultado:**
- la consulta de c) no devuelve ninguna tabla;
- los conteos y el `CHECKSUM TABLE` de las 16 tablas coinciden con el paso 1.

**g)** Corregir la causa y volver al paso 2. Alternativa en cualquier momento: restaurar el respaldo del paso 1.

#### Paso 6 · Verificaciones inmediatamente después de aplicar (antes de habilitar el servicio móvil)

Ensayadas el 2026-10-13 sobre una copia restaurada de los datos reales:

```sql
SELECT DATABASE();   -- db_patrimonio
-- 6 tablas nuevas, vacías
SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN
  ('mobile_devices','mobile_api_tokens','inventory_campaign_assignments','inventory_campaign_assignment_assets','mobile_sync_operations','mobile_sync_photos');   -- 6
SELECT (SELECT COUNT(*) FROM mobile_devices) + (SELECT COUNT(*) FROM mobile_api_tokens) + (SELECT COUNT(*) FROM inventory_campaign_assignments)
     + (SELECT COUNT(*) FROM inventory_campaign_assignment_assets) + (SELECT COUNT(*) FROM mobile_sync_operations) + (SELECT COUNT(*) FROM mobile_sync_photos);   -- 0
-- 5 disparadores trg_assign_* + los 2 de movements
SELECT TRIGGER_NAME FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = DATABASE() ORDER BY 1;
-- 4 columnas nuevas, índice único de exclusividad y FK compuesta; SIN fk_mobile_sync_verification
SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
  AND ((TABLE_NAME = 'inventory_campaign_assignments' AND COLUMN_NAME IN ('updated_by','updated_at','revoke_reason'))
    OR (TABLE_NAME = 'inventory_campaign_assignment_assets' AND COLUMN_NAME = 'active_campaign_id'));   -- 4
SELECT COUNT(DISTINCT INDEX_NAME) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND INDEX_NAME = 'uq_assign_asset_active' AND NON_UNIQUE = 0;   -- 1
SELECT CONSTRAINT_NAME FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE()
  AND CONSTRAINT_NAME IN ('fk_assign_asset_campaign','fk_mobile_sync_verification');   -- sólo fk_assign_asset_campaign
```

**Comprobaciones complementarias:**
- **Tablas existentes intactas:** conteos y `CHECKSUM TABLE` de las 16 tablas iguales al paso 1. En el ensayo, idénticos.
- **Web:** `/inventario/campanas` muestra la asignación habilitada. Con un responsable y un bien **de prueba** autorizados: asignar, revisar el panel y revocar con motivo.
- **API:** `POST /api/mobile/auth/login` con el cuerpo `{}` debe responder **422 `DEVICE_UUID_INVALID`** (antes, 503 `MOBILE_API_UNAVAILABLE`). Si responde **503 `MOBILE_API_INCOMPLETE`**, falta o sobra algún objeto: el log de PHP del servidor dice cuál, y se sigue el paso 4 o el 5. Ver la tabla siguiente. El acceso real de los teléfonos sólo después de la decisión del paso 0.
- **Registro:**
  - regenerar `database/schema.sql`;
  - anotar en `database/migrations/README.md` la fecha, el respaldo (nombre del `.sql` y su `.sha256`) y el resultado;
  - eliminar la base de la restauración de prueba si aún existe.

#### Comprobación HTTP de disponibilidad (sin autenticación)

**La API comprueba que las dos migraciones estén COMPLETAS** (`app/Services/Mobile/MobileSchema.php`):
- las 6 tablas;
- las 4 columnas que agrega la 015;
- los 7 índices únicos;
- las 20 claves foráneas;
- las 5 restricciones CHECK;
- los 5 disparadores `trg_assign_*`;
- y que **no** exista `fk_mobile_sync_verification`, de la versión anterior de la 015.

No repara ni migra nada. La respuesta no nombra objetos internos: el detalle de lo que falta o sobra va sólo al log de PHP del servidor («INVENT Mobile: esquema 014/015 INCOMPLETO…»).

| Petición (sin credenciales) | No instalada (sin 014 ni 015) | Incompleta (sólo la 014, una a medias, falta un índice o disparador, sobra la FK prohibida) | Instalada y lista |
|---|---|---|---|
| `POST /api/mobile/auth/login` con `{}` | **503 `MOBILE_API_UNAVAILABLE`** | **503 `MOBILE_API_INCOMPLETE`** | **422 `DEVICE_UUID_INVALID`** |
| `GET /api/mobile/campaigns` con un token falso de formato válido (`Authorization: Bearer inv_at_` + 40 ceros; uno de menos de 20 caracteres cuenta como «sin token») | 503 `MOBILE_API_UNAVAILABLE` | 503 `MOBILE_API_INCOMPLETE` | 401 `TOKEN_INVALID` |
| `GET /api/mobile/campaigns` **sin** token | 401 `TOKEN_MISSING` | 401 `TOKEN_MISSING` | 401 `TOKEN_MISSING` |
| Panel web de asignaciones | «no habilitado», acciones 503 | «no habilitado», acciones 503 | habilitado |

**Por qué el login con `{}` es determinista:**
- comprueba la disponibilidad antes de leer el cuerpo;
- luego valida el identificador del dispositivo y lo rechaza antes de consultar usuarios o contraseñas;
- **no escribe nada**: ni auditoría, ni último acceso, ni dispositivos, ni tokens.

Probado en los 8 escenarios de `tests/mobile/disponibilidad_test.php`.

**Por qué una petición sin token responde 401 aunque la API no esté instalada:**
- `MobileAuthMiddleware` rechaza la falta de token antes de consultar el esquema;
- así una petición anónima no dispara consultas a `information_schema` ni revela nada del servidor;
- el orden es correcto desde el punto de vista de la seguridad y se conserva;
- para conocer el estado se usa el login con `{}`.

```
curl -s -X POST -H "Content-Type: application/json" -d "{}" http://localhost:8080/invent/api/mobile/auth/login
```


### 9.6 Archivos de esta etapa

- `database/migrations/015_movil_sincronizacion.sql` y `015_movil_sincronizacion_rollback.sql`: corregidas, no aplicadas en la base real.
- `app/Services/CampaignAssignmentAdmin.php`: `insertList` sin `IGNORE` y con 409 claro; `doWithdraw` en orden «revocar → reinsertar», con una sola lista nueva sin solapes.
- `app/Services/Mobile/SyncService.php`: `VERIFICATION_ANNULLED`.
- Pruebas:
  - `tests/mobile/migracion_015_test.php` (nueva);
  - `tests/mobile/mobile_fase3_test.php`, `tests/mobile/preparar_bd_movil.php`, `tests/mobile/mobile_api_test.php` (mantenimiento autorizado para los alcances antiguos que ejercitan).
- `database/migrations/README.md` y este documento.

### 9.7 Confirmaciones

- **`db_patrimonio` sin cambios:**
  - sin tablas móviles, con sólo sus 2 disparadores de `movements`;
  - sin auditoría nueva desde el 12/10;
  - 720 bienes, 2 usuarios, 1 campaña, 0 verificaciones.
- **No se ejecutó ninguna migración en la base real** ni se activó la API móvil en producción: el módulo sigue deshabilitado porque faltan las tablas.
- **La base del teléfono (`db_patrimonio_mobile_test`) no se tocó** y conserva la 015 anterior. Al volver a preparar su entorno tomará la versión nueva.
- **Sin cambios de HTTPS ni credenciales, ni commits, push o despliegues.**
