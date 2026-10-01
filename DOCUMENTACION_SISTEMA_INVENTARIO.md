# MANUAL INTEGRAL DE FUNCIONAMIENTO Y ARQUITECTURA
## Sistema de Control Patrimonial y Toma de Inventario Físico
### Empresa Prestadora de Servicios de Saneamiento Rioja Sociedad Anónima (EPS RIOJA S.A.)

---

## 1. INTRODUCCIÓN Y PROPÓSITO DEL SISTEMA

El **Sistema de Control Patrimonial de EPS RIOJA S.A.** es una plataforma web desarrollada a medida para la administración, valorización contable, control físico, regulación tarifaria (SUNASS) y auditoría multianual de los bienes muebles e inmuebles institucionales.

El sistema resuelve dos necesidades operativas fundamentales:
1. **El Catálogo y Padrón Permanente de Activos:** Mantenimiento de la ficha técnica oficial de cada bien, su valorización en libros, cálculo de depreciaciones acumuladas, clasificación contable y normativa regulatoria.
2. **La Toma de Inventario Físico Anual:** Gestión de campañas por año fiscal (ej. 2026, 2027) para el barrido en campo mediante escaneo de códigos QR, impresión térmica individual de stickers (1 a 1) y conciliación patrimonial exigida por los órganos de control y directivas de la DGA / SBN.

---

## 2. ARQUITECTURA Y TECNOLOGÍAS

* **Lenguaje Backend:** PHP 8.x nativo implementando arquitectura limpia **MVC (Modelo - Vista - Controlador)**.
* **Gestor de Base de Datos:** MySQL / MariaDB con motor InnoDB y cotejamiento UTF-8.
* **Frontend y UI:** Vanilla CSS + Bootstrap 5 (tema empresarial Flexy UI), FontAwesome 6 y DataTables Server-Side Processing para soportar grandes volúmenes de activos sin lentitud.
* **Motor de Documentos Oficiales:** **FPDF 1.86** con generación binaria de alta fidelidad para expedientes de 2 páginas con QR vectorial embebido.
* **Lectura en Campo:** Soporte nativo para lectores láser USB/Bluetooth y biblioteca `html5-qrcode` para lectura mediante cámaras web o smartphones.
* **Seguridad:** Autenticación por sesiones PHP protegidas, mitigación de CSRF con tokens criptográficos por petición, control de acceso basado en roles (RBAC) y bitácora de auditoría en base de datos (`audit_logs`).

---

## 3. MÓDULOS DEL SISTEMA Y FLUJOS OPERATIVOS

### 3.1. Módulo de Bienes Patrimoniales (`/bienes`)
Es el registro central de todos los activos de la empresa.

#### Funcionalidades Principales:
1. **Listado General con Server-Side Processing:**
   * Carga paginada instantánea.
   * Filtros dinámicos por grupo, subgrupo, estado de conservación, oficina y custodio.
   * Acciones rápidas por fila: Ver Ficha Técnica, Imprimir Etiqueta Térmica, Generar Expediente PDF, Editar y Baja Patrimonial.
2. **Registro y Edición Multicriterio (Modal Asistido):**
   * **Pestaña Técnica:** Código patrimonial, código anterior, número correlativo, grupo, subgrupo, marca, modelo, número de serie, estado de conservación (*Bueno, Regular, Malo*).
   * **Pestaña Ubicación y Custodia:** Asignación a Servidor Público (Custodio con DNI, cargo institucional y contacto), Local/Sede física con dirección, Unidad Orgánica/Oficina y Fuente de Financiamiento.
   * **Pestaña Contabilidad y Valores:** Centro de costos, cuenta contable del activo (Cta 33), clase contable, costo histórico de adquisición, mejoras, valor en libros, valor residual y cálculo de valor neto en S/.
   * **Pestaña Depreciación:** Vida útil en años, porcentaje anual, centro de costos de depreciación, cuenta 39 (Depreciación Acumulada), cuenta 68 (Gasto por Depreciación), acumulados previos y fecha de último cálculo.
   * **Pestaña SUNASS y Regulatorio:** Clase de activo según SUNASS, tipo de servicio prestado (agua potable / alcantarillado), modalidad de origen, tipo regulatorio y código SNT.
   * **Pestaña Ingreso y Bajas:** Fechas de adquisición, ingreso y entrega, documento sustentatorio (orden de compra, acta, factura), y en caso de retiro, la causal legal de baja con su resolución.
   * **Pestaña Multimedia:** Fotografía principal del bien y fotos de soporte complementarias.

---

