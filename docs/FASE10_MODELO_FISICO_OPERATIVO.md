# FASE 10 — DEFINICIÓN DEL MODELO FÍSICO-OPERATIVO DE INVENT

- Fecha: 2026-10-07 · Rama `fix/diagnostico-2026-10`
- Tipo: **análisis y diseño funcional únicamente**. No se modificó código, base de datos, datos, migraciones ni permisos.
- Base: `docs/REESTRUCTURACION_MODELO_BIENES.md`, `docs/ANALISIS_EXCEL_PATRIMONIO_2026.md`, `docs/FASE9_CONCILIACION_AVALON.md`, `docs/INFORME_FASE_8.md` y la estructura real de `assets` (consultada en modo sólo lectura). Del `AUDITORIA_TECNICA_INTEGRAL.md` sólo se tomó la descripción del módulo de bienes.

> **Aclaración sobre el punto de partida.** El requerimiento trata como propuesta varios elementos que **ya existen en la base y en el código**. Este documento los **confirma** como modelo definitivo, no los vuelve a proponer.
>
> | Fase | Estado | Elementos que aportó |
> |---|---|---|
> | Fase 8 (commit `4fb76f9`, pendiente de revisión) | Implementada | Catálogo `asset_categories` con 7 categorías y ningún bien clasificado; `operational_status`; datos de archivamiento y de baja explícita; catálogo `archive_reasons` (vacío); QR por código; visibilidad institucional; formulario operativo |
> | Fase 9 (sin commit) | Aplicada en la real | Oficina, ubicación y responsable admiten PENDIENTE (NULL); condiciones «Para Reparación» y «Para Baja» |
>
> Además, varios nombres de campos del requerimiento no coinciden con las columnas reales. Las tablas usan los nombres reales:
> - `acquisition_cost` → `historical_cost`;
> - `cost_center_id` → `cost_center_code`/`_desc`;
> - `accounting_account_id` → `asset_account`/`_desc`;
> - `sunass_class_id` → `sunass_class`/`_desc`;
> - `insured` → `is_insured`, y análogos;
> - `group_id` no existe en `assets`: el grupo se deduce del subgrupo.

## 1. Objetivo

Fijar qué información necesita INVENT para controlar físicamente un bien: identificarlo, saber dónde está y quién responde por él, conocer su estado y su condición, e inventariarlo. También, qué hacer con cada dato actual.

## 2. Principio INVENT vs AVALON

| | AVALON | INVENT |
|---|---|---|
| Función | Sistema patrimonial y contable **oficial** | Control **físico y operativo** |
| Fuente de verdad de | Alta contable, grupo/subgrupo, cuentas, valores, depreciación, centro de costo, fuente, SUNASS | Ubicación física real, responsable constatado, condición física, evidencia (fotos), QR, inventarios, archivamiento y movimientos físicos |
| Enlace entre ambos | **Código patrimonial** (texto, 9 dígitos en los bienes de AVALON) | Ídem |

**Regla:** INVENT no captura, no muestra y no calcula datos contables. Los que hoy existen se conservan sólo para la transición y para conciliar.

## 3. Modelo final propuesto

**Se confirma la estructura del requerimiento**, con estas precisiones:

| Bloque | Campos | Precisión |
|---|---|---|
| Identificación | código patrimonial, nombre del bien, marca, modelo, serie, características | Las «Dimensiones» de AVALON se integran a características (§17) |
| Clasificación operativa | categoría | Catálogo propio (§10) |
| Asignación física | oficina, ubicación física, responsable | Los tres admiten **PENDIENTE** para bienes heredados (§11) |
| Estado operativo | ACTIVO / ARCHIVADO / DADO DE BAJA | Separado de la condición (§8) |
| Condición física | BUENO / REGULAR / MALO / CHATARRA / PARA REPARACIÓN / PARA BAJA | §9 |
| Fechas | ingreso, archivamiento, baja | La fecha de baja tiene dos sentidos: fecha del documento y fecha de registro (§12) |
| Archivamiento | motivo (catálogo), observación, usuario, fecha | §13 |
| Baja | motivo (catálogo), documento, observación, usuario, fecha | §12 |
| Evidencia | foto principal, fotos adicionales, QR | **Separar** la foto permanente de la evidencia de campaña (§14) |
| Información general | observaciones | El «Historial» de AVALON va a un campo de antecedentes de origen (§17) |
| Auditoría | creado por / el, modificado el, historial | **No se agrega `updated_by`**: el historial lo dan `audit_logs` (quién y cuándo) y `movements` (qué le pasó al bien) |

