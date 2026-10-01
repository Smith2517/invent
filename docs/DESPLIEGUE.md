# Runbook de despliegue: Fase 2, entrega (i) 2A + 2B

**Sistema:** Control Patrimonial EPS RIOJA S.A. · **Servidor:** Apache 2.4.58 + PHP 8.2.12 (XAMPP), `http://localhost:8080` / `https://…:443`
**Código en producción:** el directorio `C:\xampp\htdocs\invent` **es** el sitio publicado. Todo lo que cambie ahí (rama, merge o checkout) entra en vivo de inmediato.
**Código a desplegar:** rama `fix/diagnostico-2026-10-2ab`, preparada en `C:\xampp\worktrees\invent-2ab`, que Apache no publica.

| Paso | Commits que entran | ¿Toca datos? |
|---|---|---|
| **2A** · escape de salida | `284670b` (collation de la conexión, HA-07) · `4577baf` (PDF §4.15) · `4a4c88e` (vistas §5.1/§5.2) | **No** |
| **2B** · entrada sin escapar | `4aa6354` (§2.6 + `decode_entidades.php`) · `4476014` (§2.5 + `redactar_password_bitacora.php`) · `3a0ba62` (prueba) | **Sí:** decodificación (y redacción, si se autoriza) |

> **Por qué este orden:** 2A hace que las vistas escapen al imprimir. Si 2B (dejar de escapar al guardar) entrara antes, los datos nuevos llegarían crudos a vistas que todavía no escapan, y eso abre XSS. Por eso 2A va primero y se verifica antes de 2B.
> **Por qué la decodificación va en la misma ventana que 2B:** con 2B las vistas escapan una sola vez. Un dato que siga guardado escapado (`A&amp;B`) se vería literalmente como `A&amp;B` hasta decodificarlo. El dry-run del 01/10/2026 encontró **0** celdas escapadas en la BD real, así que la ventana es corta y de bajo riesgo, pero el orden se mantiene.

---

## 0. Prerrequisitos (antes de la ventana)

| # | Verificación | Comando / criterio |
|---|---|---|
| 0.1 | `htdocs` limpio, en la rama correcta | `cd C:\xampp\htdocs\invent` · `git status` → sin cambios · `git branch --show-current` → `fix/diagnostico-2026-10` |
| 0.2 | La rama 2ab contiene los commits de la tabla | `git log --oneline fix/diagnostico-2026-10..fix/diagnostico-2026-10-2ab` → 6 commits |
| 0.3 | Pruebas verdes en el worktree (contra `db_patrimonio_test`) | `cd C:\xampp\worktrees\invent-2ab` · `php tests/smoke.php` → 43/43 · `php tests/auth_test.php` · `php tests/unique_edit_test.php` |
| 0.4 | Checklist de navegador de 2A+2B aprobado **en la copia** | `docs/CHECKLIST_NAVEGADOR.md`, ronda "Después de 2A+2B", con `.env` del worktree o de htdocs apuntando a `db_patrimonio_test` |
| 0.5 | (Opcional) Refrescar la copia desde la real y repetir 0.3 | `mysqldump … db_patrimonio | mysql … db_patrimonio_test` |
| 0.6 | Ventana acordada con usuarios: **nadie edita** durante 2B | Aviso previo; duración estimada: 2A ≈ 10 min, 2B ≈ 10 min |
| 0.7 | Carpeta de respaldos fuera de `htdocs` | p. ej. `C:\respaldos\patrimonio\` |

`php` en estos comandos es `C:\xampp\php\php.exe`, el mismo PHP 8.2.12 de Apache. El `php` del PATH es otro (Laragon 8.1.10).

---

## 1. Respaldo previo a 2A

```bat
set R=C:\respaldos\patrimonio
set F=%DATE:~-4%%DATE:~3,2%%DATE:~0,2%
C:\xampp\mysql\bin\mysqldump -uroot --single-transaction --routines --triggers db_patrimonio > %R%\db_pre2A_%F%.sql
cd C:\xampp\htdocs\invent
git tag pre-2A
```

**Criterio:** el `.sql` pesa más de 1 MB y termina con `-- Dump completed`. Anota su SHA-256 (`certutil -hashfile archivo SHA256`).

## 2. Despliegue de 2A

```bat
cd C:\xampp\htdocs\invent
git merge --no-ff 4a4c88e -m "deploy: Fase 2 entrega (i) - 2A escape de salida"
```

`4a4c88e` incluye `284670b` y `4577baf`. No hay migraciones ni cambios de datos.

## 3. Verificación de 2A (en producción, sólo lectura)

| # | Verificación | Esperado |
|---|---|---|
| 3.1 | Login `admin` en `http://localhost:8080/invent` | Entra; Dashboard con 713 bienes |
| 3.2 | DevTools (F12) → Consola en Bienes, Inventario y Reportes | Sin errores rojos (`esc is not defined` sería FALLA) |
| 3.3 | Bienes → buscar un código → 👁 Detalle; abrir el buscador de **Responsable** y de **Centro de costo** | Listas y modal correctos |
| 3.4 | Reportes → buscar `silla` | Resultados y estadísticas |
| 3.5 | Ficha PDF de un bien con tildes | Tildes, `–`, `“ ”`, `€` legibles |
| 3.6 | Etiqueta `…/bienes/etiqueta/ID?year=abc` | Muestra el año actual (validación del año) |
| 3.7 | Provocar un error (p. ej. eliminar un centro de costo con bienes) | El mensaje sale como texto en SweetAlert |

**Si algo falla →** Rollback de 2A (§7.1). Si todo pasa, continúa.

## 4. Respaldo previo a 2B

