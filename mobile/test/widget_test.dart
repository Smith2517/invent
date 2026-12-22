import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:invent_mobile/app.dart';
import 'package:invent_mobile/core/app_services.dart';
import 'package:invent_mobile/features/auth/app_controller.dart';
import 'package:invent_mobile/features/campaigns/campaigns_screen.dart';
import 'package:invent_mobile/shared/connectivity_service.dart';

import 'helpers.dart';

void main() {
  late TestStack s;
  late FakeConnectivityService net;
  late AppController controller;

  setUp(() {
    s = TestStack.create();
    net = FakeConnectivityService();
    controller = AppController(s.auth);
  });
  tearDown(() => s.dispose());

  Widget app() => InventApp(
        services: AppServices(config: testConfig, database: s.database, auth: s.auth, campaigns: s.campaigns, assets: s.assets,
            verifications: s.verifications, sync: s.sync, connectivity: net),
        controller: controller,
      );

  testWidgets('sin sesión: pantalla de login; credenciales erróneas muestran el mensaje del servidor', (t) async {
    s.server.on('POST', '/auth/login', (_) => FakeServer.error(401, 'INVALID_CREDENTIALS', 'Usuario o contraseña incorrectos.'));
    await t.runAsync(() => controller.start());
    await t.pumpWidget(app());
    expect(find.text('INVENT'), findsOneWidget);
    expect(find.byKey(const Key('institutional-logo')), findsOneWidget);
    await t.enterText(find.byKey(const Key('login-username')), 'ana');
    await t.enterText(find.byKey(const Key('login-password')), 'mala');
    await t.runAsync(() async {
      await t.tap(find.byKey(const Key('login-submit')));
      await Future<void>.delayed(const Duration(milliseconds: 300));
    });
    await t.pump();
    expect(find.text('Usuario o contraseña incorrectos.'), findsOneWidget);
  });

  testWidgets('sin conexión: el login se deshabilita y se avisa', (t) async {
    net.online = false;
    await t.runAsync(() => controller.start());
    await t.pumpWidget(app());
    expect(find.byKey(const Key('login-offline')), findsOneWidget);
    expect(t.widget<FilledButton>(find.byKey(const Key('login-submit'))).onPressed, isNull);
  });

  testWidgets('login correcto: Inicio, estado de conexión, plazo offline y campañas asignadas', (t) async {
    s.server.on('POST', '/auth/login', (_) => FakeServer.ok(sessionPayload()));
    s.server.on('GET', '/campaigns', (_) => FakeServer.ok({'campaigns': [
          {'id': 1, 'year': 2026, 'title': 'INVENTARIO 2026', 'status': 'OPEN', 'asset_count': 5, 'data_version': 'v1',
           'assignments': [{'scope_type': 'OFICINA', 'office': {'name': 'Gerencia'}}]},
        ]}));
    await t.runAsync(() => controller.start());
    await t.pumpWidget(app());
    await t.runAsync(() => controller.login('u7', 'clave'));
    // Rediseño: tras el login se abre Inicio (panel) con la navegación inferior
    for (var i = 0; i < 20 && find.text('Inventario EPS RIOJA').evaluate().isEmpty; i++) {
      await t.pump();
      await t.runAsync(() => Future<void>.delayed(const Duration(milliseconds: 100)));
    }
    expect(find.text('Inventario EPS RIOJA'), findsOneWidget);
    expect(find.byKey(const Key('header-user')), findsOneWidget);
    expect(find.text('Usuario 7'), findsOneWidget);
    expect(find.byKey(const Key('main-nav')), findsOneWidget);
    expect(find.byKey(const Key('connection-banner')), findsOneWidget);
    expect(find.textContaining('trabajo sin conexión: 7 d'), findsOneWidget);
    expect(find.byKey(const Key('dashboard-scan')), findsOneWidget);
    expect(find.text('Pendientes de sincronizar'), findsOneWidget);
    // El panel lee la base (FFI, E/S real): se espera y se desplaza hasta el estado vacío de campañas
    for (var i = 0; i < 30 && find.text('Aún no hay campañas descargadas').evaluate().isEmpty; i++) {
      await t.runAsync(() => Future<void>.delayed(const Duration(milliseconds: 50)));
      await t.pump();
      await t.drag(find.byKey(const Key('dashboard-list')), const Offset(0, -200));
      await t.pump();
    }
    expect(find.text('Aún no hay campañas descargadas'), findsOneWidget);
    // Pestaña Campañas: la campaña asignada en el servidor (la pantalla consulta la base por FFI: E/S real)
    await t.tap(find.descendant(of: find.byKey(const Key('main-nav')), matching: find.text('Campañas')));
    // La pestaña recarga al mostrarse (y ya cargó al iniciar): mientras recarga, la lista se sustituye por un indicador.
    // Se espera a que la pantalla quede estable: lista visible y sin indicador de carga en Campañas.
    // Hay dos cargas: la de inicio (la pestaña ya está construida en el IndexedStack) y la del cambio de pestaña; entre
    // ambas la lista aparece un instante. Se exige que quede estable en dos comprobaciones seguidas.
    await t.pump();   // procesa el cambio de pestaña (dispara la recarga) antes de empezar a esperar
    final cargando = find.descendant(of: find.byType(CampaignsScreen), matching: find.byType(CircularProgressIndicator));
    var estables = 0;
    for (var i = 0; i < 50 && estables < 2; i++) {
      await t.pump();
      await t.runAsync(() => Future<void>.delayed(const Duration(milliseconds: 100)));
      final lista = find.byKey(const Key('remote-campaign-1')).evaluate().isNotEmpty;
      estables = (lista && cargando.evaluate().isEmpty) ? estables + 1 : 0;
    }
    await t.pump();
    expect(find.byKey(const Key('remote-campaign-1')), findsOneWidget);
    expect(find.text('No descargada'), findsOneWidget, reason: 'la descarga se distingue del estado de la campaña');
    expect(find.text('Abierta'), findsOneWidget);
    // Deja terminar (en tiempo real) las cargas que dispara el cambio de pestaña: así no quedan temporizadores pendientes
    for (var i = 0; i < 10; i++) {
      await t.runAsync(() => Future<void>.delayed(const Duration(milliseconds: 50)));
      await t.pump(const Duration(milliseconds: 100));
    }
  });

  testWidgets('configuración incompleta: pantalla de error, no arranca', (t) async {
    await t.pumpWidget(const ConfigErrorApp(message: 'Falta INVENT_API_BASE_URL'));
    expect(find.text('Configuración incompleta'), findsOneWidget);
  });
}
