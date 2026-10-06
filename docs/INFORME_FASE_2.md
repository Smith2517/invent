# Informe · Fase 2 — Integridad patrimonial y calidad de datos

- Fecha: 2026-10-06
- Rama: `fix/diagnostico-2026-10` (sin push)
- Árbol de trabajo: `C:\xampp\htdocs\invent`
- BD real: `db_patrimonio` · copia de pruebas: `db_patrimonio_test`
- Respaldo previo a los cambios estructurales:
  - archivo: `C:\respaldos\patrimonio\db_patrimonio_pre_fase2_20261006_154426.sql` (3 362 896 bytes, volcado completo);
  - SHA-256: `cabb8a1414d05721a280622b2e5a688ca4c3aabf4ab30c11a928b2703bbec617`.

Todas las cifras de este informe salen de consultas ejecutadas el 2026-10-06 sobre `db_patrimonio`, salvo que se indique otra base.

---

## 1. Resumen

**Integridad referencial**

- Se aplicaron en la BD real las migraciones pendientes 001 y 002.
- Se creó y aplicó la migración 004, que agrega 7 claves foráneas `RESTRICT` (ninguna `CASCADE`) a:
  - `inventory_campaigns`;
  - `inventory_verifications`;
  - `assets.created_by`.
- Antes de aplicar 004 se alinearon los tipos de columna.
- Antes de aplicar 004 se verificó que no hubiera huérfanos: hay 0 huérfanos.
- Las sumas de verificación (`CHECKSUM TABLE`) de `assets`, `inventory_campaigns` e `inventory_verifications` son idénticas antes y después de las migraciones. **No cambió ningún dato.**

**Validación de servidor**

- Se centralizó en la clase nueva `App\Core\Validator`.
- **Fechas:**
  - formato y fecha real;
  - rango entre 1900 y 2100;
  - no futuras;
  - coherencia entre fechas.
- **Importes:** compatibles con `DECIMAL(15,2)`.
- **Porcentajes**.
- **Longitudes** según el esquema real.
- **Referencias:** deben existir y estar activas.
- **DNI y correo.**
- **Listas cerradas:** condición física, estado 0/1, tipos contables y tipo de costo.
- **Dónde se aplica:**
  - en Bienes;
  - en Inventario;
  - en los 10 catálogos;
  - en Usuarios.

**Correcciones**

- Se corrigió un error evidente: al editar una cuenta contable se sobrescribían `level` con 1 y `element_desc` con NULL.
- La baja de un bien quedó en una transacción.

**Diagnóstico de calidad de datos**

- Se creó una herramienta reutilizable de **sólo lectura**: `database/tools/diagnostico_calidad.php`.
- Se ejecutó sobre la BD real: 563 hallazgos en 12 tipos de problema.
- No se modificó ningún dato patrimonial.

**Pruebas**

- 2 suites nuevas y 2 ampliadas.
- 307 comprobaciones OK.
- 6 fallas, todas de entorno (cabeceras HTTP), verificadas aparte en Apache con resultado correcto.

## 2. Migraciones

| Migración | Revisada | Estado antes de la Fase 2 (BD real) | Aplicada | Cambio |
|---|---|---|---|---|
| `001_verificaciones_estado_chatarra` | Sí | **Pendiente**: `inventory_verifications.asset_status` era `enum('Bueno','Regular','Malo')` | Sí, en la copia y en la real | Se agrega `'Chatarra'` al ENUM. Sin advertencias. |
| `002_assets_type_varchar255` | Sí | **Pendiente**: `assets.type` era `varchar(50)` | Sí, en la copia y en la real | `assets.type` pasa a `VARCHAR(255) NOT NULL`. Ver nota 1. |
| `003_permisos_catalogo` | Sí | Ya aplicada en la Fase 1 | — | Sin cambios. |
| `004_integridad_inventario` (nueva) | Sí | No existía | Sí (ver nota 2) | Alinea tipos, agrega índices y 7 FKs `RESTRICT`. Detalle en §9. |

