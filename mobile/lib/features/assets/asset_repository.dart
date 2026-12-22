import 'dart:convert';

import '../../core/network/api_client.dart';
import '../../core/network/api_exception.dart';
import '../../core/storage/database_manager.dart';
import '../auth/auth_repository.dart';

/// Ficha local de un bien descargado (sólo campos físicos), con los nombres de catálogo, la verificación vigente en el
/// servidor al descargar y el estado de las operaciones locales de ese bien.
class AssetDetail {
  AssetDetail(this.row, this.operations);

  final Map<String, Object?> row;
  final List<Map<String, Object?>> operations;

  int get id => row['id'] as int;
  int get campaignId => row['campaign_id'] as int;
  String? get customCode => row['custom_code'] as String?;
  String? get type => row['type'] as String?;
  String? get assetStatus => row['asset_status'] as String?;
  String? get operationalStatus => row['operational_status'] as String?;
  int? get officeId => row['office_id'] as int?;
  int? get locationId => row['location_id'] as int?;
  int? get responsibleId => row['responsible_id'] as int?;
  int? get categoryId => row['category_id'] as int?;
  int? get conditionReasonId => row['condition_reason_id'] as int?;
  String? get characteristics => row['characteristics'] as String?;
  String? get serverVersion => row['server_updated_at'] as String?;
  String get verificationToken => (row['v_token'] as String?) ?? '';
  int? get serverFound => row['v_found'] as int?;

  /// Hay una verificación local aún no sincronizada de este bien.
  bool get hasPending => operations.any((o) => o['status'] == 'PENDIENTE_SINCRONIZACION');

  /// La verificación local pendiente (la más reciente), o null.
  Map<String, Object?>? get pendingOperation {
    for (final o in operations) {
      if (o['status'] == 'PENDIENTE_SINCRONIZACION') {
        return o;
      }
    }
    return null;
  }

  /// Contenido (payload) de la verificación pendiente, o null.
  Map<String, dynamic>? get pendingPayload {
    final p = pendingOperation?['payload'];
    return p is String ? jsonDecode(p) as Map<String, dynamic> : null;
  }

  /// Situación del bien en esta campaña: una vez verificado (en el servidor o pendiente en el teléfono) no se vuelve a
  /// verificar desde la ficha; una pendiente se corrige con «Editar» en Operaciones y una del servidor, desde la web.
  AssetVerificationState get verificationState => hasPending
      ? AssetVerificationState.pending
      : (serverFound != null ? AssetVerificationState.verified : AssetVerificationState.none);

  /// Hallado según la verificación vigente (la pendiente manda sobre la del servidor); null si no está verificado.
  bool? get verifiedFound => switch (verificationState) {
        AssetVerificationState.pending => pendingPayload?['found'] == 1,
        AssetVerificationState.verified => serverFound == 1,
        AssetVerificationState.none => null,
      };

  /// La etiqueta se imprime DESPUÉS de verificar y sólo de un bien hallado (lleva el estado constatado).
  bool get canPrintLabel => verifiedFound == true;

  /// Valores físicos al descargar (o tras la última sincronización aceptada): base para detectar conflictos.
  Map<String, Object?> get baseValues => {
        for (final k in const ['asset_status', 'condition_reason_id', 'office_id', 'responsible_id', 'location_id', 'category_id', 'characteristics'])
          k: row[k],
      };
}

enum AssetVerificationState { none, pending, verified }

/// Resultado de buscar un código escaneado o escrito.
sealed class CodeResolution {
  const CodeResolution();
}

/// Está en los datos descargados de la campaña.
class FoundLocally extends CodeResolution {
  const FoundLocally(this.assetId);
  final int assetId;
}

/// No está en lo descargado. [status] del servidor: IN_SCOPE, OUT_OF_SCOPE, DISCHARGED o NOT_FOUND; o null si no
/// se pudo consultar (sin conexión): en ese caso NO se declara inexistente.
class NotDownloaded extends CodeResolution {
  const NotDownloaded(this.code, this.status);
  final String code;
  final String? status;

  String get message => switch (status) {
        'IN_SCOPE' => 'El bien $code está en su alcance pero no en los datos descargados: vuelva a descargar la campaña.',
        // El servidor no distingue un bien de otro responsable, uno dado de baja o un código inexistente: no revela
        // información de bienes fuera de la asignación del usuario.
        'OUT_OF_SCOPE' => 'El código $code no corresponde a ningún bien asignado a usted en esta campaña.',
        'DISCHARGED' => 'El bien $code está dado de baja: no se verifica en el inventario.',
        'NOT_FOUND' => 'No existe ningún bien con el código $code. La app no crea bienes.',
        _ => 'El código $code no está en los datos descargados. Confírmelo cuando tenga conexión (no se declara inexistente).',
      };
}

class AssetRepository {
  AssetRepository({required this._database, required this._api, required this._auth});

