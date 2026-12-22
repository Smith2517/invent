# FASE 9 — CONCILIACIÓN Y SANEAMIENTO DEL PADRÓN DE BIENES CONTRA AVALON

- Fecha: 2026-10-07
- Rama: `fix/diagnostico-2026-10` (**sin commit ni push**, por instrucción)
- Árbol de trabajo: `C:\xampp\htdocs\invent`
- Líneas base: `AUDITORIA_TECNICA_INTEGRAL.md`, `docs/REESTRUCTURACION_MODELO_BIENES.md`, `docs/ANALISIS_EXCEL_PATRIMONIO_2026.md`

## 1. Objetivo

Conciliar los bienes de INVENT con la extracción de AVALON, usando el **código patrimonial** (texto) como única clave, y corregir **sólo las diferencias deterministas**.

Esta fase **no** es una importación:
- no crea ni elimina bienes;
- no cambia códigos;
- no crea oficinas, responsables, ubicaciones, categorías ni movimientos;
- no completa por suposición lo que el Excel no contiene.

## 2. Fuente utilizada

| Dato | Valor |
|---|---|
| Archivo | `C:\xampp\htdocs\invent\PATRIMONIO-INVENTARIO-ACTIVOS-2026.xlsx` (sin modificar) |
| SHA-256 | `e30cc9c77125f2f07c6314aec749a8a74e0c2888e6bb70e5ba8f2f084f2a22d6` |
| Hoja / filas | «Activos», encabezado en la fila 4, **713 bienes** (filas 5–717); la fila 718 (TOTAL) se ignora |
| Lectura | XML interno del xlsx (ZipArchive + SimpleXML): los códigos se leen como **texto**, sin conversión numérica |
| Encabezados | Se exigen por nombre exacto; si falta o se repite uno, la herramienta se detiene |

## 3. Metodología

1. **Respaldo** completo de `db_patrimonio` y verificación de su SHA-256 (§19).
2. **Migración 008**, aditiva y mínima, necesaria para no introducir valores falsos:
   - `assets.responsible_id`, `office_id` y `location_id` admiten NULL (= PENDIENTE). Se conservan las FKs.
   - La condición física admite `Para Reparación` y `Para Baja` en `assets`, `inventory_verifications` e `inventory_verification_history`.
   - Rollback con guardia: aborta si hay NULL o condiciones nuevas en uso.
   - Probada en la copia: subida → rollback → subida, y las dos guardias. Aplicada en la real sin cambiar ningún dato (huella idéntica antes y después).
3. **Herramienta** `database/tools/conciliacion_fase9.php`:
   - **simulación** por defecto;
   - aplicación sólo con `--aplicar --usuario-id --confirmar-cambios=<N>`, donde N tiene que ser exactamente el número calculado;
   - la base real exige `--target=real`, el respaldo y su SHA-256 (`_guard.php`);
   - detalle por bien y campo en `database/tools/salida/*.csv` (carpeta excluida de git: contiene nombres de personas).
4. **Comprobaciones previas** que detienen la herramienta sin modificar nada (salida 3):
   - duplicados en el Excel;
   - códigos con formato no válido;
   - códigos repetidos en INVENT;
   - códigos del Excel inexistentes en INVENT;
   - bienes ACTIVOS de INVENT ausentes del Excel;
   - códigos del Excel que no están ACTIVOS en INVENT.
5. **Protección de ediciones de usuarios:** un campo que algún usuario cambió en INVENT (según la auditoría) no se sobrescribe y queda como `MODIFICADO_EN_INVENT`. Las 18 ediciones previas sobre bienes del padrón sólo tocaron `qr_code`, así que no hubo conflicto.
6. **Ejecución:**
   - simulación en la copia y en la real, con cifras idénticas;
   - pruebas sobre la copia;
   - aplicación en la real **en una sola transacción**: un UPDATE (`WHERE id AND custom_code AND ACTIVO`) y un registro de auditoría por bien. Cualquier error revierte todo.
7. **Validación posterior:** nueva comparación (0 cambios restantes), SQL independiente, la suite completa y Apache.

## 4. Comparación Excel vs INVENT

