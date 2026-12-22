# INVENT — Instalación en Hostinger (https://inventario.epsrioja.com.pe)

Guía para instalar el paquete `invent_hostinger_*.zip` y los SQL de producción. No se probó en el servidor remoto: cada paso indica qué comprobar en hPanel. **No avance de un paso al siguiente si la comprobación falla.**

## 0. Contenido del paquete y estructura en el servidor

```
<carpeta del dominio>/              ← PRIVADA (no se sirve por URL)
├── .htaccess                       niega .env, *.md, *.ejemplo, *.log y *.sql por nombre
├── .env.ejemplo                    plantilla → copiar como .env y completar EN EL SERVIDOR
├── LEEME_DESPLIEGUE_HOSTINGER.md   esta guía
├── app/                            código (con .htaccess «Require all denied»)
├── storage/logs/                   registro privado de errores (ERROR_LOG)
└── public_html/                    ÚNICA carpeta pública (raíz web del dominio)
    ├── .htaccess                   reescritura al front controller, bloqueos y HTTPS (comentado)
    ├── index.php                   único PHP público
    └── assets/                     css, logo y uploads/qrs (19 QR originales); uploads/.htaccess impide ejecutar código
```

La aplicación detecta `public_html` y se sirve desde la **raíz del dominio**: no lleva `/invent` ni `/public`.

## 1. Requisitos (verificados contra el código)

| Requisito | Valor |
|---|---|
| PHP | **8.1 o superior** (el código usa el tipo `never`). Recomendado **8.2**, la versión probada (8.2.12) |
| Extensiones PHP | `pdo_mysql`, `gd` (QR e imágenes), `fileinfo` (validación de imágenes), `mbstring`, `iconv`, `json`, `session` |
| Base de datos | Probada en **MariaDB 10.4**. Necesita restricciones CHECK (MariaDB ≥ 10.2 o MySQL ≥ 8.0.16) y **disparadores** (privilegio `TRIGGER`) |
| Escritura | `public_html/assets/uploads/` (fotos y QR) y `storage/logs/` |
| Límites recomendados | `upload_max_filesize` ≥ 8M y `post_max_size` ≥ 16M (la app limita cada imagen a 5 MB; la evidencia móvil viaja en base64); `memory_limit` ≥ 256M (GD procesa imágenes de hasta 8000 px); `max_execution_time` 60 |
| Recursos externos (navegador) | cdn.jsdelivr.net, cdnjs.cloudflare.com, code.jquery.com, cdn.datatables.net, unpkg.com, fonts.googleapis.com |
| App móvil | Sólo HTTPS. Compilar con `env/produccion.json` (§7) |

En hPanel, la versión, las extensiones y los límites se configuran en **Avanzado → Configuración de PHP**. Esa opción existe en los planes de alojamiento compartido; los nombres de los menús pueden variar según la versión del panel.

## 2. Dominio y carpeta (hPanel)

1. **Verifique a qué alojamiento apunta el dominio:** en **Sitios web / Dominios**, `inventario.epsrioja.com.pe` debe figurar en la cuenta de Hostinger correcta. Esta guía no cambia DNS. Si el dominio no aparece o apunta a otro servidor, **deténgase**: el DNS lo gestiona quien administra `epsrioja.com.pe`.
2. **Identifique la raíz web** (document root) que hPanel asignó a `inventario.epsrioja.com.pe`:
   - **Caso A (recomendado), sitio propio:** suele ser `domains/inventario.epsrioja.com.pe/public_html`. Suba el **contenido del zip** a `domains/inventario.epsrioja.com.pe/`. El zip trae su `public_html/`; reemplace la que creó hPanel, salvo que contenga algo suyo.
   - **Caso B, subdominio dentro de otro sitio:** hPanel suele usar una carpeta dentro del `public_html` del dominio principal, p. ej. `domains/epsrioja.com.pe/public_html/inventario`.
     - Si el panel permite elegir una **carpeta personalizada**, cree una carpeta FUERA del `public_html` principal, suba allí el contenido del zip y apunte el subdominio a su `public_html`.
     - Si no se puede, súbalo dentro de `.../public_html/inventario/` y apunte el subdominio a `.../public_html/inventario/public_html`.

     En ese caso el código queda bajo el sitio principal, protegido sólo por los `.htaccess` del paquete. Compruébelo en el §6 (punto 6) con el dominio principal: `https://epsrioja.com.pe/inventario/app/Config/Config.php` y `https://epsrioja.com.pe/inventario/.env` deben dar **403 o 404**.
3. **No ponga** `Require all denied` en la carpeta padre de `public_html`: el servidor lo hereda y bloquea todo el sitio (se comprobó en las pruebas). El `.htaccess` incluido en esa carpeta sólo niega archivos sensibles por nombre.

## 3. Subir los archivos

