# FASE 16 · VALIDACIÓN INTEGRAL Y PREPARACIÓN PARA PRODUCCIÓN

- Fecha: 2026-10-09 · Rama `fix/diagnostico-2026-10` · **sin commit ni push**.
- **Esta fase no modificó código de la aplicación ni la base de datos.**

## 1. Resumen ejecutivo

**Resultado de la validación (Fases 1 a 15): sin defectos que impidan el uso.**
- **Suite automatizada: 955 OK y 6 fallas.** Las 6 son las cabeceras de `errors_test`, que **se confirmaron como problema del entorno de pruebas**, con evidencia (§5). En Apache las cabeceras están presentes.
- **Apache:**
  - no hay respuestas 5xx ni errores PHP o SQL de INVENT desde el 07/10;
  - los archivos internos no se exponen;
  - el control de acceso funciona;
  - los recursos JS y CSS cargan.
- **Base real:** idéntica al inicio de la fase en estructura, datos físicos e historial operativo.
- **Respaldos:** se comprobó la restauración de un respaldo real.

**Quedan requisitos externos de configuración del servidor productivo** (§9). No son defectos de la aplicación.

**Dictamen: APROBADO PARA PRODUCCIÓN, condicionado a completar esos requisitos externos.**

## 2. Módulos y flujos validados

| Módulo | Cómo se validó | Resultado |
|---|---|---|
| Autenticación y sesión | `auth_test` (24), `users_test` (22). Apache: cookies y redirecciones | Inicio y cierre de sesión (sólo por POST), usuario desactivado, credenciales incorrectas con mensaje uniforme, bloqueo automático y manual, regeneración del id de sesión al entrar y salir, `use_strict_mode`, `use_only_cookies`, HttpOnly, SameSite=Lax. Re-hash de contraseñas heredadas: OK |
| Autorización | `authz_test` (19), `fase12` (rol con sólo ASSET_VIEW). Apache: rutas protegidas → 302 al inicio de sesión; POST sin sesión → 302 | Permisos por rol, cambios de rol que rigen de inmediato, protección del rol 1: OK |
| CSRF | `fase11`, `fase12`, `fase15`, `fase8`, `smoke` | Sin token → 403 y nada cambia: OK |
| Bienes: listado, búsqueda, alta, edición, detalle | `asset_module` (85), `asset_save` (38), `unique_edit` (19), `fase11` (38), `fase12` (24) | Código patrimonial único e inmutable; vacíos que se conservan; transacciones; validación de servidor: OK |
| Fotos, QR, ficha PDF, exportación | `upload_test` (20), `asset_module`, `fase12`, `fase11` | Validación de imágenes, foto principal y evidencias separadas, QR con el código, PDF, CSV: OK |
| Estados de conservación | `fase15_unificacion` (23), `fase15_estado_conservacion` (35) | Registro, edición e inventario con **las mismas cinco opciones**: BUEN ESTADO, PARA REPARACION, MAL ESTADO, PARA BAJA, REGULAR. Sin NUEVO, BUENO, MALO ni paréntesis. Valores guardados de siempre: OK |
| Motivo de PARA BAJA | `fase15_inventario` (25), `fase15_*` | Selector condicional desde `discharge_reasons`; obligatorio al quedar «hallado» PARA BAJA; rechazo de motivos inexistentes o inactivos; guardado en `condition_reason_id`; `archive_reason_id` independiente; sin baja, archivo ni movimientos: OK |
| Inventario físico | `inventory_campaign` (76), `inventory` (32), `fase10` (35), `fase15_inventario` | Campañas, verificación hallado/faltante, datos constatados, evidencias, concurrencia (409), estadísticas, cierre y su historial, restricciones de la campaña cerrada: OK |
| Movimientos, baja, archivo, reactivación | `movement_history` (54), `fase8` (88), `fase10`, `fase12` | Trazabilidad, datos antes/después, movimientos sólo de inserción (triggers), motivos de baja: OK |
| Reportes y dashboard | `report_test` (85), `dashboard_test` (63), `fase9` (50), `fase15_unificacion` | Filtros (fechas, usuario, campaña), paginación, totales, CSV y PDF, indicadores. Conteos por estado iguales a los de la base: OK |
| Catálogos y administración | `catalog_validation` (25), `smoke` (34), `authz`, `users` | Oficinas, responsables, ubicaciones, categorías, motivos de baja, usuarios y roles: OK. Las 7 APIs administrativas retiradas → 404; las 8 tablas eliminadas no existen |
| Integridad de esquema | `db_integrity_test` (33) y consultas de la §7 | FK, índices y tipos esperados, en la copia y en la real: OK |

