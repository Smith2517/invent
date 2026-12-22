import 'dart:async';

import 'package:sqflite_sqlcipher/sqlite_api.dart';

import '../../core/network/api_client.dart';
import '../../core/network/api_exception.dart';
import '../../core/security/device_clock.dart';
import '../../core/security/offline_policy.dart';
import '../../core/security/secure_store.dart';
import '../../core/storage/database_manager.dart';
import '../devices/device_identity.dart';
import 'session.dart';

/// Login, renovación con rotación, cierre de sesión y reacción a la revocación.
///  - Tokens: sólo en el almacén seguro (Keystore). Nunca en la BD, en archivos ni en logs.
///  - `401 TOKEN_EXPIRED` en una llamada ⇒ una renovación y un reintento.
///  - Sesión terminada (revocada, reutilización, usuario deshabilitado, renovación vencida) ⇒ se borran los tokens y
///    se pide iniciar sesión; los datos locales y las operaciones pendientes SE CONSERVAN.
///  - `DEVICE_REVOKED` ⇒ se borran la BD local, su clave y los tokens (diseño §10).
class AuthRepository {
  AuthRepository({
    required this._api,
    required this._store,
    required this._database,
    required this._device,
    required this._clock,
    required this._appVersion,
    this._policy = const OfflinePolicy(),
  });

  final ApiClient _api;
  final SecureStore _store;
  final DatabaseManager _database;
  final DeviceIdentity _device;
  final DeviceClock _clock;
  final String _appVersion;
  final OfflinePolicy _policy;
  Future<void>? _refreshing;

  /// Sesión guardada (sólo si además existe el token de renovación).
  Future<SessionInfo?> currentSession() async {
    if (await _store.read(SecureKeys.refreshToken) == null) {
      return null;
    }
    final db = await _database.open();
    final rows = await db.query('session_info', where: 'id = 1');
    return rows.isEmpty ? null : SessionInfo.fromRow(rows.first);
  }

  Future<SessionInfo> login(String username, String password) async {
    final deviceUuid = await _device.uuid();
    final Map<String, dynamic> data;
    try {
      data = await _api.post('/auth/login', body: {
        'username': username,
        'password': password,
        'device': _device.describe(deviceUuid, _appVersion),
      });
    } on ApiException catch (e) {
      if (e.isDeviceRevoked) {
        await _onDeviceRevoked();
        throw const DeviceRevokedException();
      }
      rethrow;
    }
    final userId = (data['user'] as Map)['id'] as int;
    final db = await _database.open();

    // Otro usuario en este teléfono: no se mezclan datos. Si quedan operaciones PENDIENTES del anterior, no se
    // continúa (se cierra en el servidor la sesión recién abierta) para no perderlas ni enviarlas con otra cuenta.
    final previous = await db.query('session_info', columns: ['user_id'], where: 'id = 1');
    final lastOwner = await db.rawQuery('SELECT DISTINCT owner_user_id AS u FROM campaigns');
    final otherUser = previous.any((r) => r['user_id'] != userId) || lastOwner.any((r) => r['u'] != userId);
    if (otherUser) {
      final pending = await db.rawQuery(
          "SELECT COUNT(*) AS n FROM sync_queue WHERE status = 'PENDIENTE_SINCRONIZACION' AND user_id <> ?", [userId]);
      if ((pending.first['n'] as int) > 0) {
        await _bestEffortLogout((data['session'] as Map)['access_token'] as String);
        throw const ApiException(409, 'PENDING_OTHER_USER',
            'Hay operaciones pendientes de otro usuario en este dispositivo. Ese usuario debe sincronizarlas primero.');
      }
      await db.transaction((txn) async {
        await txn.delete('campaigns'); // en cascada: bienes y verificaciones
        await txn.delete('session_info');
      });
    }

    final session = await _saveSession(data, deviceUuid, deviceId: (data['device'] as Map?)?['id'] as int?);
    return session;
  }

  /// Renueva el par de tokens (rotación). Una sola renovación a la vez.
  Future<void> refresh() {
    return _refreshing ??= _doRefresh().whenComplete(() => _refreshing = null);
  }

  Future<void> _doRefresh() async {
    final refreshToken = await _store.read(SecureKeys.refreshToken);
    if (refreshToken == null) {
      throw const SessionEndedException('TOKEN_MISSING', 'Inicie sesión.');
    }
    final deviceUuid = await _device.uuid();
    try {
      final data = await _api.post('/auth/refresh', body: {'refresh_token': refreshToken, 'device_uuid': deviceUuid});
      final previous = await currentSession();
      await _saveSession(data, deviceUuid, deviceId: previous?.deviceId);
    } on ApiException catch (e) {
      throw await _translate(e);
    }
  }

