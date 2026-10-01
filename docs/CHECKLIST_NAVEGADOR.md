# Checklist manual de pruebas de navegador

**Para qué:** `tests/smoke.php` prueba PHP y las APIs, pero **no ejecuta JavaScript**. Este checklist cubre lo que sólo se ve en el navegador: modales, DataTables, SweetAlert, escáner QR, cámara, impresión y escape de datos en el DOM.

**Cuándo:** (1) **línea base**, ahora, antes de 2A; (2) después de **2A+2B**, porque cambian el escape de salida y de entrada y tocan casi todas las vistas; (3) de nuevo tras 2C y 2D+2E, en las vistas afectadas.

**Cómo registrar:** en cada ítem anota `OK`, `FALLA` u `OBS` (observación) en la columna de la ronda. Si falla, anota qué viste y el error de consola. Los ítems marcados **[conocido]** describen un defecto ya documentado: en la línea base se espera que falle, y sirve para confirmar después que se corrigió.

---

## 0. Preparación (obligatoria)

| # | Paso |
|---|---|
| P-1 | **El navegador usa la BD de `.env`, que hoy es la real.** Antes de probar, cambia en `.env` `DB_NAME=db_patrimonio` por `DB_NAME=db_patrimonio_test`. Guarda una copia del `.env` original. **Al terminar, vuelve a dejar el original.** |
| P-2 | Carga los datos de prueba: `mysql -uroot db_patrimonio_test < tests/fixtures/navegador_seed.sql` (el script aborta si no es la copia). Crea registros `ZZ-PRUEBA` con comillas, `&`, `ñ`, `Ó`, `–`, `€` y una carga XSS **inofensiva** que sólo muestra `alert('XSS-…')`. |
| P-3 | **Verifica que la app apunta a la copia:** en *Bienes*, busca `ZZ-PRUEBA-001`. Ese bien **sólo existe en `db_patrimonio_test`**. Si no aparece, la app está usando la BD real: **detente** y revisa P-1. |
| P-4 | Navegador: Chrome o Edge actual, ventana nueva, **DevTools abierto (F12) en Consola y Red** durante toda la prueba. Prueba también en un celular para inventario, cámara y etiqueta (I-10 a I-14). |
| P-5 | Usuarios: `admin` (rol 1). Para las filas marcadas 👤2 usa el usuario `123456789` (Inventariador). En la copia puedes ponerle una contraseña temporal; `tests/auth_test.php` muestra cómo hacerlo y restaurarla. |
| P-6 | Al terminar: `mysql -uroot db_patrimonio_test < tests/fixtures/navegador_seed_rollback.sql` y **restaura `.env`**. El rollback quita los `ZZ-PRUEBA` sembrados; lo creado a mano (C-2, U-3, B-12) queda dado de baja en la copia, que es sólo de pruebas. |

**Señal de XSS:** si en cualquier momento aparece un `alert('XSS-…')`, **es una FALLA** del ítem donde ocurrió. Anota el texto exacto: dice qué dato lo disparó.
**Señal de doble escape:** ver literalmente `&quot;`, `&amp;`, `&#039;` o `&lt;` en pantalla, PDF o CSV **es una FALLA** (§2.6). Lo correcto es ver `"`, `&`, `'` y `<`.

---

## 1. Global (en cualquier vista)

| # | Acción | Resultado esperado | Base | 2A+2B |
|---|---|---|---|---|
| G-1 | Abrir cada vista del menú | Consola sin errores rojos; ninguna petición 4xx/5xx en Red (salvo las de los ítems de error) | | |
| G-2 | Menú lateral: entrar a *Toma de inventario* | El ítem queda resaltado como activo. **[conocido §5.5]**: hoy no se resalta | | |
| G-3 | Contraer/expandir el menú y recargar | Mantiene el estado (localStorage) | | |
| G-4 | Mensajes flash: guardar un registro, luego cerrar sesión | Toast "Éxito" / "Sesión cerrada correctamente." sin romper el JS | | |
| G-5 | Cerrar sesión y usar *Atrás* del navegador | No muestra datos; redirige a login | | |
| G-6 | Login con usuario o clave errónea | Mensaje en pantalla; no entra | | |
| G-7 | Dejar la sesión inactiva más de 45 min (o probarlo en 2C) | Redirige a login con mensaje de expiración | | |
| G-8 | Con 👤2, entrar a una URL de admin (p. ej. `/users`) | Página 403 "Acceso Denegado" | | |
| G-9 | Ancho de celular (DevTools → 390 px) en Bienes e Inventario | Sin desbordes que impidan operar; los modales se pueden cerrar | | |

## 2. Dashboard `/`

| # | Acción | Resultado esperado | Base | 2A+2B |
|---|---|---|---|---|
| D-1 | Cargar con admin | Tarjetas con totales (713 bienes) y gráficos Chart.js dibujados | | |
| D-2 | Cargar con 👤2 | **[conocido §3.1]** muestra 0 bienes (filtro por `created_by`). Sólo anotar; no se cambia en Fase 2 | | |

