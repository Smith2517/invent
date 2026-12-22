# INVENT MOBILE · DISEÑO TÉCNICO (Fase 1 cerrada: diseño y preparación de la implementación)

- Versión 2 · 2026-10-09 · Proyecto web: `C:\xampp\htdocs\invent` (rama `fix/diagnostico-2026-10`).
- **Esta fase no modificó código, base de datos ni la etiqueta web.** No se instaló nada ni se creó el proyecto Flutter.

**Convención del documento:**
- **[EXISTENTE]**: está en el código o el esquema actuales, verificado.
- **[DECIDIDO]**: requisito cerrado por el usuario.
- **[PROPUESTO]**: diseño pendiente de revisión o autorización.
- **[PENDIENTE FÍSICO]**: requiere un dispositivo o una impresora reales para validarse.

---

## 0. Verificación previa de los archivos base (2026-10-09)

Se comprobó que los archivos usados no cambiaron desde la inspección anterior. Su última modificación es anterior a ella:

| Archivo | Última modificación |
|---|---|
| `app/Views/assets/label.php` | 2026-10-06 15:33 |
| `app/Services/QrService.php` | 2026-10-07 10:57 |
| `app/Services/QrEncoder.php` | 2026-10-07 10:48 |
| `app/Models/InventoryVerification.php` | 2026-10-07 11:26 |
| `app/Models/InventoryCampaign.php` | 2026-10-09 09:46 |
| `app/Models/Asset.php` | 2026-10-09 10:23 |
| `app/Controllers/InventoryController.php` | 2026-10-09 10:23 |
| `app/Controllers/AuthController.php`, `app/Middlewares/AuthMiddleware.php`, `app/Core/Router.php` | 2026-10-06 15:33 |
| `app/Middlewares/CsrfMiddleware.php` | 2026-06-05 |
| `app/Config/Routes.php` | 2026-10-09 08:49 |

**Datos reales consultados** (sólo lectura):
- los 720 códigos patrimoniales miden **9 caracteres**;
- el nombre del bien llega a **135 caracteres** (105 bienes superan los 40);
- marca y modelo juntos, hasta 33; la serie, hasta 20; el nombre de oficina, hasta 40.

## 1. Resumen ejecutivo

**INVENT Mobile:**
- es una app **Android (Flutter)** con **SQLite cifrado**;
- sirve para el inventario físico **con y sin conexión** sobre **campañas asignadas**, con lectura de QR e impresión de **etiquetas de 50 × 50 mm** en una térmica portátil **Bluetooth**;
- es una **extensión de INVENT**: usa su base de datos (a través de una API REST, nunca por conexión directa a MySQL), sus reglas de verificación, sus 5 estados de conservación, sus motivos de baja, su auditoría y la identidad de su etiqueta.

**Decisiones cerradas [DECIDIDO]:**
- etiqueta de **50 × 50 mm con área imprimible efectiva de 50 × 50 mm**, sin escalado automático;
- QR con el **mismo contenido** que la web;
- impresora térmica portátil Bluetooth;
- SQLite **cifrado**;
- **7 días** de trabajo sin conexión desde la última autenticación en línea;
- tokens de acceso y de renovación separados;
- dispositivo revocable;
- evidencias **opcionales, hasta 3** por verificación;
- un permiso o regla específica para imprimir;
- la app no crea bienes ni códigos.

**Hallazgos que condicionan la implementación [EXISTENTE]:**
1. **No existe asignación de campañas.** Una campaña abierta (una por año) está **disponible** para todo usuario con `INVENTORY_EDIT`. Eso no es una asignación individual. Hace falta una estructura nueva (§7).
2. La autenticación es **sólo por sesión PHP con CSRF**. No hay tokens (§10).
3. La lógica de verificación vive en `InventoryController::ajaxVerify`. Hay que extraerla a un servicio compartido (§4).
4. La etiqueta web mide **80 × 50 mm**. La de 50 × 50 es una **adaptación** con la misma identidad (§11).
5. El logo oficial es una **ilustración en escala de grises con degradados**. Su conversión automática a 1 bit no es aceptable (§11.4).

**Bloqueante para implementar la impresión:** el **modelo de impresora**. Hay requisitos de compra en la §13.

## 2. Arquitectura

```
┌──────────── Android · Flutter ────────────┐      HTTPS · Bearer       ┌────────── INVENT · PHP MVC (Apache) ──────────┐
│ presentation (pantallas, Riverpod)         │                           │ public/index.php → Router                      │
│ domain (entidades, casos de uso)           │   /api/mobile/v1/*        │  ├ rutas web (sesión + CSRF) — sin cambios     │
│ data: api (dio) · local (SQLCipher)        │ ────────────────────────► │  └ rutas móviles [PROPUESTO]: MobileAuth       │
│ sync (cola op_uuid, workmanager)           │ ◄──── resultado por op ── │     (token + dispositivo), sin CSRF            │
│ scanner (cámara)                           │                           │ Servicios compartidos web + API:               │
│ printing: LabelRenderer ─► LabelPrinterService ─► Transporte Bluetooth  │  InventoryVerificationService [PROPUESTO]       │
│ security (Keystore, plazo offline)         │                           │  InventoryVerification, Asset, QrService,      │
└────────────────────────────────────────────┘                           │  ImageUploadService, Validator, auditoría      │
                    (impresora térmica BT: sin red)                      │ MariaDB db_patrimonio — autoridad única         │
                                                                         └────────────────────────────────────────────────┘
```

**Principios:**
1. El **servidor es la autoridad**: permisos, asignación, estado de la campaña, existencia del bien y aceptación de cada operación.
2. **La app no escribe en MySQL.** Envía operaciones a la API, y la API usa **los mismos modelos y servicios** que la web.
3. **La impresión es independiente** del inventario, la sincronización y la autenticación. Sólo recibe los datos de un bien ya existente.

## 3. Estructura del proyecto Flutter [PROPUESTO]