## 4. Campos que conserva INVENT

| Campo actual | Decisión | Motivo |
|---|---|---|
| `id` | CONSERVAR | Identificador técnico interno: nunca visible ni en el QR |
| `custom_code` | CONSERVAR (se muestra como «Código patrimonial») | Clave funcional y de conciliación (§4.1) |
| `type` | CONSERVAR la columna; se muestra como «Nombre del bien» | §6.1 |
| `category_id` | CONSERVAR | Categoría operativa |
| `brand`, `model`, `serial_number` | CONSERVAR | Identificación física |
| `characteristics` | CONSERVAR | Detalle físico (incluirá «Dimensiones», §17) |
| `office_id`, `location_id`, `responsible_id` | CONSERVAR (NULL = PENDIENTE) | Asignación física |
| `asset_status` | CONSERVAR (se muestra como «Condición física») | Condición |
| `operational_status` | CONSERVAR | Estado operativo |
| `entry_date` | CONSERVAR | Fecha de ingreso (de AVALON; se conserva tal cual, incluso 04/01/2006) |
| `discharge_date`, `discharge_reason`, `discharge_document`, `discharge_observations`, `discharged_at`, `discharged_by` | CONSERVAR | Baja explícita (§12) |
| `archived_at`, `archived_by`, `archive_reason_id`, `archive_observations` | CONSERVAR | Archivamiento (§13) |
| `main_photo` | CONSERVAR | Foto permanente del bien |
| `qr_code` | CONSERVAR | Ruta del PNG local, regenerable desde el código |
| `observations` | CONSERVAR | Observaciones operativas de INVENT |
| `created_by`, `created_at`, `updated_at` | CONSERVAR | Auditoría básica (`created_by` es NULL en los 713 de AVALON: es válido y significa «origen AVALON») |

### 4.1 Código patrimonial (definición confirmada, sin cambios)

Se confirman todas sus propiedades. Ya están implementadas y probadas en las Fases 8 y 9:
- obligatorio y único, contando todos los estados (también archivados y dados de baja);
- **texto**: conserva los ceros iniciales (694 de 713);
- estable: **no se modifica** en la edición;
- **nunca lo genera INVENT**;
- se usa para búsqueda, QR, inventario, movimientos y conciliación con AVALON.

## 5. Campos que dejan de utilizarse

**Pregunta:** ¿INVENT necesita el dato para su función física u operativa? **Respuesta: no.**

**Decisión común para todos:** dejar de usarlos en INVENT (no se capturan, no se muestran, no filtran, no se reportan) y conservarlos temporalmente para la transición. **ELIMINAR POSTERIORMENTE**, con respaldo y en una fase dedicada.

| Grupo (requerimiento) | Columnas reales | Estado actual |
|---|---|---|
| Clasificación administrativa | `subgroup_id` (el grupo se deduce de él), `correlative` | Fuera de la interfaz desde la Fase 8 |
| Contabilidad | `asset_account`, `asset_account_desc`, `accounting_class`, `depreciation_account_39`, `depreciation_account_68` | Ídem |
| Valores | `historical_cost`, `improvements`, `book_value`, `residual_value`, `net_value`, `useful_life`, `depreciation_percentage`, `accumulated_depreciation_prior`, `current_depreciation`, `last_depreciation_date` | Ídem |
| Administración | `cost_center_code`, `cost_center_desc`, `depreciation_cost_center`, `funding_source_id`, `sunass_class`, `sunass_class_desc`, `service_type`, `origin_modality`, `regulatory_type`, `snt_type_code` | Ídem |
| Ingreso administrativo | `entry_type`, `entry_document`, `entry_document_number`, `acquisition_date`, `delivery_date` | Ídem |
| Indicadores | `is_insured`, `is_revalued`, `is_in_progress`, `is_excluded_abc` | Ídem |

Los catálogos de AVALON asociados (grupos y subgrupos, cuentas, centros de costo, fuentes, SUNASS) siguen el mismo criterio. Ya salieron del menú en la Fase 8; sus rutas quedan como consulta retirada.

**Columnas sin función en ningún sistema:**

| Campo | Decisión | Motivo |
|---|---|---|
| `previous_code` | ELIMINAR POSTERIORMENTE | Vacío en los 713 y vacío en AVALON |
| `status` (tinyint) | ELIMINAR POSTERIORMENTE | Significado ambiguo; reemplazado por `operational_status` |

