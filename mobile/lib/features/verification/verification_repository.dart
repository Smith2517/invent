import 'dart:convert';
import 'dart:typed_data';

import 'package:sqflite_sqlcipher/sqlite_api.dart';
import 'package:uuid/uuid.dart';

import '../../core/security/offline_policy.dart';
import '../../core/storage/database_manager.dart';
import '../assets/asset_repository.dart';
import '../auth/auth_repository.dart';
import '../auth/session.dart';

/// Lo que el usuario registró en el formulario de verificación.
class VerificationDraft {
  const VerificationDraft({
    required this.found,
    this.assetStatus,
    this.conditionReasonId,
    this.officeId,
    this.responsibleId,
    this.locationId,
    this.categoryId,
    this.characteristics,
    this.observations = '',
    this.photos = const [],
  });

  final bool found;

  /// Valor INTERNO oficial (p. ej. 'Para Reparación'), nunca el texto visible.
  final String? assetStatus;
  final int? conditionReasonId;
  final int? officeId;
  final int? responsibleId;
  final int? locationId;
  final int? categoryId;

  /// null = no se modifica.
  final String? characteristics;
  final String observations;
  final List<PhotoInput> photos;
}

class PhotoInput {
  const PhotoInput(this.bytes, this.mime);
  final Uint8List bytes;
  final String mime;
}

class VerificationException implements Exception {
  const VerificationException(this.message);
  final String message;

  @override
  String toString() => message;
}

/// Registro LOCAL de verificaciones (sin conexión). Todo se guarda primero en la base cifrada, en UNA transacción:
/// la operación de la sync_queue y sus fotos. Si la app se cierra después, la operación sigue ahí; si falla algo antes
/// del commit, no queda nada a medias. Las reglas replican las del servidor (que igual las vuelve a validar).
class VerificationRepository {
  VerificationRepository({required this._database, required this._auth, required this._assets, Uuid? uuid})
      : _uuid = uuid ?? const Uuid();

  final DatabaseManager _database;
  final AuthRepository _auth;
  final AssetRepository _assets;
  final Uuid _uuid;

  static const String paraBaja = 'Para Baja';
  static const int maxPhotos = 3;
  static const int maxPhotoBytes = 5 * 1024 * 1024;
  static const int maxObservations = 2000;

  Future<String> save(int campaignId, int assetId, VerificationDraft d) async {
    final (session, asset, db, data) = await _prepare(campaignId, assetId, d, editing: false);
    final opUuid = _uuid.v4();
    final now = DateTime.now().toUtc().toIso8601String();
    await db.transaction((txn) async {
      await txn.insert('sync_queue', {
        'op_uuid': opUuid,
        'op_type': 'VERIFY',
        'user_id': session.userId,
        'device_uuid': session.deviceUuid,
        'campaign_id': campaignId,
        'asset_id': assetId,
        'payload': jsonEncode(data),
        'base_verification_token': asset.verificationToken,
        'base_asset_updated_at': asset.serverVersion,
        'base_asset': jsonEncode(asset.baseValues),
        'created_at': now,
        'updated_at': now,
      });
      // Para el historial, aunque el bien deje de estar asignado y se retire de la copia local
      await txn.insert('sync_labels', {'op_uuid': opUuid, 'custom_code': asset.customCode, 'type': asset.type});
      await _insertPhotos(txn, opUuid, d.photos, now);
    });
    return opUuid;
  }

  /// ¿Se puede editar esta operación? Sólo una PENDIENTE del usuario de la sesión que la sincronización NUNCA empezó a
  /// enviar (si empezó, el servidor pudo recibirla: hay que sincronizar y ver el resultado).
  static bool isEditable(Map<String, Object?> op) =>
      op['op_type'] == 'VERIFY' && op['status'] == 'PENDIENTE_SINCRONIZACION' && op['send_started_at'] == null;

  /// Fotos guardadas de una operación (para editarla).
  Future<List<PhotoInput>> photosOf(String opUuid) async {
    final db = await _database.open();
    final rows = await db.query('sync_photos', columns: ['bytes', 'mime'], where: 'op_uuid = ? AND bytes IS NOT NULL', whereArgs: [opUuid], orderBy: 'created_at');
    return [for (final r in rows) PhotoInput(r['bytes'] as Uint8List, r['mime'] as String)];
  }

  /// Corrige una verificación PENDIENTE que aún no se envió: reemplaza su contenido y sus fotos. Mismo identificador
  /// (op_uuid) y misma base de conflicto (lo que había al descargar). La base local rechaza el cambio si la operación
  /// ya empezó a enviarse, aunque la sincronización arranque mientras el formulario está abierto.
  Future<void> update(String opUuid, VerificationDraft d) async {
    final db0 = await _database.open();
    final session0 = await _auth.currentSession();
    final ops = await db0.query('sync_queue', where: 'op_uuid = ? AND user_id = ?', whereArgs: [opUuid, session0?.userId ?? -1]);
    if (ops.isEmpty) {
      throw const VerificationException('La verificación ya no existe en este teléfono.');
    }
    final op = ops.single;
    if (!isEditable(op)) {
      throw const VerificationException(notEditableMessage);
    }
    final (_, _, db, data) = await _prepare(op['campaign_id'] as int, op['asset_id'] as int, d, editing: true);
    final now = DateTime.now().toUtc().toIso8601String();
    try {
      await db.transaction((txn) async {
        final n = await txn.rawUpdate(
            "UPDATE sync_queue SET payload = ?, updated_at = ?, last_error = NULL WHERE op_uuid = ? "
            "AND status = 'PENDIENTE_SINCRONIZACION' AND send_started_at IS NULL",
            [jsonEncode(data), now, opUuid]);
        if (n != 1) {
          throw const VerificationException(notEditableMessage);
        }
        await txn.delete('sync_photos', where: 'op_uuid = ?', whereArgs: [opUuid]);
        await _insertPhotos(txn, opUuid, d.photos, now);
      });
    } on VerificationException {
      rethrow;
    } catch (e) {
      // El disparador de la base la rechazó: la sincronización empezó a enviarla entretanto
      if ('$e'.contains('ya enviada') || '$e'.contains('foto pendiente')) {
        throw const VerificationException(notEditableMessage);
      }
      rethrow;
    }
  }

