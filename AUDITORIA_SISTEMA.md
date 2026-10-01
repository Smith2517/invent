# Auditoría Técnica del Sistema de Control Patrimonial — EPS RIOJA S.A.

## Control de cambios

| Versión | Fecha | Commit | Cambio |
|---|---|---|---|
| 1.0 | 01/10/2026 | `2907c45` (línea base) | Versión inicial de la auditoría |
| 1.1 | 01/10/2026 | `38eec5e` | Corrección de conteos de bienes: hay 719 registrados y **713 activos** (6 eliminados, todos con autor). Los 713 activos tienen `created_by = NULL`, por lo que el rol *Inventariador* ve **0 de 713** bienes en Bienes/Dashboard/Reportes (antes decía "1 de 719"). Afecta al resumen ejecutivo (punto 5), §2.9, §3.1 y Anexo A. Verificado sobre `db_patrimonio_test`: `recordsTotal` de `/api/bienes/datatable` = 0 para el usuario 2 y 713 para el usuario 1. |
| 1.2 | 01/10/2026 | (este commit) | Anexo A: las 2 "bajas" contadas por `discharge_date IS NOT NULL` tienen fecha `0000-00-00`. No hay ninguna fecha de baja válida. Ningún cálculo SQL las trata como baja (Dashboard, Reportes y campañas las cuentan como activas e inventariables), pero la presentación sí: el CSV muestra `30/11/-0001`, y el PDF y el modal de detalle las marcan como "activo retirado" porque tienen causal `OB`. Detalle en `docs/HALLAZGOS_ADICIONALES.md` (HA-03). |
| 1.3 | 01/10/2026 | (este commit) | Anexo A reconstruido a partir de `docs/consultas_anexo_A.sql` (una consulta por cifra, ejecutadas sobre la copia). Correcciones: la versión de PHP es **8.2.12** (módulo de Apache), no 8.1.10, que era el `php` de Laragon en el PATH; los números de serie repetidos se precisan como 2 valores en 4 bienes; los movimientos se desglosan (Alta 2, Baja 6); se documenta que la app se sirve en `:8080`/`:443`. |

---

**Fecha:** 01/10/2026
**Alcance:** código fuente completo (`app/`, `public/`, scripts de importación), base de datos `db_patrimonio` (MariaDB 10.4.32), configuración (PHP 8.2.12 / Apache 2.4.58 de XAMPP; corregido en v1.3) y estado del repositorio Git.
**Complementa a:** `DOCUMENTACION_SISTEMA_INVENTARIO.md` (que describe *qué hace* el sistema). Este documento indica **qué está mal, qué riesgo implica y cómo arreglarlo**.

> Todos los hallazgos marcados como **[VERIFICADO]** se reprodujeron contra el código o la base de datos real durante la auditoría (consultas SQL / ejecución PHP). El resto se basa en la lectura del código.

---

## 0. Resumen ejecutivo

| Severidad | Cantidad | Ejemplos |
|---|---|---|
| 🔴 Crítica (funcionalidad rota o brecha de seguridad grave) | 9 | Exportar CSV y crear campaña lanzan error fatal; usuarios *inactivos* pueden iniciar sesión; escalamiento de privilegios vía `ROLE_EDIT`; auditoría del inventario no se guarda |
| 🟠 Alta | 14 | Fijación de sesión, hash de contraseñas en bitácora, datos guardados con HTML escapado, estado "Chatarra" incompatible con verificaciones, QR dependiente de un servicio externo |
| 🟡 Media | 15 | Sin transacciones, sin validación de enums/fechas, sin límite en DataTables, CSV injection, códigos duplicados tras baja |
| 🔵 Baja / Mantenibilidad | 12 | Sin esquema SQL versionado, vistas de 2 600 líneas, código duplicado, cambios sin commitear |

**Lo más urgente (hacer esta semana):**
1. Arreglar los 5 errores que rompen funciones (§1.1 – §1.5).
2. Bloquear el login de usuarios inactivos y regenerar la sesión al iniciar sesión (§2.1, §2.3).
3. Separar los permisos de catálogos de los de roles (§2.2).
4. Corregir el registro de auditoría del inventario (§1.6).
5. Decidir la regla de visibilidad por `created_by` (§3.1): hoy el rol *Inventariador* ve **0 de 713** bienes activos en el módulo de Bienes.

---

## 1. 🔴 Errores funcionales críticos (cosas que hoy NO funcionan)

### 1.1 Exportar bienes a CSV produce error fatal [VERIFICADO]
- **Dónde:** `app/Models/Asset.php:15-45` (`allWithRelations`)
- **Problema:** se arma el `$sql` pero nunca se hace `$this->db->prepare($sql)`; se llama `$stmt->execute()` sobre una variable indefinida → *"Call to a member function execute() on null"*.
- **Impacto:** `/bienes/exportar` siempre falla.
- **Arreglo:**
  ```php
  $stmt = $this->db->prepare($sql);
  $stmt->execute($params);
  ```
  Además el `export()` del controlador usa columnas (`cost_center_code`, `sunass_class`, …) que sí vienen en `a.*`, así que con esa línea basta.

### 1.2 Crear una nueva campaña de inventario produce error fatal [VERIFICADO]
- **Dónde:** `app/Controllers/InventoryController.php:138`
- **Problema:** `$this->campaignModel->query(...)` — ni `InventoryCampaign` ni `App\Core\Model` tienen método `query()`. La única campaña existente (2026) se creó por otra vía.
- **Impacto:** el botón **"Nuevo Año"** no funcionará en 2027.
- **Arreglo:**
  ```php
  $stmt = $this->campaignModel->db->prepare(...) // o mejor, agregar al modelo:
  public function findByYear(int $year) { $s = $this->db->prepare("SELECT id FROM inventory_campaigns WHERE year = :y"); $s->execute(['y'=>$year]); return $s->fetch(); }
  ```

### 1.3 Búsqueda por texto en Reportes falla [VERIFICADO]
- **Dónde:** `app/Controllers/ReportController.php:115`
- **Problema:** el placeholder `:search` se repite 6 veces. Con `PDO::ATTR_EMULATE_PREPARES => false` (configurado en `Database.php`) MySQL no permite repetir un nombre → `SQLSTATE[HY093]: Invalid parameter number` (reproducido).
- **Arreglo:** usar `:s1 … :s6` con el mismo valor (como ya se hace en `Asset::getDatatable`).

### 1.4 No se puede eliminar un Centro de Costo [VERIFICADO]
- **Dónde:** `app/Controllers/CostCenterController.php:196` — `:code` repetido 2 veces → HY093.

### 1.5 No se puede eliminar una Cuenta del Activo [VERIFICADO]
- **Dónde:** `app/Controllers/AssetAccountController.php:203` — `:code` repetido 3 veces → HY093.

