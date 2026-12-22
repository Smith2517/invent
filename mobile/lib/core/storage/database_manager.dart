import 'dart:io';

import 'package:path/path.dart' as p;
import 'package:sqflite_sqlcipher/sqlite_api.dart';

import '../security/database_key.dart';
import 'local_database.dart';

/// Ciclo de vida de la base local cifrada: apertura con la clave del Keystore y borrado total (dispositivo revocado).
class DatabaseManager {
  DatabaseManager({
    required this.directory,
    required this._opener,
    required this._keys,
    this.fileName = 'invent_mobile.db',
  });

  final Future<String> Function() directory;
  final DatabaseOpener _opener;
  final DatabaseKeyProvider _keys;
  final String fileName;
  Database? _db;
  Future<Database>? _opening;

  Future<String> get path async => p.join(await directory(), fileName);

  /// Una sola conexión: las llamadas simultáneas mientras se abre esperan la MISMA apertura (antes, dos pantallas que
  /// leían a la vez podían abrir dos conexiones a la misma base).
  Future<Database> open() {
    final existing = _db;
    if (existing != null && existing.isOpen) {
      return Future.value(existing);
    }
    return _opening ??= _openOnce().whenComplete(() => _opening = null);
  }

  Future<Database> _openOnce() async {
    final file = await path;
    final key = await _keys.obtain(hasExistingDatabase: File(file).existsSync());
    return _db = await _opener.open(file, key: key);
  }

  /// Dispositivo revocado (diseño §10): cierra y elimina la BD local (incluidas las operaciones pendientes) y su clave.
  Future<void> wipe() async {
    await _db?.close();
    _db = null;
    final file = await path;
    for (final suffix in ['', '-journal', '-wal', '-shm']) {
      final f = File('$file$suffix');
      if (f.existsSync()) {
        f.deleteSync();
      }
    }
    await _keys.destroy();
  }

  Future<void> close() async {
    await _db?.close();
    _db = null;
  }
}
