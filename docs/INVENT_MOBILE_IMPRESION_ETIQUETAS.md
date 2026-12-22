# Invent EPS — Identidad institucional y módulo de impresión de etiquetas

Fecha: 2026-10-09 · Rama `fix/diagnostico-2026-10` · **Sin commit, push ni despliegue.**

Leyenda: **[IMPLEMENTADO]** código hecho · **[PROBADO]** verificado con pruebas automáticas o en el teléfono · **[PENDIENTE FÍSICO]** requiere una impresora real.

> **Resumen:** la impresión física **no está validada**: no hay una impresora compatible disponible. Todo lo demás está implementado y probado: identidad, configuración, permisos, persistencia, generación de la etiqueta, protocolos con impresora simulada y vista previa en el teléfono.
>
> **Vigente desde §14 (2026-10-09):**
> - la etiqueta mide **48 × 48 mm**: 384 × 384 puntos a 203 dpi y 566 × 566 a 300 dpi;
> - las referencias a «50 × 50 mm» de las secciones 1 a 13 describen la versión anterior;
> - las secciones 13 y 14 contienen el diagnóstico del tamaño y el ajuste.

---

## 1. Cambios de identidad y logotipo [IMPLEMENTADO · PROBADO]

| Elemento | Antes | Ahora |
|---|---|---|
| Nombre en Android (`android:label`) | INVENT Mobile | **Invent EPS** |
| Título de la app (`MaterialApp.title`) | INVENT Mobile | **Invent EPS** |
| Login | Icono genérico + «INVENT Mobile» | **Logotipo institucional** + «Invent EPS» |
| Cabecera azul del Inicio (se conserva) | «INVENT Mobile» / «Hola, {nombre}» | Logotipo en placa blanca + «Invent EPS» / **«Inventario EPS RIOJA»** y, debajo, el nombre y el rol |
| Pantalla de carga | Icono genérico | Logotipo institucional |
| Mensajes de permisos de cámara | «Ajustes › Aplicaciones › INVENT Mobile» | «… › Invent EPS › …» |

- **El paquete no cambió:** sigue siendo `com.epsrioja.invent_mobile`. La app se actualizó sobre la instalada y conservó los datos y la sesión.
- **No cambió:** el nombre de dispositivo que la app envía al servidor al iniciar sesión (`device_identity.dart`, «INVENT Mobile»). Es parte del contrato de autenticación, que esta tarea no debía tocar.

### Logotipos del repositorio

| Archivo | Qué es | Uso |
|---|---|---|
| `eps-rioja-logo.png` (2076 × 466, color) | Logotipo completo: mascota «Gotita» + «EPS RIOJA S.A.» | **Identidad de la app** → copia exacta en `mobile/assets/branding/eps_rioja_logo.png` |
| `public/assets/logo.png` (741 × 465, grises) | Mascota sola; **es el que usa la etiqueta web** y los PDF | **Etiqueta** → copia exacta en `mobile/assets/label/logo_etiqueta.png` |
| `apple-touch-icon.png`, `favicon-32.png` | Iconos derivados de la mascota | No se usan |
| `app/ThirdParty/fpdf/tutorial/logo.png` | Ejemplo de la librería FPDF | Ajeno al proyecto |

- **Criterio:** se tomó como institucional el único archivo con la marca completa (mascota + razón social). Para la etiqueta se usó el mismo logo que la web, como exigía la regla de «mismo diseño».
- **Los originales no se modificaron:** las copias tienen el mismo SHA-1 (`5740f08a…` y `c7c5d394…`).
- **Proporción:** el logotipo se muestra siempre con `BoxFit.contain` y su proporción original. Sobre el azul va en una placa blanca, para conservar sus colores.
- **Advertencia:** `eps-rioja-logo.png` no tiene seguimiento en git. Si se hace commit de la app, conviene versionar también el original.

## 2. Pantalla de configuración de impresoras [IMPLEMENTADO · PROBADO]

**Acceso:** Perfil › «Impresora de etiquetas», o el botón «Impresora» de la vista previa de una etiqueta.

**Muestra:**
- la impresora predeterminada: nombre y dirección;
- el estado real del enlace;
- la conexión: Bluetooth clásico (SPP);
- el protocolo;
- el ancho útil;
- la resolución;
- los puntos de la etiqueta;
- la separación entre etiquetas (sólo TSPL).

**Acciones:**
- buscar (equipos emparejados + 10 s de búsqueda);
- seleccionar;
- conectar y desconectar;
- editar el perfil;
- probar;
- quitar.

**Estados que distingue** (`PrinterLinkState`):

| Estado | Cuándo | Acción ofrecida |
|---|---|---|
| Bluetooth no disponible | El teléfono no tiene Bluetooth | — |
| Permiso denegado | Falta «Dispositivos cercanos» | «Permitir» (diálogo del sistema) |
| Permiso bloqueado | Denegado y Android ya no muestra el diálogo | «Abrir ajustes de la app» |
| Bluetooth apagado | Adaptador apagado | «Abrir ajustes de Bluetooth» |
| Sin impresora seleccionada | No hay configuración | Buscar / seleccionar. La app sigue funcionando y muestra la vista previa |
| Emparejada, sin conectar | Impresora elegida, sin enlace abierto | «Conectar» |
| Conectando… / **Conectada** | **Sólo con un socket RFCOMM abierto**. Si Android avisa de la desconexión (`ACL_DISCONNECTED`), deja de figurar como conectada | «Desconectar» |
| Error de comunicación | Fallo al conectar o al enviar (tiempo agotado, equipo apagado o enlace cortado) | Reintentar |
| Protocolo no compatible | Sin protocolo o equipo sólo BLE (el aviso del perfil o del equipo lo explica) | Indicar el protocolo en el perfil |

**Perfil** (lo que la app no puede averiguar sola; viene del manual del modelo):
- protocolo: TSPL, ZPL, ESC/POS o **«No lo sé»** (en ese caso no se envía nada);
- resolución: 203 o 300 dpi;
- ancho útil: si es **menor de 50 mm, se rechaza**; 48 mm no sirve;
- separación entre etiquetas.

**Persistencia:**
- archivo `printer_settings.json` junto a la base local (`getDatabasesPath`);
- datos no sensibles: nombre, dirección Bluetooth, protocolo y medidas;
- sin tablas nuevas, fuera de SQLCipher y del Keystore;
- sobrevive al reinicio; un archivo dañado equivale a «sin impresora»;
- al cambiar de equipo, el perfil empieza vacío: el protocolo no se adivina.

## 3. Protocolos implementados y limitaciones [IMPLEMENTADO · PENDIENTE FÍSICO]

Los tres protocolos envían la etiqueta **como imagen de 1 bit**. Así el resultado no depende de las fuentes internas del equipo.

