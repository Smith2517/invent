# REESTRUCTURACIÓN FUNCIONAL DEL MODELO DE BIENES

> **Etapa de análisis.** No se modificó código, base de datos, datos, permisos, rutas ni vistas.
>
> Las cifras salen de consultas de **sólo lectura** sobre `db_patrimonio` y de una búsqueda en el código de `C:\xampp\htdocs\invent`, realizadas el 2026-10-07 (estado posterior a la Fase 7, commit `b31c5c1`).
>
> Del Excel de origen se leyeron sólo los nombres de las hojas y la fila de encabezados.

## 1. Objetivo

Determinar, con evidencia del código y de la BD reales, qué parte del modelo actual de bienes debe **mantenerse**, **retirarse** o **revisarse** para que INVENT se concentre en el **control físico y operativo** y deje en AVALON la información administrativa y contable.

Además, se evalúa el impacto sobre lo construido en las Fases 1 a 7, y se proponen un modelo simplificado y un plan de migración futura. **Nada se implementa en esta etapa.**

## 2. Nuevo propósito de INVENT

INVENT **no reemplaza a AVALON.** Su objetivo es responder, para cada bien:

1. **Cuál es:** código patrimonial y nombre.
2. **Dónde está:** ubicación física y área.
3. **Quién responde por él:** custodio.
4. **En qué estado está:** operativo (activo, archivado o dado de baja) y condición física.
5. **Desde cuándo y hasta cuándo:** ingreso, baja y archivamiento con su motivo.
6. **Qué evidencia hay:** fotos y QR.
7. **Qué le pasó:** movimientos, inventarios y auditoría.

Además debe permitir campañas de inventario físico, reportes y búsqueda rápida por código patrimonial.

**Hallazgo que respalda la redefinición.** El padrón actual ya proviene de AVALON. El Excel `PATRIMONIO-INVENTARIO-ACTIVOS-2026.xlsx` declara en su encabezado:

> «Fuente: AVALON Patrimonio (cpaf0050 maestro, cpaf0080 depreciación 2026) … 713 activos vigentes · Extracción de solo lectura».

**Los 31 campos administrativos de `assets` son, por lo tanto, una copia estática de AVALON a una fecha.** INVENT no los actualiza: la depreciación quedó congelada al 31/12/2025.

## 3. Frontera AVALON / INVENT

### AVALON (sistema administrativo oficial)

**Se quedan en AVALON:**
- clasificación administrativa (grupo, subgrupo, correlativo);
- contabilidad: cuenta del activo, clase contable, cuentas 39 y 68;
- valores: costo histórico, mejoras, valor en libros, residual y neto;
- depreciación: porcentaje, vida útil, acumulada, del ejercicio, fecha de último cálculo;
- centro de costo y centro de imputación de la depreciación;
- clase SUNASS, tipo de servicio, modalidad de origen, tipo regulatorio, código SNT;
- fuente de financiamiento;
- documentos administrativos de ingreso;
- indicadores: asegurado, revaluado, activo en curso, excluido ABC;
- y el **origen del código patrimonial**: el «ID activo» de AVALON.

### INVENT (control físico y operativo)

**Se quedan en INVENT:**
- identificación física: código patrimonial (copiado de AVALON y único), nombre, marca, modelo, serie y características;
- dónde está: ubicación física y unidad orgánica u oficina;
- custodio;
- estado operativo y condición física;
- fechas: ingreso, baja y archivamiento con sus motivos;
- evidencia: fotos y QR;
- inventario físico: campañas, verificaciones e historial;
- movimientos, auditoría, reportes y dashboard;
- usuarios, roles y permisos.

### Información compartida (llega inicialmente desde el Excel / AVALON)

- **Datos del bien:** código patrimonial, nombre/descripción, marca, modelo, serie, dimensiones y características.
- **Ubicación y asignación:** local, código y nombre de la unidad orgánica, código y nombre del responsable.
- **Fechas y estado:** fecha de ingreso, fecha de baja con su motivo, estado de conservación y estado del registro (EDO_ACT).

### Futuro (no implementar ahora)

- Sincronización periódica desde AVALON: altas, bajas y cambios de responsable.
- Consulta en línea de los datos contables de un bien desde INVENT, sólo lectura y bajo demanda.
- Conciliación de INVENT con AVALON: faltantes, sobrantes y diferencias de custodio o ubicación.

## 4. Estructura actual de assets

- **Tamaño:** 61 columnas, 720 filas (713 vigentes y 7 dados de baja).
- **Bienes reales:** los 713 vigentes tienen un código de 9 dígitos igual a grupo (2) + subgrupo (3) + correlativo (4) de AVALON.
- **Bienes de demostración o de pruebas** (todos dados de baja): `PAT-0001` a `PAT-0004`, `ejemplo`, `423423` y `740899500023`.

**FKs de `assets`**
- `subgroup_id → subgroups`
- `responsible_id → responsibles`
- `office_id → offices`
- `location_id → locations`
- `funding_source_id → funding_sources`
- `created_by → users`

Todas son RESTRICT (Fases 2 y 5).

**Índices:** PK `id`, UNIQUE `custom_code`, un `idx_asset_custom_code` redundante, uno por cada FK, `status` y `deleted_at`.

**Tablas que referencian a `assets`:** `asset_photos` (CASCADE), `movements`, `inventory_verifications` e `inventory_verification_history` (estas tres RESTRICT).

## 5. Clasificación completa de campos

Columnas de la tabla:

| Columna | Significado |
|---|---|
| **Val.** | Registros con un valor no vacío |
| **Null** | Registros con NULL |
| **Uso** | Archivos que lo usan: B = `AssetController` y vista de Bienes, P = ficha PDF, C = CSV, R = Reportes, D = Dashboard, I = Inventario, M = Movimientos, T = tests |
| **Prop.** | Propuesta: MANTENER, ELIMINAR o REVISAR |

En los importes, entre paréntesis, la cantidad de registros distintos de 0.

