import 'dart:convert';
import 'dart:io';

import 'package:path/path.dart' as p;

/// Lenguaje de comandos de la impresora. No se detecta solo: lo indica quien configura, según el manual del modelo.
/// Si no se indica, la app NO envía comandos (un protocolo equivocado imprime basura o nada).
enum PrinterProtocol {
  tspl('TSPL', 'TSPL / TSPL2 (TSC, Xprinter de etiquetas y compatibles)'),
  zpl('ZPL', 'ZPL II (Zebra y compatibles)'),
  escpos('ESC/POS', 'ESC/POS de imagen raster (GS v 0)');

  const PrinterProtocol(this.label, this.description);
  final String label;
  final String description;

  /// Modos de papel que el protocolo puede declarar con comandos estándar. ESC/POS no tiene comandos estándar de
  /// etiquetas (separación o marca negra): sólo papel continuo.
  List<PaperMode> get paperModes => switch (this) {
        PrinterProtocol.escpos => const [PaperMode.continuous],
        _ => PaperMode.values,
      };

  static PrinterProtocol? byName(String? name) {
    for (final p in values) {
      if (p.name == name) {
        return p;
      }
    }
    return null;
  }
}

/// Tipo de consumible. El tamaño del CONTENIDO (46 × 48 mm) no depende de esto: sólo cambia cómo avanza el papel.
enum PaperMode {
  continuous('Rollo continuo', 'Sin separación: el papel avanza sólo lo que mide el contenido más el avance final'),
  gap('Etiquetas con separación', 'Etiquetas troqueladas: la impresora detecta el espacio entre etiquetas'),
  blackMark('Etiquetas con marca negra', 'La impresora detecta una marca negra al dorso del papel');

  const PaperMode(this.label, this.description);
  final String label;
  final String description;

  static PaperMode byName(String? name) => values.firstWhere((m) => m.name == name, orElse: () => PaperMode.continuous);
}

/// Medidas que exige la etiqueta institucional (diseño §11.2 y §13).
abstract final class LabelSpec {
  /// 46 × 48 mm (ancho × alto). Antes 48 × 48: el ancho útil del cabezal de la impresora de prueba (rollo de 58 mm = 384
  /// puntos a 8/mm); con 50 mm el borde derecho se cortaba (decisión del usuario, 2026-10-09). Con la Advance ADV-9013N
  /// (ZPL), papel de 53 mm y etiqueta adhesiva de 50 mm, el dibujo de 48 mm se salía unos 3 mm por la derecha: el
  /// usuario fijó 46 mm de ancho y 48 de alto (2026-11-10).
  static const double widthMm = 46;
  static const double heightMm = 48;

  /// «46 × 48 mm» y «46 mm» para los textos de la app.
  static String get sizeText => '${formatMm(widthMm)} × ${formatMm(heightMm)} mm';
  static String get widthText => '${formatMm(widthMm)} mm';

  /// Resoluciones admitidas: el dibujo se hace a la resolución real, sin escalar.
  static const List<int> dpis = [203, 300];

  /// Puntos por mm reales del cabezal. Los equipos «203 dpi» tienen 8 puntos/mm exactos (203,2 dpi: un cabezal de
  /// 48 mm = 384 puntos); los de 300 dpi, 300 / 25,4 = 11,81 puntos/mm.
  static double dotsPerMm(int dpi) => dpi == 203 ? 8.0 : dpi / 25.4;

  /// mm → puntos de la impresora, SIN pasarse: floor(mm × puntos/mm). 48 mm = 384 puntos a 203 dpi (48,00 mm) y 566 a
  /// 300 dpi (47,92 mm). Un punto de la imagen = un punto físico del cabezal (ningún comando reescala).
  static int dots(double mm, int dpi) => (mm * dotsPerMm(dpi) + 1e-9).floor();

  static double mm(int dots, int dpi) => dots / dotsPerMm(dpi);
}

/// Impresora elegida y su perfil. Datos NO sensibles (nombre y dirección Bluetooth del equipo, protocolo y medidas):
/// se guardan en un archivo local, sin tablas nuevas y fuera del almacén seguro.
///
/// Todos los valores del perfil son CONFIGURADOS a mano (la app no puede leerlos del equipo). [verified] indica que
/// quien configura midió la etiqueta de prueba impresa con estos mismos valores; cualquier cambio lo anula.
class PrinterConfig {
  const PrinterConfig({
    required this.address,
    required this.name,
    this.protocol,
    this.dpi = 203,
    this.printWidthMm,
    this.paperMode = PaperMode.continuous,
    this.labelHeightMm,
    this.gapMm,
    this.feedMm = 0,
    this.verified = false,
  });