1. **Subir y descomprimir:** en **Archivos → Administrador de archivos**, suba `invent_hostinger_<fecha>.zip` a la carpeta elegida y descomprímalo allí.
2. **Comprobar la integridad:** compare el SHA-256 del zip con `invent_hostinger_<fecha>.zip.sha256` antes de subirlo. El manifiesto `.manifiesto.sha256` lista cada archivo.
3. **Permisos:** carpetas 755 y archivos 644. `public_html/assets/uploads/qrs` y `storage/logs` deben poder escribirse (con PHP ejecutándose como el usuario de la cuenta, 755 basta). **Nunca 777.**
4. **No suba** respaldos, SQL, `.env` locales, `tests/`, `docs/` ni la carpeta `mobile/`. El paquete ya los excluye.

## 4. Base de datos

1. **Crear la base y el usuario:** en **Bases de datos → Bases de datos MySQL**. hPanel antepone un prefijo, p. ej. `u123456789_`.
   - **Contraseña:** larga (20 caracteres o más), única, generada por un gestor de contraseñas. No la reutilice ni la envíe por correo.
   - **Privilegios:** el usuario de la aplicación sólo necesita SELECT, INSERT, UPDATE, DELETE y, para la importación, CREATE, ALTER, INDEX, REFERENCES, TRIGGER y LOCK TABLES. hPanel suele asignar todos los privilegios sobre esa base; si phpMyAdmin le permite restringirlos después de importar, deje sólo los de uso.
2. **Verificar los archivos SQL:** `sha256sum -c SHA256SUMS_hostinger_<fecha>.txt` (en Windows: `CertUtil -hashfile <archivo> SHA256`).
3. **Importar con phpMyAdmin,** en este orden, sobre la base **vacía**:
   1. `invent_produccion_<fecha>_estructura.sql`: 22 tablas, claves, índices, CHECK y 7 disparadores, sin `DROP TABLE` ni `DEFINER`;
   2. `invent_produccion_<fecha>_datos.sql`: 713 bienes, maestros, el administrador y la auditoría de conciliación.

   Las migraciones 014 y 015 **ya están incluidas** en la estructura: no las ejecute aparte (se negarían: «ya aplicada»).
4. **Si la importación de disparadores falla** (p. ej. error `1419 … SUPER privilege and binary logging is enabled`):
   - es una restricción del proveedor: solicite a soporte de Hostinger que habilite la creación de disparadores (`log_bin_trust_function_creators`) o que los cree;
   - mientras falten, la aplicación lo detecta y mantiene **cerradas** la API móvil y la asignación (respuesta «instalación incompleta»): no funciona a medias.
5. **Comprobar en phpMyAdmin:**
   ```sql
   SELECT COUNT(*) FROM assets;                 -- 713
   SELECT COUNT(*) FROM users;                  -- 1 (admin)
   SELECT COUNT(*) FROM inventory_campaigns;    -- 0
   SELECT COUNT(*) FROM inventory_campaign_assignment_assets;  -- 0
   SELECT TRIGGER_NAME FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = DATABASE();  -- 7
   ```

## 5. Configuración (.env)

1. **Crear el `.env`:** en la carpeta PRIVADA (junto a `app/`), copie `.env.ejemplo` como `.env` y complete `DB_NAME`, `DB_USER` y `DB_PASS` con los datos del §4. Deje `APP_ENV=production` y `BASE_URL=https://inventario.epsrioja.com.pe`.
2. **`ERROR_LOG=storage/logs/php-errores.log`:** los errores se registran ahí. Al público sólo se muestra un mensaje genérico con un número de referencia.
3. **Permisos de `.env`:** 600 o 640.
4. **`FORCE_HTTPS` y `HSTS_MAX_AGE`:** déjelos en **0** hasta completar el §6.

## 6. SSL y HTTPS

1. **Instalar el certificado:** en **Seguridad → SSL**, instale o compruebe el certificado de `inventario.epsrioja.com.pe`. Hostinger ofrece certificados gratuitos.
2. **Verificar el certificado:** abra `https://inventario.epsrioja.com.pe/login`. El navegador no debe advertir y el certificado debe estar **vigente** y **cubrir ese nombre**. Puede verlo en el candado o con `openssl s_client -connect inventario.epsrioja.com.pe:443 -servername inventario.epsrioja.com.pe`. **No continúe** si hay advertencias.
3. **Forzar HTTPS:** cuando el paso 2 esté bien:
   - ponga `FORCE_HTTPS=1` en el `.env`; PHP redirige GET y HEAD con 301 y rechaza otros métodos por HTTP;
   - **y además** active «Forzar HTTPS» en hPanel o descomente las dos líneas de HTTPS en `public_html/.htaccess`.
4. **Probar desde una terminal:**
   - `curl -I http://inventario.epsrioja.com.pe/login` → `301` hacia `https://…`;
   - `curl -i -X POST https://inventario.epsrioja.com.pe/api/mobile/auth/login -H "Content-Type: application/json" -d "{}"` → **422 `DEVICE_UUID_INVALID`**. Eso indica que la API está lista: el esquema está completo y la petición llega a la validación;
   - la misma petición por `http://` → **403**: la API nunca procesa credenciales por HTTP.
