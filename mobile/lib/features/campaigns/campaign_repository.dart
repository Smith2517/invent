import 'dart:convert';

import 'package:sqflite_sqlcipher/sqlite_api.dart';

import '../../core/network/api_client.dart';
import '../../core/network/api_exception.dart';
import '../../core/storage/database_manager.dart';
import '../auth/auth_repository.dart';
import 'campaign_models.dart';

/// Campañas asignadas: consulta en línea y descarga para trabajo sin conexión.
///
/// Descarga TRANSACCIONAL: primero se reciben todas las páginas en memoria y se comprueba que
///  - todas traen la misma `data_version` (si cambió durante la descarga se reintenta desde la página 1);
///  - la cantidad recibida coincide con `pagination.total` y no hay bienes repetidos;
/// y sólo entonces se reemplazan, en UNA transacción, los bienes y verificaciones de esa campaña y los catálogos.
/// Si algo falla, la base local queda exactamente como estaba. La `sync_queue` nunca se toca.
///
/// Exclusividad por usuario en el teléfono: todas las lecturas locales se limitan a las campañas descargadas por el
/// usuario de la sesión (`campaigns.owner_user_id`) y a SUS operaciones (`sync_queue.user_id`). Cuando el servidor ya no
/// autoriza una campaña (no figura entre las asignadas o responde CAMPAIGN_NOT_ASSIGNED) su copia local se retira: bienes
/// y verificaciones descargados; las operaciones de la `sync_queue` se conservan (historial y pendientes).
class CampaignRepository {
  CampaignRepository({
    required this._api,
    required this._auth,
    required this._database,
    this.perPage = 500,
    this.maxAttempts = 3,
  });

  final ApiClient _api;
  final AuthRepository _auth;
  final DatabaseManager _database;
  final int perPage;
  final int maxAttempts;

  /// Campañas asignadas según el servidor (sólo consulta; ver [retireUnassigned]).
  Future<List<RemoteCampaign>> fetchAssigned() async {
    final data = await _auth.authorized((t) => _api.get('/campaigns', accessToken: t));
    return ((data['campaigns'] as List?) ?? const []).cast<Map<String, dynamic>>().map(RemoteCampaign.fromJson).toList();
  }

  /// Con la lista VIGENTE de campañas asignadas ([fetchAssigned]): retira del teléfono las copias locales del usuario
  /// que ya no figuran (asignación revocada o campaña cerrada). Así sin conexión sólo quedan los datos que siguen
  /// autorizados. Devuelve cuántas se retiraron (sólo escribe si hay alguna).
  Future<int> retireUnassigned(List<RemoteCampaign> remote) async {
    final session = await _auth.currentSession();
    if (session == null) {
      return 0;
    }
    final db = await _database.open();
    final ids = remote.map((c) => c.id).toSet();
    final stale = (await db.query('campaigns', columns: ['id'], where: 'owner_user_id = ?', whereArgs: [session.userId]))
        .map((r) => r['id'] as int)
        .where((id) => !ids.contains(id))
        .toList();
    for (final id in stale) {
      await removeLocal(id);
    }
    return stale.length;
  }

  /// Retira la copia local de una campaña (en cascada: bienes y verificaciones descargados). La sync_queue no se toca.
  Future<void> removeLocal(int campaignId) async {
    final db = await _database.open();
    await db.delete('campaigns', where: 'id = ?', whereArgs: [campaignId]);
  }

  Future<DownloadResult> download(int campaignId, {void Function(DownloadProgress)? onProgress}) async {
    for (var attempt = 1;; attempt++) {
      try {
        return await _downloadOnce(campaignId, onProgress);
      } on ApiException catch (e) {
        if (e.errorCode == 'CAMPAIGN_NOT_ASSIGNED') {
          await removeLocal(campaignId); // ya no autorizada: no se conserva su copia local
        }
        rethrow;
      } on _VersionChanged {
        if (attempt >= maxAttempts) {
          throw const DownloadException('DATA_CHANGING',
              'Los datos de la campaña cambiaron durante la descarga varias veces seguidas. Intente más tarde.');
        }
      }
    }
  }

