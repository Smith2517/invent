import 'package:flutter/services.dart';

/// Estado del permiso de «dispositivos cercanos» (Android 12+) o de ubicación (Android 11 o anterior).
enum BtPermission { granted, denied, permanentlyDenied }

class BtAdapterInfo {
  const BtAdapterInfo({required this.supported, required this.enabled, required this.permission});

  final bool supported;
  final bool enabled;
  final BtPermission permission;
}

/// Equipo Bluetooth visible o emparejado. [kind]: classic, le, dual o unknown.
class BtDevice {
  const BtDevice({required this.address, this.name, this.bonded = false, this.kind = 'unknown', this.majorClass});

  final String address;
  final String? name;
  final bool bonded;
  final String kind;
  final int? majorClass;

  /// Clase «imaging» de Bluetooth (impresoras, escáneres). Muchas impresoras no la informan: es sólo una pista.
  bool get looksLikePrinter => majorClass == 0x0600;

  /// Sólo Bluetooth LE: esta versión imprime por Bluetooth clásico (SPP).
  bool get leOnly => kind == 'le';

  String get displayName => (name == null || name!.trim().isEmpty) ? address : name!;
}

/// Error del transporte. [code]: BT_OFF, PERMISSION_DENIED, UNSUPPORTED, UNSUPPORTED_TRANSPORT, CONNECT_FAILED,
/// TIMEOUT, NOT_CONNECTED, WRITE_FAILED, READ_FAILED, DISCOVERY_FAILED, BAD_ADDRESS, BUSY.
class BluetoothFailure implements Exception {
  const BluetoothFailure(this.code, this.message);

  final String code;
  final String message;

  @override
  String toString() => '$code: $message';
}

/// Medio físico hacia la impresora. No interpreta los bytes.
abstract class BluetoothTransport {
  /// true sólo en implementaciones de prueba: la UI lo muestra como «impresora simulada».
  bool get simulated => false;

  Future<BtAdapterInfo> adapterInfo();
  Future<BtPermission> requestPermissions();
  Future<void> openAppSettings();
  Future<void> openBluetoothSettings();
  Future<List<BtDevice>> bondedDevices();
  Future<List<BtDevice>> discover({Duration timeout = const Duration(seconds: 10)});
  Future<void> connect(String address, {Duration timeout = const Duration(seconds: 15)});
  Future<void> disconnect();

  /// Socket abierto con ese equipo (no basta con que esté emparejado).
  Future<bool> isConnected(String address);
  Future<void> write(Uint8List bytes);
  Future<Uint8List> read({int max = 64, Duration timeout = const Duration(milliseconds: 1500)});
}

/// Implementación del teléfono: canal nativo `com.epsrioja.invent/bluetooth` (MainActivity / BluetoothPrinterChannel).
class PlatformBluetoothTransport implements BluetoothTransport {
  static const _channel = MethodChannel('com.epsrioja.invent/bluetooth');

  @override
  bool get simulated => false;

  Future<T?> _call<T>(String method, [Map<String, Object?>? args]) async {
    try {
      return await _channel.invokeMethod<T>(method, args);
    } on PlatformException catch (e) {
      throw BluetoothFailure(e.code, e.message ?? e.code);
    } on MissingPluginException {
      throw const BluetoothFailure('UNSUPPORTED', 'Bluetooth no disponible en esta plataforma.');
    }
  }

  static BtPermission _permission(Object? v) => switch (v) {
        'granted' => BtPermission.granted,
        'permanently_denied' => BtPermission.permanentlyDenied,
        _ => BtPermission.denied,
      };

  static BtDevice _device(Object? m) {
    final map = (m as Map).cast<Object?, Object?>();
    return BtDevice(
      address: map['address'] as String,
      name: map['name'] as String?,
      bonded: map['bonded'] == true,
      kind: (map['kind'] as String?) ?? 'unknown',
      majorClass: map['majorClass'] as int?,
    );
  }

  @override
  Future<BtAdapterInfo> adapterInfo() async {
    final m = (await _call<Map<Object?, Object?>>('adapterInfo'))!;
    return BtAdapterInfo(supported: m['supported'] == true, enabled: m['enabled'] == true, permission: _permission(m['permission']));
  }

  @override
  Future<BtPermission> requestPermissions() async => _permission(await _call<String>('requestPermissions'));

  @override
  Future<void> openAppSettings() => _call<void>('openAppSettings');

  @override
  Future<void> openBluetoothSettings() => _call<void>('openBluetoothSettings');

  @override
  Future<List<BtDevice>> bondedDevices() async => ((await _call<List<Object?>>('bondedDevices')) ?? const []).map(_device).toList();

  @override
  Future<List<BtDevice>> discover({Duration timeout = const Duration(seconds: 10)}) async =>
      ((await _call<List<Object?>>('discover', {'timeoutMs': timeout.inMilliseconds})) ?? const []).map(_device).toList();

  @override
  Future<void> connect(String address, {Duration timeout = const Duration(seconds: 15)}) =>
      _call<void>('connect', {'address': address, 'timeoutMs': timeout.inMilliseconds});

  @override
  Future<void> disconnect() => _call<void>('disconnect');

  @override
  Future<bool> isConnected(String address) async => (await _call<bool>('isConnected', {'address': address})) == true;

  @override
  Future<void> write(Uint8List bytes) => _call<int>('write', {'bytes': bytes});

  @override
  Future<Uint8List> read({int max = 64, Duration timeout = const Duration(milliseconds: 1500)}) async =>
      (await _call<Uint8List>('read', {'max': max, 'timeoutMs': timeout.inMilliseconds})) ?? Uint8List(0);
}
