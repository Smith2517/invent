# INVENT Mobile — Fase 2: API móvil y base técnica offline

**Fecha:** 2026-10-09 · **Rama:** `fix/diagnostico-2026-10` (sin commit) · **Diseño de referencia:** `docs/INVENT_MOBILE_DISENO_TECNICO.md` v2

## 1. Resumen

| Aspecto | Estado |
|---|---|
| API REST móvil (`/api/mobile/*`) | Implementada y probada contra la base aislada |
| Migración 014 (dispositivos, tokens, asignaciones) | **Preparada, NO aplicada en `db_patrimonio`** |
| Base real `db_patrimonio` | **Sin cambios** (comparada con la instantánea de la Fase 16) |
| Web | Intacta: 955 OK + las 6 fallas de entorno conocidas de `errors_test` |
| Proyecto Flutter `mobile/` | Creado; `flutter analyze` sin problemas; 46 pruebas OK; **APK de depuración compilado** |
| Fuera de alcance (Fase 3 o posteriores) | Verificación, sincronización real, fotos, impresión Bluetooth, índice de códigos de todo el padrón, pantalla web de asignaciones |

**Consecuencia práctica:** mientras la 014 no se aplique, en producción todos los endpoints móviles responden
`503 MOBILE_API_UNAVAILABLE` (comprobado en Apache). La web no cambia de comportamiento.

> **Precisión (2026-10-14, M-1/B-1 de `docs/VALIDACION_INTEGRAL_PRE_ANDROID_2026-10-14.md`):** el 503 lo dan el inicio de
> sesión, la renovación y toda petición CON token. Una petición SIN token responde antes 401 `TOKEN_MISSING`, en todos los estados.
> Desde esa fecha se exigen la 014 y la 015 completas; una instalación a medias responde 503 `MOBILE_API_INCOMPLETE`.
> Comprobación sin credenciales: `docs/INVENT_MOBILE_ASIGNACION_EXCLUSIVA.md` §9.5.

## 2. Backend (PHP)

### 2.1 Migración 014 (aditiva)

`database/migrations/014_movil_dispositivos_tokens_asignaciones.sql` y `_rollback.sql`:

| Tabla | Contenido |
|---|---|
| `mobile_devices` | Una fila por (dispositivo, usuario): `device_uuid`, nombre, modelo, versiones, estado `ACTIVO`/`REVOCADO`, quién y por qué se revocó |
| `mobile_api_tokens` | **Sólo el hash SHA-256** de cada token; tipo `ACCESS`/`REFRESH`; `family_id` (sesión); `online_auth_at`; vencimiento; revocación y motivo |
| `inventory_campaign_assignments` | Asignación de una campaña a un usuario con alcance `CAMPANA`, `OFICINA`, `UBICACION` o `LISTA` (un CHECK exige coherencia); `ACTIVA`/`REVOCADA` |
| `inventory_campaign_assignment_assets` | Bienes de una asignación `LISTA` |

Base aislada: `tests/mobile/preparar_bd_movil.php` clona `db_patrimonio_test` en `db_patrimonio_mobile_test` y aplica la 014.
Se verificó: aplicar, rechazar una segunda aplicación, rollback y reaplicar.

**No hay todavía una pantalla web para crear asignaciones.** Para pruebas en campo se cargan por SQL, con autorización.

### 2.2 Endpoints

Todos devuelven `{success:true, data}` o `{success:false, error_code, message}`. Se autentican **sólo** con
`Authorization: Bearer`; no usan la cookie de sesión. Por eso `Router::post` no exige CSRF **únicamente** en el
prefijo `/api/mobile/`.

