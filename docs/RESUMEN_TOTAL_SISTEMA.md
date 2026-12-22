# RESUMEN INTEGRAL DEL SISTEMA DE CONTROL PATRIMONIAL Y TOMA DE INVENTARIO
## Empresa Prestadora de Servicios de Saneamiento Rioja S.A. (EPS RIOJA S.A.)
**Documento Técnico y de Auditoría General**  
**Fecha de corte:** Octubre 2026 | **Entorno:** PHP 8.2.12 / MariaDB 10.4.32 / Apache 2.4.58 (XAMPP)

---

## 1. RESUMEN EJECUTIVO Y PROPÓSITO DEL SISTEMA

El **Sistema de Control Patrimonial y Toma de Inventario Físico de EPS RIOJA S.A.** es una plataforma web desarrollada a medida para centralizar la gestión de activos fijos, regularización técnico-contable, cumplimiento normativo ante la SUNASS (Superintendencia Nacional de Servicios de Saneamiento) y ejecución de las campañas anuales de toma de inventario físico.

### Objetivos y Alcance Operativo:
1. **Catálogo y Padrón Permanente de Bienes:** Registro de activos muebles e inmuebles, vinculación con custodios (responsables por DNI), oficinas institucionales, sedes/locales y fuentes de financiamiento.
2. **Control Contable y Depreciación:** Registro de cuentas contables del activo (Cta 33), depreciación acumulada (Cta 39), gasto por depreciación (Cta 68), centros de costos y valorizaciones (costo histórico, mejoras, valor en libros, valor residual y valor neto).
3. **Regulación Tarifaria SUNASS:** Catalogación según clases regulatorias de saneamiento, tipos de servicios (agua potable / alcantarillado), modalidad de origen y códigos SNT.
4. **Toma de Inventario Físico en Campo:** Barrido de verificación física por año fiscal (campañas 2026, 2027...) mediante lectores ópticos USB/Bluetooth o cámaras web/smartphone (`html5-qrcode`), constatación de estado de conservación, toma de fotografía en campo y constatación de custodio y oficina.
5. **Generación de Instrumentos Oficiales:**
   - **Expediente Técnico Institucional (PDF de 2 páginas en FPDF):** Ficha formal con cabecera institucional, código QR vectorial, especificaciones, firmas oficiales y Declaración Jurada de Custodia bajo apercibimiento legal.
   - **Etiquetas Térmicas Adhesivas (Formato 80mm x 50mm):** Diseñadas para impresión 1 a 1 de alto contraste en cabezales térmicos (Zebra, Xprinter, TSC) con badge del año de campaña y código QR de barrido.

---

## 2. ARQUITECTURA Y STACK TECNOLÓGICO

El sistema opera bajo un enfoque monolítico modular con arquitectura limpia **MVC (Modelo - Vista - Controlador)** nativa en PHP, prescindiendo de dependencias pesadas de terceros para su núcleo.

| Capa / Componente | Tecnología | Ubicación / Detalle Técnico |
|---|---|---|
| **Servidor Web** | Apache 2.4.58 (XAMPP) | Puertos `:8080` (HTTP) y `:443` (HTTPS). El puerto `:80` está reservado por IIS. |
| **Backend Runtime** | PHP 8.2.12 (Módulo Apache) | Configurado con zona horaria `America/Lima`, límite de sesión por inactividad de 45 minutos (2700s). *Nota:* El CLI del sistema operativo en el PATH es Laragon 8.1.10. |
| **Base de Datos** | MariaDB 10.4.32 / InnoDB | Collation `utf8mb4_unicode_ci`. El `sql_mode` por defecto es no estricto (`NO_ZERO_IN_DATE,NO_ZERO_DATE,NO_ENGINE_SUBSTITUTION`). |
| **Capa de Abstracción BD** | PDO Nativo (Singleton) | `App\Core\Database` con `PDO::ATTR_EMULATE_PREPARES => false` y `PDO::ATTR_ERRMODE => ERRMODE_EXCEPTION`. |
| **Motor de Reportes PDF** | FPDF 1.86 Nativo | `app/Services/AssetPdfService.php` y `app/ThirdParty/fpdf/`. |
| **Frontend UI & Estilos** | Vanilla CSS + Bootstrap 5.3 | `public/assets/css/style.css`, Google Fonts (Poppins), FontAwesome 6.4. |
| **Componentes Dinámicos** | DataTables 1.13.4 + SweetAlert2 | DataTables con procesamiento Server-Side para soportar miles de registros sin degradación de memoria. |
| **Escaneo de Códigos** | `html5-qrcode` 2.3.8 | Procesamiento en cliente para escaneo de códigos de barra y QR mediante cámara. |
| **Manejo de Dependencias** | Composer (en rama 2C/2D) | Dependencia local `chillerlan/php-qrcode` 5.0.5 para generación de QR offline. |

---

## 3. ESTRUCTURA COMPLETA DEL PROYECTO