| Concepto | Resultado |
|---|---|
| Excel | 713 |
| INVENT activos | 713 |
| Coincidencias por código | **713** |
| Sólo Excel | 0 |
| Sólo INVENT (activos) | 0 |
| Duplicados de código (Excel / INVENT) | 0 / 0 |
| Bienes INVENT fuera del Excel | 7 bajas de prueba o demo (`PAT-0001…0004`, `423423`, `740899500023`, `ejemplo`): no se tocaron |

| Campo | Diferencias Excel vs INVENT (antes) | Resultado |
|---|---|---|
| Nombre | 24 (INVENT truncado a 50 caracteres; prefijo exacto del Excel) | Corregido |
| Oficina | 124 (Excel sin unidad orgánica; INVENT con la demo `TI-001`); 589 coinciden por código | Demo retirada → PENDIENTE |
| Responsable | 4 (Excel sin responsable; INVENT con la demo `11111111`); 709 coinciden por código | Demo retirada → PENDIENTE |
| Ubicación | 98 (Excel sin local; INVENT con la demo `SEDE-CENTRAL`); 615 «RIOJA» = «RIOJA» | Demo retirada → PENDIENTE |
| Condición | 41 (`PARA BAJA` 39 y `PARA REPARACION` 2, convertidas en «Bueno» por la carga anterior) | Corregido |
| Características | 579 con el literal `None` (formato de la carga anterior «Car. 1 - Car. 2»; los 713 cumplen ese formato) | Corregido |
| Fecha de ingreso | 0 | Sin cambios |
| Fecha de baja | 2 (Excel 04/01/2016; INVENT `0000-00-00`) | Fecha restaurada; estado sin cambios (§10) |
| Marca / modelo / serie | 0 / 0 / 0 | Sin cambios |
| Observaciones | INVENT vacías; el Excel tiene «Historial» en 422 | No aplicado (decisión pendiente) |

## 5. Resumen de resultados

| Concepto | Valor |
|---|---|
| Bienes modificados | **603** |
| Campos modificados | **872** |
| Bienes sin cambios | **110** |
| Registros de auditoría | **603** (acción `CONCILIACION_AVALON_FASE9`) |
| Bienes creados / eliminados / códigos cambiados | 0 / 0 / 0 |
| Movimientos creados | 0 (siguen siendo 10) |
| Nueva comparación tras aplicar | 713/713, **0** cambios pendientes de aplicar |

## 6. Cambios aplicados

| Regla | Campos | Criterio determinista |
|---|---|---|
| `NOMBRE_TRUNCADO_A_50` | 24 | INVENT tenía exactamente 50 caracteres y era prefijo exacto del nombre del Excel; se restaura el texto del Excel **tal cual** |
| `OFICINA_DEMO_SIN_DATO_EN_AVALON` | 124 | Excel sin unidad orgánica e INVENT con una oficina demo → NULL |
| `RESPONSABLE_DEMO_SIN_DATO_EN_AVALON` | 4 | Excel sin responsable e INVENT con un responsable demo → NULL |
| `UBICACION_DEMO_SIN_DATO_EN_AVALON` | 98 | Excel sin local e INVENT con una ubicación demo → NULL |
| `CONDICION_AVALON` | 41 | «Estado conservación» → condición: BUEN ESTADO→Bueno, REGULAR→Regular, MAL ESTADO→Malo, PARA REPARACION→Para Reparación, PARA BAJA→Para Baja |
| `CARACTERISTICAS_NONE` | 579 | INVENT = «(Car. 1 o None) - (Car. 2 o None)» del Excel → se quita `None`: «None - None» → NULL (455); «MOTOR - None» → «MOTOR»; «None - X» → «X» |
| `FECHA_BAJA_PERDIDA_EN_CARGA` | 2 | Excel con fecha de baja 04/01/2016 y mismo motivo (OB = OBSOLESCENCIA) y documento que INVENT, que tenía `0000-00-00` → `2016-01-04` |
| **Total** | **872** | |

**Nombres restaurados (24):**