| Método y ruta | Uso | Errores principales |
|---|---|---|
| POST `/auth/login` | Usuario, contraseña y `device{uuid,…}` → usuario, permisos, capacidades, dispositivo y par de tokens | 422 `CREDENTIALS_REQUIRED` / `DEVICE_UUID_INVALID`; 401 `INVALID_CREDENTIALS` (mismo mensaje para clave errónea, usuario inexistente o inactivo); 403 `MOBILE_ACCESS_DENIED` (sin INVENTORY_VIEW), `DEVICE_REVOKED` |
| POST `/auth/refresh` | Rotación: el token de renovación usado queda revocado y se entrega un par nuevo; reinicia el plazo offline | 401 `TOKEN_REUSED` (reutilizar uno ya rotado revoca **toda** la sesión), `TOKEN_REVOKED`, `TOKEN_EXPIRED`, `DEVICE_REVOKED`, `USER_DISABLED` |
| POST `/auth/logout` | Revoca la sesión (acceso y renovación) | 401 |
| GET `/me` | Usuario, capacidades, sesión, estados oficiales | 401 |
| POST `/devices/register` | Actualiza los datos descriptivos del dispositivo autenticado | 422 `DEVICE_DATA_INVALID` |
| GET `/devices` (`?scope=all`) | Dispositivos propios; los de todos exige `USER_EDIT` | 403 |
| POST `/devices/{id}/revoke` | Revoca el dispositivo y todos sus tokens; ajeno exige `USER_EDIT` (si no, 404 para no revelarlo) | 404, 409 `DEVICE_ALREADY_REVOKED` |
| GET `/campaigns` | Campañas **abiertas con asignación activa** (abierta ≠ asignada), alcance, cantidad y `data_version` | 403 |
| GET `/campaigns/{id}/download?page&per_page` | Bienes del alcance (máx. 500 por página), versión de datos; catálogos y auditoría en la página 1 | 403 `CAMPAIGN_NOT_ASSIGNED`, 409 `CAMPAIGN_CLOSED`, 404, 422 `PAGINATION_INVALID` / `PAGE_OUT_OF_RANGE` |
| GET `/campaigns/{id}/assets/{assetId}` | Un bien, sólo dentro del alcance | 403 `ASSET_OUT_OF_SCOPE` (desde el 2026-10-14 también para un id inexistente: no se revela si existe) |

Reglas comunes, comprobadas **en cada petición**:

- token válido, no revocado ni vencido;
- dispositivo activo;
- usuario activo, con las mismas reglas de bloqueo que la web;
- permiso vigente;
- en campañas: asignación activa, campaña abierta y alcance (unión de todas las asignaciones del usuario).

Vigencias:

- acceso: 60 min;
- renovación: 7 días, rotativa;
- trabajo sin conexión: 7 días desde la última autenticación en línea (`offline_valid_until`).

Auditoría (`audit_logs`, módulo `Movil`):

- `MOBILE_LOGIN`;
- renovación;
- `MOBILE_LOGOUT`;
- `MOBILE_TOKEN_REUSE`;
- `MOBILE_DEVICE_REVOKE`;
- `MOBILE_CAMPAIGN_DOWNLOAD`.

Ningún token ni contraseña se guarda en texto claro ni se registra.

Datos de cada bien:

- incluye **sólo campos físicos**, `version` (= `updated_at`, base para detectar conflictos) y la verificación vigente con su ficha de concurrencia existente (`InventoryVerification::token`);
- **no** incluye datos administrativos, de auditoría, el QR ni fotos;
- los responsables sólo se envían con id, nombre y oficina.

### 2.3 Cambios en archivos existentes

| Archivo | Cambio |
|---|---|
| `app/Core/Router.php` | `post()` no agrega CSRF si la ruta empieza por `/api/mobile/` |
| `app/Config/Routes.php` | Bloque de rutas móviles al final |
| `app/Controllers/AuthController.php` | La verificación de credenciales se extrajo **sin cambios** a `app/Services/CredentialVerifier.php` (la usan la web y la API) |

Archivos nuevos:

- `app/Controllers/Mobile{Auth,Device,Campaign}Controller.php`;
- `app/Middlewares/MobileAuthMiddleware.php`;
- `app/Services/Mobile/*`.

**Corrección hecha durante la fase:** al revocar un dispositivo también se revocan sus tokens, y el servidor respondía
`TOKEN_REVOKED`. La app no podía saber que debía bloquearse y borrar sus datos, como exige el diseño (§10). Ahora el
middleware y `refresh` comprueban el **estado del dispositivo antes que el del token**: un dispositivo revocado recibe
siempre `401 DEVICE_REVOKED`. El cambio está cubierto por las pruebas.

### 2.4 Pruebas del backend

`tests/mobile/mobile_api_test.php` usa **sólo** `db_patrimonio_mobile_test` y aborta si la conexión apunta a otra base.
Cada petición se ejecuta en un proceso propio mediante `mobile_runner.php`.

**Resultado: 58 OK** (corregido en la Fase 3: este informe decía «59»). Cubre:

