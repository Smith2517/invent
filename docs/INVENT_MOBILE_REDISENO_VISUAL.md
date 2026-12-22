# INVENT Mobile — Rediseño visual integral

**Fecha:** 2026-10-09 · **Rama:** `fix/diagnostico-2026-10` (sin commit) · **Alcance:** sólo interfaz y experiencia de usuario de `mobile/`

## 1. Resumen

Se rediseñó toda la aplicación con un modelo híbrido: un panel moderno y una app operativa centrada en el inventario. El tema es claro, con el azul institucional, y la navegación pasa a una **barra inferior** (Inicio · Campañas · **Escanear** · Operaciones · Perfil).

Se implementó sobre las pantallas existentes, con un sistema visual centralizado. **La lógica de negocio no cambió:**

- repositorios;
- motor de sincronización;
- SQLCipher, Keystore, tokens y sesión;
- reglas de verificación;
- cola de operaciones;
- la API.

Se probó en el Xiaomi 24090RA29G (Android 16) contra la API aislada. **La app quedó instalada y con la sesión de prueba iniciada.**

## 2. Sistema visual (`lib/core/theme/app_theme.dart`)

**Paleta** (`AppColors`). Los colores de estado se usan sólo para información de estado:

| Uso | Color |
|---|---|
| Azul institucional principal | `#173B67` |
| Azul secundario | `#245B93` |
| Superficie azul clara | `#EAF2FB` |
| Fondo | `#F4F7FB` |
| Tarjetas | `#FFFFFF` |
| Texto principal | `#172B4D` |
| Texto secundario | `#65758B` |
| Correcto | `#16845B` |
| Advertencia | `#A86708` |
| Error | `#C53939` |
| Bordes | `#E0E7F0` |

**Escalas centralizadas:**

- espaciados: `AppSpace` (4 a 32);
- radios: `AppRadius` (8, 12, 16 y 24);
- sombra muy sutil: `AppShadow.soft`;
- tonos semánticos: `AppTone` (neutral, info, success, warning, danger, cada uno con su fondo suave).

**`ThemeData`** (Material 3) define:

- la tipografía jerárquica, con la fuente del sistema y sin dependencias nuevas;
- botones de 52 px de alto;
- campos con borde redondeado;
- la barra de navegación, las tarjetas, los diálogos, las hojas inferiores, los SnackBar flotantes y las barras de progreso.

## 3. Componentes reutilizables

| Componente | Archivo | Uso |
|---|---|---|
| `StatusBadge` | `shared/ui/components.dart` | Estado con **icono y texto** (nunca sólo color) |
| `SectionCard` | ídem | Sección de ficha o formulario (título, icono, subtítulo, tono opcional) |
| `StatCard` + `StatGrid` | ídem | Cifras en filas de altura intrínseca: crecen con el tamaño de texto |
| `EmptyState` | ídem | Estados vacíos y resultados |
| `NoticeCard` | ídem | Avisos de error, advertencia o información en línea |
| `InfoRow` | ídem | Filas «etiqueta / valor» |
| `ProgressSummary` | ídem | Avance con cifra y **leyenda que explica el origen del dato** |
| `LoadingView`, `BrandMark` | ídem | Carga inicial y marca |
| `ConnectionBanner` | `shared/widgets.dart` | Red y plazo sin conexión. «Con conexión» no significa «sincronizado» |
| `MessageScreen` | ídem | Configuración incompleta, dispositivo revocado, error fatal |
| `SyncLabels`, `formatDateTime` | `shared/status_labels.dart` | Texto, icono y tono de los 4 estados **reales** de la cola; fechas legibles |
| `CampaignCard` | `features/campaigns/campaign_card.dart` | Campaña con estado **Abierta/Cerrada** separado del estado de **descarga** (No descargada · Descarga al día · Hay cambios en el servidor · En este teléfono) |
| `OperationCard`, `OperationView` | `features/sync/operation_card.dart` | Operación: bien, resultado, estado, motivo, campos en conflicto, fecha e intentos |
| `scanInCampaign`, `showScanResult`, `pickCampaignForScan` | `features/assets/scan_flow.dart` | Flujo de escaneo **compartido** (misma resolución de códigos de antes) |

## 4. Pantallas

