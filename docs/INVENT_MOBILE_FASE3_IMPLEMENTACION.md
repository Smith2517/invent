# INVENT Mobile — Fase 3: asignaciones, verificación offline y sincronización

**Fecha:** 2026-10-09 · **Rama:** `fix/diagnostico-2026-10` (sin commit) · **Antecedentes:** `INVENT_MOBILE_DISENO_TECNICO.md`, `INVENT_MOBILE_FASE2_IMPLEMENTACION.md`

## 1. Dictamen

**Implementado y probado en entorno aislado.** Cubre la gestión de asignaciones desde la web, la autorización en la API, la verificación sin conexión en Flutter (incluido el escáner QR y las evidencias), la sincronización idempotente y el tratamiento de conflictos.

| Comprobación | Resultado |
|---|---|
| Suite web existente | **955 OK** + las 6 fallas de entorno conocidas de `errors_test` (sin cambios) |
| API móvil de la Fase 2 (`mobile_api_test.php`) | **58 OK** (ver la corrección en §9) |
| Backend de la Fase 3 (`mobile_fase3_test.php`) | **65 OK** |
| Flutter (`flutter analyze` / `flutter test`) | Sin problemas / **72 OK** |
| Extremo a extremo: app Flutter ↔ API PHP real por HTTP (`e2e_movil.php`) | **OK** |
| `flutter build apk --debug` | Compila (SQLCipher y el lector de QR incluidos) |
| Base real `db_patrimonio` | **Sin cambios de estructura ni datos de prueba**; 014 y 015 **NO aplicadas** |

**Pendiente:** probar en un teléfono físico la cámara, el escáner, la cámara de fotos y el cifrado real de SQLCipher (§10).

## 2. Estado de partida verificado (Fase 2)

- Existían la API (`/api/mobile/*`), la 014 preparada y no aplicada, el proyecto `mobile/` y sus pruebas.
- Con la 014 sin aplicar, en Apache la API respondía **503 `MOBILE_API_UNAVAILABLE`**. Sigue igual: ahora se exigen también las tablas de la 015.
  - *Precisión (2026-10-14):* ese 503 lo da el inicio de sesión y toda petición con token; sin token, la respuesta es 401 `TOKEN_MISSING`. Ahora se exige el esquema 014/015 completo (`MobileSchema`): a medias, 503 `MOBILE_API_INCOMPLETE`. Ver `docs/INVENT_MOBILE_ASIGNACION_EXCLUSIVA.md` §9.5.

### Diferencias entre la base real y la de pruebas

| | `db_patrimonio` (real) | `db_patrimonio_mobile_test` (aislada) |
|---|---|---|
| Origen | Producción | Copia de `db_patrimonio_test` (nunca de la real), recreada por `tests/mobile/preparar_bd_movil.php` |
| Migración 014 | **No aplicada** | Aplicada (y probado su rollback) |
| Migración 015 | **No aplicada** | Aplicada (y probado su rollback) |
| `/api/mobile/*` | 503 `MOBILE_API_UNAVAILABLE` en el login y con token (sin token, 401) | Operativa |
| Pantalla web de asignaciones | Muestra «módulo no habilitado»; las acciones responden 503; **el menú no muestra el enlace** | Operativa |
| Datos de prueba | Ninguno | Se recrean y se descartan en cada ejecución |

Las pruebas que escriben datos usan **sólo** la base aislada: abortan si la conexión apunta a otra. Las pruebas de la Fase 3 la **reconstruyen al empezar y al terminar**, porque `movements` es de sólo inserción y no admite limpiarla fila a fila.

## 3. Archivos

### Creados

| Archivo | Función |
|---|---|
| `database/migrations/015_movil_sincronizacion.sql` y `_rollback.sql` | Ajustes de asignaciones y tablas de sincronización (§4) |
| `app/Services/InventoryVerificationService.php` | **Lógica única de verificación** (web y API), extraída de `InventoryController::ajaxVerify` |
| `app/Services/VerificationError.php` | Rechazo con su código HTTP y un código estable; en los 409, la verificación vigente |
| `app/Services/CampaignAssignmentAdmin.php` y `AssignmentError.php` | Gestión de asignaciones |
| `app/Controllers/CampaignAssignmentController.php` | Pantalla y acciones web de asignaciones |
| `app/Views/inventories/assignments.php` | Vista (mismas convenciones: Bootstrap, DataTables, SweetAlert, CSRF) |
| `app/Services/Mobile/SyncService.php` | Sincronización: idempotencia, autorización vigente, conflictos, evidencias |
| `app/Controllers/MobileSyncController.php` | `/api/mobile/sync/*` |
| `tests/mobile/mobile_fase3_test.php` | Pruebas del backend de la Fase 3 |
| `tests/mobile/e2e_movil.php` | Orquestador de la prueba extremo a extremo |
| `tests/mobile/servidor_e2e.php` | Router de `php -S` para esa prueba |
| `mobile/lib/features/assets/` | `asset_repository.dart`, `asset_screen.dart`, `scanner_screen.dart` |
| `mobile/lib/features/verification/` | `verification_repository.dart`, `verify_screen.dart` |
| `mobile/lib/features/sync/` | `sync_engine.dart`, `operations_screen.dart` |
| `mobile/lib/shared/status_labels.dart` | Textos y colores de estado |
| `mobile/test/` | `fase3_test.dart`, `fase3_widget_test.dart` |
| `mobile/test_e2e/e2e_api_test.dart` | Prueba de Flutter de extremo a extremo |

### Modificados