```
c:\xampp\htdocs\invent/
├── .env / .env.example             # Configuración de BD y variables de entorno
├── .htaccess                       # Reescribe todas las peticiones hacia public/
├── composer.json / composer.lock   # Definición de dependencias Composer (rama 2C)
├── public/                         # DocumentRoot efectivo (único punto de acceso web)
│   ├── index.php                   # Front Controller (autoloader, sesión, bootstrap, routing)
│   └── assets/                     # Recursos estáticos
│       ├── css/                    # Estilos CSS personalizados (style.css)
│       ├── img/                    # Isotipo EPS RIOJA y gráficos estáticos
│       └── uploads/                # Fotografías de activos y archivos de códigos QR generados
│           ├── qrs/                # Archivos físicos PNG de códigos QR
│           └── .htaccess           # Protección contra ejecución de scripts (en rama 2C)
├── app/
│   ├── Config/
│   │   ├── Config.php              # Carga de .env, constantes globales, detección de URL base
│   │   └── Routes.php              # Definición de 96 rutas con métodos y permisos RBAC
│   ├── Core/                       # Micro-Framework del Sistema
│   │   ├── Controller.php          # Base controller (renderizado de vistas, autorización)
│   │   ├── Database.php            # Conexión Singleton PDO
│   │   ├── Env.php                 # Parser propio para archivo .env
│   │   ├── Middleware.php          # Contrato base de middlewares
│   │   ├── Model.php               # CRUD base, Soft Deletes y bitácora automática (audit_logs)
│   │   ├── Request.php             # Métodos HTTP, sanitización de entradas, captura JSON
│   │   ├── Response.php            # Respuestas JSON, redirecciones y encabezados HTTP
│   │   ├── Router.php              # Enrutador dinámico regex con soporte de parámetros `{id}`
│   │   ├── Session.php             # Gestión de sesiones nativas seguras y mensajes Flash
│   │   └── View.php                # Motor de vistas con inyección de layouts
│   ├── Middlewares/
│   │   ├── AuthMiddleware.php      # Verifica sesión activa, app_uid y expiración por inactividad
│   │   ├── CsrfMiddleware.php      # Verificación de token CSRF en peticiones POST
│   │   └── RoleMiddleware.php      # Verificación de permisos por rol (Super Admin bypass)
│   ├── Controllers/                # 17 Controladores de la aplicación
│   │   ├── AssetController.php     # Gestión de Bienes, Ficha PDF, Etiqueta, Exportación CSV
│   │   ├── InventoryController.php # Campañas de inventario, escaneo y verificación en campo
│   │   ├── ReportController.php    # Reportes analíticos y cruces estadísticos
│   │   ├── DashboardController.php # Estadísticas globales y gráficos
│   │   ├── AuthController.php      # Autenticación, control de intentos, logout
│   │   ├── UserController.php      # Mantenimiento de cuentas de usuario
│   │   ├── RoleController.php      # Matriz de permisos y perfiles
│   │   └── *CatalogsControllers*   # 10 controladores para mantenimiento de catálogos
│   ├── Models/                     # 16 Modelos de Datos correspondientes a tablas
│   ├── Services/
│   │   ├── AssetPdfService.php     # Generación de la Ficha Técnica oficial en PDF
│   │   └── QrService.php           # Lógica de aseguramiento y generación física de QR
│   ├── ThirdParty/fpdf/            # Biblioteca FPDF 1.86 embebida
│   └── Views/                      # 19 carpetas con vistas PHP
│       ├── layouts/                # Plantillas principales (`main.php` y `auth.php`)
│       ├── components/             # Menú lateral `sidebar.php`, navbar y modales comunes
│       ├── assets/                 # Listado y modal masivo de bienes (2,606 líneas)
│       ├── inventories/            # Pantalla de toma de inventario y padrón (1,610 líneas)
│       └── [módulos]/              # Vistas de catálogos, roles, usuarios y reportes
├── database/
│   ├── schema.sql                  # Volcado del esquema base de la BD
│   ├── migrations/                 # Migraciones SQL versionadas (001 Chatarra, 002 Varchar 255, 003 Permisos)
│   └── tools/                      # Scripts CLI de diagnóstico, corrección de mojibake y redacción
├── tests/                          # Suites de pruebas funcionales, seguridad y humo
│   ├── smoke.php                   # Smoke test con 43 endpoints verificados
│   ├── auth_test.php               # Pruebas de autenticación y sesiones
│   └── unique_edit_test.php        # Pruebas de validación de unicidad en ediciones
└── docs/                           # Documentación de auditoría, runbooks de despliegue y reportes
```

---

## 4. FLUJO DE VIDA DE UNA PETICIÓN (REQUEST LIFECYCLE)

