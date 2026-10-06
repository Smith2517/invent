# Informe · Fase 4 — Inventario físico anual

- Fecha: 2026-10-06
- Rama: `fix/diagnostico-2026-10` (sin push)
- Árbol de trabajo: `C:\xampp\htdocs\invent`
- BD real: `db_patrimonio`
- Copia de pruebas: `db_patrimonio_test`

Las cifras salen de consultas ejecutadas el 2026-10-06.

---

## 1. Resumen

Se fortaleció el ciclo de vida del inventario físico anual: campaña → verificación → seguimiento → cierre → consulta histórica.

**Lo que antes no existía y ahora sí**

- **Cierre de campaña.** Es transaccional, registra quién y cuándo cerró, y exige confirmación explícita si quedan bienes pendientes.
- **Edición de campañas abiertas.**
- **Campañas cerradas en sólo consulta.** El servidor y la interfaz bloquean verificar, modificar, anular y editar.
- **Historial de verificaciones.** Una verificación reemplazada o anulada («revertir») se copia antes en `inventory_verification_history`. Antes se perdía con un UPDATE o un DELETE físico.
- **Control de concurrencia.** Dos usuarios ya no se pisan en silencio: bloqueo de filas más una ficha de versión, con respuesta 409.

**Lo que se corrigió**

- Estadísticas y padrón calculados sobre un mismo universo por campaña. Antes mezclaban bases distintas, y una campaña cerrada podía contar como «pendientes» bienes registrados después del cierre.
- Auditoría completa y estructurada dentro de cada transacción.
- Permiso de anulación alineado con `INVENTORY_DELETE`.
- Búsqueda por serie repetida.
- Errores de JavaScript: manejador duplicado, cámara, doble envío y mensajes.

**Base de datos**

- Una migración reversible (005), probada en la copia y aplicada en la real después del respaldo.
- No se modificaron datos de inventario.

**Pruebas**

- Nueva suite: 76 comprobaciones.
- Regresión completa: **460 OK**, más 6 fallas de entorno ya conocidas (§20).

## 2. Estado inicial del módulo de inventario

**Tablas**

| Tabla | Columnas relevantes | Significado |
|---|---|---|
| `inventory_campaigns` (1 fila en la real: 2026 OPEN) | `year` (UNIQUE), `title`, `description`, `start_date`, `end_date`, `status` ENUM('OPEN','CLOSED'), `created_by` (FK, Fase 2), `created_at`, `updated_at` | Campaña anual. Nace OPEN; `CLOSED` existía en el ENUM, pero **no había forma de cerrar**. |
| `inventory_verifications` (0 filas en la real) | `campaign_id`, `asset_id` (UNIQUE `campaign_id`+`asset_id`), `found` 0/1, `asset_status` (condición física: Bueno/Regular/Malo/Chatarra), `office_id`, `responsible_id`, `observations`, `verified_by`, `verified_at` (FKs de la Fase 2) | **Verificación vigente** de un bien en una campaña: una por campaña y bien. |

**Flujo**

- **Pantalla `/inventario`.** La campaña activa se guarda en la sesión.
- **Búsqueda.** Lo que se escriba o escanee se resuelve en el servidor (`buscar-bien`), con cualquiera de estas entradas:
  - lector USB: actúa como teclado, escribe en `#scanInput` y envía Enter;
  - cámara: html5-qrcode;
  - catálogo manual.
- **Verificación.** `verificar` hace un upsert.
  - Si el bien se **encontró**, actualiza en `assets` la condición, la oficina, el custodio y la foto constatados, con movimientos (comportamiento de §3.2).
  - Si **no se encontró**, no toca el bien.
- **«Revertir»:** era un DELETE físico.
- **Estadísticas:**
  - el total eran los bienes vigentes de hoy;
  - en cambio, los verificados incluían bienes que se dieron de baja después.

**Permisos**

| Permiso | Uso |
|---|---|
| `INVENTORY_VIEW` | Ver |
| `INVENTORY_CREATE` | Crear campaña (sólo rol 1) |
| `INVENTORY_EDIT` | Verificar **y revertir** |
| `INVENTORY_DELETE` | «Revertir verificaciones de inventario». Estaba asignado a los roles 1 y 2, pero ninguna ruta lo usaba. |

## 3. Problemas encontrados