## 6. Campos que necesitan transformación

| Campo | Decisión | Transformación |
|---|---|---|
| `type` | RENOMBRAR **sólo conceptualmente** (§6.1) | Etiqueta «Nombre del bien» (ya aplicada) |
| `characteristics` | TRANSFORMAR | Incorporar «Dimensiones» de AVALON con etiqueta (§17) |
| `main_photo` | TRANSFORMAR (comportamiento) | La foto tomada en el inventario **deja de sobrescribirla** (§14) |
| `discharge_reason` | TRANSFORMAR (a futuro) | Hoy guarda el **código** del catálogo como texto. Conviene una FK a `discharge_reasons`, igual que `archive_reason_id` (no urgente) |
| `asset_status` | CONSERVAR los valores; revisar el **nombre visible** | «Condición física». Hoy es ENUM; podría pasar a catálogo si se agregan más condiciones (no necesario ahora) |
| `deleted_at` | MOVER A HISTÓRICO | Ya no representa la baja; queda sólo como marca de las 7 bajas anteriores a la Fase 8 (§12) |

### 6.1 Nombre del bien (`type`)

Opciones evaluadas:

| Opción | Evaluación |
|---|---|
| Renombrar sólo conceptualmente | Riesgo nulo |
| Cambiar físicamente la columna a `name` | Toca el modelo, los controladores, `ReportService`, el CSV, el PDF, el inventario, las pruebas, `schema.sql` y la auditoría histórica (que guarda `type` en el JSON). Riesgo sin beneficio funcional |
| Mantener `type` temporalmente | Equivale a la primera opción |

**Recomendación (la más segura):** mantener la columna `type` y llamarla «Nombre del bien» en toda la interfaz, como ya se hace. Si algún día se renombra, hacerlo en la fase de retiro estructural, junto con la eliminación de columnas, con una vista o alias de compatibilidad.

## 7. Campos que se mantienen temporalmente por transición

| Campo | Decisión | Motivo |
|---|---|---|
| Todos los de §5 | DEJAR TEMPORALMENTE | Conciliación con AVALON y respaldo durante la transición; sin uso funcional |
| `deleted_at` | DEJAR TEMPORALMENTE / histórico | Las 7 bajas antiguas lo tienen; las nuevas no lo usan |
| `subgroup_id` | DEJAR TEMPORALMENTE | Insumo útil para proponer la categoría inicial (§10) antes de eliminarlo |
| Datos de prueba (7 bienes de prueba o demo, 4 oficinas, 2 ubicaciones y 3 responsables demo) | DEJAR TEMPORALMENTE | Su depuración, con autorización, va en la fase de limpieza |

## 8. Estado operativo

Responde a la pregunta **«¿el bien forma parte del padrón en uso?»**. Es la situación del bien en la institución, no su estado físico.

| Valor | Cuándo | ¿Inventariable? |
|---|---|---|
| ACTIVO | Bien en uso o disponible; estado por defecto | Sí |
| ARCHIVADO | Se conserva, pero temporalmente fuera de uso operativo (§13) | Sí: se constata que sigue existiendo |
| DADO DE BAJA | Baja patrimonial registrada explícitamente | No: sólo histórico, siempre consultable |

**Transiciones permitidas:**
- ACTIVO ↔ ARCHIVADO;
- ACTIVO o ARCHIVADO → DADO DE BAJA.

La baja es **definitiva**: no hay reactivación desde la baja.

## 9. Condición física

Responde a la pregunta **«¿en qué estado físico está el bien?»**. La registra quien lo ve: en el alta, la edición o la constatación de inventario.

| Valor | Significado |
|---|---|
| BUENO | Operativo en buen estado |
| REGULAR | Operativo con desgaste |
| MALO | Con fallas importantes |
| CHATARRA | Irrecuperable |
| PARA REPARACIÓN | Requiere reparación; recuperable |
| PARA BAJA | Se **propone** su baja; todavía no está dado de baja |

**Estado y condición son independientes.** Combinaciones válidas:
- ACTIVO + MALO;
- ACTIVO + PARA BAJA (los 39 heredados de AVALON);
- ARCHIVADO + BUENO;
- DADO DE BAJA + CHATARRA.

«PARA BAJA» **nunca** cambia el estado automáticamente: la baja exige el trámite de §12.

## 10. Categoría operativa

