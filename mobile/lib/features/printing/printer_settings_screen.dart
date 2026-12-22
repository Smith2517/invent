import 'package:flutter/material.dart';

import '../../core/theme/app_theme.dart';
import '../../shared/ui/components.dart';
import 'bluetooth_transport.dart';
import 'label/label_renderer.dart';
import 'label_printer_service.dart';
import 'printer_config.dart';

/// Configuración de la impresora de etiquetas: impresora predeterminada, estado real del enlace, perfil (protocolo,
/// resolución y ancho útil), búsqueda, conexión y prueba. Nada de esto usa la red ni el servidor.
class PrinterSettingsScreen extends StatefulWidget {
  const PrinterSettingsScreen({super.key, required this.printer});

  final LabelPrinterService printer;

  @override
  State<PrinterSettingsScreen> createState() => _PrinterSettingsScreenState();
}

class _PrinterSettingsScreenState extends State<PrinterSettingsScreen> with WidgetsBindingObserver {
  List<BtDevice>? _bonded;
  List<BtDevice>? _found;
  bool _searching = false;
  String? _listError;

  LabelPrinterService get _p => widget.printer;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
    _p.load().then((_) => _loadBonded());
  }

  @override
  void dispose() {
    WidgetsBinding.instance.removeObserver(this);
    super.dispose();
  }

  // Al volver de los ajustes de Android (permisos o Bluetooth) se vuelve a comprobar todo
  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    if (state == AppLifecycleState.resumed) {
      _p.refresh().then((_) => _loadBonded());
    }
  }

  bool get _canList => switch (_p.state) {
        PrinterLinkState.noPrinter || PrinterLinkState.notConnected || PrinterLinkState.connected || PrinterLinkState.connecting || PrinterLinkState.error => true,
        _ => false,
      };

  Future<void> _loadBonded() async {
    if (!_canList) {
      setState(() => _bonded = null);
      return;
    }
    try {
      final list = await _p.bondedDevices();
      if (mounted) {
        setState(() {
          _bonded = list;
          _listError = null;
        });
      }
    } on BluetoothFailure catch (e) {
      if (mounted) {
        setState(() => _listError = e.message);
      }
    }
  }

  Future<void> _search() async {
    setState(() {
      _searching = true;
      _listError = null;
    });
    try {
      final bonded = await _p.bondedDevices();
      final found = await _p.discover();
      if (mounted) {
        setState(() {
          _bonded = bonded;
          _found = found.where((d) => !bonded.any((b) => b.address == d.address)).toList();
        });
      }
    } on BluetoothFailure catch (e) {
      if (mounted) {
        setState(() => _listError = e.message);
      }
      await _p.refresh();
    } finally {
      if (mounted) {
        setState(() => _searching = false);
      }
    }
  }

  Future<void> _select(BtDevice d) async {
    final messenger = ScaffoldMessenger.of(context);
    try {
      await _p.select(d);
      messenger.showSnackBar(SnackBar(content: Text('${d.displayName} es ahora la impresora predeterminada.')));
    } on BluetoothFailure catch (e) {
      messenger.showSnackBar(SnackBar(content: Text(e.message)));
    }
  }

  Future<void> _requestPermission() async {
    await _p.requestPermissions();
    await _loadBonded();
  }

  Future<void> _test() async {
    final messenger = ScaffoldMessenger.of(context);
    final cfg = _p.config!;
    final paper = cfg.expectedPaperMm;
    final ok = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        icon: const Icon(Icons.print_outlined),
        title: const Text('¿Imprimir una etiqueta de prueba?'),
        content: Text('Se envía un cuadro de ${LabelSpec.sizeText} (${cfg.labelDots} × ${cfg.labelHeightDots} puntos a ${cfg.dpi} dpi) con marcas cada 5 mm, '
            'sin datos de bienes.\n\nMida con una regla por separado: el ancho y el alto del cuadro, y el papel total que salió'
            '${paper == null ? '' : ' (esperado ≈ ${formatMm((paper * 10).roundToDouble() / 10)} mm más los márgenes del equipo)'}.'),
        actions: [
          TextButton(onPressed: () => Navigator.of(context).pop(false), child: const Text('Cancelar')),
          FilledButton(key: const Key('printer-test-confirm'), onPressed: () => Navigator.of(context).pop(true), child: const Text('Enviar prueba')),
        ],
      ),
    );
    if (ok != true) {
      return;
    }
    try {
      final label = await _p.prepareTest();
      final r = await _p.send(label);
      messenger.showSnackBar(SnackBar(content: Text(r.message)));
      if (!r.ok || !mounted) {
        return;
      }
      // Sólo quien mide puede confirmar el tamaño: la app no ve el papel
      final measured = await showDialog<bool>(
        context: context,
        builder: (context) => AlertDialog(
          icon: const Icon(Icons.straighten_rounded),
          title: const Text('¿Cuánto mide el cuadro impreso?'),
          content: Text('Si salió completo y mide ${LabelSpec.sizeText}, el perfil queda verificado. Si mide otra cosa, '
              'revise la resolución y el ancho útil en «Perfil» (por ejemplo, ≈ 71 mm indica 300 dpi configurados en un equipo de 203 dpi).'),
          actions: [
            TextButton(key: const Key('measure-no'), onPressed: () => Navigator.of(context).pop(false), child: Text('No mide ${LabelSpec.sizeText} / no medí')),
            FilledButton(key: const Key('measure-ok'), onPressed: () => Navigator.of(context).pop(true), child: Text('Mide ${LabelSpec.sizeText}')),
          ],
        ),
      );
      if (measured == true) {
        await _p.updateProfile(_p.config!.withVerified(true));
      }
    } on LabelLayoutException catch (e) {
      messenger.showSnackBar(SnackBar(content: Text(e.message)));
    }
  }

  Future<void> _editProfile() async {
    final cfg = _p.config;
    if (cfg == null) {
      return;
    }
    final updated = await showModalBottomSheet<PrinterConfig>(
      context: context,
      isScrollControlled: true,
      builder: (context) => _ProfileSheet(config: cfg),
    );
    if (updated != null) {
      await _p.updateProfile(updated);
    }
  }

  Future<void> _forget() async {
    final ok = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('¿Quitar la impresora?'),
        content: const Text('Se olvida la impresora predeterminada y su perfil en este teléfono. No se desempareja en Android.'),
        actions: [
          TextButton(onPressed: () => Navigator.of(context).pop(false), child: const Text('Cancelar')),
          FilledButton(key: const Key('printer-forget-confirm'), onPressed: () => Navigator.of(context).pop(true), child: const Text('Quitar')),
        ],
      ),
    );
    if (ok == true) {
      await _p.forget();
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Impresora de etiquetas')),
      body: ListenableBuilder(
        listenable: _p,
        builder: (context, _) => RefreshIndicator(
          onRefresh: () async {
            await _p.refresh();
            await _loadBonded();
          },
          child: ListView(padding: const EdgeInsets.all(AppSpace.lg), children: [
            if (_p.simulated) ...[
              const NoticeCard(
                key: Key('printer-simulated'),
                tone: AppTone.warning,
                icon: Icons.science_outlined,
                title: 'Impresora SIMULADA',
                message: 'Entorno de prueba: no hay una impresora física. Nada de lo que se ve aquí valida la impresión real.',
              ),
              const SizedBox(height: AppSpace.md),
            ],
            _AdapterNotice(state: _p.state, onRequest: _requestPermission, printer: _p),
            _SelectedCard(
              printer: _p,
              onConnect: _p.busy ? null : () => _p.connect(),
              onDisconnect: _p.busy ? null : () => _p.disconnect(),
              onTest: _p.busy ? null : _test,
              onEdit: _editProfile,
              onForget: _forget,
            ),
            const SizedBox(height: AppSpace.md),
            SectionCard(
              title: 'Buscar y seleccionar',
              icon: Icons.bluetooth_searching_rounded,
              subtitle: Text('Emparejados en Android y equipos visibles cerca', style: Theme.of(context).textTheme.bodySmall),
              child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
                OutlinedButton.icon(
                  key: const Key('printer-search'),
                  onPressed: _searching || !_canList ? null : _search,
                  icon: _searching
                      ? const SizedBox(width: 18, height: 18, child: CircularProgressIndicator(strokeWidth: 2))
                      : const Icon(Icons.search_rounded),
                  label: Text(_searching ? 'Buscando (10 s)…' : 'Buscar impresoras'),
                ),
                if (_listError != null) ...[
                  const SizedBox(height: AppSpace.sm),
                  NoticeCard(tone: AppTone.danger, message: _listError!),
                ],
                const SizedBox(height: AppSpace.sm),
                if (_bonded != null) ...[
                  Text('Emparejados', style: Theme.of(context).textTheme.labelMedium),
                  if (_bonded!.isEmpty)
                    const Padding(
                      padding: EdgeInsets.symmetric(vertical: AppSpace.sm),
                      child: Text('No hay equipos emparejados. Empareje la impresora en Ajustes › Bluetooth o use «Buscar».', key: Key('printer-no-devices')),
                    ),
                  for (final d in _bonded!) _DeviceTile(device: d, selected: _p.config?.address == d.address, onSelect: () => _select(d)),
                ],
                if (_found != null) ...[
                  const SizedBox(height: AppSpace.sm),
                  Text('Visibles (sin emparejar)', style: Theme.of(context).textTheme.labelMedium),
                  if (_found!.isEmpty)
                    const Padding(padding: EdgeInsets.symmetric(vertical: AppSpace.sm), child: Text('No se encontraron otros equipos.')),
                  for (final d in _found!) _DeviceTile(device: d, selected: false, onSelect: () => _select(d)),
                ],
              ]),
            ),
            const SizedBox(height: AppSpace.md),
            NoticeCard(
              tone: AppTone.neutral,
              icon: Icons.info_outline,
              message: 'Requisitos de la impresora: etiqueta de ${LabelSpec.sizeText}, ancho útil del cabezal ≥ ${LabelSpec.widthText} (rollo de 58 mm), '
                  '203 o 300 dpi, Bluetooth clásico (SPP) y protocolo TSPL, ZPL o ESC/POS documentado.',
            ),
          ]),
        ),
      ),
    );
  }
}