- login: correcto, erróneo, usuario inexistente, desactivado, sin permiso, UUID inválido y sin credenciales; además, el contador de intentos fallidos;
- tokens:
  - sólo el hash queda en la base;
  - la respuesta no contiene la contraseña ni el hash;
  - los vencimientos;
  - un token de renovación no sirve como acceso;
  - token ausente, inválido, vencido y revocado;
- renovación: rotación, reutilización (revoca la sesión), otro dispositivo y renovación vencida;
- logout;
- usuario desactivado con sesión abierta;
- dispositivos:
  - listar y actualizar;
  - `scope=all` con y sin permiso;
  - revocar uno ajeno sin y con `USER_EDIT`;
  - `DEVICE_REVOKED` en el acceso, la renovación y el login;
  - revocación repetida;
  - auditoría;
- campañas:
  - sin asignación;
  - abierta pero no asignada;
  - cerrada;
  - inexistente;
  - alcances `OFICINA`, `LISTA` (incluye un bien sin oficina ni ubicación, que se mantiene en NULL) y `UBICACION`, y la unión de los tres;
  - CHECK de coherencia;
  - asignación revocada;
  - permiso retirado;
- descarga:
  - el total coincide con SQL;
  - paginación completa sin duplicados y con versión estable;
  - catálogos sólo en la página 1;
  - campos permitidos;
  - paginación inválida;
- bien dentro del alcance, fuera de él e inexistente;
- 404 JSON;
- limpieza: la base aislada queda como estaba.

Suite completa:

- web: 921 pruebas + 34 de `smoke.php` = **955 OK**, más las 6 fallas de entorno conocidas de `errors_test`;
- móvil: 58 OK (corregido en la Fase 3; decía 59);
- base real idéntica a `b1.txt`.

## 3. App Flutter (`mobile/`)

### 3.1 Entorno y dependencias

Entorno: Flutter 3.44.4 / Dart 3.12.2, Android (minSdk 24), paquete `com.epsrioja.invent_mobile`.

| Paquete | Motivo |
|---|---|
| `sqflite_sqlcipher` 3.4.1 | SQLite **cifrado** (SQLCipher 4.10); API compatible con sqflite |
| `flutter_secure_storage` 11.2.0 | Tokens, clave de la BD e id del dispositivo en el **Android Keystore** (exige minSdk 24) |
| `http` | Cliente REST; trae `MockClient` para probar sin servidor (por eso no se usa `dio`) |
| `connectivity_plus` | Estado de la red para la interfaz |
| `uuid`, `path` | `device_uuid` y `op_uuid` v4; rutas |
| `sqflite_common_ffi` (dev) | Ejecutar en el PC el **mismo esquema** que la app, en las pruebas |

**No se usan** riverpod, provider, go_router ni dio:

- el estado se maneja con `ChangeNotifier`;
- la navegación, con `Navigator`;
- las dependencias se reparten con un `InheritedWidget` (`AppScope`).

Así hay menos dependencias de terceros que mantener.

### 3.2 Estructura

```
mobile/lib/
  main.dart, app.dart
  core/config/app_config.dart        URL por --dart-define; https obligatorio (http sólo en dev, nunca en prod)
  core/network/                      ApiClient (formato uniforme, sin logs) y excepciones
  core/security/                     almacén seguro, clave de la BD, reloj y plazo offline
  core/storage/                      esquema/migraciones SQLCipher y ciclo de vida de la BD
  core/app_services.dart             composición de dependencias
  features/auth/                     sesión, AuthRepository, AppController, pantalla de login
  features/devices/                  identificador de instalación (UUID v4)
  features/campaigns/                modelos, descarga transaccional, pantallas de lista y detalle
  features/sync/sync_queue.dart      cola de sincronización (sin envío: Fase 3)
  shared/                            conectividad y widgets comunes
```

Android:

- `MainActivity.kt` expone por un `MethodChannel` el reloj monotónico (`elapsedRealtime`) y el contador de arranques;
- el manifiesto:
  - pide los permisos `INTERNET` y `ACCESS_NETWORK_STATE`;
  - desactiva las copias de seguridad (`allowBackup=false`) y la transferencia de datos a otro equipo (`dataExtractionRules`);
  - prohíbe HTTP sin cifrar (`usesCleartextTraffic=false`). **Sólo el manifiesto de depuración** lo permite, para probar contra un servidor de la red local.

