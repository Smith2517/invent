# INVENT — Preparación de la base de producción (2026-10-14, corregida el 2026-10-15)

> **Actualización (2026-10-15, Hostinger):** los entregables vigentes son ahora `invent_produccion_20261015_101006_*` **sin campañas ni asignaciones** (ver `docs/PREPARACION_HOSTINGER_2026-10-15.md`). Lo que sigue describe la versión anterior.
>
> **Versión del 2026-10-15 (08:50):** La base y los archivos de producción se regeneraron para conservar la campaña «Inventario Físico Anual 2026», que faltaba en la primera versión (ver la §9). Los archivos del 14/10 se conservan, pero quedan **reemplazados** por los del 15/10.

**Resultado:** se generó y verificó el respaldo esencial y se construyó, desde cero y de forma reproducible, la base `db_patrimonio_produccion`. Contiene:

- los **713 bienes importados**, idénticos columna por columna al original;
- todos sus datos maestros;
- la **campaña «Inventario Físico Anual 2026»** (id 1, abierta, creada el 01/10/2026), idéntica a la original;
- **un único usuario, el administrador**;
- las **migraciones 014 y 015 aplicadas**: asignación exclusiva y API móvil habilitadas, con el esquema `READY` y la API respondiendo 422 en lugar de 503;
- **ningún dato de prueba**.

**La base original `db_patrimonio` no se modificó** (`CHECKSUM` idéntico antes y después). No se desplegó nada ni se subió nada a Git.

## 1. Decisiones del responsable (consultadas antes de construir)

| Tema | Hallazgo | Decisión |
|---|---|---|
| Bienes | De los 720, **7 son de prueba**, creados a mano y dados de baja: PAT-0001…PAT-0004 (demo), 423423 «sddsadasd», 740899500023 «fgdfgdfg» y «ejemplo» «jhgjhg» | Producción con los **713 importados**. Los 7 quedan en el respaldo y en `db_patrimonio` |
| Maestros de demostración | Ubicaciones 1 «Sede Central - Av. Larco 123» y 2 «Sede Anexo - Calle Lima 456», y responsables 1–3 (ya borrados lógicamente). Sólo los usaban esos 7 bienes | Se retiran, porque ningún bien los usa |
| Auditoría | 727 filas de actividad de desarrollo; 603 son la conciliación AVALON (Fase 9) de los bienes reales | Se conserva **sólo la conciliación AVALON** (603) |

**Consecuencias de esas decisiones:**

- **Movimientos:** los 10 movimientos son todos de esos 7 bienes de prueba, así que la tabla `movements` queda vacía (se conserva la tabla).
- **Usuarios:** el usuario 2 («Ebner Medina», Inventariador) sólo estaba referenciado por esos datos de prueba, así que quedó únicamente el administrador sin alterar ningún bien real.

## 2. Respaldo selectivo (Etapa 1) y verificación por restauración (Etapa 2)

**Esquema original inventariado** (solo lectura):

- 16 tablas, 38 claves foráneas, 28 índices únicos (84 índices en total) y 4 CHECK;
- 2 disparadores: `trg_movements_sin_update` y `trg_movements_sin_delete`.