/// Avisos que impiden usar el Bluetooth, con la acción que corresponde a cada uno.
class _AdapterNotice extends StatelessWidget {
  const _AdapterNotice({required this.state, required this.onRequest, required this.printer});

  final PrinterLinkState state;
  final VoidCallback onRequest;
  final LabelPrinterService printer;

  @override
  Widget build(BuildContext context) {
    final Widget? notice = switch (state) {
      PrinterLinkState.unsupported => const NoticeCard(key: Key('bt-unsupported'), tone: AppTone.danger, message: 'Este teléfono no tiene Bluetooth.'),
      PrinterLinkState.bluetoothOff => NoticeCard(
          key: const Key('bt-off'),
          tone: AppTone.warning,
          icon: Icons.bluetooth_disabled_rounded,
          title: 'Bluetooth apagado',
          message: 'Encienda el Bluetooth para buscar y usar la impresora.',
          action: TextButton(onPressed: () => printer.transport.openBluetoothSettings(), child: const Text('Abrir ajustes de Bluetooth')),
        ),
      PrinterLinkState.permissionDenied => NoticeCard(
          key: const Key('bt-permission-denied'),
          tone: AppTone.warning,
          icon: Icons.lock_outline_rounded,
          title: 'Permiso de dispositivos cercanos',
          message: 'La app necesita este permiso sólo para buscar y conectar la impresora. No usa su ubicación.',
          action: TextButton(key: const Key('bt-permission-request'), onPressed: onRequest, child: const Text('Permitir')),
        ),
      PrinterLinkState.permissionPermanentlyDenied => NoticeCard(
          key: const Key('bt-permission-blocked'),
          tone: AppTone.danger,
          icon: Icons.block_rounded,
          title: 'Permiso denegado de forma permanente',
          message: 'Android ya no muestra la solicitud. Actívelo en Ajustes › Aplicaciones › INVENT › Permisos › Dispositivos cercanos.',
          action: TextButton(key: const Key('bt-open-settings'), onPressed: () => printer.transport.openAppSettings(), child: const Text('Abrir ajustes de la app')),
        ),
      _ => null,
    };
    if (notice == null) {
      return const SizedBox.shrink();
    }
    return Padding(padding: const EdgeInsets.only(bottom: AppSpace.md), child: notice);
  }
}

