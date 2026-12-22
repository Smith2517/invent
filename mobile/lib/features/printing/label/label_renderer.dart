import 'dart:math' as math;
import 'dart:typed_data';
import 'dart:ui' as ui;

import 'package:flutter/services.dart' show rootBundle;

import '../printer_config.dart';
import 'label_data.dart';
import 'qr_encoder.dart';

/// La etiqueta no se puede dibujar sin recortar algo que no se debe recortar (el código o el QR).
class LabelLayoutException implements Exception {
  const LabelLayoutException(this.message);
  final String message;

  @override
  String toString() => message;
}

/// Etiqueta lista para enviar: imagen de 1 bit a la resolución de la impresora y datos para comprobarla.
class RenderedLabel {
  const RenderedLabel({
    required this.bitmap,
    required this.dpi,
    required this.qrRect,
    required this.qrModules,
    required this.modulePx,
    required this.logoRect,
    required this.warnings,
    this.qrContent,
    this.regions = const {},
    this.data,
  });

  /// Datos con los que se dibujó (null en la etiqueta de prueba). La vista previa los muestra desde aquí: es
  /// exactamente lo que va en la imagen que se envía.
  final LabelData? data;

  final MonoBitmap bitmap;
  final int dpi;

  /// Zona del QR en puntos, incluida la zona de silencio (4 módulos por lado).
  final ui.Rect qrRect;

  /// Módulos por lado del QR, sin la zona de silencio (21 en la versión 1).
  final int qrModules;
  final int modulePx;
  final ui.Rect logoRect;

  /// Avisos (por ejemplo, denominación abreviada con «…» por falta de espacio).
  final List<String> warnings;
  final String? qrContent;

  /// Zona (en puntos) que ocupa cada elemento dibujado: logo, codigo, qr (con su recuadro), denominacion y estado.
  /// Sirve para comprobar que ninguno se superpone ni sale de la etiqueta.
  final Map<String, ui.Rect> regions;

  double get dotsPerMm => LabelSpec.dotsPerMm(dpi);
  double get widthMm => bitmap.width / dotsPerMm;
  double get heightMm => bitmap.height / dotsPerMm;
  double get moduleMm => modulePx / dotsPerMm;
}

/// Dibuja la etiqueta institucional de 46 × 48 mm (ancho × alto; adaptación de la web de 80 × 50; [LabelSpec]) como imagen de 1 bit
/// a la resolución real de la impresora, sin escalar y sin pasarse del tamaño: 368 × 384 puntos a 203 dpi (8 puntos/mm) y 543 × 566 a 300 dpi
/// ([LabelSpec.dots]). Cada punto de la imagen es un punto físico: ningún comando de impresión la reescala.
///
/// - QR: matriz idéntica a la web ([QrEncoder]), puntos enteros por módulo (≥ 0,5 mm), zona de silencio de 4 módulos
///   en blanco y recuadro FUERA de ella. Si no cabe con módulos enteros legibles, no se dibuja (no se deforma).
/// - Textos: los de la web. Si no caben, se reduce la letra hasta un mínimo y después se abrevia con «…»; el código
///   patrimonial nunca se abrevia.
/// - Logo: `public/assets/logo.png` (escala de grises) convertido a 1 bit con realce y tramado SÓLO en su recuadro,
///   sin umbral (un umbral pierde la cara y ennegrece el cuerpo: diseño §11.4). El archivo original no se modifica.
class LabelRenderer {
  LabelRenderer({Future<Uint8List> Function()? logoBytes}) : _logoBytes = logoBytes ?? _assetLogo;

  static const String logoAsset = 'assets/label/logo_etiqueta.png';

  /// Lado máximo del QR con su zona de silencio (mm) y módulo mínimo legible (mm).
  static const double maxQrMm = 18.5;
  static const double minModuleMm = 0.5;

  final Future<Uint8List> Function() _logoBytes;
  ui.Image? _logo;

  static Future<Uint8List> _assetLogo() async => (await rootBundle.load(logoAsset)).buffer.asUint8List();

