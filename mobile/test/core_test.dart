import 'dart:convert';

import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:invent_mobile/core/config/app_config.dart';
import 'package:invent_mobile/core/network/api_client.dart';
import 'package:invent_mobile/core/network/api_exception.dart';
import 'package:invent_mobile/core/security/database_key.dart';
import 'package:invent_mobile/core/security/device_clock.dart';
import 'package:invent_mobile/core/security/offline_policy.dart';
import 'package:invent_mobile/core/security/secure_store.dart';

import 'helpers.dart';

void main() {
  group('AppConfig (configuración por entorno)', () {
    test('sin URL no arranca', () {
      expect(() => AppConfig.parse(baseUrl: ''), throwsA(isA<ConfigException>()));
    });
    test('https se acepta y se normaliza la barra final', () {
      final c = AppConfig.parse(baseUrl: 'https://srv.local/invent/');
      expect(c.endpoint('/auth/login').toString(), 'https://srv.local/invent/api/mobile/auth/login');
      expect(c.endpoint('/campaigns/1/download', {'page': '2'}).toString(),
          'https://srv.local/invent/api/mobile/campaigns/1/download?page=2');
    });
    test('http sólo con INVENT_ALLOW_HTTP y nunca en prod', () {
      expect(() => AppConfig.parse(baseUrl: 'http://192.168.0.10/invent'), throwsA(isA<ConfigException>()));
      expect(AppConfig.parse(baseUrl: 'http://192.168.0.10/invent', allowHttp: true).apiBaseUrl.scheme, 'http');
      expect(() => AppConfig.parse(baseUrl: 'http://x/invent', allowHttp: true, environment: 'prod'),
          throwsA(isA<ConfigException>()));
    });
    test('URL inválida, con consulta u otro esquema', () {
      for (final u in ['srv.local', 'https://srv/invent?x=1', 'ftp://srv/invent']) {
        expect(() => AppConfig.parse(baseUrl: u), throwsA(isA<ConfigException>()), reason: u);
      }
    });
  });

  group('ApiClient (formato uniforme)', () {
    ApiClient client(http.Response Function(http.Request) h) =>
        ApiClient(config: testConfig, httpClient: MockClient((r) async => h(r)));

    test('éxito: devuelve data y envía Bearer, JSON y User-Agent', () async {
      late http.Request seen;
      final data = await client((r) {
        seen = r;
        return FakeServer.ok({'x': 1});
      }).post('/auth/logout', body: {'a': 'ñ'}, accessToken: 'inv_at_t');
      expect(data, {'x': 1});
      expect(seen.headers['Authorization'], 'Bearer inv_at_t');
      expect(seen.headers['Content-Type'], startsWith('application/json'));
      expect(seen.headers['User-Agent'], 'INVENT-Mobile/1.0.0');
      expect(jsonDecode(seen.body), {'a': 'ñ'});
    });
    test('error: ApiException con estado, código y mensaje', () async {
      final f = client((_) => FakeServer.error(403, 'CAMPAIGN_NOT_ASSIGNED', 'No asignada'));
      await expectLater(
          f.get('/campaigns/1/download'),
          throwsA(isA<ApiException>()
              .having((e) => e.statusCode, 'status', 403)
              .having((e) => e.errorCode, 'code', 'CAMPAIGN_NOT_ASSIGNED')
              .having((e) => e.message, 'msg', 'No asignada')));
    });
    test('respuesta no JSON (p. ej. página HTML de un proxy) → BAD_RESPONSE', () async {
      await expectLater(client((_) => http.Response('<html>', 502)).get('/me'),
          throwsA(isA<ApiException>().having((e) => e.errorCode, 'code', ApiException.badResponse)));
    });
    test('sin red → NETWORK_ERROR sin código HTTP', () async {
      final f = ApiClient(config: testConfig, httpClient: MockClient((_) async => throw http.ClientException('x')));
      await expectLater(f.get('/me'), throwsA(isA<ApiException>().having((e) => e.isNetwork, 'red', true)));
    });
    test('la descripción del error no incluye tokens', () {
      expect(const ApiException(401, 'TOKEN_INVALID', 'x').toString(), 'ApiException(401, TOKEN_INVALID)');
    });
  });

  group('Clave de la base local', () {
    test('se genera una vez (64 hex) y se reutiliza', () async {
      final store = MemorySecureStore();
      final keys = DatabaseKeyProvider(store);
      final k1 = await keys.obtain(hasExistingDatabase: false);
      expect(k1, matches(RegExp(r'^[0-9a-f]{64}$')));
      expect(await keys.obtain(hasExistingDatabase: true), k1);
    });
    test('si existe la base pero falta la clave NO se inventa otra', () async {
      expect(() => DatabaseKeyProvider(MemorySecureStore()).obtain(hasExistingDatabase: true),
          throwsA(isA<DatabaseKeyMissingException>()));
    });
  });

  group('Plazo offline de 7 días', () {
    final auth = DateTime.utc(2026, 10, 9, 15);
    OnlineAnchor anchor({DateTime? maxSeen}) => OnlineAnchor(
          serverTime: auth,
          offlineValidUntil: auth.add(const Duration(days: 7)),
          serverOffsetMs: 0,
          elapsedRealtimeMs: 1000,
          bootCount: 5,
          maxSeenServerTime: maxSeen,
        );
    const policy = OfflinePolicy();

    test('dentro del plazo', () {
      final s = policy.evaluate(anchor(), ClockReading(wallClock: auth.add(const Duration(days: 6)), elapsedRealtimeMs: 1000 + 6 * 86400000, bootCount: 5));
      expect(s.expired, isFalse);
      expect(s.remaining, const Duration(days: 1));
    });
    test('vencido a los 7 días', () {
      final s = policy.evaluate(anchor(), ClockReading(wallClock: auth.add(const Duration(days: 7)), bootCount: 5, elapsedRealtimeMs: 1000 + 7 * 86400000));
      expect(s.expired, isTrue);
    });
    test('atrasar el reloj del teléfono no alarga el plazo (mismo arranque: manda el tiempo monotónico)', () {
      final s = policy.evaluate(anchor(), ClockReading(wallClock: auth, elapsedRealtimeMs: 1000 + 8 * 86400000, bootCount: 5));
      expect(s.expired, isTrue);
    });
    test('tras reiniciar, la mayor hora ya vista impide retroceder', () {
      final s = policy.evaluate(anchor(maxSeen: auth.add(const Duration(days: 7, hours: 1))),
          ClockReading(wallClock: auth.add(const Duration(days: 1)), elapsedRealtimeMs: 50, bootCount: 6));
      expect(s.expired, isTrue);
    });
    test('el reloj del teléfono tampoco puede quedar antes de la última autenticación', () {
      final s = policy.evaluate(anchor(), ClockReading(wallClock: auth.subtract(const Duration(days: 30)), bootCount: 6));
      expect(s.estimatedServerNow, auth);
    });
  });
}
