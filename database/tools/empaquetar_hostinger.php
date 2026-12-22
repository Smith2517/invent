<?php
/**
 * INVENT · Paquete de archivos para Hostinger (2026-10-15). NO contiene secretos, respaldos, SQL, pruebas ni documentación
 * interna: sólo lo necesario para servir la aplicación.
 *
 *   php database/tools/empaquetar_hostinger.php <datos_produccion.sql> <carpeta_salida>
 *
 * Estructura generada (= contenido de la carpeta del dominio en Hostinger, p. ej. domains/inventario.epsrioja.com.pe/):
 *   .htaccess                  deniega todo (por si la raíz del dominio apuntara aquí por error)
 *   .env.ejemplo               plantilla de configuración de PRODUCCIÓN, sin credenciales
 *   LEEME_DESPLIEGUE_HOSTINGER.md
 *   app/                       código privado (fuera de la carpeta pública)
 *   storage/logs/              registro privado de errores (ERROR_LOG)
 *   public_html/               ÚNICA carpeta pública: index.php, assets/ (css, logo, QR) y su .htaccess
 * Config.php detecta public_html y sirve la aplicación desde la raíz del dominio.
 *
 * Las imágenes QR incluidas son exactamente las que referencian los bienes del SQL de datos indicado (se aborta si falta
 * alguna). Las imágenes originales del proyecto no se tocan.
 */
date_default_timezone_set('America/Lima');
$root = dirname(__DIR__, 2);
[$self, $datosSql, $salida] = array_pad($argv, 3, null);
if (!$datosSql || !is_file($datosSql) || !$salida || !is_dir($salida)) {
    fwrite(STDERR, "Uso: php database/tools/empaquetar_hostinger.php <datos_produccion.sql> <carpeta_salida>\n");
    exit(2);
}
$ts = date('Ymd_His');
$nombre = "invent_hostinger_{$ts}";
$dest = rtrim($salida, '/\\') . '/' . $nombre;
if (file_exists($dest)) {
    fwrite(STDERR, "ABORTADO: ya existe {$dest}\n");
    exit(1);
}
$fails = 0;
function check(string $l, bool $ok, string $d = ''): void
{
    global $fails;
    $ok || $fails++;
    printf("%-6s %s%s\n", $ok ? 'OK' : 'FALLA', $l, $d !== '' ? " — {$d}" : '');
}
function copiar(string $src, string $dst): void
{
    @mkdir(dirname($dst), 0755, true);
    if (!copy($src, $dst)) {
        fwrite(STDERR, "ABORTADO: no se pudo copiar {$src}\n");
        exit(1);
    }
}
function escribir(string $dst, string $contenido): void
{
    @mkdir(dirname($dst), 0755, true);
    file_put_contents($dst, $contenido);
}

// ── 1 · Código privado: app/ (sin los tutoriales de la librería FPDF) ────────────────────────────────────────────
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator("{$root}/app", FilesystemIterator::SKIP_DOTS));
$nApp = 0;
foreach ($it as $f) {
    $rel = substr(str_replace('\\', '/', $f->getPathname()), strlen(str_replace('\\', '/', $root)) + 1);
    if (str_starts_with($rel, 'app/ThirdParty/fpdf/tutorial/')) {
        continue;
    }
    copiar($f->getPathname(), "{$dest}/{$rel}");
    $nApp++;
}

// ── 2 · Carpeta pública: public_html ──────────────────────────────────────────────────────────────────────────
copiar("{$root}/public/index.php", "{$dest}/public_html/index.php");
copiar("{$root}/public/assets/css/style.css", "{$dest}/public_html/assets/css/style.css");
copiar("{$root}/public/assets/logo.png", "{$dest}/public_html/assets/logo.png");
// QR referenciados por los bienes del SQL de producción (rutas guardadas /public/assets/uploads/… o /assets/uploads/…)
preg_match_all('#(?:/public)?/assets/uploads/([A-Za-z0-9_./-]+\.(?:png|jpe?g|webp))#', file_get_contents($datosSql), $m);
$archivos = array_values(array_unique($m[1]));
$faltan = [];
foreach ($archivos as $rel) {
    if (str_contains($rel, '..')) {
        $faltan[] = $rel;
        continue;
    }
    $src = "{$root}/public/assets/uploads/{$rel}";
    is_file($src) ? copiar($src, "{$dest}/public_html/assets/uploads/{$rel}") : $faltan[] = $rel;
}
check('Imágenes referenciadas por los bienes del SQL incluidas (QR originales)', !$faltan, count($archivos) . ' archivos' . ($faltan ? '; faltan: ' . implode(', ', $faltan) : ''));
@mkdir("{$dest}/public_html/assets/uploads/qrs", 0755, true);

