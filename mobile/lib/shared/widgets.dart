import 'package:flutter/material.dart';

import '../core/app_services.dart';
import '../core/security/offline_policy.dart';
import '../core/theme/app_theme.dart';
import 'ui/components.dart';

/// Panel de conexión: estado de la red y, si se conoce, el plazo de trabajo sin conexión.
/// «Con conexión» sólo indica que hay red; nunca significa que algo se haya sincronizado.
class ConnectionBanner extends StatelessWidget {
  const ConnectionBanner({super.key, this.offline, this.margin = const EdgeInsets.fromLTRB(AppSpace.lg, AppSpace.sm, AppSpace.lg, 0)});

  final OfflineStatus? offline;
  final EdgeInsetsGeometry margin;

  @override
  Widget build(BuildContext context) {
    final connectivity = AppScope.of(context).connectivity;
    return ListenableBuilder(
      listenable: connectivity,
      builder: (context, _) {
        final online = connectivity.online;
        final expired = offline?.expired ?? false;
        final tone = expired ? AppTone.danger : (online ? AppTone.success : AppTone.warning);
        final text = StringBuffer(online ? 'Con conexión' : 'Sin conexión');
        if (offline != null) {
          text.write(expired
              ? ' · plazo sin conexión vencido: renueve la sesión en línea'
              : ' · trabajo sin conexión: ${_human(offline!.remaining)}');
        }
        return Container(
          key: const Key('connection-banner'),
          margin: margin,
          padding: const EdgeInsets.symmetric(horizontal: AppSpace.md, vertical: AppSpace.sm),
          decoration: BoxDecoration(color: tone.background, borderRadius: AppRadius.control),
          child: Row(children: [
            Icon(online ? Icons.wifi_rounded : Icons.wifi_off_rounded, size: 18, color: tone.foreground),
            const SizedBox(width: AppSpace.sm),
            Expanded(
              child: Text(text.toString(),
                  style: Theme.of(context).textTheme.bodySmall?.copyWith(color: tone.foreground, fontWeight: FontWeight.w600)),
            ),
          ]),
        );
      },
    );
  }

  static String _human(Duration d) {
    if (d.inDays >= 1) {
      return '${d.inDays} d ${d.inHours % 24} h';
    }
    if (d.inHours >= 1) {
      return '${d.inHours} h ${d.inMinutes % 60} min';
    }
    return '${d.inMinutes} min';
  }
}

/// Pantalla de mensaje (configuración incompleta, dispositivo revocado, error irrecuperable).
class MessageScreen extends StatelessWidget {
  const MessageScreen({super.key, required this.title, required this.message, this.icon = Icons.error_outline, this.action, this.tone = AppTone.danger});

  final String title;
  final String message;
  final IconData icon;
  final Widget? action;
  final AppTone tone;

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      body: SafeArea(
        child: Center(
          child: SingleChildScrollView(
            child: EmptyState(icon: icon, title: title, message: message, action: action, tone: tone),
          ),
        ),
      ),
    );
  }
}
