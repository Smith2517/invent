import 'dart:typed_data';

import 'package:invent_mobile/features/printing/bluetooth_transport.dart';

/// Impresora SIMULADA para pruebas: `simulated = true` (la pantalla lo muestra como tal) y los equipos se llaman
/// «IMPRESORA SIMULADA». No valida ninguna impresión física.
class SimulatedBluetoothTransport implements BluetoothTransport {
  SimulatedBluetoothTransport({
    this.supported = true,
    this.enabled = true,
    this.permission = BtPermission.granted,
    BtPermission? permissionAfterRequest,
    List<BtDevice>? bonded,
    this.discovered = const [],
  })  : permissionAfterRequest = permissionAfterRequest ?? permission,
        bonded = bonded ?? [simulatedPrinter];

  static const simulatedPrinter = BtDevice(address: '00:11:22:33:44:55', name: 'IMPRESORA SIMULADA', bonded: true, kind: 'classic', majorClass: 0x0600);
  static const simulatedLe = BtDevice(address: 'AA:BB:CC:DD:EE:FF', name: 'IMPRESORA SIMULADA BLE', kind: 'le');

  bool supported;
  bool enabled;
  BtPermission permission;
  BtPermission permissionAfterRequest;
  List<BtDevice> bonded;
  List<BtDevice> discovered;

  /// Código de error que devolverá la próxima conexión (null: conecta).
  String? connectFailure;

  /// Código de error de las escrituras de trabajo (no de la consulta de estado).
  String? writeFailure;

  /// Respuesta a la consulta de estado (vacía = la impresora no responde).
  Uint8List statusResponse = Uint8List(0);

  String? connectedTo;
  final List<Uint8List> writes = [];
  int permissionRequests = 0;
  int connectAttempts = 0;
  int settingsOpened = 0;

  @override
  bool get simulated => true;

  @override
  Future<BtAdapterInfo> adapterInfo() async => BtAdapterInfo(supported: supported, enabled: enabled, permission: permission);

  @override
  Future<BtPermission> requestPermissions() async {
    permissionRequests++;
    return permission = permissionAfterRequest;
  }

  @override
  Future<void> openAppSettings() async => settingsOpened++;

  @override
  Future<void> openBluetoothSettings() async => settingsOpened++;

  void _ready() {
    if (permission != BtPermission.granted) {
      throw const BluetoothFailure('PERMISSION_DENIED', 'Falta el permiso de dispositivos cercanos.');
    }
    if (!enabled) {
      throw const BluetoothFailure('BT_OFF', 'El Bluetooth está apagado.');
    }
  }

  @override
  Future<List<BtDevice>> bondedDevices() async {
    _ready();
    return bonded;
  }

  @override
  Future<List<BtDevice>> discover({Duration timeout = const Duration(seconds: 10)}) async {
    _ready();
    return discovered;
  }

  @override
  Future<void> connect(String address, {Duration timeout = const Duration(seconds: 15)}) async {
    connectAttempts++;
    _ready();
    final failure = connectFailure;
    if (failure != null) {
      throw BluetoothFailure(failure, 'simulado: $failure');
    }
    connectedTo = address;
  }

  @override
  Future<void> disconnect() async => connectedTo = null;

  @override
  Future<bool> isConnected(String address) async => connectedTo == address;

  bool _lastWasQuery = false;

  @override
  Future<void> write(Uint8List bytes) async {
    if (connectedTo == null) {
      throw const BluetoothFailure('NOT_CONNECTED', 'La impresora no está conectada.');
    }
    _lastWasQuery = bytes.length <= 3;
    if (!_lastWasQuery && writeFailure != null) {
      connectedTo = null;
      throw BluetoothFailure(writeFailure!, 'simulado: se cortó el enlace');
    }
    writes.add(bytes);
  }

  @override
  Future<Uint8List> read({int max = 64, Duration timeout = const Duration(milliseconds: 1500)}) async => _lastWasQuery ? statusResponse : Uint8List(0);

  /// Trabajos de impresión enviados (sin las consultas de estado).
  List<Uint8List> get jobs => writes.where((w) => w.length > 3).toList();
}