  /// Ejecuta una llamada autenticada: renueva antes si el acceso vence en < 60 s, y una vez más ante TOKEN_EXPIRED.
  Future<T> authorized<T>(Future<T> Function(String accessToken) call) async {
    var token = await _validAccessToken();
    try {
      return await call(token);
    } on ApiException catch (e) {
      if (!e.isAccessExpired) {
        throw await _translate(e);
      }
    }
    await refresh();
    token = await _validAccessToken();
    try {
      return await call(token);
    } on ApiException catch (e) {
      throw await _translate(e);
    }
  }

  Future<String> _validAccessToken() async {
    final token = await _store.read(SecureKeys.accessToken);
    final expires = DateTime.tryParse(await _store.read(SecureKeys.accessExpiresAt) ?? '');
    if (token == null) {
      throw const SessionEndedException('TOKEN_MISSING', 'Inicie sesión.');
    }
    final session = await currentSession();
    final offset = Duration(milliseconds: session?.anchor.serverOffsetMs ?? 0);
    final serverNow = (await _clock.read()).wallClock.toUtc().add(offset);
    if (expires == null || expires.difference(serverNow) < const Duration(seconds: 60)) {
      await refresh();
      return (await _store.read(SecureKeys.accessToken))!;
    }
    return token;
  }

  /// Convierte errores de autenticación en el efecto local correspondiente.
  Future<Object> _translate(ApiException e) async {
    if (e.isDeviceRevoked) {
      await _onDeviceRevoked();
      return const DeviceRevokedException();
    }
    if (e.statusCode == 401 && (ApiException.sessionEndedCodes.contains(e.errorCode) || e.errorCode == 'TOKEN_EXPIRED')) {
      await _clearTokens();
      return SessionEndedException(e.errorCode, e.message);
    }
    return e;
  }

  /// Cierra la sesión en el servidor (si hay red) y borra los tokens. Los datos locales se conservan.
  Future<void> logout() async {
    final token = await _store.read(SecureKeys.accessToken);
    if (token != null) {
      await _bestEffortLogout(token);
    }
    await _clearTokens();
  }

  Future<void> _bestEffortLogout(String accessToken) async {
    try {
      await _api.post('/auth/logout', accessToken: accessToken);
    } on ApiException {
      // Sin red o token ya inválido: el token vencerá solo (60 min) y la renovación no se podrá usar sin el teléfono.
    }
  }

  /// Estado del plazo offline. Guarda la mayor hora vista (atrasar el reloj no alarga el plazo).
  Future<OfflineStatus?> offlineStatus() async {
    final session = await currentSession();
    if (session == null) {
      return null;
    }
    final status = _policy.evaluate(session.anchor, await _clock.read());
    final db = await _database.open();
    await db.update('session_info', {'max_seen_server_time': status.estimatedServerNow.toIso8601String()}, where: 'id = 1');
    return status;
  }

  Future<SessionInfo> _saveSession(Map<String, dynamic> data, String deviceUuid, {int? deviceId}) async {
    final reading = await _clock.read();
    final s = data['session'] as Map<String, dynamic>;
    final user = data['user'] as Map<String, dynamic>;
    final serverTime = DateTime.parse((data['server_time'] ?? s['online_auth_at']) as String).toUtc();
    final session = SessionInfo(
      userId: user['id'] as int,
      username: user['username'] as String,
      fullName: user['full_name'] as String?,
      roleName: (user['role'] as Map?)?['name'] as String?,
      permissions: ((data['permissions'] as List?) ?? const []).cast<String>(),
      capabilities: ((data['capabilities'] as Map?) ?? const {}).map((k, v) => MapEntry(k as String, v == true)),
      deviceUuid: deviceUuid,
      deviceId: deviceId,
      anchor: OnlineAnchor(
        serverTime: serverTime,
        offlineValidUntil: DateTime.parse(s['offline_valid_until'] as String).toUtc(),
        serverOffsetMs: serverTime.difference(reading.wallClock.toUtc()).inMilliseconds,
        elapsedRealtimeMs: reading.elapsedRealtimeMs,
        bootCount: reading.bootCount,
        maxSeenServerTime: serverTime,
      ),
    );
    await _store.write(SecureKeys.accessToken, s['access_token'] as String);
    await _store.write(SecureKeys.accessExpiresAt, s['access_expires_at'] as String);
    await _store.write(SecureKeys.refreshToken, s['refresh_token'] as String);
    await _store.write(SecureKeys.refreshExpiresAt, s['refresh_expires_at'] as String);
    final db = await _database.open();
    await db.insert('session_info', session.toRow(reading.wallClock), conflictAlgorithm: ConflictAlgorithm.replace);
    return session;
  }

  Future<void> _clearTokens() async {
    for (final k in SecureKeys.sessionKeys) {
      await _store.delete(k);
    }
  }

  Future<void> _onDeviceRevoked() async {
    await _clearTokens();
    await _database.wipe();
  }
}
