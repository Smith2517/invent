# ANÁLISIS DEL EXCEL DE PATRIMONIO 2026 (previo a la Fase 9)

**Alcance.** Análisis de solo lectura:
- No se modificó el Excel, el código, la base de datos ni el repositorio; el único archivo creado es este informe.
- El Excel se leyó directamente (su XML interno) con un lector PHP de solo lectura, fuera del proyecto.
- Los cruces con INVENT fueron consultas `SELECT` en una sesión `READ ONLY` sobre `db_patrimonio`.

## 1. Archivo analizado

| Dato | Valor |
|---|---|
| Ruta | `C:\xampp\htdocs\invent\PATRIMONIO-INVENTARIO-ACTIVOS-2026.xlsx` (única copia encontrada en el proyecto, Escritorio, Descargas y Documentos) |
| Tamaño | 231 525 bytes |
| SHA-256 | `e30cc9c77125f2f07c6314aec749a8a74e0c2888e6bb70e5ba8f2f084f2a22d6` |
| Fecha del archivo | 25/09/2026 07:59 |
| Origen | Generado por programa (`openpyxl`, 2026-09-25 12:59 UTC) y guardado con LibreOffice 24.2 (Linux). No es un libro elaborado a mano. |
| Fuente declarada | Fila 2: «AVALON Patrimonio (cpaf0050 maestro, cpaf0080 depreciación 2026) y catálogos de Patrimonio, Contabilidad, Planificación y Nómina · 713 activos vigentes · Extracción de solo lectura» |

## 2. Fecha del análisis

2026-10-07, sobre la base INVENT posterior a la Fase 8 (commit `4fb76f9`).

## 3. Hojas

6 hojas, todas visibles:

| # | Hoja | Rango | Contenido | ¿Padrón? |
|---|---|---|---|---|
| 1 | **Activos** | A1:BM718 | **Padrón de bienes**: 65 columnas, 713 bienes + fila TOTAL | **Sí, es la hoja a migrar** |
| 2 | Por grupo | A1:G14 | Resumen por grupo (fórmulas COUNTIF/SUMIF sobre Activos) | No (derivada) |
| 3 | Por cuenta contable | A1:G35 | Resumen por cuenta (fórmulas) | No (contable) |
| 4 | Por unidad orgánica | A1:G29 | Resumen por unidad orgánica (fórmulas) | No (derivada) |
| 5 | Catálogos | A1:F140 | Catálogos AVALON: grupos (cpaf0010), subgrupos (cpaf0015), clases SUNASS, servicio, modalidad de origen, **locales (cpaf0031)** y tablas generales (tipo de ingreso, documento, **estado**, **motivo de baja**) | Referencia |
| 6 | Observaciones | A1:B17 | **Diccionario y supuestos** de la extracción | Referencia (importante, ver §5) |

No hay hojas de responsables ni de oficinas; esos datos vienen dentro de «Activos» (código y nombre).

## 4. Cantidad de registros

**El archivo contiene exactamente 713 bienes.**

| Concepto (hoja Activos) | Filas |
|---|---|
| Filas de título (1–2) | 2 |
| Fila vacía separadora (3) | 1 |
| Fila de encabezados (4) | 1 |
| **Bienes (filas 5–717)** | **713** |
| Fila TOTAL (718; fórmulas SUM) | 1 |
| Filas vacías dentro del padrón | 0 |
| Registros aparentemente válidos (con código y nombre) | 713 |
| Códigos duplicados | 0 |
| Posibles registros duplicados (mismo nombre + marca + modelo + serie) | 4 grupos, 9 filas (ver §17); son bienes distintos con códigos distintos |

Según la hoja Observaciones, la extracción **excluyó 14 registros marcados como borrados** en AVALON.

## 5. Estructura

- **Encabezado:** fila **4**. El análisis previo indicaba la fila 3; la 3 está vacía. Filas 1–2: título y fuente.
- **Autofiltro** en A4:BM717 (nombre definido oculto `_xlnm._FilterDatabase`). Paneles inmovilizados en I5.
- **Sin celdas combinadas.** Sin tablas de Excel, validaciones ni formato condicional. Sin filas ni columnas ocultas.
- Hay un objeto de dibujo vinculado a la hoja, pero está vacío.
- **Fórmulas:** 721 en Activos.
  - 713 en «Valor neto» (`=BDn-BFn`);
  - 8 sumas en la fila TOTAL.
  - Ninguna en columnas útiles para INVENT.
- **Tipos de celda:**
  - Todos los textos, códigos y **fechas** están guardados como **texto** (formato General). Las fechas son cadenas `dd/mm/aaaa`, no fechas Excel.
  - Los 11 campos monetarios son numéricos.
  - Consecuencia: **los códigos no corren riesgo de conversión a número** mientras se lea el XML; ver §9.
