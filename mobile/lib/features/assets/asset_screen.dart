import 'package:flutter/material.dart';

import '../../core/app_services.dart';
import '../../core/theme/app_theme.dart';
import '../../shared/status_labels.dart';
import '../../shared/ui/components.dart';
import '../auth/app_controller.dart';
import '../printing/label_preview_screen.dart';
import '../sync/operation_card.dart';
import '../verification/verify_screen.dart';
import 'asset_repository.dart';

/// Ficha de un bien descargado: identificación, datos físicos, verificación vigente en el servidor y operaciones
/// locales con su estado. (Rediseño visual: las reglas que bloquean la verificación no cambian.)
class AssetScreen extends StatefulWidget {
  const AssetScreen({super.key, required this.controller, required this.campaignId, required this.assetId});

  final AppController controller;
  final int campaignId;
  final int assetId;

  @override
  State<AssetScreen> createState() => _AssetScreenState();
}

class _AssetScreenState extends State<AssetScreen> {
  AssetDetail? _asset;
  List<Map<String, Object?>> _conditions = const [];
  bool _loaded = false;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (!_loaded) {
      _loaded = true;
      _load();
    }
  }

  Future<void> _load() async {
    final repo = AppScope.of(context).assets;
    final asset = await repo.detail(widget.campaignId, widget.assetId);
    final conditions = await repo.catalog('cat_conditions');
    if (mounted) {
      setState(() {
        _asset = asset;
        _conditions = conditions;
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    final a = _asset;
    final session = widget.controller.session;
    final expired = widget.controller.offline?.expired ?? true;
    String? blockReason;
    var blockTone = AppTone.danger;
    // Ya verificado (en el servidor o pendiente en el teléfono): no se vuelve a verificar desde aquí; el aviso lo explica
    final state = a?.verificationState ?? AssetVerificationState.none;
    if (a != null && state == AssetVerificationState.none) {
      if (session == null || !session.can('can_verify')) {
        blockReason = 'Su usuario no tiene permiso para registrar verificaciones.';
      } else if (a.operationalStatus == 'DADO_DE_BAJA') {
        blockReason = 'El bien está dado de baja.';
      } else if (expired) {
        blockReason = 'Venció el plazo sin conexión: renueve la sesión en línea.';
      }
    }
    final printer = AppScope.of(context).printer;
    final canLabel = a != null && a.canPrintLabel && printer != null && printBlockReason(widget.controller) == null;
    void openLabel() => Navigator.of(context).push(MaterialPageRoute<void>(
          builder: (_) => LabelPreviewScreen(controller: widget.controller, campaignId: widget.campaignId, assetId: widget.assetId),
        ));
    return Scaffold(
      appBar: AppBar(title: Text(a?.customCode ?? 'Bien')),
      body: a == null
          ? const LoadingView(message: 'Cargando la ficha…')
          : Column(children: [
              Expanded(
                child: ListView(padding: const EdgeInsets.all(AppSpace.lg), children: [
                  if (state != AssetVerificationState.none) ...[
                    _VerifiedBanner(asset: a),
                    const SizedBox(height: AppSpace.md),
                  ],
                  _Identification(asset: a, conditions: _conditions),
                  const SizedBox(height: AppSpace.md),
                  SectionCard(
                    title: 'Datos físicos',
                    icon: Icons.description_outlined,
                    child: Column(children: [
                      if (a.assetStatus == 'Para Baja') InfoRow(label: 'Motivo de baja', value: a.row['reason_name'] as String?),
                      InfoRow(label: 'Oficina', value: a.row['office_name'] as String? ?? 'Sin oficina'),
                      InfoRow(label: 'Ubicación', value: a.row['location_name'] as String? ?? 'Sin ubicación'),
                      InfoRow(label: 'Responsable', value: a.row['responsible_name'] as String?),
                      InfoRow(label: 'Categoría', value: a.row['category_name'] as String?),
                      InfoRow(label: 'Marca / modelo', value: [a.row['brand'], a.row['model']].whereType<String>().join(' / ')),
                      InfoRow(label: 'Serie', value: a.row['serial_number'] as String?),
                      InfoRow(label: 'Características', value: a.characteristics),
                    ]),
                  ),
                  const SizedBox(height: AppSpace.md),
                  SectionCard(
                    title: 'En el servidor',
                    icon: Icons.cloud_outlined,
                    subtitle: Text('Según la última descarga o sincronización', style: Theme.of(context).textTheme.bodySmall),
                    child: a.serverFound == null
                        ? const StatusBadge(label: 'Sin verificar en esta campaña', tone: AppTone.neutral, icon: Icons.radio_button_unchecked)
                        : Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                            StatusBadge(
                              label: a.serverFound == 1 ? 'Hallado' : 'No hallado',
                              tone: a.serverFound == 1 ? AppTone.success : AppTone.warning,
                              icon: a.serverFound == 1 ? Icons.check_circle_outline : Icons.help_outline,
                            ),
                            const SizedBox(height: AppSpace.sm),
                            InfoRow(label: 'Estado registrado', value: conditionLabel(a.row['v_asset_status'] as String?, _conditions)),
                            InfoRow(label: 'Verificado por', value: a.row['v_verified_by_name'] as String?),
                            InfoRow(label: 'Fecha', value: formatDateTime(a.row['v_verified_at'])),
                          ]),
                  ),
                  const SizedBox(height: AppSpace.lg),
                  Text('Verificaciones registradas en este teléfono', style: Theme.of(context).textTheme.titleSmall),
                  const SizedBox(height: AppSpace.sm),
                  if (a.operations.isEmpty)
                    const SectionCard(child: Text('Ninguna.'))
                  else
                    for (final op in a.operations)
                      Padding(
                        padding: const EdgeInsets.only(bottom: AppSpace.sm),
                        child: OperationCard(op: OperationView({...op, 'custom_code': a.customCode, 'type': a.type, 'server_token': a.row['v_token']}), conditions: _conditions),
                      ),
                ]),
              ),
              _BottomAction(
                blockReason: blockReason,
                tone: blockTone,
                verified: state != AssetVerificationState.none,
                // Etiqueta: DESPUÉS de verificar (hallado) y sólo con el permiso QR_PRINT (can_print_labels); la vista
                // previa vuelve a comprobarlo
                onLabel: canLabel ? openLabel : null,
                onVerify: () async {
                  final saved = await Navigator.of(context).push<bool>(MaterialPageRoute(
                    builder: (_) => VerifyScreen(campaignId: widget.campaignId, asset: a),
                  ));
                  if (saved == true) {
                    await _load();
                    final now = _asset;
                    // Recién verificado: se ofrece imprimir la etiqueta, que ya sale con el estado constatado
                    if (mounted && now != null && now.canPrintLabel && printer != null && printBlockReason(widget.controller) == null) {
                      final print = await askPrintLabel(this.context);
                      if (print && mounted) {
                        openLabel();
                      }
                    }
                  }
                },
              ),
            ]),
    );
  }
}