### 1.6 La bitácora de auditoría del inventario se pierde silenciosamente [VERIFICADO]
- **Dónde:** `InventoryController::logAudit()` (líneas 623-643).
- **Problema:** la columna `audit_logs.details` tiene `CHECK (json_valid(details))`, pero aquí se envía texto plano (`"Bien X inventariado en campaña 1"`). La BD rechaza el INSERT (reproducido: *CONSTRAINT `audit_logs.details` failed*) y el `catch` vacío lo oculta.
- **Impacto:** no queda rastro de **quién verificó, revirtió o creó campañas** — justamente lo que exigirá Control Interno / OCI.
- **Arreglo:** `'details' => json_encode(['mensaje' => $details], JSON_UNESCAPED_UNICODE)` y, como mínimo, `error_log()` en el `catch`.

### 1.7 "Chatarra" no existe en las verificaciones
- **Dónde:** `assets.asset_status` = `ENUM('Bueno','Regular','Malo','Chatarra')`, pero `inventory_verifications.asset_status` = `ENUM('Bueno','Regular','Malo')`.
- **Problema:** el `sql_mode` del servidor **no es estricto** (`NO_ZERO_IN_DATE,NO_ZERO_DATE,NO_ENGINE_SUBSTITUTION`), así que al verificar un bien en estado *Chatarra* MariaDB guarda `''` sin avisar.
- **Arreglo:**
  ```sql
  ALTER TABLE inventory_verifications MODIFY asset_status ENUM('Bueno','Regular','Malo','Chatarra') NOT NULL DEFAULT 'Bueno';
  ```
  y validar el valor en PHP (lista blanca).

### 1.8 Re-registrar un código/DNI/usuario dado de baja revienta con error SQL
- **Dónde:** todas las validaciones de unicidad (`AssetController`, `ResponsibleController`, `UserController`, catálogos) filtran `deleted_at IS NULL`, pero en BD los índices `UNIQUE` (`assets.custom_code`, `responsibles.dni`, `users.username`, `users.email`, …) son **globales**.
- **Impacto:** si se da de baja el bien `X-001` y luego se intenta registrar `X-001`, la app dice "OK, no existe" y el INSERT lanza *Duplicate entry* → pantalla de error (en desarrollo, `die()` con el mensaje SQL).
- **Arreglo:** decidir la regla de negocio: (a) quitar `deleted_at IS NULL` de la validación (el código queda "quemado"), o (b) reactivar el registro eliminado en lugar de insertar uno nuevo.

### 1.9 Denominaciones truncadas [VERIFICADO]
- `assets.type` es `VARCHAR(50)`; **26 bienes** tienen exactamente 50 caracteres, es decir, la importación desde Excel los cortó (en modo no estricto MariaDB trunca sin error).
- **Arreglo:** `ALTER TABLE assets MODIFY type VARCHAR(255) NOT NULL;` y reimportar esas 26 denominaciones desde `PATRIMONIO-INVENTARIO-ACTIVOS-2026.xlsx`.

---

## 2. 🔴🟠 Seguridad

### 2.1 🔴 Usuarios inactivos pueden iniciar sesión
- **Dónde:** `AuthController::loginPost()` sólo revisa `status == 2` (bloqueado). Un usuario con `status = 0` (Inactivo) entra normalmente.
- **Arreglo:** `if ((int)$user['status'] === 0) { …"Cuenta desactivada"… }` antes de verificar la contraseña.

### 2.2 🔴 Escalamiento de privilegios con `ROLE_EDIT`
- **Dónde:** `app/Config/Routes.php` — Grupos, Subgrupos, Responsables, Oficinas, Locales, Fuentes, Centros de Costo, Cuentas, Clases SUNASS y Causales usan `ROLE_VIEW` / `ROLE_EDIT`, **los mismos permisos que la matriz de Roles** (`/api/roles/actualizar/{id}`).
- **Impacto:** a quien se le dé permiso para "mantener catálogos" también puede editar la matriz de permisos de su propio rol y darse `USER_CREATE`, `ASSET_DELETE`, etc.
- **Arreglo:** crear permisos `CATALOG_VIEW`, `CATALOG_EDIT`, `CATALOG_DELETE` y reservar `ROLE_*` sólo para `/roles`. Además impedir que un usuario edite el rol al que pertenece y que alguien sin rol 1 asigne `role_id = 1` en `UserController`.

### 2.3 🟠 Fijación de sesión
- No existe `session_regenerate_id(true)` en todo el proyecto. Tras un login exitoso debe regenerarse el ID (`AuthController::loginPost`, justo antes de `Session::set('user_id', …)`).

### 2.4 🟠 Los permisos y el estado del usuario se "congelan" en la sesión
- `AuthMiddleware` sólo mira `$_SESSION`. Si un administrador desactiva, elimina o cambia el rol de un usuario, éste sigue operando con sus permisos anteriores hasta 45 min de inactividad.
- **Arreglo:** en `AuthMiddleware`, cada N minutos (o en cada request, es una consulta barata) recargar `status`, `deleted_at` y permisos del usuario.

### 2.5 🟠 Hash de contraseñas guardado en la bitácora
- `Model::update()` registra `old`/`new` con `SELECT *`; para la tabla `users` eso incluye la columna `password`. Cada login (`update last_login`) y cada edición de usuario deja el hash bcrypt en `audit_logs.details`.
- **Arreglo:** en `Model` agregar `protected array $hiddenInLog = [];` y en `User` → `['password']`; filtrarlos en `logActivity()`.

### 2.6 🟠 Saneamiento de entrada incorrecto (escape HTML al guardar)
- `Request::sanitize()` aplica `htmlspecialchars()` a **todo** lo que entra (`input`, `query`, `all`, `getJson`). Consecuencias:
  - Los datos se guardan "escapados": `Escritorio 1.20" & silla` se guarda como `Escritorio 1.20&quot; &amp; silla`.
  - Al mostrarse se vuelve a escapar → el usuario ve `&quot;` / `&amp;`. En el **PDF (FPDF)** y en el **CSV** aparecen literalmente.
  - Búsquedas por texto con comillas o `&` no coinciden con datos importados por Python (que no están escapados).
  - Da una falsa sensación de seguridad: los datos importados por `import_all_catalogos_2.py` **no** están escapados (ver §5 de vistas).
- **Arreglo (recomendado):** `sanitize()` sólo debe hacer `trim()`. Escapar **al imprimir** (`htmlspecialchars` en PHP, `textContent`/función `esc()` en JS). Luego un script único de `html_entity_decode` sobre las columnas de texto ya afectadas.

### 2.7 🟠 Límite de intentos de login mejorable
- Mensaje *"Le quedan N intentos"* sólo aparece si el usuario existe → permite enumerar usuarios.
- Cualquiera puede bloquear la cuenta `admin` 10 minutos con 5 intentos (DoS de cuenta). Considerar bloqueo por IP + usuario y mensaje genérico.
- No hay política de contraseña (longitud mínima, etc.).

