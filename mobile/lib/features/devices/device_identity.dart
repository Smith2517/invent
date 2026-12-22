import 'dart:io';

import 'package:uuid/uuid.dart';

import '../../core/security/secure_store.dart';

/// Identificador de instalación (UUID v4) generado en el primer uso y guardado en el almacén seguro. No usa
/// identificadores de hardware. Al borrar los datos de la app se genera otro (= un dispositivo nuevo para el servidor).
class DeviceIdentity {
  DeviceIdentity(this._store, {Uuid? uuid}) : _uuid = uuid ?? const Uuid();

  final SecureStore _store;
  final Uuid _uuid;
  static final RegExp _uuidV4 = RegExp(r'^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$');

  Future<String> uuid() async {
    final existing = await _store.read(SecureKeys.deviceUuid);
    if (existing != null && _uuidV4.hasMatch(existing)) {
      return existing;
    }
    final created = _uuid.v4();
    await _store.write(SecureKeys.deviceUuid, created);
    return created;
  }

  /// Datos descriptivos que se envían al registrar el dispositivo (límites del servidor: 100/100/50/30).
  Map<String, Object?> describe(String deviceUuid, String appVersion) => {
        'uuid': deviceUuid,
        'name': 'INVENT Mobile',
        'os_version': _cut(Platform.operatingSystemVersion, 50),
        'app_version': _cut(appVersion, 30),
      };

  static String _cut(String s, int max) => s.length <= max ? s : s.substring(0, max);
}
