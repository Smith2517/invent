# Migración: bienes según «INVENTARIO 2026 (2)» y eliminación de las pruebas

Preparado el 12/11/2026. Probado en copias del volcado de producción `u500541674_inventario.sql` (11/11/2026 20:49).

| Archivo | Para qué | Cuándo |
|---|---|---|
| `01_aplicar_inventario_2026_v2.sql` | Deja los bienes exactamente como el documento 2 | Ahora, en producción |
| `01_rollback_inventario_2026_v2.sql` | Deshace el 01 (sólo si hiciera falta) | Sólo si hay que volver atrás |
| `02_eliminar_pruebas.sql` | Elimina los 3 bienes de prueba y la campaña «PRUEBA» | Cuando terminen las pruebas |
| `generar_sql.php` | Regenera el 01 desde el XLS cargado en una base `_test` | No se usa en producción |

SHA-256, para comprobar que el archivo que se sube es el probado:

```
060af4f75fe14206ac408b62f49b0a5727231e9c127b8ac762739dae34efec6c  01_aplicar_inventario_2026_v2.sql
984e6c1a4ff39896baa9af031ce61b933f54115eda7aee0076aa37d7627373b7  01_rollback_inventario_2026_v2.sql
f8a74d10a5d79e66cbffa4d15245b1a2cb0b5249eb3e1da98d9521156a1bd9e2  02_eliminar_pruebas.sql
```

En Windows se comprueba con `certutil -hashfile <archivo> SHA256`.

---

## 1. Migración en producción (01)

### Qué hace

El 01 lo hace todo o nada.

1. **Crea 8 ubicaciones nuevas** que pide el documento:
   - Línea de Conducción
   - Línea de Impulsión
   - Redes de Distribución
   - Colectores
   - Cámara de Bombeo
   - Conexiones de Agua
   - Conexiones de Desagüe
   - Instalaciones de Medidores
2. **Actualiza los 646 bienes que ya están en el sistema:**
   - les pone la **oficina y la ubicación** de su sección del documento (tabla de abajo);
   - les pone la **fecha de ingreso** del documento (cambian 10);
   - corrige **8 denominaciones** que tenían caracteres dañados (MOTOGUADA¥A → MOTOGUADAÑA, N§ → Nº, A¥O → AÑO, …) o la errata «IMPORESORA».
3. **Agrega los 14 bienes que faltaban** (Gerencia de Operaciones, ingresados en septiembre y octubre de 2026):
   - quedan con condición «Bueno», estado ACTIVO y sin responsable;
   - la condición real se registra al verificarlos;
   - el QR se genera solo.
4. **Elimina los 67 bienes de AVALON que no figuran en el documento.** Ninguno tiene fotos, movimientos, verificaciones ni asignaciones.
5. **No toca** usuarios, responsables, oficinas, campañas ni los 3 bienes de prueba.
6. Resultado: **663 bienes**, los 660 del documento más los 3 de prueba.

### Oficina y ubicación por sección del documento

