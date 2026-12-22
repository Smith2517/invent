import 'package:sqflite_sqlcipher/sqflite.dart' as cipher;
import 'package:sqflite_sqlcipher/sqlite_api.dart';

/// Esquema local y migraciones. `PRAGMA user_version` = cantidad de migraciones aplicadas; cada migración es una
/// lista de sentencias que se ejecutan en orden dentro de la transacción de apertura de sqflite.
/// Regla: NUNCA se edita una migración publicada; los cambios van en una nueva al final de la lista.
abstract final class LocalSchema {
  static const List<List<String>> migrations = [_v1, _v2, _v3, _v4];

  /// Edición de verificaciones pendientes (2026-11-11). Una verificación PENDIENTE que NUNCA se intentó enviar sólo
  /// existe en el teléfono: puede corregirse (contenido y fotos) antes de sincronizar. Desde que la sincronización
  /// empieza a enviarla (`send_started_at`), el servidor pudo recibirla: vuelve a ser inmutable, como siempre.
  ///  - send_started_at: primer intento de envío (no vuelve a quedar vacío). Las operaciones ya intentadas lo toman.
  ///  - La identidad y la base de la operación siguen siendo inmutables; sólo el `payload` de una no enviada cambia.
  ///  - Las fotos de una operación pendiente no enviada pueden reemplazarse (nunca salieron del teléfono).
  static const List<String> _v4 = [
    'ALTER TABLE sync_queue ADD COLUMN send_started_at TEXT',
    'UPDATE sync_queue SET send_started_at = updated_at WHERE attempts > 0 OR status <> \'PENDIENTE_SINCRONIZACION\'',
    'DROP TRIGGER trg_sync_queue_immutable',
    '''CREATE TRIGGER trg_sync_queue_immutable BEFORE UPDATE OF op_uuid, op_type, user_id, device_uuid, campaign_id,
         asset_id, base_verification_token, base_asset_updated_at, base_asset, created_at ON sync_queue
       BEGIN SELECT RAISE(ABORT, 'sync_queue: el contenido de una operación no se modifica'); END''',
    '''CREATE TRIGGER trg_sync_queue_payload BEFORE UPDATE OF payload ON sync_queue
       WHEN OLD.status <> 'PENDIENTE_SINCRONIZACION' OR OLD.send_started_at IS NOT NULL
       BEGIN SELECT RAISE(ABORT, 'sync_queue: una operación ya enviada no se modifica'); END''',
    '''CREATE TRIGGER trg_sync_queue_send_started BEFORE UPDATE OF send_started_at ON sync_queue
       WHEN OLD.send_started_at IS NOT NULL AND (NEW.send_started_at IS NULL OR NEW.send_started_at <> OLD.send_started_at)
       BEGIN SELECT RAISE(ABORT, 'sync_queue: el primer envío no se borra'); END''',
    'DROP TRIGGER trg_sync_photos_no_delete_pending',
    '''CREATE TRIGGER trg_sync_photos_no_delete_pending BEFORE DELETE ON sync_photos
       WHEN OLD.status = 'PENDIENTE' AND NOT EXISTS (SELECT 1 FROM sync_queue q WHERE q.op_uuid = OLD.op_uuid
         AND q.status = 'PENDIENTE_SINCRONIZACION' AND q.send_started_at IS NULL)
       BEGIN SELECT RAISE(ABORT, 'sync_photos: una foto pendiente no se puede borrar'); END''',
  ];

  /// Descarga exclusiva (2026-10-14): lo que el servidor deja de autorizar se retira de la copia local (bienes y
  /// verificaciones). Para que el HISTORIAL de operaciones siga mostrando qué bien era, cada operación guarda el código y
  /// la denominación del bien al registrarse (sólo de bienes que el propio usuario tuvo asignados). Se completa para las
  /// operaciones existentes con los bienes que todavía estén descargados.
  static const List<String> _v3 = [
    '''CREATE TABLE sync_labels (
         op_uuid TEXT PRIMARY KEY REFERENCES sync_queue (op_uuid),
         custom_code TEXT,
         type TEXT
       )''',
    '''INSERT INTO sync_labels (op_uuid, custom_code, type)
       SELECT q.op_uuid, a.custom_code, a.type FROM sync_queue q JOIN assets a ON a.campaign_id = q.campaign_id AND a.id = q.asset_id''',
  ];

