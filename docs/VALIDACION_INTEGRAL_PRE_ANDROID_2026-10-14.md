# INVENT — Validación integral previa a las pruebas Android (2026-10-14)

Secciones 1 a 8: diagnóstico, sin cambios de código. **Sección 9: correcciones autorizadas de M-1, B-1, B-2 y B-3**, aplicadas
el mismo día. B-4 queda pendiente para el endurecimiento de producción.

## 1. Entorno de ejecución

| Elemento | Estado comprobado |
|---|---|
| Proyecto | `C:\xampp\htdocs\invent` (raíz git confirmada), rama `fix/diagnostico-2026-10`, HEAD `4fb76f9`; 130 cambios pendientes sin commit, **sin tocar** (`git status` idéntico antes y después) |
| Worktrees | Existen `C:\xampp\worktrees\invent-2ab`, `invent-base` e `invent-fase1` (de etapas anteriores): **no se usaron** |
| PHP | 8.2.12 CLI (ZTS, x64). Sin Composer (el proyecto no lo usa) |
| MariaDB | 10.4.32, puerto 3306 activo |
| Apache | Puerto 8080 activo; `http://localhost:8080/invent/` responde (302 → `/login`) contra `db_patrimonio` |
| Chrome | 64 bits, disponible; automatizado con el protocolo DevTools (Node 24.18.0) |
| Android | `adb` disponible (el demonio se inició al consultarlo); **ningún dispositivo conectado**. El entorno del teléfono (`entorno_dispositivo.php`) sigue detenido; no se arrancó |
| Túnel | No hay `adb reverse` ni servidor en 8099 activos antes de las pruebas; la prueba extremo a extremo usó 8099 en local y lo liberó |

### Bases de datos

| Base | Uso | Tablas (móviles) |
|---|---|---|
| `db_patrimonio` | **Real**. Sólo lectura | 16 (0) |
| `db_patrimonio_test` | Suites web (`tests/*_test.php`, `smoke.php`, `smoke_runner.php`) | 16 (0) |
| `db_patrimonio_mobile_test` | Base del teléfono. **No se tocó** | 22 (4) |
| `db_patrimonio_asignacion_test`, `db_patrimonio_migracion_test` | De etapas anteriores. **No se tocaron** | 22 (4) |
| `db_patrimonio_validacion_test` | **Nueva** en esta validación (`INVENT_MOBILE_TEST_DB`): suites móviles y recorrido en Chrome | 22 (4) |

**Aislamiento revisado antes de ejecutar:**
- `smoke_runner.php` y `mobile_runner.php` definen `DB_NAME` antes de `Config.php` y abortan si `SELECT DATABASE()` no es la base aislada.
- `mobile_db.php` sólo admite `db_patrimonio_<algo>_test`, distinta de `db_patrimonio_test`.
- Los archivos generados van a la carpeta temporal de `tests/bootstrap_uploads.php`, nunca a `public/`; los CSV, a `CONCILIACION_SALIDA_DIR`.
- Las únicas referencias a `db_patrimonio` en las pruebas son de **lectura**:
  - `db_integrity_test`, `inventory_campaign_test` y `movement_history_test` comparan la estructura con la real;
  - `fase9_conciliacion_test` y `fase10_ajuste_test` invocan la herramienta de conciliación con `--target=real` sólo para comprobar que se niega sin respaldo (rc 2), o en modo simulación;
  - varias pruebas comprueban que un archivo no lo use la base real antes de borrarlo de la carpeta de pruebas.
- **Ninguna suite apuntaba a la base real para escribir:** no hizo falta detener ni corregir ninguna.

### Estado inicial de `db_patrimonio` (sólo lectura)

720 bienes · 7 categorías · 0 fotos · 725 auditorías (id máx. 731) · 6 motivos de baja · 1 campaña · 0 verificaciones ·
0 historial · 3 ubicaciones · 10 movimientos · 28 oficinas · 29 permisos · 33 responsables · 3 roles · 48 rol-permisos ·
2 usuarios. Disparadores: `trg_movements_sin_update`, `trg_movements_sin_delete`. **0 tablas de la 014/015.**

## 2. Suites y comandos ejecutados

Comandos (desde `C:\xampp\htdocs\invent`, con `MSYS2_ARG_CONV_EXCL="*"`):
- Web: `C:\xampp\php\php.exe tests\<suite>.php` para cada `tests\*_test.php` y `tests\smoke.php`.
- Móvil: `set INVENT_MOBILE_TEST_DB=db_patrimonio_validacion_test`, y luego `php tests\mobile\<suite>.php`.

### 2.1 Web (contra `db_patrimonio_test`)