| Archivo | Cambio |
|---|---|
| `app/Controllers/InventoryController.php` | `ajaxVerify` usa `InventoryVerificationService`, con los mismos mensajes, orden y respuesta. Se retiraron `registerFieldMovements` e `isCampaignOpen`, que quedaron sin uso (pasaron al servicio) |
| `app/Core/Model.php` | `Model::$actingUserId` (null por defecto): usuario de la bitácora cuando no hay sesión web. **En la web no cambia nada** |
| `app/Middlewares/MobileAuthMiddleware.php` | Fija `Model::$actingUserId` con el usuario del token |
| `app/Services/Mobile/MobileApi.php` | Exige también las tablas de la 015 |
| `app/Controllers/MobileCampaignController.php` | Endpoint `lookup` |
| `app/Config/Routes.php` | Rutas web de asignaciones (tras las de inventario) y 4 rutas móviles al final |
| `app/Views/components/sidebar.php` | Enlace «Asignaciones (app móvil)», sólo si las migraciones están aplicadas |
| `tests/smoke_runner.php` | `SMOKE_DB_NAME`, limitado a `db_patrimonio_test` o `db_patrimonio_mobile_test`; por defecto, como antes |
| `tests/mobile/mobile_runner.php` | Bloquea las salidas a internet, como el runner web |
| `tests/mobile/preparar_bd_movil.php` | Aplica la 015, prueba su segunda ejecución, su rollback y el CHECK de CAMPANA |
| `tests/mobile/mobile_api_test.php` | Su dato de prueba CAMPANA ahora lleva la nota que exige la 015. **No se cambió ninguna expectativa** |
| `mobile/pubspec.yaml` | `mobile_scanner` 7.4.2, `image_picker` 1.2.4 |
| `mobile/lib/core/storage/local_database.dart` | Esquema local v2 |
| Otros de `mobile/lib/` | `main.dart`, `app_services.dart`, modelos, repositorio y detalle de campañas |
| Pruebas de `mobile/test/` | `helpers.dart` reúne los datos simulados compartidos; el catálogo simulado trae ahora los **5 estados oficiales**, como el servidor real. Por eso una expectativa de conteo pasó de 2 a 5 |

## 4. Migración 015 (preparada; probada sólo en la base aislada)

Es aditiva y requiere la 014. Contenido:

- **`inventory_campaign_assignments`:**
  - nuevas columnas `updated_by` y `updated_at` (quién y cuándo se **modificó**) y `revoke_reason`;
  - CHECK `chk_assign_campana_autorizada`: el alcance CAMPANA exige una nota con la autorización.
- **`mobile_sync_operations`:**
  - una fila por `op_uuid` (UNIQUE), con `payload_hash` y el estado definitivo (`SINCRONIZADA` / `CONFLICTO` / `RECHAZADA`);
  - además: `http_code`, `error_code`, `result_json` (JSON válido), `verification_id` (obligatorio si fue SINCRONIZADA) y la hora del dispositivo, que es sólo informativa.
- **`mobile_sync_photos`:** evidencias por `photo_uuid` (UNIQUE), vinculadas a `asset_photos`.

Los ajustes a la 014 van en una migración nueva, en lugar de editar la 014, para que lo revisado en la Fase 2 quede intacto.

Probado en la base aislada:

- aplicación;
- una segunda ejecución se niega («ya aplicada»);
- el rollback aborta si hay datos y funciona sin ellos;
- reaplicación;
- el CHECK de CAMPANA rechaza una asignación sin nota.

## 5. Asignaciones desde la web

Se accede por **Inventario → Asignaciones (app móvil)** (`/inventario/asignaciones`).

**Permisos** (existentes; no se crearon ni modificaron permisos):

| Acción | Permiso |
|---|---|
| Consultar | `INVENTORY_VIEW` |
| Crear, modificar, reemplazar y revocar | `INVENTORY_CREATE` (el permiso que crea y cierra campañas) |

**Funciones:**

- Elegir la campaña (abiertas y cerradas). Una campaña **cerrada sólo se consulta**.
- Asignar a **uno o varios** usuarios. Sólo aparecen los usuarios activos con `INVENTORY_EDIT`.
- Alcances:
  - **Oficina** y **Ubicación**: sólo registros activos.
  - **Lista de bienes**: códigos existentes del universo de la campaña. Un código inexistente o un bien dado de baja se rechaza nombrándolo; **nunca se crea un bien**. El botón «Agregar los que no tienen oficina o ubicación» incluye esos bienes.
  - **Campaña completa**: sólo con la casilla de autorización expresa marcada **y** una nota que indique quién la autoriza.
- **Modificar** en el mismo registro (queda `updated_by` / `updated_at`): la nota, la oficina o ubicación de destino, o **agregar** bienes a una lista.
- **Reemplazar**: para cambiar el tipo de alcance o quitar bienes de una lista. La asignación anterior queda REVOCADA con el motivo «Reemplazada por #N» y se crea otra, en una sola transacción.
- **Revocar**: con un motivo obligatorio.
- **Nada se borra.** El listado muestra el alcance, la cantidad de bienes que cubre hoy, el estado y quién creó, modificó o revocó, y cuándo.
- Se audita en `audit_logs` (módulo `Inventario`): `ASSIGNMENT_CREATE`, `ASSIGNMENT_UPDATE`, `ASSIGNMENT_REPLACE`, `ASSIGNMENT_REVOKE`.
- No se duplica la misma asignación activa (mismo usuario, tipo y destino).

**Campaña abierta no es lo mismo que campaña asignada:** la app sólo ve las campañas abiertas con una asignación ACTIVA del usuario. **El acceso web no cambia:** la asignación sólo restringe la app.

## 6. Autorización en la API

En **cada** petición, el servidor comprueba:

- token válido;
- dispositivo activo;
- usuario activo;
- permiso vigente;
- asignación activa;
- alcance (unión de las asignaciones vigentes ∩ universo de la campaña);
- campaña abierta;
- existencia del bien;
- validez de los datos.

Un identificador manipulado devuelve `ASSET_OUT_OF_SCOPE`. **Desde el 2026-10-14** un bien inexistente recibe la MISMA respuesta (antes, `ASSET_NOT_FOUND`): el servidor no revela si existe un bien fuera de la asignación (ver `docs/ASIGNACION_DESCARGA_EXCLUSIVA_2026-10-14.md`).

**Política para lo registrado sin conexión antes de una revocación (explícita):** cada operación se valida contra la autorización **vigente al sincronizar**, no contra la que existía al registrarla. Si al sincronizar:

- el usuario perdió `INVENTORY_EDIT`, el resultado es `FORBIDDEN`;
- la asignación fue revocada, `CAMPAIGN_NOT_ASSIGNED`;
- el bien salió del alcance, `ASSET_OUT_OF_SCOPE`;
- la campaña se cerró, `CAMPAIGN_CLOSED`.

En todos esos casos la operación se **rechaza**, se guarda y se audita (`MOBILE_SYNC_REJECTED`). La app la conserva como RECHAZADA, con el motivo visible y nunca como sincronizada.

### Endpoints nuevos

| Método y ruta | Uso |
|---|---|
| GET `/api/mobile/campaigns/{id}/lookup?code=` | Qué es un código que no está en lo descargado: `IN_SCOPE` (con el bien: hay que volver a descargar) u `OUT_OF_SCOPE` (no está en su asignación). Desde el 2026-10-14 un bien de otro responsable, uno dado de baja y un código inexistente reciben la MISMA respuesta `OUT_OF_SCOPE`, sólo con el código enviado (antes se distinguían `DISCHARGED` y `NOT_FOUND`). Acepta la URL antigua `…/bienes/ficha/{id}`. Nunca crea nada |
| POST `/api/mobile/sync/operations` | Lote de hasta 50 operaciones; un resultado por `op_uuid`, en orden |
| GET `/api/mobile/sync/operations/{op_uuid}` | Resultado guardado de una operación **propia** (recuperación tras un corte); una ajena responde 404 |
| POST `/api/mobile/sync/operations/{op_uuid}/photos` | Evidencia `{photo_uuid, content: data URI}`, con hasta 3 por operación |

## 7. Verificación sin conexión (Flutter)

**Flujo:** campaña → lista de bienes (estado local por bien) o **Escanear** → ficha → **Verificar** → se guarda en el teléfono → **Operaciones** → **Sincronizar**.

- **Escáner:**
  - `mobile_scanner` lee QR con el modelo de lectura embebido (`barhopper`), así que funciona sin conexión; también se puede escribir el código;
  - el contenido es el **código patrimonial**, como en la web; también se acepta la URL antigua del QR;
  - si el bien no está en lo descargado: con conexión, el servidor dice si está en el alcance, fuera de él, dado de baja o si no existe; sin conexión, «no está en los datos descargados; confírmelo con conexión», **sin declararlo inexistente**;
  - nunca se crea un bien.
- **Formulario:**
  - Hallado o No hallado.
  - Los **5 estados con su texto oficial** (BUEN ESTADO, PARA REPARACION, MAL ESTADO, PARA BAJA, REGULAR), enviados con su **valor interno** (`Bueno`, `Para Reparación`, `Malo`, `Para Baja`, `Regular`). El estado actual del bien se acepta aunque no sea uno de los cinco, como en la web.
  - **PARA BAJA + Hallado** exige un motivo de `discharge_reasons` activo, guardado en `condition_reason_id`. Esto **no** es el motivo de archivamiento, **no** da de baja ni archiva el bien y **no** genera movimientos.
  - Oficina, ubicación, responsable, categoría y características: sólo se envían si cambian.
  - Observaciones, de hasta 2000 caracteres.
  - **No hallado:** el bien no se modifica y no lleva fotos (regla web vigente).
  - **Hasta 3 fotos** de evidencia: nunca reemplazan la foto principal.
- **Persistencia:**
  - la operación y sus fotos se guardan en **una transacción** de la base cifrada; las fotos son BLOB dentro de SQLCipher, no archivos sueltos;
  - cada operación incluye:
    - `op_uuid` v4;
    - campaña y bien;
    - usuario y dispositivo;
    - fecha y hora local;
    - resultado y cambios autorizados;
    - observaciones;
    - **versión del bien descargado** (`base_asset_updated_at` y `base_asset`, con los valores físicos) y la ficha de concurrencia de su verificación (`base_verification_token`);
    - estado;
  - el **orden** es el `id` local de inserción, no la hora del teléfono; la fecha oficial es `verified_at` del servidor;
  - si la app se cierra, la operación persiste (probado con un reinicio).
- **Reglas locales:**
  - triggers: una pendiente no se borra; su contenido no se modifica; los estados finales no cambian; máximo 3 fotos;
  - un bien con una verificación pendiente no admite otra hasta sincronizar;
  - vencido el plazo offline de 7 días no se verifica;
  - un bien dado de baja o no descargado no se verifica.
- **Cambio de usuario:** se mantiene la regla de la Fase 2. Si quedan operaciones **pendientes** de otro usuario, el login se rechaza (`PENDING_OTHER_USER`) y los datos se conservan. Las pantallas sólo muestran las operaciones del usuario de la sesión.

## 8. Contrato de sincronización y conflictos

**Petición:**

```json
{"operations": [{
  "op_uuid": "…v4…", "type": "VERIFY", "campaign_id": 1, "asset_id": 217,
  "device_created_at": "2026-10-09T18:10:00Z",
  "base_verification_token": "" , "base_asset_version": "2026-09-25T09:22:16-05:00",
  "base_asset": {"asset_status": "Bueno", "condition_reason_id": null, "office_id": 39, "responsible_id": 46,
                 "location_id": 4, "category_id": null, "characteristics": "…"},
  "data": {"found": 1, "asset_status": "Malo", "observations": "Pata rota", "location_id": null}
}]}
```

**Respuesta:** `200 {success: true, data: {results: [...]}}`. Cada resultado:

| `result` | Significado | La app marca |
|---|---|---|
| `ACCEPTED` | Verificación registrada; trae `verification_id` y `server` (bien y verificación vigentes) | SINCRONIZADA y el bien local toma la versión del servidor |
| `ALREADY_PROCESSED` | El `op_uuid` ya se procesó: **no se aplica nada**; trae el resultado `original`. Si el original fue aceptado, trae además `verification_status`: `CURRENT` (su verificación sigue vigente) o `ANNULLED` (la web la anuló después; desde el 2026-10-14) | Según el `original`; con `ANNULLED`, SINCRONIZADA con el motivo `VERIFICATION_ANNULLED`, sin aplicar el `server` del original y quitando la verificación local si es esa misma: el bien deja de figurar como verificado |
| `CONFLICT` (409) | `VERIFICATION_CHANGED` o `ASSET_CHANGED`, con los campos afectados y el estado del servidor | CONFLICTO |
| `REJECTED` | Motivo en `error_code` (403, 404, 409 o 422) | RECHAZADA |
| `ERROR` (500) | Transitorio; no se guarda nada | Sigue PENDIENTE (intentos + 1) |

**Idempotencia:**

- `mobile_sync_operations.op_uuid` es UNIQUE y guarda el resultado definitivo;
- reenviar la misma operación devuelve `ALREADY_PROCESSED` **sin duplicar** la verificación, el historial ni la auditoría;
- el mismo `op_uuid` con otro contenido (hash distinto) devuelve `OP_UUID_REUSED`;
- un `op_uuid` de otro usuario devuelve `OP_UUID_CONFLICT`;
- dos envíos simultáneos de la misma operación: el segundo se resuelve como `ALREADY_PROCESSED`.

**Transacción:** campaña con bloqueo compartido, verificación con historial, auditoría `VERIFY_ASSET`, movimientos y la fila de idempotencia, todo en **la misma transacción**, con la misma lógica que la web. La auditoría `VERIFY_ASSET` queda en el módulo `Inventario`, con `origen: APP_MOVIL`, `op_uuid`, `device_id` y la hora del dispositivo; la bitácora del UPDATE del bien queda a nombre del usuario del token. Después, igual que en la web, se asegura el QR del bien.

La app **no** marca una operación como sincronizada sin una respuesta válida `ACCEPTED`, o `ALREADY_PROCESSED` cuyo original fue aceptado. `GET /sync/operations/{op_uuid}` también informa `verification_status` en las operaciones aceptadas. Una operación SINCRONIZADA cuya verificación ya no es la vigente se muestra como «Anulada en el servidor» (estado derivado: el estado de la `sync_queue` es definitivo y no cambia). Ante un corte de red, un error o una respuesta sin resultado para la operación, ésta sigue pendiente.

**Detección de conflictos:**

1. **Verificación cambiada:** la ficha `id|verified_at` vigente difiere de la descargada; es el mecanismo existente de la web (409). Ocurre si otra persona verificó el bien desde la web u otro dispositivo después de la descarga.
2. **Bien cambiado:** para un bien **hallado**, se comparan los campos que la operación modifica (estado, motivo y los datos físicos enviados) con su valor al descargar (`base_asset`). Si alguno cambió en el servidor hay conflicto, y la respuesta indica cuáles. Un cambio que no toca esos campos (por ejemplo, el QR) no genera conflicto.

**Tratamiento:**

- **No se sobrescribe nada**: el servidor no aplica la operación y la guarda como CONFLICTO, auditada (`MOBILE_SYNC_CONFLICT`);
- la app conserva los datos locales, muestra el motivo y los campos afectados («Cambiaron en el servidor: …»), y su ficha local guarda el estado del servidor;
- **no hay resolución automática.**

**Procedimiento para resolver un conflicto:**

1. Revisar en la web el estado vigente del bien y quién lo verificó.
2. Si hace falta, volver a descargar la campaña: el bien toma la nueva versión.
3. Registrar una **nueva** verificación en la app (con un nuevo `op_uuid`), que se valida contra la versión nueva.

La operación en conflicto queda como constancia y no se reintenta sola.

**Evidencias:**

- se suben **después** de que la verificación fue aceptada, con reintento propio;
- sólo para un bien **hallado**, con hasta 3 y de forma idempotente por `photo_uuid`;
- se validan y re-codifican con `ImageUploadService` (JPG, PNG o WebP, de hasta 5 MB) y se guardan en `asset_photos` (**nunca** como foto principal); se auditan como `MOBILE_EVIDENCE_PHOTO`;
- en el teléfono, tras la subida confirmada, se libera el contenido y queda el registro.

## 9. Pruebas ejecutadas (resultados reales)

| Suite | Base | Resultado |
|---|---|---|
| Web: `tests/*_test.php` + `smoke.php` | `db_patrimonio_test` | 955 OK; 6 fallas de entorno de `errors_test` (el router de `php -S` responde 503 a propósito; sin cambios desde la Fase 16) |
| `tests/mobile/mobile_api_test.php` (Fase 2) | aislada | 58 OK |
| `tests/mobile/mobile_fase3_test.php` | aislada (la reconstruye) | **65 OK** |
| `flutter analyze` / `flutter test` | Host, SQLite por FFI | Sin problemas / **72 OK** |
| `tests/mobile/e2e_movil.php` | aislada, HTTP real por `php -S` | **OK** |

**Corrección:** en el informe de la Fase 2 dije «59 OK» para `mobile_api_test.php`. Son **58**: el script tiene 58 comprobaciones, y la suite de entonces ya mostraba `ok=58`. Se corrigió en el documento de la Fase 2.

**Cobertura de `mobile_fase3_test.php`:**

- **Pantalla web:** con y sin `INVENTORY_CREATE`; sin migraciones muestra el aviso y responde 503; el menú sólo aparece con el módulo habilitado.
- **Crear asignaciones:**
  - para varios usuarios a la vez, con auditoría;
  - rechazos: un inventariador sin permiso, un usuario sin `INVENTORY_EDIT`, una asignación duplicada, CAMPANA sin autorización o sin nota, un código inexistente (no crea bienes), un bien dado de baja, una campaña cerrada;
  - LISTA con un bien sin oficina ni ubicación, y la ayuda que lista esos bienes.