  Future<DownloadResult> _downloadOnce(int campaignId, void Function(DownloadProgress)? onProgress) async {
    final first = await _auth.authorized((t) => _api.get('/campaigns/$campaignId/download',
        query: {'page': '1', 'per_page': '$perPage'}, accessToken: t));
    final version = first['data_version'] as String;
    final pagination = first['pagination'] as Map<String, dynamic>;
    final total = pagination['total'] as int;
    final pages = pagination['pages'] as int;
    final campaign = first['campaign'] as Map<String, dynamic>;
    final catalogs = first['catalogs'] as Map<String, dynamic>?;
    if (catalogs == null) {
      throw const DownloadException('BAD_RESPONSE', 'La primera página no trajo los catálogos.');
    }
    final assets = <Map<String, dynamic>>[...(first['assets'] as List).cast<Map<String, dynamic>>()];
    onProgress?.call(DownloadProgress(assets.length, total));

    for (var p = 2; p <= pages; p++) {
      final data = await _auth.authorized((t) => _api.get('/campaigns/$campaignId/download',
          query: {'page': '$p', 'per_page': '$perPage'}, accessToken: t));
      if (data['data_version'] != version || (data['pagination'] as Map)['total'] != total) {
        throw const _VersionChanged();
      }
      assets.addAll((data['assets'] as List).cast<Map<String, dynamic>>());
      onProgress?.call(DownloadProgress(assets.length, total));
    }

    final ids = assets.map((a) => a['id']).toSet();
    if (assets.length != total || ids.length != total) {
      throw DownloadException('INCOMPLETE', 'Descarga incompleta: ${assets.length} bienes recibidos de $total.');
    }

    final session = await _auth.currentSession();
    if (session == null) {
      throw const DownloadException('NO_SESSION', 'Inicie sesión.');
    }
    final db = await _database.open();
    final now = DateTime.now().toUtc().toIso8601String();
    await db.transaction((txn) async {
      await txn.delete('campaigns', where: 'id = ?', whereArgs: [campaignId]); // en cascada: bienes y verificaciones
      await txn.insert('campaigns', {
        'id': campaignId,
        'owner_user_id': session.userId,
        'year': campaign['year'],
        'title': campaign['title'],
        'description': campaign['description'],
        'start_date': campaign['start_date'],
        'end_date': campaign['end_date'],
        'status': campaign['status'],
        'assignments': jsonEncode(campaign['assignments'] ?? const []),
        'data_version': version,
        'asset_total': total,
        'generated_at': first['generated_at'] ?? now,
        'downloaded_at': now,
      });
      final batch = txn.batch();
      for (final a in assets) {
        batch.insert('assets', {
          'campaign_id': campaignId,
          'id': a['id'],
          'custom_code': a['custom_code'],
          'type': a['type'],
          'category_id': a['category_id'],
          'brand': a['brand'],
          'model': a['model'],
          'serial_number': a['serial_number'],
          'characteristics': a['characteristics'],
          'office_id': a['office_id'],
          'location_id': a['location_id'],
          'responsible_id': a['responsible_id'],
          'asset_status': a['asset_status'],
          'condition_reason_id': a['condition_reason_id'],
          'operational_status': a['operational_status'],
          'entry_date': a['entry_date'],
          'server_updated_at': a['version'],
        });
        final v = a['verification'] as Map<String, dynamic>?;
        if (v != null) {
          batch.insert('verifications_server', {
            'campaign_id': campaignId,
            'asset_id': a['id'],
            'found': v['found'],
            'asset_status': v['asset_status'],
            'verified_at': v['verified_at'],
            'verified_by_name': v['verified_by_name'],
            'verification_token': v['token'],
          });
        }
      }
      await batch.commit(noResult: true);
      await _replaceCatalogs(txn, catalogs);
    });
    return DownloadResult(campaignId: campaignId, assets: total, dataVersion: version);
  }

  Future<void> _replaceCatalogs(Transaction txn, Map<String, dynamic> c) async {
    List<Map<String, dynamic>> list(String k) => ((c[k] as List?) ?? const []).cast<Map<String, dynamic>>();
    final batch = txn.batch();
    for (final t in ['cat_offices', 'cat_locations', 'cat_categories', 'cat_responsibles', 'cat_discharge_reasons', 'cat_conditions']) {
      batch.delete(t);
    }
    for (final o in list('offices')) {
      batch.insert('cat_offices', {'id': o['id'], 'code': o['code'], 'name': o['name']});
    }
    for (final o in list('locations')) {
      batch.insert('cat_locations', {'id': o['id'], 'code': o['code'], 'name': o['name'], 'office_id': o['office_id']});
    }
    for (final o in list('categories')) {
      batch.insert('cat_categories', {'id': o['id'], 'code': o['code'], 'name': o['name']});
    }
    for (final o in list('responsibles')) {
      batch.insert('cat_responsibles', {'id': o['id'], 'name': o['name'], 'office_id': o['office_id']});
    }
    for (final o in list('discharge_reasons')) {
      batch.insert('cat_discharge_reasons', {'id': o['id'], 'code': o['code'], 'name': o['name']});
    }
    var sort = 0;
    for (final o in list('conditions')) {
      batch.insert('cat_conditions', {
        'value': o['value'],
        'label': o['label'],
        'requires_reason': o['requires_reason'] == true ? 1 : 0,
        'sort': sort++,
      });
    }
    await batch.commit(noResult: true);
  }