| Aspecto | Decisión |
|---|---|
| ¿Debe existir? | **Sí**: responde «¿cuántas impresoras, computadoras, vehículos…?» sin depender de la contabilidad |
| ¿Catálogo? | **Sí, catálogo simple** (código, nombre, descripción, estado). Ya existe (`asset_categories`, Fase 8) con 7 categorías. **No se crearon categorías en esta fase.** |
| Categorías | MOBILIARIO · EQUIPOS INFORMÁTICOS · EQUIPOS DE IMPRESIÓN · EQUIPOS DE COMUNICACIÓN · VEHÍCULOS · HERRAMIENTAS · OTROS |
| Posibles ampliaciones (a confirmar) | MAQUINARIA Y EQUIPOS DE BOMBEO · EQUIPOS DE LABORATORIO · MEDIDORES · INSTALACIONES E INFRAESTRUCTURA · TERRENOS Y EDIFICACIONES. Juntos suman más de 400 de los 713 bienes, que hoy caerían en «OTROS» |
| ¿Obligatoria? | Sí en el alta manual. En los heredados: **SIN CATEGORÍA** hasta clasificarlos; una vez asignada no puede quitarse |
| Convivencia con grupo/subgrupo | Independientes: grupo/subgrupo sigue siendo el dato contable de AVALON. Grupo-subgrupo puede servir para **proponer** la categoría inicial mediante una tabla de correspondencias aprobada por el usuario, con revisión de los casos ambiguos. Nunca se clasifica automáticamente sin aprobación |
| Clasificación de los 713 | **No se hizo** |

## 11. Oficina / ubicación / responsable

| Concepto | Definición | Catálogo |
|---|---|---|
| Oficina | **Unidad organizacional** (código AVALON de 4 dígitos) | `offices` |
| Ubicación | **Lugar físico** donde está el bien: sede, local, ambiente, almacén, patio… | `locations` (código, nombre, descripción, dirección, oficina **opcional**) |
| Responsable | **Persona** que responde por el bien (código AVALON en `responsibles.dni`, mostrado como «Código del responsable») | `responsibles` |

| Pregunta | Decisión |
|---|---|
| ¿La ubicación depende de la oficina? | **No.** La relación es opcional (almacén, patio o sala de servidores no pertenecen a una oficina) |
| ¿Puede existir una ubicación sin oficina? | **Sí** |
| ¿El responsable necesita usuario de INVENT? | **No.** Es un trabajador; puede no tener cuenta. Se vincula por su código AVALON, nunca por nombre |
| ¿Pueden quedar pendientes durante el inventario? | **Sí, para bienes heredados** (NULL = PENDIENTE: 124 sin oficina, 4 sin responsable, 98 sin ubicación). En el **alta manual** son obligatorios. Una asignación existente no puede quitarse. El inventario es el momento natural para completarlos |
| Ubicación «RIOJA» (615 bienes) | Es la sede AVALON, no un ambiente: provisional hasta el levantamiento físico |

**Para pensar después:** ubicaciones jerárquicas, por ejemplo Sede › Local › Ambiente. No hace falta ahora: alcanza un catálogo plano con códigos descriptivos.

## 12. Baja

**La baja es el estado operativo DADO DE BAJA**, registrado mediante una operación explícita. **`deleted_at` no representa una baja patrimonial.**

| Elemento | Dónde | Regla |
|---|---|---|
| Estado | `operational_status = DADO_DE_BAJA` | Fuente funcional única |
| Fecha de baja | `discharge_date` | Fecha del documento o acto de baja; obligatoria, no futura, no anterior al ingreso |
| Fecha de registro | `discharged_at` | Momento en que se registró en INVENT |
| Motivo | `discharge_reason` (catálogo de motivos de baja) | Obligatorio |
| Documento | `discharge_document` | Recomendado (obligatoriedad a confirmar, §19) |
| Observación | `discharge_observations` | Opcional |
| Usuario | `discharged_by` | Obligatorio en bajas nuevas |
| Movimiento | `movements` tipo **Baja** (antes/después) | En la misma transacción |
| Auditoría | `audit_logs` acción BAJA | Ídem |

- Una segunda baja se rechaza.
- El bien dado de baja conserva su código (no reutilizable), su foto, su QR y su historial, y sale del padrón inventariable.
- **Bajas históricas:** las 7 con `deleted_at` quedan como DADO DE BAJA, con `discharged_at = deleted_at`.
- Los 2 bienes con fecha de baja en AVALON pero vigentes siguen **pendientes de decisión** (§19).

## 13. Archivamiento

