import 'dart:convert';
import 'dart:typed_data';

import 'label/label_data.dart';
import 'printer_config.dart';

/// Estado que informó la impresora ANTES de imprimir (si su protocolo tiene consulta de estado y respondió).
class PrinterStatusReport {
  const PrinterStatusReport({required this.ready, this.problem});

  /// La impresora respondió sin errores.
  final bool ready;

  /// Motivo legible si informó un problema (sin papel, tapa abierta, en pausa…).
  final String? problem;
}

/// Traduce la imagen de 1 bit al lenguaje de la impresora. Todas envían la etiqueta como IMAGEN (diseño §12): así el
/// resultado es idéntico en cualquier protocolo y no depende de las fuentes internas del equipo.
///
/// Ningún adaptador declara confirmación de impresión: estos protocolos pueden informar el estado del equipo, pero no
/// que una etiqueta concreta salió. La app muestra «enviada», nunca «impresa», hasta validar un modelo físico.
abstract class PrinterProtocolAdapter {
  const PrinterProtocolAdapter();

  PrinterProtocol get protocol;

  /// Bytes del trabajo completo (una o más copias de la etiqueta).
  Uint8List buildJob(MonoBitmap label, PrinterConfig config, {int copies = 1});

  /// Consulta de estado del protocolo (o null si no tiene una fiable).
  Uint8List? get statusQuery;

  /// Interpreta la respuesta a [statusQuery]. Null si la respuesta no se reconoce (no se asume nada).
  PrinterStatusReport? parseStatus(Uint8List response);

  /// Confirmación de que la etiqueta salió físicamente. Ninguno la ofrece hoy (ver arriba).
  bool get confirmsPrinted => false;

  static PrinterProtocolAdapter forProtocol(PrinterProtocol p) => switch (p) {
        PrinterProtocol.tspl => const TsplAdapter(),
        PrinterProtocol.zpl => const ZplAdapter(),
        PrinterProtocol.escpos => const EscPosAdapter(),
      };
}

String _num(double v) {
  final s = v.toStringAsFixed(2);
  return s.contains('.') ? s.replaceFirst(RegExp(r'\.?0+$'), '') : s;
}

/// Medidas del trabajo, separadas: el CONTENIDO (la imagen de 1 bit, siempre 1 punto = 1 punto físico) y el PAPEL que
/// avanza (rollo continuo: contenido + avance final; etiquetas: el paso del rollo, que detecta la impresora).
class JobGeometry {
  JobGeometry(MonoBitmap label, PrinterConfig config)
      : contentWidthDots = label.width,
        contentHeightDots = label.height,
        feedDots = config.paperMode == PaperMode.continuous ? LabelSpec.dots(config.feedMm, config.dpi) : 0,
        labelHeightDots = config.paperMode == PaperMode.continuous ? null : LabelSpec.dots(config.labelHeightMm ?? 0, config.dpi);

  final int contentWidthDots;
  final int contentHeightDots;
  final int feedDots;
  final int? labelHeightDots;

  /// Puntos de papel por etiqueta en rollo continuo.
  int get continuousLengthDots => contentHeightDots + feedDots;
}

/// TSPL / TSPL2 (manual «TSPL/TSPL2 Programming Language», TSC). `BITMAP x,y,ancho_bytes,alto,modo,datos`: en TSPL un
/// bit 0 IMPRIME y un bit 1 queda en blanco, por eso se invierte la imagen.
class TsplAdapter extends PrinterProtocolAdapter {
  const TsplAdapter();

  @override
  PrinterProtocol get protocol => PrinterProtocol.tspl;

  @override
  Uint8List buildJob(MonoBitmap label, PrinterConfig config, {int copies = 1}) {
    final geo = JobGeometry(label, config);
    final widthMm = LabelSpec.mm(geo.contentWidthDots, config.dpi);
    // Rollo continuo: GAP 0,0 (sin detección) y largo = contenido + avance final. Etiquetas: el paso real del rollo con
    // GAP (separación) o BLINE (marca negra). Sin CUT ni SET CUTTER: no se corta.
    final media = switch (config.paperMode) {
      PaperMode.continuous => 'SIZE ${_num(widthMm)} mm,${_num(LabelSpec.mm(geo.continuousLengthDots, config.dpi))} mm\r\nGAP 0 mm,0 mm\r\n',
      PaperMode.gap => 'SIZE ${_num(widthMm)} mm,${_num(config.labelHeightMm!)} mm\r\nGAP ${_num(config.gapMm!)} mm,0 mm\r\n',
      PaperMode.blackMark => 'SIZE ${_num(widthMm)} mm,${_num(config.labelHeightMm!)} mm\r\nBLINE ${_num(config.gapMm!)} mm,0 mm\r\n',
    };
    final head = StringBuffer()
      ..write(media)
      ..write('DIRECTION 1\r\n')
      ..write('REFERENCE 0,0\r\n')
      ..write('CLS\r\n')
      ..write('BITMAP 0,0,${label.rowBytes},${label.height},0,');
    final data = Uint8List(label.bytes.length);
    for (var i = 0; i < data.length; i++) {
      data[i] = (~label.bytes[i]) & 0xFF;
    }
    // Los bits de relleno de cada fila (más allá del ancho) quedan en 1 = blanco
    final tail = '\r\nPRINT 1,$copies\r\n';
    return Uint8List.fromList([...ascii.encode(head.toString()), ...data, ...ascii.encode(tail)]);
  }