| Código | Largo antes → después | Nombre del Excel |
|---|---|---|
| 020020299 | 50 → 135 | REMODELACION DE LA LINEA DE IMPULSIàN; EN LA RED DE UTILIZACION TENSION DE 20-22,9 KV, … DISTRITO DE RIO |
| 030010135 | 50 → 135 | EN LA PLANTA DE TRATAMIENTO DE AGUAS RESIDUALES DE LA CIUDAD DE RIOJA, … DEPARTAMENTO DE SAN MARTI |
| 040010016 | 50 → 54 | MOTOCICLETA MARCA HONDA MOD.XL125S COLOR NEGR MX-00101 |
| 040010040 | 50 → 64 | MOTOFURGON Z5200FA AZUL LRYHAMZ20COB20257 MOTOR 25J63FML8BCO2285 |
| 060010064 | 50 → 65 | MUEBLE DE MADERA ARCHIVADOR 2 PUERTAS 4 DIVISIONES 1.80X0.92X0.37 |
| 060010065 | 50 → 66 | MUEBLE DE MADERA ARCHIVADOR 2 PUERTAS, 3 DIVISIONES 1.30X0.90X0.35 |
| 060010067 | 50 → 61 | MUEBLE DE MADERA ARCHIVADOR 4 DIVISIONES,1 CAJON 1.78X1.67X42 |
| 060010068 | 50 → 52 | MUEBLE DE MADERA ARCHIVADOR CON VENTANA 1.50X86X0.50 |
| 060050063 | 50 → 71 | EQUIPO CLORINADOR -  REGAL PARA MONTAJE DIRECTO SOBRE CILINDRO DE 68 KG |
| 060050068 | 50 → 123 | MACROMEDIDOR DE CAUDAL ELECTROMAGNETICO TIPO SONDA B-METERS DIAMETRO DE 200MM, … |
| 060050072 | 50 → 53 | AUTOCLAVE VERTICAL KERT LAB -  CON MANOMETRO MOD X 18 |
| 060050078 | 50 → 51 | 01 BOTELLA DE ACERO P/CLORO GAS DE 68 KLG - 3337459 |
| 060050079 | 50 → 51 | 01 BOTELLA DE ACERO P/CLORO GAS DE 68 KLG - 3337389 |
| 060050080 | 50 → 51 | 01 BOTELLA DE ACERO P/CLORO GAS DE 68 KLG - 1852001 |
| 060050089 | 50 → 51 | 01 BOTELLA DE ACERO P/CLORO GAS DE 68 KLG - 4638205 |
| 060050094 | 50 → 58 | INCUBADORA DIGITAL/ESTUFA DE PRECISION SAN JOR/SERIE 24533 |
| 060050098 | 50 → 67 | SUMINISTRO DE BANCO DE PRUEBAS COMPLETO PARA MEDIRORES DE AGUA FRIA |
| 060070001 | 50 → 62 | IMPRESORA XEROX PHASER 3420 LASER 16MB,DUPL/RED SER:3828979174 |
| 060070002 | 50 → 57 | CPU CELERON 2.13 PC-CHIP P256,HD: 40,CASE FLOPPY 52X32X52 |
| 060070005 | 50 → 58 | MONITOR 15" FLATRON MARCA LG N/S. 601DICR6E275 COLOR NEGRO |
| 060070024 | 50 → 51 | EQUIPO BALANCEADOR DE CARGA PARA INTERNET DEDICADO. |
| 060090219 | 50 → 65 | MEDIDOR DE NIVEL CANAL ABIERTO-SENSOR RADAR VEGAPULS C11 C/CABLE. |
| 080070072 | 50 → 60 | IMPRESORA MULTIFUNCIONAL HP COLOR LASER JET PRO MFP M479 FDW |
| 130010001 | 50 → 64 | SISTEMA DE AUTOMATIZACION Y CONTROL DE REPARTO DE AGUA CON VALES |

**Cambios en la aplicación** necesarios para operar con los datos conciliados. Son mínimos y no rediseñan nada:

| Archivo | Cambio |
|---|---|
| `Asset` | `CONDITIONS` incluye `Para Reparación` y `Para Baja`; nueva constante `PENDING_REFS` |
| `AssetController` | Oficina, ubicación y responsable siguen **obligatorios en el alta**. En la edición: un bien PENDIENTE puede seguir pendiente; una asignación existente no se puede quitar (422); 0 o vacío se guardan como NULL. La comparación de movimientos es segura con NULL (sin movimientos falsos). El listado muestra «PENDIENTE». |
| `ReportService` | Totales por **todas** las condiciones y de pendientes (`sin_oficina`, `sin_ubicacion`, `sin_responsable`); filtro `SIN` = PENDIENTE en oficina, ubicación y responsable |
| `ReportController` | El resumen del PDF incluye las 6 condiciones y los pendientes |
| `InventoryCampaign`, `InventoryController`, `DashboardController` | Estadísticas de condición constatada con las 2 condiciones nuevas |
| Vistas de bienes, reportes, dashboard e inventario | «PENDIENTE (sin dato en AVALON)» en detalle y edición; opción PENDIENTE en los filtros de reportes; colores y opciones para las nuevas condiciones (en inventario, «Chatarra» deja de decir «Para baja») |

## 7. Cambios NO aplicados

| Tema | Motivo |
|---|---|
| Ubicación física de los 713 | El Excel no la tiene. «RIOJA» es la sede AVALON, no se convirtió en otra ubicación; los 615 conservan «RIOJA» tal como figura en la fuente |
| Asignar oficina o responsable a los pendientes | No hay dato en AVALON; no se infiere por nombre ni por el centro de costo |
| Dar de baja los 2 bienes con fecha de baja | Evidencia contradictoria y falta el usuario de la baja (§10) |
| Corregir caracteres dañados | No se interpreta: se conserva el dato fuente (§15) |
| «Historial» de AVALON → observaciones | Enriquecimiento, no corrección; decidir dónde va (422 bienes) |
| «Dimensiones» → características | Ídem: no estaba en la carga anterior |
| Categoría operativa | Fuera de alcance; no se clasificó |
| EDO_ACT | Significado no confirmado (§17) |
| Movimientos de origen / Alta | No se fabricaron |
| Fechas 04/01/2006 | Se conservan (259); probable fecha de constitución: observación de calidad |
| Series duplicadas, ortografía, espacios dobles | Sin cambios; se informan |
| Columnas, tablas y FKs administrativas | Intactas |

## 8. Bienes pendientes

| Tipo de pendiente | Bienes |
|---|---|
| Ubicación física (levantamiento) | **713** (98 sin local y 615 sólo con la sede «RIOJA») |
| Oficina PENDIENTE (NULL) | **124** |
| Responsable PENDIENTE (NULL) | **4** |
| Baja registrada en AVALON en un bien vigente | **2** |
| Condición especial (a revisar físicamente) | 39 Para Baja + 2 Para Reparación |
| Texto con caracteres dañados | 4 nombres + 99 historiales |
| Series duplicadas | 2 pares (4 bienes) |
| Historial de AVALON no migrado | 422 |
| Sin categoría operativa | 713 |

Bienes con algún pendiente de **datos** (oficina, responsable, baja, texto o serie), sin contar la ubicación ni el historial: los lista el CSV de detalle (`database/tools/salida/conciliacion_fase9_db_patrimonio_*`). En la pantalla se ubican con el reporte de Bienes, filtrando PENDIENTE.

## 9. Problemas de calidad

| Problema | Clasificación |
|---|---|
| 259 fechas de ingreso 04/01/2006 (constitución de la EPS) | No afecta; requiere decisión del usuario si se quiere distinguir |
| Caracteres dañados (CP850) en 4 nombres y 99 historiales | Requiere normalización con tabla aprobada |
| 2 series duplicadas | Requiere verificación física |
| 9 «series» que no lo son (BEIJING, COLOR MADERA…) | Requiere decisión |
| Espacios dobles y errores de ortografía (DAEWO, NEDIDORES…) | No afecta / normalización opcional |
| Personas con varios códigos de responsable | No afecta: la relación es por código |

## 10. Bienes con fecha de baja