class _Identification extends StatelessWidget {
  const _Identification({required this.asset, required this.conditions});

  final AssetDetail asset;
  final List<Map<String, Object?>> conditions;

  @override
  Widget build(BuildContext context) {
    final a = asset;
    final operational = a.operationalStatus ?? '';
    return Container(
      decoration: BoxDecoration(color: AppColors.surface, borderRadius: AppRadius.card, border: Border.all(color: AppColors.border), boxShadow: AppShadow.soft),
      padding: const EdgeInsets.all(AppSpace.lg),
      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Text('CÓDIGO PATRIMONIAL', style: Theme.of(context).textTheme.labelMedium?.copyWith(letterSpacing: 0.8)),
        Text(a.customCode ?? '(sin código)',
            style: Theme.of(context).textTheme.headlineSmall?.copyWith(color: AppColors.primary, fontFeatures: const [FontFeature.tabularFigures()])),
        const SizedBox(height: AppSpace.sm),
        Text(a.type ?? '', style: Theme.of(context).textTheme.titleMedium),
        const SizedBox(height: AppSpace.md),
        Wrap(spacing: AppSpace.sm, runSpacing: AppSpace.sm, children: [
          StatusBadge(
            label: conditionLabel(a.assetStatus, conditions),
            tone: a.assetStatus == 'Para Baja' ? AppTone.warning : AppTone.info,
            icon: Icons.build_circle_outlined,
            dense: true,
          ),
          StatusBadge(
            label: operational,
            tone: operational == 'DADO_DE_BAJA' ? AppTone.danger : AppTone.neutral,
            icon: Icons.inventory_2_outlined,
            dense: true,
          ),
        ]),
      ]),
    );
  }
}