  static const String notEditableMessage =
      'Esta verificación ya empezó a enviarse al servidor y no se puede editar. Sincronice: si queda en conflicto o '
      'rechazada podrá verificar el bien de nuevo; si fue aceptada, corríjala desde la web.';

  Future<void> _insertPhotos(DatabaseExecutor txn, String opUuid, List<PhotoInput> photos, String now) async {
    for (final p in photos) {
      await txn.insert('sync_photos', {
        'photo_uuid': _uuid.v4(),
        'op_uuid': opUuid,
        'mime': p.mime,
        'bytes': p.bytes,
        'size': p.bytes.length,
        'created_at': now,
      });
    }
  }

  /// Valida el borrador con las reglas del servidor y arma el contenido a enviar.
  Future<(SessionInfo, AssetDetail, Database, Map<String, Object?>)> _prepare(int campaignId, int assetId, VerificationDraft d,
      {required bool editing}) async {
    final session = await _auth.currentSession();
    if (session == null) {
      throw const VerificationException('Inicie sesión para registrar verificaciones.');
    }
    if (!session.can('can_verify')) {
      throw const VerificationException('Su usuario no tiene permiso para registrar verificaciones.');
    }
    final OfflineStatus? offline = await _auth.offlineStatus();
    if (offline == null || offline.expired) {
      throw const VerificationException('Venció el plazo de trabajo sin conexión: renueve la sesión en línea para seguir verificando.');
    }
    final asset = await _assets.detail(campaignId, assetId);
    if (asset == null) {
      throw const VerificationException('El bien no está en los datos descargados. La app no crea bienes.');
    }
    if (asset.operationalStatus == 'DADO_DE_BAJA') {
      throw const VerificationException('El bien está dado de baja: no se puede verificar en el inventario.');
    }
    if (!editing && asset.hasPending) {
      throw const VerificationException(
          'Este bien ya tiene una verificación pendiente de sincronizar. Para corregirla use «Editar» en Operaciones.');
    }
    if (!editing && asset.verificationState == AssetVerificationState.verified) {
      throw const VerificationException(
          'Este bien ya está verificado en esta campaña. Si hay un error, la verificación se anula desde la web.');
    }
    final db = await _database.open();
    final conditions = {for (final r in await db.query('cat_conditions')) r['value'] as String: r};

    final status = d.found ? (d.assetStatus ?? asset.assetStatus) : asset.assetStatus;
    if (d.found) {
      if (status == null || (status != asset.assetStatus && !conditions.containsKey(status))) {
        throw const VerificationException('Estado de conservación no válido para el inventario.');
      }
      if (status == paraBaja) {
        final reason = d.conditionReasonId;
        final ok = reason != null &&
            (reason == asset.conditionReasonId ||
                (await db.query('cat_discharge_reasons', where: 'id = ?', whereArgs: [reason])).isNotEmpty);
        if (!ok) {
          throw const VerificationException('Seleccione el motivo de baja del estado de conservación PARA BAJA.');
        }
      }
    }
    if (d.observations.length > maxObservations) {
      throw const VerificationException('Las observaciones admiten como máximo 2000 caracteres.');
    }
    if (d.photos.isNotEmpty && !d.found) {
      throw const VerificationException('Un bien no hallado no lleva evidencia fotográfica.');
    }
    if (d.photos.length > maxPhotos) {
      throw const VerificationException('Se admiten como máximo 3 fotografías por verificación.');
    }
    for (final p in d.photos) {
      if (p.bytes.isEmpty || p.bytes.length > maxPhotoBytes || !const ['image/jpeg', 'image/png', 'image/webp'].contains(p.mime)) {
        throw const VerificationException('Cada foto debe ser JPG, PNG o WebP de hasta 5 MB.');
      }
    }

    // Sólo se envían los datos físicos que CAMBIAN (null = no se modifica), como hace la web.
    int? changed(int? value, int? current) => (value != null && value != current) ? value : null;
    final data = <String, Object?>{
      'found': d.found ? 1 : 0,
      'asset_status': status,
      'observations': d.observations.trim(),
      if (d.found && status == paraBaja) 'condition_reason_id': d.conditionReasonId,
      if (d.found) ...{
        'office_id': changed(d.officeId, asset.officeId),
        'responsible_id': changed(d.responsibleId, asset.responsibleId),
        'location_id': changed(d.locationId, asset.locationId),
        'category_id': changed(d.categoryId, asset.categoryId),
        'characteristics': (d.characteristics != null && d.characteristics!.trim() != (asset.characteristics ?? '').trim())
            ? d.characteristics!.trim()
            : null,
      },
    };
    return (session, asset, db, data);
  }
}
