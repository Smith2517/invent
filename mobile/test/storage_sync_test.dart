import 'package:flutter_test/flutter_test.dart';
import 'package:invent_mobile/core/security/secure_store.dart';
import 'package:invent_mobile/core/storage/local_database.dart';
import 'package:invent_mobile/features/sync/sync_queue.dart';
import 'package:sqflite_common_ffi/sqflite_ffi.dart';

import 'helpers.dart';

void main() {
  late TestStack s;
  setUp(() => s = TestStack.create());
  tearDown(() => s.dispose());

  test('esquema: versión = cantidad de migraciones y todas las tablas', () async {
    final db = await s.database.open();
    expect(await db.getVersion(), LocalSchema.version);
    final tables = (await db.rawQuery("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%'"))
        .map((r) => r['name'])
        .toSet();
    expect(tables, containsAll(['session_info', 'campaigns', 'assets', 'verifications_server', 'cat_offices',
        'cat_locations', 'cat_categories', 'cat_responsibles', 'cat_discharge_reasons', 'cat_conditions', 'sync_queue']));
    expect((await db.rawQuery('PRAGMA foreign_keys')).first.values.first, 1);
  });

  test('la base se abre con la clave del almacén seguro (64 hex) y la reutiliza al reabrir', () async {
    await s.database.open();
    await s.database.close();
    await s.database.open();
    expect(s.opener.keysUsed, hasLength(2));
    expect(s.opener.keysUsed.toSet(), {s.store.values[SecureKeys.databaseKey]});
  });

  test('borrado total (dispositivo revocado): archivo y clave eliminados', () async {
    await s.database.open();
    await s.database.wipe();
    expect(s.store.values.containsKey(SecureKeys.databaseKey), isFalse);
    expect(s.dir.listSync().where((f) => f.path.endsWith('.db')), isEmpty);
  });

  group('sync_queue', () {
    late SyncQueue q;
    late Database db;
    setUp(() async {
      db = await s.database.open();
      q = SyncQueue(db);
    });
    Future<SyncOperation> op() => q.enqueue(
          opType: 'VERIFY', userId: 7, deviceUuid: 'd', campaignId: 1, assetId: 10,
          payload: {'found': true, 'asset_status': 'Bueno'}, baseVerificationToken: null, baseAssetUpdatedAt: '2026-10-01T00:00:00Z');

    test('una operación nueva queda PENDIENTE_SINCRONIZACION con op_uuid v4 único', () async {
      final a = await op();
      final b = await op();
      expect(a.status, SyncStatus.pendiente);
      expect(a.opUuid, matches(RegExp(r'^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$')));
      expect(a.opUuid, isNot(b.opUuid));
      expect(a.payload['asset_status'], 'Bueno');
      expect((await q.counts())[SyncStatus.pendiente], 2);
    });

    test('estados: SINCRONIZADA, CONFLICTO y RECHAZADA; todos definitivos', () async {
      final a = await op(), b = await op(), c = await op();
      await q.markSynced(a.id, {'verification_id': 5});
      await q.markConflict(b.id, {'server_token': 'x'});
      await q.markRejected(c.id, 'CAMPAIGN_CLOSED');
      expect((await q.byId(a.id))!.status, SyncStatus.sincronizada);
      expect((await q.byId(b.id))!.status, SyncStatus.conflicto);
      expect((await q.byId(c.id))!.lastError, 'CAMPAIGN_CLOSED');
      expect(() => q.markSynced(c.id, {}), throwsStateError);
      expect(() => db.update('sync_queue', {'status': 'PENDIENTE_SINCRONIZACION'}, where: 'id = ?', whereArgs: [a.id]),
          throwsA(isA<DatabaseException>()));
    });

    test('un intento fallido (sin red) suma intentos y sigue pendiente', () async {
      final a = await op();
      await q.recordAttemptFailure(a.id, 'NETWORK_ERROR');
      final r = (await q.byId(a.id))!;
      expect(r.status, SyncStatus.pendiente);
      expect(r.attempts, 1);
    });

    test('estado fuera de la lista: lo rechaza el CHECK', () async {
      final a = await op();
      expect(() => db.rawUpdate("UPDATE sync_queue SET status = 'ENVIADA' WHERE id = ?", [a.id]), throwsA(isA<DatabaseException>()));
    });

    test('una PENDIENTE no se puede borrar; una definitiva sí', () async {
      final a = await op(), b = await op();
      expect(() => db.delete('sync_queue', where: 'id = ?', whereArgs: [a.id]), throwsA(isA<DatabaseException>()));
      await q.markSynced(b.id, {});
      expect(await db.delete('sync_queue', where: 'id = ?', whereArgs: [b.id]), 1);
    });

    test('el contenido de una operación no se modifica (sólo el de una pendiente que nunca se empezó a enviar)', () async {
      final a = await op();
      // Identidad y base: nunca
      expect(() => db.update('sync_queue', {'asset_id': 999}, where: 'id = ?', whereArgs: [a.id]), throwsA(isA<DatabaseException>()));
      // Pendiente sin enviar: sólo existe en el teléfono, se puede corregir (Editar)
      await db.update('sync_queue', {'payload': '{"found":0}'}, where: 'id = ?', whereArgs: [a.id]);
      // Desde que la sincronización empieza a enviarla, ya no
      await db.update('sync_queue', {'send_started_at': '2026-11-11T10:00:00Z'}, where: 'id = ?', whereArgs: [a.id]);
      expect(() => db.update('sync_queue', {'payload': '{}'}, where: 'id = ?', whereArgs: [a.id]), throwsA(isA<DatabaseException>()));
      expect(() => db.update('sync_queue', {'send_started_at': null}, where: 'id = ?', whereArgs: [a.id]), throwsA(isA<DatabaseException>()));
      // Una definitiva tampoco
      final b = await op();
      await q.markSynced(b.id, {});
      expect(() => db.update('sync_queue', {'payload': '{}'}, where: 'id = ?', whereArgs: [b.id]), throwsA(isA<DatabaseException>()));
    });
  });
}
