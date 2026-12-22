import 'package:flutter_secure_storage/flutter_secure_storage.dart';

/// Almacén clave-valor para secretos (tokens, clave de la BD, identificador del dispositivo).
abstract class SecureStore {
  Future<String?> read(String key);
  Future<void> write(String key, String value);
  Future<void> delete(String key);
}

/// Implementación sobre flutter_secure_storage: en Android cifra con claves del **Android Keystore**.
///
/// `resetOnError: false`: por defecto el plugin BORRA todo su contenido si no puede descifrar. Aquí eso perdería la
/// clave de SQLCipher (y con ella las operaciones pendientes) sin aviso; preferimos que el error suba y se muestre.
class KeystoreSecureStore implements SecureStore {
  KeystoreSecureStore()
      : _storage = const FlutterSecureStorage(
          aOptions: AndroidOptions(resetOnError: false, migrateOnAlgorithmChange: true),
        );

  final FlutterSecureStorage _storage;

  @override
  Future<String?> read(String key) => _storage.read(key: key);

  @override
  Future<void> write(String key, String value) => _storage.write(key: key, value: value);

  @override
  Future<void> delete(String key) => _storage.delete(key: key);
}

/// Sólo para pruebas.
class MemorySecureStore implements SecureStore {
  final Map<String, String> values = {};

  @override
  Future<String?> read(String key) async => values[key];

  @override
  Future<void> write(String key, String value) async => values[key] = value;

  @override
  Future<void> delete(String key) async => values.remove(key);
}

/// Claves usadas en el almacén seguro.
abstract final class SecureKeys {
  static const String databaseKey = 'invent.db_key';
  static const String deviceUuid = 'invent.device_uuid';
  static const String accessToken = 'invent.access_token';
  static const String accessExpiresAt = 'invent.access_expires_at';
  static const String refreshToken = 'invent.refresh_token';
  static const String refreshExpiresAt = 'invent.refresh_expires_at';

  static const List<String> sessionKeys = [accessToken, accessExpiresAt, refreshToken, refreshExpiresAt];
}