| Protocolo | Trabajo | Consulta de estado previa |
|---|---|---|
| **TSPL/TSPL2** | `SIZE` + `GAP`/`BLINE` según el papel (§13) · `DIRECTION 1` · `REFERENCE 0,0` · `CLS` · `BITMAP 0,0,ancho_bytes,alto,0,<datos>` · `PRINT 1,n`. En TSPL un **bit 0 imprime**, por eso la imagen se invierte | `ESC ! ?` (un byte: cabezal abierto, atasco, sin papel, sin cinta, pausa, tapa) |
| **ZPL II** | `^XA^PW^LL^LH0,0^FO0,0^GFA,total,total,bytes_fila,<hex>^FS^PQn^XZ` | `~HS` (sin papel, pausa, cabezal abierto, sin cinta) |
| **ESC/POS** | `ESC @` + `GS v 0` (raster) | `DLE EOT 4` (sensor de papel) |

**Limitaciones:**
- **Ningún protocolo confirma que la etiqueta salió.** Sólo informan el estado del equipo. Por eso la app nunca muestra «confirmada»: el máximo es **«Enviada»**, con el texto «la impresora no confirma la salida».
  - El estado `confirmed` existe en el modelo, pero ningún adaptador lo declara (`confirmsPrinted = false`).
- **La consulta de estado es previa al envío y opcional:**
  - si el equipo informa un problema (sin papel, tapa abierta…), **no se envía**;
  - si no responde, se continúa sin suponer nada.
- **ESC/POS no tiene un comando estándar para avanzar a la siguiente etiqueta.** La alineación con el rollo depende del modelo.
- **Sólo Bluetooth clásico (SPP).** Los equipos **sólo BLE** se marcan «no compatible» y no se pueden seleccionar. BLE requeriría conocer el servicio GATT del fabricante.
- **CPCL no está implementado:** no se pidió y no hay un modelo que lo use.
- **Sin validar en equipo físico:**
  - la inversión de bits de TSPL;
  - el origen 0,0;
  - la calibración (`GAP`, marca negra);
  - el centrado en cabezales más anchos de 50 mm.

## 4. Arquitectura [IMPLEMENTADO]

```
lib/features/printing/
├─ bluetooth_transport.dart     BluetoothTransport (abstracto) + PlatformBluetoothTransport (canal nativo)
├─ printer_config.dart          PrinterProtocol, PrinterConfig (perfil, validación ≥ 50 mm), PrinterSettingsStore (archivo / memoria)
├─ printer_protocols.dart       PrinterProtocolAdapter: TsplAdapter, ZplAdapter, EscPosAdapter (trabajo + estado)
├─ label_printer_service.dart   LabelPrinterService (ChangeNotifier): estado, permisos, selección, conexión, prepare/send
├─ label/qr_encoder.dart        Traducción fiel de app/Services/QrEncoder.php
├─ label/label_data.dart        LabelData (campos y textos por defecto de label.php) + MonoBitmap
├─ label/label_renderer.dart    Dibujo 50 × 50 mm a la resolución real → 1 bit
├─ printer_settings_screen.dart Configuración
└─ label_preview_screen.dart    Vista previa exacta + confirmación + resultado; printBlockReason (QR_PRINT)
android/…/BluetoothPrinterChannel.kt  Canal "com.epsrioja.invent/bluetooth" (RFCOMM, permisos, búsqueda)
```

**Dependencias:**
- **No se agregaron paquetes**, ni se cambiaron Flutter, Dart ni Gradle.
- El Bluetooth es un canal nativo propio (unas 300 líneas de Kotlin), igual que el canal del reloj que ya existía en `MainActivity`.
- Así se evitan plugins abandonados o incompatibles con Android 16, y se controla con exactitud qué significa «conectada».

**Integración:**
- `AppServices.printer` es opcional y se construye en `main.dart`. Si es null, la app funciona sin impresión.
- La impresión no toca la autenticación, la sincronización, la cola, SQLCipher, el Keystore, las reglas de verificación, los 5 estados ni el motivo de PARA BAJA.
- Tampoco registra eventos en `sync_queue`: auditar la impresión en el servidor requiere un cambio de backend, pendiente de autorización.

**Orden de comprobación en `send`:**
1. impresora;
2. perfil: protocolo, resolución y ancho;
3. misma resolución que la vista previa (nunca se escala);
4. Bluetooth y permisos;
5. enlace (intenta conectar una vez);
6. estado del equipo, si responde;
7. envío.

El resultado es **Preparada → Enviada | Error**. Un error durante el envío dice «No se sabe si imprimió; revise antes de reintentar».

## 5. Formato de la etiqueta y QR [IMPLEMENTADO · PROBADO en pantalla · PENDIENTE FÍSICO]

**Adaptación 50 × 50 mm** de la web (80 × 50 mm; `label.php` no se modificó). Tiene los mismos elementos y textos:
- marco con franja negra a la izquierda;
- logo + «EPS RIOJA S.A.» / «CONTROL PATRIMONIAL»;
- código patrimonial subrayado;
- «AÑO: aaaa» en blanco sobre negro (año de la campaña);
- «F. Reg: dd/mm/aaaa»;
- «Oficina:», «Bien:», «Marca-Mod:», «Serie:»;
- «PROPIEDAD DE EPS RIOJA S.A.»;
- el QR en su recuadro, separado por una línea discontinua.

Los valores por defecto son idénticos a la web: «Sin Asignar», «Sin Denominación», «S/M», «S/N» (incluido `empty()` de PHP: «0» = vacío), y la fecha de hoy si falta `entry_date`.

**Cambio respecto del borrador §11.2 del diseño técnico:** «F. Reg» pasó a la columna izquierda, bajo el año, porque junto al pie no cabía en 50 mm. La oficina va en esa columna si caben dos renglones; si no, encabeza el bloque de datos.

**Tamaño:**
- 203 dpi = **400 × 400 puntos**;
- 300 dpi = **590 × 590 puntos** (49,95 mm; antes 591 = 50,04 mm, corregido en §13);
- se dibuja a la resolución real y **no se escala**.

**QR:**
- **Contenido:** exactamente `custom_code`, igual que `QrService::content`.
- **Codificación:** nivel M, modo byte. Es una **traducción del mismo `QrEncoder` de la web**, así que la matriz es idéntica a la web (probado con 7 códigos generados por el PHP).
- **Módulos enteros:**
  - 203 dpi: 5 puntos por módulo (0,63 mm);
  - 300 dpi: 7 puntos por módulo (0,59 mm);
  - mínimo 0,5 mm.