5. **Si por HTTPS la API responde `403 HTTPS_REQUIRED`:**
   - el servidor no está informando HTTPS a PHP;
   - sólo si hay un proxy o CDN propio delante que envíe `X-Forwarded-Proto`, ponga `TRUST_PROXY=1`;
   - si no, consulte a soporte. **No desactive la comprobación.**
6. **Comprobaciones de exposición:** deben dar **403 o 404**, nunca contenido:
   - `/.env`, `/.htaccess`, `/app/Config/Config.php`, `/storage/logs/php-errores.log`, `/assets/uploads/`, `/x.sql`;
   - en el caso B, además las mismas rutas bajo el dominio principal (§2).
7. **HSTS:** sólo después de varios días sin problemas por HTTPS, ponga `HSTS_MAX_AGE=300`. Tras otra semana, súbalo a `31536000`. Con HSTS activo, el navegador no volverá a aceptar HTTP para el dominio: no lo active antes de tener el certificado renovándose solo.

**Mientras HTTPS no esté operativo:**

- la API móvil **no acepta** credenciales ni tokens: responde 403 `HTTPS_REQUIRED` con `APP_ENV=production`;
- la app de producción tampoco se conecta, porque exige HTTPS;
- no publique la app ni entregue el APK de producción hasta completar este paso.

## 7. Aplicación Android

1. **Archivo de configuración:** `mobile/env/produccion.json` (en el proyecto, no en el paquete) apunta a `https://inventario.epsrioja.com.pe` con `INVENT_ENV=prod`. La app rechaza HTTP en producción.
2. **Compilar:** `flutter build apk --release --dart-define-from-file=env/produccion.json`.
3. **Firma:** hoy `android/app/build.gradle` firma la versión de publicación con la **clave de depuración**. Para distribuir, cree un almacén de claves propio, guárdelo fuera del repositorio y configure `signingConfigs.release`. Es una decisión pendiente y no está hecha.

## 8. Comprobación posterior al despliegue

- [ ] `https://inventario.epsrioja.com.pe/` redirige a `/login`, sin advertencias de certificado.
- [ ] Inicio de sesión con el administrador. **Cambie de inmediato su contraseña** desde Usuarios: la base conserva la contraseña existente.
- [ ] Bienes: 713, con sus códigos. Un bien con QR muestra su imagen.
- [ ] «Asignar bienes» pide crear una campaña (la base no trae ninguna). Cree la campaña real, agregue responsables (usuarios con rol Inventariador) y asigne por oficina y por bien.
- [ ] Un bien ya asignado a otro responsable se rechaza, sin guardar nada.
- [ ] API: 422 por HTTPS y 403 por HTTP (§6).
- [ ] App de producción: inicio de sesión de un responsable, descarga de **sólo** sus bienes y sincronización.
- [ ] Exposición (§6, punto 6): todo da 403 o 404.
- [ ] Cabeceras en la respuesta de `/login`: `X-Frame-Options`, `X-Content-Type-Options`, `Referrer-Policy`, `Content-Security-Policy`, `Permissions-Policy` y cookie de sesión con `Secure; HttpOnly; SameSite=Lax`.
- [ ] `storage/logs/php-errores.log` no muestra errores después de usar el sistema.

## 9. Respaldo y recuperación

- **Base de datos:**
  - **automático:** hPanel ofrece copias automáticas (**Archivos → Copias de seguridad**); compruebe la frecuencia de su plan;
  - **manual:** antes de cada cambio, phpMyAdmin → Exportar → SQL (estructura, datos y disparadores);
  - guarde los respaldos **fuera** del servidor, con fecha y SHA-256.
- **Archivos:** descargue `public_html/assets/uploads/` (fotos y QR generados) y el `.env`. El `.env` contiene credenciales: guárdelo cifrado.
- **Recuperación:**
  1. cree una base vacía;
  2. importe el respaldo más reciente, o la estructura y los datos iniciales;
  3. restaure `uploads/`;
  4. revise el `.env`;
  5. repita el §8.
- **Prueba:** al menos una vez, restaure un respaldo en una base aparte y compruebe las cantidades (bienes, usuarios, campañas).

## 10. Limitaciones del alojamiento compartido (requieren hPanel o soporte)

- **Cabecera `Server`:** la fija el servidor web (en Hostinger suele indicar el producto, p. ej. LiteSpeed). No se puede quitar desde PHP ni desde `.htaccess`. Sí se quita `X-Powered-By` (`.htaccess` y PHP).
- **Disparadores:** pueden requerir intervención de soporte (§4).
- **SSL, «Forzar HTTPS», versión de PHP, extensiones y límites:** se gestionan en hPanel.
- **Permisos del usuario de base de datos:** el panel puede no permitir restringirlos más.