- **Encabezados:** 65, sin duplicados.
- **Encabezados ambiguos:**
  - «Estado registro (EDO_ACT)»: valores 1–4 sin catálogo; la propia hoja Observaciones pide verificarlo.
  - «Historial»: texto libre.
  - «Activo en curso»: vale «Sí» en los 713, aunque sólo 4 tienen modalidad «ACTIVO EN CURSO»; el indicador parece invertido.
  - «Dimensiones»: contiene también placas o códigos.

**Supuestos declarados en la hoja Observaciones:**
- el ID es grupo (2) + subgrupo (3) + correlativo (4);
- 124 bienes sin unidad orgánica, 98 sin local y 4 sin responsable;
- 39 bienes en «PARA BAJA» y 71 en «MAL ESTADO» siguen vigentes;
- la columna «Responsable» contiene datos personales.

## 6. Columnas completas (hoja Activos)

Leyenda: **I** = útil para INVENT · **A** = sólo AVALON (no migrar) · **R** = revisar.

| Col | Encabezado | No vacíos | Distintos | Ejemplo | Clase |
|---|---|---|---|---|---|
| A | ID activo | 713 | 713 | `010010012` | **I** código patrimonial |
| B | Grupo | 713 | 10 | `06` | A (útil para mapear categoría) |
| C | Descripción grupo | 713 | 10 | EQUIPOS DIVERSOS | A (ídem) |
| D | Subgrupo | 713 | 11 | `001` | A (ídem) |
| E | Descripción subgrupo | 713 | 31 | MOBILIARIO | A (ídem) |
| F | Correlativo | 713 | 297 | `0012` | A |
| G | Código anterior | **0** | 0 | — | (vacía) |
| H | Descripción del activo | 713 | 638 | TERRENO DEST. OF.ADMINISTRATIVAS RIOJA | **I** nombre del bien |
| I | Marca | 122 | 62 | EPSON | **I** |
| J | Modelo | 98 | 77 | BE500R | **I** |
| K | Serie | 190 | 188 | XBBV270431 | **I** |
| L | Dimensiones | 54 | 53 | 150X50X50 / MX-7366 | R → características |
| M | Característica 1 | 237 | 130 | RIOJA / 500VA | **I** características |
| N | Característica 2 | 155 | 111 | TERRENO / NEGRO | **I** características |
| O | Estado conservación | 713 | 5 | BUEN ESTADO | **I** condición física |
| P | Estado registro (EDO_ACT) | 668 | 4 | `1` | R (significado desconocido) |
| Q | Tipo ingreso | 595 | 3 | COMPRA | A |
| R | Doc. ingreso | 713 | 5 | FACTURA | A |
| S | N° doc. ingreso | 364 | 237 | E001-1 | A |
| T | Fecha ingreso | 713 | 277 | 04/01/2006 | **I** fecha de ingreso |
| U | Fecha alta | 713 | 277 | 04/01/2006 | R (= ingreso salvo en 2 filas) |
| V | Fecha baja | 2 | 1 | 04/01/2016 | **I/R** |
| W | Motivo baja | 2 | 1 | OBSOLESCENCIA | **I/R** |
| X | N° doc. baja | 2 | 2 | INFORME N\|09 | **I/R** |
| Y | Obs. baja | 2 | 2 | NO ENCIENDE Y NO SUCCIONA | **I/R** |
| Z | Local | 615 | **1** | RIOJA | R (no es una ubicación física, §12) |
| AA | Cód. unidad orgánica | 589 | 24 | `0085` | **I** oficina |
| AB | Unidad orgánica | 589 | 24 | Sucursal Rioja | **I** (referencia) |
| AC | Cód. responsable | 709 | 30 | `C036` | **I** responsable |
| AD | Responsable | 713 | 25 | CARRION PANAYFO, GILMER ENRIQUE | **I** (referencia) |
| AE–AF | Centro de costo (+desc.) | 713 | 33 | 90111301 | A |
| AG–AH | Clase SUNASS (+desc.) | 713/707 | 14 | 15 OTROS ACTIVOS FIJOS | A |
| AI | Servicio | 711 | 3 | COMUN | A |
| AJ | Modalidad de origen | 704 | 4 | MOD ADQUISICION SUNASS | A |
| AK | Tipo regulatorio | 572 | 50 | 551 | A |
| AL | Cód. tipo SNT | 433 | 1 | 1 | A |
| AM | Fuente fto. | 713 | 4 | 01 | A |
| AN–AT | Cuenta del activo, clase contable, cuentas 39 y 68 (+desc.) | 265–713 | — | 331111101 | A |
| AU–BG | Costo histórico, mejoras, valor en libros, valor residual, % dep., vida útil, dep. acumulada, fecha última dep., mes último cálculo, valor al mes, dep. del ejercicio, dep. acumulada al mes, **valor neto (fórmula)** | 675–713 | — | 21396.5 | A |
| BH | Centro costo imputación dep. | 544 | 33 | 90133103 | A |
| BI–BL | Asegurado, Revaluado, Activo en curso, Excluido ABC | 693–713 | 1–2 | No / Sí | A |
| BM | Historial | 422 | 391 | «COMPRESOR … ⏎ORDEN DE COMPRA N¦ 2400032⏎FACTURA…» | **I/R** observaciones |