| # | Problema | Estado |
|---|---|---|
| I1 | No existía el cierre de campaña (auditoría §18.1 y §18.8). | Corregido |
| I2 | Nada impedía en la interfaz trabajar sobre una campaña cerrada. El servidor rechazaba verificar y revertir, pero no había edición ni cierre que proteger. | Corregido |
| I3 | Volver a verificar sobrescribía la verificación anterior sin historial. | Corregido (historial) |
| I4 | «Revertir» hacía un DELETE físico sin rastro (auditoría §18.6). | Corregido (anulación con historial) |
| I5 | Concurrencia: dos usuarios con el mismo bien abierto se pisaban sin aviso. Además, `verify()` hacía SELECT y luego INSERT de forma no atómica, y un choque daba un error genérico. | Corregido |
| I6 | Estadísticas: el total y los verificados tenían bases distintas, así que los pendientes y el avance salían mal si un bien verificado se daba de baja. Una campaña cerrada contaría como pendientes bienes registrados después. | Corregido |
| I7 | El padrón de la campaña ocultaba los bienes verificados que después se dieron de baja. | Corregido |
| I8 | La ruta de revertir exigía `INVENTORY_EDIT`; el permiso `INVENTORY_DELETE` («Revertir…») nunca se alcanzaba. | Corregido |
| I9 | La auditoría guardaba sólo un mensaje, usaba el id del **bien** como id de la verificación y se escribía fuera de la transacción. Si fallaba, la operación seguía sin auditar. | Corregido |
| I10 | Búsqueda por serie exacta con `LIMIT 1`: con una serie repetida (hay 2) elegía un bien cualquiera. | Corregido |
| I11 | Año de campaña: `"2026abc"` se aceptaba como 2026; no había fecha de fin ni validación entre fechas. | Corregido |
| I12 | JS: `.btn-quick-verify` tenía dos manejadores, así que un clic hacía 2 búsquedas. | Corregido |
| I13 | JS: se creaba un `bootstrap.Modal` de cámara por clic; la cámara podía arrancarse dos veces; una lectura podía procesarse dos veces; un error de permisos destruía el contenedor del lector. | Corregido |
| I14 | JS: el envío no tenía protección contra doble envío y el lector USB podía disparar búsquedas en paralelo. | Corregido |
| I15 | JS: varios manejadores de error ignoraban el mensaje del servidor (selección de campaña, catálogo, búsqueda con 403). DataTables mostraba su alerta genérica. | Corregido |
| I16 | JS: el mensaje de éxito de «revertir» quedaba tapado por el cargador; el contador del padrón no se actualizaba; los encontrados y la condición física no se mostraban. | Corregido |
| I17 | Botón «Ver Ficha Técnica» del padrón sin manejador en esta vista. | Eliminado |
| I18 | La foto de campo quedaba huérfana si la verificación fallaba. | Corregido |
| I19 | Revertir no deshace los cambios que la constatación hizo en el bien (custodio, oficina, condición). | **Pendiente:** requiere una regla de negocio (§25) |

## 4. Campañas

**Crear** (`INVENTORY_CREATE`)

- Año de 4 dígitos entre 2000 y 2100: se rechazan el vacío, el texto, `"2026abc"`, 1999 y 2101.
- Título hasta 150 caracteres; por defecto «Inventario Físico Anual {año}».
- Fecha de inicio obligatoria y real.
- Fecha de fin opcional, mayor o igual que el inicio.
- Usuario creador = sesión.
- Estado inicial `OPEN`.
- En una transacción, con la auditoría `CREATE_CAMPAIGN`.

**Una campaña por año**

- Se mantiene la restricción **UNIQUE(year) que ya existía** en la BD (auditoría §18.1). No es una regla nueva.
- Si dos sesiones crean el mismo año a la vez, la segunda recibe 422 en lugar de un error genérico.

**Editar** (`INVENTORY_CREATE`, ruta nueva `POST /api/inventario/campana/actualizar/{id}`)

- Sólo campañas abiertas.
- Se pueden cambiar el título, la descripción y las fechas.
- **El año no se edita**, porque identifica la campaña.
- Se audita con el estado anterior y el nuevo (`Core\Model`).

**Consulta histórica**

- El selector de campañas sigue permitiendo abrir cualquier campaña, incluidas las cerradas, en sólo consulta.

## 5. Estados de campaña

**Los estados existentes no se cambiaron:** `OPEN` y `CLOSED`.

**En la interfaz**

| Estado | Etiqueta |
|---|---|
| `OPEN` | «En ejecución» |
| `CLOSED` | «Cerrada» |