### 2.8 🟠 Subida de archivos
- Validación sólo por **extensión** (`AssetController::uploadPhoto`, `uploadMultiplePhotos`, `InventoryController::ajaxVerify`). No se verifica el contenido (`getimagesize()` / `finfo`), ni tamaño máximo.
- En `ajaxVerify` el `photo_base64` se decodifica y escribe sin validar que sea imagen.
- Los nombres `asset_field_{id}_{time()}` pueden colisionar si se toman dos fotos en el mismo segundo.
- Las fotos anteriores nunca se borran (crecimiento indefinido de `uploads/`).
- **Arreglo:** validar con `finfo_file()` + `getimagesize()`, límite (p.ej. 5 MB), re-codificar con GD (elimina metadatos/GPS), nombres con `bin2hex(random_bytes(8))`, y un `.htaccess` en `public/assets/uploads/` que deshabilite la ejecución de scripts.

### 2.9 🟠 Código QR generado por un servicio externo
- `QrService` y `AssetController::generateAndSaveQr` descargan el PNG desde `api.qrserver.com`:
  - Se envía a un tercero la URL interna de cada bien.
  - Sin Internet no se generan QRs (hoy **698 de 713** bienes activos no tienen QR en BD).
  - `CURLOPT_SSL_VERIFYPEER = false` y `verify_peer = false` → expuesto a MITM.
- **Arreglo:** generar el QR localmente (librería PHP como `chillerlan/php-qrcode` o `endroid/qr-code`, o la pequeña `phpqrcode` sin Composer). Eliminar el código duplicado `AssetController::generateAndSaveQr` y usar sólo `QrService`.

### 2.10 🟠 El contenido del QR depende del dominio
- El QR codifica `BASE_URL . "/bienes/ficha/{id}"`, y `BASE_URL` se **autodetecta del host** con el que se accedió (`localhost`, IP del PC, dominio…). Si se generó desde `localhost`, la etiqueta pegada contiene `http://localhost/invent/...`.
- El escáner del inventario lo tolera (extrae el número por regex), pero un celular cualquiera que lea la etiqueta abrirá una URL inválida y, si se migra de servidor, todas las etiquetas físicas quedan apuntando a un dominio viejo.
- **Arreglo:** fijar `BASE_URL` en `.env` en producción y codificar en el QR el **código patrimonial** (o una URL corta estable `…/q/{custom_code}`), no el ID interno.

### 2.11 🟡 Logout por GET y falta de cabeceras de seguridad
- `/logout` es GET → cualquier `<img src=".../logout">` cierra la sesión (CSRF de logout, impacto bajo).
- No se envían `X-Frame-Options`/`frame-ancestors`, `X-Content-Type-Options: nosniff`, `Referrer-Policy`, ni CSP. Agregarlas en `public/index.php` o en `.htaccess`.

### 2.12 🟡 Exposición de errores
- `.env` tiene `APP_ENV=development` → `display_errors=1` y múltiples `die("Error…: " . $e->getMessage())` (`Database.php`, `Model::logActivity`, `Role::updatePermissions`, `Router`). En producción esto revela rutas y SQL.
- `InventoryController` devuelve `$e->getMessage()` al cliente.
- **Arreglo:** `APP_ENV=production` en el servidor, manejador global de excepciones (`set_exception_handler`) que registre en log y muestre una página genérica.

### 2.13 🟡 Credenciales de BD
- Se usa `root` sin contraseña (`.env`, `import_all_catalogos_2.py` con credenciales embebidas). Crear un usuario MySQL dedicado con permisos sólo sobre `db_patrimonio` y contraseña fuerte.

### 2.14 🟡 Document root
- El `DocumentRoot` es la raíz del proyecto y se depende del `.htaccess` para redirigir a `public/`. Si `mod_rewrite` falla o se desactiva, quedan descargables `.env`, los `.xlsx` con el padrón patrimonial, `import_all_catalogos_2.py`, `app/…`.
- **Arreglo:** apuntar el VirtualHost directamente a `public/` y mover los Excel fuera de la carpeta web. Como red de seguridad, en el `.htaccess` raíz: `<FilesMatch "\.(env|xlsx|py|md|sql)$"> Require all denied </FilesMatch>`.

### 2.15 🔵 Archivo residual
- `public/check_test_assets.php` se auto-elimina al ejecutarse; es un resto de pruebas. Borrarlo.

---

## 3. 🟠 Lógica de negocio e integridad de datos

### 3.1 Visibilidad por `created_by` incoherente [VERIFICADO]
- Bienes, Dashboard, Reportes y Exportación filtran por `created_by = usuario` para todo el que no sea rol 1.
- En BD: los **713** bienes activos tienen `created_by = NULL` (importados); los 6 con autor (5 del admin, 1 del usuario 2) están eliminados.
- **Resultado:** el usuario *Inventariador* ve **0 bienes** en `/bienes`, Dashboard y Reportes… pero en `/inventario` ve y puede modificar **los 713** (ese módulo no filtra).
- **Decisión requerida:** el patrimonio es institucional, no "del usuario que lo cargó". Recomendado: eliminar el filtro por `created_by` y, si se necesita restringir, hacerlo por **oficina/sede asignada** al usuario.
- Además la comparación se hace de forma inconsistente: a veces `Session::get('user_role_id') !== 1` y otras `(int)… === 1`. Centralizar en un helper `isSuperAdmin()`.

### 3.2 Toma de inventario
- **No se valida que la campaña esté abierta**: `ajaxVerify` y `ajaxRevert` permiten modificar campañas `CLOSED` o inexistentes (no hay FK). Validar `status = 'OPEN'`.
- **No existe flujo de cierre de campaña** (`end_date`, `status = CLOSED`) ni acta/informe de conciliación (sobrantes, faltantes), aunque el manual lo menciona (Paso 3).
- **Cambios de custodio/oficina hechos en campo no generan `movements`**: `ajaxVerify` actualiza `assets.office_id/responsible_id` directamente, mientras que `AssetController::ajaxUpdate` sí registra "Cambio Responsable"/"Cambio Ubicacion". Se pierde la trazabilidad del traslado.
- Al marcar un bien como **Faltante** (`found = 0`) igual se sobreescribe su estado de conservación y ubicación en el padrón.
- `location_id` (Sede) no se puede actualizar desde campo aunque se carga en la vista.
- `getCampaignStats()` cuenta como universo **todos** los bienes no eliminados, incluidos los que tienen `discharge_date` (baja contable) y los creados después de cerrar la campaña. Definir el universo (p.ej. bienes activos a la fecha de inicio de la campaña).
- `revert()` hace `DELETE` físico de la verificación; considerar conservar historial.
- `ajaxDatatable` no limita `length` (DataTables envía `-1` para "Todos" → `LIMIT -1` = error SQL; un valor enorme = consulta pesada). Limitar a 1–500 como en `AssetController`.

