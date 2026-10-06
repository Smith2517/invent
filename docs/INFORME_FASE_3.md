# Informe · Fase 3 — Gestión y fortalecimiento de bienes patrimoniales

- **Fecha:** 2026-10-06
- **Rama:** `fix/diagnostico-2026-10` (sin push)
- **Árbol de trabajo:** `C:\xampp\htdocs\invent`
- **BD real:** `db_patrimonio`. En esta fase sólo se leyó (diagnósticos y conteos). **No se modificó.**
- **Copia de pruebas:** `db_patrimonio_test`

Las cifras salen de consultas ejecutadas el 2026-10-06.

---

## 1. Resumen

Se revisó el módulo de bienes completo: controlador, modelo, vista y JavaScript, servicios de PDF, QR e imágenes, CSV, permisos, auditoría y transacciones. Se corrigió lo que podía resolverse técnicamente sin inventar reglas de negocio.

**Problemas corregidos**

- Edición que borraba datos:
  - los importes vacíos pasaban a 0.00;
  - la causal de baja histórica se perdía;
  - los campos no enviados pasaban a NULL.
- Fotos inválidas que se descartaban en silencio.
- Fotos WebP que hacían fallar la ficha PDF.
- Textos largos que se solapaban en el PDF.
- Fechas `0000-00-00` que se mostraban como `30/11/-0001` en el PDF y el CSV.
- QR descargado dentro de la transacción del alta (podía dejar archivos huérfanos).
- Códigos de catálogo de texto sin validar: cuenta, centro de costo, clase SUNASS y causal.
- Mensajes de error del servidor que no llegaban al usuario.
- Código JavaScript duplicado.

**Lo que no se tocó**

- La estructura de la base de datos.
- Los 563 hallazgos de calidad de la Fase 2: no se corrigieron, y la edición conserva los valores históricos.
- La separación entre estado patrimonial y condición física.
- La decisión contable `accounting_accounts` / `asset_accounts`.

**Pruebas:** una suite nueva, `asset_module_test`, con 77 comprobaciones. Total: 384 comprobaciones OK y 6 fallas de entorno ya conocidas (§15).

## 2. Problemas encontrados

| # | Problema | Dónde | Efecto | Estado |
|---|---|---|---|---|
| P1 | Al editar, los importes NULL se precargaban como `0.00` (`\|\| '0.00'`). | `index.php` (JS) | Guardar sin tocar nada cambiaba NULL por 0.00. Hay 16 bienes sin costo histórico (hallazgo de la Fase 2). | Corregido |
| P2 | Una causal de baja que no está en la lista dejaba el select en "" al editar. | `index.php` | Guardar borraba la causal. | Corregido |
| P3 | En la edición, un campo no enviado se guardaba como NULL, y las casillas como 0. | `AssetController::ajaxUpdate` | Pérdida de datos si la petición no traía todos los campos. | Corregido |
| P4 | Al editar, la fecha `0000-00-00` se mostraba vacía y se guardaba como NULL. | controlador y navegador | Corrección automática no autorizada de un hallazgo de la Fase 2. | Corregido: se conserva |
| P5 | Una foto inválida (contenido falso, más de 5 MB o error de subida) se descartaba sin aviso. Más de 10 adicionales se truncaban. | `uploadPhoto` / `uploadMultiplePhotos` | El bien se guardaba sin la foto y el usuario no se enteraba. | Corregido: 422 |
| P6 | Una foto principal WebP, que la carga sí admite, hacía fallar FPDF: `Unsupported image type: webp`. Verificado con FPDF original. | `AssetPdfService` | La ficha PDF no se generaba. | Corregido |
| P7 | Las celdas de ancho fijo no recortan texto: la denominación (hasta 255 caracteres), la clase contable, el cargo y las observaciones de baja se montaban sobre las vecinas. Las características y observaciones invadían la sección siguiente. | `AssetPdfService` | Ficha ilegible. | Corregido |
| P8 | `date('d/m/Y', strtotime('0000-00-00'))` devuelve `30/11/-0001`. | PDF y CSV | Fecha falsa impresa. Afecta a los bienes 153 y 366. | Corregido |
| P9 | El QR se descargaba de la API externa dentro de la transacción del alta, con un generador duplicado, sin timeout ni limpieza. | `AssetController::generateAndSaveQr` | Transacción abierta hasta 6 s o más. Si fallaba, el PNG quedaba huérfano. | Corregido |
| P10 | Los códigos de texto de catálogo no se validaban: `cost_center_code`, `asset_account`, cuentas 39 y 68, `sunass_class` y `discharge_reason`. | `validateAssetInput` | Se podían guardar códigos inexistentes. | Corregido (sólo si cambian) |
| P11 | La vida útil `abc` o `2.5` se convertía en 0 sin aviso; el valor vacío se guardaba como 0. | controlador | Dato falso. | Corregido |
| P12 | Los errores 403 y 404 al abrir la edición o al dar de baja mostraban un texto fijo. | `index.php` | El usuario no veía la causa real. | Corregido |
| P13 | La lógica de precarga de la edición estaba duplicada (unas 100 líneas idénticas). | `index.php` | Cualquier corrección había que hacerla dos veces. | Corregido |
| P14 | Se creaba un `bootstrap.Modal` nuevo en cada clic del escáner QR. | `index.php` | Problemas de backdrop. | Corregido |
| P15 | La comprobación de rol era estricta (`!== 1`) y estaba repetida en 8 lugares. | controlador | Frágil si el id de rol llega como texto. | Corregido |
| P16 | Al reemplazar la foto principal, la anterior queda en disco. | edición | Archivos huérfanos. | Se mantiene a propósito (§8) y lo detecta el diagnóstico |
| P17 | Índice redundante: `idx_asset_custom_code` duplica el UNIQUE `custom_code`. | BD | Costo de escritura menor. | Documentado (§20) |
| P18 | `#detailBtnEdit` no existe en la vista, así que el «editar rápido» del detalle no hace nada. | `index.php` | Funcionalidad inexistente, sin error. | Documentado (§20) |