### 3.3 Configuración por entorno (sin URL fija)

```
flutter run --dart-define-from-file=env/dev.json
flutter build apk --release --dart-define-from-file=env/prod.json
```

- La plantilla es `env/ejemplo.json`. Los `env/*.json` reales están en `.gitignore`.
- Sin `INVENT_API_BASE_URL` la app muestra «Configuración incompleta» y no arranca.
- HTTP exige `INVENT_ALLOW_HTTP=true` y se rechaza con `INVENT_ENV=prod`.

### 3.4 Seguridad local

- **Clave de la BD:**
  - son 32 bytes de `Random.secure()`, guardados sólo en el almacén seguro (Keystore);
  - al abrir la base se comprueba `PRAGMA cipher_version`: si SQLCipher no estuviera activo, la app se niega a continuar;
  - si existe la base pero falta la clave, **no se genera otra** (dejaría los datos ilegibles en silencio): se informa el error.
- **`resetOnError: false`:** por defecto `flutter_secure_storage` borra todo si no puede descifrar. Eso perdería la clave y las operaciones pendientes sin aviso, por eso se desactivó.
- **Tokens:** sólo en el almacén seguro. Las pruebas comprueban que no aparecen en `session_info`.
- **Errores de sesión:**
  - `TOKEN_EXPIRED` ⇒ una renovación y un reintento; además, el acceso se renueva si vence en menos de 60 s;
  - `TOKEN_REVOKED`, `TOKEN_REUSED`, `TOKEN_INVALID` o `USER_DISABLED` ⇒ se borran los tokens y se pide iniciar sesión. Los datos locales y las operaciones pendientes **se conservan**.
- **`DEVICE_REVOKED`:** se borran la base local (incluidas las pendientes, como dice el diseño §10), su clave y los tokens. Se conserva el `device_uuid`, para que la revocación siga vigente.
- **Plazo offline:**
  - se estima la hora del servidor con el criterio más restrictivo: reloj del teléfono más el desfase medido, tiempo monotónico si es el mismo arranque, y la mayor hora ya vista;
  - atrasar el reloj no alarga el plazo, tampoco tras un reinicio.

### 3.5 Base local (esquema v1)

| Tabla | Contenido |
|---|---|
| `session_info` | Usuario, permisos, capacidades, dispositivo y el ancla del plazo offline (sin secretos) |
| `campaigns` | Campaña, alcance (JSON), `data_version`, total, `owner_user_id`, fecha de descarga |
| `assets` | Campos físicos y `server_updated_at` |
| `verifications_server` | Verificación vigente al descargar, con su `verification_token` |
| `cat_*` | Oficinas, ubicaciones, categorías, responsables, motivos de baja activos y los 5 estados oficiales |
| `sync_queue` | Operaciones locales; detalle a continuación |

Características de `sync_queue`:

- columnas: `op_uuid` (UNIQUE), `op_type` (`VERIFY`/`PRINT_EVENT`), `user_id`, `device_uuid`, campaña, bien, `payload`, `base_verification_token`, `base_asset_updated_at`, `status`, intentos, último error, resultado del servidor y fechas;
- estados, con CHECK: `PENDIENTE_SINCRONIZACION`, `SINCRONIZADA`, `CONFLICTO`, `RECHAZADA`;
- triggers:
  - una pendiente no se borra;
  - sólo una pendiente cambia de estado; los otros tres estados son definitivos;
  - el contenido de una operación no se modifica;
- sin FK a campañas o bienes: sobrevive a una nueva descarga.

Las migraciones son la lista `LocalSchema.migrations` (`user_version`). Nunca se edita una ya publicada.

### 3.6 Descarga transaccional

1. Se piden todas las páginas (500 bienes por página) y se guardan **en memoria**.
2. Se verifica:
   - la misma `data_version` y el mismo total en todas las páginas; si cambian, se reintenta desde la página 1, hasta 3 veces, y después falla con `DATA_CHANGING`;
   - que la cantidad recibida sea igual al total y no haya bienes repetidos.
3. Recién entonces, **en una sola transacción**, se reemplazan los bienes y verificaciones de esa campaña y los catálogos.
4. Si algo falla, la base queda exactamente como estaba. La `sync_queue` no se toca.

### 3.7 Pantallas

