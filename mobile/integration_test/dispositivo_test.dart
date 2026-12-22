// Validación EN EL TELÉFONO (Android real): SQLCipher, Keystore, reloj nativo, lector QR (ML Kit) y el flujo completo
// contra la API AISLADA (php -S en el PC, por «adb reverse» USB). Lo lanza:
//   flutter test integration_test/dispositivo_test.dart -d <id> --dart-define-from-file=<estado del entorno>
// Usa nombres propios de archivos y claves («prueba_*»): no toca la base ni la clave de la app normal.
import 'dart:convert';
import 'dart:io';
import 'dart:typed_data';

import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:integration_test/integration_test.dart';
import 'package:invent_mobile/core/config/app_config.dart';
import 'package:invent_mobile/core/network/api_client.dart';
import 'package:invent_mobile/core/network/api_exception.dart';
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
import 'package:mobile_scanner/mobile_scanner.dart';
import 'package:path/path.dart' as p;
import 'package:sqflite_sqlcipher/sqflite.dart' as cipher;

const url = String.fromEnvironment('URL');
const secret = String.fromEnvironment('SECRET');
const user = String.fromEnvironment('USUARIO');
const otherUser = String.fromEnvironment('USUARIO_SIN_ASIGNAR');
const pass = String.fromEnvironment('PASSWORD');
const userId = int.fromEnvironment('USER_ID');
const closedCampaign = int.fromEnvironment('CLOSED_CAMPAIGN_ID');
const qrCode = String.fromEnvironment('QR_CODE');
const qrPng = String.fromEnvironment('QR_PNG_B64');
const qrInvalidPng = String.fromEnvironment('QR_INVALIDO_PNG_B64');
const outsideCode = String.fromEnvironment('OUTSIDE_CODE');
const dischargedCode = String.fromEnvironment('DISCHARGED_CODE');

/// Imagen en blanco de 64×64 (ML Kit exige al menos 32×32 píxeles).
const blankPng = String.fromEnvironment('BLANCO_PNG_B64');

/// Almacén Keystore real con claves propias de la prueba (prefijo propio, p. ej. «prueba.cifrado.»): no pisa la clave de la app.
class PrefixedKeystore implements SecureStore {
  PrefixedKeystore(this.prefix);
  final String prefix;
  final KeystoreSecureStore _real = KeystoreSecureStore();
  final Set<String> used = {};

  @override
  Future<String?> read(String key) => _real.read('$prefix$key');
  @override
  Future<void> write(String key, String value) {
    used.add(key);
    return _real.write('$prefix$key', value);
  }

  @override
  Future<void> delete(String key) => _real.delete('$prefix$key');

  Future<void> clear() async {
    for (final k in [...used, ...SecureKeys.sessionKeys, SecureKeys.databaseKey, SecureKeys.deviceUuid]) {
      await _real.delete('$prefix$k');
    }
  }
}

class Stack {
  Stack(this.store, this.fileName, {String? baseUrl}) {
    final config = AppConfig.parse(baseUrl: baseUrl ?? url, allowHttp: true, environment: 'dispositivo');
    api = ApiClient(config: config, timeout: const Duration(seconds: 15));
    database = DatabaseManager(directory: cipher.getDatabasesPath, opener: SqlCipherDatabaseOpener(), keys: DatabaseKeyProvider(store), fileName: fileName);
    auth = AuthRepository(api: api, store: store, database: database, device: DeviceIdentity(store), clock: PlatformDeviceClock(), appVersion: 'prueba-dispositivo');
    campaigns = CampaignRepository(api: api, auth: auth, database: database);
    assets = AssetRepository(database: database, api: api, auth: auth);
    verifications = VerificationRepository(database: database, auth: auth, assets: assets);
    sync = SyncEngine(database: database, api: api, auth: auth);
  }

  final SecureStore store;
  final String fileName;
  late final ApiClient api;
  late final DatabaseManager database;
  late final AuthRepository auth;
  late final CampaignRepository campaigns;
  late final AssetRepository assets;
  late final VerificationRepository verifications;
  late final SyncEngine sync;
}