| Suite | OK | Falla |
|---|---|---|
| asset_module_test | 85 | 0 |
| asset_save_test | 38 | 0 |
| auth_test | 24 | 0 |
| authz_test | 19 | 0 |
| catalog_validation_test | 25 | 0 |
| dashboard_test | 63 | 0 |
| db_integrity_test | 33 | 0 |
| errors_test | 8 | **6 (entorno, conocidas)** |
| fase8_model_test | 88 | 0 |
| fase9_conciliacion_test | 50 | 0 |
| fase10_ajuste_test | 35 | 0 |
| fase11_modelo_fisico_test | 38 | 0 |
| fase12_consolidacion_test | 24 | 0 |
| fase15_estado_conservacion_test | 35 | 0 |
| fase15_inventario_test | 25 | 0 |
| fase15_unificacion_test | 23 | 0 |
| inventory_campaign_test | 76 | 0 |
| inventory_test | 32 | 0 |
| movement_history_test | 54 | 0 |
| report_test | 85 | 0 |
| unique_edit_test | 19 | 0 |
| upload_test | 20 | 0 |
| users_test | 22 | 0 |
| smoke | 34 | 0 |
| **Total** | **955** | **6** |

**Fallas de `errors_test`: conocidas y de entorno.**
- **Qué fallan:** las 6 comprobaciones de cabeceras de seguridad.
- **Por qué:** el servidor de pruebas `tests/servidor/router.php` se niega a servir (503) porque el `.env` de htdocs apunta a `db_patrimonio`. Es su salvaguarda y funciona como debe.
- **Mismo resultado que en la validación del 13/10:** 955 OK más 6.
- **Comprobación sustitutiva en Apache, sólo lectura:**
  - están presentes `X-Frame-Options: SAMEORIGIN`, `X-Content-Type-Options: nosniff`, `Referrer-Policy`, una CSP con `frame-ancestors 'self'` y `Permissions-Policy: camera=(self)`;
  - no aparece `X-Powered-By`;
  - la cookie de sesión lleva `HttpOnly; SameSite=Lax`.

### 2.2 Móvil (contra `db_patrimonio_validacion_test`, con la 014 y la 015 aplicadas **sólo ahí**)

| Suite | OK | Falla |
|---|---|---|
| mobile/migracion_015_test | 17 | 0 |
| mobile/mobile_fase3_test | 126 | 0 |
| mobile/preparar_bd_movil | 13 | 0 |
| mobile/mobile_api_test | 58 | 0 |
| mobile/e2e_movil (app Flutter en el PC contra la API real por HTTP; incluye `flutter test test_e2e`) | 6 (1 test Flutter) | 0 |
| **Total** | **220** | **0** |

- **Migración 015:** las 17 comprobaciones son todas las del script. En el informe anterior figuraban 18 porque se contó también la definición de la función `check`.
- **Pruebas Flutter, no repetidas:** son 130 y pasaron el 13/10. Las fuentes de `mobile/lib`, `mobile/test` y `mobile/test_e2e` no cambian desde el 09/10.

### 2.3 Navegador real (Chrome sin interfaz) — 45 OK / 1 falla de entorno

Tres servidores `php -S` aislados sobre `db_patrimonio_validacion_test`:
- 8095, con inicio de sesión real;
- 8097, como administrador;
- 8096, con el rol Consulta.

Se crearon 4 usuarios **de prueba** (`val_*`, contraseñas aleatorias) sólo en esa base. Script: `docs/evidencias/validacion_20261014/recorrido_cdp.mjs`.

**La única falla es del entorno de prueba:** un 404 al pedir el PNG del QR en `/public/assets/uploads/qrs/…`. El router de pruebas no sirve `uploads/` a propósito, porque los archivos de prueba van a otra carpeta. No es un defecto de la aplicación. Además, **no hubo ningún error de JavaScript.**

## 3. Resultados de los flujos funcionales