1. **Advertencias de la 002.** Al aplicarla aparecen 2 advertencias 1264 (`Out of range value for column 'discharge_date'`, filas 150 y 363). Son las dos fechas `0000-00-00` heredadas (bienes id 153 y 366). Ya se esperaban: el ALTER copia la tabla y MariaDB informa la fecha cero, pero no la modifica (la suma de verificación es idéntica).
2. **Prueba de la 004.** Se probó primero en `db_patrimonio_test` con el ciclo aplicar → rollback → volver a aplicar. Luego se aplicó en la real, después del respaldo.

Además, se regeneró `database/schema.sql` como indica `database/migrations/README.md`.

## 3. Integridad referencial

**FKs agregadas** (todas `ON DELETE RESTRICT ON UPDATE RESTRICT`)

| Restricción | Columna | Referencia |
|---|---|---|
| `fk_verif_campaign` | `inventory_verifications.campaign_id` | `inventory_campaigns.id` |
| `fk_verif_asset` | `inventory_verifications.asset_id` | `assets.id` |
| `fk_verif_office` | `inventory_verifications.office_id` | `offices.id` |
| `fk_verif_responsible` | `inventory_verifications.responsible_id` | `responsibles.id` |
| `fk_verif_verified_by` | `inventory_verifications.verified_by` | `users.id` |
| `fk_campaigns_created_by` | `inventory_campaigns.created_by` | `users.id` |
| `fk_assets_created_by` | `assets.created_by` | `users.id` |

Se eligió `RESTRICT` porque la aplicación nunca borra físicamente a los padres:

- `assets`, `offices`, `responsibles` y `users` usan borrado lógico (`deleted_at`);
- las campañas no tienen ruta de eliminación;
- las verificaciones sólo se borran desde el lado hijo (`revert`).

Por eso el comportamiento de la aplicación no cambia. Lo que se impide es que aparezcan huérfanos por otras vías (SQL manual, importaciones).

**FKs verificadas** (ya existían, 20 en total)

| Tabla | Columnas | Regla `ON DELETE` |
|---|---|---|
| `assets` | `subgroup_id`, `responsible_id`, `office_id`, `location_id`, `funding_source_id` | RESTRICT |
| `movements` | las 8 columnas de referencia | RESTRICT (bien y usuario) o SET NULL (origen y destino) |
| `asset_photos.asset_id` | — | CASCADE |
| `subgroups.group_id` | — | CASCADE |
| `role_permissions` | — | CASCADE |
| `responsibles.office_id`, `users.role_id` | — | RESTRICT |
| `audit_logs.user_id` | — | SET NULL |

**Problemas encontrados**

- **Tipos incompatibles.** `inventory_verifications.asset_id/office_id/responsible_id/verified_by` e `inventory_campaigns.created_by` eran `INT(11)` con signo, mientras que las PK referenciadas son `INT(10) UNSIGNED`. Así no se podía declarar la FK. Se corrigió en la 004.
- **Índices faltantes.** No había índices para `office_id`, `responsible_id` y `verified_by` (inventario) ni para `assets.created_by`. Se agregaron.
- **`CASCADE` existentes.** Hay 4 `CASCADE` previos que no se tocaron:
  - `subgroups.group_id`, que se recomienda revisar (ver §11);
  - `asset_photos`;
  - las dos de `role_permissions`.

  Hoy no se disparan porque los grupos y bienes se borran de forma lógica.

**Registros huérfanos encontrados: 0** en todas las columnas de inventario, en `inventory_campaigns.created_by` y en `assets.created_by`.

- Hay 713 bienes con `created_by` NULL: son los importados del Excel, por lo que no son huérfanos.
- No se eliminó ni se reasignó ningún registro.

## 4. Validaciones

Todas devuelven HTTP 422 con un mensaje claro y no escriben nada. Están centralizadas en `app/Core/Validator.php`.

| Método | Qué valida |
|---|---|
| `date` | Fecha real con formato `AAAA-MM-DD` estricto (rechaza `2026-02-30` y `02/10/2026`), años 1900–2100 y, opcionalmente, que no sea futura. |
| `money` | Número con hasta 2 decimales y valor absoluto menor que 10¹³ (cabe en `DECIMAL(15,2)`). Los negativos sólo se admiten si se indica. |
| `percentage` | Entre 0 y 100, con hasta 2 decimales. |
| `maxLengths` | Longitud máxima según `information_schema` (el esquema real); evita truncamientos silenciosos. |
| `reference` | El id existe, no está dado de baja y está activo (`status=1`). Se acepta si es el valor que el registro ya tenía. |
| `inList` | Lista cerrada con comparación estricta. |
| `dni` | Alfanumérico de 1 a 20 caracteres; si es todo dígitos, exactamente 8. |
| `email` | `FILTER_VALIDATE_EMAIL` y máximo 150 caracteres. |