| Archivo (`C:\respaldos\patrimonio\`) | Contenido | SHA-256 |
|---|---|---|
| `db_patrimonio_completo_20261015_084954.sql` | Volcado completo de `db_patrimonio` (estrategia de recuperación) | `8b264d31…e343ae7f` |
| `db_patrimonio_esencial_20261015_084954_estructura.sql` | Estructura: 16 tablas, claves, índices, CHECK y disparadores, sin DEFINER | `a1ab057a…8fa1ed8e` |
| `db_patrimonio_esencial_20261015_084954_datos.sql` | Datos esenciales (ver detalle debajo de la tabla) | `b7d2dc26…52c3d4e3` |

**Detalle de los datos esenciales:**

- los 720 bienes;
- todos los maestros: roles, permisos, roles-permisos, oficinas, ubicaciones, responsables, categorías y motivos de baja;
- los usuarios referenciados por los bienes;
- las **campañas** (`inventory_campaigns`: 1) y sus dependientes (`inventory_verifications` e `inventory_verification_history`: 0 filas en el original);
- la auditoría AVALON.

**Verificación del respaldo esencial**, restaurado en `db_patrimonio_respaldo2_test`: **22/22 OK**.

- **SHA-256:** coincide en ambos archivos.
- **Estructura:** idéntica a la del original (tablas, FK, índices, únicos, CHECK y disparadores).
- **Contenido:** cada tabla esencial tiene la misma cantidad de filas y el mismo `CHECKSUM` que el original. En particular: los **720 bienes**, la campaña, 33 responsables, 28 oficinas y 48 relaciones rol-permiso.
- **Bienes:** **huella de cada bien con todas sus columnas** idéntica; códigos patrimoniales idénticos y sin duplicados.
- **Auditoría AVALON:** las 603 filas, con el mismo contenido.
- **Claves foráneas:** 38 revisadas, **0 registros huérfanos**.
- **Respaldo completo:** el del 14/10 se restauró en `db_patrimonio_completo_test` con las **16 tablas con el mismo `CHECKSUM`** que el original y los 2 disparadores. El del 15/10 tiene el mismo tamaño (733.508 bytes) y se generó igual.

## 3. Construcción de la base de producción (Etapa 3)

Script reproducible: `database/tools/preparar_produccion.php preparar <estructura> <datos> db_patrimonio_produccion`.

1. **Comprobación previa:** verifica el SHA-256 del respaldo; si no coincide, no se usa.
2. **Carga:** estructura y datos esenciales.
3. **Administrador:** lo identifica (usuario `admin`, activo, rol 1 «Super Administrador», id 1) y guarda su contraseña almacenada para compararla al final.
4. **Migraciones**, en orden y sin modificarlas:
   - `014_movil_dispositivos_tokens_asignaciones.sql`;
   - `015_movil_sincronizacion.sql`.

   No alteran tablas existentes: sólo crean las suyas y, sobre ellas, columnas y disparadores.
5. **Depuración**, sólo en la base de destino y en una transacción.
   - **Antes de borrar** comprueba que cada id corresponde al código de prueba esperado y que ningún movimiento, verificación ni foto los usa; si algo no coincide, aborta.
   - **Bienes de prueba:** 7.
   - **Maestros de demostración:** ubicaciones 1 y 2, y responsables 1–3, sólo si ningún bien los usa.
   - **Usuarios:** todos salvo el administrador (1).
   - **Campañas:** cada una debe estar clasificada como conservada o de prueba. Si aparece una sin clasificar, o una de prueba con verificaciones o movimientos, el script **se detiene** en lugar de omitirla. Hoy: 1 conservada y 0 de prueba.
6. **Validación:** **28/28 OK**, detallada en la §4. Incluye que la campaña conservada es idéntica columna por columna y que no se pierde ninguna verificación.

**Reproducibilidad:** una segunda construcción desde cero en `db_patrimonio_reproduccion2_test` dio también 28/28, y sus **22 tablas tienen el mismo `CHECKSUM`** que `db_patrimonio_produccion`.

## 4. Contenido y estructura de `db_patrimonio_produccion`

| Bienes | Antes (original) | Después (producción) |
|---|---|---|
| Total | 720 (713 activos + 7 de prueba dados de baja) | **713**: los 713 importados, todos ACTIVO |
| Códigos patrimoniales | 720 únicos | 713 únicos, **idénticos** a los del original sin los 7 de prueba |
| Comprobación columna por columna | — | **713 de 713 idénticos** al original, incluidos códigos y valores importados |

**Datos maestros conservados:**

| Tabla | Filas | Observación |
|---|---|---|
| `offices` | 28 | Todas; `CHECKSUM` igual al original |
| `locations` | 1 | RIOJA; se retiraron las 2 de demostración |
| `responsibles` | 30 | Se retiraron las 3 de demostración, ya borradas lógicamente |
| `asset_categories` | 7 | `CHECKSUM` igual al original |
| `discharge_reasons` | 6 | `CHECKSUM` igual al original |
| `roles` | 3 | `CHECKSUM` igual al original |
| `permissions` | 29 | `CHECKSUM` igual al original |
| `role_permissions` | 48 | `CHECKSUM` igual al original |
| `inventory_campaigns` | 1 | «Inventario Físico Anual 2026»: año 2026, inicio 2026-01-01, sin fin, **OPEN**, creada el 2026-10-01 11:19:12. Idéntica al original en todas sus columnas y con el mismo `CHECKSUM` |

- **Usuarios: queda uno solo**, `admin` (id 1, rol «Super Administrador»), con la contraseña almacenada sin cambios (bcrypt). Las credenciales que indicó siguen siendo válidas.
- **Permisos del administrador:** los 29, incluidos `USER_*`, `INVENTORY_*`, `CATALOG_*` y `ROLE_*`. Gestiona usuarios, campañas, responsables y asignaciones.
- **Tablas vacías** (existen, sin datos de prueba; las de verificaciones también están vacías en el original): `inventory_verifications`, `inventory_verification_history`, `movements`, `asset_photos`, `mobile_devices`, `mobile_api_tokens`, `inventory_campaign_assignments`, `inventory_campaign_assignment_assets`, `mobile_sync_operations` y `mobile_sync_photos`.
- **Auditoría:** 603 filas, sólo la conciliación AVALON.

**Tablas: no se eliminó ninguna.** Hay 22: las 16 originales más 6 de las migraciones (`mobile_devices`, `mobile_api_tokens`, `inventory_campaign_assignments`, `inventory_campaign_assignment_assets`, `mobile_sync_operations` y `mobile_sync_photos`).

**Integridad verificada:**

- **Claves foráneas:** 58 restricciones (59 columnas), **0 registros huérfanos**.
- **Índices:** 118, de ellos 41 únicos, incluida la clave de exclusividad `active_campaign_id + asset_id`.
- **CHECK:** 10.
- **Disparadores: 7.**
  - `trg_movements_sin_update` y `trg_movements_sin_delete`: historial inmutable;
  - `trg_assign_bi`, `trg_assign_bu`, `trg_assign_au`, `trg_assign_assets_bi` y `trg_assign_assets_bu`: asignación exclusiva.
- **Sin la FK prohibida** `fk_mobile_sync_verification`: la anulación web no rompe el historial de sincronización.
- **API:** `MobileSchema` = **READY**; `POST /api/mobile/auth/login {}` responde **422 `DEVICE_UUID_INVALID`**, es decir, llega a la validación de autenticación y ya no da 503.

## 5. Archivos de producción (Etapa 4) y su restauración verificada

| Archivo (`C:\respaldos\patrimonio\`) | SHA-256 |
|---|---|
| `invent_produccion_20261015_085045_estructura.sql`: 22 tablas, FK, índices, CHECK y 7 disparadores, sin DEFINER ni `DROP TABLE` | `7c3b35dc…7f4d3925` |
| `invent_produccion_20261015_085045_datos.sql`: los datos de la §4, incluida la campaña | `fedb55dd…eaae0413` |
| `preparar_produccion_20261015_085045.php`: copia del script reproducible corregido | `ee30409c…7d35795b` |
| `SHA256SUMS_produccion_20261015_085045.txt`: SHA-256 de los 6 entregables (respaldos, SQL de producción y script) | — |

Los SHA-256 completos están en `SHA256SUMS_produccion_20261015_085045.txt`. Cada archivo tiene además su `.sha256`.

**Restauración comprobada:** los dos archivos se cargaron en una base vacía (`db_patrimonio_prodrestaurada2_test`). El resultado tiene:

- las 22 tablas con el mismo `CHECKSUM` que `db_patrimonio_produccion`;
- 0 huérfanos en las claves foráneas;
- 7 disparadores, 58 FK y 10 CHECK;
- 713 bienes, 1 usuario y la campaña 1 «Inventario Físico Anual 2026» OPEN, creada el 2026-10-01 11:19:12.

Sobre esa base restaurada, volver a ejecutar las migraciones las **rechaza**: «Migracion 014: … ya aplicada» y «Migracion 015: ya aplicada». No se duplican.

## 6. Pruebas funcionales (Etapa 5), sobre COPIAS de la base de producción

> Se ejecutaron el 14/10 sobre la versión anterior. La corrección del 15/10 sólo agrega la fila de la campaña y no cambia la estructura ni el código de la aplicación. Por eso, el 15/10 sólo se repitieron las verificaciones de datos, integridad, restauración y migraciones (§2 a §5).

Ninguna prueba escribió en `db_patrimonio` ni en `db_patrimonio_produccion`, que conserva el mismo `CHECKSUM` que su reconstrucción independiente.

| Prueba | Base | Resultado |
|---|---|---|
| `tests/mobile/asignacion_exclusiva_test.php` (con `INVENT_TEST_SIN_RECONSTRUIR=1`) | `db_patrimonio_prodrestaurada_test` (restaurada de los archivos de producción) | **52/52 OK** |
| Recorrido en Chrome con inicio de sesión real del administrador (credenciales indicadas) | `db_patrimonio_prodpanel_test` (otra restauración) | **23/23 OK**, 0 errores JavaScript |

**Prueba de asignación y descarga exclusiva (52 comprobaciones):**

- **Web:**
  - campaña, varios responsables;
  - asignación por una y por varias oficinas (`offices`) y por selección individual;
  - revisión previa;
  - un bien de otro responsable, rechazado con 409 **sin escrituras parciales**;
  - retiro y revocación con motivo, y reasignación;
  - totales e historial.
- **API con dos usuarios:**
  - cada uno descarga **exactamente** sus bienes; un `user_id` enviado por el cliente se ignora;
  - un bien ajeno no se consulta por código, QR ni petición directa;
  - revocar impide nuevas operaciones;
  - una operación pendiente se conserva como RECHAZADA;
  - los reintentos con el mismo UUID no duplican;
  - la anulación web (B-2) no recrea la verificación.

**Recorrido en Chrome:**

- **Menú:** «Asignar bienes» lleva al formulario visible.
- **Responsable y búsqueda:** se elige el responsable; la búsqueda individual por código funciona; filtrar por una oficina muestra sus 10 bienes; «Sin oficina» localiza 124 bienes.
- **Confirmación:** lista previa, confirmación y resultado con los códigos asignados; la lista del responsable coincide con la base.
- **Duplicado:** un bien de otro responsable bloquea la confirmación, y una petición directa recibe 409 sin guardar nada.
- **Lista de campañas:** tiene el botón «Asignar».
- **Servidor sin las migraciones:** muestra el aviso explícito.

**Cambio en la prueba existente:** `asignacion_exclusiva_test.php` admite `INVENT_TEST_SIN_RECONSTRUIR=1` para usarse sobre una copia ya restaurada. Si no hay bienes de baja, usa un código inexistente. Sin la variable funciona igual que antes.

## 7. Procedimiento para restaurar en producción

1. **Respaldar** la base actual del servidor de producción, si existe. No reutilizar una base con datos.
2. **Verificar** los archivos copiados: `sha256sum -c SHA256SUMS_produccion_20261015_085045.txt`, que debe dar OK en los seis.
3. **Crear la base vacía:** `CREATE DATABASE db_patrimonio CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;`. Puede usarse otro nombre, coherente con `DB_NAME` del `.env`.
4. **Cargar, en este orden:**
   ```
   mysql -u <usuario> -p --default-character-set=utf8mb4 db_patrimonio < invent_produccion_20261015_085045_estructura.sql
   mysql -u <usuario> -p --default-character-set=utf8mb4 db_patrimonio < invent_produccion_20261015_085045_datos.sql
   ```
   - Los disparadores no llevan DEFINER: los crea el usuario que restaura, que necesita el privilegio `TRIGGER`.
   - La estructura no contiene `DROP TABLE`: falla si la base no está vacía, a propósito.
5. **Comprobar:**
   - 22 tablas, 713 bienes, 1 usuario, 7 disparadores y la campaña «Inventario Físico Anual 2026» abierta;
   - `POST /api/mobile/auth/login` con `{}` → **422** (no 503);
   - inicio de sesión web con el administrador y «Asignar bienes» visible.
6. **Archivos:** copiar `public/assets/uploads/qrs/`. Hay 19 bienes con imagen QR, todas presentes en este equipo. No hay fotos principales. El sistema puede regenerar los QR.
7. **Configuración (decisión pendiente, fuera de esta tarea):**
   - la API móvil en producción debe servirse por **HTTPS**;
   - la app de producción se compila sin `INVENT_ALLOW_HTTP`;
   - queda pendiente B-4 (cabecera `Server`).

**Reconstruir desde cero** a partir del respaldo esencial:

```
php database/tools/preparar_produccion.php preparar C:/respaldos/patrimonio/db_patrimonio_esencial_20261015_084954_estructura.sql C:/respaldos/patrimonio/db_patrimonio_esencial_20261015_084954_datos.sql <base_nueva>
```

## 8. Confirmaciones

- **`db_patrimonio`:** no se modificó. `CHECKSUM` de las 16 tablas, auditoría (733/727) y estructura idénticos antes y después.
  - Sólo se leyó con `mysqldump --single-transaction` y consultas.
  - **No se le aplicaron las migraciones 014 ni 015** (0 tablas móviles).
  - Sus registros de auditoría y movimientos no se tocaron.
- **Sin publicaciones:** no se desplegó en ningún servidor, no se subió nada a Git y no se cambió DNS ni configuración externa.
- **Sin borrados:** no se borraron respaldos anteriores ni evidencias.
  - Los tres archivos de respaldo se generaron con un nombre en hora UTC y se **renombraron** (sin borrarlos) a la hora local; sus `.sha256` se regeneraron.
  - Se eliminaron sólo los `.sha256` intermedios con nombre incorrecto.
- **Bases creadas en esta tarea:**
  - `db_patrimonio_produccion`, la base final;
  - `db_patrimonio_respaldo_test`, `db_patrimonio_completo_test`, `db_patrimonio_reproduccion_test`, `db_patrimonio_prodrestaurada_test` y `db_patrimonio_prodpanel_test`: las cinco son de verificación y se conservan.
- **Archivos del proyecto:**
  - nuevo: `database/tools/preparar_produccion.php`;
  - modificado: `tests/mobile/asignacion_exclusiva_test.php` (opción para usar una copia ya restaurada).
- **Evidencias:** `docs/evidencias/produccion_20261014/`.

## 9. Corrección del 2026-10-15: campaña «Inventario Físico Anual 2026»

- **Problema:** la primera versión (14/10) de `db_patrimonio_produccion` y de `invent_produccion_20261014_170140_*.sql` no incluía la campaña 1 «Inventario Físico Anual 2026», que existe en `db_patrimonio`.
- **Causa:** `inventory_campaigns` no estaba en `TABLAS_ESENCIALES`. El recuento inicial usó `information_schema.TABLE_ROWS`, que es aproximado y mostraba 0.
- **Dependencias** (determinadas en `db_patrimonio`, en solo lectura):
  - **salientes:** `created_by` y `closed_by` son NULL, así que no depende de ningún usuario;
  - **entrantes:** `inventory_verifications`, `inventory_verification_history` y `movements.campaign_id` tienen **0 filas** de la campaña;
  - **auditoría:** las 3 filas `VERIFY_ASSET` del 09/06 son anteriores a la campaña y no le pertenecen.

  Por lo tanto basta conservar la fila de la campaña. No existen campañas de prueba.
- **Respaldo previo a la corrección** (`C:\respaldos\patrimonio\`, con `SHA256SUMS_20261015_084853_antes_correccion_campana.txt`):
  - `preparar_produccion_20261015_084853_antes_correccion_campana.php`;
  - `PREPARACION_PRODUCCION_20261015_084853_antes_correccion_campana.md`;
  - `db_patrimonio_produccion_20261015_084853_antes_correccion_campana.sql`, el estado anterior de la base de preparación.
- **Cambio en `database/tools/preparar_produccion.php`:**
  - `TABLAS_ESENCIALES` incluye `inventory_campaigns`, `inventory_verifications` e `inventory_verification_history`;
  - nuevas listas `CAMPANAS_CONSERVADAS` (1 «Inventario Físico Anual 2026») y `CAMPANAS_PRUEBA` (vacía);
  - una campaña sin clasificar, o una de prueba con datos dependientes, **detiene** el script;
  - nuevas validaciones: campaña idéntica columna por columna y verificaciones conservadas.
- **Regenerado y verificado:**
  - respaldo esencial `…20261015_084954…`: 22/22 en la restauración;
  - `db_patrimonio_produccion`: 28/28, con la campaña **idéntica a la original** en todas sus columnas y el mismo `CHECKSUM`;
  - reproducción independiente idéntica;
  - archivos `invent_produccion_20261015_085045_*` restaurados en una base vacía, idénticos y sin huérfanos;
  - migraciones sin duplicar.
- **Sin cambios:**
  - `db_patrimonio` (`CHECKSUM` de sus 16 tablas idéntico antes y después);
  - `db_patrimonio_local`: esta corrección no le escribió nada, y sus bienes, campañas y asignaciones conservan el mismo `CHECKSUM`. La tabla `users` cambió sólo por un inicio de sesión web interactivo del administrador en Apache a las 08:49:56 del 15/10 (actualiza `last_login`), ajeno a esta tarea.
- **Bases nuevas de verificación** (se conservan): `db_patrimonio_respaldo2_test`, `db_patrimonio_reproduccion2_test` y `db_patrimonio_prodrestaurada2_test`.
- **Evidencias:** `docs/evidencias/produccion_20261015_campana/`.