**ARCHIVADO** = el bien existe y se conserva en el padrón, pero **temporalmente no está en uso operativo**. Ejemplos:
- guardado en almacén;
- reserva;
- equipo retirado de servicio, pero no dado de baja;
- bien en custodia a la espera de una decisión.

**Se diferencia de:**

| Concepto | Diferencia |
|---|---|
| DADO DE BAJA | Archivar no es definitivo: se puede reactivar |
| MALO / CHATARRA | Son condiciones físicas: un bien archivado puede estar BUENO |
| PARA BAJA | Es una propuesta sobre la condición; no cambia el uso |
| PARA REPARACIÓN | Es una condición: el bien sigue ACTIVO mientras se repara, salvo que se decida archivarlo |

**Datos mínimos:**
- fecha (`archived_at`);
- motivo (catálogo `archive_reasons`, obligatorio);
- observación (opcional);
- usuario (`archived_by`);
- historial: movimientos **Archivamiento** y **Reactivacion**, más la auditoría.

La reactivación vuelve a ACTIVO y conserva los datos del último archivamiento.

**Pendiente:** el catálogo de motivos está vacío y debe definirlo el área usuaria.

## 14. Fotografías y evidencias

| Tipo | Qué es | Dónde (recomendado) |
|---|---|---|
| **Foto permanente del bien** | Imagen de referencia, elegida deliberadamente | `assets.main_photo` y fotos adicionales en `asset_photos` |
| **Evidencia de campaña** | Lo constatado en un inventario concreto: fecha, campaña, usuario | **Tabla nueva**: `inventory_evidence` (campaña, bien, verificación, archivo, usuario, fecha) |

**Comportamiento actual que hay que corregir:** la foto tomada en el inventario **sobrescribe `main_photo`**.

**Comportamiento recomendado:**
- la evidencia se guarda siempre asociada a la verificación;
- la foto principal sólo cambia por una acción explícita: editar el bien, o «usar esta evidencia como foto principal» con permiso;
- anular una verificación no borra su evidencia; queda en el historial.

## 15. QR

**Decisión confirmada (ya implementada en la Fase 8):**
- El QR contiene **sólo el código patrimonial**, como texto (p. ej. `010010012`).
- **No** contiene `assets.id`, URL, dominio ni servidor.
- Se genera localmente.

**Lectura:**
- el sistema busca por código;
- mientras haya etiquetas viejas impresas, se acepta también la URL antigua `…/bienes/ficha/{id}`;
- retirar esa compatibilidad cuando se hayan reemplazado las etiquetas (§19).

**Etiqueta impresa:** QR + código legible + nombre del bien. Lo que importa para la validez de la etiqueta es el contenido, no el archivo PNG.

## 16. Visibilidad

**Principio:** el padrón es **institucional**.

| Acción | Quién (principio) | Permiso |
|---|---|---|
| Consultar el padrón, el detalle, el historial y los reportes | Usuarios autorizados de INVENT | `ASSET_VIEW`, `REPORT_VIEW`, `DASHBOARD_VIEW` |
| Registrar bienes | Personal de control patrimonial | `ASSET_CREATE` |
| Editar datos físicos u operativos | Control patrimonial | `ASSET_EDIT` |
| Dar de baja | Rol con autoridad sobre la baja (área patrimonial) | `ASSET_DELETE` (se recomienda renombrarlo conceptualmente «Dar de baja») |
| Archivar y reactivar | Rol designado | `ASSET_ARCHIVE` |
| Inventariar | Inventariadores, durante una campaña abierta | `INVENTORY_EDIT` |
| Anular verificaciones y gestionar campañas | Responsable del inventario | `INVENTORY_DELETE`, `INVENTORY_CREATE` |

- La visibilidad **no depende de `created_by`**: los 713 vienen de AVALON con `created_by = NULL`. Ya está implementado en la Fase 8.
- La escritura depende del permiso, no de quién registró el bien.
- **No se modificaron permisos.** Qué rol recibe qué permiso queda en §19.

## 17. Historial y dimensiones

| Dato AVALON | Contenido real | Decisión |
|---|---|---|
| **Dimensiones** (54 bienes) | Medidas (`150X50X50`) y también códigos o placas (`MX-7366`) | Pasa a **características**, con etiqueta («Dimensiones: …»), sin interpretar. Son datos físicos del bien |
| **Historial** (422 bienes) | Texto libre de origen: especificaciones técnicas, órdenes de compra, facturas, guías. Con saltos de línea, hasta 254 caracteres y caracteres dañados en 99 textos | **No mezclarlo con `observations`**, que son observaciones operativas de INVENT. Guardarlo **tal cual** como antecedente de origen AVALON: campo de texto propio, de sólo lectura en la interfaz (p. ej. `avalon_history`), o tabla de antecedentes de importación. Mostrarlo en el detalle como «Antecedentes AVALON». La normalización de caracteres, si se aprueba, se hace con tabla de correspondencias y sin destruir el original |