## 7. Campos útiles para INVENT

| Encabezado | Significado | Valores / vacíos | ¿Sirve? | Recomendación |
|---|---|---|---|---|
| ID activo | Código patrimonial AVALON | 713 / 0 | Sí | Clave de importación (texto) |
| Descripción del activo | Nombre del bien | 713 / 0 | Sí | → `assets.type` |
| Marca | Marca | 122 / 591 | Sí | → `brand` |
| Modelo | Modelo | 98 / 615 | Sí | → `model` |
| Serie | Número de serie | 190 / 523 | Sí, con revisión | → `serial_number`; hay valores que no son series (§16) |
| Característica 1 y 2, Dimensiones | Atributos sueltos | 237, 155, 54 | Sí | → `characteristics` (concatenadas con etiqueta) |
| Historial | Texto libre: especificaciones, órdenes de compra, facturas | 422 / 291 | Sí, con decisión | → `observations` o `characteristics` (decisión del usuario) |
| Estado conservación | Condición física | 713 / 0 | Sí, con mapeo | → `asset_status` (§15) |
| Fecha ingreso | Fecha de ingreso | 713 / 0 | Sí | → `entry_date` (§13) |
| Fecha / motivo / N° doc. / obs. baja | Baja | 2 / 711 | Sí, con decisión | Ver §14 |
| Cód. unidad orgánica (+ nombre) | Oficina | 589 / 124 | Sí | → `office_id` por `offices.code` |
| Cód. responsable (+ nombre) | Responsable | 709 / 4 | Sí | → `responsible_id` por `responsibles.dni` |
| Local | Sede AVALON | 615 / 98 | Parcial | No identifica una ubicación física (§12) |
| Estado registro (EDO_ACT) | Desconocido | 668 / 45 | **No determinado** | No usar hasta que AVALON aclare su significado |

## 8. Campos que no deben migrarse

**NO MIGRAR A INVENT.** Se quedan en AVALON y no se eliminan del Excel:
- Grupo y subgrupo, con sus descripciones (sólo como insumo para proponer la categoría, §18);
- correlativo;
- tipo, documento y número de ingreso;
- centro de costo y centro de costo de imputación;
- clase SUNASS, servicio, modalidad de origen, tipo regulatorio y código SNT;
- fuente de financiamiento;
- cuenta del activo, clase contable y cuentas 39 y 68;
- costo histórico, mejoras, valor en libros, valor residual, % de depreciación, vida útil;
- depreciaciones (acumulada, del ejercicio, al mes), fecha y mes del último cálculo, valor al mes, valor neto;
- asegurado, revaluado, activo en curso, excluido ABC;
- fecha de alta, porque coincide con la de ingreso salvo en 2 casos.

«Código anterior» está vacía en los 713 bienes.

## 9. Código patrimonial

- **Columna:** «ID activo» (A).
- **Completitud y unicidad:** 713 códigos, 0 vacíos, 0 duplicados.
- **Formato:** longitud fija de 9; sólo dígitos; sin espacios, caracteres extraños, fórmulas ni notación científica.
  - Estructura verificada en los 713: grupo (2) + subgrupo (3) + correlativo (4); 0 discrepancias.
- **Ceros a la izquierda: 694 de 713 (97 %)** empiezan con `0` (p. ej. `010010012`, `050010275`).
  - Guardados como **texto** en el archivo (tipo `s`), por eso hoy se conservan.
  - **Riesgo:** si se abre y se vuelve a guardar en Excel, o si se lee como número, esos 694 códigos perderían los ceros (`010010012` → `10010012`).
  - Ejemplos problemáticos ante una conversión numérica: `010010012`, `020020086`, `080070073`.
- **¿Se puede importar como TEXTO sin pérdida?** **Sí**, siempre que el importador:
  - lea el valor de texto de la celda, no un número;
  - valide la expresión regular `^\d{9}$`.
- Cumple el patrón de código de INVENT de la Fase 8.

## 10. Responsables