```
invent_mobile/
├─ lib/
│  ├─ main.dart
│  ├─ app/                     # arranque, go_router, tema, dependencias, configuración por entorno (URL base)
│  ├─ core/                    # errores, logging, reloj del servidor, utilidades
│  ├─ domain/
│  │  ├─ entities/             # Asset, Campaign, Assignment, Verification, DischargeReason, catálogos
│  │  ├─ conditions.dart       # 5 estados: valor interno ⇄ texto (= Asset::CONDITION_OPTIONS; la API los informa)
│  │  └─ usecases/             # login, renovar, descargar campaña, verificar, sincronizar, imprimir
│  ├─ data/
│  │  ├─ api/                  # cliente dio, DTO, mapeo 401/403/409/422, renovación de token
│  │  ├─ local/                # SQLCipher: esquema, migraciones locales, DAO
│  │  └─ repositories/
│  ├─ sync/                    # cola persistente, reintentos con espera creciente, estados, workmanager
│  ├─ scanner/                 # mobile_scanner + interpretación (código o URL antigua …/bienes/ficha/{id})
│  ├─ printing/                # MÓDULO INDEPENDIENTE (§12)
│  │  ├─ label/                # LabelData, LabelLayout50x50, LabelRenderer (widget → mapa de bits 1 bit)
│  │  ├─ qr/                   # matriz QR (paquete qr), nivel M, zona libre de 4 módulos
│  │  ├─ transport/            # BluetoothTransport: buscar, permisos, emparejar, conectar, enviar
│  │  ├─ drivers/              # PrinterDriver por protocolo (ESC/POS | ZPL | TSPL | CPCL): SE IMPLEMENTA CON EL MODELO
│  │  └─ label_printer_service.dart
│  ├─ security/                # almacenamiento seguro, clave de la BD, plazo offline, id de dispositivo
│  └─ presentation/            # login, campañas, lista, escáner, ficha, verificación, pendientes, impresora, ajustes
├─ assets/
│  ├─ images/logo_mono.png     # logo MONOCROMO APROBADO (§11.4); no se genera automáticamente
│  └─ fonts/Poppins-*.ttf      # tipografía de la etiqueta web (licencia OFL)
├─ test/                       # unitarias
└─ integration_test/           # integración con la API de pruebas
```

### Bibliotecas

Restricciones comprobadas en pub.dev el 2026-10-09 contra **Flutter 3.44.4 / Dart 3.12.2**, que son las instaladas. **No se instaló nada.** La compilación real (Gradle/AGP) se confirmará al crear el proyecto [PENDIENTE].

| Necesidad | Paquete | Estado |
|---|---|---|
| **SQLite cifrado** | **`sqflite_sqlcipher` 3.4.1** (2026-08-04; sdk ≥3.9, flutter ≥3.35; Android; misma API que sqflite sobre `sqflite_common`) | Restricciones compatibles. `sqlcipher_flutter_libs` está marcado **«eol»** y se descarta |
| Clave y token en Keystore | `flutter_secure_storage` 11.2.0 | Compatible |
| HTTP | `dio` 5.11.1 | Compatible |
| Conectividad | `connectivity_plus` 7.3.2 | Compatible (indica red, no servidor alcanzable) |
| Segundo plano | `workmanager` 0.10.10 | Compatible |
| Escáner | `mobile_scanner` 7.4.2 | Compatible |
| QR | `qr` 4.0.0 | Compatible |
| Identificadores | `uuid` 4.6.0 | Compatible |
| Estado y navegación | `flutter_riverpod` 3.4.3, `go_router` 18.0.2 | Compatibles |
| Fotos | `image_picker` 1.2.4; raster `image` 4.10.1 | Compatibles |
| Permisos | `permission_handler` 13.0.2 | Compatible |
| Información del equipo | `device_info_plus` 13.3.0 (sólo descriptivo: modelo y versión de Android) | Compatible |
| **Bluetooth** | `print_bluetooth_thermal` 1.2.5 (SPP clásico) **o** `flutter_blue_plus` 2.3.14 (BLE) | **Se elige con el modelo de impresora** |
| Comandos | Según el protocolo (`esc_pos_utils_plus` 2.0.4 si es ESC/POS; ZPL, TSPL y CPCL como texto/bytes propios) | **Se elige con el modelo** |

## 4. Componentes reutilizables del sistema web [EXISTENTE]

| Componente | Ubicación | Uso en la app |
|---|---|---|
| Router y middlewares | `app/Core/Router.php`: `post()` agrega `CsrfMiddleware` a **todo** POST y `RoleMiddleware` si la ruta declara permisos. `AuthMiddleware` revalida en cada petición usuario, estado (0 inactivo; 2 sin `blocked_until` = bloqueo manual), rol y permisos, e inactividad (2700 s) | Las rutas móviles necesitan un `MobileAuthMiddleware` equivalente y que el Router no les exija CSRF (sólo Bearer, sin cookie) |
| Login | `AuthController::loginPost`; `User::findByUsername`, `getPermissions`, `incrementAttempts` (bloqueo de 10 min), `resetAttempts`; bcrypt y re-hash de contraseñas heredadas; mensaje genérico | Extraer la verificación de credenciales a un método reutilizable [PROPUESTO] |
| Permisos | `permissions` / `role_permissions`. Relevantes: `INVENTORY_VIEW` (3 roles), `INVENTORY_EDIT` (Super Administrador, Inventariador), `INVENTORY_DELETE`, `INVENTORY_CREATE`, `ASSET_PRINT` («Imprimir ficha de bienes», 3 roles), **`QR_PRINT`** («Imprimir etiquetas QR», 3 roles, **hoy sin uso en el código**), `QR_GENERATE` | §14 (impresión) |
| Campañas | `InventoryCampaign`: `getActiveCampaign`, `findLocked` (bloqueo compartido al verificar), `getCampaignStats`. Tabla `inventory_campaigns` (UNIQUE `year`, `OPEN`/`CLOSED`) | Estado de la campaña, comprobado en cada operación |
| Verificaciones | `InventoryVerification`: `verify()` (UNIQUE `campaign_id`+`asset_id`; historial `REEMPLAZADA`), `findForUpdate`, **`token()` = `id|verified_at`** (concurrencia → 409), `annul()`, **`universeSql()`**, `getAssetsByCampaign` | Núcleo de la sincronización y de la detección de conflictos |
| Lógica de verificación | `InventoryController::ajaxVerify`: validación (bien no dado de baja, campaña abierta, `found` 0/1, estado, motivo de PARA BAJA, referencias vigentes, longitudes), transacción con bloqueos, evidencia (`ImageUploadService` → `asset_photos` + auditoría), movimientos INVENTARIO (`registerFieldMovements`), auditoría `VERIFY_ASSET`, `QrService::ensureQr` | **Extraer a `InventoryVerificationService`** con el usuario como parámetro (hoy `logAudit` usa `Session::get('user_id')`), sin cambiar el comportamiento web. Red de seguridad: la suite existente [PROPUESTO] |
| Bienes | `Asset`: `CONDITION_OPTIONS`, `CONDITION_LABELS`, `CONDITION_FOR_DISCHARGE`, `findWithRelations`, `findByScan` (código o URL antigua), `findForUpdate` | Ficha, escaneo, etiqueta |
| QR | `QrService::content()` = **código patrimonial tal cual**; `QrEncoder`: modo byte UTF-8, **nivel M**, versiones 1–6, zona libre de 4 módulos | Generación local en la app con el mismo contenido |
| Fotos | `ImageUploadService`: JPG, PNG o WebP; ≤ 5 MB; ≤ 8000 px por lado; re-codificación | Evidencias móviles |
| Catálogos | `discharge_reasons` (activo: `status`=1 y `deleted_at` NULL), `offices`, `responsibles`, `locations`, `asset_categories` | Descarga para uso sin conexión |
| Auditoría | `audit_logs` (`details` JSON validado). `Model::logAudit`, `InventoryController::logAudit` | La API audita igual, con `op_uuid` y `device_id` |
| Movimientos | `movements` (sólo inserción: triggers), `Movement::record`, origen INVENTARIO | Sin cambios |

