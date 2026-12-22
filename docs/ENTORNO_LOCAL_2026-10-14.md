# INVENT — Entorno local funcional (2026-10-14)

## Causa del aviso «No se pueden asignar responsables ni bienes en este servidor»

- **Configuración leída:** `.env` tenía `DB_NAME=db_patrimonio`. Ninguna configuración de Apache define otra base.
- **Situación de esa base:** no tiene las migraciones 014 y 015 (`MobileSchema` = `NOT_INSTALLED`).
- **Dónde estaban aplicadas:** sólo en `db_patrimonio_produccion` y en bases de prueba, a las que la aplicación local no se conectaba. Por eso el aviso era correcto para la base conectada y la API respondía 503.

## Corrección

1. **Respaldo previo**, en `C:\respaldos\patrimonio\`, con su SHA-256 en `SHA256SUMS_entorno_local_20261014_171207.txt`:
   - `db_patrimonio_completo_20261014_171207_antes_entorno_local.sql`;
   - copia del `.env`: `env_invent_20261014_171207_antes_entorno_local.txt`.
2. **Base local de trabajo nueva:** `db_patrimonio_local`, restaurada desde ese respaldo.
   - Antes de migrar era idéntica a `db_patrimonio`: mismo `CHECKSUM` en las 16 tablas y los 720 bienes.
   - Se le aplicaron las migraciones **014** y **015**, en orden. Una segunda ejecución de la 015 se niega («ya aplicada»).
   - Resultado: `MobileSchema` = **READY**, sin objetos faltantes ni inesperados.
3. **`.env`:** ahora tiene `DB_NAME=db_patrimonio_local`, con un comentario. Para volver a la base original basta poner `DB_NAME=db_patrimonio`.
4. **Datos de prueba**, sólo en `db_patrimonio_local`:
   - usuarios `resp_a` y `resp_b` (rol Inventariador), con contraseñas aleatorias en `C:\xampp\invent_local\credenciales_prueba.txt`, fuera de la carpeta web;
   - desde el panel se asignaron, en la campaña existente «Inventario Físico Anual 2026»:
     - a A, **11 bienes**: 1 individual y los 10 de la oficina «Departamento de Cobranzas»;
     - a B, **6 bienes**: los de «Oficina de Contabilidad».

**No se modificaron** `db_patrimonio` ni `db_patrimonio_produccion`, y los bienes importados están intactos.

## URL locales

- **Formulario de asignación:** http://localhost:8080/invent/inventario/asignaciones (menú «Asignar bienes»).
- **API móvil local:** `http://localhost:8080/invent/api/mobile`.
- **Teléfono:** la app instalada usa `http://127.0.0.1:8099/invent`. Con el teléfono conectado por USB se redirige ese puerto al Apache local, **sin reinstalar**:

  ```
  "%LOCALAPPDATA%\Android\Sdk\platform-tools\adb.exe" reverse tcp:8099 tcp:8080
  ```

  - **Primera apertura:** pedirá iniciar sesión, porque el token anterior era de otra base. Los datos locales se conservan.
  - **Usuarios:** `resp_a` o `resp_b`.
  - **Antes de cerrar la sesión:** sincronizar las operaciones pendientes. La app impide que entre otro usuario mientras queden pendientes del anterior.

## Verificación

| Comprobación | Resultado |
|---|---|
| Base que usa la web | `db_patrimonio_local`: el inicio de sesión del administrador en Apache quedó registrado en ella y no en `db_patrimonio` |
| Base que usa la API | `db_patrimonio_local`: `login {}` → **422**, ya no 503; las descargas coinciden con sus asignaciones |
| Migraciones 014 y 015 | Aplicadas y completas (6 tablas, 4 columnas, índices únicos, claves foráneas, CHECK y 5 disparadores) |
| Formulario en Chrome contra Apache real | Visible y sin aviso; asignación individual y por oficina; lista previa; resultado; bienes por responsable; un bien de A no se asigna a B; 0 errores JavaScript |
| Crear campaña desde la interfaz | Rechazada correctamente: ya existe la campaña 2026 (regla de una campaña por año). La creación se comprobó en la prueba automática sobre la copia |
| API en vivo (Apache) | **12/12**: A descarga 11 y B 6 (de 720); ninguno consulta los bienes del otro; un `user_id` forzado se ignora; mensajes en español |
| Prueba automática sobre una copia (`db_patrimonio_localcopia_test`) | **52/52**: crear campaña, asignar, exclusividad atómica, revocación, operación pendiente rechazada y conservada, reintentos sin duplicados, B-2 |
| Bienes originales | `db_patrimonio` sin cambios; los 720 bienes de `db_patrimonio_local` son idénticos a los originales |

Evidencias: `docs/evidencias/entorno_local_20261014/`.
