import 'dart:convert';
import 'dart:typed_data';

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:invent_mobile/core/security/database_key.dart';
import 'package:invent_mobile/core/storage/database_manager.dart';
import 'package:invent_mobile/core/theme/app_theme.dart';
import 'package:invent_mobile/features/sync/operation_card.dart';
import 'package:invent_mobile/features/sync/verification_standing.dart';
import 'package:invent_mobile/features/verification/verification_repository.dart';
import 'package:invent_mobile/shared/status_labels.dart';
import 'package:sqflite_common_ffi/sqflite_ffi.dart';

import 'helpers.dart';

/// B-2 (validación 2026-10-14): una operación aceptada cuya verificación la web ANULÓ después no debe seguir mostrando
/// el bien como verificado vigente; la operación se conserva (historial e idempotencia) y nada se reenvía ni se recrea.
final Uint8List jpeg = Uint8List.fromList([0xFF, 0xD8, 0xFF, 0xE0, 1, 2, 3, 4]);

void main() {
  late TestStack s;
  setUp(() => s = TestStack.create(perPage: 10));
  tearDown(() => s.dispose());

  Future<Database> db() => s.database.open();
  Future<List<Map<String, Object?>>> queue() async => (await db()).query('sync_queue', orderBy: 'id');
  List<Map<String, dynamic>> sentOps(http.Request r) => ((jsonDecode(r.body) as Map)['operations'] as List).cast<Map<String, dynamic>>();
  int calls(String path) => s.server.requests.where((r) => r.method == 'POST' && r.url.path.endsWith(path)).length;

  /// Descarga de la campaña 1 con la verificación vigente que se indique para el bien 102 (null = sin verificar).
  void serve({Map<String, Object?>? v102}) {
    s.server.on('GET', '/campaigns/1/download', (r) => FakeServer.ok({
          'campaign': {'id': 1, 'year': 2026, 'title': 'INVENTARIO 2026', 'description': null, 'start_date': '2026-01-01',
                       'end_date': null, 'status': 'OPEN', 'assignments': [{'id': 1, 'scope_type': 'LISTA'}]},
          'data_version': 'v-${v102?['token']}',
          'generated_at': serverTime,
          'pagination': {'page': 1, 'per_page': 10, 'total': 2, 'pages': 1},
          'assets': [asset(101), asset(102, verification: v102)],
          'catalogs': catalogs,
        }));
  }

  Map<String, Object?> verification(int id) =>
      {'found': 1, 'asset_status': 'Malo', 'verified_at': '2026-10-09T15:00:00-05:00', 'verified_by_name': 'Usuario 7', 'token': '$id|2026-10-09 15:00:00'};

  Map<String, dynamic> acceptedResult(String uuid, {int verificationId = 900}) => {
        'op_uuid': uuid, 'result': 'ACCEPTED', 'http_code': 200, 'error_code': null, 'message': 'Verificación registrada.',
        'verification_id': verificationId,
        'server': {
          'asset': {'id': 102, 'asset_status': 'Malo', 'condition_reason_id': null, 'office_id': 29, 'responsible_id': null,
                    'location_id': 4, 'category_id': null, 'characteristics': null, 'version': '2026-10-09T15:00:00-05:00'},
          'verification': verification(verificationId),
        },
      };

  Future<void> ready() async {
    s.server.on('POST', '/auth/login', (_) => FakeServer.ok(sessionPayload()));
    await s.auth.login('u7', 'clave');
    serve();
    await s.campaigns.download(1);
  }

  /// Fila de la sync_queue como la lee la pantalla de operaciones (con la verificación vigente descargada).
  Future<OperationView> opView(Database d) async => OperationView((await d.rawQuery('''
      SELECT q.*, (SELECT v.verification_token FROM verifications_server v WHERE v.campaign_id = q.campaign_id AND v.asset_id = q.asset_id) AS server_token
        FROM sync_queue q ORDER BY q.id LIMIT 1''')).single);

  Future<void> asset102Is({required bool annulled, int? found}) async {
    final a = (await s.campaigns.localAssets(1)).singleWhere((x) => x.id == 102);
    expect(a.localAnnulled, annulled, reason: 'estado derivado de la lista');
    expect(a.verifiedFound, found, reason: 'verificación vigente local');
  }

  group('B-2 · Verificación anulada en el servidor', () {
    setUp(ready);

    test('sincronización inicial aceptada: SINCRONIZADA y verificación VIGENTE (no anulada)', () async {
      await s.verifications.save(1, 102, const VerificationDraft(found: true, assetStatus: 'Malo'));
      s.server.on('POST', '/sync/operations', (r) => FakeServer.ok({'results': [acceptedResult(sentOps(r).single['op_uuid'] as String)]}));
      final report = await s.sync.run();
      expect([report.accepted, report.annulled], [1, 0]);
      final op = await opView(await db());
      expect(op.status, 'SINCRONIZADA');
      expect(op.annulled, isFalse);
      expect(op.displayLabel, 'Sincronizada');
      await asset102Is(annulled: false, found: 1);
    });

    test('anulación desde la web conocida en la SIGUIENTE DESCARGA: deja de figurar como verificado; se puede volver a verificar', () async {
      await s.verifications.save(1, 102, const VerificationDraft(found: true, assetStatus: 'Malo'));
      s.server.on('POST', '/sync/operations', (r) => FakeServer.ok({'results': [acceptedResult(sentOps(r).single['op_uuid'] as String)]}));
      await s.sync.run();
      final before = (await queue()).single;

      serve();   // la web anuló la verificación 900: el bien 102 vuelve a estar sin verificar en el servidor
      await s.campaigns.download(1);

      final after = (await queue()).single;
      expect(after['status'], 'SINCRONIZADA', reason: 'historial: la operación se aceptó y su estado es definitivo');
      expect(after['server_result'], before['server_result'], reason: 'la respuesta original se conserva');
      final op = await opView(await db());
      expect(op.annulled, isTrue);
      expect(op.displayLabel, SyncLabels.annulledLabel);
      await asset102Is(annulled: true, found: null);
      final detail = (await s.assets.detail(1, 102))!;
      expect(detail.serverFound, isNull, reason: '«En el servidor»: sin verificar');
      expect(detail.hasPending, isFalse);
      expect(detail.verificationToken, '', reason: 'una nueva verificación parte de «sin verificación vigente»');

      final second = await s.verifications.save(1, 102, const VerificationDraft(found: true, assetStatus: 'Regular'));
      final ops = await queue();
      expect(ops, hasLength(2));
      expect(ops.last['op_uuid'], second);
      expect(ops.last['op_uuid'], isNot(ops.first['op_uuid']), reason: 'operación NUEVA, no un reenvío de la anulada');
      expect(ops.last['base_verification_token'], '');
    });

    group('reenvío del MISMO op_uuid tras perder la respuesta', () {
      /// 1.ª sincronización: el servidor la procesó (verificación 900) pero la respuesta se perdió.
      Future<String> lostResponse() async {
        await s.verifications.save(1, 102, VerificationDraft(found: true, assetStatus: 'Malo', photos: [PhotoInput(jpeg, 'image/jpeg')]));
        s.server.on('POST', '/sync/operations', (_) => throw http.ClientException('conexión cortada'));
        final r1 = await s.sync.run();
        expect(r1.stillPending, 1);
        return (await queue()).single['op_uuid'] as String;
      }

      void serverReplays(String uuid, String verificationStatus) {
        s.server.on('POST', '/sync/operations', (r) {
          expect(sentOps(r).single['op_uuid'], uuid, reason: 'se reenvía el mismo UUID');
          return FakeServer.ok({'results': [
            {'op_uuid': uuid, 'result': 'ALREADY_PROCESSED', 'http_code': 200, 'error_code': null, 'message': 'ya procesada',
             'original': acceptedResult(uuid), 'verification_status': verificationStatus},
          ]});
        });
        s.server.on('POST', '/sync/operations/$uuid/photos', (_) =>
            verificationStatus == 'ANNULLED'
                ? FakeServer.error(409, 'VERIFICATION_ANNULLED', 'La verificación de esta operación fue anulada en el servidor.')
                : FakeServer.ok({'result': 'ACCEPTED'}));
      }

      test('ANNULLED: SINCRONIZADA con motivo, sin aplicar el estado viejo, se quita la verificación local anulada; '
          'reintentos sin duplicados; el estado se recupera al reabrir', () async {
        final uuid = await lostResponse();
        serve(v102: verification(900));   // descarga entre medio: trae la verificación 900 (aún vigente)
        await s.campaigns.download(1);
        await asset102Is(annulled: false, found: 1);

        serverReplays(uuid, 'ANNULLED');  // la web anuló la 900 antes del reenvío
        final r2 = await s.sync.run();
        expect([r2.alreadyProcessed, r2.annulled, r2.accepted, r2.conflicts, r2.rejected, r2.stillPending], [1, 1, 0, 0, 0, 0]);
        expect([r2.photosUploaded, r2.photosRejected], [0, 1], reason: 'la evidencia de una verificación anulada se rechaza (409)');

        final op = (await queue()).single;
        expect(op['op_uuid'], uuid);
        expect(op['status'], 'SINCRONIZADA', reason: 'se aceptó: el historial no cambia');
        expect(op['last_error'] as String, startsWith('VERIFICATION_ANNULLED'));
        expect(jsonDecode(op['server_result'] as String)['original']['verification_id'], 900, reason: 'resultado original conservado');
        expect((await (await db()).query('verifications_server', where: 'asset_id = 102')), isEmpty, reason: 'ya no figura como verificado');
        expect((await (await db()).query('assets', where: 'id = 102')).single['asset_status'], 'Bueno',
            reason: 'no se aplica el estado del servidor anterior a la anulación');
        expect((await (await db()).query('sync_photos')).single['status'], 'RECHAZADA');
        await asset102Is(annulled: true, found: null);
        expect((await opView(await db())).annulled, isTrue);

        // Reintentos: nada pendiente → no se reenvía la operación ni la foto, no se duplica nada
        final opsCalls = calls('/sync/operations'), photoCalls = calls('/photos');
        final r3 = await s.sync.run();
        final r4 = await s.sync.run();
        expect([r3.accepted + r3.alreadyProcessed + r3.annulled, r4.accepted + r4.alreadyProcessed + r4.annulled], [0, 0]);
        expect([calls('/sync/operations'), calls('/photos')], [opsCalls, photoCalls]);
        expect(await queue(), hasLength(1));
        expect(await (await db()).query('sync_photos'), hasLength(1));

        // Recuperación del estado local: al reabrir la base, sigue anulada (estado derivado del resultado guardado)
        await s.database.close();
        final reopened = DatabaseManager(directory: () async => s.dir.path, opener: FfiOpener(), keys: DatabaseKeyProvider(s.store));
        final row = (await (await reopened.open()).query('sync_queue')).single;
        expect(VerificationStanding.isAnnulled(status: row['status'] as String?, serverResult: row['server_result'] as String?), isTrue,
            reason: 'confirmado por el servidor, sin depender de la descarga');
        await reopened.close();
      });

      test('ANNULLED con una verificación MÁS RECIENTE de otra persona: no se borra; el bien muestra la vigente', () async {
        final uuid = await lostResponse();
        serve(v102: verification(950));   // tras anular la 900, otra persona verificó (950)
        await s.campaigns.download(1);
        serverReplays(uuid, 'ANNULLED');
        await s.sync.run();
        final v = (await (await db()).query('verifications_server', where: 'asset_id = 102')).single;
        expect(v['verification_token'], '950|2026-10-09 15:00:00');
        await asset102Is(annulled: true, found: 1);
        expect((await opView(await db())).annulled, isTrue, reason: 'la operación propia sigue figurando como anulada');
      });

      test('CURRENT: igual que antes (SINCRONIZADA, toma el estado del servidor, sube la foto)', () async {
        final uuid = await lostResponse();
        serverReplays(uuid, 'CURRENT');
        final r = await s.sync.run();
        expect([r.alreadyProcessed, r.annulled, r.photosUploaded], [1, 0, 1]);
        expect((await (await db()).query('verifications_server', where: 'asset_id = 102')).single['verification_token'], '900|2026-10-09 15:00:00');
        expect((await (await db()).query('assets', where: 'id = 102')).single['asset_status'], 'Malo');
        expect((await opView(await db())).annulled, isFalse);
        await asset102Is(annulled: false, found: 1);
      });
    });
  });

  group('B-2 · Presentación', () {
    Map<String, Object?> row({required String status, required Map<String, dynamic>? result, String? serverToken, bool tokenKnown = true}) => {
          'op_uuid': 'u1', 'status': status, 'asset_id': 102, 'custom_code': 'COD102', 'type': 'SILLA', 'payload': '{"found":1,"asset_status":"Malo"}',
          'server_result': result == null ? null : jsonEncode(result), 'last_error': null, 'attempts': 1, 'created_at': serverTime,
          if (tokenKnown) 'server_token': serverToken,
        };

    test('estados diferenciados: aceptada vigente, anulada después, conflicto y pendiente', () {
      final accepted = {'result': 'ACCEPTED', 'verification_id': 900};
      expect(OperationView(row(status: 'SINCRONIZADA', result: accepted, serverToken: '900|x')).displayLabel, 'Sincronizada');
      expect(OperationView(row(status: 'SINCRONIZADA', result: accepted, serverToken: null)).displayLabel, 'Anulada en el servidor');
      expect(OperationView(row(status: 'SINCRONIZADA', result: accepted, serverToken: '950|y')).annulled, isTrue);
      expect(OperationView(row(status: 'SINCRONIZADA', result: {...accepted, 'verification_status': 'ANNULLED'}, tokenKnown: false)).annulled, isTrue);
      expect(OperationView(row(status: 'SINCRONIZADA', result: accepted, tokenKnown: false)).annulled, isFalse,
          reason: 'sin la verificación vigente ni confirmación del servidor no se presume la anulación');
      expect(OperationView(row(status: 'CONFLICTO', result: {'result': 'CONFLICT'}, serverToken: null)).displayLabel, 'En conflicto');
      expect(OperationView(row(status: 'PENDIENTE_SINCRONIZACION', result: null, serverToken: null)).displayLabel, 'Pendiente de sincronizar');
    });

    testWidgets('la tarjeta de una operación anulada lo dice y no la muestra como «Sincronizada»', (t) async {
      final op = OperationView(row(status: 'SINCRONIZADA', result: {'result': 'ACCEPTED', 'verification_id': 900}, serverToken: null));
      await t.pumpWidget(MaterialApp(theme: AppTheme.light(), home: Scaffold(body: OperationCard(op: op, conditions: const []))));
      expect(find.text('Anulada en el servidor'), findsOneWidget);
      expect(find.text('Sincronizada'), findsNothing);
      expect(find.textContaining('fue anulada en el servidor'), findsOneWidget);
    });
  });
}