| Concepto | Valor |
|---|---|
| Identificación | Código AVALON (`C036`, `P010`, …: letra + 2–3 dígitos) **y** nombre «APELLIDOS, NOMBRES». No hay DNI. |
| Códigos distintos | **30** |
| Nombres distintos | 24, más un nombre vacío `" , "` |
| Bienes sin responsable | **4**: `030010128`, `030020024`, `060050113`, `060060142` (código vacío y nombre `" , "`) |
| Mismo código con nombres distintos | **0**: cada código tiene un solo nombre |
| Mismo nombre con códigos distintos | **5 personas**: IDROGO MEJIA (I020, I015) · CHACON VARGAS (C042, C031) · COTRINA TORRES (C026, C025) · PINEDO GOLAC (P009, P007, **P08**) · GARCIA VASQUEZ (G016, G010) |
| Posible misma persona con nombre distinto | `C035` «CARRION PANAYFO, GILMER» y `C036` «CARRION PANAYFO, GILMER ENRIQUE» |
| Código atípico | `P08`: 3 caracteres; los demás tienen 4 |
| Concentración | P010 (270 bienes) y C044 (170) suman el 62 % |

**Cruce con INVENT:**
- Los 30 códigos existen en `responsibles.dni`.
- INVENT tiene además 3 responsables demo (`11111111`, `22222222`, `33333333`) que el Excel no usa.

**Conclusión:** **sí se puede relacionar por código**, que es lo correcto. Los varios códigos de una misma persona (probablemente varios vínculos laborales en Nómina) no impiden la relación: cada código es inequívoco. **Requieren decisión**:
- los 4 bienes sin responsable (INVENT exige responsable);
- si se unifican personas con varios códigos (no se recomienda hacerlo automáticamente).

## 11. Oficinas / unidades orgánicas

| Concepto | Valor |
|---|---|
| Identificación | «Cód. unidad orgánica» de 4 dígitos (`0085`) + nombre. No hay siglas. |
| Oficinas distintas | **24**; un solo nombre por código; códigos sin duplicar |
| Bienes sin oficina | **124** (17 %) |
| Concentración | 0085 Sucursal Rioja (259), 0050 Gerencia de Operaciones (92), 0051 (49), 0075 (34), 0048 (31)… |
| Nombres con espacios dobles o abreviados | «Oficina de Medio Ambiente y  Control de», «Oficina de Informática y  Estadistica», «Oficina Planeamnto y Presupuesto», «Unidad Planeamiento Presuesto y Estad.» (72 filas) |
| Posibles equivalentes (no se unifican) | `0051` «Oficina de Medio Ambiente y Control de» ~ `0065` «Oficina de Medio Ambiente y CC» |

**Cruce con INVENT:**
- Los 24 códigos existen en `offices.code` con el mismo nombre.
- INVENT tiene además 4 oficinas demo: `TI-001`, `CONT-001`, `RRHH-001`, `OFI-001` («OTIC»).

**Conclusión:** **se puede relacionar por código.** Los 124 bienes sin oficina requieren decisión, porque INVENT exige oficina.

## 12. Ubicaciones físicas

- **«Local»:**
  - un único valor, **RIOJA**, en 615 bienes; **98 vacíos**;
  - es la «sede» AVALON (catálogo `cpaf0031`, código `03` RIOJA), no un ambiente físico;
  - es inconsistente: 85 bienes no tienen ni local ni unidad orgánica, y 13 tienen unidad pero no local.
- **No hay** código de ubicación, ambiente, piso, dirección ni texto que permita saber dónde está físicamente el bien.
- «Característica 1» vale «RIOJA» en 57 bienes: dato de lugar en una columna de característica.
- «Dimensiones» mezcla medidas (`150X50X50`) con códigos o placas (`MX-7366`, `OI-6123`).
- No se detectaron variantes de escritura de una misma ubicación, porque sólo existe una.

**Conclusión:** el Excel **no tiene información suficiente para el modelo de ubicaciones físicas de INVENT**. Como mucho permite asignar la ubicación «RIOJA» (INVENT `locations.code = 'RIOJA'`) a 615 bienes. Los 98 restantes, y cualquier ubicación más fina, **requieren decisión o levantamiento en el inventario físico**.

## 13. Fechas

| Columna | Formato real | Vacías | Inválidas | Futuras | < 1900 | Rango |
|---|---|---|---|---|---|---|
| Fecha ingreso | Texto `dd/mm/aaaa` | 0 | 0 | 0 | 0 | 04/01/2006 – 24/08/2026 |
| Fecha alta | Texto `dd/mm/aaaa` | 0 | 0 | 0 | 0 | ídem |
| Fecha baja | Texto `dd/mm/aaaa` | 711 | 0 | 0 | 0 | 04/01/2016 (2 bienes) |
| Fecha última depreciación | Texto | 38 | 0 | 0 | 0 | 31/12/2025 (contable) |