### 3.2. Expediente Institucional en PDF (Ficha Técnica Oficial de 2 Páginas)
Ubicación: `/bienes/ficha/{id}`

Se genera automáticamente un documento formal con validez administrativa y legal:
* **Página 1:**
  * **Cabecera Institucional:** Isotipo oficial de EPS RIOJA S.A., denominación del expediente y **Código QR de Alta Densidad**.
  * **Sección 1 (Identificación):** Fotografía principal integrada, denominación, código único, correlativo y catálogo.
  * **Sección 2 (Especificaciones Técnicas):** Marca, modelo, serie, estado físico, características particulares y observaciones.
  * **Sección 3 (Custodia y Ubicación):** Datos completos del custodio (DNI, cargo), oficina, sede y dirección física.
  * **Sección 4 (Marco Regulatorio SUNASS):** Tipología, modalidad de origen y servicio.
* **Página 2:**
  * **Sección 5 (Valores Contables):** Tabla de valores en Soles (Histórico, Mejoras, Libros, Residual, Neto).
  * **Sección 6 (Depreciación):** Vida útil, cuentas contables 39 y 68, acumulados.
  * **Sección 7 (Movimiento de Ingreso):** Fechas, tipo y documentos de origen.
  * **Sección 8 (Situación Patrimonial):** Estado activo o resolución de baja con causal.
  * **Sección 9 (Declaración Jurada de Custodia):** Compromiso legal del servidor de cuidar el activo bajo apercibimiento.
  * **Sección 10 (Bloque de Firmas):** Espacios oficiales para firma del Custodio Responsable y del Jefe de Control Patrimonial.

---

### 3.3. Impresión de Etiquetas Térmicas Individuales (Formato 1x1)
Ubicación: `/bienes/etiqueta/{id}?print=true&year={año}`