// ── 3 · .htaccess, plantilla de configuración y carpetas privadas ─────────────────────────────────────────────
escribir("{$dest}/public_html/.htaccess", <<<'HT'
# INVENT · public_html (Hostinger) — raíz pública de https://inventario.epsrioja.com.pe
# Sólo esta carpeta es accesible por URL. El código (app/), la configuración (.env) y los registros están en la carpeta
# superior, fuera del alcance web.

Options -Indexes
DirectoryIndex index.php
ServerSignature Off

# Archivos ocultos (.env, .htaccess, .git…) y de configuración, respaldo o registro: nunca por URL
<FilesMatch "^\.">
    Require all denied
</FilesMatch>
<FilesMatch "\.(?i:env|ini|log|sql|sqlite|md|bak|old|orig|swp|dist|ejemplo|example|sh|bat|lock|ya?ml|json|xml|txt)$">
    Require all denied
</FilesMatch>

<IfModule mod_headers.c>
    # La cabecera Server la añade el servidor y no se puede quitar en alojamiento compartido; X-Powered-By sí
    Header always unset X-Powered-By
    Header unset X-Powered-By
</IfModule>

<IfModule mod_rewrite.c>
    RewriteEngine On

    # HTTPS: ACTIVAR sólo cuando el certificado SSL esté instalado y verificado (o usar «Forzar HTTPS» en hPanel).
    # RewriteCond %{HTTPS} !=on
    # RewriteRule ^ https://%{HTTP_HOST}%{REQUEST_URI} [R=301,L]

    # La cabecera Authorization (token de la API móvil) debe llegar a PHP
    RewriteCond %{HTTP:Authorization} .
    RewriteRule .* - [E=HTTP_AUTHORIZATION:%{HTTP:Authorization}]

    # Rutas heredadas de la instalación local: los QR guardados como /public/assets/… se sirven desde /assets/…
    RewriteRule ^public/(assets/.+)$ $1 [L]

    # Todo lo que no sea un archivo existente pasa por el front controller
    RewriteCond %{REQUEST_FILENAME} !-f
    RewriteCond %{REQUEST_FILENAME} !-d
    RewriteRule ^ index.php [QSA,L]
</IfModule>

HT);
escribir("{$dest}/public_html/assets/uploads/.htaccess", <<<'HT'
# INVENT · archivos subidos o generados (fotos y QR): sólo imágenes, nunca ejecución de código
Options -Indexes
<FilesMatch ".*">
    Require all denied
</FilesMatch>
<FilesMatch "\.(?i:jpe?g|png|webp)$">
    Require all granted
</FilesMatch>
<IfModule mod_php.c>
    php_flag engine off
</IfModule>
<IfModule mod_headers.c>
    Header set X-Content-Type-Options "nosniff"
    Header set Content-Security-Policy "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'"
</IfModule>

HT);
$denegar = <<<'HT'
# INVENT · carpeta PRIVADA: nada aquí debe servirse por URL
<IfModule mod_authz_core.c>
    Require all denied
</IfModule>
<IfModule !mod_authz_core.c>
    Order deny,allow
    Deny from all
</IfModule>

HT;
// Carpeta del dominio (padre de public_html): NO puede denegar todo, porque el servidor también aplica a public_html los
// .htaccess de las carpetas superiores (se comprobó: «Require all denied» aquí bloquea el sitio entero). Sólo se protegen
// los archivos sensibles por nombre, por si la raíz web se configurara por error en esta carpeta.
escribir("{$dest}/.htaccess", <<<'HT'
# INVENT · carpeta del dominio (privada; la raíz web es public_html). No poner aquí «Require all denied»: se hereda a
# public_html y bloquearía el sitio. Sólo se niegan, por nombre, los archivos sensibles de esta carpeta.
Options -Indexes
<FilesMatch "^\.env|\.(?i:md|ejemplo|log|sql)$">
    <IfModule mod_authz_core.c>
        Require all denied
    </IfModule>
    <IfModule !mod_authz_core.c>
        Order deny,allow
        Deny from all
    </IfModule>
</FilesMatch>

HT);
escribir("{$dest}/app/.htaccess", $denegar);
escribir("{$dest}/storage/.htaccess", $denegar);
escribir("{$dest}/storage/logs/.htaccess", $denegar);
escribir("{$dest}/.env.ejemplo", <<<'ENV'
# INVENT · Configuración de PRODUCCIÓN (Hostinger) — PLANTILLA SIN CREDENCIALES.
# Copie este archivo como ".env" en esta MISMA carpeta privada (junto a app/, fuera de public_html) y complete los
# valores EN EL SERVIDOR. No lo suba a Git ni lo comparta.

APP_ENV=production
BASE_URL=https://inventario.epsrioja.com.pe

# Base de datos creada en hPanel (Bases de datos → MySQL). Use una contraseña larga y única.
DB_HOST=localhost
DB_NAME=
DB_USER=
DB_PASS=

# Registro privado de errores (ruta relativa a esta carpeta; no es accesible por URL)
ERROR_LOG=storage/logs/php-errores.log

# HTTPS. Ponga FORCE_HTTPS=1 SÓLO cuando el certificado SSL esté instalado y verificado (redirige HTTP a HTTPS).
FORCE_HTTPS=0
# HSTS: déjelo en 0 hasta comprobar HTTPS. Luego 300 y, tras varios días sin problemas, 31536000.
HSTS_MAX_AGE=0
# Sólo si un proxy propio delante del sitio fija X-Forwarded-Proto (en alojamiento compartido normal: 0)
TRUST_PROXY=0

ENV);
if (is_file("{$root}/docs/DESPLIEGUE_HOSTINGER.md")) {
    copiar("{$root}/docs/DESPLIEGUE_HOSTINGER.md", "{$dest}/LEEME_DESPLIEGUE_HOSTINGER.md");
}