- No hay fechas tipo Excel ni representaciones de `0000-00-00`.
- **Ingreso y alta coinciden** en 711 bienes y difieren en 2.
- **259 bienes (36 %) tienen 04/01/2006** como fecha de ingreso. Coincide con la modalidad «RECIBO DE TRANSFERENCIA PARA CONSTITUC» (262 bienes): es la **fecha de constitución o traspaso** de la EPS, no la fecha real de adquisición.
- **Recomendación:** usar «Fecha ingreso» como `entry_date` (es la que INVENT ya tiene para los 713). Que el usuario confirme si acepta que 04/01/2006 represente «ingreso por constitución». No se decidió arbitrariamente entre ingreso y alta.
- Es obligatorio convertir con `dd/mm/aaaa` explícito: no interpretar como `mm/dd`.

## 14. Estado

**El Excel no tiene un «estado operativo» equivalente a ACTIVO / ARCHIVADO / DADO DE BAJA.**
- Todos los bienes son «vigentes» para AVALON: la extracción excluyó los borrados.
- **«Estado registro (EDO_ACT)»:** 1 = 552, 2 = 78, 4 = 36, 3 = 2, vacío = 45.
  - No tiene catálogo en AVALON; la hoja Observaciones pide confirmarlo con el proveedor.
  - Sus valores se cruzan con todas las condiciones (p. ej. BUEN ESTADO × 4 = 20), así que **no puede mapearse** a un estado de INVENT. Queda **NO DETERMINADO**.
- **Caso especial:** 2 bienes vigentes tienen **fecha de baja** 04/01/2016 y motivo OBSOLESCENCIA, con condición «PARA BAJA» y EDO_ACT = 3:
  - `030010114` MOTOBOMBA 3" X 3 5.5 HP;
  - `060050079` BOTELLA DE ACERO P/CLORO GAS.

  En INVENT ambos están ACTIVO, con causal OB y fecha `0000-00-00` (la fecha se perdió en una carga anterior). **Requiere decisión**: ¿se registran como DADO DE BAJA en INVENT?
- Propuesta: los 713 entran como **ACTIVO**, salvo la decisión anterior. ARCHIVADO no tiene origen en el Excel.

## 15. Condición física

| Excel («Estado conservación») | Bienes | INVENT | Mapeo |
|---|---|---|---|
| BUEN ESTADO | 503 | Bueno | Directo |
| REGULAR | 98 | Regular | Directo |
| MAL ESTADO | 71 | Malo | Directo |
| PARA BAJA | 39 | — | **Decisión**: no existe en INVENT (¿Malo? ¿Chatarra?). Es más una intención administrativa que una condición. |
| PARA REPARACION | 2 | — | **Decisión** (¿Malo? ¿Regular?) |

**Hallazgo en INVENT:** hoy los 39 «PARA BAJA» y los 2 «PARA REPARACION» figuran como **Bueno** (544 = 503 + 39 + 2). La carga anterior los transformó sin regla documentada.

## 16. Marca, modelo y serie

**Marca:**
- 122 con valor, 591 vacías, 62 marcas;
- texto en mayúsculas, sin problemas de codificación;
- posibles variantes o errores: «DAEWO» (DAEWOO), «FERROWYY»;
- hay marcas metidas en el nombre, p. ej. «MOTOCICLETA MARCA HONDA MOD.XL125S».

**Modelo:**
- 98 con valor, 615 vacíos; longitud 3–28;
- 29 bienes tienen marca sin modelo y 5 modelo sin marca;
- «BRASIL» y «HAMILTON» aparecen como modelo: dudosos.

**Serie:**
- 190 con valor, 523 vacías;
- **2 series duplicadas** (§17);
- sin «S/N», «NO TIENE» ni «SIN SERIE»; hay un valor «0»;
- **valores que no son series:** BEIJING, COLOR MADERA, CORREDIZA, PORTATIL, HACH, MEBA, WVGA, SENSOR, COLEGIO STO.TORIBIO.

**Conclusión:** marca y modelo **se migran directamente**. Serie se migra con revisión de los valores no válidos (decisión: dejarlos o mover a características). No bloquea.

## 17. Duplicados

