# INVENT Mobile — Pruebas físicas Android con el APK actualizado (2026-10-14)

Fase posterior a las correcciones M-1, B-1, B-2 y B-3 (`docs/VALIDACION_INTEGRAL_PRE_ANDROID_2026-10-14.md`, §9).
Procedimiento seguido: §9.7 de ese informe. Evidencias: `docs/evidencias/fisica_20261014/`.

**Resultado:** APK recompilado con las correcciones, instalado sobre la app existente (sin desinstalar ni borrar datos) en
el teléfono físico y probado contra el backend aislado. **B-2 aprobado en el dispositivo**, incluido el reenvío real de la
misma operación con el mismo UUID. Se encontraron **un defecto de la app (P-1)** y **un defecto de la herramienta de
prueba (T-1)**, ninguno corregido en esta fase. La lectura de un QR real con la cámara y la impresión física quedan
**pendientes** (requieren una persona y la impresora). Ver §8 sobre un inicio de sesión ajeno en la web de producción.

## 1. Dispositivo, APK e instalación

| Dato | Valor |
|---|---|
| Teléfono | Xiaomi 24090RA29G (`malachite_global`), Android 16 (API 36), serie `NBBM…` |
| Conexión | USB, `adb devices` → `device` (autorizado); pantalla desbloqueada |
| App previa | `com.epsrioja.invent_mobile` 1.0.0, instalada el 09/10 15:16, actualizada el 09/10 17:16 |
| Respaldo previo | base local cifrada (`invent_mobile.db`, 548 864 B) y `printer_settings.json` copiados con `run-as` **fuera del proyecto** (scratchpad), más un volcado de `db_patrimonio_mobile_test` antes de reconstruirla |
| Comprobaciones previas | `flutter analyze`: sin incidencias · `flutter test`: **137 OK** · `pubspec.lock` sin cambios |
| Compilación | `flutter build apk --debug --dart-define-from-file=env/dispositivo.json` → **rc 0** (Gradle 92 s) |
| APK | `mobile/build/app/outputs/flutter-apk/app-debug.apk`, 237 685 126 B, **14/10/2026 14:45:55**, SHA-256 `64d93fce5bd3a102…6781572c2` (sustituye al del 09/10) |
| Corresponde a las fuentes actuales | el `kernel_blob.bin` contiene «Anulada en el servidor» y `VERIFICATION_ANNULLED`, la URL `http://127.0.0.1:8099/invent` y la versión `1.0.0-dispositivo` (que muestra Perfil) |
| Instalación | `adb install -r` → **Success**; `firstInstallTime` sigue en 09/10 (datos conservados), `lastUpdateTime` 14/10 14:46:51 |
| Arranque | sin cierres; `am start` 3,1 s. La app detectó `TOKEN_INVALID` (el servidor aislado se reconstruyó) y pidió iniciar sesión: «sus datos locales se conservan» |

No se publicó el APK ni se generó una versión de producción. No se desinstaló la app ni se borraron sus datos.

## 2. Backend aislado

- **Script inspeccionado antes de ejecutarlo:** `tests/mobile/entorno_dispositivo.php`, `preparar_bd_movil.php`,
  `servidor_e2e.php` y `bootstrap_uploads.php`.
  - Sólo operan sobre `db_patrimonio_mobile_test`: nombre fijo, `SELECT DATABASE()` comprobado y `INVENT_MOBILE_TEST_DB` sin definir.
  - Las fotos se guardan en `%TEMP%\invent_test_uploads`; el script aborta si esa carpeta queda dentro de `public/`.
- **Arranque:** `php tests/mobile/entorno_dispositivo.php <estado.json> <PARAR>`, con ambos archivos en el scratchpad, fuera del proyecto.
  - Reconstruyó la base: 014 + 015 vigentes, 7 disparadores y 4 tablas `mobile_*`.
  - Creó los usuarios de prueba `movil_prueba` (id 98) y `movil_sin_asignar`.
  - Creó las asignaciones a través de la web (200/200/200).
  - Arrancó `php -S 127.0.0.1:8099` y el túnel `adb reverse tcp:8099 tcp:8099`.