// ── 4 · Controles: nada sensible ni de pruebas dentro del paquete ─────────────────────────────────────────────
$todos = [];
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dest, FilesystemIterator::SKIP_DOTS)) as $f) {
    $todos[] = substr(str_replace('\\', '/', $f->getPathname()), strlen(str_replace('\\', '/', $dest)) + 1);
}
sort($todos);
$prohibidos = array_filter($todos, fn($r) => preg_match('#(^|/)\.env$|\.sql$|\.xlsx$|\.py$|^(tests|docs|mobile|scratch|database)/|(^|/)\.git#i', $r));
check('Sin .env, SQL, Excel, Python, pruebas, documentación interna, app móvil ni respaldos', !$prohibidos, implode(', ', $prohibidos));
$secretos = [];
foreach ($todos as $r) {
    $c = file_get_contents("{$dest}/{$r}");
    if (preg_match('/\$2y\$1\d\$|admin123|BEGIN (RSA |EC )?PRIVATE KEY|inv_at_[A-Za-z0-9]{10}|^DB_PASS=\S+/m', $c)) {
        $secretos[] = $r;
    }
}
check('Sin secretos (hashes, contraseñas, claves privadas, tokens, DB_PASS con valor)', !$secretos, implode(', ', $secretos));
$publicos = array_filter($todos, fn($r) => str_starts_with($r, 'public_html/'));
$ejecutables = array_filter($publicos, fn($r) => preg_match('/\.(php|phtml|phar)$/i', $r) && $r !== 'public_html/index.php');
check('En public_html sólo hay un PHP: index.php', !$ejecutables, implode(', ', $ejecutables));
$rutasLocales = [];
foreach ($todos as $r) {
    if (preg_match('/\.(php|htaccess|ejemplo)$|\.htaccess$/', $r) && preg_match('#127\.0\.0\.1:\d+|localhost:\d+|192\.168\.\d+\.\d+#', file_get_contents("{$dest}/{$r}"))) {
        $rutasLocales[] = $r;
    }
}
check('Sin URL locales con puerto ni IP de pruebas en el código y la configuración', !$rutasLocales, implode(', ', $rutasLocales));

// ── 5 · Manifiesto, zip y SHA-256 ─────────────────────────────────────────────────────────────────────────────
$manifiesto = '';
foreach ($todos as $r) {
    $manifiesto .= hash_file('sha256', "{$dest}/{$r}") . " *{$r}\n";
}
file_put_contents("{$dest}.manifiesto.sha256", $manifiesto);
$zip = new ZipArchive();
if ($zip->open("{$dest}.zip", ZipArchive::CREATE | ZipArchive::EXCL) !== true) {
    fwrite(STDERR, "ABORTADO: no se pudo crear el zip\n");
    exit(1);
}
foreach ($todos as $r) {
    $zip->addFile("{$dest}/{$r}", $r);
}
$zip->close();
$h = hash_file('sha256', "{$dest}.zip");
file_put_contents("{$dest}.zip.sha256", "{$h} *{$nombre}.zip\n");
printf("\n%d archivos (app: %d) · %s.zip (%s bytes)\nSHA-256 %s\n", count($todos), $nApp, $dest, number_format(filesize("{$dest}.zip"), 0, ',', '.'), $h);
exit($fails === 0 ? 0 : 1);
