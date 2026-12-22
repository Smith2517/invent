import 'dart:convert';
import 'dart:typed_data';

import 'package:sqflite_sqlcipher/sqlite_api.dart';

import '../../core/network/api_client.dart';
import '../../core/network/api_exception.dart';
import '../../core/storage/database_manager.dart';
import '../auth/auth_repository.dart';
import 'verification_standing.dart';

class SyncReport {
  int accepted = 0;
  int alreadyProcessed = 0;
  int conflicts = 0;
  int rejected = 0;
  int stillPending = 0;
  int photosUploaded = 0;
  int photosRejected = 0;

  /// Reenvíos de operaciones ya aceptadas cuya verificación la web anuló después.
  int annulled = 0;
  String? stoppedBy;

  @override
  String toString() =>
      'Aceptadas $accepted · ya procesadas $alreadyProcessed · conflictos $conflicts · rechazadas $rejected · pendientes $stillPending'
      '${annulled > 0 ? ' · anuladas en el servidor $annulled' : ''}'
      '${photosUploaded + photosRejected > 0 ? ' · fotos $photosUploaded subidas, $photosRejected rechazadas' : ''}';
}

/// Envía la sync_queue al servidor (POST /api/mobile/sync/operations) y luego las evidencias.
///
/// Reglas:
///  - Sólo se envían las PENDIENTES del usuario de la sesión, en orden de registro local (id; no por la hora del teléfono).
///  - Una operación se marca SINCRONIZADA sólo con una respuesta válida ACCEPTED, o ALREADY_PROCESSED cuyo resultado
///    original fue ACCEPTED. CONFLICT → CONFLICTO y REJECTED → RECHAZADA, con el motivo del servidor. ERROR, una respuesta
///    sin resultado para esa operación o un corte de red → sigue PENDIENTE (intentos + 1) y se reintentará.
///  - Si la sesión termina o el dispositivo es revocado, la excepción sube (la app reacciona); las pendientes quedan.
///  - Tras una aceptación, el bien local toma la versión y los valores del servidor: la siguiente verificación de ese
///    bien parte de ellos.
///  - ALREADY_PROCESSED de una operación aceptada cuya verificación la web ANULÓ después (`verification_status:
///    ANNULLED`): la operación queda SINCRONIZADA (se aceptó; el historial no cambia) con el motivo, NO se aplica el
///    estado del servidor guardado en el resultado original (es de antes de la anulación) y se quita la verificación
///    local si es esa misma: el bien deja de figurar como verificado. Nada se reenvía ni se recrea.
class SyncEngine {
  SyncEngine({required this._database, required this._api, required this._auth, this.batchSize = 20});

  final DatabaseManager _database;
  final ApiClient _api;
  final AuthRepository _auth;
  final int batchSize;
  Future<SyncReport>? _running;

  /// Una sola sincronización a la vez.
  Future<SyncReport> run() => _running ??= _run().whenComplete(() => _running = null);

  Future<SyncReport> _run() async {
    final report = SyncReport();
    final session = await _auth.currentSession();
    if (session == null) {
      report.stoppedBy = 'SIN_SESION';
      return report;
    }
    final db = await _database.open();
    final pendingIds = (await db.query('sync_queue',
            columns: ['id'], where: "status = 'PENDIENTE_SINCRONIZACION' AND user_id = ?", whereArgs: [session.userId], orderBy: 'id'))
        .map((r) => r['id'] as int)
        .toList();

    for (var i = 0; i < pendingIds.length; i += batchSize) {
      final ids = pendingIds.sublist(i, i + batchSize > pendingIds.length ? pendingIds.length : i + batchSize);
      // Primero se marca el envío (desde aquí la operación ya no se puede editar) y DESPUÉS se lee su contenido:
      // una edición confirmada antes de la marca viaja; una posterior es rechazada por la base.
      final marks = List.filled(ids.length, '?').join(',');
      await db.rawUpdate(
          "UPDATE sync_queue SET send_started_at = COALESCE(send_started_at, ?) WHERE status = 'PENDIENTE_SINCRONIZACION' AND id IN ($marks)",
          [DateTime.now().toUtc().toIso8601String(), ...ids]);
      final batch = await db.query('sync_queue', where: "status = 'PENDIENTE_SINCRONIZACION' AND id IN ($marks)", whereArgs: ids, orderBy: 'id');
      if (batch.isEmpty) {
        continue;
      }
      final Map<String, dynamic> data;
      try {
        data = await _auth.authorized((t) => _api.post('/sync/operations', body: {'operations': batch.map(_toWire).toList()}, accessToken: t));
      } on ApiException catch (e) {
        // Sin respuesta válida: nada se marca; las operaciones siguen pendientes
        for (final id in pendingIds.sublist(i)) {
          await _attemptFailed(db, id, e.isNetwork ? 'SIN_CONEXION' : e.errorCode);
        }
        report.stillPending += pendingIds.length - i;
        report.stoppedBy = e.errorCode;
        return report;
      }
      final results = {
        for (final r in ((data['results'] as List?) ?? const []).cast<Map<String, dynamic>>())
          if (r['op_uuid'] is String) r['op_uuid'] as String: r,
      };
      for (final op in batch) {
        await _apply(db, op, results[op['op_uuid']], report);
      }
    }
    await _uploadPhotos(db, session.userId, report);
    return report;
  }

