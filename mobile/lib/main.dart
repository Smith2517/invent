import 'package:flutter/material.dart';
import 'package:sqflite_sqlcipher/sqflite.dart' as cipher;

import 'app.dart';
import 'core/app_services.dart';
import 'core/config/app_config.dart';
import 'core/network/api_client.dart';
import 'core/security/database_key.dart';
import 'core/security/device_clock.dart';
import 'core/security/secure_store.dart';
import 'core/storage/database_manager.dart';
import 'core/storage/local_database.dart';
import 'features/assets/asset_repository.dart';
import 'features/auth/app_controller.dart';
import 'features/auth/auth_repository.dart';
import 'features/campaigns/campaign_repository.dart';
import 'features/devices/device_identity.dart';
import 'features/printing/bluetooth_transport.dart';
import 'features/printing/label_printer_service.dart';
import 'features/printing/printer_config.dart';
import 'features/sync/sync_engine.dart';
import 'features/verification/verification_repository.dart';
import 'shared/connectivity_service.dart';

Future<void> main() async {
  WidgetsFlutterBinding.ensureInitialized();

  final AppConfig config;
  try {
    config = AppConfig.fromEnvironment();
  } on ConfigException catch (e) {
    runApp(ConfigErrorApp(message: e.message));
    return;
  }

  final store = KeystoreSecureStore();
  final database = DatabaseManager(
    directory: cipher.getDatabasesPath,
    opener: SqlCipherDatabaseOpener(),
    keys: DatabaseKeyProvider(store),
  );
  final api = ApiClient(config: config);
  final auth = AuthRepository(
    api: api,
    store: store,
    database: database,
    device: DeviceIdentity(store),
    clock: PlatformDeviceClock(),
    appVersion: config.appVersion,
  );
  final connectivity = PlatformConnectivityService();
  await connectivity.start();

  final assets = AssetRepository(database: database, api: api, auth: auth);
  final services = AppServices(
    config: config,
    database: database,
    auth: auth,
    campaigns: CampaignRepository(api: api, auth: auth, database: database),
    assets: assets,
    verifications: VerificationRepository(database: database, auth: auth, assets: assets),
    sync: SyncEngine(database: database, api: api, auth: auth),
    connectivity: connectivity,
    // Impresora predeterminada: archivo JSON no sensible junto a la base local (sin tablas nuevas)
    printer: LabelPrinterService(transport: PlatformBluetoothTransport(), store: FilePrinterSettingsStore(cipher.getDatabasesPath)),
  );
  final controller = AppController(auth);
  runApp(InventApp(services: services, controller: controller));
  await controller.start();
}
