# FASE 11 · ADAPTACIÓN DEFINITIVA DEL MÓDULO DE BIENES AL MODELO FÍSICO-OPERATIVO

- Fecha: 2026-10-07 · Rama `fix/diagnostico-2026-10` · **sin commit ni push**.
- Base real: **no se modificó** (sin migraciones ni escritura de datos; por eso no se hizo respaldo).
- No se repite la documentación de las Fases 8, 9 y 10 (`INFORME_FASE_8.md`, `FASE9_CONCILIACION_AVALON.md`, `FASE10_AJUSTE_IMPLEMENTACION.md`).

## 1. Objetivo

Que el módulo de bienes funcione como control **físico y operativo**, no como copia de AVALON.
- AVALON sigue siendo la fuente administrativa y patrimonial oficial.
- INVENT conserva sus datos sin interpretarlos ni transformarlos, y no los exige para ninguna operación física.

**Punto de partida.** Casi todo el objetivo ya estaba implementado en las Fases 8 a 10 y la migración 009.
- Esta fase lo **verificó punto por punto**, con una prueba nueva que cubre los 18 requisitos.
- Cambió **sólo lo que faltaba**: la organización del formulario.

## 2. Cambios realizados

| Cambio | Archivo |
|---|---|
| Formulario del bien reorganizado: Identificación · Asignación física · Estado · Fotografía y QR · Observaciones | `app/Views/assets/index.php` |
| Aviso en el formulario: el QR se genera con el código y la evidencia del inventario no reemplaza la foto principal | `app/Views/assets/index.php` |
| Prueba nueva de los 18 requisitos (38 comprobaciones) | `tests/fase11_modelo_fisico_test.php` |
| Este documento | `docs/FASE11_ADAPTACION_MODELO_FISICO.md` |

**Sin cambios en:** controladores, modelos, servicios, permisos, rutas y base de datos. No se encontró ninguna operación física que dependiera de un dato administrativo.

## 3. Campos operativos

| Sección | Campos |
|---|---|
| Identificación | Código patrimonial\*, nombre\*, categoría\*, marca, modelo, serie, características |
| Asignación física | Oficina\*, ubicación física\*, responsable\* |
| Estado | Condición física\* (Bueno, Regular, Malo, Chatarra, Para Reparación, Para Baja), fecha de ingreso\* |
| Fotografía y QR | Fotografía principal, fotografías adicionales; el QR es automático |
| Observaciones | Observaciones |
| Situación (sólo en el detalle) | Archivo: motivo, fecha, usuario y observación. Baja: fecha, motivo, documento, observación y usuario |

\* Obligatorio en el alta.

En la edición, un bien de AVALON con oficina, ubicación o responsable PENDIENTE puede seguir pendiente. Un dato ya asignado no se puede quitar. Esto viene de la Fase 9.

## 4. Campos administrativos que dejaron de ser necesarios

**Qué son.** 37 columnas de `assets` que no son operativas, más sus catálogos:
- grupo, subgrupo y correlativo;
- cuentas y clase contable;
- costo histórico, mejoras, valores, depreciación, valor residual, valor neto, vida útil y porcentaje;
- centro de costo, fuente de financiamiento y SUNASS;
- modalidad, tipo de ingreso, documentos de ingreso e indicadores.

**Cómo quedan:**
- **No se capturan, no se validan y no se exigen** en el alta, la edición, el inventario, el archivo, la baja, los reportes ni el dashboard. Ocurre así desde la Fase 8 y la prueba de esta fase lo comprueba.
- **Siguen almacenados sin cambios.** Un alta que los envíe a mano los ignora: quedan con su valor por defecto. Una edición o una verificación los conserva idénticos.
- Sin DROP COLUMN, DROP TABLE ni retiro de FK (regla de transición).
- **Consulta:** se conservan en la base y la API de detalle (`/api/bienes/detalle/{id}`) los devuelve. La interfaz no los muestra desde la Fase 8.

## 5. Registro de nuevos bienes

**Obligatorios:**
- código patrimonial, nombre, categoría, oficina, ubicación, responsable y condición;
- además, la fecha de ingreso. Es el dato físico de la incorporación y ya era obligatoria desde la Fase 8.

**Comportamiento:**
- El código no se genera ni se completa. Se valida su formato y su unicidad, incluidos los bienes dados de baja.
- Estado inicial ACTIVO, con movimiento de Alta y auditoría.
- QR local con el código.

**Validaciones de servidor:** referencias existentes y activas, longitudes, condición dentro de la lista (una «Baja» enviada como condición → 422), fecha válida y no futura.

## 6. Edición

- **Se puede cambiar:** nombre, categoría, marca, modelo, serie, características, responsable, oficina, ubicación, condición, fecha de ingreso, observaciones y fotografías.
- **Movimientos:**
  - Cambio Responsable;
  - Cambio Ubicacion: uno solo, aunque cambien oficina y ubicación a la vez.
