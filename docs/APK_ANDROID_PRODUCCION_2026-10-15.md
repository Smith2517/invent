# INVENT Android — Logo, configuración de producción y APK de pruebas (2026-10-15)

## APK entregado

| Dato | Valor |
|---|---|
| Archivo | `C:\respaldos\patrimonio\android_20261015\INVENT-1.0.0-build2-produccion-PRUEBAS-firma-depuracion.apk` (156.311.630 bytes) |
| SHA-256 | `8f759e44a6a76113d597655fb36da6494f55fd2ab039bf41aa7bf83592f9f0ea`, también en el `.sha256` junto al APK |
| Copia de compilación | `C:\xampp\htdocs\invent\mobile\build\app\outputs\flutter-apk\app-debug.apk` (idéntica) |
| Nombre visible | **INVENT** |
| Paquete | `com.epsrioja.invent_mobile` (sin cambios) |
| Versión | `versionName 1.0.0`, `versionCode 2`. La compilación se marcó como 2 para distinguirla de las de prueba anteriores (1); `pubspec.yaml` no se modificó |
| SDK | `minSdk 24`, `targetSdk 36`; arquitecturas `arm64-v8a`, `armeabi-v7a` (y `x86_64` de librerías nativas) |
| API | `https://inventario.epsrioja.com.pe/api/mobile` (de `env/produccion.json`: `INVENT_ENV=prod`, `INVENT_ALLOW_HTTP=false`) |
| Modo y firma | **Depuración**, firmado con la **clave de depuración** de este equipo (certificado «CN=Android Debug», esquema APK v2 verificado con `apksigner`). **Sólo para instalación y pruebas, NO para distribución pública** |

**Por qué en modo depuración:**

- No existe una clave de producción (no hay almacén de claves ni `key.properties`; `build.gradle` firma la publicación con la clave de depuración).
- El modo depuración es el único probado antes en el teléfono. La compilación de publicación aplica la reducción de código R8, nunca probada con SQLCipher ni con el canal Bluetooth de la app.
- No había un dispositivo ni un emulador conectado para comprobarla.

## Logo

- **Archivos de origen:**
  - `favicon-32.png` es un PNG real de 32×32: la mascota de EPS RIOJA (la gota con el abanico verde);
  - `apple-touch-icon.png` (180×180) es el mismo logo;
  - ambos son demasiado pequeños para el icono adaptativo (432 px), así que se usó **la misma mascota** recortada de `eps-rioja-logo.png` (725×465, sin el texto «EPS RIOJA»). No se inventó ningún logo;
  - los tres originales quedan **sin cambios** (SHA-256 comprobado).
- **Herramienta reproducible:** `mobile/tool/generar_iconos.php` (PHP GD).
  - **Icono clásico** `mipmap-*/ic_launcher.png` (48, 72, 96, 144 y 192 px): fondo blanco redondeado y la mascota centrada, sin deformar.
  - **Icono adaptativo** (Android 8+): `mipmap-anydpi-v26/ic_launcher.xml` con fondo blanco (`values/ic_launcher_background.xml`) y primer plano `mipmap-*/ic_launcher_foreground.png` (108 a 432 px). La mascota ocupa 54 de 108 dp, dentro de la zona segura: no se recorta ni con máscara circular ni con máscara cuadrada. Vista previa: `docs/evidencias/apk_20261015/icono_adaptativo_mascaras.png`.
- **Reemplazo:** antes la app usaba el icono genérico de Flutter. Los iconos anteriores se guardaron fuera del proyecto. Los iconos del APK son idénticos a los generados (hash comprobado).
- **Sin cambios:** el logo del portal web y los demás recursos.

## Nombre visible

«INVENT» en:

- la etiqueta del launcher (`AndroidManifest.xml`) y el título de la app;
- el inicio de sesión y la cabecera del panel;
- los mensajes «Ajustes > Aplicaciones > INVENT», que deben coincidir con el nombre en Android.

Antes decía «Invent EPS».

## Comprobaciones