| # | Flujo | Resultado | Evidencia |
|---|---|---|---|
| 1 | Inicio y cierre de sesión, sesiones, permisos | OK | navegador: sin sesión → login; contraseña incorrecta → mensaje; correcta → entra; cierre por POST con CSRF; después, la página protegida pide login. `auth_test` 24 y `authz_test` 19 |
| 2 | Listado, búsqueda, filtros y paginación de bienes | OK | navegador: 25 por página sobre 713; la página 2 cambia; la búsqueda por código da 1 resultado; una búsqueda vacía queda controlada. `asset_module_test` 85 |
| 3 | Detalle del bien y conservación del código patrimonial | OK | el detalle muestra el mismo código (`020020255`); `unique_edit_test` 19 y `fase12` (código como texto) |
| 4 | Crear, editar y cerrar campañas | OK | creación con validación de fechas y del año duplicado; edición; cierre con pendientes que pide confirmación explícita. `inventory_campaign_test` 76 |
| 5 | Varios responsables autorizados | OK | sólo se ofrecen usuarios activos con `INVENTORY_EDIT`: quedan fuera el rol Consulta y el usuario inactivo |
| 6 | Asignar y rechazar un bien de otro responsable | OK | en la interfaz, «De otro responsable: 1» y «Confirmar» deshabilitado; por petición directa, **409** sin guardar nada. Concurrencia: dos asignaciones simultáneas → 200 y 409 (fase 3) |
| 7 | Asignaciones duplicadas, parciales o inválidas | OK | sin CSRF → 403; sin bienes → 422; bien inexistente → 422; usuario sin permiso → 422; campaña inexistente → 404; tipos erróneos → 404. El total asignado no cambia; un fallo a mitad de una reasignación no deja nada a medias (fase 3) |
| 8 | Revocación, reasignación y solapamientos | OK | reasignar y retirar con motivo obligatorio; el historial conserva las revocaciones; los solapes oficina + lista quedan cubiertos (fase 3: 7 casos) |
| 9 | Indicadores | OK | asignados = suma por responsable (24); asignados + sin asignar = total (24 + 689 = 713); verificados y pendientes coherentes. `dashboard_test` 63 |
| 10 | Historial, auditoría y errores | OK | historial con autor, fecha y motivo; `movement_history_test` 54; `errors_test`: las excepciones dan un mensaje genérico con referencia y el detalle va al log |
| 11 | Formularios, AJAX, JSON y errores HTTP | OK | todas las respuestas de error son JSON `{success:false, message}` con 4xx; ningún 5xx |
| 12 | Regresión de otros módulos | OK | se cargan sin errores PHP el dashboard, la toma de inventario, los reportes, los usuarios, las oficinas, los responsables y los roles. Suites `fase8` a `fase15`, `report_test` y `smoke` en verde |
| — | Campaña cerrada | OK | asignar → 422 «La campaña está cerrada»; no se muestran controles |
| — | Rol Consulta | OK | ve el detalle sin controles; POST de asignar o cerrar → 403; `/users` → 403 |

## 4. Compatibilidad con el móvil (sin aplicar la 014 ni la 015 en la base real)

| Comprobación | Resultado |
|---|---|
| Las rutas web no interfieren con `/api/mobile/*` | OK. Las rutas `/api/mobile/*` son exactas; `/api/mobile/../bienes` → 404 JSON. La excepción de CSRF se limita al prefijo `/api/mobile/` (`Router.php:27`) y esas rutas sólo se autentican con Bearer, nunca con la cookie |
| Asignación web ↔ descarga por responsable | OK. A descarga exactamente sus 12 bienes y no el que se reasignó a B; B descarga sólo los suyos (fase 3); prueba de extremo a extremo con la app real |
| Bienes revocados sin nuevas operaciones | OK: `CAMPAIGN_NOT_ASSIGNED`, `ASSET_OUT_OF_SCOPE` y `NOT_AUTHORIZED_ANYMORE` en fotos; el responsable quitado → 403 en la descarga |
| Conflictos de asignación y sincronización | OK: 409 coherentes; `ASSET_CHANGED` y `VERIFICATION_CHANGED` con el estado del servidor; idempotencia por `op_uuid` (`OP_UUID_REUSED` y `OP_UUID_CONFLICT`) |
| Una verificación anulada no se recrea al repetir la operación | OK: un reenvío da `ALREADY_PROCESSED` sin recrearla; una foto nueva → 409 `VERIFICATION_ANNULLED`; una operación pendiente basada en la anulada → `CONFLICT` (fase 3, 8b). Ver el riesgo B-2 |
| La API no queda abierta a no autenticados | OK, en vivo contra Apache y la base real: las rutas protegidas sin token dan 401 `TOKEN_MISSING`, y el login da 503 `MOBILE_API_UNAVAILABLE`, sin escrituras |
| Ninguna dependencia de tablas móviles inexistentes en la base real | OK. Sobre `db_patrimonio_test` (sin tablas móviles): `/inventario/campanas`, el detalle y los resúmenes cargan (200, sin errores fatales); las acciones de asignación → 503 controlado (`CampaignAssignmentAdmin::available()`). Las tablas móviles sólo se usan en `app/Services/Mobile/*`, `CampaignAssignmentAdmin`, `MobileAuthMiddleware` y los controladores `Mobile*`, siempre detrás de esa comprobación |

## 5. Defectos y riesgos, por severidad

No se encontraron defectos críticos ni altos. **Ninguno bloquea las pruebas Android en el entorno aislado.**

### M-1 · Media · El criterio documentado para comprobar la API tras migrar no distingue nada

- **Dónde:**
  - `docs/INVENT_MOBILE_ASIGNACION_EXCLUSIVA.md` §9.5, paso 6;
  - `database/migrations/README.md`, subsección «014 y 015», punto 7.
