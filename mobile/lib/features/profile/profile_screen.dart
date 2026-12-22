import 'package:flutter/material.dart';

import '../../core/app_services.dart';
import '../../core/theme/app_theme.dart';
import '../../shared/status_labels.dart';
import '../../shared/ui/components.dart';
import '../auth/app_controller.dart';
import '../printing/printer_settings_screen.dart';

/// Perfil: datos de la sesión que ya tiene la app (usuario, rol, capacidades, plazo offline, dispositivo) y el cierre
/// de sesión existente (AppController.logout). Las operaciones pendientes se conservan al cerrar sesión.
class ProfileScreen extends StatelessWidget {
  const ProfileScreen({super.key, required this.controller});

  final AppController controller;

  static const _capabilities = {
    'can_download_campaigns': ('Descargar campañas asignadas', Icons.cloud_download_outlined),
    'can_verify': ('Registrar verificaciones', Icons.fact_check_outlined),
    'can_print_labels': ('Imprimir etiquetas QR', Icons.print_outlined),
    'can_manage_devices': ('Administrar dispositivos', Icons.phonelink_setup_outlined),
  };

  Future<void> _logout(BuildContext context) async {
    final services = AppScope.of(context);
    final db = await services.database.open();
    final pending =
        (await db.rawQuery("SELECT COUNT(*) AS n FROM sync_queue WHERE user_id = ? AND status = 'PENDIENTE_SINCRONIZACION'", [
              controller.session?.userId ?? -1,
            ])).first['n']
            as int;
    if (!context.mounted) {
      return;
    }
    final ok = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        icon: const Icon(Icons.logout_rounded),
        title: const Text('¿Cerrar sesión?'),
        content: Text(
          pending > 0
              ? 'Tiene $pending operación(es) pendiente(s) de sincronizar. Se conservan en este teléfono; para enviarlas, '
                    'vuelva a iniciar sesión con este mismo usuario.'
              : 'Los datos descargados se conservan en este teléfono.',
        ),
        actions: [
          TextButton(onPressed: () => Navigator.of(context).pop(false), child: const Text('Cancelar')),
          FilledButton(
            key: const Key('logout-confirm'),
            style: FilledButton.styleFrom(backgroundColor: AppColors.danger, minimumSize: const Size(48, 44)),
            onPressed: () => Navigator.of(context).pop(true),
            child: const Text('Cerrar sesión'),
          ),
        ],
      ),
    );
    if (ok == true) {
      await controller.logout();
    }
  }

  @override
  Widget build(BuildContext context) {
    return ListenableBuilder(
      listenable: controller,
      builder: (context, _) {
        final s = controller.session;
        final name = (s?.fullName?.trim().isNotEmpty ?? false) ? s!.fullName! : (s?.username ?? '');
        final initials = name.trim().split(RegExp(r'\s+')).where((p) => p.isNotEmpty).take(2).map((p) => p[0].toUpperCase()).join();
        final config = AppScope.of(context).config;
        final printer = AppScope.of(context).printer;
        return Scaffold(
          appBar: AppBar(title: const Text('Perfil')),
          body: SingleChildScrollView(
            padding: const EdgeInsets.all(AppSpace.lg),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                SectionCard(
                  child: Row(
                    children: [
                      CircleAvatar(
                        radius: 30,
                        backgroundColor: AppColors.primarySurface,
                        child: Text(
                          initials,
                          style: const TextStyle(color: AppColors.primary, fontWeight: FontWeight.w800, fontSize: 20),
                        ),
                      ),
                      const SizedBox(width: AppSpace.lg),
                      Expanded(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text(name, style: Theme.of(context).textTheme.titleMedium),
                            if (s != null) Text(s.username, style: Theme.of(context).textTheme.bodySmall),
                            if (s?.roleName != null) ...[
                              const SizedBox(height: AppSpace.sm),
                              StatusBadge(label: s!.roleName!, tone: AppTone.info, icon: Icons.badge_outlined, dense: true),
                            ],
                          ],
                        ),
                      ),
                    ],
                  ),
                ),
                const SizedBox(height: AppSpace.md),
                SectionCard(
                  title: 'Permisos en la app',
                  icon: Icons.verified_user_outlined,
                  child: Column(
                    children: [
                      for (final e in _capabilities.entries)
                        Padding(
                          padding: const EdgeInsets.symmetric(vertical: 6),
                          child: Row(
                            children: [
                              Icon(e.value.$2, size: 20, color: AppColors.textMuted),
                              const SizedBox(width: AppSpace.md),
                              Expanded(child: Text(e.value.$1)),
                              StatusBadge(
                                label: (s?.can(e.key) ?? false) ? 'Sí' : 'No',
                                tone: (s?.can(e.key) ?? false) ? AppTone.success : AppTone.neutral,
                                icon: (s?.can(e.key) ?? false) ? Icons.check_rounded : Icons.remove_rounded,
                                dense: true,
                              ),
                            ],
                          ),
                        ),
                    ],
                  ),
                ),
                const SizedBox(height: AppSpace.md),
                SectionCard(
                  title: 'Sesión y dispositivo',
                  icon: Icons.phone_android_outlined,
                  child: Column(
                    children: [
                      InfoRow(label: 'Última autenticación en línea', value: s == null ? null : formatDateTime(s.anchor.serverTime)),
                      InfoRow(label: 'Trabajo sin conexión hasta', value: s == null ? null : formatDateTime(s.anchor.offlineValidUntil)),
                      InfoRow(label: 'Servidor', value: config.apiBaseUrl.host),
                      InfoRow(label: 'Identificador del dispositivo', value: s == null ? null : '${s.deviceUuid.substring(0, 8)}…'),
                      InfoRow(label: 'Versión de la app', value: config.appVersion),
                    ],
                  ),
                ),
                if (printer != null) ...[
                  const SizedBox(height: AppSpace.md),
                  SectionCard(
                    padding: const EdgeInsets.symmetric(horizontal: AppSpace.lg, vertical: AppSpace.xs),
                    child: ListTile(
                      key: const Key('open-printer-settings'),
                      contentPadding: EdgeInsets.zero,
                      leading: const Icon(Icons.print_outlined),
                      title: const Text('Impresora de etiquetas'),
                      subtitle: const Text('Seleccionar, conectar y probar'),
                      trailing: const Icon(Icons.chevron_right_rounded),
                      onTap: () => Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => PrinterSettingsScreen(printer: printer))),
                    ),
                  ),
                ],
                const SizedBox(height: AppSpace.xl),
                OutlinedButton.icon(
                  key: const Key('logout'),
                  style: OutlinedButton.styleFrom(
                    foregroundColor: AppColors.danger,
                    side: const BorderSide(color: AppColors.danger),
                  ),
                  onPressed: () => _logout(context),
                  icon: const Icon(Icons.logout_rounded),
                  label: const Text('Cerrar sesión'),
                ),
              ],
            ),
          ),
        );
      },
    );
  }
}
