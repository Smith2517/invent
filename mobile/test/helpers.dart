import 'dart:convert';
import 'dart:io';

import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:invent_mobile/core/config/app_config.dart';
import 'package:invent_mobile/core/network/api_client.dart';
import 'package:invent_mobile/core/security/database_key.dart';
import 'package:invent_mobile/core/security/device_clock.dart';
import 'package:invent_mobile/core/security/secure_store.dart';
import 'package:invent_mobile/core/storage/database_manager.dart';
import 'package:invent_mobile/core/storage/local_database.dart';
import 'package:invent_mobile/features/assets/asset_repository.dart';
import 'package:invent_mobile/features/auth/auth_repository.dart';
import 'package:invent_mobile/features/campaigns/campaign_repository.dart';
import 'package:invent_mobile/features/devices/device_identity.dart';
import 'package:invent_mobile/features/sync/sync_engine.dart';
import 'package:invent_mobile/features/verification/verification_repository.dart';
import 'package:sqflite_common_ffi/sqflite_ffi.dart';

/// Abridor de pruebas: SQLite del host vía FFI, SIN cifrado (SQLCipher sólo existe en el dispositivo).
/// Ejecuta exactamente el mismo esquema y migraciones que la app. Registra la clave recibida para comprobar que llega.
class FfiOpener implements DatabaseOpener {
  final List<String> keysUsed = [];

  @override
  Future<Database> open(String path, {required String key}) {
    keysUsed.add(key);
    sqfliteFfiInit();
    return databaseFactoryFfi.openDatabase(path,
        options: OpenDatabaseOptions(
          version: LocalSchema.version,
          onConfigure: LocalSchema.configure,
          onCreate: LocalSchema.create,
          onUpgrade: LocalSchema.upgrade,
          singleInstance: false,
        ));
  }
}

class FakeClock implements DeviceClock {
  FakeClock(this.now, {this.elapsed = 1000, this.boot = 1});
  DateTime now;
  int elapsed;
  int boot;

  @override
  Future<ClockReading> read() async => ClockReading(wallClock: now, elapsedRealtimeMs: elapsed, bootCount: boot);
}

/// Servidor falso: responde según método + ruta (sin el prefijo /invent/api/mobile) y guarda las peticiones.
class FakeServer {
  final List<http.Request> requests = [];
  final Map<String, http.Response Function(http.Request)> routes = {};

  void on(String method, String path, http.Response Function(http.Request r) handler) => routes['$method $path'] = handler;

  http.Client get client => MockClient((req) async {
        requests.add(req);
        final path = req.url.path.replaceFirst('/invent/api/mobile', '');
        final h = routes['${req.method} $path'];
        if (h == null) {
          return error(404, 'ROUTE_NOT_FOUND', 'no existe');
        }
        return h(req);
      });

  static http.Response ok(Map<String, Object?> data) =>
      http.Response.bytes(utf8.encode(jsonEncode({'success': true, 'data': data})), 200,
          headers: {'content-type': 'application/json; charset=utf-8'});

  static http.Response error(int status, String code, String message) =>
      http.Response.bytes(utf8.encode(jsonEncode({'success': false, 'error_code': code, 'message': message})), status,
          headers: {'content-type': 'application/json; charset=utf-8'});
}

final AppConfig testConfig = AppConfig.parse(baseUrl: 'https://servidor.prueba/invent', environment: 'test');

const String serverTime = '2026-10-09T10:00:00-05:00';

Map<String, Object?> sessionPayload({int userId = 7, String suffix = '1', String accessExpires = '2026-10-09T11:00:00-05:00', bool canPrint = false}) => {
      'user': {'id': userId, 'username': 'u$userId', 'full_name': 'Usuario $userId', 'role': {'id': 2, 'name': 'Inventariador'}},
      'permissions': ['INVENTORY_VIEW', 'INVENTORY_EDIT'],
      'capabilities': {'can_download_campaigns': true, 'can_verify': true, 'can_print_labels': canPrint, 'can_manage_devices': false},
      'device': {'id': 3, 'uuid': 'x', 'status': 'ACTIVO'},
      'session': {
        'access_token': 'inv_at_acceso$suffix',
        'access_expires_at': accessExpires,
        'refresh_token': 'inv_rt_renovacion$suffix',
        'refresh_expires_at': '2026-10-16T10:00:00-05:00',
        'online_auth_at': serverTime,
        'offline_valid_until': '2026-10-16T10:00:00-05:00',
      },
      'server_time': serverTime,
    };

/// Arma toda la pila con dobles de prueba en un directorio temporal propio.
class TestStack {
  TestStack._(this.dir, this.server, this.store, this.opener, this.clock, this.database, this.auth, this.campaigns, this.assets,
      this.verifications, this.sync);

  final Directory dir;
  final FakeServer server;
  final MemorySecureStore store;
  final FfiOpener opener;
  final FakeClock clock;
  final DatabaseManager database;
  final AuthRepository auth;
  final CampaignRepository campaigns;
  final AssetRepository assets;
  final VerificationRepository verifications;
  final SyncEngine sync;

