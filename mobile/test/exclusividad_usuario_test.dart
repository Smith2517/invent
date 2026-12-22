import 'dart:convert';

import 'package:flutter_test/flutter_test.dart';
import 'package:invent_mobile/core/network/api_exception.dart';
import 'package:invent_mobile/core/security/secure_store.dart';
import 'package:invent_mobile/core/storage/local_database.dart';
import 'package:invent_mobile/features/assets/asset_repository.dart';
import 'package:invent_mobile/features/sync/operation_card.dart';
import 'package:invent_mobile/features/verification/verification_repository.dart';
import 'package:sqflite_common_ffi/sqflite_ffi.dart';

import 'helpers.dart';

/// Descarga EXCLUSIVA por usuario en el teléfono (2026-10-14):
///  - P-1: la lista de bienes y sus contadores sólo muestran las operaciones del usuario de la sesión;
///  - cambiar de usuario no deja ver bienes, verificaciones ni operaciones del anterior;
///  - lo que el servidor ya no autoriza (campaña o bien) se retira de la copia local; la sync_queue se conserva.
void main() {
  late TestStack s;
  setUp(() => s = TestStack.create(perPage: 10));
  tearDown(() => s.dispose());

  Future<Database> db() => s.database.open();
  Future<List<Map<String, Object?>>> queue() async => (await db()).query('sync_queue', orderBy: 'id');

  Future<void> loginAs(int userId) async {
    s.server.on('POST', '/auth/login', (_) => FakeServer.ok(sessionPayload(userId: userId, suffix: '$userId')));
    s.server.on('POST', '/auth/logout', (_) => FakeServer.ok({}));
    await s.auth.login('u$userId', 'clave');
  }

  /// Operación de OTRO usuario que quedó en la cola del teléfono (como las del usuario anterior del 09/10).
  Future<void> foreignOp(int userId, int assetId, String status) async {
    final now = DateTime.now().toUtc().toIso8601String();
    await (await db()).insert('sync_queue', {
      'op_uuid': 'ajena-$userId-$assetId-$status', 'op_type': 'VERIFY', 'user_id': userId, 'device_uuid': 'x', 'campaign_id': 1,
      'asset_id': assetId, 'payload': jsonEncode({'found': 1}), 'status': status, 'created_at': now, 'updated_at': now,
      if (status != 'PENDIENTE_SINCRONIZACION') 'server_result': jsonEncode({'result': 'CONFLICT', 'verification_id': 5}),
    });
  }

  group('P-1 · la lista de bienes sólo refleja las operaciones del usuario de la sesión', () {
    setUp(() async {
      await loginAs(7);
      serveDownload(s.server);
      await s.campaigns.download(1);
    });

    test('operaciones de otro usuario en la cola: no cambian el estado ni los contadores de la lista', () async {
      await foreignOp(88, 102, 'CONFLICTO');
      await foreignOp(88, 103, 'SINCRONIZADA');
      await foreignOp(88, 104, 'PENDIENTE_SINCRONIZACION');
      await s.verifications.save(1, 105, const VerificationDraft(found: false));

      final list = {for (final a in await s.campaigns.localAssets(1)) a.id: a};
      expect(list[102]!.localStatus, isNull, reason: 'el conflicto es de otro usuario');
      expect(list[103]!.localStatus, isNull);
      expect(list[103]!.localAnnulled, isFalse, reason: 'una operación ajena no se muestra como «Anulada en el servidor»');
      expect(list[104]!.localStatus, isNull);
      expect(list[105]!.localStatus, 'PENDIENTE_SINCRONIZACION', reason: 'la propia sí');
      final counts = await s.campaigns.localCounts(1);
      expect(counts['pending'], 1, reason: 'sólo la pendiente propia');
      expect(counts['assets'], 5);
    });
  });

  group('Cambio de usuario en el mismo teléfono', () {
    test('B no ve bienes, verificaciones ni operaciones de A', () async {
      await loginAs(7);
      serveDownload(s.server);
      await s.campaigns.download(1);
      await s.verifications.save(1, 102, const VerificationDraft(found: false));
      s.server.on('POST', '/sync/operations', (r) => FakeServer.ok({'results': [
            {'op_uuid': sentOpsOf(r).single, 'result': 'ACCEPTED', 'http_code': 200, 'error_code': null, 'message': 'ok', 'verification_id': 50},
          ]}));
      await s.sync.run();
      await s.auth.logout();

      await loginAs(8);
      expect(await s.campaigns.localCampaigns(), isEmpty, reason: 'las campañas de A se retiran al entrar otro usuario');
      expect(await s.campaigns.localCampaign(1), isNull);
      expect(await s.campaigns.localAssets(1), isEmpty);
      expect((await s.assets.resolve(1, 'COD102', online: false) as NotDownloaded).status, isNull, reason: 'el código de A no se resuelve localmente');
      // La cola conserva la operación de A (historial), pero B no la ve en sus pantallas
      expect((await queue()).single['user_id'], 7);
      expect((await s.campaigns.localCounts(1))['pending'], 0);

      // Aunque quedara una copia de A (p. ej. datos antiguos), las lecturas de B la ignoran
      final d = await db();
      await d.insert('campaigns', {'id': 1, 'owner_user_id': 7, 'year': 2026, 'title': 'DE A', 'status': 'OPEN', 'assignments': '[]',
          'data_version': 'v', 'asset_total': 1, 'generated_at': serverTime, 'downloaded_at': serverTime});
      await d.insert('assets', {'campaign_id': 1, 'id': 101, 'custom_code': 'COD101', 'server_updated_at': 'x'});
      expect(await s.campaigns.localCampaign(1), isNull);
      expect(await s.campaigns.localAssets(1), isEmpty);
      expect((await s.campaigns.localCounts(1))['assets'], 0);
    });
  });

  group('Autorización vigente: lo que el servidor ya no autoriza se retira de la copia local', () {
    setUp(() async {
      await loginAs(7);
      serveDownload(s.server);
      await s.campaigns.download(1);
    });

    test('la campaña deja de figurar entre las asignadas → se retira; la cola (pendientes) se conserva', () async {
      await s.verifications.save(1, 102, const VerificationDraft(found: false));
      s.server.on('GET', '/campaigns', (_) => FakeServer.ok({'campaigns': <Object>[], 'server_time': serverTime}));
      final remote = await s.campaigns.fetchAssigned();
      expect(remote, isEmpty);
      expect(await s.campaigns.retireUnassigned(remote), 1);
      expect(await s.campaigns.localCampaigns(), isEmpty);
      expect(await (await db()).query('assets'), isEmpty);
      expect(await (await db()).query('verifications_server'), isEmpty);
      final q = await queue();
      expect(q.single['status'], 'PENDIENTE_SINCRONIZACION', reason: 'la operación pendiente no se borra');
    });

    test('la campaña sigue asignada → no se toca', () async {
      s.server.on('GET', '/campaigns', (_) => FakeServer.ok({'campaigns': [
            {'id': 1, 'year': 2026, 'title': 'INVENTARIO 2026', 'status': 'OPEN', 'assignments': <Object>[], 'asset_count': 5, 'data_version': 'v1'},
          ], 'server_time': serverTime}));
      final remote = await s.campaigns.fetchAssigned();
      expect(remote, hasLength(1));
      expect(await s.campaigns.retireUnassigned(remote), 0);
      expect(await s.campaigns.localAssets(1), hasLength(5));
    });

    test('descarga rechazada con CAMPAIGN_NOT_ASSIGNED → se retira la copia local y se informa el error', () async {
      s.server.on('GET', '/campaigns/1/download', (_) => FakeServer.error(403, 'CAMPAIGN_NOT_ASSIGNED', 'La campaña no está asignada a su usuario.'));
      await expectLater(s.campaigns.download(1), throwsA(isA<ApiException>().having((e) => e.errorCode, 'code', 'CAMPAIGN_NOT_ASSIGNED')));
      expect(await s.campaigns.localCampaigns(), isEmpty);
    });

    test('sincronización: ASSET_OUT_OF_SCOPE retira ese bien; CAMPAIGN_NOT_ASSIGNED retira la campaña; las operaciones quedan RECHAZADAS', () async {
      await s.verifications.save(1, 102, const VerificationDraft(found: false));
      s.server.on('POST', '/sync/operations', (r) => FakeServer.ok({'results': [
            {'op_uuid': sentOpsOf(r).single, 'result': 'REJECTED', 'http_code': 403, 'error_code': 'ASSET_OUT_OF_SCOPE',
             'message': 'El bien no está dentro del alcance asignado en esta campaña.'},
          ]}));
      final report = await s.sync.run();
      expect(report.rejected, 1);
      expect((await queue()).single['status'], 'RECHAZADA');
      final ids = (await s.campaigns.localAssets(1)).map((a) => a.id).toList();
      expect(ids, isNot(contains(102)), reason: 'el bien retirado ya no se consulta sin conexión');
      expect(ids, hasLength(4));

      await s.verifications.save(1, 103, const VerificationDraft(found: false));
      s.server.on('POST', '/sync/operations', (r) => FakeServer.ok({'results': [
            {'op_uuid': sentOpsOf(r).single, 'result': 'REJECTED', 'http_code': 403, 'error_code': 'CAMPAIGN_NOT_ASSIGNED',
             'message': 'La campaña ya no está asignada a su usuario.'},
          ]}));
      await s.sync.run();
      expect(await s.campaigns.localCampaigns(), isEmpty);
      expect((await queue()).map((q) => q['status']), ['RECHAZADA', 'RECHAZADA'], reason: 'nada de la cola se borra');
    });
  });

  group('Historial tras retirar la copia local', () {
    test('la operación conserva el código y la denominación, y una SINCRONIZADA no pasa a «Anulada» por haberse retirado el bien', () async {
      await loginAs(7);
      serveDownload(s.server);
      await s.campaigns.download(1);
      await s.verifications.save(1, 102, const VerificationDraft(found: false));
      s.server.on('POST', '/sync/operations', (r) => FakeServer.ok({'results': [
            {'op_uuid': sentOpsOf(r).single, 'result': 'ACCEPTED', 'http_code': 200, 'error_code': null, 'message': 'ok', 'verification_id': 50},
          ]}));
      await s.sync.run();
      s.server.on('GET', '/campaigns', (_) => FakeServer.ok({'campaigns': <Object>[], 'server_time': serverTime}));
      await s.campaigns.retireUnassigned(await s.campaigns.fetchAssigned()); // revocada: se retira la campaña
      final row = (await (await db()).rawQuery('''
        SELECT q.*, COALESCE(a.custom_code, lb.custom_code) AS custom_code, COALESCE(a.type, lb.type) AS type, (a.id IS NOT NULL) AS asset_downloaded,
               (SELECT v.verification_token FROM verifications_server v WHERE v.campaign_id = q.campaign_id AND v.asset_id = q.asset_id) AS server_token
          FROM sync_queue q LEFT JOIN assets a ON a.campaign_id = q.campaign_id AND a.id = q.asset_id
          LEFT JOIN sync_labels lb ON lb.op_uuid = q.op_uuid''')).single;
      final view = OperationView(row);
      expect(view.code, 'COD102');
      expect(view.assetType, 'SILLA');
      expect(view.status, 'SINCRONIZADA');
      expect(view.annulled, isFalse, reason: 'sin el bien descargado no se deduce una anulación');
    });

    test('migración v2 → v3: crea sync_labels y la completa con los bienes descargados; conserva la cola', () async {
      final path = '${s.dir.path}/invent_mobile.db';
      sqfliteFfiInit();
      final v2 = await databaseFactoryFfi.openDatabase(path, options: OpenDatabaseOptions(
          version: 2, onConfigure: LocalSchema.configure, onCreate: (d, _) => LocalSchema.upgrade(d, 0, 2), singleInstance: false));
      await v2.insert('campaigns', {'id': 1, 'owner_user_id': 7, 'year': 2026, 'title': 'T', 'status': 'OPEN', 'assignments': '[]',
          'data_version': 'v', 'asset_total': 1, 'generated_at': 'x', 'downloaded_at': 'x'});
      await v2.insert('assets', {'campaign_id': 1, 'id': 5, 'custom_code': 'C5', 'type': 'MESA', 'server_updated_at': 'x'});
      for (final (uuid, asset) in [('op-con-bien', 5), ('op-sin-bien', 6)]) {
        await v2.insert('sync_queue', {'op_uuid': uuid, 'op_type': 'VERIFY', 'user_id': 7, 'device_uuid': 'd', 'campaign_id': 1,
            'asset_id': asset, 'payload': '{}', 'created_at': 'x', 'updated_at': 'x'});
      }
      await v2.close();
      await s.store.write(SecureKeys.databaseKey, 'a' * 64);
      final d = await db();
      expect(await d.getVersion(), LocalSchema.version);
      expect(await d.query('sync_queue'), hasLength(2));
      expect(await d.query('sync_labels'), [{'op_uuid': 'op-con-bien', 'custom_code': 'C5', 'type': 'MESA'}]);
    });
  });

  test('un código fuera de la asignación no afirma que el bien exista', () {
    const r = NotDownloaded('X1', 'OUT_OF_SCOPE');
    expect(r.message, isNot(contains('existe')));
    expect(r.message, contains('no corresponde a ningún bien asignado'));
  });
}