| Sección del documento | Oficina | Ubicación |
|---|---|---|
| Gerencia General | Gerencia General | Oficinas Administrativas |
| Of. de Desarrollo y Presupuesto | Oficina de Desarrollo y Presupuesto | Oficinas Administrativas |
| Of. de Recursos Humanos | Oficina de Recursos Humanos | Oficinas Administrativas |
| Secretaría de Gerencia General | Secretaria de Gerencia General | Oficinas Administrativas |
| Of. de Tecnología de la Información | Oficina de Tecnologías de la Información y Comunicaciones | Oficinas Administrativas |
| Gerencia de Administración y Finanzas | Gerencia de Administración y Finanzas | Oficinas Administrativas |
| Of. de Contabilidad | Oficina de Contabilidad | Oficinas Administrativas |
| Of. de Tesorería | Oficina de Tesorería | Oficinas Administrativas |
| Of. de Logística y Control Patrimonial | Oficina de Logística y Control Patrimonial | Oficinas Administrativas |
| Área de Almacén | Unidad de Almacen | Oficinas Administrativas |
| Gerencia de Operaciones | Gerencia de Operaciones | Oficinas Administrativas |
| Of. de Control de Calidad de Agua y Efluentes | Oficina de Control de Calidad de Agua y Efluentes | Oficinas Administrativas |
| Gerencia Comercial | Gerencia Comercial | Oficinas Administrativas |
| Of. Control Comercial y AC (Asistente de cobranza / Atención al cliente) | Oficina de Control Comercial y Atención al Cliente | Oficinas Administrativas |
| Of. de Catastro Comercial, Medición y Facturación | Oficina de Catastro Comercial, Medición y Facturación | Oficinas Administrativas |
| G. Operaciones (Captación Uquihua) | Gerencia de Operaciones | Instalaciones de Captación Uquihua |
| Instalaciones de Planta de Tratamiento de Agua Potable | Gerencia de Operaciones | Planta de Tratamiento de Agua Potable |
| G. Operaciones (Cisterna) | Gerencia de Operaciones | Instalaciones de Cisterna |
| G. Operaciones (Reservorio) | Gerencia de Operaciones | Instalaciones de Reservorios |
| G. Operaciones (Línea de conducción / impulsión, Redes, Colectores, Cámara de bombeo, Conexiones agua / desagüe) | Gerencia de Operaciones | La ubicación nueva del mismo nombre |
| G. Comercial (Instalaciones de medidores) | Gerencia Comercial | Instalaciones de Medidores |
| G. Operaciones (Planta de Tratamiento de Aguas Residuales) | Gerencia de Operaciones | Planta de Tratamiento de Agua Residual |

### Pasos (Hostinger → phpMyAdmin)

1. **Respaldo completo:** en phpMyAdmin, entrar a la base → *Exportar* → *Personalizado* → formato SQL → *Exportar*. Guardar el archivo con la fecha.
2. Comprobar el SHA-256 del `01_aplicar_inventario_2026_v2.sql` (arriba).
3. En phpMyAdmin, **seleccionar la base de producción** en el panel izquierdo → *Importar* → elegir `01_aplicar_inventario_2026_v2.sql` → juego de caracteres **utf-8** → *Importar*.
4. **Resultado esperado:** la última consulta muestra `bienes_total = 663`, `del_documento = 660` y `fuera_del_documento = 3`.
5. Revisar en la web:
   - *Bienes* muestra 663;
   - el filtro por oficina y ubicación coincide con el documento;
   - el reporte en Excel sirve para comparar con el XLS.

**Si se detiene con un mensaje `INV2026V2: …`, no cambió ningún bien.** Los motivos posibles son:

- la base de producción cambió desde el 11/11 (se registraron o borraron bienes);
- falta alguna oficina;
- la migración ya estaba aplicada.

En ese caso, avisar antes de reintentar. Si llegó a crear las tablas `bk_inv2026v2_assets` y `bk_inv2026v2_locations`, hay que borrarlas antes de reintentar.

### Si hay que deshacerla

Importar `01_rollback_inventario_2026_v2.sql` con la base seleccionada. Deja los bienes y las ubicaciones como estaban, usando `bk_inv2026v2_*`; en la prueba, la base quedó idéntica (mismo CHECKSUM).

El rollback se niega si después de migrar ya se verificó, se fotografió o se movió alguno de los 14 bienes agregados.

Las tablas `bk_inv2026v2_*` quedan en la base como respaldo. Se pueden borrar cuando ya no se necesiten.

---

## 2. Después de las pruebas: eliminar los 3 bienes de prueba y la campaña «PRUEBA» (02)

### Qué elimina