  static TestStack create({int perPage = 2}) {
    final dir = Directory.systemTemp.createTempSync('invent_mobile_test_');
    final server = FakeServer();
    final store = MemorySecureStore();
    final opener = FfiOpener();
    final clock = FakeClock(DateTime.parse(serverTime).toUtc());
    final database = DatabaseManager(directory: () async => dir.path, opener: opener, keys: DatabaseKeyProvider(store));
    final api = ApiClient(config: testConfig, httpClient: server.client);
    final auth = AuthRepository(
      api: api,
      store: store,
      database: database,
      device: DeviceIdentity(store),
      clock: clock,
      appVersion: '1.0.0-test',
    );
    final campaigns = CampaignRepository(api: api, auth: auth, database: database, perPage: perPage);
    final assets = AssetRepository(database: database, api: api, auth: auth);
    return TestStack._(dir, server, store, opener, clock, database, auth, campaigns, assets,
        VerificationRepository(database: database, auth: auth, assets: assets), SyncEngine(database: database, api: api, auth: auth, batchSize: 2));
  }

  Future<void> dispose() async {
    await database.close();
    try {
      dir.deleteSync(recursive: true);
    } on FileSystemException {
      // Windows puede tardar en liberar el archivo; es un directorio temporal.
    }
  }
}

// ── Descarga simulada (compartida por las pruebas) ──────────────────────────────────────────────────────────

Map<String, Object?> asset(int id, {int? office = 29, Map<String, Object?>? verification}) => {
      'id': id, 'custom_code': 'COD$id', 'type': 'SILLA', 'category_id': null, 'brand': 'M', 'model': null,
      'serial_number': 'S$id', 'characteristics': null, 'office_id': office, 'location_id': office == null ? null : 4,
      'responsible_id': null, 'asset_status': 'Bueno', 'condition_reason_id': null, 'operational_status': 'ACTIVO',
      'entry_date': '2020-01-01', 'version': '2026-10-01T00:00:00-05:00', 'verification': verification,
    };

const catalogs = {
  'conditions': [
    // Los 5 estados oficiales, como los envía el servidor (Asset::CONDITION_OPTIONS)
    {'value': 'Bueno', 'label': 'BUEN ESTADO', 'requires_reason': false},
    {'value': 'Para Reparación', 'label': 'PARA REPARACION', 'requires_reason': false},
    {'value': 'Malo', 'label': 'MAL ESTADO', 'requires_reason': false},
    {'value': 'Para Baja', 'label': 'PARA BAJA', 'requires_reason': true},
    {'value': 'Regular', 'label': 'REGULAR', 'requires_reason': false},
  ],
  'condition_for_discharge': 'Para Baja',
  'discharge_reasons': [{'id': 1, 'code': 'M1', 'name': 'Obsolescencia'}],
  'offices': [{'id': 29, 'code': 'O29', 'name': 'Gerencia'}],
  'locations': [{'id': 4, 'code': 'L4', 'name': 'Sede', 'office_id': null}],
  'categories': <Object>[],
  'responsibles': [{'id': 9, 'name': 'Ana Pérez', 'office_id': 29}],
};

/// Servidor de descarga con 5 bienes en 3 páginas (perPage 2). [versionAt] permite cambiar la versión por página.
void serveDownload(FakeServer server, {String Function(int page)? versionAt, int total = 5, Set<int> failPages = const {}}) {
  server.on('GET', '/campaigns/1/download', (r) {
    final page = int.parse(r.url.queryParameters['page']!);
    final per = int.parse(r.url.queryParameters['per_page']!);
    if (failPages.contains(page)) {
      return FakeServer.error(500, 'SERVER_ERROR', 'fallo');
    }
    final all = [for (var i = 1; i <= total; i++) asset(100 + i, office: i == 5 ? null : 29,
        verification: i == 1 ? {'found': 1, 'asset_status': 'Bueno', 'verified_at': 'x', 'verified_by_name': 'Y', 'token': '9|x'} : null)];
    return FakeServer.ok({
      'campaign': {'id': 1, 'year': 2026, 'title': 'INVENTARIO 2026', 'description': null, 'start_date': '2026-01-01',
                   'end_date': null, 'status': 'OPEN', 'assignments': [{'id': 1, 'scope_type': 'OFICINA', 'office': {'id': 29, 'name': 'Gerencia'}}]},
      'data_version': versionAt?.call(page) ?? 'v1',
      'generated_at': serverTime,
      'pagination': {'page': page, 'per_page': per, 'total': total, 'pages': (total / per).ceil()},
      'assets': all.skip((page - 1) * per).take(per).toList(),
      if (page == 1) 'catalogs': catalogs,
    });
  });
}

/// op_uuid de las operaciones enviadas en un POST /sync/operations.
List<String> sentOpsOf(http.Request r) => ((jsonDecode(r.body) as Map)['operations'] as List).map((o) => (o as Map)['op_uuid'] as String).toList();