```bat
C:\xampp\mysql\bin\mysqldump -uroot --single-transaction --routines --triggers db_patrimonio > %R%\db_pre2B_%F%.sql
cd C:\xampp\htdocs\invent
git tag pre-2B
```

## 5. Despliegue de 2B y decodificación (misma ventana, nadie editando)

```bat
cd C:\xampp\htdocs\invent
REM 5.1 Dry-run en la BD real: cuántas celdas hay que decodificar (esperado ~0) y que no haya choques UNIQUE
C:\xampp\php\php.exe database\tools\decode_entidades.php --db=db_patrimonio --detalle

REM 5.2 Entra 2B (la entrada deja de escaparse)
git merge --no-ff fix/diagnostico-2026-10-2ab -m "deploy: Fase 2 entrega (i) - 2B entrada sin escapar"

REM 5.3 Decodificación (sólo si 5.1 mostró celdas > 0 y "Choques con índices únicos: ninguno")
C:\xampp\php\php.exe database\tools\decode_entidades.php --db=db_patrimonio --apply --confirmo-respaldo
REM   → anotar el run_id que imprime (necesario para revertir)

REM 5.4 (OPCIONAL, requiere tu autorización expresa) Redacción de hashes en la bitácora (§2.5).
REM     IRREVERSIBLE: el único rollback es el respaldo del paso 4.
C:\xampp\php\php.exe database\tools\redactar_password_bitacora.php --db=db_patrimonio
C:\xampp\php\php.exe database\tools\redactar_password_bitacora.php --db=db_patrimonio --apply --confirmo-respaldo
```

Si 5.1 muestra choques con índices UNIQUE, **no** sigas con 5.2: resuelve los duplicados primero o pospón 2B.

## 6. Verificación de 2B

| # | Verificación | Esperado |
|---|---|---|
| 6.1 | `decode_entidades.php --db=db_patrimonio` (dry-run) | `Total: 0 celdas` |
| 6.2 | Login `admin` y del Inventariador (`123456789`) | Ambos entran. Si alguno tenía `& < > " '` en la clave, entra igual y su hash se migra solo |
| 6.3 | Crear un grupo de prueba `ZZ "Q" & Cía`, reabrirlo, eliminarlo | Se ve `"` y `&`, no `&quot;`/`&amp;` |
| 6.4 | En SQL: `SELECT description FROM groups WHERE code LIKE 'ZZ%';` (antes de eliminarlo) | `ZZ "Q" & Cía` guardado sin entidades |
| 6.5 | Editar un bien sin cambios y volver a abrirlo | El texto no cambia |
| 6.6 | Si se hizo 5.4: `SELECT COUNT(*) FROM audit_logs WHERE details LIKE '%$2y$%';` | `0`, y existe un registro `REDACCION_BITACORA` |
| 6.7 | `SELECT action, COUNT(*) FROM audit_logs WHERE created_at >= CURDATE() GROUP BY action;` | Aparecen `DECODIFICACION_ENTIDADES` (si hubo celdas), `UPDATE`, etc. |

Cierre: ejecutar la ronda "Después de 2A+2B" del checklist en producción, sólo en ítems de lectura. Luego `git tag deploy-2A2B`.

---

## 7. Rollback

### 7.1 Rollback de 2A (sólo código; no hay datos que revertir)
```bat
cd C:\xampp\htdocs\invent
git status                       REM debe estar limpio
git reset --hard pre-2A
```

### 7.2 Rollback de 2B: elegir según el caso

| Caso | Acción |
|---|---|
| **A. Sólo código** (falla funcional, sin decodificación aplicada) | `git reset --hard pre-2B` |
| **B. Código + decodificación** (sin 5.4) | 1) `php database\tools\decode_entidades.php --db=db_patrimonio --revertir=RUN_ID` (dry-run) · 2) lo mismo con `--apply --confirmo-respaldo` · 3) `git reset --hard pre-2B`. El modo revertir sólo restaura celdas que siguen con el valor decodificado y reporta conflictos si alguien las editó después |
| **C. Se aplicó 5.4 o hay duda sobre los datos** | Restaurar el respaldo del paso 4: `mysql -uroot db_patrimonio < %R%\db_pre2B_%F%.sql` y `git reset --hard pre-2B`. **Se pierde lo capturado después del respaldo**, que debe ser nada si se respetó la ventana |

**Orden importante en B:** primero revertir los datos y luego el código. Si se revierte primero el código, la app vuelve a escapar al guardar mientras los datos siguen decodificados.

### 7.3 Rollback total a antes de la entrega (i)
```bat
mysql -uroot db_patrimonio < %R%\db_pre2A_%F%.sql
git reset --hard pre-2A
```

---

## 8. Registro de la ejecución (completar)

| Paso | Fecha/hora | Quién | Resultado | Evidencia (hash de respaldo, run_id, salida) |
|---|---|---|---|---|
| 1 Respaldo pre-2A | | | | |
| 2 Merge 2A | | | | |
| 3 Verificación 2A | | | | |
| 4 Respaldo pre-2B | | | | |
| 5.1 Dry-run decodificación | | | | |
| 5.2 Merge 2B | | | | |
| 5.3 Decodificación | | | | run_id: |
| 5.4 Redacción (opcional) | | | | |
| 6 Verificación 2B | | | | |

## Pendiente fuera de esta entrega

- Migraciones **001** (Chatarra) y **002** (`assets.type` 255) de la Fase 1: independientes de 2A/2B; aplicar con respaldo según `database/migrations/README.md`.
- `corregir_mojibake.php` (HA-02, 45 celdas): independiente; aplicar sólo con autorización, en ventana con respaldo.