**Estados [EXISTENTE]** (texto visible → valor interno; definición única `Asset::CONDITION_OPTIONS`):

| Texto | Valor interno |
|---|---|
| BUEN ESTADO | `Bueno` |
| PARA REPARACION | `Para Reparación` |
| MAL ESTADO | `Malo` |
| PARA BAJA | `Para Baja` |
| REGULAR | `Regular` |

**Reglas de la verificación que la app respeta [EXISTENTE]:**
- **Hallado:** actualiza la condición y, si se envían, oficina, responsable, ubicación, categoría y características. Genera movimientos de responsable y ubicación.
- **Faltante:** registra la verificación y **no modifica el bien**; el motivo no se exige.
- **PARA BAJA + hallado:** motivo obligatorio y activo de `discharge_reasons`, guardado en `assets.condition_reason_id`.
  - Con otro estado, el motivo se limpia.
  - **No** toca `archive_reason_id`, los datos de baja ni el estado operativo.
  - **No** da de baja, no archiva y no genera movimientos.
- **Rechazos:** bien DADO DE BAJA, campaña cerrada o estado nuevo fuera de los cinco → 422.
- **Fotos:** son evidencia (`asset_photos`) y nunca sustituyen la foto principal.

## 5. Modelo de datos local (SQLCipher) [PROPUESTO]

| Tabla | Contenido |
|---|---|
| `session_info` | user_id, username, full_name, permisos, `device_uuid`, `last_online_auth_at` (hora del **servidor**), `offline_deadline_at` (= +7 días), `server_time_offset` |
| `campaigns` | id, year, title, status, start_date, end_date, `assignment_id`, alcance de la asignación, `downloaded_at` |
| `assets` | id, custom_code (UNIQUE), type, category_id, brand, model, serial_number, characteristics, office_id, location_id, responsible_id, asset_status, condition_reason_id, operational_status, entry_date, `server_updated_at` |
| `asset_codes_index` | custom_code, asset_id, operational_status, `in_scope` (si pertenece a la asignación). Índice de **todo el padrón**, que permite distinguir sin conexión «no asignado o no descargado» de «inexistente en lo descargado» |
| `verifications_server` | asset_id, found, asset_status, verified_at, verified_by_name, `verification_token` |
| Catálogos | `offices`, `locations`, `responsibles`, `asset_categories`, `discharge_reasons` (sólo activos) |
| `pending_operations` | `op_uuid` (PK v4), type (`VERIFY` / `PRINT_EVENT`), campaign_id, asset_id, payload JSON, `base_verification_token`, `base_asset_updated_at`, created_at (hora del dispositivo, informativa), `status`, `attempts`, `next_retry_at`, `last_error`, `server_result` JSON |
| `pending_photos` | `photo_uuid` (PK), op_uuid, ruta local cifrada, tamaño, `status` (máximo 3 por op_uuid) |
| `print_log` | `print_uuid`, asset_id, custom_code, impresora, fecha, resultado (`ENVIADO` / `ERROR` / `CONFIRMADO_POR_IMPRESORA`), sincronizado |
| `printer_settings` | impresora autorizada (dirección, nombre), protocolo, dpi, calibración |

**Estados de una operación:**
- `PENDIENTE` → `ENVIANDO` → **`SINCRONIZADA`** (aceptada por el servidor);
- o **`CONFLICTO`** (409);
- o **`RECHAZADA`** (403 o 422, definitiva).

**Las operaciones no se borran** hasta tener un resultado definitivo del servidor. Las rechazadas y en conflicto permanecen visibles y nunca se muestran como sincronizadas.

## 6. Endpoints

### 6.1 EXISTENTES

Web, con sesión y CSRF: **no utilizables por la app**.

| Método y ruta | Controlador | Permiso |
|---|---|---|
| POST `/login`, POST `/logout` | `AuthController` | — / sesión |
| GET `/api/inventario/buscar-bien` | `InventoryController@ajaxScanSearch` | `INVENTORY_VIEW` |
| POST `/api/inventario/verificar` | `@ajaxVerify` | `INVENTORY_EDIT` |
| POST `/api/inventario/revertir` | `@ajaxRevert` | `INVENTORY_DELETE` |
| GET, POST `/api/inventario/datatable` | `@ajaxDatatable` | `INVENTORY_VIEW` |
| POST `/api/inventario/campana/{crear, actualizar/{id}, cerrar/{id}, seleccionar/{id}}` | campañas | `INVENTORY_CREATE` / `INVENTORY_VIEW` |
| GET `/bienes/etiqueta/{id}` | `AssetController@label` → `assets/label.php` | `ASSET_PRINT` |
| GET `/api/bienes/buscar-por-codigo` | `AssetController@ajaxGetIdByCode` | `ASSET_VIEW` |

### 6.2 PROPUESTOS

Prefijo `/api/mobile/v1`, JSON, `Authorization: Bearer`, sin CSRF. **Nada implementado.** Cada ruta se integrará con los modelos y servicios reales; no habrá lógica paralela.

| Método y ruta | Función | Autorización (servidor, en cada petición) |
|---|---|---|
| POST `/auth/login` | Usuario, contraseña y `device_uuid` → token de acceso + token de renovación (reglas de `loginPost`). Registra o actualiza el dispositivo | Credenciales; dispositivo no revocado |
| POST `/auth/refresh` | Renueva el acceso y **reinicia el plazo offline de 7 días** | Token de renovación válido; usuario activo; dispositivo no revocado |
| POST `/auth/logout` | Revoca los tokens del dispositivo | Token |
| GET `/me` | Usuario, permisos vigentes, hora del servidor, catálogo de estados (texto ⇄ valor) | Token |
| GET `/devices` · POST `/devices/{uuid}/revoke` | Listar y revocar dispositivos: los del propio usuario, o los de cualquiera si se tiene el permiso de administración | Token + regla §10 |
| GET `/campaigns` | **Campañas asignadas** al usuario y abiertas, con su alcance | `INVENTORY_VIEW` + asignación |
| GET `/campaigns/{id}/assets?updated_since=&page=` | Bienes de la asignación (`universeSql` ∩ alcance), campos físicos, `updated_at` | `INVENTORY_VIEW` + asignación vigente |
| GET `/campaigns/{id}/verifications` | Verificaciones vigentes y su `token()` | idem |
| GET `/asset-codes` | Índice del padrón (código, id, estado operativo, si está en el alcance) | `INVENTORY_VIEW` |
| GET `/catalogs` | Oficinas, ubicaciones, responsables, categorías y motivos de baja activos | `INVENTORY_VIEW` |
| GET `/assets/lookup?code=` | Existencia real y si el bien está en el alcance del usuario (`Asset::findByScan`) | `INVENTORY_VIEW` |
| POST `/sync/operations` | Lote de operaciones (`op_uuid`). **Un resultado por operación** | `INVENTORY_EDIT` + asignación + campaña abierta + dispositivo vigente |
| GET `/sync/operations/{op_uuid}` | Resultado de una operación (recuperación tras un corte) | Token (sólo las propias) |
| POST `/sync/operations/{op_uuid}/photos` | Evidencia (multipart, `photo_uuid`), máximo 3 por operación aceptada | `INVENTORY_EDIT` |
| POST `/print-events` | Eventos de impresión, por lotes y en diferido | `QR_PRINT` (§14) |
| GET `/assets/{id}/label-data` | Datos de la etiqueta (código, oficina, bien, marca, modelo, serie, fecha de registro, año de la campaña) | `QR_PRINT` |

