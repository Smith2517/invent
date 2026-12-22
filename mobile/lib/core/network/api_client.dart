import 'dart:async';
import 'dart:convert';
import 'dart:io';

import 'package:http/http.dart' as http;

import '../config/app_config.dart';
import 'api_exception.dart';

/// Cliente HTTP de la API móvil (`/api/mobile/*`). Sólo habla con la API REST de INVENT: nunca con MySQL.
/// Devuelve el `data` de `{success:true, data}` o lanza [ApiException]. No registra cabeceras ni cuerpos
/// (contienen tokens y contraseñas).
class ApiClient {
  ApiClient({
    required this.config,
    http.Client? httpClient,
    this.timeout = const Duration(seconds: 30),
  }) : _http = httpClient ?? http.Client();

  final AppConfig config;
  final http.Client _http;
  final Duration timeout;

  Future<Map<String, dynamic>> get(String path, {Map<String, String>? query, String? accessToken}) =>
      _send('GET', path, query: query, accessToken: accessToken);

  Future<Map<String, dynamic>> post(String path, {Map<String, Object?>? body, String? accessToken}) =>
      _send('POST', path, body: body ?? const {}, accessToken: accessToken);

  Future<Map<String, dynamic>> _send(
    String method,
    String path, {
    Map<String, String>? query,
    Map<String, Object?>? body,
    String? accessToken,
  }) async {
    final request = http.Request(method, config.endpoint(path, query))
      ..headers['Accept'] = 'application/json'
      ..headers['User-Agent'] = 'INVENT-Mobile/${config.appVersion}';
    if (accessToken != null) {
      request.headers['Authorization'] = 'Bearer $accessToken';
    }
    if (body != null) {
      request.headers['Content-Type'] = 'application/json; charset=utf-8';
      request.body = jsonEncode(body);
    }

    final http.Response response;
    try {
      response = await http.Response.fromStream(await _http.send(request).timeout(timeout)).timeout(timeout);
    } on TimeoutException {
      throw const ApiException(null, ApiException.timeout, 'El servidor no respondió a tiempo.');
    } on SocketException {
      throw const ApiException(null, ApiException.network, 'Sin conexión con el servidor.');
    } on http.ClientException {
      throw const ApiException(null, ApiException.network, 'Sin conexión con el servidor.');
    }

    Object? decoded;
    try {
      decoded = jsonDecode(utf8.decode(response.bodyBytes));
    } on FormatException {
      decoded = null;
    }
    if (decoded is! Map<String, dynamic> || decoded['success'] is! bool) {
      throw ApiException(response.statusCode, ApiException.badResponse,
          'Respuesta inesperada del servidor (HTTP ${response.statusCode}).');
    }
    if (decoded['success'] == true && response.statusCode >= 200 && response.statusCode < 300) {
      final data = decoded['data'];
      return data is Map<String, dynamic> ? data : <String, dynamic>{};
    }
    throw ApiException(
      response.statusCode,
      decoded['error_code'] is String ? decoded['error_code'] as String : 'HTTP_${response.statusCode}',
      decoded['message'] is String ? decoded['message'] as String : 'Error del servidor.',
    );
  }

  void close() => _http.close();
}