  Future<List<LocalCampaign>> localCampaigns() async {
    final db = await _database.open();
    final session = await _auth.currentSession();
    final rows = await db.query('campaigns',
        where: 'owner_user_id = ?', whereArgs: [session?.userId ?? -1], orderBy: 'year DESC, id DESC');
    return rows.map(LocalCampaign.fromRow).toList();
  }

  Future<LocalCampaign?> localCampaign(int id) async {
    final db = await _database.open();
    final rows = await db.query('campaigns', where: 'id = ? AND owner_user_id = ?', whereArgs: [id, await _userId()]);
    return rows.isEmpty ? null : LocalCampaign.fromRow(rows.first);
  }

  /// Usuario de la sesión (-1 sin sesión: ninguna fila coincide).
  Future<int> _userId() async => (await _auth.currentSession())?.userId ?? -1;

  /// Bienes descargados de una campaña, con filtro por código, denominación, marca, serie u oficina (texto) y, si se
  /// indica, sólo los de una oficina ([officeId]). Sólo de una campaña descargada por el usuario de la sesión, y el
  /// estado local sale sólo de SUS operaciones (P-1).
  Future<List<LocalAsset>> localAssets(int campaignId, {String search = '', int? officeId}) async {
    final db = await _database.open();
    final like = '%${search.trim()}%';
    final user = await _userId();
    final byOffice = officeId == null ? '' : 'AND a.office_id = ?';
    final rows = await db.rawQuery('''
      SELECT a.*, o.name AS office_name, l.name AS location_name, v.found AS v_found, v.verification_token AS v_token,
             (SELECT q.status FROM sync_queue q WHERE q.campaign_id = a.campaign_id AND q.asset_id = a.id AND q.user_id = ? ORDER BY q.id DESC LIMIT 1) AS local_status,
             (SELECT q.server_result FROM sync_queue q WHERE q.campaign_id = a.campaign_id AND q.asset_id = a.id AND q.user_id = ? ORDER BY q.id DESC LIMIT 1) AS local_result
        FROM assets a
        JOIN campaigns c ON c.id = a.campaign_id AND c.owner_user_id = ?
        LEFT JOIN cat_offices o ON o.id = a.office_id
        LEFT JOIN cat_locations l ON l.id = a.location_id
        LEFT JOIN verifications_server v ON v.campaign_id = a.campaign_id AND v.asset_id = a.id
       WHERE a.campaign_id = ?
         AND (? = '%%' OR a.custom_code LIKE ? OR a.type LIKE ? OR a.brand LIKE ? OR a.serial_number LIKE ? OR o.name LIKE ?)
         $byOffice
       ORDER BY a.custom_code''', [user, user, user, campaignId, like, like, like, like, like, like, ?officeId]);
    return rows.map(LocalAsset.fromRow).toList();
  }

  /// Oficinas que tienen bienes en la campaña descargada (para el filtro), con su cantidad de bienes.
  Future<List<({int id, String name, int count})>> localOffices(int campaignId) async {
    final db = await _database.open();
    final user = await _userId();
    final rows = await db.rawQuery('''
      SELECT o.id, o.name, COUNT(*) AS n
        FROM assets a
        JOIN campaigns c ON c.id = a.campaign_id AND c.owner_user_id = ?
        JOIN cat_offices o ON o.id = a.office_id
       WHERE a.campaign_id = ?
       GROUP BY o.id, o.name
       ORDER BY o.name''', [user, campaignId]);
    return [for (final r in rows) (id: r['id'] as int, name: (r['name'] as String?) ?? 'Oficina ${r['id']}', count: r['n'] as int)];
  }

  Future<Map<String, int>> localCounts(int campaignId) async {
    final db = await _database.open();
    final user = await _userId();
    final r = await db.rawQuery('''
      SELECT (SELECT COUNT(*) FROM assets a JOIN campaigns c ON c.id = a.campaign_id AND c.owner_user_id = ? WHERE a.campaign_id = ?) AS assets,
             (SELECT COUNT(*) FROM verifications_server v JOIN campaigns c ON c.id = v.campaign_id AND c.owner_user_id = ? WHERE v.campaign_id = ?) AS verified,
             (SELECT COUNT(*) FROM sync_queue WHERE campaign_id = ? AND user_id = ? AND status = 'PENDIENTE_SINCRONIZACION') AS pending''',
        [user, campaignId, user, campaignId, campaignId, user]);
    return r.first.map((k, v) => MapEntry(k, v as int));
  }
}

class _VersionChanged implements Exception {
  const _VersionChanged();
}