## 7. Campañas asignadas

**[EXISTENTE] — situación actual:**
- `inventory_campaigns` no tiene ninguna relación con usuarios, oficinas ni conjuntos de bienes.
- La campaña abierta (una por año) es el universo de `universeSql()`: padrón operativo ACTIVO y ARCHIVADO.
- Cualquier usuario con `INVENTORY_EDIT` puede verificar cualquier bien. Eso es **disponibilidad**, no asignación.

**[PROPUESTO] — migración aditiva futura, no ejecutada:**

```
inventory_campaign_assignments
  id PK · campaign_id FK→inventory_campaigns · user_id FK→users
  scope_type ENUM('TODO','OFICINA','UBICACION','LISTA') · scope_id NULL (office_id o location_id)
  assigned_by FK→users · assigned_at · revoked_at NULL · revoked_by NULL · notes
  UNIQUE (campaign_id, user_id, scope_type, scope_id)
inventory_campaign_assignment_assets      -- sólo para scope_type = 'LISTA'
  assignment_id FK · asset_id FK→assets · UNIQUE (assignment_id, asset_id)
```

- **Alcance del usuario en la campaña:** la unión de sus asignaciones vigentes, intersectada con `universeSql()`.
- **Gestión:** en la web, con `INVENTORY_CREATE` (pantalla nueva [PROPUESTO]).
- **La web sigue como hoy:** sin asignación sigue verificando con `INVENTORY_EDIT`. La asignación **sólo restringe la app**, salvo que se decida extenderla.

**[PENDIENTE DE DECISIÓN]:**
- **Bienes sin oficina o sin ubicación** (124 sin oficina y 98 sin ubicación en la real) quedan fuera de los alcances OFICINA y UBICACION. Se propone asignarlos con TODO o LISTA.
- **Asignaciones solapadas:** dos trabajadores con el mismo bien. Lo resuelven los conflictos de la §9.

## 8. Flujos sin conexión

### 8.1 Descarga

1. Login en línea → tokens; se registran `last_online_auth_at` y `offline_deadline_at`.
2. `GET /campaigns`: sólo las asignadas y abiertas.
3. Por campaña: bienes del alcance (paginado; 720 como máximo hoy), verificaciones, `asset-codes` y catálogos.
4. Todo se guarda en SQLCipher en una transacción. Las recargas son incrementales (`updated_since`).
5. El trabajo sin conexión se habilita **sólo** con una descarga completa y vigente.

### 8.2 Verificación

1. **Escaneo:** el contenido es el código patrimonial. También se acepta la URL antigua `…/bienes/ficha/{id}`.
2. **Búsqueda local:**
   - **Bien del alcance descargado:** ficha y estado en la campaña.
   - **Código en el índice, pero fuera del alcance o dado de baja:** «existe, pero no le corresponde verificarlo». No se permite.
   - **Código en ningún índice:** **no se declara inexistente**.
     - Con conexión: `GET /assets/lookup` decide.
     - Sin conexión: «no está en los datos descargados; confirmar con conexión».
   - **Nunca** se crea un bien ni un código.
3. **Formulario:**
   - Hallado o Faltante.
   - 5 estados.
   - PARA BAJA → motivo activo, obligatorio si fue hallado.
   - Oficina, responsable, ubicación, categoría, características.
   - Observaciones.
   - **Hasta 3 fotos opcionales.**
4. **Guardar:** se crea una operación `op_uuid` en estado `PENDIENTE` y se ve como «verificado, pendiente de sincronizar».
5. **Pantalla «Pendientes»:** estado, error o conflicto por operación; reintento manual.
6. **Imprimir** la etiqueta del bien (§12), también sin conexión.

### 8.3 Plazo sin conexión

- Pasados **7 días** desde `last_online_auth_at` sin un `refresh` en línea, la app **bloquea la verificación y la impresión**.
- **Conserva las pendientes cifradas.** Sólo permite iniciar sesión o renovar en línea y sincronizar.

## 9. Sincronización y prevención de duplicados [PROPUESTO]

**Tabla nueva** (migración aditiva futura): `mobile_sync_operations`.
- `op_uuid` CHAR(36) **UNIQUE**, `user_id`, `device_id`, `campaign_id`, `asset_id`;
- `payload_hash`;
- `status` (`SINCRONIZADA` | `CONFLICTO` | `RECHAZADA`), `http_code`, `error_code`, `result_json`;
- `verification_id`, `received_at`, `processed_at`.

**Procesamiento de una operación:**
1. **Si el `op_uuid` ya existe**, se devuelve el resultado guardado **sin aplicar nada**. Así se evitan verificaciones, movimientos y auditorías duplicados ante reenvíos.
   - Si el `payload_hash` difiere, la operación se rechaza como reutilización indebida del `op_uuid`.
2. **Comprobaciones:**
   - token y dispositivo vigentes;
   - permiso `INVENTORY_EDIT` actual;
   - asignación vigente y bien dentro del alcance;
   - campaña abierta;
   - bien no dado de baja.
3. **Conflictos:**

   | Situación | Detección | Resultado |
   |---|---|---|
   | El bien fue verificado después de la descarga (otro usuario, otro dispositivo o la web) | `base_verification_token` ≠ `token()` vigente (**mecanismo existente**, 409) | `CONFLICTO`, con la verificación del servidor |
   | El bien cambió en la web y la operación modifica campos que también cambiaron | `base_asset_updated_at` ≠ `assets.updated_at` | `CONFLICTO`, con los valores del servidor; **no se aplica nada** |

