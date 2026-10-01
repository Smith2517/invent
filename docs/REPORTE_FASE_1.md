# Reporte de Fase 1: fallas funcionales y accesos

**Fecha:** 01/10/2026 · **Rama:** `fix/diagnostico-2026-10` (sin push) · **Base:** `448e3b9` (cierre de Fase 0)
**BD de pruebas:** `db_patrimonio_test`. **Migraciones aplicadas sólo ahí.** La BD real no se modificó: `CHECKSUM TABLE` de `assets`, `audit_logs`, `inventory_campaigns`, `cost_centers`, `accounting_accounts` y `movements` es idéntico al de la Fase 0 [VERIFICADO].

## 0. Controles previos solicitados

### (1) Conteo de bienes sobre `db_patrimonio_test`

```
total  activos  activos_sin_autor  eliminados_con_autor
719    713      713                6
```

Por ejecución, `/api/bienes/datatable` devuelve `recordsTotal = 0` para el usuario 2 (*Inventariador*) y `713` para el usuario 1 [VERIFICADO].

### (2) Diff de `38eec5e` y control de cambios

`38eec5e` corrigió 7 líneas de `AUDITORIA_SISTEMA.md`: el resumen ejecutivo (punto 5), §2.9, las 2 líneas de §3.1 y las 3 filas del Anexo A. Las cifras pasaron de "1 de 719" / "719 activos" a "0 de 713" / "719 registrados, 713 activos".

Se agregó la tabla **Control de cambios (v1.0 → v1.1)** al inicio del documento en `9b6b2c5` (+9 líneas, nada más). Se verificó que el resumen ejecutivo dice "**0 de 713**" (línea 25) y que §3.1 dice "**0 bienes** … los 713".

### (3) Usuarios en la copia

```
SELECT id, username, status, role_id FROM users;
id  username   status  role_id
1   admin      1       1
2   123456789  1       2
```

**No hay usuarios con `status = 0`** hoy. La corrección §2.1 es preventiva: sin ella, desactivar a alguien no le quitaba el acceso.

## 1. Resultados por hallazgo

