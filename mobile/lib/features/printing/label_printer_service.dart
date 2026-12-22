import 'dart:async';

import 'package:flutter/foundation.dart';

import 'bluetooth_transport.dart';
import 'label/label_data.dart';
import 'label/label_renderer.dart';
import 'printer_config.dart';
import 'printer_protocols.dart';

/// Estado de la impresora predeterminada, en el orden en que se comprueba. «connected» exige un enlace abierto: una
/// impresora sólo emparejada se muestra como [notConnected].
enum PrinterLinkState {
  unknown('Comprobando…'),
  noPrinter('Sin impresora seleccionada'),
  unsupported('Bluetooth no disponible'),
  bluetoothOff('Bluetooth apagado'),
  permissionDenied('Permiso denegado'),
  permissionPermanentlyDenied('Permiso bloqueado'),
  notConnected('Emparejada, sin conectar'),
  connecting('Conectando…'),
  connected('Conectada'),
  error('Error de comunicación');

  const PrinterLinkState(this.label);
  final String label;
}

/// Etapas de un envío. [confirmed] sólo si el protocolo confirmara la salida de la etiqueta (hoy ninguno lo hace).
enum PrintStage { prepared, sent, confirmed, failed }

class PrintOutcome {
  const PrintOutcome(this.stage, this.message, {this.code, this.bytes = 0});

  final PrintStage stage;
  final String message;

  /// Motivo técnico del error: NO_PRINTER, PROFILE, UNSUPPORTED_PROTOCOL, BT_OFF, PERMISSION_DENIED, CONNECT_FAILED,
  /// PRINTER_STATUS, WRITE_FAILED, LAYOUT…
  final String? code;
  final int bytes;

  bool get ok => stage == PrintStage.sent || stage == PrintStage.confirmed;
}

/// Impresión de etiquetas: configuración de la impresora predeterminada, conexión Bluetooth y envío.
/// Funciona sin internet: sólo usa datos locales y el enlace Bluetooth.
class LabelPrinterService extends ChangeNotifier {
  LabelPrinterService({required this.transport, required this.store, LabelRenderer? renderer}) : renderer = renderer ?? LabelRenderer();

  final BluetoothTransport transport;
  final PrinterSettingsStore store;
  final LabelRenderer renderer;

  PrinterConfig? _config;
  PrinterLinkState _state = PrinterLinkState.unknown;
  String? _lastError;
  bool _loaded = false;
  bool _busy = false;

  PrinterConfig? get config => _config;
  PrinterLinkState get state => _state;
  String? get lastError => _lastError;
  bool get busy => _busy;
  bool get simulated => transport.simulated;

  /// Resolución con la que se dibuja la etiqueta (la del perfil; 203 dpi si no hay impresora).
  int get dpi => _config?.dpi ?? 203;

  Future<void> load() async {
    if (!_loaded) {
      _config = await store.load();
      _loaded = true;
    }
    await refresh();
  }

  void _set(PrinterLinkState s, [String? error]) {
    _state = s;
    _lastError = error;
    notifyListeners();
  }

  /// Revisa Bluetooth, permisos y enlace (no conecta).
  Future<PrinterLinkState> refresh() async {
    final cfg = _config;
    try {
      final info = await transport.adapterInfo();
      if (!info.supported) {
        _set(PrinterLinkState.unsupported);
      } else if (info.permission == BtPermission.permanentlyDenied) {
        _set(PrinterLinkState.permissionPermanentlyDenied);
      } else if (info.permission == BtPermission.denied) {
        _set(PrinterLinkState.permissionDenied);
      } else if (!info.enabled) {
        _set(PrinterLinkState.bluetoothOff);
      } else if (cfg == null) {
        _set(PrinterLinkState.noPrinter);
      } else {
        _set(await transport.isConnected(cfg.address) ? PrinterLinkState.connected : PrinterLinkState.notConnected);
      }
    } on BluetoothFailure catch (e) {
      _set(PrinterLinkState.error, e.message);
    }
    return _state;
  }

  Future<BtPermission> requestPermissions() async {
    final r = await transport.requestPermissions();
    await refresh();
    return r;
  }

  Future<List<BtDevice>> bondedDevices() => transport.bondedDevices();

  Future<List<BtDevice>> discover() => transport.discover();

  /// Elige la impresora predeterminada. Si es la misma, conserva su perfil; si cambia, el perfil empieza vacío
  /// (protocolo y ancho se indican de nuevo: no se asumen).
  Future<void> select(BtDevice device) async {
    if (device.leOnly) {
      throw const BluetoothFailure('UNSUPPORTED_TRANSPORT', 'El equipo es sólo Bluetooth LE: esta versión imprime por Bluetooth clásico (SPP).');
    }
    final current = _config;
    if (current != null && current.address != device.address) {
      await _safeDisconnect();
    }
    final next = current != null && current.address == device.address
        ? current.copyWith(name: device.displayName)
        : PrinterConfig(address: device.address, name: device.displayName);
    await store.save(next);
    _config = next;
    await refresh();
  }

  Future<void> updateProfile(PrinterConfig profile) async {
    await store.save(profile);
    _config = profile;
    notifyListeners();
  }

  Future<void> forget() async {
    await _safeDisconnect();
    await store.clear();
    _config = null;
    await refresh();
  }

  Future<void> _safeDisconnect() async {
    try {
      await transport.disconnect();
    } on BluetoothFailure {
      // ya estaba cerrada
    }
  }