- **Qué dicen:** que tras migrar, `GET /api/mobile/campaigns` sin token debe responder «401 `TOKEN_MISSING` (antes, 503)».
- **El problema:** **hoy, sin migraciones, ya responde 401**, porque el middleware comprueba el token antes que la disponibilidad (ver B-1). La verificación posterior a la aplicación daría «OK» aunque las migraciones no hubieran surtido efecto.
- **Lo mismo en el registro del README:** la fila de la 014 dice «`/api/mobile/*` responde 503», y eso sólo vale para `auth/login` y `auth/refresh`.
- **Corrección propuesta (sólo documentación):**
  - usar `POST /api/mobile/auth/login` con el cuerpo `{}`: antes de migrar responde **503 `MOBILE_API_UNAVAILABLE`**, y después un error de validación 4xx distinto de 503;
  - o una petición con `Authorization: Bearer x`: antes 503 y después 401 `TOKEN_INVALID`;
  - mantener el «401 sin token» sólo como comprobación de que no queda abierta.

### B-1 · Baja · Orden de las comprobaciones en `MobileAuthMiddleware`

- **Dónde:** `app/Middlewares/MobileAuthMiddleware.php:23-27`.
- **El problema:** comprueba el token (401) antes que `requireAvailable()` (503). En un servidor sin migrar, una petición sin token recibe «Falta el token» en lugar de «API no habilitada». No es una brecha: no hay datos ni escrituras.
- **Corrección propuesta:** llamar a `MobileApi::requireAvailable()` antes de leer el token. La respuesta sería coherente con `login` y `refresh`, y M-1 quedaría resuelto también en el código. Las pruebas de API que esperan 401 sin token en una base sin migrar tendrían que revisarse.

### B-2 · Baja · Reenviar una operación cuya verificación se anuló devuelve el resultado original

- **Dónde:**
  - `SyncService::replay()` (`app/Services/Mobile/SyncService.php:340-352`);
  - en la app, `sync_engine.dart:107-118`.
- **El problema:** un reenvío legítimo, por ejemplo tras perder la respuesta, devuelve `ALREADY_PROCESSED` con el `original` ACCEPTED, que incluye el estado del servidor **de aquel momento**. La app marca la operación como SINCRONIZADA y muestra el bien como verificado, aunque la web haya anulado la verificación. Se corrige sólo con la siguiente descarga, porque `dataVersion` cambia.
- **Qué no ocurre:** no se recrea la verificación en el servidor; la integridad está bien.
- **Corrección propuesta:** en `replay()`, si el registro está SINCRONIZADA y `verification_id` ya no existe en `inventory_verifications`, añadir `annulled: true` y el `server` actual. La app mostraría el aviso «anulada en el servidor» y refrescaría el bien.

### B-3 · Baja · Disponibilidad de la API sólo por existencia de tablas

- **Dónde:** `MobileApi::isAvailable()` (`app/Services/Mobile/MobileApi.php:23-33`).
- **El problema:** sólo cuenta las 6 tablas; no comprueba las columnas ni los disparadores de la 015. El fallo parcial probado deja una de las dos tablas de la 015 sin crear, así que la API sigue en 503. Un estado parcial con las 6 tablas pero sin disparadores es improbable, aunque no está cubierto.
- **Mitigación ya documentada:** las comprobaciones posteriores a la aplicación de §9.5, paso 6.
- **Corrección propuesta (opcional):** contar también los 5 disparadores `trg_assign_*` y `uq_assign_asset_active`.

### B-4 · Baja · La cabecera `Server` revela versiones

- **Qué se ve:** Apache responde `Server: Apache/2.4.58 (Win64) OpenSSL/3.1.3 PHP/8.2.12`.
- **Corrección propuesta (configuración de producción, sólo con autorización y junto con la decisión de HTTPS):** `ServerTokens Prod` y `ServerSignature Off` en `httpd.conf`.

### I-1 · Informativo · Tipos de alcance antiguos

- **Qué hay:** la API todavía acepta asignaciones OFICINA, UBICACION y CAMPANA.
- **Por qué no hay riesgo inmediato:** en la base real hay 0 asignaciones, la web sólo crea listas (`createList`), y los disparadores de la 015 impiden crear otros tipos sin `@asignaciones_mantenimiento='AUTORIZADO'`. Los solapes están probados.
- **Propuesta:** retirar esos tipos en una etapa posterior.

### I-2 · Informativo · Datos copiados en las bases aisladas

- **Qué hay:** `db_patrimonio_test`, `_asignacion_test`, `_migracion_test`, `_mobile_test` y `_validacion_test` contienen copias de datos de la entidad: bienes, responsables y usuarios.
- **Propuesta:** decidir su retención o eliminación (con autorización) cuando terminen las pruebas Android.

### I-3 · Cosmético

- **Qué se ve:** en la barra lateral, «Cerrar Sesión» aparece en rojo sobre azul, con poco contraste (captura 07).

## 6. Pendiente (no verificable en esta fase)

- Pruebas en un **teléfono Android físico:** no hay ningún dispositivo conectado.
- Impresión física de etiquetas: sigue faltando la impresora.
- Inicio de sesión real contra Apache y la base real: no se hizo a propósito, porque escribiría en `audit_logs` y requiere credenciales reales. Se probó en el servidor aislado.
- Decisión sobre HTTPS o el bloqueo de `/api/mobile/*` antes de aplicar la 014 y la 015 en la base real.
- Correcciones M-1, B-1 a B-4: requieren autorización.