/// Pregunta, tras guardar una verificación, si se imprime ya la etiqueta. true = imprimir.
Future<bool> askPrintLabel(BuildContext context) async {
  final r = await showDialog<bool>(
    context: context,
    builder: (context) => AlertDialog(
      icon: const Icon(Icons.qr_code_2_rounded),
      title: const Text('¿Imprimir etiqueta?'),
      content: const Text('La verificación quedó guardada. La etiqueta saldrá con el estado y la oficina constatados.'),
      actions: [
        TextButton(key: const Key('print-ask-skip'), onPressed: () => Navigator.of(context).pop(false), child: const Text('Ahora no')),
        FilledButton.icon(
          key: const Key('print-ask-yes'),
          onPressed: () => Navigator.of(context).pop(true),
          icon: const Icon(Icons.print_rounded),
          label: const Text('Imprimir'),
        ),
      ],
    ),
  );
  return r ?? false;
}

/// Aviso destacado de un bien YA verificado en esta campaña (es lo primero que se ve al escanearlo).
class _VerifiedBanner extends StatelessWidget {
  const _VerifiedBanner({required this.asset});

  final AssetDetail asset;

  @override
  Widget build(BuildContext context) {
    final a = asset;
    if (a.verificationState == AssetVerificationState.pending) {
      final p = a.pendingPayload ?? const {};
      return NoticeCard(
        key: const Key('asset-pending-banner'),
        tone: AppTone.info,
        icon: Icons.schedule_rounded,
        title: 'Verificado · pendiente de sincronización',
        message: '${p['found'] == 1 ? 'Hallado' : 'No hallado'}, registrado en este teléfono el '
            '${formatDateTime(a.pendingOperation?['created_at'])}. Aún no se envía al servidor. '
            'Para corregirlo use «Editar» en Operaciones (mientras no se haya enviado).',
      );
    }
    return NoticeCard(
      key: const Key('asset-verified-banner'),
      tone: a.serverFound == 1 ? AppTone.success : AppTone.warning,
      icon: Icons.verified_rounded,
      title: 'Verificado',
      message: '${a.serverFound == 1 ? 'Hallado' : 'No hallado'} · ${formatDateTime(a.row['v_verified_at'])}'
          '${a.row['v_verified_by_name'] != null ? ' · ${a.row['v_verified_by_name']}' : ''}. '
          'Ya consta en el servidor: no se vuelve a verificar. Si hay un error, se anula desde la web.',
    );
  }
}

/// Barra inferior con la acción principal (visible sin desplazarse).
class _BottomAction extends StatelessWidget {
  const _BottomAction({required this.blockReason, required this.onVerify, this.tone = AppTone.danger, this.onLabel, this.verified = false});

  final String? blockReason;
  final AppTone tone;
  final VoidCallback onVerify;
  final VoidCallback? onLabel;

  /// Ya verificado: no hay botón «Verificar»; sólo la etiqueta (si corresponde).
  final bool verified;

  @override
  Widget build(BuildContext context) {
    if (verified) {
      return Container(
        width: double.infinity,
        decoration: const BoxDecoration(color: AppColors.surface, border: Border(top: BorderSide(color: AppColors.border))),
        padding: const EdgeInsets.fromLTRB(AppSpace.lg, AppSpace.md, AppSpace.lg, AppSpace.md),
        child: SafeArea(
          top: false,
          child: onLabel != null
              ? FilledButton.icon(key: const Key('label-open'), onPressed: onLabel, icon: const Icon(Icons.print_rounded), label: const Text('Imprimir etiqueta'))
              : const Text('Bien ya verificado en esta campaña.', key: Key('verify-blocked'), textAlign: TextAlign.center),
        ),
      );
    }
    return Container(
      width: double.infinity,   // la barra de acciones ocupa todo el ancho
      decoration: const BoxDecoration(color: AppColors.surface, border: Border(top: BorderSide(color: AppColors.border))),
      padding: const EdgeInsets.fromLTRB(AppSpace.lg, AppSpace.md, AppSpace.lg, AppSpace.md),
      child: SafeArea(
        top: false,
        child: Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.stretch, children: [
          if (blockReason != null) ...[
            Row(children: [
              Icon(tone == AppTone.info ? Icons.schedule : Icons.lock_outline_rounded, size: 18, color: tone.foreground),
              const SizedBox(width: AppSpace.sm),
              Expanded(child: Text(blockReason!, key: const Key('verify-blocked'), style: TextStyle(color: tone.foreground, fontWeight: FontWeight.w600))),
            ]),
            const SizedBox(height: AppSpace.sm),
          ],
          // Sin verificar todavía: la etiqueta se ofrece después de guardar la verificación
          FilledButton.icon(
            key: const Key('verify-open'),
            onPressed: blockReason != null ? null : onVerify,
            icon: const Icon(Icons.fact_check_rounded),
            label: const Text('Verificar'),
          ),
        ]),
      ),
    );
  }
}