| § | Reproducido (cómo) | Archivos | Commit | Prueba | Resultado |
|---|---|---|---|---|---|
| 1.1 | Sí: el smoke dio `Call to a member function execute() on null` (Asset.php:43) | `app/Models/Asset.php` | `5e8cab2` | smoke "Exportar CSV" + recuento del CSV | **[VERIFICADO]** 714 filas (713 + cabecera), 48 columnas |
| 1.2 | Sí: el smoke dio `Call to undefined method InventoryCampaign::query()` | `app/Models/InventoryCampaign.php`, `app/Controllers/InventoryController.php`, `tests/smoke.php` | `b632569` | smoke "Crear campaña 2099" en 2 corridas | **[VERIFICADO]** crea la campaña; un año duplicado se rechaza con mensaje. El smoke retira la campaña 2099 al final |
| 1.3 | Sí: `SQLSTATE[HY093]` (ReportController.php:168) | `app/Controllers/ReportController.php` | `cacbdf7` | smoke + cotejo con SQL directo | **[VERIFICADO]** "silla" → 13 resultados en la app y en SQL |
| 1.4 | Sí: `HY093` (CostCenterController.php:197) | `app/Controllers/CostCenterController.php` | `32d174d` | smoke + borrado de uno vinculado y uno libre | **[VERIFICADO]** el vinculado (id 3) se rechaza y el libre (id 1) se elimina; el registro libre se restauró en la copia |
| 1.5 | Sí: `HY093` (AssetAccountController.php:204) | `app/Controllers/AssetAccountController.php` | `0b7f8fc` | ídem | **[VERIFICADO]** el vinculado (2548) se rechaza y el libre (1) se elimina; restaurado |
| 1.6 | Sí: 4 campañas creadas → 4 `CREATE` del modelo y **0** `CREATE_CAMPAIGN` en `audit_logs` | `app/Controllers/InventoryController.php` | `e1d7053` | campaña creada → fila `CREATE_CAMPAIGN` con JSON válido; verificación → fila `VERIFY_ASSET`; fallo forzado (FK `user_id` 99999) | **[VERIFICADO]** se registra con `ñ` correcta (UTF-8 `C3B1`); el fallo forzado deja `error_log` con acción, tabla, id, usuario y código, sin datos personales, y no interrumpe la operación |
| 1.7 | Sí: `INSERT ... 'Chatarra'` → Warning 1265 y se guarda `''` (en una transacción con ROLLBACK) | `database/migrations/001_*`, `InventoryController.php`, `tests/smoke.php` | `4d7997b`, `ddc7e89` | aplicar → rollback → re-aplicar; rollback con una fila `Chatarra` **falla** (protege el dato); verificación con `Chatarra` y con estado inválido | **[VERIFICADO]** `Chatarra` se guarda; `Excelente` → 422 "Estado de conservación no válido."; `found` sólo acepta 0/1 |
| 1.8 | Sí: alta con `PAT-0001` (bien dado de baja) → `SQLSTATE[23000]` | `app/Core/Model.php` (nuevo `uniqueConflict()`), 12 controladores | `e5005d8`, `5bec123` | 26 validaciones reescritas; pruebas en bienes (alta y edición), responsables, usuarios y grupos, con baja temporal en la copia y restauración | **[VERIFICADO]** código/DNI/usuario/correo dado de baja → "ya existió y fue dado de baja; no puede reutilizarse."; los activos conservan su mensaje; nada se escribió |
| 1.9 | Sí: `assets.type` es `varchar(50)` y 26 bienes miden exactamente 50 | `database/migrations/002_*`, `database/tools/listar_denominaciones_50.php` | `76c1360` | aplicar → rollback → re-aplicar; rollback con un texto de >50 **falla**; la herramienta corre en sesión `READ ONLY` | **[VERIFICADO]** 26 filas en CSV; un intento de escritura en esa sesión se rechaza (25006); las denominaciones son idénticas a la BD real. **No se modificaron datos** |
| 2.1 | Sí: usuario con `status = 0` y clave correcta → sesión `user_id = 2` | `app/Controllers/AuthController.php`, `tests/smoke_runner.php` | `37f90b6` | `tests/auth_test.php` | **[VERIFICADO]** inactivo → sin sesión, mensaje genérico, 0 intentos sumados; el activo sigue entrando |
| 2.3 | Sí: el ID de sesión no cambiaba en el login y `use_strict_mode` estaba en 0 | `app/Core/Session.php`, `AuthController.php`, `tests/auth_test.php` | `db1c3d8` | `tests/auth_test.php` + `Session::init()` con `HTTPS=on/off/vacío` | **[VERIFICADO]** el ID se regenera y el token CSRF rota; `use_strict_mode=1`. Ya estaban bien HttpOnly, SameSite=Lax y `use_only_cookies`. Secure sólo con HTTPS real (`HTTPS=off` ya no la activa) |
| 2.15 | Sí: el archivo existía y es un stub autodestructivo sin referencias | `public/check_test_assets.php` (eliminado) | `cbe64ad` | `grep` de referencias + smoke | **[VERIFICADO]** |
| 4.16 | Sí: en la copia, la marca `=HYPERLINK(...)` y el modelo `@SUM(1+1)` salían tal cual en el CSV | `app/Controllers/AssetController.php` | `b945470` | exportación con fórmulas y un importe negativo | **[VERIFICADO]** `'=HYPERLINK…`, `'@SUM…`; `-150.00` queda numérico; 714 filas; el bien 10 se restauró idéntico a la BD real |

Commit de documentación previo: `9b6b2c5` (control de cambios v1.1).

## 2. Pruebas al cierre

- `php tests/smoke.php` → **43/43 OK**. Al inicio de la Fase 1 eran 35/40; se agregaron 3 casos: estado inválido (§1.7) y códigos dado de baja / activo (§1.8).
- `php tests/auth_test.php` → **11/11 OK**. Es nuevo y restaura siempre el usuario 2.