**Bienes** (alta y edición)

- condición física dentro de `Asset::CONDITIONS` (Bueno, Regular, Malo, Chatarra);
- fecha de ingreso obligatoria;
- las 5 fechas válidas y no futuras;
- entrega ≥ adquisición;
- baja ≥ ingreso;
- vida útil entre 0 y 100;
- 7 importes, de los cuales sólo `net_value` admite negativos, porque el padrón ya tiene uno;
- porcentaje de depreciación;
- longitudes;
- 5 referencias activas.

En la edición, las reglas de coherencia, de fecha futura y de referencia inactiva sólo se aplican a los valores que cambian, para no bloquear la edición de bienes con datos históricos.

**Inventario**

- `found` debe ser exactamente 0 o 1 (antes `'abc'` se convertía en 0);
- estado dentro de `Asset::CONDITIONS`;
- oficina y responsable existentes y activos, salvo que sean los actuales del bien;
- al crear una campaña: fecha de inicio obligatoria y real, y título de 150 caracteres como máximo.

**Catálogos**

- **Los 10 catálogos:** longitudes según el esquema y `status` dentro de {0, 1}. Son grupos, subgrupos, responsables, oficinas, fuentes, locales, centros de costo, cuentas contables, clases SUNASS y motivos de baja.
- **Responsables:**
  - DNI y correo;
  - oficina existente;
  - en la edición, sólo se validan si cambian.
- **Centros de costo:** `cost_type` dentro de {I, D, R}.
- **Cuentas contables:**
  - `balance_type` dentro de {D, H};
  - `account_type` dentro de {Movimiento, Título};
  - `requires_cost_center` dentro de {No, Sí}.

Los valores permitidos son exactamente los que ya existen en la BD. Ver §6.

**Usuarios**

- correo con formato válido (en la edición, sólo si cambia);
- longitud de usuario y nombre.

**Corrección contable**

- `AssetAccountController::ajaxUpdate` conserva `level` y `element_desc` cuando el formulario no los envía.
- `audit_logs` no registra ninguna edición previa de `accounting_accounts`, así que el error no llegó a dañar datos.

**Transacción**

- `AssetController::delete` hace el borrado lógico y el movimiento de «Baja» en una sola transacción, con rollback y un error genérico.

**Decisiones explícitamente NO tomadas** (no son reglas evidentes; se documentan)

- No se exige DNI de 8 dígitos a los códigos alfanuméricos (30 responsables los usan).
- No se exige adquisición ≤ ingreso: hay 2 bienes que lo incumplen y requieren confirmación.

**Estado patrimonial frente a condición física**

- `asset_status` es sólo la **condición física**.
- El estado patrimonial (vigente o dado de baja) no tiene columna propia: se deduce de `deleted_at` y de `discharge_*`.
- `assets.status` existe pero la aplicación no lo usa (siempre vale 1).
- Separar ambos conceptos requiere una **decisión de negocio** y un cambio estructural. Se documenta en §10 y no se implementa.

## 5. Calidad de datos

**Herramienta:** `database/tools/diagnostico_calidad.php`

- Es de sólo lectura: usa una transacción `READ ONLY` que termina en rollback.
- Por defecto trabaja sobre la copia. Para la real exige `--target=real`, `--confirmar-bd`, `--respaldo` y `--hash-respaldo`.
- Genera un CSV en `database/tools/salida/` (en `.gitignore`) con las columnas: TIPO DE PROBLEMA, TABLA, ID, CAMPO, VALOR ACTUAL, PROBLEMA y RECOMENDACIÓN.
- Ejecución sobre la BD real: `diagnostico_calidad_db_patrimonio_20261006_224744.csv`, con **563 hallazgos**.
- La suma de verificación de `assets` es igual antes y después de la ejecución.

