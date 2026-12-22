import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:invent_mobile/core/app_services.dart';
import 'package:invent_mobile/features/auth/app_controller.dart';
import 'package:invent_mobile/features/sync/operations_screen.dart';
import 'package:invent_mobile/features/verification/verification_repository.dart';
import 'package:invent_mobile/features/verification/verify_screen.dart';
import 'package:invent_mobile/shared/connectivity_service.dart';

import 'helpers.dart';

void main() {
  late TestStack s;
  late AppController controller;

  setUp(() {
    s = TestStack.create();
    controller = AppController(s.auth);
  });
  tearDown(() => s.dispose());

  Future<void> ready(WidgetTester t) => t.runAsync(() async {
        s.server.on('POST', '/auth/login', (_) => FakeServer.ok(sessionPayload()));
        await controller.login('u7', 'clave');
        serveDownload(s.server);
        await s.campaigns.download(1);
      });

  Widget wrap(Widget child) => AppScope(
        services: AppServices(config: testConfig, database: s.database, auth: s.auth, campaigns: s.campaigns, assets: s.assets,
            verifications: s.verifications, sync: s.sync, connectivity: FakeConnectivityService(online: false)),
        child: MaterialApp(home: child),
      );

  /// Alterna E/S real (base FFI) y reconstrucción hasta que [done] se cumpla.
  Future<void> settle(WidgetTester t, bool Function() done) async {
    for (var i = 0; i < 30 && !done(); i++) {
      await t.pump();
      await t.runAsync(() => Future<void>.delayed(const Duration(milliseconds: 50)));
    }
    await t.pump();
  }

  testWidgets('formulario: estados oficiales; PARA BAJA hallado exige motivo; guarda sin conexión', (t) async {
    await ready(t);
    final asset = (await t.runAsync(() => s.assets.detail(1, 102)))!;
    await t.pumpWidget(wrap(VerifyScreen(campaignId: 1, asset: asset)));
    await settle(t, () => find.text('BUEN ESTADO').evaluate().isNotEmpty);

    // Rediseño: los 5 estados se muestran como opciones seleccionables (con su texto oficial exacto)
    for (final label in ['BUEN ESTADO', 'PARA REPARACION', 'MAL ESTADO', 'PARA BAJA', 'REGULAR']) {
      expect(find.text(label), findsOneWidget, reason: label);
    }
    expect(find.byKey(const Key('reason-field')), findsNothing, reason: 'el motivo sólo aparece con PARA BAJA');
    await t.ensureVisible(find.byKey(const Key('status-Para Baja')));
    await t.tap(find.byKey(const Key('status-Para Baja')));
    await t.pumpAndSettle();
    expect(find.byKey(const Key('reason-field')), findsOneWidget);
    expect(find.textContaining('no da de baja ni archiva'), findsOneWidget);
    expect(t.getSemantics(find.byKey(const Key('status-Para Baja'))), isSemantics(isSelected: true),
        reason: 'la selección se anuncia (no depende sólo del color)');

    await t.tap(find.byKey(const Key('verify-save')));   // barra de acciones fija: siempre visible
    await t.pumpAndSettle();
    expect(find.text('Seleccione el motivo de baja del estado de conservación PARA BAJA.'), findsOneWidget);
    expect(await t.runAsync(() async => (await s.database.open()).query('sync_queue')), isEmpty);

    await t.ensureVisible(find.byKey(const Key('reason-field')));
    await t.tap(find.byKey(const Key('reason-field')));
    await t.pumpAndSettle();
    await t.tap(find.text('Obsolescencia').last);
    await t.pumpAndSettle();
    expect(find.text('Seleccione el motivo de baja del estado de conservación PARA BAJA.'), findsNothing,
        reason: 'el aviso desaparece al elegir el motivo');
    await t.tap(find.byKey(const Key('verify-save')));
    await settle(t, () => find.byType(VerifyScreen).evaluate().isEmpty);
    final ops = await t.runAsync(() async => (await s.database.open()).query('sync_queue'));
    expect(ops!.single['status'], 'PENDIENTE_SINCRONIZACION');
    expect(ops.single['payload'], contains('"condition_reason_id":1'));
  });

  testWidgets('no hallado: oculta estado y fotos', (t) async {
    await ready(t);
    final asset = (await t.runAsync(() => s.assets.detail(1, 103)))!;
    await t.pumpWidget(wrap(VerifyScreen(campaignId: 1, asset: asset)));
    await settle(t, () => find.byKey(const Key('status-field')).evaluate().isNotEmpty);
    await t.tap(find.text('No hallado'));
    await t.pumpAndSettle();
    expect(find.byKey(const Key('status-field')), findsNothing);
    expect(find.byKey(const Key('add-photo')), findsNothing);
  });

  testWidgets('operaciones: estado y motivo de rechazo o conflicto visibles; nunca como sincronizadas', (t) async {
    await ready(t);
    await t.runAsync(() async {
      await s.verifications.save(1, 102, const VerificationDraft(found: true));
      await s.verifications.save(1, 103, const VerificationDraft(found: true));
      s.server.on('POST', '/sync/operations', (r) {
        final ops = sentOpsOf(r);
        return FakeServer.ok({'results': [
          {'op_uuid': ops[0], 'result': 'REJECTED', 'error_code': 'CAMPAIGN_NOT_ASSIGNED', 'message': 'revocada'},
          {'op_uuid': ops[1], 'result': 'CONFLICT', 'error_code': 'ASSET_CHANGED', 'message': 'cambió', 'conflict': {'fields': ['location_id']}},
        ]});
      });
      await s.sync.run();
    });
    await t.pumpWidget(wrap(OperationsScreen(controller: controller, campaignId: 1)));
    await settle(t, () => find.text('Rechazada').evaluate().isNotEmpty);
    // Rediseño: cada operación es una tarjeta con su etiqueta de estado (icono + texto) y el motivo debajo
    expect(find.text('Rechazada'), findsOneWidget);
    expect(find.text('Motivo: CAMPAIGN_NOT_ASSIGNED: revocada'), findsOneWidget);
    expect(find.text('En conflicto'), findsOneWidget);
    expect(find.text('Motivo: ASSET_CHANGED: cambió'), findsOneWidget);
    expect(find.textContaining('Cambiaron en el servidor: location_id'), findsOneWidget);
    expect(find.text('Sincronizada'), findsNothing, reason: 'ninguna operación se muestra como sincronizada');
    expect(find.text('Sin conexión (0 pendientes)'), findsOneWidget, reason: 'nada queda pendiente y se informa la falta de red');
  });
  testWidgets('cámara sin permiso (camera_access_denied): aviso al usuario, sin excepción y sin foto', (t) async {
    await ready(t);
    final asset = (await t.runAsync(() => s.assets.detail(1, 102)))!;
    await t.pumpWidget(wrap(VerifyScreen(campaignId: 1, asset: asset,
        picker: () async => throw PlatformException(code: 'camera_access_denied', message: 'The user did not allow camera access.'))));
    await settle(t, () => find.byKey(const Key('add-photo')).evaluate().isNotEmpty);
    await t.dragUntilVisible(find.byKey(const Key('add-photo')), find.byType(SingleChildScrollView).first, const Offset(0, -200));
    await t.tap(find.byKey(const Key('add-photo')));
    await t.pumpAndSettle();
    expect(t.takeException(), isNull);
    expect(find.textContaining('no tiene permiso para usar la cámara'), findsOneWidget);
    expect(find.text('Fotos de evidencia: 0/3'), findsOneWidget);
  });
}