| Pantalla | Contenido |
|---|---|
| Inicial | Abre la base cifrada y recupera la sesión sin red |
| Login | Deshabilitado sin conexión; mensaje del servidor |
| Campañas | Descargadas en el teléfono (también sin conexión) y asignadas en el servidor; descarga con progreso; aviso si hay cambios en el servidor |
| Detalle | Datos, alcance, conteos (bienes, verificados en el servidor, pendientes), búsqueda local; sólo lectura |
| Comunes | Franja de conexión con el plazo offline restante o vencido; «Dispositivo revocado»; «Configuración incompleta» |

### 3.8 Pruebas y compilación

| Comprobación | Resultado |
|---|---|
| `flutter analyze` | Sin problemas |
| `flutter test` | **46 OK** |
| `flutter build apk --debug --dart-define-from-file=env/dev.json` | **Compilado.** Incluye `libsqlcipher.so` (arm64-v8a, armeabi-v7a, x86_64). No hubo bloqueo por licencias del SDK |

Las 46 pruebas cubren:

- **configuración:** URL ausente, https/http/prod, URL inválida;
- **ApiClient:** éxito, error, respuesta no JSON y sin red; además, no incluye tokens en las descripciones de error;
- **clave de la BD:** generación, reutilización y clave faltante;
- **plazo offline:** dentro del plazo, vencido, reloj atrasado y reinicio;
- **esquema:** versión, tablas y FK activas;
- **base local:** la clave llega al abrir; borrado total;
- **`sync_queue`:** estados, CHECK, triggers, intentos fallidos y `op_uuid` v4;
- **autenticación:**
  - tokens fuera de la base;
  - renovación ante `TOKEN_EXPIRED` y antes de que venza;
  - sesión terminada conserva los datos;
  - `DEVICE_REVOKED` en una llamada o en el login borra todo;
  - logout;
  - otro usuario con pendientes del anterior;
- **descarga:**
  - completa;
  - falla una página: nada cambia;
  - cambio de versión: reintento;
  - cambio continuo: `DATA_CHANGING`;
  - total inconsistente;
  - una nueva descarga conserva la cola;
  - errores con su código;
- **pantallas:** login con error, login sin conexión, campañas tras el login, configuración incompleta.

**Límite de las pruebas en PC:** el cifrado real no se puede probar en el PC. `sqflite_common_ffi` usa SQLite sin cifrar.
Se prueban el esquema, las reglas y que la clave llegue al abridor. En el teléfono, además, `SqlCipherDatabaseOpener`
rechaza abrir la base si `cipher_version` viene vacío. Queda pendiente una **prueba en un dispositivo físico**: abrir,
cerrar y reabrir; comprobar que el archivo `.db` no es legible sin la clave; modo avión; reinicio.

## 4. Decisiones provisionales (para revisión)

1. **Otro usuario en el mismo teléfono:**
   - si hay operaciones **pendientes** de otro usuario, el login se rechaza (`PENDING_OTHER_USER`) y la sesión recién abierta se cierra en el servidor;
   - si no las hay, se borran las campañas descargadas del usuario anterior.

   No estaba definido en el diseño; se eligió la opción que no pierde datos.
2. **Revocación por id numérico** (`/devices/{id}/revoke`) en lugar de `{uuid}`: el mismo UUID puede existir para varios usuarios (UNIQUE `device_uuid`+`user_id`).
3. **El catálogo se reemplaza con cada descarga** (no depende de la campaña).
4. **`asset_codes_index`** (índice de todo el padrón, diseño §5) no se implementó: requiere un endpoint nuevo. Queda para la Fase 3.
5. **Nombre del dispositivo:** se envía «INVENT Mobile» y la versión de Android, sin identificadores de hardware ni paquetes extra.

## 5. Pendientes

**Para aplicar en producción** (requiere autorización):

- aplicar la 014, con un respaldo previo;
- definir quién crea las asignaciones y cómo (hoy no hay pantalla web);
- HTTPS en el servidor (requisito pendiente de la Fase 16).

**Ya decididos y bloqueantes para la Fase de impresión:** modelo de impresora, logo monocromo aprobado y layout 50×50.

**Fase 3:**

- verificación offline;
- envío de la `sync_queue` con `mobile_sync_operations` (migración aditiva) e idempotencia por `op_uuid`;
- conflictos;
- fotos;
- índice de códigos.