1. **Recepción:** La petición HTTP/HTTPS ingresa a Apache (`/invent/...`). El archivo `.htaccess` raíz reescribe el tráfico hacia `public/index.php`.
2. **Inicialización (`public/index.php`):**
   - Se carga `app/Config/Config.php` que lee `.env`, establece la zona horaria `America/Lima`, define `BASE_URL` y variables de conexión a la BD.
   - Se registra el Autoloader PSR-4 para el namespace `App\`.
   - Se ejecuta `Session::init()`, asegurando cookies `HttpOnly`, `SameSite=Lax`, `use_strict_mode=1` y `use_only_cookies=1`.
   - Se carga `app/Config/Routes.php` y se instancia `Router`.
3. **Enrutamiento y Middlewares (`Router::dispatch()`):**
   - El enrutador analiza la URI y el método HTTP.
   - Aplica en cadena:
     1. **`AuthMiddleware`:** Valida que exista `user_id`, que pertenezca a la app (`app_uid = 'invent_patrimonio'`) y que no hayan transcurrido más de 45 minutos de inactividad.
     2. **`CsrfMiddleware`:** Si la petición es `POST`, valida el token contra la sesión usando `hash_equals()`.
     3. **`RoleMiddleware`:** Valida que el rol del usuario contenga los permisos exigidos por la ruta (el Super Administrador `role_id = 1` tiene bypass total).
4. **Controlador:**
   - Ejecuta validaciones de entrada (`Request::input`).
   - Interactúa con los Modelos (`Model::find`, `create`, `update`).
   - Cualquier operación de mutación genera de forma automática una entrada en `audit_logs` registrando usuario, IP, user-agent, acción y datos antes/después.
5. **Respuesta:**
   - Vistas HTML mediante `View::render('vista', $data, 'layout')`.
   - APIs AJAX mediante `Response::json()` con estructura uniforme `{status: 'success'|'error', message, data}`.

---

## 5. MÓDULOS PRINCIPALES Y FUNCIONAMIENTO

### 5.1 Módulo de Bienes Patrimoniales (`/bienes`)
* **Listado General:** Implementa DataTables con procesamiento del lado del servidor (`Asset::getDatatable`), permitiendo búsquedas instantáneas multicriterio (código patrimonial, denominación, marca, modelo, serie, custodio, oficina, grupo).
* **Modal Asistido de Registro y Edición:** Administra más de 60 campos organizados en pestañas temáticas:
  1. *Identificación:* Código patrimonial único, código anterior, número correlativo, grupo y subgrupo institucional.
  2. *Especificaciones Técnicas:* Denominación técnica (`type`), marca, modelo, serie, características y estado físico (*Bueno, Regular, Malo, Chatarra*).
  3. *Ubicación y Custodia:* Custodio responsable (DNI/Nombres), oficina/área orgánica, sede física y fuente de financiamiento.
  4. *Contabilidad y Valores:* Centro de costos, cuenta del activo (Cta 33), costo histórico, mejoras, valor en libros, valor residual y valor neto en Soles.
  5. *Depreciación:* Vida útil en años, porcentaje anual, centros de costo de depreciación, Cta 39 (Depreciación Acumulada), Cta 68 (Gasto) y fecha del último cálculo.
  6. *Regulación SUNASS:* Clase de activo SUNASS, tipo de servicio (Agua/Alcantarillado), modalidad de origen, tipo regulatorio y código SNT.
  7. *Ingreso y Bajas:* Fechas de adquisición y entrega, tipo y número de documento sustentatorio, fecha de baja y causal formal.
  8. *Multimedia:* Fotografía principal y galería de imágenes de soporte.
* **Ficha Técnica Oficial (PDF):** Documento formal de 2 páginas generado al vuelo con FPDF, incluyendo código QR, especificaciones completas, valores contables y acta de asignación de custodia con bloque de firmas.
* **Etiqueta Térmica (80x50mm):** Formato individual para impresoras de rollo continuo con código QR de lectura rápida y año de inventario.
* **Exportación CSV:** Descarga del padrón completo con 48 columnas y neutralización de inyección de fórmulas (`csvSafe`).

### 5.2 Módulo de Toma de Inventario Físico (`/inventario`)
* **Campañas Anuales:** Organización por año fiscal (`inventory_campaigns`, ej. 2026, 2027). Permite alternar la campaña activa desde la interfaz.
* **Flujo Operativo en Campo:**
  - El verificador escanea el código QR mediante la cámara web/smartphone o lector láser USB.
  - El sistema localiza el bien en milisegundos y muestra su ficha de contraste.
  - El verificador constata si el bien fue **Encontrado (1)** o **Faltante (0)**, su estado de conservación (*Bueno, Regular, Malo, Chatarra*), oficina y custodio real.
  - Permite capturar la fotografía del estado del bien directamente en campo (archivo o captura webcam base64).
  - Al confirmar, el sistema registra la verificación en `inventory_verifications`, actualiza el estado y ubicación del bien en `assets`, asegura físicamente el QR y permite abrir de inmediato la orden de impresión térmica de la etiqueta para pegarla en el bien físico.
* **Reversión de Verificaciones:** Permite reabrir un bien verificado y retornarlo a estado *Pendiente*.
* **Avance en Tiempo Real:** Contadores de porcentaje de avance, verificados, faltantes y distribución por estado físico.

### 5.3 Módulo de Reportes Analíticos (`/reports`)
* Filtros cruzados por oficina, custodio, estado de conservación, rango de fechas y búsqueda textual combinada.
* Estadísticas cuantitativas y desglose por centro de costos y situación patrimonial.

### 5.4 Catálogos Institucionales y Parámetros
* Mantenimiento de Grupos y Subgrupos (`/groups`).
* Custodios Responsables (`/responsibles`) con validación de DNI.
* Oficinas y Áreas (`/offices`).
* Fuentes de Financiamiento (`/funding-sources`).
* Locales y Sedes físicas (`/locations`).
* Centros de Costo (`/cost-centers`) con niveles COG, COE, CCP, CCA y cuentas de débito/crédito.
* Cuentas Contables (`/asset-accounts`) vinculadas a Cta 33, 39 y 68.
* Clases SUNASS (`/sunass-classes`).
* Causales de Baja Patrimonial (`/discharge-reasons`).

### 5.5 Seguridad, Usuarios y Roles
* Control de Acceso Basado en Roles (RBAC): Super Administrador (1), Inventariador (2), Consulta (3).
* Matriz granular de permisos (Bienes, Inventario, Reportes, Catálogos, Usuarios, Roles).
* Bloqueo preventivo de cuentas tras 5 intentos fallidos consecutivos por 10 minutos.

---

## 6. AUDITORÍA TÉCNICA: ERRORES, VULNERABILIDADES Y DEUDA ENCONTRADA

Tras la revisión exhaustiva del código fuente, la base de datos real `db_patrimonio`, la base de pruebas `db_patrimonio_test` y el historial de cambios, se detalla el diagnóstico exacto clasificado por naturaleza y severidad:

### 6.1 Discrepancia Crítica entre "Producción en `htdocs`" y "Ramas de Trabajo"
Existe un desfase arquitectónico fundamental en el repositorio:
* **Entorno en Producción (`C:\xampp\htdocs\invent`, rama `fix/diagnostico-2026-10`):**
  Apache sirve directamente esta carpeta contra la base de datos real. Tiene incorporada la **Fase 1** (que solucionó los errores fatales iniciales del sistema), pero **sigue conteniendo activas en vivo vulnerabilidades graves de XSS, corrupción de texto en ediciones, fuga de contraseñas a la bitácora y QR dependiente de internet**.
* **Entorno en Desarrollo (`C:\xampp\worktrees\invent-2ab`, rama `fix/diagnostico-2026-10-2c`):**
  Contiene las correcciones de Fase 2 (2A, 2B, 2C, 2D) con 13 suites de pruebas automatizadas en verde, pero **NO HA SIDO DESPLEGADA A PRODUCCIÓN**. Está a la espera de la ejecución de las 3 ventanas de despliegue documentadas en `docs/PAQUETE_DESPLIEGUE_2A2B.md`.

---

### 6.2 Errores Funcionales y Lógica de Negocio

#### 🔴 1. Aislamiento de Bienes por `created_by` deja ciego al rol Inventariador (§3.1 de auditoría)
- **Ubicación:** `app/Controllers/AssetController.php:42,53` y `app/Models/Asset.php:66,80`.
- **Causa:** En las consultas de listado y conteo, si el usuario no es Super Administrador (`role_id !== 1`), el sistema inyecta la cláusula SQL: `AND a.created_by = :user_id`.
- **Impacto Real:** En la base de datos real, **los 713 bienes activos tienen `created_by = NULL`** porque fueron importados masivamente desde Excel sin un usuario asociado. Por lo tanto, cuando un usuario con rol *Inventariador* (como el usuario de pruebas ID 2) inicia sesión, **la tabla de Bienes, el Dashboard y los Reportes muestran exactamente 0 de 713 bienes**. El personal de inventario no puede ver ni auditar ningún activo de la empresa.
- **Acción requerida:** Decidir si `created_by` debe eliminarse como filtro de visibilidad (permitiendo a todo usuario autorizado ver el catálogo general) o poblar `created_by` con un usuario administrador predeterminado.

#### 🔴 2. Ausencia del estado "Chatarra" en la tabla de Verificaciones de la BD real (§1.7)
- **Ubicación:** `inventory_verifications.asset_status` en `database/schema.sql:300`.
- **Problema:** En la tabla `assets`, la columna `asset_status` admite `ENUM('Bueno','Regular','Malo','Chatarra')`. Sin embargo, en la base de datos real, `inventory_verifications.asset_status` solo admite `ENUM('Bueno','Regular','Malo')`.
- **Impacto:** Debido a que el `sql_mode` del servidor no es estricto, cuando un operador verifica un bien en campo y selecciona "Chatarra", MariaDB guarda silenciosamente una cadena vacía `''` (código truncado sin error).
- **Estado:** La migración `001_verificaciones_estado_chatarra.sql` está creada pero **pendiente de aplicarse en la BD de producción**. Además, `InventoryCampaign::getCampaignStats()` omite contar bienes en estado "Chatarra" (HA-04).

#### 🟠 3. Fechas `0000-00-00` en activos dados de baja (HA-03)
- **Ubicación:** Bienes ID 153 (`030010114`) y 366 (`060050079`) en la tabla `assets`.
- **Problema:** Tienen `discharge_date = '0000-00-00'` y causal de baja `OB` (Obsolescencia). No existe ninguna fecha de baja válida en el sistema.
- **Impacto:** En el archivo CSV exportado se visualiza la fecha de baja como `30/11/-0001` (por error de parsing en PHP `strtotime`), y en el expediente PDF sale la misma fecha distorsionada. Además, bajo MySQL estricto (`NO_ZERO_DATE`), cualquier sentencia `ALTER TABLE assets` falla con el error `1292 Incorrect date value`.

#### 🟠 4. Denominaciones truncadas en la importación masiva (§1.9)
- **Ubicación:** 26 bienes en la tabla `assets` tienen descripciones con exactamente 50 caracteres (ej. `BOMBA SUMERGIBLE PARA AGUA RESIDUAL DE 1.5 HP C/`).
- **Causa:** La columna `assets.type` fue definida originalmente como `VARCHAR(50)`.
- **Estado:** La migración `002_assets_type_varchar255.sql` amplía el campo a 255 caracteres, pero aún no se ha ejecutado en la base de datos de producción, y los 26 registros ya truncados siguen incompletos en la base de datos.

#### 🟡 5. Falta de registro histórico de movimientos en la toma de inventario
- **Ubicación:** `InventoryController::ajaxVerify` en `app/Controllers/InventoryController.php:446-458`.
- **Problema:** Si el verificador en campo detecta que un bien cambió de oficina o de custodio responsable y lo actualiza, se modifica la tabla `assets` pero **no se inserta un registro en la tabla `movements`** (en la versión activa de `htdocs`).
- **Impacto:** Se pierde la trazabilidad administrativa de quién y cuándo se reasignó el activo en campo. Asimismo, al revertir una verificación con `ajaxRevert()`, la verificación se borra pero el bien queda con la nueva oficina y custodio sin historial.

---

### 6.3 Seguridad y Vulnerabilidades

#### 🔴 1. Corrupción silenciosa de datos al guardar por doble escape HTML (§2.6 / HA-09) — *ACTIVO EN PRODUCCIÓN*
- **Ubicación:** `app/Core/Request.php:96` (`Request::sanitize`).
- **Problema:** `Request::sanitize()` aplica de manera general `htmlspecialchars(trim($data), ENT_QUOTES, 'UTF-8')` sobre todas las entradas (GET, POST y JSON).
- **Impacto:** Cuando se guarda un registro legítimo que contiene comillas, caracteres `<>`, `>` o ampersands `&` (como centros de costo, nombres comerciales o fórmulas), el dato se almacena con entidades HTML (`&quot;`, `&amp;`). Al editar el registro y volver a guardar sin tocar ese campo, el sistema **vuelve a escapar las entidades ya escapadas**, convirtiéndolo en `&amp;quot;`. Esto corrompe de forma irreversible la base de datos cada vez que un usuario edita un registro existente.
- **Solución pendiente:** Desplegar el paquete 2B donde `sanitize()` únicamente aplica `trim()`, y ejecutar `database/tools/decode_entidades.php`.

#### 🔴 2. Exposición de hashes bcrypt de contraseñas en la bitácora pública (§2.5) — *ACTIVO EN PRODUCCIÓN*
- **Ubicación:** `app/Core/Model.php:185-189` (`Model::logActivity`).
- **Problema:** Al registrar cambios de cualquier tabla en `audit_logs`, se serializa mediante `json_encode` todo el registro antiguo y nuevo. En la tabla `users`, esto incluye la columna `password`.
- **Impacto:** En la base de datos real hay **33 registros de auditoría que contienen hashes de contraseñas bcrypt**. Cualquier usuario o reporte con acceso a la bitácora puede extraer estos hashes y someterlos a ataques de fuerza bruta offline.
- **Solución pendiente:** Desplegar la protección `Model::$hiddenInLog` de 2B y ejecutar `database/tools/redactar_password_bitacora.php` (Ventana 2).

#### 🟠 3. Múltiples puntos de inyección XSS (Cross-Site Scripting) (§5.1, §5.2) — *ACTIVO EN PRODUCCIÓN*
- **Ubicación:** `app/Views/layouts/main.php:148,158`, modales de búsqueda en `assets/index.php`, diálogos SweetAlert2 en catálogos y reportes.
- **Problema:** 
  1. Los mensajes Flash de sesión se imprimen directamente dentro del bloque `<script>` JS: `text: '<?= Session::getFlash('error') ?>'`.
  2. Más de 100 llamadas a `Swal.fire(titulo, texto, icono)` concatenan cadenas de datos sin función de escape.
  3. Modales y tablas emplean `.innerHTML` y `.html()` con variables provenientes de AJAX sin sanitizar en cliente.
- **Solución pendiente:** Desplegar el paquete 2A que introduce la función global `esc()` en el layout, codifica mensajes Flash con `json_encode(..., JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP)` y estandariza `Swal.fire({titleText, text, icon})`.

#### 🟠 4. Escalamiento de privilegios a través de permisos de roles (§2.2) — *ACTIVO EN PRODUCCIÓN*
- **Ubicación:** `app/Config/Routes.php:69-126` y `app/Controllers/RoleController.php:80-91`.
- **Problema:** Las rutas de administración de catálogos (Oficinas, Responsables, Grupos, Fuentes, Locales, etc.) exigen los permisos `ROLE_VIEW` y `ROLE_EDIT` debido a que no existían permisos propios para catálogos.
- **Impacto:** Si a un usuario operativo se le otorga acceso para gestionar custodios u oficinas, automáticamente se le confiere `ROLE_EDIT`, lo que le permite modificar la matriz de permisos de cualquier rol (incluido el suyo propio) y escalarse a Super Administrador.
- **Solución pendiente:** Desplegar la migración `003` (rama 2C) que independiza los permisos creando la familia `CATALOG_VIEW`, `CATALOG_CREATE`, `CATALOG_EDIT`, `CATALOG_DELETE`.

#### 🟠 5. Generación de códigos QR mediante servicio externo no cifrado (§2.9, §2.10) — *ACTIVO EN PRODUCCIÓN*
- **Ubicación:** `app/Services/QrService.php:67-90` y `app/Controllers/AssetController.php:727`.
- **Problema:** 
  1. El QR se solicita a un servicio web externo de terceros (`api.qrserver.com`) utilizando cURL con `CURLOPT_SSL_VERIFYPEER = false` y `CURLOPT_SSL_VERIFYHOST = false`.
  2. La imagen no se genera si el servidor pierde conexión a internet.
  3. El contenido del código QR generado codifica una URL interna local (`http://localhost:8080/invent/bienes/ficha/10`) en lugar de contener únicamente el **código patrimonial institucional** (`custom_code`).