## 3. Cambios implementados

**Bienes (alta y edición)**

- `collectAssetData()` es la lectura común de la petición para el alta y la edición.
- En la edición:
  - un campo **no enviado** conserva su valor;
  - un campo **enviado vacío** pasa a NULL;
  - una fecha `0000-00-00` heredada no se convierte en NULL por el solo hecho de editar.

**Validaciones**

- Las de la Fase 2 se mantienen.
- Se agregan códigos de catálogo y vida útil entera.
- Las fechas que no cambian ya no se revalidan, para que los valores históricos no bloqueen la edición.

**Fotos**

- `collectPhotos()` devuelve 422 si un archivo enviado no es válido y borra las fotos de esa petición que ya se habían guardado.
- Más de 10 fotos adicionales devuelve 422.

**QR**

- Se genera después del commit con `QrService::ensureQr`.
- Se eliminó el generador duplicado del controlador.

**PDF**

- Celdas que reducen la fuente o recortan con `...`.
- Bloques de varias líneas con alto fijo.
- Imágenes con conversión segura, incluida WebP.
- Fechas seguras.
- La causal ya no aparece duplicada.

**CSV**

- Fechas seguras.
- 4 columnas nuevas **al final**, sin alterar las 48 existentes.

**Vista y JavaScript**

- Precarga sin `0.00` artificial.
- Causal histórica conservada.
- Casillas con un `hidden` en 0.
- Mensajes del servidor en la edición y la baja.
- Código de edición unificado.
- Modal del escáner reutilizado.

**Seguridad**

- `canAccess()` y `scopeUserId()` con comparación entera.

**Diagnóstico de archivos**

- Nueva herramienta de sólo lectura: `database/tools/diagnostico_archivos.php`.

**Pruebas**

- Simulación de `$_FILES` y de CSRF ausente o incorrecto en `smoke_runner.php`.
- Suite nueva `asset_module_test.php`.

## 4. Cambios en base de datos

**Ninguno.** No hubo DDL, migraciones, UPDATE masivos ni DELETE.

La BD real sólo se leyó:
- conteos de identificadores y coherencia;
- diagnóstico de archivos dentro de una transacción `READ ONLY`.

Las pruebas escriben únicamente en `db_patrimonio_test` y restauran su estado al terminar.

### Identificadores del bien (análisis; sin restricciones nuevas)

