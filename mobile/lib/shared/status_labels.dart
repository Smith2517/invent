import 'package:flutter/material.dart';

import '../core/theme/app_theme.dart';

/// Textos, iconos y tonos de los estados de sincronización (los mismos estados reales de la sync_queue).
abstract final class SyncLabels {
  static String label(String? status) => switch (status) {
        'PENDIENTE_SINCRONIZACION' => 'Pendiente de sincronizar',
        'SINCRONIZADA' => 'Sincronizada',
        'CONFLICTO' => 'En conflicto',
        'RECHAZADA' => 'Rechazada',
        _ => 'Sin verificación local',
      };

  /// Etiqueta breve para chips y contadores.
  static String short(String? status) => switch (status) {
        'PENDIENTE_SINCRONIZACION' => 'Pendiente',
        'SINCRONIZADA' => 'Sincronizada',
        'CONFLICTO' => 'Conflicto',
        'RECHAZADA' => 'Rechazada',
        _ => 'Sin verificar',
      };

  static IconData icon(String? status) => switch (status) {
        'PENDIENTE_SINCRONIZACION' => Icons.schedule,
        'SINCRONIZADA' => Icons.cloud_done_outlined,
        'CONFLICTO' => Icons.warning_amber_rounded,
        'RECHAZADA' => Icons.block,
        _ => Icons.radio_button_unchecked,
      };

  static AppTone tone(String? status) => switch (status) {
        'PENDIENTE_SINCRONIZACION' => AppTone.info,
        'SINCRONIZADA' => AppTone.success,
        'CONFLICTO' => AppTone.warning,
        'RECHAZADA' => AppTone.danger,
        _ => AppTone.neutral,
      };

  static Color color(BuildContext context, String? status) => tone(status).foreground;

  /// Estado DERIVADO (no es un estado de la sync_queue): operación SINCRONIZADA cuya verificación la web anuló después.
  static const annulledLabel = 'Anulada en el servidor';
  static const annulledTone = AppTone.warning;
  static const annulledIcon = Icons.remove_done;
}

/// Estado de conservación: texto visible oficial a partir del valor interno (catálogo descargado del servidor).
String conditionLabel(String? value, List<Map<String, Object?>> conditions) {
  if (value == null) {
    return '—';
  }
  for (final c in conditions) {
    if (c['value'] == value) {
      return c['label'] as String;
    }
  }
  return value.toUpperCase();
}

/// Fecha y hora local legible (dd/mm/aaaa hh:mm) a partir de ISO 8601; si no se puede leer, el texto original.
String formatDateTime(Object? iso) {
  final d = iso is DateTime ? iso : DateTime.tryParse('${iso ?? ''}');
  if (d == null) {
    return '${iso ?? '—'}';
  }
  final l = d.toLocal();
  String two(int n) => n.toString().padLeft(2, '0');
  return '${two(l.day)}/${two(l.month)}/${l.year} ${two(l.hour)}:${two(l.minute)}';
}