- **Impacto:** Si un operador escanea la etiqueta en campo con un lector 2D físico, el lector envía la URL de desarrollo completa al sistema en vez del código del bien, haciendo fallar la búsqueda automática.
- **Solución pendiente:** Desplegar la solución local de la rama 2D basada en `chillerlan/php-qrcode` (Composer), la cual genera imágenes QR PNG localmente sin conexión y codifica exclusivamente el código del activo.

#### 🟡 6. Cierre de sesión por método GET y falta de regeneración de ID de sesión
- **Ubicación:** `app/Controllers/AuthController.php:131` y `app/Config/Routes.php:18`.
- **Problema:** `/logout` se atiende mediante HTTP GET sin token CSRF. Cualquier etiqueta `<img src="/invent/logout">` embebida puede forzar el cierre de sesión de un usuario. Además, al cerrar la sesión se realiza `Session::destroy()` y `Session::init()` sin llamar a `Session::regenerate()`.

#### 🟡 7. Enumeración de usuarios en la pantalla de inicio de sesión (§2.7)
- **Ubicación:** `app/Controllers/AuthController.php:55,122`.
- **Problema:** Si el usuario no existe, el sistema responde `"Credenciales de acceso incorrectas."`. Si el usuario sí existe pero la contraseña es errónea, responde `"Credenciales incorrectas. Le quedan N intentos."`. Esto permite a un atacante listar qué nombres de usuario existen en la institución. Además, no existe bloqueo por IP, permitiendo bloquear a usuarios legítimos tras 5 intentos intencionados.