### 3.3 "Baja" y "Eliminar" son lo mismo
- `AssetController::delete` hace soft-delete y registra un movimiento `Baja`. Pero el formulario también tiene campos de baja (`discharge_date`, `discharge_reason`, `discharge_document`). Hoy un bien puede tener fecha de baja y seguir activo, o estar "eliminado" sin resolución de baja.
- **Recomendado:** separar *Baja patrimonial* (proceso con causal + resolución, el bien sigue consultable) de *Eliminar* (sólo para registros erróneos, restringido a administrador).

### 3.4 Sin transacciones
- Operaciones de varios pasos sin `beginTransaction()`: alta de bien + QR + fotos + movimiento; edición (los `movements` se insertan **antes** del `UPDATE`, si éste falla queda un movimiento falso); verificación + actualización del bien; baja + movimiento.

### 3.5 Validación de servidor insuficiente
- `asset_status`, `entry_type`, fechas (`entry_date` etc.), importes (`historical_cost`, `net_value`…), porcentajes y FKs (`subgroup_id`, `office_id`…) no se validan. Con `sql_mode` no estricto, valores inválidos se convierten en `0`, `''` o `0000-00-00` sin aviso.
- **Arreglo:** validar en PHP **y** activar modo estricto en MariaDB (`sql_mode = 'STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'`) — probar antes, puede destapar inserciones que hoy "pasan".

### 3.6 Datos contables desnormalizados
- `assets` guarda como **texto** `cost_center_code/desc`, `asset_account/desc`, `sunass_class/desc`, `discharge_reason` en lugar de FKs a sus catálogos. Si se corrige una descripción en el catálogo, los bienes quedan con la antigua; el borrado de catálogos depende de comparaciones por texto (`findWithRelations` hace `JOIN … ON a.discharge_reason = dr.code OR a.discharge_reason = dr.name`).
- Existen **dos** tablas de cuentas: `asset_accounts` (703 filas) y `accounting_accounts` (13 991 filas, la que usa el modelo `AssetAccount`). Aclarar cuál es la oficial y eliminar la otra.
- No hay cálculo automático de depreciación: `current_depreciation`, `net_value`, `book_value` se digitan a mano. Si es un requisito contable, implementar un proceso de cálculo (o dejar explícito que vienen del sistema contable).

### 3.7 Esquema de BD
- `inventory_campaigns` / `inventory_verifications` no tienen **claves foráneas** y usan `INT` con signo mientras `assets.id` es `INT UNSIGNED`.
- Índice duplicado en `assets` (`custom_code` UNIQUE + `idx_asset_custom_code`).
- Falta índice en `assets.created_by` (usado en casi todas las consultas filtradas), `assets.entry_date` (reportes) y `asset_status`.
- 2 números de serie duplicados en bienes distintos (revisar si es error de carga).

---

## 4. 🟡 Calidad de código, rendimiento y mantenibilidad

| # | Hallazgo | Dónde | Recomendación |
|---|---|---|---|
| 4.1 | **No hay script de base de datos versionado** (ni `schema.sql` ni migraciones). Las tablas se crean/alteran desde `import_all_catalogos_2.py` con `ALTER TABLE` en caliente. | repo | Exportar `mysqldump --no-data` a `database/schema.sql` y numerar cambios en `database/migrations/NNN_descripcion.sql`. |
| 4.2 | **Mucho trabajo sin commitear**: 25 archivos modificados y ~20 nuevos (controladores, modelos, servicios). Un fallo de disco = pérdida total. | git | Hacer commit ya; usar ramas por funcionalidad. |
| 4.3 | Imágenes QR (`public/assets/uploads/qrs/*.png`) versionadas en Git. | `.gitignore` | Ignorar `public/assets/uploads/` (dejar un `.gitkeep`). |
| 4.4 | Lógica de alta/edición de bien duplicada (~120 líneas copiadas entre `ajaxSave` y `ajaxUpdate`, incluida la lista de 36 `extraFields`). | `AssetController` | Extraer `buildAssetData()` y `validateAsset()`. |
| 4.5 | Subida de fotos implementada 3 veces. Generación de QR implementada 2 veces. `cleanString()` sin uso. | `AssetController`, `InventoryController`, `AssetPdfService` | Crear `UploadService`; usar sólo `QrService`. |
| 4.6 | Controladores con SQL directo (`Database::getConnection()->prepare(...)`) en vez de métodos del modelo. | casi todos | Mover consultas al modelo correspondiente. |
| 4.7 | El HTML de tablas (badges, botones) se genera en PHP dentro de los endpoints JSON. | `ajaxDatatable` (Bienes, Inventario) | Devolver datos y renderizar en el cliente (`columns.render`). |
| 4.8 | Vistas gigantes con JS embebido: `assets/index.php` (2 606 líneas), `inventories/index.php` (1 610). | `app/Views` | Mover JS a `public/assets/js/*.js`; reutilizar componentes de modal. |
| 4.9 | `ReportController::ajaxSearch` devuelve **todas** las filas con `a.*` sin paginar y calcula estadísticas en PHP. | Reportes | Paginación + `GROUP BY` en SQL para estadísticas. |
| 4.10 | `Router` convierte `{id}` a `([^/]+)` (el comentario dice `\d+`). Se compensa con `(int)` pero conviene restringir. | `Core/Router.php:40` | Usar `(\d+)` para parámetros `id`. |
| 4.11 | `Router` y `View` usan `die()` para errores de programación (controlador/vista inexistente). | `Core` | Lanzar excepciones y responder 500/404. |
| 4.12 | `Model::update()/delete()` hacen 2 `SELECT` extra por operación (para la auditoría) y `logActivity` hace `die()` en desarrollo si falla. | `Core/Model.php` | Aceptable; quitar el `die()`. |
| 4.13 | `ucfirst($this->table)` como "módulo" de auditoría (`Assets`, `Users`) mientras `InventoryController` usa `'Inventario'`. No hay pantalla para consultar la bitácora. | auditoría | Normalizar y crear vista `/auditoria` de sólo lectura. |
| 4.14 | `BASE_URL` autodetectado con `/invent` fijo. | `Config.php:27` | Definirlo siempre en `.env`. |
| 4.15 | PDF: FPDF usa ISO-8859-1; caracteres como `–`, `“ ”`, `€`, `Ñ` en algunos casos se pierden o salen `?`; entidades HTML salen literales (ver §2.6). | `AssetPdfService::c()` | `html_entity_decode()` antes de convertir y `iconv('UTF-8','windows-1252//TRANSLIT')`. |
| 4.16 | Exportación CSV vulnerable a *CSV/Formula injection* (un valor que empiece con `=`, `+`, `-`, `@` se ejecuta como fórmula en Excel). | `AssetController::export` | Anteponer `'` a esos valores. Considerar exportar `.xlsx` real (PhpSpreadsheet). |
| 4.17 | No hay pruebas automatizadas ni respaldos programados documentados. | — | Mínimo: pruebas de humo de rutas principales + `mysqldump` diario programado (Programador de tareas de Windows). |