4. Validación y registro con **`InventoryVerificationService`**: la misma lógica que la web.
5. **La operación y su verificación se guardan en la misma transacción.** Si falla, no queda rastro y el reintento es seguro.

**Lote:**
- la respuesta trae un resultado por `op_uuid`, así que un fallo no afecta a las demás;
- tras un corte, el cliente reenvía o consulta `GET /sync/operations/{op_uuid}`.

**Fotos:**
- cada foto lleva su `photo_uuid` (UNIQUE en una tabla propuesta `mobile_sync_photos`) y se sube **después** de que la operación sea aceptada, con reintento propio;
- no condicionan la verificación;
- se guardan como `asset_photos` (evidencia).

**Reloj:**
- la fecha oficial es la del servidor (`verified_at = NOW()`);
- la del dispositivo es informativa y se guarda en `details`.

**Conflicto, decisión del usuario:**
- reenviar con una base nueva (nuevo `op_uuid`); o
- descartar, que exige confirmación y queda registrado.

## 10. Seguridad

| Tema | Diseño |
|---|---|
| Transporte | API REST autenticada; **sin conexión directa a MySQL**; **HTTPS obligatorio** en producción (requisito pendiente de la Fase 16). HTTP local sólo en la compilación de depuración, con `network_security_config` limitado |
| Credenciales | La contraseña **no se guarda** nunca en el teléfono |
| Tokens [DECIDIDO: separados] | **Acceso:** vida corta, 60 min [PROPUESTO]. **Renovación:** rotativo; cada uso emite uno nuevo e invalida el anterior; vida máxima de 7 días [PROPUESTO]. En el servidor sólo se guarda su **hash** (SHA-256), en una tabla nueva `api_tokens` (user_id, device_id, tipo, hash, expires_at, revoked_at, last_used_at) |
| Almacenamiento seguro | Tokens y **clave de la BD SQLCipher** en `flutter_secure_storage`, respaldado por **Android Keystore**. La clave es aleatoria de 256 bits, generada en el dispositivo y nunca enviada |
| BD local | **SQLCipher** (`sqflite_sqlcipher`). Las fotos pendientes se guardan cifradas o en el almacenamiento privado de la app y se borran al ser aceptadas |
| Plazo offline [DECIDIDO: 7 días] | Se cuenta desde la **última autenticación en línea válida** (login o refresh), con la hora del servidor. Para no depender del reloj del teléfono, se guarda también el tiempo transcurrido desde el arranque (`elapsedRealtime`). Un reinicio se trata con el criterio más restrictivo |
| Dispositivo | `device_uuid` aleatorio generado en la instalación (no un identificador de hardware), guardado en el Keystore. Se registra en una tabla nueva `mobile_devices` (uuid, user_id, nombre, modelo, android_version, app_version, registered_at, last_seen_at, revoked_at, revoked_by, revoke_reason) |
| Revocación | Un dispositivo se revoca desde la web o la API (el dueño, o un administrador con permiso; ver más abajo). Se invalidan **todos** sus tokens. **Se aplica en el siguiente contacto con el servidor**: una operación o un refresh responde 401 `DEVICE_REVOKED`, y la app bloquea su uso y borra la BD local y la clave |
| **Limitación** | Un dispositivo **sin conexión no puede ser revocado al instante**. Puede seguir verificando e imprimiendo localmente hasta que venza su plazo de 7 días. **Nada de lo que haga llega al servidor**: sus operaciones serán rechazadas. **No se promete revocación inmediata sin conexión** |
| Operaciones pendientes | Cifradas en SQLCipher. Si la sesión vence, se conservan y se envían tras volver a autenticarse. Si el servidor las rechaza (campaña cerrada, asignación o permiso retirados, dispositivo revocado), quedan **RECHAZADAS** con su motivo, visibles y **nunca** marcadas como sincronizadas |
| Cierre de sesión | Advierte de las pendientes y no las borra sin confirmación expresa, que queda registrada |
| Permisos | Revalidados en **cada** endpoint (como `AuthMiddleware`): usuario activo, no eliminado, sin bloqueo manual, permisos del rol, asignación, estado de la campaña |
| Auditoría | Cada operación aceptada audita `VERIFY_ASSET`, como la web (usuario, IP, `user_agent` con app y versión, antes y después), con `op_uuid` y `device_uuid`. También se auditan login, refresh, logout, revocación y eventos de impresión |
| Permiso de revocación | Revocar dispositivos ajenos se propone con el permiso existente `USER_EDIT` (administración de usuarios), **sin crear ni alterar permisos**. Los propios, cualquier usuario autenticado |

## 11. Formato de etiqueta

### 11.1 Etiqueta web real [EXISTENTE] (no se modifica)

- **Plantilla:** `app/Views/assets/label.php`.
- **Controlador:** `AssetController::label`: `findWithRelations`, `QrService::ensureQr`, `year` 2000–2100 (por defecto el actual), `print=true` → `window.print()`.
- **Ruta:** `GET /bienes/etiqueta/{id}`, permiso `ASSET_PRINT`. El inventario la abre con `?print=true&year={año de la campaña}` (`InventoryController`, ~línea 915).

| Elemento | Especificación real (px CSS ≈ 0,2646 mm) |
|---|---|
| Hoja | **80 × 50 mm**, `@page { size: 80mm 50mm; margin: 0 }`; borde negro de 3 px (2,5 px al imprimir), radio 8 px, relleno 8/10/8/14 px |
| Franja izquierda | Barra negra vertical de 6 px (4 px al imprimir) |
| Cabecera | Logo 40 × 40 px (`contain`) + «EPS RIOJA S.A.» (10,5 px, 700) / «CONTROL PATRIMONIAL» (6 px, 700, mayúsculas) |
| Código | `custom_code`, 19 px, 700, subrayado de 2 px |
| Datos (8 px) | «**Oficina:** office_name \| Sin Asignar», «**Bien:** type \| Sin Denominación», «**Marca-Mod:** brand \| S/M - model \| S/M», «**Serie:** serial_number \| S/N» |
| Pie | «PROPIEDAD DE EPS RIOJA S.A.» (6,5 px, 700) |
| Columna derecha (28 mm, separada por línea discontinua de 1,5 px) | «AÑO: {año}» (8,5 px, 700, **blanco sobre negro**), **QR en un recuadro de 23 × 23 mm** (borde de 2 px, radio 6 px), «F. Reg: dd/mm/aaaa» (7,5 px, 700; `entry_date` o la fecha actual) |
| Tipografía | **Poppins** (Google Fonts) |
| Logo | `public/assets/logo.png`: 741 × 465 px, **ilustración en escala de grises con degradados** (mascota «Gotita») |
| QR | `QrService::content()` = **código patrimonial**; `QrEncoder` nivel **M**, modo byte, zona libre de 4 módulos |
| Desbordes | El contenedor tiene `overflow: hidden`: un nombre de bien muy largo **queda cortado** también en la web |