| Campo | Tipo | Null/Default | Índ./FK | Val. | Null | Uso | Prop. | Justificación |
|---|---|---|---|---|---|---|---|---|
| `id` | int unsigned | NO | PK | 720 | 0 | todos | **MANTENER** | Clave interna. La usan FKs, rutas y el QR actual |
| `custom_code` | varchar(50) | NO | UNIQUE (+ índice redundante) | 720 | 0 | B P C R I M (búsqueda), etiqueta, T | **MANTENER** | Identificador patrimonial principal (§13) |
| `previous_code` | varchar(100) | sí | — | 0 | 720 | B P C | REVISAR | Vacío en todos. Sólo sirve si AVALON entrega el código anterior y se usa para buscar etiquetas antiguas |
| `correlative` | varchar(20) | sí | — | 713 | 7 | B P C | ELIMINAR | Parte del código de AVALON (sus 4 últimos dígitos). Redundante con `custom_code` |
| `subgroup_id` | int unsigned | NO | FK subgroups | 720 | 0 | B R D T (obligatorio en el formulario) | ELIMINAR (ver §22) | Clasificación administrativa de AVALON. Hoy es obligatoria y alimenta reportes y dashboard |
| `type` | varchar(255) | NO | — | 720 | 0 | todos | **MANTENER** | Nombre o descripción del bien (renombrar conceptualmente a «nombre») |
| `entry_date` | date | NO | — | 720 | 0 | B P C R D | **MANTENER** | Fecha de ingreso |
| `acquisition_date` | date | sí | — | 717 | 3 | B P C R | REVISAR | Sólo difiere de `entry_date` en 2 bienes. Es administrativa (fecha de alta en AVALON) |
| `delivery_date` | date | sí | — | 4 | 716 | B P C | REVISAR | Fecha de entrega al custodio: puede ser útil para control, pero casi no se usa |
| `useful_life` | int | sí, 0 | — | 720 (606) | 0 | B P C | ELIMINAR | Parámetro de depreciación |
| `asset_status` | enum Bueno/Regular/Malo/Chatarra | NO, 'Bueno' | — | 720 | 0 | B P C R D I M | **MANTENER** | Condición física (§10). En los datos reales no hay «Chatarra» |
| `serial_number` | varchar(100) | sí | — | 196 | 524 | B P C R I | **MANTENER** | Identificación física |
| `brand` | varchar(100) | sí | — | 129 | 591 | B P C R I | **MANTENER** | Identificación física |
| `model` | varchar(100) | sí | — | 103 | 617 | B P C R I | **MANTENER** | Identificación física |
| `characteristics` | text | sí | — | 718 | 2 | B P R I | **MANTENER** | «Detalles». En el Excel: Característica 1, Característica 2 y Dimensiones |
| `responsible_id` | int unsigned | NO | FK responsibles | 720 | 0 | B R D I M T | **MANTENER** | Custodio (§9) |
| `office_id` | int unsigned | NO | FK offices | 720 | 0 | B R D I M T | **MANTENER** | Unidad orgánica (§8). Hoy es la mejor aproximación a «dónde está» |
| `location_id` | int unsigned | NO | FK locations | 720 | 0 | B R I M T | REVISAR | Catálogo de 3 registros, 2 de demostración (§8) |
| `cost_center_code` | varchar(50) | sí | — | 714 | 6 | B P C, CostCenter | ELIMINAR | Centro de costo (AVALON) |
| `cost_center_desc` | varchar(255) | sí | — | 714 | 6 | B P C | ELIMINAR | Ídem |
| `asset_account` | varchar(50) | sí | — | 714 | 6 | B P C R | ELIMINAR | Cuenta contable (AVALON) |
| `asset_account_desc` | varchar(255) | sí | — | 714 | 6 | B P C R | ELIMINAR | Ídem |
| `accounting_class` | varchar(255) | sí | — | 265 | 455 | B P C | ELIMINAR | Clase contable |
| `historical_cost` | decimal(15,2) | sí, 0.00 | — | 720 (697) | 0 | B P C R D | ELIMINAR (ver §22) | Valor administrativo. Hoy alimenta el filtro de valor de los reportes y la tarjeta «Valor de adquisición» del Dashboard |
| `improvements` | decimal(15,2) | sí, 0.00 | — | 720 (3) | 0 | B P C | ELIMINAR | Contable |
| `book_value` | decimal(15,2) | sí, 0.00 | — | 720 (571) | 0 | B P C | ELIMINAR | Contable |
| `residual_value` | decimal(15,2) | sí, 0.00 | — | 720 (539) | 0 | B P C | ELIMINAR | Contable |
| `depreciation_account_39` | varchar(50) | sí | — | 708 | 12 | B P C | ELIMINAR | Contable |
| `depreciation_account_68` | varchar(50) | sí | — | 708 | 12 | B P C | ELIMINAR | Contable |
| `depreciation_percentage` | decimal(5,2) | sí, 0.00 | — | 720 (601) | 0 | B P C | ELIMINAR | Depreciación |
| `accumulated_depreciation_prior` | decimal(15,2) | sí, 0.00 | — | 720 (535) | 0 | B P C R D | ELIMINAR | Depreciación. Valor congelado al 31/12/2025 |
| `last_depreciation_date` | date | sí | — | 675 | 45 | B P C | ELIMINAR | Siempre 31/12/2025: confirma que es una copia estática |
| `current_depreciation` | decimal(15,2) | sí, 0.00 | — | 720 (279) | 0 | B P C R D | ELIMINAR | Depreciación |
| `net_value` | decimal(15,2) | sí, 0.00 | — | 720 (509) | 0 | B P C R D | ELIMINAR | Valor contable (también alimenta el Dashboard) |
| `depreciation_cost_center` | varchar(100) | sí | — | 545 | 175 | B P C | ELIMINAR | Centro de imputación de la depreciación |
| `sunass_class` | varchar(50) | sí | — | 714 | 6 | B P C, SunassClass, CostCenter | ELIMINAR | Clase SUNASS |
| `sunass_class_desc` | varchar(255) | sí | — | 708 | 12 | B P C | ELIMINAR | Ídem |
| `service_type` | varchar(100) | sí | — | 711 | 9 | B P C | ELIMINAR | Regulatorio (AGUA, ALCANTARILLADO, COMUN) |
| `origin_modality` | varchar(100) | sí | — | 704 | 16 | B P C | ELIMINAR | Regulatorio |
| `regulatory_type` | varchar(100) | sí | — | 572 | 148 | B P C | ELIMINAR | Regulatorio |
| `snt_type_code` | varchar(50) | sí | — | 433 | 287 | B P C | ELIMINAR | Regulatorio (un único valor: «1») |
| `entry_type` | varchar(100) | sí | — | 595 | 125 | B P C | REVISAR | Compra, adquisición o donación: administrativo, pero describe el origen del bien |
| `entry_document` | varchar(100) | sí | — | 713 | 7 | B P C R | REVISAR | Tipo de documento de ingreso (factura, boleta…): ¿evidencia o dato administrativo? |
| `entry_document_number` | varchar(100) | sí | — | 364 | 356 | B P C R | REVISAR | Ídem |
| `discharge_date` | date | sí | — | 0 (2 en `0000-00-00`) | 718 | B P C R | **MANTENER** | Fecha de baja (documento). Hoy la baja real del sistema es `deleted_at` |
| `discharge_reason` | varchar(255) | sí | — | 2 | 718 | B P C R, DischargeReason | **MANTENER** | Motivo de baja (catálogo `discharge_reasons`) |
| `discharge_document` | varchar(100) | sí | — | 2 | 718 | B P C R | **MANTENER** | Sustento de la baja (evidencia) |
| `discharge_observations` | text | sí | — | 2 | 718 | B P C | **MANTENER** | Detalle de la baja |
| `is_insured` | tinyint(1) | sí, 0 | — | 720 (24) | 0 | B P C | ELIMINAR | Indicador administrativo (SGR_ACT) |
| `is_revalued` | tinyint(1) | sí, 0 | — | 720 (0) | 0 | B P C | ELIMINAR | Contable; nunca vale 1 |
| `is_in_progress` | tinyint(1) | sí, 0 | — | 720 (713) | 0 | B P C | ELIMINAR | Indicador de AVALON; vale 1 en todos los vigentes, así que no discrimina |
| `is_excluded_abc` | tinyint(1) | sí, 0 | — | 720 (0) | 0 | B P C | ELIMINAR | Contable; nunca vale 1 |
| `funding_source_id` | int unsigned | NO | FK funding_sources | 720 | 0 | B R T (obligatorio en el formulario) | ELIMINAR | Fuente de financiamiento (AVALON). Hoy es obligatoria |
| `observations` | text | sí | — | 5 | 715 | B P R I M | **MANTENER** | Observaciones de control |
| `qr_code` | varchar(255) | sí | — | 23 | 697 | B P, QrService, I | **MANTENER** (contenido a revisar, §13) | Ruta del PNG del QR; se regenera bajo demanda |
| `main_photo` | varchar(255) | sí | — | 1 | 719 | B P I | **MANTENER** | Foto principal. Hoy la reemplaza la foto de campo del inventario (§12) |
| `created_by` | int unsigned | sí | FK users | 7 | 713 | B D R I M | **MANTENER** (regla a revisar) | Registrador. Los 713 importados tienen NULL, y la regla de visibilidad por registrador los oculta a los roles 2 y 3 (§28) |
| `status` | tinyint(1) | sí, 1 | índice | 720 (siempre 1) | 0 | sin uso funcional | REVISAR | Candidato a reutilizarse o reemplazarse por el **estado operativo** (§10) |
| `created_at` | timestamp | NO | — | 720 | 0 | B R M | **MANTENER** | Auditoría |
| `updated_at` | timestamp | NO | — | 720 | 0 | B (concurrencia, Fase 5) | **MANTENER** | Control de concurrencia |
| `deleted_at` | timestamp | sí | índice | 7 | 713 | todos | **MANTENER** (redefinir) | Hoy es la **baja**. En el nuevo modelo, la baja debería ser un estado explícito (§10) |