---

## 5. Vistas y JavaScript

**Lo que está bien:** todas las peticiones POST envían el token CSRF (formularios, DataTables y `$.ajaxSetup` en inventario), y todas las URLs AJAX de las vistas coinciden con rutas existentes en `Routes.php`.

### 5.1 🟠 XSS en el DOM (datos de la API insertados como HTML sin escapar)
Sólo existen dos helpers de escape (`escapeHtml()` en `inventories/index.php:1565` y un `htmlspecialchars()` JS en `reports/index.php:387`), y se usan en pocos lugares. `assets/index.php` no tiene ninguno.

| # | Dónde | Qué se inserta sin escapar |
|---|---|---|
| 1 | `assets/index.php:2337-2448` (modal de búsqueda de catálogos, `$('#lookupTableBody').html(...)`) | código/nombre de centros de costo, clases SUNASS, causales de baja, responsables (DNI, nombres, cargo, oficina), también dentro de atributos `data-code="${…}"`. Las causales se cargaron con `import_all_catalogos_2.py` **sin escapar** → explotable directamente. |
| 2 | `assets/index.php:2513` | `Toast.fire({ title: \`Asignado: ${code} - ${name}\` })` — `title` de SweetAlert2 se interpreta como HTML. |
| 3 | `inventories/index.php:1198-1217` | diálogo de éxito con `html:` que interpola código, denominación, oficina y custodio leídos con `.text()` (texto ya decodificado). |
| 4 | `reports/index.php:275-281`, `318-330` | `custom_code`, `type`, `brand`, `model`, `asset_status` en la tabla de resultados y en `innerHTML` de estadísticas. |
| 5 | `roles/index.php:117`, `145-167` | nombre del rol, módulos y descripciones de permisos en `innerHTML`. |
| 6 | ~81 llamadas `Swal.fire('Error', response.message, 'error')` en todas las vistas | el 2.º argumento posicional de SweetAlert2 es **HTML**. Los mensajes del servidor incluyen texto del usuario (p.ej. *"No se encontró ningún bien que coincida con '…'"*). |

**Arreglo:** una única función global `esc()` en `layouts/main.php` aplicada a todas las interpolaciones; usar `text:` / `titleText:` en SweetAlert2. Junto con §2.6 (dejar de escapar al guardar), esto resuelve tanto el XSS como el doble escape.

### 5.2 🟡 Salida PHP
- `layouts/main.php:148` y `:158`: el mensaje flash se imprime crudo dentro de un string JS (`text: '<?= Session::getFlash(...) ?>'`). Un apóstrofo o salto de línea rompe el script; un flash dinámico sería inyectable. Usar `<?= json_encode(...) ?>`.
- `assets/label.php:251` lee `$_GET['year']` directamente en la vista; validarlo como entero en el controlador.
- Doble escape: en la búsqueda de cuentas (`assets/index.php:2295-2298` + `AssetAccountController.php:351`) la descripción escapada se copia a `asset_account_desc` y se vuelve a escapar al guardar, así que las entidades **se acumulan** en la BD con cada edición.
- El token CSRF se imprime ~30 veces en JS; bastaría un `<meta name="csrf-token">` + `$.ajaxSetup` global.

### 5.3 🟡 Recursos de terceros
- Ningún `<script>`/`<link>` de CDN tiene **SRI** (`integrity`).
- Sin versión fija (riesgo de cadena de suministro / cambios que rompen): `unpkg.com/html5-qrcode` (`assets/index.php:1`), `cdn.jsdelivr.net/npm/chart.js` (`dashboard/index.php:2`), `sweetalert2@11` (`main.php:14,78`).
- html5-qrcode se carga en **dos versiones distintas** (sin versión en Bienes, `@2.3.8` en Inventario).
- Cada DataTable descarga en tiempo de ejecución `cdn.datatables.net/plug-ins/1.13.4/i18n/es-ES.json` (~15 vistas).
- `assets/label.php:257-259` → `QrService::getQrImageUrl()`: si no existe el PNG local, **el navegador** carga el QR desde `api.qrserver.com`.
- **Recomendación:** como el sistema se usará en campo (posible mala conexión), descargar todas las librerías a `public/assets/vendor/` y servirlas localmente.

### 5.4 🟠 Carpeta de subidas
- `public/assets/uploads/` **no tiene `.htaccess`**; los archivos se sirven directamente. Agregar:
  ```apache
  # public/assets/uploads/.htaccess
  <FilesMatch "\.(php|phtml|phar|pl|py|cgi|sh)$">
      Require all denied
  </FilesMatch>
  php_flag engine off
  Options -Indexes
  ```

### 5.5 🟡 Errores funcionales en vistas
- `components/sidebar.php:11`: `str_replace('/invent', '', $basePath)` también borra `/invent` dentro de **`/inventario`** → queda `/ario` y el menú *Toma de Inventario* nunca se marca como activo. Además fija la carpeta `/invent`. Usar `preg_replace('#^/invent#', '', …)` o, mejor, `Request::getUri()`.
- `components/sidebar.php:7,21` declara funciones globales (`isActive`, `hasPerm`) dentro de la vista; si se incluye dos veces → *Cannot redeclare*. Envolver en `if (!function_exists(...))` o moverlas a un helper.
- `assets/index.php`: la lógica del modal de edición está duplicada casi completa (`.btn-edit-asset` 1485-1580 y `window.openEditAssetModal` 2001-2090).
- `inventories/index.php:1590-1602` redefine `showLoader`/`hideLoader` con `Swal`, pisando el loader global de `main.php:93-110`; `hideLoader()` cierra cualquier diálogo abierto.
- Rutas estáticas inconsistentes: `inventories/index.php:976,1031` usan `BASE_URL/assets/logo.png` mientras el resto usa `BASE_URL . ASSET_URL_PREFIX` → se rompe en uno de los dos entornos (local / Hostinger).

### 5.6 🔵 Mantenibilidad del frontend
- JS embebido: ~1 210 líneas en `assets/index.php` y ~860 en `inventories/index.php`.
- El mismo patrón CRUD (abrir modal, guardar por AJAX, confirmar borrado, idioma de DataTables) está copiado en 10 vistas de catálogos. Extraerlo a `public/assets/js/crud.js` daría un único lugar para `esc()`, CSRF y mensajes.
- Helpers repetidos (`fmtDate`, etc.) en Bienes, Inventario y Reportes.

---

## 6. Plan de acción sugerido

### Fase 1 — Correcciones inmediatas (1–2 días)
- [ ] §1.1 `prepare()` faltante en `Asset::allWithRelations` (exportar CSV).
- [ ] §1.2 método `query()` inexistente al crear campaña.
- [ ] §1.3–1.5 placeholders repetidos (Reportes, Centros de Costo, Cuentas).
- [ ] §1.6 `json_encode` en `InventoryController::logAudit`.
- [ ] §1.7 agregar `Chatarra` al ENUM de verificaciones.
- [ ] §2.1 bloquear login de usuarios inactivos.
- [ ] §2.3 `session_regenerate_id(true)` en login.
- [ ] §2.15 borrar `public/check_test_assets.php`.
- [ ] §4.2 commit de todo el trabajo pendiente + `schema.sql`.

