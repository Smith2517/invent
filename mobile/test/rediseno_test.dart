import 'dart:typed_data';

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:invent_mobile/app.dart';
import 'package:invent_mobile/core/app_services.dart';
import 'package:invent_mobile/core/theme/app_theme.dart';
import 'package:invent_mobile/features/assets/asset_repository.dart';
import 'package:invent_mobile/features/assets/scan_flow.dart';
import 'package:invent_mobile/features/auth/app_controller.dart';
import 'package:invent_mobile/features/campaigns/campaign_card.dart';
import 'package:invent_mobile/features/sync/operations_screen.dart';
import 'package:invent_mobile/features/verification/verification_repository.dart';
import 'package:invent_mobile/features/verification/verify_screen.dart';
import 'package:invent_mobile/shared/connectivity_service.dart';
import 'package:invent_mobile/shared/ui/components.dart';

import 'helpers.dart';

/// PNG válido de 1×1 (miniaturas de evidencia).
final Uint8List png = Uint8List.fromList(const [
  0x89, 0x50, 0x4E, 0x47, 0x0D, 0x0A, 0x1A, 0x0A, 0x00, 0x00, 0x00, 0x0D, 0x49, 0x48, 0x44, 0x52, 0x00, 0x00, 0x00, 0x01, 0x00, 0x00, 0x00, 0x01,
  0x08, 0x06, 0x00, 0x00, 0x00, 0x1F, 0x15, 0xC4, 0x89, 0x00, 0x00, 0x00, 0x0D, 0x49, 0x44, 0x41, 0x54, 0x78, 0x9C, 0x63, 0xF8, 0xCF, 0xC0, 0xF0,
  0x1F, 0x00, 0x05, 0x00, 0x01, 0xFF, 0x89, 0x99, 0x3D, 0x1D, 0x00, 0x00, 0x00, 0x00, 0x49, 0x45, 0x4E, 0x44, 0xAE, 0x42, 0x60, 0x82,
]);

