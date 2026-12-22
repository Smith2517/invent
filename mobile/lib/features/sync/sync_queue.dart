import 'dart:convert';

import 'package:sqflite_sqlcipher/sqlite_api.dart';
import 'package:uuid/uuid.dart';

/// Estados de una operación local (Fase 2: sólo la cola; el envío al servidor es de la Fase 3).
enum SyncStatus {
  pendiente('PENDIENTE_SINCRONIZACION'),
  sincronizada('SINCRONIZADA'),
  conflicto('CONFLICTO'),
  rechazada('RECHAZADA');

  const SyncStatus(this.db);
  final String db;

  static SyncStatus parse(String v) => values.firstWhere((s) => s.db == v);
}

class SyncOperation {
  const SyncOperation({
    required this.id,
    required this.opUuid,
    required this.opType,
    required this.campaignId,
    required this.assetId,
    required this.payload,
    required this.status,
    required this.attempts,
    this.lastError,
  });

  final int id;
  final String opUuid;
  final String opType;
  final int campaignId;
  final int assetId;
  final Map<String, dynamic> payload;
  final SyncStatus status;
  final int attempts;
  final String? lastError;

  factory SyncOperation.fromRow(Map<String, Object?> r) => SyncOperation(
        id: r['id'] as int,
        opUuid: r['op_uuid'] as String,
        opType: r['op_type'] as String,
        campaignId: r['campaign_id'] as int,
        assetId: r['asset_id'] as int,
        payload: jsonDecode(r['payload'] as String) as Map<String, dynamic>,
        status: SyncStatus.parse(r['status'] as String),
        attempts: r['attempts'] as int,
        lastError: r['last_error'] as String?,
      );
}

/// Cola de sincronización (`sync_queue`). Reglas, reforzadas también con triggers en SQLite:
///  - cada operación tiene un `op_uuid` v4 único (idempotencia en el servidor);
///  - su contenido no cambia después de creada;
///  - sólo una PENDIENTE cambia de estado, y SINCRONIZADA / CONFLICTO / RECHAZADA son definitivos;
///  - una PENDIENTE no se puede borrar.
class SyncQueue {
  SyncQueue(this._db, {Uuid? uuid}) : _uuid = uuid ?? const Uuid();

  final Database _db;
  final Uuid _uuid;

  Future<SyncOperation> enqueue({
    required String opType,
    required int userId,
    required String deviceUuid,
    required int campaignId,
    required int assetId,
    required Map<String, Object?> payload,
    String? baseVerificationToken,
    String? baseAssetUpdatedAt,
  }) async {
    final now = DateTime.now().toUtc().toIso8601String();
    final id = await _db.insert('sync_queue', {
      'op_uuid': _uuid.v4(),
      'op_type': opType,
      'user_id': userId,
      'device_uuid': deviceUuid,
      'campaign_id': campaignId,
      'asset_id': assetId,
      'payload': jsonEncode(payload),
      'base_verification_token': baseVerificationToken,
      'base_asset_updated_at': baseAssetUpdatedAt,
      'created_at': now,
      'updated_at': now,
    });
    return (await byId(id))!;
  }

  Future<SyncOperation?> byId(int id) async {
    final rows = await _db.query('sync_queue', where: 'id = ?', whereArgs: [id]);
    return rows.isEmpty ? null : SyncOperation.fromRow(rows.first);
  }

  Future<List<SyncOperation>> byStatus(SyncStatus status) async {
    final rows = await _db.query('sync_queue', where: 'status = ?', whereArgs: [status.db], orderBy: 'id');
    return rows.map(SyncOperation.fromRow).toList();
  }

  Future<Map<SyncStatus, int>> counts() async {
    final rows = await _db.rawQuery('SELECT status, COUNT(*) AS n FROM sync_queue GROUP BY status');
    return {for (final s in SyncStatus.values) s: 0, for (final r in rows) SyncStatus.parse(r['status'] as String): r['n'] as int};
  }

  /// Intento fallido sin respuesta definitiva (red, 5xx): sigue PENDIENTE.
  Future<void> recordAttemptFailure(int id, String error, {DateTime? nextRetryAt}) => _db.rawUpdate(
        "UPDATE sync_queue SET attempts = attempts + 1, last_error = ?, next_retry_at = ?, updated_at = ? "
        "WHERE id = ? AND status = 'PENDIENTE_SINCRONIZACION'",
        [error, nextRetryAt?.toUtc().toIso8601String(), DateTime.now().toUtc().toIso8601String(), id],
      );

  Future<void> markSynced(int id, Map<String, Object?> serverResult) =>
      _resolve(id, SyncStatus.sincronizada, serverResult: serverResult, synced: true);

  Future<void> markConflict(int id, Map<String, Object?> serverResult) =>
      _resolve(id, SyncStatus.conflicto, serverResult: serverResult);

  Future<void> markRejected(int id, String reason, {Map<String, Object?>? serverResult}) =>
      _resolve(id, SyncStatus.rechazada, error: reason, serverResult: serverResult);

  Future<void> _resolve(int id, SyncStatus status, {Map<String, Object?>? serverResult, String? error, bool synced = false}) async {
    final now = DateTime.now().toUtc().toIso8601String();
    final n = await _db.rawUpdate(
      "UPDATE sync_queue SET status = ?, server_result = ?, last_error = COALESCE(?, last_error), synced_at = ?, "
      "attempts = attempts + 1, updated_at = ? WHERE id = ? AND status = 'PENDIENTE_SINCRONIZACION'",
      [status.db, serverResult == null ? null : jsonEncode(serverResult), error, synced ? now : null, now, id],
    );
    if (n != 1) {
      throw StateError('La operación $id no está pendiente: su estado es definitivo.');
    }
  }
}