**Transiciones permitidas**

- creación → `OPEN`;
- `OPEN` → `CLOSED` mediante el cierre.

**Transiciones que no existen** (ni siquiera como puerta trasera)

- `CLOSED` → cualquier modificación normal;
- reapertura.

**«Borrador» y «Preparación» no existen** en el código, la base de datos ni la auditoría.

- No se crearon, porque requieren una definición funcional.
- Hoy la «preparación» es simplemente la campaña abierta antes de la primera verificación.
- Queda documentado en §25.

## 6. Cierre de campañas

**Ruta:** `POST /api/inventario/campana/cerrar/{id}`, con el permiso `INVENTORY_CREATE`, que es el de gestión de campañas.

**Pasos, todos dentro de una transacción**

1. Lee la campaña con `SELECT … FOR UPDATE`. Así espera a que terminen las verificaciones en curso, que toman un bloqueo compartido.
2. Valida:
   - inexistente → 404;
   - ya cerrada → 422.
3. Calcula las cifras.
4. **Si quedan pendientes**, no cierra en silencio:
   - responde **409** con «Quedan N de M bienes sin verificar…» y `requires_confirmation`;
   - el usuario debe confirmar (`confirm_pending=1`).
5. Hace `UPDATE … SET status='CLOSED', closed_at=NOW(), closed_by=usuario, end_date=COALESCE(end_date, CURDATE()) WHERE status='OPEN'`. Si la fecha de fin prevista ya existe, se conserva.
6. Registra la auditoría `CLOSE_CAMPAIGN` con las **cifras al momento del cierre**.
7. Hace commit. Ante cualquier error hace rollback: «No se realizó ningún cambio».

**Después del cierre**

- Verificar, modificar, anular, editar y volver a cerrar responden **422**.
- La campaña, sus verificaciones y su historial quedan intactos; las pruebas lo verifican comparando el antes y el después.

**Interfaz**

- Etiqueta «Cerrada».
- Aviso con la fecha y el usuario del cierre.
- Botones de verificar y anular ocultos y formulario deshabilitado.
- En el padrón, «Ver resultado» en lugar de «Constatar».

## 7. Verificaciones

**Vínculos de cada verificación**

| Dato | Origen |
|---|---|
| Campaña | `campaign_id`, con FK |
| Bien | `asset_id`, con FK; debe existir y no estar dado de baja (404) |
| Usuario | `verified_by`, de la sesión |
| Fecha y hora | `verified_at` = NOW() |
| Oficina y responsable | Constatados, con FK, existentes y activos |
| Condición física | Lista cerrada |
| Encontrado | `found` ∈ {0, 1} (Fase 2) |
| Observaciones | Se guardan tal como se registran |

Las FKs de la Fase 2 se mantienen.

**Duplicados**

- Qué significa: **misma campaña + mismo bien**. Ya existía `UNIQUE(campaign_id, asset_id)` y había 0 duplicados; no se creó ninguna restricción nueva.
- Volver a verificar actualiza la verificación vigente, **pero primero copia la anterior al historial** (`REEMPLAZADA`).
- No se borra ni se sobrescribe información sin rastro.

**Concurrencia**

- Dentro de la transacción:
  - la campaña se lee con `LOCK IN SHARE MODE`, para no verificar en una campaña que se está cerrando;
  - la verificación se lee con `SELECT … FOR UPDATE`.
- La interfaz envía `verification_token` (`id|verified_at`, o `''` si el bien estaba pendiente).
- Si otro usuario verificó el bien mientras éste lo revisaba, el servidor responde **409** («Otro usuario (X) registró una verificación…») y la interfaz recarga el resultado vigente.
- Dos inserciones simultáneas: la segunda choca con el UNIQUE y también recibe 409.
- Sin `verification_token`, por ejemplo un cliente antiguo, se mantiene el comportamiento anterior.

**Foto de campo:** si la transacción falla, se borra.

## 8. QR

`Escanear` → `buscar-bien`:

1. La regex sobre la URL del QR (`/bienes/ficha/{id}`) obtiene el id.
2. El servidor vuelve a buscar el bien: no confía en el id recibido.
3. Un bien inexistente o dado de baja da **404**.
4. La respuesta incluye el estado de la campaña. La interfaz bloquea el registro si está cerrada, y el servidor lo rechaza igual.
5. El registro pasa por `verificar`, que revalida todo, incluido CSRF.