Diseñado específicamente para **impresoras térmicas de rollos adhesivos** (Zebra, Xprinter, TSC, Brother, etc.):
* **Tamaño exacto:** Formato estándar de `80mm x 50mm` con `@page { margin: 0; }` para evitar márgenes o saltos de hoja A4.
* **Contraste 100% térmico:** Tipografía en negro puro (#000) de alto contraste sin grises ni colores que provoquen pérdida de nitidez en cabezales térmicos.
* **Distribución de la etiqueta:**
  * **Lado Izquierdo:** Logo EPS RIOJA, código patrimonial en tamaño gigante, denominación, oficina, marca, modelo y serie.
  * **Lado Derecho:** Badge con el **AÑO DE INVENTARIO** (ej. `AÑO: 2026`), código QR de lectura rápida y fecha de registro.
* **Corte Instantáneo:** Al abrir la etiqueta con el parámetro `?print=true`, el navegador abre directamente el cuadro de impresión de la térmica y cierra la pestaña al concluir la orden.
* **Garantía Total de Código QR (Generación On-the-Fly):** Si el bien proviene de una importación masiva en Excel o aún no tenía código QR generado, el sistema genera de forma transparente el archivo físico PNG del QR, lo guarda en `public/assets/uploads/qrs/`, actualiza la base de datos y renderiza el código con nitidez perfecta. La etiqueta nunca saldrá sin QR ni con leyendas vacías.

---

### 3.4. Módulo de Toma de Inventario Físico Anual (`/inventario`)
Este módulo es el núcleo para las campañas anuales de verificación física en campo.

#### Concepto y Funcionamiento por Año Fiscal:
* **Campañas por Año (`inventory_campaigns`):**
  * Cada año (ej. 2026, 2027) tiene su propia campaña institucional.
  * Al iniciar un año, el padrón completo de bienes activos figura en estado: <span style="color:#b45309; font-weight:bold;">Pendiente de Verificación</span>.
* **El Flujo de Trabajo en Campo (Oficina por Oficina):**

* **Diseño Ejecutivo por Pestañas (Sin pantalla dividida):**
  * **Pestaña 1 (Toma de Inventario en Campo):** Área de trabajo a ancho completo, sin distracciones, orientada a la máxima velocidad operativa del verificador.
  * **Pestaña 2 (Padrón General y Avance de Campaña):** Tabla completa con DataTables a pantalla completa, con filtros avanzados por oficina, custodio y estado de verificación.

#### El Flujo de Trabajo en Campo (Oficina por Oficina):

```
┌────────────────────────────────────────────────────────────────────────┐
│                   BIEN FÍSICO EN LA OFICINA                            │
└───────────────────────────────────┬────────────────────────────────────┘
                                    │
                      ¿Tiene su etiqueta QR pegada?
                       /                        \
                    [ NO ]                    [ SÍ ]
                      │                          │
          1. Escribir nombre en buscador    1. Escanear QR con lector
             o clic "Buscar en Catálogo"       o cámara web/celular
          2. Clic "Seleccionar Bien"        2. El sistema carga el bien
                      │                          │
                      └────────────┬─────────────┘
                                   ▼
          ┌─────────────────────────────────────────────────┐
          │     CONSTATACIÓN FÍSICA Y ACTUALIZACIÓN EN ACTO  │
          │  • Tomar o subir foto física del bien en campo  │
          │  • ¿Fue trasladado? Cambiar Oficina y Custodio │
          │  • Seleccionar Estado (Bueno, Regular, Malo...) │
          │  • Redactar Observaciones de inspección         │
          └────────────────────────┬────────────────────────┘
                                   ▼
          3. Clic: [ Confirmar como Inventariado 2026 ]
                                   │
                                   ▼
          ┌─────────────────────────────────────────────────┐
          │  SISTEMA REGISTRA, ACTUALIZA Y GENERA EL QR     │
          │  Ventana de diálogo emergente pregunta:         │
          │  "¿Desea imprimir la etiqueta térmica con QR?"  │
          └───────────────┬─────────────────┬───────────────┘
                          │                 │
                 [ SÍ, IMPRIMIR ]   [ SIGUIENTE BIEN ]
                          │                 │
         • Abre la etiqueta térmica   • Limpia la estación
           (80x50mm) con su QR nuevo.   y enfoca el buscador.
         • Pega el sticker en el bien.
                          │
                          ▼
            ¡BIEN INVENTARIADO Y ETIQUETADO!
```

* **Captura de Fotografía en Campo:**
  * Soporte para dispositivos móviles / tablets: abre directamente la cámara trasera del dispositivo mediante `capture="environment"`.
  * Soporte para laptops / PCs con webcam: ventana modal interactiva para encuadrar y capturar la imagen en el acto.
  * Previsualización instantánea antes de guardar, con opción de deshacer si la foto no quedó nítida.

* **Reasignación Dinámica de Custodia y Ubicación:**
  * Si el bien fue movido de oficina o transferido a otro colaborador, el inspector simplemente elige la nueva **Oficina** y el nuevo **Custodio** en los selectores desplegables de la misma ficha. Al confirmar el inventario, el bien queda automáticamente actualizado en el padrón institucional.

* **Generación del QR bajo Demanda y Pregunta de Impresión:**
  * Al hacer clic en **"Confirmar como Inventariado"**, el sistema genera el código QR físico, lo enlaza en la base de datos y de inmediato muestra un cuadro emergente ofreciendo imprimir la etiqueta térmica (1x1). Al presionar *"Sí, Imprimir Etiqueta"*, la orden se envía directamente a la impresora térmica de stickers adhesivos.

* **Al Año Siguiente (Ej. 2027):**
  * Ya no se gasta papel ni se vuelven a generar etiquetas para los bienes inventariados.
  * El verificador solo apunta su celular o pistola lectora al código QR que ya está pegado en el bien.
  * El sistema muestra los datos y el inspector confirma con un solo clic: **"✓ Confirmar como Inventariado 2027"**.
  * Si la etiqueta se rompió o desgastó, pulsa el botón **"Imprimir Etiqueta (1x1)"** y la repone al segundo.

* **Historial Multianual:**
  Cada activo almacena su trazabilidad histórica de todas las campañas en las que ha participado:
  * *Inventariado en 2025: Estado Bueno | Verificado por: Administrador General*
  * *Inventariado en 2026: Estado Bueno | Verificado por: Comisión de Inventario*

* **Indicadores y Conciliación en Vivo:**
  * Barra de progreso en tiempo real (% de bienes inventariados vs. pendientes).
  * Pestañas de filtrado: **Todos**, **Inventariados**, **Pendientes** y **Faltantes / Observados**.
  * Filtros cruzados por Unidad Orgánica y Servidor Custodio.

---

### 3.5. Catálogos Contables, Normativos y de Configuración
El sistema cuenta con módulos dedicados para la normalización de datos:
1. **Centros de Costo (`/cost-centers`):** Códigos y denominaciones presupuestales.
2. **Cuentas del Activo (`/asset-accounts`):** Cuentas 33 del Plan Contable General Empresarial adaptado al sector saneamiento.
3. **Clases SUNASS (`/sunass-classes`):** Agrupación regulatoria para reportes tarifarios a la Superintendencia Nacional de Servicios de Saneamiento.
4. **Causales de Baja (`/discharge-reasons`):** Catálogo de causales legales (obsolescencia técnica, estado de chatarra, pérdida, excedencia, transferencia).
5. **Responsables (`/responsibles`):** Padrón de servidores públicos de la empresa con DNI y cargo.
6. **Oficinas (`/offices`):** Estructura orgánica (Gerencias, Divisiones, Sucursales).
7. **Sedes / Locales (`/locations`):** Ubicaciones físicas (Planta de Tratamiento, Sede Principal, Sucursal Rioja, etc.).
8. **Fuentes de Financiamiento (`/funding-sources`):** Recursos directamente recaudados, endeudamiento, transferencias.

---

### 3.6. Seguridad, Roles y Auditoría
* **Roles y Permisos (`/roles`):** Permite configurar privilegios por rol (Administrador, Jefe de Patrimonio, Miembro de Comisión de Inventario, Consultor).
* **Usuarios (`/users`):** Cuentas de acceso con contraseñas encriptadas mediante `password_hash` (Bcrypt) y avatar SVG local de cero dependencia externa.
* **Auditoría Global (`audit_logs`):** Cada acción de creación, modificación, baja, verificación física o reimpresión registra fecha, hora, usuario responsable, dirección IP y detalle del cambio.

---

## 4. BASE DE DATOS: ESTRUCTURA PRINCIPAL

```mermaid
erDiagram
    inventory_campaigns ||--o{ inventory_verifications : contiene
    assets ||--o{ inventory_verifications : registra_en
    assets ||--o{ asset_photos : tiene
    offices ||--o{ assets : ubica
    responsibles ||--o{ assets : custodia
    groups ||--o{ subgroups : subdivide
    subgroups ||--o{ assets : clasifica
    users ||--o{ inventory_verifications : verifica
    users ||--o{ audit_logs : ejecuta
```

### Tablas Principales:
* `assets`: Padrón maestro de bienes patrimoniales, costos, depreciaciones y parámetros SUNASS.
* `inventory_campaigns`: Campañas de inventario por año fiscal con fechas y estado (*OPEN / CLOSED*).
* `inventory_verifications`: Detalle físico constatado por bien en cada campaña (*found, asset_status, verified_at, observations*).
* `responsibles`: Servidores públicos que ostentan la custodia física de los bienes.
* `offices` & `locations`: Unidades orgánicas y dependencias físicas de EPS RIOJA.
* `audit_logs`: Trazabilidad integral de operaciones en el sistema.

---

## 5. GUÍA RÁPIDA: CÓMO EJECUTAR UNA CAMPAÑA DE INVENTARIO ANUAL

### Paso 1: Apertura del Año Fiscal
1. Ingrese al menú lateral **"Toma de Inventario"** (`/inventario`).
2. En la parte superior derecha, pulse el botón **"Nuevo Año"**.
3. Ingrese el año (ej. `2026` o `2027`), nombre de la campaña y fecha de inicio.
4. Pulse **"Crear Campaña"**. El sistema seleccionará el nuevo año y pondrá el 100% de los bienes en estado **"Pendiente"**.

### Paso 2: Constatación Física en Oficinas
1. La comisión de inventario se traslada a la oficina con su laptop/tablet/smartphone y su impresora térmica portátil conectada.
2. Si el bien **ya cuenta con etiqueta QR**:
   * Encienda la cámara o use la pistola lectora y escanee el código QR.
   * La pantalla cargará automáticamente los datos del bien.
   * Seleccione el estado físico verificado (*Bueno, Regular, Malo*).
   * Pulse el botón verde: **"Confirmar como Inventariado [Año]"**.
3. Si el bien **es nuevo o no tiene etiqueta**:
   * Escriba el código patrimonial en el buscador.
   * Pulse el botón **"Imprimir Etiqueta Térmica (1x1)"**.
   * La impresora expulsará el sticker en 1 segundo. Péguelo en el bien.
   * Pulse **"Confirmar como Inventariado [Año]"**.

### Paso 3: Seguimiento y Cierre
1. En la tabla derecha de la pantalla observe la barra de progreso y filtre por **"Pendientes"** o **"Faltantes"** para ubicar los activos que aún no han sido inspeccionados.
2. Finalizada la inspección general de todas las áreas, genere el informe de conciliación para elevar a Gerencia General y Órganos de Control.

---
*Manual Institucional desarrollado para la Empresa Prestadora de Servicios de Saneamiento Rioja S.A. (EPS RIOJA S.A.) - Gestión Patrimonial y Control de Activos.*