| Campo | Qué representa | Generación y modificación | Índice | Duplicados (720 bienes) | ¿Único? |
|---|---|---|---|---|---|
| `id` | Clave interna | AUTO_INCREMENT | PRIMARY | 0 | Sí |
| `custom_code` | **Código patrimonial**: grupo (2) + subgrupo (3) + correlativo (4), p.ej. `010010012` | Se ingresa en el formulario. Puede editarse; se valida que sea único incluyendo los bienes dados de baja (un código de un bien dado de baja no se reutiliza). | UNIQUE `custom_code` más el índice redundante `idx_asset_custom_code` | 0 | Sí (ya lo era) |
| `correlative` | Número dentro del subgrupo | Se ingresa. Los 713 vigentes coinciden con los 4 últimos dígitos del código. | ninguno | 0 dentro de cada subgrupo; 7 vacíos | Se recomienda UNIQUE(subgroup_id, correlative), pero requiere decisión; queda en §20. |
| `previous_code` | Código anterior (migración de sistema) | Se ingresa | ninguno | vacío en los 720 | No hay datos para decidir |
| `serial_number` | Número de serie del fabricante | Se ingresa | ninguno | 2 pares (`XBBV270431`, `54431`); 524 vacíos | **No**: pueden ser bienes distintos. Sólo se informa (Fase 2). |
| `qr_code` | Ruta del PNG del QR (que apunta a `/bienes/ficha/{id}`) | Lo genera `QrService` | ninguno | — | Derivado: no es un identificador de negocio |

## 5. Cambios en AssetController

**Nuevos**

| Elemento | Función |
|---|---|
| `OPTIONAL_FIELDS`, `FLAG_FIELDS`, `DATE_FIELDS`, `PHOTO_ERROR` | Constantes |
| `collectAssetData(?array $current)` | Lectura común de la petición para alta y edición |
| `collectPhotos()` | Fotos con validación y 422 |
| `canAccess(array $asset)`, `scopeUserId()` | Aislamiento por usuario con comparación entera |
| `csvDate()` | Fecha segura para el CSV |

**Modificados**

- **`ajaxSave`:**
  - usa los helpers;
  - el QR se genera después del commit, en un try/catch que no afecta la respuesta.
- **`ajaxUpdate`:**
  - lee la fila real con `find()`;
  - usa los helpers;
  - **conserva la foto principal anterior en disco**.
- **`validateAssetInput`:** los cambios de §7.
- **`export`:** fechas seguras y 4 columnas al final.
- **8 comprobaciones de acceso** pasan a usar `canAccess` y `scopeUserId`. Son `index`, `ajaxDatatable`, `delete`, `print`, `label`, `export`, `ajaxDetail` y `ajaxGetIdByCode`.

**Eliminados:** `generateAndSaveQr`, `uploadPhoto` y `uploadMultiplePhotos`, reemplazados por `QrService` y `collectPhotos`.

**`delete` (baja):** se revisó y no se cambió. Su flujo:
1. Exige el permiso `ASSET_DELETE`.
2. Comprueba que el bien exista y no esté dado de baja; si no, responde 404.
3. Aplica `canAccess`.
4. Dentro de una transacción (Fase 2):
   - borrado lógico, con auditoría DELETE que guarda el estado anterior;
   - movimiento «Baja» con el usuario y el origen (responsable, oficina y ubicación).
5. Ante un error: rollback y mensaje genérico.

No pide causal ni fecha de baja porque el modelo conceptual de baja queda para otra fase (§20).

## 6. Cambios en Asset Model

**Ninguno en esta fase.**

`Asset::CONDITIONS` (Fase 2) sigue siendo la lista de condición física que usan el controlador y las pruebas.

## 7. Validaciones

Además de todas las de la Fase 2, que siguen siendo la autoridad del servidor:

- **Códigos de catálogo de texto.**
  - Nuevo `Validator::code()`: el código debe existir, no estar dado de baja y tener `status=1`.

    | Campo | Catálogo |
    |---|---|
    | `cost_center_code` | `cost_centers` |
    | `asset_account`, `depreciation_account_39`, `depreciation_account_68` | `accounting_accounts` |
    | `sunass_class` | `sunass_classes` |
    | `discharge_reason` | `discharge_reasons` |

  - **Sólo si el valor cambia**, para no bloquear valores históricos como la clase SUNASS `0` de 6 bienes.
  - Que `asset_account` apunte a `accounting_accounts` refleja el uso actual de la aplicación; no es una decisión contable.
