import 'dart:typed_data';

import '../../assets/asset_repository.dart';

/// Datos de la etiqueta: los MISMOS campos y textos por defecto que `app/Views/assets/label.php` (la web no cambia).
///
/// | Web (label.php)                                   | Aquí              |
/// |---------------------------------------------------|-------------------|
/// | custom_code                                       | [code] (y el QR)  |
/// | office_name ?? 'Sin Asignar'                      | [office]          |
/// | type ?? 'Sin Denominación'                        | [denomination]    |
/// | (brand ?? 'S/M') . ' - ' . (model ?? 'S/M')       | [brandModel]      |
/// | !empty(serial_number) ? serial_number : 'S/N'     | [serial]          |
/// | AÑO: (int)$year (año de la campaña)               | [year]            |
/// | F. Reg: d/m/Y de entry_date, o la fecha actual    | [registeredOn]    |
/// | (sólo en la etiqueta móvil) ESTADO: …             | [condition]       |
class LabelData {
  const LabelData({
    required this.code,
    required this.office,
    required this.denomination,
    required this.brandModel,
    required this.serial,
    required this.year,
    required this.registeredOn,
    required this.condition,
  });

  /// Texto cuando el bien no tiene un estado oficial conocido. No se deduce ni se inventa otro.
  static const String conditionUnavailable = 'NO DISPONIBLE';

  final String code;
  final String office;
  final String denomination;
  final String brandModel;
  final String serial;
  final int year;
  final String registeredOn;

  /// Estado del bien con su texto oficial: BUEN ESTADO, REGULAR, PARA REPARACION, MAL ESTADO o PARA BAJA
  /// (o [conditionUnavailable]).
  final String condition;

  /// Contenido del QR: el código patrimonial tal cual (`QrService::content`).
  String get qrContent => code;

  /// [conditions]: el catálogo `cat_conditions` descargado del servidor (= `Asset::CONDITION_OPTIONS`: valor → texto).
  static LabelData fromAsset(AssetDetail a, {required int year, required List<Map<String, Object?>> conditions, DateTime? today}) {
    final row = a.row;
    final serial = row['serial_number'] as String?;
    return LabelData(
      code: a.customCode ?? '',
      office: (row['office_name'] as String?) ?? 'Sin Asignar',
      denomination: a.type ?? 'Sin Denominación',
      brandModel: '${(row['brand'] as String?) ?? 'S/M'} - ${(row['model'] as String?) ?? 'S/M'}',
      // empty() de PHP: null, '' y '0' son «vacíos»
      serial: (serial == null || serial.isEmpty || serial == '0') ? 'S/N' : serial,
      year: year,
      registeredOn: formatRegistered(row['entry_date'] as String?, today ?? DateTime.now()),
      condition: conditionText(a.assetStatus, conditions),
    );
  }

  /// Texto oficial del estado `assets.asset_status` (estado físico del bien; no es la sincronización, la verificación,
  /// la asignación ni la baja administrativa). Se toma tal cual del catálogo; si el bien no tiene estado o su valor no
  /// está en el catálogo oficial, «NO DISPONIBLE».
  static String conditionText(String? value, List<Map<String, Object?>> conditions) {
    if (value == null || value.trim().isEmpty) {
      return conditionUnavailable;
    }
    for (final c in conditions) {
      if (c['value'] == value && c['label'] is String && (c['label'] as String).trim().isNotEmpty) {
        return c['label'] as String;
      }
    }
    return conditionUnavailable;
  }

  /// d/m/Y como `date('d/m/Y', strtotime(entry_date))`; sin fecha válida, la de hoy (igual que la web).
  static String formatRegistered(String? entryDate, DateTime today) {
    final parsed = entryDate == null || entryDate.length < 10 ? null : DateTime.tryParse(entryDate.substring(0, 10));
    final d = parsed ?? today;
    String two(int v) => v.toString().padLeft(2, '0');
    return '${two(d.day)}/${two(d.month)}/${d.year}';
  }
}

/// Imagen de 1 bit (1 = punto negro), filas empaquetadas de izquierda a derecha, bit más significativo primero.
class MonoBitmap {
  MonoBitmap(this.width, this.height) : bytes = Uint8List(((width + 7) >> 3) * height);

  final int width;
  final int height;
  final Uint8List bytes;

  int get rowBytes => (width + 7) >> 3;

  bool get(int x, int y) => (bytes[y * rowBytes + (x >> 3)] & (0x80 >> (x & 7))) != 0;

  void set(int x, int y, bool black) {
    final i = y * rowBytes + (x >> 3);
    final mask = 0x80 >> (x & 7);
    bytes[i] = black ? bytes[i] | mask : bytes[i] & ~mask;
  }

  int countBlack({int x0 = 0, int y0 = 0, int? x1, int? y1}) {
    var n = 0;
    for (var y = y0; y < (y1 ?? height); y++) {
      for (var x = x0; x < (x1 ?? width); x++) {
        if (get(x, y)) {
          n++;
        }
      }
    }
    return n;
  }

  /// RGBA (negro/blanco) para mostrar la vista previa exactamente como se enviará.
  Uint8List toRgba() {
    final out = Uint8List(width * height * 4);
    for (var y = 0; y < height; y++) {
      for (var x = 0; x < width; x++) {
        final v = get(x, y) ? 0 : 255;
        final o = (y * width + x) * 4;
        out[o] = v;
        out[o + 1] = v;
        out[o + 2] = v;
        out[o + 3] = 255;
      }
    }
    return out;
  }
}
