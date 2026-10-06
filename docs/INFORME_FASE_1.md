# INFORME · FASE 1 · Seguridad, integridad y estabilización (aplicada en `C:\xampp\htdocs\invent`)

- **Fecha:** 06/10/2026.
- **Referencia:** `AUDITORIA_TECNICA_INTEGRAL.md`.
- **Respaldo previo:**
  - BD: `C:\respaldos\patrimonio\db_patrimonio_pre_fase1_20261006_153253.sql`, SHA-256 `447cca0091f01793fc089b15fdb7a4527e0a3d0314d640f359edf01f2113907a`.
  - Código: tag `pre-fase1`.

## Resumen
Se aplicaron en el proyecto oficial las correcciones de la Fase 1:
- **Privilegios:** permisos de catálogos (`CATALOG_*`) separados de los de roles; nadie cambia su propio rol ni su propio estado; sólo el Super Administrador asigna o modifica ese rol.
- **Bitácora:** el hash de la contraseña ya no se registra.
- **Sesión:** se revalida en cada petición.
- **Bloqueo manual:** es indefinido y no se levanta solo.
- **Datos:** la entrada se guarda cruda y se escapa al mostrar.
- **XSS:** corregido en vistas y JavaScript.
- **Subidas:** se validan por contenido real.
- **Errores:** manejador global seguro.
- **HTTP:** cabeceras de seguridad, logout por POST con CSRF y mensaje de login genérico.

## Base de datos (`db_patrimonio`)
- **Ejecutada:** migración `database/migrations/003_permisos_catalogo.sql`. Es aditiva: 4 permisos nuevos y 4 asignaciones al rol 1, el único que tenía los `ROLE_*` equivalentes.
- **Antes / después:** 24 → 28 permisos; 43 → 47 asignaciones.
- **Rollback:** `003_permisos_catalogo_rollback.sql`.
- **Sin otros cambios.** No se borraron datos. Los 35 registros históricos de `audit_logs` con hashes se conservan; su limpieza queda para la preparación de producción.
- **Datos existentes:** 0 celdas con entidades HTML, así que el cambio de `Request.php` no requiere migrar datos.

## Pruebas
- **CLI contra `db_patrimonio_test`, desde `htdocs`:** smoke 46/46, auth 24/24, authz 19/19, unique_edit 37/37, users 22/22, upload 20/20. `errors_test`: 8/14. Las 6 fallas son la parte de cabeceras: su servidor `php -S` exige un `.env` que apunte a la copia. Esas cabeceras se verificaron en el Apache real.
- **Apache real (`localhost:8080/invent`), sin sesión:**
  - cabeceras de seguridad presentes y sin `X-Powered-By`;
  - cookie `HttpOnly` y `SameSite=Lax`;
  - sin sesión → login;
  - `GET /logout` → 404;
  - POST `/login` sin CSRF → 403;
  - API inexistente → JSON 404 seguro;
  - `uploads`: `.php` → 403 y listado → 403;
  - QR y foto existentes → 200.
- **HTTP de extremo a extremo con sesión** (71/71): se ejecutó el 06/10 con este mismo código, verificado idéntico con `git diff`, sobre la copia de pruebas.
