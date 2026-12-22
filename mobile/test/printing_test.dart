import 'dart:convert';
import 'dart:io';
import 'dart:typed_data';

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:invent_mobile/core/app_services.dart';
import 'package:invent_mobile/core/theme/app_theme.dart';
import 'package:invent_mobile/features/assets/asset_repository.dart';
import 'package:invent_mobile/features/assets/asset_screen.dart';
import 'package:invent_mobile/features/auth/app_controller.dart';
import 'package:invent_mobile/features/printing/bluetooth_transport.dart';
import 'package:invent_mobile/features/printing/label/label_data.dart';
import 'package:invent_mobile/features/printing/label/label_renderer.dart';
import 'package:invent_mobile/features/printing/label/qr_encoder.dart';
import 'package:invent_mobile/features/printing/label_preview_screen.dart';
import 'package:invent_mobile/features/printing/label_printer_service.dart';
import 'package:invent_mobile/features/printing/printer_config.dart';
import 'package:invent_mobile/features/printing/printer_protocols.dart';
import 'package:invent_mobile/features/printing/printer_settings_screen.dart';
import 'package:invent_mobile/features/sync/operations_screen.dart';
import 'package:invent_mobile/features/verification/verification_repository.dart';
import 'package:invent_mobile/shared/connectivity_service.dart';

import 'helpers.dart';
import 'printing_fakes.dart';

const _data = LabelData(
  code: '010010012',
  office: 'GERENCIA GENERAL',
  denomination: 'SILLA GIRATORIA',
  brandModel: 'S/M - S/M',
  serial: 'S/N',
  year: 2026,
  registeredOn: '01/01/2020',
  condition: 'BUEN ESTADO',
);

/// Catálogo oficial de estados tal como lo descarga la app (= Asset::CONDITION_OPTIONS).
final List<Map<String, Object?>> _conditions = (catalogs['conditions'] as List).cast<Map<String, Object?>>();

/// Los cinco estados oficiales: valor guardado → texto oficial.
const _official = {
  'Bueno': 'BUEN ESTADO',
  'Regular': 'REGULAR',
  'Para Reparación': 'PARA REPARACION',
  'Malo': 'MAL ESTADO',
  'Para Baja': 'PARA BAJA',
};

/// Dos zonas no se tocan (con 1 punto de holgura por el antialias del texto antes del umbral).
bool _apart(Rect a, Rect b) => !a.deflate(1).overlaps(b.deflate(1));

/// Perfil completo de una impresora simulada (TSPL, 203 dpi, 54 mm de ancho útil).
PrinterConfig _profile({PrinterProtocol? protocol = PrinterProtocol.tspl, int dpi = 203, double? width = 54}) =>
    PrinterConfig(address: SimulatedBluetoothTransport.simulatedPrinter.address, name: 'IMPRESORA SIMULADA', protocol: protocol, dpi: dpi, printWidthMm: width);

/// Comprueba módulo a módulo que el QR dibujado es la matriz del contenido, con la zona de silencio en blanco.
void _expectQr(RenderedLabel l, String content) {
  final m = QrEncoder.matrix(content);
  final n = m.length;
  expect(l.qrModules, n);
  final x0 = l.qrRect.left.round();
  final y0 = l.qrRect.top.round();
  final total = n + 2 * QrEncoder.quietZone;
  for (var my = 0; my < total; my++) {
    for (var mx = 0; mx < total; mx++) {
      final inside = mx >= 4 && my >= 4 && mx < n + 4 && my < n + 4;
      final expected = inside && m[my - 4][mx - 4];
      // todo el módulo, no sólo el centro: módulos enteros y nítidos
      for (var dy = 0; dy < l.modulePx; dy++) {
        for (var dx = 0; dx < l.modulePx; dx++) {
          final got = l.bitmap.get(x0 + mx * l.modulePx + dx, y0 + my * l.modulePx + dy);
          if (got != expected) {
            fail('módulo ($mx,$my) punto ($dx,$dy): esperado ${expected ? 'negro' : 'blanco'}');
          }
        }
      }
    }
  }
}

