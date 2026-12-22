import 'device_clock.dart';

/// Ancla de la última autenticación EN LÍNEA (login o renovación), con la hora del SERVIDOR (diseño §8.3 y §10).
class OnlineAnchor {
  const OnlineAnchor({
    required this.serverTime,
    required this.offlineValidUntil,
    required this.serverOffsetMs,
    this.elapsedRealtimeMs,
    this.bootCount,
    this.maxSeenServerTime,
  });

  /// Hora del servidor en la última autenticación en línea.
  final DateTime serverTime;

  /// Fin del plazo offline informado por el servidor (= serverTime + 7 días).
  final DateTime offlineValidUntil;

  /// Hora del servidor − reloj del teléfono en ese momento.
  final int serverOffsetMs;
  final int? elapsedRealtimeMs;
  final int? bootCount;

  /// Mayor hora estimada vista hasta ahora: atrasar el reloj del teléfono no alarga el plazo.
  final DateTime? maxSeenServerTime;
}

class OfflineStatus {
  const OfflineStatus({required this.estimatedServerNow, required this.validUntil});

  final DateTime estimatedServerNow;
  final DateTime validUntil;

  bool get expired => !estimatedServerNow.isBefore(validUntil);
  Duration get remaining => expired ? Duration.zero : validUntil.difference(estimatedServerNow);
}

/// Plazo de trabajo sin conexión [DECIDIDO: 7 días desde la última autenticación en línea].
/// Se estima la hora del servidor con el criterio MÁS restrictivo (el mayor de):
///  1. reloj del teléfono + desfase medido con el servidor;
///  2. si es el mismo arranque: hora del servidor del ancla + tiempo monotónico transcurrido;
///  3. la mayor hora ya vista (tras un reinicio, o si se atrasa el reloj, el plazo no se alarga).
class OfflinePolicy {
  const OfflinePolicy();

  OfflineStatus evaluate(OnlineAnchor anchor, ClockReading now) {
    var estimate = now.wallClock.toUtc().add(Duration(milliseconds: anchor.serverOffsetMs));

    final sameBoot = anchor.bootCount != null && anchor.bootCount == now.bootCount;
    if (sameBoot && anchor.elapsedRealtimeMs != null && now.elapsedRealtimeMs != null) {
      final elapsed = now.elapsedRealtimeMs! - anchor.elapsedRealtimeMs!;
      final monotonic = anchor.serverTime.toUtc().add(Duration(milliseconds: elapsed < 0 ? 0 : elapsed));
      if (monotonic.isAfter(estimate)) {
        estimate = monotonic;
      }
    }
    final maxSeen = anchor.maxSeenServerTime?.toUtc();
    if (maxSeen != null && maxSeen.isAfter(estimate)) {
      estimate = maxSeen;
    }
    if (anchor.serverTime.toUtc().isAfter(estimate)) {
      estimate = anchor.serverTime.toUtc();
    }
    return OfflineStatus(estimatedServerNow: estimate, validUntil: anchor.offlineValidUntil.toUtc());
  }
}