| Código | Bien | Excel | INVENT antes | INVENT después |
|---|---|---|---|---|
| 030010114 | MOTOBOMBA 3" X 3 5.5. HP MOD.GX-160 | Baja 04/01/2016, OBSOLESCENCIA, doc. «INFORME N\|09», obs. «NO ENCIENDE Y NO SUCCIONA», condición PARA BAJA, EDO_ACT 3 | ACTIVO, OB, `0000-00-00`, mismo doc. y obs., sin `deleted_at`, 0 movimientos | **Fecha 2016-01-04 restaurada**; sigue **ACTIVO**; condición Para Baja |
| 060050079 | 01 BOTELLA DE ACERO P/CLORO GAS DE 68 KLG - 3337389 | Baja 04/01/2016, OBSOLESCENCIA, doc. «INFIORME TEC», obs. «Presenta desgaste hilo interior del alojamien», PARA BAJA, EDO_ACT 3 | Ídem | Ídem |

**Por qué no se dieron de baja:**
- AVALON los mantiene en el **maestro de vigentes**: la extracción excluyó los 14 borrados y estos no están entre ellos.
- El significado de EDO_ACT = 3 no está confirmado.
- El modelo de baja de INVENT (Fase 8) registra quién da la baja (`discharged_by`) y el movimiento `Baja`, y el Excel no informa el usuario.

Darlos de baja exigiría inventar ese dato o interpretar uno ambiguo. La fecha se conservó, porque corresponde a la baja documentada en AVALON. `deleted_at` no se tocó y no se crearon movimientos.

## 11. Bienes sin oficina (124)

Oficina PENDIENTE (NULL). Antes tenían la demo `TI-001`.

030010123, 030010128, 030010133, 030020024, 040010038, 040010039, 050010259, 050010260, 050010264, 050010265, 050010284–050010289, 050010294–050010313, 060010044, 060010045, 060010048–060010050, 060010054–060010057, 060010072–060010079, 060050063–060050069, 060050071, 060060137–060060141, 060070005, 060070008, 060070025–060070036, 060090143–060090145, 060090148, 060090188–060090193, 060090195–060090208, 060090213, 070060002, 080030061, 080030062, 080060107, 080070061, 080070063, 080070065, 080120002–080120012, 110010063.

## 12. Bienes sin responsable (4)

`030010128`, `030020024`, `060050113`, `060060142`: responsable PENDIENTE (NULL). Antes tenían el demo `11111111` («Juan Alberto Perez Garcia»).

## 13. Bienes sin ubicación

**98** con ubicación PENDIENTE (NULL), que antes tenían la demo `SEDE-CENTRAL` (Av. Larco 123, Miraflores):

030010128, 030010129, 030020024, 050010284–050010289, 050010294–050010313, 050010316, 060010072–060010079, 060010094, 060050100–060050104, 060050110, 060050111, 060060137–060060142, 060070005, 060070025–060070036, 060070046, 060090188–060090193, 060090195–060090208, 070070001, 080120002–080120012.

Los **615** restantes conservan «RIOJA», que es la **sede** AVALON y no un ambiente. Los 713 quedan pendientes de **levantamiento físico** de su ubicación real (la próxima campaña de inventario).

## 14. Condiciones PARA BAJA / PARA REPARACIÓN

Se conservan como **condición física**, separada del estado operativo: los 41 siguen **ACTIVO**. «Para Baja» no es «DADO DE BAJA».

- **Para Baja (39):** 030010056, 030010114, 030020009, 030020021, 040010014, 040010016, 040010017, 040010034, 040010035, 040010036, 060010038, 060050048, 060050049, 060050074, 060050079, 060050082, 060050085, 060060021, 060060067, 060060077–060060081, 060060083, 060060085, 060060135, 060070001, 060090090, 060090138, 080030020, 080060080–080060082, 080070015, 080070056, 080070060, 080070061, 080070063.
- **Para Reparación (2):** 050010291, 050010310.

Distribución final de los 713: Bueno 503 · Regular 98 · Malo 71 · Para Baja 39 · Para Reparación 2.

## 15. Caracteres potencialmente dañados

Se marcan como `PENDIENTE_VERIFICACION_TEXTO` y se conserva el dato fuente:

| Código | Texto | Probable original (no aplicado) |
|---|---|---|
| 020020299 | …LINEA DE IMPULSIàN… | IMPULSIÓN |
| 020040088 | CONEXIONES DOMICI.AGUA A¾O 2002 | AÑO |
| 060090179 | MOTOGUADA¥A STHIL | MOTOGUADAÑA |
| 060090180 | MOTOGUADA¥A STHIL | MOTOGUADAÑA |