## 7. Evidencias y archivos nuevos

- **Este informe.**
- **`docs/evidencias/validacion_20261014/`:**
  - `web_resumen.txt` y `movil_resumen.txt`;
  - `logs/` con la salida de cada suite y del navegador;
  - `recorrido_resultado.json`;
  - los scripts `recorrido_cdp.mjs`, `preparar_navegador.php` y `router_validacion.php`.
  - Sin secretos ni hashes, comprobado.
- **Sólo en el scratchpad de la sesión:** las 10 capturas de Chrome (muestran datos de la copia) y las fotos «antes» de la base real, `uploads` y `salida`.
- **Base nueva `db_patrimonio_validacion_test`:** se conserva. Contiene, además de la copia de prueba:
  - 4 usuarios `val_*` de PRUEBA;
  - la campaña 2082 «PRUEBA validación», cerrada;
  - asignaciones de prueba en la campaña 2026 de esa copia.
- **Evidencias anteriores:** `docs/evidencias/campanas_web`, `impresion_movil` y `rediseno_movil`, sin cambios.
- **No se borró** ninguna base, respaldo, evidencia ni resultado anterior.

## 8. Confirmaciones

- **`db_patrimonio` no fue modificada:**
  - `CHECKSUM TABLE` de las 16 tablas idéntico antes y después;
  - conteos idénticos;
  - auditoría con el mismo id máximo (731) y las mismas filas (725);
  - mismos 2 disparadores.
- **Las migraciones 014 y 015 siguen sin aplicarse en `db_patrimonio`** (0 tablas móviles). Sólo se aplicaron en la base aislada `db_patrimonio_validacion_test`.
- **Archivos de la aplicación:** `public/assets/uploads` (SHA-1 de los 36 archivos) y `database/tools/salida` (136 archivos), idénticos.
- **Repositorio:** sin cambios en el código, las migraciones ni la configuración; `git status` idéntico, salvo los dos archivos nuevos de `docs/` de esta validación.
- **Producción:** Apache no se reinició ni se reconfiguró; la API móvil no se activó; no se cambió nada de HTTPS.
- **Commits y despliegue:** sin commits, push ni despliegues.

## 9. Correcciones de M-1, B-1, B-2 y B-3 (2026-10-14, autorizadas)

### 9.1 Archivos modificados

| Archivo | Cambio |
|---|---|
| `app/Services/Mobile/MobileSchema.php` | **Nuevo.** Inventario de los objetos obligatorios de la 014 y la 015, y tres estados: `NOT_INSTALLED`, `READY` e `INCOMPLETE` |
| `app/Services/Mobile/MobileApi.php` | `isAvailable()` exige `READY`; `requireAvailable()` distingue `MOBILE_API_UNAVAILABLE` de `MOBILE_API_INCOMPLETE` |
| `app/Services/Mobile/SyncService.php` | `replay()` y `status()` añaden `verification_status` (`CURRENT` o `ANNULLED`) en las operaciones aceptadas |
| `app/Config/Routes.php` | Sólo un comentario: los requisitos de la API |
| `mobile/lib/features/sync/verification_standing.dart` | **Nuevo.** Regla única: ¿sigue vigente la verificación de una operación SINCRONIZADA? |
| `mobile/lib/features/sync/sync_engine.dart` | Trata `ALREADY_PROCESSED` + `ANNULLED`; nuevo contador `annulled` |
| `mobile/lib/features/sync/operation_card.dart`, `operations_screen.dart` | Estado derivado «Anulada en el servidor», con su aviso |
| `mobile/lib/shared/status_labels.dart` | Texto, tono e icono del estado derivado |
| `mobile/lib/features/campaigns/campaign_models.dart`, `campaign_repository.dart`, `campaign_detail_screen.dart` | La lista de bienes deja de mostrar «Sincronizada» si la verificación se anuló |
| `mobile/lib/features/assets/asset_screen.dart` | La ficha pasa a la tarjeta la verificación vigente |
| `tests/mobile/disponibilidad_test.php` | **Nueva.** 8 escenarios de instalación, 32 comprobaciones |
| `tests/mobile/mobile_fase3_test.php` | 5 comprobaciones nuevas de B-2 en el servidor |
| `mobile/test/anulacion_test.dart` | **Nueva.** 7 pruebas de B-2 en la app |
| `docs/INVENT_MOBILE_ASIGNACION_EXCLUSIVA.md` (§9.5), `database/migrations/README.md`, `docs/INVENT_MOBILE_FASE2_IMPLEMENTACION.md`, `docs/INVENT_MOBILE_FASE3_IMPLEMENTACION.md` | Corrección de M-1 y contrato de `verification_status` |