#### 🟡 8. Carga de archivos sin validación MIME real (§2.8)
- **Ubicación:** `AssetController::uploadPhoto` y `InventoryController::ajaxVerify`.
- **Problema:** La validación de fotografías solo inspecciona la extensión (`jpg`, `png`, `webp`) mediante `pathinfo()`, sin verificar el MIME-type real con `finfo_file()` ni comprobar que el archivo sea una imagen válida con `getimagesize()`. Además, la carpeta pública de subidas no cuenta con un `.htaccess` que deshabilite la ejecución de scripts PHP.

---

### 6.4 Calidad de Datos (Data Quality)

#### 🟠 1. Corrupción de caracteres (Mojibake) en catálogos y bienes (HA-02)
- **Causa:** La importación de catálogos y bienes desde archivos Excel se realizó bajo tablas o conexiones mal configuradas, leyendo texto codificado en cp850/cp437 como si fuera latin1/cp1252.
- **Afectación en la BD:**
  - **45 celdas críticas en 44 registros** presentan caracteres dañados visibles (ej. `IMPULSIàN` en vez de `IMPULSIÓN`, `MOTOGUADA¥A` en vez de `MOTOGUADAÑA`, `Veh¡culos` en vez de `Vehículos`, `Auditor¡a` en vez de `Auditoría`).
  - **106 celdas** contienen el caracter invisible soft hyphen `U+00AD` en 7 valores de catálogo.
