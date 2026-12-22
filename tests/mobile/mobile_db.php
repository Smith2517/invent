<?php
/**
 * Base AISLADA de las pruebas móviles. Por defecto db_patrimonio_mobile_test (la que usa el entorno del teléfono).
 * Con la variable INVENT_MOBILE_TEST_DB se usa otra, para que una prueba que reconstruye la base no toque la del
 * teléfono. Sólo se aceptan nombres db_patrimonio_<algo>_test: nunca db_patrimonio (la base real).
 */
$__mobileDb = getenv('INVENT_MOBILE_TEST_DB') ?: 'db_patrimonio_mobile_test';
if (!preg_match('/^db_patrimonio_[a-z0-9_]+_test$/', $__mobileDb) || $__mobileDb === 'db_patrimonio_test') {
    fwrite(STDERR, "INVENT_MOBILE_TEST_DB no válida: {$__mobileDb} (debe ser db_patrimonio_<algo>_test y distinta de db_patrimonio_test)\n");
    exit(2);
}
define('MOBILE_DB', $__mobileDb);
unset($__mobileDb);
