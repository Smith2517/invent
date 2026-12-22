import 'dart:math';

import 'secure_store.dart';

/// Clave de SQLCipher: 32 bytes aleatorios (Random.secure), generada en el primer arranque y guardada sólo en el
/// almacén seguro (Keystore). Nunca se escribe en la BD, en archivos ni en logs.
class DatabaseKeyProvider {
  DatabaseKeyProvider(this._store, {Random? random}) : _random = random ?? Random.secure();

  final SecureStore _store;
  final Random _random;

  /// Devuelve la clave existente o crea una nueva. [hasExistingDatabase]: si ya hay un archivo de BD y la clave
  /// falta, NO se genera otra (dejaría la BD ilegible y ocultaría el problema): se informa el error.
  Future<String> obtain({required bool hasExistingDatabase}) async {
    final existing = await _store.read(SecureKeys.databaseKey);
    if (existing != null && existing.length == 64) {
      return existing;
    }
    if (hasExistingDatabase) {
      throw const DatabaseKeyMissingException();
    }
    final bytes = List<int>.generate(32, (_) => _random.nextInt(256));
    final hex = bytes.map((b) => b.toRadixString(16).padLeft(2, '0')).join();
    await _store.write(SecureKeys.databaseKey, hex);
    return hex;
  }

  Future<void> destroy() => _store.delete(SecureKeys.databaseKey);
}

class DatabaseKeyMissingException implements Exception {
  const DatabaseKeyMissingException();

  @override
  String toString() => 'Existe una base local pero falta su clave en el almacén seguro.';
}