- **Modificar, reemplazar, revocar:** modificar con autor y fecha; el cambio de tipo exige reemplazar; reemplazar revoca la anterior con motivo; revocar sin motivo se rechaza; detalle y listado.
- **Descarga:** oficina ∪ lista.
- **Sincronización:**
  - aceptación con auditoría (usuario, origen, `op_uuid`, dispositivo), bitácora del bien a nombre del usuario e idempotencia guardada;
  - **reenvío sin duplicar** la verificación, el historial ni la auditoría;
  - `op_uuid` reutilizado con otro contenido;
  - consulta del resultado de una operación propia.
- **Conflictos:** por un cambio del bien (no se sobrescribe y queda auditado; reenviarlo devuelve el conflicto original); sin conflicto cuando el cambio del servidor no toca los campos de la operación; por una verificación hecha desde la web después de la descarga, usando el servicio común.
- **PARA BAJA y no hallado:**
  - PARA BAJA sin motivo, con motivo inactivo o con un estado inválido: rechazada;
  - PARA BAJA con motivo activo: no da de baja, no archiva ni genera movimientos;
  - no hallado: no modifica los datos físicos.
- **Lote y alcance:**
  - un lote con resultados independientes;
  - bien fuera del alcance;
  - bien inexistente, sin altas;
  - bien sin oficina aceptado;
  - operación mal formada;
  - campaña cerrada.
- **Usuarios sin asignación:** se les rechaza la operación y la descarga; una operación ajena no se puede consultar.
- **Fotos:**
  - 3 aceptadas y la cuarta rechazada;
  - reenvío idempotente;
  - la foto principal intacta;
  - un bien no hallado, una imagen inválida o una operación en conflicto se rechazan;
  - auditoría.
- **Lookup:** 5 casos.
- **Revocación y permisos:**
  - lo registrado antes de revocar se rechaza;
  - el rechazo queda guardado y auditado;
  - el permiso retirado se rechaza.
- **Formato:**
  - lote vacío o de más de 50: 422;
  - sin token: 401;
  - ningún bien creado.

**Cobertura de `flutter test` (72):**

- **Pruebas anteriores (46):** se mantienen.
- **Esquema local:** migración v1 → v2 con una operación pendiente preservada.
- **Registro local:**
  - campos de la operación y envío de sólo los cambios;
  - ficha de concurrencia;
  - PARA BAJA con motivo activo, y no hallado;
  - estado inválido;
  - fotos: límite, sólo si fue hallado y BLOB;
  - **atomicidad** (si falla una foto, no queda nada);
  - un bien con una pendiente;
  - bien no descargado;
  - plazo vencido;
  - **reinicio con pendientes y fotos**.
- **Sincronización:**
  - aceptada, con la base local actualizada y las fotos subidas;
  - ALREADY_PROCESSED aceptada y en conflicto;
  - conflicto y rechazo, conservando los datos y sin subir fotos;
  - ERROR o sin resultado: sigue pendiente;
  - **pérdida de conexión a mitad del envío**;
  - orden, lotes y filtro por usuario;
  - sesión terminada;
  - fotos rechazadas o sin red.
- **Códigos:** local, URL antigua, sin conexión, los 4 estados del servidor y servidor caído.
- **Pantallas:** los 5 estados; PARA BAJA exige motivo y guarda sin conexión; no hallado oculta el estado y las fotos; la lista de operaciones muestra el motivo y nunca una rechazada como sincronizada.

**Extremo a extremo (`e2e_movil.php`):** la app real, en el PC, contra la API real por HTTP. Recorre:

1. asignación creada desde la web;
2. login;
3. descarga (incluido el bien sin oficina de la lista);
4. dos verificaciones sin conexión (una con foto) y PARA BAJA sin motivo bloqueado;
5. **reinicio** de la app;
6. **servidor inalcanzable**: nada se marca;
7. edición web del bien B;
8. sincronización: A aceptada (verificación de la usuaria, 1 auditoría, 1 evidencia, foto principal intacta) y B en **conflicto** (el servidor no se sobrescribió);
9. **reenvío** de A: `ALREADY_PROCESSED`, sin duplicados;
10. **revocación**: C registrada antes se rechaza y la descarga responde 403;
11. sin altas de bienes.

**Defecto encontrado y corregido por las pruebas:**

- **Formulario de verificación:** en un `ListView` diferido, el campo del motivo de PARA BAJA, fuera de la pantalla, no se validaba en el formulario (el repositorio sí lo rechazaba). Se cambió por `SingleChildScrollView` + `Column`.
- **Bitácora del QR:** la auditoría del QR generado tras sincronizar quedaba sin usuario. Ahora el middleware fija el usuario actuante para toda la petición móvil.

## 10. Limitaciones pendientes

1. **Teléfono físico:** no hay un dispositivo ni un emulador (no hay imágenes de sistema instaladas). Falta comprobar en Android:
   - la cámara y el escáner;
   - la cámara de fotos;
   - permisos;
   - que el archivo `.db` no se lea sin la clave (SQLCipher real);
   - modo avión;
   - reinicio del teléfono.

   En el PC, el esquema y las reglas son los mismos, pero sin cifrado.
2. **Sincronización manual** (botón): no hay envío automático en segundo plano (`workmanager`) ni al recuperar la red.
3. **Una verificación pendiente por bien:** para corregirla hay que sincronizar primero.
4. **El conflicto se resuelve a mano** (§8). No se implementó «descartar» desde la app (la operación queda como constancia).
5. **Cambio de usuario con pendientes:** la recuperación sin el usuario original no tiene procedimiento en la app. Hoy, el usuario original debe sincronizar; revocar el dispositivo borra los datos locales (diseño §10).
6. **Índice de todo el padrón** (`asset_codes_index`): se reemplazó por la consulta en línea `lookup`. Sin conexión no se distingue un código inexistente de uno no descargado, y por eso no se declara inexistente.
7. **QR reescritos en las pruebas:**
   - la suite web y la prueba de la Fase 3 regeneran el QR de bienes de la copia de pruebas en `public/assets/uploads/qrs`;
   - tres archivos de producción existentes (bienes 11, 12 y 722) se reescribieron con **contenido idéntico byte a byte** (el QR sólo depende del código, que es igual);
   - los archivos **nuevos** que crean las pruebas sí se eliminan;
   - el comportamiento ya existía en la suite web de fases anteriores.