**Pantallas renderizadas** (contra la copia, con el enrutador real): `/`, `/bienes`, `/inventario`, `/reports`, `/offices`, `/responsibles`, `/locations`, `/asset-categories`, `/discharge-reasons`, `/users` y `/roles`. Las 11 se generan completas **sin advertencias PHP ni errores SQL**.

## 3. Pruebas ejecutadas y resultados

**Suite completa** (2026-10-09 10:32), **ejecutada** en esta fase: **955 OK y 6 fallas**.

| Prueba | OK | Falla | Prueba | OK | Falla |
|---|---|---|---|---|---|
| asset_module | 85 | 0 | fase8_model | 88 | 0 |
| asset_save | 38 | 0 | fase9_conciliacion | 50 | 0 |
| auth | 24 | 0 | fase10_ajuste | 35 | 0 |
| authz | 19 | 0 | fase11_modelo_fisico | 38 | 0 |
| catalog_validation | 25 | 0 | fase12_consolidacion | 24 | 0 |
| dashboard | 63 | 0 | fase15_estado_conservacion | 35 | 0 |
| db_integrity | 33 | 0 | fase15_inventario | 25 | 0 |
| errors | 8 | 6\* | fase15_unificacion | 23 | 0 |
| inventory_campaign | 76 | 0 | movement_history | 54 | 0 |
| inventory | 32 | 0 | report | 85 | 0 |
| unique_edit | 19 | 0 | upload | 20 | 0 |
| users | 22 | 0 | smoke | 34 | 0 |

\* Ver la §5.

**Cobertura de las fases pedidas:**
- Fases 13 y 14: `catalog_validation` (404 de las APIs retiradas y tablas inexistentes), `fase10` (estado final de la FK del archivo), `db_integrity` y la revisión estática de la §7.
- Fases 12 y 15: sus propias pruebas.

**No se añadieron pruebas:** las existentes cubren todos los flujos pedidos.

**Tipo de comprobación:**
- **Automatizadas:** la suite (contra `db_patrimonio_test`, con el enrutador y los controladores reales) y las comprobaciones HTTP sobre Apache de la §6.
- **Manuales en navegador:** **no se ejecutaron**. No se dispone de credenciales reales, y un inicio de sesión en Apache escribiría en la auditoría de la base real.

## 4. Errores corregidos

**Ninguno en esta fase.** No se reprodujo ningún defecto de la aplicación.

Dos alertas surgieron durante la validación y **no** eran defectos:
1. `style.css` respondía 404 en la comprobación de recursos. La URL se había generado desde la consola, sin el puerto 8080. En Apache responde **200** en ambas rutas (`/invent/assets/css/style.css` y `/invent/public/assets/css/style.css`).
2. El `error_log` configurado en `php.ini` (`C:\xampp\php\logs\php_error_log`) apunta a una carpeta **que no existe**. PHP registra entonces en el `error.log` de Apache, así que **los errores no se pierden**. El último error de INVENT allí es del 01/10 (antes de la remediación); desde el 07/10 hay 0. Ajustarlo es un requisito de configuración (§9).

## 5. Fallos conocidos del entorno confirmados

Las 6 fallas de `errors_test` son X-Frame-Options, X-Content-Type-Options, Referrer-Policy, CSP `frame-ancestors`, Permissions-Policy y la ausencia de X-Powered-By.

**Causa exacta** (corrige la explicación de fases anteriores, que la atribuía a que `php -S` no aplica `.htaccess`):
- Esas cabeceras las envía **PHP** (`app/Core/SecurityHeaders.php`, llamado en `public/index.php`), no `.htaccess`.
- La prueba levanta `php -S` con `tests/servidor/router.php`. Ese enrutador **se niega a servir** si el `.env` del árbol no apunta a `db_patrimonio_test`; es una salvaguarda para no tocar la base real.
- En `htdocs` el `.env` apunta a `db_patrimonio`, por lo que el enrutador responde su propia página **503**: «ABORTADO: el .env de C:/xampp/htdocs/invent no apunta a db_patrimonio_test».
- La prueba recibe esa respuesta y no llega a la aplicación. Se reprodujo manualmente.