- **Estado:** Se encuentran desarrolladas las herramientas de saneamiento seguro `database/tools/corregir_mojibake.php` y `database/tools/corregir_u00ad.php` (con modo dry-run, respaldo obligatorio y capacidad de reversión mediante `run_id`). Están listas para ser aplicadas en la Ventana 3 tras la aprobación formal de la Oficina de Patrimonio.

#### 🟡 2. Datos contables desnormalizados sin integridad referencial (§3.6)
- **Ubicación:** Columnas `cost_center_code`, `cost_center_desc`, `asset_account`, `asset_account_desc`, `sunass_class`, `sunass_class_desc` en la tabla `assets`.
- **Problema:** En lugar de almacenar claves foráneas (`FOREIGN KEY`) hacia las tablas `cost_centers`, `asset_accounts` y `sunass_classes`, el sistema copia los textos como cadenas planas.
- **Impacto:** Si un centro de costo o cuenta contable es renombrado o corregido en su respectivo catálogo maestro, los bienes históricos mantienen la descripción antigua desactualizada.

#### 🟡 3. Descripciones truncadas en Centros de Costo y Cuentas (HA-08, HA-20)
- **Ubicación:** 9 registros de `cost_centers.debit_account_desc` y 38 registros de `assets.asset_account_desc` miden exactamente 40 caracteres (ej. `Log¡stica (Adquisici¢n de bienes, vigila`). Provienen de cortes previos en el archivo Excel origen.

