import 'package:flutter/material.dart';

import 'core/app_services.dart';
import 'core/theme/app_theme.dart';
import 'features/auth/app_controller.dart';
import 'features/auth/login_screen.dart';
import 'features/home/home_shell.dart';
import 'shared/ui/components.dart';
import 'shared/widgets.dart';

/// Raíz: elige la pantalla según el estado de [AppController] (Navigator estándar, sin go_router).
/// Con sesión iniciada se muestra la navegación principal (HomeShell).
class InventApp extends StatelessWidget {
  const InventApp({super.key, required this.services, required this.controller});

  final AppServices services;
  final AppController controller;

  @override
  Widget build(BuildContext context) {
    return AppScope(
      services: services,
      child: MaterialApp(
        title: 'INVENT',
        debugShowCheckedModeBanner: false,
        theme: AppTheme.light(),
        home: ListenableBuilder(
          listenable: controller,
          builder: (context, _) {
            switch (controller.stage) {
              case AppStage.loading:
                return const LoadingView();
              case AppStage.signedOut:
                return LoginScreen(controller: controller);
              case AppStage.signedIn:
                return HomeShell(key: ValueKey(controller.session?.userId), controller: controller);
              case AppStage.deviceRevoked:
                return MessageScreen(
                  title: 'Dispositivo revocado',
                  message: 'Este dispositivo fue revocado para su usuario. Se borraron los datos locales.',
                  icon: Icons.phonelink_erase_outlined,
                  action: OutlinedButton(onPressed: controller.backToLogin, child: const Text('Volver al inicio de sesión')),
                );
              case AppStage.fatal:
                return MessageScreen(title: 'No se puede continuar', message: controller.message ?? '');
            }
          },
        ),
      ),
    );
  }
}

/// Se muestra si la configuración por entorno falta o no es válida.
class ConfigErrorApp extends StatelessWidget {
  const ConfigErrorApp({super.key, required this.message});

  final String message;

  @override
  Widget build(BuildContext context) => MaterialApp(
        debugShowCheckedModeBanner: false,
        theme: AppTheme.light(),
        home: MessageScreen(title: 'Configuración incompleta', message: message, icon: Icons.settings_outlined, tone: AppTone.warning),
      );
}