void main() {
  late TestStack s;
  late AppController controller;
  late FakeConnectivityService net;

  setUp(() {
    s = TestStack.create();
    controller = AppController(s.auth);
    net = FakeConnectivityService(online: false);
  });
  tearDown(() => s.dispose());

  AppServices services() => AppServices(config: testConfig, database: s.database, auth: s.auth, campaigns: s.campaigns, assets: s.assets,
      verifications: s.verifications, sync: s.sync, connectivity: net);
  Widget wrap(Widget child) => AppScope(services: services(), child: MaterialApp(theme: AppTheme.light(), home: child));

  Future<void> settle(WidgetTester t, bool Function() done) async {
    for (var i = 0; i < 40 && !done(); i++) {
      await t.pump();
      await t.runAsync(() => Future<void>.delayed(const Duration(milliseconds: 50)));
    }
    await t.pump();
  }

  Future<void> ready(WidgetTester t) => t.runAsync(() async {
        s.server.on('POST', '/auth/login', (_) => FakeServer.ok(sessionPayload()));
        await controller.login('u7', 'clave');
        serveDownload(s.server);
        await s.campaigns.download(1);
      });

  group('Componentes', () {
    testWidgets('StatusBadge: icono y texto (no sólo color)', (t) async {
      await t.pumpWidget(MaterialApp(home: const Scaffold(body: StatusBadge(label: 'En conflicto', tone: AppTone.warning, icon: Icons.warning_amber_rounded))));
      expect(find.text('En conflicto'), findsOneWidget);
      expect(find.byIcon(Icons.warning_amber_rounded), findsOneWidget);
    });

    testWidgets('CampaignCard: estado de la campaña y estado de la descarga se muestran por separado', (t) async {
      await t.pumpWidget(MaterialApp(
        theme: AppTheme.light(),
        home: const Scaffold(
          body: CampaignCard(year: 2026, title: 'INVENTARIO', status: 'CLOSED', scope: 'Oficina X', download: DownloadState.notDownloaded, assetCount: 3),
        ),
      ));
      expect(find.text('Cerrada'), findsOneWidget);
      expect(find.text('No descargada'), findsOneWidget);
      expect(find.text('3 bienes'), findsOneWidget);
    });

    testWidgets('EmptyState y NoticeCard', (t) async {
      await t.pumpWidget(MaterialApp(
        home: const Scaffold(
          body: Column(children: [
            EmptyState(icon: Icons.inbox_outlined, title: 'Sin datos', message: 'Nada que mostrar'),
            NoticeCard(tone: AppTone.danger, message: 'Error del servidor'),
          ]),
        ),
      ));
      expect(find.text('Sin datos'), findsOneWidget);
      expect(find.text('Nada que mostrar'), findsOneWidget);
      expect(find.text('Error del servidor'), findsOneWidget);
      expect(find.byIcon(Icons.error_outline), findsOneWidget);
    });
  });

  group('Navegación', () {
    testWidgets('Inicio → Operaciones → Perfil por la barra inferior; Escanear sin campañas explica qué hacer', (t) async {
      await t.runAsync(() async {
        s.server.on('POST', '/auth/login', (_) => FakeServer.ok(sessionPayload()));
        await controller.login('u7', 'clave');
      });
      await t.pumpWidget(InventApp(services: services(), controller: controller));
      await settle(t, () => find.text('Inventario EPS RIOJA').evaluate().isNotEmpty);
      final nav = find.byKey(const Key('main-nav'));
      expect(nav, findsOneWidget);
      for (final label in ['Inicio', 'Campañas', 'Escanear', 'Operaciones', 'Perfil']) {
        expect(find.descendant(of: nav, matching: find.text(label)), findsOneWidget, reason: label);
      }

      await t.tap(find.descendant(of: nav, matching: find.text('Operaciones')));
      await settle(t, () => find.text('No hay operaciones registradas.').evaluate().isNotEmpty);
      expect(find.text('No hay operaciones registradas.'), findsOneWidget);

      await t.tap(find.descendant(of: nav, matching: find.text('Perfil')));
      await settle(t, () => find.byKey(const Key('logout')).evaluate().isNotEmpty);
      expect(find.text('Usuario 7'), findsWidgets);
      expect(find.text('Inventariador'), findsOneWidget);
      expect(find.text('Registrar verificaciones'), findsOneWidget);
      expect(find.byKey(const Key('logout')), findsOneWidget);

      await t.tap(find.descendant(of: nav, matching: find.text('Escanear')));
      await settle(t, () => find.text('Primero descargue una campaña').evaluate().isNotEmpty);
      expect(find.text('Primero descargue una campaña'), findsOneWidget);
      for (var i = 0; i < 10; i++) {
        await t.runAsync(() => Future<void>.delayed(const Duration(milliseconds: 30)));
        await t.pump(const Duration(milliseconds: 100));
      }
    });

    testWidgets('Perfil: cerrar sesión pide confirmación, informa las pendientes y las conserva', (t) async {
      await ready(t);
      await t.runAsync(() => s.verifications.save(1, 102, const VerificationDraft(found: true)));
      await t.pumpWidget(InventApp(services: services(), controller: controller));
      await settle(t, () => find.text('Inventario EPS RIOJA').evaluate().isNotEmpty);
      await t.tap(find.descendant(of: find.byKey(const Key('main-nav')), matching: find.text('Perfil')));
      await settle(t, () => find.byKey(const Key('logout')).evaluate().isNotEmpty);
      await t.ensureVisible(find.byKey(const Key('logout')));
      await t.tap(find.byKey(const Key('logout')));
      await settle(t, () => find.textContaining('1 operación(es) pendiente(s)').evaluate().isNotEmpty);
      expect(find.textContaining('1 operación(es) pendiente(s)'), findsOneWidget);
      await t.tap(find.text('Cancelar'));
      await settle(t, () => find.text('Cancelar').evaluate().isEmpty);
      expect(controller.stage, AppStage.signedIn, reason: 'cancelar no cierra la sesión');
      await t.tap(find.byKey(const Key('logout')));
      await settle(t, () => find.byKey(const Key('logout-confirm')).evaluate().isNotEmpty);
      await t.tap(find.byKey(const Key('logout-confirm')));
      await settle(t, () => find.byKey(const Key('login-username')).evaluate().isNotEmpty);
      expect(find.byKey(const Key('login-username')), findsOneWidget);
      final ops = await t.runAsync(() async => (await s.database.open()).query('sync_queue'));
      expect(ops!.single['status'], 'PENDIENTE_SINCRONIZACION', reason: 'la operación pendiente se conserva');
      for (var i = 0; i < 10; i++) {
        await t.runAsync(() => Future<void>.delayed(const Duration(milliseconds: 30)));
        await t.pump(const Duration(milliseconds: 100));
      }
    });
  });

  group('Escáner y resultados', () {
    testWidgets('resultado de un código no descargado: cada causa con su título', (t) async {
      for (final (status, title) in [
        ('NOT_FOUND', 'Código inexistente'),
        ('OUT_OF_SCOPE', 'Fuera de su asignación'),
        ('IN_SCOPE', 'Bien no descargado'),
        ('DISCHARGED', 'Bien dado de baja'),
        (null, 'No está en los datos descargados'),
      ]) {
        await t.pumpWidget(MaterialApp(
          theme: AppTheme.light(),
          home: Builder(builder: (context) => Scaffold(body: TextButton(onPressed: () => showScanResult(context, NotDownloaded('X1', status)), child: const Text('abrir')))),
        ));
        await t.tap(find.text('abrir'));
        await t.pumpAndSettle();
        expect(find.text(title), findsOneWidget, reason: '$status');
        if (status == null) {
          expect(find.textContaining('no se declara inexistente'), findsOneWidget);
        }
        await t.tap(find.byKey(const Key('scan-result-close')));
        await t.pumpAndSettle();
      }
    });
  });

  group('Formulario y evidencias', () {
    testWidgets('miniaturas: contador, retirar una foto y límite de tres', (t) async {
      await ready(t);
      final asset = (await t.runAsync(() => s.assets.detail(1, 102)))!;
      await t.pumpWidget(wrap(VerifyScreen(campaignId: 1, asset: asset, picker: () async => PhotoInput(png, 'image/png'))));
      await settle(t, () => find.text('BUEN ESTADO').evaluate().isNotEmpty);
      expect(find.text('Fotos de evidencia: 0/3'), findsOneWidget);
      for (var i = 0; i < 3; i++) {
        await t.ensureVisible(find.byKey(const Key('add-photo')));
        await t.tap(find.byKey(const Key('add-photo')));
        await t.pumpAndSettle();
      }
      expect(find.text('Fotos de evidencia: 3/3'), findsOneWidget);
      expect(find.byKey(const Key('add-photo')), findsNothing, reason: 'al llegar a 3 no se puede agregar otra');
      expect(find.text('Límite de 3 fotografías alcanzado.'), findsOneWidget);
      await t.ensureVisible(find.byKey(const Key('remove-photo-1')));
      await t.tap(find.byKey(const Key('remove-photo-1')));
      await t.pumpAndSettle();
      expect(find.text('Fotos de evidencia: 2/3'), findsOneWidget);
      expect(find.byKey(const Key('add-photo')), findsOneWidget);
    });

    testWidgets('operaciones: el detalle muestra el motivo y el identificador', (t) async {
      await ready(t);
      await t.runAsync(() async {
        await s.verifications.save(1, 102, const VerificationDraft(found: true, observations: 'Rayado'));
        s.server.on('POST', '/sync/operations', (r) => FakeServer.ok({'results': [
              {'op_uuid': sentOpsOf(r)[0], 'result': 'REJECTED', 'error_code': 'CAMPAIGN_NOT_ASSIGNED', 'message': 'revocada'},
            ]}));
        await s.sync.run();
      });
      await t.pumpWidget(wrap(OperationsScreen(controller: controller)));
      await settle(t, () => find.text('Rechazada').evaluate().isNotEmpty);
      await t.tap(find.text('COD102'));
      await t.pumpAndSettle();
      expect(find.text('Motivo del rechazo'), findsOneWidget);
      expect(find.text('Rayado'), findsOneWidget);
      expect(find.text('Identificador'), findsOneWidget);
    });
  });
}