- Los bienes **123465789** (PRUEBA), **1234567890123** (FSDFSDFSD) y **123465780** (PRUEBITA). Se borran con sus fotos, movimientos, verificaciones, asignaciones y operaciones del móvil.
- La campaña cuyo título es exactamente **«PRUEBA»**, con todo lo que depende de ella: asignaciones, verificaciones, historial, movimientos y operaciones del móvil.
- Al borrarla **queda libre el año 2026** para crear la campaña real; el sistema permite una campaña por año.

### Qué no hace

- No borra usuarios, oficinas, ubicaciones, responsables, dispositivos ni la auditoría. Agrega una fila `ELIMINAR_PRUEBAS_2026` en la auditoría.
- **No deshace lo que las pruebas cambien en bienes reales.** Eso incluye la condición, la ubicación y la foto principal tomada desde la app.
  - Si en la campaña PRUEBA se verifica algún bien real, el script **se detiene y los lista**.
  - Para continuar igual, editar al inicio del script `SET @incluir_bienes_reales = 'NO';` y cambiarlo por `'SI'`. Después, corregir esos bienes a mano en la web.
  - **Recomendación: hacer las pruebas sólo con los 3 bienes de prueba.**
- No borra archivos del servidor; el script los lista (ver paso 5).

Si durante las pruebas se registran **más bienes de prueba**, se agregan sus códigos en la línea `INSERT INTO tmp_pruebas_codigos VALUES (…)` al inicio del script. Sólo acepta bienes registrados en el sistema: si un código es de la importación AVALON, se detiene.

### Pasos

1. **En el teléfono:**
   - sincronizar todo lo pendiente (Operaciones → Sincronizar);
   - después de ejecutar el script, cerrar sesión y volver a entrar para que desaparezca la campaña PRUEBA.
2. **Respaldo completo** en phpMyAdmin, igual que en la sección 1.
3. Seleccionar la base de producción → *Importar* → `02_eliminar_pruebas.sql` → utf-8 → *Importar*.
4. **Resultado esperado:** `bienes_prueba_restantes = 0` y `campanas_prueba_restantes = 0`. Con la migración 01 ya aplicada, `bienes_total` es **660**.
5. Con la consulta «archivo_a_borrar» que muestra el script, borrar esos archivos en el **Administrador de archivos** de Hostinger. Están dentro de la carpeta pública del sistema, en `assets/uploads/…`. Con los datos actuales son 5:
   - 2 fotos del bien 123465780;
   - los QR `qrc_724_…`, `qrc_725_…` y `qrc_726_…`.

**Si se detiene** (`PRUEBAS: …`), no se borró nada, pero las tablas `bk_pruebas_*` ya se crearon. Hay que borrarlas antes de reintentar:

```sql
DROP TABLE bk_pruebas_assets, bk_pruebas_asset_photos, bk_pruebas_inventory_campaigns, bk_pruebas_assignments,
           bk_pruebas_assignment_assets, bk_pruebas_verifications, bk_pruebas_verification_history, bk_pruebas_movements,
           bk_pruebas_sync_operations, bk_pruebas_sync_photos;
```

Si termina bien, esas tablas guardan lo eliminado. Se pueden borrar cuando ya no se necesiten.

---

## Pruebas realizadas (12/11/2026, base aislada `db_patrimonio_migv2_test`, copia del volcado de producción)

| Prueba | Resultado |
|---|---|
| 01 aplicado | 663 bienes; 660 en su oficina, ubicación y fecha según el documento; 14 agregados; 67 eliminados |
| 01 ejecutado otra vez | Se niega: «la migración ya se aplicó» |
| Rollback | 716 bienes; CHECKSUM de `assets` y `locations` idéntico al original |
| 01 reaplicado tras el rollback | Correcto |
| 02 con un bien «real» verificado en la campaña | Se detiene y no borra nada |
| 02 | 660 bienes; 0 campañas; los 3 de prueba eliminados con 4 movimientos, 1 verificación, 1 operación móvil, 2 fotos y 1 asignación; los disparadores de los movimientos siguen activos |