| Tipo | Tabla.campo | Registros | Detalle |
|---|---|---|---|
| CONTABILIDAD_INCOMPLETA | `assets.accounting_class` | 448 | De 713 bienes vigentes, sólo 265 tienen clase contable. |
| FORMATO_INVALIDO | `responsibles.dni` | 30 | Códigos alfanuméricos (`A035`, `C025`, …) en lugar de DNI. Hay 0 DNI numéricos con una longitud distinta de 8. |
| DENOMINACION_TRUNCADA | `assets.type` | 26 | Exactamente 50 caracteres: truncadas al importar, antes de la 002. |
| CONTABILIDAD_INCOMPLETA | `asset_accounts.code` | 19 | Cuentas de activo que no existen en `accounting_accounts`. |
| CAMPO_VACIO | `assets.historical_cost` | 16 | Bienes vigentes sin costo histórico. |
| ESTADO_PATRIMONIAL_AMBIGUO | `assets.deleted_at` | 7 | Dados de baja en el sistema sin fecha ni motivo de baja: ids 1–6 (2026-09-25) y 723 (2026-10-02). |
| CODIGO_SIN_CATALOGO | `assets.sunass_class` | 6 | Valor `0` (ids 163, 167, 222, 309, 334 y 506). |
| POSIBLE_DUPLICADO | `assets.serial_number` | 4 | `XBBV270431` (ids 341 y 686) y `54431` (ids 361 y 372). |
| ESTADO_PATRIMONIAL_AMBIGUO | `assets.discharge_date` | 2 | Bienes 153 y 366: vigentes, pero con motivo «OB» e informe técnico de baja. |
| FECHA_CERO | `assets.discharge_date` | 2 | Los mismos 153 y 366, con `0000-00-00`. |
| FECHA_INCOHERENTE | `assets.acquisition_date` | 2 | Bien 171 (adquisición 2025-08-02 > ingreso 2025-07-02) y bien 322 (2022-02-28 > 2021-02-28). |
| VALOR_INVALIDO | `assets.net_value` | 1 | Bien 650: −52.89. |

**Sin hallazgos** en estos controles:

- referencias inactivas;
- huérfanos;
- códigos de centro de costo y de cuentas 39 y 68 inexistentes;
- campos vacíos de denominación y de cuenta;
- importes negativos (salvo el valor neto ya indicado);
- fechas futuras o anteriores a 1900;
- condición física inválida;
- QR y fotos faltantes en disco;
- duplicados de código patrimonial, código anterior, DNI y cuentas.

**Duplicados.** Sólo se informan los 4 bienes con número de serie repetido.

- No se agregaron UNIQUE.
- No se eliminó ni se unificó nada.
- Pueden ser bienes distintos mal codificados.

No se modificó automáticamente ningún dato.

## 6. Información contable

**`accounting_accounts`** (13 991 filas vigentes)

- Es el plan de cuentas completo y la tabla que usa la aplicación: el modelo `AssetAccount` apunta a ella.
- Niveles del 1 al 7. Hay 1 116 cuentas con `in_patrimonio_config=1` y 74 con bienes vinculados.
- Valores existentes:
  - `balance_type`: D y H;
  - `account_type`: Movimiento y Título;
  - `requires_cost_center`: No y Sí.

  Las listas cerradas implementadas coinciden exactamente con estos valores.

**`asset_accounts`** (703 filas)

- Es el catálogo de cuentas de activo con su clase contable y sus cuentas 39, 68 y de revaluación.
- **Ningún código de `app/` la usa.**
- Su `accounting_class_name` coincide con las clases de los bienes.

**Relación con los bienes**

- No hay FK: `assets.asset_account` es un código de texto.
- Los 713 bienes vigentes usan 31 cuentas distintas, y todas existen tanto en `accounting_accounts` como en `asset_accounts`.

**Inconsistencias**

- 19 códigos de `asset_accounts` no existen en `accounting_accounts`.
- 448 bienes vigentes no tienen `accounting_class`.

**Qué no se hizo**

- No se eliminó ni se reemplazó ninguna tabla.
- No se migró información.
- No se decidió cuál de las dos es la fuente oficial: es una decisión contable (§10).

## 7. Pruebas