  /// `<ESC>!?`: un byte de estado (0 = normal).
  @override
  Uint8List? get statusQuery => Uint8List.fromList([0x1B, 0x21, 0x3F]);

  @override
  PrinterStatusReport? parseStatus(Uint8List response) {
    if (response.isEmpty) {
      return null;
    }
    final b = response.first;
    if (b & 0xDF == 0) {
      return const PrinterStatusReport(ready: true);   // 0x20 = imprimiendo otro trabajo: no es un error
    }
    final problems = <String>[
      if (b & 0x01 != 0) 'cabezal abierto',
      if (b & 0x02 != 0) 'atasco de papel',
      if (b & 0x04 != 0) 'sin papel',
      if (b & 0x08 != 0) 'sin cinta',
      if (b & 0x10 != 0) 'en pausa',
      if (b & 0x40 != 0) 'tapa abierta',
      if (b & 0x80 != 0) 'error de temperatura',
    ];
    return PrinterStatusReport(ready: false, problem: problems.join(', '));
  }
}

/// ZPL II (Zebra). `^GFA` con los datos en hexadecimal: bit 1 = punto negro.
class ZplAdapter extends PrinterProtocolAdapter {
  const ZplAdapter();

  @override
  PrinterProtocol get protocol => PrinterProtocol.zpl;

  @override
  Uint8List buildJob(MonoBitmap label, PrinterConfig config, {int copies = 1}) {
    final hex = StringBuffer();
    for (final b in label.bytes) {
      hex.write(b.toRadixString(16).padLeft(2, '0').toUpperCase());
    }
    final total = label.bytes.length;
    final geo = JobGeometry(label, config);
    // ^MNN continuo (largo = contenido + avance), ^MNY separación, ^MNM marca negra. Sin ^MMC (cortador).
    final media = switch (config.paperMode) {
      PaperMode.continuous => '^MNN^LL${geo.continuousLengthDots}',
      PaperMode.gap => '^MNY^LL${geo.labelHeightDots}',
      PaperMode.blackMark => '^MNM^LL${geo.labelHeightDots}',
    };
    final zpl = '^XA$media^PW${label.width}^LH0,0^FO0,0'
        '^GFA,$total,$total,${label.rowBytes},$hex^FS^PQ$copies^XZ';
    return Uint8List.fromList(ascii.encode(zpl));
  }

  /// `~HS`: estado del equipo (tres cadenas entre STX y ETX).
  @override
  Uint8List? get statusQuery => Uint8List.fromList(ascii.encode('~HS'));

  @override
  PrinterStatusReport? parseStatus(Uint8List response) {
    final text = latin1.decode(response, allowInvalid: true);
    final parts = RegExp('\x02([^\x03]*)\x03').allMatches(text).map((m) => m.group(1)!.split(',')).toList();
    if (parts.length < 2 || parts[0].length < 3 || parts[1].length < 4) {
      return null;
    }
    final problems = <String>[
      if (parts[0][1].trim() == '1') 'sin papel',
      if (parts[0][2].trim() == '1') 'en pausa',
      if (parts[1][2].trim() == '1') 'cabezal abierto',
      if (parts[1][3].trim() == '1') 'sin cinta',
    ];
    return problems.isEmpty ? const PrinterStatusReport(ready: true) : PrinterStatusReport(ready: false, problem: problems.join(', '));
  }
}

/// ESC/POS: `ESC @` y la imagen con `GS v 0` modo 0 (normal, sin doble ancho ni alto; bit 1 = punto negro). Sólo rollo
/// continuo: ESC/POS no tiene comandos estándar de etiquetas (separación o marca), ni de densidad o resolución.
class EscPosAdapter extends PrinterProtocolAdapter {
  const EscPosAdapter();

  @override
  PrinterProtocol get protocol => PrinterProtocol.escpos;

  @override
  Uint8List buildJob(MonoBitmap label, PrinterConfig config, {int copies = 1}) {
    final out = BytesBuilder();
    for (var i = 0; i < copies; i++) {
      out.add([0x1B, 0x40]);
      final w = label.rowBytes;
      final h = label.height;
      out.add([0x1D, 0x76, 0x30, 0x00, w & 0xFF, (w >> 8) & 0xFF, h & 0xFF, (h >> 8) & 0xFF]);
      out.add(label.bytes);
      // Avance final exacto en puntos: filas en blanco (ESC J / ESC d dependen de unidades propias del modelo).
      // Sin GS V (corte): estos equipos de rollo no lo necesitan.
      final feed = JobGeometry(label, config).feedDots;
      if (feed > 0) {
        out.add([0x1D, 0x76, 0x30, 0x00, w & 0xFF, (w >> 8) & 0xFF, feed & 0xFF, (feed >> 8) & 0xFF]);
        out.add(Uint8List(w * feed));
      }
    }
    return out.toBytes();
  }

  /// `DLE EOT 4`: sensor de papel.
  @override
  Uint8List? get statusQuery => Uint8List.fromList([0x10, 0x04, 0x04]);

  @override
  PrinterStatusReport? parseStatus(Uint8List response) {
    if (response.isEmpty) {
      return null;
    }
    final b = response.first;
    if (b & 0x93 != 0x12) {
      return null;   // los bits fijos de la respuesta no coinciden: no es una respuesta de estado
    }
    return (b & 0x60) == 0x60 ? const PrinterStatusReport(ready: false, problem: 'sin papel') : const PrinterStatusReport(ready: true);
  }
}
