# INVENT — Preparación final para Hostinger (2026-10-15)

**Resultado:** quedan preparados y verificados localmente los SQL definitivos (sin campañas ni asignaciones), el paquete de archivos para Hostinger y el procedimiento de instalación. **No se desplegó nada ni se tocó el servidor remoto.**

Lo que depende de hPanel (dominio, SSL, «Forzar HTTPS», PHP, privilegios de base de datos y disparadores) queda documentado como pendiente de comprobar allí. **No se afirma que el dominio apunte a Hostinger ni que el certificado esté instalado:** no se verificó.

## 1. Punto de partida

- **Entregables del 15/10 (`…085045`):** existían y los **6 hashes coincidieron** con `SHA256SUMS_produccion_20261015_085045.txt`. No había archivos más recientes.
- **Respaldo verificable previo** (`C:\respaldos\patrimonio\`, con `SHA256SUMS_20261015_100926_antes_hostinger.txt`):
  - `db_patrimonio_produccion_20261015_100926_antes_hostinger.sql`, que restaurado en `db_patrimonio_antes_hostinger_test` dio las 22 tablas idénticas;
  - `preparar_produccion_20261015_100926_antes_hostinger.php`;
  - `PREPARACION_PRODUCCION_20261015_100926_antes_hostinger.md`.
- **Origen de los datos:** el respaldo esencial `db_patrimonio_esencial_20261015_084954_*`. `db_patrimonio` no cambió desde que se generó (mismo `CHECKSUM`).

## 2. SQL definitivo de producción

**Cambio en `database/tools/preparar_produccion.php`:** la campaña «Inventario Físico Anual 2026» pasa a `CAMPANAS_PRUEBA`, es decir, a las campañas que **no se cargan**. Su estado es ahora «retirada de la carga inicial»; sigue en los respaldos. El script comprueba que nada depende de ella y se detiene si aparece una campaña sin clasificar.

**Base reconstruida:** `db_patrimonio_produccion`, desde cero, con 014 y 015 aplicadas una vez cada una. **28/28** comprobaciones:

- 713 bienes idénticos columna por columna;
- 0 huérfanos;
- sólo el administrador;
- **0 campañas**;
- verificaciones conservadas (0).

**Restauración en una base vacía** (`db_patrimonio_hostinger_test`): **30/30**.

| Comprobación | Resultado |
|---|---|
| Tablas | 22 tablas con el mismo `CHECKSUM` que `db_patrimonio_produccion` |
| Bienes | **713**, idénticos columna por columna a los aprobados de `db_patrimonio`; 713 códigos idénticos y únicos |
| Claves foráneas | 58 restricciones (59 columnas), **0 huérfanos** |
| Disparadores y CHECK | 7 disparadores y 10 CHECK |
| Usuarios | **Uno solo:** `admin`, id 1, rol 1, activo. Contraseña almacenada idéntica a la original (bcrypt) |
| Permisos | El rol 1 tiene los 29 permisos (crear campañas, asignar, gestionar usuarios). El rol Inventariador tiene `INVENTORY_EDIT`, para crear responsables |
| Maestros | 28 oficinas, 1 ubicación, 30 responsables, 7 categorías, 6 motivos de baja, 3 roles, 29 permisos y 48 relaciones rol-permiso |
| **Tablas operativas vacías**, que existen en el esquema | `inventory_campaigns`, `inventory_campaign_assignments`, `inventory_campaign_assignment_assets`, `mobile_devices`, `mobile_api_tokens`, `inventory_verifications`, `inventory_verification_history`, `mobile_sync_operations`, `mobile_sync_photos`, `asset_photos` y `movements` |
| Auditoría | Sólo la conciliación AVALON (603) |
| Datos de demostración | No quedan bienes, ubicaciones ni responsables de demostración |
| **Migraciones 014 y 015** | Representadas completas: `MobileSchema` = READY. Al volver a ejecutarlas, se **niegan** («ya aplicada»): no se duplican |

**Orden de dependencias** (padres antes que hijos). Los SQL usan `FOREIGN_KEY_CHECKS=0`; este orden sólo sirve para importaciones manuales:

asset_categories → discharge_reasons → offices → permissions → roles → locations → responsibles → role_permissions → users → assets → audit_logs → inventory_campaigns → mobile_devices → asset_photos → inventory_campaign_assignments → inventory_verification_history → inventory_verifications → mobile_api_tokens → mobile_sync_operations → movements → inventory_campaign_assignment_assets → mobile_sync_photos.

**AUTO_INCREMENT:** la estructura conserva el valor de `inventory_campaigns` (la primera campaña de producción tendrá id 2). No afecta al funcionamiento.

## 3. Cambios en la aplicación para Hostinger y su seguridad

| Archivo | Cambio | Motivo |
|---|---|---|
| `app/Core/Https.php` (nuevo) | Detección de HTTPS sin confiar en `X-Forwarded-Proto` salvo `TRUST_PROXY=1`. `FORCE_HTTPS=1` redirige GET y HEAD a HTTPS (301) y rechaza otros métodos. `HSTS_MAX_AGE` es opcional | HTTPS controlado desde el `.env`, activable sólo cuando el certificado esté verificado |
| `public/index.php` | Llama a `Https::enforce()` antes de procesar la petición | Ídem |
| `app/Services/Mobile/MobileApi.php`, `MobileAuthMiddleware.php`, `MobileAuthController.php` | **Con `APP_ENV=production`, la API móvil sólo atiende por HTTPS** (403 `HTTPS_REQUIRED`). Se comprueba antes de leer credenciales o tokens | Antes no había ninguna comprobación: la API habría aceptado contraseñas y tokens por HTTP |
| `app/Core/Session.php` | La cookie de sesión lleva `Secure` según `Https::isSecure()` (antes confiaba en `X-Forwarded-Proto`) | Un cliente no puede aparentar HTTPS |
| `app/Config/Config.php` | Con `public_html`, la URL base se calcula desde la raíz (no `/invent`). Nuevo `ERROR_LOG` (registro privado, ruta relativa a la carpeta privada) | Dominio en la raíz y errores fuera de la web |
| `app/Core/Request.php` | La ruta base sale de la carpeta del front controller, quitando sólo un `/public` final | Funciona en la raíz, en una subcarpeta y en local, sin cambios en XAMPP |
| `app/Services/UploadPaths.php` | Tolera el prefijo heredado `/public` de las rutas guardadas | Los 19 QR originales se encuentran sin regenerarlos ni alterar datos |
| `app/Views/components/sidebar.php` | Al resaltar el menú se quita sólo el prefijo `/invent` | Antes `str_replace` rompía `/inventario` (el menú no se resaltaba) |
| `mobile/env/produccion.json` (nuevo) | `https://inventario.epsrioja.com.pe`, `INVENT_ENV=prod`, sin HTTP | URL de producción de la app, sin localhost, IP ni puertos |
| `mobile/test/produccion_config_test.dart` (nuevo) | Comprueba esa configuración y que HTTP se rechaza en producción | 2/2 OK |
| `database/tools/empaquetar_hostinger.php` (nuevo) | Genera el paquete de forma reproducible | Entregable 3 |
| `docs/DESPLIEGUE_HOSTINGER.md` (nuevo) | Instalación en hPanel, base de datos, `.env`, SSL/HTTPS, lista de comprobación, respaldo y recuperación, limitaciones | Entregables 6 a 9 |

**Lo que ya estaba bien, comprobado y sin cambios:**

- **Sesión:** regeneración de la sesión al iniciar y cerrar sesión; bloqueo de cuenta por intentos fallidos.
- **CSRF:** automático en todos los POST web.
- **Consultas:** parametrizadas.
- **Autorización:** permisos en el servidor en cada ruta.
- **Errores:** se registran en el log y no se muestran al público.
- **Imágenes:** validación por contenido (`finfo` + `getimagesize`), máximo de 5 MB y 8000 px, nombres aleatorios y recodificación.
- **CORS:** sin cabeceras CORS; ningún comodín.
- **Cabeceras de seguridad:** `X-Frame-Options`, `nosniff`, `Referrer-Policy`, CSP mínima compatible con las vistas y `Permissions-Policy`.

## 4. Paquete para Hostinger

`C:\respaldos\patrimonio\hostinger_20261015\`:

| Archivo | Contenido |
|---|---|
| `invent_hostinger_20261015_102527.zip` | 213 archivos, 498.002 bytes, SHA-256 `b9dd5aa8…4bf0b2e2`. Estructura del §0 de la guía |
| `invent_hostinger_20261015_102527.zip.sha256` y `.manifiesto.sha256` | Hash del zip y de cada archivo. Se verificó: 213 entradas, 0 diferencias |
| `invent_hostinger_20261015_102527/` | El mismo contenido sin comprimir |
| `invent_produccion_20261015_101006_estructura.sql` y `…_datos.sql` | SQL definitivo (copias idénticas a las de `C:\respaldos\patrimonio\`) |
| `SHA256SUMS_hostinger_20261015.txt` | Hashes del zip y de los dos SQL |
| `empaquetar_hostinger_20261015_102527.php` | Copia de la herramienta de empaquetado |

**Contenido del zip:**

- `app/` (sin los tutoriales de FPDF);
- `public_html/` (`index.php`, css, logo y los **19 QR originales** que referencian los bienes);
- `storage/logs/`;
- `.env.ejemplo` **sin credenciales** (`APP_ENV=production`, `BASE_URL` del dominio, `FORCE_HTTPS=0`, `HSTS_MAX_AGE=0`, `ERROR_LOG`);
- `.htaccess`;
- `LEEME_DESPLIEGUE_HOSTINGER.md`.

**Controles automáticos del empaquetado:** 5/5.

- no hay `.env`, SQL, Excel, Python, `tests/`, `docs/`, `mobile/` ni respaldos;
- no hay hashes, contraseñas, claves ni tokens;
- el único PHP público es `index.php`;
- no hay URL locales con puerto ni IP de pruebas.

**Hashes del conjunto:** `C:\respaldos\patrimonio\SHA256SUMS_hostinger_20261015_102527.txt` (5 archivos OK).

| Archivo | SHA-256 |
|---|---|
| `invent_produccion_20261015_101006_estructura.sql` | `89991ed2…afb95549` |
| `invent_produccion_20261015_101006_datos.sql` | `ef6418cb…337e61e` |
| `preparar_produccion_20261015_101006.php` | `e0099dd4…6a30c4` |
| `hostinger_20261015/invent_hostinger_20261015_102527.zip` | `b9dd5aa8…4bf0b2e2` |
| `hostinger_20261015/empaquetar_hostinger_20261015_102527.php` | `87f1921c…0bfaf656` |

## 5. Pruebas ejecutadas (sólo las necesarias para estos cambios)

### Paquete servido por un Apache LOCAL DE PRUEBA, independiente del de XAMPP

**Entorno:**

- configuración propia en el scratchpad;
- 127.0.0.1:8095 por HTTP y 8443 por HTTPS con el certificado de prueba de XAMPP;
- los `.htaccess` del paquete aplicados;
- `APP_ENV=production`, `FORCE_HTTPS=1`, `HSTS_MAX_AGE=300`;
- base `db_patrimonio_hostinger_web_test`, restaurada de los SQL nuevos.

**Resultado: 37/37 OK.**

- **HTTP:**
  - GET → 301 a HTTPS;
  - POST a la API móvil → 403, sin procesarse.
- **HTTPS, aplicación en la raíz:**
  - `/` → 302 a `/login`; recursos `/assets/…` sin `/invent` ni `/public`.
- **Cookie y cabeceras:**
  - cookie `Secure; HttpOnly; SameSite=Lax`;
  - HSTS sólo por HTTPS;
  - las 5 cabeceras de seguridad;
  - sin `X-Powered-By`.
- **Inicio de sesión y CSRF:**
  - inicio de sesión real del administrador; el ID de sesión **cambia**;
  - un POST sin CSRF → 403.
- **Asignaciones:**
  - sin campañas, «Asignar bienes» invita a crearlas;
  - el administrador **crea una campaña** y el formulario aparece;
  - la búsqueda por oficina devuelve 10 bienes.
- **API:**
  - `login {}` → 422;
  - la cabecera `Authorization` llega a PHP: `/api/mobile/me` → 200;
  - sin cabeceras CORS.
- **QR:** los originales se sirven por su ruta guardada `/public/assets/…` y por `/assets/…`.
- **Bloqueos:**
  - un `.php` en `uploads/` **no se ejecuta** (403);
  - `/.env`, `/.htaccess`, `/x.sql`, `/index.php.bak` y `/assets/` → 403 o 404;
  - `app/`, `.env.ejemplo`, `storage/logs/` y `/../.env` no son accesibles.

**Hallazgo corregido durante la prueba:** un `.htaccess` con «Require all denied» en la carpeta padre de `public_html` **se hereda** y bloqueaba todo el sitio. Ahora esa carpeta sólo niega por nombre los archivos sensibles. La guía advierte de no agregarlo.

**Prueba aclarada:** un intento de crear una campaña falló porque mi petición de prueba envió la «ñ» en otra codificación. La base lo rechazó por su CHECK de JSON y **no quedó nada a medias**. Repetida con UTF-8 correcto, funcionó. El registro privado `storage/logs/php-errores.log` recogió el detalle; esto confirma que `ERROR_LOG` funciona.

### Otras comprobaciones

- **QR en la estructura de Hostinger:** los 19 archivos se encuentran.
  - 6 tienen el nombre actual y se usan tal cual.
  - 13 tienen el formato de nombre anterior. La aplicación los regenera al verlos, por diseño, igual que en local: mismo contenido (el código patrimonial) y **sin borrar el original**.
- **Regresión de los componentes tocados**, en bases aisladas:

  | Suite | Resultado |
  |---|---|
  | smoke | 34 |
  | `auth_test` | 24 |
  | `authz_test` | 19 |
  | `upload_test` | 20 |
  | `asset_module_test` | 85 |
  | `asset_save_test` | 38 |
  | `inventory_campaign_test` | 76 |
  | `mobile_api_test` | 58 |
  | `errors_test` | 8 + las mismas 6 fallas conocidas del entorno |

  Son los mismos resultados que antes.
- **Local (XAMPP):** las rutas `/invent/…` siguen funcionando (redirección a `/login`, login 200, API 422 en desarrollo).
- **Flutter:** `flutter analyze` sin incidencias; `produccion_config_test` 2/2.

**No se repitieron:** las pruebas físicas de Android ni las suites completas.

## 6. Limitaciones que requieren hPanel o soporte

- **Dominio y DNS:** no verificados. La guía indica cómo comprobar en hPanel que `inventario.epsrioja.com.pe` está vinculado al alojamiento y cuál es su raíz web (casos A y B).
- **SSL:** instalarlo y verificarlo antes de `FORCE_HTTPS=1`. Mientras no esté operativo, la API móvil queda **cerrada** por diseño.
- **Cabecera `Server`** (pendiente B-4): la fija el servidor web. No se puede quitar desde PHP ni desde `.htaccess` en alojamiento compartido; sí se quitan `X-Powered-By` y la firma de las páginas de error (`ServerSignature Off`).
- **Disparadores:** algunos MySQL con registro binario exigen privilegios especiales para crearlos (error 1419). Si ocurre, interviene soporte. Mientras falten, la aplicación mantiene cerradas la API y la asignación (estado «incompleto»), sin funcionar a medias.
- **Usuario de base de datos:** el panel puede asignar todos los privilegios. La guía lista los mínimos.
- **Contraseña del administrador:** se conserva la existente, como se pidió. **Debe cambiarse en el primer inicio de sesión** en producción.
- **APK de producción:** la versión de publicación se firma hoy con la clave de depuración. Falta un almacén de claves propio.
- **CSP y HSTS:** se mantiene la CSP mínima que no rompe las vistas, que cargan recursos de CDN. HSTS está desactivado por defecto, con activación gradual documentada.

## 7. Confirmaciones

- **Sin cambios:**
  - `db_patrimonio` (mismo `CHECKSUM`);
  - `db_patrimonio_local` (bienes, campañas y asignaciones con el mismo `CHECKSUM`);
  - el `.env` local (`DB_NAME=db_patrimonio_local`, `APP_ENV=development`) y el Apache de XAMPP.
- **Bases de prueba creadas:** `db_patrimonio_antes_hostinger_test`, `db_patrimonio_hostinger_test` y `db_patrimonio_hostinger_web_test`. Esta última la recreé una vez durante la prueba para partir sin campañas.
- **Sin borrados:** no se borró ningún respaldo, evidencia ni archivo histórico. Los entregables anteriores (`…085045`) se conservan y quedan **reemplazados** por los de esta preparación.
- **Sin publicaciones:** no se desplegó, no se cambió DNS y no se publicó en Git.
- **Evidencias:** `docs/evidencias/hostinger_20261015/`.