  Future<ui.Image> _loadLogo() async {
    final cached = _logo;
    if (cached != null) {
      return cached;
    }
    final codec = await ui.instantiateImageCodec(await _logoBytes());
    return _logo = (await codec.getNextFrame()).image;
  }

  Future<RenderedLabel> render(LabelData data, {int dpi = 203}) async {
    if (data.code.trim().isEmpty) {
      throw const LabelLayoutException('El bien no tiene código patrimonial: no se puede generar el QR.');
    }
    final g = _Grid(dpi);
    final logo = await _loadLogo();
    final warnings = <String>[];

    // QR: puntos enteros por módulo
    final List<List<bool>> matrix;
    try {
      matrix = QrEncoder.matrix(data.qrContent);
    } on ArgumentError {
      throw const LabelLayoutException('El código es demasiado largo para un QR.');
    }
    final n = matrix.length;
    final total = n + 2 * QrEncoder.quietZone;
    final modulePx = (g.px(maxQrMm) / total).floor();
    if (modulePx < (minModuleMm * g.dpmm).ceil()) {
      throw LabelLayoutException('El código «${data.code}» necesita un QR de $n módulos: no cabe en ${LabelSpec.widthText} con módulos '
          'legibles (≥ $minModuleMm mm). No se reduce ni se deforma el QR.');
    }
    final qrPx = total * modulePx;

    final rec = ui.PictureRecorder();
    final c = ui.Canvas(rec);
    final black = ui.Paint()
      ..color = const ui.Color(0xFF000000)
      ..isAntiAlias = false;
    c.drawRect(ui.Rect.fromLTWH(0, 0, g.w.toDouble(), g.h.toDouble()), ui.Paint()..color = const ui.Color(0xFFFFFFFF));

    // Marco y franja izquierda (como la web)
    final border = math.max(2, g.ipx(0.6)).toDouble();
    c.drawRRect(
      ui.RRect.fromRectAndRadius(ui.Rect.fromLTWH(border / 2, border / 2, g.w - border, g.h - border), ui.Radius.circular(g.px(1.6))),
      ui.Paint()
        ..color = const ui.Color(0xFF000000)
        ..style = ui.PaintingStyle.stroke
        ..strokeWidth = border,
    );
    c.drawRect(ui.Rect.fromLTWH(0, g.px(0.8), g.px(1.4), g.h - g.px(1.6)), black);

    final left = g.ipx(3.0).toDouble();
    final right = (g.w - g.ipx(1.8)).toDouble();
    final top = g.ipx(1.8).toDouble();
    final bottom = (g.h - g.ipx(1.6)).toDouble();

    // Cabecera: logo + «EPS RIOJA S.A.» / «CONTROL PATRIMONIAL»
    final logoH = g.ipx(6.6).toDouble();
    final logoW = (logoH * logo.width / logo.height).roundToDouble();
    final logoRect = ui.Rect.fromLTWH(left, top, logoW, logoH);
    c.drawImageRect(logo, ui.Rect.fromLTWH(0, 0, logo.width.toDouble(), logo.height.toDouble()), logoRect,
        ui.Paint()..filterQuality = ui.FilterQuality.high);
    final titleX = left + logoW + g.px(1.2);
    final titleW = right - titleX;
    final title = _fit([const _Span('EPS RIOJA S.A.', bold: true)], width: titleW, maxHeight: logoH, startMm: 2.75, minMm: 1.8, g: g, maxLines: 1);
    final subtitle = _fit([const _Span('CONTROL PATRIMONIAL', bold: true)],
        width: titleW, maxHeight: logoH, startMm: 1.6, minMm: 1.3, g: g, maxLines: 1, letterSpacingMm: 0.1);
    final headerTextH = title.p.height + subtitle.p.height;
    final headerTextY = top + (logoH - headerTextH) / 2;
    c.drawParagraph(title.p, ui.Offset(titleX, headerTextY));
    c.drawParagraph(subtitle.p, ui.Offset(titleX, headerTextY + title.p.height));

    // Fila central: columna izquierda (código, año, fecha, oficina) | línea discontinua | QR en su recuadro
    final middleTop = (top + logoH + g.ipx(0.9)).roundToDouble();
    final boxStroke = math.max(2, g.ipx(0.5)).toDouble();
    final boxSize = qrPx + 2 * boxStroke;
    final boxLeft = right - boxSize;
    final boxRect = ui.Rect.fromLTWH(boxLeft, middleTop, boxSize, boxSize);
    c.drawRRect(
      ui.RRect.fromRectAndRadius(boxRect.deflate(boxStroke / 2), ui.Radius.circular(g.px(1.2))),
      ui.Paint()
        ..color = const ui.Color(0xFF000000)
        ..style = ui.PaintingStyle.stroke
        ..strokeWidth = boxStroke,
    );
    final qrOrigin = ui.Offset(boxLeft + boxStroke, middleTop + boxStroke);
    final qrRect = ui.Rect.fromLTWH(qrOrigin.dx, qrOrigin.dy, qrPx.toDouble(), qrPx.toDouble());
    // El recuadro tiene esquinas redondeadas: se limpia la zona de silencio por si las invadiera
    c.drawRect(qrRect, ui.Paint()..color = const ui.Color(0xFFFFFFFF));
    for (var y = 0; y < n; y++) {
      for (var x = 0; x < n; x++) {
        if (matrix[y][x]) {
          c.drawRect(
            ui.Rect.fromLTWH(qrOrigin.dx + (x + QrEncoder.quietZone) * modulePx, qrOrigin.dy + (y + QrEncoder.quietZone) * modulePx,
                modulePx.toDouble(), modulePx.toDouble()),
            black,
          );
        }
      }
    }
    final sepX = (boxLeft - g.px(1.3)).roundToDouble();
    final dash = g.px(1.0);
    final sepW = math.max(1, g.ipx(0.35)).toDouble();
    for (var y = middleTop; y < boxRect.bottom; y += dash + g.px(0.7)) {
      c.drawRect(ui.Rect.fromLTWH(sepX, y, sepW, math.min(dash, boxRect.bottom - y)), black);
    }

    final colLeft = left;
    final colW = sepX - g.px(1.2) - colLeft;
    var y = middleTop;
    // El código se lee de una vez: primero se reduce la letra en un renglón; sólo un código muy largo usa más
    var code = _fit([_Span(data.code, bold: true)], width: colW, maxHeight: g.px(6), startMm: 4.6, minMm: 2.6, g: g, maxLines: 1, step: 0.1);
    if (code.truncated) {
      code = _fit([_Span(data.code, bold: true)], width: colW, maxHeight: g.px(16), startMm: 2.6, minMm: 2.6, g: g, maxLines: 3);
    }
    if (code.truncated) {
      throw LabelLayoutException('El código «${data.code}» no cabe completo en la etiqueta.');
    }
    c.drawParagraph(code.p, ui.Offset(colLeft, y));
    final codeRect = ui.Rect.fromLTWH(colLeft, y, code.p.longestLine, code.p.height);
    y += code.p.height + g.px(0.3);
    final rule = math.max(2, g.ipx(0.5)).toDouble();
    c.drawRect(ui.Rect.fromLTWH(colLeft, y.roundToDouble(), colW, rule), black);
    y += rule + g.px(0.8);

    // «AÑO: aaaa» en blanco sobre negro (insignia de la web)
    final yearText = _fit([_Span('AÑO: ${data.year}', bold: true, white: true)], width: colW - g.px(2), maxHeight: g.px(4), startMm: 2.2, minMm: 1.6, g: g, maxLines: 1, align: ui.TextAlign.center);
    final badgeH = yearText.p.height + g.px(1.0);
    c.drawRRect(ui.RRect.fromRectAndRadius(ui.Rect.fromLTWH(colLeft, y.roundToDouble(), colW, badgeH.roundToDouble()), ui.Radius.circular(g.px(0.8))), black);
    c.drawParagraph(yearText.p, ui.Offset(colLeft + g.px(1), y + g.px(0.5)));
    y += badgeH + g.px(0.7);

    final reg = _fit([_Span('F. Reg: ${data.registeredOn}', bold: true)], width: colW, maxHeight: g.px(4), startMm: 2.0, minMm: 1.5, g: g, maxLines: 1);
    c.drawParagraph(reg.p, ui.Offset(colLeft, y));
    y += reg.p.height + g.px(0.6);

    // Oficina: en la columna izquierda si caben al menos dos renglones; si no, encabeza el bloque de datos
    final officeSpans = [const _Span('Oficina: ', bold: true), _Span(data.office)];
    final leftRoom = boxRect.bottom - y;
    // Si no cabe completa en la columna, pasa al bloque de datos (ancho completo) en vez de abreviarse aquí
    final columnOffice = leftRoom >= 2 * g.px(1.7) * _lineHeight
        ? _fit(officeSpans, width: colW, maxHeight: leftRoom, startMm: 2.1, minMm: 1.7, g: g)
        : null;
    final officeInColumn = columnOffice != null && !columnOffice.truncated;
    if (officeInColumn) {
      c.drawParagraph(columnOffice.p, ui.Offset(colLeft, y));
      y += columnOffice.p.height;
    }

    // Bloque de datos a todo el ancho y pie
    final footer = _fit([const _Span('PROPIEDAD DE EPS RIOJA S.A.', bold: true)], width: right - left, maxHeight: g.px(3), startMm: 1.75, minMm: 1.4, g: g, maxLines: 1, letterSpacingMm: 0.05);
    final footerY = bottom - footer.p.height;
    c.drawParagraph(footer.p, ui.Offset(left, footerY));

    var dy = math.max(boxRect.bottom, y) + g.px(0.9);
    final dataBottom = footerY - g.px(0.4);
    final width = right - left;
    final brand = _fit([const _Span('Marca-Mod: ', bold: true), _Span(data.brandModel)], width: width, maxHeight: g.px(3), startMm: 2.1, minMm: 1.7, g: g, maxLines: 1);
    final serial = _fit([const _Span('Serie: ', bold: true), _Span(data.serial)], width: width, maxHeight: g.px(3), startMm: 2.1, minMm: 1.7, g: g, maxLines: 1);
    if (brand.truncated) {
      warnings.add('Marca-Mod abreviado con «…».');
    }
    if (serial.truncated) {
      warnings.add('Serie abreviada con «…».');
    }
    if (!officeInColumn) {
      final office = _fit(officeSpans, width: width, maxHeight: g.px(3), startMm: 2.1, minMm: 1.7, g: g, maxLines: 1);
      if (office.truncated) {
        warnings.add('Oficina abreviada con «…» por falta de espacio.');
      }
      c.drawParagraph(office.p, ui.Offset(left, dy));
      dy += office.p.height;
    }
    // ESTADO: renglón propio, siempre completo (se reserva antes que la denominación, que es la que cede espacio)
    final state = _fit([_Span('ESTADO: ${data.condition}', bold: true)], width: width, maxHeight: g.px(3), startMm: 2.1, minMm: 1.7, g: g, maxLines: 1);
    if (state.truncated) {
      throw LabelLayoutException('El estado «${data.condition}» no cabe completo en la etiqueta.');
    }
    final denomRoom = dataBottom - dy - brand.p.height - serial.p.height - state.p.height;
    if (denomRoom < g.px(1.6) * _lineHeight) {
      throw LabelLayoutException('Los datos del bien no caben en la etiqueta de ${LabelSpec.sizeText}.');
    }
    final denom = _fit([const _Span('Bien: ', bold: true), _Span(data.denomination)], width: width, maxHeight: denomRoom, startMm: 2.1, minMm: 1.6, g: g);
    if (denom.truncated) {
      warnings.add('Denominación abreviada con «…» (no cabe completa ni con la letra mínima).');
    }
    c.drawParagraph(denom.p, ui.Offset(left, dy));
    final denomRect = ui.Rect.fromLTWH(left, dy, denom.p.longestLine, denom.p.height);
    dy += denom.p.height;
    c.drawParagraph(brand.p, ui.Offset(left, dy));
    dy += brand.p.height;
    c.drawParagraph(serial.p, ui.Offset(left, dy));
    dy += serial.p.height;
    c.drawParagraph(state.p, ui.Offset(left, dy));
    final stateRect = ui.Rect.fromLTWH(left, dy, state.p.longestLine, state.p.height);
    if (stateRect.bottom > footerY) {
      throw LabelLayoutException('Los datos del bien no caben en la etiqueta de ${LabelSpec.sizeText}.');
    }

    final bitmap = await _toMono(rec.endRecording(), g.w, g.h, logoRect);
    return RenderedLabel(
      bitmap: bitmap,
      dpi: dpi,
      qrRect: qrRect,
      qrModules: n,
      modulePx: modulePx,
      logoRect: logoRect,
      warnings: warnings,
      qrContent: data.qrContent,
      regions: {'logo': logoRect, 'codigo': codeRect, 'qr': boxRect, 'denominacion': denomRect, 'estado': stateRect},
      data: data,
    );
  }