  Map<String, Object?> _toWire(Map<String, Object?> op) => {
        'op_uuid': op['op_uuid'],
        'type': op['op_type'],
        'campaign_id': op['campaign_id'],
        'asset_id': op['asset_id'],
        'device_created_at': op['created_at'],
        'base_verification_token': op['base_verification_token'] ?? '',
        'base_asset_version': op['base_asset_updated_at'],
        if (op['base_asset'] != null) 'base_asset': jsonDecode(op['base_asset'] as String),
        'data': jsonDecode(op['payload'] as String),
      };

  Future<void> _apply(Database db, Map<String, Object?> op, Map<String, dynamic>? r, SyncReport report) async {
    final id = op['id'] as int;
    if (r == null) {
      await _attemptFailed(db, id, 'SIN_RESULTADO');
      report.stillPending++;
      return;
    }
    var outcome = r['result'] as String?;
    var effective = r;
    if (outcome == 'ALREADY_PROCESSED') {
      report.alreadyProcessed++;
      effective = (r['original'] as Map?)?.cast<String, dynamic>() ?? r;
      outcome = effective['result'] as String?;
    }
    final now = DateTime.now().toUtc().toIso8601String();
    switch (outcome) {
      case 'ACCEPTED' when r['verification_status'] == 'ANNULLED':
        await db.transaction((txn) async {
          await _resolve(txn, id, 'SINCRONIZADA', r, 'VERIFICATION_ANNULLED: la verificación se aceptó, pero después fue anulada en el servidor.', now,
              synced: true);
          await _dropAnnulledVerification(txn, op, effective);
        });
        report.annulled++;
      case 'ACCEPTED':
        await db.transaction((txn) async {
          await _resolve(txn, id, 'SINCRONIZADA', r, null, now, synced: true);
          await _applyServerState(txn, op, effective['server'] as Map<String, dynamic>?);
        });
        if (r['result'] == 'ACCEPTED') {
          report.accepted++;
        }
      case 'CONFLICT':
        await _resolve(db, id, 'CONFLICTO', r, '${effective['error_code']}: ${effective['message']}', now);
        report.conflicts++;
      case 'REJECTED':
        await db.transaction((txn) async {
          await _resolve(txn, id, 'RECHAZADA', r, '${effective['error_code']}: ${effective['message']}', now);
          await _dropUnauthorized(txn, op, effective['error_code'] as String?);
        });
        report.rejected++;
      default:
        // ERROR del servidor u otro resultado no definitivo
        await _attemptFailed(db, id, (r['error_code'] as String?) ?? 'RESULTADO_DESCONOCIDO');
        report.stillPending++;
    }
  }

  Future<void> _resolve(DatabaseExecutor db, int id, String status, Map<String, dynamic> result, String? error, String now,
      {bool synced = false}) {
    return db.rawUpdate(
      "UPDATE sync_queue SET status = ?, server_result = ?, last_error = COALESCE(?, last_error), synced_at = ?, "
      "attempts = attempts + 1, updated_at = ? WHERE id = ? AND status = 'PENDIENTE_SINCRONIZACION'",
      [status, jsonEncode(result), error, synced ? now : null, now, id],
    );
  }

  /// El servidor ya no autoriza el bien (ASSET_OUT_OF_SCOPE) o la campaña (CAMPAIGN_NOT_ASSIGNED): se retira su copia
  /// local descargada (bien o campaña completa, con sus verificaciones) para que no se siga consultando sin conexión.
  /// La operación queda RECHAZADA en la sync_queue con su motivo: nada de la cola se borra.
  Future<void> _dropUnauthorized(DatabaseExecutor db, Map<String, Object?> op, String? errorCode) async {
    switch (errorCode) {
      case 'ASSET_OUT_OF_SCOPE':
        await db.delete('assets', where: 'campaign_id = ? AND id = ?', whereArgs: [op['campaign_id'], op['asset_id']]);
      case 'CAMPAIGN_NOT_ASSIGNED':
        await db.delete('campaigns', where: 'id = ?', whereArgs: [op['campaign_id']]);
    }
  }