- **Zona de silencio:** 4 módulos en blanco. El recuadro va por fuera.
- **Código demasiado largo:** si exigiera módulos menores de 0,5 mm, **no se genera** la etiqueta. No se deforma el QR.

**Textos:**
- Se reduce la letra hasta un mínimo:
  - datos, de 2,1 a 1,6 mm;
  - código, de 4,6 a 2,6 mm, primero en un solo renglón.
- Sólo después se abrevia con «…», con aviso en la vista previa.
- **El código patrimonial nunca se abrevia.**

**Logo de 1 bit:**
- **Derivación:** se calcula al imprimir. No se crea ningún archivo y el original no cambia.
  - **No usa un umbral**, que pierde la cara y ennegrece el cuerpo.
  - Se aplica realce de bordes, aclarado de medios tonos (gamma 0,4) y tramado Floyd–Steinberg, **sólo en el recuadro del logo**.
- **Variantes comparadas** a 203 y 300 dpi: Atkinson, gamma + Atkinson, Bayer, Floyd–Steinberg y las del realce. Se eligió la que conservaba mejor el contorno de la gota, los ojos y la mano.
- **Resultado:**
  - a **300 dpi** se reconoce bien;
  - a **203 dpi** (53 puntos de alto) es reconocible, pero tosco.
- **Sigue pendiente** (diseño §11.4) que EPS RIOJA apruebe una versión monocroma de línea. Si existe, basta con reemplazar `assets/label/logo_etiqueta.png`.
- **Tipografía:** Roboto (la del sistema). La web usa Poppins, que no está en el repositorio y no se descargó.

## 6. Permisos de impresión [IMPLEMENTADO · PROBADO]

**Criterio:** el permiso existente **`QR_PRINT`** («Imprimir etiquetas QR»).
- El servidor ya lo envía como la capacidad `can_print_labels` (`MobileUserGuard`). **No se cambiaron roles ni permisos.**
- Además, se exige que el plazo de trabajo sin conexión esté vigente, igual que para verificar.

**Cómo se aplica:**
- **Sin el permiso:**
  - la ficha **no muestra** el botón «Etiqueta»;
  - si se abre la vista previa directamente, se rechaza: «Su usuario no tiene permiso para imprimir etiquetas»;
  - ni siquiera se generan los datos de la etiqueta.
- **Configurar una impresora** no exige el permiso: no imprime nada.
- **Sin conexión:** la vista previa y el envío funcionan. Sólo usan datos descargados y Bluetooth.

## 7. Pruebas automatizadas [PROBADO]

| Comando | Resultado |
|---|---|
| `flutter analyze` | **No issues found** |
| `flutter test` | **113 OK** en esta entrega (81 anteriores + 32 nuevas). Tras el ajuste de §13: **125 OK** |
| `flutter build apk --debug` | Compila (`app-debug.apk`) |

**Pruebas nuevas.** Usan la impresora **SIMULADA** `SimulatedBluetoothTransport` (`simulated = true`, equipos llamados «IMPRESORA SIMULADA»); la pantalla lo indica con el aviso «Impresora SIMULADA».

- **QR:**
  - matriz idéntica a la de `QrEncoder.php` para 7 códigos (fixture `test/fixtures/qr_web_matrices.json`, generado por el PHP en sólo lectura);
  - versión 1 para 9 caracteres.
- **Datos:** textos por defecto de la web y QR = código, con ceros a la izquierda.
- **Generación de la etiqueta:**
  - 400 × 400 a 203 dpi y 590 × 590 a 300 dpi (≤ 50 mm; ver §13);
  - el QR coincide **punto por punto** con la matriz del código, con zona de silencio blanca y módulos enteros de 5 o 7 puntos;
  - logo sin umbral (entre 8 y 70 % de negro) y con su proporción;
  - denominación larga: abreviada con aviso, sin tocar el QR;
  - código que exigiría módulos menores de 0,5 mm: rechazado;
  - etiqueta de prueba con borde completo.
- **Protocolos:** trabajos TSPL (bits invertidos), ZPL (`^GFA`) y ESC/POS (`GS v 0`); interpretación de estado; ninguno declara confirmación.
- **Persistencia:**
  - archivo que sobrevive a una nueva instancia (reinicio);
  - archivo dañado = sin impresora;
  - «quitar» borra el archivo;
  - el perfil rechaza: sin protocolo, sin ancho, 48 mm.
- **Servicio:**
  - sin impresora;
  - permiso denegado y bloqueado;
  - Bluetooth apagado o inexistente;
  - emparejada ≠ conectada;
  - impresora fuera de alcance (error de conexión, nada enviado);
  - protocolo no indicado (nada enviado);
  - envío correcto = «Enviada» con el trabajo exacto;
  - «sin papel» informado (no se envía);
  - error de comunicación durante el envío;
  - resolución distinta (rechazo);
  - equipo sólo BLE rechazado.
- **Pantallas:**
  - sin `QR_PRINT`: sin botón y vista previa rechazada;
  - con `QR_PRINT` y **sin internet** ni impresora: vista previa y «Configurar impresora»;
  - envío con confirmación: cancelar no envía; confirmar da «Enviada» y el trabajo contiene el QR del bien;
  - configuración: simulada identificada, seleccionar y persistir, emparejada ≠ conectada, «Probar» deshabilitado sin perfil;
  - permiso denegado → «Permitir» → bloqueado → ajustes;
  - Bluetooth apagado.
- **Regresión:** las 81 pruebas anteriores pasan. Sólo se actualizaron textos de identidad en `widget_test.dart` y `rediseno_test.dart`: «Hola, …» → «Inventario EPS RIOJA» + nombre, y «INVENT Mobile» → «Invent EPS».

**No se ejecutaron:**
- `mobile_fase3_test.php`: reconstruye la base aislada y cortaría la sesión del teléfono, que había que conservar.
- `integration_test`: desinstala la app al terminar.
- Ni el backend ni la API cambiaron, así que la suite web no se volvió a ejecutar.

## 8. Pruebas en el teléfono [PROBADO]

Teléfono: Xiaomi 24090RA29G, Android 16 (API 36). App de depuración instalada sobre la existente: **se conservaron la sesión `movil_prueba` y los datos**. Servidor: el entorno aislado (127.0.0.1:8099 por `adb reverse`, base `db_patrimonio_mobile_test`).

**Evidencias:** `docs/evidencias/impresion_movil/`. Se recortó la barra de estado; no aparecen notificaciones, credenciales ni tokens.