- **Disponibilidad antes de instalar:**
  - `POST /api/mobile/auth/login {}` en 8099 → **422 `DEVICE_UUID_INVALID`** (instalación completa).
  - El mismo `POST` en Apache (producción) → **503 `MOBILE_API_UNAVAILABLE`**, sin cambios.
- **Acceso del teléfono:** sólo el túnel USB `adb reverse`, con el servidor escuchando en 127.0.0.1. Nada se expuso a la red local ni a internet.
- **Herramientas de prueba, en el scratchpad y no en el proyecto:**
  - **Web de pruebas:** los controladores web reales (anular, verificar, retirar, revocar) se ejecutaron como administrador mediante `tests/smoke_runner.php` con `SMOKE_DB_NAME=db_patrimonio_mobile_test`.
  - **Proxy local `127.0.0.1:8098 → 8099`:** sólo durante B-2 el túnel apuntó a él (`adb reverse tcp:8099 tcp:8098`). Reenvía todo y, una sola vez, «pierde» la respuesta de una sincronización ya procesada (al teléfono le devuelve 502). Así el teléfono **reenvía de verdad** la misma operación. No modifica peticiones ni registra cabeceras o tokens.
- **Sin conexión:** se simuló retirando el túnel (`adb reverse --remove`). No se tocaron el Wi-Fi ni el modo avión del teléfono, que es personal.
- **Parada:** con el archivo `PARAR`. El script detuvo el servidor, quitó el túnel, borró los 7 archivos de prueba que había creado y reconstruyó la base aislada. Antes se guardaron las evidencias: hechos del servidor, fotos y sus metadatos.

## 3. Resultados de las pruebas en el teléfono

| # | Prueba | Resultado | Evidencia |
|---|---|---|---|
| 1 | Instalación y arranque sin cierres | **Aprobada** | §1, f01 |
| 2 | Inicio de sesión (`movil_prueba`) | **Aprobada** | f02 |
| 3 | Campañas asignadas y descarga (501 bienes en < 3 s); la campaña cerrada no se ofrece | **Aprobada** | f03, f04 |
| 4 | Búsqueda por código y ficha del bien | **Aprobada** (ver P-1) | f06 |
| 5 | Verificación «Hallado» con 1 foto de la cámara del sistema; «No hallado» sin fotos | **Aprobada** | f11 |
| 6 | Sin conexión: registro y consulta de lo descargado; al sincronizar, `SIN_CONEXION` y siguen pendientes (intentos + 1) | **Aprobada** | f13 |
| 7 | Respuesta perdida: el servidor aceptó y el teléfono las conserva pendientes (`BAD_RESPONSE`) | **Aprobada** | f14 |
| 8 | Reenvío con el mismo UUID: `ALREADY_PROCESSED`, sin duplicados (7 operaciones, 7 UUID) | **Aprobada** | f15, `hechos_servidor.txt` |
| 9 | **B-2** completo (§4) | **Aprobada** | §4 |
| 10 | Fotos: 2 fotos subidas (201) y conservadas en el servidor (1200×1600, ~140 KB, sin GPS en EXIF); la foto de la operación anulada se rechazó (409 `VERIFICATION_ANNULLED`) y queda en el teléfono | **Aprobada** | f23, f24, `fotos_metadatos.txt` |
| 11 | Conflicto: la web verificó el bien después de la descarga → `CONFLICT VERIFICATION_CHANGED`, «No se aplicó nada» | **Aprobada** | f26 |
| 12 | Retiro de un bien de la asignación → la operación pendiente se rechaza (`ASSET_OUT_OF_SCOPE`); tras la nueva descarga, 500 bienes y el bien ya no aparece | **Aprobada** | f27, f29 |
| 13 | Revocación completa → `CAMPAIGN_NOT_ASSIGNED`; la lista del servidor queda vacía | **Aprobada** | f39, f40 |
| 14 | Escáner: la cámara trasera se abre (cliente de cámara activo); entrada manual del código: bien propio → ficha, «Fuera de su asignación», «Código inexistente» | **Aprobada** (entrada manual) | f30, f31 |
| 15 | **Lectura de un QR real con la cámara** | **PENDIENTE**: necesita una persona que apunte a una etiqueta | — |
| 16 | Persistencia: tras un cierre forzado (`am force-stop`) se conservan la sesión, el historial y una operación pendiente | **Aprobada** | f34 |
| 17 | Cierre de sesión con pendientes: aviso, `logout` 200 y tokens revocados en el servidor | **Aprobada** | f35, f36 |
| 18 | Otro usuario con pendientes del anterior → «Hay operaciones pendientes de otro usuario…» | **Aprobada** | f37 |
| 19 | Volver a entrar y sincronizar la pendiente → `ACCEPTED` | **Aprobada** | f38 |
| 20 | Historial de sincronización y mensajes de estado (resumen, motivo, intentos, fotos x/y) | **Aprobada** | f15, f16, f26 |
| 21 | Etiqueta: vista previa de 48×48 mm con «ESTADO: REGULAR», el último estado del servidor tras la verificación web | **Aprobada** (vista previa) | f32 |
| 22 | **Impresión física** | **PENDIENTE**: no hay impresora; el Bluetooth del teléfono personal está apagado y no se encendió | — |

