# Migraciones de base de datos

`database/schema.sql` es la **foto del esquema** de `db_patrimonio` tomada en la línea base del
diagnóstico (2026-10-01) con:

```
mysqldump -uroot --no-data --routines --triggers --skip-dump-date --skip-comments db_patrimonio \
  | sed -E 's/ AUTO_INCREMENT=[0-9]+//' > database/schema.sql
```

Desde ese punto, **todo** cambio de esquema se hace con una migración en esta carpeta.
No se permiten `ALTER TABLE` manuales ni desde scripts de importación.

## Convención

| Archivo | Contenido |
|---|---|
| `NNN_descripcion.sql` | Cambio a aplicar |
| `NNN_descripcion_rollback.sql` | Deshace exactamente el cambio anterior |

- `NNN`: correlativo de 3 dígitos, sin huecos (`001`, `002`, …). Nunca se renumera ni se edita una migración ya aplicada; si hay un error, se crea una nueva.
- `descripcion`: minúsculas, `snake_case`, en español, indicando el hallazgo cuando aplique. Ej.: `001_verificaciones_estado_chatarra.sql` (§1.7).
- Cada archivo empieza con un comentario: hallazgo (§), autor, fecha y efecto esperado.
- Sólo DDL o datos de catálogo (permisos, roles). Las correcciones masivas de datos van en `database/tools/` con `--dry-run`.

## Orden de aplicación

1. Probar en `db_patrimonio_test` (copia completa de la BD real).
2. Probar el rollback en `db_patrimonio_test` y volver a aplicar.
3. Respaldar la BD real (`mysqldump --single-transaction --routines --triggers`).
4. Aplicar en la BD real **sólo con autorización**:
   `mysql -uroot db_patrimonio < database/migrations/NNN_descripcion.sql`
5. Regenerar `database/schema.sql` y commitearlo junto con la migración.

### 014 y 015 (INVENT Mobile): procedimiento específico

Procedimiento completo, con todas las consultas, en `docs/INVENT_MOBILE_ASIGNACION_EXCLUSIVA.md` §9.5. Resumen:

1. **Antes de nada:** decidir la exposición de la API (HTTPS). Al aplicar ambas, la API queda activa: el inicio de sesión deja de responder
   503. Si todavía no se usará, bloquearla en Apache antes de migrar. Para saber en qué estado está la API sin credenciales, usar
   `POST /api/mobile/auth/login` con el cuerpo `{}`:
   - **503 `MOBILE_API_UNAVAILABLE`:** no instalada;
   - **503 `MOBILE_API_INCOMPLETE`:** incompleta; el log de PHP dice qué falta;
   - **422 `DEVICE_UUID_INVALID`:** lista.

   Una petición sin token responde 401 en todos los estados: no sirve para esto (§9.5, «Comprobación HTTP de disponibilidad»).
