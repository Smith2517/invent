# Reporte de Fase 0: preparación

**Fecha:** 01/10/2026
**Rama:** `fix/diagnostico-2026-10`, creada desde `main` @ `f82dc5f`. **Sin push.**
**Línea base del diagnóstico:** `2907c458929ed3840808091e29ded4ae61b279f3`

## 1. Estado inicial (antes de modificar nada)

| Aspecto | Valor |
|---|---|
| Rama | `main`, al día con `origin/main` (`github.com/Smith2517/invent`) |
| Cambios sin commitear | 25 archivos modificados y ~45 sin rastrear |
| `.env` | Presente en disco, ignorado y no versionado [VERIFICADO con `git ls-files`] |
| Versionados sensibles | Sólo 5 QR en `public/assets/uploads/qrs/` (`qr_1` … `qr_5`) |
| BD | MariaDB 10.4.32 · `db_patrimonio` · `sql_mode` no estricto |
| PHP | 8.1.10 según `php -v` del PATH (Laragon). **Corrección posterior:** la app corre en PHP 8.2.12 (módulo de Apache de XAMPP); ver auditoría v1.3 |

### Revisión de credenciales previa al commit [VERIFICADO]

Se ejecutó `grep -rniE "password|passwd|secret|api[_-]?key|token" app/Config app/Core public/*.php`.

- **Sin literales.** Las únicas coincidencias son el mecanismo de token CSRF de `Session.php` (generado con `random_bytes`) y su paso a las vistas en `Controller.php`.
- Control adicional sobre el resto de lo commiteado (`app/*`, `.env.example`, `*.md`): no hay asignaciones literales de clave.
- `Config.php` toma las credenciales de `.env`. Su único valor por defecto es usuario `root` con clave vacía, que es la configuración local de XAMPP y no un secreto (ver §2.13).

## 2. Commits de la Fase 0

| # | Commit | Contenido |
|---|---|---|
| 1 | `2907c45` | **Línea base.** Todo el código y la documentación tal cual estaban (48 archivos). Excluidos: `*.xlsx`, `import_all_catalogos_2.py` y los archivos no rastreados de `uploads/` (opción A) |
| 2 | `b0600e8` | §4.3: `.gitignore` agrega `*.xlsx`, `import_all_catalogos_2.py` y `public/assets/uploads/*` (dejando `.gitkeep`) |
| 3 | `150afc5` | §4.3: `git rm --cached` de los 5 QR versionados. Siguen en disco y se pueden recuperar desde `2907c45` |
| 4 | `88442c4` | §4.1: `database/schema.sql` (21 tablas) y `database/migrations/README.md` con la convención `NNN_descripcion.sql` / `NNN_descripcion_rollback.sql` |
| 5 | `38eec5e` | Corrección de cifras en `AUDITORIA_SISTEMA.md` (ver §6) |
| 6 | `b9fb2d5` | `tests/smoke.php` y `tests/smoke_runner.php` |

Estado final: `git status` limpio y `git ls-files | grep -Ei "\.env|\.xlsx|uploads"` → sólo `.env.example` y `public/assets/uploads/.gitkeep`.

## 3. Archivos excluidos de la línea base (SHA-256)

Permanecen en disco sin cambios. Los hashes se calcularon **antes** del commit `2907c45`.