class _SelectedCard extends StatelessWidget {
  const _SelectedCard({required this.printer, this.onConnect, this.onDisconnect, this.onTest, required this.onEdit, required this.onForget});

  final LabelPrinterService printer;
  final VoidCallback? onConnect;
  final VoidCallback? onDisconnect;
  final VoidCallback? onTest;
  final VoidCallback onEdit;
  final VoidCallback onForget;

  static AppTone tone(PrinterLinkState s) => switch (s) {
        PrinterLinkState.connected => AppTone.success,
        PrinterLinkState.connecting || PrinterLinkState.unknown => AppTone.info,
        PrinterLinkState.notConnected || PrinterLinkState.noPrinter => AppTone.neutral,
        PrinterLinkState.bluetoothOff || PrinterLinkState.permissionDenied => AppTone.warning,
        _ => AppTone.danger,
      };

  static IconData icon(PrinterLinkState s) => switch (s) {
        PrinterLinkState.connected => Icons.bluetooth_connected_rounded,
        PrinterLinkState.connecting => Icons.bluetooth_searching_rounded,
        PrinterLinkState.bluetoothOff => Icons.bluetooth_disabled_rounded,
        PrinterLinkState.notConnected => Icons.link_off_rounded,
        PrinterLinkState.error => Icons.error_outline,
        _ => Icons.print_disabled_outlined,
      };

