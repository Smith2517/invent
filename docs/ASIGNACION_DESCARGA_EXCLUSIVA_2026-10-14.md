# INVENT — Asignación web y descarga exclusiva en Android (2026-10-14)

**Resultado:**

- El administrador asigna bienes a cada responsable desde el panel web: individualmente o filtrando por una o varias oficinas.
- Cada usuario, al iniciar sesión en la app, descarga **sólo sus bienes asignados**.
- Ningún usuario consulta ni opera bienes asignados a otro.

Esto quedó probado:

- en bases aisladas, con pruebas automáticas;
- en el **teléfono físico**, con el APK nuevo y dos usuarios de prueba, A y B.

Evidencias: `docs/evidencias/exclusiva_20261014/`.

## 1. Panel web (`/inventario/campanas/{id}`)

El panel ya estaba completo desde el 12/10 y no se modificó. Se volvió a comprobar de punta a punta (prueba A, §4):

- **Campaña y responsables:** se crea la campaña y se agregan varios responsables a la vez.
- **Búsqueda de bienes:** por una o varias oficinas (`offices`), «sin oficina», ubicación o texto, y selección de «todo el resultado».
  - La oficina sólo **filtra**: lo que se guarda es la lista explícita de bienes (tipo LISTA), nunca una autorización permanente por oficina.
- **Antes de guardar:** revisión de los bienes como `NUEVO`, `YA_ES_SUYO` o `DE_OTRO`.
- **Exclusividad:** un bien ya asignado a otro responsable en la misma campaña provoca un **409** con el bien y el nombre de su responsable.
  - **No se guarda nada** de esa petición (transacción con bloqueo de la campaña).
  - La base lo garantiza además con `UNIQUE` (migración 015).
- **Gestión:** retirar (con motivo obligatorio), revocar la asignación completa (con motivo) y reasignar, sin duplicados.
- **Seguimiento:** panel con total, asignados, pendientes y verificados, en general y por responsable; lista «bienes del responsable»; historial de asignaciones activas y revocadas. Todo queda auditado.

## 2. Cómo se garantiza que cada usuario recibe sólo sus bienes

### Servidor (API móvil)

- **Identidad:** el usuario se identifica por el **token** emitido al iniciar sesión. Un `user_id` enviado por el cliente se ignora, y está probado.
- **Alcance:** es la unión de **sus** asignaciones activas, intersectada con el universo de la campaña. Lo aplican la lista de campañas, la descarga, la consulta de un bien, el `lookup` de códigos o QR, la sincronización y las fotos.
- **Cambio de contrato (2026-10-14): ya no se revela nada de un bien ajeno.** Reciben la **misma** respuesta un bien de otro responsable, uno dado de baja y un id o código inexistente:
  - consulta directa: 403 `ASSET_OUT_OF_SCOPE`;
  - lookup: `OUT_OF_SCOPE`, sólo con el código que envió el cliente. Ni siquiera se devuelve el código real cuando el QR antiguo trae una URL con el id;
  - sincronización: `REJECTED ASSET_OUT_OF_SCOPE`.

  Antes se distinguían `ASSET_NOT_FOUND`, `NOT_FOUND` y `DISCHARGED`.
- **Revocación:** retirar o revocar impide de inmediato nuevas consultas, descargas y operaciones.
  - Una operación pendiente, registrada sin conexión antes del retiro, recibe `REJECTED ASSET_OUT_OF_SCOPE` o `CAMPAIGN_NOT_ASSIGNED`.
  - Queda guardada como RECHAZADA, sin borrarse.
  - Un reenvío con el mismo UUID devuelve `ALREADY_PROCESSED` con ese mismo resultado.

### Aplicación (Flutter)

- **P-1 corregido:**
  - `CampaignRepository.localAssets` y `localCounts` ahora filtran por usuario. La lista de bienes y los contadores toman sólo las operaciones del usuario de la sesión, y sólo de campañas que él descargó.
  - Con el mismo criterio se filtran `localCampaign`, la ficha del bien (`AssetRepository.detail`) y la resolución de códigos (`resolve`).
- **Cambio de usuario:** se mantiene la regla existente: al entrar otro usuario se borran las campañas descargadas, y no puede entrar mientras haya pendientes del anterior. B no ve nada de A; la cola conserva las operaciones de A como historial suyo.
- **Datos que dejan de estar autorizados:** se retiran de la copia local. Las operaciones de la `sync_queue` nunca se borran.
  - al consultar las campañas asignadas, las copias locales que ya no figuran se retiran (`retireUnassigned`);
  - una descarga que responde `CAMPAIGN_NOT_ASSIGNED` retira esa campaña;
  - un rechazo `ASSET_OUT_OF_SCOPE` retira ese bien, y un rechazo `CAMPAIGN_NOT_ASSIGNED` retira la campaña.
