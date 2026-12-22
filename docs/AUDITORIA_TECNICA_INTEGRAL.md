# AUDITORÍA TÉCNICA INTEGRAL · Sistema de Control Patrimonial y Toma de Inventario (EPS RIOJA S.A.)

| | |
|---|---|
| **Sistema auditado** | `C:\xampp\htdocs\invent`, el código que sirve Apache en `http://localhost:8080/invent/` |
| **Base de datos auditada** | `db_patrimonio` (MariaDB 10.4.32), la que indica `DB_NAME` en el `.env` del sistema |
| **Fecha** | 06/10/2026 |
| **Método** | Lectura directa del código fuente (todos los controladores, modelos, servicios, núcleo, middlewares, vistas, JavaScript en línea y CSS) y consultas de **sólo lectura** a `information_schema` y a la BD. No se modificó ningún archivo ni dato. Para cada afirmación importante se cita `archivo:línea`. |
| **Convenciones** | **[EXISTE]** funcionalidad comprobada en el código · **[OBSERVADO]** comportamiento verificado en la BD o al leer el código · **[CONFIG]** configuración · **[PROBLEMA]** defecto encontrado · **[RECOMENDACIÓN]** mejora propuesta · **NO DETERMINADO**: no se puede confirmar sólo con el código |

> Las referencias `archivo:línea` corresponden al estado del código al 06/10/2026.

## Índice

1. Resumen del sistema y objetivos de la documentación
2. Inventario completo del proyecto
3. Arquitectura
4. Estructura de carpetas
5. Núcleo (`app/Core`) y middlewares
6. Rutas del sistema
7. Módulos funcionales
8. Controladores (detalle por método)
9. Modelos y acceso a datos
10. Base de datos
11. Autenticación
12. Roles y permisos
13. Sesiones, CSRF y seguridad
14. JavaScript y AJAX
15. Vistas e interfaz
16. Servicios (PDF, QR)
17. Procesos de negocio
18. Inventario patrimonial (en profundidad)
19. Auditoría y bitácora
20. Archivos y almacenamiento
21. Dependencias
22. Configuración
23. Flujos completos (diagramas)
24. Matriz de dependencias
25. Mapa general del sistema
26. Problemas y oportunidades de mejora
27. Calidad del código
28. Cómo entender este sistema rápidamente
29. Resumen ejecutivo final

---

## 1. Resumen del sistema

**Qué es.** Es una aplicación web interna de EPS RIOJA S.A. para administrar el **patrimonio institucional** (bienes muebles e inmuebles) y para la **toma de inventario físico anual**. Permite:
- registrar cada bien con su clasificación, custodio, ubicación, datos contables, depreciación y datos regulatorios SUNASS;
- llevar el historial de altas, bajas, traslados y cambios de custodio;
- generar la ficha técnica en PDF, la etiqueta térmica con QR y la exportación a CSV;
- hacer campañas anuales de constatación física con escáner QR, por cámara o con lector USB;
- consultar un dashboard y reportes filtrados;
- mantener los catálogos (grupos, subgrupos, responsables, oficinas, locales, fuentes de financiamiento, centros de costo, plan contable, clases SUNASS y causales de baja);
- administrar usuarios y la matriz de permisos por rol.

**Quién lo usa.** En la BD hay 3 roles: *Super Administrador* (id 1), *Inventariador* (id 2) y *Consulta* (id 3). Hay 2 usuarios activos: uno del rol 1 y uno del rol 2. **[OBSERVADO]** con consulta a `users` y `roles`.

---

## 2. Inventario completo del proyecto

### 2.1 Archivos por tipo (sin `.git`)

| Tipo | Cantidad | Dónde están | Qué representan |
|---|---|---|---|
| `.php` | 107 | `app/` (73 propios + FPDF), `public/index.php`, `database/tools/` (3), `tests/` (4) | Código de la aplicación, librería FPDF, herramientas CLI y pruebas |
| `.js` | **0** | — | **No hay archivos JavaScript propios.** Todo el JS está en línea dentro de 19 vistas PHP (§14) |
| `.css` | 2 | `public/assets/css/style.css` (590 líneas, el único propio); `app/ThirdParty/fpdf/` (documentación de FPDF) | Estilos de la interfaz |
| `.htm` | 59 | `app/ThirdParty/fpdf/doc` y `tutorial` | Manual de FPDF (no lo usa la app) |
| `.map` | 20 | `app/ThirdParty/fpdf/makefont` | Mapas de codificación de FPDF (para crear fuentes; no se usan en tiempo de ejecución) |
| `.png` / `.jpg` | 26 / 1 | `public/assets/logo.png`; `public/assets/uploads/qrs/` (24 QR); `public/assets/uploads/` (1 foto) | Logo institucional, QR generados y fotos de bienes |
| `.sql` | 8 | `database/schema.sql`, `database/migrations/` (4), `docs/consultas_anexo_A.sql`, `tests/fixtures/` (2) | Esquema, migraciones, consultas de soporte y datos de prueba |
| `.md` | 11 | raíz (`AUDITORIA_SISTEMA.md`, `DOCUMENTACION_SISTEMA_INVENTARIO.md`, `README.md`), `docs/` (7), `database/migrations/README.md` | Documentación |
| `.xlsx` | 3 | raíz | Fuentes de la importación inicial: padrón 2026 y catálogos. **Contienen datos patrimoniales y personales** |
| `.py` | 1 | raíz: `import_all_catalogos_2.py` | Script de importación desde Excel con `openpyxl` y `pymysql`, con credenciales de BD en el propio archivo |
| `.csv` | 2 | `database/tools/salida/` | Salidas de diagnóstico de texto corrupto |
| `.env`, `.env.example` | 1 + 1 | raíz | Configuración (§22) |
| `.htaccess` | 2 | raíz y `public/` | Reescritura de URL (§3.2) |
| `.gitignore` | 1 | raíz | Excluye `.env`, `*.xlsx`, el `.py`, `uploads/*` y `database/tools/salida/` |
| Composer | **no existe** | — | No hay `composer.json` ni `vendor/`. FPDF está copiada a mano |

### 2.2 Carpetas importantes

| Carpeta | Finalidad | Contenido | Relación | Principal / auxiliar |
|---|---|---|---|---|
| `public/` | Raíz web efectiva | `index.php` (front controller), `.htaccess`, `assets/` (CSS, logo, `uploads/`) | Recibe todas las peticiones del `.htaccess` raíz; carga `app/` | **Principal** |
| `public/assets/uploads/` | Archivos generados por los usuarios | Fotos de bienes y `qrs/` (PNG de QR) | La escriben `AssetController`, `InventoryController` y `QrService`; la leen las vistas y el PDF | **Principal** (datos) |
| `app/Config/` | Configuración y rutas | `Config.php` (constantes), `Routes.php` (96 rutas) | La cargan `public/index.php` y el router | **Principal** |
| `app/Core/` | Micro-framework propio | 10 clases: Router, Request, Response, Session, Controller, Model, View, Database, Env, Middleware | La usan todos los controladores y modelos | **Principal** |
| `app/Middlewares/` | Filtros de petición | Auth, Csrf, Role | Los ejecuta el router antes del controlador | **Principal** |
| `app/Controllers/` | Lógica de cada pantalla y API | 17 controladores (4 320 líneas) | Usan modelos, servicios, `Request`/`Response` y vistas | **Principal** |
| `app/Models/` | Acceso a datos | 16 modelos (1 133 líneas), uno por tabla | Heredan de `Core\Model`; usan PDO | **Principal** |
| `app/Services/` | Procesos especializados | `AssetPdfService` (ficha PDF) y `QrService` (QR) | Los llaman `AssetController` e `InventoryController` | **Principal** |
| `app/Views/` | HTML + JavaScript | 23 archivos: 2 layouts, sidebar, errores y una pantalla por módulo (9 278 líneas) | Las rellena `View::render()` con los datos del controlador | **Principal** |
| `app/ThirdParty/fpdf/` | Librería PDF | FPDF 1.86, con fuentes, manual y tutorial | La usa `AssetPdfService` | Principal (dependencia) |
| `database/` | Esquema y mantenimiento | `schema.sql` (foto del esquema), `migrations/` (001 y 002, con rollback), `tools/` (3 herramientas CLI de diagnóstico y corrección de texto corrupto) | No los carga la aplicación web | **Auxiliar** |
| `tests/` | Pruebas CLI | `smoke.php` y `smoke_runner.php` (prueba de humo), `auth_test.php`, `unique_edit_test.php`, `fixtures/` | Ejecutan la app en proceso contra la BD de prueba `db_patrimonio_test` | **Auxiliar** |
| `docs/` | Documentación de mantenimiento | Reportes de fases, runbook de despliegue, hallazgos, checklist de navegador y consultas SQL | — | **Auxiliar** |
| `scratch/` | Vacía | — | — | Residual |

---

## 3. Arquitectura

### 3.1 Patrones que realmente existen (verificados)

| Patrón | ¿Existe? | Evidencia |
|---|---|---|
| **Front Controller** | Sí | Toda petición entra por `public/index.php` (`.htaccess` raíz → `public/`; `public/.htaccess` → `index.php` si no es un archivo real) |
| **MVC** | Sí, en variante simple | Controladores en `app/Controllers`, modelos en `app/Models` y vistas PHP en `app/Views` renderizadas por `Core\View`. Varios controladores también ejecutan **SQL directo** (dashboard, reportes, inventario, validaciones de borrado), así que la separación no es estricta |
| **Router** | Sí, propio | `Core\Router` con registro `get/post`, patrones `{param}` → regex `([^/]+)` (`Router.php:40`) y búsqueda lineal (`Router.php:69`) |
| **Middleware (pipeline)** | Sí | `Router::runMiddlewarePipeline()` encadena clases con `handle($req, $res, $permisos, $next)` (`Router.php:113-131`) |
| **Active Record / Table Gateway** | Parcial | `Core\Model` ofrece `all/find/create/update/delete` genéricos sobre `$table` (`Model.php:22-166`). Los modelos devuelven **arrays asociativos**, no objetos con estado; es más un *Table Data Gateway* que un Active Record |
| **Singleton** | Sí | Conexión PDO única en `Core\Database::getConnection()` (`Database.php:10-44`) |
| **Service Layer** | Mínima | Sólo dos servicios estáticos: PDF y QR. El resto de la lógica de negocio vive en los controladores |
| **Repository** | No | No hay repositorios: los modelos o los controladores consultan directamente |
| **Inyección de dependencias** | No | Los controladores crean con `new` sus modelos y servicios. `Request` y `Response` se pasan por el constructor desde el router (`Router.php:142`); es la única inyección |
| **Autoload** | Propio (PSR-4 básico) | `spl_autoload_register` en `public/index.php:10-33` mapea `App\` → `app/` |
| **Plantillas** | PHP nativo | `extract($data)` + `include` (`View.php:13-38`) |

### 3.2 Flujo general real de una petición

```text
Navegador (HTML/JS, jQuery $.ajax / fetch / formularios)
   │  GET o POST a  http://host:8080/invent/<ruta>
   ▼
Apache 2.4 (XAMPP), DocumentRoot = C:\xampp\htdocs
   │  .htaccess raíz:     RewriteRule ^(.*)$ public/$1
   │  public/.htaccess:   si no es archivo/directorio real → index.php
   ▼
public/index.php  (front controller)
   │  1) require app/Config/Config.php → Env::load(.env), constantes, zona horaria, display_errors
   │  2) spl_autoload_register (App\ → app/)
   │  3) Core\Session::init()  (cookie HttpOnly, SameSite=Lax, strict_mode)
   │  4) new Core\Router + require app/Config/Routes.php (registra 96 rutas)
   │  5) $router->dispatch()
   ▼
Core\Router::dispatch()
   │  Request::getUri() quita el prefijo /invent y la query string
   │  busca la primera ruta con mismo método y regex coincidente
   │  arma la cadena: [middlewares de la ruta] (+ CsrfMiddleware si es POST) (+ RoleMiddleware si hay permisos)
   ▼
Middlewares, en orden:  AuthMiddleware → CsrfMiddleware (sólo POST) → RoleMiddleware
   │  si alguno falla: redirect (/login, /forbidden) o JSON 403 y exit
   ▼
Controller::<accion>($params)
   │  authorize('PERMISO') de nuevo (segunda capa)
   │  lee la entrada con Request::input()/query()  ← htmlspecialchars(trim()) sobre TODO
   │  valida, llama a Modelos y Servicios
   ▼
Modelo (Core\Model y subclases)  /  SQL directo en el controlador
   ▼
PDO (Core\Database, singleton, ERRMODE_EXCEPTION, EMULATE_PREPARES=false)
   ▼
MariaDB 10.4 · db_patrimonio
   ▼
Respuesta:
   ├── HTML: View::render(vista, datos, layout) → layouts/main.php o auth.php
   ├── JSON: Response::json / success / error → exit
   ├── Redirect: Response::redirect → header Location → exit
   ├── PDF: AssetPdfService → FPDF::Output('I') → exit
   └── CSV: AssetController::export → php://output → exit