8. **Impresión Bluetooth:** no implementada, por indicación.
9. **Para usar en producción** (requiere autorización):
   - aplicar la 014 y la 015 con respaldo previo;
   - HTTPS;
   - compilar la versión firmada.

## 11. Ejecución en el entorno local

```
# Backend (crea/recrea la base aislada db_patrimonio_mobile_test y la descarta al terminar)
C:\xampp\php\php.exe tests\mobile\preparar_bd_movil.php
C:\xampp\php\php.exe tests\mobile\mobile_api_test.php
C:\xampp\php\php.exe tests\mobile\mobile_fase3_test.php

# Extremo a extremo (php -S en 127.0.0.1:8099; FLUTTER_BIN si Flutter no está en C:\flutter)
C:\xampp\php\php.exe tests\mobile\e2e_movil.php

# App
cd mobile
flutter analyze
flutter test
flutter run --dart-define-from-file=env/dev.json
flutter build apk --debug --dart-define-from-file=env/dev.json
```

Para probar en un teléfono contra un servidor de desarrollo hace falta un INVENT con la 014 y la 015 aplicadas. **Nunca** sobre `db_patrimonio` sin autorización. En `env/dev.json` se indica la URL de ese servidor, con `INVENT_ALLOW_HTTP=true` sólo en depuración.

## 12. Validación posterior (2026-10-09): aislamiento de pruebas y teléfono Android real

### 12.1 Dispositivo y conexión

| Dato | Valor |
|---|---|
| Teléfono | Xiaomi **24090RA29G** (`malachite_global`), **Android 16 (API 36)**, arm64-v8a, serie `NBBMMZ6H5XIR998D` |
| ADB / Flutter | ADB: `device` (autorizado). Flutter lo reconoce con `flutter devices --device-timeout 20`: «24090RA29G (mobile) • android-arm64 • Android 16 (API 36)». Con el tiempo de espera por defecto no aparecía |
| Paquete | `com.epsrioja.invent_mobile`, compilación de depuración |
| Red | El PC está en la LAN 192.168.1.61. El teléfono tenía el Wi-Fi **apagado** (sólo datos móviles 4G), así que no podía alcanzar Apache por la LAN. Además, Apache sirve producción, donde la API responde 503 a propósito (014/015 no aplicadas) |
| URL de la API en el teléfono | **`http://127.0.0.1:8099/invent`** mediante **`adb reverse tcp:8099 tcp:8099`** (túnel USB) hacia `php -S 127.0.0.1:8099 tests/mobile/servidor_e2e.php` sobre la base **aislada**. No se expuso nada a la red ni se tocó el firewall o Apache. La configuración está en `mobile/env/dispositivo.json` (ignorado por git, sin credenciales) |
| Entorno | `tests/mobile/entorno_dispositivo.php` (nuevo) reconstruye la base aislada, crea usuarios de **prueba** con contraseña aleatoria y asignaciones creadas **desde la interfaz web**, levanta el servidor y el túnel, y al terminar lo deshace todo |

### 12.2 Aislamiento de las pruebas (QR y otros archivos)

**Problema confirmado** (además de los QR reescritos de los bienes 11, 12 y 722):

- `asset_save_test`, `fase8_model_test` y `movement_history_test` **borraban** `public/assets/uploads/qrs/qrc_{id}_*.png` al limpiar. Con ids que coinciden en ambas bases, podían borrar un QR de producción.
- `fase9_conciliacion_test` y `fase10_ajuste_test` dejaban 6 CSV por ejecución en `database/tools/salida/`.

**Corrección.** El comportamiento web normal no cambia; las rutas de producción son idénticas, comprobado.

| Archivo | Cambio y motivo |
|---|---|
| `app/Config/Config.php` | Nueva constante `UPLOADS_DIR` (por defecto `PUBLIC_DIR/assets/uploads`, la de siempre). Sólo se define si no lo está, así que las pruebas pueden fijarla antes |
| `app/Services/UploadPaths.php` (nuevo) | Ruta física de una ruta pública guardada en la base (`/public/assets/uploads/…`) |
| `app/Services/QrService.php`, `ImageUploadService.php`, `AssetPdfService.php` | Escriben y leen los archivos mediante `UPLOADS_DIR` / `UploadPaths`. Las rutas que se guardan en la base no cambian |
| `app/Controllers/AssetController.php`, `InventoryController.php`, `app/Services/Mobile/SyncService.php` | Los borrados de subidas no confirmadas usan `UploadPaths::uploaded()` |
| `database/tools/conciliacion_fase9.php` | Variable opcional `CONCILIACION_SALIDA_DIR`; por defecto, `salida/` como siempre |
| `tests/bootstrap_uploads.php` (nuevo) | `test_uploads_dir()`: carpeta temporal **fuera del proyecto**; **aborta** si quedara dentro de `public/`. `test_tool_output_dir()`: carpeta temporal para los CSV |
| `tests/smoke_runner.php`, `tests/mobile/mobile_runner.php`, `tests/mobile/servidor_e2e.php` | Definen `UPLOADS_DIR` con la carpeta de pruebas **antes** de cargar `Config.php` |
| `tests/asset_module_test.php`, `asset_save_test.php`, `fase8_model_test.php`, `fase9_conciliacion_test.php`, `fase10_ajuste_test.php`, `fase11_…`, `fase12_…`, `fase15_*` (3), `movement_history_test.php`, `upload_test.php`, `mobile/mobile_fase3_test.php`, `mobile/e2e_movil.php` | Revisan y limpian **la carpeta de pruebas** (antes: `public/assets/uploads`). Las de conciliación envían sus CSV a una carpeta temporal |

**Evidencia de que no hubo escrituras en las rutas oficiales:**