- **Controles:** auditoría, CSRF, permiso ASSET_EDIT y control de concurrencia (409).
- **Código patrimonial:** no se modifica (422).
- **Bienes dados de baja:** no se editan.

## 7. Inventario

- **Datos actualizables en campo:** categoría, responsable, oficina, ubicación, condición y características. La foto es evidencia (Fase 10).
- **Lo que no se cambia se conserva exactamente.** Comprobado:
  - un «encontrado» sin cambios no altera ningún dato del bien, ni siquiera la condición «Para Baja», ni crea movimientos;
  - los selectores vacíos y la condición vacía no escriben NULL ni valores por defecto;
  - al cambiar sólo el responsable y la condición, el resto sigue igual.
- **Bien no encontrado:** no modifica el bien.
- **Único dato que puede aparecer:** el QR, si el bien aún no lo tenía. Se genera con el código la primera vez que se consulta el bien (comportamiento de la Fase 8); no se sobrescribe ningún dato.

## 8. Archivamiento

- Usa los **Motivos de Baja** (`discharge_reasons`, migración 009).
- **Registra:** motivo, fecha, usuario, observación, movimiento «Archivamiento» y auditoría ARCHIVAR.
- **Reactivación:** el bien vuelve a ACTIVO con movimiento «Reactivacion» y auditoría REACTIVAR, y conserva los datos del último archivamiento.
- **`archive_reasons`:** se conserva vacía y sin uso.

## 9. Baja

- **Sin cambios.** Registra fecha, motivo, documento, observación y usuario, con movimiento «Baja» y auditoría.
- **Después de la baja:** el bien no se edita, no se reactiva y no se inventaría. Sigue consultable.
- **Bienes `030010114` y `060050079`:** no se tocaron. Siguen ACTIVOS como en la Fase 9.
- **`EDO_ACT`:** no se interpreta.

## 10. Fotografías

| Tipo | Cómo se cambia |
|---|---|
| Fotografía principal | Sólo por edición explícita del bien (probado) |
| Evidencia del inventario | Fotografía adicional del bien y referencia en la auditoría de la verificación. No reemplaza la principal (probado) |

No hay mecanismos duplicados.

## 11. QR

- Contiene el **código patrimonial**: no usa el id ni una URL fija.
- Las etiquetas antiguas con URL se siguen leyendo.
- No se regeneró ningún QR de forma masiva. Se genera o actualiza individualmente cuando se consulta un bien que no lo tiene o tiene el formato antiguo (Fase 8).

## 12. Reportes

- **Reporte de bienes:**
  - filtros por oficina, ubicación, responsable, categoría, condición, estado operativo, fechas, foto y QR;
  - columnas físicas: código, nombre, categoría, oficina, ubicación, responsable, condición, fechas de ingreso y baja, y motivo.
- **Reporte de bajas** con fecha y motivo.
- **CSV:** encabezado operativo, sin costos, depreciación, cuentas ni SUNASS (probado).
- **Datos administrativos:** siguen consultables en la base y en la API de detalle (§4).

## 13. Dashboard

- **Indicadores:**
  - total, activos, archivados y dados de baja;
  - con y sin foto, con y sin QR;
  - distribución por condición, oficina, ubicación, responsable y categoría.
- **Bloques:** avance del inventario por campaña y movimientos.
- **Sin indicadores contables** (probado).

## 14. Historial AVALON

**Situación actual:**
- **No está almacenado en INVENT**: no existe ninguna columna que lo guarde.
- Se conserva **intacto** en el Excel original (`PATRIMONIO-INVENTARIO-ACTIVOS-2026.xlsx`, SHA-256 `e30cc9c7…`), en 422 bienes.
- No se mezcló con las observaciones de INVENT.

**Problema (documentado, no resuelto):**
- Para verlo en INVENT como «Antecedente de AVALON» hace falta una columna propia y escribir datos en 422 bienes.
- Las observaciones no sirven, porque se mezclaría con ellas.
- Las reglas 24 y 25 de esta fase prohíben ambas cosas sin aprobación, así que **no se hizo**. Ver Pendientes.

## 15. Dimensiones

**Situación actual:**
- **Tampoco están almacenadas en INVENT.** Están en el Excel, en 54 bienes.
- Hoy ningún bien las tiene integradas en características.

**Cómo quedan:**
- El formulario, la edición y el inventario ya permiten anotarlas en **Características**. La prueba lo hace con «Dimensiones: 1 x 2».
- Cargarlas desde el Excel sería una escritura masiva sobre 54 bienes (regla 25). **No se hizo**; queda pendiente de autorización.
- No se pierde información: el Excel original se conserva.

## 16. Seguridad