| Caso | Resultado |
|---|---|
| A. Código patrimonial | **0** |
| B. Serie | **2**: `XBBV270431` en `060010094` y `080070073` (IMPRESORA MULTIFUNCIONAL EPSON L5590; ¿mismo equipo con dos códigos?); `54431` en `060050074` y `060050085` (BOTELLA DE ACERO P/CLORO GAS 68 KG; la serie está también en el nombre) |
| C. Código + nombre | **0** |
| D. Nombre + marca + modelo + serie | **4 grupos**: los 2 de B; LECTORA DE CODIGO OACI / DNI BIT4ID EVO (`060010077`–`079`, sin serie); OXIMETRO DE PULSOS CONTEC (`060090207`/`208`, sin serie); IMPRESORA EPSON ECOTANK L6370 (`080070074`/`075`, sin serie). Los que no tienen serie son bienes iguales y legítimos. |
| Nombres idénticos | 39 nombres repetidos en 114 filas (p. ej. «ACUMULADOR DE ENERGIA - UPS» ×11). Normal en un padrón. |

**Requieren verificación física:** sólo los 2 casos de serie repetida en el mismo tipo de bien.

## 18. Problemas de calidad

| Problema | Ejemplos | Alcance | Clasificación |
|---|---|---|---|
| **Mojibake** (CP850 mal convertido) en el nombre | `IMPULSIàN` (IMPULSIÓN), `A¾O` (AÑO), `MOTOGUADA¥A` (GUADAÑA) | 4 nombres | **Requiere normalización** (con lista de correspondencias revisada; no automática a ciegas) |
| Mojibake en Historial | `N§`, `N¦`, `Nø` (N°) | 99 textos | Requiere normalización |
| Mojibake en columnas contables | `Constru­do`, `Revaluaci¢n`, `ENSE¾ANZA` | 107 | No afecta (no se migran) |
| Saltos de línea | Historial (108 textos) | — | No afecta (se conservan en un campo TEXT) |
| Espacios dobles | Nombres (12), unidad orgánica (72), Historial | — | Requiere normalización leve |
| Nombre de responsable vacío `" , "` | 4 filas | — | **Requiere decisión** (falta responsable) |
| Errores ortográficos | «NEDIDORES», «Planeamnto», «Presuesto», «INFIORME TEC», «STHIL», «DAEWO» | — | No afecta / normalización opcional |
| Mayúsculas mixtas en el nombre | 16 nombres | — | No afecta |
| Valores de relleno | Serie «0» (1); EDO_ACT vacío (45); «Sin cálculo» y «Sin registro 2026» en columnas contables | — | No afecta / revisar |
| Historial posiblemente truncado | 3 textos llegan exactamente a 254 caracteres (máximo del campo de origen) | — | No afecta (se informa) |
| Datos personales | Nombres de trabajadores (aviso de la propia hoja Observaciones) | — | Manejar con reserva |
| Indicador «Activo en curso» = Sí en los 713 | — | — | No afecta (no se migra); avisar a AVALON |

**Bloquea la migración:** ningún problema de calidad, por sí solo.

## 19. Comparación contra INVENT

**Padrón (sólo lectura, `db_patrimonio`):** **D. extracción con diferencias de los mismos bienes.** En concreto, son los **713 bienes ACTIVOS** de INVENT.

| Concepto | Resultado |
|---|---|
| Códigos que coinciden | **713 / 713** |
| Códigos del Excel inexistentes en INVENT | **0** |
| Códigos de INVENT ausentes en el Excel | **7**: los dados de baja de prueba o demo (PAT-0001…0004, `423423`, `740899500023`, `ejemplo`) |
| Coincidentes que en INVENT no están ACTIVO | 0 |

**Diferencias campo a campo de los 713. Revelan problemas de la carga anterior en INVENT:**

| Campo | Diferencias | Detalle |
|---|---|---|
| Nombre (`type`) | **24** | **INVENT truncó el nombre a 50 caracteres** (26 bienes tienen exactamente 50). El Excel tiene el nombre completo, de hasta 135. |
| Condición | **41** | PARA BAJA (39) y PARA REPARACION (2) → Bueno en INVENT |
| Oficina | **124** | Los 124 sin unidad orgánica en el Excel tienen en INVENT la **oficina demo `TI-001`** |
| Responsable | **4** | Los 4 sin responsable tienen en INVENT el **responsable demo `11111111`** («Juan Alberto Perez Garcia») |
| Ubicación | **98** | Los 98 sin local tienen en INVENT la **ubicación demo `SEDE-CENTRAL`** (Av. Larco, Miraflores) |
| Características | — | 579 de los 713 contienen el literal **`None`** (455 son exactamente «None - None»): artefacto de la carga anterior (valor nulo convertido en texto) |
| Fecha de baja | 2 | El Excel tiene 04/01/2016; INVENT, `0000-00-00` |
| Marca, modelo, serie, fecha de ingreso | 0 | Coinciden |

**Correspondencia de campos:**

