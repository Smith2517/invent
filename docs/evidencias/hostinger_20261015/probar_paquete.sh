#!/bin/bash
# Prueba del paquete Hostinger servido por un Apache de PRUEBA local (8095 HTTP, 8443 HTTPS con certificado de prueba),
# APP_ENV=production, FORCE_HTTPS=1, base db_patrimonio_hostinger_web_test. Sólo lectura salvo login/campaña en esa copia.
S=/c/Users/INFORM~1/AppData/Local/Temp/claude/C--xampp-htdocs-invent/6c251e21-0625-4dad-832a-63fcfed97643/scratchpad/hostinger
PKG=$(cat $S/pkg_prueba.txt)
H=http://127.0.0.1:8095
T=https://127.0.0.1:8443
J=$S/cookies.txt; rm -f $J
fails=0
ok() { if [ "$2" = "1" ]; then echo "OK     $1${3:+ — $3}"; else echo "FALLA  $1${3:+ — $3}"; fails=$((fails+1)); fi; }
code() { curl -k -s -o /dev/null -w "%{http_code}" "$@"; }

# ── HTTP: todo redirige o se rechaza ──
r=$(curl -s -o /dev/null -w "%{http_code} %{redirect_url}" $H/login)
ok "HTTP GET /login → 301 a https:// (FORCE_HTTPS=1)" $([[ $r == 301\ https://* ]] && echo 1) "$r"
r=$(curl -s -w " %{http_code}" -X POST -H "Content-Type: application/json" -d '{"username":"admin","password":"x"}' $H/api/mobile/auth/login)
ok "HTTP POST a la API móvil → 403, la petición no se procesa" $([[ $r == *" 403" ]] && echo 1) "$r"

# ── HTTPS: aplicación en la raíz del dominio ──
r=$(curl -k -s -o /dev/null -w "%{http_code} %{redirect_url}" $T/)
ok "HTTPS GET / → 302 a /login (aplicación en la raíz, sin /invent)" $([[ $r == "302 https://127.0.0.1:8443/login" ]] && echo 1) "$r"
hdr=$(curl -k -s -D - -o $S/login.html -c $J $T/login)
ok "HTTPS GET /login → 200" $(echo "$hdr" | grep -q "^HTTP/1.1 200" && echo 1)
ok "Cookie de sesión con Secure, HttpOnly y SameSite=Lax" $(echo "$hdr" | grep -i "^set-cookie: PHPSESSID" | grep -qi "secure; HttpOnly; SameSite=Lax" && echo 1) "$(echo "$hdr" | grep -i "^set-cookie" | sed 's/PHPSESSID=[^;]*/PHPSESSID=…/' | tr -d '\r')"
ok "Strict-Transport-Security sólo por HTTPS (HSTS_MAX_AGE=300)" $(echo "$hdr" | grep -qi "^strict-transport-security: max-age=300" && echo 1)
for h in "X-Frame-Options: SAMEORIGIN" "X-Content-Type-Options: nosniff" "Referrer-Policy: strict-origin-when-cross-origin" "Content-Security-Policy: frame-ancestors" "Permissions-Policy"; do
  ok "Cabecera $h" $(echo "$hdr" | grep -qi "^$h" && echo 1)
done
ok "Sin X-Powered-By" $(echo "$hdr" | grep -qi "^x-powered-by" || echo 1)
echo "       Cabecera Server (la fija el servidor web, no PHP): $(echo "$hdr" | grep -i '^server:' | tr -d '\r')"
ok "Recursos con la ruta base correcta (/assets/css/style.css, sin /invent ni /public)" $(grep -q 'href="https://127.0.0.1:8443/assets/css/style.css"' $S/login.html && echo 1)
ok "CSS servido" $([ "$(code $T/assets/css/style.css)" = 200 ] && echo 1)

# ── Inicio de sesión real con CSRF y regeneración de la sesión ──
csrf=$(grep -o 'name="csrf_token" value="[^"]*"' $S/login.html | head -1 | sed 's/.*value="//;s/"//')
antes=$(grep PHPSESSID $J | awk '{print $7}')
r=$(curl -k -s -o /dev/null -w "%{http_code} %{redirect_url}" -b $J -c $J -d "csrf_token=$csrf&username=admin&password=$ADMIN_PASS" $T/login)
despues=$(grep PHPSESSID $J | awk '{print $7}')
ok "Login del administrador por HTTPS → 302 al panel" $([[ $r == 302* ]] && echo 1) "$r"
ok "El identificador de sesión cambia al autenticarse" $([ -n "$antes" ] && [ "$antes" != "$despues" ] && echo 1)
r=$(curl -k -s -o /dev/null -w "%{http_code}" -b $J -X POST -d "year=2099&title=X&start_date=2099-01-01" $T/api/inventario/campana/crear)
ok "POST sin token CSRF → rechazado" $([ "$r" != 200 ] && echo 1) "HTTP $r"

# ── Asignaciones: sin campañas al inicio; el administrador crea una y el formulario aparece ──
curl -k -s -b $J $T/inventario/asignaciones -o $S/asig1.html
ok "«Asignar bienes» sin campañas: invita a crearlas (sin aviso de migraciones faltantes)" $(grep -q "No hay campañas registradas" $S/asig1.html && ! grep -q assignmentsUnavailable $S/asig1.html && echo 1)
curl -k -s -b $J $T/inventario/campanas -o $S/campanas.html
csrf2=$(grep -o 'name="csrf_token" value="[^"]*"' $S/campanas.html | head -1 | sed 's/.*value="//;s/"//')
r=$(curl -k -s -b $J -H "X-Requested-With: XMLHttpRequest" -d "csrf_token=$csrf2&year=2028&title=Campa%C3%B1a+PRUEBA+paquete&start_date=2028-01-01" $T/api/inventario/campana/crear)
ok "El administrador crea una campaña (copia de prueba)" $(echo "$r" | grep -q '"success":true' && echo 1) "$(echo $r | cut -c1-120)"
curl -k -s -b $J $T/inventario/asignaciones -o $S/asig2.html
ok "Con la campaña, el formulario de asignación aparece (responsable, oficinas, revisar)" $(grep -q 'id="assignCard"' $S/asig2.html && grep -q 'id="assignUser"' $S/asig2.html && grep -q 'id="fOffices"' $S/asig2.html && echo 1)
CID=$(grep -o 'campaignId = [0-9]*' $S/asig2.html | grep -o '[0-9]*$')
r=$(curl -k -s -b $J "$T/api/inventario/asignaciones/bienes?campaign_id=$CID&offices=39&state=unassigned")
ok "Búsqueda de bienes por oficina en la campaña creada (oficina 39 → 10 bienes)" $([ -n "$CID" ] && echo "$r" | grep -q '"total":10' && echo 1) "campaña $CID"

# ── API móvil por HTTPS ──
r=$(curl -k -s -w " %{http_code}" -X POST -H "Content-Type: application/json" -d '{}' $T/api/mobile/auth/login)
ok "HTTPS: login {} → 422 DEVICE_UUID_INVALID (esquema listo, llega a la validación)" $([[ $r == *DEVICE_UUID_INVALID*422 ]] && echo 1) "$r"
UUID=$(C:/xampp/php/php.exe -r '$b=random_bytes(16);$b[6]=chr((ord($b[6])&0x0f)|0x40);$b[8]=chr((ord($b[8])&0x3f)|0x80);echo vsprintf("%s%s-%s-%s-%s-%s%s%s",str_split(bin2hex($b),4));')
TOK=$(curl -k -s -X POST -H "Content-Type: application/json" -d "{\"username\":\"admin\",\"password\":\"$ADMIN_PASS\",\"device\":{\"uuid\":\"$UUID\"}}" $T/api/mobile/auth/login | grep -o '"access_token":"[^"]*"' | sed 's/.*:"//;s/"//')
r=$(curl -k -s -o /dev/null -w "%{http_code}" -H "Authorization: Bearer $TOK" $T/api/mobile/me)
ok "La cabecera Authorization llega a PHP a través del .htaccess (/api/mobile/me → 200)" $([ -n "$TOK" ] && [ "$r" = 200 ] && echo 1) "HTTP $r"
curl -k -s -o /dev/null -X POST -H "Authorization: Bearer $TOK" -H "Content-Type: application/json" -d '{}' $T/api/mobile/auth/logout
ok "Sin cabeceras CORS (ningún Access-Control-Allow-Origin)" $(curl -k -s -D - -o /dev/null -H "Origin: https://evil.example" $T/api/mobile/auth/login | grep -qi "access-control-allow-origin" || echo 1)

# ── Archivos: QR originales, rutas heredadas y bloqueos ──
QR=$(ls $PKG/public_html/assets/uploads/qrs | head -1)
ok "QR original por su ruta guardada (/public/assets/uploads/qrs/$QR)" $([ "$(code $T/public/assets/uploads/qrs/$QR)" = 200 ] && echo 1)
ok "QR por /assets/uploads/qrs/" $([ "$(code $T/assets/uploads/qrs/$QR)" = 200 ] && echo 1)
echo '<?php echo "EJECUTADO";' > $PKG/public_html/assets/uploads/prueba_no_ejecutar.php
r=$(curl -k -s -w " %{http_code}" $T/assets/uploads/prueba_no_ejecutar.php)
ok "Un .php en uploads NO se ejecuta (403)" $([[ $r != *EJECUTADO* ]] && [[ $r == *403 ]] && echo 1) "$(echo $r | tail -c 4)"
rm -f $PKG/public_html/assets/uploads/prueba_no_ejecutar.php
for p in /.env /.htaccess /assets/uploads/.htaccess /index.php.bak /x.sql /assets/; do
  c=$(code $T$p); ok "Bloqueado: $p" $([[ $c == 403 || $c == 404 ]] && echo 1) "HTTP $c"
done
for p in /app/Config/Config.php /.env.ejemplo /storage/logs/php-errores.log /../.env; do
  r=$(curl -k -s $T$p); ok "Fuera del alcance web: $p (sin contenido del archivo)" $(echo "$r" | grep -q "DB_PASS\|define('DB\|<?php" || echo 1)
done
echo; [ $fails -eq 0 ] && echo "Paquete verificado en Apache local de prueba" || echo "$fails FALLA(S)"