**Totales:** 22 MANTENER, 31 ELIMINAR y 8 REVISAR, sobre 61 columnas. `subgroup_id` y `historical_cost` figuran como ELIMINAR, pero su retiro tiene preguntas abiertas (§22).

## 6. Tablas relacionadas

| Tabla | Filas | Relación | Clasificación |
|---|---|---|---|
| `responsibles` | 33 | FK desde `assets`, `movements` e `inventory_verifications` | **Necesaria, con simplificación** (§9) |
| `offices` | 28 | FK desde `assets`, `responsibles`, `movements` e `inventory_verifications` | **Necesaria.** 24 son unidades orgánicas de AVALON y 4 son de demostración |
| `locations` | 3 | FK desde `assets` y `movements` | **Necesaria, con rediseño** (§8) |
| `asset_photos` | 0 | FK CASCADE desde `assets` | **Necesaria, con simplificación.** Hoy no tiene datos (§12) |
| `movements` | 10 | FK RESTRICT | **Necesaria; permanece por historial** (Fase 5) |
| `inventory_campaigns` | 1 | — | **Necesaria** |
| `inventory_verifications` | 0 | FK RESTRICT | **Necesaria**; le faltan datos (§14) |
| `inventory_verification_history` | 0 | FK RESTRICT | **Necesaria; permanece por historial** |
| `audit_logs` | 89 | — | **Necesaria; permanece por historial.** Sus JSON guardan filas completas, también con los campos administrativos: no se modifican |
| `discharge_reasons` | 6 | Por código (`assets.discharge_reason`) | **Necesaria** (motivos de baja). Modelo para los motivos de archivamiento |
| `users`, `roles`, `permissions`, `role_permissions` | 2 / 3 / 28 / ~47 | `assets.created_by` y movimientos | **Necesarias** (seguridad) |
| `groups`, `subgroups` | 14 / 49 | FK `assets.subgroup_id` → subgroups → groups (CASCADE) | **Potencialmente obsoletas** |
| `funding_sources` | 9 | FK `assets.funding_source_id` | **Potencialmente obsoleta** |
| `cost_centers` | 57 | Por código (`cost_center_code`) | **Potencialmente obsoleta** |
| `accounting_accounts` | 13 991 | Por código (`asset_account`, cuentas 39 y 68); es la tabla del modelo `AssetAccount` | **Potencialmente obsoleta** |
| `asset_accounts` | 703 | Ningún código la usa (Fase 2) | **Potencialmente obsoleta** (ya sin uso) |
| `sunass_classes` | 15 | Por código (`sunass_class`), también desde `cost_centers` | **Potencialmente obsoleta** |