  Future<void> _attemptFailed(DatabaseExecutor db, int id, String error) => db.rawUpdate(
        "UPDATE sync_queue SET attempts = attempts + 1, last_error = ?, updated_at = ? WHERE id = ? AND status = 'PENDIENTE_SINCRONIZACION'",
        [error, DateTime.now().toUtc().toIso8601String(), id],
      );

  /// El bien local y su verificación toman el estado que devolvió el servidor (nueva base para próximas operaciones).
  Future<void> _applyServerState(DatabaseExecutor db, Map<String, Object?> op, Map<String, dynamic>? server) async {
    if (server == null) {
      return;
    }
    final campaignId = op['campaign_id'] as int;
    final assetId = op['asset_id'] as int;
    final a = server['asset'] as Map<String, dynamic>?;
    if (a != null) {
      await db.update(
          'assets',
          {
            for (final k in const ['asset_status', 'condition_reason_id', 'office_id', 'responsible_id', 'location_id', 'category_id', 'characteristics'])
              if (a.containsKey(k)) k: a[k],
            'server_updated_at': a['version'],
          },
          where: 'campaign_id = ? AND id = ?',
          whereArgs: [campaignId, assetId]);
    }
    final v = server['verification'] as Map<String, dynamic>?;
    if (v != null) {
      final exists = (await db.query('assets', columns: ['id'], where: 'campaign_id = ? AND id = ?', whereArgs: [campaignId, assetId])).isNotEmpty;
      if (exists) {
        await db.insert(
            'verifications_server',
            {
              'campaign_id': campaignId,
              'asset_id': assetId,
              'found': v['found'],
              'asset_status': v['asset_status'],
              'verified_at': v['verified_at'],
              'verified_by_name': v['verified_by_name'],
              'verification_token': v['token'],
            },
            conflictAlgorithm: ConflictAlgorithm.replace);
      }
    }
  }

  /// Quita la verificación local del bien sólo si es la que creó esta operación (la anulada); una más reciente se conserva.
  Future<void> _dropAnnulledVerification(DatabaseExecutor db, Map<String, Object?> op, Map<String, dynamic> original) async {
    final mine = original['verification_id'];
    if (mine == null) {
      return;
    }
    final rows = await db.query('verifications_server',
        columns: ['verification_token'], where: 'campaign_id = ? AND asset_id = ?', whereArgs: [op['campaign_id'], op['asset_id']]);
    if (rows.isNotEmpty && VerificationStanding.tokenVerificationId(rows.single['verification_token'] as String?) == mine) {
      await db.delete('verifications_server', where: 'campaign_id = ? AND asset_id = ?', whereArgs: [op['campaign_id'], op['asset_id']]);
    }
  }

  /// Evidencias de operaciones ya SINCRONIZADAS (el servidor sólo las acepta para una verificación aceptada).
  Future<void> _uploadPhotos(Database db, int userId, SyncReport report) async {
    final photos = await db.rawQuery('''
      SELECT p.photo_uuid, p.op_uuid, p.mime FROM sync_photos p JOIN sync_queue q ON q.op_uuid = p.op_uuid
       WHERE p.status = 'PENDIENTE' AND q.status = 'SINCRONIZADA' AND q.user_id = ? ORDER BY q.id, p.created_at''', [userId]);
    for (final p in photos) {
      final photoUuid = p['photo_uuid'] as String;
      final bytes = (await db.query('sync_photos', columns: ['bytes'], where: 'photo_uuid = ?', whereArgs: [photoUuid])).first['bytes'] as Uint8List;
      final now = DateTime.now().toUtc().toIso8601String();
      try {
        await _auth.authorized((t) => _api.post('/sync/operations/${p['op_uuid']}/photos',
            body: {'photo_uuid': photoUuid, 'content': 'data:${p['mime']};base64,${base64Encode(bytes)}'}, accessToken: t));
        // Subida confirmada: se libera el contenido (el registro queda como constancia)
        await db.update('sync_photos', {'status': 'SUBIDA', 'uploaded_at': now, 'bytes': null, 'attempts': 1}, where: 'photo_uuid = ?', whereArgs: [photoUuid]);
        report.photosUploaded++;
      } on ApiException catch (e) {
        if (e.isNetwork || (e.statusCode ?? 500) >= 500) {
          await db.rawUpdate('UPDATE sync_photos SET attempts = attempts + 1, last_error = ? WHERE photo_uuid = ?', [e.errorCode, photoUuid]);
          report.stoppedBy ??= e.errorCode;
          return;
        }
        await db.update('sync_photos', {'status': 'RECHAZADA', 'last_error': '${e.errorCode}: ${e.message}'}, where: 'photo_uuid = ?', whereArgs: [photoUuid]);
        report.photosRejected++;
      }
    }
  }
}