| Comprobación | Resultado |
|---|---|
| Flutter / Dart | 3.44.4 / 3.12.2. Dependencias sin cambios (`pubspec.lock` idéntico) |
| `flutter analyze` | Sin incidencias |
| `flutter test` | **148/148**, dos veces seguidas |
| Compilación | `flutter build apk --debug --dart-define-from-file=env/produccion.json --target-platform android-arm,android-arm64 --build-name=1.0.0 --build-number=2`: correcta (Gradle 114,5 s) |
| `aapt2` | Paquete, versión, etiqueta «INVENT», icono adaptativo y permiso INTERNET correctos |
| `apksigner verify` | Firma válida (v2), un firmante: «Android Debug» |
| URL incorporada | Contiene `https://inventario.epsrioja.com.pe`; **no** contiene `127.0.0.1:8099`, `192.168.0.10` ni la versión «dispositivo». Las 3 apariciones de `localhost:8080` son comentarios del propio código fuente de Flutter (un ejemplo de traza), no configuración |
| Secretos | Ninguno: ni contraseñas, ni tokens, ni claves privadas, ni `.env`, ni datos de prueba |
| TLS | Sin código que desactive la validación de certificados (`badCertificateCallback` o `HttpOverrides`): se usa la validación estándar del sistema |
| HTTP | Prohibido en la configuración de la app: con `INVENT_ENV=prod` cualquier URL que no sea HTTPS se rechaza (`produccion_config_test`). **Limitación del modo depuración:** el manifiesto de depuración declara `usesCleartextTraffic=true` para el entorno local de pruebas. Una versión de publicación firmada usaría el manifiesto principal, que lo prohíbe |
| Instalación de prueba | **No realizada:** no hay emulador configurado ni dispositivo conectado. No se instaló en ningún teléfono |

**Corrección de una prueba:** `test/widget_test.dart` («login correcto…») fallaba siempre. La pantalla Campañas se carga dos veces: al iniciar, porque las pestañas ya están construidas, y al cambiar de pestaña. La prueba comprobaba justo entre ambas cargas. Ahora exige que la lista quede estable en dos comprobaciones seguidas. El comportamiento de la app no cambió.

## Instalación (manual)

1. **Copiar e instalar:** copie el APK al teléfono y ábralo, permitiendo «instalar aplicaciones de origen desconocido» para el gestor de archivos.
2. **Actualización sobre una instalación anterior:** si el teléfono ya tiene una versión de prueba firmada en **este mismo equipo** (misma clave de depuración), se instala como actualización (versionCode 2 > 1) y **conserva los datos**. Con otra firma, Android rechazará la actualización: no desinstale sin antes sincronizar las operaciones pendientes.
3. **Primer inicio de sesión:**
   - pedirá iniciar sesión, porque los tokens anteriores eran de los servidores de prueba;
   - se usarán las credenciales del sistema de producción;
   - la API debe estar ya publicada por HTTPS (con `APP_ENV=production` el servidor rechaza HTTP).

## Archivos modificados o nuevos

- **Iconos y recursos:** `mobile/android/app/src/main/res/mipmap-*/ic_launcher.png`, `mipmap-*/ic_launcher_foreground.png`, `mipmap-anydpi-v26/ic_launcher.xml` y `values/ic_launcher_background.xml`.
- **Nombre:** `mobile/android/app/src/main/AndroidManifest.xml` (etiqueta) y los textos de `lib/app.dart`, `login_screen.dart`, `dashboard_screen.dart`, `scanner_screen.dart`, `printer_settings_screen.dart` y `verify_screen.dart`.
- **Pruebas:** `mobile/test/widget_test.dart` (nombre y espera estable).
- **Herramienta nueva:** `mobile/tool/generar_iconos.php`.

**Sin cambios:**

- el identificador del paquete, las dependencias, `pubspec.yaml`, la lógica de autenticación, sincronización, asignaciones y operaciones pendientes, y el almacenamiento cifrado;
- las bases de datos y el servidor web;
- no se publicó nada en Git.
