import 'dart:convert';

import 'package:flutter_test/flutter_test.dart';
import 'package:invent_mobile/core/network/api_exception.dart';
import 'package:invent_mobile/core/security/secure_store.dart';
import 'package:invent_mobile/features/campaigns/campaign_models.dart';
import 'package:invent_mobile/features/sync/sync_queue.dart';

import 'helpers.dart';

void main() {
  late TestStack s;
  setUp(() => s = TestStack.create());
  tearDown(() => s.dispose());

  Future<void> login({int userId = 7}) async {
    s.server.on('POST', '/auth/login', (_) => FakeServer.ok(sessionPayload(userId: userId)));
    await s.auth.login('u$userId', 'secreta');
  }

  group('Autenticación', () {
    test('login: tokens SÓLO en el almacén seguro; en la base sólo datos no secretos', () async {
      await login();
      final body = jsonDecode(s.server.requests.single.body) as Map;
      expect(body['device']['uuid'], s.store.values[SecureKeys.deviceUuid]);
      expect(s.store.values[SecureKeys.accessToken], 'inv_at_acceso1');
      expect(s.store.values[SecureKeys.refreshToken], 'inv_rt_renovacion1');
      final db = await s.database.open();
      final dump = jsonEncode(await db.query('session_info'));
      expect(dump, isNot(contains('inv_at_')));
      expect(dump, isNot(contains('inv_rt_')));
      expect(dump, isNot(contains('secreta')));
      final session = (await s.auth.currentSession())!;
      expect(session.userId, 7);
      expect(session.can('can_verify'), isTrue);
      expect(session.anchor.offlineValidUntil, DateTime.parse('2026-10-16T15:00:00Z'));
    });

    test('credenciales incorrectas: ApiException 401 y no se guarda nada', () async {
      s.server.on('POST', '/auth/login', (_) => FakeServer.error(401, 'INVALID_CREDENTIALS', 'Usuario o contraseña incorrectos.'));
      await expectLater(s.auth.login('x', 'y'), throwsA(isA<ApiException>().having((e) => e.statusCode, 's', 401)));
      expect(s.store.values.containsKey(SecureKeys.accessToken), isFalse);
      expect(await s.auth.currentSession(), isNull);
    });

    test('acceso vencido (TOKEN_EXPIRED): se renueva con rotación y se reintenta una vez', () async {
      await login();
      var calls = 0;
      s.server.on('GET', '/campaigns', (r) {
        calls++;
        return r.headers['Authorization'] == 'Bearer inv_at_acceso2'
            ? FakeServer.ok({'campaigns': <Object>[]})
            : FakeServer.error(401, 'TOKEN_EXPIRED', 'venció');
      });
      s.server.on('POST', '/auth/refresh', (r) {
        expect(jsonDecode(r.body)['refresh_token'], 'inv_rt_renovacion1');
        return FakeServer.ok(sessionPayload(suffix: '2'));
      });
      expect(await s.campaigns.fetchAssigned(), isEmpty);
      expect(calls, 2);
      expect(s.store.values[SecureKeys.refreshToken], 'inv_rt_renovacion2');
    });

    test('acceso a punto de vencer: se renueva ANTES de llamar', () async {
      s.server.on('POST', '/auth/login', (_) => FakeServer.ok(sessionPayload(accessExpires: '2026-10-09T10:00:30-05:00')));
      await s.auth.login('u', 'p');
      s.server.on('POST', '/auth/refresh', (_) => FakeServer.ok(sessionPayload(suffix: '2')));
      s.server.on('GET', '/campaigns', (r) {
        expect(r.headers['Authorization'], 'Bearer inv_at_acceso2');
        return FakeServer.ok({'campaigns': <Object>[]});
      });
      await s.campaigns.fetchAssigned();
    });

    test('sesión revocada o reutilización: se borran los tokens y SE CONSERVAN los datos locales', () async {
      await login();
      final db = await s.database.open();
      await SyncQueue(db).enqueue(opType: 'VERIFY', userId: 7, deviceUuid: 'd', campaignId: 1, assetId: 1, payload: {});
      s.server.on('GET', '/campaigns', (_) => FakeServer.error(401, 'TOKEN_REUSED', 'cerrada'));
      await expectLater(s.campaigns.fetchAssigned(), throwsA(isA<SessionEndedException>()));
      expect(s.store.values.containsKey(SecureKeys.accessToken), isFalse);
      expect(s.store.values.containsKey(SecureKeys.refreshToken), isFalse);
      expect(s.store.values.containsKey(SecureKeys.databaseKey), isTrue);
      expect((await SyncQueue(db).counts())[SyncStatus.pendiente], 1);
    });

    test('DEVICE_REVOKED: se borran la base local, su clave y los tokens', () async {
      await login();
      await s.database.open();
      s.server.on('GET', '/campaigns', (_) => FakeServer.error(401, 'DEVICE_REVOKED', 'revocado'));
      await expectLater(s.campaigns.fetchAssigned(), throwsA(isA<DeviceRevokedException>()));
      expect(s.store.values.keys, isNot(contains(SecureKeys.databaseKey)));
      expect(s.store.values.keys, isNot(contains(SecureKeys.refreshToken)));
      expect(s.dir.listSync().where((f) => f.path.endsWith('.db')), isEmpty);
      expect(s.store.values.containsKey(SecureKeys.deviceUuid), isTrue, reason: 'el mismo identificador: la revocación sigue vigente');
    });

    test('login desde un dispositivo revocado (403 DEVICE_REVOKED): también borra lo local', () async {
      await s.database.open();
      s.server.on('POST', '/auth/login', (_) => FakeServer.error(403, 'DEVICE_REVOKED', 'revocado'));
      await expectLater(s.auth.login('u', 'p'), throwsA(isA<DeviceRevokedException>()));
      expect(s.store.values.containsKey(SecureKeys.databaseKey), isFalse);
    });

    test('logout: revoca en el servidor y borra los tokens; los datos locales quedan', () async {
      await login();
      var called = false;
      s.server.on('POST', '/auth/logout', (r) {
        called = r.headers['Authorization'] == 'Bearer inv_at_acceso1';
        return FakeServer.ok({'logged_out': true});
      });
      await s.auth.logout();
      expect(called, isTrue);
      expect(await s.auth.currentSession(), isNull);
      expect(s.store.values.containsKey(SecureKeys.databaseKey), isTrue);
    });

    test('otro usuario con operaciones PENDIENTES del anterior: no entra y se cierra su sesión nueva', () async {
      await login(userId: 7);
      final db = await s.database.open();
      await SyncQueue(db).enqueue(opType: 'VERIFY', userId: 7, deviceUuid: 'd', campaignId: 1, assetId: 1, payload: {});
      var loggedOut = false;
      s.server.on('POST', '/auth/logout', (_) {
        loggedOut = true;
        return FakeServer.ok({});
      });
      s.server.on('POST', '/auth/login', (_) => FakeServer.ok(sessionPayload(userId: 8)));
      await expectLater(s.auth.login('u8', 'p'), throwsA(isA<ApiException>().having((e) => e.errorCode, 'c', 'PENDING_OTHER_USER')));
      expect(loggedOut, isTrue);
      expect((await s.auth.currentSession())!.userId, 7);
    });
  });

  group('Campañas y descarga', () {
    setUp(() => login());

    test('lista de campañas asignadas', () async {
      s.server.on('GET', '/campaigns', (_) => FakeServer.ok({'campaigns': [
            {'id': 1, 'year': 2026, 'title': 'T', 'status': 'OPEN', 'asset_count': 5, 'data_version': 'v1',
             'assignments': [{'scope_type': 'LISTA', 'list_size': 5}, {'scope_type': 'OFICINA', 'office': {'name': 'Gerencia'}}]},
          ]}));
      final list = await s.campaigns.fetchAssigned();
      expect(list.single.scopeLabel, 'Lista (5 bienes) · Oficina Gerencia');
    });

    test('descarga completa: todas las páginas, bienes, verificaciones y catálogos en una transacción', () async {
      serveDownload(s.server);
      final progress = <int>[];
      final r = await s.campaigns.download(1, onProgress: (p) => progress.add(p.received));
      expect(r.assets, 5);
      expect(progress, [2, 4, 5]);
      final db = await s.database.open();
      expect((await db.rawQuery('SELECT COUNT(*) n FROM assets')).first['n'], 5);
      expect((await db.rawQuery('SELECT COUNT(*) n FROM verifications_server')).first['n'], 1);
      expect((await db.rawQuery('SELECT COUNT(*) n FROM cat_conditions')).first['n'], 5);
      final noOffice = await db.query('assets', where: 'id = 105');
      expect(noOffice.single['office_id'], isNull, reason: 'un bien sin oficina se guarda tal cual');
      final local = await s.campaigns.localAssets(1, search: 'COD101');
      expect(local.single.verifiedFound, 1);
      expect(local.single.officeName, 'Gerencia');
      expect((await s.campaigns.localCampaigns()).single.dataVersion, 'v1');
    });

    test('búsqueda por oficina: el texto encuentra la oficina y el filtro deja sólo sus bienes', () async {
      serveDownload(s.server);
      await s.campaigns.download(1);
      final db = await s.database.open();
      // Segunda oficina: el bien 104 pasa a «Oficina de Logística» (101–103 quedan en Gerencia, 105 sin oficina)
      await db.insert('cat_offices', {'id': 30, 'code': 'O30', 'name': 'Oficina de Logística'});
      await db.update('assets', {'office_id': 30}, where: 'id = 104');
      final offices = await s.campaigns.localOffices(1);
      expect(offices.map((o) => (o.name, o.count)), [('Gerencia', 3), ('Oficina de Logística', 1)], reason: 'sin la «sin oficina»');
      expect((await s.campaigns.localAssets(1, search: 'gerencia')).map((a) => a.id), [101, 102, 103], reason: 'texto = nombre de oficina');
      expect((await s.campaigns.localAssets(1, search: 'Log')).map((a) => a.id), [104]);
      expect((await s.campaigns.localAssets(1, officeId: 29)).map((a) => a.id), [101, 102, 103]);
      expect((await s.campaigns.localAssets(1, officeId: 30, search: 'COD104')).map((a) => a.id), [104]);
      expect(await s.campaigns.localAssets(1, officeId: 30, search: 'COD101'), isEmpty, reason: 'texto y oficina se combinan');
      expect(await s.campaigns.localAssets(1), hasLength(5), reason: 'sin filtro: todos');
    });

    test('falla una página: no se guarda NADA (la descarga anterior queda intacta)', () async {
      serveDownload(s.server);
      await s.campaigns.download(1);
      serveDownload(s.server, versionAt: (_) => 'v2', failPages: {3});
      await expectLater(s.campaigns.download(1), throwsA(isA<ApiException>()));
      expect((await s.campaigns.localCampaign(1))!.dataVersion, 'v1');
      expect((await s.campaigns.localCounts(1))['assets'], 5);
    });

    test('la versión cambia durante la descarga: se reintenta desde la página 1', () async {
      var round = 0;
      serveDownload(s.server, versionAt: (page) {
        if (page == 1) round++;
        return round == 1 && page == 2 ? 'v-cambiada' : 'v$round';
      });
      final r = await s.campaigns.download(1);
      expect(round, 2);
      expect(r.dataVersion, 'v2');
    });

    test('la versión cambia siempre: DATA_CHANGING y nada guardado', () async {
      var n = 0;
      serveDownload(s.server, versionAt: (_) => 'v${n++}');
      await expectLater(s.campaigns.download(1), throwsA(isA<DownloadException>().having((e) => e.code, 'c', 'DATA_CHANGING')));
      expect(await s.campaigns.localCampaign(1), isNull);
    });

    test('total inconsistente: INCOMPLETE y nada guardado', () async {
      s.server.on('GET', '/campaigns/1/download', (_) => FakeServer.ok({
            'campaign': {'id': 1, 'year': 2026, 'title': 'T', 'status': 'OPEN', 'assignments': <Object>[]},
            'data_version': 'v', 'pagination': {'page': 1, 'per_page': 2, 'total': 3, 'pages': 1},
            'assets': [asset(1), asset(1)], 'catalogs': catalogs,
          }));
      await expectLater(s.campaigns.download(1), throwsA(isA<DownloadException>().having((e) => e.code, 'c', 'INCOMPLETE')));
      expect(await s.campaigns.localCampaign(1), isNull);
    });

    test('volver a descargar reemplaza los bienes y NO toca la sync_queue', () async {
      serveDownload(s.server);
      await s.campaigns.download(1);
      final db = await s.database.open();
      await SyncQueue(db).enqueue(opType: 'VERIFY', userId: 7, deviceUuid: 'd', campaignId: 1, assetId: 101, payload: {'found': true});
      serveDownload(s.server, total: 3, versionAt: (_) => 'v9');
      await s.campaigns.download(1);
      expect((await s.campaigns.localCounts(1)), {'assets': 3, 'verified': 1, 'pending': 1});
    });

    test('errores del servidor llegan con su código (asignación, campaña cerrada)', () async {
      s.server.on('GET', '/campaigns/1/download', (_) => FakeServer.error(409, 'CAMPAIGN_CLOSED', 'cerrada'));
      await expectLater(s.campaigns.download(1), throwsA(isA<ApiException>().having((e) => e.errorCode, 'c', 'CAMPAIGN_CLOSED')));
    });
  });
}