  /// Dirección Bluetooth (MAC) del equipo emparejado.
  final String address;
  final String name;
  final PrinterProtocol? protocol;
  final int dpi;

  /// Ancho útil del CABEZAL según la ficha técnica (no el ancho del rollo). Null: no informado.
  final double? printWidthMm;

  final PaperMode paperMode;

  /// Alto de cada etiqueta del rollo (paso), sólo con separación o marca. Sin valor por defecto: lo da el consumible.
  final double? labelHeightMm;

  /// Separación entre etiquetas o alto de la marca negra. Sin valor por defecto: lo da el consumible.
  final double? gapMm;

  /// Avance adicional tras el contenido, sólo en rollo continuo (para cortar a mano). 0 = no se avanza nada extra.
  final double feedMm;

  /// La etiqueta de prueba se midió con estos valores (46 × 48 mm).
  final bool verified;

  double get dotsPerMm => LabelSpec.dotsPerMm(dpi);

  /// Puntos del contenido de la etiqueta (ancho y alto) a esta resolución.
  int get labelDots => LabelSpec.dots(LabelSpec.widthMm, dpi);
  int get labelHeightDots => LabelSpec.dots(LabelSpec.heightMm, dpi);

  /// Puntos útiles del cabezal según el ancho configurado.
  int? get printableDots => printWidthMm == null ? null : LabelSpec.dots(printWidthMm!, dpi);

  /// Papel que debería consumir una etiqueta, según el modo (sin contar los márgenes mecánicos del equipo).
  double? get expectedPaperMm => switch (paperMode) {
        PaperMode.continuous => LabelSpec.mm(labelHeightDots, dpi) + feedMm,
        _ => labelHeightMm == null || gapMm == null ? null : labelHeightMm! + gapMm!,
      };

  /// Motivo por el que este perfil no puede imprimir la etiqueta completa, o null si está completo.
  String? get profileProblem {
    final proto = protocol;
    if (proto == null) {
      return 'Indique el protocolo de la impresora (según su manual). Sin protocolo no se envía nada.';
    }
    if (!LabelSpec.dpis.contains(dpi)) {
      return 'Resolución no admitida ($dpi dpi).';
    }
    final width = printWidthMm;
    if (width == null) {
      return 'Indique el ancho útil del cabezal (ficha técnica; no es el ancho del rollo).';
    }
    if (width < LabelSpec.widthMm || printableDots! < labelDots) {
      return 'El ancho útil (${formatMm(width)} mm = $printableDots puntos) es menor que los ${LabelSpec.widthText} de la etiqueta '
          '($labelDots puntos): este equipo no puede imprimirla completa (no se recorta ni se escala).';
    }
    if (!proto.paperModes.contains(paperMode)) {
      return '${proto.label} no tiene comandos estándar para «${paperMode.label}». Use rollo continuo o un equipo TSPL/ZPL.';
    }
    if (paperMode == PaperMode.continuous) {
      if (feedMm < 0 || feedMm > 100) {
        return 'Avance final no válido.';
      }
      return null;
    }
    final h = labelHeightMm;
    if (h == null || gapMm == null) {
      return 'Indique el alto de la etiqueta y la ${paperMode == PaperMode.gap ? 'separación' : 'altura de la marca'} '
          'del rollo (medidas del consumible).';
    }
    if (h < LabelSpec.heightMm) {
      return 'La etiqueta del rollo (${formatMm(h)} mm) es más corta que el contenido de ${formatMm(LabelSpec.heightMm)} mm de alto.';
    }
    return null;
  }

  /// Copia con cambios. Si cambia algo que afecta al tamaño o al avance, la verificación se anula.
  PrinterConfig copyWith({
    String? name,
    PrinterProtocol? protocol,
    int? dpi,
    double? printWidthMm,
    PaperMode? paperMode,
    double? labelHeightMm,
    double? gapMm,
    double? feedMm,
    bool? verified,
  }) {
    final next = PrinterConfig(
      address: address,
      name: name ?? this.name,
      protocol: protocol ?? this.protocol,
      dpi: dpi ?? this.dpi,
      printWidthMm: printWidthMm ?? this.printWidthMm,
      paperMode: paperMode ?? this.paperMode,
      labelHeightMm: labelHeightMm ?? this.labelHeightMm,
      gapMm: gapMm ?? this.gapMm,
      feedMm: feedMm ?? this.feedMm,
      verified: false,
    );
    return next.withVerified(verified ?? (this.verified && next.sameMeasures(this)));
  }