### Fase 2 — Seguridad y reglas de negocio (1–2 semanas)
- [ ] §2.2 permisos `CATALOG_*` separados de `ROLE_*`.
- [ ] §2.4 revalidar usuario/permisos en cada request.
- [ ] §2.5 excluir `password` de la bitácora (y limpiar los registros existentes).
- [ ] §2.6 dejar de escapar al guardar; escapar al mostrar; script de limpieza de datos.
- [ ] §2.8 validación real de imágenes + `.htaccess` en `uploads/`.
- [ ] §2.9 / §2.10 QR local y con contenido estable.
- [ ] §3.1 decidir la regla de visibilidad por `created_by`.
- [ ] §3.2 validar campaña abierta, registrar movimientos desde campo, cierre de campaña.
- [ ] §1.8 regla de unicidad para registros dados de baja.
- [ ] §5.1 corregir XSS en vistas (`esc()` global + `text:` en SweetAlert2); §5.2 flash con `json_encode`.
- [ ] §5.4 `.htaccess` en `uploads/`; §5.5 corregir resaltado del menú Inventario.
- [ ] §5.3 servir librerías JS/CSS localmente con versión fija.
- [ ] §2.12–2.14 configuración de producción (`APP_ENV`, usuario MySQL, DocumentRoot, cabeceras).

### Fase 3 — Robustez y mantenibilidad (continuo)
- [ ] §3.4 transacciones; §3.5 validación de servidor + `sql_mode` estricto.
- [ ] §3.6 normalizar catálogos contables a FKs; definir tabla de cuentas oficial.
- [ ] §3.7 FKs e índices faltantes; §1.9 ampliar `assets.type` y reimportar.
- [ ] §3.3 separar Baja patrimonial de Eliminación.
- [ ] §4.x refactor de controladores/vistas, módulo de bitácora, respaldos automáticos, pruebas.

---

## Anexo A — Datos observados en la base de datos (v1.3, 01/10/2026)

Cada cifra sale de una consulta de `docs/consultas_anexo_A.sql` (columna **Consulta**), ejecutada sobre `db_patrimonio_test`, copia completa de la BD real tomada en la línea base. "Activo" = `deleted_at IS NULL`.

| Consulta | Métrica | Valor |
|---|---|---|
| A1 | Bienes registrados / activos / eliminados | 719 / 713 / 6 |
| A2 | Activos con `created_by = NULL` / eliminados con autor | 713 de 713 / 6 |
| A3 | Activos sin QR registrado en BD (`qr_code` vacío) | 698 |
| A4 | `discharge_date` válida / `0000-00-00` / con causal de baja | **0** / 2 / 2 |
| A4b | Detalle de los registros con fecha de baja | 153 `030010114` y 366 `060050079`: fecha `0000-00-00`, causal `OB`, ambos activos (ver HA-03) |
| A5 | Activos con denominación (`type`) de exactamente 50 caracteres | 26 |
| A6 | Números de serie repetidos entre activos (sin vacíos ni `S/N`, `SN`, `S/S`, `N/A`, `-`, `0`) | 2 valores en 4 bienes |
| A7 | Campañas / verificaciones | 1 (2026, OPEN) / 0 |
| A8 | Movimientos registrados | 8 (Alta = 2, Baja = 6) |
| A9 | Usuarios no eliminados (con `status = 0`) / roles | 2 (0) / 3 |
| A10 | `sql_mode` global | `NO_ZERO_IN_DATE,NO_ZERO_DATE,NO_ENGINE_SUBSTITUTION` (no estricto) |
| A11 | Versiones | **PHP 8.2.12** (módulo de Apache 2.4.58 de XAMPP; `X-Powered-By` en `http://localhost:8080`) · MariaDB 10.4.32. El `php` del PATH es otro (Laragon 8.1.10) y **no** es el que ejecuta la app |

Notas de método:
- **A3** se obtuvo después de revertir un efecto secundario de la auditoría: una consulta manual a `/api/bienes/detalle/153` generó un QR en la copia mediante `api.qrserver.com`. Se revirtió el 01/10/2026; la BD real nunca cambió.
- La app se sirve en **Apache `:8080` y `https://:443`**. El puerto 80 es IIS (otro servicio) y responde 404 en `/invent`. Como `BASE_URL` se autodetecta del `Host`, los QR codifican el host y puerto con que se accedió (§2.10).

## Anexo B — Matriz de permisos actual

| Rol | Permisos |
|---|---|
| 1 · Super Administrador | Todos (además el código le da acceso total por `role_id = 1`) |
| 2 · Inventariador | DASHBOARD_VIEW, ASSET_VIEW/CREATE/EDIT/PRINT/EXPORT, INVENTORY_VIEW/EDIT/DELETE, REPORT_VIEW, QR_GENERATE/PRINT |
| 3 · Consulta | DASHBOARD_VIEW, ASSET_VIEW/PRINT/EXPORT, INVENTORY_VIEW, REPORT_VIEW, QR_PRINT |

Observaciones: ningún rol distinto al 1 tiene `ROLE_VIEW`, por lo que hoy **sólo el administrador puede mantener catálogos** (efecto colateral de §2.2). Los permisos `QR_GENERATE`, `QR_PRINT`, `REPORT_PDF` y `REPORT_EXCEL` no se usan en ningún lugar del código; `ROLE_DELETE` se usa (mal) para borrar catálogos contables. El rol *Inventariador* no tiene `INVENTORY_CREATE` (no puede abrir campañas), lo cual es coherente, pero tampoco puede ver catálogos.


# Prompt para Claude Code — Corrección del Sistema de Control Patrimonial (EPS RIOJA S.A.)

> Uso: copiar `AUDITORIA_SISTEMA.md` a la raíz del repositorio (o a `docs/`), abrir Claude Code en la raíz del proyecto y pegar todo lo que sigue a esta línea.

---

## ROL Y CONTEXTO

Eres un ingeniero senior de PHP con experiencia en sector público. Vas a corregir hallazgos de un diagnóstico técnico del Sistema de Control Patrimonial de EPS RIOJA S.A. (PHP 8.1, MariaDB 10.4, JavaScript/HTML/CSS, monolito modular propio, DataTables, SweetAlert2). El documento `AUDITORIA_SISTEMA.md` describe cada hallazgo con su sección (§). Léelo completo antes de tocar código.

El sistema contiene el padrón patrimonial institucional y datos personales (DNI y nombres de responsables). Cada cambio puede ser revisado por Control Interno/OCI: debe ser pequeño, trazable y reversible.

## REGLAS INNEGOCIABLES