- **Vida útil:** entero de 0 a 100. Vacío = sin dato (NULL).
- **Fechas:**
  - se validan sólo las que cambian, con formato, rango y «no futura»;
  - la coherencia (entrega ≥ adquisición, baja ≥ ingreso) ignora las fechas `0000-00-00`;
  - las fechas imposibles (`2026-02-30`) siguen rechazándose.
- **Relaciones:** `subgroup`, `responsible`, `office`, `location` y `funding_source` deben existir y estar activas, salvo que sean las que el bien ya tenía (Fase 2).
- **Estado y condición:**
  - `asset_status` ∈ {Bueno, Regular, Malo, Chatarra};
  - `assets.status` no se recibe del formulario: el alta lo fija en 1 y la edición no lo toca, así que los campos no se mezclan;
  - **no se tomó la decisión** de separar el estado patrimonial de la condición física.
- **Responsable, oficina y ubicación:** no se impuso ninguna regla de coherencia, porque los datos no la sostienen (§20):
  - 709 de los 713 responsables de bienes vigentes no tienen oficina asignada;
  - `locations` no tiene relación con `offices`;
  - 2 bienes tienen una oficina distinta de la de su responsable.
- **Importes:** se mantienen las reglas de la Fase 2: `DECIMAL(15,2)`, negativos sólo en el valor neto. No se impuso ninguna fórmula de depreciación ni de valor neto, y no se recalculó nada.

## 8. Fotografías

**Validación**

- Se mantienen las protecciones de la Fase 1 (`ImageUploadService`):
  - contenido real, comprobado con finfo y getimagesize;
  - JPEG, PNG o WebP;
  - hasta 5 MB y 8000 px por lado;
  - re-codificación con GD, sin EXIF ni bytes extra;
  - nombre aleatorio.
- Nuevo: un archivo **enviado** que no pasa la validación devuelve 422 con un mensaje claro y el bien no se guarda.

**Almacenamiento y acceso**

- `public/assets/uploads/`, protegido por el `.htaccess` de la Fase 1.

**Rollback**

- Si la transacción falla, se borran las fotos subidas en esa petición.
- Si falla la validación de una foto, se borran las que ya se habían guardado.

**Reemplazo**

- La foto principal nueva se registra.
- **La anterior no se borra del disco**, cumpliendo «no eliminar fotografías automáticamente».

**Diagnóstico**

- `database/tools/diagnostico_archivos.php` es de sólo lectura. Compara el disco con `assets.main_photo`, `assets.qr_code` y `asset_photos.photo_path`, y genera un CSV en `database/tools/salida/`.
- **BD real:**
  - 25 archivos en disco y 24 referencias en la BD;
  - **1 archivo huérfano:** `qrs/qr_361_1790883281.png`, un QR regenerado;
  - 0 referencias a archivos inexistentes;
  - 0 archivos que no sean imagen.
- No se eliminó nada.

**Prueba automática:** `smoke_runner.php` puede simular `$_FILES` (variable `SMOKE_FILES`).

- `ImageUploadService` acepta esos archivos sólo en CLI, sólo si el runner define `SMOKE_TEST_UPLOAD_DIR` y sólo desde esa carpeta temporal.
- Bajo Apache esto nunca se cumple.

## 9. QR

- **Identificador:** `id` del bien. El contenido es `BASE_URL/bienes/ficha/{id}`, así que un cambio de código patrimonial no invalida el QR.
- **Nombre del archivo:** `qrs/qr_{id}_{timestamp}.png`.
- **Generación:**
  - ya no ocurre dentro de la transacción del alta, sino después del commit con `QrService::ensureQr`;
  - si la API no responde, el alta igual se confirma;
  - el QR se genera al abrir el detalle, la ficha o la etiqueta.
- **Reutilización:** si el archivo existe (y tiene más de 50 bytes) se reutiliza; si falta, se regenera y se actualiza `qr_code`, con auditoría UPDATE.
- **Pendiente para otra fase:**
  - el proveedor sigue siendo externo (`api.qrserver.com`);
  - `QrService` sigue con `CURLOPT_SSL_VERIFYPEER/VERIFYHOST = false` y `verify_peer = false` (hallazgo TLS de la auditoría);
  - no se cambió porque podría dejar sin QR al servidor si no tiene la CA configurada (§20).