1. **Vigilancia en tiempo real:** un `FileSystemWatcher` sobre **todo el proyecto**, recursivo, registró cada creación, cambio, borrado o renombrado durante la regresión final completa: suites web y móviles, extremo a extremo, Flutter, compilación y la prueba en el teléfono, de 14:29:41 a 14:34:40, sin pérdidas del búfer. Se verificó primero que registraba eventos (sonda de control). Resultado:
   - **0 eventos en `public/`** y 0 en `database/tools/salida/`;
   - fuera de los artefactos de compilación ignorados por git (`mobile/build`, `.dart_tool`, `android/.gradle`, `.kotlin`) y de un `git fetch` de fondo en `.git`, **ningún archivo del proyecto fue tocado**.

   En una primera regresión de esta misma sesión, antes de aislar los CSV, el vigilante ya registró 0 eventos en `public/` y detectó los CSV de `salida/`, que luego se corrigieron.
2. **Inventario antes y después** de `public/assets/uploads` (35 archivos): lista, tamaño, **fecha de creación, fecha de última escritura** y SHA-256 **idénticos**. Los QR de los bienes 11, 12 y 722 conservan su última escritura de las 13:36, de la sesión **anterior** a la corrección; nada los tocó después.

**Archivos preexistentes que no se borraron** (decisión pendiente). En `database/tools/salida/` hay 136 archivos de ejecuciones anteriores:

- 103 CSV de pruebas sobre `db_patrimonio_test`;
- 26 simulaciones de **sólo lectura** sobre la base real generadas por pruebas;
- el registro legítimo de la aplicación de la Fase 9 (`…_db_patrimonio_aplicar_…`);
- diagnósticos.

La carpeta está excluida de git. Se recomienda revisarlos y archivarlos o eliminarlos manualmente.

### 12.3 Pruebas en el teléfono físico

Hubo dos modalidades:

- **(I) Prueba de integración** (`mobile/integration_test/dispositivo_test.dart`, nueva): código real de la app ejecutado en el teléfono, con SQLCipher, Keystore, el canal del reloj y ML Kit reales. Usa archivos y claves con nombres propios. Resultado: **6/6 OK**, dos veces (la segunda, con el código final).
- **(U) App instalada y manejada por su interfaz** mediante ADB (toques, texto, modo avión, permisos), leyendo la pantalla con `uiautomator` y capturas.

**Probado y satisfactorio:**

| Área | Resultado real |
|---|---|
| Instalación y apertura (U) | Se instala y abre; pantalla de login |
| Login (U, I) | Credenciales inválidas → «Credenciales de acceso incorrectas.»; campos vacíos → validación; servidor inalcanzable → error de red; login válido → pantalla de campañas con el plazo offline (7 días) |
| Cierre y reapertura (U) | `am force-stop` y relanzar: la sesión y los datos se recuperan sin red |
| Campañas (U, I) | Sólo la abierta **asignada**; la asignada pero **cerrada** no aparece y su descarga devuelve 409 `CAMPAIGN_CLOSED`; un usuario sin asignación no ve campañas (403 al descargar) |
| Descarga y búsqueda (U) | 11 bienes (oficina ∪ lista, incluido el bien **sin oficina ni ubicación**); la búsqueda «SILLA» filtra en local |
| Modo avión (U) | Activado (`cmd connectivity airplane-mode`) y el túnel quitado: la franja pasa a «Sin conexión»; las campañas descargadas siguen accesibles |
| Verificación sin conexión (U) | Los **5 estados** aparecen exactos (BUEN ESTADO, PARA REPARACION, MAL ESTADO, PARA BAJA, REGULAR); PARA BAJA sin motivo → «Seleccione el motivo de baja…»; se muestran los 6 motivos activos; guardado como «Pendiente de sincronizar»; el bien local no cambia; una segunda verificación queda bloqueada |
| Fotos (U) | **3 fotos reales** con la cámara del sistema (1200×1600); al llegar a 3/3 «Agregar» se deshabilita; cancelar la cámara no agrega foto ni cierra la app |
| Persistencia (U) | Tras un cierre forzado sin red, la operación y sus 3 fotos siguen («Pendientes de sincronizar: 1», «Fotos: 0/3 subidas») |
| Sincronizar sin red (U) | Sigue pendiente: «Motivo: SIN_CONEXION», intentos 1 |
| **SQLCipher** (I, y U sobre la base real de la app) | `PRAGMA cipher_version = 4.10.0 community`; la cabecera del archivo es aleatoria (no «SQLite format 3»); ni la observación escrita, ni el código del bien, ni los nombres de tablas aparecen en claro en el archivo (655 KB, con las fotos dentro); abrirlo **sin clave** o **con otra clave** falla; con la clave del Keystore se lee |
| **Keystore** (I, U) | La clave de 64 hex existe en el almacén seguro y **no aparece en claro** en las preferencias de la app; en `FlutterSecureStorage.xml` sólo se ven los **nombres** de las entradas, con valores cifrados (ni `inv_at_`, ni `inv_rt_`, ni el usuario ni la contraseña) |
| Reloj nativo (I) | `elapsedRealtimeMs` y `bootCount` llegan por el MethodChannel |
| **Lector QR** (I) | ML Kit en el teléfono lee el **QR oficial** generado por `QrEncoder` del servidor y devuelve el código patrimonial exacto (`080060112`); una imagen sin QR no da nada; un QR ajeno da su texto, que no es un bien |
| Códigos (U, I) | Escritos a mano: fuera del alcance → «existe, pero no le corresponde verificarlo»; inexistente → «No existe… La app no crea bienes»; del alcance → abre la ficha; **sin conexión** → «no está en los datos descargados… (no se declara inexistente)»; dado de baja → `DISCHARGED` |
| Sincronización (U, I) | Al recuperar la red: SILLA «Sincronizada» con **3/3 fotos subidas**. En el servidor (base aislada): verificación de la usuaria de prueba, PARA BAJA con motivo, **operational_status ACTIVO**, sin archivamiento, **sin movimiento de baja**, **foto principal intacta**, 3 evidencias en la carpeta de pruebas y auditoría (`VERIFY_ASSET` origen APP_MOVIL, `MOBILE_EVIDENCE_PHOTO` ×3) |
| **Conflicto** (U, I) | El MUEBLE se cambió a «Sede Anexo» en el teléfono y a «Sede Central» en el servidor después de la descarga → «En conflicto — ASSET_CHANGED … (location_id). No se aplicó nada», con «Cambiaron en el servidor: location_id»; el servidor conservó su valor y el cambio local se conservó |
| **Idempotencia** (I) | Reenvío de una operación aceptada → `ALREADY_PROCESSED`; 1 verificación, 1 auditoría, 1 registro |
| **Revocación** (U, I) | ESCRITORIO verificado sin conexión y luego asignación revocada → al sincronizar «Rechazada — CAMPAIGN_NOT_ASSIGNED…», con los datos locales conservados; las campañas muestran «No tiene campañas abiertas asignadas» |
| Cámara denegada (U) | Escáner: «No se pudo usar la cámara (permissionDenied). Escriba el código.» y la entrada manual funciona; sin cierres |
| Estabilidad (U) | Ningún cierre inesperado en todos los recorridos (proceso vivo, sin excepciones sin tratar tras la corrección) |