  final DatabaseManager _database;
  final ApiClient _api;
  final AuthRepository _auth;
  static final RegExp _legacyUrl = RegExp(r'/bienes/ficha/(\d+)/?(?:[?#].*)?$');

  /// Ficha local de un bien, sólo si está en una campaña descargada por el usuario de la sesión.
  Future<AssetDetail?> detail(int campaignId, int assetId) async {
    final db = await _database.open();
    final session = await _auth.currentSession();
    final rows = await db.rawQuery('''
      SELECT a.*, o.name AS office_name, l.name AS location_name, r.name AS responsible_name, c.name AS category_name,
             d.name AS reason_name, v.found AS v_found, v.asset_status AS v_asset_status, v.verified_at AS v_verified_at,
             v.verified_by_name AS v_verified_by_name, v.verification_token AS v_token
        FROM assets a
        LEFT JOIN cat_offices o ON o.id = a.office_id
        LEFT JOIN cat_locations l ON l.id = a.location_id
        LEFT JOIN cat_responsibles r ON r.id = a.responsible_id
        LEFT JOIN cat_categories c ON c.id = a.category_id
        LEFT JOIN cat_discharge_reasons d ON d.id = a.condition_reason_id
        LEFT JOIN verifications_server v ON v.campaign_id = a.campaign_id AND v.asset_id = a.id
       WHERE a.campaign_id = ? AND a.id = ?
         AND EXISTS (SELECT 1 FROM campaigns cp WHERE cp.id = a.campaign_id AND cp.owner_user_id = ?)''', [campaignId, assetId, session?.userId ?? -1]);
    if (rows.isEmpty) {
      return null;
    }
    final ops = await db.query('sync_queue',
        where: 'campaign_id = ? AND asset_id = ? AND user_id = ?',
        whereArgs: [campaignId, assetId, session?.userId ?? -1],
        orderBy: 'id DESC');
    return AssetDetail(rows.first, ops);
  }

  /// Ficha para la ETIQUETA: si hay una verificación pendiente (aún no sincronizada), su estado y su oficina reemplazan
  /// a los descargados, para que la etiqueta salga con lo constatado. Tras sincronizar, el bien local ya tiene esos
  /// valores (el servidor los devuelve), así que se usa la ficha tal cual.
  Future<AssetDetail?> labelView(int campaignId, int assetId) async {
    final a = await detail(campaignId, assetId);
    final p = a?.pendingPayload;
    if (a == null || p == null || p['found'] != 1) {
      return a;
    }
    final row = {...a.row};
    if (p['asset_status'] != null) {
      row['asset_status'] = p['asset_status'];
    }
    final office = p['office_id'];
    if (office is int) {
      final db = await _database.open();
      final o = await db.query('cat_offices', columns: ['name'], where: 'id = ?', whereArgs: [office]);
      row['office_id'] = office;
      row['office_name'] = o.isEmpty ? null : o.first['name'];
    }
    return AssetDetail(row, a.operations);
  }

  /// Busca un código (contenido del QR = código patrimonial; también la URL antigua …/bienes/ficha/{id}).
  /// Nunca crea nada. Si no está en lo descargado y hay conexión, pregunta al servidor qué es.
  Future<CodeResolution> resolve(int campaignId, String raw, {required bool online}) async {
    final code = raw.trim();
    final db = await _database.open();
    // Sólo en una campaña descargada por el usuario de la sesión
    final owner = (await _auth.currentSession())?.userId ?? -1;
    const mine = 'AND EXISTS (SELECT 1 FROM campaigns cp WHERE cp.id = assets.campaign_id AND cp.owner_user_id = ?)';
    var rows = await db.query('assets', columns: ['id'], where: 'campaign_id = ? AND custom_code = ? $mine', whereArgs: [campaignId, code, owner]);
    final legacy = _legacyUrl.firstMatch(code);
    if (rows.isEmpty && legacy != null) {
      rows = await db.query('assets', columns: ['id'], where: 'campaign_id = ? AND id = ? $mine', whereArgs: [campaignId, int.parse(legacy.group(1)!), owner]);
    }
    if (rows.isNotEmpty) {
      return FoundLocally(rows.first['id'] as int);
    }
    if (!online) {
      return NotDownloaded(code, null);
    }
    try {
      final data = await _auth.authorized((t) => _api.get('/campaigns/$campaignId/lookup', query: {'code': code}, accessToken: t));
      return NotDownloaded((data['code'] as String?) ?? code, data['status'] as String?);
    } on ApiException catch (e) {
      if (e.isNetwork) {
        return NotDownloaded(code, null);
      }
      rethrow;
    }
  }

  Future<List<Map<String, Object?>>> catalog(String table) async {
    final db = await _database.open();
    return db.query(table, orderBy: table == 'cat_conditions' ? 'sort' : 'name');
  }
}