Todas se ejecutaron desde `C:\xampp\htdocs\invent` con `C:\xampp\php\php.exe`, contra `db_patrimonio_test`.

| Suite | OK | Fallas |
|---|---|---|
| `smoke.php`: login, dashboard, bienes, catálogos, inventario, reportes, roles, usuarios, PDF, CSV, etiqueta y QR | 46 | 0 |
| `auth_test.php` | 24 | 0 |
| `authz_test.php` | 19 | 0 |
| `unique_edit_test.php` | 37 | 0 |
| `users_test.php` | 22 | 0 |
| `upload_test.php` (fotos) | 20 | 0 |
| `errors_test.php` | 8 | 6 (ver la nota) |
| `asset_save_test.php` (18 casos nuevos de Fase 2) | 41 | 0 |
| `inventory_test.php` (13 casos nuevos de Fase 2) | 32 | 0 |
| **`db_integrity_test.php`** (nueva: FKs en la copia y en la real, tipos migrados, inserción de huérfanos rechazada con 1452, borrado de padres impedido con 1451) | 33 | 0 |
| **`catalog_validation_test.php`** (nueva: longitudes, estado, DNI, correo, listas contables, conservación de `level`/`element_desc`, correo de usuario) | 25 | 0 |
| **Total** | **307** | **6** |

**Causa de las 6 fallas**

- Son las comprobaciones de cabeceras de seguridad de `errors_test.php`.
- Fallan por la misma limitación de entorno ya documentada en la Fase 1: el servidor `php -S` de esa parte de la suite necesita un `.env` que apunte a la copia, y el `.env` de htdocs apunta a la real.
- No es un defecto. Se verificaron directamente en Apache (`http://localhost:8080/invent/login`) y las 5 cabeceras están presentes:
  - `X-Frame-Options: SAMEORIGIN`;
  - `X-Content-Type-Options: nosniff`;
  - `Referrer-Policy`;
  - CSP con `frame-ancestors 'self'`;
  - `Permissions-Policy` con `camera=(self)`.
- En Apache, las rutas protegidas responden 302 al login cuando no hay sesión.

**Estado final de la copia:** 0 bienes `ZZ*`, 0 campañas de prueba, 0 triggers y 0 oficinas inactivas. Las suites restauran la copia a su estado inicial.

## 8. Archivos modificados

**Modificados**

- **Base de la aplicación**
  - `app/Core/Controller.php`: agrega `validateCatalogData()`.
  - `app/Models/Asset.php`: agrega la constante `CONDITIONS`.
  - `app/Models/InventoryCampaign.php`.
- **Bienes e inventario**
  - `app/Controllers/AssetController.php`
  - `app/Controllers/InventoryController.php`
- **Catálogos**
  - `app/Controllers/AssetAccountController.php`
  - `app/Controllers/CostCenterController.php`
  - `app/Controllers/DischargeReasonController.php`
  - `app/Controllers/FundingSourceController.php`
  - `app/Controllers/GroupController.php`
  - `app/Controllers/LocationController.php`
  - `app/Controllers/OfficeController.php`
  - `app/Controllers/ResponsibleController.php`
  - `app/Controllers/SubgroupController.php`
  - `app/Controllers/SunassClassController.php`
- **Usuarios**
  - `app/Controllers/UserController.php`
- **Esquema**
  - `database/schema.sql` (regenerado)

Una parte de los cambios de bienes e inventario se incorporó con un cherry-pick de los commits `f238c63` (§3.2 inventario) y `90c5d29` (§3.4/§3.5 bienes). Sobre ellos se añadió la validación de Fase 2.

**Creados**

- `app/Core/Validator.php`
- `database/migrations/004_integridad_inventario.sql`
- `database/migrations/004_integridad_inventario_rollback.sql`
- `database/tools/diagnostico_calidad.php`
- `tests/asset_save_test.php` y `tests/inventory_test.php` (llegaron con el cherry-pick y se ampliaron)
- `tests/db_integrity_test.php`
- `tests/catalog_validation_test.php`
- `docs/INFORME_FASE_2.md`

`RESUMEN_TOTAL_SISTEMA.md` está sin seguimiento, no es de esta fase y no se tocó.

## 9. Base de datos