**Sin cambios:**
- migraciones;
- esquema local de la app: ni la tabla `sync_queue` ni sus disparadores;
- semántica de idempotencia;
- configuración de producción;
- diseño de la app, salvo el nuevo estado visible.

### 9.2 M-1 y B-1 · Comprobación de disponibilidad

**Causa raíz:**
- `MobileAuthMiddleware` rechaza la falta de token (401) antes de consultar el esquema (503).
- La documentación tomaba «401 sin token» como prueba de que las migraciones estaban aplicadas, pero sin migraciones también responde 401.

**B-1: se conserva el orden del middleware.** Es correcto desde el punto de vista de la seguridad:
- una petición anónima no consulta `information_schema` ni revela el estado del servidor;
- cambiarlo sólo para obtener otro código HTTP no aporta nada.

**Comprobación determinista sin credenciales, verificada ejecutándola:** `POST /api/mobile/auth/login` con el cuerpo `{}`.
- Comprueba la disponibilidad y después rechaza el identificador del dispositivo antes de consultar usuarios.
- No escribe nada: ni auditoría, ni último acceso, ni dispositivos, ni tokens.

| Estado | Login con `{}` | Token falso de formato válido | Sin token | Panel web |
|---|---|---|---|---|
| No instalada | 503 `MOBILE_API_UNAVAILABLE` | 503 `MOBILE_API_UNAVAILABLE` | 401 | 503 |
| Incompleta | 503 `MOBILE_API_INCOMPLETE` | 503 `MOBILE_API_INCOMPLETE` | 401 | 503 |
| Lista | 422 `DEVICE_UUID_INVALID` | 401 `TOKEN_INVALID` | 401 | 200 |

**Comprobado en vivo en Apache contra `db_patrimonio`, sin escribir nada:**
- login con `{}` → 503 `MOBILE_API_UNAVAILABLE`;
- token de formato válido → 503;
- sin token → 401.

Al comprobarlo apareció un matiz: un token de menos de 20 caracteres, como `Bearer x`, se trata como «sin token». La documentación usa un token de formato válido. Apache sí entrega la cabecera `Authorization` a PHP.

**M-1 corregido:**
- en la §9.5 del documento de asignación exclusiva: paso 0, paso 2, pasos 4 y 5, paso 6 y la nueva subsección «Comprobación HTTP de disponibilidad»;
- en el README de migraciones: puntos 1 y 7, y la fila de la 014;
- en `FASE2` y `FASE3`: notas de precisión, sin reescribir su historia.

### 9.3 B-3 · Comprobación completa de la instalación

**Causa raíz:** `isAvailable()` sólo contaba las 6 tablas. Una 015 con todas las tablas, pero sin disparadores o sin índices únicos, habilitaba la API sin las garantías de exclusividad e idempotencia.

**Solución:** `MobileSchema` lee una vez por petición, en una única consulta de sólo lectura a `information_schema`, el inventario tomado de las migraciones oficiales:
- 6 tablas;
- 4 columnas de la 015;
- 7 índices únicos;
- 20 claves foráneas;
- 5 restricciones CHECK;
- 5 disparadores;
- y la ausencia de `fk_mobile_sync_verification`.

El resultado es uno de tres estados:
- **0 objetos:** `NOT_INSTALLED`;
- **todos y ninguno prohibido:** `READY`;
- **cualquier otro caso:** `INCOMPLETE`.

**Qué no hace y qué informa:**
- no repara ni migra;
- la respuesta HTTP no nombra objetos internos;
- el detalle («Faltan: G:trg_assign_bu…») va sólo al log de PHP del servidor;
- el panel web de asignaciones usa la misma comprobación: con la instalación incompleta no se habilita.

**Escenarios probados** (`tests/mobile/disponibilidad_test.php`, base aislada `db_patrimonio_disponibilidad_test`): **32/32 OK**.

| # | Escenario | Resultado |
|---|---|---|
| 1 | 014 + 015 completas | lista |
| 2 | Falta el disparador `trg_assign_bu`; después se restaura | incompleta; después, lista |
| 3 | Falta el índice único `uq_mobile_sync_op` | incompleta |
| 4 | Existe la FK prohibida `fk_mobile_sync_verification`; después se corrige | incompleta; después, lista |
| 5 | Sólo la 014 | incompleta |
| 6 | 015 a medias (fallo real a mitad de la migración) | incompleta |
| 7 | Ni 014 ni 015 | no instalada |
| 8 | Ambas aplicadas de nuevo | lista |

En los 8 escenarios se comprobó además que ninguna petición escribió nada y que las respuestas no nombran objetos internos.

**Efecto en la base del teléfono** (`db_patrimonio_mobile_test`, consultada sólo con lecturas):
- conserva la 015 **anterior**: 0 disparadores, `fk_mobile_sync_verification` presente y sin `active_campaign_id`;
- con la nueva comprobación respondería 503 `MOBILE_API_INCOMPLETE`, como corresponde;
- `entorno_dispositivo.php` la reconstruye con la 015 vigente al arrancar (ver 9.7), así que no impide la fase física.