| # | Prueba | Resultado |
|---|---|---|
| 01 | Identidad | Logotipo sin deformar en la cabecera azul, «Invent EPS», «Inventario EPS RIOJA» + usuario. El diálogo de permisos de Android dice «Invent EPS» |
| 02 | Permisos del usuario | «Imprimir etiquetas QR: Sí» (`can_print_labels` desde el servidor aislado) y acceso «Impresora de etiquetas» |
| 03 | Pantalla de configuración, permiso denegado | Aviso y «Permitir»; «Sin impresora seleccionada». **Diálogo real de Android 16 → «No permitir»** |
| 04 | Segunda denegación | «Permiso denegado de forma permanente». «Abrir ajustes de la app» abre la ficha de Invent EPS en Ajustes (MIUI) |
| 05 | Permiso concedido (`pm grant`, equivalente a activarlo en Ajustes) | Al volver, la pantalla detecta el cambio: **«Bluetooth apagado»** con «Abrir ajustes de Bluetooth» |
| 06–07 | Vista previa de un bien existente (050010257) | Etiqueta 50 × 50 a 400 × 400 puntos, contenido del QR = 050010257, 21 módulos + zona de 4, 5 puntos por módulo. Sin impresora: «Configurar impresora» |
| 08 | **Persistencia tras reinicio** (cierre forzado y nueva apertura) | Se cargó la configuración «IMPRESORA SIMULADA (prueba de persistencia)», con dirección ficticia 00:00:00:00:00:01, TSPL, 54 mm y 203 dpi. Se escribió en el archivo de la app con `run-as`, para no encender el Bluetooth personal del teléfono. Estado: «Bluetooth apagado», **no** «Conectada» |
| 09–10 | Envío con la configuración simulada | Confirmación «Se enviará 1 etiqueta…» → **«Error: El Bluetooth está apagado»**. No se declaró ninguna impresión |
| — | Limpieza | «Quitar» desde la app borró el archivo; la vista previa volvió a «Configurar impresora» |

**Hallazgos corregidos durante la prueba en el teléfono:**
1. **El código se partía en dos renglones** («05001025 / 7»). Ahora se reduce la letra en un solo renglón.
2. **El logo tramado era ruidoso.** Se cambió a realce + gamma + Floyd–Steinberg (§5).

**No probado en el teléfono:**
- búsqueda y emparejamiento;
- «emparejada sin conectar» y «conectada» con un equipo real.

Requieren encender el Bluetooth del teléfono, que es personal (aparecerían sus equipos emparejados), y tener una impresora. Están cubiertos con la impresora simulada.

## 9. Estado de la impresión física — **PENDIENTE FÍSICO**

**No hay una impresora compatible disponible. No se imprimió ninguna etiqueta y no se declara validada la impresión.**

Falta validar con el equipo:
- conexión SPP;
- protocolo y sentido de bits;
- medida real de 50 × 50 mm de borde a borde (usar «Probar»: borde completo y reglas cada 5 mm);
- calibración del rollo;
- lectura del QR impreso con la app y con la web;
- legibilidad del logo a la resolución del equipo.

## 10. Impresora requerida

Sigue sin conocerse el modelo; los criterios del diseño técnico §13 siguen vigentes:

| Requisito | Valor |
|---|---|
| Tipo | Térmica portátil **de etiquetas** (no de recibos) |
| Medio | Etiquetas troqueladas de **50 × 50 mm**, con espacio entre etiquetas o marca negra |
| **Ancho útil** | **≥ 50 mm** (un cabezal de 2" = 48 mm **no sirve**; buscar 2,2" a 3", ≥ 54 mm) |
| Resolución | ≥ 203 dpi; **se recomienda 300 dpi**: mejor QR y logo |
| Conexión | **Bluetooth clásico (SPP)**. Un equipo sólo BLE no es compatible con esta versión |
| Protocolo | **TSPL**, **ZPL** o **ESC/POS**, con manual público que incluya el comando de imagen y, de preferencia, la consulta de estado |

**Para la prueba real se necesitan:**
- el modelo;
- su manual de comandos;
- un rollo de 50 × 50 mm;
- **un bien de prueba**: no imprimir etiquetas de bienes reales que puedan confundirse con una etiqueta oficial.

## 11. Archivos

**Nuevos:**
- `mobile/lib/features/printing/`:
  - `bluetooth_transport.dart`
  - `printer_config.dart`
  - `printer_protocols.dart`
  - `label_printer_service.dart`
  - `printer_settings_screen.dart`
  - `label_preview_screen.dart`
  - `label/qr_encoder.dart`
  - `label/label_data.dart`
  - `label/label_renderer.dart`
- `mobile/android/app/src/main/kotlin/com/epsrioja/invent_mobile/BluetoothPrinterChannel.kt`
- `mobile/assets/branding/eps_rioja_logo.png`, `mobile/assets/label/logo_etiqueta.png` (copias exactas)
- `mobile/test/printing_test.dart`, `mobile/test/printing_fakes.dart`, `mobile/test/fixtures/qr_web_matrices.json`
- `docs/INVENT_MOBILE_IMPRESION_ETIQUETAS.md`, `docs/evidencias/impresion_movil/01…10_*.png`

**Modificados:**
- `mobile/android/app/src/main/AndroidManifest.xml`:
  - `android:label`;
  - permisos Bluetooth: `BLUETOOTH_SCAN` con `neverForLocation`, `BLUETOOTH_CONNECT`; `BLUETOOTH`, `BLUETOOTH_ADMIN` y `ACCESS_FINE_LOCATION` sólo hasta API 30;
  - `uses-feature` Bluetooth no obligatorio.
- `mobile/android/.../MainActivity.kt`: registro del canal y resultado de permisos.
- `mobile/pubspec.yaml`: los dos recursos de imagen. Sin dependencias nuevas.
- `mobile/lib/main.dart`, `mobile/lib/core/app_services.dart`: servicio de impresión opcional.
- `mobile/lib/app.dart`, `features/auth/login_screen.dart`, `features/home/dashboard_screen.dart`, `shared/ui/components.dart` (`InstitutionalLogo`): identidad.
- `mobile/lib/features/assets/asset_screen.dart`: botón «Etiqueta».
- `mobile/lib/features/profile/profile_screen.dart`: acceso a la impresora.
- `mobile/lib/features/assets/scanner_screen.dart`, `features/verification/verify_screen.dart`: sólo el nombre de la app en los mensajes de permisos.
- `mobile/lib/core/theme/app_theme.dart`: sólo un comentario.
- `mobile/test/helpers.dart`: parámetro `canPrint`.
- `mobile/test/widget_test.dart`, `mobile/test/rediseno_test.dart`: textos de identidad.

## 12. Confirmaciones

- **No se modificaron:**
  - la base de datos `db_patrimonio`;
  - las migraciones (014 y 015 siguen sin aplicar);
  - los endpoints ni los contratos de la API;
  - el PHP del backend;
  - la plantilla web `label.php`, `QrService.php` ni `QrEncoder.php` (sólo se leyeron; el PHP se ejecutó en sólo lectura para el fixture del QR).
- **No se modificó la lógica de inventario:**
  - autenticación;
  - sincronización y cola;
  - SQLCipher y Keystore;
  - reglas de verificación;
  - los 5 estados;
  - el motivo de PARA BAJA.
- **Las pruebas no escribieron** en `public/assets/uploads/` ni en `database/tools/salida/`. Usan directorios temporales propios y la impresora simulada.
- **Observación sobre `public/assets/uploads/`:** durante esta tarea apareció `public/assets/uploads/qrs/qrc_298_654441d2.png` (09/10 15:46:34). Lo generó **la web de producción**, al abrir alguien la ficha del bien 298 desde Chrome (`GET /invent/api/bienes/detalle/298` en el log de Apache). Es el comportamiento normal de `QrService::ensureQr`, que además registra el QR en `assets.qr_code`. No proviene de este trabajo y no se tocó.
- **Entorno de prueba:**
  - el entorno aislado del teléfono siguió activo, sin reinicio;
  - la app no se desinstaló;
  - la configuración de impresora simulada usada en la prueba de persistencia se quitó al terminar.

---

## 13. Ajuste 2026-10-09: tamaño físico, rollo continuo y futuro rollo de etiquetas

**Contexto de la prueba del usuario:**
- Impresora emparejada «BlueTooth Printer» (`66:32:D1:1C:1F:01`), ESC/POS.
- Rollo térmico **continuo** de unos **56 mm** de ancho.
- La impresión salía **demasiado grande**.

### 13.1 Causa raíz (verificada en el código y en la configuración del teléfono)

**1. Resolución configurada distinta de la del equipo.** Es la causa del tamaño.
- `printer_settings.json` del teléfono decía `"protocol":"escpos","dpi":300,"print_width_mm":50.0`.
- La app dibujó 50 mm × 300 / 25,4 = **591 × 591 puntos** y los envió con `GS v 0` **modo 0** (normal: sin doble ancho ni doble alto).
- **Ningún comando reescala.** Cada punto de la imagen es un punto físico del cabezal.
- Las impresoras ESC/POS de rollo de 58 mm son casi siempre de **203 dpi = 8 puntos/mm**. En ese cabezal, 591 puntos miden **591 / 8 ≈ 74 mm**: 1,48 veces el tamaño previsto.
- Además, 591 puntos no caben en el ancho de esos cabezales.
- La app no puede leer la resolución por ESC/POS: el dato es manual.
- **El usuario cambió el perfil a 203 dpi a las 16:48** (archivo del teléfono), antes de esta corrección.

**2. Defectos del código que lo permitían o lo agravarían:**
- **Sin distinción entre configurado y verificado:** la pantalla presentaba la resolución y el ancho como datos sin indicar su origen.
- **Separación fija:** TSPL enviaba siempre `GAP 2 mm`, un valor por defecto sin sustento. En un rollo continuo haría que la impresora buscara una separación inexistente y avanzara papel de más.
- **Conversión aproximada:**
  - redondeaba hacia arriba (591 puntos = 50,04 mm a 300 dpi);
  - trataba «203 dpi» como 7,99 puntos/mm, cuando el cabezal tiene 8 puntos/mm exactos (203,2 dpi);
  - por eso un cabezal de 48 mm daba 383 puntos en lugar de 384.
- **Sin modo de papel ni avance:** el papel que se consume y el tamaño del contenido no se distinguían.

**Lo que no era la causa** (revisado):
- la vista previa: se amplía sólo en pantalla, no se envía;
- `GS v 0` modo 0, `BITMAP` modo 0 y `^GFA`: los tres son 1:1;
- no se envían comandos de densidad, escala, avance ni corte.

### 13.2 Corrección aplicada

| Cambio | Archivo |
|---|---|
| **Conversión única** `LabelSpec.dots(mm, dpi) = floor(mm × puntos/mm)`: 8 puntos/mm a 203 dpi y 300/25,4 a 300 dpi. Nunca supera los 50 mm: **400 × 400** a 203 dpi (50,00 mm), **590 × 590** a 300 dpi (49,95 mm). La usan el dibujo, el perfil y los protocolos | `printer_config.dart`, `label/label_renderer.dart` |
| **Modo de papel:** rollo continuo, etiquetas con separación o con marca negra. ESC/POS sólo admite continuo (no tiene comandos estándar de etiquetas) | `printer_config.dart`, `printer_protocols.dart` |
| **Avance final separado del contenido:** en rollo continuo es 0 por defecto, así que sólo avanza lo que mide la imagen. Si se configura, en ESC/POS se envía como filas en blanco exactas en puntos (`ESC J`/`ESC d` usan unidades propias de cada modelo) | `printer_protocols.dart` |
| **Sin valores fijos:** en modo etiquetas, el alto y la separación (o la marca) son **obligatorios** y no tienen valor por defecto. El `gap_mm: 2` de archivos anteriores se descarta | `printer_config.dart` |
| **Validación del ancho en puntos:** se rechaza si el ancho útil del cabezal es menor que el contenido (48 mm = 384 < 400 puntos) | `printer_config.dart` |
| **Origen de los datos:** la pantalla indica «configurado» o «configurada (el equipo no la informa)» y muestra un distintivo **«Perfil configurado a mano, sin verificar»** o **«verificado con la prueba impresa»** | `printer_settings_screen.dart` |
| **Verificación medida:** tras «Probar», la app pregunta «¿Cuánto mide el cuadro impreso?». Sólo «Mide 50 × 50 mm» marca el perfil como verificado; cambiar cualquier medida lo anula | `printer_settings_screen.dart`, `printer_config.dart` |
| **Aviso de resolución** para ESC/POS a 300 dpi; ayuda en el perfil: «≈ 74 mm con 300 dpi indica un equipo de 203 dpi» y «rollo de 58 mm ≈ 48 mm útiles» | `printer_settings_screen.dart` |
| **Etiqueta de prueba:** cifras cada 10 mm junto a las marcas de 5 mm, para leer dónde se corta; instrucciones de medición | `label/label_renderer.dart` |
| **Vista previa:** «ampliada en pantalla: no sirve para medir»; aviso de perfil sin verificar; el papel en la confirmación | `label_preview_screen.dart` |

**El diseño, los datos, el QR y el logotipo de la etiqueta no cambiaron.** El único efecto es 590 en lugar de 591 puntos a 300 dpi; a 203 dpi siguen siendo 400 × 400.

### 13.3 Conversión y dimensiones por protocolo (contenido 50 × 50 mm)

| | 203 dpi (8 puntos/mm) | 300 dpi (11,81 puntos/mm) |
|---|---|---|
| Contenido | 400 × 400 puntos = 50,00 mm | 590 × 590 puntos = 49,95 mm |
| Avance de 10 mm (continuo) | 80 puntos | 118 puntos |
| Cabezal de 48 mm (rollo de 58 mm) | 384 puntos: **no alcanza** | 566 puntos: **no alcanza** |

| Protocolo | Rollo continuo | Etiquetas con separación | Con marca negra |
|---|---|---|---|
| **ESC/POS** | `ESC @` + `GS v 0` modo 0 (contenido) + filas en blanco sólo si hay avance | No disponible | No disponible |
| **TSPL** | `SIZE <contenido> mm,<contenido + avance> mm` · `GAP 0 mm,0 mm` | `SIZE <contenido> mm,<alto> mm` · `GAP <separación> mm,0 mm` | `SIZE … ,<alto> mm` · `BLINE <marca> mm,0 mm` |
| **ZPL** | `^MNN ^LL<contenido + avance>` | `^MNY ^LL<alto>` | `^MNM ^LL<alto>` |

- **Ninguno envía corte** (`GS V`, `CUT`, `SET CUTTER`, `^MMC`), **densidad** (`^MD`, `DENSITY`) ni avances extra.
- La imagen va en **modo 1:1** en los tres.
- La **calibración del sensor** no está implementada: TSPL tiene `GAPDETECT`/`AUTODETECT` y ZPL tiene `~JC`, pero el modelo no está identificado y no se inventan comandos.

### 13.4 Rollo continuo y rollo de etiquetas

**Tamaño del contenido:** es el mismo en los tres casos, 50 × 50 mm, y nunca depende del papel.

| | Rollo continuo (prueba actual) | Etiquetas individuales (futuro) |
|---|---|---|
| Papel consumido | Contenido + avance final (0 por defecto) + márgenes mecánicos del equipo | Paso del rollo (alto + separación), que detecta la impresora |
| Configuración | Modo «Rollo continuo»; avance final 0 (sólo si hace falta sacar la etiqueta para cortarla) | Modo «con separación» o «con marca negra»; **alto** y **separación o marca medidos en el consumible**. Requiere un equipo TSPL o ZPL que los detecte |
| Protocolos | ESC/POS, TSPL, ZPL | **Sólo TSPL o ZPL** |

**Con el equipo actual (ESC/POS):** si se queda con este equipo, el rollo de etiquetas adhesivas no tendrá detección de separación por comandos estándar. Cada etiqueta saldría como en el rollo continuo, y la alineación con el troquel no está garantizada.

### 13.5 Pruebas automatizadas

| Comando | Resultado |
|---|---|
| `flutter analyze` | No issues found |
| `flutter test` | **125 OK** (113 anteriores + 12 nuevas) |
| `flutter build apk --debug` | Compila; instalada sobre la anterior (se conservaron la sesión y la configuración del usuario) |

**Pruebas nuevas o adaptadas** (`test/printing_test.dart`, grupo «Tamaño físico, papel y avance» y pantallas):
1. **Conversión mm → puntos:** 50 mm = 400 (203 dpi) y 590 (300 dpi); 48 mm = 384; 1 pulgada = 300 puntos a 300 dpi; nunca supera los mm pedidos (1 a 100 mm).
2. **Imagen y tamaño físico:** 400 × 400 = 50,00 mm y 590 × 590 = 49,95 mm. La causa raíz como prueba: 590 puntos en un cabezal de 203 dpi = 73,75 mm (× 1,475).
3. **Sin escalado:** `GS v 0` modo 0 con los datos idénticos a la imagen; `BITMAP` modo 0; `^GFA` con los bytes exactos; sin `^MD`.
4. **Ancho y alto por protocolo** y modo: TSPL `SIZE`/`GAP 0,0`/`GAP`/`BLINE`; ZPL `^MNN`/`^MNY`/`^MNM` con `^LL`.
5. **Contenido frente a avance:** con avance de 10 mm la imagen es idéntica y sólo se agregan 80 filas en blanco (ESC/POS) o se alarga `SIZE` (TSPL).
6. **Sin avances ni cortes:** con avance 0, ESC/POS = `ESC @` + `GS v 0` + datos, nada más; sin `CUT`, `SET CUTTER`, `FEED`, `GAP 2`, `^MMC`, `^CN`.
7. **Anchos insuficientes:** 48 mm (384 puntos) rechazado; 50 mm a 300 dpi aceptado.
8. **QR, logo y datos:** las pruebas anteriores (QR punto por punto, logo, textos) pasan con la conversión nueva.
9. **Configuraciones incompletas y errores:**
   - ESC/POS con etiquetas;
   - etiquetas sin alto o con alto menor de 50 mm;
   - avance fuera de rango;
   - archivo anterior: continuo, sin separación, sin verificar;
   - la verificación se anula al cambiar una medida;
   - se mantienen los errores de comunicación anteriores.
10. **Pantalla con la configuración del teléfono** (ESC/POS, 300 dpi, impresora simulada):
    - muestra «sin verificar», «configurada» y el aviso de resolución;
    - la prueba envía 590 × 590 puntos sin avance ni corte;
    - enviar **no** verifica; sólo «Mide 50 × 50 mm» lo hace.

**No se ejecutaron** (por las restricciones): pruebas que reconstruyen la base aislada, `integration_test` (desinstala la app), y nada que reinicie el servidor aislado o el túnel ADB.

### 13.6 Medidas físicas — **NO OBTENIDAS**

- **No se imprimió ni se midió nada en esta corrección:** la medición con regla la debe hacer una persona.
- **No se envió ningún trabajo:** con el perfil que tenía el teléfono al empezar (300 dpi), habría salido otra impresión agrandada.
- **Medida anterior:** no hay una registrada. Según el cálculo, con 300 dpi configurados el cuadro debía medir ≈ 74 mm.
- **Evidencias:**
  - `docs/evidencias/impresion_movil/11_config_rollo_continuo_sin_verificar.png`: el perfil actual del teléfono (203 dpi, ESC/POS, 50 mm, continuo, avance 0, **sin verificar**);
  - `12_perfil_papel_avance.png`: hoja de perfil, con las opciones de etiquetas deshabilitadas para ESC/POS.

**Procedimiento pendiente** (rollo continuo):
1. En Perfil › Impresora de etiquetas › Perfil:
   - resolución 203 dpi, salvo que la ficha diga otra;
   - ancho útil **real del cabezal** según la ficha (si es de 48 mm, la app lo rechazará: no se puede imprimir una etiqueta de 50 mm completa en ese equipo);
   - rollo continuo, avance 0.
2. «Probar» y medir con una regla:
   - ancho y alto del cuadro (deben ser 50 × 50 mm);
   - papel total que salió (esperado ≈ 50 mm más los márgenes mecánicos);
   - desplazamiento del cuadro respecto del borde del papel;
   - si algún borde o cifra aparece cortado (las cifras 10–40 indican hasta dónde llegó);
   - lectura del QR «PRUEBA» con la app.
3. Si mide 50 × 50 y sale completo, responder «Mide 50 × 50 mm»: el perfil queda verificado.
4. Si el borde derecho sale cortado a ≈ 48 mm, el cabezal no sirve para la etiqueta de 50 mm (requisito §10).

### 13.7 Pendiente y datos del modelo que faltan

**Modelo exacto de «BlueTooth Printer»** (ficha técnica) con:
- resolución;
- **ancho útil del cabezal en puntos o mm**;
- si admite modo de etiquetas o sensor de separación;
- su lenguaje de comandos.

Con ESC/POS genérico **no hay detección de etiquetas**.

**Para el rollo definitivo:**
- un equipo **TSPL o ZPL** con sensor de separación o de marca;
- el **alto de la etiqueta y la separación medidos** en el consumible;
- validar `GAP` o `BLINE` y la calibración, y comprobar que cada impresión empieza en el borde de la etiqueta.

**Densidad:** no se configura. Es propia de cada modelo en ESC/POS y no se pidió cambiarla.

### 13.8 Confirmaciones

- **No se modificaron:**
  - `db_patrimonio`;
  - los datos patrimoniales;
  - las migraciones (014 y 015 sin aplicar);
  - el backend, la API ni la plantilla o los servicios web de impresión.
- **No se borraron** evidencias ni salidas anteriores.
- **Entorno:**
  - la app no se desinstaló;
  - el servidor aislado y el túnel ADB siguen activos;
  - la sesión de prueba se conservó.
- **Configuración de impresora del usuario:**
  - se leyó por `run-as`, sin modificarla;
  - la app nueva la interpreta como rollo continuo y sin verificar, sin reescribir el archivo hasta que se guarde un perfil.

---

## 14. Ajuste 2026-10-09: etiqueta de 48 × 48 mm (decisión del usuario)

**Motivo:** el cabezal de la impresora de prueba tiene **48 mm útiles**. Con un rollo de 58 mm son 384 puntos a 8 puntos/mm. Una etiqueta de 50 mm (400 puntos) no cabía completa: se cortaba el borde derecho. El usuario indicó que la etiqueta **debe medir 48 mm** para salir completa.

### 14.1 Cambio aplicado

- **Una sola constante:** `LabelSpec.widthMm = LabelSpec.heightMm = 48` (`printer_config.dart`). Se mantiene cuadrada, como el diseño original.
- **Textos sin medidas fijas:** todos los textos de la app usan `LabelSpec.sizeText` («48 × 48 mm») y `LabelSpec.widthText`:
  - configuración, prueba, verificación, vista previa y mensajes de error;
  - ya no queda ningún «50 mm» en el código de impresión.
- **Dimensiones resultantes:**

| | 203 dpi (8 puntos/mm) | 300 dpi (11,81 puntos/mm) |
|---|---|---|
| Contenido | **384 × 384 puntos = 48,00 mm** | 566 × 566 puntos = 47,92 mm |
| Fila en ESC/POS (`GS v 0`) | 48 bytes | 71 bytes |
| Cabezal de 48 mm (rollo de 58 mm) | 384 puntos: **cabe exacta, sin recortes** | 566 puntos: cabe |
| Ancho útil mínimo aceptado | 48 mm (47 mm = 376 puntos: rechazado) | 48 mm |

- **El diseño, los datos, el QR y el logotipo no cambian.**
  - El QR sigue con 21 módulos, 5 puntos por módulo (0,63 mm) y la zona de silencio de 4 módulos.
  - Los demás elementos se ubican respecto del borde, con los mismos márgenes en mm. La columna izquierda queda 2 mm más angosta.
- **Mejora asociada:** si la oficina no cabe **completa** en esa columna, pasa al bloque de datos de ancho completo. Antes se abreviaba con «…».
- **Etiqueta de prueba:** borde de 48 × 48 mm, marcas cada 5 mm y cifras cada 10 mm hasta 40.
- **Rollo de etiquetas futuro:** el alto mínimo de la etiqueta del rollo pasa a 48 mm.

### 14.2 Archivos modificados en este ajuste

- `mobile/lib/features/printing/printer_config.dart`: constante de 48 mm, `sizeText`/`widthText`, mensajes.
- `mobile/lib/features/printing/label/label_renderer.dart`: textos, marcas de la prueba según el tamaño, ubicación de la oficina.
- `mobile/lib/features/printing/label_preview_screen.dart`, `printer_settings_screen.dart`, `label_printer_service.dart`: textos.
- `mobile/test/printing_test.dart`: valores esperados de 48 mm.

### 14.3 Pruebas

| Comando | Resultado |
|---|---|
| `flutter analyze` | No issues found |
| `flutter test` | **125 OK** |
| `flutter build apk --debug` | Compila; instalada sobre la anterior (sesión y configuración conservadas) |

**Comprobaciones de las pruebas:**
- **Tamaño:** 48 mm = 384 puntos (203 dpi) y 566 (300 dpi); la etiqueta mide 48,00 × 48,00 mm.
- **QR:** coincide punto por punto con el código, con zona de silencio.
- **Logo:** se conserva.
- **Protocolos:**
  - TSPL `SIZE 48 mm,48 mm` + `GAP 0,0` + `BITMAP 0,0,48,384`;
  - ZPL `^MNN^LL384^PW384` + `^GFA,18432`;
  - ESC/POS `GS v 0` 48 × 384, sin avance ni corte.
- **Avance:** 10 mm = 80 filas en blanco, con la etiqueta idéntica.
- **Ancho útil:** 48 mm aceptado; 47 mm (376 puntos) rechazado.
- **Rollo de etiquetas:** alto de 47 mm rechazado; 48 mm aceptado.

### 14.4 En el teléfono

- `docs/evidencias/impresion_movil/13_vista_previa_48mm.png`: vista previa del bien 050010257.
  - Muestra «Contenido 48,00 × 48,00 mm · 384 × 384 puntos a 203 dpi (sin escalar)».
  - El código va en un solo renglón, la oficina completa en dos renglones, y el QR y el logo están completos.
- **Perfil guardado por el usuario:** ESC/POS, 203 dpi, ancho 50 mm, rollo continuo, sin verificar.
  - Con la etiqueta de 384 puntos cabe en cualquier caso.
  - Conviene poner el ancho real del cabezal (**48 mm**).

### 14.5 Pendiente (físico)

1. Imprimir «Probar» en el rollo continuo y medir:
   - el cuadro, que debe ser **48 × 48 mm** y salir completo en los 4 lados;
   - el papel consumido (≈ 48 mm + márgenes del equipo);
   - el desplazamiento respecto del borde del papel;
   - la lectura del QR.
2. Si mide 48 × 48 mm, responder «Mide 48 × 48 mm»: el perfil queda verificado.
3. Imprimir la etiqueta de un bien de prueba y comprobar la legibilidad del código, los textos y el QR con la app.
4. **Rollo de etiquetas:** con ESC/POS no hay detección de separación. Para etiquetas troqueladas, el equipo debe ser TSPL o ZPL, con el alto y la separación medidos (alto ≥ 48 mm).

**Confirmación:** en este ajuste tampoco se modificaron `db_patrimonio`, los datos patrimoniales, las migraciones, el backend ni la plantilla web. La app no se desinstaló y el entorno aislado sigue activo.

---

## 15. Cambio 2026-10-09: estado del bien en la etiqueta

### 15.1 Origen del dato (sin endpoints, consultas al servidor ni estructuras nuevas)

**Estado del bien:**
- es `assets.asset_status`, el estado físico del bien;
- llega con la descarga de la campaña y se actualiza cuando se acepta una verificación sincronizada;
- en la app está en `AssetDetail.assetStatus`, el mismo dato que muestra la ficha;
- **no es** la sincronización, la asignación, la verificación, la baja administrativa (`operational_status`) ni el estado de impresión.

**Texto impreso:**
- es la **etiqueta oficial del catálogo** `cat_conditions`, que la app ya tiene descargado. Es igual a `Asset::CONDITION_OPTIONS` del sistema;
- textos: BUEN ESTADO, REGULAR, PARA REPARACION, MAL ESTADO, PARA BAJA;
- se toman tal cual, sin traducir ni añadir aclaraciones.
- **«NO DISPONIBLE»** aparece sólo si el bien no tiene estado o su valor no está en el catálogo oficial; no se deduce otro.

**Implementación:**
- `LabelData.condition` y `LabelData.conditionText` en `label/label_data.dart`;
- la vista previa lee el catálogo local con `assets.catalog('cat_conditions')`, la misma lectura que ya usa la ficha.

### 15.2 Ubicación en la etiqueta (48 × 48 mm, sin cambios de tamaño)

**Posición:** un renglón propio, **«ESTADO: <texto oficial>» en negrita**. Va en el bloque de datos de ancho completo, después de «Serie:» y antes del pie «PROPIEDAD DE EPS RIOJA S.A.».

**Orden del bloque:**
1. (Oficina, si no cabe en la columna izquierda)
2. Bien
3. Marca-Mod
4. Serie
5. **ESTADO**

**Reglas:**
- **Prioridad del estado:** su renglón se reserva **antes** que la denominación. Si el nombre del bien es largo, la denominación cede espacio (reduce la letra y, si aún no cabe, se abrevia con aviso, como antes); **el estado nunca se abrevia**.
- **Seguridad:** si el estado no cupiera completo, la etiqueta no se genera. Con los textos oficiales no ocurre.
- **Lo que no cambia:** el logo, el código, el año, la fecha, el QR (mismo contenido, 21 módulos, zona de silencio) y el pie.
- **Tamaño e impresión:** el tamaño sigue siendo **48 × 48 mm** (384 × 384 puntos a 203 dpi, 566 × 566 a 300 dpi). La imagen se envía 1:1 por ESC/POS, TSPL y ZPL sin cambios en los protocolos.

**Vista previa:**
- es la misma imagen de 1 bit que se envía;
- además muestra la fila «Estado del bien» con el valor que viene **de los mismos datos con que se dibujó la imagen** (`RenderedLabel.data`), no de una segunda lectura.

### 15.3 Archivos modificados

- `mobile/lib/features/printing/label/label_data.dart`: campo `condition` y `conditionText`.
- `mobile/lib/features/printing/label/label_renderer.dart`:
  - renglón «ESTADO» reservado antes de la denominación;
  - zonas de cada elemento (`regions`) y datos usados (`data`) en `RenderedLabel`.
- `mobile/lib/features/printing/label_preview_screen.dart`: catálogo local para el estado y la fila «Estado del bien».
- `mobile/test/printing_test.dart`: pruebas del estado.

No se modificaron otras pantallas, la configuración de impresoras, la sincronización, las campañas, las verificaciones ni los permisos.

### 15.4 Pruebas

| Comando | Resultado |
|---|---|
| `flutter analyze` | No issues found |
| `flutter test` | **130 OK** (125 anteriores + 5 nuevas) |
| `flutter build apk --debug` | Compila; instalada sobre la anterior (sesión y configuración conservadas) |

**Pruebas nuevas:**
- **Textos oficiales:** los cinco valores dan su texto oficial exacto; sin estado, vacío o fuera del catálogo («Nuevo») da «NO DISPONIBLE».
- **Estado del bien correcto:** se toma del `asset_status` del bien elegido, para los cinco estados.
- **Dibujo (a 203 y a 300 dpi):** para los cinco estados y «NO DISPONIBLE»:
  - tamaño 48 × 48 mm;
  - el estado está dentro de la etiqueta y tiene tinta;
  - no se superpone con el QR, el código, el logo ni la denominación;
  - el QR coincide punto por punto;
  - no hay avisos de recorte del estado.
- **Denominación y oficina muy largas:** el estado sigue completo y sin superposiciones.
- **Pantalla:**
  - en la base local de prueba, el bien 104 pasa a «Para Reparación»;
  - la vista previa muestra PARA REPARACION;
  - el trabajo TSPL enviado es **byte a byte** la etiqueta generada con ese estado;
  - el bien 102 conserva BUEN ESTADO.
- **Protocolos:** todas las pruebas anteriores de protocolos, tamaño, avance y errores pasan sin cambios.

**En el teléfono:** `docs/evidencias/impresion_movil/14_vista_previa_estado.png`, bien 050010257:
- en la imagen: «ESTADO: BUEN ESTADO» en negrita, completo, sin superponerse;
- en la ficha: «Estado del bien: BUEN ESTADO»;
- contenido 48,00 × 48,00 mm, 384 × 384 puntos.

### 15.5 Confirmación

**No se modificaron:**
- `db_patrimonio`;
- las migraciones;
- los datos patrimoniales;
- los códigos QR;
- el backend;
- la plantilla ni los servicios de impresión web (la etiqueta web no muestra el estado y sigue igual).

**Sin borrados:** no se eliminaron archivos ni evidencias.

**Entorno:**
- la app no se desinstaló;
- la base aislada no se reconstruyó;
- la sesión, el servidor aislado y el túnel ADB siguen activos.

**Impresión física:** pendiente de medir, como en §14.5.