  /// Etiqueta de prueba: borde exacto del tamaño de la etiqueta (46 × 48 mm), reglas cada 5 mm y un QR «PRUEBA». Sirve para comprobar el área
  /// imprimible y la alineación del rollo. No contiene datos de bienes.
  Future<RenderedLabel> renderTest({int dpi = 203, required String printerName, required String protocol}) async {
    final g = _Grid(dpi);
    final rec = ui.PictureRecorder();
    final c = ui.Canvas(rec);
    final black = ui.Paint()
      ..color = const ui.Color(0xFF000000)
      ..isAntiAlias = false;
    final sw = g.w.toDouble();
    final sh = g.h.toDouble();
    c.drawRect(ui.Rect.fromLTWH(0, 0, sw, sh), ui.Paint()..color = const ui.Color(0xFFFFFFFF));
    final line = math.max(2, g.ipx(0.25)).toDouble();
    c.drawRect(ui.Rect.fromLTWH(0, 0, sw, line), black);
    c.drawRect(ui.Rect.fromLTWH(0, sh - line, sw, line), black);
    c.drawRect(ui.Rect.fromLTWH(0, 0, line, sh), black);
    c.drawRect(ui.Rect.fromLTWH(sw - line, 0, line, sh), black);
    // Marcas cada 5 mm: en los bordes superior e inferior hasta el ancho; en los laterales hasta el alto
    for (var mm = 5; mm < LabelSpec.widthMm; mm += 5) {
      final len = g.px(mm % 10 == 0 ? 3 : 1.5);
      final p = g.px(mm.toDouble()).roundToDouble();
      c.drawRect(ui.Rect.fromLTWH(p, 0, 1, len), black);
      c.drawRect(ui.Rect.fromLTWH(p, sh - len, 1, len), black);
    }
    for (var mm = 5; mm < LabelSpec.heightMm; mm += 5) {
      final len = g.px(mm % 10 == 0 ? 3 : 1.5);
      final p = g.px(mm.toDouble()).roundToDouble();
      c.drawRect(ui.Rect.fromLTWH(0, p, len, 1), black);
      c.drawRect(ui.Rect.fromLTWH(sw - len, p, len, 1), black);
    }
    final matrix = QrEncoder.matrix('PRUEBA');
    final n = matrix.length;
    final modulePx = (g.px(maxQrMm) / (n + 8)).floor();
    final qrPx = (n + 8) * modulePx;
    final qrX = ((sw - qrPx) / 2).roundToDouble();
    final qrY = g.px(18.5).roundToDouble();
    for (var yy = 0; yy < n; yy++) {
      for (var xx = 0; xx < n; xx++) {
        if (matrix[yy][xx]) {
          c.drawRect(ui.Rect.fromLTWH(qrX + (xx + 4) * modulePx, qrY + (yy + 4) * modulePx, modulePx.toDouble(), modulePx.toDouble()), black);
        }
      }
    }
    final w = sw - g.px(14);
    final t1 = _fit([const _Span('PRUEBA DE IMPRESIÓN', bold: true)], width: w, maxHeight: g.px(5), startMm: 3, minMm: 1.8, g: g, maxLines: 1, align: ui.TextAlign.center);
    final t2 = _fit([_Span('Etiqueta ${LabelSpec.sizeText}')], width: w, maxHeight: g.px(4), startMm: 2.0, minMm: 1.6, g: g, maxLines: 1, align: ui.TextAlign.center);
    final t3 = _fit([_Span('$protocol · $dpi dpi')], width: w, maxHeight: g.px(4), startMm: 2.2, minMm: 1.6, g: g, maxLines: 1, align: ui.TextAlign.center);
    final t4 = _fit([_Span(printerName)], width: w, maxHeight: g.px(4), startMm: 2.0, minMm: 1.6, g: g, maxLines: 1, align: ui.TextAlign.center);
    final t5 = _fit([_Span('Mida con regla: el cuadro debe medir ${LabelSpec.sizeText} y verse completo en los 4 lados. Marcas cada 5 mm.')], width: w, maxHeight: g.px(7), startMm: 1.8, minMm: 1.4, g: g, maxLines: 3, align: ui.TextAlign.center);
    // Cifras cada 10 mm junto a las marcas del borde superior e izquierdo (para leer dónde se corta si no cabe)
    for (var mm = 10; mm < LabelSpec.heightMm; mm += 10) {
      final n = _fit([_Span('$mm')], width: g.px(5), maxHeight: g.px(3), startMm: 1.6, minMm: 1.2, g: g, maxLines: 1, align: ui.TextAlign.center);
      if (mm < LabelSpec.widthMm) {
        c.drawParagraph(n.p, ui.Offset(g.px(mm.toDouble()) - g.px(2.5), g.px(3.2)));
      }
      c.drawParagraph(n.p, ui.Offset(g.px(3.2), g.px(mm.toDouble()) - n.p.height / 2));
    }
    var y = g.px(6.5);
    for (final t in [t1, t2, t3, t4]) {
      c.drawParagraph(t.p, ui.Offset(g.px(7), y));
      y += t.p.height;
    }
    c.drawParagraph(t5.p, ui.Offset(g.px(7), qrY + qrPx + g.px(0.5)));
    final bitmap = await _toMono(rec.endRecording(), g.w, g.h, ui.Rect.zero);
    return RenderedLabel(
      bitmap: bitmap,
      dpi: dpi,
      qrRect: ui.Rect.fromLTWH(qrX, qrY, qrPx.toDouble(), qrPx.toDouble()),
      qrModules: n,
      modulePx: modulePx,
      logoRect: ui.Rect.zero,
      warnings: const [],
      qrContent: 'PRUEBA',
    );
  }