  @override
  Widget build(BuildContext context) {
    final cfg = printer.config;
    final state = printer.state;
    // El estado del enlace sólo se muestra junto a la impresora elegida
    final linkState = cfg == null && state != PrinterLinkState.noPrinter ? null : state;
    return SectionCard(
      title: 'Impresora predeterminada',
      icon: Icons.print_outlined,
      trailing: linkState == null
          ? null
          : StatusBadge(key: const Key('printer-state'), label: linkState.label, tone: tone(linkState), icon: icon(linkState), dense: true),
      child: cfg == null
          ? const EmptyState(
              key: Key('printer-none'),
              icon: Icons.print_disabled_outlined,
              tone: AppTone.neutral,
              title: 'Sin impresora seleccionada',
              message: 'Puede seguir usando la app y ver la vista previa de las etiquetas. Para imprimir, elija una impresora abajo.',
            )
          : Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
              Text(cfg.name, key: const Key('printer-name'), style: Theme.of(context).textTheme.titleMedium),
              Text(cfg.address, style: Theme.of(context).textTheme.bodySmall),
              const SizedBox(height: AppSpace.sm),
              const InfoRow(label: 'Conexión', value: 'Bluetooth clásico (SPP)'),
              const SizedBox(height: AppSpace.xs),
              // Nada de esto lo informa el equipo: se distingue lo configurado de lo verificado con una prueba medida
              StatusBadge(
                key: const Key('printer-verified'),
                label: cfg.verified ? 'Perfil verificado con la prueba impresa (${LabelSpec.sizeText} medidos)' : 'Perfil configurado a mano, sin verificar',
                tone: cfg.verified ? AppTone.success : AppTone.warning,
                icon: cfg.verified ? Icons.straighten_rounded : Icons.edit_note_rounded,
                dense: true,
              ),
              const SizedBox(height: AppSpace.xs),
              InfoRow(label: 'Protocolo', value: cfg.protocol == null ? 'Sin indicar (no se envía nada)' : '${cfg.protocol!.description} · configurado'),
              InfoRow(label: 'Resolución', value: '${cfg.dpi} dpi · configurada (el equipo no la informa)'),
              InfoRow(
                label: 'Ancho útil del cabezal',
                value: cfg.printWidthMm == null ? 'Sin indicar' : '${formatMm(cfg.printWidthMm!)} mm = ${cfg.printableDots} puntos · configurado',
              ),
              InfoRow(
                label: 'Contenido de la etiqueta',
                value: '${LabelSpec.sizeText} = ${cfg.labelDots} × ${cfg.labelHeightDots} puntos a ${cfg.dpi} dpi (1 punto de imagen = 1 punto físico)',
              ),
              InfoRow(label: 'Papel', value: cfg.paperMode.label),
              if (cfg.paperMode == PaperMode.continuous)
                InfoRow(label: 'Avance final', value: cfg.feedMm == 0 ? 'Ninguno' : '${formatMm(cfg.feedMm)} mm')
              else ...[
                InfoRow(label: 'Alto de etiqueta del rollo', value: cfg.labelHeightMm == null ? 'Sin indicar' : '${formatMm(cfg.labelHeightMm!)} mm'),
                InfoRow(
                  label: cfg.paperMode == PaperMode.gap ? 'Separación' : 'Alto de la marca',
                  value: cfg.gapMm == null ? 'Sin indicar' : '${formatMm(cfg.gapMm!)} mm',
                ),
              ],
              if (cfg.expectedPaperMm != null)
                InfoRow(label: 'Papel por etiqueta (esperado)', value: '≈ ${formatMm((cfg.expectedPaperMm! * 10).roundToDouble() / 10)} mm, más los márgenes mecánicos del equipo'),
              if (cfg.protocol == PrinterProtocol.escpos && cfg.dpi == 300) ...[
                const SizedBox(height: AppSpace.sm),
                const NoticeCard(
                  key: Key('printer-dpi-hint'),
                  tone: AppTone.warning,
                  icon: Icons.help_outline,
                  message: 'Las impresoras ESC/POS de rollo de 58 mm suelen ser de 203 dpi (384 puntos = 48 mm útiles). Si el equipo '
                      'es de 203 dpi y aquí dice 300, todo sale 1,48 veces más grande. Confírmelo con la ficha técnica o con la prueba medida.',
                ),
              ],
              if (cfg.profileProblem != null) ...[
                const SizedBox(height: AppSpace.sm),
                NoticeCard(key: const Key('printer-profile-problem'), tone: AppTone.warning, message: cfg.profileProblem!),
              ],
              if (state == PrinterLinkState.error && printer.lastError != null) ...[
                const SizedBox(height: AppSpace.sm),
                NoticeCard(key: const Key('printer-error'), tone: AppTone.danger, title: 'Error de comunicación', message: printer.lastError!),
              ],
              const SizedBox(height: AppSpace.md),
              Wrap(spacing: AppSpace.sm, runSpacing: AppSpace.sm, children: [
                if (state == PrinterLinkState.connected)
                  OutlinedButton.icon(key: const Key('printer-disconnect'), onPressed: onDisconnect, icon: const Icon(Icons.link_off_rounded), label: const Text('Desconectar'))
                else
                  FilledButton.icon(
                    key: const Key('printer-connect'),
                    onPressed: state == PrinterLinkState.notConnected || state == PrinterLinkState.error ? onConnect : null,
                    icon: const Icon(Icons.bluetooth_connected_rounded),
                    label: const Text('Conectar'),
                  ),
                OutlinedButton.icon(key: const Key('printer-edit'), onPressed: onEdit, icon: const Icon(Icons.tune_rounded), label: const Text('Perfil')),
                OutlinedButton.icon(
                  key: const Key('printer-test'),
                  onPressed: cfg.profileProblem == null ? onTest : null,
                  icon: const Icon(Icons.grid_on_rounded),
                  label: const Text('Probar'),
                ),
                TextButton(key: const Key('printer-forget'), onPressed: onForget, child: const Text('Quitar')),
              ]),
            ]),
    );
  }
}

