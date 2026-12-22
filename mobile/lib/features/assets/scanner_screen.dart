import 'package:flutter/material.dart';
import 'package:mobile_scanner/mobile_scanner.dart';

import '../../core/theme/app_theme.dart';
import '../../shared/ui/components.dart';

/// Lector de QR. El contenido del QR de INVENT es el código patrimonial (QrService::content); los QR antiguos traen
/// la URL …/bienes/ficha/{id}, que también se acepta. Devuelve el texto leído o escrito a mano.
/// (Rediseño visual: el lector, los formatos y la detección no cambian.)
class ScannerScreen extends StatefulWidget {
  const ScannerScreen({super.key});

  @override
  State<ScannerScreen> createState() => _ScannerScreenState();
}

class _ScannerScreenState extends State<ScannerScreen> {
  final MobileScannerController _camera = MobileScannerController(formats: const [BarcodeFormat.qrCode]);
  final TextEditingController _manual = TextEditingController();
  bool _done = false;

  @override
  void dispose() {
    _camera.dispose();
    _manual.dispose();
    super.dispose();
  }

  void _finish(String? value) {
    final v = value?.trim() ?? '';
    if (_done || v.isEmpty) {
      return;
    }
    setState(() => _done = true);   // muestra «Procesando…» mientras se cierra el lector
    Navigator.of(context).pop(v);
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: const Text('Escanear código'),
        leading: IconButton(tooltip: 'Cancelar', icon: const Icon(Icons.close_rounded), onPressed: () => Navigator.of(context).pop()),
      ),
      body: SafeArea(
        child: Column(children: [
          Expanded(
            child: Padding(
              padding: const EdgeInsets.fromLTRB(AppSpace.lg, AppSpace.sm, AppSpace.lg, 0),
              child: ClipRRect(
                borderRadius: BorderRadius.circular(AppRadius.xl),
                child: ColoredBox(
                  color: const Color(0xFF0E1A2B),
                  child: Stack(fit: StackFit.expand, children: [
                    MobileScanner(
                      controller: _camera,
                      onDetect: (capture) {
                        for (final b in capture.barcodes) {
                          if ((b.rawValue ?? '').isNotEmpty) {
                            _finish(b.rawValue);
                            return;
                          }
                        }
                      },
                      errorBuilder: (context, error) => _CameraError(error.errorCode),
                    ),
                    const IgnorePointer(child: _ScanFrame()),
                    Positioned(
                      left: AppSpace.lg,
                      right: AppSpace.lg,
                      bottom: AppSpace.lg,
                      child: IgnorePointer(
                        child: Container(
                          padding: const EdgeInsets.symmetric(horizontal: AppSpace.md, vertical: AppSpace.sm),
                          decoration: BoxDecoration(color: Colors.black.withValues(alpha: 0.55), borderRadius: AppRadius.control),
                          child: Row(mainAxisSize: MainAxisSize.min, mainAxisAlignment: MainAxisAlignment.center, children: [
                            if (_done) ...[
                              const SizedBox(width: 16, height: 16, child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white)),
                              const SizedBox(width: AppSpace.sm),
                            ],
                            Flexible(
                              child: Text(
                                _done ? 'Procesando código…' : 'Centre el QR de la etiqueta dentro del marco',
                                textAlign: TextAlign.center,
                                style: const TextStyle(color: Colors.white, fontWeight: FontWeight.w600),
                              ),
                            ),
                          ]),
                        ),
                      ),
                    ),
                  ]),
                ),
              ),
            ),
          ),
          Padding(
            padding: const EdgeInsets.all(AppSpace.lg),
            child: Row(children: [
              Expanded(
                child: TextField(
                  key: const Key('manual-code'),
                  controller: _manual,
                  textCapitalization: TextCapitalization.characters,
                  textInputAction: TextInputAction.search,
                  decoration: const InputDecoration(labelText: 'O escriba el código patrimonial', prefixIcon: Icon(Icons.keyboard_outlined)),
                  onSubmitted: _finish,
                ),
              ),
              const SizedBox(width: AppSpace.sm),
              SizedBox(
                height: 52,
                child: FilledButton(key: const Key('manual-go'), onPressed: () => _finish(_manual.text), child: const Text('Buscar')),
              ),
            ]),
          ),
        ]),
      ),
    );
  }
}

/// Marco de escaneo: esquinas visibles sobre la vista de la cámara (sin animaciones).
class _ScanFrame extends StatelessWidget {
  const _ScanFrame();

  @override
  Widget build(BuildContext context) {
    return LayoutBuilder(builder: (context, c) {
      final side = (c.biggest.shortestSide * 0.68).clamp(160.0, 320.0);
      return Center(child: SizedBox.square(dimension: side, child: CustomPaint(painter: _CornersPainter())));
    });
  }
}

class _CornersPainter extends CustomPainter {
  @override
  void paint(Canvas canvas, Size size) {
    final p = Paint()
      ..color = Colors.white
      ..strokeWidth = 4
      ..style = PaintingStyle.stroke
      ..strokeCap = StrokeCap.round;
    final l = size.width * 0.18;
    final w = size.width, h = size.height;
    for (final pts in [
      [Offset(0, l), Offset.zero, Offset(l, 0)],
      [Offset(w - l, 0), Offset(w, 0), Offset(w, l)],
      [Offset(0, h - l), Offset(0, h), Offset(l, h)],
      [Offset(w - l, h), Offset(w, h), Offset(w, h - l)],
    ]) {
      canvas.drawPath(Path()..moveTo(pts[0].dx, pts[0].dy)..lineTo(pts[1].dx, pts[1].dy)..lineTo(pts[2].dx, pts[2].dy), p);
    }
  }

  @override
  bool shouldRepaint(covariant CustomPainter oldDelegate) => false;
}

/// Cámara no disponible (permiso denegado u otro error): se explica y queda la entrada manual.
class _CameraError extends StatelessWidget {
  const _CameraError(this.code);

  final MobileScannerErrorCode code;

  @override
  Widget build(BuildContext context) {
    final denied = code == MobileScannerErrorCode.permissionDenied;
    return ColoredBox(
      color: AppColors.background,
      child: Center(
        child: SingleChildScrollView(
          child: EmptyState(
            icon: denied ? Icons.no_photography_outlined : Icons.videocam_off_outlined,
            tone: AppTone.warning,
            title: denied ? 'Sin permiso de cámara' : 'La cámara no está disponible',
            message: 'No se pudo usar la cámara (${code.name}). Escriba el código. '
                '${denied ? 'Para escanear, permita la cámara en Ajustes > Aplicaciones > INVENT > Permisos.' : ''}',
          ),
        ),
      ),
    );
  }
}