| Pantalla | Cambios |
|---|---|
| **Inicio** (nueva: `home/dashboard_screen.dart`) | Cabecera institucional con saludo y rol; panel de conexión; botón grande «Escanear código de un bien»; cifras de la cola **local** (pendientes, sincronizadas, en conflicto, rechazadas), que llevan a Operaciones; campañas descargadas con su avance; estado vacío con acceso a Campañas. Sólo datos locales fiables: no consulta métricas nuevas al servidor |
| **Navegación** (nueva: `home/home_shell.dart`) | Barra inferior con 5 destinos. «Escanear» destacado: abre el lector sobre la campaña descargada (si hay varias, se elige; si no hay, se explica). No duplica rutas |
| **Campañas** | Tarjetas «En este teléfono» y «Asignadas en el servidor», descarga con progreso, estados sin conexión, error con reintento y estado vacío. Misma lógica de carga y descarga |
| **Detalle de campaña** | Cabecera, estado, avance explicado, cifras (bienes, verificados, pendientes), búsqueda y tarjetas de bien con estado (local o del servidor). Una búsqueda sin resultados **no declara inexistente** el bien |
| **Ficha del bien** | Identificación destacada, datos físicos, estado en el servidor, operaciones locales y acción «Verificar» fija abajo (el motivo de bloqueo con su tono) |
| **Escáner** | Cámara delimitada, marco de esquinas, instrucción, «Procesando código…», cancelar y estado claro de permiso denegado. Resultado diferenciado: no descargado / fuera de su asignación / dado de baja / **inexistente** / sin conexión |
| **Verificación** | Ficha de inspección por secciones: 1 identificación · 2 resultado y estado físico · 3 motivo · datos constatados · 4 observaciones · 5 evidencias · 6 acciones fijas. Los 5 estados son **opciones seleccionables** con su etiqueta exacta, radio y marca, y anuncian la selección a la accesibilidad. PARA BAJA abre la sección «Motivo de baja», obligatoria, con su aviso |
| **Evidencias** | Miniaturas, quitar foto, contador `n/3`, aviso al llegar a 3, mensaje claro si se deniega la cámara. Mismo almacenamiento cifrado |
| **Operaciones** | Filtros por estado (sólo de presentación), resumen de la última sincronización, tarjetas, detalle en hoja inferior (motivo, campos, identificador) y botón fijo cuyo texto sigue la red en vivo |
| **Perfil** (nueva: `profile/profile_screen.dart`) | Usuario, rol, capacidades, sesión (última autenticación, plazo sin conexión, servidor, dispositivo, versión) y **cerrar sesión con confirmación**, que informa las pendientes y las conserva |
| **Login, carga y mensajes** | Marca, tarjeta de acceso, avisos sin conexión o de error, carga inicial |

## 5. Archivos

**Nuevos:**

- `lib/core/theme/app_theme.dart`
- `lib/shared/ui/components.dart`
- `lib/features/campaigns/campaign_card.dart`
- `lib/features/sync/operation_card.dart`
- `lib/features/assets/scan_flow.dart`
- `lib/features/home/dashboard_screen.dart`
- `lib/features/home/home_shell.dart`
- `lib/features/profile/profile_screen.dart`
- `test/rediseno_test.dart`

**Modificados:**

- `lib/app.dart`
- `lib/shared/widgets.dart`
- `lib/shared/status_labels.dart`
- `lib/features/auth/login_screen.dart`
- `lib/features/campaigns/campaigns_screen.dart`
- `lib/features/campaigns/campaign_detail_screen.dart`
- `lib/features/assets/asset_screen.dart`
- `lib/features/assets/scanner_screen.dart`
- `lib/features/verification/verify_screen.dart`
- `lib/features/sync/operations_screen.dart`
- `test/widget_test.dart`
- `test/fase3_widget_test.dart`

**No se modificaron:**

- repositorios (`auth`, `campaign`, `asset`, `verification`), `sync_engine`, `sync_queue`, la base local (esquema y migraciones), seguridad, red y configuración;
- `pubspec.yaml`: **sin dependencias nuevas** ni cambios de versiones de Flutter, Gradle, SQLCipher o el lector;
- todo lo que está fuera de `mobile/` y `docs/`: no se tocó ningún archivo de `app/`, `database/`, `tests/` ni `public/` (comprobado por fecha de modificación).

**Cambios de comportamiento de presentación** (sin tocar reglas):

- cerrar sesión pide confirmación;
- el formulario avisa junto a «Guardar» cuando hay errores fuera de la vista;
- el resumen de sincronización traduce `NETWORK_ERROR` / `TIMEOUT` a lenguaje claro.