Sin cambios. Se conservan:
- CSRF, sesiones y permisos (ASSET_CREATE, ASSET_EDIT, ASSET_ARCHIVE, ASSET_DELETE, INVENTORY_EDIT y los demás);
- validación de servidor, sentencias preparadas y escape de salida;
- auditoría, validación de imágenes y protección de archivos.

**Comprobado:**
- la edición sin token devuelve 403;
- los campos administrativos enviados a mano se ignoran, así que el formulario simplificado no abre una vía de escritura;
- el usuario 2 consulta el padrón institucional completo.

## 17. Pruebas

**Nueva:** `tests/fase11_modelo_fisico_test.php`, **38 OK y 0 fallas**. Se ejecuta sobre `db_patrimonio_test` y la deja como estaba.

| # | Requisito | Resultado |
|---|---|---|
| 1 | Alta sin datos de AVALON | OK: mínimo físico obligatorio (6 casos → 422); «Baja» como condición → 422; los 37 campos administrativos quedan con su valor por defecto aunque se envíen |
| 2–7 | Edición de categoría, responsable, oficina, ubicación, características y condición | OK, con movimientos y auditoría; los datos administrativos se conservan idénticos |
| 8 | Código inmutable | OK (422) |
| 9–10 | Archivamiento con Motivos de Baja y reactivación | OK |
| 11 | Baja | OK; después no se edita ni se reactiva |
| 12 | Fotografía principal | OK, por edición |
| 13 | Evidencia de inventario | OK, no reemplaza la principal |
| 14 | QR por código | OK |
| 15 | Visibilidad institucional | OK |
| 16 | Reportes | OK: bienes con columnas físicas y sin contables, CSV operativo, bajas |
| 17 | Dashboard | OK: indicadores físicos, inventario y movimientos; sin contables |
| 18 | Inventario | OK: lo no modificado se conserva exactamente (3 casos) |
| — | Formulario | OK: secciones en orden y sin campos administrativos |
| — | Seguridad | OK: CSRF |

**Suite completa: 878 OK.**

| Prueba | OK | Falla |
|---|---|---|
| asset_module | 86 | 0 |
| asset_save | 38 | 0 |
| auth | 24 | 0 |
| authz | 19 | 0 |
| catalog_validation | 25 | 0 |
| dashboard | 62 | 1\*\* |
| db_integrity | 33 | 0 |
| errors | 8 | 6\* |
| fase10_ajuste | 35 | 0 |
| **fase11_modelo_fisico** | **38** | **0** |
| fase8_model | 88 | 0 |
| fase9_conciliacion | 50 | 0 |
| inventory_campaign | 76 | 0 |
| inventory | 32 | 0 |
| movement_history | 54 | 0 |
| report | 85 | 0 |
| unique_edit | 37 | 0 |
| upload | 20 | 0 |
| users | 22 | 0 |
| smoke | 46 | 0 |

\* Las cabeceras de seguridad, conocidas: dependen del entorno de la prueba y están verificadas en Apache.

\*\* «Período por defecto = 1 de enero → hoy». Es un **falso negativo de zona horaria de la prueba**:
- se ejecutó a las 17:23 de Lima;
- la CLI de PHP usa Europe/Berlin, donde ya era 2026-10-08;
- la aplicación usa America/Lima y devolvió 2026-10-07, que es correcto.

No tiene relación con esta fase (no se tocó el dashboard). La prueba pasaba a las 16:50.

**Base real:** instantánea antes y después de la fase **idéntica**. Bienes, hashes, `CHECKSUM TABLE`, movimientos, auditoría, catálogos, condiciones y estados no cambiaron.

## 18. Pendientes

1. **Historial AVALON** (§14). Decidir:
   - una columna «Antecedente AVALON» (migración aditiva);
   - su carga desde el Excel en 422 bienes, con respaldo.
2. **Dimensiones** (§15): autorizar su incorporación a Características en 54 bienes, con el formato «Dimensiones: …» y sin interpretar.
3. **Consulta de datos administrativos en la interfaz:** si se quiere, un panel de sólo lectura «Referencia AVALON» en el detalle. Hoy sólo se ven en la base y en la API de detalle.
4. **Vista sin uso `app/Views/assets/print.php`:**
   - antigua ficha HTML con grupo, subgrupo, vida útil y fuente;
   - ninguna ruta la usa (la ficha es el PDF de `AssetPdfService`);
   - se retira en la fase de limpieza.
5. **Fase de limpieza (posterior):** retirar columnas y catálogos administrativos, `archive_reasons` y `ArchiveReasonController`, una vez aprobada.
6. **Prueba `dashboard_test`:** comparar las fechas con la de la base o la de la aplicación, no con la zona horaria de la CLI (ajuste sólo de la prueba).
7. **Bienes `030010114` y `060050079`:** decisión administrativa pendiente.
