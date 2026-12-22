/// Error de la API móvil con el formato uniforme `{success:false, error_code, message}`.
/// [statusCode] es null cuando no hubo respuesta (sin red, tiempo agotado).
/// Nunca contiene tokens ni contraseñas.
class ApiException implements Exception {
  const ApiException(this.statusCode, this.errorCode, this.message);

  final int? statusCode;
  final String errorCode;
  final String message;

  static const String network = 'NETWORK_ERROR';
  static const String timeout = 'TIMEOUT';
  static const String badResponse = 'BAD_RESPONSE';

  bool get isNetwork => statusCode == null;

  /// Sesión terminada en el servidor: hay que volver a iniciar sesión (los datos locales se conservan).
  static const Set<String> sessionEndedCodes = {
    'TOKEN_MISSING',
    'TOKEN_INVALID',
    'TOKEN_REVOKED',
    'TOKEN_REUSED',
    'USER_DISABLED',
  };

  bool get isDeviceRevoked => errorCode == 'DEVICE_REVOKED';
  bool get isAccessExpired => statusCode == 401 && errorCode == 'TOKEN_EXPIRED';

  @override
  String toString() => 'ApiException($statusCode, $errorCode)';
}

/// La sesión terminó (renovación vencida, revocada o usuario deshabilitado). Los datos locales se conservan.
class SessionEndedException implements Exception {
  const SessionEndedException(this.errorCode, this.message);
  final String errorCode;
  final String message;

  @override
  String toString() => 'SessionEndedException($errorCode)';
}

/// El servidor informó que el dispositivo está revocado: la app se bloquea y borra la BD local y su clave.
class DeviceRevokedException implements Exception {
  const DeviceRevokedException();

  @override
  String toString() => 'DeviceRevokedException';
}