**Otras búsquedas**

- Código patrimonial exacto: único.
- Serie exacta: **sólo si identifica a un único bien**; si se repite, se ofrece el catálogo.
- Texto parcial: el catálogo.

**Probado:** QR válido, QR inválido (404), QR de un bien inexistente (404), serie repetida, campaña cerrada (consulta con estado CLOSED, registro 422) y acceso sin sesión (302).

## 9. Cámara

Se mantiene html5-qrcode 2.3.8; no se agregó ninguna biblioteca. Correcciones:

- Una sola instancia del modal (`getOrCreateInstance`).
- No se arranca dos veces (`cameraStarting` o `isScanning`).
- Una lectura sólo se procesa una vez (`qrHandled`).
- `stop()` con `catch`.
- El error de permisos o HTTPS se muestra **debajo** del lector, sin destruirlo, y sugiere el lector USB o la búsqueda manual.
- Al cerrar el modal se detiene la cámara.

**Limitación:** la cámara del navegador exige HTTPS o `localhost`. Es infraestructura y queda en §26.

## 10. USB/manual

- **Lector USB.** Se conserva el comportamiento de teclado: escribe en `#scanInput` y Enter dispara la búsqueda. Nuevo: si llega un segundo Enter mientras hay una búsqueda en curso, se ignora.
- **Manual.** Por código o texto, con el catálogo con filtros; luego la misma tarjeta de verificación.
- **El servidor revalida todo:** campaña abierta, bien, `found`, condición, oficina y responsable, CSRF y permiso.
- **Interfaz:** botón de envío deshabilitado mientras se guarda.

## 11. Encontrado/no encontrado

- Se mantiene `found` ∈ {0, 1}; no se crearon clasificaciones nuevas.
- **`found = 0` (no encontrado):**
  - se registra el resultado;
  - **el bien no cambia**: ni baja, ni eliminación, ni responsable, oficina, ubicación, condición o `status`;
  - no se generan movimientos.
  - Las pruebas comparan la fila completa del bien.
- **`found = 1` (encontrado):**
  - se registra la verificación con fecha, usuario, campaña, condición y observación;
  - **se mantiene el comportamiento vigente desde §3.2:** se actualizan en `assets` la condición física, la oficina, el custodio y la foto constatados, con movimientos «Cambio Responsable» o «Cambio Ubicacion» y auditoría;
  - no es una edición silenciosa;
  - no cambia el estado patrimonial ni da de baja el bien.
  - Si se decide que la verificación no debe tocar el padrón, es una decisión de negocio (§25).

## 12. Condición física

- Lista cerrada `Asset::CONDITIONS`: Bueno, Regular, Malo, Chatarra.
- **«Chatarra» no genera una baja patrimonial ni ningún cambio de estado patrimonial.** Probado con un bien no encontrado en Chatarra.
- `assets.status` no se toca.
- Las estadísticas muestran la condición física de los bienes **encontrados**: Bueno, Regular, Malo y Chatarra.

## 13. Reversión/anulación

**«Revertir» es ahora una anulación trazable.**

1. La verificación vigente se copia a `inventory_verification_history` con `action='ANULADA'`, el usuario, la fecha y un **motivo opcional** de hasta 255 caracteres. La interfaz lo pide en el diálogo.
2. Después se quita de `inventory_verifications`, de modo que el bien vuelve a «Pendiente».
3. Todo dentro de una transacción, con auditoría `REVERT_VERIFY` que incluye lo anulado.

**Por qué se mantiene la fila vigente separada del historial.** `UNIQUE(campaign_id, asset_id)` define que hay una verificación vigente por bien y campaña. Marcarla «anulada» en la misma tabla rompería esa regla, o exigiría cambiar la restricción y todas las consultas.

**Reglas aplicadas**

- Permiso **`INVENTORY_DELETE`**, que es el que su descripción indica.
- Campaña abierta (si está cerrada, 422).
- Debe existir una verificación vigente (si no, 404).

**Consulta.** La tarjeta del bien muestra «Historial en esta campaña: N versiones anteriores», con la última acción, quién la hizo y el motivo.

**No se deshacen automáticamente** los cambios que la constatación hizo en el bien. Es pendiente de negocio (§25).

## 14. Auditoría

Todas las acciones van en `audit_logs` con `module='Inventario'`, usuario, IP, navegador y fecha. El detalle es estructurado en JSON:

| Acción | Registro | Detalle |
|---|---|---|
| `CREATE_CAMPAIGN` | id de la campaña | campaña y año |
| `UPDATE` (automático, `Core\Model`) | id de la campaña | estado anterior y nuevo |
| `CLOSE_CAMPAIGN` | id de la campaña | año, si se confirmaron pendientes, **cifras al cierre** |
| `VERIFY_ASSET` | **id de la verificación** (antes, el id del bien) | campaña, bien, código, resultado y versión reemplazada |
| `REVERT_VERIFY` | id de la verificación anulada | campaña, bien, motivo y valores anulados |

**Garantía de auditoría.** Se escribe **dentro de la transacción**: si no se puede auditar, la operación se revierte. No se registran datos sensibles.

## 15. Permisos

No se crearon roles ni permisos. Cada endpoint autoriza en el servidor (ruta más `authorize()`):

| Acción | Permiso |
|---|---|
| Ver campañas, estadísticas, padrón, búsquedas y consulta histórica | `INVENTORY_VIEW` |
| Crear, editar y cerrar campaña | `INVENTORY_CREATE` (gestión de campañas; sólo rol 1) |
| Registrar o modificar una verificación | `INVENTORY_EDIT` |
| Anular («revertir») | **`INVENTORY_DELETE`** (antes `INVENTORY_EDIT`) |

**Cambio para los roles actuales:** el rol 2 tiene `EDIT` y `DELETE`, así que sigue pudiendo anular; el rol 3 sólo ve.

**Interfaz:** los botones se muestran según `invPerms`, que calcula el controlador, pero el servidor revalida siempre.

**Probado:**
- sin `INVENTORY_CREATE`: crear, editar y cerrar dan 403;
- sin `INVENTORY_DELETE`: anular da 403;
- sin `INVENTORY_EDIT`: verificar da 403;
- CSRF ausente o incorrecto: 403;
- sin sesión: 302.

**Sin aislamiento por oficina o sede:** el inventario es institucional, como en la auditoría §18.8.

## 16. Base de datos

**Migración `005_inventario_cierre_historial.sql`** y su `_rollback.sql`.

**`inventory_campaigns`**

- `+ closed_at DATETIME NULL`
- `+ closed_by INT UNSIGNED NULL`, con FK `fk_campaigns_closed_by` → `users` RESTRICT
- índice `idx_closed_by`

**Tabla nueva `inventory_verification_history`**

- Contenido: copia de la verificación, `action` ENUM('REEMPLAZADA','ANULADA'), `reason`, `changed_by` y `changed_at`.
- 6 FKs RESTRICT: campaña, bien, oficina, responsable, `verified_by` y `changed_by`.
- 6 índices, incluido `(campaign_id, asset_id)`.

**Rollback**

- **Aborta (SIGNAL)** si hay historial o alguna campaña con datos de cierre, para no destruir información institucional.
- Probado en la copia: aplicar → rollback → aplicar, y el rollback con datos aborta como se espera.

**Aplicación en la BD real**

- Se aplicó después del respaldo.
- Sumas de verificación: `assets` e `inventory_verifications` no cambiaron. La de `inventory_campaigns` cambia por las 2 columnas nuevas; los datos son los mismos (campaña 2026 OPEN, con los datos de cierre en NULL).
- Se regeneró `database/schema.sql`.

**Nunca se usó** DROP, TRUNCATE ni DELETE sobre información de inventario de la BD real. Los DELETE de las pruebas son sobre filas creadas por la propia prueba en la copia.

## 17. Transacciones

| Operación | Contenido de la transacción |
|---|---|
| Crear campaña | INSERT y auditoría |
| Editar campaña | Bloqueo exclusivo, validación de estado, UPDATE y auditoría |
| Cerrar campaña | Bloqueo exclusivo, cifras, UPDATE condicionado y auditoría |
| Verificar | Bloqueo compartido de la campaña, `FOR UPDATE` de la verificación, historial, upsert, auditoría y (si se encontró) movimientos y UPDATE del bien |
| Anular | Bloqueo compartido de la campaña, `FOR UPDATE`, historial, DELETE de la fila vigente y auditoría |

**Ante cualquier error:**
- **rollback**;
- mensaje claro sin detalles de SQL;
- la foto de campo subida se borra.

## 18. Rendimiento

**Estadísticas**