  /// Fase 3: verificación offline.
  ///  - sync_queue.base_asset: valores físicos del bien al descargar (base para detectar conflictos campo a campo).
  ///  - sync_photos: evidencias (máx. 3 por operación) guardadas DENTRO de la base cifrada (BLOB), no como archivos
  ///    sueltos: así quedan protegidas por SQLCipher y se borran con ella si el dispositivo es revocado.
  static const List<String> _v2 = [
    'ALTER TABLE sync_queue ADD COLUMN base_asset TEXT',
    'DROP TRIGGER trg_sync_queue_immutable',
    '''CREATE TRIGGER trg_sync_queue_immutable BEFORE UPDATE OF op_uuid, op_type, user_id, device_uuid, campaign_id,
         asset_id, payload, base_verification_token, base_asset_updated_at, base_asset, created_at ON sync_queue
       BEGIN SELECT RAISE(ABORT, 'sync_queue: el contenido de una operación no se modifica'); END''',
    'CREATE INDEX ix_sync_queue_asset ON sync_queue (campaign_id, asset_id, status)',
    '''CREATE TABLE sync_photos (
         photo_uuid TEXT PRIMARY KEY,
         op_uuid TEXT NOT NULL REFERENCES sync_queue (op_uuid),
         mime TEXT NOT NULL CHECK (mime IN ('image/jpeg', 'image/png', 'image/webp')),
         bytes BLOB,
         size INTEGER NOT NULL,
         status TEXT NOT NULL DEFAULT 'PENDIENTE' CHECK (status IN ('PENDIENTE', 'SUBIDA', 'RECHAZADA')),
         attempts INTEGER NOT NULL DEFAULT 0,
         last_error TEXT,
         created_at TEXT NOT NULL,
         uploaded_at TEXT
       )''',
    'CREATE INDEX ix_sync_photos_op ON sync_photos (op_uuid, status)',
    // Máximo 3 evidencias por operación (también lo controla el servidor)
    '''CREATE TRIGGER trg_sync_photos_max BEFORE INSERT ON sync_photos
       WHEN (SELECT COUNT(*) FROM sync_photos WHERE op_uuid = NEW.op_uuid) >= 3
       BEGIN SELECT RAISE(ABORT, 'sync_photos: máximo 3 fotos por operación'); END''',
    '''CREATE TRIGGER trg_sync_photos_no_delete_pending BEFORE DELETE ON sync_photos
       WHEN OLD.status = 'PENDIENTE'
       BEGIN SELECT RAISE(ABORT, 'sync_photos: una foto pendiente no se puede borrar'); END''',
  ];

  static int get version => migrations.length;