void main() {
  group('QR', () {
    test('la matriz es idéntica a la de la web (QrEncoder.php) para los mismos códigos', () {
      final fixture = jsonDecode(File('test/fixtures/qr_web_matrices.json').readAsStringSync()) as Map;
      final list = (fixture['matrices'] as List).cast<Map>();
      expect(list.length, greaterThanOrEqualTo(7));
      for (final e in list) {
        final rows = QrEncoder.matrix(e['code'] as String).map((r) => r.map((v) => v ? '1' : '0').join()).toList();
        expect(rows, e['rows'], reason: 'código ${e['code']}');
      }
    });

    test('un código de 9 caracteres usa la versión 1 (21 módulos)', () {
      expect(QrEncoder.matrix('010010012').length, 21);
    });
  });

  group('Datos de la etiqueta', () {
    test('mismos textos por defecto que label.php', () {
      final a = AssetDetail({
        'id': 1, 'campaign_id': 1, 'custom_code': '000123', 'type': null, 'office_name': null, 'brand': null, 'model': 'X1',
        'serial_number': '0', 'entry_date': '2019-03-07',
      }, const []);
      final d = LabelData.fromAsset(a, year: 2026, conditions: _conditions);
      expect(d.condition, 'NO DISPONIBLE', reason: 'el bien no tiene asset_status: no se deduce');
      expect(d.code, '000123');
      expect(d.qrContent, '000123', reason: 'el QR contiene exactamente el código patrimonial (ceros incluidos)');
      expect(d.office, 'Sin Asignar');
      expect(d.denomination, 'Sin Denominación');
      expect(d.brandModel, 'S/M - X1');
      expect(d.serial, 'S/N', reason: 'empty() de PHP trata "0" como vacío');
      expect(d.registeredOn, '07/03/2019');
      expect(d.year, 2026);
      expect(LabelData.formatRegistered(null, DateTime(2026, 10, 9)), '09/10/2026', reason: 'sin fecha: la de hoy, como la web');
    });
  });

  group('Generación de la etiqueta', () {
    final renderer = LabelRenderer();

    testWidgets('203 dpi (8 puntos/mm): 368 × 384 puntos = 46 × 48 mm, QR = código, módulos de 5 puntos y zona de silencio', (t) async {
      final l = (await t.runAsync(() => renderer.render(_data)))!;
      expect(l.bitmap.width, 368);
      expect(l.bitmap.height, 384);
      expect(l.widthMm, 46);
      expect(l.heightMm, 48);
      expect(l.modulePx, 5);
      expect(l.moduleMm, greaterThanOrEqualTo(LabelRenderer.minModuleMm));
      expect(l.qrContent, _data.code);
      _expectQr(l, _data.code);
      expect(l.qrRect.right, lessThanOrEqualTo(368));
      expect(l.qrRect.bottom, lessThanOrEqualTo(384));
      // La fuente de prueba de Flutter dibuja cada letra tan ancha como alta: «Oficina: GERENCIA GENERAL» (25 × 1,7 mm)
      // no entra en los 41,25 mm del renglón de 46 mm. Con Roboto (la del teléfono) mide ≈ 22 mm y las 28 oficinas de
      // la base caben enteras (medido el 2026-11-10). Sólo se tolera ese aviso; cualquier otro falla.
      expect(l.warnings.where((w) => !w.startsWith('Oficina abreviada')), isEmpty);
    });

    testWidgets('300 dpi: 543 × 566 puntos (45,97 × 47,92 mm), módulos de 7 puntos', (t) async {
      final l = (await t.runAsync(() => renderer.render(_data, dpi: 300)))!;
      expect(l.bitmap.width, 543);
      expect(l.bitmap.height, 566);
      expect(l.widthMm, inInclusiveRange(45.9, 46));
      expect(l.heightMm, inInclusiveRange(47.9, 48));
      expect(l.modulePx, 7);
      _expectQr(l, _data.code);
    });

    testWidgets('logo de 1 bit derivado sin umbral: conserva forma (ni vacío ni bloque negro)', (t) async {
      final l = (await t.runAsync(() => renderer.render(_data)))!;
      final r = l.logoRect;
      final black = l.bitmap.countBlack(x0: r.left.floor(), y0: r.top.floor(), x1: r.right.ceil(), y1: r.bottom.ceil());
      final area = r.width.ceil() * r.height.ceil();
      expect(black / area, inInclusiveRange(0.08, 0.7));
      // proporción original del archivo (741 × 465), sin deformar
      expect(r.width / r.height, closeTo(741 / 465, 0.03));
    });

    testWidgets('denominación muy larga: se reduce la letra y, si aún no cabe, se abrevia con aviso; el QR no cambia', (t) async {
      const long = LabelData(
        code: '010010012',
        office: 'OFICINA DE PLANEAMIENTO, PRESUPUESTO Y RACIONALIZACIÓN DE LA GERENCIA GENERAL',
        denomination: 'ESTACION DE TRABAJO COMPUESTA POR CPU, MONITOR, TECLADO Y MOUSE CON LICENCIAS Y ACCESORIOS DE RED '
            'INALAMBRICA Y CABLEADO ESTRUCTURADO ADICIONAL',
        brandModel: 'HEWLETT PACKARD ENTERPRISE - PROLIANT DL380 GEN10 PLUS',
        serial: 'SN-0000000000000000000000000001',
        year: 2026,
        registeredOn: '01/01/2020',
        condition: 'PARA REPARACION',
      );
      final l = (await t.runAsync(() => renderer.render(long)))!;
      final e = l.regions['estado']!;
      expect(e.bottom, lessThanOrEqualTo(384), reason: 'el estado no se sale aunque la denominación sea larga');
      for (final k in ['qr', 'codigo', 'logo', 'denominacion']) {
        expect(_apart(e, l.regions[k]!), isTrue, reason: 'estado vs $k');
      }
      expect(l.bitmap.width, 368);
      _expectQr(l, long.code);
      for (final w in l.warnings) {
        expect(w, contains('«…»'));
      }
    });

    testWidgets('código que exigiría módulos menores de 0,5 mm: no se dibuja (no se deforma el QR)', (t) async {
      final tooLong = LabelData(code: 'A' * 50, office: '', denomination: '', brandModel: '', serial: '', year: 2026, registeredOn: '', condition: 'REGULAR');
      Object? error;
      await t.runAsync(() async {
        try {
          await renderer.render(tooLong);
        } on LabelLayoutException catch (e) {
          error = e;
        }
      });
      expect(error, isA<LabelLayoutException>());
    });

    testWidgets('etiqueta de prueba: borde completo de 46 × 48 mm', (t) async {
      final l = (await t.runAsync(() => renderer.renderTest(printerName: 'IMPRESORA SIMULADA', protocol: 'TSPL')))!;
      expect(l.bitmap.width, 368);
      expect(l.bitmap.height, 384);
      for (final p in [0, 183, 367]) {
        expect(l.bitmap.get(p, 0), isTrue);
        expect(l.bitmap.get(p, 383), isTrue);
      }
      for (final p in [0, 191, 383]) {
        expect(l.bitmap.get(0, p), isTrue);
        expect(l.bitmap.get(367, p), isTrue);
      }
    });
  });

  group('Estado del bien en la etiqueta', () {
    final renderer = LabelRenderer();

    test('los cinco estados oficiales se toman tal cual del catálogo; sin estado o fuera del catálogo: NO DISPONIBLE', () {
      for (final e in _official.entries) {
        expect(LabelData.conditionText(e.key, _conditions), e.value);
      }
      expect(LabelData.conditionText(null, _conditions), 'NO DISPONIBLE');
      expect(LabelData.conditionText('', _conditions), 'NO DISPONIBLE');
      expect(LabelData.conditionText('Nuevo', _conditions), 'NO DISPONIBLE', reason: 'no se inventa ni se traduce');
    });

    test('el estado corresponde al bien: assets.asset_status del bien seleccionado', () {
      for (final e in _official.entries) {
        final a = AssetDetail({'id': 9, 'campaign_id': 1, 'custom_code': 'X9', 'asset_status': e.key, 'operational_status': 'ACTIVO'}, const []);
        expect(LabelData.fromAsset(a, year: 2026, conditions: _conditions).condition, e.value);
      }
    });

    for (final dpi in LabelSpec.dpis) {
      testWidgets('$dpi dpi: cada estado se dibuja completo, sin tocar QR, código, logo ni denominación; 46 × 48 mm', (t) async {
        for (final text in [..._official.values, 'NO DISPONIBLE']) {
          final data = LabelData(code: _data.code, office: _data.office, denomination: _data.denomination, brandModel: _data.brandModel,
              serial: _data.serial, year: 2026, registeredOn: '01/01/2020', condition: text);
          final l = (await t.runAsync(() => renderer.render(data, dpi: dpi)))!;
          final size = LabelSpec.dots(46, dpi);
          final height = LabelSpec.dots(48, dpi);
          expect(l.bitmap.width, size);
          expect(l.bitmap.height, height);
          expect(l.widthMm, inInclusiveRange(45.9, 46));
          expect(l.data!.condition, text);
          final e = l.regions['estado']!;
          expect(e.left, greaterThanOrEqualTo(0));
          expect(e.right, lessThanOrEqualTo(size));
          expect(e.bottom, lessThanOrEqualTo(height));
          for (final k in ['qr', 'codigo', 'logo', 'denominacion']) {
            expect(_apart(e, l.regions[k]!), isTrue, reason: '$text: estado vs $k');
          }
          // Se dibujó algo en la zona del estado (no quedó en blanco)
          expect(l.bitmap.countBlack(x0: e.left.floor(), y0: e.top.floor(), x1: e.right.ceil().clamp(0, size), y1: e.bottom.ceil().clamp(0, height)),
              greaterThan(0));
          _expectQr(l, data.code);
          expect(l.warnings.where((w) => w.contains('stado')), isEmpty);
        }
      });
    }
  });

  group('Protocolos', () {
    final bmp = MonoBitmap(384, 384)..set(0, 0, true);

    test('TSPL (continuo): SIZE = contenido, GAP 0,0, BITMAP con la imagen invertida (0 = imprime)', () {
      final job = const TsplAdapter().buildJob(bmp, _profile());
      final text = latin1.decode(job);
      expect(text, startsWith('SIZE 48 mm,48 mm\r\nGAP 0 mm,0 mm\r\n'));
      expect(text, contains('BITMAP 0,0,48,384,0,'));
      expect(text, endsWith('PRINT 1,1\r\n'));
      final start = text.indexOf('BITMAP 0,0,48,384,0,') + 'BITMAP 0,0,48,384,0,'.length;
      expect(job[start], 0x7F, reason: 'primer punto negro → bit 0');
      expect(job[start + 1], 0xFF);
    });

    test('ZPL: ^GFA con el total de bytes y bit 1 = negro', () {
      final text = latin1.decode(const ZplAdapter().buildJob(bmp, _profile(protocol: PrinterProtocol.zpl)));
      expect(text, startsWith('^XA^MNN^LL384^PW384'));
      expect(text, contains('^GFA,18432,18432,48,80000000'));
      expect(text, endsWith('^PQ1^XZ'));
    });

    test('ESC/POS: ESC @ y GS v 0 con ancho en bytes y alto', () {
      final job = const EscPosAdapter().buildJob(bmp, _profile(protocol: PrinterProtocol.escpos));
      expect(job.sublist(0, 10), [0x1B, 0x40, 0x1D, 0x76, 0x30, 0x00, 48, 0, 384 & 0xFF, 384 >> 8]);
      expect(job[10], 0x80);
      expect(job.length, 10 + 18432);
    });

    test('estado: se reconocen errores y una respuesta desconocida no se interpreta', () {
      expect(const TsplAdapter().parseStatus(Uint8List.fromList([0]))!.ready, isTrue);
      expect(const TsplAdapter().parseStatus(Uint8List.fromList([0x04]))!.problem, contains('sin papel'));
      expect(const TsplAdapter().parseStatus(Uint8List(0)), isNull);
      expect(const EscPosAdapter().parseStatus(Uint8List.fromList([0x72]))!.problem, 'sin papel');
      expect(const EscPosAdapter().parseStatus(Uint8List.fromList([0xFF])), isNull);
      final hs = '\x02030,1,0,0245,000,0,0,0,000,0,0,0\x03\r\n\x02001,0,0,0,1,2,6,0,00000000,1,000\x03\r\n\x021234,0\x03\r\n';
      expect(const ZplAdapter().parseStatus(Uint8List.fromList(latin1.encode(hs)))!.problem, 'sin papel');
      for (final p in PrinterProtocol.values) {
        expect(PrinterProtocolAdapter.forProtocol(p).confirmsPrinted, isFalse, reason: 'ninguno confirma la salida física');
      }
    });
  });

  group('Tamaño físico, papel y avance', () {
    final bmp = MonoBitmap(384, 384)..set(0, 0, true);
    PrinterConfig cfg(PrinterProtocol p, {PaperMode mode = PaperMode.continuous, double feed = 0, double? height, double? gap}) =>
        _profile(protocol: p).copyWith(paperMode: mode, feedMm: feed, labelHeightMm: height, gapMm: gap);

    test('mm → puntos: floor(mm × puntos/mm); etiqueta de 46 × 48 mm = 368 × 384 (203 dpi = 8/mm) y 543 × 566 (300 dpi); nunca se pasa', () {
      expect(LabelSpec.widthMm, 46);
      expect(LabelSpec.heightMm, 48);
      expect(LabelSpec.sizeText, '46 × 48 mm');
      expect(LabelSpec.dots(48, 203), 384, reason: 'cabezal de 48 mm de un rollo de 58 mm');
      expect(LabelSpec.dots(48, 300), 566);
      expect(LabelSpec.dots(46, 203), 368, reason: 'ancho de 46 mm (etiqueta adhesiva de 50 mm en papel de 53 mm)');
      expect(LabelSpec.dots(46, 300), 543);
      expect(LabelSpec.dots(50, 203), 400, reason: 'la etiqueta anterior de 50 mm (400 puntos) no cabía en 384');
      expect(LabelSpec.dots(25.4, 300), 300, reason: '1 pulgada = dpi puntos');
      for (final dpi in LabelSpec.dpis) {
        for (var mm = 1.0; mm <= 100; mm += 0.5) {
          expect(LabelSpec.mm(LabelSpec.dots(mm, dpi), dpi), lessThanOrEqualTo(mm + 1e-9));
          expect(LabelSpec.mm(LabelSpec.dots(mm, dpi), dpi), greaterThan(mm - 1 / LabelSpec.dotsPerMm(dpi)));
        }
      }
    });

    test('la misma imagen mide 48 mm sólo a su resolución: 566 puntos en un cabezal de 203 dpi = 70,75 mm (causa raíz)', () {
      final wrong = LabelSpec.mm(LabelSpec.dots(48, 300), 203);
      expect(wrong, closeTo(70.75, 0.01));
      expect(wrong / 48, closeTo(1.474, 0.001));
    });

    test('sin escalado: los datos de imagen enviados son exactamente los puntos de la etiqueta, en modo normal', () {
      final esc = const EscPosAdapter().buildJob(bmp, cfg(PrinterProtocol.escpos));
      expect(esc[5], 0x00, reason: 'GS v 0 modo 0: sin doble ancho ni doble alto');
      expect(esc.sublist(10, 10 + bmp.bytes.length), bmp.bytes);
      final tspl = latin1.decode(const TsplAdapter().buildJob(bmp, cfg(PrinterProtocol.tspl)));
      expect(tspl, contains('BITMAP 0,0,${bmp.rowBytes},${bmp.height},0,'), reason: 'modo 0 = sobrescribir, 1:1');
      final zpl = latin1.decode(const ZplAdapter().buildJob(bmp, cfg(PrinterProtocol.zpl)));
      expect(zpl, contains('^GFA,${bmp.bytes.length},${bmp.bytes.length},${bmp.rowBytes},'));
      expect(zpl, isNot(contains('^MD')), reason: 'no se cambia la densidad');
    });

    test('ancho y alto por protocolo y modo de papel', () {
      String t(PrinterConfig c) => latin1.decode(const TsplAdapter().buildJob(bmp, c));
      String z(PrinterConfig c) => latin1.decode(const ZplAdapter().buildJob(bmp, c));
      expect(t(cfg(PrinterProtocol.tspl, feed: 10)), startsWith('SIZE 48 mm,58 mm\r\nGAP 0 mm,0 mm\r\n'));
      expect(t(cfg(PrinterProtocol.tspl, mode: PaperMode.gap, height: 50, gap: 3)), startsWith('SIZE 48 mm,50 mm\r\nGAP 3 mm,0 mm\r\n'));
      expect(t(cfg(PrinterProtocol.tspl, mode: PaperMode.blackMark, height: 60, gap: 4)), startsWith('SIZE 48 mm,60 mm\r\nBLINE 4 mm,0 mm\r\n'));
      expect(z(cfg(PrinterProtocol.zpl, feed: 10)), startsWith('^XA^MNN^LL${384 + 80}^PW384'));
      expect(z(cfg(PrinterProtocol.zpl, mode: PaperMode.gap, height: 50, gap: 3)), startsWith('^XA^MNY^LL400^PW384'));
      expect(z(cfg(PrinterProtocol.zpl, mode: PaperMode.blackMark, height: 60, gap: 4)), startsWith('^XA^MNM^LL480^PW384'));
    });

    test('contenido y avance son distintos: el avance agrega papel en blanco y no cambia la imagen', () {
      final base = const EscPosAdapter().buildJob(bmp, cfg(PrinterProtocol.escpos));
      final fed = const EscPosAdapter().buildJob(bmp, cfg(PrinterProtocol.escpos, feed: 10));
      expect(fed.sublist(0, base.length), base, reason: 'la etiqueta es idéntica');
      expect(fed.sublist(base.length, base.length + 8), [0x1D, 0x76, 0x30, 0x00, 48, 0, 80, 0], reason: '10 mm = 80 filas en blanco');
      expect(fed.sublist(base.length + 8).every((b) => b == 0), isTrue);
      final tBase = latin1.decode(const TsplAdapter().buildJob(bmp, cfg(PrinterProtocol.tspl)));
      final tFed = latin1.decode(const TsplAdapter().buildJob(bmp, cfg(PrinterProtocol.tspl, feed: 10)));
      String bitmapPart(String s) => s.substring(s.indexOf('BITMAP'));
      expect(bitmapPart(tFed), bitmapPart(tBase));
    });

    test('sin avances ni cortes innecesarios: con avance 0 sólo va la imagen', () {
      final esc = const EscPosAdapter().buildJob(bmp, cfg(PrinterProtocol.escpos));
      expect(esc.length, 2 + 8 + bmp.bytes.length, reason: 'ESC @ + GS v 0 + datos; sin ESC J/ESC d/GS V');
      final tspl = latin1.decode(const TsplAdapter().buildJob(bmp, cfg(PrinterProtocol.tspl)));
      for (final cmd in ['CUT', 'SET CUTTER', 'FEED', 'FORMFEED', 'GAP 2']) {
        expect(tspl, isNot(contains(cmd)));
      }
      final zpl = latin1.decode(const ZplAdapter().buildJob(bmp, cfg(PrinterProtocol.zpl)));
      expect(zpl, isNot(contains('^MMC')));
      expect(zpl, isNot(contains('^CN')));
    });

    test('anchos insuficientes y configuraciones incompletas', () {
      expect(_profile(width: 48).profileProblem, isNull, reason: 'rollo de 58 mm ≈ 48 mm útiles = 384 puntos: la etiqueta de 46 mm cabe');
      expect(_profile(width: 46).profileProblem, isNull, reason: '46 mm = 368 puntos: justo el ancho de la etiqueta');
      expect(_profile(width: 45).profileProblem, contains('360 puntos'), reason: '45 mm = 360 < 368 puntos');
      expect(_profile(width: 46, dpi: 300).profileProblem, isNull, reason: '543 puntos caben en 543');
      expect(cfg(PrinterProtocol.escpos, mode: PaperMode.gap, height: 50, gap: 3).profileProblem, contains('no tiene comandos estándar'));
      expect(cfg(PrinterProtocol.tspl, mode: PaperMode.gap).profileProblem, contains('alto de la etiqueta'));
      expect(cfg(PrinterProtocol.tspl, mode: PaperMode.gap, height: 47, gap: 3).profileProblem, contains('más corta'));
      expect(cfg(PrinterProtocol.tspl, mode: PaperMode.gap, height: 48, gap: 3).profileProblem, isNull);
      expect(cfg(PrinterProtocol.tspl, feed: 150).profileProblem, contains('Avance'));
    });

    test('papel esperado por etiqueta: continuo = contenido + avance; etiquetas = alto + separación', () {
      expect(cfg(PrinterProtocol.escpos, feed: 10).expectedPaperMm, 58);
      expect(cfg(PrinterProtocol.tspl, mode: PaperMode.gap, height: 50, gap: 3).expectedPaperMm, 53);
    });

    test('archivo anterior (el del teléfono): continuo, sin separación inventada y sin verificar', () {
      final c = PrinterConfig.fromJson(jsonDecode(
          '{"address":"66:32:D1:1C:1F:01","name":"BlueTooth Printer","protocol":"escpos","dpi":300,"print_width_mm":50.0,"gap_mm":2.0}'))!;
      expect(c.paperMode, PaperMode.continuous);
      expect(c.gapMm, isNull, reason: 'el 2 mm anterior era un valor por defecto sin sustento');
      expect(c.feedMm, 0);
      expect(c.verified, isFalse);
    });

    test('perfil verificado con otro tamaño de etiqueta (48 × 48): hay que volver a medir; con el actual se conserva', () {
      final old = PrinterConfig.fromJson(jsonDecode(
          '{"address":"66:32:D1:1C:1F:01","name":"ADV","protocol":"zpl","dpi":203,"print_width_mm":48.0,"paper_mode":"continuous","feed_mm":0,"verified":true}'))!;
      expect(old.verified, isFalse, reason: 'se verificó con la etiqueta anterior de 48 × 48 mm');
      final current = PrinterConfig.fromJson(jsonDecode(jsonEncode(_profile().withVerified(true).toJson())))!;
      expect(current.verified, isTrue);
    });

    test('la verificación se anula al cambiar cualquier medida y se conserva al renombrar', () {
      final v = _profile().withVerified(true);
      expect(v.copyWith(name: 'Otro nombre').verified, isTrue);
      expect(v.copyWith(dpi: 300).verified, isFalse);
      expect(v.copyWith(feedMm: 5).verified, isFalse);
      expect(v.copyWith(paperMode: PaperMode.gap).verified, isFalse);
    });

    testWidgets('etiqueta de prueba a 300 dpi: 543 × 566 puntos con borde completo', (t) async {
      final l = (await t.runAsync(() => LabelRenderer().renderTest(dpi: 300, printerName: 'IMPRESORA SIMULADA', protocol: 'ESC/POS')))!;
      expect(l.bitmap.width, 543);
      expect(l.bitmap.height, 566);
      expect(l.bitmap.get(542, 283), isTrue);
      expect(l.bitmap.get(271, 565), isTrue);
    });
  });

  group('Perfil y persistencia', () {
    test('la impresora predeterminada sobrevive al reinicio (archivo local, sin tablas)', () async {
      final dir = Directory.systemTemp.createTempSync('invent_printer_');
      addTearDown(() => dir.deleteSync(recursive: true));
      await FilePrinterSettingsStore(() async => dir.path).save(_profile(width: 56, dpi: 300));
      final loaded = await FilePrinterSettingsStore(() async => dir.path).load();   // otra instancia = app reiniciada
      expect(loaded!.address, '00:11:22:33:44:55');
      expect(loaded.protocol, PrinterProtocol.tspl);
      expect(loaded.dpi, 300);
      expect(loaded.printWidthMm, 56);
      final raw = File('${dir.path}/printer_settings.json').readAsStringSync();
      expect(raw, isNot(contains('token')));
      File('${dir.path}/printer_settings.json').writeAsStringSync('{dañado');
      expect(await FilePrinterSettingsStore(() async => dir.path).load(), isNull, reason: 'un archivo dañado = sin impresora');
      await FilePrinterSettingsStore(() async => dir.path).clear();
      expect(File('${dir.path}/printer_settings.json').existsSync(), isFalse);
    });

    test('perfil: sin protocolo, sin ancho o con menos de 46 mm no imprime; 46 mm o más sí', () {
      expect(_profile(protocol: null).profileProblem, contains('protocolo'));
      expect(_profile(width: null).profileProblem, contains('ancho'));
      expect(_profile(width: 45).profileProblem, contains('menor'));
      expect(_profile(width: 46).profileProblem, isNull);
      expect(_profile(width: 72).profileProblem, isNull);
    });
  });

  group('LabelPrinterService (impresora SIMULADA)', () {
    late SimulatedBluetoothTransport bt;
    late MemoryPrinterSettingsStore store;
    late LabelPrinterService svc;
    late RenderedLabel label;

    setUp(() {
      bt = SimulatedBluetoothTransport();
      store = MemoryPrinterSettingsStore();
      svc = LabelPrinterService(transport: bt, store: store);
      label = RenderedLabel(bitmap: MonoBitmap(384, 384), dpi: 203, qrRect: Rect.zero, qrModules: 21, modulePx: 5, logoRect: Rect.zero, warnings: const []);
    });

    test('sin impresora configurada: estado claro y no se envía nada', () async {
      await svc.load();
      expect(svc.state, PrinterLinkState.noPrinter);
      final r = await svc.send(label);
      expect(r.stage, PrintStage.failed);
      expect(r.code, 'NO_PRINTER');
      expect(bt.writes, isEmpty);
    });

    test('permiso denegado y denegado permanentemente', () async {
      bt.permission = BtPermission.denied;
      await svc.load();
      expect(svc.state, PrinterLinkState.permissionDenied);
      bt.permissionAfterRequest = BtPermission.permanentlyDenied;
      expect(await svc.requestPermissions(), BtPermission.permanentlyDenied);
      expect(svc.state, PrinterLinkState.permissionPermanentlyDenied);
      await svc.updateProfile(_profile());
      final r = await svc.send(label);
      expect(r.code, 'PERMISSION_DENIED');
      expect(bt.writes, isEmpty);
    });

    test('Bluetooth apagado y sin Bluetooth', () async {
      bt.enabled = false;
      store.value = _profile();
      await svc.load();
      expect(svc.state, PrinterLinkState.bluetoothOff);
      expect((await svc.send(label)).code, 'BT_OFF');
      bt.supported = false;
      await svc.refresh();
      expect(svc.state, PrinterLinkState.unsupported);
    });

    test('emparejada no es «conectada»: sólo tras abrir el enlace', () async {
      store.value = _profile();
      await svc.load();
      expect(svc.state, PrinterLinkState.notConnected);
      expect(await svc.connect(), isTrue);
      expect(svc.state, PrinterLinkState.connected);
      await svc.disconnect();
      expect(svc.state, PrinterLinkState.notConnected);
    });

    test('impresora apagada o fuera de alcance: error de conexión, no se envía', () async {
      store.value = _profile();
      bt.connectFailure = 'TIMEOUT';
      await svc.load();
      final r = await svc.send(label);
      expect(r.stage, PrintStage.failed);
      expect(r.code, 'CONNECT_FAILED');
      expect(svc.state, PrinterLinkState.error);
      expect(svc.lastError, contains('no respondió'));
      expect(bt.writes, isEmpty);
    });

    test('protocolo no indicado o ancho insuficiente: no se envía ningún comando', () async {
      store.value = _profile(protocol: null);
      await svc.load();
      await svc.connect();
      final r = await svc.send(label);
      expect(r.code, 'UNSUPPORTED_PROTOCOL');
      await svc.updateProfile(_profile(width: 45));
      expect((await svc.send(label)).code, 'PROFILE');
      expect(bt.writes, isEmpty);
    });

    test('envío correcto: «enviada» (nunca «confirmada»), conecta si hacía falta y manda el trabajo TSPL', () async {
      store.value = _profile();
      await svc.load();
      bt.statusResponse = Uint8List.fromList([0]);
      final r = await svc.send(label);
      expect(r.stage, PrintStage.sent);
      expect(r.message, contains('no confirma'));
      expect(bt.connectAttempts, 1);
      expect(bt.jobs.single, const TsplAdapter().buildJob(label.bitmap, _profile()));
    });

    test('la impresora informa «sin papel»: no se envía la etiqueta', () async {
      store.value = _profile();
      await svc.load();
      bt.statusResponse = Uint8List.fromList([0x04]);
      final r = await svc.send(label);
      expect(r.code, 'PRINTER_STATUS');
      expect(r.message, contains('sin papel'));
      expect(bt.jobs, isEmpty);
    });

    test('error de comunicación durante el envío: error, sin afirmar que imprimió', () async {
      store.value = _profile();
      await svc.load();
      bt.writeFailure = 'WRITE_FAILED';
      final r = await svc.send(label);
      expect(r.stage, PrintStage.failed);
      expect(r.code, 'WRITE_FAILED');
      expect(r.message, contains('No se sabe si imprimió'));
      expect(svc.state, PrinterLinkState.error);
    });

    test('etiqueta preparada con otra resolución: se rechaza (no se escala)', () async {
      store.value = _profile(dpi: 300);
      await svc.load();
      expect((await svc.send(label)).code, 'PROFILE');
    });

    test('seleccionar: guarda la impresora; un equipo sólo BLE se rechaza; quitar la olvida', () async {
      await svc.load();
      await svc.select(SimulatedBluetoothTransport.simulatedPrinter);
      expect(store.value!.address, SimulatedBluetoothTransport.simulatedPrinter.address);
      expect(store.value!.protocol, isNull, reason: 'el protocolo no se adivina');
      expect(() => svc.select(SimulatedBluetoothTransport.simulatedLe), throwsA(isA<BluetoothFailure>()));
      await svc.forget();
      expect(store.value, isNull);
      expect(svc.state, PrinterLinkState.noPrinter);
    });
  });

  group('Pantallas', () {
    late TestStack s;
    late AppController controller;
    late SimulatedBluetoothTransport bt;
    late MemoryPrinterSettingsStore store;
    late LabelPrinterService printer;

    setUp(() {
      s = TestStack.create();
      controller = AppController(s.auth);
      bt = SimulatedBluetoothTransport();
      store = MemoryPrinterSettingsStore();
      printer = LabelPrinterService(transport: bt, store: store);
    });
    tearDown(() => s.dispose());

    // Sin conexión a internet: la impresión no la necesita
    AppServices services() => AppServices(config: testConfig, database: s.database, auth: s.auth, campaigns: s.campaigns, assets: s.assets,
        verifications: s.verifications, sync: s.sync, connectivity: FakeConnectivityService(online: false), printer: printer);
    Widget wrap(Widget child) => AppScope(services: services(), child: MaterialApp(theme: AppTheme.light(), home: child));

    // Las listas son perezosas: se desplaza hasta el elemento antes de comprobarlo
    Future<void> reveal(WidgetTester t, Finder f) => t.scrollUntilVisible(f, 150, scrollable: find.byType(Scrollable).first);

    Future<void> settle(WidgetTester t, bool Function() done) async {
      for (var i = 0; i < 60 && !done(); i++) {
        await t.pump();
        await t.runAsync(() => Future<void>.delayed(const Duration(milliseconds: 50)));
      }
      await t.pump();
    }

    Future<void> ready(WidgetTester t, {required bool canPrint}) => t.runAsync(() async {
          s.server.on('POST', '/auth/login', (_) => FakeServer.ok(sessionPayload(canPrint: canPrint)));
          await controller.login('u7', 'clave');
          serveDownload(s.server);
          await s.campaigns.download(1);
        });

    // 2026-11-11: la etiqueta se imprime DESPUÉS de verificar (hallado), con el estado constatado
    Future<void> verify(WidgetTester t, int assetId, String status) => t.runAsync(
        () => s.verifications.save(1, assetId, VerificationDraft(found: true, assetStatus: status)));

    testWidgets('escanear un bien YA verificado: aviso «Verificado», sin «Verificar» y con «Imprimir etiqueta»', (t) async {
      await ready(t, canPrint: true);
      // 101: verificado en el servidor (hallado)
      await t.pumpWidget(wrap(AssetScreen(controller: controller, campaignId: 1, assetId: 101)));
      await settle(t, () => find.byKey(const Key('asset-verified-banner')).evaluate().isNotEmpty);
      expect(find.byKey(const Key('asset-verified-banner')), findsOneWidget);
      expect(find.byKey(const Key('verify-open')), findsNothing);
      expect(find.byKey(const Key('label-open')), findsOneWidget);
      // 102: verificado en el teléfono, pendiente de sincronizar
      await verify(t, 102, 'Bueno');
      await t.pumpWidget(wrap(AssetScreen(key: const Key('otra'), controller: controller, campaignId: 1, assetId: 102)));
      await settle(t, () => find.byKey(const Key('asset-pending-banner')).evaluate().isNotEmpty);
      expect(find.text('Verificado · pendiente de sincronización'), findsOneWidget);
      expect(find.byKey(const Key('verify-open')), findsNothing);
      expect(find.byKey(const Key('label-open')), findsOneWidget);
    });

    testWidgets('Operaciones: la pendiente no enviada tiene «Editar» e imprimir; Editar abre el formulario con lo registrado', (t) async {
      await ready(t, canPrint: true);
      await verify(t, 102, 'Malo');
      await t.pumpWidget(wrap(OperationsScreen(controller: controller, campaignId: 1)));
      final uuid = (await t.runAsync(() async => (await s.database.open()).query('sync_queue')))!.single['op_uuid'] as String;
      await settle(t, () => find.byKey(Key('op-edit-$uuid')).evaluate().isNotEmpty);
      expect(find.byKey(Key('op-print-$uuid')), findsOneWidget);
      await t.tap(find.byKey(Key('op-edit-$uuid')));
      await settle(t, () => find.text('Editar COD102').evaluate().isNotEmpty);
      expect(find.text('Editar COD102'), findsOneWidget);
    });
    testWidgets('ficha sin QR_PRINT: no hay acción de etiqueta y la vista previa rechaza', (t) async {
      await ready(t, canPrint: false);
      await t.pumpWidget(wrap(AssetScreen(controller: controller, campaignId: 1, assetId: 102)));
      await settle(t, () => find.byKey(const Key('verify-open')).evaluate().isNotEmpty);
      expect(find.byKey(const Key('label-open')), findsNothing);
      await t.pumpWidget(wrap(LabelPreviewScreen(controller: controller, campaignId: 1, assetId: 102)));
      await t.pump();
      expect(find.byKey(const Key('print-forbidden')), findsOneWidget);
      expect(find.textContaining('no tiene permiso para imprimir'), findsOneWidget);
    });

    testWidgets('sin verificar no hay etiqueta: ni en la ficha ni en la vista previa', (t) async {
      await ready(t, canPrint: true);
      await t.pumpWidget(wrap(AssetScreen(controller: controller, campaignId: 1, assetId: 102)));
      await settle(t, () => find.byKey(const Key('verify-open')).evaluate().isNotEmpty);
      expect(find.byKey(const Key('label-open')), findsNothing);
      await t.pumpWidget(wrap(LabelPreviewScreen(controller: controller, campaignId: 1, assetId: 102)));
      await settle(t, () => find.textContaining('Primero verifique el bien').evaluate().isNotEmpty);
      expect(find.textContaining('Primero verifique el bien'), findsOneWidget);
      expect(find.byKey(const Key('label-preview')), findsNothing);
    });

    testWidgets('con QR_PRINT y sin internet ni impresora: vista previa y «Configurar impresora»', (t) async {
      await ready(t, canPrint: true);
      await verify(t, 102, 'Bueno');
      await t.pumpWidget(wrap(AssetScreen(controller: controller, campaignId: 1, assetId: 102)));
      await settle(t, () => find.byKey(const Key('label-open')).evaluate().isNotEmpty);
      await t.tap(find.byKey(const Key('label-open')));
      await settle(t, () => find.byKey(const Key('label-preview')).evaluate().isNotEmpty);
      expect(find.byKey(const Key('label-preview')), findsOneWidget);
      expect(find.text('COD102'), findsWidgets);
      expect(find.textContaining('368 × 384 puntos a 203 dpi (sin escalar)'), findsOneWidget);
      expect(find.textContaining('no sirve para medir'), findsOneWidget);
      await reveal(t, find.byKey(const Key('print-stage-prepared')));
      expect(find.byKey(const Key('print-stage-prepared')), findsOneWidget);
      expect(find.byKey(const Key('preview-no-printer')), findsOneWidget);
      expect(find.byKey(const Key('print-configure')), findsOneWidget);
      expect(find.byKey(const Key('print-send')), findsNothing);
    });

    testWidgets('imprimir con impresora simulada: confirmación, «Enviada» y trabajo con el QR del bien', (t) async {
      await ready(t, canPrint: true);
      await verify(t, 102, 'Bueno');
      store.value = _profile();
      await t.pumpWidget(wrap(LabelPreviewScreen(controller: controller, campaignId: 1, assetId: 102)));
      await settle(t, () => find.byKey(const Key('print-send')).evaluate().isNotEmpty);
      await t.tap(find.byKey(const Key('print-send')));
      await t.pumpAndSettle();
      expect(find.text('¿Enviar la etiqueta?'), findsOneWidget);
      await t.tap(find.text('Cancelar'));
      await t.pumpAndSettle();
      expect(bt.writes, isEmpty, reason: 'cancelar no envía nada');
      await t.tap(find.byKey(const Key('print-send')));
      await t.pumpAndSettle();
      await t.tap(find.byKey(const Key('print-confirm')));
      await settle(t, () => bt.jobs.isNotEmpty);
      await reveal(t, find.byKey(const Key('print-stage-sent')));
      expect(find.byKey(const Key('print-stage-sent')), findsOneWidget);
      expect(find.byKey(const Key('print-stage-confirmed')), findsNothing);
      expect(bt.jobs, hasLength(1));
      // El trabajo enviado es la etiqueta del bien (QR = COD102)
      final l = (await t.runAsync(() async => printer.prepare(
          LabelData.fromAsset((await s.assets.detail(1, 102))!, year: 2026, conditions: await s.assets.catalog('cat_conditions')))))!;
      _expectQr(l, 'COD102');
      expect(l.data!.condition, 'BUEN ESTADO');
      expect(bt.jobs.single, const TsplAdapter().buildJob(l.bitmap, _profile()));
    });

    testWidgets('estado del bien: la etiqueta sale con el estado CONSTATADO (verificación pendiente) y se imprime exactamente esa', (t) async {
      await ready(t, canPrint: true);
      store.value = _profile();
      // El bien 104 está «Bueno» en lo descargado; se constata «Para Reparación» y aún no se sincroniza
      await verify(t, 104, 'Para Reparación');
      await t.pumpWidget(wrap(LabelPreviewScreen(controller: controller, campaignId: 1, assetId: 104)));
      await settle(t, () => find.byKey(const Key('print-send')).evaluate().isNotEmpty);
      await reveal(t, find.byKey(const Key('label-condition')));
      expect(find.descendant(of: find.byKey(const Key('label-condition')), matching: find.text('PARA REPARACION')), findsOneWidget);
      await t.tap(find.byKey(const Key('print-send')));
      await t.pumpAndSettle();
      await t.tap(find.byKey(const Key('print-confirm')));
      await settle(t, () => bt.jobs.isNotEmpty);
      expect((await t.runAsync(() => s.assets.detail(1, 104)))!.assetStatus, 'Bueno', reason: 'lo descargado no cambia hasta sincronizar');
      final l = (await t.runAsync(() async => printer.prepare(
          LabelData.fromAsset((await s.assets.labelView(1, 104))!, year: 2026, conditions: await s.assets.catalog('cat_conditions')))))!;
      expect(l.data!.condition, 'PARA REPARACION');
      expect(bt.jobs.single, const TsplAdapter().buildJob(l.bitmap, _profile()), reason: 'lo enviado = lo que muestra la vista previa');
      // Otro bien (102, «Bueno») tiene su propio estado
      final other = (await t.runAsync(() async => LabelData.fromAsset((await s.assets.detail(1, 102))!, year: 2026, conditions: await s.assets.catalog('cat_conditions'))))!;
      expect(other.condition, 'BUEN ESTADO');
    });

    testWidgets('configuración: impresora SIMULADA identificada, sin impresora, seleccionar y persistir', (t) async {
      await t.pumpWidget(wrap(PrinterSettingsScreen(printer: printer)));
      await settle(t, () => find.byKey(const Key('device-00:11:22:33:44:55')).evaluate().isNotEmpty);
      expect(find.byKey(const Key('printer-simulated')), findsOneWidget);
      expect(find.byKey(const Key('printer-none')), findsOneWidget);
      await t.ensureVisible(find.byKey(const Key('device-00:11:22:33:44:55')));
      await t.pumpAndSettle();
      await t.tap(find.descendant(of: find.byKey(const Key('device-00:11:22:33:44:55')), matching: find.text('Seleccionar')));
      await settle(t, () => find.byKey(const Key('printer-name')).evaluate().isNotEmpty);
      expect(store.value?.name, 'IMPRESORA SIMULADA');
      await t.scrollUntilVisible(find.byKey(const Key('printer-state')), -150, scrollable: find.byType(Scrollable).first);
      expect(find.text('Emparejada, sin conectar'), findsOneWidget, reason: 'emparejada no es conectada');
      expect(find.byKey(const Key('printer-profile-problem')), findsOneWidget);
      expect(t.widget<OutlinedButton>(find.byKey(const Key('printer-test'))).onPressed, isNull, reason: 'sin perfil no se prueba');
    });

    testWidgets('configuración: permiso denegado → Permitir; bloqueado → ajustes de la app', (t) async {
      bt.permission = BtPermission.denied;
      bt.permissionAfterRequest = BtPermission.permanentlyDenied;
      await t.pumpWidget(wrap(PrinterSettingsScreen(printer: printer)));
      await settle(t, () => find.byKey(const Key('bt-permission-denied')).evaluate().isNotEmpty);
      expect(find.byKey(const Key('bt-permission-denied')), findsOneWidget);
      await t.tap(find.byKey(const Key('bt-permission-request')));
      await settle(t, () => find.byKey(const Key('bt-permission-blocked')).evaluate().isNotEmpty);
      expect(bt.permissionRequests, 1);
      await t.tap(find.byKey(const Key('bt-open-settings')));
      await t.pump();
      expect(bt.settingsOpened, 1);
    });

    testWidgets('configuración del teléfono (ESC/POS, 300 dpi): sin verificar, aviso de resolución, prueba y verificación medida', (t) async {
      store.value = PrinterConfig.fromJson(jsonDecode(
          '{"address":"00:11:22:33:44:55","name":"IMPRESORA SIMULADA","protocol":"escpos","dpi":300,"print_width_mm":50.0,"gap_mm":2.0}'));
      await t.pumpWidget(wrap(PrinterSettingsScreen(printer: printer)));
      await settle(t, () => find.byKey(const Key('printer-verified')).evaluate().isNotEmpty);
      expect(find.text('Perfil configurado a mano, sin verificar'), findsOneWidget);
      expect(find.textContaining('configurada (el equipo no la informa)'), findsOneWidget);
      expect(find.textContaining('543 × 566 puntos a 300 dpi'), findsOneWidget);
      expect(find.byKey(const Key('printer-dpi-hint')), findsOneWidget);
      await reveal(t, find.byKey(const Key('printer-test')));
      await t.ensureVisible(find.byKey(const Key('printer-test')));
      await t.pumpAndSettle();
      expect(t.widget<OutlinedButton>(find.byKey(const Key('printer-test'))).onPressed, isNotNull);
      await t.tap(find.byKey(const Key('printer-test')));
      await t.pumpAndSettle();
      expect(find.textContaining('Mida con una regla por separado'), findsOneWidget);
      await t.tap(find.byKey(const Key('printer-test-confirm')));
      await settle(t, () => find.byKey(const Key('measure-ok')).evaluate().isNotEmpty);
      expect(bt.jobs, hasLength(1));
      final job = bt.jobs.single;
      expect(job.sublist(2, 10), [0x1D, 0x76, 0x30, 0x00, 68, 0, 566 & 0xFF, 566 >> 8], reason: '543 × 566 puntos (68 bytes por fila), sin avance ni corte');
      expect(job.length, 10 + 68 * 566);
      expect(store.value!.verified, isFalse, reason: 'enviar no verifica: sólo la medición');
      await t.tap(find.byKey(const Key('measure-ok')));
      await settle(t, () => store.value!.verified);
      expect(store.value!.verified, isTrue);
    });

    testWidgets('configuración: Bluetooth apagado', (t) async {
      bt.enabled = false;
      await t.pumpWidget(wrap(PrinterSettingsScreen(printer: printer)));
      await settle(t, () => find.byKey(const Key('bt-off')).evaluate().isNotEmpty);
      expect(find.byKey(const Key('bt-off')), findsOneWidget);
      await reveal(t, find.byKey(const Key('printer-search')));
      expect(t.widget<OutlinedButton>(find.byKey(const Key('printer-search'))).onPressed, isNull);
    });
  });
}