- **Sin conexión:** sólo queda lo autorizado y descargado. Al reconectar, el servidor vuelve a validar la autorización.
- **Historial legible:** nueva migración local **v3**, tabla `sync_labels`. Guarda el código y la denominación del bien de cada operación al registrarla y completa las operaciones existentes, así el historial sigue mostrando qué bien era aunque se haya retirado (antes: «Bien 461»).
- **Falso «Anulada» evitado:** una operación SINCRONIZADA de un bien ya retirado no se marca como anulada sólo porque se desconozca su verificación vigente. Cuenta únicamente la confirmación del servidor.
- **Robustez:** `DatabaseManager.open()` comparte la apertura en curso, de modo que dos lecturas simultáneas ya no pueden abrir dos conexiones.
- **Se mantiene sin cambios:** el cifrado SQLCipher, el funcionamiento sin conexión, las fotos, la idempotencia por UUID y B-2.

## 3. T-1 corregido (`tests/mobile/entorno_dispositivo.php` y `e2e_movil.php`)

- **Causa:** usaban el parámetro antiguo `office=`, que el endpoint ignora.
- **Corrección:** ahora usan `offices=` y asignan todos los resultados (`all_ids`, no sólo la página visible).
- **Reproducido en la prueba:** con `office` la búsqueda devuelve 713 bienes; con `offices`, exactamente los 10 de la oficina, más el bien sin oficina, **11**.
- **En el entorno del teléfono:** A recibió 11 bienes (antes 501).
- **Usuaria B:** el entorno crea además `movil_prueba_b`, con los 6 bienes de otra oficina.

## 4. Pruebas (bases aisladas; ninguna escribe en `db_patrimonio`)

| Suite | Base | Resultado |
|---|---|---|
| **Nueva** `tests/mobile/asignacion_exclusiva_test.php` (A web + B API con dos usuarios) | `db_patrimonio_exclusiva_test` (nueva) | **52/52 OK** |
| `disponibilidad_test` | `db_patrimonio_disponibilidad_test` | 32 OK |
| `migracion_015_test` | `db_patrimonio_migracion_test` | 17 OK |
| `preparar_bd_movil`, `mobile_api_test`, `mobile_fase3_test` | `db_patrimonio_correcciones_test` | 13 / 58 / 131 OK |
| `e2e_movil` (php -S + Flutter) | `db_patrimonio_correcciones_test` | 7 OK (+1: el filtro `offices` da 10 de 10) |
| Web (23 suites + humo) | `db_patrimonio_test` | 955 OK + las mismas 6 fallas de entorno de `errors_test` (idéntico al 14/10) |
| `flutter test` | — | **146 OK**, estable en 5 ejecuciones seguidas (antes 137; +9: `exclusividad_usuario_test.dart`) |
| `flutter analyze` | — | sin incidencias |

**Fallos encontrados durante el trabajo, todos corregidos:**

- **Contrato anterior:**
  - dos pruebas Flutter afirmaban el comportamiento anterior: conservar la copia local tras `CAMPAIGN_NOT_ASSIGNED` y la versión 2 del esquema;
  - tres comprobaciones PHP afirmaban el contrato que revelaba la existencia (`ASSET_NOT_FOUND`, `NOT_FOUND`, `DISCHARGED`).

  Se actualizaron al nuevo comportamiento.
- **Prueba de la pantalla de inicio:** fallaba de forma intermitente porque la lista remota esperaba a la limpieza local. Se separó la consulta (`fetchAssigned`) de la retirada (`retireUnassigned`); la pantalla muestra primero la lista remota. No se relajó la prueba.
- **Comprobación mal escrita en la prueba nueva:** `?? 'x'` sobre un `null`. Se corrigió.

## 5. Teléfono físico (Xiaomi 24090RA29G, Android 16)

- **APK:** `mobile/build/app/outputs/flutter-apk/app-debug.apk`.
  - 237 690 790 B, 14/10/2026 15:53:18, SHA-256 `f0ec9abd…912b552`;
  - compilado con `env/dispositivo.json` (`http://127.0.0.1:8099/invent`).
- **Instalación:** `adb install -r` → Success; datos conservados (`firstInstallTime` 09/10). La migración local v2→v3 se aplicó al abrir, sin errores. Antes se respaldó la base local cifrada en el scratchpad.
- **Entorno:** `entorno_dispositivo.php` sobre `db_patrimonio_mobile_test`. `login {}` en 8099 → 422 (lista); Apache → 503 (producción sin la API).