  Future<bool> connect() async {
    final cfg = _config;
    if (cfg == null) {
      _set(PrinterLinkState.noPrinter);
      return false;
    }
    if (await refresh() != PrinterLinkState.notConnected) {
      return _state == PrinterLinkState.connected;
    }
    _busy = true;
    _set(PrinterLinkState.connecting);
    try {
      await transport.connect(cfg.address);
      _set(await transport.isConnected(cfg.address) ? PrinterLinkState.connected : PrinterLinkState.notConnected);
    } on BluetoothFailure catch (e) {
      _set(PrinterLinkState.error, _connectMessage(e));
    } finally {
      _busy = false;
      notifyListeners();
    }
    return _state == PrinterLinkState.connected;
  }

  Future<void> disconnect() async {
    await _safeDisconnect();
    await refresh();
  }

  static String _connectMessage(BluetoothFailure e) => switch (e.code) {
        'TIMEOUT' => 'La impresora no respondió a tiempo. Compruebe que esté encendida y cerca.',
        'UNSUPPORTED_TRANSPORT' => e.message,
        'PERMISSION_DENIED' => 'Falta el permiso de dispositivos cercanos.',
        'BT_OFF' => 'El Bluetooth está apagado.',
        _ => 'No se pudo conectar con la impresora (${e.message}). Compruebe que esté encendida, emparejada y libre.',
      };

  /// Dibuja la etiqueta del bien a la resolución del perfil (también sin impresora: vista previa).
  Future<RenderedLabel> prepare(LabelData data) => renderer.render(data, dpi: dpi);

  Future<RenderedLabel> prepareTest() => renderer.renderTest(
      dpi: dpi, printerName: _config?.name ?? 'Sin impresora', protocol: _config?.protocol?.label ?? 'Sin protocolo');

  /// Envía una etiqueta ya preparada. Comprueba, en orden: impresora, perfil (protocolo y ancho ≥ el de la etiqueta), Bluetooth,
  /// permisos y enlace (intenta conectar una vez); consulta el estado si el protocolo lo permite y, si respondió con un
  /// problema, no envía. El resultado es «enviada» (nunca «impresa»): la app no puede ver la etiqueta.
  Future<PrintOutcome> send(RenderedLabel label, {int copies = 1}) async {
    final cfg = _config;
    if (cfg == null) {
      return const PrintOutcome(PrintStage.failed, 'No hay impresora seleccionada. Configúrela en Perfil › Impresora de etiquetas.', code: 'NO_PRINTER');
    }
    final protocol = cfg.protocol;
    if (protocol == null) {
      return const PrintOutcome(PrintStage.failed, 'Protocolo no configurado: no se envía nada a la impresora (un protocolo desconocido imprimiría basura).',
          code: 'UNSUPPORTED_PROTOCOL');
    }
    final problem = cfg.profileProblem;
    if (problem != null) {
      return PrintOutcome(PrintStage.failed, problem, code: 'PROFILE');
    }
    if (label.dpi != cfg.dpi) {
      return const PrintOutcome(PrintStage.failed, 'La etiqueta se preparó con otra resolución: vuelva a abrir la vista previa.', code: 'PROFILE');
    }
    if (_busy) {
      return const PrintOutcome(PrintStage.failed, 'Hay otro envío en curso.', code: 'BUSY');
    }
    final adapter = PrinterProtocolAdapter.forProtocol(protocol);
    final job = adapter.buildJob(label.bitmap, cfg, copies: copies);

    var link = await refresh();
    if (link == PrinterLinkState.notConnected || link == PrinterLinkState.error) {
      await connect();
      link = _state;
    }
    switch (link) {
      case PrinterLinkState.connected:
        break;
      case PrinterLinkState.bluetoothOff:
        return const PrintOutcome(PrintStage.failed, 'El Bluetooth está apagado. Enciéndalo e intente de nuevo.', code: 'BT_OFF');
      case PrinterLinkState.permissionDenied:
      case PrinterLinkState.permissionPermanentlyDenied:
        return const PrintOutcome(PrintStage.failed, 'Falta el permiso de dispositivos cercanos para usar la impresora.', code: 'PERMISSION_DENIED');
      case PrinterLinkState.unsupported:
        return const PrintOutcome(PrintStage.failed, 'Este teléfono no tiene Bluetooth.', code: 'UNSUPPORTED');
      default:
        return PrintOutcome(PrintStage.failed, _lastError ?? 'La impresora no está conectada.', code: 'CONNECT_FAILED');
    }

    _busy = true;
    notifyListeners();
    try {
      final query = adapter.statusQuery;
      if (query != null) {
        try {
          await transport.write(query);
          final status = adapter.parseStatus(await transport.read(timeout: const Duration(milliseconds: 1200)));
          if (status != null && !status.ready) {
            return PrintOutcome(PrintStage.failed, 'La impresora informó: ${status.problem}. No se envió la etiqueta.', code: 'PRINTER_STATUS');
          }
        } on BluetoothFailure catch (e) {
          if (e.code == 'WRITE_FAILED' || e.code == 'NOT_CONNECTED') {
            rethrow;
          }
          // Sin respuesta de estado: muchos equipos no la dan. Se continúa sin suponer nada.
        }
      }
      await transport.write(job);
      _set(PrinterLinkState.connected);
      return PrintOutcome(
        adapter.confirmsPrinted ? PrintStage.confirmed : PrintStage.sent,
        'Enviada a ${cfg.name} (${job.length} bytes). La impresora no confirma la salida: revise que la etiqueta haya salido completa.',
        bytes: job.length,
      );
    } on BluetoothFailure catch (e) {
      _set(PrinterLinkState.error, e.message);
      return PrintOutcome(PrintStage.failed, 'Error de comunicación con la impresora: ${e.message}. No se sabe si imprimió; revise antes de reintentar.',
          code: 'WRITE_FAILED');
    } finally {
      _busy = false;
      notifyListeners();
    }
  }
}