## 3. Bienes `/bienes`

| # | Acción | Resultado esperado | Base | 2A+2B |
|---|---|---|---|---|
| B-1 | Cargar listado | DataTable server-side, paginación, idioma español | | |
| B-2 | Buscar `ZZ-PRUEBA` | 1 fila; la denominación se ve como `Escritorio 1.20" <img…> & silla` en **texto**; sin `alert` | | |
| B-3 | Ordenar por cada columna; cambiar página y tamaño | Responde sin error | | |
| B-4 | 👁 Detalle de `ZZ-PRUEBA-001` | Modal con todas las pestañas; texto con comillas/`&`/`ñ`/`Ó` correcto; **sin `alert('XSS-bien')` ni `XSS-obs'`** | | |
| B-5 | Detalle del bien 153 (`030010114`) | **[conocido HA-03]** se muestra como "dado de baja" con fecha `00/00/0000`. Sólo anotar | | |
| B-6 | *Nuevo bien*: recorrer pestañas con *Siguiente/Anterior* | Navega todas las pestañas; valida obligatorios | | |
| B-7 | Grupo → Subgrupo | Al cambiar el grupo se cargan sus subgrupos | | |
| B-8 | Botón de búsqueda de **Responsable** (modal de catálogo) y buscar `Negrita` | Lista `Ana <b>Negrita</b> O'Brien & Pérez` como **texto**; al elegir, el toast "Asignado: …" no ejecuta HTML. **[conocido §5.1-1/2]**: hoy se ve en negrita | | |
| B-9 | Búsqueda de **Centro de costo** → `ZZ-PRUEBA` | Fila con `CC <img…> O'Brien & Cía`; **sin `alert('XSS-cc')`**. **[conocido §5.1-1]** | | |
| B-10 | Búsqueda de **Causal de baja** → `ZZ-PRUEBA` | **Sin `alert('XSS-causal')`**. **[conocido §5.1-1]** | | |
| B-11 | Búsqueda de **Cuenta del activo** y **Clase SUNASS** | Lista, paginación y selección correctas | | |
| B-12 | Guardar un bien nuevo `ZZ-PRUEBA-002` con denominación `Mesa "A" & B` y foto JPG | Éxito; al reabrir se ve `Mesa "A" & B`. **[conocido §2.6]**: hoy puede verse `&quot;`/`&amp;` | | |
| B-13 | Editar `ZZ-PRUEBA-002` **sin cambiar nada** y guardar | Éxito, sin "ya registrado" (§1.8) | | |
| B-14 | Editar y poner código `PAT-0001` | Rechazo "ya existió y fue dado de baja; no puede reutilizarse." (§1.8) | | |
| B-15 | Editar `ZZ-PRUEBA-002` dos veces seguidas eligiendo la cuenta del activo desde el buscador | La descripción de la cuenta **no acumula** `&amp;amp;`. **[conocido §5.2]** | | |
| B-16 | Subir como foto un `.txt` renombrado a `.jpg` | Hoy se acepta **[conocido §2.8]**; tras 2D debe rechazarse | | |
| B-17 | Escanear QR (modal de cámara en Bienes) | Abre la cámara, lee un QR impreso y abre el detalle | | |
| B-18 | *Imprimir ficha* (PDF) de `ZZ-PRUEBA-001` | PDF de 2 páginas; `"`, `&`, `ñ`, `Ó`, `–`, `€` legibles. **[conocido §4.15]**: hoy pueden salir `&quot;` o `?` | | |
| B-19 | *Imprimir etiqueta* de `ZZ-PRUEBA-001` | Etiqueta 80×50 mm con QR, logo y texto legible; sin `alert` | | |
| B-20 | *Exportar* (CSV) y abrir en Excel | Abre con columnas separadas; los acentos se ven bien; `ZZ-PRUEBA-001` aparece sin entidades HTML | | |
| B-21 | Dar de baja `ZZ-PRUEBA-002` | Confirmación; desaparece del listado | | |

## 4. Toma de inventario `/inventario`

