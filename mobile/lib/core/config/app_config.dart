/// Configuración por entorno. NO hay URL de producción fija en el código: se inyecta al compilar con
///   flutter run --dart-define-from-file=env/dev.json
/// (ver env/ejemplo.json). Sin `INVENT_API_BASE_URL` la app muestra un error de configuración y no arranca.
class AppConfig {
  const AppConfig._({
    required this.apiBaseUrl,
    required this.environment,
    required this.appVersion,
  });

  /// Raíz de INVENT, p. ej. `https://inventario.example/invent` (la API móvil cuelga de `/api/mobile`).
  final Uri apiBaseUrl;
  final String environment;
  final String appVersion;

  static const String _baseUrl = String.fromEnvironment('INVENT_API_BASE_URL');
  static const bool _allowHttp = bool.fromEnvironment('INVENT_ALLOW_HTTP');
  static const String _environment = String.fromEnvironment('INVENT_ENV', defaultValue: 'dev');
  static const String _appVersion = String.fromEnvironment('INVENT_APP_VERSION', defaultValue: '1.0.0');

  /// Lee los valores de `--dart-define`. Lanza [ConfigException] si faltan o no son válidos.
  static AppConfig fromEnvironment() => parse(
        baseUrl: _baseUrl,
        allowHttp: _allowHttp,
        environment: _environment,
        appVersion: _appVersion,
      );

  /// HTTPS obligatorio. HTTP sólo con `INVENT_ALLOW_HTTP=true` y nunca con `INVENT_ENV=prod`
  /// (además, el manifiesto principal de Android prohíbe el tráfico en claro; sólo el de depuración lo permite).
  static AppConfig parse({
    required String baseUrl,
    bool allowHttp = false,
    String environment = 'dev',
    String appVersion = '1.0.0',
  }) {
    final raw = baseUrl.trim();
    if (raw.isEmpty) {
      throw const ConfigException('Falta INVENT_API_BASE_URL (use --dart-define-from-file=env/<entorno>.json).');
    }
    final uri = Uri.tryParse(raw);
    if (uri == null || !uri.hasScheme || uri.host.isEmpty || uri.hasQuery || uri.hasFragment) {
      throw const ConfigException('INVENT_API_BASE_URL no es una URL válida.');
    }
    if (uri.scheme != 'https') {
      if (uri.scheme != 'http') {
        throw const ConfigException('INVENT_API_BASE_URL debe usar https.');
      }
      if (!allowHttp || environment == 'prod') {
        throw const ConfigException('HTTP sin cifrar no está permitido: use https (o INVENT_ALLOW_HTTP=true sólo en desarrollo).');
      }
    }
    final path = uri.path.endsWith('/') ? uri.path.substring(0, uri.path.length - 1) : uri.path;
    return AppConfig._(
      apiBaseUrl: uri.replace(path: path),
      environment: environment,
      appVersion: appVersion,
    );
  }

  /// URL de un endpoint móvil: `endpoint('/auth/login')` → `<base>/api/mobile/auth/login`.
  Uri endpoint(String path, [Map<String, String>? query]) => apiBaseUrl.replace(
        path: '${apiBaseUrl.path}/api/mobile$path',
        queryParameters: (query == null || query.isEmpty) ? null : query,
      );
}

class ConfigException implements Exception {
  const ConfigException(this.message);
  final String message;

  @override
  String toString() => message;
}
