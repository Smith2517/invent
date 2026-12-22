import 'dart:convert';

import '../../core/security/offline_policy.dart';

/// Datos NO secretos de la sesión (tabla `session_info`). Los tokens viven sólo en el almacén seguro.
class SessionInfo {
  const SessionInfo({
    required this.userId,
    required this.username,
    required this.fullName,
    required this.roleName,
    required this.permissions,
    required this.capabilities,
    required this.deviceUuid,
    required this.deviceId,
    required this.anchor,
  });

  final int userId;
  final String username;
  final String? fullName;
  final String? roleName;
  final List<String> permissions;
  final Map<String, bool> capabilities;
  final String deviceUuid;
  final int? deviceId;
  final OnlineAnchor anchor;

  bool can(String capability) => capabilities[capability] == true;

  Map<String, Object?> toRow(DateTime now) => {
        'id': 1,
        'user_id': userId,
        'username': username,
        'full_name': fullName,
        'role_name': roleName,
        'permissions': jsonEncode(permissions),
        'capabilities': jsonEncode(capabilities),
        'device_uuid': deviceUuid,
        'device_id': deviceId,
        'last_online_auth_at': anchor.serverTime.toUtc().toIso8601String(),
        'offline_valid_until': anchor.offlineValidUntil.toUtc().toIso8601String(),
        'server_offset_ms': anchor.serverOffsetMs,
        'elapsed_realtime_ms': anchor.elapsedRealtimeMs,
        'boot_count': anchor.bootCount,
        'max_seen_server_time': anchor.maxSeenServerTime?.toUtc().toIso8601String(),
        'updated_at': now.toUtc().toIso8601String(),
      };

  static SessionInfo fromRow(Map<String, Object?> r) => SessionInfo(
        userId: r['user_id'] as int,
        username: r['username'] as String,
        fullName: r['full_name'] as String?,
        roleName: r['role_name'] as String?,
        permissions: (jsonDecode(r['permissions'] as String) as List).cast<String>(),
        capabilities: (jsonDecode(r['capabilities'] as String) as Map).map((k, v) => MapEntry(k as String, v == true)),
        deviceUuid: r['device_uuid'] as String,
        deviceId: r['device_id'] as int?,
        anchor: OnlineAnchor(
          serverTime: DateTime.parse(r['last_online_auth_at'] as String),
          offlineValidUntil: DateTime.parse(r['offline_valid_until'] as String),
          serverOffsetMs: r['server_offset_ms'] as int,
          elapsedRealtimeMs: r['elapsed_realtime_ms'] as int?,
          bootCount: r['boot_count'] as int?,
          maxSeenServerTime: r['max_seen_server_time'] == null ? null : DateTime.parse(r['max_seen_server_time'] as String),
        ),
      );
}
