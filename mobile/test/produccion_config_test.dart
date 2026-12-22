import 'dart:convert';
import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:invent_mobile/core/config/app_config.dart';

/// Configuración de PRODUCCIÓN (env/produccion.json, despliegue en Hostinger 2026-10-15): dominio definitivo por HTTPS,
/// sin localhost, IP de pruebas ni puertos locales, y sin HTTP permitido.
void main() {
  final json = jsonDecode(File('env/produccion.json').readAsStringSync()) as Map<String, dynamic>;

  test('env/produccion.json apunta al dominio definitivo por HTTPS y sin HTTP permitido', () {
    expect(json['INVENT_ENV'], 'prod');
    expect(json['INVENT_ALLOW_HTTP'], 'false');
    final config = AppConfig.parse(
      baseUrl: json['INVENT_API_BASE_URL'] as String,
      allowHttp: json['INVENT_ALLOW_HTTP'] == 'true',
      environment: json['INVENT_ENV'] as String,
    );
    expect(config.endpoint('/auth/login').toString(), 'https://inventario.epsrioja.com.pe/api/mobile/auth/login');
    final url = json['INVENT_API_BASE_URL'] as String;
    expect(Uri.parse(url).path, isEmpty, reason: 'la aplicación está en la raíz del dominio (sin /invent)');
    for (final prohibido in ['localhost', '127.0.0.1', '192.168.', ':8080', ':8099']) {
      expect(url.contains(prohibido), isFalse, reason: 'la URL de producción no debe contener $prohibido');
    }
  });

  test('en producción una URL HTTP se rechaza aunque se pida permitirla', () {
    expect(() => AppConfig.parse(baseUrl: 'http://inventario.epsrioja.com.pe', allowHttp: true, environment: 'prod'), throwsA(isA<ConfigException>()));
  });
}