### 11.2 Adaptación a 50 × 50 mm [PROPUESTO; requiere aprobación visual y prueba física]

**Misma identidad y mismos elementos, sin datos nuevos.** El alto (50 mm) es igual al de la web; sólo se reorganiza el ancho (80 → 50 mm). Cuadrícula en mm sobre los **50 × 50 imprimibles**:

```
┌─┬────────────────────────────────────────────┐  borde 0,7 · franja izquierda 1,2 · relleno interior 1,5
│█│ [LOGO] EPS RIOJA S.A.        ┌───────────┐ │  fila superior (≈19,5 mm):
│█│ 10×6,3 CONTROL PATRIMONIAL   │           │ │   · izquierda (≈22 mm): logo + textos de cabecera,
│█│ ┌──────────────┐             │    QR     │ │     insignia «AÑO: aaaa» (blanco sobre negro)
│█│ │  AÑO: 2026   │             │ ~18×18 mm │ │   · derecha: QR con su recuadro (borde 2 px), separado
│█│ └──────────────┘             │           │ │     por la línea discontinua de la web (vertical)
│█│                              └───────────┘ │
│█│ 010010012                                  │  código: 5,0 mm (19 px web), negrita, subrayado de 2 px,
│█│ ════════════════════════════════════════   │  ancho completo (≈ 27 mm para 9 caracteres)
│█│ Oficina: ……………………………………………                 │  datos a ancho completo (≈ 44,5 mm), 8 px web ≈ 2,1 mm:
│█│ Bien: …………………………………………… (hasta 4 líneas)  │  hasta 4 líneas para «Bien» (135 caracteres = máximo real)
│█│ Marca-Mod: ……………   Serie: ……………          │
│█│ PROPIEDAD DE EPS RIOJA S.A.  F. Reg: dd/mm/aaaa│  pie: los dos textos del pie y la fecha, como en la web
└─┴────────────────────────────────────────────┘
```

**Presupuesto vertical aproximado:**

| Zona | Alto |
|---|---|
| Fila superior | 19,5 mm |
| Código | 6,5 mm |
| Datos | 4 + 4 líneas × 2,5 mm ≈ 15–17,5 mm |
| Pie | 2,5 mm |
| Márgenes | ≈ 4,4 mm |

- **Total:** ≈ 48–50 mm. Cabe dentro de 50 mm **sin escalar**, con poco margen. Por eso es obligatoria la **verificación física** [PENDIENTE FÍSICO].
- **Tamaños:** se conservan los de la web en mm. Si en la prueba el nombre más largo (135 caracteres) no entra en 4 líneas, **no se reduce el QR ni se deforma nada**. Se documenta el caso y se decide (por ejemplo, 5 líneas reduciendo el interlineado). Los cortes de texto actuales de la web no se agravan.
- **Textos:** idénticos a la web, incluidos «Sin Asignar», «Sin Denominación», «S/M» y «S/N».

### 11.3 QR en la etiqueta móvil

- **Contenido:** el **mismo** que la web, `custom_code` tal cual.
- **Codificación:** nivel M, modo byte.
- **Tamaño:** los 720 códigos (9 caracteres) entran en la **versión 1**: 21 módulos + 4 de zona libre por lado = **29 módulos**.
- **Puntos por módulo (siempre enteros, sin deformar):**

  | Resolución | Puntos por módulo | Lado del QR | Lado del módulo |
  |---|---|---|---|
  | 203 dpi (8 puntos/mm) | 5 | 145 puntos = **18,1 mm** | 0,63 mm |
  | 300 dpi (11,8 puntos/mm) | 7 | 203 puntos = **17,2 mm** | 0,59 mm |

- **Mínimo de diseño:** 0,5 mm por módulo. Códigos de hasta 50 caracteres (versiones superiores) siguen la misma regla de enteros.
- **Zona libre de 4 módulos siempre en blanco.** El recuadro de la web se dibuja **fuera** de ella.
- **El dibujo puede diferir del web** (máscara elegida por otra biblioteca): está aceptado. La legibilidad se comprueba con la app y con la web [PENDIENTE FÍSICO].

### 11.4 Logo monocromo

**Prueba de viabilidad realizada** (fuera del proyecto, en una carpeta temporal): conversión automática del logo oficial a 1 bit, a 85 puntos (203 dpi) y 125 puntos (300 dpi).

| Método | Resultado |
|---|---|
| **Umbral** | Pierde la cara y vuelve negro el cuerpo |
| **Tramado** (Floyd–Steinberg) | Conserva la forma, pero queda granulado. Mejor a 300 dpi que a 203 dpi |

- **Ninguno equivale al original.** Se descarta la conversión automática.
- **Requisito:** EPS RIOJA debe aprobar una **versión monocroma de línea** del logo (sin degradados, trazo de al menos 0,25 mm) en PNG o SVG de alta resolución.
- La app la incluirá como recurso (`logo_mono.png`). **No se inventa ni se redibuja el logo sin aprobación** [PENDIENTE DE DECISIÓN].

## 12. Módulo de impresión Bluetooth [PROPUESTO]

**Interfaces** (independientes del inventario, la sincronización y la autenticación):

```dart
abstract class LabelRenderer {             // diseño → imagen 1 bit (sin red)
  Future<MonoBitmap> render(LabelData data, PrinterProfile profile); // 50×50 mm a profile.dpi, sin escalar
}
abstract class BluetoothTransport {        // medio físico
  Future<PermissionResult> ensurePermissions();   // Android 12+: BLUETOOTH_SCAN, BLUETOOTH_CONNECT; ≤11: ubicación
  Stream<FoundPrinter> discover();                // dispositivos visibles / emparejados
  Future<void> connect(PrinterAddress a);  Future<void> disconnect();
  Stream<ConnectionState> state();
  Future<void> write(Uint8List bytes);
}
abstract class PrinterDriver {             // lenguaje de la impresora: se implementa CON EL MODELO
  Uint8List buildJob(MonoBitmap label, PrinterProfile profile, {int copies = 1});
  Future<PrinterStatus?> queryStatus(BluetoothTransport t); // null si el equipo no informa estado
}
class LabelPrinterService {                // orquesta: permisos → conexión → render → job → envío → resultado
  Future<PrintResult> printAsset(LabelData data);  // ENVIADO | CONFIRMADO_POR_IMPRESORA | ERROR(motivo)
  Future<PrintResult> retry(String printUuid);
}
```

**Cómo funciona:**
- **Dibujo:** la etiqueta se dibuja una sola vez como imagen de 1 bit a la resolución de la impresora (203 dpi = **400 × 400 puntos**; 300 dpi ≈ **591 × 591**) y se envía como imagen:

  | Protocolo | Comando de imagen |
  |---|---|
  | ESC/POS | `GS v 0` |
  | ZPL | `^GF` |
  | TSPL | `BITMAP` |
  | CPCL | `EG` |

  Así el formato es idéntico sin importar el protocolo. **No se elige el protocolo** hasta conocer el modelo.