## 10. PDF

Problemas de la auditoría verificados y corregidos en `AssetPdfService`:

- **WebP.** FPDF original confirmado: `Unsupported image type: webp`.
  - `safeImage()` convierte con GD a un JPEG temporal sobre fondo blanco cualquier imagen que FPDF no admita (WebP, PNG entrelazado o de 16 bits).
  - Los temporales se borran en `__destruct`.
  - Si no se puede leer, se muestra «Sin fotografía» en lugar de romper el PDF.
  - Se aplica a la foto, el QR y el logo.
- **Textos largos:**
  - `Cell()` sobrescrito: si el texto no cabe, reduce la fuente hasta 5 pt y, si aún no cabe, recorta con `...`;
  - `fitBlock()` usa bloques de alto fijo:

    | Campo | Líneas máximas |
    |---|---|
    | Denominación | 2 |
    | Características | 2 |
    | Observaciones | 3 |
    | Observaciones de baja | 4 |

  - el diseño de la ficha no se desplaza.
- **Fechas:** `fmtDate()` convierte los valores vacíos, `0000-00-00` e imposibles en `-`.
- **Situación patrimonial:** una fecha cero no marca el bien como «dado de baja»; la causal sí.
- **Causal:** cuando el código coincide con el nombre ya no se imprime duplicada (`[X] X`).

## 11. CSV

**Se mantiene**

- UTF-8 con BOM y separador `;`.
- Neutralización de fórmulas de la Fase 1 (§4.16): `'=` delante; los números negativos quedan intactos.
- Importes con punto decimal.
- Relaciones exportadas como texto (responsable, oficina, local, fuente, grupo y subgrupo).

**Corregido**

- Las fechas vacías o `0000-00-00` se exportan vacías (antes salía `30/11/-0001`).

**Agregado al final** (las 48 columnas existentes no cambian de posición)

- Fecha Adquisición;
- Fecha Entrega;
- Vida Útil (años);
- Obs. Baja.

No se encontró ningún consumidor interno del CSV, así que agregar columnas al final no rompe nada conocido.

**Limitación documentada (§20).** Si el CSV se abre con doble clic en Excel, los códigos con ceros iniciales (`010010012`) pierden esos ceros.

- Es comportamiento de Excel, no del archivo.
- No se cambió el formato.

## 12. Auditoría

`Core\Model` registra en `audit_logs` la acción, el usuario, la IP, el user-agent, la fecha, la tabla, el registro, y el detalle anterior y nuevo. Lo hace dentro de la misma transacción, así que un rollback también deshace la auditoría.

Lo verificado en las pruebas para bienes:

- **Alta:** CREATE con los datos.
- **Edición:** UPDATE con el estado anterior y el nuevo.
- **Baja:** DELETE con el estado anterior completo, más el movimiento «Baja».
- **Regeneración de QR:** UPDATE.
- **Responsable:** `user_id` de la sesión; también figura en el movimiento.
- **Datos sensibles:** el detalle no contiene contraseñas ni hashes. La tabla `assets` no tiene datos sensibles; los usuarios ocultan su contraseña con `hiddenInLog` desde la Fase 1.

No se modificó el mecanismo de auditoría.

## 13. Permisos

No se cambiaron roles, permisos ni middlewares.

**Permisos por ruta (`Routes.php`)**

| Acción | Permiso |
|---|---|
| Ver, listar, detalle y búsqueda por código | `ASSET_VIEW` |
| Alta | `ASSET_CREATE` |
| Edición | `ASSET_EDIT` |
| Baja | `ASSET_DELETE` |
| Ficha PDF y etiqueta | `ASSET_PRINT` |
| CSV | `ASSET_EXPORT` |

**Aislamiento por registro**

- Los roles distintos del 1 sólo ven, editan, imprimen y exportan los bienes que registraron.
- Esto ocurre en las 8 acciones, y ahora con comparación entera.

**Probado:** con un rol temporal que sólo tiene `ASSET_VIEW`:
- alta, edición y baja devuelven 403;
- CSV, ficha y etiqueta redirigen a `/forbidden`;
- también se probaron el acceso a un bien ajeno (403 en API, redirección en PDF), CSRF ausente o incorrecto (403) y el acceso anónimo (302 al login).