class _DeviceTile extends StatelessWidget {
  const _DeviceTile({required this.device, required this.selected, required this.onSelect});

  final BtDevice device;
  final bool selected;
  final VoidCallback onSelect;

  @override
  Widget build(BuildContext context) {
    return ListTile(
      key: Key('device-${device.address}'),
      contentPadding: EdgeInsets.zero,
      leading: Icon(device.looksLikePrinter ? Icons.print_outlined : Icons.bluetooth_rounded),
      title: Text(device.displayName),
      subtitle: Text(device.leOnly ? '${device.address} · sólo BLE: no compatible' : device.address),
      trailing: selected
          ? const StatusBadge(label: 'Elegida', tone: AppTone.success, icon: Icons.check_rounded, dense: true)
          : TextButton(onPressed: device.leOnly ? null : onSelect, child: const Text('Seleccionar')),
    );
  }
}

/// Perfil de la impresora: lo que la app no puede averiguar sola (lo dice el manual del modelo).
class _ProfileSheet extends StatefulWidget {
  const _ProfileSheet({required this.config});

  final PrinterConfig config;

  @override
  State<_ProfileSheet> createState() => _ProfileSheetState();
}

class _ProfileSheetState extends State<_ProfileSheet> {
  late PrinterProtocol? _protocol = widget.config.protocol;
  late int _dpi = widget.config.dpi;
  late PaperMode _mode = widget.config.paperMode;
  late final _width = TextEditingController(text: _text(widget.config.printWidthMm));
  late final _height = TextEditingController(text: _text(widget.config.labelHeightMm));
  late final _gap = TextEditingController(text: _text(widget.config.gapMm));
  late final _feed = TextEditingController(text: _text(widget.config.feedMm));
  String? _error;