- Antes eran 2 consultas; ahora es 1 (bienes LEFT JOIN la verificación de la campaña).
- EXPLAIN en la real:
  - `assets` por `idx_asset_deleted` (Using index);
  - `inventory_verifications` por `unique_campaign_asset` (`eq_ref`).

**Padrón y conteo:** usan el mismo índice; `LIMIT` acotado a 1–500 (Fase 1).

**`SELECT *` reemplazados por columnas explícitas en:**
- verificación vigente;
- historial multianual;
- campañas;
- bloqueos.

**Índices**

- No se agregaron índices a las tablas existentes, porque los existentes cubren las consultas.
- Sólo se crearon los de la tabla nueva de historial y el de la FK `closed_by`.

## 19. Pruebas

**Suite nueva `tests/inventory_campaign_test.php`** (76 comprobaciones)

| Área | Qué se prueba |
|---|---|
| Campañas | 9 creaciones inválidas (año vacío, texto, «2091abc», 1999, 2101, fecha imposible, fin < inicio, título largo, año existente); sin permiso; creación válida (OPEN, creador, fechas, auditoría); edición inválida, inexistente, sin permiso y válida (el año no cambia, auditoría UPDATE). |
| Verificaciones | Bien inexistente, campaña inexistente, `found` inválido, condición inválida, sin CSRF; verificación válida (vínculos completos y auditoría con el id de la verificación); no encontrado sin tocar el bien, sin movimientos y sin baja con «Chatarra». |
| Duplicados y concurrencia | Una sola verificación vigente; versión anterior en el historial; ficha desactualizada → 409; «pendiente» visto pero ya verificado → 409. |
| QR, USB y manual | QR válido, QR inválido, QR de un bien inexistente, serie repetida → múltiples, código exacto, sin sesión. |
| Anulación | Sin `INVENTORY_DELETE` → 403; sin `INVENTORY_EDIT` → verificar 403; motivo largo → 422; anulación válida (pendiente, historial ANULADA con motivo y usuario, auditoría); anular sin vigente → 404; historial visible en la búsqueda. |
| Estadísticas | Cifras y % de la campaña; bien verificado y luego dado de baja; padrón que lo sigue listando; sin mezcla con 2026. |
| Cierre | Sin permiso, CSRF, inexistente, con pendientes (409 sin cerrar), confirmado (CLOSED, fecha y usuario), fecha de fin conservada, auditoría con cifras, cierre sin fecha de fin (= fecha del cierre). |
| Campaña cerrada | Verificar, modificar, anular, editar y volver a cerrar → 422; datos intactos; universo sin bienes posteriores al cierre y con los dados de baja después; consulta; padrón «Ver resultado»; la pantalla renderiza. |
| BD | Las 7 FKs de la migración 005, en la copia y en la real. |

**`tests/inventory_test.php`:** ahora también limpia el historial que genera al volver a verificar.

**Regresión:** todas las suites existentes, desde htdocs con `C:\xampp\php\php.exe`. Además:
- Apache: cabeceras y `/inventario` → 302 sin sesión;
- `node --check` del JavaScript de la vista.

## 20. Resultado de pruebas

| Suite | OK | Fallas |
|---|---|---|
| smoke (login, dashboard, bienes, catálogos, inventario, reportes, roles, usuarios, PDF, CSV, etiqueta y QR) | 46 | 0 |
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
| **inventory_campaign (nueva)** | **76** | 0 |
| **Total** | **460** | **6** |

**Las 6 fallas son de entorno, no de código.** Son las comprobaciones de cabeceras de `errors_test`:

- `X-Frame-Options`;
- `X-Content-Type-Options`;
- `Referrer-Policy`;
- CSP;
- `Permissions-Policy`;
- ausencia de `X-Powered-By`.

Causa: el servidor `php -S` de esa parte de la suite necesita un `.env` que apunte a la copia, y el de htdocs apunta a la real (igual que en las Fases 1 a 3). En Apache se verificó que las 5 cabeceras están presentes.

**Problemas de las pruebas corregidos durante la fase** (no del código):
- la CLI usa la zona horaria Europe/Berlin y la BD America/Bogota, así que la fecha del cierre se compara con `CURDATE()`;
- un `?? 'x'` sobre un `null` JSON.

## 21. Archivos modificados