2. **Respaldo** en `C:\respaldos\patrimonio\`, con `.sha256`, conteos, `CHECKSUM TABLE` de las 16 tablas y restauración de prueba:
   `mysqldump -uroot --single-transaction --routines --triggers --events --hex-blob --default-character-set=utf8mb4 db_patrimonio`.
   Comprobar `-- Dump completed` y los disparadores `trg_movements_sin_update` y `trg_movements_sin_delete`. La base de restauración
   de prueba (`db_patrimonio_restauracion_test`) se elimina después: contiene datos reales.
3. **Antes de aplicar:** `SELECT DATABASE()` = `db_patrimonio`; ninguna de las 6 tablas móviles ni ningún disparador `trg_assign_*`.
4. **Aplicar** con `C:\xampp\mysql\bin\mysql.exe` (usan `DELIMITER`): primero la 014; la 015 sólo si la 014 terminó sin error.
5. **Si la 015 falla a medias:** no reejecutarla (se niega con «aplicada EN PARTE»); ejecutar `015_movil_sincronizacion_rollback.sql`,
   que tolera estados parciales, y volver a aplicarla.
6. **Si la 014 falla a medias:** su rollback no sirve; recuperación manual (§9.5, paso 5):
   - `SELECT DATABASE()`;
   - que no quede ningún objeto de la 015. Si queda, primero el rollback de la 015: `fk_mobile_sync_device`
     (`mobile_sync_operations` → `mobile_devices`) y `fk_assign_asset_campaign` impedirían los borrados;
   - que cada tabla a eliminar exista y tenga 0 filas;
   - que ninguna clave foránea de tablas ajenas las referencie (`information_schema.REFERENTIAL_CONSTRAINTS`);
   - `DROP TABLE` en este orden: `inventory_campaign_assignment_assets` (`fk_assign_asset_assignment`) →
     `inventory_campaign_assignments` → `mobile_api_tokens` (`fk_mobile_token_device`) → `mobile_devices`.
   Si alguna comprobación falla, no borrar nada y restaurar el respaldo.
7. **Después de aplicar:**
   - 6 tablas nuevas vacías;
   - 5 disparadores `trg_assign_*` más los 2 de `movements`;
   - 4 columnas nuevas (`updated_by`, `updated_at`, `revoke_reason`, `active_campaign_id`);
   - `uq_assign_asset_active` y `fk_assign_asset_campaign` presentes, **sin** `fk_mobile_sync_verification`;
   - conteos y `CHECKSUM TABLE` de las 16 tablas sin cambios;
   - la web muestra la asignación habilitada;
   - `POST /api/mobile/auth/login` con `{}` responde 422 `DEVICE_UUID_INVALID`, no 503.
8. **Registrar:** regenerar `database/schema.sql` y anotar la fecha y el respaldo en la tabla siguiente.

## Registro de aplicación en `db_patrimonio` (base real)

Cada migración desde la 008 comprueba su propio estado: si ya fue aplicada, se detiene con un mensaje
(`SIGNAL`) y no modifica nada, de modo que una segunda ejecución accidental es inocua.

| Migración | Estado en `db_patrimonio` | Fase | Respaldo previo |
|---|---|---|---|
| 001 – 002 | Aplicadas | 2 | ver `docs/INFORME_FASE_2.md` |
| 003 | Aplicada | 1 | ver `docs/INFORME_FASE_1.md` |
| 004 | Aplicada | 2 | ver `docs/INFORME_FASE_2.md` |
| 005 | Aplicada | 4 | ver `docs/INFORME_FASE_4.md` |
| 006 | Aplicada | 5 | `db_patrimonio_pre_fase5_20261007_080534.sql` |
| 007 | Aplicada | 8 | `db_patrimonio_pre_fase8_20261007_104851.sql` |
| 008 | Aplicada (2026-10-07) | 9 | `db_patrimonio_pre_fase9_20261007_153302.sql` |
| 009 | Aplicada (2026-10-07 16:45) | 10 | `db_patrimonio_pre_fase10_migracion009_20261007_164528.sql` |
| 010 | Aplicada (2026-10-09 09:18) | 14 | `db_patrimonio_pre_fase14_20261009_091742.sql` |
| 011 | Aplicada (2026-10-09 09:18) — versión de la Fase 14 (elimina las columnas) | 14 | ídem |
| 012 | Aplicada (2026-10-09 09:18) | 14 | ídem |
| 013 | Aplicada (2026-10-09 09:44) — aditiva: estado «Nuevo» y `assets.condition_reason_id` | 15 | `db_patrimonio_pre_fase15_20261009_094450.sql` |
| 014 | **Preparada, NO aplicada** — aditiva: `mobile_devices`, `mobile_api_tokens`, `inventory_campaign_assignments`, `inventory_campaign_assignment_assets` (INVENT Mobile). Probada sólo en la base aislada `db_patrimonio_mobile_test` (`tests/mobile/preparar_bd_movil.php`). Mientras no se aplique, el inicio de sesión de `/api/mobile/*` (y toda petición con token) responde 503 `MOBILE_API_UNAVAILABLE`; sin token, 401. Con la 014 sola o cualquier instalación incompleta: 503 `MOBILE_API_INCOMPLETE` | Mobile 2 | pendiente (requiere respaldo y autorización) |
| 015 | **Preparada, NO aplicada (revisada 2026-10-12, antes de aplicarse)** — aditiva, requiere la 014. Incluye: columnas `updated_by`/`updated_at`/`revoke_reason` y CHECK de autorización de CAMPANA en `inventory_campaign_assignments`; **exclusividad en la base**: `active_campaign_id` + `UNIQUE(active_campaign_id, asset_id)` + FK compuesta a `(id, campaign_id)` + 5 disparadores (derivan `active_campaign_id`; sólo se crean asignaciones LISTA salvo `@asignaciones_mantenimiento='AUTORIZADO'`); tablas `mobile_sync_operations` (idempotencia por `op_uuid`; **`verification_id` sin FK, sólo índice**, para no impedir la anulación web de verificaciones) y `mobile_sync_photos`. Detecta una aplicación PARCIAL y pide ejecutar el rollback, que la recupera. Probada en bases aisladas: `tests/mobile/migracion_015_test.php` (aplicar, segunda ejecución, salvaguardas, fallo parcial y recuperación de 014/015) y `mobile_fase3_test.php` | Mobile 3 | pendiente (requiere respaldo y autorización; aplicar después de la 014) |

Los respaldos están en `C:\respaldos\patrimonio\`. Desde la 010 los rollbacks re-crean la estructura **vacía**: los datos
eliminados (columnas y catálogos administrativos de AVALON) sólo se recuperan desde el respaldo previo a la Fase 14
(`docs/FASE14_ELIMINACION_ESTRUCTURA_ADMINISTRATIVA.md`). El rollback de la 009 ya no es aplicable (re-apunta la FK a
`archive_reasons`, eliminada por la 010).