## 7. Catálogos

| Grupo | Catálogos | Comentario |
|---|---|---|
| **A. Control físico** | `offices` (unidad orgánica), `locations` (ubicación), `responsibles` (custodio), `discharge_reasons` (motivos de baja), condición física (ENUM `asset_status`) | Se mantienen. Falta un catálogo de **motivos de archivamiento** |
| **B. Inventario** | `inventory_campaigns`; la condición física y el resultado encontrado/no encontrado son listas fijas en el código | Se mantienen |
| **C. Seguridad y usuarios** | `users`, `roles`, `permissions`, `role_permissions` | Se mantienen. Habría que retirar los permisos de los catálogos que se den de baja: hoy todos usan los genéricos `CATALOG_VIEW`/`CATALOG_EDIT`, así que no se pierde ninguno |
| **D. Administrativos (AVALON)** | `groups`, `subgroups`, `funding_sources`, `cost_centers`, `accounting_accounts`, `asset_accounts`, `sunass_classes` | Candidatos a retirar del modelo de INVENT (§24) |

- **«Estados»:** no existe un catálogo. El «estado» actual se deduce de `deleted_at` (baja) y `assets.status` (sin uso).
- **«Condiciones físicas»:** son el ENUM `asset_status` más la constante `Asset::CONDITIONS`.

## 8. Ubicación

**Modelo actual**
- `offices`: código, nombre y estado. Es el **área organizacional**; se corresponde con la «Unidad orgánica» de AVALON.
- `locations`: código, nombre, dirección y estado. Es el **local o sede**; se corresponde con el «Local» de AVALON.
- `responsibles.office_id`: relación opcional, presente sólo en 3 de 33 responsables.
- **No existe ninguna relación entre oficina y ubicación.**

**Datos reales**
- `locations` tiene 3 filas: **«RIOJA»** (615 bienes vigentes) y dos de demostración con dirección en Miraflores, Lima: «Sede Central - Av. Larco 123» (98 bienes) y «Sede Anexo - Calle Lima 456» (0).
- Hoy «ubicación» **no describe el lugar físico** del bien, sólo la ciudad o local. El dato más cercano a «dónde está» es la **oficina** (25 en uso).

**Conclusión**
- Los dos conceptos **son distintos y ambos son necesarios**:
  - **Unidad orgánica:** a qué área pertenece el bien.
  - **Ubicación física:** dónde está (sede, edificio, piso, ambiente).
- La ubicación necesita un **rediseño del catálogo**, por ejemplo jerárquico: local → ambiente. Esa jerarquía es una **decisión funcional**.
- No se debe asumir que la oficina es la ubicación.

## 9. Responsable

**Modelo actual**
- Tabla independiente `responsibles`: código (`dni`), nombres, apellidos, cargo, `office_id`, correo, teléfono y estado.
- **No tiene relación con `users`:** un custodio no necesita usuario del sistema. **Está bien separado.**
- `users` son las cuentas que inician sesión. `assets.created_by` es el **registrador**, no el custodio.

**Hallazgo**
- La columna `dni` guarda, en 29 de 33 casos, el **código de responsable de AVALON** (letra + 3 dígitos, p. ej. `C036`); sólo 3 son DNI de 8 dígitos (de demostración).
- El nombre de la columna induce a error. La Fase 2 ya lo detectó como «formato inválido».
- 30 de 33 no tienen oficina.

**Uso actual**
- En el inventario, el custodio constatado (`inventory_verifications.responsible_id`) puede cambiar el custodio del bien.
- En los movimientos genera el movimiento «Cambio Responsable», con origen y destino.
- Los reportes filtran y agrupan por custodio.

**Propuesta**
- Mantener la tabla.
- Distinguir `codigo_avalon` (clave de importación) de `dni` (opcional).
- La oficina del custodio queda opcional e informativa.
- **No mezclar con `users`.**

## 10. Estado y condición

**Implementación actual**

| Concepto | Cómo está | Observaciones |
|---|---|---|
| Condición física | `asset_status` ∈ {Bueno, Regular, Malo, Chatarra} | Hay datos reales de Bueno, Regular y Malo; ninguno de Chatarra |
| Baja | `deleted_at` (borrado lógico) más un movimiento «Baja» | Los campos `discharge_*` se llenan aparte, desde la edición. Hay 2 bienes vigentes con datos de baja, que son un hallazgo de la Fase 2 |
| Estado del registro | No existe una columna. `assets.status` vale 1 en todos los bienes y ningún proceso lo usa | El Excel trae «Estado registro (EDO_ACT)» de AVALON |
| Chatarra | Es sólo una condición física; **no** implica baja (decisión de las Fases 2 a 7) | — |
| Archivamiento | **No existe** | — |

**Separación conceptual propuesta**

- **Estado operativo** (nuevo, explícito y con historial):
  - `ACTIVO`: en uso o disponible;
  - `ARCHIVADO`: retirado del uso operativo, sigue en el padrón, con motivo;
  - `DADO_DE_BAJA`: salió del patrimonio, con motivo y documento.
  - **Los valores son tentativos y deben validarse funcionalmente** (por ejemplo, ¿hace falta «En reparación» o «Prestado»?).
- **Condición física:** Bueno, Regular, Malo y Chatarra, como hoy.
- **Borrado lógico (`deleted_at`):** reservado para corregir errores de registro. **Dejaría de usarse como baja patrimonial.**

**Transiciones a decidir**
- Activo → Archivado → Activo (reactivación).
- Activo o Archivado → Dado de baja, que es final.
- Cada transición debe quedar registrada como movimiento y en la auditoría.

## 11. Archivamiento

**Situación actual:** no existe ningún estado, tabla, motivo ni historial de archivamiento. La palabra sólo aparece en el historial de verificaciones del inventario, con otro significado.

**Modelo propuesto** (a implementar en una fase futura)
- Un **catálogo de motivos de archivamiento** con el mismo diseño que `discharge_reasons`: código, nombre y estado.
- En el bien: estado operativo `ARCHIVADO`.
- Registro de la operación como **movimiento** de tipo nuevo, por ejemplo «Archivamiento» y «Reactivación». Implica ampliar el ENUM `movement_type`, que es una decisión que la Fase 5 dejó pendiente.
- Datos del movimiento:
  - **fecha** y **usuario** (`movement_date`, `created_at`, `created_by`, ya existentes);
  - **motivo** (`reason` o código de motivo);
  - **observación** (`observations`);
  - **estado anterior** y **estado nuevo** (`snapshot_before` / `snapshot_after`, ya existentes desde la Fase 5; habría que agregarles el estado operativo).