- **Permisos:**
  - Android 12+: `BLUETOOTH_SCAN` (con `neverForLocation`) y `BLUETOOTH_CONNECT`;
  - Android ≤ 11: `BLUETOOTH`, `BLUETOOTH_ADMIN` y `ACCESS_FINE_LOCATION`.
  - Se solicitan **en el momento de usar** la impresión.
- **Impresora autorizada:**
  - se empareja desde los ajustes de Android o la app;
  - la app guarda la impresora elegida y sólo envía a ella, con un aviso si cambia;
  - una lista blanca central de impresoras es opcional [PENDIENTE DE DECISIÓN].
- **Resultado:**
  - `ENVIADO` cuando el transporte confirma el envío de los bytes;
  - `CONFIRMADO_POR_IMPRESORA` **sólo** si el modelo informa estado (fin de trabajo, papel o tapa) y lo confirma;
  - **la app no dirá «impreso» si sólo se envió**;
  - los errores (sin conexión, sin papel o tapa abierta si el equipo los informa, tiempo agotado) permiten **reintentar**.
- **Sin internet:** con los datos del bien, la plantilla, el logo monocromo y la impresora emparejada.
- **Calibración:** detección del espacio entre etiquetas o de la marca negra y alineación, según el modelo. Se guarda en `printer_settings`.
- **Validación:** **nada de la impresión se considera funcional sin una prueba con la impresora física** [PENDIENTE FÍSICO].

## 13. Requisitos de compra de la impresora [DECIDIDO como criterio de aceptación]

