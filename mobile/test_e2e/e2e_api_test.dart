// Prueba EXTREMO A EXTREMO contra la API PHP real (php -S, base aislada db_patrimonio_mobile_test).
// No se ejecuta con `flutter test` normal: la lanza tests/mobile/e2e_movil.php, que prepara la base, el servidor y
// los --dart-define. Sin INVENT_E2E_URL, se omite.
import 'dart:convert';
import 'dart:io';
import 'dart:typed_data';

import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:invent_mobile/core/config/app_config.dart';
import 'package:invent_mobile/core/network/api_client.dart';
import 'package:invent_mobile/core/network/api_exception.dart';
import 'package:invent_mobile/core/security/database_key.dart';
import 'package:invent_mobile/core/security/device_clock.dart';
import 'package:invent_mobile/core/security/secure_store.dart';
import 'package:invent_mobile/core/storage/database_manager.dart';
import 'package:invent_mobile/features/assets/asset_repository.dart';
import 'package:invent_mobile/features/auth/auth_repository.dart';
import 'package:invent_mobile/features/campaigns/campaign_repository.dart';
import 'package:invent_mobile/features/devices/device_identity.dart';
import 'package:invent_mobile/features/sync/sync_engine.dart';
import 'package:invent_mobile/features/verification/verification_repository.dart';

import '../test/helpers.dart' show FfiOpener;

const url = String.fromEnvironment('INVENT_E2E_URL');
const secret = String.fromEnvironment('E2E_SECRET');
const user = String.fromEnvironment('E2E_USER');
const pass = String.fromEnvironment('E2E_PASS');
const userId = int.fromEnvironment('E2E_USER_ID');

/// PNG válido de 1×1 (el servidor lo valida y re-codifica con GD).
final Uint8List png = base64Decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');

class RealClock implements DeviceClock {
  @override
  Future<ClockReading> read() async => ClockReading(wallClock: DateTime.now().toUtc());
}

/// La app completa con un directorio y un almacén seguro dados (para simular el reinicio con los mismos datos).
class App {
  App(Directory dir, this.store, {String? baseUrl}) {
    final config = AppConfig.parse(baseUrl: baseUrl ?? url, allowHttp: true, environment: 'e2e');
    api = ApiClient(config: config, timeout: const Duration(seconds: 20));
    database = DatabaseManager(directory: () async => dir.path, opener: FfiOpener(), keys: DatabaseKeyProvider(store));
    auth = AuthRepository(api: api, store: store, database: database, device: DeviceIdentity(store), clock: RealClock(), appVersion: 'e2e');
    campaigns = CampaignRepository(api: api, auth: auth, database: database);
    assets = AssetRepository(database: database, api: api, auth: auth);
    verifications = VerificationRepository(database: database, auth: auth, assets: assets);
    sync = SyncEngine(database: database, api: api, auth: auth);
  }

  final SecureStore store;
  late final ApiClient api;
  late final DatabaseManager database;
  late final AuthRepository auth;
  late final CampaignRepository campaigns;
  late final AssetRepository assets;
  late final VerificationRepository verifications;
  late final SyncEngine sync;
}

Future<Map<String, dynamic>> control(String action, Map<String, String> query) async {
  final base = Uri.parse(url);
  final r = await http.get(base.replace(path: '/__e2e/$action', queryParameters: query), headers: {'X-E2E-Secret': secret});
  expect(r.statusCode, 200, reason: 'control $action: ${r.body}');
  return jsonDecode(r.body) as Map<String, dynamic>;
}