**Probado y fallido → corregido y vuelto a probar en el teléfono:**

1. **Foto sin permiso de cámara:** «Agregar» lanzaba `PlatformException(camera_access_denied)` **sin tratar**. La app no se cerraba, pero el usuario no recibía ningún aviso. Ahora se captura y se muestra «La app no tiene permiso para usar la cámara. Permítalo en Ajustes > …». Se verificó en el teléfono (logcat sin excepciones) y quedó cubierto por una prueba automatizada nueva.
2. **Aviso del motivo:** «Seleccione el motivo…» seguía visible tras elegir el motivo. Ahora se revalida al elegir.
3. **Pantalla de operaciones:** el texto «Sin conexión (n pendientes)» no se actualizaba al volver la red. Ahora sigue el estado en vivo.
4. **Dato de la prueba de integración:** una imagen en blanco de 1×1 es menor que el mínimo de ML Kit (32×32) y se reemplazó por una de 64×64.

**No probado por limitaciones técnicas:**

- **Lectura en vivo, con la cámara, de una etiqueta física.** La cámara del teléfono apuntaba al escritorio y no es posible posicionarla a distancia. Se validó la decodificación en el teléfono con ML Kit sobre la imagen del QR oficial y la apertura de la vista previa de la cámara. Falta apuntar el teléfono a una etiqueta impresa.
- **Diálogo de permiso de cámara:** el permiso quedó concedido (`USER_SET`) durante la captura de fotos, por un toque de la automatización, sin que el diálogo quedara registrado. La denegación sí se probó de forma controlada (`pm revoke` + `USER_FIXED`). Nota: en MIUI, un `pm revoke` sin `USER_FIXED` se restableció al reabrir la app.
- **Conexión lenta:** sólo se probó la interrupción total (modo avión y túnel quitado). El tiempo de espera de 30 s no se midió en el teléfono.
- **Revocación del dispositivo en el teléfono:** sólo con pruebas automatizadas (API y Flutter); en el teléfono se probó la revocación de la **asignación**.
- **Reinicio del teléfono:** no se reinició (es un equipo de uso personal).

**Validado con pruebas automatizadas, pero no comprobado directamente en el dispositivo:**

- verificación hecha desde la web después de la descarga (`VERIFICATION_CHANGED`);
- operación con `op_uuid` reutilizado;
- permiso `INVENTORY_EDIT` retirado;
- lote de más de 50;
- límite de 3 fotos en el servidor;
- plazo offline vencido;
- `DEVICE_REVOKED`;
- sesión terminada a mitad de la sincronización.

**Estado final del teléfono:**

- modo avión desactivado; Wi-Fi apagado, como al inicio;
- túnel quitado;
- datos de prueba de la app borrados; la app de prueba quedó desinstalada por `flutter test`;
- sin archivos temporales en `/sdcard`;
- no se tocaron otras apps.

### 12.4 Regresión automatizada (resultados reales, código final)

| Suite | Antes (Fase 3) | Ahora | Diferencia |
|---|---|---|---|
| Web (`tests/*_test.php` + `smoke.php`) | 955 OK + 6 de entorno | **955 OK + 6** (`errors_test`: cabeceras en `php -S`, ya conocidas) | Ninguna |
| API Fase 2 | 58 | **58** | Ninguna |
| `mobile_fase3_test.php` | 65 | **65** | Ninguna |
| `e2e_movil.php` | OK | **OK** | Ninguna |
| `flutter analyze` | sin problemas | **sin problemas** | — |
| `flutter test` | 72 | **73** | +1: cámara sin permiso |
| Integración en el teléfono | — | **6/6** | Nueva |
| `flutter build apk --debug` | OK | **OK** | — |

### 12.5 Base real

Antes y después:

- el resumen estructural es **idéntico**;
- `CHECKSUM TABLE` de `assets`, `asset_photos`, `inventory_verifications`, `movements`, `users`, `inventory_campaigns` y `audit_logs` es **idéntico**;
- el último registro de auditoría sigue en **728**;
- **0** tablas móviles: la **014 y la 015 siguen sin aplicarse**;
- **0** usuarios o campañas de prueba.

En el intervalo no hubo actividad real concurrente. La única actividad real del día (3 registros del administrador a las 12:58) es anterior y legítima, y se mantuvo.

### 12.6 Pendientes y recomendaciones

1. Probar la lectura en vivo de una **etiqueta impresa** con la cámara: alguien debe apuntar el teléfono.
2. Decidir qué hacer con los 136 archivos de `database/tools/salida/` de ejecuciones anteriores.
3. Para operar en campo hace falta un servidor con HTTPS y la 014/015 aplicadas, con autorización.
4. Para el uso real, conviene que la verificación ofrezca abrir los Ajustes de la app cuando la cámara está denegada.