```
OK     Exportar CSV                         GET   /bienes/exportar                    [§1.1]
OK     API reportes con texto               POST  /api/reports/buscar                 [§1.3]
OK     Crear campaña 2099                   POST  /api/inventario/campana/crear       [§1.2] — Campaña … aperturada correctamente.
OK     Eliminar centro de costo vinculado   POST  /api/cost-centers/eliminar/3        [§1.4] — No se puede eliminar … enlazado a bienes
OK     Eliminar cuenta vinculada            POST  /api/asset-accounts/eliminar/2548   [§1.5] — No se puede eliminar … enlazada a bienes
OK     Verificar con estado inválido        POST  /api/inventario/verificar           [§1.7] — Estado de conservación no válido.
OK     Alta con código dado de baja         POST  /api/bienes/guardar                 [§1.8] — … ya existió y fue dado de baja …
OK     Alta con código activo               POST  /api/bienes/guardar                 [§1.8] — … ya está registrado.
… (35 casos de páginas y APIs de lectura: todos OK)
Total: 43  OK: 43  FALLA: 0
```

## 3. Migraciones pendientes de aplicar en la BD real (por ti)

Estado actual de la BD real: `assets.type = varchar(50)` e `inventory_verifications.asset_status = enum('Bueno','Regular','Malo')`.

1. Respaldo: `mysqldump -uroot --single-transaction --routines --triggers db_patrimonio > respaldo_AAAAMMDD.sql`
2. `mysql -uroot db_patrimonio < database/migrations/001_verificaciones_estado_chatarra.sql`
3. `mysql -uroot db_patrimonio < database/migrations/002_assets_type_varchar255.sql`
4. Regenerar `database/schema.sql` (comando en `database/migrations/README.md`) y hacer commit.

Mientras 001 no esté aplicada, en la BD real una verificación con estado *Chatarra* seguirá guardándose como `''`, igual que antes; no es una regresión. Ambas migraciones sólo amplían tipos y no modifican datos.

## 4. Qué no se corrigió y por qué

- **`catch` de `Model.php:169` (HA-01):** el escaneo de la Fase 0 sólo encontró un `catch` vacío (el de §1.6, ya corregido). Éste no está vacío y el informe lo liga a §4.12 (Fase 2, punto 13), así que se dejó para esa fase. **[PENDIENTE DE DECISIÓN]**: si prefieres adelantarlo ahora, es un cambio de 5 líneas.
- **26 denominaciones truncadas:** sólo se listan, como se pidió. El CSV se genera con `php database/tools/listar_denominaciones_50.php > denominaciones_50.csv`.

## 5. Descubierto fuera de alcance

Registrado en `docs/HALLAZGOS_ADICIONALES.md` (HA-01 a HA-06). Lo más relevante:

- **HA-02:** 3 bienes con codificación corrupta (`IMPULSIàN`, `MOTOGUADA¥A`).
- **HA-03:** los 2 "bienes con fecha de baja" del Anexo A en realidad tienen `discharge_date = '0000-00-00'` y están activos. No hay ninguna baja con fecha real. Esto debe entrar en el diagnóstico de modo estricto de §3.5.
- **HA-04:** las estadísticas de campaña no cuentan *Chatarra*.

## 6. Notas de método

- Cada prueba que escribió en la copia se restauró y se comprobó contra la BD real: bien 10, centro de costo 1, cuenta 1, responsable 1, usuario 2 y campaña 2099.
- `tests/` lee las credenciales de `.env`; no hay credenciales en el código.
- §1.8 se aplicó con un script de transformación que sólo reemplazó los bloques que encajaban exactamente con el patrón. Las validaciones de integridad ("tiene bienes vinculados") se omitieron a propósito. El diff se revisó completo (169+/106−). Después se quitaron 22 variables `$db` que quedaron sin uso (`5bec123`).
- Sin push. Total de commits de la Fase 1: 16, más este reporte.