  PrinterConfig withVerified(bool v) => PrinterConfig(
        address: address,
        name: name,
        protocol: protocol,
        dpi: dpi,
        printWidthMm: printWidthMm,
        paperMode: paperMode,
        labelHeightMm: labelHeightMm,
        gapMm: gapMm,
        feedMm: feedMm,
        verified: v,
      );

  /// Mismos valores de impresión (todo salvo nombre y verificación).
  bool sameMeasures(PrinterConfig o) =>
      address == o.address &&
      protocol == o.protocol &&
      dpi == o.dpi &&
      printWidthMm == o.printWidthMm &&
      paperMode == o.paperMode &&
      labelHeightMm == o.labelHeightMm &&
      gapMm == o.gapMm &&
      feedMm == o.feedMm;

  Map<String, Object?> toJson() => {
        'address': address,
        'name': name,
        'protocol': protocol?.name,
        'dpi': dpi,
        'print_width_mm': printWidthMm,
        'paper_mode': paperMode.name,
        'label_height_mm': labelHeightMm,
        'gap_mm': gapMm,
        'feed_mm': feedMm,
        'verified': verified,
        'label_size': LabelSpec.sizeText,
      };

  /// Un archivo anterior (sin `paper_mode`) se lee como rollo continuo y SIN verificar; su `gap_mm` (antes 2 mm por
  /// defecto, sin sustento) se descarta.
  static PrinterConfig? fromJson(Object? json) {
    if (json is! Map || json['address'] is! String || (json['address'] as String).isEmpty) {
      return null;
    }
    final legacy = !json.containsKey('paper_mode');
    return PrinterConfig(
      address: json['address'] as String,
      name: (json['name'] as String?) ?? json['address'] as String,
      protocol: PrinterProtocol.byName(json['protocol'] as String?),
      dpi: (json['dpi'] as num?)?.toInt() ?? 203,
      printWidthMm: (json['print_width_mm'] as num?)?.toDouble(),
      paperMode: PaperMode.byName(json['paper_mode'] as String?),
      labelHeightMm: legacy ? null : (json['label_height_mm'] as num?)?.toDouble(),
      gapMm: legacy ? null : (json['gap_mm'] as num?)?.toDouble(),
      feedMm: (json['feed_mm'] as num?)?.toDouble() ?? 0,
      // La verificación vale sólo para el tamaño de etiqueta con que se midió (antes 48 × 48: hay que volver a medir)
      verified: json['verified'] == true && json['label_size'] == LabelSpec.sizeText,
    );
  }
}

/// Milímetros sin decimales innecesarios y con coma decimal (54 · 2,5).
String formatMm(double v) => (v == v.roundToDouble() ? v.toStringAsFixed(0) : v.toStringAsFixed(1)).replaceAll('.', ',');

/// Persistencia de la impresora predeterminada.
abstract class PrinterSettingsStore {
  Future<PrinterConfig?> load();
  Future<void> save(PrinterConfig config);
  Future<void> clear();
}

/// Archivo `printer_settings.json` en la carpeta de datos de la app. Un archivo dañado se trata como «sin impresora».
class FilePrinterSettingsStore implements PrinterSettingsStore {
  FilePrinterSettingsStore(this.directory, {this.fileName = 'printer_settings.json'});

  final Future<String> Function() directory;
  final String fileName;

  Future<File> get _file async => File(p.join(await directory(), fileName));

  @override
  Future<PrinterConfig?> load() async {
    final f = await _file;
    if (!f.existsSync()) {
      return null;
    }
    try {
      return PrinterConfig.fromJson(jsonDecode(await f.readAsString()));
    } on FormatException {
      return null;
    }
  }

  @override
  Future<void> save(PrinterConfig config) async {
    final f = await _file;
    await f.parent.create(recursive: true);
    // Escritura atómica: primero un temporal y luego el reemplazo.
    final tmp = File('${f.path}.tmp');
    await tmp.writeAsString(jsonEncode(config.toJson()), flush: true);
    await tmp.rename(f.path);
  }

  @override
  Future<void> clear() async {
    final f = await _file;
    if (f.existsSync()) {
      await f.delete();
    }
  }
}

class MemoryPrinterSettingsStore implements PrinterSettingsStore {
  MemoryPrinterSettingsStore([this.value]);
  PrinterConfig? value;

  @override
  Future<PrinterConfig?> load() async => value;

  @override
  Future<void> save(PrinterConfig config) async => value = config;

  @override
  Future<void> clear() async => value = null;
}