| SHA-256 | Archivo |
|---|---|
| `978ce77ad1e8e7e6cbfb66a5b2feca78586400ff687f882283dbdfccd38431a3` | `CATALOGOS-PATRIMONIO-2-PARA-IMPORTAR.xlsx` |
| `ae26b1f5f5aa1ac2f54a6bf929694a0c777fb33b92d9373150c1004a1d4de27d` | `CATALOGOS-PATRIMONIO-PARA-IMPORTAR.xlsx` |
| `e30cc9c77125f2f07c6314aec749a8a74e0c2888e6bb70e5ba8f2f084f2a22d6` | `PATRIMONIO-INVENTARIO-ACTIVOS-2026.xlsx` |
| `cdcf7d04aa014db01c4fa7f32343589dc85eb6556a8b7b15fdc7bb63700df7e9` | `import_all_catalogos_2.py` |
| `5af9c5f0a6b6cc82a9d4ff3544fa96c338a96128c8002bd81e7ae68d4ef6b01b` | `public/assets/uploads/asset_6a28797126ca0_1781037425.jpg` |
| `92e5bbba424652619196866da8f374680a6ac3e7138b610df31d532f86f9fb81` | `public/assets/uploads/qrs/qr_10_1790883602.png` |
| `6b9859b11e605c9400f3640c89985d7f26759a6a346df2a3c84a69b896565900` | `public/assets/uploads/qrs/qr_11_1790869455.png` |
| `773ee7bdd33c030f7569eab9012620c4e90a765a9d8fac1c3e8ea22402d4030a` | `public/assets/uploads/qrs/qr_15_1790885222.png` |
| `3f2887b9db3e79d3341f381d92bdf354b61ddf580343fd20cb3263fa8b061e22` | `public/assets/uploads/qrs/qr_166_1790346294.png` |
| `ac1e0a05390956994958f709e3b78c348c05e96da729544e3769acacdc7f833b` | `public/assets/uploads/qrs/qr_183_1790346331.png` |
| `0f160c763af78089dac250712db759c37c247177c553a8cc4e6a0254ef63da77` | `public/assets/uploads/qrs/qr_22_1790869088.png` |
| `2504bbb6ed9b089f40e1d20b871b69abcca547479f07db5257fee450592be412` | `public/assets/uploads/qrs/qr_361_1790883281.png` |
| `0c55c1935e60b1d22fb610ef04187897ed25a5a7a6a47eb2596a4fadb49082f9` | `public/assets/uploads/qrs/qr_361_1790883710.png` |
| `f6a4e3eb1d00371695471efe2076f5c941b6b12576f66b6aadc362574b813a4c` | `public/assets/uploads/qrs/qr_472_1790364002.png` |
| `693e1eb23232fc0ecfff30dfd00310eab786f97a530133a6cc2db8d3e06462f8` | `public/assets/uploads/qrs/qr_473_1790364012.png` |
| `d82ad44a3d68f112273cd0f579dcf6fc2e3fce767adf8eb86c268c901127cd0e` | `public/assets/uploads/qrs/qr_676_1790372365.png` |
| `e08d7983759986f291501b6016aed531e8136bccb8f087f82a8b9280b2b7dba6` | `public/assets/uploads/qrs/qr_687_1790363804.png` |
| `7290ac5dee586e495bd8cbbd2eb26b52231e7a6114966dfa595f3e1a4ce58d0d` | `public/assets/uploads/qrs/qr_693_1790347653.png` |
| `c3b7b285f444d17aba641fb977aa900cdd4506a43751f9ca7674e9ce9340dfac` | `public/assets/uploads/qrs/qr_6_1781037425.png` |
| `c65a65bbadebbaa6a1e7bab602648a78594986e513c07c725610442a9218c954` | `public/assets/uploads/qrs/qr_719_1790866545.png` |
| `5cb51803f543ce594cc9e75010a000cf3d94ea6e664e6e5137b3ad4f4ee62c29` | `public/assets/uploads/qrs/qr_721_1790372224.png` |
| `006acc494a2eb3990271624d4294555674a74f58203cb9cef10d776e52f7aa73` | `public/assets/uploads/qrs/qr_722_1790368414.png` |

Los 5 QR que se retiraron del índice en `150afc5` quedan identificados por su contenido dentro de `2907c45`.

## 4. Base de datos de prueba

- Se generó un dump completo de `db_patrimonio` con `mysqldump --single-transaction --routines --triggers`. Se guardó **fuera del repositorio** (scratchpad de la sesión), porque contiene datos personales. SHA-256: `bb43d4e9813a9406c5457f6b947d55fa30800413669f37b7076a00797d1062b8`.
- Se creó `db_patrimonio_test` (utf8mb4_unicode_ci) a partir de ese dump.
- Cotejo [VERIFICADO]: ambas bases tienen 21 tablas, 719 bienes, 78 registros de bitácora, 13 991 cuentas y 2 usuarios.
- La BD real no se modificó. Se comparó `CHECKSUM TABLE` de `assets`, `audit_logs`, `inventory_campaigns`, `cost_centers`, `accounting_accounts` y `movements` antes y después de las pruebas: los valores son idénticos [VERIFICADO].

## 5. Prueba de humo: resultado inicial

`php tests/smoke.php` (añadir `-v` para ver detalle). Funcionamiento:

- Cada caso corre en un proceso aparte.
- `smoke_runner.php` fuerza `DB_NAME=db_patrimonio_test` y **aborta si la conexión apunta a otra base**.
- Usa una sesión de super administrador cargada desde la BD de prueba.
- Los IDs elegidos no disparan efectos externos:
  - el bien 10 ya tiene su QR en disco, así que no se llama a `api.qrserver.com`;
  - el centro de costo 3 y la cuenta 2548 tienen bienes vinculados, así que su borrado se rechaza.