## 6. Pruebas y resultados reales

| Prueba | Resultado |
|---|---|
| `flutter analyze` | **Sin problemas** |
| `flutter test` | **81 OK** (antes 73), estable en 3 corridas seguidas |
| `flutter build apk --debug` | **OK** (varias compilaciones e instalaciones) |
| Instalación y revisión en el teléfono | **OK** (§7) |

**Pruebas nuevas** (`test/rediseno_test.dart`):

- componentes (etiqueta, tarjeta de campaña con estados separados, estado vacío y aviso);
- navegación inferior (5 destinos, Operaciones, Perfil);
- escanear sin campañas;
- perfil: cerrar sesión pide confirmación, informa la pendiente, cancelar no cierra y confirmar conserva la operación;
- resultado de escaneo para las 5 causas;
- evidencias: contador, quitar foto y límite de 3;
- detalle de una operación rechazada.

**Pruebas adaptadas a la nueva interfaz** (validan lo mismo):

- **Formulario:** los 5 estados con etiqueta exacta; el motivo sólo aparece con PARA BAJA y se anuncia como seleccionado; no se guarda sin motivo; el aviso se borra al elegir; se guarda con el motivo.
- **Operaciones:** el motivo del rechazo y del conflicto se ven, y nada aparece como «Sincronizada».
- **Login:** lleva a Inicio, con el panel de conexión y el plazo, y en Campañas la campaña figura «Abierta» y «No descargada».

Se conservan las pruebas de persistencia, sin conexión, sincronización, cifrado y reglas de las fases anteriores (en total, 81).

**Pruebas que no se repitieron en esta tarea, a propósito:**

- `tests/mobile/*.php` y `e2e_movil.php` reconstruyen la base aislada, y eso invalidaría la sesión que el usuario pidió dejar iniciada en el teléfono;
- `integration_test/dispositivo_test.dart` desinstala la app al terminar.

No hay cambios de backend ni de lógica que las afecten. Los recorridos equivalentes se hicieron en el teléfono real contra la API aislada (§7).

## 7. Teléfono (Xiaomi 24090RA29G, Android 16) — inspección visual real

**Entorno:** `tests/mobile/entorno_dispositivo.php`, con la base aislada, `php -S` y `adb reverse`. URL: `http://127.0.0.1:8099/invent`. En la base aislada, los nombres de responsables y de otros usuarios se reemplazaron por nombres ficticios, para que las capturas no muestren datos personales.

**Instalación:**

- MIUI pidió confirmar «Instalar vía USB». El teléfono estaba bloqueado con patrón: el usuario lo desbloqueó y la confirmación se pulsó desde ADB, a pedido del usuario.
- La pantalla se mantiene encendida mientras está conectado por USB (`svc power stayon usb`).

**Recorrido verificado en el teléfono:**

- login;
- Inicio;
- Campañas: sin descargar → descargada, con «Abierta» y «Descarga al día»;
- detalle y búsqueda local («SILLA»);
- ficha del bien;
- **modo avión y túnel quitado** («Sin conexión»);
- formulario: 5 estados; PARA BAJA → motivo obligatorio con el error visible; nada se guarda sin motivo;
- **diálogo real de permiso de cámara** concedido;
- 2 fotos reales con miniaturas;
- guardado sin conexión;
- **actualización de la app y cierre forzado**: la pendiente y sus fotos se conservan;
- sincronización sin red: sigue pendiente;
- conflicto creado en la base aislada → al recuperar la red: SILLA «Sincronizada» (2/2 fotos) y MUEBLE «En conflicto», con el campo afectado;
- en el servidor aislado: 1 verificación y 1 auditoría (**sin duplicados**); SILLA ACTIVA (PARA BAJA no da de baja); el MUEBLE conserva la ubicación del servidor;
- rechazo: asignación revocada → «Rechazada — CAMPAIGN_NOT_ASSIGNED», datos conservados;
- detalle de la operación;
- perfil;
- escáner con marco;
- código inexistente → «Código inexistente».

**Defectos encontrados en el teléfono y corregidos** (no los mostraban las pruebas en el PC):