| Archivo | Cambio |
|---|---|
| `app/Controllers/InventoryController.php` | Crear, editar y cerrar campaña; verificar con bloqueos, ficha, historial y auditoría en la transacción; anular; búsqueda por serie; padrón de una campaña cerrada; `invPerms` |
| `app/Models/InventoryCampaign.php` | Constantes de estado, columnas explícitas, `findLocked`, estadísticas por universo de campaña |
| `app/Models/InventoryVerification.php` | `findForUpdate`, `token`, `archive`, `verify` con historial, `annul`, `getCampaignHistory`, `universeSql`, columnas explícitas |
| `app/Config/Routes.php` | Rutas de editar y cerrar; revertir con `INVENTORY_DELETE` |
| `app/Views/inventories/index.php` | Estado, editar, cerrar, aviso de campaña cerrada, sólo consulta, indicadores, concurrencia, anulación con motivo, cámara, USB, errores, manejador duplicado, fecha de fin |
| `database/schema.sql` | Regenerado |
| `tests/inventory_test.php` | Limpieza del historial |

## 22. Archivos creados

- `database/migrations/005_inventario_cierre_historial.sql`
- `database/migrations/005_inventario_cierre_historial_rollback.sql`
- `tests/inventory_campaign_test.php`
- `docs/INFORME_FASE_4.md`

## 23. Backup

**Respaldo previo a la migración 005**

- Archivo: `C:\respaldos\patrimonio\db_patrimonio_pre_fase4_20261006_172402.sql` (3 364 630 bytes; termina en `-- Dump completed`).
- Fecha: 2026-10-06 17:24.
- SHA-256: `04bb019b470724f0d6d7ab640133dd8b89271e75873bb2958c94f4b19eff0b8d` (también en `.sha256`).

**Respaldos anteriores:** se conservan los de las Fases 1, 2 y 3.

## 24. Commit

Commit local en `fix/diagnostico-2026-10`, sin push. El hash se indica en la respuesta final.

## 25. Pendientes

Requieren una decisión funcional. Se documentan en lugar de inventar reglas.

1. **Estados «Borrador» y «Preparación».** No existen. Si se necesitan (por ejemplo, para preparar el padrón antes de habilitar la constatación), hay que definir qué se permite en cada uno.
2. **Reapertura o corrección de una campaña cerrada.** No hay ninguna vía; no se implementó una puerta trasera. Recomendación: una operación administrativa separada, con un permiso propio, motivo obligatorio y auditoría.
3. **Efecto de una verificación «encontrado» sobre el padrón.** Hoy actualiza la condición, la oficina, el custodio y la foto del bien (§3.2). Hay que confirmar si debe seguir así o quedar sólo como resultado del inventario, con una conciliación posterior.
4. **Qué hace la anulación con el bien.** No deshace los cambios que la constatación hizo en él. Hay que definir si deben restaurarse.
5. **Foto del padrón al abrir la campaña.** El universo de una campaña abierta es el padrón vigente. Una «foto» del padrón al abrir (tabla de bienes de la campaña) daría un universo fijo.
6. **Acta de conciliación.** Sobrantes y faltantes (auditoría §18.8): es un reporte de otra fase.
7. **Motivo obligatorio para anular.** Hoy es opcional.
8. **Permiso específico de cierre** (por ejemplo `INVENTORY_CLOSE`). Hoy se usa `INVENTORY_CREATE`.
9. **Restricción por oficina o sede** del usuario que inventaría.

## 26. Riesgos

- **Cambio de permiso para anular.** Ahora exige `INVENTORY_DELETE`. Con los roles actuales nadie pierde acceso (el rol 2 lo tiene), pero un rol futuro con sólo `INVENTORY_EDIT` ya no podrá anular.
- **El cierre es definitivo** desde la aplicación. Un cierre por error no se puede revertir sin intervención en la BD (hay que definir el pendiente 2). Por eso hay doble confirmación en la interfaz y un 409 en el servidor si hay pendientes.
- **Clientes sin `verification_token`.** Una versión antigua de la pantalla en caché no envía la ficha y pierde el control optimista. Aun así, el bloqueo de filas y el historial siguen activos.
- **Bloqueos.** El cierre espera a las verificaciones en curso y viceversa. Son transacciones cortas, sin red; la generación del QR queda fuera de la transacción.
- **Cámara:** exige HTTPS o `localhost` (infraestructura).
- **Prueba en navegador.** La vista se verificó con `node --check` y con el render del servidor. Conviene una prueba manual con dos usuarios: verificar el mismo bien, cerrar una campaña con pendientes y abrir una campaña cerrada.