Además, 99 textos de «Historial» tienen `N§`, `N¦` o `Nø` (probablemente «N°»). Ese campo no se migró.

## 16. Series duplicadas

Pendientes de verificación física; no se eliminó ni se cambió nada.
- `XBBV270431`: 060010094 y 080070073 (IMPRESORA MULTIFUNCIONAL EPSON L5590).
- `54431`: 060050074 y 060050085 (BOTELLA DE ACERO P/CLORO GAS 68 KG).

## 17. EDO_ACT

Distribución: 1 = 552, 2 = 78, 4 = 36, 3 = 2, vacío = 45.
- No tiene catálogo en AVALON y no se usó para modificar nada.
- Requiere confirmación del proveedor de AVALON.

## 18. Riesgos

1. **htdocs es producción.** La migración 008 y el código adaptado están activos y la conciliación ya está aplicada en la real. La reversión está prevista (§19).
2. **Edición de bienes pendientes:** pueden editarse sin asignar la oficina, la ubicación o el responsable que les falta. El alta los sigue exigiendo.
3. **Datos todavía sin clasificar:** 713 bienes con ubicación física pendiente y 124 sin oficina. Los reportes por oficina muestran PENDIENTE donde antes figuraba «TI-001».
4. **Visibilidad (punto 26 del requerimiento):** los 713 tienen `created_by = NULL`.
   - Con la regla antigua (por registrador), un inventariador no los habría visto.
   - **No hay impacto hoy:** la Fase 8 (commit `4fb76f9`) ya implementó la visibilidad institucional por permiso, sin depender de `created_by`. En esta fase no se modificó la visibilidad.
5. **Reversión:** `008_conciliacion_padron_avalon_rollback.sql` aborta mientras existan PENDIENTES o condiciones nuevas. Para revertir la conciliación hay dos vías:
   - restaurar el respaldo pre-Fase 9;
   - invertir los 603 registros de auditoría, que guardan cada valor anterior.
6. **Fase 8 sin revisión:** la Fase 8 seguía pendiente de revisión del usuario cuando se inició esta fase. La Fase 9 se construyó sobre ella (estado operativo, visibilidad institucional).
7. **Incidente controlado en la copia:** la primera ejecución de la prueba nueva falló en su limpieza final (orden de borrado de una campaña con movimientos), y la copia quedó conciliada.
   - Se restauró invirtiendo exactamente los 609 registros de auditoría de la prueba y se borraron sus movimientos, campaña y PNG de QR.
   - **Aproximación:** el `updated_at` de los 603 bienes de la **copia** se tomó de la base real, porque la auditoría de conciliación no guarda `updated_at`.
   - La simulación posterior volvió a dar 872 cambios. La prueba quedó corregida y en verde, y restaura la copia por sí misma.
   - **La base real no se vio afectada.**

## 19. Backup

| Dato | Valor |
|---|---|
| Ruta | `C:\respaldos\patrimonio\db_patrimonio_pre_fase9_20261007_153302.sql` |
| Fecha y hora | 2026-10-07 15:33:03 (antes de la migración 008 y de la conciliación) |
| Tamaño | 3 409 514 bytes; volcado completo («-- Dump completed»), cabecera `Database: db_patrimonio` |
| SHA-256 | `90b723c17270fc67e1b3afb791952596a82e8eaea19098a3feab33c89cd7e4c9` |
| Verificación | `_guard.php` recalculó el SHA-256 y validó cabecera y cierre antes de cada ejecución sobre la real |

| Conteo (real) | Antes | Después |
|---|---|---|
| Bienes / códigos distintos | 720 / 720 | 720 / 720 |
| Activos / dados de baja | 713 / 7 | 713 / 7 |
| Movimientos | 10 | 10 |
| Auditoría | 91 | 694 (+603 de conciliación) |
| Verificaciones de inventario | 0 | 0 |
| Bienes con `updated_at` de la conciliación | — | 603 |
| Referencias huérfanas | 0 | 0 |

