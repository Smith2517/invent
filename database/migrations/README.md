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