---

### 6.5 Infraestructura y Entorno Operativo

1. **Directorio Publicado (`DocumentRoot`):**
   Apache está configurado con `DocumentRoot` apuntando a la raíz del proyecto `C:\xampp\htdocs\invent` en vez de apuntar a `C:\xampp\htdocs\invent\public`. La seguridad reposa exclusivamente en la reescritura del archivo `.htaccess`.
2. **Credenciales por Defecto de Base de Datos:**
   El archivo `.env` en producción utiliza el usuario `root` de MariaDB sin contraseña (`DB_PASS=`), y el entorno está en `APP_ENV=development`. Si ocurre una excepción no controlada, se imprimen trazas del sistema y consultas SQL con datos sensibles.
3. **Dependencia Total de Conexión a Internet (CDNs Externas, HA-18):**
   Todos los recursos frontend clave (Bootstrap, FontAwesome, DataTables, SweetAlert2, jQuery y `html5-qrcode`) se cargan desde CDNs públicas externas. Si el equipo del usuario o el servidor se encuentran en una sede remota sin acceso a internet, la interfaz pierde estilos, scripts y la cámara no puede inicializarse.

---

## 7. MATRIZ DE ESTADO DE LOS HALLAZGOS DE AUDITORÍA

| Ref | Hallazgo | Severidad | Estado en Producción (`htdocs`) | Estado en Rama Trabajo (`2ab/2c`) |
|---|---|---|---|---|
| **§1.1** | Error fatal al exportar bienes a CSV | 🔴 Crítica | ✅ **Corregido (Fase 1)** | ✅ Corregido |
| **§1.2** | Error fatal al crear nueva campaña anual | 🔴 Crítica | ✅ **Corregido (Fase 1)** | ✅ Corregido |
| **§1.3** | Error SQL HY093 en búsqueda de reportes | 🔴 Crítica | ✅ **Corregido (Fase 1)** | ✅ Corregido |
| **§1.4** | Error SQL al eliminar centro de costo | 🔴 Crítica | ✅ **Corregido (Fase 1)** | ✅ Corregido |
| **§1.5** | Error SQL al eliminar cuenta del activo | 🔴 Crítica | ✅ **Corregido (Fase 1)** | ✅ Corregido |
| **§1.6** | Bitácora de inventario perdida (JSON inválido) | 🔴 Crítica | ✅ **Corregido (Fase 1)** | ✅ Corregido |
| **§1.7** | Estado "Chatarra" ausente en verificaciones | 🔴 Crítica | ⚠️ Código listo, migración 001 **pendiente en BD real** | ✅ Probado en copia |
| **§1.8** | Re-registro de código dado de baja lanza error SQL | 🔴 Crítica | ✅ **Corregido (Fase 1)** | ✅ Corregido |
| **§1.9** | Denominaciones truncadas a 50 caracteres | 🟠 Alta | ⚠️ Migración 002 **pendiente en BD real** | ✅ Probado en copia |
| **§2.1** | Usuarios desactivados (`status=0`) inician sesión | 🔴 Crítica | ✅ **Corregido (Fase 1)** | ✅ Corregido |
| **§2.2** | Escalamiento de privilegios con `ROLE_EDIT` | 🔴 Crítica | ❌ **Abierto / Vulnerable** | ✅ Corregido en 2C (migración 003) |
| **§2.3** | Fijación de sesión y cookie insegura | 🟠 Alta | ✅ **Corregido (Fase 1)** | ✅ Corregido |
| **§2.4** | Permisos congelados en sesión por 45 min | 🟠 Alta | ❌ **Abierto / Vulnerable** | ✅ Corregido en 2C |
| **§2.5** | Hashes bcrypt grabados en `audit_logs` | 🟠 Alta | ❌ **Abierto (33 hashes expuestos)** | ✅ Corregido en 2B + script redactor |
| **§2.6** | Corrupción de texto por doble escape HTML | 🟠 Alta | ❌ **Abierto / Corrompe datos al editar** | ✅ Corregido en 2B + decodificador |
| **§2.7** | Enumeración de usuarios en login | 🟡 Media | ❌ **Abierto** | ✅ Corregido en 2C (mensaje genérico) |
| **§2.8** | Subida de fotos sin validación MIME real | 🟠 Alta | ❌ **Abierto (solo valida extensión)** | ✅ Corregido en 2C |
| **§2.9** | Generación de QR en API externa no segura | 🟠 Alta | ❌ **Abierto (falla sin internet, SSL off)** | ✅ Corregido en 2D (Composer local) |
| **§2.10** | QR contiene URL en vez de código patrimonial | 🟡 Media | ❌ **Abierto** | ✅ Corregido en 2D (código patrimonial) |
| **§2.11** | Logout por GET sin CSRF / Cabeceras HTTP | 🟡 Media | ❌ **Abierto** | ✅ Corregido en 2C |
| **§2.12** | Exposición de errores (`APP_ENV=development`) | 🟡 Media | ❌ **Abierto** | ✅ ErrorHandler global en 2C |
| **§3.1** | Visibilidad por `created_by` oculta los 713 bienes | 🔴 Crítica | ❌ **Abierto (Inventariador ve 0 bienes)** | ⚠️ Pendiente decisión de negocio |
| **§3.2** | Tomas de inventario sin movimientos ni transacciones | 🟠 Alta | ❌ **Abierto** | ✅ Corregido en 2C |
| **§3.4** | Alta de bienes sin transacciones SQL | 🟡 Media | ❌ **Abierto** | ✅ Corregido en 2C |
| **§4.16** | Fórmulas maliciosas en CSV exportado | 🟡 Media | ✅ **Corregido (Fase 1)** | ✅ Corregido |
| **HA-02** | Texto con mojibake (45 celdas dañadas) | 🟠 Alta | ❌ **Abierto en datos** | ✅ Herramientas listas para Ventana 3 |
| **HA-03** | Fechas `0000-00-00` en bajas patrimoniales | 🟡 Media | ❌ **Abierto en datos** | ✅ Identificado (Bienes 153 y 366) |