### 9.4 B-2 · Verificación anulada en la web y estado en la app

**Causa raíz**, más amplia de lo descrito en la sección 5:
1. Al reenviar el mismo `op_uuid` (por ejemplo, tras perder la respuesta), el servidor devolvía `ALREADY_PROCESSED` con el resultado ORIGINAL aceptado. La app aplicaba el estado del servidor guardado en ese original, que era anterior a la anulación.
2. Además, la lista de bienes mostraba el estado de la última operación local («Sincronizada», en verde) **aunque una descarga posterior ya supiera que el bien no estaba verificado**. Por tanto, no se corregía sólo con la siguiente descarga, como se dijo en B-2.

**Solución mínima, con contrato aditivo y compatible:**
- **Servidor:** en el reenvío de una operación aceptada, y en `GET /sync/operations/{uuid}`, se añade `verification_status`:
  - `CURRENT` si su `verification_id` sigue en `inventory_verifications`;
  - `ANNULLED` si la web la anuló; los ids no se reutilizan.

  El resultado `original` no cambia (idempotencia), y una app anterior que ignore el campo sigue funcionando como antes.
- **App, con `ANNULLED`:**
  - la operación queda SINCRONIZADA, porque se aceptó: el estado de la `sync_queue` es definitivo, sus disparadores no cambian y el historial se conserva;
  - se guarda el motivo `VERIFICATION_ANNULLED`;
  - **no** se aplica el estado del servidor del original;
  - se borra la verificación local del bien **sólo si es esa misma**; una más reciente de otra persona se conserva.
- **App, presentación:**
  - una operación SINCRONIZADA cuya verificación ya no es la vigente (confirmado por el servidor, o porque la verificación vigente descargada no existe o es otra) se muestra como **«Anulada en el servidor»** (estado derivado, tono de advertencia), en la tarjeta, en el detalle y en la lista;
  - si otra persona ya volvió a verificar el bien, la lista muestra la verificación vigente del servidor.

**Los cuatro casos quedan diferenciados:**

| Caso | Cómo se muestra |
|---|---|
| Aceptada y vigente | «Sincronizada» |
| Aceptada y anulada después | «Anulada en el servidor», con aviso |
| Conflicto | «En conflicto», con motivo y campos |
| Verificación vigente de otra persona | «Hallado» o «No hallado» según el servidor |

**Ni duplicados ni recreaciones:**
- una operación resuelta no se reenvía;
- la foto de una verificación anulada se rechaza (409, `RECHAZADA`) una sola vez;
- el servidor nunca recrea la verificación anulada.

### 9.5 Pruebas ejecutadas (bases aisladas) y comparación con la validación del 14/10

| Suite | Base | Antes (14/10) | Ahora |
|---|---|---|---|
| Web: 24 suites | `db_patrimonio_test` | 955 OK + 6 de entorno | **955 OK + las mismas 6** (`errors_test`, router de `php -S`, conocidas) |
| `mobile/disponibilidad_test` (**nueva**) | `db_patrimonio_disponibilidad_test` (nueva) | — | **32 OK** |
| `mobile/migracion_015_test` | `db_patrimonio_correcciones_test` (nueva) | 17 | **17 OK** |
| `mobile/mobile_fase3_test` | ídem | 126 | **131 OK** (+5 de B-2) |
| `mobile/preparar_bd_movil` + `mobile_api_test` | ídem | 13 + 58 | **13 + 58 OK** |
| `mobile/e2e_movil` (app Flutter real contra la API por HTTP) | ídem | 6 | **6 OK** |
| `flutter analyze` | — | sin incidencias | **sin incidencias** |
| `flutter test` | — | 130 | **137 OK** (+7 de `anulacion_test.dart`) |

**Pruebas de B-2 en la app** (`anulacion_test.dart`):
- sincronización inicial aceptada;
- anulación conocida por la siguiente descarga, con nueva verificación posible y un UUID nuevo con base vacía;
- reenvío del mismo UUID tras perder la respuesta (`ANNULLED`):
  - sin aplicar el estado viejo;
  - se quita la verificación local;
  - foto rechazada una vez;
  - reintentos sin peticiones nuevas ni duplicados;
  - el estado se recupera al reabrir la base;
- `ANNULLED` con una verificación más reciente de otra persona, que se conserva;
- `CURRENT`, que se comporta como antes;
- presentación de los cuatro casos;
- tarjeta: prueba de widget.

**Pruebas de B-2 en el servidor** (`mobile_fase3_test.php`, bloque 8b):
- `CURRENT` antes de anular, en el reenvío y en la consulta de estado;
- `ANNULLED` después, con el original intacto (ACCEPTED, mismo `verification_id`);
- consulta de estado `ANNULLED`;
- 3 reintentos sin recrear ni duplicar operaciones, fotos ni historial;
- con una verificación NUEVA del bien, la operación antigua sigue siendo `ANNULLED`.

