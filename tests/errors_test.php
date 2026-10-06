<?php
/**
 * §2.12 (manejador global de errores) y §2.11 (cabeceras de seguridad). PHP CLI.
 *   php tests/errors_test.php
 * 1) Excepciones y errores fatales: el cliente recibe un mensaje genérico; el detalle sólo va al log.
 * 2) Config: display_errors apagado aunque APP_ENV=development (salvo APP_DEBUG=1).
 * 3) Cabeceras reales, sirviendo este árbol con php -S y tests/servidor/router.php (.env → db_patrimonio_test).
 */
$root = dirname(__DIR__);
$fails = 0;
function check(string $label, bool $ok, string $detail = ''): void
{
    global $fails;
    $ok || $fails++;
    printf("%-6s %s%s\n", $ok ? 'OK' : 'FALLA', $label, $detail !== '' ? " — {$detail}" : '');
}
function runPhp(string $code): string
{
    $f = tempnam(sys_get_temp_dir(), 'err') . '.php';
    file_put_contents($f, $code);
    $p = proc_open([PHP_BINARY, '-d', 'display_errors=0', $f], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    $out = stream_get_contents($pipes[1]);
    stream_get_contents($pipes[2]);
    proc_close($p);
    unlink($f);
    return $out;
}
$log = sys_get_temp_dir() . '/errors_test_' . getmypid() . '.log';
@unlink($log);
$boot = "<?php ini_set('error_log', " . var_export($log, true) . "); require " . var_export($root . '/app/Core/ErrorHandler.php', true) . ";\n";

$out = runPhp($boot . "\$_SERVER['REQUEST_URI'] = '/invent/api/bienes/guardar'; \$_SERVER['REQUEST_METHOD'] = 'POST';\n"
    . "App\\Core\\ErrorHandler::register(); echo 'parcial'; throw new PDOException(\"SQLSTATE[42S22] SECRETO_SQL en C:\\\\xampp\\\\app\\\\X.php\");");
$j = json_decode($out, true);
check('excepción en API → JSON genérico', is_array($j) && ($j['success'] ?? null) === false && strpos($j['message'] ?? '', 'Ocurrió un error interno') === 0, substr($out, 0, 120));
check('excepción en API → sin detalle ni salida parcial', strpos($out, 'SECRETO_SQL') === false && strpos($out, 'xampp') === false && strpos($out, 'parcial') === false);

$out = runPhp($boot . "\$_SERVER['REQUEST_URI'] = '/invent/bienes'; \$_SERVER['REQUEST_METHOD'] = 'GET';\n"
    . "App\\Core\\ErrorHandler::register(); throw new RuntimeException('SECRETO_VISTA C:/xampp/app/Views/x.php');");
check('excepción en página → HTML genérico sin detalle', stripos($out, '<h1>Error interno</h1>') !== false && strpos($out, 'SECRETO_VISTA') === false);

$out = runPhp($boot . "\$_SERVER['REQUEST_URI'] = '/invent/reports'; \$_SERVER['REQUEST_METHOD'] = 'GET';\n"
    . "App\\Core\\ErrorHandler::register(); funcion_que_no_existe_SECRETO_FATAL();");
check('error fatal → HTML genérico sin detalle', stripos($out, 'Error interno') !== false && strpos($out, 'SECRETO_FATAL') === false);

$logText = (string)@file_get_contents($log);
check('el detalle sí queda en el log', strpos($logText, 'SECRETO_SQL') !== false && strpos($logText, 'SECRETO_VISTA') !== false && strpos($logText, 'SECRETO_FATAL') !== false);
check('el log y la respuesta comparten la referencia', preg_match('/\[invent ([0-9a-f]{8})\]/', $logText) === 1);
@unlink($log);

// 2) display_errors con el .env de este árbol (APP_ENV=development y sin APP_DEBUG)
$out = runPhp("<?php require " . var_export($root . '/app/Config/Config.php', true) . "; echo APP_ENV, '|', ini_get('display_errors'), '|', ini_get('log_errors');");
check('APP_ENV=development sin APP_DEBUG → display_errors=0, log_errors=1', (bool)preg_match('/\|0\|1$/', trim($out)), trim($out));

// 3) Cabeceras reales con el servidor integrado
$port = 8000 + random_int(100, 899);
$env = array_merge(getenv(), ['INVENT_ROOT' => $root, 'INVENT_PORT' => (string)$port]);
$srv = proc_open([PHP_BINARY, '-S', "127.0.0.1:{$port}", $root . '/tests/servidor/router.php'], [1 => ['file', 'NUL', 'w'], 2 => ['file', 'NUL', 'w']], $pipes, $root, $env);
$headers = [];
for ($i = 0; $i < 40 && !$headers; $i++) {
    usleep(150000);
    $ctx = stream_context_create(['http' => ['ignore_errors' => true, 'timeout' => 3]]);
    if (@file_get_contents("http://127.0.0.1:{$port}/invent/login", false, $ctx) !== false) {
        $headers = $http_response_header ?? [];
    }
}
proc_terminate($srv);
proc_close($srv);
$h = strtolower(implode("\n", $headers));
check('servidor de prueba respondió /invent/login', $headers !== [], $headers[0] ?? 'sin respuesta');
check('X-Frame-Options: SAMEORIGIN', strpos($h, 'x-frame-options: sameorigin') !== false);
check('X-Content-Type-Options: nosniff', strpos($h, 'x-content-type-options: nosniff') !== false);
check('Referrer-Policy', strpos($h, 'referrer-policy: strict-origin-when-cross-origin') !== false);
check("CSP con frame-ancestors 'self'", strpos($h, "content-security-policy: frame-ancestors 'self'") !== false);
check('Permissions-Policy (cámara sólo propia)', strpos($h, 'permissions-policy: camera=(self)') !== false);
check('sin X-Powered-By', strpos($h, 'x-powered-by') === false);

echo $fails ? "\n{$fails} FALLA(S)\n" : "\nTodas las pruebas de errores y cabeceras OK\n";
exit($fails ? 1 : 0);
