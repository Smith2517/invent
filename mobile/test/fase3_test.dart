import 'dart:convert';
import 'dart:typed_data';

import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:invent_mobile/core/network/api_exception.dart';
import 'package:invent_mobile/core/security/database_key.dart';
import 'package:invent_mobile/core/security/secure_store.dart';
import 'package:invent_mobile/core/storage/database_manager.dart';
import 'package:invent_mobile/core/storage/local_database.dart';
import 'package:invent_mobile/features/assets/asset_repository.dart';
import 'package:invent_mobile/features/verification/verification_repository.dart';
import 'package:sqflite_common_ffi/sqflite_ffi.dart';

import 'helpers.dart';

final Uint8List jpeg = Uint8List.fromList([0xFF, 0xD8, 0xFF, 0xE0, 1, 2, 3, 4]);

void main() {
  late TestStack s;
  setUp(() => s = TestStack.create());
  tearDown(() => s.dispose());

  /// Sesión + campaña 1 descargada (5 bienes: 101 ya verificado en el servidor, 105 sin oficina).
  Future<void> ready() async {
    s.server.on('POST', '/auth/login', (_) => FakeServer.ok(sessionPayload()));
    await s.auth.login('u7', 'clave');
    serveDownload(s.server);
    await s.campaigns.download(1);
  }

  Future<Database> db() => s.database.open();
  Future<List<Map<String, Object?>>> queue() async => (await db()).query('sync_queue', orderBy: 'id');
  http.Response accepted(Map<String, dynamic> op, {String status = 'Malo', int verificationId = 900}) => FakeServer.ok({
        'results': [
          {
            'op_uuid': op['op_uuid'], 'result': 'ACCEPTED', 'http_code': 200, 'error_code': null, 'message': 'ok', 'verification_id': verificationId,
            'server': {
              'asset': {'id': op['asset_id'], 'asset_status': status, 'condition_reason_id': null, 'office_id': 29, 'responsible_id': null,
                        'location_id': 4, 'category_id': null, 'characteristics': null, 'version': '2026-10-09T15:00:00-05:00'},
              'verification': {'found': 1, 'asset_status': status, 'verified_at': '2026-10-09T15:00:00-05:00', 'verified_by_name': 'Usuario 7',
                               'token': '$verificationId|2026-10-09 15:00:00'},
            },
          }
        ]
      });
  List<Map<String, dynamic>> sentOps(http.Request r) => ((jsonDecode(r.body) as Map)['operations'] as List).cast<Map<String, dynamic>>();

  group('Esquema local v2', () {
    test('migración v1 → v2 conserva las operaciones pendientes y agrega base_asset y sync_photos', () async {
      final path = '${s.dir.path}/invent_mobile.db';
      sqfliteFfiInit();
      final v1 = await databaseFactoryFfi.openDatabase(path, options: OpenDatabaseOptions(
          version: 1, onConfigure: LocalSchema.configure, onCreate: (d, _) => LocalSchema.upgrade(d, 0, 1), singleInstance: false));
      await v1.insert('sync_queue', {'op_uuid': 'a1b2', 'op_type': 'VERIFY', 'user_id': 7, 'device_uuid': 'd', 'campaign_id': 1,
          'asset_id': 1, 'payload': '{}', 'created_at': 'x', 'updated_at': 'x'});
      await v1.close();
      await s.store.write(SecureKeys.databaseKey, 'a' * 64);   // la base existe: su clave también
      final d = await db();
      expect(await d.getVersion(), LocalSchema.version);
      final cols = (await d.rawQuery('PRAGMA table_info(sync_queue)')).map((c) => c['name']);
      expect(cols, contains('base_asset'));
      expect((await d.query('sync_queue')).single['op_uuid'], 'a1b2');
      expect(() => d.update('sync_queue', {'base_asset': '{}'}), throwsA(isA<DatabaseException>()), reason: 'base_asset también es inmutable');
      expect((await d.rawQuery("SELECT name FROM sqlite_master WHERE name = 'sync_photos'")), hasLength(1));
    });
  });

  group('Registro local de verificaciones (sin conexión)', () {
    setUp(ready);

    test('hallado: una operación PENDIENTE con UUID, campaña, bien, usuario, dispositivo, hora local, base y sólo los cambios', () async {
      final uuid = await s.verifications.save(1, 102, const VerificationDraft(found: true, assetStatus: 'Para Reparación',
          officeId: 29, locationId: 4, characteristics: '  ', observations: 'Rayado'));
      final op = (await queue()).single;
      expect(op['op_uuid'], uuid);
      expect(op['status'], 'PENDIENTE_SINCRONIZACION');
      expect([op['campaign_id'], op['asset_id'], op['user_id']], [1, 102, 7]);
      expect(op['device_uuid'], s.store.values[SecureKeys.deviceUuid]);
      expect(op['created_at'], isNotNull);
      expect(op['base_verification_token'], '');
      expect(op['base_asset_updated_at'], '2026-10-01T00:00:00-05:00');
      expect(jsonDecode(op['base_asset'] as String), containsPair('asset_status', 'Bueno'));
      final p = jsonDecode(op['payload'] as String) as Map;
      expect(p['found'], 1);
      expect(p['asset_status'], 'Para Reparación', reason: 'valor INTERNO oficial, no el texto visible');
      expect(p['office_id'], isNull, reason: 'no cambió: no se envía');
      expect(p['characteristics'], isNull, reason: 'sin cambios reales (sólo espacios) no se envía');
      expect(p['observations'], 'Rayado');
    });

    // 2026-11-11: un bien ya verificado en el servidor no se vuelve a verificar desde la app (se anula desde la web).
    // Antes esta prueba registraba una segunda verificación con la ficha de concurrencia '9|x'.
    test('un bien ya verificado en el servidor no se vuelve a verificar: se rechaza sin encolar nada', () async {
      await expectLater(s.verifications.save(1, 101, const VerificationDraft(found: true, assetStatus: 'Bueno')),
          throwsA(isA<VerificationException>().having((e) => e.message, 'message', contains('ya está verificado'))));
      expect(await queue(), isEmpty);
    });

    test('PARA BAJA hallado exige un motivo ACTIVO del catálogo; no hallado no lo exige', () async {
      await expectLater(s.verifications.save(1, 102, const VerificationDraft(found: true, assetStatus: 'Para Baja')),
          throwsA(isA<VerificationException>()));
      await expectLater(s.verifications.save(1, 102, const VerificationDraft(found: true, assetStatus: 'Para Baja', conditionReasonId: 77)),
          throwsA(isA<VerificationException>()));
      await s.verifications.save(1, 102, const VerificationDraft(found: true, assetStatus: 'Para Baja', conditionReasonId: 1));
      expect(jsonDecode((await queue()).single['payload'] as String)['condition_reason_id'], 1);
      await s.verifications.save(1, 103, const VerificationDraft(found: false, assetStatus: 'Para Baja', observations: 'No está'));
      final notFound = jsonDecode((await queue()).last['payload'] as String) as Map;
      expect(notFound['found'], 0);
      expect(notFound['asset_status'], 'Bueno', reason: 'no hallado: se registra el estado actual y el bien no se modifica');
      expect(notFound.containsKey('condition_reason_id'), isFalse);
      expect(notFound.containsKey('office_id'), isFalse);
    });

    test('estado fuera de los 5 oficiales → rechazado localmente', () async {
      await expectLater(s.verifications.save(1, 102, const VerificationDraft(found: true, assetStatus: 'Chatarra')),
          throwsA(isA<VerificationException>()));
    });

    test('fotos: hasta 3 y sólo si fue hallado; se guardan cifradas en la base, en la misma transacción', () async {
      await expectLater(
          s.verifications.save(1, 102, VerificationDraft(found: false, photos: [PhotoInput(jpeg, 'image/jpeg')])), throwsA(isA<VerificationException>()));
      await expectLater(s.verifications.save(1, 102, VerificationDraft(found: true, photos: List.filled(4, PhotoInput(jpeg, 'image/jpeg')))),
          throwsA(isA<VerificationException>()));
      final uuid = await s.verifications.save(1, 102, VerificationDraft(found: true, photos: List.filled(3, PhotoInput(jpeg, 'image/jpeg'))));
      final photos = await (await db()).query('sync_photos', where: 'op_uuid = ?', whereArgs: [uuid]);
      expect(photos, hasLength(3));
      expect(photos.first['bytes'], jpeg);
      expect(photos.first['status'], 'PENDIENTE');
    });

    test('atomicidad: si falla el guardado de una foto, no queda la operación a medias', () async {
      await (await db()).execute("CREATE TRIGGER t_fail BEFORE INSERT ON sync_photos BEGIN SELECT RAISE(ABORT, 'falla simulada'); END");
      await expectLater(s.verifications.save(1, 102, VerificationDraft(found: true, photos: [PhotoInput(jpeg, 'image/jpeg')])),
          throwsA(isA<DatabaseException>()));
      expect(await queue(), isEmpty);
    });

    test('un bien con verificación PENDIENTE no admite otra hasta sincronizar', () async {
      await s.verifications.save(1, 102, const VerificationDraft(found: true));
      await expectLater(s.verifications.save(1, 102, const VerificationDraft(found: false)), throwsA(isA<VerificationException>()));
    });

    test('bien no descargado: no se verifica ni se crea (nada en la cola)', () async {
      await expectLater(s.verifications.save(1, 999, const VerificationDraft(found: true)), throwsA(isA<VerificationException>()));
      expect(await queue(), isEmpty);
      expect((await (await db()).query('assets')).length, 5);
    });

    test('plazo sin conexión vencido (7 días): no se registran verificaciones', () async {
      s.clock.now = s.clock.now.add(const Duration(days: 8));
      s.clock.elapsed += 8 * 86400000;
      await expectLater(s.verifications.save(1, 102, const VerificationDraft(found: true)), throwsA(isA<VerificationException>()));
    });

    test('reinicio de la app: la operación guardada sigue pendiente y se sincroniza después', () async {
      final uuid = await s.verifications.save(1, 102, VerificationDraft(found: true, assetStatus: 'Malo', photos: [PhotoInput(jpeg, 'image/jpeg')]));
      await s.database.close();   // la app se cierra (o se mata) después del commit local
      final reopened = DatabaseManager(directory: () async => s.dir.path, opener: FfiOpener(), keys: DatabaseKeyProvider(s.store));
      final rows = await (await reopened.open()).query('sync_queue');
      expect(rows.single['op_uuid'], uuid);
      expect(rows.single['status'], 'PENDIENTE_SINCRONIZACION');
      expect(await (await reopened.open()).query('sync_photos'), hasLength(1));
      await reopened.close();
    });
  });

  group('Sincronización', () {
    setUp(ready);

    test('ACCEPTED → SINCRONIZADA; el bien local toma la versión del servidor; luego se suben las fotos', () async {
      await s.verifications.save(1, 102, VerificationDraft(found: true, assetStatus: 'Malo', photos: [PhotoInput(jpeg, 'image/jpeg')]));
      Map<String, dynamic>? wire;
      s.server.on('POST', '/sync/operations', (r) {
        wire = sentOps(r).single;
        return accepted(wire!);
      });
      var photoBody = <String, dynamic>{};
      s.server.on('POST', '/sync/operations/${(await queue()).single['op_uuid']}/photos', (r) {
        photoBody = jsonDecode(r.body) as Map<String, dynamic>;
        return FakeServer.ok({'result': 'ACCEPTED'});
      });
      final report = await s.sync.run();
      expect(report.accepted, 1);
      expect(report.photosUploaded, 1);
      expect(wire!['base_asset'], isA<Map<String, dynamic>>());
      expect(wire!['base_verification_token'], '');
      expect(wire!['data']['asset_status'], 'Malo');
      final op = (await queue()).single;
      expect(op['status'], 'SINCRONIZADA');
      expect(op['synced_at'], isNotNull);
      final a = (await (await db()).query('assets', where: 'id = 102')).single;
      expect(a['asset_status'], 'Malo');
      expect(a['server_updated_at'], '2026-10-09T15:00:00-05:00');
      expect((await (await db()).query('verifications_server', where: 'asset_id = 102')).single['verification_token'], '900|2026-10-09 15:00:00');
      expect(photoBody['content'], startsWith('data:image/jpeg;base64,'));
      final photo = (await (await db()).query('sync_photos')).single;
      expect(photo['status'], 'SUBIDA');
      expect(photo['bytes'], isNull, reason: 'subida confirmada: se libera el contenido');
    });

    test('ALREADY_PROCESSED: se toma el resultado ORIGINAL (aceptado → SINCRONIZADA; conflicto → CONFLICTO)', () async {
      await s.verifications.save(1, 102, const VerificationDraft(found: true));
      await s.verifications.save(1, 103, const VerificationDraft(found: true));
      s.server.on('POST', '/sync/operations', (r) {
        final ops = sentOps(r);
        final ok = (jsonDecode(accepted(ops[0]).body) as Map)['data']['results'][0];
        return FakeServer.ok({'results': [
          {'op_uuid': ops[0]['op_uuid'], 'result': 'ALREADY_PROCESSED', 'original': ok},
          {'op_uuid': ops[1]['op_uuid'], 'result': 'ALREADY_PROCESSED',
           'original': {'result': 'CONFLICT', 'error_code': 'VERIFICATION_CHANGED', 'message': 'otro', 'conflict': {'fields': <String>[]}}},
        ]});
      });
      final report = await s.sync.run();
      expect(report.alreadyProcessed, 2);
      expect((await queue()).map((o) => o['status']), ['SINCRONIZADA', 'CONFLICTO']);
    });

    test('CONFLICT y REJECTED: quedan con su motivo, se conservan los datos locales y sus fotos NO se suben', () async {
      await s.verifications.save(1, 102, VerificationDraft(found: true, assetStatus: 'Malo', photos: [PhotoInput(jpeg, 'image/jpeg')]));
      await s.verifications.save(1, 103, const VerificationDraft(found: true));
      s.server.on('POST', '/sync/operations', (r) {
        final ops = sentOps(r);
        return FakeServer.ok({'results': [
          {'op_uuid': ops[0]['op_uuid'], 'result': 'CONFLICT', 'http_code': 409, 'error_code': 'ASSET_CHANGED', 'message': 'cambió',
           'conflict': {'fields': ['location_id'], 'server': {'asset': {'location_id': 9}}}},
          {'op_uuid': ops[1]['op_uuid'], 'result': 'REJECTED', 'http_code': 403, 'error_code': 'CAMPAIGN_NOT_ASSIGNED', 'message': 'revocada'},
        ]});
      });
      final report = await s.sync.run();
      expect([report.conflicts, report.rejected, report.photosUploaded], [1, 1, 0]);
      final ops = await queue();
      expect(ops[0]['status'], 'CONFLICTO');
      expect(ops[0]['last_error'], 'ASSET_CHANGED: cambió');
      expect(jsonDecode(ops[0]['server_result'] as String)['conflict']['fields'], ['location_id']);
      expect(jsonDecode(ops[0]['payload'] as String)['asset_status'], 'Malo', reason: 'los cambios locales se conservan');
      expect(ops[1]['status'], 'RECHAZADA');
      expect(ops[1]['last_error'], 'CAMPAIGN_NOT_ASSIGNED: revocada');
      expect((await (await db()).query('sync_photos')).single['status'], 'PENDIENTE');
      // CAMPAIGN_NOT_ASSIGNED: la campaña ya no está autorizada y se retira su copia local (bienes y verificaciones);
      // las dos operaciones (y la foto pendiente) se conservan en la cola con su motivo.
      expect(await (await db()).query('campaigns'), isEmpty, reason: 'campaña revocada: se retira la copia local');
      expect(await (await db()).query('assets'), isEmpty);
    });

    test('ERROR del servidor o sin resultado: sigue PENDIENTE (intentos + 1) y se reintenta', () async {
      await s.verifications.save(1, 102, const VerificationDraft(found: true));
      await s.verifications.save(1, 103, const VerificationDraft(found: true));
      s.server.on('POST', '/sync/operations', (r) => FakeServer.ok({'results': [
            {'op_uuid': sentOps(r)[0]['op_uuid'], 'result': 'ERROR', 'error_code': 'SERVER_ERROR'},
          ]}));
      final report = await s.sync.run();
      expect(report.stillPending, 2);
      final ops = await queue();
      expect(ops.map((o) => o['status']).toSet(), {'PENDIENTE_SINCRONIZACION'});
      expect(ops.map((o) => o['attempts']), [1, 1]);
      expect(ops.map((o) => o['last_error']), ['SERVER_ERROR', 'SIN_RESULTADO']);
    });

    test('pérdida de conexión: nada se marca, todo queda pendiente con su intento', () async {
      await s.verifications.save(1, 102, const VerificationDraft(found: true));
      await s.verifications.save(1, 103, const VerificationDraft(found: true));
      await s.verifications.save(1, 104, const VerificationDraft(found: true));
      var calls = 0;
      s.server.on('POST', '/sync/operations', (r) {
        calls++;
        if (calls == 2) {
          throw http.ClientException('sin red');   // corte en el segundo lote
        }
        return accepted(sentOps(r).first);
      });
      final report = await s.sync.run();
      expect(report.stoppedBy, ApiException.network);
      final ops = await queue();
      expect(ops.map((o) => o['status']), ['SINCRONIZADA', 'PENDIENTE_SINCRONIZACION', 'PENDIENTE_SINCRONIZACION']);
      expect(ops[0]['attempts'], 1);
      expect(ops.skip(1).map((o) => o['last_error']), ['SIN_RESULTADO', 'SIN_CONEXION'], reason: 'lote 1: la 2.ª no vino en la respuesta');
    });

    test('se envían en orden de registro local, en lotes, y sólo las del usuario de la sesión', () async {
      await s.verifications.save(1, 104, const VerificationDraft(found: true));
      await s.verifications.save(1, 102, const VerificationDraft(found: true));
      await (await db()).insert('sync_queue', {'op_uuid': 'otro-usuario', 'op_type': 'VERIFY', 'user_id': 99, 'device_uuid': 'd',
          'campaign_id': 1, 'asset_id': 103, 'payload': '{}', 'created_at': 'x', 'updated_at': 'x'});
      await s.verifications.save(1, 103, const VerificationDraft(found: true));
      final seen = <int>[];
      s.server.on('POST', '/sync/operations', (r) {
        seen.addAll(sentOps(r).map((o) => o['asset_id'] as int));
        return FakeServer.ok({'results': <Object>[]});
      });
      await s.sync.run();
      expect(seen, [104, 102, 103]);
      expect(s.server.requests.where((r) => r.url.path.endsWith('/sync/operations')), hasLength(2), reason: 'lotes de 2');
    });

    test('sesión terminada durante la sincronización: excepción y las operaciones se conservan pendientes', () async {
      await s.verifications.save(1, 102, const VerificationDraft(found: true));
      s.server.on('POST', '/sync/operations', (_) => FakeServer.error(401, 'TOKEN_REVOKED', 'cerrada'));
      await expectLater(s.sync.run(), throwsA(isA<SessionEndedException>()));
      expect((await (await s.database.open()).query('sync_queue')).single['status'], 'PENDIENTE_SINCRONIZACION');
    });

    test('foto rechazada por el servidor → RECHAZADA con motivo; sin red → sigue PENDIENTE', () async {
      await s.verifications.save(1, 102, VerificationDraft(found: true, photos: [PhotoInput(jpeg, 'image/jpeg'), PhotoInput(jpeg, 'image/jpeg')]));
      final opUuid = (await queue()).single['op_uuid'];
      s.server.on('POST', '/sync/operations', (r) => accepted(sentOps(r).single));
      var n = 0;
      s.server.on('POST', '/sync/operations/$opUuid/photos', (_) {
        n++;
        if (n == 1) {
          return FakeServer.error(422, 'PHOTO_INVALID', 'no es imagen');
        }
        throw http.ClientException('sin red');
      });
      final report = await s.sync.run();
      expect(report.photosRejected, 1);
      final photos = await (await db()).query('sync_photos', orderBy: 'created_at');
      expect(photos.map((p) => p['status']).toSet(), {'RECHAZADA', 'PENDIENTE'});
    });
  });

  group('Bien ya verificado, edición de pendientes y etiqueta (2026-11-11)', () {
    setUp(ready);

    test('estado del bien: sin verificar → pendiente → verificado (tras sincronizar)', () async {
      expect((await s.assets.detail(1, 102))!.verificationState, AssetVerificationState.none);
      expect((await s.assets.detail(1, 102))!.canPrintLabel, isFalse, reason: 'la etiqueta va DESPUÉS de verificar');
      expect((await s.assets.detail(1, 101))!.verificationState, AssetVerificationState.verified, reason: '101 ya verificado en el servidor');
      await s.verifications.save(1, 102, const VerificationDraft(found: true, assetStatus: 'Malo'));
      final pending = (await s.assets.detail(1, 102))!;
      expect(pending.verificationState, AssetVerificationState.pending);
      expect(pending.canPrintLabel, isTrue);
      s.server.on('POST', '/sync/operations', (r) => accepted(sentOps(r).single));
      await s.sync.run();
      final verified = (await s.assets.detail(1, 102))!;
      expect(verified.verificationState, AssetVerificationState.verified);
      expect(verified.canPrintLabel, isTrue);
      await expectLater(s.verifications.save(1, 102, const VerificationDraft(found: true, assetStatus: 'Bueno')),
          throwsA(isA<VerificationException>()), reason: 'ya verificado: no se vuelve a verificar');
    });

    test('no hallado: verificado, pero sin etiqueta', () async {
      await s.verifications.save(1, 103, const VerificationDraft(found: false, observations: 'No está'));
      final a = (await s.assets.detail(1, 103))!;
      expect(a.verificationState, AssetVerificationState.pending);
      expect(a.canPrintLabel, isFalse);
    });

    test('etiqueta con lo CONSTATADO: estado y oficina de la verificación pendiente, sin tocar lo descargado', () async {
      await s.verifications.save(1, 105, const VerificationDraft(found: true, assetStatus: 'Regular', officeId: 29));
      final label = (await s.assets.labelView(1, 105))!;
      expect(label.assetStatus, 'Regular');
      expect(label.row['office_name'], 'Gerencia');
      final stored = (await s.assets.detail(1, 105))!;
      expect(stored.assetStatus, 'Bueno');
      expect(stored.row['office_name'], isNull, reason: 'lo descargado cambia sólo al sincronizar');
    });

    test('Editar una pendiente no enviada: mismo op_uuid y base, contenido y fotos reemplazados', () async {
      final uuid = await s.verifications.save(1, 102, VerificationDraft(found: true, assetStatus: 'Malo', photos: [PhotoInput(jpeg, 'image/jpeg')]));
      final before = (await queue()).single;
      expect(VerificationRepository.isEditable(before), isTrue);
      await s.verifications.update(uuid, const VerificationDraft(found: true, assetStatus: 'Regular', observations: 'corregido'));
      final after = (await queue()).single;
      expect(after['op_uuid'], uuid);
      expect(after['base_asset'], before['base_asset']);
      expect(after['created_at'], before['created_at']);
      final p = jsonDecode(after['payload'] as String) as Map;
      expect(p['asset_status'], 'Regular');
      expect(p['observations'], 'corregido');
      expect(await (await db()).query('sync_photos'), isEmpty, reason: 'la foto se quitó al editar');
      // Lo que viaja es lo editado
      Map<String, dynamic>? wire;
      s.server.on('POST', '/sync/operations', (r) {
        wire = sentOps(r).single;
        return accepted(wire!, status: 'Regular');
      });
      await s.sync.run();
      expect(wire!['op_uuid'], uuid);
      expect(wire!['data']['asset_status'], 'Regular');
    });

    test('desde que la sincronización empieza a enviarla ya no se edita (aunque quede pendiente por falta de red)', () async {
      final uuid = await s.verifications.save(1, 102, const VerificationDraft(found: true, assetStatus: 'Malo'));
      s.server.on('POST', '/sync/operations', (_) => throw http.ClientException('sin red'));
      await s.sync.run();
      final op = (await queue()).single;
      expect(op['status'], 'PENDIENTE_SINCRONIZACION');
      expect(op['send_started_at'], isNotNull);
      expect(VerificationRepository.isEditable(op), isFalse);
      await expectLater(s.verifications.update(uuid, const VerificationDraft(found: true, assetStatus: 'Regular')),
          throwsA(isA<VerificationException>().having((e) => e.message, 'message', VerificationRepository.notEditableMessage)));
      expect(jsonDecode((await queue()).single['payload'] as String)['asset_status'], 'Malo', reason: 'no cambió nada');
    });

    test('una vez enviada (aceptada) queda constancia del primer envío y no es editable', () async {
      await s.verifications.save(1, 102, const VerificationDraft(found: true, assetStatus: 'Malo'));
      s.server.on('POST', '/sync/operations', (r) => accepted(sentOps(r).single));
      await s.sync.run();
      final op = (await queue()).single;
      expect(op['send_started_at'], isNotNull);
      expect(VerificationRepository.isEditable(op), isFalse);
    });
  });

  group('Código escaneado', () {
    setUp(ready);

    test('código descargado o URL antigua del QR → ficha local', () async {
      expect(await s.assets.resolve(1, ' COD102 ', online: false), isA<FoundLocally>().having((r) => r.assetId, 'id', 102));
      expect(await s.assets.resolve(1, 'http://srv/invent/bienes/ficha/103', online: false), isA<FoundLocally>().having((r) => r.assetId, 'id', 103));
    });

    test('sin conexión y no descargado: NO se declara inexistente', () async {
      final r = await s.assets.resolve(1, 'XYZ', online: false) as NotDownloaded;
      expect(r.status, isNull);
      expect(r.message, contains('no se declara inexistente'));
    });

    test('con conexión: el servidor distingue en el alcance / fuera / dado de baja / inexistente', () async {
      for (final status in ['IN_SCOPE', 'OUT_OF_SCOPE', 'DISCHARGED', 'NOT_FOUND']) {
        s.server.on('GET', '/campaigns/1/lookup', (r) => FakeServer.ok({'status': status, 'code': r.url.queryParameters['code']}));
        final r = await s.assets.resolve(1, 'C-$status', online: true) as NotDownloaded;
        expect(r.status, status);
      }
      expect((await s.assets.resolve(1, 'X', online: true) as NotDownloaded).message, contains('La app no crea bienes'));
    });

    test('con red declarada pero el servidor no responde: se trata como sin conexión', () async {
      s.server.on('GET', '/campaigns/1/lookup', (_) => throw http.ClientException('caído'));
      expect((await s.assets.resolve(1, 'X', online: true) as NotDownloaded).status, isNull);
    });
  });
}