  static const List<String> _v1 = [
    // Sesión (sin secretos: los tokens van en el almacén seguro). Una sola fila.
    '''CREATE TABLE session_info (
         id INTEGER PRIMARY KEY CHECK (id = 1),
         user_id INTEGER NOT NULL,
         username TEXT NOT NULL,
         full_name TEXT,
         role_name TEXT,
         permissions TEXT NOT NULL,
         capabilities TEXT NOT NULL,
         device_uuid TEXT NOT NULL,
         device_id INTEGER,
         last_online_auth_at TEXT NOT NULL,
         offline_valid_until TEXT NOT NULL,
         server_offset_ms INTEGER NOT NULL,
         elapsed_realtime_ms INTEGER,
         boot_count INTEGER,
         max_seen_server_time TEXT,
         updated_at TEXT NOT NULL
       )''',
    '''CREATE TABLE campaigns (
         id INTEGER PRIMARY KEY,
         owner_user_id INTEGER NOT NULL,
         year INTEGER NOT NULL,
         title TEXT NOT NULL,
         description TEXT,
         start_date TEXT,
         end_date TEXT,
         status TEXT NOT NULL,
         assignments TEXT NOT NULL,
         data_version TEXT NOT NULL,
         asset_total INTEGER NOT NULL,
         generated_at TEXT NOT NULL,
         downloaded_at TEXT NOT NULL
       )''',
    // Bienes del alcance descargado: sólo campos físicos (sin datos administrativos).
    '''CREATE TABLE assets (
         campaign_id INTEGER NOT NULL REFERENCES campaigns(id) ON DELETE CASCADE,
         id INTEGER NOT NULL,
         custom_code TEXT,
         type TEXT,
         category_id INTEGER,
         brand TEXT,
         model TEXT,
         serial_number TEXT,
         characteristics TEXT,
         office_id INTEGER,
         location_id INTEGER,
         responsible_id INTEGER,
         asset_status TEXT,
         condition_reason_id INTEGER,
         operational_status TEXT,
         entry_date TEXT,
         server_updated_at TEXT,
         PRIMARY KEY (campaign_id, id)
       )''',
    'CREATE UNIQUE INDEX ux_assets_code ON assets (campaign_id, custom_code)',
    'CREATE INDEX ix_assets_office ON assets (campaign_id, office_id)',
    // Verificación vigente en el servidor al descargar (base para detectar conflictos en la Fase 3).
    '''CREATE TABLE verifications_server (
         campaign_id INTEGER NOT NULL,
         asset_id INTEGER NOT NULL,
         found INTEGER NOT NULL,
         asset_status TEXT,
         verified_at TEXT,
         verified_by_name TEXT,
         verification_token TEXT NOT NULL,
         PRIMARY KEY (campaign_id, asset_id),
         FOREIGN KEY (campaign_id, asset_id) REFERENCES assets (campaign_id, id) ON DELETE CASCADE
       )''',
    // Catálogos (sólo registros activos, tal como los envía el servidor).
    'CREATE TABLE cat_offices (id INTEGER PRIMARY KEY, code TEXT, name TEXT NOT NULL)',
    'CREATE TABLE cat_locations (id INTEGER PRIMARY KEY, code TEXT, name TEXT NOT NULL, office_id INTEGER)',
    'CREATE TABLE cat_categories (id INTEGER PRIMARY KEY, code TEXT, name TEXT NOT NULL)',
    'CREATE TABLE cat_responsibles (id INTEGER PRIMARY KEY, name TEXT NOT NULL, office_id INTEGER)',
    'CREATE TABLE cat_discharge_reasons (id INTEGER PRIMARY KEY, code TEXT, name TEXT NOT NULL)',
    '''CREATE TABLE cat_conditions (
         value TEXT PRIMARY KEY,
         label TEXT NOT NULL,
         requires_reason INTEGER NOT NULL,
         sort INTEGER NOT NULL
       )''',
    // Cola de sincronización. Sin FK a campaigns/assets: debe sobrevivir a una nueva descarga.
    '''CREATE TABLE sync_queue (
         id INTEGER PRIMARY KEY AUTOINCREMENT,
         op_uuid TEXT NOT NULL UNIQUE,
         op_type TEXT NOT NULL CHECK (op_type IN ('VERIFY', 'PRINT_EVENT')),
         user_id INTEGER NOT NULL,
         device_uuid TEXT NOT NULL,
         campaign_id INTEGER NOT NULL,
         asset_id INTEGER NOT NULL,
         payload TEXT NOT NULL,
         base_verification_token TEXT,
         base_asset_updated_at TEXT,
         status TEXT NOT NULL DEFAULT 'PENDIENTE_SINCRONIZACION'
           CHECK (status IN ('PENDIENTE_SINCRONIZACION', 'SINCRONIZADA', 'CONFLICTO', 'RECHAZADA')),
         attempts INTEGER NOT NULL DEFAULT 0,
         next_retry_at TEXT,
         last_error TEXT,
         server_result TEXT,
         created_at TEXT NOT NULL,
         updated_at TEXT NOT NULL,
         synced_at TEXT
       )''',
    'CREATE INDEX ix_sync_queue_status ON sync_queue (status, id)',
    // Una operación pendiente no se borra (diseño §5).
    '''CREATE TRIGGER trg_sync_queue_no_delete_pending BEFORE DELETE ON sync_queue
       WHEN OLD.status = 'PENDIENTE_SINCRONIZACION'
       BEGIN SELECT RAISE(ABORT, 'sync_queue: una operación pendiente no se puede borrar'); END''',
    // Sólo una PENDIENTE cambia de estado; SINCRONIZADA, CONFLICTO y RECHAZADA son definitivos.
    '''CREATE TRIGGER trg_sync_queue_final_status BEFORE UPDATE OF status ON sync_queue
       WHEN OLD.status <> 'PENDIENTE_SINCRONIZACION' AND NEW.status <> OLD.status
       BEGIN SELECT RAISE(ABORT, 'sync_queue: el estado es definitivo'); END''',
    // Lo que se envió no se reescribe: un reenvío usa el mismo op_uuid y el mismo contenido.
    '''CREATE TRIGGER trg_sync_queue_immutable BEFORE UPDATE OF op_uuid, op_type, user_id, device_uuid, campaign_id,
         asset_id, payload, base_verification_token, base_asset_updated_at, created_at ON sync_queue
       BEGIN SELECT RAISE(ABORT, 'sync_queue: el contenido de una operación no se modifica'); END''',
  ];

  static Future<void> configure(Database db) => db.execute('PRAGMA foreign_keys = ON');

  static Future<void> create(Database db, int version) => upgrade(db, 0, version);

  static Future<void> upgrade(Database db, int from, int to) async {
    for (var v = from; v < to; v++) {
      for (final sql in migrations[v]) {
        await db.execute(sql);
      }
    }
  }
}

/// Abre la base local. En el teléfono, [SqlCipherDatabaseOpener]; en las pruebas de host, un abridor sin cifrado
/// (sqflite_common_ffi), porque SQLCipher sólo existe en el dispositivo.
abstract class DatabaseOpener {
  Future<Database> open(String path, {required String key});
}

class SqlCipherDatabaseOpener implements DatabaseOpener {
  @override
  Future<Database> open(String path, {required String key}) async {
    final db = await cipher.openDatabase(
      path,
      password: key,
      version: LocalSchema.version,
      onConfigure: LocalSchema.configure,
      onCreate: LocalSchema.create,
      onUpgrade: LocalSchema.upgrade,
      onDowngrade: (_, from, to) => throw StateError('La base local ($from) es más nueva que la app ($to).'),
    );
    // Comprobación explícita: si SQLCipher no estuviera activo, `cipher_version` vendría vacío.
    final rows = await db.rawQuery('PRAGMA cipher_version');
    final version = rows.isEmpty ? null : rows.first.values.first;
    if (version == null || '$version'.isEmpty) {
      await db.close();
      throw StateError('SQLCipher no está activo: la base local no estaría cifrada.');
    }
    return db;
  }
}