  static String _text(double? v) => v == null ? '' : formatMm(v);
  static double? _num(TextEditingController c) => double.tryParse(c.text.replaceAll(',', '.').trim());

  List<PaperMode> get _modes => _protocol?.paperModes ?? PaperMode.values;

  @override
  void dispose() {
    _width.dispose();
    _height.dispose();
    _gap.dispose();
    _feed.dispose();
    super.dispose();
  }

  void _save() {
    final width = _num(_width);
    if (width == null || width <= 0 || width > 120) {
      setState(() => _error = 'Indique el ancho útil del cabezal en mm (ficha técnica; no el ancho del rollo).');
      return;
    }
    final mode = _modes.contains(_mode) ? _mode : PaperMode.continuous;
    double? height;
    double? gap;
    var feed = 0.0;
    if (mode == PaperMode.continuous) {
      final f = _feed.text.trim().isEmpty ? 0.0 : _num(_feed);
      if (f == null || f < 0 || f > 100) {
        setState(() => _error = 'Avance final no válido (0 a 100 mm).');
        return;
      }
      feed = f;
    } else {
      height = _num(_height);
      gap = _num(_gap);
      if (height == null || height <= 0 || height > 300 || gap == null || gap < 0 || gap > 20) {
        setState(() => _error = 'Indique el alto de la etiqueta y la separación o marca, medidos en el rollo.');
        return;
      }
    }
    final next = PrinterConfig(
      address: widget.config.address,
      name: widget.config.name,
      protocol: _protocol,
      dpi: _dpi,
      printWidthMm: width,
      paperMode: mode,
      labelHeightMm: height,
      gapMm: gap,
      feedMm: feed,
    );
    // Si no cambió ninguna medida, se conserva la verificación; si cambió, hay que volver a medir
    Navigator.of(context).pop(next.withVerified(widget.config.verified && next.sameMeasures(widget.config)));
  }