1. Las tarjetas de cifras se desbordaban 14 px con la escala de texto del teléfono. Se reemplazó la cuadrícula de proporción fija por `StatGrid`.
2. Hueco grande antes de las cifras, por el relleno de área segura de `GridView`.
3. Íconos oscuros de la barra de estado sobre la cabecera azul (ahora `SystemUiOverlayStyle.light`) y contenido claro bajo íconos blancos al desplazar (franja azul fija).
4. El destino «Escanear» quedaba desalineado; y con la escala de texto la etiqueta «Operaciones» se partía al seleccionarla (11 px y peso fijo).
5. Los botones «Cancela/r» y «Guardar verificación» se partían en dos líneas («Cancelar / Guardar» y menos relleno).
6. Títulos de sección partidos («En el servidor», «Evidencias fotográficas»): el texto auxiliar pasa a subtítulo.
7. «Tiene una verificación pendiente» aparecía en rojo como un error: ahora usa el tono informativo.
8. La franja del botón Sincronizar no ocupaba todo el ancho.
9. Las cifras del detalle no estaban alineadas arriba.
10. Las hojas inferiores desbordaban en pantallas bajas: hallado por una prueba automatizada y corregido.

**Capturas** (`docs/evidencias/rediseno_movil/`, 22 PNG; no accesibles por la web: 404):

| Nº | Pantalla |
|---|---|
| 01 | Login |
| 02 | Inicio vacío |
| 03 | Campañas sin descargar |
| 04 | Campañas con la descarga |
| 05 | Detalle de campaña |
| 06 | Búsqueda |
| 07 | Ficha del bien |
| 08 | Formulario |
| 09 | PARA BAJA sin motivo |
| 09b | Botones del formulario |
| 10 | Evidencias |
| 11 | Guardada sin conexión |
| 12 | Inicio sin conexión con pendiente |
| 13 | Operaciones sin conexión |
| 14 | Operaciones tras sincronizar |
| 15 | Operaciones con conflicto y rechazo |
| 16 | Detalle de la operación |
| 17 | Perfil |
| 18 | Escáner |
| 19 | Código inexistente |
| 20 | Inicio final |
| 21 | Inicio desplazado |

Sólo contienen datos de prueba. Se descartaron dos capturas en las que aparecieron notificaciones personales de otras apps. Desde entonces, el script sólo captura si la ventana enfocada es INVENT.

**Estado final del teléfono:**

- app instalada, con la sesión de prueba iniciada (`movil_prueba`) y en Inicio;
- modo avión desactivado y Wi-Fi encendido, como lo dejó el usuario;
- la pantalla sigue encendida mientras está conectado por USB.

**El entorno aislado sigue activo** (`php -S` y el túnel USB) para que la app funcione en línea. Sin él, la app sigue usable sin conexión hasta el 16/10/2026 15:16, pero no sincroniza.

## 8. Limitaciones e incidencias

- **Lectura en vivo de una etiqueta impresa:** sigue sin probarse (requiere apuntar la cámara). La vista del escáner y el marco se verificaron en el teléfono.
- **Prueba sin conexión:** para hacerla completa se apagó el Wi-Fi del teléfono temporalmente; luego se restauró.
- **Indicador de conexión:** «Con conexión» indica que hay red, no que el servidor responda. Así se informa.
- **Navegación con lector de pantalla (TalkBack):** no se recorrió. Los estados tienen texto e icono, y la selección se anuncia (probado en `widget_test`).
- **Base real:** durante la tarea hubo 2 inicios de sesión web reales del administrador (auditoría 729 y 730, 14:47 y 15:37, desde un navegador en este PC; actualizan `users.last_login`). Es actividad legítima y no se revirtió.

## 9. Confirmaciones

- No se modificaron la base de datos real, el esquema ni las migraciones. **La 014 y la 015 siguen sin aplicarse:** `db_patrimonio` no tiene tablas móviles.
- `assets`, `asset_photos`, `inventory_verifications`, `movements` e `inventory_campaigns` tienen el **checksum idéntico** al de antes de la tarea.
- No se modificaron la lógica de negocio, los endpoints, la autenticación, la sincronización, SQLCipher ni Keystore.
- Los cinco estados y la validación del motivo de PARA BAJA siguen iguales.
- Las pruebas no escribieron en rutas oficiales: los 35 archivos de `public/assets/uploads` son **idénticos** (lista, tamaño, fechas y SHA-256) y `database/tools/salida/` no cambió (136 archivos). Las fotos sincronizadas quedaron en la carpeta de pruebas.
- No hubo commit, push ni despliegue.