## 20. Pruebas realizadas

**Prueba nueva `tests/fase9_conciliacion_test.php`: 50 OK, 0 fallas.** Trabaja sobre la copia y la deja restaurada. Cubre:

| # | Requerimiento | Comprobación |
|---|---|---|
| 1 | Conciliación por código | 713/713 y cambios calculados por el sistema |
| 2 | Ceros iniciales | 694 códigos intactos |
| 3 | No duplicados | Excel con un código duplicado → detenido |
| 4 | Nombre largo | Restaurado; los caracteres dañados se conservan |
| 5–7 | Demos retirados | Oficina, responsable y ubicación |
| 8 | `None` | Limpiado sin tocar contenido real |
| 9–10 | Condiciones | Para Baja y Para Reparación |
| 11 | Fechas | Conservadas |
| 12 | Fecha de baja | Detectada y restaurada sin dar de baja |
| 13 | Auditoría | Usuario, fecha, código, campo, anterior, nuevo, motivo; sin datos sensibles |
| 14 | Rollback | Fallo simulado tras 300 de 603 bienes → nada cambia |
| 15 | Inventario | Escaneo y verificación de un bien con oficina pendiente; padrón de la campaña |
| 16 | Movimientos | No se fabrican; historial y reporte funcionan |
| 17 | Reportes | Totales y filtros PENDIENTE, CSV, PDF y dashboard |

También verifica:
- bienes ACTIVOS ≠ 713 → detenido;
- confirmación de cambios errónea, usuario inválido y base real sin respaldo → abortado;
- idempotencia;
- ninguna modificación no autorizada;
- detalle, PDF y etiqueta con QR de un bien pendiente;
- edición dejando pendiente, asignando o intentando quitar;
- alta que sigue exigiendo oficina, ubicación y responsable;
- baja de un bien conciliado.

**Suite completa:**

| Prueba | OK | Falla |
|---|---|---|
| asset_module_test | 86 | 0 |
| asset_save_test | 38 | 0 |
| auth_test | 24 | 0 |
| authz_test | 19 | 0 |
| catalog_validation_test | 25 | 0 |
| dashboard_test | 63 | 0 |
| db_integrity_test | 33 | 0 |
| errors_test | 8 | 6 (entorno) |
| fase8_model_test | 88 | 0 |
| **fase9_conciliacion_test** | **50** | **0** |
| inventory_campaign_test | 76 | 0 |
| inventory_test | 32 | 0 |
| movement_history_test | 54 | 0 |
| report_test | 85 | 0 |
| unique_edit_test | 37 | 0 |
| upload_test | 20 | 0 |
| users_test | 22 | 0 |
| smoke | 46 | 0 |
| **Total** | **806** | **6** |

**Fallas de entorno y ajustes de expectativas:**
- Las 6 fallas de `errors_test` son las cabeceras de seguridad, conocidas desde la Fase 3: dependen del `php -S` de la prueba y se verifican en Apache.
- `dashboard_test` (2) y `db_integrity_test` (2) fallaron en la primera corrida porque esperaban exactamente 4 condiciones. Se actualizaron a las 6 de la migración 008 y pasan.

**Otras verificaciones:**
- `php -l` de todos los PHP modificados;
- `node --check` del JavaScript de las 4 vistas modificadas;
- Apache sin sesión: las rutas redirigen al login, sin errores;
- `database/schema.sql` regenerado: el diff contiene sólo la 008.

## 21. Resultado final

**FASE 9 COMPLETADA CON PENDIENTES.**
- Los 713 códigos quedaron conciliados: 0 duplicados, 0 bienes creados o eliminados, 0 códigos cambiados.
- Se aplicaron 872 correcciones deterministas en 603 bienes, auditadas y en una transacción, con respaldo previo verificado.
- Se retiraron los datos demo.
- No se inventó ningún dato.

**Quedan pendientes, por falta de información en AVALON o por decisión del usuario:**
- ubicación física (713);
- oficina (124);
- responsable (4);
- las 2 bajas registradas en AVALON;
- la revisión física de las 41 condiciones especiales;
- el texto dañado;
- las series duplicadas;
- EDO_ACT;
- el destino del «Historial».