- El único caso que escribirá en la BD de prueba, una vez corregido §1.2, es crear la campaña 2099.

**Resultado: 40 casos · 35 OK · 5 FALLA**, que son exactamente §1.1–§1.5:

```
FALLA  Exportar CSV                        GET  /bienes/exportar                  [§1.1]
       → Uncaught Error: Call to a member function execute() on null (Asset.php:43)
FALLA  API reportes con texto              POST /api/reports/buscar               [§1.3]
       → Uncaught PDOException: SQLSTATE[HY093]: Invalid parameter number (ReportController.php:168)
FALLA  Crear campaña 2099                  POST /api/inventario/campana/crear     [§1.2]
       → Call to undefined method App\Models\InventoryCampaign::query() (InventoryController.php:138)
FALLA  Eliminar centro de costo vinculado  POST /api/cost-centers/eliminar/3      [§1.4]
       → SQLSTATE[HY093]: Invalid parameter number (CostCenterController.php:197)
FALLA  Eliminar cuenta vinculada           POST /api/asset-accounts/eliminar/2548 [§1.5]
       → SQLSTATE[HY093]: Invalid parameter number (AssetAccountController.php:204)
```

Los 35 casos OK son las 15 páginas, la etiqueta, el PDF, 17 APIs de lectura y la redirección sin sesión.

Durante la primera ejecución hubo 2 falsos negativos (Centros de costo y Reportes sin filtro). Se debían a que la herramienta truncaba la salida a 200 KB. Ya están corregidos dentro de `b9fb2d5`.

## 6. Paso 5: placeholders repetidos y `catch` vacíos

Se usó un escaneo de solo lectura con el tokenizer de PHP, que cubre también las consultas de varias líneas, en todo `app/` excepto `ThirdParty`.

| Tipo | Ubicación | Detalle | Hallazgo |
|---|---|---|---|
| Placeholder repetido | `app/Controllers/ReportController.php:115` | `:search` ×6 | §1.3 |
| Placeholder repetido | `app/Controllers/CostCenterController.php:196` | `:code` ×2 | §1.4 |
| Placeholder repetido | `app/Controllers/AssetAccountController.php:203` | `:code` ×3 | §1.5 |
| `catch` vacío | `app/Controllers/InventoryController.php:640` | `logAudit()` descarta el error | §1.6 |

No hay casos nuevos fuera de los 3 del informe.

### Hallazgo adicional (ligado a §4.12): `catch` silencioso en `Model::logActivity()`

- **Dónde:** `app/Core/Model.php:169-174`.
- **Qué hace:** si falla el INSERT en `audit_logs`, en **desarrollo** hace `die()` mostrando el mensaje SQL, y en **producción** descarta el error sin dejar rastro (no hay `error_log`).
- **Efecto:** el bloque no está vacío, pero en producción equivale a uno vacío. Cualquier falla de la bitácora general (CHECK `json_valid`, FK de `user_id`, columna llena) se pierde sin aviso. En desarrollo, en cambio, interrumpe la operación principal después de haberla ejecutado, lo que deja el registro guardado y una respuesta de error.
- **Propuesta (Fase 1, junto con §1.6):** reemplazar ambas ramas por `error_log()` con contexto (tabla, acción e id, sin datos personales) y no interrumpir la ejecución.

## 7. Corrección del propio informe

Al cotejar la BD de prueba se detectó un error de conteo en `AUDITORIA_SISTEMA.md`: hay **719 bienes registrados y 713 activos** (6 eliminados), no "719 activos". Además, los 713 activos tienen `created_by = NULL`, y los 6 con autor están eliminados. Por eso, en §3.1, el rol *Inventariador* ve **0** bienes (no 1) en Bienes, Dashboard y Reportes. Se corrigieron 7 líneas en `38eec5e`.

## 8. Pendiente / decisiones

- **[PENDIENTE DE DECISIÓN]** Nada bloquea la Fase 1.
- Advertencia operativa: `public/assets/uploads/` ya no se versiona. Las fotos y QR existen sólo en este disco y no tienen respaldo. Conviene incluirlos en el respaldo de la BD.
- Advertencia de `core.autocrlf`: Git avisa la conversión LF→CRLF en cada archivo. No afecta el contenido commiteado y no se tocó la configuración.