**Migraciones ejecutadas en `db_patrimonio`:** 001, 002 y 004, en ese orden y después del respaldo.

**Tablas y columnas modificadas**

| Tabla | Columna | Antes | Después |
|---|---|---|---|
| `inventory_verifications` | `asset_status` | `enum('Bueno','Regular','Malo')` | `enum('Bueno','Regular','Malo','Chatarra')` (001) |
| `assets` | `type` | `varchar(50)` | `varchar(255)` (002) |
| `inventory_verifications` | `asset_id` | `int(11)` | `int(10) unsigned NOT NULL` (004) |
| `inventory_verifications` | `office_id`, `responsible_id`, `verified_by` | `int(11)` NULL | `int(10) unsigned` NULL (004) |
| `inventory_campaigns` | `created_by` | `int(11)` NULL | `int(10) unsigned` NULL (004) |

**Índices nuevos** (004)

- `inventory_verifications`: `idx_office`, `idx_responsible`, `idx_verified_by`;
- `inventory_campaigns`: `idx_created_by`;
- `assets`: `idx_created_by`.

**FKs nuevas** (004): las 7 de §3, todas RESTRICT/RESTRICT.

**Datos:** sin cambios. Las sumas de verificación de las tablas alteradas son idénticas antes y después.

**Rollback**

- Cada migración tiene su `_rollback.sql`, que usa modo estricto en la sesión: falla en vez de truncar.
- El de la 004 se probó en la copia.

## 10. Pendientes

Requieren decisión de negocio o contable. No se implementaron.

1. **Estado patrimonial.**
   - Definir una columna o un estado explícito (vigente, baja en trámite o dado de baja) separado de la condición física.
   - Decidir qué hacer con `assets.status`, que hoy no se usa.
   - Regularizar los 9 bienes con estado ambiguo (§5).
2. **Fuente contable oficial.**
   - Decidir entre `accounting_accounts` y `asset_accounts`, o cómo se relacionan.
   - Resolver los 19 códigos que no existen en el plan de cuentas.
   - Completar `accounting_class` en 448 bienes.
3. **Corrección de datos** con documentación de respaldo y autorización:
   - 26 denominaciones truncadas (cotejar con el Excel);
   - 2 fechas `0000-00-00`;
   - 2 bienes con adquisición posterior al ingreso;
   - 16 bienes sin costo histórico;
   - 6 bienes con clase SUNASS `0`;
   - el valor neto negativo del bien 650;
   - los 4 números de serie duplicados.
4. **Documento de los responsables.** Confirmar el tipo de documento de los 30 responsables con código alfanumérico. Si se decide exigir DNI, la regla ya está en `Validator::dni`.

## 11. Riesgos

- **Bloqueo de la edición de bienes antiguos.**
  - Las validaciones nuevas podrían bloquear la edición de bienes con datos históricos inválidos.
  - Se mitigó: en la edición, las reglas de coherencia, de fecha futura y de referencia inactiva sólo se aplican a los campos que cambian, y las pruebas lo cubren.
  - Aun así, al editar un campo de fecha de los 2 bienes con fecha incoherente o de los 2 con fecha cero, el usuario deberá corregirla.
- **Borrado físico por SQL manual.**
  - Las FKs RESTRICT impedirán, por SQL manual, borrar un usuario, bien, oficina o responsable que tenga verificaciones, o un usuario que haya registrado bienes.
  - Es el efecto buscado, pero cualquier script futuro de limpieza deberá respetarlo.
- **CASCADE en `subgroups.group_id`.**
  - Esta FK preexistente es `CASCADE`: el borrado físico de un grupo borraría sus subgrupos (y fallaría por los bienes, que tienen RESTRICT).
  - Hoy no se dispara porque el borrado es lógico.
  - Se recomienda cambiarla a RESTRICT en una fase posterior.
- **Tiempo del ALTER de la 002.**
  - Copia la tabla `assets` y bloquea las escrituras durante el ALTER.
  - Con 720 filas no hubo incidencias; con más volumen habría que hacerlo en una ventana de mantenimiento.
- **Datos personales en el CSV.**
  - El CSV del diagnóstico contiene DNI y correos.
  - Queda fuera de git (`database/tools/salida/`), pero no debe compartirse sin control.