void main() {
  if (url.isEmpty) {
    test('E2E omitida (ejecutar con tests/mobile/e2e_movil.php)', () {}, skip: true);
    return;
  }
  final dir = Directory.systemTemp.createTempSync('invent_e2e_');
  final store = MemorySecureStore();
  tearDownAll(() async {
    try {
      dir.deleteSync(recursive: true);
    } on FileSystemException {
      // Windows puede retener el archivo unos instantes
    }
  });

  test('flujo completo: asignación → descarga → verificación offline → reinicio → sincronización → reenvío → conflicto → revocación', () async {
    var app = App(dir, store);

    // 1 · Login y campañas asignadas (creadas desde la web por el orquestador)
    final session = await app.auth.login(user, pass);
    expect(session.userId, userId);
    final assigned = await app.campaigns.fetchAssigned();
    expect(assigned, hasLength(1));
    final campaignId = assigned.single.id;
    // Asignación exclusiva por bienes: una lista con los bienes de la oficina y el que no tiene oficina
    expect(assigned.single.scopeLabel, contains('Lista (${assigned.single.assetCount} bienes)'));
    final dl = await app.campaigns.download(campaignId);
    expect(dl.assets, assigned.single.assetCount);
    final db = await app.database.open();
    final rows = await db.query('assets', where: "campaign_id = ? AND office_id IS NOT NULL AND location_id IS NOT NULL AND operational_status = 'ACTIVO'"
        ' AND id NOT IN (SELECT asset_id FROM verifications_server)', whereArgs: [campaignId], orderBy: 'id');
    expect(rows.length, greaterThanOrEqualTo(3));
    final a = rows[0], b = rows[1], c = rows[2];
    final noPlace = (await db.query('assets', where: 'campaign_id = ? AND office_id IS NULL AND location_id IS NULL', whereArgs: [campaignId]));
    expect(noPlace, hasLength(1), reason: 'el bien sin oficina ni ubicación llega por la LISTA');
    final locations = (await db.query('cat_locations', orderBy: 'id')).map((r) => r['id'] as int).toList();
    final l2 = locations.firstWhere((l) => l != b['location_id']);
    final l3 = locations.firstWhere((l) => l != b['location_id'] && l != l2);
    final before = await control('hechos', {'asset': '${a['id']}'});

    // 2 · Verificaciones SIN conexión (sólo la base local)
    final opA = await app.verifications.save(campaignId, a['id'] as int,
        VerificationDraft(found: true, assetStatus: 'Malo', observations: 'E2E: pata rota', photos: [PhotoInput(png, 'image/png')]));
    final opB = await app.verifications.save(campaignId, b['id'] as int, VerificationDraft(found: true, assetStatus: 'Regular', locationId: l2));
    await expectLater(app.verifications.save(campaignId, c['id'] as int, const VerificationDraft(found: true, assetStatus: 'Para Baja')),
        throwsA(isA<VerificationException>()), reason: 'PARA BAJA hallado sin motivo');

    // 3 · Reinicio de la app (mismos archivos y almacén seguro): las pendientes siguen ahí
    await app.database.close();
    app = App(dir, store);
    expect((await (await app.database.open()).query('sync_queue', where: "status = 'PENDIENTE_SINCRONIZACION'")), hasLength(2));

    // 4 · Pérdida de conexión: servidor inalcanzable → nada se marca
    final offline = App(dir, store, baseUrl: 'http://127.0.0.1:1/invent');
    final r0 = await offline.sync.run();
    expect(r0.stoppedBy, ApiException.network);
    await offline.database.close();
    final afterLoss = await (await app.database.open()).query('sync_queue', orderBy: 'id');
    expect(afterLoss.map((o) => o['status']).toSet(), {'PENDIENTE_SINCRONIZACION'});
    expect(afterLoss.map((o) => o['attempts']).toSet(), {1});

    // 5 · Mientras tanto, alguien cambia en la web la ubicación del bien B
    await control('editar-bien', {'id': '${b['id']}', 'location_id': '$l3'});

    // 6 · Sincronización real
    final r1 = await app.sync.run();
    expect([r1.accepted, r1.conflicts, r1.rejected, r1.photosUploaded], [1, 1, 0, 1], reason: r1.toString());
    final ops = {for (final o in await (await app.database.open()).query('sync_queue')) o['op_uuid']: o};
    expect(ops[opA]!['status'], 'SINCRONIZADA');
    expect(ops[opB]!['status'], 'CONFLICTO');
    expect(ops[opB]!['last_error'], startsWith('ASSET_CHANGED'));
    final hA = await control('hechos', {'op': opA, 'asset': '${a['id']}'});
    expect(hA['op_status'], 'SINCRONIZADA');
    expect(hA['audit_verify_op'], 1);
    expect(hA['verifications'], 1);
    expect(int.parse('${hA['verified_by']}'), userId);
    expect(hA['asset_status'], 'Malo');
    expect(hA['evidence_photos'], 1);
    expect(hA['main_photo'], before['main_photo'], reason: 'la evidencia no reemplaza la foto principal');
    final hB = await control('hechos', {'op': opB, 'asset': '${b['id']}'});
    expect(int.parse('${hB['location_id']}'), l3, reason: 'conflicto: el dato del servidor NO se sobrescribe');
    expect(hB['verifications'], 0);
    expect(hB['op_status'], 'CONFLICTO');
    final localA = (await (await app.database.open()).query('assets', where: 'campaign_id = ? AND id = ?', whereArgs: [campaignId, a['id']])).single;
    expect(localA['asset_status'], 'Malo', reason: 'el bien local toma el estado del servidor');

    // 7 · Reenvío de la MISMA operación (como tras un corte con respuesta perdida): no duplica nada
    final rowA = ops[opA]!;
    final resend = await app.auth.authorized((t) => app.api.post('/sync/operations', accessToken: t, body: {
          'operations': [
            {
              'op_uuid': opA, 'type': 'VERIFY', 'campaign_id': campaignId, 'asset_id': a['id'], 'device_created_at': rowA['created_at'],
              'base_verification_token': rowA['base_verification_token'], 'base_asset_version': rowA['base_asset_updated_at'],
              'base_asset': jsonDecode(rowA['base_asset'] as String), 'data': jsonDecode(rowA['payload'] as String),
            }
          ]
        }));
    expect((resend['results'] as List).single['result'], 'ALREADY_PROCESSED');
    final hA2 = await control('hechos', {'op': opA, 'asset': '${a['id']}'});
    expect([hA2['audit_verify_op'], hA2['verifications'], hA2['op_rows']], [1, 1, 1]);

    // 8 · Revocación: lo registrado sin conexión ANTES de revocar se rechaza y se conserva localmente
    final opC = await app.verifications.save(campaignId, c['id'] as int, const VerificationDraft(found: true, assetStatus: 'Bueno'));
    await control('revocar', {'user_id': '$userId'});
    final r2 = await app.sync.run();
    expect(r2.rejected, 1, reason: r2.toString());
    final rowC = (await (await app.database.open()).query('sync_queue', where: 'op_uuid = ?', whereArgs: [opC])).single;
    expect(rowC['status'], 'RECHAZADA');
    expect(rowC['last_error'], startsWith('CAMPAIGN_NOT_ASSIGNED'));
    expect((await control('hechos', {'op': opC, 'asset': '${c['id']}'}))['verifications'], 0);
    await expectLater(app.campaigns.download(campaignId), throwsA(isA<ApiException>().having((e) => e.errorCode, 'c', 'CAMPAIGN_NOT_ASSIGNED')));

    // 9 · Ningún bien fue creado
    expect((await control('hechos', {}))['assets_total'], before['assets_total']);
    await app.database.close();
  }, timeout: const Timeout(Duration(minutes: 3)));
}