  static const double _lineHeight = 1.2;

  _Fitted _fit(
    List<_Span> spans, {
    required double width,
    required double maxHeight,
    required double startMm,
    required double minMm,
    required _Grid g,
    int? maxLines,
    double step = 0.1,
    double letterSpacingMm = 0,
    ui.TextAlign align = ui.TextAlign.left,
  }) {
    ui.Paragraph build(double mm, int lines) {
      final b = ui.ParagraphBuilder(ui.ParagraphStyle(textAlign: align, maxLines: lines, ellipsis: '…', height: _lineHeight));
      for (final s in spans) {
        b.pushStyle(ui.TextStyle(
          color: s.white ? const ui.Color(0xFFFFFFFF) : const ui.Color(0xFF000000),
          fontSize: g.px(mm),
          fontWeight: s.bold ? ui.FontWeight.w700 : ui.FontWeight.w400,
          height: _lineHeight,
          letterSpacing: letterSpacingMm == 0 ? null : g.px(letterSpacingMm),
        ));
        b.addText(s.text);
        b.pop();
      }
      return b.build()..layout(ui.ParagraphConstraints(width: width));
    }

    final hardMax = maxLines ?? 12;
    for (var mm = startMm; mm >= minMm - 1e-6; mm -= step) {
      final p = build(mm, hardMax);
      if (!p.didExceedMaxLines && p.height <= maxHeight + 0.5) {
        return _Fitted(p, false);
      }
    }
    // Ni con la letra mínima: se abrevia en el último renglón que quepa
    for (var lines = hardMax; lines >= 1; lines--) {
      final p = build(minMm, lines);
      if (p.height <= maxHeight + 0.5) {
        return _Fitted(p, true);
      }
    }
    return _Fitted(build(minMm, 1), true);
  }