- **Auditoría:** automática (UPDATE en `audit_logs`).

**Preguntas funcionales**
- ¿Un bien archivado se inventaría?
- ¿Aparece en el padrón de la campaña?
- ¿Su QR sigue resolviendo?

## 12. Fotografías

**Implementación actual**
- **Foto principal:** `assets.main_photo` guarda la ruta pública; sólo 1 bien tiene foto.
- **Fotos adicionales:** `asset_photos` (`asset_id`, `photo_path`, `created_at`), con 0 filas. **No guarda usuario, tipo, tamaño ni descripción.** FK CASCADE.
- **Almacenamiento:** `public/assets/uploads/`, re-codificadas con GD y nombre aleatorio (Fase 1). Se aceptan JPG, PNG y WebP de hasta 5 MB.
- **Foto de inventario:** la foto tomada en campo (archivo o cámara) **reemplaza `assets.main_photo`** si el bien se encontró. **No queda asociada a la verificación**, y la foto anterior queda huérfana en el disco (Fase 3).

**Propuesta: separar los dos conceptos**
- **Foto del bien:** galería del bien con una marcada como principal. Registraría usuario, fecha, tipo MIME, tamaño y descripción.
- **Evidencia de inventario:** fotos asociadas a la **verificación** (campaña + bien), con usuario y fecha, sin reemplazar automáticamente la foto principal. Que la evidencia pase a ser foto principal sería una acción explícita.

Así el inventario conserva la evidencia de cada campaña sin alterar la ficha del bien.

## 13. QR

**Implementación actual (`QrService`)**
- **Contenido:** `BASE_URL/bienes/ficha/{id}`, es decir, el **id interno**, no el código patrimonial.
- **Generación:** API externa `api.qrserver.com` sobre HTTPS, pero con **la verificación TLS desactivada**.
- **Almacenamiento:** PNG en `public/assets/uploads/qrs/qr_{id}_{timestamp}.png`, cuya ruta se guarda en `assets.qr_code` (23 bienes). Se genera bajo demanda al abrir el detalle, la ficha o la etiqueta.
- **Dónde se muestra:** en el detalle del bien, en la ficha PDF y en la etiqueta térmica (que además imprime el código patrimonial en texto).
- **Lectura:** el escáner del inventario extrae el id con una expresión regular sobre la URL.

**Hallazgos**
- **El QR depende del host** de `BASE_URL`, hoy `http://localhost:8080/invent`. Si el sistema se publica con otro dominio, **las etiquetas impresas dejan de abrir la ficha**, aunque el escáner interno seguiría extrayendo el id.
- No depende del código patrimonial. Cambiar el código no invalida el QR, pero el QR tampoco «dice» qué bien es sin consultar el sistema.

**Propuesta**
- El QR codifica el **código patrimonial**, que es estable, institucional y legible. Por ejemplo, `INVENT:010010012`, o una URL corta con el código.
- Se genera **localmente** (librería PHP, sin servicio externo ni TLS desactivado).
- El PNG se trata como un artefacto **regenerable**, no como un dato.
- Si el código patrimonial cambiara (algo raro, que exigiría motivo y auditoría), se regenera.

## 14. Inventario

**Lo que el modelo actual ya registra (Fase 4)**
- campaña (ciclo abierta/cerrada, cierre auditado);
- bien;
- resultado (`found` 0/1);
- condición encontrada;
- oficina y custodio constatados;
- observaciones;
- usuario y fecha;
- historial de reemplazos y anulaciones;
- control de concurrencia.

**Lo que falta para un inventario físico**

| Dato | Situación actual |
|---|---|
| Ubicación **encontrada** | No existe `location_id` en la verificación, y desde campo no se puede cambiar la ubicación |
| **Datos registrados al momento de verificar** | No se guardan: ubicación, oficina y custodio registrados se deducen del bien actual, que cambia después. Haría falta un snapshot como el de los movimientos (Fase 5) |
| **Evidencia** | La foto no se asocia a la verificación (§12) |
| **Estado operativo** del bien al inventariar | Debe definirse qué pasa con los archivados y los dados de baja |
| **Resultado más rico** | Sólo «encontrado / no encontrado». Falta decidir si se agregan «sobrante» (bien no registrado) o «encontrado en otra ubicación» |

**Lo que sobra:** nada del modelo de la Fase 4 es administrativo.

**Decisión pendiente** (de la Fase 4): si la verificación debe seguir **modificando automáticamente** el bien (custodio, oficina, condición y foto) o sólo registrar el resultado para conciliarlo después.

## 15. Movimientos

| Tipo | Uso real | Propuesta |
|---|---|---|
| Alta | Registro manual: 3 en la real. Los 713 importados no tienen Alta | **Mantener.** Definir el Alta de los bienes importados (por ejemplo, un Alta de «importación» en la carga inicial) |
| Baja | 7 en la real | **Mantener**, con motivo y documento |
| Cambio Responsable | Lo genera la edición y el inventario | **Mantener** |
| Cambio Ubicacion | Cambio de oficina y/o local | **Mantener.** Conviene separar «Cambio de unidad orgánica» de «Cambio de ubicación física» si ambos conceptos quedan (§8); es una decisión funcional |
| Transferencia | Sin uso | **Requiere definición** (¿a otra entidad o sede?) o retiro |
| Reasignacion | Sin uso | **Requiere definición.** Parece redundante con «Cambio Responsable» |
| *Nuevos* | — | «Archivamiento» y «Reactivación» (§11); posible «Cambio de estado operativo» |

**Información que conviene registrar:** la que ya tienen desde la Fase 5 (tipo, origen, campaña, motivo, documento, usuario, fecha, origen/destino y snapshots antes/después). Habría que agregar al snapshot el **estado operativo** y la **ubicación física**.

## 16. Reportes