## 4. B-2 — verificación anulada en la web (prioritaria)

| Paso | Qué se hizo | Resultado real |
|---|---|---|
| 1 | El teléfono registró «Hallado» de 060010051 con una foto y sincronizó a través del proxy, que perdió la respuesta | El servidor la aceptó (verificación 1151); en el teléfono sigue pendiente |
| 2 | Consulta en la web de pruebas (`/api/inventario/buscar-bien`) | Verificado por la usuaria de prueba (id 98) a las 14:55:45 |
| 3 | Anulación desde la web (`/api/inventario/revertir`, administrador) | 200 «Verificación anulada»; 0 verificaciones vigentes del bien |
| 4 | El teléfono reenvió **la misma operación** (UUID `162b0b72-…`) | `ALREADY_PROCESSED`, original `ACCEPTED`, **`verification_status: ANNULLED`** |
| 5 | ¿Se recreó la verificación? | **No**: sigue habiendo 0 verificaciones vigentes; la foto se rechazó (409) |
| 6 | Pantallas del teléfono | El historial conserva la operación aceptada («Confirmada por el servidor 14:56») con «**Anulada en el servidor**» y el aviso «…El bien ya no figura como verificado…»; la lista de bienes también muestra «Anulada en el servidor» (f15, f16) |
| 7 | Sincronizar otra vez | «Sincronizar (0)»: ninguna petición al servidor; 0 duplicados |
| 8 | Nueva descarga | Estado coherente: sigue «Anulada en el servidor» (f19) |
| 9 | Otra persona (administrador, desde la web) registró una verificación nueva (1153, REGULAR) y el teléfono descargó | Lista: «**Hallado**», REGULAR; ficha: «Verificado por Administrador General 14:59»; el historial mantiene la operación antigua como anulada (f20, f22) |
| Variante | Verificación sincronizada normalmente (060010069, 2 fotos), anulada después en la web, **sin reenvío** | «Sincronizada» hasta descargar y «Anulada en el servidor» tras la descarga (f25) |

Respuestas del servidor: `docs/evidencias/fisica_20261014/b2_respuestas_servidor.txt`.

**Observación:** al anular en la web no se revierte el estado físico del bien (060010069 sigue «Regular» en el servidor). La app lo refleja igual que el servidor. Es el comportamiento existente de la web; no es un defecto de la app.

## 5. Hallazgos

### P-1 · Media · La lista de bienes mezcla operaciones locales de otro usuario (app; **sin corregir**)

- **Dónde:** `mobile/lib/features/campaigns/campaign_repository.dart`, `localAssets()` (líneas 196 y 197) y `localCounts()` (línea 213). Las subconsultas sobre `sync_queue` no filtran por `user_id`. El detalle del bien (`asset_repository.dart:93`), el Inicio, Operaciones y Perfil sí filtran.
- **Observado:** el teléfono conservaba operaciones del usuario de prueba del 09/10 (id 88). El usuario actual (id 98) tiene los mismos ids de campaña y de bien porque ambas bases se copian de `db_patrimonio_test`. En la lista, sin haber hecho nada en esta sesión, aparecían:
  - 050010257: «En conflicto»;
  - 050010291: «Rechazada»;
  - 050010292: «Anulada en el servidor».

  El Inicio, en cambio, mostraba 0 en todo (f06).