## 14. Pruebas realizadas

**Suite nueva `tests/asset_module_test.php`** (77 comprobaciones)

| Área | Qué se prueba |
|---|---|
| Alta | Bien válido con foto WebP y foto adicional; 12 entradas inválidas (foto falsa, mayor a 5 MB, error INI_SIZE, adicional inválida, 11 adicionales, 5 códigos de catálogo inexistentes, vida útil no entera); código duplicado; código de un bien dado de baja; sin archivos residuales; movimiento de Alta; QR sin red. |
| Edición | Inexistente (404); FK inválida, fecha inválida y código SUNASS inválido (422); edición parcial que sólo cambia lo enviado; no toca otro bien; vacío → NULL; casilla en 0; importes intactos; fecha cero y clase «0» conservadas; reemplazo de foto (la anterior se conserva); foto falsa (422). |
| Seguridad | CSRF ausente o incorrecto; bien ajeno; 6 permisos por ruta con rol temporal; acceso anónimo; detalle. |
| QR | Se reutiliza el existente. |
| PDF | Con foto PNG, QR, textos largos y fecha cero; con foto WebP; bien 10; bien ajeno; etiqueta; `fmtDate`. |
| CSV | BOM; 52 columnas en orden; una fila por bien; fórmula neutralizada; importes; fechas; relaciones. |
| Baja | Inexistente; rollback ante un fallo forzado (trigger) sin rastro en la auditoría; baja válida con movimiento; baja repetida; edición de un bien dado de baja. |
| Auditoría | CREATE, UPDATE y DELETE; quién, cuándo y desde dónde; estado anterior; sin contraseñas. |
| Limpieza | Sin bienes, triggers ni archivos de prueba; bien 10 idéntico al inicial. |

**Regresión:** todas las suites existentes, desde htdocs y con `C:\xampp\php\php.exe`. Además:

- Apache: cabeceras de seguridad, ausencia de `X-Powered-By` y `/bienes` → 302 sin sesión.
- Sintaxis del JavaScript de la vista con `node --check`.
- Verificación de que FPDF original falla con WebP.

## 15. Resultado de las pruebas

| Suite | OK | Fallas |
|---|---|---|
| smoke: login, dashboard, bienes, catálogos, inventario, reportes, roles, usuarios, PDF, CSV, etiqueta y QR | 46 | 0 |
| auth | 24 | 0 |
| authz | 19 | 0 |
| unique_edit | 37 | 0 |
| users | 22 | 0 |
| upload (fotos) | 20 | 0 |
| errors | 8 | 6 |
| asset_save | 41 | 0 |
| inventory | 32 | 0 |
| db_integrity | 33 | 0 |
| catalog_validation | 25 | 0 |
| **asset_module (nueva)** | **77** | 0 |
| **Total** | **384** | **6** |

**Las 6 fallas son de entorno, no de código.** Corresponden a las cabeceras de `errors_test`:

- `X-Frame-Options`;
- `X-Content-Type-Options`;
- `Referrer-Policy`;
- CSP;
- `Permissions-Policy`;
- ausencia de `X-Powered-By`.

Causa: la misma limitación de las Fases 1 y 2. El servidor `php -S` de esa parte de la suite necesita un `.env` que apunte a la copia, y el de htdocs apunta a la real. En Apache (`http://localhost:8080/invent/login`) se verificó que las 5 cabeceras están presentes y que no se envía `X-Powered-By`.

## 16. Archivos modificados

| Archivo | Cambio |
|---|---|
| `app/Controllers/AssetController.php` | Ver §5 |
| `app/Core/Validator.php` | Nuevo método `code()` |
| `app/Services/AssetPdfService.php` | `Cell()`, `fitBlock()`, `wrapText()`, `safeImage()`, `fmtDate()`, `__destruct()` y su uso |
| `app/Services/ImageUploadService.php` | `isTestUpload()`, sólo para pruebas en CLI |
| `app/Views/assets/index.php` | Precarga, causal histórica, casillas con hidden, mensajes de error, edición unificada, modal QR |
| `tests/smoke_runner.php` | `SMOKE_FILES` y `SMOKE_CSRF` |

## 17. Archivos creados

- `tests/asset_module_test.php`
- `database/tools/diagnostico_archivos.php`
- `docs/INFORME_FASE_3.md`