---

## 8. PLAN DE ACCIÓN Y RECOMENDACIONES PRIORIZADAS

Para llevar el sistema a un estado 100% confiable, seguro y listo para auditorías formales (OCI / Contraloría / SUNASS), se debe seguir la siguiente secuencia estructurada:

### Prioridad 1: Despliegue Inmediato de la Ventana 1 (Paquete 2A + 2B)
* **Objetivo:** Eliminar de inmediato la corrupción de datos en ediciones (§2.6) y el almacenamiento de contraseñas en auditoría (§2.5).
* **Pasos:**
  1. Realizar respaldo completo de la base de datos real con `mysqldump`.
  2. Ejecutar las migraciones SQL `database/migrations/001_verificaciones_estado_chatarra.sql` y `002_assets_type_varchar255.sql`.
  3. Ejecutar el merge de la entrega 2A+2B sobre la rama activa de `htdocs`.
  4. Ejecutar el script `database/tools/decode_entidades.php` para limpiar los textos afectados en producción.

### Prioridad 2: Ventana 2 de Seguridad y Auditoría
* **Objetivo:** Cumplimiento de normativas de protección de datos y bitácora limpia.
* **Pasos:**
  1. Ejecutar `database/tools/redactar_password_bitacora.php` con confirmación explícita para eliminar los 33 hashes bcrypt expuestos en `audit_logs`.
  2. Forzar la rotación obligatoria de contraseñas de los usuarios institucionales activos (`admin` y `123456789`).

### Prioridad 3: Despliegue de la Rama 2C y 2D
* **Objetivo:** Independizar permisos de catálogos, asegurar la subida de imágenes y adoptar la generación de códigos QR de forma autónoma.
* **Pasos:**
  1. Aplicar la migración `003_catalog_permissions.sql` para crear los permisos `CATALOG_*`.
  2. Instalar y versionar `vendor/` con la librería local `chillerlan/php-qrcode`.
  3. Desplegar los cambios que incorporan transacciones SQL en altas y verificaciones, validación MIME con `finfo` y cabeceras de seguridad HTTP.

### Prioridad 4: Decisión de Negocio sobre el Aislamiento de Bienes (§3.1)
* **Decisión Requerida:** La regla actual oculta los bienes si el usuario no los creó. Se debe autorizar la modificación en `AssetController` y `Asset::getDatatable` para que los usuarios con rol *Inventariador* puedan listar y buscar todos los bienes activos de la empresa sin restricción de `created_by`.

### Prioridad 5: Ventana 3 de Saneamiento de Datos (Patrimonio)
* **Objetivo:** Restaurar la integridad estética y ortográfica de los catálogos y bienes.
* **Pasos:**
  1. Ejecutar `database/tools/corregir_mojibake.php` sobre la base de datos real para corregir las 45 celdas con caracteres alterados.
  2. Regularizar con el área contable los 2 bienes con fecha de baja `0000-00-00` (Bienes 153 y 366).
  3. Reimportar desde el Excel oficial las 26 denominaciones que habían sido cortadas a 50 caracteres.

### Prioridad 6: Endurecimiento de la Infraestructura (Hardening)
1. Cambiar en `.env` la directiva `APP_ENV=production` para suprimir la visualización de errores detallados en pantalla.
2. Asignar contraseña segura al usuario `root` de MariaDB o crear un usuario exclusivo con mínimos privilegios (`invent_app`).
3. Descargar las dependencias frontend (Bootstrap, FontAwesome, DataTables, jQuery, SweetAlert2, html5-qrcode) a la carpeta local `public/assets/vendor/` para garantizar la operatividad del sistema en redes cerradas o sin internet.
4. Ajustar el virtual host de Apache para que `DocumentRoot` apunte estrictamente a `c:\xampp\htdocs\invent\public`.

---
*Fin del Resumen Técnico Integral — Sistema de Control Patrimonial EPS RIOJA S.A.*