| Campo INVENT | ¿Existe en Excel? | Columna Excel | ¿Completo? | ¿Requiere transformación? | ¿Bloquea? |
|---|---|---|---|---|---|
| Código patrimonial | Sí | ID activo | Sí (713) | No (leer como texto) | No |
| Nombre | Sí | Descripción del activo | Sí (713) | Normalizar 4 con mojibake y espacios | No |
| Categoría | No | — (sólo grupo/subgrupo de AVALON) | — | Mapeo por reglas o revisión | No (puede quedar SIN CATEGORÍA) |
| Marca | Sí | Marca | No (122) | No | No |
| Modelo | Sí | Modelo | No (98) | No | No |
| Serie | Sí | Serie | No (190) | Revisar 9 valores no válidos y 2 duplicados | No |
| Características | Sí | Característica 1, 2, Dimensiones (e Historial) | No | Concatenar con etiqueta; sin «None» | No |
| Oficina | Sí | Cód. unidad orgánica | **No (124 vacíos)** | Buscar por código | **Sí, para 124 bienes**, hasta decidir |
| Ubicación | Parcial | Local (sólo «RIOJA») | **No (98 vacíos)**; no es ubicación física | Regla de asignación | **Sí, para 98 bienes**, hasta decidir |
| Responsable | Sí | Cód. responsable | No (4 vacíos) | Buscar por código | **Sí, para 4 bienes**, hasta decidir |
| Estado operativo | **NO DETERMINADO** | (EDO_ACT sin catálogo) | — | Todos ACTIVO, salvo decisión sobre 2 | No |
| Condición | Sí | Estado conservación | Sí | Mapeo; 41 requieren decisión | No (tras decisión) |
| Fecha de ingreso | Sí | Fecha ingreso | Sí | `dd/mm/aaaa` → `aaaa-mm-dd` | No |
| Fecha de baja | Sí | Fecha baja (+ motivo, doc., obs.) | 2 | Decisión | No |
| Observaciones | Sí | Historial | No (422) | Normalizar mojibake | No |

## 20. Mapeo propuesto (no implementado)

| Excel | INVENT | Transformación | Obligatorio | Observación |
|---|---|---|---|---|
| ID activo | `custom_code` | Texto tal cual; validar `^\d{9}$` | Sí | Clave de cruce; nunca numérico |
| Descripción del activo | `type` | Recortar espacios y normalizar dobles; corregir mojibake con tabla aprobada | Sí | Reemplaza los 24 nombres truncados de INVENT |
| — (grupo/subgrupo) | `category_id` | Tabla de reglas grupo-subgrupo → categoría, **aprobada por el usuario** | No en importación | Si no hay regla: SIN CATEGORÍA |
| Marca | `brand` | Recortar; vacío → NULL | No | |
| Modelo | `model` | Recortar; vacío → NULL | No | |
| Serie | `serial_number` | Recortar; vacío → NULL; marcar los no válidos | No | 2 duplicados a verificar |
| Característica 1, 2, Dimensiones | `characteristics` | «Car. 1: … · Car. 2: … · Dimensiones: …», omitiendo vacíos (**sin «None»**) | No | |
| Historial | `observations` (propuesto) | Conservar saltos de línea; normalizar `N§`/`N¦`/`Nø` → «N°» | No | Decisión: ¿observaciones o características? |
| Cód. unidad orgánica | `office_id` | Búsqueda por `offices.code` | Sí | 124 vacíos: decisión |
| Local | `location_id` | «RIOJA» → `locations.code = 'RIOJA'` | Sí | 98 vacíos: decisión; no es ubicación física |
| Cód. responsable | `responsible_id` | Búsqueda por `responsibles.dni` | Sí | 4 vacíos: decisión |
| Estado conservación | `asset_status` | BUEN ESTADO → Bueno; REGULAR → Regular; MAL ESTADO → Malo; PARA BAJA / PARA REPARACION → **decisión** | Sí | |
| — | `operational_status` | ACTIVO | Sí | Salvo `030010114` y `060050079` (decisión) |
| Fecha ingreso | `entry_date` | `dd/mm/aaaa` → `aaaa-mm-dd` | Sí | 259 con 04/01/2006 (constitución) |
| Fecha / motivo / N° doc. / obs. baja | `discharge_date` / `discharge_reason` / `discharge_document` / `discharge_observations` | Motivo OBSOLESCENCIA → `OB`; fecha → ISO | Si hay baja | Sólo 2 bienes |
| Resto (49 columnas) | — | No migrar | — | Se quedan en AVALON |

## 21. Problemas bloqueantes

Bloquean **la importación de los bienes afectados**, no la de todo el archivo, hasta que el usuario decida:

1. **Ubicación física:** el Excel no la tiene.
   - Sólo indica la sede «RIOJA» (615) o nada (98).
   - INVENT exige ubicación, y hoy esos 98 tienen una ubicación demo de Miraflores.