**Evidencia en Apache** (`curl -D -`): las 5 cabeceras presentes y **sin X-Powered-By** en todas las respuestas comprobadas.

| Ruta | Estado | Cabeceras |
|---|---|---|
| `/login` | 200 | 5/5 |
| `/bienes` | 302 | 5/5 |
| `/groups` | 404 | 5/5 |
| `/api/bienes/datatable` | 302 | 5/5 |
| `/api/dashboard/padron` | 302 | 5/5 |
| `/reports/csv/bienes` | 302 | 5/5 |

**Conclusión:** son **exclusivamente** del entorno de pruebas. No se modificó la expectativa de la prueba.

## 6. Comprobaciones en Apache (`http://localhost:8080/invent/`)

| Comprobación | Resultado |
|---|---|
| Respuestas 5xx (registro de acceso, 07–09/10) | **0**. Hubo 275 respuestas 200, 54 de 302, 4 de 403 y 23 de 404 (sondeos de esta fase y rutas retiradas) |
| Errores PHP o SQL de INVENT en `error.log` (07–09/10) | **0** |
| Uso real después de las Fases 14 y 15 (usuarios en el navegador, desde las 09:18) | Inventario (`/inventario`, `buscar-bien`, `datatable`), bienes (`datatable`, detalle, historial) y reportes (bienes, movimientos, inventario, bajas): **todo 200** |
| Control de acceso sin sesión | `/bienes`, las APIs y el CSV → 302 al inicio de sesión; un POST de alta sin sesión → 302 |
| Rutas retiradas (Fase 13) | `/groups`, `/api/cost-centers/lookup` → 404 |
| Exposición de archivos internos | `.env`, `.env.example`, `.git/config`, `app/Config/*.php`, `database/schema.sql`, migraciones, `tests/`, `docs/`, `*.xlsx`, `*.py`, `scratch/`, salidas de herramientas → **404**. `.htaccess` → 403. Listado de `assets/uploads/` y `qrs/` → **403** |
| Carpeta de subidas | `.htaccess` con `php_flag engine off`, sin manejadores PHP/CGI y `Require all denied` para scripts |
| Cookie de sesión | `HttpOnly; SameSite=Lax`; `Secure` automático bajo HTTPS |
| Recursos JS y CSS de las 11 pantallas | Locales: 200. CDN: jsdelivr (Bootstrap, SweetAlert2, Chart.js), cdnjs (Font Awesome), datatables.net, code.jquery.com y unpkg (html5-qrcode) → **200** |

## 7. Integridad de los datos

**Instantánea de la base real al inicio (10:30) y al final (10:35) de la fase: idéntica.**
- **Esquema:** 16 tablas, 177 columnas, 38 FK y 88 índices (mismos hashes); triggers `trg_movements_sin_update` y `trg_movements_sin_delete`.
- **Bienes:** 720, con 720 códigos distintos y el hash de todas sus columnas físicas igual.
  - Condiciones: Bueno 506 · Regular 99 · Malo 74 · Para Reparación 2 · Para Baja 39.
  - Estados: ACTIVO 713 · DADO DE BAJA 7.
  - Ubicaciones: **RIOJA 615** y **98 vacías**; oficina vacía 124; responsable vacío 4.
- **Fotos y QR:** 1 foto principal y 24 QR.
- **Inventario:** 1 campaña (2026, abierta), 0 verificaciones, 0 evidencias.
- **Movimientos:** 10.
- **Auditoría:** hasta el id 725.
- **Usuarios, roles y permisos:** 2 usuarios, 3 roles, 29 permisos y 48 asignaciones.
- **Catálogos:** 6 motivos de baja, 7 categorías, 28 oficinas, 33 responsables y 3 ubicaciones.
- **Motivos:** 0 bienes con `condition_reason_id` o `archive_reason_id`.

**Dependencias de las estructuras eliminadas en la Fase 14:** 0 referencias en `app/` a las 8 tablas y las 37 columnas eliminadas.

No se ejecutaron migraciones, actualizaciones masivas, importaciones ni conciliaciones. **No se modificó ni revirtió ninguna operación de usuarios reales.** Los cambios de responsables del 09/10 (09:08–09:17, usuario 1) son legítimos y se conservan.