| # | Acción | Resultado esperado | Base | 2A+2B |
|---|---|---|---|---|
| I-1 | Cargar | Barra de progreso, contadores y pestañas (Campo / Padrón) | | |
| I-2 | Cambiar de campaña en el selector | Recarga estadísticas y padrón | | |
| I-3 | *Nuevo año* → 2098 | Crea la campaña (§1.2) y la selecciona. Después, en la copia: `DELETE FROM inventory_campaigns WHERE year=2098` | | |
| I-4 | Buscar `ZZ-PRUEBA-001` en el campo de escaneo | Carga la ficha; denominación, oficina y custodio en **texto** | | |
| I-5 | Buscar `silla` (varias coincidencias) | Abre el modal de catálogo; la lista se ve bien; sin `alert` | | |
| I-6 | Confirmar `ZZ-PRUEBA-001` como inventariado, estado *Regular* | Diálogo de éxito **sin ejecutar HTML** (`alert('XSS-bien')`). **[conocido §5.1-3]**. Pregunta si imprimir etiqueta | | |
| I-7 | Confirmar un bien con estado **Chatarra** | Se guarda como Chatarra (§1.7). En la copia, la migración 001 ya está aplicada | | |
| I-8 | Historial multianual del bien verificado | Aparece la verificación con estado y usuario | | |
| I-9 | Revertir la verificación | Vuelve a "Pendiente"; las estadísticas se actualizan | | |
| I-10 | Celular: *Escanear con cámara* | Pide permiso, usa la cámara trasera y lee un QR | | |
| I-11 | Celular: tomar foto en campo (`capture=environment`) | Muestra vista previa; *Deshacer* funciona; se guarda con la verificación | | |
| I-12 | Laptop: foto con webcam (modal) | Captura y vista previa; al cerrar el modal la cámara se apaga | | |
| I-13 | *Imprimir etiqueta (1x1)* desde la verificación | Abre la etiqueta con `?print=true&year=…` y el diálogo de impresión | | |
| I-14 | Mientras un diálogo de SweetAlert está abierto, disparar una búsqueda | El diálogo no se cierra solo. **[conocido §5.5]**: `hideLoader()` cierra cualquier Swal | | |
| I-15 | Padrón: filtros Todos / Inventariados / Pendientes / Faltantes, oficina y custodio | Filtran correctamente | | |
| I-16 | Padrón: mostrar "Todos" (o el máximo) en el tamaño de página | No da error. **[conocido §3.2]**: `length=-1` puede romper la consulta | | |

## 5. Reportes `/reports`

| # | Acción | Resultado esperado | Base | 2A+2B |
|---|---|---|---|---|
| R-1 | Buscar sin filtros | Tabla y estadísticas por estado y por año | | |
| R-2 | Buscar el texto `silla` | Resultados (§1.3; antes daba error) | | |
| R-3 | Buscar `ZZ-PRUEBA` | Fila en **texto**, sin `alert('XSS-bien')`. **[conocido §5.1-4]** | | |
| R-4 | Combinar año, fechas, oficina, local, custodio, grupo, fuente y estado; luego *Limpiar filtros* | Filtra y limpia correctamente | | |

## 6. Catálogos (una fila por vista)

Para **cada** vista: Grupos/Subgrupos `/groups`, Responsables `/responsibles`, Oficinas `/offices`, Locales `/locations`, Fuentes `/funding-sources`, Centros de costo `/cost-centers`, Cuentas `/asset-accounts`, Clases SUNASS `/sunass-classes` y Causales `/discharge-reasons`.

| # | Acción | Resultado esperado | Base | 2A+2B |
|---|---|---|---|---|
| C-1 | Cargar listado y buscar | DataTable con idioma español; los registros `ZZ-PRUEBA` se ven como **texto** | | |
| C-2 | *Nuevo* con nombre `Prueba "Q" & Cía` | Guarda; al reabrir se ve igual, sin `&quot;`/`&amp;` (§2.6) | | |
| C-3 | Editar sin cambios | Éxito, sin falso duplicado (§1.8) | | |
| C-4 | Editar poniendo el código de otro registro | Rechazo con mensaje | | |
| C-5 | Eliminar un registro **sin** vínculos (el creado en C-2) | Confirmación y eliminación | | |
| C-6 | Eliminar uno **con** bienes vinculados | Rechazo con mensaje. En Centros de costo y Cuentas, antes daba error de servidor (§1.4/§1.5) | | |
| C-7 | Subgrupos: crear y editar dentro de un grupo | Funciona; el modal de subgrupo se abre desde el grupo | | |

## 7. Roles `/roles` y Usuarios `/users`

| # | Acción | Resultado esperado | Base | 2A+2B |
|---|---|---|---|---|
| U-1 | Roles: abrir la matriz del rol *Consulta* | Modal con los permisos agrupados por módulo; los nombres se ven como texto | | |
| U-2 | Marcar o desmarcar un permiso y guardar; reabrir | Persiste. **Revertir el cambio después** | | |
| U-3 | Usuarios: crear `zz_prueba` (rol Consulta, clave conocida) y editarlo sin cambios | Éxito; sin falso duplicado | | |
| U-4 | Iniciar sesión como `zz_prueba`; luego, como admin, ponerlo *Inactivo* e intentar entrar otra vez con él | La primera vez entra; inactivo no entra (§2.1) | | |
| U-5 | Eliminar `zz_prueba` y crear otro usuario con el mismo username | Elimina; luego rechazo "ya existió y fue dado de baja" (§1.8) | | |
| U-6 | Intentar eliminar el propio usuario `admin` | Rechazo "No puede eliminar su propia cuenta" | | |

---

## 8. Resumen de la ronda

| Ronda | Fecha | Quién | OK | FALLA | OBS | Observaciones / errores de consola |
|---|---|---|---|---|---|---|
| Línea base (antes de 2A) | | | | | | |
| Después de 2A+2B | | | | | | |
| Después de 2C | | | | | | |
| Después de 2D+2E | | | | | | |

**Recuerda P-6:** retirar los datos de prueba y **restaurar `.env`** a `db_patrimonio`.