**Fallos nuevos: ninguno.** Durante el desarrollo fallaron dos comprobaciones mal escritas de las pruebas nuevas, no del código:
- la expresión que buscaba nombres internos detectaba el propio código `MOBILE_API_…`;
- la consulta de estado se leía en `data.*` en lugar de `data.operation.*`.

Se corrigieron y se volvieron a ejecutar.

**Evidencias:** `docs/evidencias/correcciones_20261014/` (logs de todas las suites y resúmenes; sin secretos, comprobado).

### 9.6 Compatibilidad app ↔ API

- **El contrato es aditivo:** un campo nuevo, `verification_status`, en respuestas que ya existían.
- **App nueva con un servidor anterior:** sin el campo, se comporta como antes, y el estado derivado sigue funcionando por la verificación vigente descargada.
- **App anterior con el servidor nuevo:** ignora el campo y funciona como antes, con el defecto B-2.
- **El APK instalado el 09/10 no incluye estas correcciones:** hay que recompilarlo (9.7).
- **Código de error nuevo (`MOBILE_API_INCOMPLETE`):** la app muestra el mensaje del servidor como cualquier otro error 503.

### 9.7 Pasos para instalar y probar el APK físicamente (próxima fase; **no ejecutados**)

1. **Conectar el teléfono por USB** con la depuración USB activada y comprobar que `adb devices` lo lista como `device`. Hoy no hay ninguno conectado.
2. **Recompilar el APK** con las correcciones, desde `mobile/`:
   ```
   flutter build apk --debug --dart-define-from-file=env/dispositivo.json
   ```
   La URL es `http://127.0.0.1:8099/invent` por túnel USB, y el archivo no lleva credenciales. Esto sobrescribe `build/app/outputs/flutter-apk/app-debug.apk` del 09/10.
3. **Arrancar el entorno aislado:**
   ```
   C:\xampp\php\php.exe tests/mobile/entorno_dispositivo.php <estado.json fuera del proyecto> <archivo_parada>
   ```
   - reconstruye `db_patrimonio_mobile_test` con la 014 y la 015 vigentes, lo que deja de ser `INCOMPLETE`;
   - crea usuarios de prueba y asignaciones;
   - arranca `php -S 127.0.0.1:8099` y `adb reverse tcp:8099 tcp:8099`.
4. **Comprobar el entorno antes de instalar:** `curl -s -X POST -H "Content-Type: application/json" -d "{}" http://127.0.0.1:8099/invent/api/mobile/auth/login` debe responder **422 `DEVICE_UUID_INVALID`**. Si da 503 `MOBILE_API_INCOMPLETE`, no seguir.
5. **Instalar** con `adb install -r build/app/outputs/flutter-apk/app-debug.apk`. En el teléfono Xiaomi hay que desbloquearlo y aceptar «Instalar vía USB». No desinstalar la app existente (`-r` conserva sus datos).
6. **Pruebas en el teléfono:**
   - inicio de sesión con el usuario de prueba del archivo de estado;
   - descarga de la campaña asignada;
   - verificación sin conexión con fotos;
   - sincronización;
   - **B-2:** anular la verificación desde el panel web aislado y descargar de nuevo; el bien debe figurar como «Anulada en el servidor» o «Sin verificar» y poder verificarse otra vez;
   - revocación de la asignación;
   - lectura de QR.

   No capturar pantallas con notificaciones (datos personales).
7. **Detener:** crear el archivo de parada (retira el `adb reverse` y el servidor). Impresión física: sigue pendiente de la impresora.

### 9.8 Pendiente

- **B-4** (cabecera `Server`): endurecimiento de producción, sin cambios ahora.
- **Decisión sobre HTTPS** antes de aplicar la 014 y la 015 en `db_patrimonio`.
- **Pruebas físicas del APK** (9.7) e impresión de etiquetas.
- **Bases aisladas nuevas de esta fase:** `db_patrimonio_disponibilidad_test` y `db_patrimonio_correcciones_test`; se conservan.

### 9.9 Confirmaciones de esta fase

- **`db_patrimonio` no fue modificada:** el `CHECKSUM TABLE` de las 16 tablas, la estructura, los 2 disparadores y la auditoría (id máx. 731, 725 filas) son idénticos a los del inicio de la validación del 14/10. Contra Apache sólo se hicieron peticiones que no escriben.
- **Migraciones:** la 014 y la 015 **siguen sin aplicarse en `db_patrimonio`** (0 tablas móviles). No se modificó ninguna.
- **Producción:** sin cambios de configuración (Apache, `.env`, HTTPS); en `Routes.php` sólo cambió un comentario.
- **Sin borrados ni publicaciones:** no se borró ninguna base, respaldo ni evidencia; sin commits, push ni despliegues; no se instaló el APK ni se inició el entorno Android.