2. **124 bienes sin oficina.** INVENT exige oficina, y hoy tienen la oficina demo `TI-001`.
3. **4 bienes sin responsable.** INVENT exige responsable, y hoy tienen el responsable demo `11111111`.
4. **Condición sin equivalente:** PARA BAJA (39) y PARA REPARACION (2).
5. **Dos bienes vigentes con fecha de baja** (`030010114`, `060050079`).

## 22. Problemas no bloqueantes

- Mojibake en 4 nombres y en 99 textos de Historial.
- Espacios dobles, errores ortográficos y mayúsculas mixtas.
- 9 series con valores que no son series; 2 series duplicadas para verificar.
- 259 fechas de ingreso que representan la constitución de la EPS.
- Categoría ausente: se asigna después, por reglas o revisión.
- EDO_ACT sin significado (no se usa).
- Personas con varios códigos de responsable (la relación por código sigue siendo válida).
- Historial posiblemente truncado a 254 caracteres en 3 casos.
- Riesgo de pérdida de ceros si el archivo se vuelve a guardar desde Excel: hay que conservar el original y verificar su SHA-256 antes de importar.

## 23. Recomendaciones

1. **Replantear la Fase 9** como **conciliación por código** de los 713 bienes, no como carga inicial: los bienes ya están en INVENT. En particular:
   - **corregir los artefactos de la carga anterior**: nombres truncados, «None» en características, oficina, responsable y ubicación demo, condición forzada a Bueno, fecha de baja perdida;
   - **sin crear duplicados.**
2. **Decisiones previas** del área usuaria, por escrito, para cada punto de §21.
3. **Reglas de categoría:** tabla aprobada grupo-subgrupo → categoría. Los datos dan una base clara para parte del padrón:

   | Grupo-subgrupo AVALON | Bienes | Categoría que podría corresponder |
   |---|---|---|
   | 05-001 Mobiliario | 77 | MOBILIARIO |
   | 08 Equipos de cómputo (sin 08-007) | 64 | EQUIPOS INFORMÁTICOS |
   | 08-007 Impresoras | 23 | EQUIPOS DE IMPRESIÓN |
   | 06-006 Equipos de comunicación | 19 | EQUIPOS DE COMUNICACIÓN |
   | 04 Unidades de transporte | 22 | VEHÍCULOS |
   | 03-002 Herramientas para taller | 6 | HERRAMIENTAS |

   Otros grupos no tienen correspondencia evidente:
   - terrenos (5), edificaciones, infraestructura y conexiones (131), medidores e instalación de medidores (69), maquinaria y bombas (32), intangibles (1);
   - 06-001, 06-005, 06-007 y 06-009 (264 bienes): por ejemplo, «equipos de proceso de datos» puede incluir impresoras o monitores.

   *La categoría deberá asignarse posteriormente mediante reglas de mapeo o revisión.* No se clasificó nada.
4. **Importador con modo simulación:**
   - lectura del XML como texto y validación del SHA-256 del archivo;
   - reporte de diferencias por bien y campo antes de escribir;
   - respaldo previo;
   - transacción, movimientos y auditoría.
5. **Normalización de texto** (mojibake CP850) con tabla de correspondencias revisada, aplicada sólo en la importación y nunca sobre el Excel original.
6. **Ubicaciones:** asignar «RIOJA» como sede provisional y levantar la ubicación física real en la próxima campaña de inventario. No inventar ubicaciones.
7. Pedir a AVALON:
   - el significado de EDO_ACT;
   - la situación de los 2 bienes con fecha de baja;
   - la revisión del indicador «Activo en curso».

## 24. Veredicto final

### 🟡 MIGRABLE CON PREPARACIÓN

**Por qué no es 🔴:** la identificación de los bienes es sólida.
- 713 códigos únicos, completos y guardados como texto, con los ceros a la izquierda intactos.
- Todos tienen nombre.
- Responsables y oficinas se relacionan **por código** con catálogos que ya existen en INVENT, sin códigos huérfanos.
- Las fechas de ingreso son válidas.
- La estructura es limpia: un encabezado claro, sin combinadas, sin ocultas y sin fórmulas en los datos útiles.
- Los 713 coinciden exactamente con los bienes activos de INVENT.

**Por qué no es 🟢:** no se cumplen todos los criterios.
- **No hay ubicación física.** Sólo existe la sede «RIOJA», y 98 bienes no la tienen.
- **124 bienes no tienen oficina** y **4 no tienen responsable**.
- Hay **41 condiciones sin equivalente** en INVENT y **2 bienes vigentes con fecha de baja**.
- No existe categoría operativa.
- Hay mojibake por normalizar.

Todo esto es **corregible antes de importar**, mediante decisiones del usuario y reglas explícitas, sin inventar datos.