## 8. Estado de la seguridad

**Vigentes y comprobados:**
- CSRF;
- sesiones endurecidas (regeneración, modo estricto, sólo cookies, HttpOnly, SameSite, Secure con HTTPS, tiempo de inactividad de 45 minutos);
- bloqueo por intentos;
- permisos por ruta y revalidados en cada petición;
- consultas preparadas y escape de salida (pruebas XSS en catálogos y motivos);
- cabeceras de seguridad;
- errores sin detalle al cliente (`display_errors` en 0 salvo `APP_DEBUG=1`, que no está definido; el detalle va al log con una referencia);
- auditoría de las operaciones;
- subidas validadas por contenido y no ejecutables;
- archivos internos no expuestos;
- historial de movimientos sólo de inserción.

## 9. Requisitos pendientes para producción (externos a la aplicación)

No se modificaron porque son configuración del servidor o del despliegue (alcance §8):

1. **Base de datos:** el `.env` usa `root` **sin contraseña** (XAMPP local). Crear un usuario dedicado con contraseña y permisos mínimos (SELECT, INSERT, UPDATE, DELETE sobre `db_patrimonio`) y actualizar el `.env`.
2. **HTTPS** en el servidor productivo. La cookie de sesión pasa a `Secure` automáticamente.
3. **`php.ini`:**
   - `display_errors=Off` (hoy `On` de forma global; la aplicación lo apaga en tiempo de ejecución, pero no cubre errores de arranque);
   - `error_log` a una carpeta existente (hoy `C:\xampp\php\logs`, que no existe).
4. **Apache:** `ServerTokens Prod` y `ServerSignature Off`. Hoy la cabecera `Server` muestra `Apache/2.4.58 (Win64) OpenSSL/3.1.3 PHP/8.2.12`.
5. **`.env`:** `APP_ENV=production` y `APP_DEBUG` sin definir.
6. **Respaldos periódicos programados:**
   - de la base de datos (`mysqldump --single-transaction --routines --triggers --events`);
   - **y de `public/assets/uploads/`**, porque fotografías y QR son archivos que no están en la base de datos;
   - con copia fuera del servidor.

   La **restauración se comprobó** en esta fase: el respaldo `db_patrimonio_pre_fase15_20261009_094450.sql` (SHA-256 verificado) se restauró en una base temporal con 16 tablas y datos físicos idénticos a la real. La base temporal se eliminó después.
7. **Librerías por CDN** (Bootstrap, jQuery, DataTables, SweetAlert2, Chart.js, Font Awesome, html5-qrcode): los navegadores de los usuarios necesitan acceso a esos dominios, o hay que alojar las librerías en el servidor.
8. **Archivos de trabajo en la carpeta del sitio**: los Excel con datos patrimoniales, `import_all_catalogos_2.py` (con credenciales embebidas), `scratch/`, `docs/` y `database/tools/salida/` **no son accesibles por web** (comprobado), pero conviene no desplegarlos en el servidor productivo o restringir su acceso en el sistema de archivos.
9. **Cookie de sesión compartida:** la aplicación usa la cookie `PHPSESSID` con ruta `/` en el mismo host que otra aplicación (`sgdi`). En producción, publicar INVENT en su propio host o virtual host para que no comparta la cookie de sesión.
10. **Validación manual en navegador** con usuarios reales: no se ejecutó en esta fase. En particular, la lectura de QR con cámara no es automatizable. Lista de verificación: `docs/CHECKLIST_NAVEGADOR.md`.

## 10. Dictamen final

**APROBADO PARA PRODUCCIÓN**, condicionado a completar los requisitos externos de la §9, especialmente los puntos 1 a 6, antes de la puesta en servicio.

**Base del dictamen:**
- Los flujos críticos funcionan: 955 pruebas automatizadas correctas.
- Las únicas 6 fallas están demostradas como del entorno de pruebas, y las cabeceras están presentes en Apache.
- Los estados de conservación y los motivos de baja son uniformes y persisten correctamente.
- Las operaciones de inventario, movimientos, bajas y archivamientos conservan su lógica.
- Reportes y dashboard coinciden con la base.
- No hay dependencias de las estructuras eliminadas.
- Apache no registra errores, y el uso real posterior a los cambios respondió sin fallas.
- Los datos físicos y el historial operativo están íntegros.
- La restauración de respaldos está comprobada.