- **Riesgo:** en un teléfono compartido, una persona ve como suyos estados de otra. El contador «Pendientes» de la campaña también cuenta las de otros usuarios. No se pierden ni se envían datos: sólo afecta a lo que se muestra.
- **Corrección propuesta (siguiente fase, si se autoriza):** añadir `AND q.user_id = ?` (usuario de la sesión) en las tres subconsultas, más una prueba.
- **Durante esta fase:** las pruebas se hicieron con bienes que el usuario anterior no había tocado.

### T-1 · Baja · `entorno_dispositivo.php` usa un filtro antiguo (herramienta de prueba; **sin corregir**)

- **Causa:** el script pide `GET /api/inventario/asignaciones/bienes?...&office=39`, pero desde la reescritura del 12/10 el parámetro es `offices`. El filtro se ignora, así que asigna los primeros 500 bienes más el bien sin oficina (501), en vez de los 10 de la oficina y ese bien.
- **Consecuencias:**
  - La lista `office_assets` del archivo de estado no coincide con el alcance real.
  - Algunos bienes (080060112, 060090186) quedaron fuera de la asignación.
  - Para el usuario de la app tuvo un efecto útil: la descarga de 501 bienes sirvió como prueba de volumen.
- **Corrección propuesta:** usar `offices={$office}` en el script.

### Observaciones menores (informativas)

- **O-1:** tras retirar un bien y volver a descargar, su operación rechazada aparece como «Bien 461», sin código ni denominación, porque el bien ya no está en la descarga (f38).
- **O-2:** con el túnel retirado, la cabecera sigue diciendo «Con conexión»: el indicador mira la red del teléfono, no el servidor. La sincronización informa bien «sin conexión con el servidor».
- **O-3:** después de una revocación completa, la campaña descargada se conserva en el teléfono. Lo que se registre después se rechaza al sincronizar (`CAMPAIGN_NOT_ASSIGNED`), como se comprobó.
- **O-4:** en los datos de prueba, «Características» muestra literalmente `None - None`. Es un dato de la base de pruebas, no un error de la app.
- **O-5:** el detalle de la operación anulada muestra «Fotos 0 de 1 subidas», pero no el motivo del rechazo de la foto (`VERIFICATION_ANNULLED`). El aviso de anulación ya lo explica.

## 6. Registros

- **Android (logcat de los procesos de la app):**
  - 0 `FATAL EXCEPTION`, 0 ANR y 0 `E/flutter`.
  - Los errores son ruido del controlador gráfico (`mali_gralloc`) y de los búferes de la cámara al cerrar el escáner (`BufferQueue has been abandoned`).
  - El `InstallApkReceiver uninstall:` que aparece en la instalación es el aviso de MIUI al reemplazar el paquete: los datos se conservaron.
  - Resumen en `logcat_app_errores_resumen.txt`.
- **Servidor:**
  - No hay `php_error_log` y el `error.log` de Apache no cambió en esta fase (última modificación, 10:25).
  - El script envía la salida de `php -S` a `NUL`; como sustituto quedan los códigos HTTP del proxy y los hechos de la base aislada (`hechos_servidor.txt`).
  - Auditoría de la base aislada: `MOBILE_LOGIN`, `MOBILE_CAMPAIGN_DOWNLOAD`, `VERIFY_ASSET` ×6, `REVERT_VERIFY` ×2, `MOBILE_SYNC_CONFLICT`, `MOBILE_SYNC_REJECTED` ×2, `MOBILE_EVIDENCE_PHOTO` ×2, `ASSIGNMENT_WITHDRAW` y `ASSIGNMENT_REVOKE`.

## 7. Evidencias (`docs/evidencias/fisica_20261014/`)

- **`capturas/`:** 30 capturas, recortadas sin la barra de estado para que no aparezcan notificaciones.
  - Se excluyeron las fichas y formularios que muestran nombres de responsables.
  - En f23 se ocultó un nombre.
  - No hay capturas de la vista previa de la cámara.