| Requisito | Detalle | Cómo se comprueba antes de aprobar |
|---|---|---|
| Tipo | Térmica directa (o transferencia) **portátil de etiquetas**, no de recibos | Ficha técnica |
| Medio | Admite **etiquetas troqueladas de 50 × 50 mm** (con espacio entre etiquetas o marca negra) y su calibración | Ficha y prueba con el rollo real |
| **Área imprimible** | **Ancho de impresión ≥ 50 mm** (por ejemplo, cabezal de 2" = 48 mm **no sirve**; buscar ≥ 54 mm, como 2,2" a 3") y **largo de etiqueta ajustable a 50 mm**, sin zonas no imprimibles que invadan los 50 × 50 mm | Ficha («print width», «max print width», «non-printable area») y prueba física con una plantilla de borde a borde |
| Resolución | **≥ 203 dpi**; se recomienda 300 dpi (mejor QR y logo) | Ficha |
| Conexión | **Bluetooth compatible con Android** (SPP clásico o BLE, especificado), sin necesidad de una app propietaria para imprimir | Ficha y prueba con un teléfono Android de la institución |
| **Protocolo documentado** | ESC/POS, ZPL, TSPL o CPCL, **con manual de comandos público**, incluido el comando de imagen (raster o bitmap) y, de preferencia, la consulta de estado | Manual del fabricante |
| QR | Imprime la imagen 1 bit sin re-escalar | Prueba de lectura con la app y con la web |
| Consumibles | Disponibilidad local de **rollos 50 × 50 mm** compatibles (núcleo y diámetro admitidos), y de cinta si es de transferencia | Proveedor |
| Batería y uso en campo | Autonomía para una jornada; resistencia y clip | Ficha |
| Soporte | Garantía y servicio técnico en el país | Proveedor |

**Si un modelo no alcanza los 50 × 50 mm imprimibles, se rechaza.** No se recorta información, no se escala la etiqueta y no se deforma el QR.

## 14. Fotos de evidencia y permiso de impresión

**Fotos [DECIDIDO + PROPUESTO]:**
- **Opcionales, hasta 3 por verificación.**
- Se comprimen en el teléfono a JPEG por debajo de 5 MB (límite de `ImageUploadService`) y se suben tras aceptarse la operación, con `photo_uuid` idempotente.
- Se guardan como `asset_photos` (evidencia). **Nunca** sustituyen la `main_photo`.
- El servidor rechaza una cuarta foto para la misma operación.

**Permiso de impresión:**
- **[EXISTENTE]** El permiso **`QR_PRINT`** («Imprimir etiquetas QR») ya existe y lo tienen los 3 roles. **Hoy no lo usa ningún código** (la web usa `ASSET_PRINT` para su ruta de etiqueta).
- **[PROPUESTO]** La app y `/assets/{id}/label-data` exigen **`QR_PRINT`** y, además, que el bien esté en el alcance del usuario. Así se usa un permiso específico **sin crear ni alterar permisos ni sus asignaciones**.
  - Si se quiere restringir la impresión a quienes inventarían, basta con retirar `QR_PRINT` del rol Consulta, por decisión administrativa.

**Eventos de impresión:**
- se guardan localmente (`print_log`) y se sincronizan después (`POST /print-events`, idempotente por `print_uuid`) para auditoría;
- registran `ENVIADO` o `CONFIRMADO_POR_IMPRESORA` **tal cual**, sin afirmar una impresión que la impresora no confirmó.

## 15. Riesgos y limitaciones

1. **Asignación inexistente:** sin la migración de la §7, la app no puede trabajar por campañas asignadas.
2. **Refactor de `ajaxVerify`:** debe conservar el comportamiento web. La suite (955 pruebas) es la red de seguridad.
3. **Excepción de CSRF:** acotada a `/api/mobile/v1` y sólo con Bearer.
4. **Revocación sin conexión:** no es instantánea; está limitada por el plazo de 7 días (§10).
5. **Reloj del teléfono manipulable:** mitigado con la hora del servidor y el tiempo desde el arranque; no se elimina por completo.
6. **Etiqueta de 50 × 50:** presupuesto vertical justo; el nombre más largo puede requerir una decisión; depende de la impresora (§11.2, §13).
7. **Logo:** sin una versión monocroma aprobada, la etiqueta no reproduce la identidad con calidad (§11.4).
8. **Bluetooth:**
   - el comportamiento varía por fabricante;
   - muchas impresoras **no confirman** la impresión;
   - en algunas, la conexión SPP requiere emparejamiento previo.
9. **HTTPS y despliegue:** requisitos de producción pendientes de la Fase 16 (HTTPS, usuario de base de datos dedicado).
10. **Entorno de desarrollo:**
    - las **licencias del SDK de Android no están aceptadas** (`flutter doctor --android-licenses`);
    - no se verificaron los dispositivos conectados;
    - la compilación real con `sqflite_sqlcipher` está pendiente.

## 16. Secuencia de implementación (siguientes etapas)

1. **Decisiones pendientes** (§18).
2. **Backend, sin cambiar la web:**
   - `InventoryVerificationService` y la verificación de credenciales extraídas;
   - suite completa en verde.
3. **Migraciones aditivas**, con respaldo y primero en la copia: `mobile_devices`, `api_tokens`, `mobile_sync_operations`, `mobile_sync_photos`, `inventory_campaign_assignments`, `inventory_campaign_assignment_assets` y, si se decide, la tabla de eventos de impresión.
4. **API** `/api/mobile/v1` con pruebas automatizadas propias contra `db_patrimonio_test`. Pantalla web de asignaciones.
5. **Flutter:**
   - proyecto y compilación con SQLCipher;
   - login, dispositivo y plazo offline;
   - descarga;
   - escáner;
   - verificación;
   - cola;
   - pendientes.
6. **Etiqueta:** `LabelRenderer` 50 × 50 con el logo aprobado; comparación visual con la web.
7. **Con el modelo de impresora:** `BluetoothTransport` y `PrinterDriver`; calibración; pruebas físicas.
8. **Piloto en campo** con dos dispositivos sobre la copia de pruebas.

## 17. Pruebas y criterios de aceptación

| Prueba | Tipo |
|---|---|
| API: login, refresh, logout; token vencido o revocado; dispositivo revocado; usuario desactivado o bloqueado | **Automatizada** (PHP, contra `db_patrimonio_test`) |
| Descarga de campañas **asignadas** (TODO, OFICINA, UBICACION, LISTA); un usuario sin asignación no descarga | **Automatizada** |
| Sincronización: reenvío del mismo `op_uuid` sin duplicar verificación, movimientos ni auditoría; lote parcial; `payload_hash` distinto | **Automatizada** |
| Conflictos: token de verificación y `updated_at`; campaña cerrada; asignación o permiso retirados → `RECHAZADA` | **Automatizada** |
| PARA BAJA sin motivo, con motivo inactivo y válido; Faltante; código inexistente; bien dado de baja; 4.ª foto rechazada | **Automatizada** |
| Regresión web tras el refactor: suite existente (`inventory_test`, `inventory_campaign_test`, `fase15_*`, `fase10_ajuste_test`, `fase11_modelo_fisico_test`, `movement_history_test`, `upload_test`, `auth_test`, `authz_test`, `db_integrity_test`…) | **Automatizada** |
| App: mapeo de estados; cola y estados de operación; plazo de 7 días; decisión de conflictos | **Automatizada** (unitarias Flutter) |
| Verificación sin conexión (modo avión); **reinicio de la app y del teléfono con pendientes**; corte en mitad de un lote | **Integración** + **física** (dispositivo) |
| Escaneo de QR reales del padrón y de etiquetas antiguas con URL; baja luz | **Física** |
| Impresión Bluetooth: permisos, búsqueda, conexión, envío, reintento; **corte de Bluetooth durante la impresión** | **Física** (impresora real) |
| **Etiqueta medida físicamente: 50 × 50 mm**, sin recortes ni escalado; el contenido completo dentro del área imprimible | **Física** |
| Legibilidad del QR impreso con la app **y con el escáner de la web** (`/inventario`) | **Física** |
| Fidelidad con la etiqueta web (elementos, textos, distribución) y **logo monocromo** legible | **Física** + revisión visual |
| Almacenamiento: BD local cifrada; sin contraseña; tokens en el Keystore | **Comprobación técnica en el dispositivo** |
| Revisión de código del refactor y de la API | **Comprobación de código** |

**Criterio de aceptación para uso en campo:** todas las pruebas automatizadas en verde y todas las **físicas** aprobadas con el modelo de impresora y los teléfonos definitivos.

## 18. Decisiones pendientes

1. **Modelo de impresora** que cumpla la §13. **Bloquea** el driver y el transporte.
2. **Logo monocromo de línea** aprobado por EPS RIOJA (§11.4).
3. **Aprobación visual** de la distribución 50 × 50 (§11.2) y tratamiento del nombre de bien más largo si no cabe en 4 líneas.
4. **Asignaciones:**
   - alcances habilitados (TODO, OFICINA, UBICACION, LISTA);
   - tratamiento de los bienes sin oficina o sin ubicación;
   - si la web también debe respetar la asignación.
5. **Vida exacta de los tokens** (propuesta: acceso 60 min; renovación rotativa de 7 días).
6. **Lista blanca central de impresoras** (opcional).
7. **Tabla de eventos de impresión** en el servidor o sólo en la auditoría.
8. **Retirar `QR_PRINT` del rol Consulta**, si la impresión debe limitarse a quienes inventarían.
9. **URL y certificado del servidor de producción** (requisitos de la Fase 16).

## Anexo · Decisiones implementadas en la Fase 3 (2026-10-09)

Detalle en `docs/INVENT_MOBILE_FASE3_IMPLEMENTACION.md`. Donde este anexo difiere de las secciones anteriores, rige el anexo.

| Tema | Decisión implementada |
|---|---|
| Gestión de asignaciones (§7) | Pantalla web `/inventario/asignaciones`. Consulta: `INVENTORY_VIEW`; crear, modificar, reemplazar y revocar: `INVENTORY_CREATE`. Nada se borra: modificar en el registro (`updated_by`/`updated_at`) o reemplazar (revoca con motivo y crea otra) |
| Alcance CAMPANA (§7) | Sólo con confirmación expresa y una nota con la autorización (también CHECK en la 015). El alcance se llama `CAMPANA` (no `TODO`) |
| Tablas del servidor (§9) | `mobile_sync_operations` y `mobile_sync_photos` en la migración 015 |
| Cola local (§5) | Tabla `sync_queue` con estados `PENDIENTE_SINCRONIZACION`, `SINCRONIZADA`, `CONFLICTO`, `RECHAZADA` (sin estado `ENVIANDO`: una operación sin respuesta válida sigue pendiente). Fotos en `sync_photos` como BLOB dentro de SQLCipher |
| Autorización de lo registrado sin conexión (§10) | Se valida contra la autorización VIGENTE al sincronizar: si la asignación fue revocada, el bien salió del alcance, la campaña se cerró o se retiró el permiso, la operación se rechaza y queda visible como RECHAZADA |
| Conflicto por cambio del bien (§9) | Se comparan sólo los campos que la operación modifica contra su valor al descargar (`base_asset`), no la versión completa: un cambio ajeno a esos campos no genera conflicto |
| Índice del padrón (§5, §8.2) | Sustituido por `GET /campaigns/{id}/lookup` (en línea). Sin conexión no se declara inexistente un código no descargado |
| Lógica de verificación (§4) | Extraída a `InventoryVerificationService`, usada por la web y la API sin cambiar el comportamiento web |
| Prefijo de la API (§6.2) | `/api/mobile` (sin `/v1`) |
