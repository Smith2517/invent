import 'package:flutter/services.dart';

/// Lectura del reloj para el plazo offline. El reloj de pared del teléfono puede cambiarse a mano; por eso también
/// se usa el tiempo monotónico desde el arranque (`SystemClock.elapsedRealtime`) y el contador de arranques
/// (`Settings.Global.BOOT_COUNT`), que lee MainActivity.kt por un MethodChannel.
class ClockReading {
  const ClockReading({required this.wallClock, this.elapsedRealtimeMs, this.bootCount});

  final DateTime wallClock;
  final int? elapsedRealtimeMs;
  final int? bootCount;
}

abstract class DeviceClock {
  Future<ClockReading> read();
}

class PlatformDeviceClock implements DeviceClock {
  static const MethodChannel _channel = MethodChannel('com.epsrioja.invent/clock');

  @override
  Future<ClockReading> read() async {
    final now = DateTime.now().toUtc();
    try {
      final r = await _channel.invokeMapMethod<String, Object?>('read');
      return ClockReading(
        wallClock: now,
        elapsedRealtimeMs: r?['elapsedRealtimeMs'] as int?,
        bootCount: r?['bootCount'] as int?,
      );
    } on PlatformException {
      return ClockReading(wallClock: now);
    } on MissingPluginException {
      return ClockReading(wallClock: now);
    }
  }
}