- **Compilación e instalación:** `flutter_analyze.log`, `flutter_test_resumen.log`, `flutter_build.log`, `adb_install.log`.
- **Entorno y disponibilidad:** `entorno.log`, `login_vacio_8099.txt` (422), `login_vacio_apache.txt` (503).
- **Servidor y web de pruebas:** `hechos_servidor.txt`, `b2_respuestas_servidor.txt`, `proxy_sync.log`, `web_01…04_*.txt` (web de pruebas, sin datos personales).
- **Fotos y registros:** `fotos_metadatos.txt`, `logcat_app_errores_resumen.txt`.
- **Base real:** `real_antes.txt` y `real_despues.txt`.

Ningún archivo contiene la contraseña de prueba, tokens ni hashes. Se revisaron con búsqueda de patrones.

Fuera del proyecto (scratchpad de la sesión) se conservan: el respaldo de la base local previa de la app, el volcado previo de `db_patrimonio_mobile_test`, las 2 fotos recibidas por el servidor, el logcat completo y las capturas sin filtrar.

## 8. Integridad de la base real y del entorno de producción

- **`db_patrimonio`:**
  - Esta fase no escribió en ella. Estructura idéntica: 16 tablas, 720 bienes y los 2 disparadores.
  - **Las migraciones 014 y 015 no se aplicaron:** hay 0 tablas móviles y Apache sigue respondiendo 503 `MOBILE_API_UNAVAILABLE`.
  - **14 de las 16 tablas tienen el mismo `CHECKSUM` que al inicio.**
- **Cambio ajeno a las pruebas:**
  - **Qué cambió:** `audit_logs` (731/725 → **732/726**) y `users` (el `CHECKSUM` cambió).
  - **Qué es:** la fila 732 es un `UPDATE` de `users` id 1 (`admin`): `last_login` y `updated_at` pasan a 14/10 14:58:25. Lo registra la web al iniciar sesión.
  - **Origen:** el log de acceso de Apache muestra una sesión de **navegador interactiva** en la web de producción de 14:58:17 a 14:59:00, desde `::1` con Chrome 155 de escritorio:
    - el formulario de inicio de sesión se escribió en 8 s;
    - después sólo hubo lecturas: tablero, campañas, campaña 1, bienes e inventario.
  - **No lo originaron las pruebas:** las únicas peticiones a Apache en esta fase fueron los dos `POST /api/mobile/auth/login {}` (14:46:35 y 15:16:16, ambos 503). Ninguna herramienta usó navegador.
  - **Pendiente de confirmar:** quién inició esa sesión.
  - **No se revirtió**, porque está prohibido modificar datos reales.
- **Archivos:** `public/assets/uploads` y `database/tools/salida` sin cambios (38 y 136 entradas). `git status` es idéntico al del inicio de la fase, salvo este informe y sus evidencias.
- **Configuración y procesos:** sin cambios de Apache, `.env` ni HTTPS. Los puertos 8098 y 8099 quedaron libres y el túnel retirado.
- **Bases:**
  - `db_patrimonio_mobile_test` quedó reconstruida por el script, como indica el procedimiento.
  - **Por error se creó una base vacía `db_patrimonio_fisica_previa_test`** (sin tablas). No se borró porque no hay autorización para borrar bases; puede eliminarse si se autoriza.
- **Commits y publicaciones:** sin commits, push ni despliegues.

## 9. Pendiente

- **P-1** (app) y **T-1** (script): corregir si se autoriza.
- **Lectura de un QR real con la cámara:** una persona debe apuntar a una etiqueta impresa o a un QR en pantalla.
- **Impresión física:** se necesita el modelo de impresora; luego, emparejarla y encender el Bluetooth con permiso.
- **Confirmar el inicio de sesión de `admin`** en la web de producción a las 14:58 (§8).
- **Estado de la app en el teléfono:** queda instalada con la sesión de `movil_prueba`. Como la base aislada se reconstruyó, la próxima vez pedirá iniciar sesión otra vez.
- **Producción:** B-4 (cabecera `Server`) y la decisión sobre HTTPS antes de aplicar la 014 y la 015.