1. **Stack:** solo PHP, JavaScript, HTML, CSS y SQL. No agregues frameworks, lenguajes ni dependencias nuevas sin justificarlo por escrito y esperar mi aprobación. No uses ni crees scripts Python. Si propones una librería (p. ej. QR local), presenta primero 2 alternativas comparadas por costo, riesgo y mantenimiento mínimo, y espera mi decisión.
2. **No toques la base de datos de producción ni la real de desarrollo para pruebas destructivas.** Trabaja contra una copia (`db_patrimonio_test`) creada con mysqldump. Toda alteración de esquema va como migración versionada en `database/migrations/NNN_descripcion.sql` (con su `NNN_descripcion_rollback.sql`). Cero cambios manuales no registrados.
3. **Nada destructivo sobre datos sin mi autorización explícita.** Los scripts de limpieza de datos (§1.9, §2.5, §2.6) se entregan escritos y probados en modo `--dry-run` sobre la copia; **no los ejecutes sobre la BD real**. Nunca borres ni edites registros de `audit_logs` salvo mediante el script de redacción de §2.5 que yo ejecute.
4. **Código PHP:** PDO con consultas preparadas siempre (placeholders con nombres únicos: no repetir un mismo `:nombre` en una consulta), `password_hash`/`password_verify`, validación en cliente y servidor con listas blancas, escape de salida, CSRF validado en servidor con `hash_equals`, sesiones seguras, secretos solo en `.env` fuera del repositorio. Ninguna credencial en código ni en commits.
5. **Visual FoxPro u otras fuentes externas:** no aplican a este repositorio; no escribas hacia ningún sistema externo.
6. **Mínimo cambio necesario.** No refactorices lo que no esté en el alcance. No reformatees archivos completos. Si detectas deuda adicional, anótala en `docs/HALLAZGOS_ADICIONALES.md` y no la corrijas.
7. **Un commit por hallazgo**, en una rama `fix/diagnostico-2026-10`, con mensaje `fix(§X.Y): descripción breve` o `sec(§X.Y): …`. No hagas push ni merge a la rama principal.
8. **Antes de corregir cada hallazgo, reprodúcelo** (consulta SQL, script CLI o prueba de humo) y deja constancia del resultado. Si el hallazgo no se reproduce o el código difiere de lo descrito, no lo corrijas: repórtalo.
9. **No inventes** rutas, nombres de columnas, versiones ni normas. Si algo no está en el código, pregúntame.
10. **Después de cada fase, detente** y entrega el reporte de la fase (ver "Formato de reporte"). No pases a la siguiente fase hasta que yo escriba `continúa`.

## DECISIONES YA TOMADAS

- **§1.8 (unicidad tras baja):** opción (a). Un código patrimonial, DNI, usuario o correo dado de baja **no se reutiliza**: la validación de unicidad en la app debe considerar también registros con `deleted_at` no nulo, con mensaje claro ("ya existió y fue dado de baja").
- **§3.1 (visibilidad por `created_by`):** **NO implementar todavía.** Es decisión de negocio pendiente. Solo centraliza la comprobación de super administrador en un helper `isSuperAdmin()` sin cambiar el comportamiento.
- **§3.3 (Baja vs Eliminar), §3.6 (normalización contable) y refactors del §4:** fuera de alcance de este prompt.
- **§3.5 `sql_mode` estricto:** no lo actives. Entrega una migración/consulta de diagnóstico que liste las filas que fallarían bajo modo estricto (fechas `0000-00-00`, ENUM vacíos, truncamientos) y repórtala.

## FASE 0 — Preparación (obligatoria antes de cualquier fix)

1. Crea la rama `fix/diagnostico-2026-10`. Haz commit del estado actual tal cual está (todo el trabajo sin commitear), en uno o varios commits descriptivos, **antes de modificar nada**. Registra el hash resultante: es la línea base del diagnóstico.
2. Agrega a `.gitignore` `public/assets/uploads/` (dejando `.gitkeep`) y asegura que `.env` no esté versionado (§4.3). Si hay QR/fotos ya versionados, quítalos del índice con `git rm --cached` sin borrarlos del disco.
3. Genera `database/schema.sql` con `mysqldump --no-data` y crea `database/migrations/` con un README de convención de numeración (§4.1). Crea `db_patrimonio_test` a partir de un dump completo y úsala para todas las pruebas.
4. Crea `tests/smoke.php` (PHP CLI puro, sin frameworks) que recorra las rutas principales y los endpoints críticos con una sesión de prueba y reporte OK/FALLA. Debe ejecutarse contra la BD de prueba. Ejecútalo y guarda el resultado inicial (se espera que falle en §1.1–§1.5).
5. Busca con `grep` todos los casos de placeholders con nombre repetido en consultas PDO en todo `app/` (no solo los 3 del informe) y de bloques `catch` vacíos. Lista los resultados.

**Entrega el reporte de Fase 0 y espera `continúa`.**

## FASE 1 — Fallas funcionales y accesos (rápido, bajo riesgo)

Corrige en este orden, con reproducción previa y prueba de humo posterior:

- **§1.1** `Asset::allWithRelations`: falta `prepare()`.
- **§1.2** `InventoryController` línea ~138: método `query()` inexistente; agrega `findByYear()` al modelo `InventoryCampaign` usando PDO preparado.
- **§1.3, §1.4, §1.5** placeholders repetidos (Reportes, Centros de Costo, Cuentas) **y todos los demás casos que encontraste en la Fase 0**.
- **§1.6** `logAudit()` del inventario: `details` debe ser JSON válido (`json_encode(..., JSON_UNESCAPED_UNICODE)`); reemplaza el `catch` vacío por `error_log()` con contexto (sin datos personales). Aplica el mismo criterio a los demás `catch` vacíos hallados.
- **§1.7** migración para agregar `'Chatarra'` al ENUM de `inventory_verifications.asset_status` (con rollback) + lista blanca de estados en PHP al verificar.
- **§1.8** según decisión (a).
- **§1.9** solo la migración `ALTER TABLE assets MODIFY type VARCHAR(255) NOT NULL` (con rollback). **No reimportes ni modifiques datos.** Entrega además un script CLI `database/tools/listar_denominaciones_50.php` que liste los 26 bienes con `type` de 50 caracteres (código, id, texto) en CSV, para que yo los coteje con el Excel; no escribe en la BD.
- **§2.1** bloquear login de usuarios con `status = 0` antes de verificar contraseña, con mensaje genérico.
- **§2.3** `session_regenerate_id(true)` en el login. Revisa además los parámetros de la cookie de sesión (`HttpOnly`, `Secure` cuando haya HTTPS, `SameSite=Lax` o `Strict`, `session.use_strict_mode=1`) y corrígelos si faltan.
- **§2.15** eliminar `public/check_test_assets.php`.
- **§4.16** CSV injection en la exportación (anteponer `'` a valores que empiecen con `=`, `+`, `-`, `@`, tab o retorno).

**Entrega el reporte de Fase 1 y espera `continúa`.**