  @override
  Widget build(BuildContext context) {
    return SafeArea(
      child: Padding(
        padding: EdgeInsets.fromLTRB(AppSpace.lg, 0, AppSpace.lg, AppSpace.lg + MediaQuery.viewInsetsOf(context).bottom),
        child: SingleChildScrollView(
          child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
            Text('Perfil de ${widget.config.name}', style: Theme.of(context).textTheme.titleLarge),
            const SizedBox(height: AppSpace.xs),
            Text('Datos del manual o la ficha técnica del modelo. La app no los adivina.', style: Theme.of(context).textTheme.bodySmall),
            const SizedBox(height: AppSpace.lg),
            Text('Protocolo', style: Theme.of(context).textTheme.labelMedium),
            RadioGroup<PrinterProtocol?>(
              groupValue: _protocol,
              onChanged: (v) => setState(() => _protocol = v),
              child: Column(children: [
                for (final p in PrinterProtocol.values)
                  RadioListTile<PrinterProtocol?>(key: Key('protocol-${p.name}'), value: p, title: Text(p.label), subtitle: Text(p.description), contentPadding: EdgeInsets.zero),
                const RadioListTile<PrinterProtocol?>(
                  key: Key('protocol-none'),
                  value: null,
                  title: Text('No lo sé'),
                  subtitle: Text('No se enviará nada hasta indicarlo'),
                  contentPadding: EdgeInsets.zero,
                ),
              ]),
            ),
            const SizedBox(height: AppSpace.md),
            Text('Resolución', style: Theme.of(context).textTheme.labelMedium),
            const SizedBox(height: AppSpace.xs),
            SegmentedButton<int>(
              segments: [for (final d in LabelSpec.dpis) ButtonSegment(value: d, label: Text('$d dpi'))],
              selected: {_dpi},
              onSelectionChanged: (s) => setState(() => _dpi = s.first),
            ),
            const SizedBox(height: AppSpace.lg),
            Text('Si no conoce la resolución: imprima la prueba y mida. Un cuadro de ≈ 71 mm con 300 dpi indica un equipo de 203 dpi.',
                style: Theme.of(context).textTheme.bodySmall),
            const SizedBox(height: AppSpace.lg),
            TextField(
              key: const Key('profile-width'),
              controller: _width,
              keyboardType: const TextInputType.numberWithOptions(decimal: true),
              decoration: const InputDecoration(
                labelText: 'Ancho útil del cabezal (mm)',
                helperText: 'Ficha técnica, no el ancho del rollo. Rollo de 58 mm ≈ 48 mm útiles (384 puntos a 203 dpi).',
                helperMaxLines: 3,
              ),
            ),
            const SizedBox(height: AppSpace.lg),
            Text('Papel', style: Theme.of(context).textTheme.labelMedium),
            RadioGroup<PaperMode>(
              groupValue: _modes.contains(_mode) ? _mode : PaperMode.continuous,
              onChanged: (v) => setState(() => _mode = v ?? PaperMode.continuous),
              child: Column(children: [
                for (final m in PaperMode.values)
                  RadioListTile<PaperMode>(
                    key: Key('paper-${m.name}'),
                    value: m,
                    enabled: _modes.contains(m),
                    title: Text(m.label),
                    subtitle: Text(_modes.contains(m) ? m.description : 'No disponible con ${_protocol?.label ?? 'este protocolo'}'),
                    contentPadding: EdgeInsets.zero,
                  ),
              ]),
            ),
            const SizedBox(height: AppSpace.sm),
            if ((_modes.contains(_mode) ? _mode : PaperMode.continuous) == PaperMode.continuous)
              TextField(
                key: const Key('profile-feed'),
                controller: _feed,
                keyboardType: const TextInputType.numberWithOptions(decimal: true),
                decoration: const InputDecoration(
                  labelText: 'Avance final (mm)',
                  helperText: '0 = el papel avanza sólo lo que mide el contenido. Aumente sólo si necesita sacar la etiqueta para cortarla.',
                  helperMaxLines: 3,
                ),
              )
            else ...[
              TextField(
                key: const Key('profile-height'),
                controller: _height,
                keyboardType: const TextInputType.numberWithOptions(decimal: true),
                decoration: InputDecoration(labelText: 'Alto de cada etiqueta del rollo (mm)', helperText: 'Medido en el consumible (≥ ${formatMm(LabelSpec.heightMm)} mm).'),
              ),
              const SizedBox(height: AppSpace.md),
              TextField(
                key: const Key('profile-gap'),
                controller: _gap,
                keyboardType: const TextInputType.numberWithOptions(decimal: true),
                decoration: InputDecoration(
                  labelText: _mode == PaperMode.gap ? 'Separación entre etiquetas (mm)' : 'Alto de la marca negra (mm)',
                  helperText: 'Medido en el consumible; la app no usa un valor por defecto.',
                ),
              ),
            ],
            if (_error != null) ...[
              const SizedBox(height: AppSpace.md),
              NoticeCard(tone: AppTone.danger, message: _error!),
            ],
            const SizedBox(height: AppSpace.lg),
            FilledButton(key: const Key('profile-save'), onPressed: _save, child: const Text('Guardar perfil')),
          ]),
        ),
      ),
    );
  }
}