  /// Gris → 1 bit: umbral al 50 % para textos, líneas y QR (dibujados en negro puro). Dentro del recuadro del logo,
  /// derivación sin umbral: realce de bordes (el contorno fino del original desaparecería al reducirlo), aclarado de
  /// los medios tonos (gamma 0,4: el cuerpo gris no se vuelve una mancha) y tramado de Floyd–Steinberg. Se eligió
  /// entre varias variantes comparadas a 203 y 300 dpi (ver docs/INVENT_MOBILE_IMPRESION_ETIQUETAS.md).
  static Future<MonoBitmap> _toMono(ui.Picture picture, int size, int height, ui.Rect logoRect) async {
    final image = await picture.toImage(size, height);
    final data = (await image.toByteData(format: ui.ImageByteFormat.rawRgba))!;
    image.dispose();
    picture.dispose();
    final rgba = data.buffer.asUint8List();
    final gray = Float32List(size * height);
    for (var i = 0; i < size * height; i++) {
      final o = i * 4;
      final a = rgba[o + 3] / 255;
      final l = 0.299 * rgba[o] + 0.587 * rgba[o + 1] + 0.114 * rgba[o + 2];
      gray[i] = l * a + 255 * (1 - a);
    }
    final out = MonoBitmap(size, height);
    final lx0 = logoRect.left.floor().clamp(0, size);
    final ly0 = logoRect.top.floor().clamp(0, height);
    final lx1 = logoRect.right.ceil().clamp(0, size);
    final ly1 = logoRect.bottom.ceil().clamp(0, height);
    bool inLogo(int x, int y) => x >= lx0 && x < lx1 && y >= ly0 && y < ly1;
    // Realce (máscara de desenfoque 3×3, k = 2) y gamma 0,4, sólo en el logo
    final source = Float32List.fromList(gray);
    for (var y = ly0; y < ly1; y++) {
      for (var x = lx0; x < lx1; x++) {
        final i = y * size + x;
        var v = source[i];
        if (x > lx0 && x < lx1 - 1 && y > ly0 && y < ly1 - 1) {
          var sum = 0.0;
          for (var dy = -1; dy <= 1; dy++) {
            for (var dx = -1; dx <= 1; dx++) {
              sum += source[i + dy * size + dx];
            }
          }
          v = (v + 2 * (v - sum / 9)).clamp(0, 255).toDouble();
        }
        gray[i] = 255 * math.pow(v / 255, 0.4).toDouble();
      }
    }
    for (var y = 0; y < height; y++) {
      for (var x = 0; x < size; x++) {
        final i = y * size + x;
        if (inLogo(x, y)) {
          final old = gray[i];
          final isBlack = old < 128;
          out.set(x, y, isBlack);
          final err = old - (isBlack ? 0 : 255);
          void spread(int dx, int dy, double f) {
            final nx = x + dx;
            final ny = y + dy;
            if (inLogo(nx, ny)) {
              gray[ny * size + nx] += err * f;
            }
          }

          spread(1, 0, 7 / 16);
          spread(-1, 1, 3 / 16);
          spread(0, 1, 5 / 16);
          spread(1, 1, 1 / 16);
        } else {
          out.set(x, y, gray[i] < 128);
        }
      }
    }
    return out;
  }
}

class _Grid {
  _Grid(this.dpi)
      : dpmm = LabelSpec.dotsPerMm(dpi),
        // Sin pasarse del tamaño de la etiqueta (antes se redondeaba hacia arriba)
        w = LabelSpec.dots(LabelSpec.widthMm, dpi),
        h = LabelSpec.dots(LabelSpec.heightMm, dpi);

  final int dpi;
  final double dpmm;

  /// Ancho y alto de la etiqueta en puntos
  final int w;
  final int h;

  double px(double mm) => mm * dpmm;
  int ipx(double mm) => (mm * dpmm).round();
}

class _Span {
  const _Span(this.text, {this.bold = false, this.white = false});
  final String text;
  final bool bold;
  final bool white;
}

class _Fitted {
  _Fitted(this.p, this.truncated);
  final ui.Paragraph p;
  final bool truncated;
}