## FASE 2 — Seguridad (respeta este orden: hay dependencias)

**2A. Escape de salida (debe ir antes de cambiar `sanitize()`):**
1. §5.1: crea UNA función global `esc()` en el layout principal y aplícala a todas las interpolaciones señaladas en la tabla del §5.1; cambia las llamadas `Swal.fire(titulo, mensaje, tipo)` por `text:`/`titleText:` (el segundo argumento posicional es HTML). Usa `textContent` o `esc()` en todo `innerHTML`/`.html()` con datos del servidor, incluidos los atributos `data-*`.
2. §5.2: mensajes flash con `json_encode`; validar `$_GET['year']` como entero en el controlador; un único `<meta name="csrf-token">` con `$.ajaxSetup` global en lugar del token repetido (solo si no cambia comportamiento; si dudas, déjalo).
3. §4.15: en `AssetPdfService::c()` aplica `html_entity_decode` + conversión a `windows-1252//TRANSLIT` antes de FPDF.

**2B. Entrada y datos (solo después de 2A):**
4. §2.6: `Request::sanitize()` pasa a hacer solo `trim()`. Verifica con prueba que ninguna vista imprime sin escapar. Entrega `database/tools/decode_entidades.php` con `--dry-run` por defecto, que decodifique entidades HTML en columnas de texto de forma iterativa hasta estabilizar (hay acumulación `&amp;amp;` documentada en §5.2), imprima conteos por tabla/columna y requiera `--apply` y confirmación de respaldo para escribir. **No lo ejecutes en la BD real.**
5. §2.5: agrega `hiddenInLog` a `Model` y `['password']` en `User`; filtra en `logActivity()`. Entrega `database/tools/redactar_password_bitacora.php` (dry-run por defecto) que reemplace **solo** el campo `password` dentro del JSON de `audit_logs.details`, conserve el resto del registro intacto y escriba un registro de intervención en la propia bitácora. Requiere `--apply`. **No lo ejecutes en la BD real.**

**2C. Autorización y sesión:**
6. §2.2: crear permisos `CATALOG_VIEW/CATALOG_EDIT/CATALOG_DELETE` (migración que los inserte y los asigne al rol 1) y usarlos en las rutas de catálogos; reservar `ROLE_*` solo para `/roles` (incluido `ROLE_DELETE`, hoy usado mal en catálogos contables). Impedir que un usuario edite el rol al que pertenece y que alguien que no sea rol 1 asigne `role_id = 1`.
7. §2.4: en `AuthMiddleware`, recargar estado (`status`, `deleted_at`) y permisos del usuario en cada petición (una consulta preparada) y cerrar sesión si fue desactivado/eliminado.
8. §2.7: mensaje genérico de login sin enumerar usuarios; política mínima de contraseña (longitud mínima, validada en servidor). No cambies la lógica de bloqueo sin consultarme.
9. Verificación que el informe no documentó (repórtala aunque salga limpia): (a) el servidor valida el token CSRF en **todas** las rutas POST/PUT/DELETE con `hash_equals`; (b) ninguna consulta concatena entrada del usuario, en particular `ORDER BY`/`LIMIT` de los endpoints DataTables (usar lista blanca de columnas y límites 1–500); (c) si `/bienes/ficha/{id}` exige sesión; (d) logout por POST con CSRF (§2.11).

**2D. Subidas y configuración:**
10. §2.8: validar imágenes con `finfo_file()` + `getimagesize()`, tamaño máximo 5 MB, nombres con `bin2hex(random_bytes(8))`, también para `photo_base64` en `ajaxVerify`. Re-codificar con GD si está disponible. Extrae esto a un único `UploadService` (§4.5) solo si no amplía el alcance; si lo amplía, solo duplica la validación y anótalo.
11. §5.4: `.htaccess` en `public/assets/uploads/` y §2.14: `.htaccess` raíz que niegue `.env`, `.xlsx`, `.py`, `.md`, `.sql`.
12. §2.11: cabeceras `X-Frame-Options`, `X-Content-Type-Options`, `Referrer-Policy` (sin CSP todavía; propón una política compatible con las librerías actuales y no la actives).
13. §2.12: manejador global `set_exception_handler` que registre en log y muestre página genérica; quitar los `die()` que exponen mensajes SQL (§4.11, §4.12) y los `$e->getMessage()` devueltos al cliente (`InventoryController`).
14. §2.13 y §2.10/§4.14: no cambies credenciales ni dominios; solo asegura que `BASE_URL` pueda definirse en `.env` y que el código de BD lea usuario/clave de `.env`. Documenta en `docs/DESPLIEGUE.md` los pasos para crear un usuario MySQL dedicado (sin ejecutarlos).

**2E. Toma de inventario (acotado):**
15. §3.2: validar campaña existente y `status = 'OPEN'` en `ajaxVerify` y `ajaxRevert`; limitar `length` en `ajaxDatatable` a 1–500; registrar en `movements` los cambios de custodio/oficina hechos desde campo, igual que `AssetController::ajaxUpdate`; dentro de una transacción (§3.4) junto con la verificación y la actualización del bien. No implementes cierre de campaña ni acta de conciliación: propón un diseño en `docs/PROPUESTA_CIERRE_CAMPANA.md` con 2 alternativas.
16. §3.4: transacciones solo en los flujos tocados arriba y en la edición de bien (el `movement` no debe insertarse antes de un `UPDATE` que puede fallar).
17. §3.5: validación de servidor con listas blancas para `asset_status`, `entry_type`, fechas e importes en alta/edición de bienes, devolviendo error claro; no actives `sql_mode` estricto (ver decisiones).

**Entrega el reporte de Fase 2.**

## ALCANCE EXCLUIDO

§2.9 y QR local (esperan mi decisión de librería), §3.1, §3.3, §3.6, §3.7 (FKs/índices: solo propón la migración en un archivo aparte sin aplicarla), refactor de vistas y controladores (§4.4–§4.9), DataTables/librerías locales (§5.3) y respaldos programados.

## FORMATO DE REPORTE (al cerrar cada fase)

Entrega en `docs/REPORTE_FASE_N.md`, en tabla: hallazgo (§) · reproducido sí/no (cómo) · archivos modificados · commit (hash) · prueba que lo verifica · resultado. Después, en prosa: lo que **no** pudiste corregir y por qué, lo que descubriste fuera de alcance, y cualquier decisión que necesites de mí. Incluye el resultado actualizado de `tests/smoke.php`. No marques nada como "corregido" sin prueba ejecutada; distingue **[VERIFICADO]** (probado), **[SUPUESTO]** y **[PENDIENTE DE DECISIÓN]**.

## INICIO

Empieza por la Fase 0. Antes de modificar cualquier archivo, confirma que has leído `AUDITORIA_SISTEMA.md` completo y resume en 5 líneas el estado del repositorio (rama actual, archivos sin commitear, presencia de `.env`, motor y versión de BD detectados).