| Prueba en el teléfono | Resultado |
|---|---|
| Login de A, descarga: **11 bienes = exactamente su asignación en el servidor** | Aprobada (e03, e04, e05b) |
| **P-1 en vivo:** bienes con operaciones del usuario anterior (id 98) aparecen «Sin verificar» (antes «En conflicto», «Rechazada», «Anulada») | Aprobada (e05) |
| A escribe en el escáner un código de B, uno dado de baja y uno inexistente → el **mismo** mensaje genérico «Fuera de su asignación» | Aprobada (e06) |
| Petición directa al mismo servidor como A: bien de B 403 = id inexistente 403; QR antiguo `OUT_OF_SCOPE` sin código; `user_id` de B forzado ignorado | Aprobada (`peticion_directa.txt`) |
| Sin conexión (túnel retirado): dos operaciones quedan pendientes; la web **retira** una de ellas a A | Aprobada (e07) |
| Reconexión con respuesta perdida (proxy local) y reenvío con el mismo UUID: la retirada → RECHAZADA `ASSET_OUT_OF_SCOPE` (conservada, con su código); **B-2:** la anulada en la web → «Anulada en el servidor», no se recreó | Aprobada (e08, e09) |
| «Sincronizar (0)» no envía nada; 2 operaciones y 2 UUID en el servidor (0 duplicados); el bien retirado sale de la copia local (10 bienes); la nueva descarga es coherente | Aprobada (e10, e11) |
| Cerrar sesión de A, entrar como **B** en el mismo teléfono: 0 operaciones, 0 campañas; descarga **6 bienes = su asignación**; un bien de A no aparece y, escaneado, da «Fuera de su asignación» | Aprobada (e12–e17) |
| Volver a A: su historial (2 operaciones, con códigos) intacto; nada de B ni del usuario 98 | Aprobada (e18) |
| Revocación completa desde la web: al actualizar, la copia local de A **se retira**; el historial se conserva | Aprobada (e19) |
| Logcat: 0 `FATAL`, 0 ANR, 0 `E/flutter` | Aprobada |

**Incidente durante la prueba:** en un momento, dos pulsaciones de «atrás» cerraron la app y algunos toques automáticos cayeron en el lanzador del teléfono, que mostró el cajón de aplicaciones.

- No se abrió ninguna otra app; se comprobó la actividad en primer plano.
- La captura de ese momento se **borró** porque mostraba contenido personal.
- La prueba se repitió correctamente.

**Pendientes, sin cambios:**

- la lectura de un QR real con la cámara: requiere una persona;
- la impresión física: requiere la impresora.

## 6. Integridad

- **`db_patrimonio`: ni las pruebas ni el teléfono la modificaron.**
  - 0 tablas móviles y Apache sigue en 503: **la 014 y la 015 NO se aplicaron.**
  - 14 de las 16 tablas tienen el mismo `CHECKSUM`.
- **Cambios ajenos:**
  - `audit_logs` (fila 733) y `users` (`last_login` de `admin`) cambiaron por una **sesión interactiva de navegador** en la web de producción, de 16:09:53 a 16:10:16: inicio de sesión y luego sólo páginas.
  - Es el mismo patrón que la sesión de las 14:58 (fila 732).
  - Las únicas peticiones de esta tarea a Apache fueron `POST /api/mobile/auth/login {}` → 503.
- **Archivos y procesos:** `public/assets/uploads` (38) y `database/tools/salida` (136) sin cambios; puertos 8098 y 8099 libres; túnel retirado; `pubspec.lock` sin cambios.
- **Sin publicaciones:** sin commits, push ni despliegues; sin cambios de configuración de producción.
- **Bases:**
  - **nueva:** `db_patrimonio_exclusiva_test`;
  - **reconstruidas** según su procedimiento: `db_patrimonio_mobile_test` (al parar el entorno) y las de las suites;
  - **borradas:** ninguna.

## 7. Archivos

- **Servidor:**
  - `app/Controllers/MobileCampaignController.php`: consulta y lookup sin revelar nada de bienes ajenos;
  - `app/Services/Mobile/SyncService.php`: un id inexistente recibe la misma respuesta que uno fuera del alcance, comprobada después de la autorización.
- **App:**
  - `lib/features/campaigns/campaign_repository.dart`: P-1, `retireUnassigned`, retirada en la descarga;
  - `campaigns_screen.dart`;
  - `lib/features/sync/sync_engine.dart`: retirada tras un rechazo por alcance;
  - `operation_card.dart` y `operations_screen.dart`: etiquetas y anulación sólo con el bien descargado;
  - `lib/features/assets/asset_repository.dart`: filtro por usuario y mensaje genérico;
  - `lib/features/verification/verification_repository.dart`: guarda la etiqueta;
  - `lib/core/storage/local_database.dart`: migración v3;
  - `database_manager.dart`.
- **Pruebas:**
  - nuevas: `tests/mobile/asignacion_exclusiva_test.php` y `mobile/test/exclusividad_usuario_test.dart`;
  - ajustadas: `mobile_api_test.php`, `mobile_fase3_test.php`, `mobile/test/fase3_test.dart` e `integration_test/dispositivo_test.dart`;
  - T-1: `tests/mobile/entorno_dispositivo.php` y `e2e_movil.php`.
- **Documentación:** notas del cambio de contrato en `INVENT_MOBILE_FASE2_IMPLEMENTACION.md` y `INVENT_MOBILE_FASE3_IMPLEMENTACION.md`.
