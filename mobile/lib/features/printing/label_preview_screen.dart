import 'dart:async';
import 'dart:ui' as ui;

import 'package:flutter/material.dart';

import '../../core/app_services.dart';
import '../../core/theme/app_theme.dart';
import '../../shared/ui/components.dart';
import '../assets/asset_repository.dart';
import '../auth/app_controller.dart';
import 'label/label_data.dart';
import 'label/label_renderer.dart';
import 'label_printer_service.dart';
import 'printer_config.dart';
import 'printer_settings_screen.dart';

/// Motivo por el que el usuario de la sesión no puede imprimir etiquetas, o null. Criterio: el permiso QR_PRINT del
/// rol (capacidad `can_print_labels` que envía el servidor) y la vigencia del trabajo sin conexión, como el resto de la app.
String? printBlockReason(AppController controller) {
  final session = controller.session;
  if (session == null || !session.can('can_print_labels')) {
    return 'Su usuario no tiene permiso para imprimir etiquetas (Imprimir etiquetas QR).';
  }
  if (controller.offline?.expired ?? true) {
    return 'Venció el plazo sin conexión: renueve la sesión en línea.';
  }
  return null;
}

/// Vista previa EXACTA (la misma imagen de 1 bit que se envía) y envío con confirmación. Funciona sin internet.
class LabelPreviewScreen extends StatefulWidget {
  const LabelPreviewScreen({super.key, required this.controller, required this.campaignId, required this.assetId});

  final AppController controller;
  final int campaignId;
  final int assetId;

  @override
  State<LabelPreviewScreen> createState() => _LabelPreviewScreenState();
}