**No se borró ni se migró nada.** Ambos datos siguen disponibles en el Excel original, conservado con su SHA-256.

## 18. Modelo final resumido

```
BIEN (INVENT)
├─ Identificación   código patrimonial* (texto, único, estable) · nombre* (type) · marca · modelo · serie · características (+ dimensiones)
├─ Clasificación    categoría operativa (catálogo; obligatoria en alta; heredados: SIN CATEGORÍA)
├─ Asignación       oficina · ubicación física · responsable   (obligatorios en alta; heredados: PENDIENTE)
├─ Estado           ACTIVO | ARCHIVADO | DADO DE BAJA          (operational_status)
├─ Condición        BUENO | REGULAR | MALO | CHATARRA | PARA REPARACIÓN | PARA BAJA   (asset_status)
├─ Fechas           ingreso* · archivamiento · baja (documento) + registro de baja
├─ Archivamiento    motivo (catálogo)* · observación · usuario · fecha
├─ Baja             motivo (catálogo)* · documento · observación · usuario · fecha
├─ Evidencia        foto principal · fotos adicionales · QR (= código) │ evidencia de campaña → por verificación
├─ General          observaciones (INVENT) · antecedentes AVALON (historial, sólo lectura)
└─ Trazabilidad     created_by/at · updated_at · audit_logs (quién/cuándo/qué) · movements (qué le pasó al bien)

Fuera de INVENT (AVALON; se conservan sólo durante la transición):
grupo/subgrupo, correlativo, cuentas, valores, depreciación, centro de costo, fuente, SUNASS, indicadores, datos de ingreso administrativo
```

## 19. Decisiones que todavía requieren confirmación

1. **Categorías:**
   - ¿se amplía la lista (maquinaria y bombeo, laboratorio, medidores, infraestructura, terrenos y edificaciones)?
   - ¿se aprueba usar grupo-subgrupo de AVALON para proponer la clasificación inicial?
2. **Motivos de archivamiento:** el catálogo está vacío.
3. **Permisos por rol:** quién recibe `ASSET_ARCHIVE` y `ASSET_DELETE`.
4. **Baja:**
   - ¿el documento es obligatorio?
   - ¿se corrigen bajas registradas por error? (Hoy no se puede editar un bien dado de baja.)
5. **Los 2 bienes** con fecha de baja en AVALON pero vigentes (`030010114`, `060050079`).
6. **Ubicación física:**
   - catálogo real de ubicaciones (¿plano o jerárquico?);
   - levantamiento en la próxima campaña;
   - qué hacer con «RIOJA».
7. **Pendientes:** los 124 bienes sin oficina y los 4 sin responsable.
8. **Historial de AVALON:** ¿campo propio o tabla de antecedentes? ¿Se normalizan los caracteres dañados?
9. **Evidencia por campaña:** ¿se aprueba que la foto de inventario deje de reemplazar la foto principal?
10. **Corrección de un código patrimonial** mal registrado: trámite administrativo a definir.
11. **QR antiguos:** cuándo se retira la lectura de URL (tras reetiquetar).
12. **EDO_ACT** de AVALON: significado (consulta al proveedor).
13. **Fase 8 y Fase 9:** la Fase 8 sigue pendiente de revisión y la Fase 9 está sin commit. Conviene confirmarlas antes de seguir construyendo sobre ellas.

## 20. Recomendación para la siguiente fase

**Orden sugerido:** cerrar las decisiones de §19 y, después, implementar en fases pequeñas.

1. **Clasificación de categorías**, con tabla de correspondencias aprobada:
   - simulación y revisión de ambiguos;
   - aplicación auditada (mismo método de la Fase 9).
2. **Evidencia por campaña** (tabla `inventory_evidence`) y fin de la sobrescritura de `main_photo`.
3. **Antecedentes AVALON** (Historial) y **Dimensiones** → características, conservando el original.
4. **Catálogo de ubicaciones físicas** y levantamiento de ubicación, oficina y responsable en la campaña de inventario.
5. Al final, con todo estabilizado y respaldo: **limpieza de datos demo y retiro estructural** de las columnas y catálogos administrativos (§5).