## 18. Backup

**Respaldo de esta fase**

- Archivo: `C:\respaldos\patrimonio\db_patrimonio_pre_fase3_20261006_161507.sql` (3 363 808 bytes; termina en `-- Dump completed`).
- SHA-256: `7224166845ece9d11eef7e5fd7c318bb9357950d10550be3091673df9bf7f402` (también en `.sha256`).
- Se tomó por precaución y para que la herramienta de diagnóstico pudiera leer la BD real, ya que **no hubo cambios estructurales**.

**Respaldos anteriores:** se conservan. Son el de la Fase 1, el de la Fase 2 (`db_patrimonio_pre_fase2_20261006_154426.sql`) y sus `.sha256`.

## 19. Commit

Commit local en `fix/diagnostico-2026-10`, sin push. El hash se informa en la respuesta final. `RESUMEN_TOTAL_SISTEMA.md` no pertenece a esta fase y queda sin seguimiento.

## 20. Pendientes

Requieren decisión funcional o corresponden a otra fase. No se implementaron.

1. **Estado patrimonial.**
   - Decidir entre la separación de estado patrimonial y condición física, o el uso de `assets.status` (hoy vale 1 en los 720 bienes).
   - Definir el flujo de baja con causal, fecha y documento: hoy la «baja» del botón es un borrado lógico con un movimiento «Baja», y los campos `discharge_*` se llenan desde la edición.
2. **Coherencia entre responsable, oficina y ubicación.** No hay datos para una regla:
   - 709 responsables sin oficina;
   - `locations` sin relación con `offices`.
3. **UNIQUE(subgroup_id, correlative).** Hoy hay 0 duplicados, pero la regla no está documentada por negocio, y 7 bienes no tienen correlativo.
4. **Índice redundante.** Eliminar `idx_asset_custom_code` (duplica el UNIQUE) requiere una migración con respaldo; el beneficio es menor.
5. **QR.**
   - Reemplazar la API externa por generación local.
   - Activar la verificación TLS (hallazgo de la auditoría).
   - Corresponde a la fase de seguridad e infraestructura.
6. **Fotos y QR huérfanos.** Decidir una política de retención o limpieza manual. Hoy hay 1 QR huérfano en la real, y las fotos reemplazadas se conservarán.
7. **CSV y Excel.** Los ceros iniciales del código se pierden al abrir el CSV con doble clic. Opciones: importar como texto, o exportar a XLSX en una fase de reportes.
8. **Vista.**
   - `#detailBtnEdit` no existe, así que el botón «editar rápido» del detalle no aparece.
   - Mientras cargan los subgrupos el select queda deshabilitado: si se guarda en ese instante, el servidor rechaza el formulario por falta de subgrupo. Es un rechazo, no una pérdida de datos.
9. **Los 563 hallazgos de la Fase 2** siguen sin cambios, disponibles para el saneamiento. La edición ya no los altera por accidente.
10. **Decisión contable** `accounting_accounts` / `asset_accounts`: sin cambios.

## 21. Riesgos

- **Bloqueo al editar.** Validar los códigos de catálogo podría bloquear la edición de un bien si el usuario **cambia** un código por otro inexistente o inactivo. Es el comportamiento buscado. Los códigos históricos que no se tocan no bloquean.
- **QR después del commit.** Si la API externa no responde, el bien queda sin QR hasta que se abra su detalle, ficha o etiqueta. Antes, en ese caso, quedaba `qr_code = ''` igual.
- **Recorte de textos en el PDF.** Si un texto no cabe ni en el tamaño mínimo (5 pt) en sus líneas reservadas, se recorta con `...`. El dato completo sigue en el sistema y en el CSV.
- **Archivos huérfanos.** Conservar la foto principal reemplazada hace crecer `uploads/`; se controla con `diagnostico_archivos.php`.
- **Seam de pruebas en `ImageUploadService`.** Sólo actúa en CLI, con una constante que define el runner y para una carpeta temporal concreta. No afecta a Apache.
- **JavaScript sin prueba de navegador automatizada.** La vista se verificó con `node --check` (sintaxis) y con los endpoints que consume. Conviene una prueba manual: abrir la edición de un bien con causal histórica y de uno con importes vacíos, y guardar sin cambios.