class _LabelPreviewScreenState extends State<LabelPreviewScreen> {
  LabelData? _data;
  RenderedLabel? _label;
  ui.Image? _image;
  String? _error;
  PrintOutcome? _outcome;
  bool _sending = false;
  bool _started = false;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (!_started) {
      _started = true;
      _prepare();
    }
  }

  @override
  void dispose() {
    _image?.dispose();
    super.dispose();
  }

  Future<void> _prepare() async {
    final services = AppScope.of(context);
    final printer = services.printer;
    if (printBlockReason(widget.controller) != null) {
      return;   // sin permiso: ni siquiera se generan los datos de la etiqueta
    }
    if (printer == null) {
      setState(() => _error = 'La impresión de etiquetas no está disponible en esta instalación.');
      return;
    }
    try {
      // Con lo constatado: la verificación pendiente (si la hay) manda sobre lo descargado
      final asset = await services.assets.labelView(widget.campaignId, widget.assetId);
      final db = await services.database.open();
      final campaign = await db.query('campaigns', columns: ['year'], where: 'id = ?', whereArgs: [widget.campaignId]);
      if (asset == null || campaign.isEmpty) {
        setState(() => _error = 'El bien ya no está en los datos descargados.');
        return;
      }
      if (!asset.canPrintLabel) {
        setState(() => _error = asset.verificationState == AssetVerificationState.none
            ? 'Primero verifique el bien: la etiqueta se imprime después, con el estado constatado.'
            : 'El bien se registró como NO HALLADO: no se imprime etiqueta.');
        return;
      }
      await printer.load();
      // Estado del bien: el mismo dato y catálogo que muestra la ficha (sin consultas nuevas al servidor)
      final conditions = await services.assets.catalog('cat_conditions');
      final data = LabelData.fromAsset(asset, year: campaign.first['year'] as int, conditions: conditions);
      final label = await printer.prepare(data);
      final image = await _toImage(label);
      if (!mounted) {
        image.dispose();
        return;
      }
      setState(() {
        _data = data;
        _label = label;
        _image?.dispose();
        _image = image;
        _outcome = const PrintOutcome(PrintStage.prepared, 'Etiqueta preparada en el teléfono. Aún no se envió.');
      });
    } on LabelLayoutException catch (e) {
      setState(() => _error = e.message);
    }
  }

  static Future<ui.Image> _toImage(RenderedLabel label) {
    final done = Completer<ui.Image>();
    ui.decodeImageFromPixels(label.bitmap.toRgba(), label.bitmap.width, label.bitmap.height, ui.PixelFormat.rgba8888, done.complete);
    return done.future;
  }

  Future<void> _print() async {
    final printer = AppScope.of(context).printer!;
    final label = _label!;
    final cfg = printer.config;
    if (cfg == null) {
      setState(() => _outcome = const PrintOutcome(PrintStage.failed, 'No hay impresora seleccionada.', code: 'NO_PRINTER'));
      return;
    }
    // Si cambió la resolución del perfil, se vuelve a dibujar (nunca se escala)
    if (label.dpi != printer.dpi) {
      await _prepare();
      if (!mounted) {
        return;
      }
    }
    final ok = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        icon: const Icon(Icons.print_outlined),
        title: const Text('¿Enviar la etiqueta?'),
        content: Text('Se enviará 1 etiqueta del bien ${_data!.code} a ${cfg.name} (${cfg.protocol?.label ?? 'sin protocolo'}, ${cfg.dpi} dpi, '
            '${cfg.paperMode.label.toLowerCase()}).${cfg.verified ? '' : '\n\nEl perfil no está verificado: si el tamaño no es correcto, imprima primero la prueba y mida.'}'),
        actions: [
          TextButton(onPressed: () => Navigator.of(context).pop(false), child: const Text('Cancelar')),
          FilledButton(key: const Key('print-confirm'), onPressed: () => Navigator.of(context).pop(true), child: const Text('Enviar')),
        ],
      ),
    );
    if (ok != true || !mounted) {
      return;
    }
    setState(() => _sending = true);
    final r = await printer.send(_label!);
    if (mounted) {
      setState(() {
        _sending = false;
        _outcome = r;
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    final block = printBlockReason(widget.controller);
    final printer = AppScope.of(context).printer;
    return Scaffold(
      appBar: AppBar(title: Text(_data?.code ?? 'Etiqueta')),
      body: block != null
          ? EmptyState(key: const Key('print-forbidden'), icon: Icons.lock_outline_rounded, tone: AppTone.danger, title: 'No puede imprimir etiquetas', message: block)
          : _error != null
              ? EmptyState(key: const Key('label-error'), icon: Icons.error_outline, tone: AppTone.danger, title: 'No se puede generar la etiqueta', message: _error)
              : _label == null
                  ? const LoadingView(message: 'Preparando la etiqueta…')
                  : Column(children: [
                      Expanded(
                        child: ListView(padding: const EdgeInsets.all(AppSpace.lg), children: [
                          _Preview(image: _image!),
                          const SizedBox(height: AppSpace.md),
                          _LabelFacts(label: _label!),
                          for (final w in _label!.warnings) ...[
                            const SizedBox(height: AppSpace.sm),
                            NoticeCard(tone: AppTone.warning, message: w),
                          ],
                          const SizedBox(height: AppSpace.md),
                          if (printer != null) _PrinterSummary(printer: printer),
                          const SizedBox(height: AppSpace.md),
                          if (_outcome != null) _OutcomeCard(outcome: _outcome!),
                        ]),
                      ),
                      _PrintBar(
                        sending: _sending,
                        hasPrinter: printer?.config != null,
                        onPrint: _print,
                        onConfigure: () => Navigator.of(context)
                            .push(MaterialPageRoute<void>(builder: (_) => PrinterSettingsScreen(printer: printer!)))
                            .then((_) => _prepare()),
                      ),
                    ]),
    );
  }
}

class _Preview extends StatelessWidget {
  const _Preview({required this.image});

  final ui.Image image;

  @override
  Widget build(BuildContext context) {
    return Semantics(
      label: 'Vista previa de la etiqueta de ${formatMm(LabelSpec.widthMm)} por ${formatMm(LabelSpec.heightMm)} milímetros',
      child: Container(
        decoration: BoxDecoration(color: AppColors.neutralSurface, borderRadius: AppRadius.card),
        padding: const EdgeInsets.all(AppSpace.lg),
        child: Center(
          child: ConstrainedBox(
            constraints: const BoxConstraints(maxWidth: 320),
            child: AspectRatio(
              aspectRatio: 1,
              child: DecoratedBox(
                decoration: const BoxDecoration(color: Colors.white, boxShadow: AppShadow.soft),
                // Sin suavizado: se ven los puntos reales que recibirá la impresora
                child: RawImage(key: const Key('label-preview'), image: image, filterQuality: FilterQuality.none, fit: BoxFit.contain),
              ),
            ),
          ),
        ),
      ),
    );
  }
}

class _LabelFacts extends StatelessWidget {
  const _LabelFacts({required this.label});

  final RenderedLabel label;

  @override
  Widget build(BuildContext context) {
    final b = label.bitmap;
    String mm(double v) => v.toStringAsFixed(2).replaceAll('.', ',');
    return SectionCard(
      title: 'Etiqueta',
      icon: Icons.qr_code_2_rounded,
      child: Column(children: [
        InfoRow(label: 'Contenido', value: '${mm(label.widthMm)} × ${mm(label.heightMm)} mm · ${b.width} × ${b.height} puntos a ${label.dpi} dpi (sin escalar)'),
        const InfoRow(label: 'Vista previa', value: 'Ampliada en pantalla: no sirve para medir; mida la etiqueta impresa'),
        InfoRow(label: 'Contenido del QR', value: label.qrContent),
        if (label.data != null) InfoRow(key: const Key('label-condition'), label: 'Estado del bien', value: label.data!.condition),
        InfoRow(label: 'QR', value: '${label.qrModules} × ${label.qrModules} módulos + zona de silencio de 4 · ${label.modulePx} puntos por módulo (${mm(label.moduleMm)} mm)'),
      ]),
    );
  }
}

class _PrinterSummary extends StatelessWidget {
  const _PrinterSummary({required this.printer});

  final LabelPrinterService printer;

  @override
  Widget build(BuildContext context) {
    return ListenableBuilder(
      listenable: printer,
      builder: (context, _) {
        final cfg = printer.config;
        return SectionCard(
          title: 'Impresora',
          icon: Icons.print_outlined,
          trailing: StatusBadge(key: const Key('preview-printer-state'), label: printer.state.label, tone: _tone(printer.state), dense: true),
          child: cfg == null
              ? const Text('Sin impresora seleccionada. Puede ver la etiqueta; para imprimir, configure una impresora.', key: Key('preview-no-printer'))
              : Column(children: [
                  InfoRow(label: 'Equipo', value: cfg.name),
                  InfoRow(label: 'Protocolo', value: cfg.protocol?.label ?? 'Sin indicar'),
                  InfoRow(label: 'Papel', value: cfg.paperMode.label),
                  if (cfg.profileProblem != null) NoticeCard(tone: AppTone.warning, message: cfg.profileProblem!)
                  else if (!cfg.verified)
                    NoticeCard(
                      key: const Key('preview-unverified'),
                      tone: AppTone.warning,
                      icon: Icons.straighten_rounded,
                      message: 'Perfil sin verificar: la resolución y el ancho se introdujeron a mano. Antes de imprimir bienes, '
                          'use «Probar» en la configuración y mida el cuadro de ${LabelSpec.sizeText}.',
                    ),
                ]),
        );
      },
    );
  }

  static AppTone _tone(PrinterLinkState s) => switch (s) {
        PrinterLinkState.connected => AppTone.success,
        PrinterLinkState.noPrinter || PrinterLinkState.notConnected || PrinterLinkState.unknown => AppTone.neutral,
        PrinterLinkState.connecting => AppTone.info,
        _ => AppTone.warning,
      };
}

class _OutcomeCard extends StatelessWidget {
  const _OutcomeCard({required this.outcome});

  final PrintOutcome outcome;

  @override
  Widget build(BuildContext context) {
    final (label, tone, icon) = switch (outcome.stage) {
      PrintStage.prepared => ('Preparada', AppTone.neutral, Icons.hourglass_empty_rounded),
      PrintStage.sent => ('Enviada', AppTone.info, Icons.send_rounded),
      PrintStage.confirmed => ('Confirmada por la impresora', AppTone.success, Icons.task_alt_rounded),
      PrintStage.failed => ('Error', AppTone.danger, Icons.error_outline),
    };
    return SectionCard(
      key: const Key('print-outcome'),
      tone: outcome.stage == PrintStage.failed ? AppTone.danger : null,
      title: 'Estado del envío',
      icon: Icons.receipt_long_outlined,
      trailing: StatusBadge(key: Key('print-stage-${outcome.stage.name}'), label: label, tone: tone, icon: icon, dense: true),
      child: Text(outcome.message),
    );
  }
}

class _PrintBar extends StatelessWidget {
  const _PrintBar({required this.sending, required this.hasPrinter, required this.onPrint, required this.onConfigure});

  final bool sending;
  final bool hasPrinter;
  final VoidCallback onPrint;
  final VoidCallback onConfigure;

  @override
  Widget build(BuildContext context) {
    return Container(
      width: double.infinity,
      decoration: const BoxDecoration(color: AppColors.surface, border: Border(top: BorderSide(color: AppColors.border))),
      padding: const EdgeInsets.fromLTRB(AppSpace.lg, AppSpace.md, AppSpace.lg, AppSpace.md),
      child: SafeArea(
        top: false,
        child: hasPrinter
            ? Row(children: [
                IconButton.outlined(key: const Key('print-settings'), onPressed: onConfigure, icon: const Icon(Icons.settings_outlined), tooltip: 'Impresora'),
                const SizedBox(width: AppSpace.sm),
                Expanded(
                  child: FilledButton.icon(
                    key: const Key('print-send'),
                    onPressed: sending ? null : onPrint,
                    icon: sending
                        ? const SizedBox(width: 18, height: 18, child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white))
                        : const Icon(Icons.print_rounded),
                    label: Text(sending ? 'Enviando…' : 'Imprimir'),
                  ),
                ),
              ])
            : FilledButton.icon(
                key: const Key('print-configure'),
                onPressed: onConfigure,
                icon: const Icon(Icons.settings_bluetooth_rounded),
                label: const Text('Configurar impresora'),
              ),
      ),
    );
  }
}