```

---

## 4. Estructura de carpetas (árbol real)

```text
invent/
├── .env  .env.example  .htaccess  .gitignore  README.md
├── AUDITORIA_SISTEMA.md  DOCUMENTACION_SISTEMA_INVENTARIO.md
├── *.xlsx (3)  import_all_catalogos_2.py
├── public/
│   ├── .htaccess
│   ├── index.php
│   └── assets/
│       ├── css/style.css
│       ├── logo.png
│       └── uploads/ (.gitkeep, fotos *.jpg, qrs/*.png)
├── app/
│   ├── Config/       Config.php  Routes.php
│   ├── Core/         Controller Database Env Middleware Model Request Response Router Session View
│   ├── Middlewares/  AuthMiddleware CsrfMiddleware RoleMiddleware
│   ├── Controllers/  AssetAccount Asset Auth CostCenter Dashboard DischargeReason FundingSource Group
│   │                 Inventory Location Office Report Responsible Role Subgroup SunassClass User   (17)
│   ├── Models/       Asset AssetAccount CostCenter DischargeReason FundingSource Group InventoryCampaign
│   │                 InventoryVerification Location Office Permission Responsible Role Subgroup SunassClass User (16)
│   ├── Services/     AssetPdfService.php  QrService.php
│   ├── Views/
│   │   ├── layouts/      main.php  auth.php
│   │   ├── components/   sidebar.php
│   │   ├── errors/       403.php  404.php
│   │   ├── auth/login.php   dashboard/index.php   reports/index.php
│   │   ├── assets/       index.php (2 606 líneas)  label.php  print.php (no se usa)
│   │   ├── inventories/  index.php (1 610 líneas)
│   │   ├── users/ roles/ groups/ responsibles/ offices/ funding_sources/ locations/
│   │   └── cost_centers/ asset_accounts/ sunass_classes/ discharge_reasons/   (index.php cada una)
│   └── ThirdParty/fpdf/  (FPDF 1.86: fpdf.php, font/, makefont/, doc/, tutorial/)
├── database/
│   ├── schema.sql
│   ├── migrations/  001_verificaciones_estado_chatarra(+_rollback).sql  002_assets_type_varchar255(+_rollback).sql  README.md
│   └── tools/       escanear_mojibake.php  corregir_mojibake.php  listar_denominaciones_50.php  salida/
├── tests/           smoke.php  smoke_runner.php  auth_test.php  unique_edit_test.php  fixtures/
├── docs/            (reportes, runbook, hallazgos, checklist, consultas)
└── scratch/         (vacía)
```

---

## 5. Núcleo (`app/Core`) y middlewares

| Clase | Archivo | Responsabilidad | Detalles comprobados |
|---|---|---|---|
| `Env` | `Core/Env.php` | Carga el `.env` | Lee línea a línea, ignora `#`, separa por el primer `=`, quita comillas y hace `putenv` + `$_ENV` + `$_SERVER` (`Env.php:13-55`). La carga `Config.php:7-8` antes del autoloader |
| `Router` | `Core/Router.php` | Registro y despacho de rutas | `get()` (L13), `post()` que **añade CsrfMiddleware automáticamente** (L22-31), `{param}` → `([^/]+)` (L40; el comentario dice `\d+` pero no es así). `dispatch()`: la primera coincidencia gana; añade RoleMiddleware si la ruta declara permisos (L84-88). 404: JSON si es POST o `/api/`, si no la vista `errors/404` (L100-107). `executeHandler`: si no existe la clase o el método, **`die()` con el nombre** (L148-151) |
| `Request` | `Core/Request.php` | Acceso a la entrada | `getMethod()`; `getUri()` quita `dirname(dirname(SCRIPT_NAME))` (= `/invent`) y la query (L18-43). `query()`, `input()` (POST tiene prioridad sobre GET), `all()` y `getJson()`. **Todos pasan por `sanitize()` = `htmlspecialchars(trim($v), ENT_QUOTES, 'UTF-8')` de forma recursiva** (L86-100) |
| `Response` | `Core/Response.php` | Salida | `setStatusCode`; `redirect()` antepone `BASE_URL` a las rutas relativas y hace `exit` (L18-27); `json()` con `JSON_UNESCAPED_UNICODE\|SLASHES` y `exit` (L32-38); `error()` = `{success:false,message}`; `success()` = `{success:true,message?,data?}` (L43-64) |
| `Session` | `Core/Session.php` | Sesión PHP | `init()`: `cookie_httponly`, `use_only_cookies`, `use_strict_mode`; cookie `lifetime 0, path /, secure` sólo bajo HTTPS, `httponly`, `SameSite=Lax` (L10-39). `regenerate()` → `session_regenerate_id(true)`. `set/get/has/remove/destroy`. Mensajes flash en `$_SESSION['flash']`. `csrfToken()` → `bin2hex(random_bytes(32))` guardado en la sesión (L128-135) |
| `Controller` | `Core/Controller.php` | Base de controladores | `render()` inyecta en **toda vista** `csrf_token`, `currentUser`, `currentUserFullName`, `currentUserRole` y `userPermissions` (L21-34). `checkPermission()`: el **rol 1 siempre tiene permiso** (L49); el resto, `in_array` en `user_permissions`. `authorize()`: JSON 403 en POST o `/api/`, si no redirige a `/forbidden` (L59-68) |
| `View` | `Core/View.php` | Plantillas | `extract($data)`, `include` de la vista en un búfer, y después `include` del layout con `$content` (L10-39). Si no existe, `die()` con el nombre |
| `Database` | `Core/Database.php` | Conexión | Singleton PDO `mysql:host;dbname;charset=utf8mb4`, `ERRMODE_EXCEPTION`, `FETCH_ASSOC`, `EMULATE_PREPARES=false` (L15-44). En desarrollo, si falla, `die()` con el mensaje de PDO (L35-36) |
| `Model` | `Core/Model.php` | Acceso genérico a datos y bitácora | Ver §9.1 |
| `Middleware` | `Core/Middleware.php` | Clase abstracta | `handle(Request, Response, array $permissions, callable $next)` |
| `AuthMiddleware` | `Middlewares/AuthMiddleware.php` | Exige sesión e inactividad < 45 min | Sin `user_id` o con `app_uid ≠ 'invent_patrimonio'`: destruye la sesión, flash y redirige a `/login` (L15-21). Si `time() - last_activity > SESSION_TIMEOUT (2700 s)`: lo mismo con el mensaje de expiración (L24-34). Actualiza `last_activity` (L37). **No vuelve a consultar la BD**: estado, rol y permisos quedan como estaban al iniciar sesión |
| `CsrfMiddleware` | `Middlewares/CsrfMiddleware.php` | Token anti-CSRF | En POST/PUT/DELETE compara `$_POST['csrf_token']` o la cabecera `X-CSRF-TOKEN` con el de la sesión usando `hash_equals` (L15-21). Si falla: JSON 403 (L22-23) |
| `RoleMiddleware` | `Middlewares/RoleMiddleware.php` | Permisos de la ruta | Rol 1 → pasa (L15). Si no, exige **todos** los permisos declarados (AND) (L23-34): JSON 403 que **incluye el código del permiso** que falta, o redirige a `/forbidden` |

**Orden efectivo de los middlewares** (por cómo se arma la lista en `Router.php:25-26` y `84-88`): `AuthMiddleware` → `CsrfMiddleware` (sólo POST) → `RoleMiddleware`. En `POST /login` sólo actúa `CsrfMiddleware`.

---

## 6. Rutas del sistema

Fuente: `app/Config/Routes.php`.
- Hay **96 rutas: 48 GET y 48 POST**.
- "Auth = Sí" significa que la ruta lleva `$auth = [AuthMiddleware]` (`Routes.php:11`).
- Toda ruta POST lleva **CSRF** automáticamente (`Router.php:25-26`).
- El rol 1 supera cualquier comprobación de permiso.

### 6.1 Autenticación, dashboard y reportes

| Método | Ruta | Controlador@método | Auth | Permiso | Descripción |
|---|---|---|---|---|---|
| GET | `/login` | `AuthController@login` | No | — | Formulario de inicio de sesión |
| POST | `/login` | `AuthController@loginPost` | No (sólo CSRF) | — | Valida las credenciales y crea la sesión |
| GET | `/logout` | `AuthController@logout` | Sí | — | Cierra la sesión (por **GET**; `?reason=timeout` cambia el mensaje) |
| GET | `/forbidden` | `AuthController@forbidden` | No | — | Página 403 (responde con HTTP 200) |
| GET | `/` | `DashboardController@index` | Sí | `DASHBOARD_VIEW` | Panel con indicadores y gráficos |
| GET | `/reports` | `ReportController@index` | Sí | `REPORT_VIEW` | Pantalla de reportes con filtros |
| POST | `/api/reports/buscar` | `ReportController@ajaxSearch` | Sí | `REPORT_VIEW` | Búsqueda filtrada; JSON con los bienes y las estadísticas |

### 6.2 Bienes

| Método | Ruta | Controlador@método | Permiso | Descripción |
|---|---|---|---|---|
| GET | `/bienes` | `AssetController@index` | `ASSET_VIEW` | Pantalla del listado, con los modales de alta, edición y detalle |
| POST | `/bienes/eliminar/{id}` | `AssetController@delete` | `ASSET_DELETE` | Eliminación lógica más movimiento "Baja" |
| GET | `/bienes/ficha/{id}` | `AssetController@print` | `ASSET_PRINT` | Ficha técnica en PDF (en línea). Puede generar el QR (escribe) |
| GET | `/bienes/etiqueta/{id}` | `AssetController@label` | `ASSET_PRINT` | Etiqueta térmica de 80×50 mm en HTML; `?print=true&year=` |
| GET | `/bienes/exportar` | `AssetController@export` | `ASSET_EXPORT` | CSV de todos los bienes visibles |
| GET | `/api/bienes/detalle/{id}` | `AssetController@ajaxDetail` | `ASSET_VIEW` | JSON con el detalle completo. Puede generar el QR |
| POST | `/api/bienes/guardar` | `AssetController@ajaxSave` | `ASSET_CREATE` | Alta (multipart, con fotos) |
| POST | `/api/bienes/actualizar/{id}` | `AssetController@ajaxUpdate` | `ASSET_EDIT` | Edición (multipart) |
| POST y GET | `/api/bienes/datatable` | `AssetController@ajaxDatatable` | `ASSET_VIEW` | Datos del listado con DataTables del lado del servidor |
| GET | `/api/bienes/buscar-por-codigo` | `AssetController@ajaxGetIdByCode` | `ASSET_VIEW` | Resuelve el id a partir del código escaneado |
| GET | `/api/subgroups/by-group/{group_id}` | `SubgroupController@byGroup` | `ASSET_VIEW` | Subgrupos de un grupo (combo dependiente) |

### 6.3 Toma de inventario

| Método | Ruta | Controlador@método | Permiso | Descripción |
|---|---|---|---|---|
| GET | `/inventario` | `InventoryController@index` | `INVENTORY_VIEW` | Pantalla de escáner, ficha de constatación y padrón |
| POST | `/api/inventario/campana/crear` | `InventoryController@ajaxCreateCampaign` | `INVENTORY_CREATE` | Abre una campaña anual |
| POST | `/api/inventario/campana/seleccionar/{id}` | `InventoryController@ajaxSetCampaign` | `INVENTORY_VIEW` | Cambia la campaña activa (en la sesión) |
| GET | `/api/inventario/buscar-bien` | `InventoryController@ajaxScanSearch` | `INVENTORY_VIEW` | Resuelve un QR, código, serie o texto a un bien. Puede generar el QR |
| GET | `/api/inventario/buscar-catalogo` | `InventoryController@ajaxSearchCatalog` | `INVENTORY_VIEW` | Búsqueda manual (máximo 60 resultados) |
| POST | `/api/inventario/verificar` | `InventoryController@ajaxVerify` | `INVENTORY_EDIT` | Registra la constatación (multipart, con foto o captura base64) |
| POST | `/api/inventario/revertir` | `InventoryController@ajaxRevert` | `INVENTORY_EDIT` | Borra la verificación del bien en la campaña |
| POST y GET | `/api/inventario/datatable` | `InventoryController@ajaxDatatable` | `INVENTORY_VIEW` | Padrón de la campaña con DataTables del lado del servidor |

### 6.4 Catálogos

El permiso aparece entre corchetes. Todos los catálogos usan **permisos `ROLE_*`**, los mismos que la matriz de roles (§12.3).

| Catálogo | GET pantalla | GET `/api/x/detalle/{id}` | POST `guardar` / `actualizar/{id}` | POST `eliminar/{id}` | Otros |
|---|---|---|---|---|---|
| Grupos | `/groups` [ROLE_VIEW] | [ROLE_VIEW] | [ROLE_EDIT] | [ROLE_EDIT] | — |
| Subgrupos | (dentro de `/groups`) | `/api/subgroups/detalle/{id}` [ROLE_VIEW] | [ROLE_EDIT] | [ROLE_EDIT] | `by-group` [ASSET_VIEW] |
| Responsables | `/responsibles` [ROLE_VIEW] | [ROLE_VIEW] | [ROLE_EDIT] | [ROLE_EDIT] | GET `/api/responsibles/lookup` [ASSET_VIEW] |
| Oficinas | `/offices` [ROLE_VIEW] | [ROLE_VIEW] | [ROLE_EDIT] | [ROLE_EDIT] | — |
| Fuentes de financiamiento | `/funding-sources` [ROLE_VIEW] | [ROLE_VIEW] | [ROLE_EDIT] | [ROLE_EDIT] | — |
| Locales | `/locations` [ROLE_VIEW] | [ROLE_VIEW] | [ROLE_EDIT] | [ROLE_EDIT] | — |
| Centros de costo | `/cost-centers` [ROLE_VIEW] | [ROLE_VIEW] | [ROLE_EDIT] | **[ROLE_DELETE]** | GET `/api/cost-centers/lookup` [ASSET_VIEW] |
| Plan de cuentas ("Cuentas del activo") | `/asset-accounts` [ROLE_VIEW] | [ROLE_VIEW] | [ROLE_EDIT] | **[ROLE_DELETE]** | GET `lookup` [ASSET_VIEW]; POST y GET `datatable` [ROLE_VIEW]; POST y GET `lookup-datatable` [ASSET_VIEW] |
| Clases SUNASS | `/sunass-classes` [ROLE_VIEW] | [ROLE_VIEW] | [ROLE_EDIT] | **[ROLE_DELETE]** | GET `lookup` [ASSET_VIEW] |
| Causales de baja | `/discharge-reasons` [ROLE_VIEW] | [ROLE_VIEW] | [ROLE_EDIT] | **[ROLE_DELETE]** | GET `lookup` [ASSET_VIEW] |

### 6.5 Usuarios y roles

| Método | Ruta | Controlador@método | Permiso | Descripción |
|---|---|---|---|---|
| GET | `/roles` | `RoleController@index` | `ROLE_VIEW` | Lista de roles |
| GET | `/api/roles/detalle/{id}` | `RoleController@ajaxDetail` | `ROLE_VIEW` | Permisos del rol, agrupados por módulo |
| POST | `/api/roles/actualizar/{id}` | `RoleController@ajaxUpdate` | `ROLE_EDIT` | Reemplaza la matriz de permisos del rol |
| GET | `/users` | `UserController@index` | `USER_VIEW` | Lista de usuarios |
| GET | `/api/users/detalle/{id}` | `UserController@ajaxDetail` | `USER_VIEW` | Datos del usuario (sin la contraseña) |
| POST | `/api/users/guardar` | `UserController@ajaxSave` | `USER_CREATE` | Alta de usuario |
| POST | `/api/users/actualizar/{id}` | `UserController@ajaxUpdate` | `USER_EDIT` | Edición, con la contraseña opcional |
| POST | `/api/users/eliminar/{id}` | `UserController@ajaxDelete` | `USER_DELETE` | Eliminación lógica (no permite borrarse a sí mismo) |

**Archivos estáticos.** `public/.htaccess` sirve directamente cualquier archivo existente: CSS, logo, fotos y QR en `public/assets/uploads`. Esos archivos **no pasan por la aplicación ni exigen sesión**.

---

## 7. Módulos funcionales

### Módulo: Autenticación
- **Objetivo:** identificar al usuario y abrir la sesión.
- **Rutas:** `/login`, `/logout`, `/forbidden`.
- **Controlador:** `AuthController`. **Modelo:** `User`. **Tablas:** `users`, `roles`, `role_permissions`, `permissions`, `audit_logs`.
- **Vistas:** `auth/login.php`, `layouts/auth.php`, `errors/403.php`.
- **Detalle:** §11.

### Módulo: Dashboard
- **Objetivo:** dar una visión general del patrimonio.
- **Funcionalidades:**
  - indicadores: total de bienes, usuarios, responsables y bienes en estado "Bueno";
  - gráfico de dona por estado y barras de altas de los últimos 12 meses;
  - top 5 de grupos y de oficinas.
- **Ruta:** `/` [DASHBOARD_VIEW]. **Controlador:** `DashboardController::index` (sólo SQL directo, sin modelos). **Vista:** `dashboard/index.php` con Chart.js por CDN.
- **Regla:** fuera del rol 1, los conteos de bienes se filtran por `created_by = usuario` (`DashboardController.php:18`, consultas L52, L73, L99, L123). Usuarios y responsables se cuentan de forma global.
- **[OBSERVADO]** Los 713 bienes activos tienen `created_by = NULL` porque se importaron. Por eso **un usuario que no sea del rol 1 ve 0 bienes** en el Dashboard.

### Módulo: Bienes patrimoniales
- **Objetivo:** mantener el padrón de bienes.
- **Funcionalidades:**
  - listado con DataTables del lado del servidor y búsqueda;
  - alta y edición en un modal de 9 pestañas, con unos 60 campos: clasificación, características, asignación, fotos, contabilidad, depreciación, SUNASS, ingreso/baja y notas;
  - detalle de solo lectura;
  - eliminación lógica;
  - ficha PDF, etiqueta con QR y exportación CSV;
  - escaneo QR desde el listado, que abre el modal de edición;
  - búsquedas auxiliares en catálogos para centro de costo, cuenta, clase SUNASS, causal y responsable.
- **Rutas:** §6.2. **Controlador:** `AssetController` (más `SubgroupController@byGroup`). **Modelos:** `Asset`, `Group`, `Responsible`, `Office`, `Location`, `FundingSource`, `DischargeReason`. **Servicios:** `AssetPdfService`, `QrService`.
- **Tablas:** `assets`, `asset_photos`, `movements`, `audit_logs` y los catálogos (lectura).
- **Vistas:** `assets/index.php`, `assets/label.php` (`print.php` está sin uso).
- **Permisos:** ASSET_VIEW, CREATE, EDIT, DELETE, EXPORT y PRINT.
- **Reglas:** §17.
- **Dependencias:** es el módulo central. Lo leen el Inventario, el Dashboard y los Reportes.

### Módulo: Toma de inventario
- **Objetivo:** constatar físicamente cada bien en una campaña anual.
- **Funcionalidades:**
  - campañas por año: crear y seleccionar (**no se pueden cerrar**);
  - escáner por cámara o lector USB, y búsqueda manual;
  - ficha de constatación: encontrado o faltante, estado, oficina, custodio, observaciones y foto;
  - reversión;
  - padrón de la campaña con filtros;
  - indicadores de avance;
  - impresión de la etiqueta.
- **Rutas:** §6.3. **Controlador:** `InventoryController`. **Modelos:** `InventoryCampaign`, `InventoryVerification`, `Asset`, `Office`, `Responsible`, `Location`. **Servicio:** `QrService`.
- **Tablas:** `inventory_campaigns`, `inventory_verifications`, `assets`, `audit_logs`. **Vista:** `inventories/index.php`.
- **Permisos:** INVENTORY_VIEW, CREATE y EDIT (DELETE en código, pero inalcanzable).
- **Detalle:** §18.

### Módulo: Reportes
- **Objetivo:** consultar bienes con filtros combinados y ver estadísticas.
- **Funcionalidades:** filtros por texto, año, rango de fechas, oficina, local, responsable, grupo, fuente y estado; tabla DataTables del lado del cliente; indicadores por estado y por año, y el bien más antiguo y el más reciente.
- **Rutas:** `/reports` y `/api/reports/buscar` [REPORT_VIEW]. **Controlador:** `ReportController` (SQL directo). **Vista:** `reports/index.php`.
- **Reglas:**
  - filtro por `created_by` fuera del rol 1;
  - la búsqueda **no tiene LIMIT**;
  - se usan **INNER JOIN** con 6 catálogos (un bien con alguna referencia rota no aparece);
  - **no hay exportación**: los permisos `REPORT_PDF` y `REPORT_EXCEL` existen pero no se usan.

### Módulo: Catálogos (10)
- **Objetivo:** mantener los datos maestros.
- **Patrón común:**
  - pantalla con tabla renderizada en el servidor y DataTables del lado del cliente;
  - modal de alta y edición por AJAX;
  - eliminación lógica, rechazada si el registro tiene dependencias;
  - unicidad del código que también considera los dados de baja.
- **Rutas:** §6.4. **Controladores y modelos:** uno por catálogo (ver §8.5).
- **Particularidades:**
  - Grupos y Subgrupos comparten pantalla.
  - "Cuentas del activo" administra en realidad la tabla **`accounting_accounts`** (plan contable, 13 991 filas; `AssetAccount.php:9`) con DataTables del lado del servidor. **La tabla `asset_accounts` (703 filas) no la usa ningún archivo de `app/`** [OBSERVADO con grep].
  - Causales de baja convierte a mayúsculas con `strtoupper` (sólo ASCII).
- **Permisos:** `ROLE_VIEW`/`ROLE_EDIT`/`ROLE_DELETE` y, en las búsquedas auxiliares, `ASSET_VIEW`.

### Módulo: Usuarios y roles
- **Objetivo:** cuentas de acceso y matriz de permisos.
- **Funcionalidades:**
  - CRUD de usuarios con estado activo, inactivo o bloqueado;
  - edición de los permisos de cada rol, con casillas agrupadas por módulo;
  - **no se pueden crear ni eliminar roles** desde la interfaz.
- **Controladores:** `UserController`, `RoleController`. **Modelos:** `User`, `Role`, `Permission`.
- **Tablas:** `users`, `roles`, `permissions`, `role_permissions`.

---

## 8. Controladores (detalle por método)

Todos heredan de `Core\Controller`. Las entradas se leen con `Request::input()` (escapadas en HTML, §13.4). Ninguno usa `try/catch` salvo donde se indica.

### 8.1 `AuthController` (`app/Controllers/AuthController.php`)

| Método | Qué hace realmente |
|---|---|
| `login()` (L22-37) | Si ya hay sesión válida (`user_id` + `app_uid`), redirige a `/`. Si no, toma los flash `error`/`success` y renderiza `auth/login` con el layout `auth` |
| `loginPost()` (L42-125) | Lee `username` y `password` (L44-45). Si alguno está vacío, muestra un flash. Busca con `User::findByUsername`. Comprueba el estado: si es inactivo, muestra el mensaje genérico; si es bloqueado, aplica la ventana `blocked_until`. Llama a `password_verify`. **Si es correcto:** reinicia intentos, carga permisos, regenera el ID, crea un token CSRF nuevo, guarda 8 claves de sesión, actualiza `last_login` y redirige a `/`. **Si es incorrecto:** incrementa intentos (al 5.º bloquea 10 min) y muestra *"Le quedan N intentos"*. Detalle en §11 |
| `logout()` (L131-142) | `Session::destroy()` + `init()`. Mensaje flash según `reason=timeout`. Redirige a `/login` |
| `forbidden()` (L147-152) | Renderiza `errors/403` (con HTTP 200) |

### 8.2 `DashboardController` (`app/Controllers/DashboardController.php`)
- **`index()`** (L15-152): no llama a `authorize()` (depende sólo de la ruta).
- `$isAdmin = Session::get('user_role_id') === 1` usa comparación estricta, sin conversión a entero.
- Ejecuta 8 consultas SQL directas:
  - total de bienes, de usuarios, de responsables y de bienes en estado "Bueno";
  - bienes por estado (`GROUP BY asset_status`);
  - top 5 de grupos y de oficinas (INNER JOIN);
  - altas por mes del último año: `MONTHNAME(entry_date)` con `GROUP BY MONTH(entry_date)`, que **mezcla el mismo mes de años distintos**. El idioma del nombre del mes depende de `lc_time_names`: NO DETERMINADO.
- Renderiza `dashboard/index`.

### 8.3 `ReportController` (`app/Controllers/ReportController.php`)
- **`index()`** (L34-66): `authorize('REPORT_VIEW')`, carga todos los catálogos y los años distintos de `entry_date` (filtrados por `created_by` si el usuario no es admin), y renderiza.
- **`ajaxSearch()`** (L71-218):
  - Lee 10 filtros. Los ids se convierten a entero; las fechas y el estado no se validan, pero van como parámetros.
  - SQL `SELECT a.*, …` con INNER JOIN a subgroups, groups, responsibles, offices, locations y funding_sources; condición `deleted_at IS NULL` (más `created_by` si no es admin); `ORDER BY entry_date DESC` **sin LIMIT**.
  - Calcula en PHP los conteos por estado y por año y el bien más antiguo y el más reciente.
  - Responde `{assets, stats}`.

### 8.4 `AssetController` (`app/Controllers/AssetController.php`, 809 líneas)

| Método | Ruta | Qué hace realmente |
|---|---|---|
| `index()` L38-92 | GET `/bienes` | Carga los catálogos con `all()` y 3 indicadores: total, "Bueno" y "Regular/Malo/Chatarra". Si el usuario no es admin, filtra por `created_by`. Renderiza `assets/index` con `assets=[]` (la tabla se llena por AJAX). `$responsibles` se carga pero la vista no lo usa |
| `ajaxDatatable()` L97-179 | POST/GET `/api/bienes/datatable` | `length` entre 1 y 100 (L103-105). El orden se traduce con un `columnMap` y luego con una lista blanca en el modelo. Llama a `Asset::getDatatable`. **Construye el HTML de las celdas en el servidor** (badges y botones) con `htmlspecialchars`. Los botones Editar/Eliminar se muestran según `in_array(…, user_permissions)`, sin el pase libre del rol 1 (L127-129) |
| `delete()` L184-219 | POST `/bienes/eliminar/{id}` | Comprueba existencia (404) y propiedad (`created_by`, 403). Llama a `Model::delete` (soft delete + bitácora) y luego inserta en `movements` un registro `Baja` con origen custodio/oficina/local y observación "Baja del sistema por eliminación lógica". **Sin transacción.** No rellena `discharge_*` ni borra archivos |
| `print()` L224-250 | GET `/bienes/ficha/{id}` | `findWithRelations`, propiedad (si falla, flash y redirect), **`QrService::ensureQr`** (puede descargar y escribir), fotos adicionales y `AssetPdfService::generateFicha` → PDF en línea |
| `label()` L255-280 | GET `/bienes/etiqueta/{id}` | Existencia y propiedad, `ensureQr`, `render('assets/label', …, '')` sin layout |
| `export()` L285-373 | GET `/bienes/exportar` | `allWithRelations($userId)` (`fetchAll`). Cabeceras `text/csv; charset=utf-8` y `attachment; filename="inventario_bienes_YmdHis.csv"`. BOM UTF-8, separador `;`, 48 columnas. `csvSafe()` antepone `'` a los valores que empiezan por `= + - @ \t \r`, para neutralizar fórmulas |
| `ajaxDetail()` L390-421 | GET `/api/bienes/detalle/{id}` | `ob_start`, `authorize`, existencia y propiedad, fotos adicionales, `ensureQr` y `success($asset)`. Devuelve **toda la fila más el DNI, email y teléfono del custodio** |
| `ajaxGetIdByCode()` L426-453 | GET `/api/bienes/buscar-por-codigo` | `SELECT id, created_by FROM assets WHERE custom_code=:code AND deleted_at IS NULL`. Responde 400 si no existe y **403 si es de otro usuario**, lo que permite distinguir ambos casos |
| `ajaxSave()` L458-572 | POST `/api/bienes/guardar` | Detallado en §17.1. Valida los obligatorios y la unicidad del código (también contra los dados de baja). Sube la foto principal (`uploadPhoto`, sólo por extensión). `create` con `created_by` y `status=1`. Después **genera el QR** con `generateAndSaveQr` (duplicado de `QrService`, sin timeout) y hace `update(qr_code)`. Sube las fotos extra (`asset_photos`) e inserta el movimiento `Alta`. **Sin transacción** |
| `ajaxUpdate()` L577-707 | POST `/api/bienes/actualizar/{id}` | Existencia y propiedad, obligatorios, unicidad excluyendo el propio id y foto nueva opcional. **Inserta los movimientos `Cambio Responsable` / `Cambio Ubicacion` ANTES del UPDATE.** Luego hace `update` sin comprobar el resultado y agrega fotos extra. **Sin transacción** |
| `generateAndSaveQr()` L712-734 | (privado) | `file_get_contents("https://api.qrserver.com/…size=200x200&data=BASE_URL/bienes/ficha/{id}")` **sin timeout**. Guarda `uploads/qrs/qr_{id}_{time}.png` |
| `uploadPhoto()` L739-761, `uploadMultiplePhotos()` L766-792 | (privados) | Lista blanca **sólo por extensión** (`jpg, jpeg, png, webp`). Nombres `asset_{uniqid}_{time}.{ext}` y `asset_extra_{uniqid}_{i}_{time}.{ext}`. Usan `move_uploaded_file` |
| `csvSafe()` L379-385 | (privado) | Neutraliza fórmulas en el CSV |
| `cleanString()` L797-808 | (privado) | **Código muerto** (no se llama) |

### 8.5 Controladores de catálogo

**Patrón común** (representativo: `OfficeController`):

| Paso | Qué hace |
|---|---|
| `index()` | `authorize('ROLE_VIEW')`, `$model->all()`, `render` |
| `ajaxDetail($id)` | `find` (404) → `success(fila completa)` |
| `ajaxSave()` | `authorize('ROLE_EDIT')`; obligatorios con `empty()` (rechaza el valor `"0"`); `uniqueConflict(['code'=>…])` (mensajes distintos si el código está activo o dado de baja); `create` |
| `ajaxUpdate($id)` | Lo mismo, con `uniqueConflict(…, $id)` y `update`. El mensaje "No se detectaron cambios" no aparece nunca, porque `update()` devuelve `true` |
| `ajaxDelete($id)` | `find`; `COUNT(*)` de dependencias activas con SQL directo (si hay, 400); `delete` = soft delete |

**Diferencias por controlador:**

| Controlador | Modelo → tabla | Campos | Unicidad | Al eliminar se rechaza si… | Otros |
|---|---|---|---|---|---|
| `GroupController` | `Group` → `groups` | `code`, `description`, `status` | `code` | hay subgrupos activos (L164-170) | `index` también carga los subgrupos con JOIN. No gestiona `useful_life`, `depreciation_rate` ni las cuentas 39/68 de la tabla |
| `SubgroupController` | `Subgroup` → `subgroups` | `group_id`, `code`, `description`, `status` | `code` + `group_id` | hay bienes activos con ese `subgroup_id` | `byGroup()` sin `authorize` (sólo la ruta) devuelve un array plano. Comprueba que el grupo padre exista |
| `ResponsibleController` | `Responsible` → `responsibles` | `dni`, `names`, `surnames`, `position`, `office_id`, `email`, `phone`, `status` | `dni` | hay bienes activos | No valida el formato de DNI ni de email, ni que exista `office_id`. `ajaxLookup` [ASSET_VIEW] devuelve hasta 200 registros |
| `OfficeController` | `Office` → `offices` | `code`, `name`, `status` | `code` | hay bienes **o** responsables activos | — |
| `FundingSourceController` | `FundingSource` → `funding_sources` | + `source_type` (vacío se guarda como `''`) | `code` | hay bienes activos | — |
| `LocationController` | `Location` → `locations` | + `address` | `code` | hay bienes activos | — |
| `CostCenterController` | `CostCenter` → `cost_centers` | 14 campos (`cost_type`, `level_*`, cuentas debe/haber, `sunass_class`, `branch`) | `code` | aparece en `assets.cost_center_code` o `depreciation_cost_center` (relación **por código**) | Eliminar exige `ROLE_DELETE`. No valida las cuentas ni la clase SUNASS. `is_in_use` siempre vale 0 |
| `AssetAccountController` | `AssetAccount` → **`accounting_accounts`** | `code`, `name`, `element`, `element_desc`, `level`, `parent_code`, `balance_type`, `account_type`, `requires_cost_center`, `status` | `code` | aparece en `assets.asset_account`, `depreciation_account_39` o `_68` | `ajaxDatatable` del lado del servidor con lista blanca de orden. `ajaxLookupDatatable` con orden fijo. **[PROBLEMA]** el formulario no envía `level` ni `element_desc`, y `ajaxUpdate` los sobrescribe con `1`/`NULL` |
| `SunassClassController` | `SunassClass` → `sunass_classes` | `code`, `name`, `status` | `code` | aparece en `assets.sunass_class` (no revisa `cost_centers`) | — |
| `DischargeReasonController` | `DischargeReason` → `discharge_reasons` | `code`, `name`, `correlative`, `status` | `code` (en mayúsculas) | aparece en `assets.discharge_reason` | `strtoupper()` sólo convierte ASCII (`técnica` → `TéCNICA`) |

### 8.6 `InventoryController` (`app/Controllers/InventoryController.php`)

| Método | Qué hace realmente |
|---|---|
| `index()` L35-93 | Determina la campaña activa en este orden: la de la sesión (sin comprobar que esté OPEN) → `getActiveCampaign()` (la OPEN de año mayor) → la primera de la lista. Carga estadísticas, oficinas, responsables y locales (estos no se usan en la vista). Renderiza |
| `ajaxSetCampaign($id)` L99-114 | Comprueba que exista y la guarda en la sesión. No valida el estado |
| `ajaxCreateCampaign()` L120-167 | Año entre 2000 y 2100. Título por defecto. Rechaza años duplicados (`findByYear` + UNIQUE). `create(status='OPEN', created_by)` y la fija como activa. `logAudit('CREATE_CAMPAIGN')`, que **duplica** el `CREATE` automático. En `catch` **devuelve `$e->getMessage()`** (L164) |
| `ajaxScanSearch()` L173-263 | Resuelve el bien en este orden: `asset_id` → regex `(?:detalle\|bienes\|ficha)/(\d+)` sobre el texto (URL del QR) → código o serie exactos → LIKE en 6 columnas (si hay varias coincidencias, avisa para abrir el catálogo). Después llama a **`ensureQr`** (GET con escritura). Devuelve el bien, la verificación actual y el historial. **No filtra por `created_by`** |
| `ajaxSearchCatalog()` L268-354 | Búsqueda manual con filtros (texto, oficina, custodio, verificados/pendientes). `LIMIT 60` fijo |
| `ajaxVerify()` L359-483 | Ver §18.5. Valida el bien, el estado (`Bueno/Regular/Malo/Chatarra`) y `found` (0/1). **No valida que la campaña exista ni que esté abierta.** Foto por archivo o base64, validada sólo por extensión o prefijo. Hace upsert de la verificación, `UPDATE assets` (estado siempre; oficina, custodio y foto si llegan), `ensureQr` y `logAudit('VERIFY_ASSET')`. **No inserta movimientos y no usa transacción** |
| `ajaxRevert()` L488-514 | Comprueba `INVENTORY_EDIT` **o** `INVENTORY_DELETE` (la segunda opción nunca se alcanza, porque la ruta ya exige EDIT). Hace **DELETE físico** de la verificación y no restaura el bien. `logAudit('REVERT_VERIFY')` |
| `ajaxDatatable()` L519-628 | `start` y `length` sin acotar (`LIMIT {$limit} OFFSET {$offset}` interpolados como enteros; con `-1` da error SQL). Orden fijo por `custom_code`. Arma el HTML en el servidor. En `catch` **devuelve el mensaje de la excepción** (L625) |
| `logAudit()` L633-663 | `INSERT` en `audit_logs` con `module='Inventario'` y `details={"mensaje":…}` |

### 8.7 `UserController` y `RoleController`

| Método | Qué hace realmente |
|---|---|
| `UserController::index` | SQL directo de usuarios no borrados con su rol. `Role::all()` para el combo |
| `UserController::ajaxDetail` | Fila completa **sin** `password` |
| `UserController::ajaxSave` | Obligatorios; `uniqueConflict` de username y email (también contra los dados de baja); `password_hash(BCRYPT)`. **No hay política de contraseña, no se valida el email en el servidor y no hay restricción para asignar el rol 1** |
| `UserController::ajaxUpdate` | Igual; la contraseña es opcional. **Un usuario puede cambiar su propio rol y estado** |
| `UserController::ajaxDelete` | Soft delete; impide eliminarse a sí mismo |
| `RoleController::index` / `ajaxDetail` | Lista de roles. Permisos agrupados por módulo más los ids asignados |
| `RoleController::ajaxUpdate` | `Role::updatePermissions` (transacción DELETE + INSERT). **No impide editar el propio rol ni el rol 1** |

---

## 9. Modelos y acceso a datos

### 9.1 `Core\Model`: comportamiento heredado por los 16 modelos

| Método | SQL | Notas |
|---|---|---|
| `all()` | `SELECT * FROM {table} [WHERE deleted_at IS NULL]` | No filtra por `status` |
| `find($id)` | `SELECT * … WHERE id=:id [AND deleted_at IS NULL]` | Preparada |
| `uniqueConflict($criteria, $excludeId)` | `SELECT deleted_at IS NULL AS is_active … WHERE col=:u0 … [AND id != :u_exclude] ORDER BY is_active DESC LIMIT 1` | Devuelve `null`, `'active'` o `'deleted'`. Valida el nombre de columna con regex `^[a-z_][a-z0-9_]*$` (`Model.php:61`). Implementa la regla **"un código dado de baja no se reutiliza"** |
| `create($data)` | `INSERT INTO {table} (cols) VALUES (:cols)` | Los nombres de columna salen de las claves del array, que **define el código**, nunca el usuario. Registra `CREATE` en la bitácora con los datos insertados |
| `update($id,$data)` | `find` → `UPDATE … SET col=:col … WHERE id=:_id_val` → `find` | Registra `UPDATE` con la fila anterior y la nueva completas. Devuelve el resultado de `execute()`, que es `true` aunque no cambie ninguna fila |
| `delete($id)` | Soft delete: `UPDATE … SET deleted_at=NOW()`; hard delete: `DELETE` | Registra `DELETE` o `HARD_DELETE` |
| `logActivity()` (protegido) | `INSERT INTO audit_logs …` | Ver §19. Si falla, sólo `error_log` (sin datos sensibles) |

`useSoftDelete = true` por defecto. **[OBSERVADO]** `InventoryCampaign`, `InventoryVerification` y `Permission` lo desactivan (`useSoftDelete = false`), porque sus tablas no tienen `deleted_at`.

### 9.2 Métodos propios de cada modelo

| Modelo (tabla) | Métodos propios | Consultas y notas |
|---|---|---|
| `Asset` (`assets`) | `allWithRelations(?userId)`, `getDatatable(…)`, `findWithRelations(id)`, `getAdditionalPhotos(id)`, `savePhotos(id, paths)` | `allWithRelations`: INNER JOIN a 6 catálogos, `created_by` opcional, `ORDER BY created_at DESC`. `getDatatable`: lista blanca de columnas de orden (por defecto `a.id`), `ASC`/`DESC` normalizado, LIKE en 8 columnas, `LIMIT`/`OFFSET` con `bindValue` INT. `findWithRelations`: LEFT JOIN a 7 tablas, incluido `discharge_reasons ON (código = … OR nombre = …)` |
| `AssetAccount` (`accounting_accounts`) | `findByCode`, `getActiveAccounts`, `countActive`, `search`, `getDatatable` | `getDatatable` con segunda lista blanca de orden (`AssetAccount.php:83-93`) |
| `CostCenter`, `SunassClass`, `DischargeReason` | `findByCode`, `search(term, limit)` | `search`: sin término → `ORDER BY code LIMIT`; con término → LIKE parametrizado. **No filtran por `status`** |
| `Responsible` | `allWithOffice()`, `search()` | LEFT JOIN `offices` |
| `Subgroup` | `getByGroupId()` | `WHERE group_id=… AND deleted_at IS NULL`, sin ORDER BY |
| `Group`, `Office`, `Location`, `FundingSource` | ninguno | Sólo heredados |
| `InventoryCampaign` | `getActiveCampaign`, `findByYear`, `getAllOrdered`, `getCampaignStats` | Ver §18 |
| `InventoryVerification` | `getByCampaignAndAsset`, `verify`, `revert`, `getHistoryByAsset`, `getAssetsByCampaign`, `countAssetsByCampaign` | `verify` = SELECT y luego UPDATE o INSERT (no atómico). `revert` = DELETE. `getAssetsByCampaign` **interpola `LIMIT {$limit} OFFSET {$offset}`** (son enteros convertidos, no hay inyección, pero sí error con valores negativos) |
| `User` | `findByUsername`, `getPermissions`, `incrementAttempts`, `resetAttempts` | `incrementAttempts` calcula el contador en PHP (no atómico); al 5.º intento pone `status=2` y `blocked_until=+10 min` |
| `Role` | `getPermissionIds`, `updatePermissions` | `updatePermissions` usa **transacción**. En desarrollo, si falla, hace `die($e->getMessage())` |
| `Permission` | `getGroupedByModule` | `SELECT * FROM permissions ORDER BY module, code` |

### 9.3 SQL construido dinámicamente: cómo se protege

| Lugar | Parte dinámica | Protección |
|---|---|---|
| `Model::create/update` | Nombres de columna | Claves del array definidas en el código |
| `Model::uniqueConflict` | Nombres de columna | Regex sobre el nombre (L61) |
| `Asset::getDatatable`, `AssetAccount::getDatatable` | `ORDER BY {col} {dir}` | Lista blanca de columnas y normalización ASC/DESC |
| `InventoryVerification::getAssetsByCampaign` | `LIMIT/OFFSET` | Conversión a `int` en el controlador (sin acotar) |
| Todas las búsquedas | Valores | Parámetros preparados (`:param`); `EMULATE_PREPARES=false` |
| LIKE | `%valor%` | Parametrizado, pero **los comodines `%` y `_` del usuario no se escapan** (sólo afecta a la precisión de la búsqueda) |

**[OBSERVADO]** No se encontró ninguna consulta que concatene entrada del usuario sin parametrizar.

---

## 10. Base de datos (`db_patrimonio`)

**[OBSERVADO]** con consultas a `information_schema` el 06/10/2026:
- 21 tablas, todas InnoDB con `utf8mb4_unicode_ci`;
- **20 claves foráneas**;
- 0 vistas, 0 triggers, 0 procedimientos;
- servidor MariaDB 10.4.32, `sql_mode` = `NO_ZERO_IN_DATE,NO_ZERO_DATE,NO_ENGINE_SUBSTITUTION` (**sin modo estricto**: los valores inválidos se truncan o se convierten con un aviso, sin error).

### 10.1 Tablas, filas y propósito

| Tabla | Filas (06/10) | Propósito | Clave única | Soft delete | Auditoría temporal |
|---|---|---|---|---|---|
| `assets` | 720 (713 activos) | Bien patrimonial: 61 columnas | `custom_code` | `deleted_at` | `created_at`, `updated_at`, `created_by` |
| `asset_photos` | 0 | Fotos adicionales | — | no (CASCADE desde `assets`) | `created_at` |
| `movements` | 10 | Historial de alta, baja y traslados | — | no | `created_at`, `created_by` |
| `inventory_campaigns` | 1 | Campaña anual (`status` OPEN/CLOSED) | `year` | no | `created_at`, `updated_at`, `created_by` |
| `inventory_verifications` | 0 | Constatación de un bien en una campaña | (`campaign_id`, `asset_id`) | no | `verified_at`, `verified_by` |
| `groups` / `subgroups` | 14 / 49 | Clasificación del bien | `code` / (`group_id`, `code`) | sí | sí |
| `responsibles` | 33 | Custodios (DNI, nombres, cargo, oficina, email, teléfono) | `dni` | sí | sí |
| `offices` / `locations` | 28 / 3 | Áreas y sedes | `code` | sí | sí |
| `funding_sources` | 9 | Fuentes de financiamiento | `code` | sí | sí |
| `cost_centers` | 57 | Centros de costo con cuentas de debe y haber | `code` | sí | sí |
| `accounting_accounts` | 13 991 | Plan contable (lo administra "Cuentas del activo") | `code` | sí | sí |
| `asset_accounts` | 703 | Cuentas del activo con clase contable y cuentas 39/68. **La app no la usa** | `code` | sí | sí |
| `sunass_classes` | 15 | Clasificación regulatoria | `code` | sí | sí |
| `discharge_reasons` | 6 | Causales de baja | `code` | sí | sí |
| `users` | 2 | Cuentas (bcrypt, rol, estado, intentos, bloqueo, último acceso) | `username`, `email` | sí | sí |
| `roles` / `permissions` / `role_permissions` | 3 / 24 / 43 | Autorización | `name` / `code` / PK compuesta | roles: sí | — |
| `audit_logs` | 85 | Bitácora | — | no | `created_at` |

### 10.2 Columnas de `assets` agrupadas

| Grupo | Columnas |
|---|---|
| Identificación | `id`, `custom_code` (varchar 50, UNIQUE), `previous_code`, `correlative`, `subgroup_id` (FK), `type` (**varchar(50) en la BD**: la denominación se trunca, ver migración 002 pendiente), `entry_date` (NN), `acquisition_date`, `delivery_date`, `useful_life` |
| Estado y características | `asset_status` ENUM('Bueno','Regular','Malo','Chatarra') por defecto 'Bueno', `serial_number`, `brand`, `model`, `characteristics` (text) |
| Custodia y ubicación | `responsible_id`, `office_id`, `location_id` (FK, NN) |
| Contable (texto, sin FK) | `cost_center_code`, `cost_center_desc`, `asset_account`, `asset_account_desc`, `accounting_class` |
| Importes DECIMAL(15,2) | `historical_cost`, `improvements`, `book_value`, `residual_value`, `accumulated_depreciation_prior`, `current_depreciation`, `net_value` |
| Depreciación | `depreciation_account_39`, `depreciation_account_68`, `depreciation_percentage` DECIMAL(5,2), `last_depreciation_date`, `depreciation_cost_center` |
| Regulatorio | `sunass_class`, `sunass_class_desc`, `service_type`, `origin_modality`, `regulatory_type`, `snt_type_code` |
| Ingreso | `entry_type`, `entry_document`, `entry_document_number` |
| Baja | `discharge_date`, `discharge_reason`, `discharge_document`, `discharge_observations` |
| Indicadores | `is_insured`, `is_revalued`, `is_in_progress`, `is_excluded_abc` (tinyint) |
| Otros | `funding_source_id` (FK), `observations`, `qr_code` (ruta), `main_photo` (ruta), `created_by`, `status`, `created_at`, `updated_at`, `deleted_at` |

### 10.3 Modelo relacional (FK reales)

```text
assets ──┬── subgroup_id ──────────► subgroups ── group_id ──► groups        (subgroups→groups: CASCADE)
         ├── responsible_id ───────► responsibles ── office_id ──► offices (RESTRICT)
         ├── office_id ────────────► offices                     (RESTRICT)
         ├── location_id ──────────► locations                   (RESTRICT)
         ├── funding_source_id ────► funding_sources             (RESTRICT)
         ├── created_by ···········► users          (SIN FK: sólo en código)
         ├── cost_center_code ·····► cost_centers.code           (SIN FK: texto)
         ├── asset_account / depreciation_account_39/68 ···► accounting_accounts.code (SIN FK)
         ├── sunass_class ·········► sunass_classes.code         (SIN FK)
         └── discharge_reason ·····► discharge_reasons.code|name (SIN FK; el JOIN usa OR)

asset_photos.asset_id ─────► assets (ON DELETE CASCADE)
movements.asset_id ────────► assets (RESTRICT)
movements.created_by ──────► users (RESTRICT)
movements.origin_/target_{responsible,office,location}_id ──► responsibles/offices/locations (ON DELETE SET NULL)

inventory_verifications.campaign_id ···► inventory_campaigns   (SIN FK)
inventory_verifications.asset_id ······► assets                (SIN FK)
inventory_verifications.office_id/responsible_id/verified_by ··► (SIN FK)
inventory_campaigns.created_by ········► users                 (SIN FK)

users.role_id ─────────────► roles (RESTRICT)
role_permissions.role_id ──► roles (CASCADE) ; role_permissions.permission_id ──► permissions (CASCADE)
audit_logs.user_id ────────► users (ON DELETE SET NULL)
```

`───►` es una FK real; `···►` es una relación que sólo existe en el código.

### 10.4 Observaciones estructurales [OBSERVADO]

- **Datos desnormalizados:** `assets` copia como **texto** el código **y** la descripción del centro de costo, de la cuenta, de la clase SUNASS y de la clase contable. Si el catálogo cambia, el bien conserva el texto anterior. No hay FK.
- **Relaciones sólo en código:**
  - las tablas de inventario no tienen ninguna FK (puede haber verificaciones de campañas o bienes inexistentes);
  - `assets.created_by` y `inventory_campaigns.created_by` tampoco.
- **Tipos inconsistentes:** `inventory_campaigns` e `inventory_verifications` usan `int(11)` con signo y `datetime`; el resto, `int(10) unsigned` y `timestamp`.
- **[PROBLEMA] El ENUM de verificación no incluye 'Chatarra':** `inventory_verifications.asset_status` admite sólo `Bueno/Regular/Malo`, pero `ajaxVerify` acepta 'Chatarra'. Con el `sql_mode` no estricto, ese valor **se guarda como cadena vacía sin error**. La migración `001_verificaciones_estado_chatarra.sql` lo corrige, pero **no está aplicada en `db_patrimonio`**.
- **[PROBLEMA] `assets.type` es varchar(50):** las denominaciones más largas se truncan sin aviso. La migración `002` la amplía a 255, **sin aplicar**.
- **Índices duplicados:** `assets.custom_code` (UNIQUE `custom_code` + índice `idx_asset_custom_code`), `permissions.code` y `responsibles.dni`.
- **Indicadores que no se calculan:** `is_in_use` (cost_centers, asset_accounts, sunass_classes), `linked_assets_count` e `in_patrimonio_config` (accounting_accounts) no los actualiza ningún código.
- **Columnas de `groups` sin interfaz:** `useful_life`, `depreciation_rate` y las cuentas 39/68 no se pueden editar desde la app.

---

## 11. Autenticación

### 11.1 Flujo de inicio de sesión (`AuthController::loginPost`, L42-125)

1. **Entrada:** el formulario `auth/login.php` envía por POST `csrf_token` (oculto), `username` y `password` a `/login`. El `CsrfMiddleware` valida el token.
2. **Lectura:** `input('username')` e `input('password')`, que pasan por `htmlspecialchars(trim())`. **La contraseña también se recorta y se escapa** antes de verificarla; funciona porque al crearla se hace lo mismo (`UserController`).
3. **Búsqueda** (`User::findByUsername`, `User.php:15-24`): `SELECT u.*, r.name AS role_name FROM users u JOIN roles r ON u.role_id=r.id WHERE u.username=:username AND u.deleted_at IS NULL`. No comprueba si el rol está activo.
4. **Usuario inexistente:** flash "Credenciales de acceso incorrectas." y redirección (L55-58).
5. **Inactivo (`status=0`):** el mismo mensaje genérico, sin verificar la contraseña ni contar intento (L63-67).
6. **Bloqueado (`status=2`):**
   - Si `blocked_until` es futuro: "Cuenta bloqueada temporalmente. Intente en N minutos." (L70-78).
   - Si ya pasó: `resetAttempts()` y continúa.
   - **[PROBLEMA]** Un bloqueo manual desde Usuarios deja `blocked_until = NULL`. `strtotime(null)` se interpreta como vencido, así que **el usuario queda desbloqueado al intentar entrar**.
7. **Contraseña:** `password_verify($password, $user['password'])` (L87). No hay `password_needs_rehash`.
8. **Si es correcta** (L88-113):
   1. `resetAttempts` (`login_attempts=0`, `status=1`, `blocked_until=NULL`).
   2. `getPermissions(role_id)`.
   3. `Session::regenerate()` (ID nuevo, para evitar la fijación de sesión).
   4. `remove('csrf_token')` (token nuevo).
   5. Guarda en la sesión: `user_id`, `app_uid='invent_patrimonio'`, `user_name`, `user_fullname`, `user_role_id`, `user_role_name`, `user_permissions` (array de códigos) y `last_activity`.
   6. `update(last_login)`. Esto **escribe en `audit_logs` la fila completa del usuario, incluido el hash de la contraseña** (§19).
   7. Redirige a `/`.
9. **Si es incorrecta** (L114-124):
   - `incrementAttempts`: al 5.º intento, `status=2` y `blocked_until = ahora + 10 min`.
   - Mensajes: *"Credenciales incorrectas. Le quedan N intentos."* o *"Su cuenta ha sido bloqueada temporalmente por 10 minutos…"*.
   - **[PROBLEMA]** Estos mensajes **sólo aparecen si el usuario existe**, así que permiten enumerar usuarios. Además, cualquiera puede bloquear una cuenta conocida durante 10 minutos.

### 11.2 Cierre de sesión
- **Ruta:** `GET /logout` (sin CSRF).
- **Pasos:** `Session::destroy()` (`session_unset` + `session_destroy`) → `Session::init()` → flash "Sesión cerrada correctamente." o, con `?reason=timeout`, el aviso de expiración → `/login`.
- No se llama a `regenerate()`. Si el ID nuevo es distinto depende de `use_strict_mode`: NO DETERMINADO sin ejecutar.

### 11.3 Expiración por inactividad
- **Servidor:** `AuthMiddleware` compara `time() - last_activity` con `SESSION_TIMEOUT = 2700 s` (45 min).
- **Cliente:** `layouts/main.php` (≈L164-189) cuenta los segundos sin actividad del usuario (`mousemove`, `keypress`, `mousedown`, `touchstart`, `scroll`). Al llegar al límite navega a `/logout?reason=timeout`.
- Los dos contadores no están sincronizados: el del cliente se reinicia con el ratón y el del servidor sólo con las peticiones.

### 11.4 Cookies y configuración de sesión [CONFIG]

| Parámetro | Valor | Dónde |
|---|---|---|
| Cookie | `PHPSESSID` (nombre por defecto de PHP), `lifetime=0`, `path=/` | `Session.php:25-32` |
| `HttpOnly` | sí | `Session.php:14, 30` |
| `Secure` | sólo si la petición es HTTPS | `Session.php:20-21, 29` |
| `SameSite` | `Lax` | `Session.php:31` |
| `session.use_strict_mode` | 1 (rechaza IDs no emitidos por el servidor) | `Session.php:17` |
| `session.use_only_cookies` | 1 | `Session.php:15` |
| Almacenamiento | El de PHP (archivos, `session.save_path` de php.ini) | NO DETERMINADO desde el código |

---

## 12. Roles y permisos

### 12.1 Modelo de autorización
- **Tablas:** `roles` (3) → `role_permissions` (43 filas) ← `permissions` (24 códigos).
- **No hay permisos directos por usuario:** un usuario tiene **un** rol (`users.role_id`).
- **Los permisos se copian a la sesión en el login** y no se vuelven a leer de la BD. Un cambio de rol, de estado o de matriz **no afecta a las sesiones abiertas** hasta que el usuario vuelve a entrar.

### 12.2 Capas donde se comprueban los permisos

| Capa | Dónde | Regla |
|---|---|---|
| 1. Ruta | `RoleMiddleware` (inyectado si la ruta declara permisos) | Rol 1 pasa siempre. El resto debe tener **todos** los permisos declarados |
| 2. Controlador | `Controller::authorize()` / `checkPermission()` al inicio de casi todas las acciones | Rol 1 pasa siempre (`(int)` = 1) |
| 3. Datos | `created_by = user_id` en Bienes, Dashboard, Reportes y Exportación, si `user_role_id !== 1` | Filtra los registros. **Inventario no aplica este filtro** |
| 4. Interfaz (sólo visual) | `hasPerm()` en `sidebar.php` y `in_array(..., $userPermissions)` en las vistas | **No incluye el pase libre del rol 1.** Funciona porque el rol 1 tiene en la BD los 24 permisos [OBSERVADO] |

**Restricciones especiales:**
- no se puede eliminar el propio usuario (`UserController::ajaxDelete`);
- una vez en sesión, el rol 1 no se puede restringir.

### 12.3 Matriz de permisos (BD real, 06/10/2026)

| Módulo | Código | Uso en el código | Super Admin (1) | Inventariador (2) | Consulta (3) |
|---|---|---|---|---|---|
| Dashboard | `DASHBOARD_VIEW` | ruta `/` y menú | ✔ | ✔ | ✔ |
| Bienes | `ASSET_VIEW` | 13 rutas (incluidas las búsquedas auxiliares de catálogos) | ✔ | ✔ | ✔ |
| Bienes | `ASSET_CREATE` | alta | ✔ | ✔ | — |
| Bienes | `ASSET_EDIT` | edición | ✔ | ✔ | — |
| Bienes | `ASSET_DELETE` | eliminación lógica | ✔ | — | — |
| Bienes | `ASSET_EXPORT` | CSV | ✔ | ✔ | ✔ |
| Bienes | `ASSET_PRINT` | ficha PDF y etiqueta | ✔ | ✔ | ✔ |
| Usuarios | `USER_VIEW/CREATE/EDIT/DELETE` | módulo de usuarios | ✔ | — | — |
| Roles | `ROLE_VIEW` | **pantallas de los 10 catálogos** y de roles | ✔ | — | — |
| Roles | `ROLE_EDIT` | **alta, edición y (en 6 catálogos) eliminación de catálogos**, y **edición de la matriz de roles** | ✔ | — | — |
| Roles | `ROLE_DELETE` | eliminación en 4 catálogos (centros de costo, cuentas, SUNASS, causales) | ✔ | — | — |
| Roles | `ROLE_CREATE` | sólo en vistas, para mostrar el botón "Registrar" | ✔ | — | — |
| QR | `QR_GENERATE`, `QR_PRINT` | **no se usan** | ✔ | ✔ / ✔ | — / ✔ |
| Inventario | `INVENTORY_VIEW` | pantalla, búsquedas y padrón | ✔ | ✔ | ✔ |
| Inventario | `INVENTORY_CREATE` | crear campaña | ✔ | — | — |
| Inventario | `INVENTORY_EDIT` | verificar y revertir | ✔ | ✔ | — |
| Inventario | `INVENTORY_DELETE` | dentro de `ajaxRevert`, inalcanzable | ✔ | ✔ | — |
| Reportes | `REPORT_VIEW` | pantalla y búsqueda | ✔ | ✔ | ✔ |
| Reportes | `REPORT_PDF`, `REPORT_EXCEL` | **no se usan** | ✔ | — | — |

**[PROBLEMA]** El mismo permiso `ROLE_EDIT` sirve para mantener catálogos **y** para editar la matriz de permisos (`/api/roles/actualizar/{id}`). Si se le diera a otro rol para mantener catálogos, ese rol podría darse cualquier permiso a sí mismo. Además, `UserController` deja que quien tenga `USER_EDIT` cambie su propio rol, incluido el rol 1.

**[OBSERVADO] Efecto del filtro `created_by`:** fuera del rol 1, Bienes, Dashboard y Reportes muestran 0 bienes (los 713 activos tienen `created_by = NULL`). En cambio, en Inventario el mismo usuario ve y modifica los 713. La etiqueta (`/bienes/etiqueta/{id}`) exige ser el creador del bien, así que el Inventariador **no puede imprimir la etiqueta** de lo que acaba de verificar: es redirigido.

---

## 13. Sesiones, CSRF y seguridad

Cada fila sigue el esquema mecanismo → dónde → cómo → qué protege.

### 13.1 Sesión
- **Mecanismo:** sesión PHP con cookie endurecida (§11.4), ID nuevo al iniciar sesión y vínculo de aplicación `app_uid`.
- **Dónde:** `Core/Session.php` y `AuthMiddleware`.
- **Qué protege:** el robo de cookie por JavaScript (HttpOnly), el CSRF entre sitios en peticiones POST (SameSite=Lax) y la fijación de sesión (strict mode y regeneración).
- **Límites:** los datos de la sesión no se revalidan; el logout es por GET.

### 13.2 CSRF
- **Mecanismo:** token de 64 caracteres hexadecimales por sesión (`Session::csrfToken`).
- **Dónde llega a las vistas:** en todas, por `Controller::render`.
- **Cómo lo envían las vistas:**
  - campo oculto `csrf_token` en los formularios;
  - `d.csrf_token` en DataTables;
  - `{csrf_token}` en las eliminaciones;
  - en Inventario, también la cabecera `X-CSRF-TOKEN` mediante `$.ajaxSetup`.
- **Validación:** `CsrfMiddleware`, en **todas las rutas POST** (incluido el login), con `hash_equals`.
- **Qué protege:** que otro sitio ejecute acciones de escritura en nombre del usuario.
- **Lo que no cubre:** los GET con efectos (logout, generación de QR en ficha, etiqueta, detalle y búsqueda de inventario).

### 13.3 Inyección SQL
- **Mecanismo:** PDO con sentencias preparadas y `EMULATE_PREPARES=false` (§9.3). Las partes dinámicas (`ORDER BY`, columnas) se limitan con listas blancas.
- **Qué protege:** la inyección SQL. **No se encontraron consultas vulnerables.**

### 13.4 "Sanitización" de entrada y escape de salida (XSS)
- **Entrada:** `Request::sanitize()` aplica `htmlspecialchars(trim())` a **toda** la entrada. Los datos se **guardan en la BD ya codificados** (`&` → `&amp;`).
- **Salida:**
  - las vistas PHP vuelven a aplicar `htmlspecialchars` (doble codificación: se ve `&amp;`);
  - el PDF y el CSV muestran las entidades tal cual;
  - el JavaScript inserta datos de la API sin escapar en varios lugares (por ejemplo, el modal de búsqueda de catálogos en `assets/index.php:2339-2448`, `roles/index.php:117-154`, el SweetAlert con `html:` en `inventories/index.php:1208-1222` y las celdas de `reports/index.php:280-282`).
- **Qué protege y qué no:** hoy evita la mayoría de los XSS **sólo porque los datos se guardaron codificados**. Los datos que entren por otra vía (la importación con Python, SQL directo) no están codificados y llegarían crudos a esas inserciones.
- **Diagnóstico:** el mecanismo es frágil y corrompe datos: cada edición vuelve a codificar (`&amp;amp;`).
- **[RECOMENDACIÓN]** Guardar los datos crudos y escapar al imprimir, con una función `esc()` en JavaScript.

### 13.5 Subida de archivos
- **Mecanismo:** lista blanca **por extensión** (`jpg, jpeg, png, webp`); `move_uploaded_file`; nombres generados por el servidor.
- **Dónde:** `AssetController::uploadPhoto`/`uploadMultiplePhotos` e `InventoryController::ajaxVerify`.
- **Qué protege:** sólo de extensiones obvias.
- **Qué NO protege:**
  - no se valida el contenido (MIME/`getimagesize`) ni el tamaño (sólo los límites de `php.ini`);
  - la captura base64 se escribe sin validar;
  - **no hay `.htaccess` en `public/assets/uploads`** que impida ejecutar scripts;
  - las fotos se sirven sin autenticación.

### 13.6 Cabeceras HTTP
- **[OBSERVADO]** La aplicación **no envía cabeceras de seguridad**: ni `X-Frame-Options`, ni `X-Content-Type-Options`, ni CSP, ni `Referrer-Policy` (no hay ninguna llamada a `header()` para ellas).
- `X-Powered-By: PHP/8.2.12` queda visible.

### 13.7 Manejo de errores y exposición de información
- No hay manejador global de excepciones (`set_exception_handler`).
- `APP_ENV` vale `development` por defecto, lo que activa `display_errors=1` (`Config.php:44-49`).
- Hay `die()` con detalles en `Database.php:36`, `Router.php:148,151`, `View.php:19,33` y `Role.php:57-59`.
- `InventoryController` devuelve `$e->getMessage()` al cliente (L164 y L625).
- Una `PDOException` no capturada (FK inválida, ENUM inválido, carrera con un UNIQUE) **muestra SQL y rutas en HTML**, cuando el cliente espera JSON.

### 13.8 Validación de entrada (servidor)
- **Existe:**
  - campos obligatorios;
  - unicidad de códigos, DNI, username y email (también frente a dados de baja);
  - estado de conservación y `found` en Inventario;
  - año de campaña;
  - `length` de los DataTables de Bienes y Cuentas.
- **No existe:**
  - formato de fechas e importes;
  - existencia de las FK antes del INSERT;
  - longitudes;
  - email y DNI;
  - política de contraseña;
  - estado de la campaña;
  - `status` de usuario dentro de {0,1,2}.

---

## 14. JavaScript y AJAX

### 14.1 Organización
- **No hay archivos `.js`.** El JavaScript va en bloques `<script>` dentro de las vistas (19 archivos).
- **Librerías por CDN** (§21): jQuery 3.6.0, Bootstrap 5.3.0, SweetAlert2 @11, DataTables 1.13.4, Chart.js (dashboard, sin versión fija) y html5-qrcode (Bienes sin versión; Inventario 2.3.8).
- **Utilidades globales** (`layouts/main.php`):
  - `window.showLoader()` / `hideLoader()` (capa de carga);
  - manejo del sidebar (colapsar, móvil, `localStorage`);
  - mensajes flash con SweetAlert;
  - temporizador de inactividad.
  - **No hay** función global de escape (`esc()`) ni `$.ajaxSetup` global.

### 14.2 Patrones de comunicación con PHP

| Patrón | Dónde | Cómo |
|---|---|---|
| Formularios de catálogo | 9 vistas de catálogo, usuarios y reportes | `$(form).serialize()` → `$.ajax POST` → JSON `{success,message}` → `Swal.fire` → `location.reload()` (Cuentas usa `table.ajax.reload`) |
| Formularios con archivos | Bienes (`#assetForm`) e Inventario (verificación) | `new FormData(form)`, `processData:false`, `contentType:false` |
| Detalle | Todos los CRUD | `$.ajax GET /api/x/detalle/{id}` → rellena el formulario con `.value` |
| Eliminación | Todos | `Swal.fire({showCancelButton})` → POST `{csrf_token}` |
| DataTables del lado del servidor | Bienes, Inventario, Cuentas, búsqueda de cuentas | `ajax: {url, type:'POST', data: d => d.csrf_token = '…'}`. El servidor responde `{draw, recordsTotal, recordsFiltered, data}` con **HTML ya armado** en las celdas |
| DataTables del lado del cliente | Catálogos, usuarios y reportes | Tabla renderizada en PHP (o con `row.add` en reportes) |
| `fetch` | Combo de subgrupos (`/api/subgroups/by-group/{id}`) | Crea `<option>` con `textContent` |
| Escáner | Bienes (abre la edición) e Inventario (busca y constata) | `Html5Qrcode.start({facingMode:'environment'}, {fps:10, qrbox:250})` |

### 14.3 Por pantalla (resumen)

| Vista | Endpoints que consume | Particularidades |
|---|---|---|
| `assets/index.php` (≈1 200 líneas de JS) | datatable, detalle, guardar, actualizar, eliminar, by-group, buscar-por-codigo, 5 lookups y lookup-datatable | Modal de 9 pestañas con navegación "Anterior/Siguiente". Detalle con unos 70 campos (`setTxt` con `textContent`). Galería con `innerHTML`. Modal de búsqueda de catálogos con filas **sin escapar**. Edición duplicada (`.btn-edit-asset` y `openEditAssetModal`). El escáner **siempre abre la edición**. Código muerto: `setHtml`, `#detailBtnEdit` |
| `inventories/index.php` (≈860 líneas de JS) | campaña crear/seleccionar, buscar-bien, buscar-catalogo, verificar, revertir y datatable | `$.ajaxSetup` con `X-CSRF-TOKEN`. Lector USB = `#scanInput` + Enter. Cámara con html5-qrcode. Foto por archivo o por `getUserMedia` + `canvas.toDataURL('image/jpeg', 0.85)`. **Doble manejador** de `.btn-quick-verify` (L1298 y L1524). El historial muestra **"AÑO undefined"** (lee `h.campaign_year`; el modelo devuelve `year`). Búsqueda con espera de 250 ms y `escapeHtml()` local |
| `dashboard/index.php` | — (datos embebidos con `json_encode`) | Chart.js: dona por estado y barras mensuales |
| `reports/index.php` | `/api/reports/buscar` | Tabla con `row.add`. Indicadores con `textContent` |
| Catálogos (9 vistas) | detalle, guardar, actualizar, eliminar (y en Cuentas, datatable) | El mismo bloque de JS repetido casi literalmente 10 veces |
| `users/index.php`, `roles/index.php` | CRUD de usuarios; detalle y actualización de roles | Roles construye las casillas con `innerHTML` sin escapar |

---

## 15. Vistas e interfaz

- **Cómo recibe datos una vista:**
  - `Controller::render('carpeta/vista', $datos, 'main')` → `View::render` hace `extract($datos)` (cada clave se convierte en una variable), incluye la vista en un búfer (`$content`) y luego incluye el layout, que imprime `$content`;
  - variables siempre disponibles: `$csrf_token`, `$currentUser`, `$currentUserFullName`, `$currentUserRole` y `$userPermissions`.
- **Layout principal** (`layouts/main.php`):
  - `<head>` con CSS por CDN y `style.css`;
  - sidebar (`components/sidebar.php`) y overlay móvil;
  - cabecera con título de página, botón de colapsar y menú de perfil (avatar SVG con la inicial, nombre, rol y **enlace GET a `/logout`**);
  - `<main>` con `$content`;
  - scripts por CDN, loader, flash (SweetAlert; **el mensaje se inserta en una cadena JavaScript sin `json_encode`**) y temporizador de inactividad.
- **Layout `auth`:** centrado, con Bootstrap y Font Awesome. Lo usan el login, 403 y 404.
- **Sidebar** (permiso → opción):
  - `DASHBOARD_VIEW` → Dashboard;
  - `ASSET_VIEW` → Bienes;
  - `ASSET_VIEW` + `INVENTORY_VIEW` → Inventario;
  - `ASSET_VIEW` + `REPORT_VIEW` → Reportes;
  - `ROLE_VIEW` → Roles, Grupos, Responsables, Oficinas, Fuentes, Locales, Centros de costo, Cuentas, SUNASS y Causales;
  - `USER_VIEW` → Usuarios;
  - Cerrar sesión (GET).
  - `isActive()` tiene el prefijo `/invent` escrito a mano.
- **Formularios y modales:** Bootstrap 5. Modal de alta/edición por catálogo; en Bienes, `#assetModal`, `#detailAssetModal`, `#qrScannerModal` y `#catalogLookupModal`.
- **Mensajes:** SweetAlert2 (toasts y confirmaciones) más flash de sesión.
- **Estilos:** `public/assets/css/style.css` (590 líneas):
  - variables de color y sidebar de 260 px con degradado;
  - tarjetas e indicadores;
  - personalización de DataTables;
  - modo colapsado;
  - adaptación a 991 y 575 px;
  - capa de carga.
- **Vista sin uso:** `assets/print.php` (ningún controlador la renderiza).

---

## 16. Servicios

### 16.1 `AssetPdfService` (`app/Services/AssetPdfService.php`, 825 líneas)
- **Objetivo:** ficha técnica patrimonial en PDF.
- **Librería:** FPDF 1.86 (`app/ThirdParty/fpdf`); la clase hereda de `\FPDF`.
- **Entrada:** `generateFicha(array $asset, array $additionalPhotos)`. Lo llama **sólo** `AssetController::print`.
- **Salida:** `Output('I', 'ficha_patrimonial_{codigo}.pdf')` (en línea, en el navegador) y `exit`.
- **Proceso:**
  - **Formato:** A4 vertical, márgenes de 12 mm, `SetAutoPageBreak(false)`, **siempre 2 páginas con coordenadas fijas**.
  - **Cabecera:** logo (`public/assets/logo.png`), título institucional, QR de 25 mm (o recuadro "Sin QR") y código.
  - **Secciones:** identificación con foto principal, especificaciones, custodia, SUNASS, contabilidad (tabla de importes `S/.`), depreciación, ingreso e indicadores, baja o "ACTIVO VIGENTE", y acta de asignación con firmas.
  - **Pie:** fecha de generación y "Pág. N de {nb}".
  - **Texto:** convierte UTF-8 a ISO-8859-1 con `c()` (mbstring, iconv o utf8_decode). Lo que esté fuera de Latin-1 se pierde.
- **Observaciones:**
  - `$additionalPhotos` no se usa;
  - los textos largos se superponen (por las coordenadas fijas);
  - una foto `.webp` (que la subida acepta) **rompe el PDF**, porque FPDF no soporta ese formato;
  - las entidades HTML guardadas se imprimen literalmente.

### 16.2 `QrService` (`app/Services/QrService.php`, 138 líneas)

| Método | Qué hace |
|---|---|
| `ensureQr(&$asset)` | Si `qr_code` apunta a un archivo existente de más de 50 bytes, lo devuelve. Si no, llama a `generateAndSave` y hace `Asset::update(qr_code)` con bitácora. **Lo llaman peticiones GET**: ficha, etiqueta, detalle y búsqueda de inventario; también después de verificar |
| `generateAndSave($id)` | **Contenido del QR: `BASE_URL . '/bienes/ficha/' . $id`**, una URL que depende del host con que se accedió. **Lo genera un servicio externo:** `https://api.qrserver.com/v1/create-qr-code/?size=250x250&data=…`, por cURL (6 s) o `file_get_contents` (6 s), **con la verificación TLS desactivada** (`SSL_VERIFYPEER=false`, `verify_peer=false`). Guarda `public/assets/uploads/qrs/qr_{id}_{time()}.png` |
| `getQrImageUrl($asset)` | Archivo local si existe. Si no, **la URL de la API externa**, que carga el navegador (lo usa `label.php`) |

- **Duplicado:** `AssetController::generateAndSaveQr` repite la lógica (200 px, sin timeout) y se usa sólo en el alta.
- **[OBSERVADO]** Hay 24 PNG en `uploads/qrs`. Sin Internet no se generan QR.

---

## 17. Procesos de negocio (reglas reales implementadas)

### 17.1 Registrar un bien (`AssetController::ajaxSave`)
1. Requiere `ASSET_CREATE`.
2. **Campos obligatorios:** `custom_code`, `subgroup_id`, `type`, `entry_date`, `responsible_id`, `office_id`, `location_id`, `funding_source_id` (L481-484).
3. **El código patrimonial lo escribe el usuario**: el sistema **no lo genera**. Debe ser único **incluso frente a los bienes eliminados** (no se reutiliza). Mensajes distintos para "ya registrado" y "ya existió y fue dado de baja".
4. Estado por defecto: 'Bueno'.
5. Se guarda la foto principal (opcional) y se inserta el bien con `created_by = usuario` y `status = 1`.
6. Se genera el QR (externo) y se guarda la ruta.
7. Se guardan las fotos adicionales en `asset_photos`.
8. Se registra el movimiento **`Alta`** con destino custodio/oficina/local y `movement_date = entry_date`.
9. Bitácora: `CREATE assets` y `UPDATE assets` (por el QR).
10. **No hay transacción:** si falla un paso intermedio, el bien queda incompleto.

### 17.2 Editar un bien (`ajaxUpdate`)
- Requiere `ASSET_EDIT` y que el usuario sea el creador o del rol 1.
- **Cambio de custodio** (`responsible_id` distinto) → movimiento `Cambio Responsable` (origen → destino, fecha de hoy, "Reasignación de custodia…").
- **Cambio de oficina o local** → movimiento `Cambio Ubicacion` (origen y destino de oficina y local, "Traslado físico…").
- Los movimientos se insertan **antes** del UPDATE y sin transacción.
- Editar los campos de baja (`discharge_*`) **no** genera movimiento ni cambia el estado.
- Una foto nueva reemplaza a la principal (el archivo anterior no se borra). Las fotos adicionales sólo se agregan.

### 17.3 Dar de baja / eliminar (`delete`)
- Requiere `ASSET_DELETE` (sólo el rol 1 en la BD).
- Es una **eliminación lógica** (`deleted_at`) y registra el movimiento **`Baja`**, con origen y la observación "Baja del sistema por eliminación lógica".
- **No hay un proceso de "baja patrimonial" separado.** Los campos `discharge_date`, `discharge_reason` y `discharge_document` se editan a mano y son independientes del borrado. Un bien puede tener fecha de baja y seguir activo, o estar eliminado sin resolución.

### 17.4 Movimientos
- Tipos posibles (ENUM): `Alta`, `Baja`, `Transferencia`, `Cambio Responsable`, `Cambio Ubicacion`, `Reasignacion`.
- **Los que realmente genera el código:** `Alta`, `Baja`, `Cambio Responsable` y `Cambio Ubicacion`. `Transferencia` y `Reasignacion` no se usan.
- **No hay pantalla para consultar movimientos**; sólo quedan en la tabla. [OBSERVADO] Hay 10 filas: 3 Alta y 7 Baja.
- La **toma de inventario no registra movimientos**, aunque cambie custodio u oficina (§18).

### 17.5 Catálogos
- Código único, incluso frente a eliminados.
- No se puede eliminar un registro que tenga bienes activos vinculados (u otros dependientes: subgrupos, responsables).
- La eliminación es lógica.
- Las búsquedas auxiliares devuelven también los registros inactivos.

### 17.6 Etiquetas
- `GET /bienes/etiqueta/{id}?print=true&year=AAAA`: HTML de 80×50 mm con código, oficina, denominación, marca/modelo, serie, QR y año.
- Con `print=true` llama a `window.print()` y cierra la ventana.
- Requiere `ASSET_PRINT` y ser el creador del bien (o del rol 1).

### 17.7 Ficha PDF y exportación
- Ficha: §16.1.
- CSV: 48 columnas, todos los bienes activos visibles para el usuario, fechas `d/m/Y` e indicadores Sí/No.

### 17.8 Reportes
- Filtros combinables. Las estadísticas se calculan sobre el resultado (conteo por estado y por año, el bien más antiguo y el más reciente).
- No hay exportación desde Reportes.

---

## 18. Inventario patrimonial (en profundidad)

### 18.1 Campañas
- **Una por año** (`inventory_campaigns.year` UNIQUE).
- **Crear:** `INVENTORY_CREATE` (sólo el rol 1). Año entre 2000 y 2100; título por defecto "Inventario Físico Anual {año}"; `status='OPEN'`; `start_date` (hoy por defecto, sin validar).
- **Campaña activa:** se guarda **en la sesión** (`active_inventory_campaign_id`). Si no hay, se toma la OPEN de año mayor y, si no, la primera.
- **Cierre:** **no existe** ninguna función, ruta ni pantalla para cerrar una campaña o fijar `end_date`. `CLOSED` sólo se usa para mostrar un candado.
- **[OBSERVADO]** Hay 1 campaña (OPEN) y 0 verificaciones.

### 18.2 Bienes incluidos
- El universo es el **padrón actual**: `assets` con `deleted_at IS NULL`. No hay una "foto" del padrón al abrir la campaña.
- Se incluyen también los bienes con fecha de baja contable y los creados después.

### 18.3 Identificación del bien
- **Lector USB:** escribe en `#scanInput` y envía Enter.
- **Cámara:** html5-qrcode lee el texto.
- **Búsqueda manual:** modal de catálogo con filtros, hasta 60 resultados.
- **Resolución en el servidor** (`ajaxScanSearch`), en este orden:
  1. `asset_id`;
  2. URL del QR (regex `(detalle|bienes|ficha)/(\d+)`, cualquier host);
  3. código o serie exactos;
  4. LIKE en 6 columnas (si hay varios resultados, abre el catálogo).

### 18.4 Verificación: qué ocurre técnicamente al escanear y guardar

```text
QR (texto: http://<host>/invent/bienes/ficha/{id})
  │ lector USB (+Enter) o cámara (html5-qrcode)
  ▼
GET /api/inventario/buscar-bien?query=<texto>&campaign_id=N
  │ AuthMiddleware → RoleMiddleware(INVENTORY_VIEW) → authorize
  │ regex → id → Asset::findWithRelations
  │ QrService::ensureQr  (si falta el PNG: api.qrserver.com → archivo → UPDATE assets.qr_code → audit_logs)
  │ verificación actual + historial
  ▼ JSON {asset, current_verification, history}
populateScanCard(): llena la ficha (texto con .text(); oficina y custodio preseleccionados)
  │ usuario elige: encontrado/faltante, estado, oficina, custodio, observaciones, foto (archivo o webcam base64)
  ▼
POST multipart /api/inventario/verificar  (CSRF en cabecera y en el cuerpo)
  │ Auth → Csrf → Role(INVENTORY_EDIT) → authorize
  │ valida: campaign_id y asset_id ≠ 0; el bien existe; estado ∈ {Bueno,Regular,Malo,Chatarra}; found ∈ {0,1}
  │ (NO valida que la campaña exista ni que esté OPEN)
  │ foto → public/assets/uploads/asset_field_{id}_{time}.ext  o  asset_cam_{id}_{time}.ext  (sólo extensión)
  │ InventoryVerification::verify → SELECT → UPDATE o INSERT en inventory_verifications
  │ Asset::update(asset_status [+ office_id, responsible_id, main_photo]) → audit_logs UPDATE
  │   (también cuando found = 0 se actualiza el estado)
  │ (NO inserta en movements; NO hay transacción)
  │ ensureQr · logAudit('VERIFY_ASSET') · getCampaignStats
  ▼ JSON {stats, asset, label_url}
UI: actualiza indicadores, recarga el padrón, SweetAlert de confirmación, ofrece imprimir la etiqueta
```

### 18.5 Reglas de la constatación
- **Encontrado (`found=1`):** actualiza en `assets` el estado y, si se eligieron, la oficina y el custodio. Si no se eligieron, la verificación copia los valores actuales del bien.
- **Faltante (`found=0`):** también actualiza `assets.asset_status` (y la oficina/custodio si se eligieron).
- **No se puede desasignar** oficina ni custodio desde campo: el valor vacío se reemplaza por el actual.
- **Estado 'Chatarra':** se acepta en la validación, pero la columna de `inventory_verifications` no lo admite (migración 001 sin aplicar). **Se guardaría como `''`** (§10.4).
- **Volver a verificar** sobrescribe la verificación anterior; no hay historial dentro de la campaña.
- **Ubicación (`location_id`):** no se puede actualizar desde campo.

### 18.6 Reversión
- `POST /api/inventario/revertir` hace **DELETE físico** de la fila de verificación.
- **No restaura** el estado, la oficina, el custodio ni la foto que se cambiaron en el bien.
- Responde con éxito aunque no borre nada.

### 18.7 Estadísticas (`InventoryCampaign::getCampaignStats`)
- **Universo:** `COUNT(*)` de los bienes activos actuales.
- **Contadores:** verificados, encontrados, faltantes, pendientes (universo − verificados), porcentaje de avance, y estados Bueno/Regular/Malo (sólo entre los encontrados).
- **'Chatarra' no se cuenta.**
- La interfaz pinta los contadores principales.

### 18.8 Lo que no existe
- cierre de campaña;
- acta o informe de conciliación (sobrantes y faltantes);
- historial de reversiones;
- restricción por oficina o sede asignada al usuario.

---

## 19. Auditoría y bitácora (`audit_logs`)

**Dónde se genera:**
- **Automáticamente** en `Core\Model::create/update/delete` (`logActivity`, `Model.php:171-218`), para **todas** las tablas salvo la propia bitácora.
- **A mano** en `InventoryController::logAudit` (acciones `CREATE_CAMPAIGN`, `VERIFY_ASSET`, `REVERT_VERIFY`) y `Role::updatePermissions` (`UPDATE_PERMISSIONS`).

| Campo | Contenido |
|---|---|
| `user_id` | `Session::get('user_id')` (NULL si no hay sesión); FK `ON DELETE SET NULL` |
| `action` | `CREATE`, `UPDATE`, `DELETE`, `HARD_DELETE` o las acciones especiales |
| `module` | `ucfirst(tabla)` (p. ej. `Assets`, `Users`) o `'Inventario'` |
| `affected_table`, `affected_record_id` | Tabla e id (en `VERIFY_ASSET` se guarda el **id del bien**, no el de la verificación) |
| `ip_address` | `$_SERVER['REMOTE_ADDR']` |
| `user_agent` | Navegador (cortado a 255 caracteres) |
| `details` | JSON `{old: fila anterior, new: fila nueva}` (filas **completas**) o `{"mensaje": …}` |
| `created_at` | Automático |

**Qué NO se registra:**
- inicio de sesión exitoso como evento propio (sólo aparece como `UPDATE Users` por `last_login`);
- intentos fallidos;
- bloqueos;
- logout;
- exportaciones;
- descargas de PDF;
- inserciones directas en `movements` y `asset_photos` (no pasan por `Model::create`).

**[PROBLEMA]** Como `UPDATE users` guarda la fila completa, **cada inicio de sesión y cada edición de usuario copia el hash bcrypt de la contraseña en `audit_logs.details`**. [OBSERVADO] Hay 34 registros `UPDATE Users`.

**[OBSERVADO]** Distribución actual: `UPDATE Users` 34, `UPDATE Assets` 22, `UPDATE Responsibles` 11, `DELETE Assets` 7, `VERIFY_ASSET` 3, `CREATE Assets` 3 y otros 5.

**Consulta:** no hay pantalla en la app para consultar la bitácora.

---

## 20. Archivos y almacenamiento

| Tipo | Ruta física | Nombre | Validación | Tamaño máximo | Formatos |
|---|---|---|---|---|---|
| Foto principal (Bienes) | `public/assets/uploads/` | `asset_{uniqid}_{time}.{ext}` | Sólo extensión | El de `php.ini` (`upload_max_filesize`, `post_max_size`): NO DETERMINADO desde el código | jpg, jpeg, png, webp |
| Fotos adicionales | `public/assets/uploads/` | `asset_extra_{uniqid}_{i}_{time}.{ext}` | Sólo extensión | Ídem | Ídem |
| Foto de campo (archivo) | `public/assets/uploads/` | `asset_field_{assetId}_{time}.{ext}` | Sólo extensión | Ídem | Ídem |
| Foto de campo (webcam) | `public/assets/uploads/` | `asset_cam_{assetId}_{time}.{ext}` | Sólo el prefijo `data:image/(jpeg\|png\|webp);base64,` | Ninguno propio | Ídem |
| QR | `public/assets/uploads/qrs/` | `qr_{id}_{time}.png` | Que pese más de 50 bytes | — | PNG (de la API externa) |
| PDF | — | No se guarda en disco: se genera en memoria y se envía al navegador | — | — | — |
| CSV | — | Se envía en streaming a `php://output` | — | — | — |

**Flujo de una subida (Bienes):**
1. `<input type=file>` → `FormData` → POST multipart.
2. Apache/PHP lo guardan en la carpeta temporal de PHP.
3. `uploadPhoto()` comprueba la extensión del nombre original.
4. `move_uploaded_file` a `public/assets/uploads/`.
5. La ruta web `/public/assets/uploads/...` se guarda en `assets.main_photo` o en `asset_photos.photo_path`.

**Observaciones:**
- La carpeta es pública y **sin `.htaccess` propio**.
- Los archivos se sirven sin sesión.
- Las fotos y los QR reemplazados o de bienes eliminados **nunca se borran**.
- Los nombres basados en `time()` pueden colisionar dentro del mismo segundo (foto de campo).

---

## 21. Dependencias

| Dependencia | Tipo | Para qué | Dónde | Qué depende de ella |
|---|---|---|---|---|
| Apache 2.4.58 (XAMPP) + `mod_rewrite` | Servidor | HTTP y reescritura a `public/` | `.htaccess` raíz y `public/` | Todo. Sin `mod_rewrite`, las rutas fallan y la raíz del proyecto queda expuesta |
| PHP 8.2.12 (módulo de Apache) | Servidor | Ejecución | — | Todo |
| Extensiones PHP: `pdo_mysql`, `mbstring`, `curl` (opcional), `openssl`, `json`, `session` | Servidor | BD, PDF (`mb_convert_encoding`), QR por cURL, HTTPS saliente | — | BD y PDF; QR (con respaldo `file_get_contents`) |
| MariaDB 10.4.32 | Servidor | Base de datos | `.env` | Todo |
| FPDF 1.86 | PHP (copiada) | Ficha PDF | `app/ThirdParty/fpdf` | `AssetPdfService` |
| Composer | — | **No se usa** | — | — |
| `api.qrserver.com` | **Servicio externo** | Generar la imagen QR | `QrService`, `AssetController::generateAndSaveQr`, `label.php` | QR, etiqueta y PDF. Sin Internet no hay QR nuevos |
| jQuery 3.6.0 | JS (CDN code.jquery.com) | AJAX y DOM | `layouts/main.php` | Todas las pantallas |
| Bootstrap 5.3.0 (CSS y JS) | CDN jsdelivr | Maquetación y modales | layouts | Toda la interfaz |
| SweetAlert2 @11 (versión mayor flotante) | CDN jsdelivr | Mensajes y confirmaciones | `main.php` | Todas las acciones |
| DataTables 1.13.4 + `es-ES.json` | CDN datatables.net | Tablas | `main.php` y vistas | Listados |
| Font Awesome 6.4.0 | CDN cdnjs | Iconos | layouts | Interfaz |
| Google Fonts (Poppins) | CDN | Tipografía | layouts, `label.php` | Interfaz |
| Chart.js (sin versión) | CDN jsdelivr | Gráficos | `dashboard/index.php` | Dashboard |
| html5-qrcode (sin versión en Bienes; 2.3.8 en Inventario) | CDN unpkg | Lectura de QR con cámara | `assets/index.php:1`, `inventories/index.php:748` | Escáner por cámara |
| Navegador: `getUserMedia` (cámara), `FileReader`, `canvas.toDataURL`, `localStorage`, `fetch`, `FormData` | APIs del navegador | Cámara, fotos y preferencias | Inventario y Bienes | Escaneo y fotos. La cámara requiere **HTTPS o localhost** |
| Python 3 + `openpyxl` + `pymysql` | Script auxiliar | Importación inicial desde Excel | `import_all_catalogos_2.py` | Ninguna función de la app |

**Ningún recurso de CDN usa SRI (`integrity`).** Sin Internet, la interfaz pierde estilos, scripts y el escáner por cámara.

---

## 22. Configuración

**Variables de `.env`** (cargadas por `Core\Env`; no se muestran los valores):

| Variable | Uso | Valor por defecto si falta |
|---|---|---|
| `DB_HOST` | Servidor MariaDB | `localhost` |
| `DB_USER` | Usuario de BD | `root` |
| `DB_PASS` | Contraseña de BD | `''` |
| `DB_NAME` | Base de datos | `db_patrimonio` |
| `APP_ENV` | `development` (muestra errores) o `production` | `development` |
| `BASE_URL` (opcional; en `.env.example`, comentada) | URL base absoluta | Si falta: `http(s)://HTTP_HOST/invent`, detectada en cada petición |

**Constantes de `app/Config/Config.php`:**

| Constante | Valor y uso |
|---|---|
| Zona horaria | `America/Lima` |
| `DB_CHARSET` | `utf8mb4` |
| `ROOT_DIR` | Raíz del proyecto |
| `PUBLIC_DIR` / `PUBLIC_DIR_NAME` | `public` (o `public_html` si existe; pensado para Hostinger) |
| `ASSET_URL_PREFIX` | `/public` o `''`; prefijo de las rutas guardadas de fotos y QR |
| `SESSION_TIMEOUT` | 2700 s (45 min) |

**Otros aspectos:**
- **Rutas:** `app/Config/Routes.php`.
- **Subidas:** sin configuración propia (límites de php.ini).
- **Correo:** **no existe** ningún envío de correo en el código.
- **API externa:** la URL de `api.qrserver.com` está escrita en el código; no hay claves.
- **Despliegue requerido:**
  - Apache con `AllowOverride` para que funcione el `.htaccess`;
  - el proyecto en `/invent` (prefijo usado por `BASE_URL` autodetectada y por `sidebar.php`);
  - permiso de escritura en `public/assets/uploads` y `qrs/`.

---

## 23. Flujos completos (diagramas)

### 23.1 Login
```text
Usuario → GET /login → AuthController::login → View auth/login (layout auth; csrf_token oculto)
  ↓ POST /login {csrf_token, username, password}
CsrfMiddleware (hash_equals)
  ↓
AuthController::loginPost → Request::input (htmlspecialchars+trim)
  ↓ User::findByUsername (users JOIN roles, deleted_at IS NULL)
  ├─ no existe / inactivo ─────────► flash genérico → /login
  ├─ bloqueado vigente ────────────► flash "Intente en N min" → /login
  ↓ password_verify
  ├─ falla → User::incrementAttempts (5 → status=2, +10 min) → flash "Le quedan N" → /login
  ↓ OK
User::resetAttempts → User::getPermissions → session_regenerate_id(true) → nuevo csrf
  → $_SESSION{user_id, app_uid, user_name, user_fullname, user_role_id, user_role_name, user_permissions, last_activity}
  → User::update(last_login) → audit_logs (UPDATE Users, incluye el hash)
  → redirect / → AuthMiddleware → RoleMiddleware(DASHBOARD_VIEW) → DashboardController
```

### 23.2 Registro de un bien
```text
Modal #assetForm (9 pestañas) → submit → FormData (incluye csrf_token y archivos)
  ↓ $.ajax POST /api/bienes/guardar
AuthMiddleware → CsrfMiddleware → RoleMiddleware(ASSET_CREATE) → authorize
  ↓ AssetController::ajaxSave
validación de obligatorios → Asset::uniqueConflict(custom_code)
  ↓ uploadPhoto (extensión) → public/assets/uploads/
  ↓ Asset::create → INSERT assets → audit_logs CREATE
  ↓ generateAndSaveQr → api.qrserver.com → uploads/qrs/ → Asset::update(qr_code) → audit_logs UPDATE
  ↓ uploadMultiplePhotos → Asset::savePhotos → INSERT asset_photos
  ↓ INSERT movements ('Alta')
  ↓ (sin transacción)
Response::success → JSON → Swal toast → assetsTable.ajax.reload()
```

### 23.3 Edición con cambio de custodio
```text
.btn-edit-asset → GET /api/bienes/detalle/{id} (ensureQr) → rellena el modal
  ↓ POST /api/bienes/actualizar/{id}
Auth → Csrf → Role(ASSET_EDIT) → authorize → existe + created_by
  ↓ obligatorios + uniqueConflict(custom_code, id)
  ↓ ¿cambió el custodio? → INSERT movements('Cambio Responsable')
  ↓ ¿cambió oficina/local? → INSERT movements('Cambio Ubicacion')
  ↓ Asset::update → audit_logs UPDATE (old/new)
  ↓ fotos extra → asset_photos
JSON success → recarga de la tabla
```

### 23.4 Toma de inventario
Ver §18.4.

### 23.5 Ficha PDF
```text
GET /bienes/ficha/{id} → Auth → Role(ASSET_PRINT) → authorize → findWithRelations → created_by
  → QrService::ensureQr (puede descargar y escribir) → getAdditionalPhotos
  → AssetPdfService::generateFicha (FPDF, 2 páginas) → Output('I') → PDF en el navegador
```

### 23.6 Catálogo (patrón)
```text
GET /offices → render (tabla PHP) → DataTables del lado del cliente
Crear/editar: modal → serialize → POST /api/offices/guardar|actualizar/{id}
  → Auth → Csrf → Role(ROLE_EDIT) → authorize → empty() → uniqueConflict → create/update → audit_logs
  → JSON → Swal → location.reload()
Eliminar: Swal confirm → POST /api/offices/eliminar/{id} {csrf_token}
  → COUNT dependencias → si 0: soft delete → audit_logs DELETE
```

---

## 24. Matriz de dependencias

| Componente | Depende de | Lo usan |
|---|---|---|
| `public/index.php` | `Config.php`, `Core\Session`, `Core\Router`, `Routes.php` | Apache (`.htaccess`) |
| `Config/Config.php` | `Core\Env`, `.env` | Todo (constantes) |
| `Config/Routes.php` | `Router`, los 3 middlewares, nombres de controladores | `public/index.php` |
| `Core\Router` | `Request`, `Response`, `View`, middlewares, controladores | `index.php` |
| `Core\Request` | — | Todos los controladores y middlewares |
| `Core\Response` | `BASE_URL` | Controladores, middlewares y router |
| `Core\Session` | — | Auth, middlewares, `Controller`, `Model::logActivity`, layouts, `DashboardController`, `ReportController` |
| `Core\Database` | Constantes `DB_*` | `Core\Model`, controladores con SQL directo (Dashboard, Report, Inventory, Asset, User y los catálogos en sus validaciones de eliminación) |
| `Core\Model` | `Database`, `Session` | Los 16 modelos |
| `Core\Controller` | `Request`, `Response`, `View`, `Session` | Los 17 controladores |
| `Core\View` | `ROOT_DIR`, vistas y layouts | `Controller::render`, Router (404) |
| `AuthMiddleware` | `Session`, `SESSION_TIMEOUT` | Todas las rutas con `$auth` |
| `CsrfMiddleware` | `Session` | Todas las rutas POST |
| `RoleMiddleware` | `Session` | Las rutas con permisos |
| `AssetController` | `Asset`, `Group`, `Responsible`, `Office`, `Location`, `FundingSource`, `DischargeReason`, `QrService`, `AssetPdfService`, `Database` | Rutas de Bienes; vistas `assets/*` |
| `InventoryController` | `InventoryCampaign`, `InventoryVerification`, `Asset`, `Office`, `Responsible`, `Location`, `QrService`, `Database` | Rutas de Inventario |
| `DashboardController`, `ReportController` | `Database` (SQL directo); Report también usa modelos de catálogo | Rutas `/` y `/reports` |
| Controladores de catálogo | Su modelo (+ `Group` en Subgroup, `Office` en Responsible) y `Database` | Rutas de catálogo; `assets/index.php` (búsquedas auxiliares) |
| `UserController`, `RoleController` | `User`, `Role`, `Permission` | Rutas de usuarios y roles |
| `AuthController` | `User`, `Session` | Rutas de autenticación |
| `Asset` (modelo) | `Core\Model` | `AssetController`, `InventoryController`, `QrService` |
| `QrService` | `Asset`, `BASE_URL`, `PUBLIC_DIR`, `api.qrserver.com` | `AssetController` (print, label, ajaxDetail), `InventoryController` (scan, verify), `label.php` |
| `AssetPdfService` | FPDF, `PUBLIC_DIR`, logo | `AssetController::print` |
| `layouts/main.php` | `Session` (flash), `sidebar.php`, CDN, `style.css` | Todas las vistas con layout `main` |
| `components/sidebar.php` | `$userPermissions`, `BASE_URL` | `main.php` |
| JS de `assets/index.php` | Endpoints de Bienes, subgrupos y búsquedas de 5 catálogos; jQuery, DataTables, Swal, html5-qrcode | — |
| JS de `inventories/index.php` | Endpoints de Inventario y de etiqueta; jQuery, DataTables, Swal, html5-qrcode | — |
| Tablas `assets` y relacionadas | — | Bienes, Inventario, Dashboard, Reportes, validaciones de eliminación en catálogos |

**Impacto de cambios:**
- `Core\Model`, `Core\Request`, `Core\Controller` y `layouts/main.php` **afectan a todo el sistema**.
- La tabla `assets` y el modelo `Asset` afectan a Bienes, Inventario, Dashboard, Reportes, QR, PDF y CSV.
- `QrService` afecta a Bienes, Inventario, etiqueta y PDF.

---

## 25. Mapa general del sistema

```text
                               SISTEMA DE CONTROL PATRIMONIAL (invent)
                                              │
        ┌─────────────────────────────┬───────┴────────────────┬────────────────────────────┐
        │                             │                        │                            │
    SEGURIDAD                    PATRIMONIO              INVENTARIO FÍSICO           ADMINISTRACIÓN
        │                             │                        │                            │
  Login / sesión               Bienes (CRUD, fotos)      Campañas por año            Catálogos (10):
  AuthMiddleware               Movimientos (Alta, Baja,  Escáner QR (cámara/USB)       grupos/subgrupos,
  CsrfMiddleware                Cambio Resp./Ubic.)      Constatación (encontrado/      responsables, oficinas,
  RoleMiddleware               Ficha PDF (FPDF)            faltante, estado, foto)     locales, fuentes,
  Roles y permisos             Etiqueta + QR (externo)   Padrón de campaña             centros de costo,
  Usuarios                     Exportación CSV           Indicadores de avance         plan contable, SUNASS,
  Bitácora (audit_logs)        Dashboard / Reportes      Reversión                     causales de baja
        │                             │                        │                            │
        └─────────────────────────────┴───────────┬────────────┴────────────────────────────┘
                                                  │
                     Núcleo propio: Router · Request · Response · Session · Controller · Model · View · Database
                                                  │
                               MariaDB · db_patrimonio (21 tablas, 20 FK)
                                                  │
                  Archivos: public/assets/uploads (fotos) · uploads/qrs (QR) · logo
```

---

## 26. Problemas y oportunidades de mejora

Cada punto indica dónde está.

### 26.1 Críticos (vulnerabilidad grave, pérdida o corrupción de datos)
1. **Escalamiento de privilegios.** `ROLE_EDIT` cubre catálogos **y** la matriz de roles (`Routes.php:71-163`). `RoleController::ajaxUpdate` no restringe nada (`RoleController.php:68-91`). `UserController::ajaxSave/ajaxUpdate` permite asignar el rol 1 o cambiar el propio rol.
2. **Hash de contraseñas en la bitácora** en cada login y edición de usuario (`Model.php:109-135` vía `AuthController.php:109`).
3. **Codificación HTML al guardar** (`Request.php:96`). Corrompe los datos de forma acumulativa con cada edición, aparece literal en PDF y CSV, rompe búsquedas con `&` o comillas, y da una falsa protección XSS.
4. **XSS en el cliente** con datos que no pasaron por la app: búsquedas auxiliares de catálogos (`assets/index.php:2339-2448`), roles (`roles/index.php:117-154`), SweetAlert con `html:`/`title` (`inventories/index.php:1208-1222`; `assets/index.php:2511-2514`) y reportes (`reports/index.php:280-282`).
5. **'Chatarra' se pierde** en las verificaciones: el ENUM de la BD no lo admite y el `sql_mode` no es estricto (§10.4). La migración 001 no está aplicada.
6. **Subida de archivos** validada sólo por la extensión y sin `.htaccess` en `uploads` (`AssetController.php:739-792`; `InventoryController.php:394-430`).

### 26.2 Altos
7. **Permisos congelados en la sesión:** un usuario desactivado o eliminado sigue operando (`AuthMiddleware.php:14-40`).
8. **QR generado por un tercero** con TLS desactivado, que además se genera dentro de peticiones GET y codifica una URL que depende del host (`QrService.php:67-109`; `AssetController.php:712-734`).
9. **Sin transacciones** en alta, edición, eliminación y verificación. En la edición, los movimientos se insertan antes del UPDATE (`AssetController.php:537-566, 637-696, 201-213`; `InventoryController.php:442-470`).
10. **El inventario no registra movimientos** de custodio u oficina, no valida que la campaña esté abierta, no tiene cierre, y su reversión borra la verificación sin restaurar el bien (§18).
11. **Visibilidad por `created_by`:** el Inventariador ve 0 bienes en Bienes, Dashboard y Reportes, pero modifica los 713 desde Inventario, y no puede imprimir la etiqueta de lo que verifica (§12.3).
12. **Exposición de errores:** `display_errors` activo por defecto, `die()` con detalles, `getMessage()` al cliente y ausencia de manejador global (§13.7).
13. **Enumeración de usuarios y bloqueo de cuentas ajenas** por los mensajes de intentos restantes (`AuthController.php:118-123`).
14. **`assets.type` varchar(50)** trunca las denominaciones (migración 002 sin aplicar).
15. **Pérdida de datos al editar el plan contable:** `level` y `element_desc` se sobrescriben (`AssetAccountController.php:145-146, 171-172`).

### 26.3 Medios
16. **Logout por GET**, sin cabeceras de seguridad, y CDN sin SRI con versiones flotantes (SweetAlert2 @11, Chart.js, html5-qrcode).
17. **Paginación sin acotar** en el padrón de inventario (`InventoryController.php:531-532`; `InventoryVerification.php:188`) y **reportes sin LIMIT** (`ReportController.php:169-173`).
18. **Baja patrimonial y eliminación** son lo mismo; los campos de baja son independientes (§17.3).
19. **Validación de servidor insuficiente:** fechas, importes, FK, longitudes, email, DNI y política de contraseña.
20. **Bloqueo manual** (`status=2` sin fecha) que se desbloquea solo (`AuthController.php:70-83`).
21. **Datos contables desnormalizados** sin FK. Tablas de inventario sin FK. La tabla `asset_accounts` no se usa.
22. **Errores funcionales:**
    - historial "AÑO undefined" (`inventories/index.php:1083`);
    - doble manejador `.btn-quick-verify` (L1298 y L1524);
    - el gráfico mensual mezcla años (`DashboardController.php:121-135`);
    - una foto `.webp` rompe el PDF;
    - textos largos superpuestos en el PDF.
23. **Las búsquedas auxiliares devuelven registros inactivos** y se truncan a 50-200 filas, porque el cliente no envía el término de búsqueda.

### 26.4 Bajos
24. **Código muerto:** `AssetController::cleanString`, `assets/print.php`, `setHtml`, `#detailBtnEdit`, `$responsibles` y `$locations` sin usar, y los permisos `QR_*`, `REPORT_PDF`/`EXCEL` y `ROLE_CREATE` (este último sólo en vistas).
25. **Duplicación:** generación de QR repetida, modal de edición de Bienes repetido, JS de catálogos casi idéntico 10 veces y SQL de validación de eliminación en cada controlador.
26. **Inconsistencias:**
    - `=== 1` frente a `(int) === 1` para el rol;
    - `strtoupper` frente a `mb_strtoupper`;
    - `source_type` vacío se guarda como `''`;
    - `is_in_use` nunca se calcula;
    - la página 403 responde con HTTP 200;
    - el prefijo `/invent` está escrito a mano.
27. **Índices duplicados** (`assets.custom_code`, `permissions.code`, `responsibles.dni`). Archivos de fotos y QR que nunca se borran.

---

## 27. Calidad del código

| Aspecto | Evaluación | Ubicación |
|---|---|---|
| **Organización** | Buena estructura de carpetas MVC y núcleo pequeño y legible. La lógica de negocio está en los controladores (no hay capa de servicios de dominio) | `app/` |
| **Nombres** | Clases y métodos en inglés, mensajes en español y consistentes (`ajaxSave`, `ajaxUpdate`, `ajaxDelete`, `ajaxDetail`, `ajaxLookup`). Las rutas mezclan español (`/bienes`, `/inventario`) e inglés (`/groups`) | `Routes.php` |
| **Duplicación** | Alta en el JS de catálogos (10 bloques casi iguales), en el modal de edición de Bienes (2 copias), en la generación de QR (2 implementaciones), en el SQL de dependencias de eliminación (10 controladores) y en los filtros `created_by` | §26.4 |
| **Funciones demasiado grandes** | `AssetPdfService::generateFicha` (≈690 líneas), `AssetController::ajaxSave`/`ajaxUpdate` (≈115-130 líneas cada una), `InventoryController::ajaxDatatable` (≈110), y vistas de 2 606 y 1 610 líneas con JS en línea | — |
| **Responsabilidades mezcladas** | Controladores que construyen HTML (`AssetController::ajaxDatatable`, `InventoryController::ajaxDatatable`, `AssetAccountController::ajaxDatatable`). Vistas que leen `$_GET` directamente (`label.php`). SQL directo en controladores | — |
| **Código muerto** | §26.4 | — |
| **Acoplamiento** | Controladores acoplados a `Session` y `Database` estáticos (sin inyección). Prefijo `/invent` escrito a mano. Vistas que dependen de los nombres de los permisos | — |
| **Cohesión** | Buena en el núcleo y en los modelos de catálogo; baja en `AssetController` (CRUD + exportación + subidas + QR + PDF) | — |
| **Manejo de errores** | Casi inexistente: sin `try/catch` en la mayoría de las acciones y sin manejador global. La bitácora sí captura sus propios errores | §13.7 |
| **Reutilización** | Buena en el núcleo (`Model::create/update/delete/uniqueConflict` con bitácora automática). Escasa en el frontend (sin JS compartido) | — |
| **Pruebas** | Hay pruebas CLI (`tests/`) contra una BD de prueba: humo, autenticación y edición. No cubren Inventario, la subida de archivos ni la autorización detallada | `tests/` |

---

## 28. Cómo entender este sistema rápidamente

1. **Por dónde empezar:** `public/index.php` → `app/Config/Config.php` → `app/Config/Routes.php`. Con eso se ve cada URL, su controlador y su permiso.
2. **Archivos que conviene conocer primero:**
   - `Core/Router.php` (cómo se arma la cadena de middlewares);
   - `Core/Controller.php` (`render` y `authorize`);
   - `Core/Model.php` (CRUD genérico + bitácora + unicidad);
   - `Core/Request.php` (**la entrada llega escapada en HTML**);
   - `Middlewares/*`;
   - `layouts/main.php`.
3. **Archivos críticos:** `Core/Model.php` y `Core/Request.php` (afectan a todo), `AssetController.php`, `InventoryController.php`, `Models/Asset.php`, `Services/QrService.php`, `Views/assets/index.php` y `Views/inventories/index.php`.
4. **Dependencias entre módulos:** Bienes es el centro. Inventario, Dashboard y Reportes leen `assets`. Los catálogos alimentan a Bienes (combos y búsquedas auxiliares con `ASSET_VIEW`). La seguridad (sesión y permisos) está en todo.
5. **Agregar un módulo nuevo:**
   1. tabla (con una migración en `database/migrations/NNN_*.sql` y su rollback);
   2. modelo en `app/Models/X.php` que herede de `App\Core\Model` con `protected string $table = 'x';` (y `useSoftDelete=false` si no hay `deleted_at`);
   3. controlador en `app/Controllers/XController.php` que herede de `App\Core\Controller`;
   4. vista en `app/Views/x/index.php`;
   5. rutas en `Routes.php`;
   6. opción en `components/sidebar.php`.
6. **Agregar una ruta:** `$router->get('/ruta/{id}', 'XController@metodo', ['PERMISO'], $auth);`. Las rutas POST obtienen CSRF automáticamente. El método recibe `array $params` con `{id}` como texto; hay que convertirlo con `(int)`.
7. **Agregar un permiso:**
   1. `INSERT INTO permissions (code, description, module)` (con una migración);
   2. asignarlo a los roles en `role_permissions` (o desde la pantalla Roles);
   3. declararlo en la ruta y en `authorize()`;
   4. usarlo en las vistas con `in_array('CODIGO', $userPermissions)`.
   - Recordar que **los usuarios deben volver a iniciar sesión** para recibirlo.
8. **Agregar un catálogo:** copiar el patrón de `OfficeController` + `Office` + `offices/index.php` (§8.5): `index`, `ajaxDetail`, `ajaxSave`, `ajaxUpdate`, `ajaxDelete` con `uniqueConflict` y la comprobación de dependencias.
9. **Agregar un CRUD:** lo mismo. Responder JSON con `$this->response->success()`/`error()`. En el JS, `serialize()` o `FormData` con el `csrf_token`.
10. **Agregar una tabla:** migración versionada y su rollback (ver `database/migrations/README.md`). Si tiene borrado lógico, añadir `deleted_at`. Probar antes en la copia `db_patrimonio_test`.
11. **Crear un endpoint AJAX:** ruta `/api/...`, `authorize()` y, al final, `$this->response->json([...])` o `success()`. El JS debe enviar `csrf_token` en el cuerpo o en la cabecera `X-CSRF-TOKEN` si la ruta es POST.
12. **Generar un PDF:** crear un servicio que extienda `\FPDF` (como `AssetPdfService`), usar `c()` para el texto (UTF-8 → ISO-8859-1) y `Output('I', nombre)`. Las imágenes deben ser jpg, png o gif.
13. **Agregar funcionalidad al inventario:**
    - la lógica está en `InventoryController::ajaxVerify` (servidor) y `inventories/index.php` (`populateScanCard` y el envío de `#verifyForm`);
    - las estadísticas, en `InventoryCampaign::getCampaignStats`;
    - el padrón, en `InventoryVerification::getAssetsByCampaign` y `countAssetsByCampaign`;
    - cualquier escritura en `assets` desde campo debería registrar movimientos e ir en una transacción.

---

## 29. Resumen ejecutivo final

### Sistema
Es la aplicación web de **control patrimonial y toma de inventario físico** de EPS RIOJA S.A. Mantiene el padrón de bienes con sus datos contables, de depreciación y regulatorios. Registra movimientos, genera fichas PDF, etiquetas con QR y exportaciones CSV, y organiza campañas anuales de constatación con escáner QR.

### Arquitectura
- PHP 8.2 con un **micro-framework MVC propio**: front controller, router con pipeline de middlewares (Auth, CSRF, Role), controladores, modelos tipo *Table Gateway* sobre PDO singleton y vistas PHP con JS en línea (jQuery, DataTables, SweetAlert2, Bootstrap; todo por CDN).
- Base de datos MariaDB 10.4.
- Sin Composer ni capa de servicios de dominio (sólo los servicios de PDF y QR).

### Módulos
Autenticación · Dashboard · Bienes · Toma de inventario · Reportes · Catálogos (Grupos/Subgrupos, Responsables, Oficinas, Fuentes, Locales, Centros de costo, Plan contable, Clases SUNASS, Causales de baja) · Usuarios · Roles y permisos.

### Base de datos
- **21 tablas** y **20 claves foráneas**; sin vistas, triggers ni procedimientos.
- Centro: `assets` (61 columnas), vinculada por FK a subgrupos → grupos, responsables, oficinas, locales y fuentes, y por texto a centros de costo, cuentas, SUNASS y causales.
- `movements`, `asset_photos` e inventario (`inventory_campaigns`, `inventory_verifications`, estas dos sin FK).
- Seguridad: `users` → `roles` ↔ `permissions`.
- `audit_logs`.

### Seguridad
**Mecanismos implementados:**
- contraseñas bcrypt;
- bloqueo tras 5 intentos;
- usuarios inactivos rechazados;
- ID de sesión nuevo al iniciar sesión, cookie HttpOnly y SameSite=Lax, `use_strict_mode`;
- expiración a los 45 min;
- CSRF en todo POST;
- permisos en dos capas (ruta y controlador) más filtro por creador;
- consultas preparadas con listas blancas en ORDER BY;
- neutralización de fórmulas en el CSV;
- bitácora automática.

### Procesos principales
- **Alta de bien:** código manual único, que no se reutiliza; movimiento Alta y QR.
- **Edición:** movimientos de cambio de custodio y de ubicación.
- **Eliminación lógica:** movimiento Baja.
- **Campaña anual:** escaneo, constatación (encontrado o faltante, estado, custodio, oficina, foto) y reversión.
- **Reportes y dashboard:** filtrados por creador fuera del rol 1.
- **Mantenimiento de catálogos:** sin eliminar registros que tengan dependientes.

### Fortalezas
- Núcleo simple y comprensible.
- Separación razonable en carpetas.
- Rutas y permisos centralizados en un solo archivo.
- SQL parametrizado de forma consistente.
- CSRF automático en POST.
- Bitácora automática de todo cambio en los modelos.
- Regla de no reutilizar códigos implementada de forma genérica (`uniqueConflict`).
- Soft delete homogéneo.
- Validación de dependencias antes de eliminar.
- Interfaz completa y funcional, con escáner QR por cámara y USB.

### Debilidades
- Escape HTML al guardar, en lugar de al mostrar.
- Lógica de negocio y HTML dentro de los controladores.
- Sin transacciones.
- Validación de servidor escasa.
- Manejo de errores casi inexistente.
- JS duplicado y en línea.
- Dependencia de un servicio externo para el QR.
- Inventario sin cierre, sin movimientos y sin validación de la campaña.
- Permisos de catálogos mezclados con los de roles.
- Modelo contable desnormalizado.

### Riesgos (atender primero)
1. Escalamiento de privilegios (`ROLE_EDIT`/`USER_EDIT`).
2. Hash de contraseñas en `audit_logs`.
3. XSS en el cliente y corrupción de datos por la codificación al guardar.
4. Subidas sin validar el contenido.
5. Pérdida de 'Chatarra' y truncado de denominaciones (migraciones 001/002 pendientes).
6. Permisos congelados en la sesión.
7. Errores visibles al cliente.
8. QR por un tercero con TLS desactivado.

### Recomendaciones
1. **Seguridad inmediata:**
   - separar los permisos de catálogos (`CATALOG_*`) de los de roles e impedir la autoasignación del rol 1;
   - excluir `password` de la bitácora y redactar lo ya registrado;
   - escapar en la salida, guardar los datos crudos y crear `esc()` en JS;
   - validar las imágenes por contenido y añadir `.htaccess` en `uploads`;
   - volver a validar usuario y permisos en cada petición;
   - logout por POST, mensaje de login genérico y cabeceras de seguridad;
   - manejador global de errores con `APP_ENV=production`.
2. **Integridad:**
   - aplicar las migraciones 001 y 002;
   - transacciones en alta, edición, eliminación y verificación;
   - validación de servidor (enum, fechas, importes, FK);
   - FK en las tablas de inventario.
3. **Inventario:**
   - validar que la campaña esté abierta;
   - registrar movimientos desde campo;
   - contar Chatarra;
   - acotar `length`;
   - cierre y acta de campaña;
   - reversión con historial.
4. **QR:** generarlo localmente con el código patrimonial como contenido y fijar `BASE_URL`.
5. **Mantenibilidad:**
   - separar baja y eliminación;
   - decidir la regla de visibilidad (`created_by` u oficina);
   - extraer el JS compartido;
   - quitar el código muerto;
   - normalizar los datos contables;
   - ampliar las pruebas automáticas.
