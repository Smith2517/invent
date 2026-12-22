import 'package:flutter/widgets.dart';

import '../features/assets/asset_repository.dart';
import '../features/auth/auth_repository.dart';
import '../features/campaigns/campaign_repository.dart';
import '../features/printing/label_printer_service.dart';
import '../features/sync/sync_engine.dart';
import '../features/verification/verification_repository.dart';
import '../shared/connectivity_service.dart';
import 'config/app_config.dart';
import 'storage/database_manager.dart';

/// Dependencias de la app, construidas una vez en main.dart (o con dobles en las pruebas).
class AppServices {
  const AppServices({
    required this.config,
    required this.database,
    required this.auth,
    required this.campaigns,
    required this.assets,
    required this.verifications,
    required this.sync,
    required this.connectivity,
    this.printer,
  });

  final AppConfig config;
  final DatabaseManager database;
  final AuthRepository auth;
  final CampaignRepository campaigns;
  final AssetRepository assets;
  final VerificationRepository verifications;
  final SyncEngine sync;
  final ConnectivityService connectivity;

  /// Impresión de etiquetas (null: no disponible en este entorno, p. ej. pruebas que no la usan).
  final LabelPrinterService? printer;
}

/// Acceso a [AppServices] desde los widgets, sin paquetes de inyección adicionales.
class AppScope extends InheritedWidget {
  const AppScope({super.key, required this.services, required super.child});

  final AppServices services;

  static AppServices of(BuildContext context) =>
      context.dependOnInheritedWidgetOfExactType<AppScope>()!.services;

  @override
  bool updateShouldNotify(AppScope oldWidget) => oldWidget.services != services;
}