| Reporte (Fase 6) | ¿Sigue siendo útil? | Contenido administrativo a retirar |
|---|---|---|
| Bienes | **Sí** (consulta principal) | Filtros grupo, subgrupo, cuenta contable, fuente y rango de costo; columnas grupo/subgrupo, cuenta, costo histórico y valor neto; «totales por» grupo y cuenta; costo y valor en los totales. **El CSV de 52 columnas es en su mayoría administrativo** |
| Inventario por campaña | **Sí** | Ninguno |
| Movimientos | **Sí** | Ninguno |
| Bajas | **Sí** | Columnas costo histórico y valor neto |
| Nuevos necesarios | — | **Archivados** (con motivo); **evidencia** (bienes con o sin foto, o sin foto de la última campaña); **sin QR o sin etiqueta**; **por ubicación física** |

## 17. Dashboard

| Indicador (Fase 7) | Relevancia en el nuevo modelo |
|---|---|
| Registrados, vigentes, dados de baja | **Sí**. Agregar **archivados**, por estado operativo |
| Valor de adquisición, depreciación, valor neto | **No** (AVALON): retirar |
| Condición física | **Sí** |
| Distribución por oficina y por responsable | **Sí** |
| Distribución por grupo y subgrupo | **No** (AVALON): reemplazar por **ubicación física** |
| Ingresos por mes | Útil (operativo) |
| Inventario (avance, encontrados, no encontrados, pendientes, anulaciones) | **Sí** |
| Movimientos por tipo y origen | **Sí** |
| **Nuevos** | Bienes **con/sin fotografía**, **con/sin QR o etiqueta**, por **estado operativo**, por **ubicación física** |

## 18. Excel inicial

**El Excel actual (hoja «Activos»)** tiene 65 columnas, con encabezados en la fila 3 y 713 activos. Abarca:

- **Identificación y clasificación:** ID activo, grupo y subgrupo con sus descripciones, correlativo, código anterior, descripción.
- **Datos del bien:** marca, modelo, serie, dimensiones, característica 1 y 2.
- **Estados:** estado de conservación, estado de registro (EDO_ACT).
- **Ingreso:** tipo de ingreso, documento y número, fecha de ingreso, fecha de alta.
- **Baja:** fecha, motivo, número de documento y observaciones.
- **Asignación:** local, código y nombre de la unidad orgánica, código del responsable y responsable.
- **Datos contables:** unas 30 columnas (centros de costo, SUNASS, servicio, cuentas, valores y depreciación, indicadores).
- **Historial.**

**Columnas mínimas propuestas para el Excel de INVENT**

| Columna | Obligatoria | Validación |
|---|---|---|
| Código patrimonial | **Sí** | Texto (no numérico, para conservar los ceros). Formato real de AVALON: 9 dígitos. Único dentro del archivo |
| Nombre / descripción del bien | **Sí** | 1 a 255 caracteres |
| Código de unidad orgánica | **Sí** | Debe existir en `offices.code` (4 dígitos de AVALON) o crearse según la regla que se decida |
| Ubicación física (local / ambiente) | Sí o según la decisión del §8 | Debe existir en el catálogo de ubicaciones |
| Código de responsable (AVALON) | **Sí** | Debe existir en `responsibles`, o crearse con su nombre (columna «Responsable») |
| Fecha de ingreso | **Sí** | Fecha real, no futura |
| Estado (registro / operativo) | **Sí** | Lista cerrada: vigente / baja (más archivado si se adopta) |
| Condición física | Sí (por defecto «Bueno» si viene vacía, a decidir) | Bueno, Regular, Malo o Chatarra; mapear «BUEN ESTADO» → «Bueno» |
| Fecha de baja, motivo y documento | Si el estado es baja | Fecha ≥ ingreso; motivo dentro del catálogo |
| Marca, modelo, serie, características u observaciones | No | Longitudes del esquema |

**Duplicados y bienes existentes**
- Clave = código patrimonial.
- Dentro del archivo: rechazar la fila repetida y reportarla.
- Contra la BD:
  - si el código ya existe (vigente o dado de baja), **no se crea otro bien**;
  - si se actualiza o se omite, depende de la política que se decida;
  - cualquier cambio de custodio o ubicación debe generar su movimiento con origen «IMPORTACIÓN».

**Responsables y ubicaciones**
- Se resuelven **por código**, nunca por nombre.
- Los que no existan se reportan antes de importar (modo de prueba), o se crean con autorización.

**Proceso**
1. Cargar el archivo.
2. **Validar** sin escribir y mostrar un informe de errores, duplicados y altas o cambios propuestos.
3. Confirmar.
4. Importar en una transacción, con auditoría y respaldo previo.

## 19. Registro manual de nuevos bienes

**Formulario actual:** 5 pestañas y unos 50 campos.
- **Obligatorios:** código, subgrupo, nombre, fecha de ingreso, responsable, oficina, local y fuente.
- **Pestañas contable, de depreciación y regulatoria:** 34 campos de AVALON.

**Formulario simplificado propuesto**

| Bloque | Campos |
|---|---|
| Identificación | Código patrimonial*, nombre*, marca, modelo, serie |
| Asignación | Unidad orgánica*, ubicación física*, custodio* |
| Estado | Condición física* (el estado operativo nace como ACTIVO) |
| Fechas | Fecha de ingreso* |
| Detalle | Características, observaciones |
| Evidencia | Foto principal y fotos adicionales; el QR se genera solo |

Los campos de baja y archivamiento salen del formulario de edición y pasan a **acciones** propias, con su motivo.

**Asignación del código patrimonial en un alta manual.** Hoy el código se escribe a mano. Si el código lo asigna AVALON, el alta en INVENT debería usar el código que AVALON dio, o un código provisional con una regla definida. Es una **decisión funcional**.

## 20. Campos a mantener

`id`, `custom_code`, `type` (nombre), `entry_date`, `asset_status` (condición), `serial_number`, `brand`, `model`, `characteristics`, `responsible_id`, `office_id`, `discharge_date`, `discharge_reason`, `discharge_document`, `discharge_observations`, `observations`, `qr_code`, `main_photo`, `created_by`, `created_at`, `updated_at`, `deleted_at` (redefinido).

**Nuevos** (futuro): estado operativo, ubicación física rediseñada, y fecha y motivo de archivamiento (o derivados del movimiento).