Future<Map<String, dynamic>> control(String action, Map<String, String> q) async {
  final r = await http.get(Uri.parse(url).replace(path: '/__e2e/$action', queryParameters: q), headers: {'X-E2E-Secret': secret});
  expect(r.statusCode, 200, reason: 'control $action');
  return jsonDecode(r.body) as Map<String, dynamic>;
}

bool containsBytes(Uint8List hay, List<int> needle) {
  outer:
  for (var i = 0; i <= hay.length - needle.length; i++) {
    for (var j = 0; j < needle.length; j++) {
      if (hay[i + j] != needle[j]) {
        continue outer;
      }
    }
    return true;
  }
  return false;
}

void main() {
  IntegrationTestWidgetsFlutterBinding.ensureInitialized();
  final log = <String>[];
  void evidence(String s) {
    log.add(s);
    // ignore: avoid_print
    print('EVIDENCIA: $s');
  }

  group('Seguridad local en el dispositivo', () {
    final store = PrefixedKeystore('prueba.cifrado.');
    const file = 'prueba_cifrado.db';
    const marker = 'MARCADOR_EN_CLARO_7Q2X';
    tearDownAll(() async {
      await cipher.deleteDatabase(p.join(await cipher.getDatabasesPath(), file));
      await store.clear();
    });

    test('SQLCipher real: cipher_version, archivo ilegible sin la clave y contenido no visible en claro', () async {
      final dir = await cipher.getDatabasesPath();
      await cipher.deleteDatabase(p.join(dir, file));
      await store.clear();
      final manager = DatabaseManager(directory: () async => dir, opener: SqlCipherDatabaseOpener(), keys: DatabaseKeyProvider(store), fileName: file);
      final db = await manager.open();
      final version = (await db.rawQuery('PRAGMA cipher_version')).first.values.first;
      evidence('PRAGMA cipher_version = $version');
      expect('$version', isNotEmpty);
      expect(await db.getVersion(), LocalSchema.version);
      await db.insert('sync_queue', {'op_uuid': 'cifrado-1', 'op_type': 'VERIFY', 'user_id': 1, 'device_uuid': 'd', 'campaign_id': 1, 'asset_id': 1,
          'payload': jsonEncode({'observations': marker}), 'created_at': 'x', 'updated_at': 'x'});
      await manager.close();

      final bytes = await File(p.join(dir, file)).readAsBytes();
      final header = String.fromCharCodes(bytes.take(16));
      evidence('archivo ${bytes.length} bytes; cabecera (16 bytes, hex) = ${bytes.take(16).map((b) => b.toRadixString(16).padLeft(2, '0')).join()}');
      expect(header, isNot('SQLite format 3\u0000'), reason: 'una base SQLite sin cifrar empieza con «SQLite format 3»');
      expect(containsBytes(bytes, utf8.encode(marker)), isFalse, reason: 'el texto guardado no aparece en claro en el archivo');
      expect(containsBytes(bytes, utf8.encode('sync_queue')), isFalse, reason: 'ni siquiera los nombres de tablas aparecen en claro');
      evidence('el marcador y los nombres de tablas NO aparecen en el archivo');

      Object? noKey;
      try {
        final plain = await cipher.openDatabase(p.join(dir, file), singleInstance: false);
        await plain.rawQuery('SELECT COUNT(*) FROM sync_queue');
        await plain.close();
      } catch (e) {
        noKey = e;
      }
      evidence('abrir sin clave → ${noKey.runtimeType}: ${'$noKey'.split('\n').first}');
      expect(noKey, isNotNull, reason: 'sin la clave la base no se puede leer');

      Object? wrongKey;
      try {
        final wrong = await cipher.openDatabase(p.join(dir, file), password: 'clave-equivocada', singleInstance: false);
        await wrong.rawQuery('SELECT COUNT(*) FROM sync_queue');
        await wrong.close();
      } catch (e) {
        wrongKey = e;
      }
      evidence('abrir con otra clave → ${wrongKey.runtimeType}');
      expect(wrongKey, isNotNull);

      final again = await manager.open();
      expect(jsonDecode((await again.query('sync_queue')).single['payload'] as String)['observations'], marker,
          reason: 'con la clave del Keystore se lee normalmente');
      await manager.close();
    });

    test('Keystore: la clave de 64 hex existe en el almacén seguro y NO está en claro en las preferencias de la app', () async {
      final key = await store.read(SecureKeys.databaseKey);
      expect(key, matches(RegExp(r'^[0-9a-f]{64}$')));
      final prefsDir = Directory(p.join(p.dirname(await cipher.getDatabasesPath()), 'shared_prefs'));
      final files = prefsDir.existsSync() ? prefsDir.listSync().whereType<File>().toList() : <File>[];
      evidence('shared_prefs: ${files.map((f) => p.basename(f.path)).join(', ')}');
      for (final f in files) {
        expect(f.readAsStringSync().contains(key!), isFalse, reason: 'clave en claro en ${p.basename(f.path)}');
      }
      evidence('la clave de la base no aparece en claro en ningún archivo de preferencias');
    });

    test('reloj nativo (MethodChannel): tiempo monotónico y contador de arranques', () async {
      final r = await PlatformDeviceClock().read();
      evidence('elapsedRealtimeMs=${r.elapsedRealtimeMs} bootCount=${r.bootCount}');
      expect(r.elapsedRealtimeMs, isNotNull);
      expect(r.elapsedRealtimeMs!, greaterThan(0));
    });
  });

  group('Lector QR (ML Kit en el dispositivo)', () {
    Future<String?> decode(String b64) async {
      final f = File(p.join(Directory.systemTemp.path, 'qr_${DateTime.now().microsecondsSinceEpoch}.png'));
      await f.writeAsBytes(base64Decode(b64));
      final c = MobileScannerController(autoStart: false);
      try {
        final capture = await c.analyzeImage(f.path, formats: const [BarcodeFormat.qrCode]);
        return capture?.barcodes.firstOrNull?.rawValue;
      } finally {
        await c.dispose();
        await f.delete();
      }
    }

    test('el QR oficial de INVENT (generado por QrEncoder del servidor) se lee y da el código patrimonial', () async {
      final value = await decode(qrPng);
      evidence('QR oficial leído en el teléfono: «$value» (esperado «$qrCode»)');
      expect(value, qrCode);
    });

    test('imagen sin QR → nada leído; QR con contenido ajeno → texto que no es un código descargado', () async {
      final blank = await () async {
        final png = base64Decode(blankPng);
        final f = File(p.join(Directory.systemTemp.path, 'blank.png'));
        await f.writeAsBytes(png);
        final c = MobileScannerController(autoStart: false);
        try {
          return await c.analyzeImage(f.path);
        } finally {
          await c.dispose();
        }
      }();
      expect(blank?.barcodes ?? const [], isEmpty);
      final other = await decode(qrInvalidPng);
      evidence('QR ajeno leído: «$other»');
      expect(other, isNot(qrCode));
    });
  });

  group('Flujo completo en el teléfono contra la API aislada', () {
    final store = PrefixedKeystore('prueba.flujo.');
    const file = 'prueba_flujo.db';
    tearDownAll(() async {
      await cipher.deleteDatabase(p.join(await cipher.getDatabasesPath(), file));
      await store.clear();
    });

    test('login, descarga, verificación sin conexión, reinicio, servidor caído, sincronización, idempotencia, conflicto, revocación', () async {
      await cipher.deleteDatabase(p.join(await cipher.getDatabasesPath(), file));
      await store.clear();
      var app = Stack(store, file);

      // Acceso
      await expectLater(app.auth.login(user, 'incorrecta'), throwsA(isA<ApiException>().having((e) => e.statusCode, 's', 401)));
      final down = Stack(PrefixedKeystore('prueba.caido.'), 'prueba_caido.db', baseUrl: 'http://127.0.0.1:1/invent');
      await expectLater(down.auth.login(user, pass), throwsA(isA<ApiException>().having((e) => e.isNetwork, 'red', true)));
      await down.database.wipe();
      final session = await app.auth.login(user, pass);
      expect(session.userId, userId);
      evidence('login correcto; plazo offline hasta ${session.anchor.offlineValidUntil.toIso8601String()}');

      // Campañas: sólo la abierta asignada (la cerrada no aparece)
      final list = await app.campaigns.fetchAssigned();
      expect(list.map((c) => c.id), isNot(contains(closedCampaign)));
      expect(list, hasLength(1));
      await expectLater(app.campaigns.download(closedCampaign), throwsA(isA<ApiException>().having((e) => e.errorCode, 'c', 'CAMPAIGN_CLOSED')));
      final campaignId = list.single.id;
      final dl = await app.campaigns.download(campaignId);
      evidence('descargados ${dl.assets} bienes (oficina ∪ lista)');
      final db = await app.database.open();
      final rows = await db.query('assets',
          where: "campaign_id = ? AND office_id IS NOT NULL AND location_id IS NOT NULL AND operational_status = 'ACTIVO' AND custom_code <> ?"
              ' AND id NOT IN (SELECT asset_id FROM verifications_server)',
          whereArgs: [campaignId, qrCode],
          orderBy: 'id');
      final a = rows[0], b = rows[1], c = rows[2];
      expect((await db.query('assets', where: 'campaign_id = ? AND office_id IS NULL', whereArgs: [campaignId])), hasLength(1),
          reason: 'bien sin oficina incluido por LISTA');
      expect((await app.assets.resolve(campaignId, qrCode, online: false)), isA<FoundLocally>(), reason: 'el código del QR está descargado');
      for (final code in [outsideCode, dischargedCode, 'NO-EXISTE-DISPOSITIVO']) {
        final r = await app.assets.resolve(campaignId, code, online: true) as NotDownloaded;
        evidence('código $code → ${r.status}');
      }
      expect((await app.assets.resolve(campaignId, outsideCode, online: true) as NotDownloaded).status, 'OUT_OF_SCOPE');
      expect((await app.assets.resolve(campaignId, dischargedCode, online: true) as NotDownloaded).status, 'OUT_OF_SCOPE'); // no se revela si está de baja
      expect((await app.assets.resolve(campaignId, 'NO-EXISTE-DISPOSITIVO', online: true) as NotDownloaded).status, 'OUT_OF_SCOPE'); // ni si existe
      expect((await app.assets.resolve(campaignId, 'NO-EXISTE-DISPOSITIVO', online: false) as NotDownloaded).status, isNull);

      // Verificaciones (en la base cifrada), con foto real
      final photo = base64Decode(qrPng);
      final before = await control('hechos', {'asset': '${a['id']}'});
      final opA = await app.verifications.save(campaignId, a['id'] as int,
          VerificationDraft(found: true, assetStatus: 'Malo', observations: 'Dispositivo: pata rota', photos: [PhotoInput(photo, 'image/png')]));
      final locs = (await db.query('cat_locations', orderBy: 'id')).map((r) => r['id'] as int).toList();
      final l2 = locs.firstWhere((l) => l != b['location_id']);
      final l3 = locs.firstWhere((l) => l != b['location_id'] && l != l2);
      final opB = await app.verifications.save(campaignId, b['id'] as int, VerificationDraft(found: true, assetStatus: 'Regular', locationId: l2));
      await expectLater(app.verifications.save(campaignId, c['id'] as int, const VerificationDraft(found: true, assetStatus: 'Para Baja')),
          throwsA(isA<VerificationException>()));

      // «Reinicio»: se cierra la base y se reconstruye toda la pila (misma base cifrada y mismo Keystore)
      await app.database.close();
      app = Stack(store, file);
      final pending = await (await app.database.open()).query('sync_queue', where: "status = 'PENDIENTE_SINCRONIZACION'");
      expect(pending, hasLength(2));
      expect(await (await app.database.open()).query('sync_photos'), hasLength(1));

      // Servidor inalcanzable: nada se marca
      final unreachable = Stack(store, file, baseUrl: 'http://127.0.0.1:1/invent');
      final r0 = await unreachable.sync.run();
      expect(r0.stoppedBy, ApiException.network);
      await unreachable.database.close();
      app = Stack(store, file);
      expect((await (await app.database.open()).query('sync_queue')).map((o) => o['status']).toSet(), {'PENDIENTE_SINCRONIZACION'});

      // Cambio en el servidor después de la descarga → conflicto
      await control('editar-bien', {'id': '${b['id']}', 'location_id': '$l3'});
      final r1 = await app.sync.run();
      evidence('sincronización: $r1');
      expect([r1.accepted, r1.conflicts, r1.photosUploaded], [1, 1, 1]);
      final hA = await control('hechos', {'op': opA, 'asset': '${a['id']}'});
      expect([hA['op_status'], hA['audit_verify_op'], hA['verifications'], hA['asset_status'], hA['evidence_photos']], ['SINCRONIZADA', 1, 1, 'Malo', 1]);
      expect(int.parse('${hA['verified_by']}'), userId);
      expect(hA['main_photo'], before['main_photo']);
      final hB = await control('hechos', {'op': opB, 'asset': '${b['id']}'});
      expect([int.parse('${hB['location_id']}'), hB['verifications'], hB['op_status']], [l3, 0, 'CONFLICTO']);
      final localB = (await (await app.database.open()).query('sync_queue', where: 'op_uuid = ?', whereArgs: [opB])).single;
      expect(localB['status'], 'CONFLICTO');
      expect(jsonDecode(localB['payload'] as String)['location_id'], l2, reason: 'el cambio local se conserva');

      // Idempotencia: reenvío de la operación A
      final rowA = (await (await app.database.open()).query('sync_queue', where: 'op_uuid = ?', whereArgs: [opA])).single;
      final resend = await app.auth.authorized((t) => app.api.post('/sync/operations', accessToken: t, body: {
            'operations': [
              {'op_uuid': opA, 'type': 'VERIFY', 'campaign_id': campaignId, 'asset_id': a['id'], 'device_created_at': rowA['created_at'],
               'base_verification_token': rowA['base_verification_token'], 'base_asset_version': rowA['base_asset_updated_at'],
               'base_asset': jsonDecode(rowA['base_asset'] as String), 'data': jsonDecode(rowA['payload'] as String)}
            ]
          }));
      expect((resend['results'] as List).single['result'], 'ALREADY_PROCESSED');
      final hA2 = await control('hechos', {'op': opA, 'asset': '${a['id']}'});
      expect([hA2['audit_verify_op'], hA2['verifications'], hA2['op_rows']], [1, 1, 1]);
      evidence('reenvío → ALREADY_PROCESSED; 1 verificación, 1 auditoría');

      // Usuario sin asignación: no ve campañas ni descarga
      final other = Stack(PrefixedKeystore('prueba.otro.'), 'prueba_otro.db');
      await other.auth.login(otherUser, pass);
      expect(await other.campaigns.fetchAssigned(), isEmpty);
      await expectLater(other.campaigns.download(campaignId), throwsA(isA<ApiException>().having((e) => e.errorCode, 'c', 'CAMPAIGN_NOT_ASSIGNED')));
      await other.database.wipe();

      // Revocación: lo registrado antes se rechaza al sincronizar; los datos locales se conservan
      final opC = await app.verifications.save(campaignId, c['id'] as int, const VerificationDraft(found: true, assetStatus: 'Bueno', observations: 'antes de revocar'));
      await control('revocar', {'user_id': '$userId'});
      final r2 = await app.sync.run();
      expect(r2.rejected, 1);
      final rowC = (await (await app.database.open()).query('sync_queue', where: 'op_uuid = ?', whereArgs: [opC])).single;
      expect(rowC['status'], 'RECHAZADA');
      expect(rowC['last_error'], startsWith('CAMPAIGN_NOT_ASSIGNED'));
      expect(jsonDecode(rowC['payload'] as String)['observations'], 'antes de revocar');
      expect((await control('hechos', {'op': opC, 'asset': '${c['id']}'}))['verifications'], 0);
      expect((await control('hechos', {}))['assets_total'], before['assets_total']);
      evidence('revocación: operación RECHAZADA (CAMPAIGN_NOT_ASSIGNED) y conservada localmente; sin altas de bienes');
      await app.database.close();
    }, timeout: const Timeout(Duration(minutes: 4)));
  });
}