## 21. Campos a eliminar

**Ámbito AVALON:**
- `correlative`, `subgroup_id`, `useful_life`;
- `cost_center_code`, `cost_center_desc`;
- `asset_account`, `asset_account_desc`, `accounting_class`;
- `historical_cost`, `improvements`, `book_value`, `residual_value`;
- `depreciation_account_39`, `depreciation_account_68`, `depreciation_percentage`;
- `accumulated_depreciation_prior`, `last_depreciation_date`, `current_depreciation`, `net_value`, `depreciation_cost_center`;
- `sunass_class`, `sunass_class_desc`, `service_type`, `origin_modality`, `regulatory_type`, `snt_type_code`;
- `is_insured`, `is_revalued`, `is_in_progress`, `is_excluded_abc`;
- `funding_source_id`.

**Impacto de retirarlos**

| Grupo de campos | Dependencias |
|---|---|
| `subgroup_id` y `funding_source_id` | Columnas **NOT NULL con FK**: hay que quitar la FK antes. Son obligatorias en el formulario y los reportes las usan como filtro (grupo y subgrupo también como distribución del Dashboard) |
| Cuentas, centros de costo y SUNASS | Validación de códigos de la Fase 3 (`Validator::code`) y catálogos y vistas propios |
| Valores y depreciación | Validación de importes (Fase 2), filtro de valor (Fase 6), tarjetas de valor (Fase 7), ficha PDF y CSV |
| Todos | El CSV de 52 columnas, la ficha PDF (secciones contables, de depreciación y regulatoria) y unos 15 archivos de tests |

## 22. Campos a revisar

| Campo | Decisión a tomar |
|---|---|
| `previous_code` | ¿Se usará el código anterior para buscar etiquetas antiguas? Hoy está vacío |
| `acquisition_date` | ¿Hace falta además de la fecha de ingreso? Sólo difiere en 2 bienes |
| `delivery_date` | ¿Se registrará la entrega al custodio? |
| `entry_type`, `entry_document`, `entry_document_number` | ¿Son evidencia del ingreso (se mantienen) o datos administrativos (AVALON)? |
| `location_id` | Rediseño del catálogo de ubicación física (§8) |
| `status` | ¿Reutilizarlo como estado operativo o reemplazarlo por una columna nueva? |
| Clasificación del bien | **Sin grupo ni subgrupo no habrá forma de filtrar «todas las computadoras».** ¿Hace falta una «categoría» operativa simple, propia de INVENT? |
| `historical_cost` | ¿Algún reporte operativo necesita un valor de referencia? La reunión indica que no; se confirma retirarlo |
| Regla de visibilidad por registrador | Con 713 bienes sin `created_by`, los roles 2 y 3 no ven el padrón. ¿Se mantiene o pasa a visibilidad por unidad orgánica? |

## 23. Tablas a mantener

**Bienes y catálogos de control:** `assets`, `responsibles`, `offices`, `locations` (con rediseño), `discharge_reasons`, `asset_photos` (con ampliación).

**Historial e inventario:** `movements`, `inventory_campaigns`, `inventory_verifications`, `inventory_verification_history`, `audit_logs`.

**Seguridad:** `users`, `roles`, `permissions`, `role_permissions`.

**Nuevas** (futuro): motivos de archivamiento, evidencia de inventario y, si se decide, categoría operativa.

## 24. Tablas potencialmente obsoletas

| Tabla | Dependencias por resolver antes de retirarla |
|---|---|
| `groups` / `subgroups` | FK `assets.subgroup_id` (NOT NULL); controladores Group y Subgroup, vistas, rutas y menú; Reportes y Dashboard; tests |
| `funding_sources` | FK `assets.funding_source_id` (NOT NULL); controlador, vista y rutas; filtro de Reportes; tests |
| `cost_centers` | Validación de código (Fase 3); controlador, vista y rutas; búsqueda en el formulario de bienes |
| `accounting_accounts` | Modelo `AssetAccount` (catálogo «cuentas contables»); validación de código; búsqueda en el formulario; `AssetAccountController::ajaxDelete` comprueba si una cuenta tiene bienes |
| `asset_accounts` | Ninguna en el código (Fase 2) |
| `sunass_classes` | Validación de código; `cost_centers.sunass_class`; controlador, vista y rutas |

**Recomendación:**
1. Retirarlas **del uso** (menú, formularios, validaciones).
2. Más adelante, **exportarlas** como respaldo.
3. Sólo entonces, retirarlas de la BD.

**Nunca antes de quitar las FKs y las columnas de `assets`.**

## 25. Impacto en Fases 1–7

| Fase | Impacto | Detalle |
|---|---|---|
| **1. Seguridad** | Impacto menor | Quitar las rutas y entradas de menú de los catálogos retirados. Los permisos `CATALOG_*` siguen sirviendo para los catálogos que quedan. Sin cambios en autenticación, CSRF, cabeceras ni subidas |
| **2. Integridad** | Requiere adaptación | `validateAssetInput` (importes, porcentaje, vida útil, referencias de subgrupo y fuente); herramienta de diagnóstico de calidad (chequeos de cuentas, valores, SUNASS); FKs de `subgroup_id` y `funding_source_id`; de los 563 hallazgos, unos 490 son administrativos y dejarían de aplicar (448 de clase contable, 19 de cuentas, 6 de SUNASS, 16 sin costo y 1 de valor neto) |
| **3. Bienes** | **Requiere rediseño** | Formulario, `collectAssetData` (`OPTIONAL_FIELDS`), validaciones de códigos de catálogo, ficha PDF (secciones contables), CSV de 52 columnas, estado operativo y archivamiento |
| **4. Inventario** | Requiere adaptación | Ubicación encontrada, snapshot de lo registrado, evidencia separada de la foto del bien, regla de bienes archivados. El núcleo (campañas, cierre, historial, concurrencia) se mantiene |
| **5. Movimientos** | Impacto menor | Nuevos tipos (archivamiento y reactivación) en el ENUM, y estado operativo y ubicación física en los snapshots. El historial se mantiene intacto |
| **6. Reportes** | Requiere adaptación | Quitar filtros, columnas y totales administrativos; reportes nuevos de archivados, evidencia y QR; nueva estructura del CSV de bienes |
| **7. Dashboard** | Requiere adaptación | Quitar las tarjetas de valor y las distribuciones por grupo y subgrupo; agregar estado operativo, archivados, fotos, QR y ubicación. El bloque de inventario y el de movimientos se mantienen |

## 26. Propuesta de modelo simplificado

**`assets` (conceptual)**

```
id                     PK interna
custom_code            UNIQUE, NOT NULL — código patrimonial (de AVALON), identificador principal
name                   (hoy `type`) nombre / descripción del bien
brand, model, serial_number, characteristics
office_id              FK offices    — unidad orgánica
location_id            FK locations  — ubicación física (catálogo rediseñado)
responsible_id         FK responsibles — custodio (no es usuario)
condition              (hoy `asset_status`) Bueno | Regular | Malo | Chatarra
operational_status     ACTIVO | ARCHIVADO | DADO_DE_BAJA   (nuevo; reemplaza el uso de deleted_at como baja)
entry_date             fecha de ingreso
discharge_date, discharge_reason, discharge_document, discharge_observations
(archivamiento: fecha, motivo y observación, en el movimiento o en columnas espejo — a decidir)
observations
main_photo             (o la foto marcada principal en asset_photos)
qr_code                artefacto regenerable; contenido = código patrimonial
created_by, created_at, updated_at, deleted_at (sólo para corregir errores de registro)
```

**Funcionamiento**
1. **Alta:** por importación desde el Excel de AVALON, o manual con el formulario simplificado.
2. **Operación:** cambios de custodio, oficina y ubicación con su movimiento; archivamiento y reactivación con motivo; baja con motivo y documento.
3. **Inventario:** campaña → escaneo del QR (código patrimonial) → verificación con lo registrado, lo encontrado y la evidencia → cierre → conciliación (con criterio a definir).
4. **Consulta:** reportes y dashboard operativos; historial completo por bien.
5. **AVALON** sigue siendo la fuente contable. INVENT sólo guarda el código que los une.

## 27. Plan de migración futura

**No se ejecuta nada ahora.**

| Paso | Acción | Detalle |
|---|---|---|
| 0 | **Decisiones funcionales** | §22 y las preguntas de §§8, 10, 11, 14, 15, 18 y 19 |
| 1 | **Respaldo y exportación** | Volcado completo con SHA-256. Exportar a CSV (archivo fuera de la BD) las 31 columnas administrativas de `assets` y las tablas administrativas, como evidencia de la copia de AVALON a esa fecha. **Sin duplicar tablas** |
| 2 | **Migraciones aditivas** (reversibles) | Estado operativo (inicializado: `deleted_at` NULL → ACTIVO, no NULL → DADO_DE_BAJA, **sin borrar `deleted_at`**); catálogo de motivos de archivamiento; tipos de movimiento nuevos; evidencia de inventario; columnas de la verificación (ubicación encontrada y snapshot) |
| 3 | **Código en dos etapas** | Primero deja de *escribir y exigir* los campos administrativos (formulario, validaciones, reportes, dashboard, PDF, CSV), mientras las columnas siguen existiendo. Pruebas de regresión completas |
| 4 | **Período de convivencia** | Uso real; los datos administrativos siguen en la BD sin uso |
| 5 | **Retiro estructural** | Hacerlo con respaldo, migración y rollback probados en la copia. Primero `DROP FOREIGN KEY` de `subgroup_id` y `funding_source_id`; después `DROP COLUMN` de los campos administrativos; por último retirar las tablas administrativas. **El rollback no puede reconstruir datos borrados**, por eso existe el CSV del paso 1 |

**Qué se preserva sin cambios**
- `custom_code`, el `id` de los bienes (FKs y QR actuales), movimientos (sólo inserción), inventarios e historial, auditoría (con los JSON históricos que contienen campos administrativos, que no se tocan), fotos y QR.
- El QR actual sigue funcionando hasta que se reemplace. Sería conveniente que el escáner acepte **ambos formatos** (URL con id y código patrimonial) durante la transición.

## 28. Riesgos

1. **Pérdida de información contable** si se borran columnas sin exportarlas. Se mitiga con el paso 1.
2. **Clasificación.** Sin grupo ni subgrupo se pierde la capacidad de clasificar y filtrar por tipo de bien, salvo que se defina una categoría operativa.
3. **Código patrimonial.** Depende de AVALON (grupo + subgrupo + correlativo): un alta manual en INVENT sin una regla puede generar códigos que AVALON no reconoce.
4. **Ubicación.** El catálogo actual no sirve como ubicación física (2 de 3 registros son de demostración): la importación necesita uno real.
5. **Regla de visibilidad.** Con 713 bienes sin registrador, los roles 2 y 3 no ven el padrón ni el dashboard. Ya ocurre hoy y se agrava si se importan más bienes.
6. **Impacto amplio en tests:** unos 15 archivos referencian campos que se retirarían, y hay que adaptarlos junto con el código.
7. **QR dependiente del dominio.** Las etiquetas impresas con la URL actual dejarán de abrir la ficha si cambia el host.
8. **Datos de demostración en el padrón real:** 4 oficinas, 2 locales, 3 responsables y 7 bienes dados de baja. Conviene depurarlos con autorización antes de importar.
9. **Mezclar cambios.** Hacer el rediseño de estados y el retiro de campos a la vez aumenta el riesgo: conviene separarlos en etapas, como en §27.

## 29. Recomendaciones

1. **Validar con el área usuaria** la frontera AVALON / INVENT (§3) y las decisiones de §22 antes de la Fase 8.
2. **Primero lo aditivo** (estado operativo, archivamiento, evidencia y ubicación física), **después** el retiro de campos administrativos. Nunca en la misma migración.
3. **Definir la ubicación física** y su catálogo antes de diseñar el Excel de importación.
4. **Renombrar conceptualmente `responsibles.dni`** a código de responsable de AVALON, que es lo que realmente contiene.
5. **QR con el código patrimonial y generación local**, con un escáner compatible con ambos formatos durante la transición.
6. **Separar la foto del bien de la evidencia de inventario.**
7. **Decidir la regla de visibilidad** (por registrador o por unidad orgánica) antes de importar el padrón.
8. **Mantener intactos** los movimientos, los inventarios, la auditoría y su historial durante toda la transición.
